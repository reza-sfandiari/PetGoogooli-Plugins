<?php
if (!defined('ABSPATH')) { exit; }
/**
 * Embedded discovery shop for Petgoogooli Home Builder.
 * Formerly provided by Pet Googooli Dynamic, now shipped entirely inside Home Builder.
 * WP shortcodes, REST endpoints, Ajax, assets and page all live here.
 */
final class PGG_Home_Discovery {
    const VERSION = '2.7.80';
    // Reset requires a fresh, one-time token fetched after explicit user confirmation.
    const SHOPPING_RESET_ENABLED = true;
    const PAGE_OPTION = 'pgg_home_discovery_page_id';

    public static function boot() {
        // Do not override the older native [pet_googooli_landing] shortcode.
        add_action('init', array(__CLASS__, 'register_shortcodes'), 99);
        add_action('admin_init', array(__CLASS__, 'maybe_create_page'));
        add_action('wp_footer', array(__CLASS__, 'floating_entry'), 25);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'floating_assets'));
        // Handles HTML widget iframe content still pointing to the removed standalone plugin.
        add_filter('elementor/widget/render_content', array(__CLASS__, 'replace_legacy_iframe'), 20, 2);
        add_filter('the_content', array(__CLASS__, 'replace_legacy_iframe'), 30, 1);
    }

    public static function register_shortcodes() {
        add_shortcode('pgg_dynamic_iframe', array(__CLASS__, 'iframe'));
        add_shortcode('pgg_discovery', array(__CLASS__, 'iframe'));
    }

    public static function frame_url() {
        return add_query_arg('v', self::VERSION, plugins_url('assets/discovery/landing.html', dirname(__DIR__) . '/pgg-home-builder.php'));
    }

    public static function iframe() {
        $html = '<iframe title="پت گوگولی — خرید تعاملی" src="' . esc_url(self::frame_url()) . '" style="width:100%;min-height:690px;height:85vh;border:0;display:block;border-radius:18px" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
        // WooCommerce cart fragments update the header after an explicitly confirmed reset.
        $html .= '<script>(function(){if(window.__pggDiscoveryCartListener)return;window.__pggDiscoveryCartListener=true;window.addEventListener("message",function(e){if(e.origin!==location.origin||!e.data||e.data.type!=="pgg-home-discovery-cart-cleared")return;if(window.jQuery){window.jQuery(document.body).trigger("wc_fragment_refresh")}window.dispatchEvent(new Event("pgg:cart-updated"));});})();</script>';
        return $html;
    }

    public static function page_id() {
        $id=absint(get_option(self::PAGE_OPTION, 0));
        if ($id && get_post_status($id)==='publish') return $id;
        // Reuse the original Dynamic page without changing its Elementor or shortcode content.
        $old=absint(get_option('pgg_dynamic_landing_page_id', 0));
        if ($old && get_post_status($old)==='publish') return $old;
        $found=get_page_by_path('pgg-discover', OBJECT, 'page');
        return ($found && $found->post_status==='publish') ? (int)$found->ID : 0;
    }

    public static function ensure_page() {
        $id=self::page_id();
        if ($id) { update_option(self::PAGE_OPTION,$id,false); return $id; }
        // Do not overwrite an existing draft or user-authored page.
        $existing=get_page_by_path('pgg-discover', OBJECT, 'page');
        if ($existing && $existing->post_status!=='trash') { update_option(self::PAGE_OPTION,(int)$existing->ID,false); return (int)$existing->ID; }
        $id=wp_insert_post(array(
            'post_title'=>'شروع خرید از پت گوگولی',
            'post_name'=>'pgg-discover',
            'post_content'=>'[pgg_dynamic_iframe]',
            'post_status'=>'publish',
            'post_type'=>'page',
            'post_author'=>get_current_user_id() ?: 1,
        ),true);
        if (is_wp_error($id) || !$id) return 0;
        update_option(self::PAGE_OPTION,(int)$id,false);
        return (int)$id;
    }
    public static function maybe_create_page() {
        if (!current_user_can('manage_options')) return;
        if (self::page_id()) return;
        self::ensure_page();
    }
    private static function should_show_entry() {
        // Exclude checkout/account pages to avoid accidental resets during payment.
        if (is_admin() || is_feed() || wp_doing_ajax()) return false;
        if (function_exists('is_checkout') && is_checkout()) return false;
        if (function_exists('is_account_page') && is_account_page()) return false;
        $id=self::page_id();
        if ($id && is_page($id)) return false;
        if (class_exists('PGG_Home_Builder')) {
            $o=PGG_Home_Builder::instance()->get_options();
            // Cart restart is an independent cart action.  Do not tie it to the
            // optional discovery entry switch (often off in production).
            $cart_page = !empty($GLOBALS['pgg_home_cart_shortcode_rendered'])
                || (function_exists('is_cart') && is_cart());
            if (!$cart_page && empty($o['discovery_entry_enabled'])) return false;
        }
        return true;
    }
    public static function floating_entry() {
        if (!self::should_show_entry()) return;
        // Do not embed a nonce/token in cacheable page HTML. The button is
        // enabled by its JS only after the handler is attached. No JS = no
        // destructive request and no misleading navigation.
        $token_url = rest_url('pgg-home/v1/discovery/shopping-reset-token');
        $ajax_url  = admin_url('admin-ajax.php');
        $home_url  = home_url('/');
        // Critical UI CSS is printed adjacent to the actual button because
        // Perfmatters/Elementor may omit or delay unused plugin styles on cart.
        // Keep the normal enqueued stylesheet too (other pages + editor).
        $critical_css = dirname(__DIR__) . '/assets/discovery/floating-entry.css';
        if (is_readable($critical_css)) {
            echo '<style id="pgg-home-floating-restart-critical-css">';
            readfile($critical_css); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_readfile
            echo '</style>';
        }
        echo '<div id="pgg-restart-controls"><button type="button" class="pgg-dynamic-floating-entry pgg-restart--docked" data-pgg-discovery-reset'
            . ' data-pgg-reset-token-url="' . esc_url($token_url) . '"'
            . ' data-pgg-reset-ajax-url="' . esc_url($ajax_url) . '"'
            . ' data-pgg-reset-home-url="' . esc_url($home_url) . '"'
            . ' disabled aria-label="نمایش دکمه شروع دوباره" aria-expanded="false" title="شروع دوباره"'
            . ' data-pgg-reset-expanded-label="شروع دوباره، خالی کردن سبد خرید و بازگشت به صفحه اصلی"'
            . '><span aria-hidden="true"><svg class="pgg-restart-glyph" width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><ellipse cx="5" cy="10" rx="2.1" ry="2.7" transform="rotate(-22 5 10)"/><ellipse cx="9.4" cy="6.5" rx="2" ry="2.8"/><ellipse cx="14.6" cy="6.5" rx="2" ry="2.8"/><ellipse cx="19" cy="10" rx="2.1" ry="2.7" transform="rotate(22 19 10)"/><path d="M12 12c-2 0-2.6 1.7-4.8 3.5-1.7 1.4-1.3 4.4 1.2 4.4 1.2 0 2.4-.7 3.6-.7s2.4.7 3.6.7c2.5 0 2.9-3 1.2-4.4C14.6 13.7 14 12 12 12Z"/></svg></span>'
            . '<span data-pgg-reset-label>شروع دوباره</span></button><button type="button" class="pgg-restart-close" data-pgg-restart-close aria-label="جمع‌کردن دکمه شروع دوباره" title="جمع‌کردن" hidden>×</button></div>';
    }
    public static function floating_assets() {
        if (!self::should_show_entry()) return;
        wp_enqueue_style('pgg-home-discovery-entry', plugins_url('assets/discovery/floating-entry.css', dirname(__DIR__) . '/pgg-home-builder.php'),array(),PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-home-floating-restart', plugins_url('assets/discovery/floating-restart.js', dirname(__DIR__) . '/pgg-home-builder.php'), array(), PGG_Home_Builder::VERSION, true);
    }
    public static function replace_legacy_iframe($html, $widget=null) {
        if (!is_string($html) || strpos($html, 'pet-googooli-dynamic/landing.html') === false) return $html;
        $pattern = "~https?://[^\"'<>\\s]*/wp-content/plugins/pet-googooli-dynamic/landing\\.html(?:\\?[^\"'<>\\s]*)?~i";
        return preg_replace($pattern, esc_url(self::frame_url()), $html);
    }
}

/**
 * Browser-requested, cryptographically strong and single-use reset token.
 * Do not tie a guest WordPress nonce to a WooCommerce session customer ID:
 * a fresh/restored guest session may change between the GET and POST requests.
 * Neither token nor cart data is stored in page-cacheable HTML.
 */
function pgg_home_discovery_session_nonce() {
    $token = wp_generate_password(48, false, false);
    set_transient('pgg_hb_reset_' . hash('sha256', $token), '1', 3 * MINUTE_IN_SECONDS);
    return $token;
}
add_action('rest_api_init', static function () {
    register_rest_route('pgg-home/v1', '/discovery/shopping-reset-token', array(
        'methods'=>'GET', 'permission_callback'=>'__return_true',
        'callback'=>static function () {
            nocache_headers();
            if (!PGG_Home_Discovery::SHOPPING_RESET_ENABLED) {
                return new WP_Error('pgg_reset_disabled','شروع دوباره خرید فعلاً غیرفعال است.',array('status'=>403));
            }
            if (!function_exists('WC') || !function_exists('wc_load_cart')) {
                return new WP_Error('cart_unavailable','سبد ووکامرس در دسترس نیست',array('status'=>503));
            }
            // Retain the existing "nonce" name for the standalone discovery iframe.
            return rest_ensure_response(array('nonce'=>pgg_home_discovery_session_nonce()));
        },
    ));
});
add_action('wp_ajax_pgg_home_discovery_clear_cart', 'pgg_home_discovery_clear_cart');
add_action('wp_ajax_nopriv_pgg_home_discovery_clear_cart', 'pgg_home_discovery_clear_cart');
function pgg_home_discovery_clear_cart() {
    nocache_headers();
    // Block stale clients and direct requests too; never empty a cart while disabled.
    if (!PGG_Home_Discovery::SHOPPING_RESET_ENABLED) {
        wp_send_json_error(array('message'=>'شروع دوباره خرید فعلاً غیرفعال است؛ سبد شما محفوظ است.'), 403);
        return;
    }
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        wp_send_json_error(array('message'=>'روش نامعتبر'), 405);
    }
    // Defense in depth: browsers must not make this cross-site POST.
    $fetch_site = isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? (string)$_SERVER['HTTP_SEC_FETCH_SITE'] : '';
    if ($fetch_site !== '' && $fetch_site !== 'same-origin' && $fetch_site !== 'none') {
        wp_send_json_error(array('message'=>'درخواست از دامنه نامعتبر است'), 403);
    }
    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $origin = (string)$_SERVER['HTTP_ORIGIN'];
        $origin_host = wp_parse_url($origin, PHP_URL_HOST);
        $site_host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        $origin_port = wp_parse_url($origin, PHP_URL_PORT);
        $site_port = wp_parse_url(home_url('/'), PHP_URL_PORT);
        if (!$origin_host || !$site_host || strtolower($origin_host) !== strtolower($site_host)
            || (int)$origin_port !== (int)$site_port) {
            wp_send_json_error(array('message'=>'درخواست از دامنه نامعتبر است'), 403);
        }
    }
    $token = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? (string)wp_unslash($_POST['nonce']) : '';
    if (!preg_match('/^[A-Za-z0-9]{48}$/D', $token)) {
        wp_send_json_error(array('message'=>'مجوز شروع خرید نامعتبر است؛ دوباره تلاش کنید'), 403);
    }
    $key = 'pgg_hb_reset_' . hash('sha256', $token);
    if (get_transient($key) !== '1') {
        wp_send_json_error(array('message'=>'مجوز شروع خرید منقضی شده؛ دوباره تلاش کنید'), 403);
    }
    // Single use, including when WooCommerce rejects the actual reset.
    delete_transient($key);
    if (!function_exists('WC') || !function_exists('wc_load_cart')) {
        wp_send_json_error(array('message'=>'ووکامرس در دسترس نیست'), 503);
    }
    if (!WC()->cart) wc_load_cart();
    if (!WC()->cart) wp_send_json_error(array('message'=>'سبد در دسترس نیست'), 503);
    WC()->cart->empty_cart();
    if (!WC()->cart->is_empty()) {
        wp_send_json_error(array('message'=>'سبد خرید خالی نشد؛ دوباره تلاش کنید'), 500);
    }
    wp_send_json_success(array('message'=>'سبد خرید خالی شد'));
}


/** Indexed catalog: calculated once per group/subcategory, NOT once per sort, filter or visitor. */
function pgg_home_discovery_catalog($group, $category_id, $sort, $discount, $expiry_filter, $expiry_month) {
    $revision = (int)get_option('pgg_home_product_revision',0);
    $key = 'pgg_hb_discover_v116_'.md5(wp_json_encode(array($group,$category_id,wp_date('Y-m'))));
    $cached = get_transient($key);
    if (!is_array($cached) || !isset($cached['revision'], $cached['items'])
        || (int)$cached['revision'] !== $revision || !is_array($cached['items'])) {
    $tax_query = array('relation' => 'AND');
    $base = array();
    if ($group === 'campaign') {
        $term = get_term_by('slug', 'googooli-campaign', 'product_tag');
        if (!$term) { $term = get_term_by('name', 'کمپین گوگولی', 'product_tag'); }
        if (!$term) { return array(); }
        $tax_query[] = array('taxonomy'=>'product_tag','field'=>'term_id','terms'=>array($term->term_id));
    } elseif ($group === 'toys') {
        $roots = get_terms(array('taxonomy'=>'product_cat','slug'=>array('cat-toys','dog-toys'),'hide_empty'=>false));
        if (is_wp_error($roots) || !$roots) { return array(); }
        $base = array_map('intval', wp_list_pluck($roots,'term_id'));
        $tax_query[] = array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$base,'include_children'=>true);
    } else {
        $map = array('cat'=>17,'dog'=>15,'bird'=>18,'rodents'=>2111);
        $base = array($map[$group]);
        $tax_query[] = array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$base,'include_children'=>true);
    }
    if ($category_id) {
        $t = get_term($category_id, 'product_cat');
        if (!$t || is_wp_error($t)) { return new WP_Error('invalid_category','دسته‌بندی نامعتبر است.',array('status'=>400)); }
        $allowed = $group === 'campaign';
        foreach ($base as $root) {
            if ($category_id === $root || term_is_ancestor_of($root,$category_id,'product_cat')) { $allowed=true; break; }
        }
        if (!$allowed) { return new WP_Error('invalid_category','دسته‌بندی خارج از گروه انتخابی است.',array('status'=>400)); }
        $tax_query[] = array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array($category_id),'include_children'=>true);
    }
    // One rebuild across groups: concurrent cold requests fail fast instead of
    // multiplying a whole-catalog scan by the number of visitors.
    $lease = PGG_Home_Work_Lock::acquire('discovery-index', 120);
    if (!$lease) return new WP_Error('catalog_busy', 'فهرست محصولات در حال به‌روزرسانی است؛ چند لحظه دیگر دوباره تلاش کنید.', array('status'=>503));
    try {
    // Another worker may have filled the cache between our read and acquisition.
    $ready = get_transient($key);
    if (is_array($ready) && isset($ready['revision'], $ready['items'])
        && (int)$ready['revision'] === $revision && is_array($ready['items'])) {
        return pgg_home_discovery_catalog($group, $category_id, $sort, $discount, $expiry_filter, $expiry_month);
    }
    $today = wp_date('Y-m');
    $out = array();
    $batch_page = 1;
    do {
    // WP_Query primes post/meta/term caches in batches; no per-product SQL
    // for expiry terms and no unbounded product-object array.
    $batch = new WP_Query(array('post_type'=>'product','post_status'=>'publish',
        'posts_per_page'=>200,'paged'=>$batch_page,'tax_query'=>$tax_query,
        'orderby'=>array('date'=>'DESC','ID'=>'DESC'),'no_found_rows'=>true,
        'update_post_meta_cache'=>true,'update_post_term_cache'=>true));
    foreach ($batch->posts as $post) {
        $id = (int)$post->ID;
        $p = wc_get_product($id);
        if (!$p || !$p->is_visible() || !$p->is_in_stock()) { continue; }
        $expiry = '';
        $ts = get_the_terms($id,'pa_expired');
        if (is_array($ts)) {
            foreach ($ts as $expiry_term) {
                $slug = $expiry_term->slug;
                if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$slug) && ($expiry === '' || strcmp($slug,$expiry)<0)) { $expiry=$slug; }
            }
        }
        $months = $expiry !== '' ? (((int)substr($expiry,0,4)-(int)substr($today,0,4))*12 + (int)substr($expiry,5,2)-(int)substr($today,5,2)) : null;
        // Never promote an expired dated product as an in-stock discovery suggestion.
        if ($months !== null && $months < 0) { continue; }
        $regular=(float)$p->get_regular_price(); $sale=(float)$p->get_sale_price();
        $percent=($p->is_on_sale() && $regular>0 && $sale>0) ? max(0,round((1-$sale/$regular)*100)) : 0;
        $out[] = array('id'=>(int)$id,'stock'=>$p->is_in_stock()?1:0,'date'=>get_post_time('U',true,$id),'expiry'=>$expiry,'discount'=>$percent,'sales'=>(int)$p->get_total_sales(),'price'=>(float)$p->get_price(),'months'=>$months,'on_sale'=>$p->is_on_sale()?1:0);
    }
    $batch_page++;
    } while (count($batch->posts) === 200);
    // Refresh the request-local option cache before checking concurrent edits.
    wp_cache_delete('pgg_home_product_revision', 'options');
    // Do not publish an index built across an observed inventory update.
    if ((int)get_option('pgg_home_product_revision',0) !== $revision) {
        return new WP_Error('catalog_changed', 'موجودی به‌روز شد؛ دوباره تلاش کنید.', array('status'=>503));
    }
    set_transient($key,array('revision'=>$revision,'items'=>$out),20 * MINUTE_IN_SECONDS);
    } finally { PGG_Home_Work_Lock::release($lease); }
    } else { $out=$cached['items']; }
    // A single base index per category: changing sort or filters does not re-scan WooCommerce.
    $out=array_values(array_filter($out,static function($p) use($sort,$discount,$expiry_filter,$expiry_month) {
        if ($discount && !$p['on_sale']) { return false; }
        if ($expiry_month && $p['expiry']!==$expiry_month) { return false; }
        if ($expiry_filter==='near' && ($p['months']===null || $p['months']<0 || $p['months']>3)) { return false; }
        if ($expiry_filter==='long' && ($p['months']===null || $p['months']<6)) { return false; }
        if ($sort==='expiry' && ($p['expiry']==='' || $p['months']<0)) { return false; }
        return true;
    }));
    // Sort baseline independent of visitor seed; stable tie-break by ID.
    usort($out,static function($a,$b) use($sort) {
        if ($a['stock'] !== $b['stock']) { return $b['stock'] <=> $a['stock']; }
        if ($sort==='discount' && $a['discount']!==$b['discount']) { return $b['discount'] <=> $a['discount']; }
        if ($sort==='expiry' && $a['expiry']!==$b['expiry']) { return strcmp($a['expiry'],$b['expiry']); }
        if ($sort==='popular' && $a['sales']!==$b['sales']) { return $b['sales'] <=> $a['sales']; }
        if ($sort==='price_asc' && $a['price']!==$b['price']) { return $a['price'] <=> $b['price']; }
        if ($sort==='price_desc' && $a['price']!==$b['price']) { return $b['price'] <=> $a['price']; }
        if ($sort==='variety') { return $a['id'] <=> $b['id']; }
        if ($a['date'] !== $b['date']) { return $b['date'] <=> $a['date']; }
        return $b['id'] <=> $a['id'];
    });
    return $out;
}

add_action('rest_api_init',function() {
    register_rest_route('pgg-home/v1','/discovery/products',array(
        'methods'=>'GET','permission_callback'=>'__return_true',
        'callback'=>function($request) {
            if (!function_exists('wc_get_product')) { return new WP_Error('woocommerce_missing','WooCommerce غیرفعال است.',array('status'=>503)); }
            $group=sanitize_key((string)$request->get_param('group'));
            if (!in_array($group,array('cat','dog','bird','rodents','toys','campaign'),true)) { return new WP_Error('invalid_group','گروه نامعتبر است.',array('status'=>400)); }
            $category_id=absint($request->get_param('category_id'));
            $sort=sanitize_key((string)($request->get_param('sort') ?: 'newest'));
            if (!in_array($sort,array('newest','discount','expiry','popular','price_asc','price_desc','variety'),true)) { $sort='newest'; }
            $discount=rest_sanitize_boolean($request->get_param('discount'));
            $expiry_filter=sanitize_key((string)($request->get_param('expiry_filter') ?: 'all'));
            if (!in_array($expiry_filter,array('all','near','long'),true)) { $expiry_filter='all'; }
            $expiry_month=sanitize_text_field((string)($request->get_param('expiry_month') ?: ''));
            if ($expiry_month && !preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$expiry_month)) { return new WP_Error('invalid_month','ماه نامعتبر است.',array('status'=>400)); }
            $page=max(1,min(9999,absint($request->get_param('page') ?: 1)));
            $per_page=max(1,min(36,absint($request->get_param('per_page') ?: 24)));
            $seed=max(0,min(2147483647,absint($request->get_param('seed') ?: 0)));
            $entries=pgg_home_discovery_catalog($group,$category_id,$sort,$discount,$expiry_filter,$expiry_month);
            if (is_wp_error($entries)) { return $entries; }
            if ($sort==='variety' && $seed) {
                usort($entries,static function($a,$b) use($seed) {
                    if ($a['stock']!==$b['stock']) { return $b['stock'] <=> $a['stock']; }
                    // Pseudorandom but deterministic within a new shopping session.
                    $ha=sprintf('%u',crc32($seed.':'.$a['id']));
                    $hb=sprintf('%u',crc32($seed.':'.$b['id']));
                    $cmp=strcmp(str_pad($ha,10,'0',STR_PAD_LEFT),str_pad($hb,10,'0',STR_PAD_LEFT));
                    return $cmp ?: ($a['id'] <=> $b['id']);
                });
            }
            $total=count($entries);
            $slice=array_slice($entries,($page-1)*$per_page,$per_page);
            $unit=get_woocommerce_currency()==='IRT'?'تومان':(get_woocommerce_currency()==='IRR'?'ریال':get_woocommerce_currency());
            $products=array();
            $this_month=wp_date('Y-m');
            foreach($slice as $entry) {
                $id=$entry['id']; $p=wc_get_product($id); if (!$p || !$p->is_visible() || !$p->is_in_stock()) { continue; }
                $img=$p->get_image_id(); $expiry=$entry['expiry'];
                $months=$expiry!==''?(((int)substr($expiry,0,4)-(int)substr($this_month,0,4))*12+(int)substr($expiry,5,2)-(int)substr($this_month,5,2)):null;
                $cats=wp_get_post_terms($id,'product_cat',array('fields'=>'names'));
                $brands=array();
                foreach(array('product_brand','pa_brand','pwb-brand','yith_product_brand') as $tx) {
                    if (taxonomy_exists($tx)) { $bs=wp_get_post_terms($id,$tx,array('fields'=>'names')); if (!is_wp_error($bs)) { $brands=array_merge($brands,$bs); } }
                }
                $tags=wp_get_post_terms($id,'product_tag',array('fields'=>'names'));
                $regular=$p->get_regular_price();$price=$p->get_price();
                $sale=$p->is_on_sale() && $regular!=='' && $price!=='' && (float)$regular>(float)$price;
                $can_add=$p->is_type('simple') && $p->is_purchasable() && $p->is_in_stock();
                $products[]=array('id'=>(int)$id,'name'=>$p->get_name(),'url'=>get_permalink($id),
                    'image'=>$img?wp_get_attachment_image_url($img,'woocommerce_thumbnail'):'',
                    'categories'=>is_wp_error($cats)?array():array_values($cats),'brands'=>array_values(array_unique($brands)),
                    'tags'=>is_wp_error($tags)?array():array_values($tags),
                    'regular_price_text'=>$sale?number_format((float)$regular).' '.$unit:'',
                    'sale_price_text'=>$sale?number_format((float)$price).' '.$unit:'',
                    'price_text'=>$price!==''?number_format((float)$price).' '.$unit:'برای اطلاع از قیمت مراجعه کنید',
                    'in_stock'=>$p->is_in_stock(),'on_sale'=>$p->is_on_sale(),'discount_percent'=>$entry['discount'],
                    'expiry_date'=>$expiry,'expiry_label'=>$expiry?wp_date('F Y',strtotime($expiry.'-01')):'',
                    'expiry_status'=>$months===null?'unknown':($months<0?'expired':($months<=3?'near':'valid')),
                    'date'=>get_post_time('c',true,$id),
                    'add_to_cart_url'=>$can_add?add_query_arg('add-to-cart',$id,home_url('/')):'',
                    'product_type'=>$p->get_type(),'sold_individually'=>$p->is_sold_individually());
            }
            nocache_headers();
            // Old consumers still receive the array. v1.7 clients request page=1 explicitly.
            if (!$request->has_param('page')) { return rest_ensure_response(array_slice($products,0,24)); }
            return rest_ensure_response(array('items'=>$products,'page'=>$page,'per_page'=>$per_page,'total'=>$total,
                'total_pages'=>(int)ceil($total/$per_page),'has_more'=>($page*$per_page<$total)));
        }
    ));
    register_rest_route('pgg-home/v1','/discovery/categories',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>function(){
        $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>true));
        if (is_wp_error($terms)) { return new WP_Error('categories_error','Unable to load categories',array('status'=>500)); }
        return rest_ensure_response(array_map(static function($t){
            $image_id=get_term_meta($t->term_id,'thumbnail_id',true);
            return array('id'=>$t->term_id,'name'=>$t->name,'slug'=>$t->slug,'parent'=>$t->parent,'count'=>$t->count,
                'image'=>$image_id?wp_get_attachment_image_url($image_id,'thumbnail'):'');
        },$terms));
    }));
    register_rest_route('pgg-home/v1','/discovery/expiry-months',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>function(){
        if (!taxonomy_exists('pa_expired')) { return rest_ensure_response(array()); }
        $terms=get_terms(array('taxonomy'=>'pa_expired','hide_empty'=>false));
        if (is_wp_error($terms)) { return new WP_Error('expiry_error','Could not read expiry terms',array('status'=>500)); }
        $result=array();
        foreach($terms as $term) {
            if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$term->slug)) { continue; }
            // No need for a separate full product scan for every month: Woo term count is fast.
            $result[]=array('month'=>$term->slug,'count'=>(int)$term->count);
        }
        usort($result,static function($a,$b){ return strcmp($a['month'],$b['month']); });
        return rest_ensure_response($result);
    }));
});
