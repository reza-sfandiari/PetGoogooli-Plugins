<?php
if (!defined('ABSPATH')) { exit; }
/** Category directory shortcode. Read-only; taxonomy is the single source of truth. */
final class PGG_Home_Categories {
    public function __construct() { add_shortcode('pgg_categories', array($this,'render')); }
    /** Availability for published, in-stock products. Cache by catalog revision so
     * large taxonomy JOINs are not repeated for every uncached page request. */
    public static function available_term_ids() {
        static $availability = null;
        if ($availability !== null) return $availability;
        $availability = array();
        if (!taxonomy_exists('product_cat') || !function_exists('wc_get_product')) return $availability;
        $revision = (int) get_option('pgg_home_product_revision', 0);
        $cache_key = 'pgg_hb_cat_available_v101';
        $cached = get_transient($cache_key);
        if (is_array($cached) && isset($cached['revision'], $cached['terms'])
            && (int) $cached['revision'] === $revision && is_array($cached['terms'])) {
            $availability = $cached['terms'];
            return $availability;
        }
        global $wpdb;
        $lookup = $wpdb->prefix . 'wc_product_meta_lookup';
        // WooCommerce stock lookup is maintained by core for both simple and variable parent products.
        $term_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT tt.term_id FROM {$wpdb->term_relationships} tr
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
             INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = %s AND p.post_status = %s
             INNER JOIN {$lookup} stock ON stock.product_id = p.ID AND stock.stock_status = %s",
            'product_cat', 'product', 'publish', 'instock'
        ));
        if (!$term_ids) {
            // Do not cache a failed SQL read (wpdb->last_error): avoid hiding categories after recovery.
            if (empty($wpdb->last_error)) set_transient($cache_key, array('revision'=>$revision, 'terms'=>array()), 5 * MINUTE_IN_SECONDS);
            return $availability;
        }
        foreach ($term_ids as $term_id) {
            $id = (int) $term_id;
            $availability[$id] = true;
            foreach (get_ancestors($id, 'product_cat', 'taxonomy') as $ancestor_id) {
                $availability[(int) $ancestor_id] = true;
            }
        }
        set_transient($cache_key, array('revision'=>$revision, 'terms'=>$availability), 5 * MINUTE_IN_SECONDS);
        return $availability;
    }

    /** Consistent animal-first order for category directory and homepage tiles. */
    public static function order_key($term) {
        if (!($term instanceof WP_Term)) return array(99, 99, '');
        $ancestors = get_ancestors($term->term_id, 'product_cat', 'taxonomy');
        $root = $term;
        if ($ancestors) {
            $candidate = get_term((int)end($ancestors), 'product_cat');
            if ($candidate instanceof WP_Term && !is_wp_error($candidate)) $root = $candidate;
        }
        $root_label = mb_strtolower($root->name.' '.$root->slug, 'UTF-8');
        $label = mb_strtolower($term->name.' '.$term->slug, 'UTF-8');
        $family = 50;
        if (preg_match('/dogs?|سگ/u', $root_label)) $family = 0;
        elseif (preg_match('/cat|گربه/u', $root_label)) $family = 1;
        elseif (preg_match('/bird|brid|پرنده|طوطی|مینا/u', $root_label)) $family = 3;
        elseif (preg_match('/rodent|جوند|همستر|خرگوش|خوکچه/u', $root_label)) $family = 4;
        elseif (preg_match('/other|سایر|دیگر/u', $root_label)) $family = 5;
        $sub = 50;
        if (preg_match('/طوطی|parrot/u', $label)) $sub = 0;
        elseif (preg_match('/مینا|myna/u', $label)) $sub = 1;
        elseif (preg_match('/تشویقی|treat/u', $label)) $sub = 2;
        elseif (preg_match('/مکمل|supplement|vitamin/u', $label)) $sub = 3;
        return array($family, $sub, $term->name);
    }

    public static function sort_terms(&$terms) {
        usort($terms, function($left, $right) {
            $a = self::order_key($left);
            $b = self::order_key($right);
            if ($a[0] !== $b[0]) return $a[0] <=> $b[0];
            if ($a[1] !== $b[1]) return $a[1] <=> $b[1];
            return strnatcasecmp($a[2], $b[2]);
        });
    }

    /** Hierarchy is preserved at every level. Each node has a separate archive link and expand button. */
    private function render_node($term, $by_parent, $a, $depth = 0) {
        if ($depth > 24 || !($term instanceof WP_Term)) return;
        $url = get_term_link($term);
        if (is_wp_error($url)) return;
        $children = ($a['show_children'] === '1' && !empty($by_parent[(int)$term->term_id]))
            ? $by_parent[(int)$term->term_id] : array();
        $has_children = !empty($children);
        $thumb = absint(get_term_meta($term->term_id, 'thumbnail_id', true));
        $id = 'pgg-cat-tree-' . (int)$term->term_id;
        ?>
        <li class="pgg-cat-tree__node<?php echo $depth === 0 ? ' pgg-cat-tree__node--root' : ''; ?>" data-pgg-cat-node data-pgg-category-name="<?php echo esc_attr($term->name); ?>" data-pgg-cat-id="<?php echo esc_attr((string)$term->term_id); ?>">
          <div class="pgg-cat-tree__item">
            <a class="pgg-cat-tree__link" href="<?php echo esc_url($url); ?>" <?php if (class_exists('PGG_Home_Integration')) echo PGG_Home_Integration::instance()->link_data_attributes($url, 'category', (int)$term->term_id); ?> >
              <span class="pgg-cat-tree__image"><?php if ($thumb) echo wp_get_attachment_image($thumb, 'woocommerce_thumbnail', false, array('loading'=>'lazy','decoding'=>'async','alt'=>$term->name)); else echo '<span aria-hidden="true">🐾</span>'; ?></span>
              <span class="pgg-cat-tree__name"><strong><?php echo esc_html($term->name); ?></strong><?php if ($a['show_count'] === '1'): ?><small><?php echo esc_html(number_format_i18n((int)$term->count)); ?> محصول ثبت‌شده</small><?php endif; ?></span>
              <span class="pgg-cat-tree__visit" aria-hidden="true">←</span>
            </a>
            <?php if ($has_children): ?><button class="pgg-cat-tree__toggle" type="button" aria-expanded="false" aria-controls="<?php echo esc_attr($id); ?>" data-pgg-cat-toggle aria-label="نمایش زیر‌دسته‌های <?php echo esc_attr($term->name); ?>"><span aria-hidden="true">+</span></button><?php endif; ?>
          </div>
          <?php if ($has_children): ?>
          <ul class="pgg-cat-tree__children" id="<?php echo esc_attr($id); ?>" hidden>
            <?php foreach ($children as $child) $this->render_node($child, $by_parent, $a, $depth + 1); ?>
          </ul>
          <?php endif; ?>
        </li>
        <?php
    }

    public function render($atts = array()) {
        if (!taxonomy_exists('product_cat')) return '';
        $a = shortcode_atts(array('hide_empty'=>'1','show_count'=>'1','show_children'=>'1','title'=>'دسته‌بندی محصولات گوگولی'), $atts, 'pgg_categories');
        $available = self::available_term_ids();
        if (!$available) return '<p class="pgg-category-directory__empty">در حال حاضر دسته‌بندی دارای کالای موجود پیدا نشد.</p>';
        $terms = get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false,'number'=>0));
        if (is_wp_error($terms) || !$terms) return '<p class="pgg-category-directory__empty">دسته‌بندی‌ای یافت نشد.</p>';
        $terms = array_values(array_filter($terms, function($term) use ($available) { return isset($available[(int)$term->term_id]); }));
        self::sort_terms($terms);
        $by_parent = array(); $ids = array();
        foreach ($terms as $term) { $by_parent[(int)$term->parent][] = $term; $ids[(int)$term->term_id] = $term; }
        $roots = array();
        foreach ($terms as $term) if (!(int)$term->parent || !isset($ids[(int)$term->parent])) $roots[] = $term;
        wp_enqueue_style('pgg-category-directory', plugins_url('../assets/categories-directory.css',__FILE__), array(), PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-category-directory', plugins_url('../assets/categories-directory.js',__FILE__), array(), PGG_Home_Builder::VERSION, true);
        ob_start(); ?>
        <section class="pgg-category-directory pgg-category-directory--tree" dir="rtl" aria-label="دسته‌بندی‌های سلسله‌مراتبی فروشگاه">
          <header class="pgg-category-directory__hero">
            <span class="pgg-category-directory__eyebrow">🐾 دسته‌بندی‌های پت گوگولی</span>
            <h2><?php echo esc_html($a['title']); ?></h2>
            <p>از سگ، گربه، پرندگان یا جوندگان شروع کنید؛ با انتخاب کارت به زیر‌دسته‌ها بروید. فقط دسته‌های دارای کالای موجود نمایش داده می‌شوند.</p>
            <label class="pgg-category-directory__search"><span aria-hidden="true">⌕</span><input type="search" data-pgg-category-search autocomplete="off" placeholder="جست‌وجوی دسته‌ها، مثل مینا یا غذای سگ…" aria-label="جست‌وجوی دسته‌بندی‌ها"><button type="button" data-pgg-category-clear aria-label="پاک کردن جست‌وجو" hidden>×</button></label>
          </header>
          <div class="pgg-cat-carousel" data-pgg-carousel hidden aria-label="مرور دسته‌بندی‌ها"><nav class="pgg-cat-carousel__breadcrumb" data-pgg-crumb aria-label="مسیر دسته‌بندی"></nav><div class="pgg-cat-carousel__controls"><button type="button" data-pgg-prev aria-label="دسته قبلی">→ <span>قبلی</span></button><span data-pgg-counter aria-live="polite"></span><button type="button" data-pgg-next aria-label="دسته بعدی"><span>بعدی</span> ←</button></div><div class="pgg-cat-carousel__viewport" data-pgg-stage role="region" aria-label="کارت‌های دسته‌بندی"></div><p class="pgg-cat-carousel__tip">برای دیدن زیر‌دسته‌ها روی کارت بزنید؛ برای خرید از لینک مشاهده محصولات استفاده کنید.</p></div><ul class="pgg-cat-tree__roots" data-pgg-cat-roots>
            <?php foreach ($roots as $root) $this->render_node($root, $by_parent, $a); ?>
          </ul>
          <p class="pgg-category-directory__empty" data-pgg-category-empty role="status" hidden>دسته‌ای مطابق جست‌وجوی شما پیدا نشد.</p>
        </section>
        <?php return ob_get_clean();
    }
}
