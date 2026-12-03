<?php
/** Template used only if the admin explicitly opts in for the posts index. */
if (!defined('ABSPATH')) exit;
get_header();
?>
<main id="primary" class="pgg-blog-index-main" role="main" style="max-width:1280px;margin:20px auto;padding:0 16px;min-width:0">
    <?php echo do_shortcode('[pgg_blog]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</main>
<?php get_footer(); ?>
