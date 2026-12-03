<?php
/**
 * Modern, server-rendered Persian blog for Petgoogooli.
 * Only reads published WordPress posts and their standard taxonomy data.
 */
if (!defined('ABSPATH')) { exit; }

final class PGG_Home_Blog {
    public static function boot() {
        add_shortcode('pgg_blog', array(__CLASS__, 'shortcode'));
        add_filter('template_include', array(__CLASS__, 'posts_index_template'), 95);
    }

    public static function posts_index_template($template) {
        if (is_admin() || !is_home() || is_front_page() || is_feed() || is_embed()) return $template;
        if (!class_exists('PGG_Home_Builder')) return $template;
        $opts = PGG_Home_Builder::instance()->get_options();
        if (empty($opts['blog_archive_override_enabled'])) return $template;
        $custom = dirname(__DIR__) . '/templates/blog-archive.php';
        return is_readable($custom) ? $custom : $template;
    }

    private static function blog_url() {
        $id = (int) get_option('page_for_posts', 0);
        if ($id && get_post_status($id) === 'publish') return get_permalink($id);
        if (is_singular()) return get_permalink();
        return home_url('/وبلاگ/');
    }

    public static function shortcode($attrs = array()) {
        $attrs = shortcode_atts(array('per_page' => '9', 'title' => 'مجله گوگولی', 'subtitle' => 'راهنمای نگهداری، تغذیه و زندگی بهتر کنار حیوانات خانگی'), (array)$attrs, 'pgg_blog');
        $per_page = max(3, min(18, absint($attrs['per_page'])));
        $page = isset($_GET['pgg_blog_page']) && is_scalar($_GET['pgg_blog_page']) ? min(100, max(1, absint(wp_unslash($_GET['pgg_blog_page'])))) : 1;
        $category = isset($_GET['pgg_blog_cat']) && is_scalar($_GET['pgg_blog_cat']) ? sanitize_title(wp_unslash((string)$_GET['pgg_blog_cat'])) : '';
        $search = isset($_GET['pgg_blog_q']) && is_scalar($_GET['pgg_blog_q']) ? sanitize_text_field(wp_unslash((string)$_GET['pgg_blog_q'])) : '';
        $search = function_exists('mb_substr') ? mb_substr($search, 0, 80, 'UTF-8') : substr($search, 0, 80);
        $base = self::blog_url();
        $search_id = function_exists('wp_unique_id') ? wp_unique_id('pgg-blog-query-') : 'pgg-blog-query';
        $args = array(
            'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $per_page,
            'paged' => $page, 'has_password' => false, 'ignore_sticky_posts' => true,
            'orderby' => 'date', 'order' => 'DESC',
        );
        if ($category !== '') $args['category_name'] = $category;
        if ($search !== '') $args['s'] = $search;
        $query = new WP_Query($args);
        $terms = get_categories(array('taxonomy' => 'category', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => 12));
        if (is_wp_error($terms) || !is_array($terms)) $terms = array();
        $is_filtered = $category !== '' || $search !== '';
        ob_start();
        self::styles();
        ?>
        <section class="pgg-blog" dir="rtl" aria-label="مجله پت گوگولی">
          <header class="pgg-blog__hero">
            <div class="pgg-blog__hero-art" aria-hidden="true">🐾</div>
            <span class="pgg-blog__eyebrow">PETGOOGOOLI MAGAZINE</span>
            <h2><?php echo esc_html(sanitize_text_field($attrs['title'])); ?></h2>
            <p><?php echo esc_html(sanitize_text_field($attrs['subtitle'])); ?></p>
            <div class="pgg-blog__quick-points"><span>راهنمای تغذیه</span><span>سلامت و نگهداری</span><span>آموزش روزمره</span></div>
          </header>
          <div class="pgg-blog__toolbar">
            <form class="pgg-blog__search" method="get" action="<?php echo esc_url($base); ?>" role="search">
              <?php if ($category !== ''): ?><input type="hidden" name="pgg_blog_cat" value="<?php echo esc_attr($category); ?>"><?php endif; ?>
              <label for="<?php echo esc_attr($search_id); ?>">جست‌وجوی مطالب</label>
              <div class="pgg-blog__search-fields"><input id="<?php echo esc_attr($search_id); ?>" name="pgg_blog_q" type="search" value="<?php echo esc_attr($search); ?>" placeholder="مثلاً غذای گربه، سلامت یا آموزش…" maxlength="80"><button type="submit">جست‌وجو</button></div>
            </form>
            <a class="pgg-blog__shop" href="<?php echo esc_url(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/')); ?>">فروشگاه گوگولی <span aria-hidden="true">←</span></a>
          </div>
          <nav class="pgg-blog__categories" aria-label="موضوع‌های وبلاگ">
            <a class="<?php echo $category === '' ? 'is-active' : ''; ?>" href="<?php echo esc_url($search !== '' ? add_query_arg('pgg_blog_q', $search, $base) : $base); ?>" <?php if ($category === '') echo 'aria-current="page"'; ?>>همه مطالب</a>
            <?php foreach ($terms as $term):
                $url = add_query_arg(array_filter(array('pgg_blog_cat' => $term->slug, 'pgg_blog_q' => $search), static function ($v) { return $v !== ''; }), $base);
            ?>
              <a class="<?php echo $category === $term->slug ? 'is-active' : ''; ?>" href="<?php echo esc_url($url); ?>" <?php if ($category === $term->slug) echo 'aria-current="page"'; ?>><?php echo esc_html($term->name); ?></a>
            <?php endforeach; ?>
          </nav>
          <div class="pgg-blog__result-head">
            <div><span class="pgg-blog__kicker">مطالب آموزشی گوگولی</span><h3><?php echo $is_filtered ? 'نتایج جست‌وجو و دسته‌بندی' : 'تازه‌ترین نوشته‌ها'; ?></h3></div>
            <span class="pgg-blog__count"><?php echo esc_html(number_format_i18n((int)$query->found_posts)); ?> مطلب</span>
          </div>
          <?php if ($query->have_posts()): ?>
            <div class="pgg-blog__grid">
            <?php $index = 0; while ($query->have_posts()): $query->the_post(); $index++;
                $featured = $index === 1 && $page === 1 && !$is_filtered;
                $id = get_the_ID();
                $category_names = get_the_category($id);
                $first_category = is_array($category_names) && !empty($category_names) ? $category_names[0] : null;
                $image = has_post_thumbnail($id) ? get_the_post_thumbnail($id, $featured ? 'large' : 'medium_large', array('loading' => $featured ? 'eager' : 'lazy', 'decoding' => 'async', 'alt' => get_the_title($id))) : '<span class="pgg-blog__placeholder" aria-hidden="true">🐶 🐈</span>';
                $excerpt = get_the_excerpt($id);
                $excerpt = function_exists('wp_trim_words') ? wp_trim_words(wp_strip_all_tags($excerpt), $featured ? 34 : 22, '…') : $excerpt;
            ?>
              <article class="pgg-blog__card<?php echo $featured ? ' pgg-blog__card--featured' : ''; ?>">
                <a class="pgg-blog__media" href="<?php the_permalink(); ?>" aria-label="<?php echo esc_attr(get_the_title()); ?>"><?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WP thumbnail or fixed HTML. ?></a>
                <div class="pgg-blog__card-content">
                  <div class="pgg-blog__meta">
                    <?php if ($first_category): ?><span class="pgg-blog__category"><?php echo esc_html($first_category->name); ?></span><?php endif; ?>
                    <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date()); ?></time>
                  </div>
                  <h3><a href="<?php the_permalink(); ?>"><?php echo esc_html(get_the_title()); ?></a></h3>
                  <p><?php echo esc_html($excerpt); ?></p>
                  <a class="pgg-blog__read" href="<?php the_permalink(); ?>">ادامه مطلب <span aria-hidden="true">←</span></a>
                </div>
              </article>
            <?php endwhile; wp_reset_postdata(); ?>
            </div>
            <?php if ($query->max_num_pages > 1): ?>
              <nav class="pgg-blog__pagination" aria-label="صفحه‌بندی وبلاگ">
              <?php
                $pages = paginate_links(array(
                    'base' => str_replace('999999999', '%#%', add_query_arg(array('pgg_blog_page' => '999999999', 'pgg_blog_cat' => $category, 'pgg_blog_q' => $search), $base)),
                    'format' => '', 'current' => $page, 'total' => (int)$query->max_num_pages,
                    'type' => 'array', 'prev_text' => 'صفحه قبل', 'next_text' => 'صفحه بعد',
                ));
                if (is_array($pages)) foreach ($pages as $link) echo wp_kses_post($link);
              ?>
              </nav>
            <?php endif; ?>
          <?php else: ?>
            <div class="pgg-blog__empty"><span aria-hidden="true">🔎</span><h3>مطلبی با این مشخصات پیدا نشد</h3><p>یک عبارت دیگر جست‌وجو کن یا همه مطالب را ببین.</p><a href="<?php echo esc_url($base); ?>">مشاهده همه مطالب</a></div>
          <?php endif; ?>
        </section>
        <?php
        wp_reset_postdata();
        return (string)ob_get_clean();
    }

    private static function styles() {
        static $printed = false;
        if ($printed) return;
        $path = dirname(__DIR__) . '/assets/blog.css';
        if (is_readable($path)) {
            $printed = true;
            echo '<style id="pgg-home-modern-blog-css">';
            readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_readfile
            echo '</style>';
        }
    }
}
