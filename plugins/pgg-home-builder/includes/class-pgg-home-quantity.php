<?php
/**
 * Petgoogooli Home Builder 2.2.0 — fast, batched WooCommerce cart control.
 * GET state does not initialize a guest's persistent session cookie.
 * Mutation endpoints return tiny JSON; expensive mini-cart rendering is delayed
 * to an explicitly requested, independent endpoint.
 */
if (!defined('ABSPATH')) exit;

final class PGG_Home_Quantity {
    private static $instance;
    public static function instance() {
        if (!self::$instance) self::$instance = new self();
        return self::$instance;
    }
    private function __construct() {
        add_action('wc_ajax_pgg_home_cart_state', array($this, 'state'));
        add_action('wc_ajax_pgg_home_cart_update', array($this, 'update'));
        add_action('wc_ajax_pgg_home_cart_fragments', array($this, 'fragment_state'));
    }
    private function cart_ready() {
        if (!function_exists('WC')) return false;
        if (!WC()->cart && function_exists('wc_load_cart')) wc_load_cart();
        return !!WC()->cart;
    }
    private function fail($message, $status = 400) {
        if (function_exists('wc_clear_notices')) wc_clear_notices();
        wp_send_json_error(array('message' => $message), $status);
    }
    private function same_origin() {
        $site = wp_parse_url(home_url('/'));
        $host = isset($site['host']) ? strtolower($site['host']) : '';
        $protocol = isset($site['scheme']) ? strtolower($site['scheme']) : '';
        if (!$host) return false;
        if (!empty($_SERVER['HTTP_SEC_FETCH_SITE']) && !in_array($_SERVER['HTTP_SEC_FETCH_SITE'], array('same-origin', 'none'), true)) return false;
        if (!empty($_SERVER['HTTP_ORIGIN'])) {
            $origin = wp_parse_url(wp_unslash($_SERVER['HTTP_ORIGIN']));
            if (!is_array($origin) || strtolower($origin['host'] ?? '') !== $host || strtolower($origin['scheme'] ?? '') !== $protocol) return false;
            if (isset($site['port']) && (int)($origin['port'] ?? 0) !== (int)$site['port']) return false;
        } elseif (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
            return false;
        }
        return true;
    }
    private function quantities() {
        $items = array();
        foreach (WC()->cart->get_cart() as $item) {
            // Variants and products with selection requirements never get blind +/-.
            if (!empty($item['variation_id'])) continue;
            $id = absint($item['product_id'] ?? 0);
            if ($id) $items[$id] = (int)($items[$id] ?? 0) + (int)$item['quantity'];
        }
        return $items;
    }
    private function fragments() {
        if (!function_exists('woocommerce_mini_cart')) return array();
        ob_start();
        woocommerce_mini_cart();
        $mini = ob_get_clean();
        return apply_filters('woocommerce_add_to_cart_fragments', array(
            'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini . '</div>',
        ));
    }
    private function payload() {
        // Always use the WooCommerce-authoritative grand total, including coupons,
        // fees, taxes and the shipping method currently selected. The checkout
        // total may still change when address or shipping choices are updated.
        $total=(float)WC()->cart->get_total('edit');
        $total_text=html_entity_decode(wp_strip_all_tags(wc_price($total)),ENT_QUOTES,'UTF-8');
        return array(
            // Product-line total after coupons, excluding shipping (guidance only).
            'cart_eligible_amount' => max(0, (float) WC()->cart->get_cart_contents_total()),
            'cart_total' => $total,
            'cart_total_text' => $total_text,
            'total_note' => 'مبلغ نهایی با توجه به ارسال و پرداخت در تسویه‌حساب مشخص می‌شود',
            'items' => $this->quantities(),
            'cart_count' => (int) WC()->cart->get_cart_contents_count(),
            'cart_hash' => WC()->cart->get_cart_hash(),
            'nonce' => wp_create_nonce('pgg_home_qty_update'),
            'cart_url' => wc_get_cart_url(),
        );
    }
    public function state() {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') $this->fail('روش درخواست نادرست است', 405);
        nocache_headers();
        if (!$this->cart_ready()) $this->fail('سبد خرید موقتاً در دسترس نیست', 503);
        // Do not set a WooCommerce session cookie for anonymous users who
        // merely browse the homepage. It would reduce full-page cache hits.
        wp_send_json_success($this->payload());
    }
    public function fragment_state() {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') $this->fail('روش درخواست نادرست است', 405);
        if (!$this->same_origin()) $this->fail('درخواست غیرمجاز است', 403);
        nocache_headers();
        if (!$this->cart_ready()) $this->fail('سبد خرید در دسترس نیست', 503);
        wp_send_json_success(array(
            'fragments' => $this->fragments(),
            'cart_hash' => WC()->cart->get_cart_hash(),
            'cart_count' => (int) WC()->cart->get_cart_contents_count(),
        ));
    }
    public function update() {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $this->fail('روش درخواست نادرست است', 405);
        nocache_headers();
        if (!$this->same_origin()) $this->fail('درخواست از مبدأ مجاز ارسال نشده است', 403);
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'pgg_home_qty_update')) $this->fail('اعتبار درخواست به پایان رسیده؛ صفحه را تازه کنید', 403);
        if (!$this->cart_ready()) $this->fail('سبد خرید موقتاً در دسترس نیست', 503);

        $id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
        $product = $id ? wc_get_product($id) : false;
        if (!$product || !$product->is_type('simple') || !$product->is_visible()) $this->fail('برای انتخاب گزینه‌های محصول، صفحه آن را باز کنید', 422);

        $cart=WC()->cart;
        $keys=array();$current=0;
        foreach ($cart->get_cart() as $key=>$item) {
            if ((int)($item['product_id'] ?? 0) === $id && empty($item['variation_id'])) {
                $keys[]=$key;
                $current += (int)($item['quantity'] ?? 0);
            }
        }
        if (isset($_POST['expected_quantity']) && (string)$current !== (string)wp_unslash($_POST['expected_quantity'])) $this->fail('سبد در جای دیگری تغییر کرده؛ وضعیت تازه را بررسی کنید.',409);
        // Absolute quantity requests are idempotent and allow N fast taps
        // to become ONE cart change. Legacy plus/minus remains compatible.
        if (isset($_POST['quantity'])) {
            $raw=wp_unslash($_POST['quantity']);
            if (!is_scalar($raw) || !preg_match('/^\d{1,3}$/D', (string)$raw)) $this->fail('تعداد معتبر نیست');
            $target=(int)$raw;
        } else {
            $step=isset($_POST['direction']) ? sanitize_key(wp_unslash($_POST['direction'])) : '';
            if (!in_array($step,array('plus','minus'),true)) $this->fail('عملیات معتبر نیست');
            $target=max(0,$current+($step==='plus' ? 1 : -1));
        }
        if ($target > 999) $this->fail('تعداد درخواستی بیشتر از حد مجاز است', 422);
        $delta=0;
        if ($target > $current) {
            if (!$product->is_purchasable() || $product->get_stock_status() !== 'instock' || !$product->is_in_stock()) $this->fail('این محصول اکنون قابل خرید نیست', 409);
            if ($product->is_sold_individually() && $target > 1) $this->fail('این محصول فقط یک عدد در هر سفارش قابل خرید است', 409);
            if ($product->managing_stock() && !$product->backorders_allowed() && $target > (int)$product->get_stock_quantity()) $this->fail('موجودی برای این تعداد کافی نیست', 409);
            $diff=$target-$current;
            $added=$cart->add_to_cart($id,$diff);
            if (!$added) {
                $message='افزودن کالا انجام نشد؛ موجودی یا محدودیت خرید را بررسی کنید.';
                if (function_exists('wc_get_notices')) {
                    $errors=wc_get_notices('error');
                    if (!empty($errors[0]['notice'])) $message=wp_strip_all_tags($errors[0]['notice']);
                }
                $this->fail($message,409);
            }
            $delta=$diff;
        } elseif ($target < $current) {
            $remaining=$current-$target;
            foreach ($keys as $key) {
                if ($remaining<=0) break;
                $line=$cart->get_cart_item($key);
                $qty=(int)($line['quantity'] ?? 0);
                if ($qty<=0) continue;
                $remove=min($remaining,$qty);
                if ($qty===$remove) $cart->remove_cart_item($key);
                else $cart->set_quantity($key,$qty-$remove,false); // no per-line totals calculation
                $remaining-=$remove;
            }
            $delta=$target-$current;
        }
        if ($delta!==0) {
            // One coherent totals calculation for the full mutation.
            $cart->calculate_totals();
            if (WC()->session && is_callable(array(WC()->session,'set_customer_session_cookie'))) {
                WC()->session->set_customer_session_cookie(true);
            }
        }
        if (function_exists('wc_clear_notices')) wc_clear_notices();
        $data=$this->payload();
        if (WC()->session && is_callable(array(WC()->session,'save_data'))) WC()->session->save_data();
        $data['product_id']=$id;
        $data['delta']=$delta;
        wp_send_json_success($data); // no heavy mini-cart HTML on the critical path
    }
}
PGG_Home_Quantity::instance();
