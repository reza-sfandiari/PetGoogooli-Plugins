<?php
/**
 * Generic buy-now-pay-later information badge; no payment provider endorsement.
 * Does not promise gateway eligibility or alter order/payment data.
 */
if (!defined('ABSPATH')) exit;
final class PGG_Home_Badge {
    private static $instance = null;
    private function __construct() {
        add_shortcode('digipay_badge', array($this, 'shortcode_single'));
        add_shortcode('petgoogooli-bnpl-badge', array($this, 'shortcode_single'));
        add_shortcode('petgoogooli_bnpl_badge', array($this, 'shortcode_single'));
        add_shortcode('digipay_badge_list', array($this, 'shortcode_list'));
        add_shortcode('petgoogooli-bnpl-badge-list', array($this, 'shortcode_list'));
        add_shortcode('petgoogooli_bnpl_badge_list', array($this, 'shortcode_list'));
        add_action('wp_enqueue_scripts', array($this, 'assets'), 30);
        // WooCommerce's native loop (not the dedicated PGG cards).
        add_action('woocommerce_before_shop_loop_item_title', array($this, 'native_loop'), 15);
        // Native single-product templates only; avoid duplicate badge in [pgg_product].
        add_action('woocommerce_single_product_summary', array($this, 'native_single'), 35);
    }
    public static function instance() {
        if (!self::$instance) self::$instance = new self();
        return self::$instance;
    }
    public function assets() {
        wp_enqueue_style('pgg-home-badge', plugins_url('assets/badge.css', dirname(__DIR__) . '/pgg-home-builder.php'), array(), PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-home-badge-rotation', plugins_url('assets/badge-rotation.js', dirname(__DIR__) . '/pgg-home-builder.php'), array(), PGG_Home_Builder::VERSION, true);
    }
    private function product($product = null) {
        if ($product instanceof WC_Product) return $product;
        global $product;
        return $product instanceof WC_Product ? $product : null;
    }
    private function price($product) {
        if (!$product || !$product->is_visible() || !$product->is_in_stock()) return 0;
        $price = (float) $product->get_price();
        // Variable products need an actual chosen variation: do not imply the cheapest applies to all.
        if ($product->is_type('variable')) return 0;
        return $price > 0 ? $price : 0;
    }
    /** Only configured, enabled installment gateways are advertised. Never alters checkout. */
    private function enabled_bnpl_gateways() {
        // A homepage renders many cards: resolve gateways and logo existence only
        // once per PHP request instead of repeating gateway lookups per card.
        static $cached_gateways = null;
        if ($cached_gateways !== null) return $cached_gateways;
        if (!function_exists('WC') || !WC() || !WC()->payment_gateways()) return array();
        $available = WC()->payment_gateways()->payment_gateways();
        $providers = array(
            'WCDigiPay' => array('name' => 'دیجی‌پی', 'logo' => 'wc-digipay/assets/logo.png'),
            'WC_Gateway_TorobPay' => array('name' => 'ترب‌پی', 'logo' => 'torobpay-woocommerce-gateway/assets/images/logo_favicon.svg'),
            'WC_Azkivam' => array('name' => 'ازکی‌وام', 'logo' => 'azkivam-wc-gateway/assets/logo.svg'),
            'bajetpay' => array('name' => 'باجت', 'logo' => 'bajetpay-woocommerce/assets/images/bajet.svg'),
        );
        $result = array();
        foreach ($providers as $id => $provider) {
            if (!isset($available[$id]) || !is_object($available[$id])) continue;
            if (!isset($available[$id]->enabled) || $available[$id]->enabled !== 'yes') continue;
            $relative = $provider['logo'];
            $provider['id'] = $id;
            // Never display a broken image if a gateway's plugin directory has moved.
            $provider['logo_url'] = file_exists(WP_PLUGIN_DIR . '/' . $relative)
                ? plugins_url($relative)
                : '';
            $result[] = $provider;
        }
        $cached_gateways = $result;
        return $cached_gateways;
    }
    public function render($product = null, $compact = false) {
        if (!function_exists('wc_price') || !class_exists('WC_Product')) return '';
        $product = $this->product($product);
        $price = $this->price($product);
        if (!$price) return '';
        $providers = $this->enabled_bnpl_gateways();
        if (!$providers) return '';
        // An illustration only; providers may have different terms, fees and limits.
        $parts = max(2, min(12, (int) apply_filters('pgg_home_bnpl_example_parts', 4, $product)));
        // Show a localized, rounded amount without a currency suffix in the compact UI.
        // All gateway qualification and the final installment quote still occur at checkout.
        $amount = number_format_i18n($price / $parts, 0);
        $installment_description = sprintf(
            'نمونه خرید اقساطی: %s قسط، مبلغ تقریبی هر قسط %s تومان. شرایط و مبلغ نهایی در تسویه‌حساب مشخص می‌شود.',
            number_format_i18n($parts),
            $amount
        );
        ob_start(); ?>
        <section class="pgg-badge pgg-bnpl-badge<?php echo $compact ? ' pgg-badge--compact' : ''; ?>" dir="rtl" aria-label="خرید اقساطی با پرداخت نهایی هنگام تسویه‌حساب">
            <div class="pgg-badge__top">
                <span class="pgg-badge__icon pgg-badge__icon--providers" aria-hidden="true">
                    <?php foreach ($providers as $provider_index => $provider): ?>
                    <span class="pgg-badge__icon-slide<?php echo $provider_index === 0 ? ' is-active' : ''; ?>" data-pgg-provider-name="<?php echo esc_attr($provider['name']); ?>">
                        <?php if ($provider['logo_url']): ?><img src="<?php echo esc_url($provider['logo_url']); ?>" alt="" loading="lazy" decoding="async" width="34" height="34" /><?php else: ?><span class="pgg-badge__provider-initial">●</span><?php endif; ?>
                    </span>
                    <?php endforeach; ?>
                </span>
                <span class="pgg-badge__text"><strong class="pgg-badge__title">خرید اقساطی</strong></span>
            </div>
            <span class="screen-reader-text">درگاه‌های فعال: <?php echo esc_html(implode('، ', array_column($providers, 'name'))); ?></span>
            <div class="pgg-badge__installment-summary" aria-label="<?php echo esc_attr($installment_description); ?>">
                <span class="pgg-badge__installment-count"><strong><?php echo esc_html(number_format_i18n($parts)); ?></strong> قسط</span>
                <span class="pgg-badge__installment-amount"><strong><?php echo esc_html($amount); ?></strong></span>
            </div>
        </section><?php
        return ob_get_clean();
    }
    public function shortcode_single($atts = array()) { return $this->render(null, false); }
    public function shortcode_list($atts = array()) { return $this->render(null, true); }
    private function is_custom_pdp() {
        static $detected = null;
        if ($detected !== null) return $detected;
        if (!is_product()) return $detected = false;
        $post = get_post();
        if (!$post instanceof WP_Post) return $detected = false;
        if (has_shortcode($post->post_content, 'pgg_product')) return $detected = true;
        $meta = get_post_meta($post->ID, '_elementor_data', true);
        if (is_string($meta) && strpos($meta, 'pgg_product') !== false) return $detected = true;
        // Do not duplicate it if the shortcode is present in a Woodmart/Elementor template.
        if (function_exists('get_post_meta')) {
            $templates = get_posts(array('post_type'=>'elementor_library','post_status'=>'publish','fields'=>'ids','posts_per_page'=>100,'no_found_rows'=>true));
            foreach ($templates as $template_id) {
                $content = get_post_meta($template_id, '_elementor_data', true);
                if (is_string($content) && strpos($content, 'pgg_product') !== false) return $detected = true;
            }
        }
        return $detected = false;
    }
    public function native_single() {
        if (!is_product() || $this->is_custom_pdp()) return;
        echo $this->render();
    }
    public function native_loop() {
        if (is_product()) return;
        echo $this->render(null, true);
    }
}
