<?php
/**
 * Petgoogooli modern cart presentation layer (v2.7.71).
 * Uses the native WooCommerce Classic shortcode. No new SQL queries, options,
 * sessions, AJAX handlers or checkout/payment calculations are introduced.
 */
if (!defined('ABSPATH')) { exit; }

final class PGG_Home_Modern_Cart {
    /**
     * Bind late on init to take precedence over the retired standalone extension
     * should the site administrator accidentally leave it enabled during rollout.
     */
    public static function boot() {
        add_action('init', array(__CLASS__, 'register_shortcode'), 40);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_cart_crosssell_assets'), 80);
    }

    /** Native cart-page cross-sell enhancements (also supports Woodmart cart layouts). */
    public static function enqueue_cart_crosssell_assets($shortcode = false) {
        $is_cart_page = function_exists('is_cart') && is_cart();
        if (!$shortcode && !$is_cart_page) return;
        if ($is_cart_page) {
            wp_enqueue_style(
                'pgg-home-cart-crosssell-cards',
                plugins_url('assets/cart-crosssell-home.css', dirname(__DIR__) . '/pgg-home-builder.php'),
                array(), PGG_Home_Builder::VERSION
            );
        }
        wp_enqueue_script(
            'pgg-home-cart-crosssell-cards',
            plugins_url('assets/cart-crosssell-home.js', dirname(__DIR__) . '/pgg-home-builder.php'),
            array(), PGG_Home_Builder::VERSION, true
        );
    }

    public static function register_shortcode() {
        add_shortcode('pgg_cart_modern', array(__CLASS__, 'render'));
    }

    public static function render($attributes = array()) {
        if (!class_exists('WooCommerce') || !function_exists('WC') || !shortcode_exists('woocommerce_cart')) {
            return '<p class="woocommerce-info">برای نمایش سبد خرید، افزونه ووکامرس باید فعال باشد.</p>';
        }

        // Footer floating restart must be visible on the cart even when the
        // optional general discovery entry is disabled in site settings.
        $GLOBALS['pgg_home_cart_shortcode_rendered'] = true;
        // Elementor layouts may render this shortcode after wp_enqueue_scripts.
        // Enqueue the restart handler before footer scripts print, regardless of
        // the optional Discovery floating-entry setting.
        if (class_exists('PGG_Home_Discovery')) {
            PGG_Home_Discovery::floating_assets();
        }
        self::enqueue_cart_crosssell_assets(true);
        $wc = WC();
        if (!$wc || empty($wc->cart)) {
            return '<p class="woocommerce-info">سبد خرید در پیش‌نمایش ویرایشگر در دسترس نیست. صفحه را در نمای سایت بررسی کنید.</p>';
        }

        $attributes = shortcode_atts(array(
            'title'    => 'سبد خرید گوگولی',
            'subtitle' => 'انتخاب‌های دوست‌داشتنی برای کوچولوی پشمالوت، آماده یک خرید راحت و مطمئن!',
        ), (array)$attributes, 'pgg_cart_modern');
        $title = sanitize_text_field($attributes['title']);
        $subtitle = sanitize_text_field($attributes['subtitle']);
        $count = (int)$wc->cart->get_cart_contents_count();
        $shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : '';
        if (!$shop_url) $shop_url = home_url('/shop/');

        // Woodmart Layout/Elementor previews are not recognized as is_cart().
        // WooCommerce's native cart script may therefore be absent even though
        // the Classic cart shortcode is rendered here. Enqueue the registered
        // script only when this shortcode is used, not globally.
        if (function_exists('wp_script_is') && wp_script_is('wc-cart', 'registered')) {
            wp_enqueue_script('wc-cart');
        }
        // Small accessible client-side guard, never applies coupons or edits
        // prices itself. WooCommerce receives all non-empty coupon submissions.
        if (function_exists('wp_enqueue_script')) {
            $coupon_js = dirname(__DIR__) . '/assets/cart-coupon.js';
            if (is_readable($coupon_js) && function_exists('plugins_url')) {
                wp_enqueue_script(
                    'pgg-home-cart-coupon',
                    plugins_url('assets/cart-coupon.js', dirname(__DIR__) . '/pgg-home-builder.php'),
                    array(),
                    PGG_Home_Builder::VERSION,
                    true
                );
            }
        }

        // Always render the actual WooCommerce cart exactly once.
        // Modify the visuals only while Woo renders THIS shortcode. Never modify
        // cart calculations, forms, nonce, quantities, stock or checkout handlers.
        add_filter('woocommerce_cart_item_thumbnail', array(__CLASS__, 'card_thumbnail'), 20, 3);
        add_filter('woocommerce_cart_item_name', array(__CLASS__, 'card_name'), 20, 3);
        add_filter('woocommerce_cart_item_price', array(__CLASS__, 'card_price'), 20, 3);
        add_filter('woocommerce_cross_sells_total', array(__CLASS__, 'cross_sells_total'), 20);
        add_filter('woocommerce_cart_crosssell_ids', array(__CLASS__, 'filter_cross_sell_ids'), 20);
        try {
            $native_cart = do_shortcode('[woocommerce_cart]');
        } finally {
            remove_filter('woocommerce_cart_item_thumbnail', array(__CLASS__, 'card_thumbnail'), 20);
            remove_filter('woocommerce_cart_item_name', array(__CLASS__, 'card_name'), 20);
            remove_filter('woocommerce_cart_item_price', array(__CLASS__, 'card_price'), 20);
            remove_filter('woocommerce_cross_sells_total', array(__CLASS__, 'cross_sells_total'), 20);
            remove_filter('woocommerce_cart_crosssell_ids', array(__CLASS__, 'filter_cross_sell_ids'), 20);
        }
        ob_start();
        ?>
        <section class="pgg-cart-modern" dir="rtl" aria-label="سبد خرید پت گوگولی">
            <?php self::print_styles(); ?>
            <header class="pgg-cart-hero">
                <div class="pgg-cart-hero-main">
                    <span class="pgg-cart-eyebrow"><span aria-hidden="true">✦</span> خرید راحت‌تر با پت گوگولی</span>
                    <h2><?php echo esc_html($title); ?></h2>
                    <p><?php echo esc_html($subtitle); ?></p>
                </div>
                <div class="pgg-cart-hero-actions">
                    <div class="pgg-cart-hero-count" aria-label="تعداد کالاهای سبد خرید">
                        <span class="pgg-cart-count-icon" aria-hidden="true">🛍️</span>
                        <strong><?php echo esc_html(number_format_i18n($count)); ?></strong>
                        <span>قلم کالا در سبد</span>
                    </div>
                </div>
            </header>

            <nav class="pgg-cart-steps" aria-label="مراحل ثبت سفارش">
                <div class="pgg-cart-step pgg-cart-step--active" aria-current="step"><span class="pgg-cart-step-no">۱</span><span>سبد خرید</span></div>
                <span class="pgg-cart-step-line" aria-hidden="true"></span>
                <div class="pgg-cart-step"><span class="pgg-cart-step-no">۲</span><span>تسویه‌حساب</span></div>
                <span class="pgg-cart-step-line" aria-hidden="true"></span>
                <div class="pgg-cart-step"><span class="pgg-cart-step-no">۳</span><span>تکمیل سفارش</span></div>
            </nav>

            <div class="pgg-cart-native">
                <?php echo $native_cart; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML from registered WooCommerce shortcode. ?>
            </div>
            <footer class="pgg-cart-footer">
                <a href="<?php echo esc_url($shop_url); ?>">بازگشت به فروشگاه <span aria-hidden="true">←</span></a>
            </footer>
        </section>
        <?php
        return (string)ob_get_clean();
    }


    /** Show at most 10 cross-sell products. */
    public static function cross_sells_total($total) {
        return 10;
    }

    /**
     * Keep only publish+visible+in-stock cross-sells and cap them to 10.
     * Runs only while [pgg_cart_modern] renders, so it does not affect the
     * rest of the storefront.
     */
    public static function filter_cross_sell_ids($ids) {
        $ids = array_values(array_unique(array_map('intval', (array)$ids)));
        if (empty($ids)) return array();
        $kept = array();
        foreach ($ids as $id) {
            if ($id <= 0) continue;
            $product = wc_get_product($id);
            if (!$product || !$product->exists()) continue;
            if (method_exists($product, 'get_status') && 'publish' !== $product->get_status()) continue;
            if (method_exists($product, 'is_visible') && !$product->is_visible()) continue;
            if (method_exists($product, 'is_in_stock') && !$product->is_in_stock()) continue;
            $kept[] = $id;
            if (count($kept) >= 10) break;
        }
        return $kept;
    }

    /** Visual sale chip inside WooCommerce's existing product-thumbnail link. */
    public static function card_thumbnail($thumbnail, $cart_item, $cart_item_key) {
        $product = isset($cart_item['data']) ? $cart_item['data'] : null;
        if (!is_object($product) || !method_exists($product, 'get_regular_price') || !method_exists($product, 'get_sale_price')) {
            return $thumbnail;
        }
        $regular = (float) $product->get_regular_price();
        $sale = (float) $product->get_sale_price();
        if ($regular > 0 && $sale > 0 && $sale < $regular && method_exists($product, 'is_on_sale') && $product->is_on_sale()) {
            $pct = (int) round(($regular - $sale) / $regular * 100);
            return $thumbnail . '<span class="pgg-cart-card-sale">' . esc_html((string)$pct) . '%</span>';
        }
        return $thumbnail;
    }

    /** Add a compact stock/brand row without changing the original product link. */
    public static function card_name($name, $cart_item, $cart_item_key) {
        $product = isset($cart_item['data']) ? $cart_item['data'] : null;
        if (!is_object($product) || !method_exists($product, 'get_id')) return $name;
        $in_stock = method_exists($product, 'is_in_stock') && $product->is_in_stock();
        $stock_text = $in_stock ? 'موجود در انبار' : 'ناموجود';
        if ($in_stock && $product->get_stock_status() === 'onbackorder') {
            $stock_text = 'قابل سفارش با تأخیر';
        }
        $brand_html = '';
        // Same taxonomy priority already used by Home Builder, at most one term.
        $product_id = method_exists($product, 'get_parent_id') && $product->get_parent_id()
            ? $product->get_parent_id() : $product->get_id();
        foreach (array('product_brand', 'pwb-brand', 'yith_product_brand', 'pa_brand', 'woodmart_brand') as $taxonomy) {
            if (!taxonomy_exists($taxonomy)) continue;
            $terms = get_the_terms($product_id, $taxonomy);
            if (!is_array($terms) || empty($terms)) continue;
            $term = reset($terms);
            $link = get_term_link($term);
            if (!is_wp_error($link)) {
                $brand_html = '<a class="pgg-cart-card-brand" href="' . esc_url($link) . '">' . esc_html($term->name) . '</a>';
            }
            break;
        }
        return '<div class="pgg-cart-card-mini"><span class="pgg-cart-card-stock">'
            . esc_html($stock_text) . '</span>' . $brand_html . '</div>'
            . '<div class="pgg-cart-card-title">' . $name . '</div>';
    }

    /** Native cart item price stays intact: this only adds a visual label. */
    public static function card_price($price, $cart_item, $cart_item_key) {
        return '<span class="pgg-cart-card-price-label">قیمت واحد</span>' . $price;
    }

    /**
     * Print the small local stylesheet only where this shortcode is rendered.
     * Avoid adding a sitewide enqueue on every shopping or checkout request.
     */
    private static function print_styles() {
        static $printed = false;
        if ($printed) return;
        $printed = true;
        $path = dirname(__DIR__) . '/assets/cart-modern.css';
        if (!is_readable($path)) return;
        echo '<style id="pgg-home-modern-cart-css">';
        readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_readfile
        // This override follows the legacy cart CSS; scoped cards match Home Builder
        // even when Woodmart's carousel contains inline fixed-width slides.
        $sell_css = dirname(__DIR__) . '/assets/cart-crosssell-home.css';
        if (is_readable($sell_css)) readfile($sell_css); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_readfile
        echo '</style>';
    }
}
