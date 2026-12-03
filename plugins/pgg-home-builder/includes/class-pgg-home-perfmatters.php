<?php
if (!defined('ABSPATH')) exit;
final class PGG_Home_Perfmatters {
    public static function boot() {
        add_filter('perfmatters_delay_js_exclusions', array(__CLASS__, 'scripts'));
        add_filter('perfmatters_rucss_excluded_selectors', array(__CLASS__, 'selectors'));
    }
    public static function scripts($existing) {
        $needed = array('window.PGGCartSync','window.PGGHomeNativeDrawerConfig','window.PGGHomeSearchPreview','window.PGGHomeQuantity','pgg-page-loader-boot','pgg-loader-booting');
        foreach (array('cart-sync','mobile-native-sidebars','header-shortcodes','quantity','floating-cart','discovery/floating-restart','search-preview','page-loader') as $file) {
            $needed[] = '/pgg-home-builder/assets/'.$file.'.js';
            $needed[] = '.'.basename($file).'.min.js';
        }
        return array_values(array_unique(array_merge((array)$existing,$needed)));
    }
    public static function selectors($existing) {
        return array_values(array_unique(array_merge((array)$existing,array(
            '.pgg-hdr__mini-modern','.pgg-hdr__mini-actions','.pgg-hdr__mini-qty','.pgg-hdr__mini-empty',
            '.pgg-hdr__mini-fallback','.pgg-hb-search-preview','.pgg-page-loader',
            '.pgg-hdr--mini-initial-loading','.pgg-hdr__mini-skeleton','.pgg-hdr__mini-skeleton-row',
            '.pgg-hdr__mini-skeleton-label','.pgg-hdr__mini-removing','.pgg-hdr__mini-remove-indicator',
            '.pgg-hdr__mini-line-total','.pgg-expiry-badge','#pgg-restart-controls','.pgg-restart--docked',
            '.pgg-floating-cart','.pgg-floating-cart__minimized','.pgg-floating-cart__dock-count','.pgg-hdr--promo-away',
            '.pgg-cart-feedback','.pgg-cart-feedback__live',
            '.pgg-hdr--cart-open','.pgg-hdr--side-open','.pgg-loader-navigating','.pgg-loader-booting'
        ))));
    }
}
PGG_Home_Perfmatters::boot();
