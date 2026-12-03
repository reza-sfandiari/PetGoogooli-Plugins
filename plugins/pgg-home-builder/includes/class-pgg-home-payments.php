<?php
/**
 * Stage 1: conservative, session-aware WooCommerce payment discovery.
 * Source of truth is WooCommerce's available gateways for THE CURRENT CART.
 * The product page alone cannot prove checkout eligibility; do not present
 * installed/enabled plugins as payment promises, or invent provider buttons.
 */
if (!defined('ABSPATH')) exit;
final class PGG_Home_Payments {
    const ENDPOINT = 'pgg_home_payment_state';
    public static function boot() {
        // WC AJAX initializes the customer's frontend session/cart. It must not
        // run in admin or a generic REST callback without a Woo session.
        add_action('wc_ajax_' . self::ENDPOINT, array(__CLASS__, 'ajax_state'));
    }
    public static function endpoint_url() {
        return class_exists('WC_AJAX') && is_callable(array('WC_AJAX','get_endpoint'))
            ? WC_AJAX::get_endpoint(self::ENDPOINT) : '';
    }
    public static function identify($id, $title = '', $class = '') {
        $raw = strtolower((string)$id . ' ' . (string)$title . ' ' . (string)$class);
        $raw = str_replace(array('ي','ك','‌','_','-'), array('ی','ک','','',''),$raw);
        // Match each brand precisely; do not treat AzkiVam as Tara or a generic
        // gateway as BWDK. The provider must also pass WooCommerce availability.
        if (preg_match('/digipay|دیجی\s*پی/u', $raw)) return 'digipay';
        if (preg_match('/tara(?:pay)?|trpay|تارا/u', $raw)) return 'tara';
        if (preg_match('/bajet(?:pay)?|باجت/u', $raw)) return 'bajet';
        if (preg_match('/bwdk|buy\s*with\s*digikala|خرید\s*با\s*حساب\s*دیجی\s*کالا/u', $raw)) return 'bwdk';
        return '';
    }
    public static function labels() {
        return array('digipay'=>'دیجی‌پی','tara'=>'تارا','bajet'=>'باجت','bwdk'=>'خرید با حساب دیجی‌کالا');
    }
    /** Admin-only gateway inventory. Enabled does NOT imply purchasable. */
    public static function detect($gateways = null) {
        if ($gateways === null) {
            if (!function_exists('WC') || !WC() || !is_callable(array(WC(), 'payment_gateways'))) return array();
            $manager=WC()->payment_gateways();
            if (!$manager || !is_callable(array($manager,'payment_gateways'))) return array();
            $gateways=$manager->payment_gateways();
        }
        $found=array();
        foreach ((array)$gateways as $id=>$gateway) {
            if (!is_object($gateway)) continue;
            $gid=isset($gateway->id) ? (string)$gateway->id : (string)$id;
            $title=method_exists($gateway,'get_title') ? (string)$gateway->get_title() : (isset($gateway->title)?(string)$gateway->title:'');
            $key=self::identify($gid,$title,get_class($gateway));
            if (!$key || isset($found[$key])) continue;
            if (!isset($gateway->enabled) || $gateway->enabled!=='yes') continue;
            $found[$key]=array('id'=>$gid,'title'=>$title);
        }
        return $found;
    }
    /** Installation inventory only. BWDK might NOT expose a WC gateway. */
    public static function bwdk_active($plugins = null) {
        if ($plugins === null) {
            $plugins=(array)get_option('active_plugins',array());
            if (function_exists('is_multisite') && is_multisite()) {
                $plugins=array_merge($plugins,array_keys((array)get_site_option('active_sitewide_plugins',array())));
            }
        }
        foreach ((array)$plugins as $file) {
            if (strpos(strtolower((string)$file),'buy-with-digikala/')!==false) return true;
        }
        return false;
    }
    /**
     * Pure formatter for a verified WooCommerce available-gateway list.
     * Useful in tests; no session or catalog mutation.
     */
    public static function filter_available($gateways) {
        $found=array();
        foreach ((array)$gateways as $id=>$gateway) {
            if (!is_object($gateway) || !isset($gateway->enabled) || $gateway->enabled!=='yes') continue;
            $gid=isset($gateway->id)?(string)$gateway->id:(string)$id;
            $title=method_exists($gateway,'get_title')?(string)$gateway->get_title():(isset($gateway->title)?(string)$gateway->title:'');
            $key=self::identify($gid,$title,get_class($gateway));
            if (!$key || isset($found[$key])) continue;
            $labels=self::labels();
            $found[$key]=array('key'=>$key,'title'=>$labels[$key]);
        }
        return array_values($found);
    }
    public static function cart_has_product($cart, $product_id) {
        if (!$cart || !is_callable(array($cart,'get_cart'))) return false;
        foreach ((array)$cart->get_cart() as $line) {
            if ((int)($line['product_id'] ?? 0) === (int)$product_id && (int)($line['quantity'] ?? 0)>0) return true;
        }
        return false;
    }
    public static function render($product) {
        if (!is_object($product) || !is_callable(array($product,'is_purchasable')) || !$product->is_purchasable() || !$product->is_in_stock()) return '';
        // Only an initial placeholder is cacheable. NEVER include checkout
        // method names or a shopper's cart contents in public HTML.
        $id=(int)$product->get_id();
        return '<section class="pgg-pdp__payment-options" data-pgg-payment-state data-product-id="'.esc_attr($id).'" aria-label="روش‌های پرداخت قابل استفاده">'
            .'<div class="pgg-pdp__payment-options-title">روش‌های پرداخت</div>'
            .'<div class="pgg-pdp__payment-status" data-pgg-payment-message role="status" aria-live="polite">برای بررسی روش‌های پرداخت، کالا را به سبد اضافه کنید.</div>'
            .'<div class="pgg-pdp__payment-pills" data-pgg-payment-list hidden></div>'
            .'<div class="pgg-pdp__payment-cta" data-pgg-payment-action hidden></div>'
            .'<p class="pgg-pdp__payment-caution">نمایش روش‌ها بر اساس سبد فعلی است؛ شرایط نهایی را در تسویه‌حساب بررسی کنید.</p>'
            .'</section>';
    }
    private static function respond($data, $status = 200) {
        nocache_headers();
        wp_send_json_success($data,$status);
    }
    /** Read-only: NEVER add products to cart to try gateways. */
    public static function ajax_state() {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
            self::respond(array('state'=>'unavailable','message'=>'درخواست نامعتبر است'),405); return;
        }
        if (!function_exists('WC') || !WC() || !WC()->cart || !WC()->session || !is_callable(array(WC(),'payment_gateways'))) {
            self::respond(array('state'=>'unavailable','message'=>'سبد خرید در دسترس نیست'),200); return;
        }
        $id=isset($_GET['product_id'])?absint(wp_unslash($_GET['product_id'])):0;
        if (!$id || !function_exists('wc_get_product')) {
            self::respond(array('state'=>'unavailable','message'=>'محصول معتبر نیست'),200); return;
        }
        $product=wc_get_product($id);
        if (!$product || $product->get_status()!=='publish' || !$product->is_visible() || !$product->is_in_stock()) {
            self::respond(array('state'=>'unavailable','message'=>'این محصول برای خرید در دسترس نیست'),200); return;
        }
        $cart=WC()->cart;
        if (!self::cart_has_product($cart,$id)) {
            self::respond(array('state'=>'add_to_cart','message'=>'برای بررسی روش‌های پرداخت، کالا را به سبد اضافه کنید.'),200); return;
        }
        if (!$cart->needs_payment()) {
            self::respond(array('state'=>'no_payment','message'=>'برای این سبد پرداخت آنلاین لازم نیست.'),200); return;
        }
        $manager=WC()->payment_gateways();
        if (!$manager || !is_callable(array($manager,'get_available_payment_gateways'))) {
            self::respond(array('state'=>'unavailable','message'=>'بررسی روش‌های پرداخت ممکن نشد.'),200); return;
        }
        // WooCommerce calls gateway->is_available and applies its own filter.
        // In WC-AJAX frontend the cart/session exist; final checkout may still
        // differ (shipping, address, Checkout Blocks or provider eligibility).
        $available=$manager->get_available_payment_gateways();
        $methods=self::filter_available($available);
        if (!$methods) {
            self::respond(array('state'=>'no_methods','message'=>'روش تأییدشده‌ای از این سرویس‌ها برای سبد فعلی پیدا نشد؛ گزینه‌های دیگر را در تسویه‌حساب بررسی کنید.'),200); return;
        }
        self::respond(array(
            'state'=>'ready','methods'=>$methods,
            'checkout_url'=>wc_get_checkout_url(),
            'message'=>'این روش‌ها فعلاً برای سبد شما در ووکامرس در دسترس‌اند.'
        ),200);
    }
}
PGG_Home_Payments::boot();
