<?php
/**
 * A lightweight, server-rendered catalog for [pgg_shop].
 * All commerce actions reuse the existing Home Builder cart/controller.
 * The WooCommerce shop archive replacement is strictly opt-in.
 */
if (!defined('ABSPATH')) exit;

final class PGG_Home_Shop {
    private static $instance = null;
    private $home;
    private $rendered = false;
    // Request-local render context. Never changes WordPress globals or product records.
    private $request_filters = null;
    private $request_base_url = '';
    private $request_tag_slug = ''; // Bound campaign source, preserved on AJAX requests.
    private $request_amazing_scope = false; // Current [pgg_amazing_shop] / AJAX scope. Never persisted.
    private $amazing_source_cache = null; // Once per request; source is shared by query and facets.
    private $last_count = 0;
    /** Per-request aggregate availability, no persistent stale-stock cache. */
    private $availability_cache = array();


    public static function instance($home = null) {
        if (!self::$instance && $home) self::$instance = new self($home);
        return self::$instance;
    }
    private function __construct($home) {
        $this->home = $home;
        add_shortcode('pgg_shop', array($this, 'shortcode'));
        add_shortcode('pgg_campaign', array($this, 'campaign_shortcode'));
        add_shortcode('pgg_bulk', array($this, 'bulk_shortcode'));
        add_shortcode('pgg_tag_shop', array($this, 'tag_shop_shortcode'));
        add_action('wp_ajax_pgg_home_shop_filter', array($this, 'ajax_filter'));
        add_action('wp_ajax_nopriv_pgg_home_shop_filter', array($this, 'ajax_filter'));
        add_filter('template_include', array($this, 'shop_template'), 99);
        add_action('template_redirect', array($this, 'redirect_legacy_product_search'), 1);
        add_filter('wp_robots', array($this, 'robots'));
        add_filter('wpseo_robots_array', array($this, 'seo_plugin_robots'), 20);
        add_filter('rank_math/frontend/robots', array($this, 'seo_plugin_robots'), 20);
        add_filter('posts_where', array($this, 'posts_where_search'), 10, 2);
        add_filter('posts_search', array($this, 'posts_search_categories'), 20, 2);
    }
    /** Campaign listings always use a real WooCommerce product_tag; never loose text matches. */
    public function campaign_shortcode($atts = array()) {
        $atts = shortcode_atts(array('per_page'=>16, 'title'=>'کمپین گوگولی'),$atts,'pgg_campaign');
        $atts['tag']='googooli-campaign';
        return $this->shortcode($atts);
    }
    /** Consistent catalog for the canonical WooCommerce bulk tag. */
    public function bulk_shortcode($atts = array()) {
        $atts = shortcode_atts(array('per_page'=>16, 'title'=>'غذای خشک فله‌ای گوگولی'),$atts,'pgg_bulk');
        $atts['tag'] = 'bulk';
        return $this->shortcode($atts);
    }
    /** Any existing product tag can be embedded in a normal Elementor page. */
    public function tag_shop_shortcode($atts = array()) {
        $atts = shortcode_atts(array('tag'=>'','title'=>'فروشگاه گوگولی', 'per_page'=>16),$atts,'pgg_tag_shop');
        if (sanitize_title((string)$atts['tag'])==='') return '';
        return $this->shortcode($atts);
    }
    /** Full specialist-shop UI, bound to the SAME source as Home Builder's Amazing section. */
    public function amazing_shortcode($atts = array()) {
        if (!is_array($atts)) $atts=array();
        $per_page=isset($atts['per_page']) ? absint($atts['per_page']) : (isset($atts['count']) ? absint($atts['count']) : 16);
        $title=isset($atts['title']) ? sanitize_text_field((string)$atts['title']) : 'پیشنهادهای شگفت‌انگیز پت گوگولی';
        $previous=$this->request_amazing_scope;
        $this->request_amazing_scope=true;
        try {
            return $this->shortcode(array('per_page'=>$per_page,'title'=>$title));
        } finally {
            $this->request_amazing_scope=$previous;
        }
    }
    /** Read-only source configuration, shared with the home-page Amazing section. */
    private function amazing_source() {
        if ($this->amazing_source_cache!==null) return $this->amazing_source_cache;
        $options=$this->home->get_options();
        $cfg=isset($options['sections']['amazing']) && is_array($options['sections']['amazing']) ? $options['sections']['amazing'] : array();
        $source=isset($cfg['source']) ? sanitize_key($cfg['source']) : 'manual';
        if (!in_array($source,array('manual','category','tag','sale','featured','accessories','all','woodmart_special'),true)) $source='manual';
        $term=isset($cfg['term']) ? sanitize_title($cfg['term']) : '';
        $ids=isset($cfg['ids']) ? array_slice(array_values(array_unique(array_filter(array_map('absint',preg_split('/[\s,;]+/',(string)$cfg['ids']))))),0,3000) : array();
        // Match the existing Home Builder rule: retired manual product IDs must
        // not leave Amazing empty. When none of the selected products are valid,
        // the home section falls back to on-sale products (not the whole shop).
        if ($source==='manual') {
            $has_available=false;
            foreach ($ids as $id) {
                if (get_post_type($id)!=='product' || get_post_status($id)!=='publish') continue;
                $product=function_exists('wc_get_product') ? wc_get_product($id) : null;
                if ($product && $product->is_visible() && $product->is_in_stock() && $product->get_stock_status()==='instock') {
                    $has_available=true;
                    break;
                }
            }
            if (!$has_available) $source='sale';
        }
        $this->amazing_source_cache=compact('source','term','ids');
        return $this->amazing_source_cache;
    }
    /** Used if the Amazing home section is configured to show accessories. */
    private function amazing_accessory_term_ids() {
        $out=array();
        $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false));
        if (is_wp_error($terms) || !is_array($terms)) return $out;
        foreach($terms as $t) {
            $slug=strtolower((string)$t->slug);
            $name=(string)$t->name;
            if (preg_match('/(^|[-_])(toy|toys|accessory|accessories|collar|collars|leash|leashes|harness|harnesses)([-_]|$)/i',$slug)
                || preg_match('/اسباب\s*بازی|اکسسوری|لوازم\s*جانبی|سرگرمی|قلاده|بند\s*قلاده|هارنس/u',$name)) $out[]=(int)$t->term_id;
        }
        return $this->category_descendants($out);
    }
    /** Apply the Amazing source as a permanent catalogue constraint. */
    private function apply_amazing_query_source(&$args, &$tax) {
        if (!$this->request_amazing_scope) return;
        $cfg=$this->amazing_source();
        switch($cfg['source']) {
            case 'manual':
                $args['post__in']=$cfg['ids'] ?: array(0); break;
            case 'category':
            case 'tag':
                $taxonomy=$cfg['source']==='tag'?'product_tag':'product_cat';
                $term=$cfg['term']!=='' ? get_term_by('slug',$cfg['term'],$taxonomy) : false;
                $tax[]=array('taxonomy'=>$taxonomy,'field'=>'term_id','terms'=>$term instanceof WP_Term ? array((int)$term->term_id) : array(0),
                    'operator'=>'IN','include_children'=>$taxonomy==='product_cat');
                break;
            case 'featured':
                $tax[]=array('taxonomy'=>'product_visibility','field'=>'slug','terms'=>array('featured'),'operator'=>'IN'); break;
            case 'accessories':
                $tax[]=array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$this->amazing_accessory_term_ids() ?: array(0),'operator'=>'IN','include_children'=>false); break;
            case 'woodmart_special':
                $options=$this->home->get_options();
                $ids=$this->home->amazing_woodmart_candidate_ids($options['sections']['amazing']??array(),360);
                $args['post__in']=$ids?:array(0); break;
            case 'sale':
                $ids=function_exists('wc_get_product_ids_on_sale') ? array_values(array_map('absint',wc_get_product_ids_on_sale())) : array();
                $args['post__in']=$ids ?: array(0); break;
            // 'all' deliberately has no extra constraint: mirrors the home section's source.
        }
    }
    /** Keep facet choices aligned with the underlying Amazing source, even in AJAX. */
    private function apply_amazing_availability_source(&$where, &$binds, $add_tax) {
        if (!$this->request_amazing_scope) return;
        $cfg=$this->amazing_source();
        switch($cfg['source']) {
            case 'manual':
                $where[]=$cfg['ids'] ? 'p.ID IN ('.implode(',',array_map('absint',$cfg['ids'])).')' : '1=0'; break;
            case 'category':
            case 'tag':
                $taxonomy=$cfg['source']==='tag'?'product_tag':'product_cat';
                $term=$cfg['term']!=='' ? get_term_by('slug',$cfg['term'],$taxonomy) : false;
                $ids=$term instanceof WP_Term ? ($taxonomy==='product_cat' ? $this->category_descendants(array((int)$term->term_id)) : array((int)$term->term_id)) : array();
                $add_tax($taxonomy,$ids); break;
            case 'featured':
                $term=get_term_by('slug','featured','product_visibility');
                $add_tax('product_visibility',$term instanceof WP_Term ? array((int)$term->term_id) : array()); break;
            case 'accessories':
                $add_tax('product_cat',$this->amazing_accessory_term_ids()); break;
            case 'woodmart_special':
                $options=$this->home->get_options();
                $ids=$this->home->amazing_woodmart_candidate_ids($options['sections']['amazing']??array(),360);
                $where[]=$ids ? 'p.ID IN ('.implode(',',array_map('absint',$ids)).')' : '1=0'; break;
            case 'sale':
                $where[]='lookup.onsale = 1'; break;
        }
    }
    private function tag_archive_term() {
        if (!taxonomy_exists('product_tag')) return null;
        if ($this->request_tag_slug !== '') {
            $term=get_term_by('slug', $this->request_tag_slug, 'product_tag');
            return $term instanceof WP_Term ? $term : null;
        }
        if ($this->request_base_url === '' && is_tax('product_tag')) {
            $term=get_queried_object();
            return ($term instanceof WP_Term && $term->taxonomy==='product_tag') ? $term : null;
        }
        if ($this->request_base_url === '') return null;
        $path=wp_parse_url($this->request_base_url, PHP_URL_PATH);
        if (!is_string($path) || $path==='') return null;
        $slug=sanitize_title(rawurldecode(basename(rtrim($path,'/'))));
        $term=get_term_by('slug',$slug,'product_tag');
        if (!($term instanceof WP_Term)) return null;
        $url=get_term_link($term);
        if (is_wp_error($url)) return null;
        $canonical=wp_parse_url($url,PHP_URL_PATH);
        return is_string($canonical) && rtrim(rawurldecode($canonical),'/')===rtrim(rawurldecode($path),'/') ? $term : null;
    }
    /** Public regular page whose Elementor design is rendered at the canonical tag archive. */
    public function campaign_design_page() {
        $page=get_page_by_path('pgg-campaign-elementor',OBJECT,'page');
        return ($page instanceof WP_Post && $page->post_status==='publish') ? $page : null;
    }
    public function archive_campaign_design() {
        $page=$this->campaign_design_page();
        if (!$page) return do_shortcode('[pgg_campaign]');
        if (class_exists('\Elementor\Plugin') && class_exists('\Elementor\Frontend')) {
            $elementor=\Elementor\Plugin::instance();
            if ($elementor && isset($elementor->frontend) && method_exists($elementor->frontend,'get_builder_content_for_display')) {
                $content=$elementor->frontend->get_builder_content_for_display($page->ID,true);
                if (is_string($content) && trim($content)!=='') return $content;
            }
        }
        // Fallback for an ordinary Gutenberg/classic page, without changing globals.
        $content=apply_filters('the_content',$page->post_content);
        return is_string($content) && trim($content)!=='' ? $content : do_shortcode('[pgg_campaign]');
    }
    /** Render any tag archive as the scoped shop, with optional editable Elementor design. */
    public function archive_tag_design() {
        $tag = $this->tag_archive_term();
        if (!$tag) return do_shortcode('[pgg_shop]');
        if ($tag->slug === 'googooli-campaign') return $this->archive_campaign_design();
        // Optional appearance-only Elementor page: pgg-tag-bulk-elementor etc.
        // No redirect, archive's real product_tag identity and canonical stay intact.
        $slug = 'pgg-tag-' . sanitize_title($tag->slug) . '-elementor';
        $page = get_page_by_path($slug, OBJECT, 'page');
        if ($page instanceof WP_Post && $page->post_status === 'publish') {
            if (class_exists('\Elementor\Plugin')) {
                $elementor = \Elementor\Plugin::instance();
                if ($elementor && isset($elementor->frontend) && method_exists($elementor->frontend, 'get_builder_content_for_display')) {
                    $content = $elementor->frontend->get_builder_content_for_display($page->ID, true);
                    if (is_string($content) && trim($content) !== '') return $content;
                }
            }
            $content = apply_filters('the_content', $page->post_content);
            if (is_string($content) && trim($content) !== '') return $content;
        }
        return $this->shortcode(array('per_page'=>16, 'title'=>$tag->name, 'tag'=>$tag->slug));
    }
    /** Resolve a real taxonomy term, both on the public archive and AJAX pagination. */
    private function brand_archive_term() {
        $tax=$this->brand_taxonomy();
        if (!$tax) return null;
        if ($this->request_base_url === '' && is_tax($tax)) {
            $term=get_queried_object();
            return ($term instanceof WP_Term && $term->taxonomy===$tax) ? $term : null;
        }
        if ($this->request_base_url === '') return null;
        $path=wp_parse_url($this->request_base_url,PHP_URL_PATH);
        if (!is_string($path)) return null;
        // Only match a canonical term permalink, not arbitrary URLs with the same slug.
        $slug=basename(rtrim(rawurldecode($path),'/'));
        $term=get_term_by('slug',sanitize_title($slug),$tax);
        if (!($term instanceof WP_Term)) return null;
        $url=get_term_link($term);
        if (is_wp_error($url)) return null;
        $canonical=wp_parse_url($url,PHP_URL_PATH);
        return is_string($canonical) && rtrim(rawurldecode($canonical),'/')===rtrim(rawurldecode($path),'/') ? $term : null;
    }
    /** Avoid emitting a second catalog after the theme's Elementor shop archive has rendered one. */
    public function already_rendered() {
        return (bool) $this->rendered;
    }
    public function archive_enabled() {
        $o = $this->home->get_options();
        return !empty($o['shop_archive_enabled']);
    }
    public function shop_template($template) {
        // Search requests always use the real Petgoogooli shop results. Ordinary
        // shop browsing keeps the existing opt-in theme archive setting.
        $has_query = isset($_GET['pgg_shop_q']) && is_scalar($_GET['pgg_shop_q']) && trim((string) wp_unslash($_GET['pgg_shop_q'])) !== '';
        $tag=$this->tag_archive_term();
        // Every real product tag (including /product-tag/bulk/) uses the same
        // scoped Petgoogooli shop template as googooli-campaign.
        if (!is_admin() && function_exists('wc_get_product') && $tag) {
            return dirname(__DIR__).'/templates/shop-campaign-archive.php';
        }
        if (!is_admin() && function_exists('wc_get_product') && ((function_exists('is_shop') && is_shop() && ($this->archive_enabled() || $has_query)) || $this->brand_archive_term())) {
            return dirname(__DIR__) . '/templates/shop-archive.php';
        }
        return $template;
    }
    public function redirect_legacy_product_search() {
        if (is_admin() || wp_doing_ajax() || strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') return;
        if (!isset($_GET['s'], $_GET['post_type']) || !is_scalar($_GET['s']) || $_GET['post_type'] !== 'product') return;
        $term = $this->search_query_text(wp_unslash($_GET['s']));
        if ($term === '') return;
        $shop = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
        if (!$shop) return;
        $params = array('pgg_shop_q' => $term);
        foreach (array('utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid') as $key) {
            if (isset($_GET[$key]) && is_scalar($_GET[$key])) $params[$key] = substr(sanitize_text_field(wp_unslash($_GET[$key])),0,150);
        }
        wp_safe_redirect(add_query_arg($params,$shop),302);
        exit;
    }
    /** SEO plugins replace core robots output; keep our scoped rules effective. */
    public function seo_plugin_robots($robots) {
        if (!is_array($robots)) return $robots;
        $policy = $this->robots(array());
        if (!empty($policy['noindex'])) $robots['index'] = 'noindex';
        // Preserve an existing nofollow, nosnippet or other editorial restriction.
        return $robots;
    }
    public function robots($robots) {
        $page = is_singular() ? get_post() : null;
        $on_shortcode = $page instanceof WP_Post && (has_shortcode($page->post_content, 'pgg_shop') || has_shortcode($page->post_content, 'pgg_campaign') || has_shortcode($page->post_content, 'pgg_bulk') || has_shortcode($page->post_content, 'pgg_tag_shop') || has_shortcode($page->post_content, 'pgg_amazing') || has_shortcode($page->post_content, 'pgg_amazing_shop'));
        if (!$on_shortcode && $page instanceof WP_Post) {
            $elementor = get_post_meta($page->ID, '_elementor_data', true);
            $on_shortcode = is_string($elementor) && (strpos($elementor, 'pgg_shop') !== false || strpos($elementor, 'pgg_campaign') !== false || strpos($elementor, 'pgg_bulk') !== false || strpos($elementor, 'pgg_tag_shop') !== false || strpos($elementor, 'pgg_amazing') !== false || strpos($elementor, 'pgg_amazing_shop') !== false);
        }
        $is_search_shop = function_exists('is_shop') && is_shop() && isset($_GET['pgg_shop_q'])
            && is_scalar($_GET['pgg_shop_q']) && trim((string) wp_unslash($_GET['pgg_shop_q'])) !== '';
        $design=$this->campaign_design_page();
        if ($design && is_page($design->ID)) { $robots['noindex']=true;unset($robots['index']);if (empty($robots['nofollow'])) $robots['follow']=true;return $robots; }
        if ($page instanceof WP_Post && preg_match('/^pgg-tag-[a-z0-9-]+-elementor$/', (string)$page->post_name)) {
            $robots['noindex']=true; unset($robots['index']); if (empty($robots['nofollow'])) $robots['follow']=true; return $robots;
        }
        if (!$this->rendered && !$on_shortcode && !$is_search_shop && !$this->tag_archive_term() && !$this->brand_archive_term() && !(function_exists('is_shop') && is_shop() && $this->archive_enabled())) return $robots;
        // Filtered and re-sorted URLs should not create duplicate indexed pages.
        $known = array('pgg_shop_pet','pgg_shop_cat','pgg_shop_brand','pgg_shop_sort','pgg_shop_min','pgg_shop_max','pgg_shop_type','pgg_shop_sale','pgg_shop_q','pgg_hb_pet','pgg_hb_scope','pgg_hb_sort','orderby');
        foreach ($_GET as $key => $value) {
            if ((!in_array($key,$known,true) && strpos((string)$key,'pgg_shop_attr_')!==0) || !is_scalar($value) || (string)$value==='') continue;
            $robots['noindex'] = true;
            unset($robots['index']);
            if (empty($robots['nofollow'])) $robots['follow'] = true;
            break;
        }
        return $robots;
    }
    /**
     * A read-only public endpoint. Input is a strict whitelist of shop filters;
     * no product, order, cookie, user option or visitor identifier is modified.
     * No nonce is needed for public catalog reads (and a cached nonce could expire).
     */
    public function ajax_filter() {
        if (!function_exists('wc_get_product')) {
            wp_send_json_error(array('message'=>'فروشگاه موقتاً در دسترس نیست.'),503);
        }
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            wp_send_json_error(array('message'=>'روش درخواست معتبر نیست.'),405);
        }
        nocache_headers();
        $started_at = microtime(true);
        // Prevent oversized filter submissions from consuming catalog resources.
        if (count($_POST) > 32) wp_send_json_error(array('message'=>'تعداد پارامترها بیش از حد مجاز است.'),400);
        $allowed = array('pgg_shop_pet','pgg_shop_cat','pgg_shop_brand','pgg_shop_sort',
            'pgg_shop_min','pgg_shop_max','pgg_shop_type','pgg_shop_sale','pgg_shop_q','pgg_page','pgg_hb_pet','pgg_hb_scope',
            'utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid','pgg_shop_search_track');
        foreach ($this->attribute_facets() as $taxonomy => $facet) {
            $allowed[] = 'pgg_shop_attr_'.$taxonomy;
        }
        $submitted = array();
        $this->request_amazing_scope=isset($_POST['scope_amazing']) && is_scalar($_POST['scope_amazing']) && (string)wp_unslash($_POST['scope_amazing'])==='1';
        $tag_scope=isset($_POST['scope_tag']) && is_scalar($_POST['scope_tag']) ? sanitize_title(wp_unslash((string)$_POST['scope_tag'])) : '';
        if ($tag_scope !== '' && strlen($tag_scope)<=90 && get_term_by('slug',$tag_scope,'product_tag')) {
            $this->request_tag_slug=$tag_scope;
        }
        foreach ($allowed as $key) {
            if (!isset($_POST[$key]) || !is_scalar($_POST[$key])) continue;
            $raw = (string)wp_unslash($_POST[$key]);
            if (strlen($raw) > ($key === 'pgg_shop_q' ? 400 : 160)) wp_send_json_error(array('message'=>'مقدار فیلتر معتبر نیست.'),400);
            $submitted[$key] = $raw;
        }
        $base = isset($_POST['base']) && is_string($_POST['base']) ? (string)wp_unslash($_POST['base']) : '';
        $base = strlen($base) <= 500 ? esc_url_raw($base) : '';
        $fallback = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
        $base = $base ? wp_validate_redirect($base, $fallback) : $fallback;
        // Exclude query strings and fragments; only same-site permalink paths survive.
        $parts = wp_parse_url($base);
        if (empty($parts['host']) || wp_parse_url(home_url(), PHP_URL_HOST) !== $parts['host']) $base = $fallback;
        $parts = wp_parse_url($base);
        $this->request_base_url = (isset($parts['scheme']) ? $parts['scheme'].'://' : '') . ($parts['host'] ?? '') . ($parts['path'] ?? '/');
        $this->request_filters = $submitted;
        $per_page = isset($_POST['per_page']) && is_scalar($_POST['per_page']) ? max(4,min(24,absint($_POST['per_page']))) : 12;
        $title = isset($_POST['title']) && is_string($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : 'فروشگاه گوگولی';
        $title = function_exists('mb_substr') ? mb_substr($title,0,90,'UTF-8') : substr($title,0,180);
        $lease = PGG_Home_Work_Lock::acquire_catalog_slot();
        if (!$lease) {
            header('Retry-After: 2');
            wp_send_json_error(array('message'=>'فروشگاه شلوغ است؛ چند لحظه دیگر تلاش کنید.'),503);
        }
        $failed = false;
        try {
            $html = $this->shortcode(array('per_page'=>$per_page,'title'=>$title));
            $count = $this->last_count;
            $this->track_search_once($submitted, $count);
        } catch (Throwable $e) {
            error_log('[PGG Shop AJAX] Filter render failed: '.$e->getMessage());
            $failed = true;
        } finally {
            PGG_Home_Work_Lock::release_catalog_slot($lease);
            $this->request_filters = null;
            $this->request_base_url = '';
            $this->request_tag_slug = '';
            $this->request_amazing_scope = false;
        }
        if ($failed) wp_send_json_error(array('message'=>'دریافت نتایج با مشکل مواجه شد؛ دوباره تلاش کنید.'),500);
        $elapsed = round((microtime(true)-$started_at)*1000,1);
        header('Server-Timing: pgg-shop;dur='.$elapsed);
        wp_send_json_success(array('html'=>$html,'count'=>(int)$count,'duration_ms'=>$elapsed));
    }

    /** Use the installed Smart Search's public extension; never create a parallel index. */
    private function indexed_condition($query, $id_expression) {
        if ($query === '' || !class_exists('PGG_Smart_Search')) return null;
        $plugin = PGG_Smart_Search::instance();
        if (!isset($plugin->engine) || !method_exists($plugin->engine,'catalog_match_sql')) return null;
        return $plugin->engine->catalog_match_sql($query, $id_expression);
    }
    /** WordPress WP_Query allows filtering without losing native stock/tax/paging. */
    public function posts_where_search($where, $wp_query) {
        $term = $wp_query->get('pgg_home_shop_index_search');
        if (!is_string($term) || $term === '') return $where;
        global $wpdb;
        $condition = $this->indexed_condition($term, $wpdb->posts . '.ID');
        if ($condition !== null) $where .= ' AND ' . $condition;
        return $where;
    }
    /**
     * Search product category names as well as product titles. This is restricted
     * to Home Builder shop queries; ordinary WordPress/Woodmart search is untouched.
     * E.g. searching "لباس" must find products in "لباس سگ" even if the
     * product title does not itself contain that word.
     */
    private function search_category_term_ids($phrase) {
        $phrase = trim((string) $phrase);
        if ($phrase === '') return array();
        $terms = get_terms(array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'name__like' => $phrase,
            'number' => 60,
            'fields' => 'ids',
        ));
        if (is_wp_error($terms) || !is_array($terms)) return array();
        $ids = array();
        foreach ($terms as $id) {
            $id = absint($id);
            if (!$id) continue;
            $ids[$id] = $id;
            $children = get_term_children($id, 'product_cat');
            if (is_array($children) && !is_wp_error($children)) {
                foreach ($children as $child) $ids[(int)$child] = (int)$child;
            }
        }
        return array_values($ids);
    }
    public function posts_search_categories($search, $query) {
        $category_ids = $query->get('pgg_home_shop_search_categories');
        $groups = $query->get('pgg_home_shop_word_groups');
        if ((!$category_ids && !$groups) || !is_string($search) || trim($search) === '') return $search;
        global $wpdb;
        $original = preg_replace('/^\s*AND\s+/i', '', trim($search));
        $conditions = array();
        $ids = array_values(array_unique(array_filter(array_map('absint', (array) $category_ids))));
        if ($ids) {
            $holders = implode(',', array_fill(0, count($ids), '%d'));
            $conditions[] = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$wpdb->term_relationships} pgg_scr_tr INNER JOIN {$wpdb->term_taxonomy} pgg_scr_tt ON pgg_scr_tt.term_taxonomy_id = pgg_scr_tr.term_taxonomy_id WHERE pgg_scr_tr.object_id = {$wpdb->posts}.ID AND pgg_scr_tt.taxonomy = 'product_cat' AND pgg_scr_tt.term_id IN ($holders))",
                $ids
            );
        }
        $word_match = PGG_Home_Search_Terms::catalog_sql($groups, $wpdb->posts);
        if ($word_match) $conditions[] = $word_match;
        if (!$conditions) return $search;
        $password = !is_user_logged_in() ? " AND {$wpdb->posts}.post_password = ''" : '';
        array_unshift($conditions, $original);
        return ' AND ((' . implode(') OR (', $conditions) . '))' . $password;
    }
    /**
     * Search analytics belong to Smart Search; only its known API is used.
     * Never issue search_open/search_query as an unknown UTM Tracker journey event.
     */
    private function track_search_once($submitted, $count) {
        if (empty($submitted['pgg_shop_search_track']) || $submitted['pgg_shop_search_track'] !== '1') return;
        if (!class_exists('PGG_Smart_Search')) return;
        $app=PGG_Smart_Search::instance();
        if (empty($app->options()['enabled']) || !isset($app->stats)) return;
        $q = $this->search_query_text((string)($submitted['pgg_shop_q'] ?? ''));
        if ($q === '') return;
        $pet = in_array(($submitted['pgg_shop_pet'] ?? ''),array('cat','dogs','bird'),true) ? $submitted['pgg_shop_pet'] : '';
        if ($pet==='bird') $pet='birds';
        $device = wp_is_mobile() ? 'mobile' : 'desktop';
        // Per-query rate limiting prevents quick typing, retries and back navigation
        // from inflating search counts. No visitor ID is created or written.
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''),0,64);
        $key = 'pgg_shop_query_' . hash_hmac('sha256', $ip.'|'.$q.'|'.$pet, wp_salt('auth'));
        if (get_transient($key)) return;
        set_transient($key, 1, 30);
        $app->stats->record('search',$q,$pet,$device);
        $app->stats->metric('search_query',$pet,$device);
        $app->stats->metric('search_results_view',$pet,$device);
        if ($count===0) {
            $app->stats->record('empty',$q,$pet,$device);
            $app->stats->metric('search_no_results',$pet,$device);
        }
    }
    private function brand_taxonomy() {
        foreach (array('product_brand','pwb-brand','yith_product_brand','pa_brand','woodmart_brand') as $tax) {
            if (taxonomy_exists($tax)) return $tax;
        }
        return '';
    }
    /** Facets use genuine existing WooCommerce category term IDs. No product/term is modified. */
    private function type_definitions() {
        return array(
            'dry' => array('label'=>'غذای خشک', 'icon'=>'🥣', 'regex'=>'/(dry[\-_ ]?food|dryfood|غذای[\s\x{200c}]*خشک)/iu'),
            'wet' => array('label'=>'غذای تر و کنسرو', 'icon'=>'🥫', 'regex'=>'/(wet[\-_ ]?food|کنسرو|پوچ|غذای[\s\x{200c}]*تر)/iu'),
            'treat' => array('label'=>'تشویقی', 'icon'=>'🦴', 'regex'=>'/(treat|snack|تشویقی|اسنک)/iu'),
            'bulk' => array('label'=>'فله‌ای', 'icon'=>'⚖️', 'regex'=>'/(bulk|فله)/iu'),
            'toy' => array('label'=>'اسباب‌بازی', 'icon'=>'🎾', 'regex'=>'/(toy|اسباب[\s\x{200c}]*بازی|سرگرمی)/iu'),
            'accessory' => array('label'=>'اکسسوری و لوازم', 'icon'=>'🧸', 'regex'=>'/(accessor|اکسسوری|لوازم[\s\x{200c}]*جانبی|قلاده|جای[\s\x{200c}]*خواب)/iu'),
            'hygiene' => array('label'=>'بهداشت و نظافت', 'icon'=>'🧴', 'regex'=>'/(hygien|groom|clean|بهداشت|نظافت|شامپو)/iu'),
            'litter' => array('label'=>'خاک گربه', 'icon'=>'✨', 'regex'=>'/(litter|خاک[\s\x{200c}]*گربه)/iu'),
        );
    }
    private function type_facets($categories) {
        $facets = array();
        foreach ($this->type_definitions() as $key=>$cfg) {
            $ids = array();
            foreach ($categories as $term) {
                if (!is_object($term) || !isset($term->term_id)) continue;
                $text = (string)($term->slug ?? '') . ' ' . (string)($term->name ?? '');
                if (preg_match($cfg['regex'], $text)) $ids[] = (int)$term->term_id;
            }
            if ($ids) $facets[$key] = array('label'=>$cfg['label'], 'icon'=>$cfg['icon'], 'ids'=>array_values(array_unique($ids)));
        }
        return $facets;
    }
    /** Do not manufacture filter values: show only registered, populated attributes. */
    private function attribute_facets() {
        static $cached = null;
        if ($cached !== null) return $cached;
        $cached = array();
        if (!function_exists('wc_get_attribute_taxonomies') || !function_exists('wc_attribute_taxonomy_name')) return $cached;
        $attrs = wc_get_attribute_taxonomies();
        if (!is_array($attrs)) return $cached;
        $candidates = array();
        foreach ($attrs as $attr) {
            $name = (string)($attr->attribute_name ?? '');
            $label = (string)($attr->attribute_label ?? $name);
            $tax = wc_attribute_taxonomy_name($name);
            if (!$name || !taxonomy_exists($tax)) continue;
            $text = function_exists('mb_strtolower') ? mb_strtolower($name . ' ' . $label, 'UTF-8') : strtolower($name . ' ' . $label);
            $rank = 99;
            foreach (array(0=>'/food[\-_ ]?type|type[\-_ ]?food|نوع.*غذا|نوع.*خوراک|گونه.*غذا/u',1=>'/age|سن|مرحله.*زندگی|life[\-_ ]?stage/u',2=>'/weight|وزن|گرم|کیلو/u',3=>'/flavou?r|taste|طعم|مزه|پروتئین/u',4=>'/size|سایز|اندازه|جثه|body[\-_ ]?size/u',5=>'/breed|نژاد/u',6=>'/pack|بسته|حجم/u',7=>'/expir|expired|انقضا|تاریخ.*مصرف/u') as $priority=>$rx) {
                if (preg_match($rx,$text)) { $rank=$priority; break; }
            }
            if ($rank === 99) continue;
            $terms = get_terms(array('taxonomy'=>$tax,'hide_empty'=>true,'number'=>0,'orderby'=>'name','order'=>'ASC'));
            if (!is_array($terms) || is_wp_error($terms) || !$terms) continue;
            $candidates[] = array('tax'=>$tax,'label'=>$label,'terms'=>$terms,'rank'=>$rank);
        }
        usort($candidates, function($a,$b){return $a['rank'] <=> $b['rank'];});
        foreach (array_slice($candidates,0,12) as $item) $cached[$item['tax']] = $item;
        return $cached;
    }
    private function categories_for_filter() {
        static $cached = null;
        if ($cached !== null) return $cached;
        $terms = get_terms(array('taxonomy'=>'product_cat','hide_empty'=>true,'orderby'=>'name','order'=>'ASC','number'=>0));
        $cached = is_wp_error($terms) || !is_array($terms) ? array() : $terms;
        return $cached;
    }
    private function attribute_query_value($tax, $value) {
        if ($value === '') return '';
        $item=$this->attribute_facets()[$tax] ?? null;
        if (!$item) return '';
        foreach ($item['terms'] as $term) if ($term->slug === $value) return $value;
        return '';
    }
    /**
     * Role is assigned from the real registered attribute name/label.
     * A non-existent attribute is NEVER rendered as a fictional filter.
     */
    private function attribute_role($facet) {
        $text = (string)($facet['tax'] ?? '') . ' ' . (string)($facet['label'] ?? '');
        if (preg_match('/food[\-_ ]?type|type[\-_ ]?food|نوع.*غذا|نوع.*خوراک|گونه.*غذا/iu', $text)) return 'food';
        if (preg_match('/age|سن|مرحله.*زندگی|life[\-_ ]?stage/iu', $text)) return 'age';
        if (preg_match('/flavou?r|taste|طعم|مزه|پروتئین/iu', $text)) return 'flavor';
        if (preg_match('/body[\-_ ]?size|جثه|اندازه|سایز|size/iu', $text)) return 'size';
        if (preg_match('/weight|وزن|کیلو|گرم/iu', $text)) return 'weight';
        if (preg_match('/breed|نژاد/iu', $text)) return 'breed';
        return 'other';
    }
    private function eligible_attributes($pet, $all, $availability, $selected) {
        $priority = array(
            'cat' => array('food'=>0,'age'=>1,'flavor'=>2,'weight'=>3,'size'=>4,'other'=>5,'breed'=>6),
            'dogs'=> array('food'=>0,'age'=>1,'size'=>2,'weight'=>3,'flavor'=>4,'breed'=>5,'other'=>6),
            'bird'=> array('food'=>0,'age'=>1,'weight'=>2,'size'=>3,'flavor'=>4,'other'=>5,'breed'=>6),
            'other'=>array('food'=>0,'age'=>1,'size'=>2,'weight'=>3,'flavor'=>4,'other'=>5,'breed'=>6),
            ''=>array('food'=>0,'age'=>1,'weight'=>2,'flavor'=>3,'size'=>4,'breed'=>5,'other'=>6),
        );
        $rows=array();
        foreach ($all as $tax=>$facet) {
            $enabled = $availability[$tax] ?? array();
            $has = false;
            foreach ($facet['terms'] as $term) if (isset($enabled[(int)$term->term_id])) { $has=true; break; }
            // Hide attributes unrelated to this pet, but keep selected ones removable.
            if (!$has && empty($selected[$tax])) continue;
            $rows[$tax]=$facet;
        }
        $rank=$priority[$pet] ?? $priority[''];
        uksort($rows, function($a,$b) use($rows,$rank) {
            $pa=$rank[$this->attribute_role($rows[$a])] ?? 99;
            $pb=$rank[$this->attribute_role($rows[$b])] ?? 99;
            return $pa === $pb ? strcmp($a,$b) : ($pa <=> $pb);
        });
        return $rows;
    }
    /** Only identify animal categories already defined in WooCommerce. */
    private function other_animal_terms() {
        $cats=$this->categories_for_filter();
        $out=array();
        $dog=$this->pet_term('dogs');
        $cat=$this->pet_term('cat');
        foreach ($cats as $term) {
            $text=(string)$term->slug.' '.(string)$term->name;
            if (!preg_match('/bird|avian|پرنده|پرندگان|جوند|خرگوش|rabbit|hamster|همستر|rodent|guinea|خوکچه|ماهی|fish|aquari|آکواریوم|آبزی|reptile|خزنده|لاک[\s\x{200c}]*پشت|turtle|other[\-_ ]?pet|small[\-_ ]?animal|سایر[\s\x{200c}]*حیوان/iu',$text)) continue;
            $id=(int)$term->term_id;
            if (($cat && ($id===(int)$cat->term_id || term_is_ancestor_of($cat->term_id,$id,'product_cat'))) ||
                ($dog && ($id===(int)$dog->term_id || term_is_ancestor_of($dog->term_id,$id,'product_cat')))) continue;
            $out[$id]=$id;
        }
        return array_values($out);
    }
    private function pet_category_ids($pet) {
        if ($pet === 'other') return $this->other_animal_terms();
        $term=$this->pet_term($pet);
        return $term ? array((int)$term->term_id) : array();
    }
    /** Categories shown in pet-specific filters must belong to that animal's real hierarchy.
     * A product can have several category tags, so its unrelated tags must NOT become
     * selectable just because the product matches another animal filter.
     */
    private function scoped_pet_categories($categories, $pet) {
        if ($pet === '') return $categories;
        $roots = $this->pet_category_ids($pet);
        if (!$roots) return array();
        $allowed = array_fill_keys($this->category_descendants($roots), true);
        if ($pet === 'other') {
            foreach ($this->category_descendants($this->dog_cat_term_ids()) as $id) unset($allowed[$id]);
        }
        return array_values(array_filter($categories, static function($term) use ($allowed) {
            return ($term instanceof WP_Term) && isset($allowed[(int)$term->term_id]);
        }));
    }
    private function dog_cat_term_ids() {
        $ids = array();
        foreach (array('dogs','cat') as $pet) {
            $term=$this->pet_term($pet);
            if ($term) $ids[]=(int)$term->term_id;
        }
        return $ids;
    }
    /** Eliminate cross-tagged dog/cat products from the 'other animals' shop. */
    private function excluded_other_category_ids() {
        return $this->category_descendants($this->dog_cat_term_ids());
    }
    private function category_descendants($ids) {
        $result=array();
        foreach (array_map('absint',(array)$ids) as $id) {
            if (!$id) continue;
            $result[$id]=$id;
            $children=get_term_children($id,'product_cat');
            if (is_array($children) && !is_wp_error($children)) foreach ($children as $child) $result[(int)$child]=(int)$child;
        }
        return array_values($result);
    }
    /** True when a real category, or any of its child terms, has an in-stock product. */
    private function category_available($map,$term_ids) {
        foreach ($this->category_descendants($term_ids) as $id) if (isset($map[$id])) return true;
        return false;
    }
    /**
     * Aggregate facet availability from published, catalog-visible, in-stock products.
     * One indexed SQL query covers all taxonomies for each DISTINCT filter context.
     * The selected dimension is excluded, allowing users to switch to other valid values.
     * Read-only: never writes to products, WooCommerce orders or source data.
     */
    /** Build the normal product SQL without executing/materializing its product IDs. */
    private function product_query($args, $sql_only = false) {
        if ($sql_only) {
            $args['pgg_home_facet_sql_only'] = true;
            $args['posts_per_page'] = -1;
            $args['nopaging'] = true;
            $args['paged'] = 1;
            $args['no_found_rows'] = true;
            $args['fields'] = 'ids';
            $args['orderby'] = 'none';
            $args['cache_results'] = false;
            $args['update_post_meta_cache'] = false;
            $args['update_post_term_cache'] = false;
        }
        return new WP_Query($args);
    }

    /** Same matching rules as results, including category-name/native search hooks.
     * A single aggregate supplies all unselected facets; only selected dimensions
     * require a distinct context to keep alternative options available.
     */
    private function search_available_taxonomies($f, $exclude = '') {
        $context = $f;
        if ($exclude === 'pet') $context['pet'] = '';
        elseif ($exclude === 'type') $context['type'] = '';
        elseif ($exclude === 'category') $context['category'] = '';
        elseif ($exclude === 'brand') $context['brand'] = 0;
        elseif (strpos($exclude, 'attr:') === 0) unset($context['attrs'][substr($exclude, 5)]);
        $context['page'] = 1;
        ksort($context['attrs']);
        $cache_key = 'search:' . md5(wp_json_encode(array($context, $this->request_base_url,
            $this->request_tag_slug, $this->request_amazing_scope)));
        if (isset($this->availability_cache[$cache_key])) return $this->availability_cache[$cache_key];
        $skip = static function($posts, $query) {
            return $query->get('pgg_home_facet_sql_only') ? array() : $posts;
        };
        // Scope the bypass to this exact query; never cache its empty placeholder.
        add_filter('posts_pre_query', $skip, PHP_INT_MAX, 2);
        try { $matches = $this->query($context, -1, true); }
        finally { remove_filter('posts_pre_query', $skip, PHP_INT_MAX); }
        if (empty($matches->request)) return array();
        global $wpdb;
        $taxonomies = array_merge(array('product_cat'), array_keys($this->attribute_facets()));
        $brand = $this->brand_taxonomy();
        if ($brand) $taxonomies[] = $brand;
        $taxonomies = array_values(array_unique($taxonomies));
        $holders = implode(',', array_fill(0, count($taxonomies), '%s'));
        // The subquery is generated by WP_Query, not assembled from raw user text.
        // No LIMIT: facets describe every result, not only the current product page.
        $sql = "SELECT DISTINCT pgg_ft.taxonomy, pgg_ft.term_id FROM (" . $matches->request . ") pgg_matches "
            . "INNER JOIN {$wpdb->term_relationships} pgg_fr ON pgg_fr.object_id = pgg_matches.ID "
            . "INNER JOIN {$wpdb->term_taxonomy} pgg_ft ON pgg_ft.term_taxonomy_id = pgg_fr.term_taxonomy_id "
            . $wpdb->prepare("WHERE pgg_ft.taxonomy IN ($holders)", $taxonomies);
        // Do not prepare the already-built product SQL twice: LIKE strings may contain percent signs.
        $rows = $wpdb->get_results($sql);
        $map = array();
        if (is_array($rows)) foreach ($rows as $row) $map[(string)$row->taxonomy][(int)$row->term_id] = true;
        // Request-local only: no persistent entry for every arbitrary search phrase.
        $this->availability_cache[$cache_key] = $map;
        return $map;
    }

    private function available_taxonomies($f, $exclude='') {
        if (!empty($f['q'])) return $this->search_available_taxonomies($f, $exclude);
        $context=$f;
        if ($exclude === 'pet') $context['pet']='';
        elseif ($exclude === 'type') $context['type']='';
        elseif ($exclude === 'category') $context['category']='';
        elseif ($exclude === 'brand') $context['brand']=0;
        elseif (strpos($exclude,'attr:')===0) unset($context['attrs'][substr($exclude,5)]);
        unset($context['page']);
        // Ordering cannot change this non-search aggregate. Keep the warmed
        // default-sort cache and reuse it for the other sort tabs.
        $context['sort'] = 'newest';
        $archive = $this->archive_term();
        $tag=$this->tag_archive_term();
        $cache_context = array($context, $tag ? (int)$tag->term_id : 0, $this->request_amazing_scope ? $this->amazing_source() : false);
        if ($archive) $cache_context[] = (int)$archive->term_id;
        $cache_key = md5(wp_json_encode($cache_context));
        if (isset($this->availability_cache[$cache_key])) return $this->availability_cache[$cache_key];
        // Never create an unbounded transient per arbitrary search, price or attribute value.
        $use_shared_cache = empty($context['q']) && ($context['min'] ?? null) === null
            && ($context['max'] ?? null) === null && empty($context['attrs']);
        $shared_cache_key = '';
        $revision = 0;
        if ($use_shared_cache) {
            $revision = (int)get_option('pgg_home_product_revision',0);
            $shared_cache_key = 'pgg_hb_facet_v101_'.md5($cache_key);
            $shared = get_transient($shared_cache_key);
            if (is_array($shared) && isset($shared['revision'], $shared['terms'])
                && (int)$shared['revision'] === $revision && is_array($shared['terms'])) {
                $this->availability_cache[$cache_key] = $shared['terms'];
                return $shared['terms'];
            }
        }
        global $wpdb;
        $taxonomies=array_merge(array('product_cat'),array_keys($this->attribute_facets()));
        $brand_tax=$this->brand_taxonomy();
        if ($brand_tax) $taxonomies[]=$brand_tax;
        $taxonomies=array_values(array_unique($taxonomies));
        $placeholders=implode(',',array_fill(0,count($taxonomies),'%s'));
        $binds=array_merge(array('instock'),$taxonomies);
        $where=array("p.post_type = 'product'", "p.post_status = 'publish'");
        $excluded=get_term_by('slug','exclude-from-catalog','product_visibility');
        if ($excluded && !is_wp_error($excluded)) {
            $where[]="NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} excluded WHERE excluded.object_id = p.ID AND excluded.term_taxonomy_id = %d)";
            $binds[]=(int)$excluded->term_taxonomy_id;
        }
        $add_tax=function($taxonomy,$term_ids) use (&$where,&$binds,$wpdb) {
            $term_ids=array_values(array_unique(array_filter(array_map('absint',(array)$term_ids))));
            if (!$term_ids) { $where[]='1=0'; return; }
            $placeholders=implode(',',array_fill(0,count($term_ids),'%d'));
            $where[]="EXISTS (SELECT 1 FROM {$wpdb->term_relationships} ftr JOIN {$wpdb->term_taxonomy} ftt ON ftt.term_taxonomy_id = ftr.term_taxonomy_id WHERE ftr.object_id = p.ID AND ftt.taxonomy = %s AND ftt.term_id IN ($placeholders))";
            $binds[]=$taxonomy;
            foreach ($term_ids as $id) $binds[]=$id;
        };
        if ($archive) $add_tax('product_cat',$this->category_descendants(array((int)$archive->term_id)));
        if ($tag) $add_tax('product_tag',array((int)$tag->term_id));
        $this->apply_amazing_availability_source($where,$binds,$add_tax);
        if ($context['pet']!=='') $add_tax('product_cat',$this->category_descendants($this->pet_category_ids($context['pet'])));
        if ($context['pet']==='other') {
            $excluded_ids=$this->excluded_other_category_ids();
            if ($excluded_ids) {
                $holders=implode(',',array_fill(0,count($excluded_ids),'%d'));
                $where[]="NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} pgg_other_tr INNER JOIN {$wpdb->term_taxonomy} pgg_other_tt ON pgg_other_tt.term_taxonomy_id=pgg_other_tr.term_taxonomy_id WHERE pgg_other_tr.object_id=p.ID AND pgg_other_tt.taxonomy='product_cat' AND pgg_other_tt.term_id IN ($holders))";
                foreach ($excluded_ids as $excluded_id) $binds[]=$excluded_id;
            }
        }
        if ($context['category']!=='') {
            $term=$this->valid_category($context['category']);
            if ($term && $context['pet']!=='' && !$this->scoped_pet_categories(array($term),$context['pet'])) $term=null;
            $add_tax('product_cat',$term ? $this->category_descendants(array($term->term_id)) : array());
        }
        if ($context['type']!=='') {
            $types=$this->type_facets($this->scoped_pet_categories($this->categories_for_filter(),$context['pet']));
            $add_tax('product_cat',isset($types[$context['type']]) ? $this->category_descendants($types[$context['type']]['ids']) : array());
        }
        if ($context['brand']) {
            $term=$brand_tax ? get_term((int)$context['brand'],$brand_tax) : null;
            $add_tax($brand_tax ?: 'product_brand',($term && !is_wp_error($term)) ? array($term->term_id) : array());
        }
        foreach ($context['attrs'] as $taxonomy=>$slug) {
            $term=get_term_by('slug',$slug,$taxonomy);
            $add_tax($taxonomy,($term && !is_wp_error($term)) ? array($term->term_id) : array());
        }
        if (!empty($context['q'])) {
            $search = $this->indexed_condition($context['q'], 'p.ID');
            if ($search !== null) $where[]=$search;
            else {
                // Only used when Smart Search is disabled or its index is rebuilding.
                // Keep disabled-facet state consistent with WordPress native search.
                $like='%'.$wpdb->esc_like($context['q']).'%';
                $where[]=$wpdb->prepare('(p.post_title LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s)', $like,$like,$like);
            }
        }
        if ($context['sale']) $where[]='lookup.onsale = 1';
        if ($context['min']!==null || $context['max']!==null) {
            // Align price boundaries with the existing _price filter in the shop query.
            $low=$context['min']===null ? 0 : $context['min'];
            if ($context['max']===null) {
                $where[]="EXISTS (SELECT 1 FROM {$wpdb->postmeta} pr WHERE pr.post_id=p.ID AND pr.meta_key='_price' AND CAST(pr.meta_value AS DECIMAL(20,4)) >= %f)";
                $binds[]=(float)$low;
            } else {
                $where[]="EXISTS (SELECT 1 FROM {$wpdb->postmeta} pr WHERE pr.post_id=p.ID AND pr.meta_key='_price' AND CAST(pr.meta_value AS DECIMAL(20,4)) BETWEEN %f AND %f)";
                $binds[]=(float)$low;$binds[]=(float)$context['max'];
            }
        }
        $lookup=$wpdb->prefix.'wc_product_meta_lookup';
        $sql="SELECT DISTINCT tt.taxonomy, tt.term_id FROM {$wpdb->posts} p "
            ."INNER JOIN {$lookup} lookup ON lookup.product_id=p.ID AND lookup.stock_status=%s "
            ."INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID "
            ."INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id AND tt.taxonomy IN ($placeholders) "
            .'WHERE '.implode(' AND ',$where);
        $rows=$wpdb->get_results($wpdb->prepare($sql,$binds));
        $map=array();
        if (is_array($rows)) foreach ($rows as $r) $map[(string)$r->taxonomy][(int)$r->term_id]=true;
        $this->availability_cache[$cache_key]=$map;
        if ($use_shared_cache && empty($wpdb->last_error)) {
            set_transient($shared_cache_key,array('revision'=>$revision,'terms'=>$map),3 * MINUTE_IN_SECONDS);
        }
        return $map;
    }
    /**
     * Pet pills are global navigation, not a filter trapped inside a term archive.
     * Otherwise "All products" on /product-category/.../ still queries that term.
     * Preserve inbound attribution only; do not carry archive-specific filters.
     */
    private function pet_switch_url($next,$f) {
        $tag=$this->tag_archive_term();
        $shop = ($tag || $this->request_amazing_scope) ? $this->base_url() : (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : '');
        if (!$shop) $shop = home_url('/shop/');
        $query = array();
        foreach (array('utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid') as $key) {
            $value = $this->get_filter($key);
            if ($value !== '') $query[$key] = substr($value,0,150);
        }
        if ($next !== '') $query['pgg_shop_pet'] = $next;
        if ($f['q'] !== '') $query['pgg_shop_q'] = $f['q'];
        return $query ? add_query_arg($query,$shop) : $shop;
    }
    private function get_filter($name, $default = '') {
        $source = is_array($this->request_filters) ? $this->request_filters : $_GET;
        if (!isset($source[$name]) || !is_string($source[$name])) return $default;
        return sanitize_text_field(wp_unslash($source[$name]));
    }
    private function sort_filter() {
        // Canonicalize sorts from old WooCommerce and homepage links so
        // pagination and changing a facet keep the selected order.
        $legacy_map = array('date'=>'newest','popularity'=>'bestselling','rating'=>'bestselling',
            'price'=>'price_asc','price-desc'=>'price_desc');
        $legacy = sanitize_key($this->get_filter('orderby'));
        $home_sort = sanitize_key($this->get_filter('pgg_hb_sort'));
        $fallback = $home_sort === 'views' ? 'views' : ($legacy_map[$legacy] ?? '');
        $sort = sanitize_key($this->get_filter('pgg_shop_sort', $fallback));
        return in_array($sort, array('newest','bestselling','price_asc','price_desc','views'), true) ? $sort : '';
    }
    private function params() {
        $pet = sanitize_key($this->get_filter('pgg_shop_pet'));
        if (!in_array($pet, array('', 'cat', 'dogs', 'bird', 'other'), true)) $pet = '';
        $home_pet = sanitize_key($this->get_filter('pgg_hb_pet'));
        if (!in_array($home_pet, array('', 'cat', 'dogs', 'birds', 'toys', 'other'), true)) $home_pet = '';
        $home_scope = sanitize_key($this->get_filter('pgg_hb_scope'));
        if (!in_array($home_scope, array('', 'economic', 'accessories'), true)) $home_scope = '';
        // Links from homepage previously ignored this filter in the custom PGG shop.
        if ($pet === '' && in_array($home_pet, array('cat', 'dogs', 'birds', 'other'), true)) {
            $pet = $home_pet === 'birds' ? 'bird' : $home_pet;
        }
        $sort = $this->sort_filter() ?: 'newest';
        $category = sanitize_title($this->get_filter('pgg_shop_cat'));
        $brand = absint($this->get_filter('pgg_shop_brand'));
        $archive_brand=$this->brand_archive_term();
        if($archive_brand) $brand=(int)$archive_brand->term_id;
        $min = $this->price_number($this->get_filter('pgg_shop_min'));
        $max = $this->price_number($this->get_filter('pgg_shop_max'));
        if ($min !== null && $max !== null && $min > $max) { $tmp=$min; $min=$max; $max=$tmp; }
        $type = sanitize_key($this->get_filter('pgg_shop_type'));
        if (!isset($this->type_definitions()[$type])) $type = '';
        $q = $this->search_query_text($this->get_filter('pgg_shop_q'));
        $sale = $this->get_filter('pgg_shop_sale') === '1';
        $attrs = array();
        foreach ($this->attribute_facets() as $tax=>$facet) {
            $value = sanitize_title($this->get_filter('pgg_shop_attr_' . $tax));
            if ($this->attribute_query_value($tax,$value) !== '') $attrs[$tax] = $value;
        }
        $page = max(1, min(10000, absint($this->get_filter('pgg_page', '1'))));
        return compact('pet','sort','category','brand','min','max','type','sale','attrs','page','q','home_pet','home_scope');
    }
    /** Correct Persian UTF-8 lengths even without the optional mbstring extension. */
    private function search_query_text($text) {
        $q=trim(sanitize_text_field((string)$text));
        if (function_exists('mb_strlen')) {
            if (mb_strlen($q,'UTF-8') < 2) return '';
            return mb_substr($q,0,90,'UTF-8');
        }
        if (!preg_match_all('/./us',$q,$parts)) return '';
        if (count($parts[0]) < 2) return '';
        return implode('',array_slice($parts[0],0,90));
    }
    private function price_number($text) {
        $s = strtr(trim((string)$text), array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.','٬'=>'',','=>''));
        if ($s === '' || !preg_match('/^\d+(?:\.\d{1,2})?$/D', $s)) return null;
        return min(100000000000, max(0, (float)$s));
    }
    private function valid_category($slug) {
        if ($slug === '') return null;
        $term = get_term_by('slug',$slug,'product_cat');
        return $term && !is_wp_error($term) ? $term : null;
    }
    private function pet_term($pet) {
        $candidates = array('cat'=>array('cat'),'dogs'=>array('dogs','dog'),'bird'=>array('birds','bird'));
        foreach (($candidates[$pet] ?? array()) as $slug) {
            $term = $this->valid_category($slug);
            if ($term) return $term;
        }
        return null;
    }
    /**
     * Scope a category shortcode to the real WooCommerce archive being displayed.
     * AJAX has no queried term: resolve ONLY a URL which exactly equals a registered
     * WooCommerce category permalink. Never infer the category from marketing text.
     */
    private function archive_term() {
        if ($this->request_base_url === '' && function_exists('is_product_category') && is_product_category()) {
            $term = get_queried_object();
            return ($term instanceof WP_Term && $term->taxonomy === 'product_cat') ? $term : null;
        }
        if ($this->request_base_url === '') return null;
        $path = wp_parse_url($this->request_base_url, PHP_URL_PATH);
        if (!is_string($path) || !$path) return null;
        $slug = sanitize_title(rawurldecode(basename(rtrim($path, '/'))));
        if (!$slug) return null;
        $term = get_term_by('slug', $slug, 'product_cat');
        if (!$term || is_wp_error($term)) return null;
        $url = get_term_link($term, 'product_cat');
        if (is_wp_error($url)) return null;
        $canonical_path = wp_parse_url($url, PHP_URL_PATH);
        if (!is_string($canonical_path) || rtrim(rawurldecode($canonical_path), '/') !== rtrim(rawurldecode($path), '/')) return null;
        return $term;
    }

    private function base_url() {
        if ($this->request_base_url !== '') return $this->request_base_url;
        $tag=$this->tag_archive_term();
        if ($tag && $this->request_base_url==='') { $url=get_term_link($tag); if(!is_wp_error($url)) return $url; }
        $brand=$this->brand_archive_term();
        if ($brand) { $url=get_term_link($brand); if (!is_wp_error($url)) return $url; }
        $category=$this->archive_term();
        if ($category) { $url=get_term_link($category); if (!is_wp_error($url)) return $url; }
        if (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_permalink')) return wc_get_page_permalink('shop');
        $id = get_queried_object_id();
        return $id ? get_permalink($id) : home_url('/');
    }
    private function filter_url($override) {
        $existing = array();
        $sort = $this->sort_filter();
        if ($sort !== '' && $sort !== 'newest') $existing['pgg_shop_sort'] = $sort;
        foreach (array('pgg_shop_pet','pgg_shop_cat','pgg_shop_brand','pgg_shop_min','pgg_shop_max','pgg_shop_type','pgg_shop_sale','pgg_shop_q','pgg_hb_pet','pgg_hb_scope') as $key) {
            $value = $this->get_filter($key);
            if (in_array($key, array('pgg_shop_min', 'pgg_shop_max'), true) && $value !== '') {
                $numeric = $this->price_number($value);
                $value = $numeric === null ? '' : (string)$numeric;
            }
            if ($value !== '') $existing[$key] = $value;
        }
        foreach ($this->attribute_facets() as $tax=>$facet) {
            $key='pgg_shop_attr_' . $tax;
            $value=$this->get_filter($key);
            if ($this->attribute_query_value($tax,$value) !== '') $existing[$key] = $value;
        }
        // Preserve existing inbound attribution parameters without inventing any
        // internal utm_source that could corrupt First Touch reporting.
        foreach (array('utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid') as $utm) {
            $v = $this->get_filter($utm);
            if ($v !== '') $existing[$utm] = substr($v, 0, 150);
        }
        foreach ($override as $key => $value) {
            if ($value === '' || $value === null) unset($existing[$key]); else $existing[$key] = (string)$value;
        }
        return add_query_arg($existing, $this->base_url());
    }
    /**
     * A brand archive is itself a mandatory brand constraint, not a removable
     * query string. Removing that constraint must navigate outside /brands/slug/.
     * Keep user-selected filters (and inbound attribution) when removing only
     * the brand; clear-all removes every shop filter while keeping attribution.
     */
    private function shop_without_archive_brand_url($clear_all = false) {
        $shop = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : '';
        if (!$shop) $shop = home_url('/shop/');
        $current = $this->filter_url(array('pgg_shop_brand'=>'', 'pgg_page'=>''));
        $query = wp_parse_url($current, PHP_URL_QUERY);
        $params = array();
        if (is_string($query) && $query !== '') wp_parse_str($query, $params);
        unset($params['pgg_shop_brand'], $params['pgg_page']);
        if ($clear_all) {
            $params = array_intersect_key($params, array_flip(array(
                'utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid'
            )));
        }
        return add_query_arg($params, $shop);
    }
    /** Recognize the Vipet brand in common Persian/Latin spellings, using real WooCommerce terms. */
    private function vipet_search_parts($query) {
        $normalized = str_replace(array('ي','ك',"\u{200C}"), array('ی','ک',' '), (string) $query);
        // Keep the original token order for the remaining native WordPress search.
        if (!preg_match('/(?:^|\s)(?:وی[\s\x{200c}]*پت|ویپت|vipet|wepet)(?=\s|$)/iu', $normalized)) return null;
        $residual = preg_replace('/(?:^|\s)(?:وی[\s\x{200c}]*پت|ویپت|vipet|wepet)(?=\s|$)/iu', ' ', $normalized, 1);
        return trim(preg_replace('/\s+/u', ' ', $residual));
    }
    private function vipet_brand_term($taxonomy) {
        foreach (array('vipet','vi-pet','wepet','we-pet') as $slug) {
            $term = get_term_by('slug', $slug, $taxonomy);
            if ($term instanceof WP_Term) return $term;
        }
        foreach (array('وی پت','وی‌پت','ویپت','Vipet','WePet') as $name) {
            $term = get_term_by('name', $name, $taxonomy);
            if ($term instanceof WP_Term) return $term;
        }
        return null;
    }
    private function query($f, $per_page, $sql_only = false) {
        $args = array('post_type'=>'product','post_status'=>'publish','posts_per_page'=>$per_page,'paged'=>$f['page'],
            'ignore_sticky_posts'=>true,'no_found_rows'=>false,'fields'=>'ids');
        $tax = array('relation'=>'AND',array('taxonomy'=>'product_visibility','field'=>'name','terms'=>array('exclude-from-catalog'),'operator'=>'NOT IN'));
        $archive = $this->archive_term();
        if ($archive) $tax[] = array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array((int)$archive->term_id),'include_children'=>true);
        $tag=$this->tag_archive_term();
        if ($tag) $tax[] = array('taxonomy'=>'product_tag','field'=>'term_id','terms'=>array((int)$tag->term_id),'operator'=>'IN');
        if ($f['home_pet'] === 'toys') {
            $toy_clause = $this->home->archive_pet_tax_clause('toys');
            $tax[] = $toy_clause ?: array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array(0),'operator'=>'IN');
        }
        if ($f['home_scope'] === 'accessories') $tax[] = $this->home->archive_accessories_tax_clause();
        $this->apply_amazing_query_source($args,$tax);
        if ($f['category'] !== '') {
            $category = $this->valid_category($f['category']);
            if (!$category || ($f['pet']!=='' && !$this->scoped_pet_categories(array($category),$f['pet'])))
                return $this->product_query(array('post_type'=>'product','post__in'=>array(0),'posts_per_page'=>1), $sql_only);
            $tax[] = array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array((int)$category->term_id),'include_children'=>true);
        }
        if ($f['type'] !== '') {
            $matches=$this->type_facets($this->scoped_pet_categories($this->categories_for_filter(),$f['pet']));
            if (empty($matches[$f['type']]['ids'])) return $this->product_query(array('post_type'=>'product','post__in'=>array(0),'posts_per_page'=>1), $sql_only);
            $tax[] = array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$matches[$f['type']]['ids'],'operator'=>'IN','include_children'=>true);
        }
        if ($f['pet'] !== '') {
            $pet_ids = $this->pet_category_ids($f['pet']);
            if (!$pet_ids) return $this->product_query(array('post_type'=>'product','post__in'=>array(0),'posts_per_page'=>1), $sql_only);
            $tax[] = array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$pet_ids,'include_children'=>true);
            if ($f['pet']==='other') {
                $excluded=$this->excluded_other_category_ids();
                if ($excluded) $tax[]=array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$excluded,'operator'=>'NOT IN','include_children'=>false);
            }
        }
        if ($f['brand']) {
            $brand_tax = $this->brand_taxonomy();
            $brand = $brand_tax ? get_term((int)$f['brand'],$brand_tax) : null;
            if (!$brand || is_wp_error($brand)) return $this->product_query(array('post_type'=>'product','post__in'=>array(0),'posts_per_page'=>1), $sql_only);
            $tax[] = array('taxonomy'=>$brand_tax,'field'=>'term_id','terms'=>array((int)$brand->term_id));
        }
        foreach ($f['attrs'] as $taxonomy=>$slug) $tax[] = array('taxonomy'=>$taxonomy,'field'=>'slug','terms'=>array($slug),'operator'=>'IN');
        if ($f['sale'] || $f['home_scope'] === 'economic') {
            $sale_ids = function_exists('wc_get_product_ids_on_sale') ? wc_get_product_ids_on_sale() : array();
            if (!$sale_ids) return $this->product_query(array('post_type'=>'product','post__in'=>array(0),'posts_per_page'=>1), $sql_only);
            $sale_ids=array_values(array_map('absint',$sale_ids));
            $args['post__in'] = isset($args['post__in']) ? (array_values(array_intersect($args['post__in'],$sale_ids)) ?: array(0)) : $sale_ids;
        }
        if ($f['q'] !== '') {
            // Brand queries must also find products whose brand is stored only in
            // WooCommerce taxonomy, not the product title/content. Use native
            // WordPress text search only for the words remaining after the brand.
            $brand_words = $this->vipet_search_parts($f['q']);
            $brand_taxonomy = $this->brand_taxonomy();
            $brand_term = $brand_words !== null && $brand_taxonomy ? $this->vipet_brand_term($brand_taxonomy) : null;
            if ($brand_term && !$f['brand']) {
                $tax[] = array('taxonomy'=>$brand_taxonomy,'field'=>'term_id','terms'=>array((int)$brand_term->term_id));
                if ($brand_words !== '') $args['s'] = $brand_words;
            } else {
                // Keep native title/excerpt/SKU search, and additionally match
                // names of WooCommerce product categories (e.g. لباس سگ).
                $args['s'] = $f['q'];
                $category_ids = $this->search_category_term_ids($f['q']);
                if ($category_ids) $args['pgg_home_shop_search_categories'] = $category_ids;
            }
            if (!empty($args['s'])) $args['pgg_home_shop_word_groups'] = PGG_Home_Search_Terms::for_query($args['s']);
        }
        $args['tax_query'] = $tax;
        $meta = array('relation'=>'AND',array('key'=>'_stock_status','value'=>'instock','compare'=>'='));
        if ($f['min'] !== null || $f['max'] !== null) {
            $low = $f['min'] === null ? 0 : $f['min'];
            if ($f['max'] === null) $meta[] = array('key'=>'_price','value'=>$low,'type'=>'DECIMAL','compare'=>'>=');
            else $meta[] = array('key'=>'_price','value'=>array($low,$f['max']),'type'=>'DECIMAL','compare'=>'BETWEEN');
        }
        if ($f['sort'] === 'price_asc' || $f['sort'] === 'price_desc') {
            // WooCommerce syncs _price for products; the price query stays within the paged catalog.
            $args['meta_key'] = '_price';
            $args['orderby'] = 'meta_value_num';
            $args['order'] = $f['sort'] === 'price_asc' ? 'ASC' : 'DESC';
        } elseif ($f['sort'] === 'bestselling' || $f['sort'] === 'views') {
            $field = $f['sort'] === 'bestselling' ? 'total_sales' : PGG_Home_Builder::VIEW_META;
            $meta[] = array('relation'=>'OR','pgg_shop_priority'=>array('key'=>$field,'compare'=>'EXISTS','type'=>'NUMERIC'), 'without_value'=>array('key'=>$field,'compare'=>'NOT EXISTS'));
            $args['orderby'] = array('pgg_shop_priority'=>'DESC','date'=>'DESC');
        } else {
            $args['orderby'] = ($this->request_amazing_scope && $this->amazing_source()['source']==='woodmart_special')
                ? 'post__in' : array('date'=>'DESC','ID'=>'DESC');
        }
        $args['meta_query'] = $meta;
        return $this->product_query($args, $sql_only);
    }
    public function shortcode($atts = array()) {
        if (!function_exists('wc_get_product')) return current_user_can('manage_options') ? '<p>برای نمایش فروشگاه گوگولی، ووکامرس باید فعال باشد.</p>' : '';
        $atts = shortcode_atts(array('per_page'=>12,'title'=>'فروشگاه گوگولی','tag'=>''),$atts,'pgg_shop');
        $previous_tag_slug=$this->request_tag_slug;
        $per_page = max(4,min(24,absint($atts['per_page'])));
        $title = sanitize_text_field($atts['title']);
        $supplied_tag=isset($atts['tag']) ? sanitize_title($atts['tag']) : '';
        if ($supplied_tag!=='') {
            // A missing tag must NEVER quietly turn a campaign into the full shop.
            if (!get_term_by('slug',$supplied_tag,'product_tag')) {
                return '<div class="pgg-shop__empty" role="status">برچسب موردنظر در فروشگاه پیدا نشد.</div>';
            }
            $this->request_tag_slug=$supplied_tag;
        }
        $archive = $this->archive_term();
        if ($archive) $title = $archive->name;
        $tag_archive=$this->tag_archive_term();
        if ($tag_archive && $title==='فروشگاه گوگولی') $title=$tag_archive->name;
        $archive_brand=$this->brand_archive_term();
        if ($archive_brand) $title='محصولات برند '.$archive_brand->name;
        $f = $this->params();
        $this->rendered = true;
        $this->home->mark_card_catalog_rendered();
        $this->home->enqueue_card_assets();
        wp_enqueue_style('pgg-home-shop');
        wp_enqueue_script('pgg-home-shop-filters');
        $categories = $this->categories_for_filter();
        $categories = $this->scoped_pet_categories($categories, $f['pet']);
        if ($archive) {
            $scope_ids = array_fill_keys($this->category_descendants(array((int)$archive->term_id)), true);
            $categories = array_values(array_filter($categories, function($t) use ($scope_ids) {return isset($scope_ids[(int)$t->term_id]);}));
        }
        $types = $this->type_facets($categories);
        $attributes = $this->attribute_facets();
        $brand_tax = $this->brand_taxonomy();
        $brands = $brand_tax ? get_terms(array('taxonomy'=>$brand_tax,'hide_empty'=>true,'orderby'=>'count','order'=>'DESC','number'=>0)) : array();
        if (is_wp_error($brands) || !is_array($brands)) $brands = array();
        if ($f['category'] && !in_array($f['category'], array_map(function($term){return $term->slug;}, $categories), true)) {
            $selected_term = $this->valid_category($f['category']);
            if ($selected_term && ($f['pet']==='' || $this->scoped_pet_categories(array($selected_term),$f['pet'])) && (!$archive || in_array((int)$selected_term->term_id, $this->category_descendants(array((int)$archive->term_id)), true))) $categories[] = $selected_term;
        }
        if ($brand_tax && $f['brand'] && !in_array($f['brand'],array_map(function($term){return (int)$term->term_id;},$brands),true)) {
            $selected_brand = get_term($f['brand'], $brand_tax);
            if ($selected_brand && !is_wp_error($selected_brand)) $brands[] = $selected_brand;
        }
        $pet_switch_context=$f;
        $pet_switch_context['category']='';
        $pet_switch_context['type']='';
        $pet_switch_context['brand']=0;
        $pet_switch_context['attrs']=array();
        $available_pet=$this->available_taxonomies($pet_switch_context,'pet')['product_cat'] ?? array();
        $available_cat=$this->available_taxonomies($f,'category')['product_cat'] ?? array();
        $available_type=$this->available_taxonomies($f,'type')['product_cat'] ?? array();
        $available_brand=$brand_tax ? ($this->available_taxonomies($f,'brand')[$brand_tax] ?? array()) : array();
        $available_attrs=array();
        foreach ($attributes as $taxonomy=>$facet) {
            $available_attrs[$taxonomy]=$this->available_taxonomies($f,'attr:'.$taxonomy)[$taxonomy] ?? array();
        }
        $visible_attributes=$this->eligible_attributes($f['pet'],$attributes,$available_attrs,$f['attrs']);
        $pet_ui=array(''=>$this->request_amazing_scope ? 'همه پیشنهادها' : ($tag_archive ? 'همه محصولات این برچسب' : 'همه محصولات'),'cat'=>'گربه 🐈','dogs'=>'سگ 🐕','bird'=>'پرنده 🐦','other'=>'سایر حیوانات 🐾');
        if ($archive) $pet_ui = array_filter($pet_ui, function($label,$pet) use($available_pet){ return $pet === '' || ($this->pet_category_ids($pet) && $this->category_available($available_pet,$this->pet_category_ids($pet))); }, ARRAY_FILTER_USE_BOTH);
        $pet_heading=array('cat'=>'انتخاب ویژه گربه','dogs'=>'انتخاب ویژه سگ','bird'=>'انتخاب ویژه پرنده','other'=>'انتخاب مخصوص سایر حیوانات');
        $pet_hints=array('cat'=>'سن، نوع غذا، طعم، برند و وزن', 'dogs'=>'سن، جثه، نوع غذا، وزن و برند', 'bird'=>'دسته‌بندی و ویژگی‌های ثبت‌شده برای پرندگان', 'other'=>'دسته‌بندی و ویژگی‌های واقعی سایر حیوانات');
        $q = $this->query($f,$per_page);
        $count = (int)$q->found_posts;
        $this->last_count = $count;
        $ids = array_values(array_map('absint',$q->posts));
        if ($ids && function_exists('_prime_post_caches')) _prime_post_caches($ids,true,true);
        $label = array('newest'=>'جدیدترین','bestselling'=>'پرفروش‌ترین','price_asc'=>'ارزان‌ترین','price_desc'=>'گران‌ترین','views'=>'پربازدیدترین');
        if ($this->request_amazing_scope && $this->amazing_source()['source']==='woodmart_special') $label['newest']='پیشنهادهای منتخب';
        $filter_count = (int)($f['pet']!=='') + (int)($f['type']!=='') + (int)$f['sale'] + (int)($f['category']!=='') + (int)($f['brand']>0) + (int)($f['min']!==null || $f['max']!==null) + count($f['attrs']);
        $o=$this->home->get_options();
        $clear_keys = array_fill_keys(array('pgg_shop_pet','pgg_shop_type','pgg_shop_cat','pgg_shop_brand','pgg_shop_min','pgg_shop_max','pgg_shop_sale','pgg_shop_sort','pgg_shop_q'), '');
        foreach ($attributes as $tax=>$item) $clear_keys['pgg_shop_attr_'.$tax]='';
        if ($f['q']!=='') $clear_keys['pgg_shop_q']=$f['q'];
        $clear_url=$archive_brand ? $this->shop_without_archive_brand_url(true) : $this->filter_url($clear_keys);
        if ($f['q']!=='') $clear_url=add_query_arg('pgg_shop_q',$f['q'],$clear_url);
        $selected = array();
        if ($f['q']!=='') $selected[] = array('name'=>'جست‌وجو: '.$f['q'], 'url'=>$this->filter_url(array('pgg_shop_q'=>'')));
        if ($f['pet']!=='') $selected[] = array('name'=>array('cat'=>'گربه','dogs'=>'سگ','bird'=>'پرنده','other'=>'سایر حیوانات')[$f['pet']], 'url'=>$this->filter_url(array('pgg_shop_pet'=>'')));
        if ($f['type']!=='' && isset($types[$f['type']])) $selected[] = array('name'=>$types[$f['type']]['label'],'url'=>$this->filter_url(array('pgg_shop_type'=>'')));
        if ($f['category']!=='') { $term=$this->valid_category($f['category']); if ($term) $selected[] = array('name'=>'دسته: '.$term->name,'url'=>$this->filter_url(array('pgg_shop_cat'=>''))); }
        if ($f['brand']) { $term=$brand_tax ? get_term($f['brand'],$brand_tax) : null; if ($term && !is_wp_error($term)) $selected[]=array('name'=>'برند: '.$term->name,'url'=>$archive_brand ? $this->shop_without_archive_brand_url(false) : $this->filter_url(array('pgg_shop_brand'=>''))); }
        if ($f['sale']) $selected[]=array('name'=>'فقط تخفیف‌دار','url'=>$this->filter_url(array('pgg_shop_sale'=>'')));
        if ($f['min']!==null || $f['max']!==null) $selected[]=array('name'=>'محدوده قیمت','url'=>$this->filter_url(array('pgg_shop_min'=>'','pgg_shop_max'=>'')));
        foreach ($f['attrs'] as $tax=>$slug) {
            $facet=$attributes[$tax] ?? null;
            if (!$facet) continue;
            foreach ($facet['terms'] as $term) if ($term->slug===$slug) { $selected[]=array('name'=>$facet['label'].': '.$term->name,'url'=>$this->filter_url(array('pgg_shop_attr_'.$tax=>''))); break; }
        }
        ob_start(); ?>
        <div class="pgg-home pgg-shop pgg-home--mobile-<?php echo (int)$o['mobile_cols']; ?>" dir="rtl" data-pgg-shop data-shop-base="<?php echo esc_attr($this->base_url()); ?>" data-shop-per-page="<?php echo (int)$per_page; ?>" data-shop-result-count="<?php echo (int)$count; ?>" data-shop-title="<?php echo esc_attr($title); ?>" data-shop-scope-tag="<?php echo esc_attr($tag_archive ? $tag_archive->slug : ''); ?>" data-shop-scope-amazing="<?php echo $this->request_amazing_scope ? '1' : '0'; ?>">
          <div class="pgg-home__wrap">
            <form class="pgg-shop__query-form" role="search" method="get" action="<?php echo esc_url($this->base_url()); ?>" data-pgg-shop-query-form>
              <label for="pgg-shop-query" class="pgg-shop__query-label">جست‌وجوی محصولات گوگولی</label>
              <?php
              // A regular GET form works when JS is blocked. Preserve active facets and
              // attribution without inventing or replacing the inbound utm_source.
              $query_params = wp_parse_url($this->filter_url(array('pgg_shop_q'=>'')),PHP_URL_QUERY);
              if ($query_params) { parse_str($query_params,$query_hidden); foreach ($query_hidden as $key=>$value) {
                  if (!is_scalar($value) || !preg_match('/^(?:pgg_shop_[a-z0-9_-]+|pgg_hb_(?:pet|scope)|utm_[a-z_]+|gclid)$/', (string)$key)) continue;
                  echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
              }}
              ?>
              <div class="pgg-shop__query-bar"><input type="search" id="pgg-shop-query" name="pgg_shop_q" value="<?php echo esc_attr($f['q']); ?>" placeholder="مثلاً جوسرا کت‌لوکس، رویال کنین یا SKU" autocomplete="off" aria-label="جست‌وجو بین محصولات فروشگاه"><button type="submit">جست‌وجو</button></div>
            </form>
            <header class="pgg-shop__hero"><div><span class="pgg-shop__eyebrow"><?php echo $this->request_amazing_scope ? '✨ شگفت‌انگیزهای گوگولی' : ($tag_archive ? ($tag_archive->slug === 'bulk' ? '⚖️ غذای فله‌ای گوگولی' : '🏷️ مجموعه محصولات گوگولی') : '🐾 خرید برای دوست‌های گوگولی'); ?></span><h1><?php echo esc_html($title); ?></h1><p><?php echo $this->request_amazing_scope ? 'محصولات منتخب بخش شگفت‌انگیز، فقط موجودها؛ فیلتر و مرتب‌سازی مخصوص همین پیشنهادها.' : ($tag_archive ? esc_html($tag_archive->description ?: 'فقط محصولات موجود دارای برچسب «'.$tag_archive->name.'»؛ فیلتر، مرتب‌سازی و جست‌وجو در همین مجموعه.') : 'غذا، تشویقی، اسباب‌بازی و اکسسوری؛ همه از محصولات موجود فروشگاه.'); ?></p></div><a class="pgg-shop__basket" href="<?php echo esc_url(wc_get_cart_url()); ?>">🛒 سبد خرید <span data-pgg-cart-count>۰</span></a></header>
            <nav class="pgg-shop__pet-pills" aria-label="انتخاب حیوان خانگی">
              <?php foreach ($pet_ui as $slug=>$name):
                $pet_ids=$slug ? $this->pet_category_ids($slug) : array();
                $enabled= $slug==='' ? true : ($pet_ids && $this->category_available($available_pet,$pet_ids));
                ?>
                <?php if ($enabled): ?><a href="<?php echo esc_url($this->pet_switch_url($slug,$f)); ?>" <?php if ($f['pet']===$slug) echo 'aria-current="true"'; ?>><?php echo esc_html($name); ?></a><?php endif; ?>
              <?php endforeach; ?>
            </nav>
            <?php if ($f['pet']!==''): ?><div class="pgg-shop__pet-guide"><strong><?php echo esc_html($pet_heading[$f['pet']]); ?></strong><span><?php echo esc_html($pet_hints[$f['pet']]); ?>؛ تنها گزینه‌های دارای محصول فعال هستند.</span></div><?php endif; ?>
            <div class="pgg-shop__type-strip" aria-label="دسترسی سریع به نوع کالا">
              <?php foreach ($types as $key=>$type):
                $enabled = $this->category_available($available_type,$type['ids']);
                if ($enabled): ?><a href="<?php echo esc_url($this->filter_url(array('pgg_shop_type'=>$f['type']===$key ? '' : $key))); ?>" <?php if ($f['type']===$key) echo 'aria-current="true"'; ?>><?php echo esc_html($type['icon'].' '.$type['label']); ?></a><?php endif;
              endforeach; ?>
              <a class="pgg-shop__sale-pill" href="<?php echo esc_url($this->filter_url(array('pgg_shop_sale'=>$f['sale'] ? '' : '1'))); ?>" <?php if ($f['sale']) echo 'aria-current="true"'; ?>>🔥 فقط تخفیف‌دار</a>
            </div>
            <div class="pgg-shop__ajax-announcer" role="status" aria-live="polite" aria-atomic="true" data-pgg-shop-status></div>
            <div class="pgg-shop__layout">
              <a class="pgg-shop__filters-toggle" href="#pgg-shop-filter-panel" role="button" data-pgg-shop-open-filters aria-controls="pgg-shop-filter-panel" aria-expanded="false">⚙ فیلتر محصولات <?php if ($filter_count) echo '('.esc_html(number_format_i18n($filter_count)).')'; ?></a>
              <aside class="pgg-shop__filters" id="pgg-shop-filter-panel" aria-label="فیلتر تخصصی محصولات" role="dialog" aria-modal="false">
                <form class="pgg-shop__filter-form" action="<?php echo esc_url($this->base_url()); ?>" method="get">
                  <div class="pgg-shop__filter-panel-head"><div><strong>فیلتر تخصصی</strong><small>انتخاب دقیق‌تر برای دوست گوگولی 🐾</small></div><a href="#pgg-shop-main" role="button" class="pgg-shop__filters-close" data-pgg-shop-close-filters aria-label="بستن فیلترها">×</a></div>
                  <?php if ($f['q']!==''): ?><div class="pgg-shop__search-facet-note"><strong>فیلترهای مرتبط با «<?php echo esc_html($f['q']); ?>»</strong><span>گزینه‌ها از محصولات همین جست‌وجو انتخاب شده‌اند و با فیلترهای شما به‌روز می‌شوند.</span></div><?php endif; ?>
                  <?php if ($f['q']!==''): ?><input type="hidden" name="pgg_shop_q" value="<?php echo esc_attr($f['q']); ?>"><?php endif; ?>
                  <?php if ($f['pet']!==''): ?><input type="hidden" name="pgg_shop_pet" value="<?php echo esc_attr($f['pet']); ?>"><?php endif; ?>
                  <?php if ($f['type']!==''): ?><input type="hidden" name="pgg_shop_type" value="<?php echo esc_attr($f['type']); ?>"><?php endif; ?>
                  <?php foreach (array('utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid') as $utm): $value=$this->get_filter($utm); if ($value==='') continue; ?><input type="hidden" name="<?php echo esc_attr($utm); ?>" value="<?php echo esc_attr(substr($value,0,150)); ?>"><?php endforeach; ?>
                  <?php if ($f['sort']!=='newest'): ?><input type="hidden" name="pgg_shop_sort" value="<?php echo esc_attr($f['sort']); ?>"><?php endif; ?>
                  <?php if ($f['pet']!==''): ?><div class="pgg-shop__facet-intro"><span aria-hidden="true">🎯</span><div><strong><?php echo esc_html($pet_heading[$f['pet']]); ?></strong><small><?php echo esc_html($pet_hints[$f['pet']]); ?></small></div></div><?php endif; ?>
                  <fieldset class="pgg-shop__filter-block"><legend><?php echo $f['pet']==='other' || $f['pet']==='bird' ? 'دسته‌بندی مرتبط' : 'دسته محصول'; ?></legend><label class="pgg-shop__filter-field"><span>دسته واقعی ووکامرس</span><select name="pgg_shop_cat"><option value="">همه دسته‌بندی‌ها</option><?php foreach ($categories as $term): $enabled=$this->category_available($available_cat,array($term->term_id)); if (!$enabled && $f['category']!==$term->slug) continue; ?><option value="<?php echo esc_attr($term->slug); ?>" <?php selected($f['category'],$term->slug); ?>><?php echo esc_html($term->name); ?></option><?php endforeach; ?></select></label></fieldset>
                  <?php if ($types): ?><fieldset class="pgg-shop__filter-block"><legend>نوع غذا یا محصول</legend><label class="pgg-shop__filter-field"><span>انتخاب گروه کالا</span><select name="pgg_shop_type"><option value="">همه گروه‌ها</option><?php foreach ($types as $type_key=>$type): $enabled=$this->category_available($available_type,$type['ids']); if (!$enabled && $f['type']!==$type_key) continue; ?><option value="<?php echo esc_attr($type_key); ?>" <?php selected($f['type'],$type_key); ?>><?php echo esc_html($type['label']); ?></option><?php endforeach; ?></select></label></fieldset><?php endif; ?>
                  <?php
                    // Present pet-specific attributes in a useful order instead of exposing irrelevant controls.
                    $attribute_fields = function($wanted) use ($visible_attributes,$available_attrs,$f) {
                        foreach ($visible_attributes as $tax=>$attr) {
                            $role=$this->attribute_role($attr);
                            if ($wanted!==$role) continue;
                            $enabled_terms=$available_attrs[$tax] ?? array();
                            ?>
                            <fieldset class="pgg-shop__filter-block" data-pgg-attribute-role="<?php echo esc_attr($role); ?>"><legend><?php echo esc_html($attr['label']); ?></legend><label class="pgg-shop__filter-field"><span>انتخاب <?php echo esc_html($attr['label']); ?></span><select name="<?php echo esc_attr('pgg_shop_attr_'.$tax); ?>"><option value="">همه گزینه‌ها</option><?php foreach($attr['terms'] as $term): $enabled=isset($enabled_terms[(int)$term->term_id]); if (!$enabled && ($f['attrs'][$tax] ?? '')!==$term->slug) continue; ?><option value="<?php echo esc_attr($term->slug); ?>" <?php selected($f['attrs'][$tax] ?? '', $term->slug); ?>><?php echo esc_html($term->name); ?></option><?php endforeach; ?></select></label></fieldset>
                            <?php
                        }
                    };
                  ?>
                  <?php if ($f['pet']==='cat'): $attribute_fields('food'); $attribute_fields('age'); $attribute_fields('flavor'); endif; ?>
                  <?php if ($f['pet']==='dogs'): $attribute_fields('food'); $attribute_fields('age'); $attribute_fields('size'); endif; ?>
                  <?php if ($brands && !$archive_brand): ?><fieldset class="pgg-shop__filter-block"><legend>برند محصول</legend><label class="pgg-shop__filter-field"><span>برند موردنظر</span><select name="pgg_shop_brand"><option value="">همه برندها</option><?php foreach ($brands as $brand): $enabled=isset($available_brand[(int)$brand->term_id]); if (!$enabled && (int)$f['brand']!==(int)$brand->term_id) continue; ?><option value="<?php echo (int)$brand->term_id; ?>" <?php selected((int)$f['brand'],(int)$brand->term_id); ?>><?php echo esc_html($brand->name); ?></option><?php endforeach; ?></select></label></fieldset><?php endif; ?>
                  <?php if ($f['pet']==='cat' || $f['pet']==='dogs'): $attribute_fields('weight'); endif; ?>
                  <?php foreach ($visible_attributes as $tax=>$attr):
                    $role=$this->attribute_role($attr);
                    if (($f['pet']==='cat' && in_array($role,array('food','age','flavor','weight'),true)) || ($f['pet']==='dogs' && in_array($role,array('food','age','size','weight'),true))) continue;
                    // Pet modes show only their relevant facets, unless a previously
                    // selected field must stay visible so it can be removed.
                    if ($f['q']==='' && $f['pet']==='cat' && empty($f['attrs'][$tax])) continue;
                    if ($f['q']==='' && $f['pet']==='dogs' && empty($f['attrs'][$tax])) continue;
                    $enabled_terms=$available_attrs[$tax] ?? array(); ?>
                    <fieldset class="pgg-shop__filter-block" data-pgg-attribute-role="<?php echo esc_attr($role); ?>"><legend><?php echo esc_html($attr['label']); ?></legend><label class="pgg-shop__filter-field"><span>انتخاب <?php echo esc_html($attr['label']); ?></span><select name="<?php echo esc_attr('pgg_shop_attr_'.$tax); ?>"><option value="">همه گزینه‌ها</option><?php foreach($attr['terms'] as $term): $enabled=isset($enabled_terms[(int)$term->term_id]); if (!$enabled && ($f['attrs'][$tax] ?? '')!==$term->slug) continue; ?><option value="<?php echo esc_attr($term->slug); ?>" <?php selected($f['attrs'][$tax] ?? '', $term->slug); ?>><?php echo esc_html($term->name); ?></option><?php endforeach; ?></select></label></fieldset>
                  <?php endforeach; ?>
                  <fieldset class="pgg-shop__filter-block"><legend>قیمت محصول</legend><div class="pgg-shop__price-fields"><label class="pgg-shop__filter-field"><span>از مبلغ</span><input name="pgg_shop_min" type="text" inputmode="numeric" autocomplete="off" data-pgg-price-input aria-label="حداقل قیمت محصول" placeholder="حداقل" value="<?php echo esc_attr($f['min'] === null ? '' : number_format((float)$f['min'], 0, '.', ',')); ?>"></label><label class="pgg-shop__filter-field"><span>تا مبلغ</span><input name="pgg_shop_max" type="text" inputmode="numeric" autocomplete="off" data-pgg-price-input aria-label="حداکثر قیمت محصول" placeholder="حداکثر" value="<?php echo esc_attr($f['max'] === null ? '' : number_format((float)$f['max'], 0, '.', ',')); ?>"></label></div><small>مبلغ به تومان است؛ اعداد هنگام تایپ هر سه رقم جدا می‌شوند.</small></fieldset>
                  <fieldset class="pgg-shop__filter-block"><legend>تخفیف و موجودی</legend><label class="pgg-shop__switch"><input type="checkbox" name="pgg_shop_sale" value="1" <?php if ($f['sale']) echo 'checked'; ?>><span>فقط کالاهای تخفیف‌دار</span></label><div class="pgg-shop__stock-note">✓ فقط محصولات موجود و قابل نمایش در فروشگاه</div></fieldset>
                  <div class="pgg-shop__filter-actions"><button type="submit">نمایش محصولات</button><a href="<?php echo esc_url($clear_url); ?>"><?php echo $f['q']!=='' ? 'حذف فیلترها و حفظ جست‌وجو' : 'حذف همه فیلترها'; ?></a></div>
                </form>
              </aside>
              <a class="pgg-shop__filter-backdrop" href="#pgg-shop-main" data-pgg-shop-close-filters tabindex="-1" aria-label="بستن فیلتر محصولات"></a>
              <div class="pgg-shop__main" id="pgg-shop-main" role="region" aria-label="نتایج محصولات">
                <div class="pgg-shop__sort-header"><p><strong><?php echo esc_html(number_format_i18n($count)); ?></strong> محصول موجود</p><span>مرتب‌سازی:</span></div>
                <nav class="pgg-shop__sort" aria-label="مرتب‌سازی محصولات">
                  <?php foreach ($label as $key=>$name): ?><a href="<?php echo esc_url($this->filter_url(array('pgg_shop_sort'=>$key==='newest'?'':$key))); ?>" <?php if($f['sort']===$key) echo 'aria-current="true"'; ?>><?php echo esc_html($name); ?></a><?php endforeach; ?>
                </nav>
                <?php if ($selected): ?><div class="pgg-shop__active-filters" aria-label="فیلترهای انتخاب‌شده"><span>انتخاب‌های شما:</span><?php foreach($selected as $chip): ?><a href="<?php echo esc_url($chip['url']); ?>" aria-label="حذف فیلتر <?php echo esc_attr($chip['name']); ?>"><?php echo esc_html($chip['name']); ?> <span aria-hidden="true">×</span></a><?php endforeach; ?><a class="pgg-shop__clear" href="<?php echo esc_url($clear_url); ?>">حذف همه</a></div><?php endif; ?>
            <div class="pgg-shop__results" id="pgg-shop-products" data-pgg-product-results>
              <?php if (!$ids): ?><div class="pgg-shop__empty" role="status"><strong>محصول موجودی برای این فیلتر پیدا نشد.</strong><p>فیلترها را تغییر بده یا انتخاب‌ها را پاک کن.</p><a href="<?php echo esc_url($clear_url); ?>"><?php echo $this->request_amazing_scope ? 'مشاهده همه پیشنهادها' : 'نمایش نتایج بدون فیلتر'; ?></a></div>
              <?php else: ?><div class="pgg-home__product-grid">
                <?php foreach ($ids as $id) { $product=wc_get_product($id); if($product && $product->is_visible() && $product->get_stock_status()==='instock' && $product->is_in_stock()) $this->home->product_card($product); } ?>
              </div><?php endif; ?>
            </div>
            <?php if ($q->max_num_pages > 1): ?>
              <nav class="pgg-shop__pages" aria-label="صفحه‌بندی محصولات">
              <?php
              $page_base = $this->filter_url(array());
              $pages = paginate_links(array('base'=>add_query_arg('pgg_page','%#%',$page_base),'format'=>'','current'=>$f['page'],'total'=>(int)$q->max_num_pages,'type'=>'array','prev_text'=>'صفحه قبل','next_text'=>'صفحه بعد','mid_size'=>1,'end_size'=>1));
              if (is_array($pages)) foreach($pages as $link) echo wp_kses_post($link);
              ?>
              </nav>
            <?php endif; ?>
            <?php
              // Relevant items from the SAME real category only. Exclude visible cards.
              if ($archive && $f['page'] === 1 && $count > count($ids) && !$f['q']) {
                  $related_query = new WP_Query(array(
                      'post_type'=>'product','post_status'=>'publish','posts_per_page'=>4,
                      'post__not_in'=>$ids ?: array(0),'no_found_rows'=>true,'fields'=>'ids',
                      'orderby'=>'date','order'=>'DESC',
                      'tax_query'=>array('relation'=>'AND',
                          array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array((int)$archive->term_id),'include_children'=>true),
                          array('taxonomy'=>'product_visibility','field'=>'name','terms'=>array('exclude-from-catalog'),'operator'=>'NOT IN')),
                      'meta_query'=>array(array('key'=>'_stock_status','value'=>'instock','compare'=>'=')),
                  ));
                  $related_ids = array_values(array_map('absint',$related_query->posts));
                  if ($related_ids) { ?>
                    <section class="pgg-shop__related" aria-label="محصولات مرتبط با این دسته">
                      <div class="pgg-shop__related-head"><h2>پیشنهادهای مرتبط با <?php echo esc_html($archive->name); ?></h2><span>از همین دسته‌بندی</span></div>
                      <div class="pgg-home__product-grid">
                      <?php foreach ($related_ids as $related_id) {
                          $related_product = wc_get_product($related_id);
                          if ($related_product && $related_product->is_visible() && $related_product->is_in_stock()) $this->home->product_card($related_product);
                      } ?>
                      </div>
                    </section>
                  <?php }
                  wp_reset_postdata();
              }
            ?>
              </div>
            </div>
          </div>
        </div>
        <?php
        wp_reset_postdata();
        $output=ob_get_clean();
        $this->request_tag_slug=$previous_tag_slug;
        return $output;
    }
}
