<?php
/**
 * Scoped, opt-in header components for Woodmart/Elementor.
 * Every URL comes from the CURRENT WordPress/WooCommerce installation.
 * Never render private user data or cached cart values into HTML.
 */
if (!defined('ABSPATH')) exit;
final class PGG_Home_Header_Shortcodes {
    private static $instance;
    private $home;

    public static function instance($home) {
        if (!self::$instance) self::$instance = new self($home);
        return self::$instance;
    }
    private function __construct($home) {
        $this->home = $home;
        $names = array(
            'pgg_header' => 'full',
            'pgg_header_logo' => 'logo',
            'pgg_header_menu' => 'menu',
            'pgg_header_categories' => 'categories',
            'pgg_header_dog' => 'dog',
            'pgg_header_cat' => 'cat',
            'pgg_header_search' => 'search',
            'pgg_header_cart' => 'cart',
            'pgg_header_account' => 'account',
            'pgg_header_wishlist' => 'wishlist',
            'pgg_header_compare' => 'compare',
            'pgg_header_mobile' => 'mobile',
        );
        foreach ($names as $shortcode => $method) add_shortcode($shortcode, array($this, $method));
        // Resolve legacy Woodmart menu anchors server-side, without JS or DB queries.
        add_filter('nav_menu_link_attributes', array($this, 'rewrite_legacy_menu_link'), 20, 1);
        // Header Builder may execute a shortcode after wp_head; enqueue early.
        add_action('wp_enqueue_scripts', array($this, 'assets'), 24);
        add_action('wp_ajax_pgg_home_live_suggest', array($this, 'live_suggest'));
        add_action('wp_ajax_nopriv_pgg_home_live_suggest', array($this, 'live_suggest'));
        add_action('wp_footer', array($this, 'sidebar_template'), 8);
        add_action('wp_head', array($this, 'mobile_sidebar_early_script'), 2);
        add_action('wp_head', array($this, 'header_chrome_css'), 16);
        // Read-only, uncached WooCommerce session mini-cart for missing Woodmart widgets.
        add_action('wc_ajax_pgg_home_mobile_minicart', array($this, 'mobile_minicart'));
        add_action('wp_ajax_pgg_home_mobile_minicart', array($this, 'mobile_minicart'));
        add_action('wp_ajax_nopriv_pgg_home_mobile_minicart', array($this, 'mobile_minicart'));
        add_action('wc_ajax_pgg_home_mobile_cart_quantity', array($this, 'mobile_cart_quantity'));
        add_action('wp_ajax_pgg_home_mobile_cart_quantity', array($this, 'mobile_cart_quantity'));
        add_action('wp_ajax_nopriv_pgg_home_mobile_cart_quantity', array($this, 'mobile_cart_quantity'));
        add_action('save_post_product_variation', array($this, 'variation_menu_changed'), 21, 1);
    }
    public function header_chrome_css() {
        if (is_admin() || is_feed() || wp_doing_ajax()) return;
        echo '<style id="pgg-home-header-chrome">'
            // The catalog form is the canonical search and can work without JavaScript.
            . 'body:has([data-pgg-shop] [data-pgg-shop-query-form]) :is(.whb-header,.pgg-hdr--full,.pgg-shell) '
            . ':is(.pgg-hdr__mobile-search,.pgg-hdr__full-mobile-search,.pgg-hdr--part:has(>.pgg-hdr__search),.pgg-hdr__search,.pgg-shell__search,.wd-header-search-form,.wd-header-search-form-mobile,.wd-header-search)'
            . ':not(.mobile-nav *){display:none!important;}'
            // The banner host contains a fixed shadow-DOM element. Hide it without
            // collapsing the normal document-flow row, then omit the sticky row.
            . '.pgg-hdr--promo-away header.whb-header .whb-top-bar digify-top-banner{'
            . 'visibility:hidden!important;opacity:0!important;pointer-events:none!important;}'
            . 'header.whb-header.whb-sticked .whb-main-header>.whb-top-bar:has(digify-top-banner){display:none!important;}'
            . '</style>' . "\n";
    }

    /**
     * Critical mobile drawer events are attached before any deferred theme JavaScript.
     * Run inline early so script-delay / script-combiner settings cannot defer taps.
     */
    public function mobile_sidebar_early_script() {
        if (is_admin() || is_feed()) return;
        $root = dirname(__DIR__);
        $sync = $root . '/assets/cart-sync.js';
        if (is_readable($sync)) echo '<script id="pgg-cart-sync">'.file_get_contents($sync).'</script>';
        $js = $root . '/assets/mobile-native-sidebars.js';
        $css = $root . '/assets/mobile-drawers-repair.css';
        if (!is_readable($js)) return;
        // This tiny critical stylesheet is inlined ahead of delayed/minified
        // Woodmart CSS. No global appearance changes until a PGG drawer opens.
        if (is_readable($css)) {
            echo '<style id="pgg-mobile-drawers-repair-v2785">' . file_get_contents($css) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        $wc_cart = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
        $wc_account = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');
        $mini_url = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_mobile_minicart') : add_query_arg('wc-ajax', 'pgg_home_mobile_minicart', home_url('/'));
        $configuration = array(
            'miniCartUrl' => esc_url_raw($mini_url),
            'cartQtyUrl' => esc_url_raw(class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_mobile_cart_quantity') : admin_url('admin-ajax.php?action=pgg_home_mobile_cart_quantity')),
            'home' => esc_url_raw(home_url('/')),
            'shop' => esc_url_raw($this->shop()),
            'blog' => esc_url_raw($this->blog_page_url()),
            'cart' => esc_url_raw($wc_cart),
            'account' => esc_url_raw($wc_account),
        );
        echo '<script id="pgg-mobile-drawer-config-v2785">window.PGGHomeNativeDrawerConfig=' . wp_json_encode($configuration, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<script id="pgg-mobile-native-drawers-v2785">' . file_get_contents($js) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Only return cart details through a private, no-store WooCommerce endpoint.
     * Guest nonces are also bound to the WooCommerce customer/session identifier.
     */
    private function mobile_cart_ready() {
        if (!function_exists('WC') || !function_exists('woocommerce_mini_cart')) return false;
        if (!WC()->cart && function_exists('wc_load_cart')) wc_load_cart();
        return (bool) WC()->cart;
    }
    private function mobile_cart_nonce_action() {
        $customer = (WC()->session && is_callable(array(WC()->session, 'get_customer_id')))
            ? (string) WC()->session->get_customer_id() : '';
        return 'pgg_home_mobile_cart_quantity:' . hash_hmac('sha256', $customer, wp_salt('nonce'));
    }
    private function mobile_cart_lines() {
        $items = array();
        foreach (WC()->cart->get_cart() as $key => $line) {
            $product = $line['data'] ?? null;
            if (!$product || !is_a($product, 'WC_Product')) continue;
            $qty = max(0, (int)($line['quantity'] ?? 0));
            $simple = $product->is_type('simple') || $product->is_type('variation');
            $purchasable = $simple && $product->is_purchasable() && $product->is_in_stock();
            $max = (int) $product->get_max_purchase_quantity();
            if ($product->is_sold_individually()) $max = 1;
            if ($max < 0 && $purchasable) $max = 999; // -1 means unlimited purchase quantity.
            // Only decorate known, independently editable, normal WooCommerce lines.
            $items[$key] = array(
                'quantity' => $qty,
                'max' => $max > 0 ? min(999, $max) : 0,
                'editable' => $purchasable && $max > 0 && empty($line['pgg_locked_quantity']),
                'unit_price_html' => WC()->cart->get_product_price($product),
                'line_subtotal_html' => WC()->cart->get_product_subtotal($product, $qty),
            );
        }
        return $items;
    }
    private function mobile_cart_response($with_html = false) {
        $result = array(
            'count' => (int) WC()->cart->get_cart_contents_count(),
            'lines' => $this->mobile_cart_lines(),
            'subtotal_html' => WC()->cart->get_cart_subtotal(),
            'nonce' => wp_create_nonce($this->mobile_cart_nonce_action()),
        );
        if ($with_html) {
            ob_start();
            woocommerce_mini_cart();
            $result['html'] = (string) ob_get_clean();
        }
        return $result;
    }
    public function mobile_minicart() {
        nocache_headers();
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            wp_send_json_error(array('message'=>'روش درخواست مجاز نیست.'),405);
        }
        if (!$this->mobile_cart_ready()) {
            wp_send_json_error(array('message' => 'سبد خرید در دسترس نیست.'), 503);
        }
        $level = ob_get_level();
        try {
            $result = $this->mobile_cart_response(empty($_GET['state_only']));
        } catch (Throwable $e) {
            while (ob_get_level() > $level) ob_end_clean();
            wp_send_json_error(array('message'=>'نمایش سبد خرید موقتاً در دسترس نیست.'),503);
        }
        wp_send_json_success($result);
    }
    public function mobile_cart_quantity() {
        nocache_headers();
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_send_json_error(array('message'=>'روش درخواست مجاز نیست.'),405);
        }
        if (!empty($_SERVER['HTTP_SEC_FETCH_SITE']) && !in_array($_SERVER['HTTP_SEC_FETCH_SITE'],array('same-origin','none'),true)) {
            wp_send_json_error(array('message'=>'مبدأ درخواست مجاز نیست.'),403);
        }
        if (!empty($_SERVER['HTTP_ORIGIN'])) {
            $origin = wp_parse_url(wp_unslash($_SERVER['HTTP_ORIGIN']));
            $site = wp_parse_url(home_url('/'));
            if (!is_array($origin) || strtolower($origin['host'] ?? '') !== strtolower($site['host'] ?? '') || strtolower($origin['scheme'] ?? '') !== strtolower($site['scheme'] ?? '')) {
                wp_send_json_error(array('message'=>'مبدأ درخواست مجاز نیست.'),403);
            }
        } elseif (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'xmlhttprequest') {
            wp_send_json_error(array('message'=>'درخواست مجاز نیست.'),403);
        }
        if (!$this->mobile_cart_ready()) {
            wp_send_json_error(array('message'=>'سبد خرید در دسترس نیست.'),503);
        }
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, $this->mobile_cart_nonce_action())) {
            wp_send_json_error(array('message'=>'اعتبار سبد تمام شده است؛ دوباره باز کنید.'),403);
        }
        $key = isset($_POST['cart_key']) && is_scalar($_POST['cart_key']) ? sanitize_text_field(wp_unslash($_POST['cart_key'])) : '';
        $quantity = isset($_POST['quantity']) && is_scalar($_POST['quantity']) ? (string)wp_unslash($_POST['quantity']) : '';
        if (!$key || !preg_match('/^\d{1,3}$/D', $quantity) || (int)$quantity > 999) {
            wp_send_json_error(array('message'=>'تعداد درخواست‌شده معتبر نیست.'),422);
        }
        $cart = WC()->cart;
        $line = $cart->get_cart_item($key);
        if (!$line) wp_send_json_error(array('message'=>'این کالا دیگر داخل سبد نیست.'),409);
        $product = $line['data'] ?? null;
        if ((int)$quantity > 0 && (!$product || !is_a($product,'WC_Product') || !($product->is_type('simple') || $product->is_type('variation')))) {
            wp_send_json_error(array('message'=>'تعداد این محصول از صفحه سبد قابل ویرایش است.'),422);
        }
        $target = (int)$quantity;
        $current = (int)($line['quantity'] ?? 0);
        if (isset($_POST['expected_quantity']) && (string)$current !== (string)wp_unslash($_POST['expected_quantity'])) {
            wp_send_json_error(array('message'=>'تعداد سبد در جای دیگری تغییر کرده؛ دوباره بررسی کنید.'),409);
        }
        if ($target > $current) {
            if (!$product->is_purchasable() || !$product->is_in_stock() || $product->get_stock_status() === 'outofstock') {
                wp_send_json_error(array('message'=>'این محصول اکنون قابل خرید نیست.'),409);
            }
            $max = (int)$product->get_max_purchase_quantity();
            if ($product->is_sold_individually()) $max = 1;
            if ($max === 0 || ($max > 0 && $target > $max)) wp_send_json_error(array('message'=>'تعداد بیشتر از موجودی مجاز است.'),409);
        }
        if ($target !== $current) {
            $ok = $cart->set_quantity($key, $target, true);
            if (!$ok) wp_send_json_error(array('message'=>'تغییر تعداد تأیید نشد؛ سبد را بررسی کنید.'),409);
            if (WC()->session && is_callable(array(WC()->session,'set_customer_session_cookie'))) {
                WC()->session->set_customer_session_cookie(true);
            }
        }
        if (function_exists('wc_clear_notices')) wc_clear_notices();
        if (WC()->session && is_callable(array(WC()->session,'save_data'))) WC()->session->save_data();
        wp_send_json_success($this->mobile_cart_response($target === 0));
    }
    public function assets() {
        if (is_admin() || is_feed()) return;
        $main = dirname(__DIR__) . '/pgg-home-builder.php';
        wp_enqueue_style('pgg-home-header-shortcodes', plugins_url('assets/header-shortcodes.css', $main), array(), PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-home-header-shortcodes', plugins_url('assets/header-shortcodes.js', $main), array(), PGG_Home_Builder::VERSION, true);
        wp_add_inline_script('pgg-home-header-shortcodes', 'window.PGGHomeHeaderLinks=' . wp_json_encode(array(
            'home' => home_url('/'),
            'brands' => $this->brands_page_url(),
            'blog' => $this->blog_page_url(),
        )) . ';', 'before');
        wp_enqueue_style('pgg-home-search-preview', plugins_url('assets/search-preview.css', $main), array(), PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-home-search-preview', plugins_url('assets/search-preview.js', $main), array(), PGG_Home_Builder::VERSION, true);
        wp_add_inline_script('pgg-home-search-preview', 'window.PGGHomeSearchPreview=' . wp_json_encode(array(
            'endpoint' => admin_url('admin-ajax.php'),
            'shopUrl' => $this->shop(),
        )) . ';', 'before');
    }
    /** Lightweight public WooCommerce autocomplete, limited to visible in-stock products. */
    public function live_suggest() {
        if (!function_exists('wc_get_product')) {
            wp_send_json_error(array('message'=>'فروشگاه در دسترس نیست.'), 503);
        }
        $raw = isset($_GET['q']) && is_scalar($_GET['q']) ? wp_unslash((string) $_GET['q']) : '';
        $q = trim((string) preg_replace('/\s+/u', ' ', sanitize_text_field($raw)));
        // Keep the same letter/digit minimum as the browser, including without mbstring.
        if (!preg_match('/^.{0,90}/us', $q, $prefix) || preg_match_all('/[\p{L}\p{N}]/u', $prefix[0]) < 3) {
            wp_send_json_success(array('products'=>array()));
        }
        $ids = $this->live_suggest_candidates(rtrim($prefix[0]));
        if ($ids && function_exists('_prime_post_caches')) _prime_post_caches($ids, true, true);
        $items = array(); $seen = array();
        foreach ($ids as $id) {
            $product = wc_get_product($id);
            if (!$product) continue;
            if ($product->is_type('variation')) $product = wc_get_product($product->get_parent_id());
            if (!$product || $product->get_status() !== 'publish') continue;
            $product_id = $product->get_id();
            if (isset($seen[$product_id]) || (string) get_post_field('post_password', $product_id) !== ''
                || !$product->is_visible() || !$product->is_in_stock() || $product->get_stock_status() !== 'instock') continue;
            $seen[$product_id] = true;
            $link = get_permalink($product_id);
            if (!$link) continue;
            $image = get_the_post_thumbnail_url($product_id, 'woocommerce_thumbnail');
            $items[] = array(
                'id'=>(int)$product_id,
                'title'=>wp_strip_all_tags($product->get_name()),
                'url'=>esc_url_raw($link),
                'image'=>$image ? esc_url_raw($image) : '',
                'price_html'=>wp_kses_post($product->get_price_html()),
                'sku'=>(string)$product->get_sku(),
                'is_on_sale'=>(bool)$product->is_on_sale(),
            );
            if (count($items) >= 4) break;
        }
        wp_send_json_success(array('products'=>$items));
    }

    private function live_suggest_candidates($text) {
        // Fixed buckets also bound cache growth for arbitrary public queries.
        $signature = md5($text);
        $cache_key = 'pgg_hb_suggest_v3_' . intdiv(hexdec(substr($signature, 0, 2)), 4);
        $cached = get_transient($cache_key);
        if (($cached[$signature]['expires'] ?? 0) > time()) return $cached[$signature]['ids'];

        // Share the expensive-query limit with shop filters and dynamic sections.
        $lease = PGG_Home_Work_Lock::acquire_catalog_slot();
        if (!$lease) {
            header('Retry-After: 2');
            wp_send_json_error(array('message'=>'جست‌وجو شلوغ است؛ چند لحظه دیگر تلاش کنید.'), 503);
        }
        try {
            $cached = get_transient($cache_key);
            $now = time();
            if (($cached[$signature]['expires'] ?? 0) > $now) return $cached[$signature]['ids'];

            $ids = $this->query_suggest_candidates($text);
            $cached = is_array($cached) ? array_filter($cached, static function ($entry) use ($now) {
                return $entry['expires'] > $now;
            }) : array();
            $ttl = 2 * MINUTE_IN_SECONDS;
            $cached[$signature] = array('expires'=>time() + $ttl, 'ids'=>$ids);
            // Keep space for a second phrase without growing the number of option rows.
            set_transient($cache_key, array_slice($cached, -2, 2, true), $ttl);
            return $ids;
        } finally { PGG_Home_Work_Lock::release_catalog_slot($lease); }
    }

    private function query_suggest_candidates($text) {
        $exclude = array();
        if (taxonomy_exists('product_visibility')) {
            foreach (array('exclude-from-catalog','exclude-from-search') as $slug) {
                $term = get_term_by('slug', $slug, 'product_visibility');
                if ($term instanceof WP_Term) $exclude[] = (int) $term->term_id;
            }
        }
        $args = array(
            'post_type'=>'product', 'post_status'=>'publish', 'has_password'=>false, 'posts_per_page'=>24,
            'fields'=>'ids', 's'=>$text, 'orderby'=>'relevance', 'order'=>'DESC',
            'no_found_rows'=>true, 'ignore_sticky_posts'=>true, 'cache_results'=>false,
            'meta_query'=>array(array('key'=>'_stock_status','value'=>'instock','compare'=>'=')),
        );
        if ($exclude) $args['tax_query'] = array(array('taxonomy'=>'product_visibility','field'=>'term_id','terms'=>$exclude,'operator'=>'NOT IN'));

        $ids = $this->live_suggest_ids($args, $text);
        // Use WooCommerce's indexed exact SKU lookup without a broad meta search.
        if (function_exists('wc_get_product_id_by_sku')) {
            $sku = (int) wc_get_product_id_by_sku($text);
            if ($sku) array_unshift($ids, $sku);
        }
        return array_unique($ids);
    }

    private function live_suggest_ids($args, $text) {
        global $wpdb;
        $groups = PGG_Home_Search_Terms::for_query($text);
        $column = $wpdb->posts . '.post_title';
        $title_words = PGG_Home_Search_Terms::title_sql($groups, $column);
        if ($title_words === '') {
            $query = new WP_Query($args);
            return array_values(array_map('absint', (array) $query->posts));
        }

        $catalog_words = PGG_Home_Search_Terms::catalog_sql($groups, $wpdb->posts) ?: $title_words;
        $phrase = '%' . $wpdb->esc_like($text) . '%';
        $exact = $wpdb->prepare("$column = %s", array($text));
        $ordered = $wpdb->prepare("$column LIKE %s", array($phrase));
        $rank = "CASE WHEN $exact THEN 0 WHEN $ordered THEN 1 WHEN ($title_words) THEN 2 ELSE 3 END ASC";

        $args['pgg_home_suggest_word_search'] = true;
        $match_words = static function ($search, $query) use ($catalog_words) {
            if (!$query->get('pgg_home_suggest_word_search') || trim($search) === '') return $search;
            global $wpdb;
            $native = preg_replace('/^\s*AND\s+/i', '', trim($search));
            $password = is_user_logged_in() ? '' : " AND {$wpdb->posts}.post_password = ''";
            // Keep native matching and require all terms in the alternate catalog path.
            return ' AND ((' . $native . ') OR (' . $catalog_words . '))' . $password;
        };
        $rank_titles = static function ($orderby, $query) use ($rank) {
            if (!$query->get('pgg_home_suggest_word_search')) return $orderby;
            return $rank . ($orderby !== '' ? ', ' . $orderby : '');
        };
        add_filter('posts_search', $match_words, 20, 2);
        add_filter('posts_orderby', $rank_titles, 20, 2);
        try {
            $query = new WP_Query($args);
            return array_values(array_map('absint', (array) $query->posts));
        } finally {
            remove_filter('posts_orderby', $rank_titles, 20);
            remove_filter('posts_search', $match_words, 20);
        }
    }

    private function icon($name) {
        $paths = array(
            'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4.2-4.2"/>',
            'cart' => '<path d="M3 4h2l2.2 11h11.6l2.2-8.5H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'heart' => '<path d="M20.8 5.5a5.5 5.5 0 0 0-7.8 0L12 6.6l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 22l8.8-8.7a5.5 5.5 0 0 0 0-7.8z"/>',
            'compare' => '<path d="M4 5h16M4 19h16M7 3v11m0 0-3-3m3 3 3-3m7 10V10m0 0-3 3m3-3 3 3"/>',
            'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
            'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        );
        $d = isset($paths[$name]) ? $paths[$name] : $paths['grid'];
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
    }
    private function shop() {
        $url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : '';
        return $url ? $url : home_url('/?post_type=product');
    }
    private function destination($slug, $taxonomy='product_cat') {
        if (!taxonomy_exists($taxonomy)) return null;
        $term = get_term_by('slug', $slug, $taxonomy);
        return ($term && !is_wp_error($term)) ? $term : null;
    }
    private function term_anchor($term, $text=null, $class='') {
        if (!$term || is_wp_error($term)) return '';
        $href = get_term_link($term);
        if (is_wp_error($href)) return '';
        return '<a' . ($class ? ' class="'.esc_attr($class).'"' : '') . ' href="'.esc_url($href).'" data-pgg-action="category" data-term-id="'.(int)$term->term_id.'">'.esc_html($text === null ? $term->name : $text).'</a>';
    }
    /**
     * Production-safe category availability for the two Woodmart pet menus.
     * Never perform a per-render posts/postmeta/visibility JOIN.
     * WordPress taxonomy counts are maintained by core and queried cheaply.
     * Intentional trade-off: a category with sold-out products may remain
     * visible briefly, while its WooCommerce archive still validates stock.
     * This is public metadata: it contains no cart/session data.
     */
    private function stocked_category_index() {
        static $memo = null;
        if ($memo !== null) return $memo;
        if (!taxonomy_exists('product_cat')) return $memo = array();

        // One fixed transient prevents a new DB row after every order/stock edit.
        $key = 'pgg_hb_header_terms_v2765';
        $cached = get_transient($key);
        if (is_array($cached)) return $memo = $cached;

        $terms = get_terms(array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'fields' => 'all',
            'update_term_meta_cache' => false,
        ));
        if (is_wp_error($terms) || !is_array($terms)) return $memo = array();

        $parents = array();
        foreach ($terms as $term) $parents[(int) $term->term_id] = (int) $term->parent;
        $visible = array();
        foreach ($terms as $term) {
            if ((int) $term->count < 1) continue;
            $id = (int) $term->term_id;
            $depth = 0;
            while ($id > 0 && isset($parents[$id]) && $depth++ < 25 && !isset($visible[$id])) {
                $visible[$id] = 1;
                $id = $parents[$id];
            }
        }
        // Not tied to product revision; WooCommerce stock changes no longer
        // trigger an expensive catalog scan across both mega menus.
        set_transient($key, $visible, 5 * MINUTE_IN_SECONDS);
        return $memo = $visible;
    }

    /** Frequent shopping tasks first; unknown categories follow in alphabetical order. */
    private function priority_for_parent($slug) {
        $priority = array(
            'dogs' => array('dog-food','dog-treats-supplements','dog-hygiene','dog-toys','dog-dishes-accessories','dog-collars-accessories','dog-travel-gear','dog-beds-homes-parks','dog-training-behavior','dog-clothing','dog-flea-tick'),
            'cat' => array('cat-food','cat-treats','cat-litter','cat-hygiene','cat-toys','cat-feeding','cat-collar','cat-collar-main','cat-travel','cat-bedding','kitten','cat-flea-control'),
            'dog-food' => array('dog-dry-food','ghazaye-tar-dog','dog-medical-food'),
            'cat-food' => array('dry-cat-food','ghazaye-tar-gorbeh','medical-cat-food','kitten-food'),
            'dog-treats-supplements' => array('dog-food-rewards','soft-chews-dog','hard-chews-bones-dog','dog-supplements-vitamins'),
            'cat-treats' => array('cat-food-rewards','soft-cat-treats','cat-malt','cat-vitamins'),
        );
        return isset($priority[$slug]) ? array_flip($priority[$slug]) : array();
    }
    private function term_children($parent, $limit=50) {
        if (!$parent) return array();
        $stocked = $this->stocked_category_index();
        if (!$stocked) return array();
        // Speed: one get_terms() pass for both pet megamenus rather than one
        // database/cache query per submenu (the old N+1 taxonomy pattern).
        static $by_parent = null;
        if ($by_parent === null) {
            $by_parent = array();
            $all = get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false));
            if (!is_wp_error($all) && is_array($all)) {
                foreach ($all as $term) {
                    if (!isset($stocked[(int)$term->term_id])) continue;
                    $by_parent[(int)$term->parent][] = $term;
                }
            }
        }
        $terms = isset($by_parent[(int)$parent->term_id]) ? $by_parent[(int)$parent->term_id] : array();
        $rank = $this->priority_for_parent((string)$parent->slug);
        usort($terms, function($a, $b) use ($rank) {
            $left = isset($rank[$a->slug]) ? $rank[$a->slug] : 1000;
            $right = isset($rank[$b->slug]) ? $rank[$b->slug] : 1000;
            if ($left !== $right) return $left <=> $right;
            return strcmp((string)$a->name, (string)$b->name);
        });
        return $limit > 0 ? array_slice($terms, 0, (int)$limit) : $terms;
    }

    /** Clear the shared stock/category index when a variation gets edited directly. */
    public function variation_menu_changed($post_id=0) {
        if (method_exists($this->home, 'invalidate_product_cache')) {
            $this->home->invalidate_product_cache($post_id);
        }
    }
    private function group_markup($slug, $label, $emoji) {
        $root = $this->destination($slug);
        if (!$root) return '';
        $children = $this->term_children($root, 0);
        // The animal label selects the HOME context; a separate chevron opens the taxonomy mega menu.
        // This keeps tap, keyboard and hover actions unambiguous, even in RTL/mobile.
        $pet = $slug === 'dogs' ? 'dogs' : 'cat';
        $pet_url = add_query_arg('pgg_home_pet',$pet,home_url('/')).'#pgg-home';
        $html = '<div class="pgg-hdr__pet-group"><a class="pgg-hdr__pet-select" data-pgg-home-pet="'.esc_attr($pet).'" href="'.esc_url($pet_url).'" aria-label="نمایش صفحه اصلی مخصوص '.esc_attr($label).'"><span aria-hidden="true">'.esc_html($emoji).'</span><span>'.esc_html($label).'</span></a>';
        $html .= '<details class="pgg-hdr__group" data-pgg-header-group><summary aria-label="باز کردن دسته‌های '.esc_attr($label).'" title="دسته‌های '.esc_attr($label).'"><span class="pgg-hdr__chevron" aria-hidden="true"></span></summary>';
        $html .= '<div class="pgg-hdr__panel"><div class="pgg-hdr__panel-head"><span class="pgg-hdr__panel-symbol" aria-hidden="true">'.esc_html($emoji).'</span><div><strong>دنیای '.esc_html($label).'‌ها</strong><small>اول نیازهای روزانه، بعد بقیه انتخاب‌ها</small></div></div><div class="pgg-hdr__panel-top">'.$this->term_anchor($root, 'مشاهده همه محصولات '.$label, 'pgg-hdr__group-all').'</div>';
        if ($children) {
            $html .= '<div class="pgg-hdr__submenu-grid">';
            foreach ($children as $term) {
                $grandchildren = $this->term_children($term, 0);
                $important = in_array($term->slug, array('dog-food','cat-food','dog-treats-supplements','cat-treats'), true);
                $food = in_array($term->slug, array('dog-food','cat-food'), true);
                $symbol = $food ? '🥣' : (in_array($term->slug, array('dog-treats-supplements','cat-treats'), true) ? '🦴' : '');
                $html .= '<div class="pgg-hdr__submenu-col'.($important ? ' pgg-hdr__submenu-col--priority' : '').($food ? ' pgg-hdr__submenu-col--food' : '').'">'
                    . ($symbol ? '<span class="pgg-hdr__submenu-symbol" aria-hidden="true">'.esc_html($symbol).'</span>' : '')
                    . $this->term_anchor($term, null, 'pgg-hdr__submenu-title');
                if ($grandchildren) {
                    $html .= '<ul class="pgg-hdr__submenu-list">';
                    foreach ($grandchildren as $sub) $html .= '<li>'.$this->term_anchor($sub).'</li>';
                    $html .= '</ul>';
                }
                $html .= '</div>';
            }
            $html .= '</div>';
        }
        $html .= '</div></details></div>';
        return $html;
    }
    /** Final menu destinations. Links follow the active WordPress installation. */
    private function brands_page_url() { return home_url('/brands/'); }
    private function blog_page_url() { return PGG_Home_Builder::blog_url($this->home->get_options()); }

    /** Repair old WordPress/Woodmart menu items even when saved as homepage anchors. */
    public function rewrite_legacy_menu_link($atts) {
        if (!is_array($atts) || empty($atts['href']) || !is_string($atts['href'])) return $atts;
        $parts = wp_parse_url(html_entity_decode($atts['href'], ENT_QUOTES, 'UTF-8'));
        if (!is_array($parts)) return $atts;
        $hash = $parts['fragment'] ?? '';
        if ($hash !== 'pgg-section-brands' && $hash !== 'pgg-section-blog') return $atts;
        $site_parts = wp_parse_url(home_url('/'));
        $site_host = strtolower($site_parts['host'] ?? '');
        if (isset($parts['host']) && strtolower($parts['host']) !== $site_host) return $atts;
        $home_path = trim($site_parts['path'] ?? '/', '/');
        if (trim($parts['path'] ?? ($site_parts['path'] ?? '/'), '/') !== $home_path) return $atts;
        $atts['href'] = $hash === 'pgg-section-brands' ? $this->brands_page_url() : $this->blog_page_url();
        unset($atts['data-pgg-home-section']);
        return $atts;
    }

    private function simple_links() {
        $html = '<a class="pgg-hdr__nav-link" href="'.esc_url($this->shop()).'">فروشگاه</a>';
        $bulk = $this->destination('bulk', 'product_tag');
        if ($bulk) {
            $url = get_term_link($bulk);
            if (!is_wp_error($url)) $html .= '<a class="pgg-hdr__nav-link" href="'.esc_url($url).'">غذای فله‌ای</a>';
        }
        $html .= '<a class="pgg-hdr__nav-link" href="'.esc_url($this->brands_page_url()).'">برندها</a>';
        $html .= '<a class="pgg-hdr__nav-link" href="'.esc_url($this->blog_page_url()).'">وبلاگ</a>';
        // Resolve festivals against the current WordPress install; never link Stage to Production.
        $festivals = get_page_by_path('جشنوارهها', OBJECT, 'page');
        if (!$festivals) $festivals = get_page_by_path('جشنواره‌ها', OBJECT, 'page');
        $festival_url = ($festivals instanceof WP_Post && $festivals->post_status === 'publish')
            ? get_permalink($festivals) : home_url('/جشنوارهها/');
        $festival_url = add_query_arg(array('utm_source'=>'site','utm_medium'=>'menu','utm_campaign'=>'cmp'), $festival_url);
        $html .= '<a class="pgg-hdr__nav-link pgg-hdr__nav-link--festival" href="'.esc_url($festival_url).'">🎁 جشنواره‌ها</a>';
        return $html;
    }
    private function menu_html() {
        return '<nav class="pgg-hdr__nav" aria-label="منوی اصلی پت گوگولی">'
            . $this->group_markup('dogs', 'سگ', '🐕')
            . $this->group_markup('cat', 'گربه', '🐈')
            . $this->simple_links() . '</nav>';
    }
    public function menu($atts=array()) {
        return '<div class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->menu_html().'</div>';
    }
    public function categories($atts=array()) {
        return '<div class="pgg-hdr pgg-hdr--part" dir="rtl"><nav class="pgg-hdr__nav" aria-label="دسته‌بندی حیوانات">'
            . $this->group_markup('dogs','سگ','🐕') . $this->group_markup('cat','گربه','🐈') . '</nav></div>';
    }
    public function dog($atts=array()) { return '<div class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->group_markup('dogs','سگ','🐕').'</div>'; }
    public function cat($atts=array()) { return '<div class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->group_markup('cat','گربه','🐈').'</div>'; }
    /** Resolve the actual petGoogooli brand logo from THIS site's uploads, never from a fixed production URL. */
    private function logo_html() {
        $src = '';
        $o = $this->home->get_options();
        $configured = isset($o['shell_logo']) ? (string) $o['shell_logo'] : '';
        if ($configured) {
            $src = PGG_Home_URL_Router::resolve($configured);
        }
        if (!$src) {
            $id = (int) get_theme_mod('custom_logo', 0);
            $src = $id ? wp_get_attachment_image_url($id, 'full') : '';
        }
        $content = $src
            ? '<img src="'.esc_url($src).'" width="150" height="46" alt="لوگوی پت گوگولی" decoding="async" fetchpriority="high">'
            : '<span class="pgg-hdr__brand-paw" aria-hidden="true">🐾</span><strong>پت گوگولی</strong>';
        return '<a class="pgg-hdr__logo" href="'.esc_url(home_url('/')).'" rel="home" aria-label="صفحه اصلی پت گوگولی">'.$content.'</a>';
    }
    public function logo($atts=array()) { return '<span class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->logo_html().'</span>'; }
    private function search_html() {
        $id = 'pgg-header-search-' . wp_unique_id();
        $query_key = isset($_GET['pgg_shop_q']) ? 'pgg_shop_q' : 's';
        $current = isset($_GET[$query_key]) && is_scalar($_GET[$query_key]) ? sanitize_text_field(wp_unslash($_GET[$query_key])) : '';
        return '<form class="pgg-hdr__search" action="'.esc_url($this->shop()).'" method="get" role="search">'
            . '<label for="'.esc_attr($id).'" class="pgg-hdr__sr">جست‌وجوی محصولات</label>'
            . '<input id="'.esc_attr($id).'" type="search" name="pgg_shop_q" value="'.esc_attr($current).'" autocomplete="off" placeholder="جست‌وجوی غذا، تشویقی و لوازم…" required>'
            . '<button type="submit" aria-label="جست‌وجو">'.$this->icon('search').'</button></form>';
    }
    public function search($atts=array()) { return '<div class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->search_html().'</div>'; }
    private function cart_html() {
        $url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : $this->shop();
        $state = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_state') : '';
        return '<a class="pgg-hdr__tool pgg-hdr__cart" href="'.esc_url($url).'" aria-label="سبد خرید" data-pgg-header-cart data-pgg-header-state-url="'.esc_url($state).'">'
            . $this->icon('cart').'<span class="pgg-hdr__tool-text">سبد خرید</span>'
            . '<span class="pgg-hdr__cart-count" data-pgg-header-count aria-live="polite" hidden></span></a>';
    }
    public function cart($atts=array()) { return '<span class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->cart_html().'</span>'; }
    private function account_html() {
        $url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : '';
        if (!$url) $url = wp_login_url(home_url('/'));
        return '<a class="pgg-hdr__tool" href="'.esc_url($url).'" aria-label="حساب کاربری">'.$this->icon('user').'<span class="pgg-hdr__tool-text">حساب کاربری</span></a>';
    }
    public function account($atts=array()) { return '<span class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->account_html().'</span>'; }
    private function page_tool_html($slug, $label, $icon) {
        $page = get_page_by_path($slug);
        // Woodmart can also serve wishlist/compare using its own route, without a WP page.
        $url = ($page instanceof WP_Post && $page->post_status === 'publish') ? get_permalink($page) : home_url('/'.$slug.'/');
        return '<a class="pgg-hdr__tool" href="'.esc_url($url).'" aria-label="'.esc_attr($label).'">'.$this->icon($icon).'<span class="pgg-hdr__tool-text">'.esc_html($label).'</span></a>';
    }
    public function wishlist($atts=array()) { return '<span class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->page_tool_html('wishlist', 'علاقه‌مندی‌ها', 'heart').'</span>'; }
    public function compare($atts=array()) { return '<span class="pgg-hdr pgg-hdr--part" dir="rtl">'.$this->page_tool_html('compare', 'مقایسه', 'compare').'</span>'; }
    private function tools_html() {
        return '<div class="pgg-hdr__tools">'.$this->search_html()
            . $this->page_tool_html('compare','مقایسه','compare')
            . $this->page_tool_html('wishlist','علاقه‌مندی‌ها','heart')
            . $this->cart_html().$this->account_html().'</div>';
    }
    /**
     * Self-contained mobile top row for Woodmart Header Builder: both controls
     * use Woodmart's ORIGINAL delegated trigger classes, not a second drawer.
     * Never render the visitor's private/cart state into cacheable HTML.
     */
    private function mobile_html() {
        $cart_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
        $state_url = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_state') : '';
        // Icon-only, accessible buttons. JavaScript delegates to Woodmart's REAL
        // off-canvas panels and retains the cart link as a no-JS fallback.
        $menu = '<div class="pgg-hdr__mobile-action pgg-hdr__mobile-action--menu">'
            . '<a class="pgg-hdr__mobile-action-link" href="#pgg-mobile-navigation" rel="nofollow" role="button" aria-label="باز کردن فهرست و دسته‌بندی‌های فروشگاه" aria-haspopup="dialog" aria-expanded="false" data-pgg-mobile-menu-trigger>'
            . '<span class="wd-tools-icon pgg-hdr__mobile-icon">'.$this->icon('menu').'</span></a></div>';
        $cart = '<div class="pgg-hdr__mobile-action pgg-hdr__mobile-action--cart">'
            . '<a class="pgg-hdr__mobile-action-link" href="'.esc_url($cart_url).'" aria-label="باز کردن سایدبار سبد خرید" aria-haspopup="dialog" aria-expanded="false" data-pgg-mobile-cart-trigger data-pgg-header-cart data-pgg-header-state-url="'.esc_url($state_url).'">'
            . '<span class="wd-tools-icon pgg-hdr__mobile-icon">'.$this->icon('cart').'</span>'
            . '<span class="pgg-hdr__cart-count pgg-hdr__mobile-count" data-pgg-header-count aria-live="polite" hidden></span>'
            . '</a></div>';
        return '<div class="pgg-hdr__mobile-header" role="group" aria-label="نوار بالای پت گوگولی">'
            . $menu . $this->logo_html() . $cart . '</div>';
    }
    public function mobile($atts=array()) {
        return '<div class="pgg-hdr pgg-hdr--mobile-only" dir="rtl">'.$this->mobile_html()
            . '<div class="pgg-hdr__mobile-search">'.$this->search_html().'</div></div>';
    }
    public function full($atts=array()) {
        return '<header class="pgg-hdr pgg-hdr--full" dir="rtl" aria-label="هدر پت گوگولی">'
            . '<div class="pgg-hdr__desktop-header">'.$this->logo_html().$this->menu_html().$this->tools_html().'</div>'
            . $this->mobile_html()
            . '<div class="pgg-hdr__full-mobile-search">'.$this->search_html().'</div>'
            . '</header>';
    }
    /** Mobile category links for the EXISTING Woodmart menu drawer (never a new drawer). */
    private function mobile_categories_html() {
        if (!taxonomy_exists('product_cat')) return '<a href="'.esc_url($this->shop()).'">مشاهده محصولات فروشگاه</a>';
        $stocked = $this->stocked_category_index();
        $html = '';
        foreach (array('dogs'=>array('🐶','سگ‌ها'), 'cat'=>array('🐱','گربه‌ها')) as $slug => $info) {
            $root = $this->destination($slug);
            if (!$root) continue;
            $html .= '<section class="pgg-ms__category-group"><h3>'.esc_html($info[0].' دسته‌های '.$info[1]).'</h3>';
            $html .= $this->term_anchor($root, 'همه محصولات '.$info[1], 'pgg-ms__category-all');
            $children = $this->term_children($root, 18);
            if ($children) {
                $html .= '<ul class="pgg-ms__category-list">';
                foreach ($children as $term) $html .= '<li>'.$this->term_anchor($term).'</li>';
                $html .= '</ul>';
            }
            $html .= '</section>';
        }
        $others = get_terms(array('taxonomy'=>'product_cat','parent'=>0,'hide_empty'=>false,'orderby'=>'name','order'=>'ASC'));
        if (is_array($others) && !is_wp_error($others)) {
            $items = '';
            $count = 0;
            foreach ($others as $term) {
                if (in_array($term->slug, array('dogs','cat'), true) || !isset($stocked[(int)$term->term_id])) continue;
                $items .= '<li>'.$this->term_anchor($term).'</li>';
                if (++$count === 18) break;
            }
            if ($items) $html .= '<section class="pgg-ms__category-group"><h3>🐾 سایر دسته‌بندی‌ها</h3><ul class="pgg-ms__category-list">'.$items.'</ul></section>';
        }
        return $html ?: '<a href="'.esc_url($this->shop()).'">مشاهده همه محصولات</a>';
    }

    /**
     * A static HTML template enhanced INSIDE Woodmart's already-existing mobile-nav.
     * Never output a second drawer or server-render the current visitor's cart.
     * Values are editable in the existing Home Builder settings and remain zero
     * until an administrator confirms the real store/shipping policies.
     */
    public function sidebar_template() {
        if (is_admin() || is_feed()) return;
        $o = $this->home->get_options();
        if (empty($o['mobile_sidebar_enabled'])) return;
        $min = max(0, (int)($o['mobile_sidebar_min_order'] ?? 0));
        $free = max(0, (int)($o['mobile_sidebar_free_tehran'] ?? 0));
        $cart_state = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_state') : add_query_arg('wc-ajax', 'pgg_home_cart_state', home_url('/'));
        $cart_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
        $account = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');
        $home = home_url('/');
        ?>
        <template id="pgg-hb-mobile-sidebar-template">
          <section class="pgg-ms pgg-hdr" dir="rtl" data-pgg-ms-state-url="<?php echo esc_url($cart_state); ?>" aria-label="راهنمای خرید پت گوگولی">
            <header class="pgg-ms__head">
              <?php echo $this->logo_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
              <button type="button" class="pgg-ms__close" data-pgg-ms-close aria-label="بستن منوی موبایل"><span aria-hidden="true">×</span></button>
            </header>
            <div class="pgg-ms__switch" role="group" aria-label="انتخاب فهرست یا دسته‌بندی‌ها">
              <button type="button" class="pgg-ms__switch-btn is-active" data-pgg-ms-tab="menu" aria-pressed="true">فهرست</button>
              <button type="button" class="pgg-ms__switch-btn" data-pgg-ms-tab="categories" aria-pressed="false" aria-controls="pgg-ms-category-panel">دسته‌بندی‌ها</button>
            </div>
            <nav id="pgg-ms-category-panel" class="pgg-ms__categories" aria-label="دسته‌بندی‌های محصولات ووکامرس" hidden>
              <?php echo $this->mobile_categories_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </nav>
            <details class="pgg-ms__extras">
              <summary>راهنمای خرید و دسترسی‌های بیشتر</summary>
            <div class="pgg-ms__welcome"><strong>برای دوست کوچولوت چی می‌خوای؟ 🐾</strong><small>انتخاب کن، مقایسه کن و راحت خرید کن!</small></div>
            <div class="pgg-ms__searchbox"><?php echo $this->search_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <div class="pgg-ms__pet-links" role="navigation" aria-label="خانه اختصاصی حیوان">
              <a href="<?php echo esc_url(add_query_arg('pgg_home_pet','dogs',$home).'#pgg-home'); ?>" data-pgg-home-pet="dogs">🐶 خانه سگ‌ها</a>
              <a href="<?php echo esc_url(add_query_arg('pgg_home_pet','cat',$home).'#pgg-home'); ?>" data-pgg-home-pet="cat">🐱 خانه گربه‌ها</a>
            </div>
            <?php if ($min || $free): ?>
            <div class="pgg-ms__benefits" aria-label="حداقل خرید و ارسال رایگان">
              <?php if ($min): ?>
              <article class="pgg-ms__benefit" data-pgg-ms-threshold="min" data-pgg-ms-limit="<?php echo esc_attr($min); ?>">
                <div class="pgg-ms__benefit-top"><span class="pgg-ms__benefit-icon" aria-hidden="true">🛍️</span><div><strong>حداقل مبلغ خرید</strong><small><?php echo esc_html(number_format_i18n($min).' تومان'); ?></small></div></div>
                <div class="pgg-ms__progress" role="progressbar" aria-label="پیشرفت حداقل مبلغ خرید" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span class="pgg-ms__progress-bar"></span></div>
                <p class="pgg-ms__benefit-status" aria-live="polite">برای محاسبه باقی‌مانده، سبد خرید را باز کنید.</p>
              </article>
              <?php endif; ?>
              <?php if ($free): ?>
              <article class="pgg-ms__benefit pgg-ms__benefit--free" data-pgg-ms-threshold="free" data-pgg-ms-limit="<?php echo esc_attr($free); ?>">
                <div class="pgg-ms__benefit-top"><span class="pgg-ms__benefit-icon" aria-hidden="true">🚚</span><div><strong>آستانه ارسال رایگان تهران</strong><small><?php echo esc_html(number_format_i18n($free).' تومان'); ?></small></div></div>
                <div class="pgg-ms__progress" role="progressbar" aria-label="پیشرفت آستانه ارسال رایگان تهران" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span class="pgg-ms__progress-bar"></span></div>
                <p class="pgg-ms__benefit-status" aria-live="polite">برای محاسبه باقی‌مانده، سبد خرید را باز کنید.</p>
              </article>
              <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="pgg-ms__shortcuts" role="navigation" aria-label="دسترسی‌های سریع">
              <a href="<?php echo esc_url($cart_url); ?>">🛒 سبد خرید</a>
              <a href="<?php echo esc_url($account); ?>">👤 حساب کاربری</a>
              <a href="<?php echo esc_url($this->brands_page_url()); ?>">🏷️ برندها</a>
              <a href="<?php echo esc_url($this->blog_page_url()); ?>">📖 وبلاگ</a>
              <a href="<?php echo esc_url(home_url('/جشنوارهها/')); ?>">🎁 جشنواره‌ها</a>
            </div>
            </details>
          </section>
        </template>
        <?php
    }

}
