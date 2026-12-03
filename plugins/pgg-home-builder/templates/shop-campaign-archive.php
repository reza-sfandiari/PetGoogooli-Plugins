<?php
/** Scoped WooCommerce product-tag archives; optional Elementor design per tag. */
if (!defined('ABSPATH')) exit;
get_header('shop');
do_action('woocommerce_before_main_content');
$catalog=PGG_Home_Shop::instance();
// Woodmart/Elementor can already render the catalog while opening its wrapper.
if ($catalog && !$catalog->already_rendered()) {
    echo $catalog->archive_tag_design(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
// Keep archive object/canonical URL as WooCommerce product_tag; no redirects or data edits.
do_action('woocommerce_after_main_content');
get_footer('shop');
