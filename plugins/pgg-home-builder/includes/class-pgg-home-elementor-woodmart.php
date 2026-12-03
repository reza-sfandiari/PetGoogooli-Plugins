<?php
/**
 * Optional visual bridge for native Woodmart product cards rendered by Elementor.
 * Never overrides WooCommerce prices, inventory, add-to-cart or existing slider output.
 */
if (!defined('ABSPATH')) exit;

final class PGG_Home_Elementor_Woodmart {
    private static $enabled = null;

    public static function boot() {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'), 35);
        add_filter('woocommerce_loop_add_to_cart_link', array(__CLASS__, 'product_context'), 25, 3);
    }

    private static function enabled() {
        if (self::$enabled === null) {
            $settings = get_option(PGG_Home_Builder::OPTION, array());
            self::$enabled = (function_exists('is_front_page') && is_front_page()) || (is_array($settings) && !empty($settings['woodmart_elementor_cards_enabled']));
        }
        return self::$enabled;
    }

    private static function allowed_request() {
        if (!self::enabled() || is_admin() || is_feed() || is_embed() || !function_exists('WC')) return false;
        if ((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (function_exists('is_preview') && is_preview())) return false;
        if ((function_exists('is_checkout') && is_checkout()) || (function_exists('is_cart') && is_cart()) || (function_exists('is_account_page') && is_account_page())) return false;
        if (function_exists('is_woocommerce') && is_woocommerce()) return false; // Never alter native shop/product grids without explicit testing.
        return true;
    }

    public static function assets() {
        if (!self::allowed_request()) return;
        $settings = get_option(PGG_Home_Builder::OPTION, array());
        $global = (function_exists('is_front_page') && is_front_page()) || (is_array($settings) && !empty($settings['woodmart_elementor_cards_sitewide']));
        wp_enqueue_style('pgg-home-woodmart-elementor', plugins_url('assets/elementor-woodmart-cards.css', dirname(__DIR__) . '/pgg-home-builder.php'), array(), PGG_Home_Builder::VERSION);
        // Reuse the existing nonce-guarded cart controller. No new cart endpoints.
        PGG_Home_Builder::instance()->enqueue_product_cart_assets();
        wp_add_inline_script('pgg-home-quantity', 'window.PGGWoodmartElementorCardsEnabled=true;window.PGGWoodmartElementorCardsSitewide=' . ($global ? 'true' : 'false') . ';', 'before');
        // Run only AFTER the cart controller is loaded; otherwise the original add button remains usable.
        wp_enqueue_script('pgg-home-woodmart-elementor', plugins_url('assets/elementor-woodmart-cards.js', dirname(__DIR__) . '/pgg-home-builder.php'), array('pgg-home-quantity'), PGG_Home_Builder::VERSION, true);
        // v2.7.78: The "quick view" control is replaced with a normal product
        // link in the Elementor card bridge; do not enqueue the retired popup,
        // its skeleton or any additional product AJAX script.

    }

    /** Detect an explicit numeric weight in the TITLE that disagrees with Woo shipping weight. */
    private static function title_weight_conflicts($title, $weight_kg) {
        if (!is_numeric($weight_kg) || (float)$weight_kg <= 0) return false;
        $title = strtr((string)$title, array(
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.'
        ));
        // Conservative: only act on a quantity unambiguously followed by a mass unit.
        if (!preg_match('/(\d+(?:[.,]\d+)?)\s*(کیلوگرم|کیلویی|کیلو|kg|گرمی|گرم|gr|g)(?!\p{L})/ui', $title, $parts)) return false;
        $number = (float)str_replace(',', '.', $parts[1]);
        if ($number <= 0) return false;
        $kilograms = preg_match('/^(?:کیلو|kg)/ui', $parts[2]) ? $number : $number / 1000;
        return abs($kilograms - (float)$weight_kg) > max(0.005, $kilograms * 0.02);
    }

    /** Embed verified, non-private product metadata in the existing WooCommerce loop button. */
    public static function product_context($html, $product, $args = array()) {
        if (!self::allowed_request() || !($product instanceof WC_Product) || !is_string($html)) return $html;
        // Avoid metadata generation on archive loops and on normal non-Elementor pages.
        if (!function_exists('is_singular') || !is_singular()) return $html;
        $page_id = function_exists('get_queried_object_id') ? (int)get_queried_object_id() : 0;
        if ($page_id <= 0) return $html;
        // Limit work on large product grids; unannotated products keep original WooCommerce buttons.
        static $annotated = 0;
        if ($annotated >= 48) return $html;
        if (!preg_match('/^\s*<a(?=\s|>)/i', $html)) return $html;
        $meta = array(
            'id' => (int)$product->get_id(),
            'simple' => $product->is_type('simple') && $product->is_purchasable() && $product->is_in_stock(),
            'single' => $product->is_sold_individually(),
            'in_stock' => $product->is_in_stock(),
            // -1 means unlimited; never treat it as a real upper bound.
            'max' => max(0, (int)$product->get_max_purchase_quantity()),
            'specs' => array(),
            'preview' => '',
        );
        $weight = trim((string)$product->get_weight());
        // Never contradict an explicit package weight in the product title.
        // Example: title says 120 g while WooCommerce shipping weight says 1 kg.
        // This only suppresses the dubious card specification; does NOT edit product data.
        $conflicting_weight = self::title_weight_conflicts($product->get_name(), $weight);
        if ($weight !== '' && !$conflicting_weight) $meta['specs'][] = array('وزن', $weight . ' کیلوگرم');
        foreach ($product->get_attributes() as $attr) {
            if (count($meta['specs']) >= 2) break;
            if (!is_object($attr) || !method_exists($attr, 'get_visible') || !$attr->get_visible()) continue;
            $label = wc_attribute_label($attr->get_name());
            if ($conflicting_weight && (stripos($attr->get_name(), 'weight') !== false || strpos($label, 'وزن') !== false)) continue;
            $val = trim(wp_strip_all_tags($product->get_attribute($attr->get_name())));
            if ($val !== '') $meta['specs'][] = array($label, wp_trim_words($val, 6, '…'));
        }
        $preview = trim(wp_strip_all_tags($product->get_short_description()));
        if ($preview !== '') $meta['preview'] = wp_trim_words($preview, 18, '…');
        $json = wp_json_encode($meta, JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) return $html;
        $annotated++;
        // Alter only the opening anchor; preserve original Woodmart/WooCommerce hooks.
        return preg_replace('/<a(?=\s|>)/i', '<a data-pgg-wdb-meta="' . esc_attr($json) . '"', $html, 1);
    }
}
