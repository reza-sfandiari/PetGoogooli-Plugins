<?php
if (!defined('ABSPATH')) exit;

final class PGG_Home_Brand {
    const TAXONOMIES = array('product_brand', 'pwb-brand', 'yith_product_brand', 'pa_brand', 'woodmart_brand');

    /** Find an assigned brand with a real term archive. Use WP's term object cache. */
    public static function link($product_id, $preferred = 'auto') {
        static $registered = array(), $resolved = array();
        $site = get_current_blog_id();
        $product_id = (int) $product_id;
        if (!$product_id) return null;

        if (!isset($registered[$site])) {
            $registered[$site] = array_values(array_filter(self::TAXONOMIES, 'taxonomy_exists'));
        }
        if (!in_array($preferred, $registered[$site], true)) $preferred = 'auto';
        $key = $site . ':' . $product_id . ':' . $preferred;
        if (array_key_exists($key, $resolved)) return $resolved[$key];

        $taxonomies = $registered[$site];
        if ($preferred !== 'auto') {
            $taxonomies = array_merge(array($preferred), array_diff($taxonomies, array($preferred)));
        }
        foreach ($taxonomies as $taxonomy) {
            $terms = get_the_terms($product_id, $taxonomy);
            if (!is_array($terms)) continue;
            foreach ($terms as $term) {
                if (trim($term->name) === '') continue;
                $url = get_term_link($term);
                if (is_string($url) && $url !== '') {
                    return $resolved[$key] = array('name' => $term->name, 'url' => $url);
                }
            }
        }
        return $resolved[$key] = null;
    }
}
