<?php
/**
 * PGG internal URL router.
 *
 * Links are resolved at render time, so staging and production work with the
 * same saved options. External merchant, map, payment and marketplace URLs
 * are deliberately never rewritten. No database migrations or redirects.
 *
 * @since 2.7.59
 */
if (!defined('ABSPATH')) { exit; }

final class PGG_Home_URL_Router {
    /** Extra same-store aliases are opt-in, configured by the site owner. */
    public static function alias_hosts() {
        $hosts = apply_filters('pgg_home_internal_hosts', array());
        if (!is_array($hosts)) return array();
        $result = array();
        foreach ($hosts as $host) {
            if (!is_string($host)) continue;
            $host = strtolower(rtrim(trim($host), '.'));
            if ($host !== '' && preg_match('~^[a-z0-9.-]+$~D', $host)) $result[] = $host;
        }
        return array_values(array_unique($result));
    }

    public static function resolve($value) {
        if (!is_string($value)) return $value;
        $value = trim($value);
        if ($value === '' || $value[0] === '#' || $value[0] === '?') return $value;
        // Never rewrite protocols used for contact links or embedded content.
        if (preg_match('~^(?:mailto:|tel:|sms:|data:|javascript:)~i', $value)) return $value;
        $parts = wp_parse_url($value);
        if ($parts === false || !is_array($parts)) return $value;
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if ($scheme !== '' && $scheme !== 'http' && $scheme !== 'https') return $value;
        $host = strtolower(rtrim((string)($parts['host'] ?? ''), '.'));
        $active_host = strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST));
        $internal_hosts = array_merge(array($active_host), self::alias_hosts());
        if ($host !== '' && !in_array($host, $internal_hosts, true)) return $value;
        // A bare relative path is intentional too: root it on this WP site.
        $path = (string)($parts['path'] ?? '');
        if ($path === '') $path = '/';
        $path = '/' . ltrim($path, '/');
        $cache_key = $path;
        static $route_cache = array();
        if (isset($route_cache[$cache_key])) {
            $base = $route_cache[$cache_key];
        } else {
            $base = self::base_for_path($path);
            $route_cache[$cache_key] = $base;
        }
        if (!empty($parts['query'])) $base .= (strpos($base, '?') === false ? '?' : '&') . $parts['query'];
        if (isset($parts['fragment']) && $parts['fragment'] !== '') $base .= '#' . $parts['fragment'];
        return esc_url_raw($base);
    }

    private static function base_for_path($path) {
        $plain = rawurldecode($path);
        $trimmed = trim($plain, '/');
        if ($trimmed === '') return home_url('/');
        // Keep upload URL mapped to current WP uploads location (including CDN if configured).
        $upload_prefix = 'wp-content/uploads/';
        if (strpos($trimmed, $upload_prefix) === 0 && function_exists('wp_get_upload_dir')) {
            $uploads = wp_get_upload_dir();
            if (!empty($uploads['baseurl']) && empty($uploads['error'])) {
                return trailingslashit($uploads['baseurl']) . substr($trimmed, strlen($upload_prefix));
            }
        }
        if ($trimmed === 'shop' && function_exists('wc_get_page_permalink')) {
            $found = wc_get_page_permalink('shop');
            if (is_string($found) && $found !== '') return $found;
        }
        if ($trimmed === 'cart' && function_exists('wc_get_cart_url')) return wc_get_cart_url();
        if ($trimmed === 'checkout' && function_exists('wc_get_checkout_url')) return wc_get_checkout_url();
        if ($trimmed === 'my-account' && function_exists('wc_get_page_permalink')) {
            $found = wc_get_page_permalink('myaccount');
            if (is_string($found) && $found !== '') return $found;
        }
        // Resolve category, brand and tag links to their real canonical term URL.
        $segments = array_values(array_filter(explode('/', $trimmed), 'strlen'));
        if (count($segments) >= 2) {
            $types = array(
                'product-category' => array('product_cat'),
                'product-tag' => array('product_tag'),
                'brands' => array('product_brand', 'pwb-brand', 'yith_product_brand'),
            );
            if (isset($types[$segments[0]]) && function_exists('get_term_by')) {
                $slug = sanitize_title(end($segments));
                foreach ($types[$segments[0]] as $taxonomy) {
                    if (!taxonomy_exists($taxonomy)) continue;
                    $term = get_term_by('slug', $slug, $taxonomy);
                    if ($term && !is_wp_error($term)) {
                        $term_url = get_term_link($term);
                        if (!is_wp_error($term_url)) return $term_url;
                    }
                }
            }
        }
        // Real WP page slug takes precedence over an assumed URL structure.
        if (function_exists('get_page_by_path')) {
            $page = get_page_by_path($trimmed, OBJECT, 'page');
            if ($page instanceof WP_Post && $page->post_status === 'publish') {
                return get_permalink($page);
            }
        }
        return home_url($path);
    }

    /** Only URL-like option fields are transformed; titles/copy and arbitrary arrays are untouched. */
    public static function options($values) {
        if (!is_array($values)) return $values;
        $url_fields = array('url','link','image','desktop','mobile','intro_link','blog_link','blog_image',
            'faq_image','location_link','location_image','brands_all_link','shell_logo',
            'shell_promo_url','shell_nav_category_url','shell_nav_offers_url');
        foreach ($values as $key => $value) {
            if (is_array($value)) $values[$key] = self::options($value);
            elseif (is_string($value) && in_array((string)$key, $url_fields, true)) {
                $values[$key] = self::resolve($value);
            }
        }
        return $values;
    }
}
