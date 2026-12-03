<?php
/**
 * Plugin Name: PetGoogooli – Login Required
 * Description: Require login before cart and checkout, with return to the requested page after login. Does not modify Digits or order data.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: PetGoogooli
 * Text Domain: pgg-login-required
 */
if (!defined('ABSPATH')) { exit; }

final class PGG_Login_Required_100 {
    const COOKIE = 'pgg_login_return_v1';
    const MESSAGE = 'برای ادامه خرید، لطفاً ابتدا وارد حساب کاربری خود شوید.';

    public static function boot() {
        if (!class_exists('WooCommerce')) { return; }
        add_action('template_redirect', array(__CLASS__, 'guard_pages'), 1);
        add_filter('woocommerce_checkout_registration_required', '__return_true', 999);
        add_filter('woocommerce_checkout_registration_enabled', array(__CLASS__, 'registration_enabled'), 999);
        add_action('woocommerce_after_checkout_validation', array(__CLASS__, 'validate_checkout'), 999, 2);
        add_filter('rest_request_before_callbacks', array(__CLASS__, 'guard_rest'), 99, 3);
        add_filter('woocommerce_login_redirect', array(__CLASS__, 'woo_login_redirect'), 999, 2);
        add_filter('login_redirect', array(__CLASS__, 'wp_login_redirect'), 999, 3);
        add_action('woocommerce_before_customer_login_form', array(__CLASS__, 'login_notice'));
    }

    public static function registration_enabled($enabled) {
        return is_user_logged_in() ? $enabled : false;
    }

    public static function validate_checkout($data, $errors) {
        if (!is_user_logged_in()) {
            $errors->add('pgg_login_required', self::MESSAGE);
        }
    }

    public static function guard_rest($response, $handler, $request) {
        if (is_wp_error($response) || is_user_logged_in() || 'OPTIONS' === $request->get_method()) { return $response; }
        if (preg_match('~^/wc/store/(?:v[0-9]+/)?checkout(?:/|$)~', $request->get_route())) {
            return new WP_Error('pgg_login_required', self::MESSAGE, array('status' => 401));
        }
        return $response;
    }

    private static function cache_off() {
        if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
        nocache_headers();
        // Official LiteSpeed integration; harmless if LiteSpeed is absent.
        do_action('litespeed_control_set_nocache', 'PetGoogooli login required');
    }

    public static function clean_target($value) {
        if (!is_string($value)) { return ''; }
        if (in_array($value, array('cart', 'checkout'), true)) { return $value; }
        if (preg_match('/^pay:[1-9][0-9]{0,17}$/D', $value)) { return $value; }
        return '';
    }

    private static function pending() {
        return isset($_COOKIE[self::COOKIE]) ? self::clean_target(wp_unslash($_COOKIE[self::COOKIE])) : '';
    }

    private static function write_cookie($target) {
        if (headers_sent()) { return; }
        $path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
        setcookie(self::COOKIE, $target, array(
            'expires' => $target ? time() + 1800 : time() - 3600,
            'path' => $path, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
        ));
        if ($target) { $_COOKIE[self::COOKIE] = $target; }
        else { unset($_COOKIE[self::COOKIE]); }
    }

    public static function destination($target, $user_id) {
        $target = self::clean_target($target);
        if (!$target || !$user_id) { return ''; }
        if ('cart' === $target) { return wc_get_cart_url(); }
        if ('checkout' === $target) { return wc_get_checkout_url(); }
        $order = wc_get_order((int) substr($target, 4));
        // Never expose the payment URL/key of another customer's order.
        if ($order && (int) $order->get_customer_id() === (int) $user_id && $order->needs_payment()) {
            return $order->get_checkout_payment_url();
        }
        return wc_get_checkout_url();
    }

    public static function guard_pages() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) { return; }
        $cart = is_cart();
        $checkout = is_checkout();
        $account = is_account_page();
        if (!$cart && !$checkout && !$account) { return; }
        self::cache_off();
        // Leave the existing WooCommerce receipt/return endpoint and its own authorization intact.
        if ($checkout && is_order_received_page()) { return; }
        if (is_user_logged_in()) {
            $pending = self::pending();
            if ($pending && ($cart || $checkout)) { self::write_cookie(''); }
            elseif ($pending && $account && !is_wc_endpoint_url()) {
                $url = self::destination($pending, get_current_user_id());
                self::write_cookie('');
                if ($url && wp_safe_redirect($url, 302, 'PetGoogooli Login Required')) { exit; }
            }
            return;
        }
        if (!$cart && !$checkout) { return; }
        // Fail safely if pages are misconfigured rather than entering a redirect loop.
        if ($account || wc_get_page_id('myaccount') <= 0) {
            wp_die(esc_html(self::MESSAGE), 'ورود الزامی است', array('response' => 403));
        }
        $target = $cart ? 'cart' : 'checkout';
        if ($checkout && is_wc_endpoint_url('order-pay')) {
            $id = absint(get_query_var('order-pay'));
            if ($id) { $target = 'pay:' . $id; }
        }
        self::write_cookie($target);
        $url = wc_get_page_permalink('myaccount');
        if ($url && wp_safe_redirect($url, 303, 'PetGoogooli Login Required')) { exit; }
        wp_die(esc_html(self::MESSAGE), 'ورود الزامی است', array('response' => 403));
    }

    public static function woo_login_redirect($redirect, $user) {
        if (!($user instanceof WP_User)) { return $redirect; }
        $url = self::destination(self::pending(), $user->ID);
        return $url ?: $redirect;
    }

    public static function wp_login_redirect($redirect, $requested, $user) {
        if (!($user instanceof WP_User) || user_can($user, 'edit_posts') || user_can($user, 'manage_woocommerce')) { return $redirect; }
        $url = self::destination(self::pending(), $user->ID);
        return $url ?: $redirect;
    }

    public static function login_notice() {
        if (!is_user_logged_in() && self::pending()) {
            echo '<div class="woocommerce-info" role="status">' . esc_html(self::MESSAGE) . '</div>';
        }
    }
}
add_action('plugins_loaded', array('PGG_Login_Required_100', 'boot'), 20);
