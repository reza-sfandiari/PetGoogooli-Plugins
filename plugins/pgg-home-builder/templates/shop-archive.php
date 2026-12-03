<?php
/** Optional shop archive replacement, active only if toggled on in Home Builder. */
if (!defined('ABSPATH')) exit;
get_header('shop');
do_action('woocommerce_before_main_content');
// Woodmart/Elementor can already render [pgg_shop] while preparing its shop wrapper.
// Rendering again here puts a second catalog AFTER the theme footer.
$shop = class_exists('PGG_Home_Shop') ? PGG_Home_Shop::instance() : null;
if (!$shop || !$shop->already_rendered()) {
    echo do_shortcode('[pgg_shop]');
}
do_action('woocommerce_after_main_content');
get_footer('shop');
