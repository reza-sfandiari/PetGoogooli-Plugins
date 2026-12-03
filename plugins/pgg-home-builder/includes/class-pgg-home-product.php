<?php
/**
 * Petgoogooli product-detail view for Elementor/Woodmart.
 * This shortcode is view-only: it does not alter core catalog data or checkout.
 */
if (!defined('ABSPATH')) exit;

final class PGG_Home_Product {
    private static $instance = null;
    private $home;
    private $rendering = false;
    private function __construct($home) {
        $this->home = $home;
        add_shortcode('pgg_product', array($this, 'shortcode'));
        add_action('wp_enqueue_scripts', array($this, 'assets'), 20);
    }
    public static function instance($home) {
        if (!self::$instance) self::$instance = new self($home);
        return self::$instance;
    }
    private function has_shortcode_in_page() {
        $post = get_post();
        if (!$post instanceof WP_Post) return false;
        if (has_shortcode($post->post_content, 'pgg_product')) return true;
        $raw = get_post_meta($post->ID, '_elementor_data', true);
        return is_string($raw) && strpos($raw, 'pgg_product') !== false;
    }
    public function assets() {
        wp_register_style('pgg-home-product', plugins_url('assets/product.css', dirname(__DIR__) . '/pgg-home-builder.php'), array(), PGG_Home_Builder::VERSION);
        wp_register_style('pgg-home-product-content', plugins_url('assets/product-content.css', dirname(__DIR__) . '/pgg-home-builder.php'), array('pgg-home-product'), PGG_Home_Builder::VERSION);
        wp_register_script('pgg-home-product', plugins_url('assets/product.js', dirname(__DIR__) . '/pgg-home-builder.php'), array(), PGG_Home_Builder::VERSION, true);
        if (class_exists('PGG_Home_Payments')) wp_localize_script('pgg-home-product', 'PGGHomePaymentMethods', array('url'=>PGG_Home_Payments::endpoint_url()));
        // Woodmart's single-product layout is stored in an Elementor template,
        // so normal page meta does not necessarily contain the shortcode.
        if ((function_exists('is_product') && is_product()) || $this->has_shortcode_in_page()) {
            // Product layouts may live entirely in Elementor meta. Enqueue the
            // shared card CSS in wp_head, otherwise related cards flash unstyled.
            wp_enqueue_style('pgg-home-front');
            wp_enqueue_style('pgg-home-cards-v2', plugins_url('assets/cards-v2.css', dirname(__DIR__) . '/pgg-home-builder.php'), array('pgg-home-front'), PGG_Home_Builder::VERSION);
            wp_enqueue_style('pgg-home-quantity-css', plugins_url('assets/quantity.css', dirname(__DIR__) . '/pgg-home-builder.php'), array('pgg-home-cards-v2'), PGG_Home_Builder::VERSION);
            wp_enqueue_style('pgg-home-product');
            wp_enqueue_style('pgg-home-product-content');
            wp_enqueue_script('pgg-home-product');
            // Reserve the floating cart's CSS before the first paint of a product page.
            wp_enqueue_style('pgg-home-floating-cart');
        }
    }
    private function image_data($id, $size = 'woocommerce_single') {
        $src = wp_get_attachment_image_src($id, $size);
        $full = wp_get_attachment_image_src($id, 'full');
        if (!$src || !$full) return false;
        return array('id' => $id, 'src' => $src[0], 'full' => $full[0], 'width' => (int)$src[1], 'height' => (int)$src[2]);
    }
    private function gallery($product) {
        $id = $product->get_id();
        $ids = array_unique(array_filter(array_merge(array($product->get_image_id()), $product->get_gallery_image_ids())));
        $images = array();
        foreach (array_slice($ids, 0, 12) as $attachment_id) {
            $data = $this->image_data((int)$attachment_id);
            if ($data) $images[] = $data;
        }
        $label = $product->get_name();
        ob_start(); ?>
        <div class="pgg-pdp__gallery" data-pgg-pdp-gallery>
            <div class="pgg-pdp__gallery-main">
            <?php echo PGG_Home_Expiry::badge($product); ?>
            <?php if ($images):
                $first = $images[0];
                echo wp_get_attachment_image($first['id'], 'woocommerce_single', false, array(
                    'class' => 'pgg-pdp__main-image', 'data-pgg-main-image' => '1', 'loading' => 'eager',
                    'decoding' => 'async', 'fetchpriority' => 'high', 'alt' => $label,
                    'sizes' => '(max-width: 800px) 94vw, (max-width: 1250px) 45vw, 520px',
                ));
                ?>
                <button type="button" class="pgg-pdp__zoom" data-pgg-pdp-zoom aria-label="بزرگ‌نمایی تصویر محصول">⌕ <span>بزرگ‌نمایی</span></button>
                <?php if (count($images) > 1): ?>
                <button type="button" class="pgg-pdp__arrow pgg-pdp__arrow--next" data-pgg-pdp-next aria-label="تصویر بعدی">‹</button>
                <button type="button" class="pgg-pdp__arrow pgg-pdp__arrow--prev" data-pgg-pdp-prev aria-label="تصویر قبلی">›</button>
                <?php endif; ?>
            <?php else: ?>
                <div class="pgg-pdp__no-image"><?php echo function_exists('wc_placeholder_img') ? wc_placeholder_img('woocommerce_single') : ''; ?></div>
            <?php endif; ?>
            </div>
            <?php if (count($images) > 1): ?>
            <div class="pgg-pdp__thumbs" aria-label="تصاویر دیگر محصول" role="group">
                <?php foreach ($images as $i => $image): ?>
                <button type="button" class="pgg-pdp__thumb<?php echo $i === 0 ? ' is-active' : ''; ?>" data-pgg-pdp-thumb data-src="<?php echo esc_url($image['src']); ?>" data-full="<?php echo esc_url($image['full']); ?>" data-index="<?php echo (int)$i; ?>" aria-pressed="<?php echo $i === 0 ? 'true' : 'false'; ?>" aria-label="نمایش عکس <?php echo esc_attr((string)($i + 1)); ?>">
                    <?php echo wp_get_attachment_image($image['id'], 'woocommerce_thumbnail', false, array('loading' => $i > 3 ? 'lazy' : 'eager', 'decoding' => 'async', 'alt' => '')); ?>
                </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($images): ?>
            <dialog class="pgg-pdp__dialog" data-pgg-pdp-dialog aria-label="گالری بزرگ تصاویر محصول">
                <button class="pgg-pdp__dialog-close" type="button" data-pgg-pdp-close aria-label="بستن تصویر">×</button>
                <img src="<?php echo esc_url($images[0]['full']); ?>" data-pgg-pdp-dialog-image alt="<?php echo esc_attr($label); ?>" loading="lazy" decoding="async" width="<?php echo (int)$images[0]['width']; ?>" height="<?php echo (int)$images[0]['height']; ?>">
                <?php if (count($images) > 1): ?><div class="pgg-pdp__dialog-controls"><button type="button" data-pgg-pdp-prev>تصویر قبلی</button><button type="button" data-pgg-pdp-next>تصویر بعدی</button></div><?php endif; ?>
            </dialog>
            <?php endif; ?>
        </div><?php return ob_get_clean();
    }
    private function categories($product) {
        $terms = get_the_terms($product->get_id(), 'product_cat');
        if (!$terms || is_wp_error($terms)) return '';
        $out = array();
        foreach (array_slice($terms, 0, 3) as $term) {
            $link = get_term_link($term);
            if (!is_wp_error($link)) $out[] = '<a href="'.esc_url($link).'" data-pgg-action="category" data-term-id="'.(int)$term->term_id.'">'.esc_html($term->name).'</a>';
        }
        return implode('<span aria-hidden="true"> / </span>', $out);
    }
    private function highlight_attributes($product) {
        $items = array();
        foreach ($product->get_attributes() as $attribute) {
            if (!$attribute->get_visible()) continue;
            $name = $attribute->get_name();
            $label = wc_attribute_label($name, $product);
            if ($attribute->is_taxonomy()) {
                $values = wc_get_product_terms($product->get_id(), $name, array('fields' => 'names'));
                if (is_wp_error($values)) continue;
            } else {
                $values = $attribute->get_options();
            }
            $value = implode('، ', array_map('strval', array_slice((array)$values, 0, 4)));
            if ($value === '') continue;
            $items[] = '<div class="pgg-pdp__spec"><dt>'.esc_html($label).'</dt><dd>'.esc_html($value).'</dd></div>';
            if (count($items) >= 6) break;
        }
        if (!$items) return '';
        return '<dl class="pgg-pdp__spec-grid">'.implode('', $items).'</dl>';
    }
    private function discount($product) {
        if (!$product->is_type('simple') || !$product->is_on_sale()) return '';
        $regular = (float)$product->get_regular_price();
        $sale = (float)$product->get_price();
        if ($regular <= 0 || $sale <= 0 || $sale >= $regular) return '';
        $pct = (int)round(100*($regular-$sale)/$regular);
        return '<span class="pgg-pdp__discount">'.esc_html((string)$pct).'%</span>';
    }
    private function market_link($product) {
        $link = trim((string)get_post_meta($product->get_id(), '_pgg_digikala_url', true));
        $host = strtolower((string)wp_parse_url($link, PHP_URL_HOST));
        if (!in_array($host, array('digikala.com', 'www.digikala.com'), true)) return '';
        return '<a class="pgg-pdp__market" href="'.esc_url($link).'" target="_blank" rel="sponsored nofollow noopener noreferrer">مشاهده محصول در دیجی‌کالا <span aria-hidden="true">↗</span></a>';
    }
    private function fast_buy($product) {
        $id = (int)$product->get_id();
        $stock = $product->get_max_purchase_quantity();
        $max = $stock > 0 ? $stock : 0;
        ob_start(); ?>
        <div class="pgg-pdp__fast-cart pgg-home__quantity pgg-pdp__buy-box" data-pgg-qty-product="<?php echo $id; ?>" data-pgg-qty-single="<?php echo $product->is_sold_individually() ? '1' : '0'; ?>" data-pgg-qty-max="<?php echo (int)$max; ?>" data-quantity="0" data-pgg-qty-pending="0" role="group" aria-label="خرید <?php echo esc_attr($product->get_name()); ?>">
            <button type="button" class="pgg-pdp__add-button" data-pgg-qty-change="plus" aria-label="افزودن یک عدد <?php echo esc_attr($product->get_name()); ?> به سبد خرید">
                <svg class="pgg-pdp__add-icon" width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.4 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
                <span>افزودن به سبد خرید</span>
            </button>
            <div class="pgg-pdp__in-cart">
                <div class="pgg-pdp__cart-confirmed" role="status"><span aria-hidden="true">✓</span> کالا در سبد خرید شماست</div>
                <div class="pgg-pdp__cart-saving" role="status">در حال به‌روزرسانی سبد خرید…</div>
                <div class="pgg-pdp__quantity-row">
                    <button type="button" class="pgg-pdp__qty-btn pgg-home__qty-btn" data-pgg-qty-change="minus" aria-label="کم کردن یک عدد از سبد خرید" disabled>−</button>
                    <div class="pgg-pdp__quantity-label"><output class="pgg-pdp__qty-number" data-pgg-qty-value aria-live="polite">۰</output><span>عدد در سبد خرید</span></div>
                    <button type="button" class="pgg-pdp__qty-btn pgg-pdp__qty-btn--plus pgg-home__qty-btn" data-pgg-qty-change="plus" aria-label="افزودن یک عدد دیگر به سبد خرید">+</button>
                </div>
                <a class="pgg-pdp__view-cart" href="<?php echo esc_url(wc_get_cart_url()); ?>">مشاهده سبد خرید <span aria-hidden="true">←</span></a>
            </div>
            <span class="pgg-pdp__qty-error" data-pgg-qty-error role="status" aria-live="polite"></span>
        </div>
        <?php return ob_get_clean();
    }
    private function native_cart($product) {
        // Uses WooCommerce's standard forms and validation for variable/grouped/external products.
        if (!$product->is_purchasable() || !$product->is_in_stock()) return '';
        ob_start();
        if ($product->is_type('variable')) wp_enqueue_script('wc-add-to-cart-variation');
        woocommerce_template_single_add_to_cart();
        return ob_get_clean();
    }
    /**
     * Related products are rendered by Home Builder's canonical product_card() method.
     * Order: shortcode-selected IDs, WooCommerce linked upsells, WooCommerce related IDs.
     * This method is read-only: no changes to product links, relationships or stock.
     */
    private function related($product, $limit, $manual_ids = '') {
        if ($limit < 1) return '';
        $id = (int)$product->get_id();
        $ids = array();
        // Explicitly listed products are first, but unpublished/hidden/sold-out items
        // are never rendered, even if an editor enters their IDs manually.
        $manual = preg_split('/[,\s\x{060C}]+/u', (string)$manual_ids, -1, PREG_SPLIT_NO_EMPTY);
        foreach (array_slice((array)$manual, 0, 48) as $manual_id) {
            $candidate = absint($manual_id);
            if ($candidate > 0) $ids[] = $candidate;
        }
        // Linked Products -> Upsells gives store staff a native editable list.
        if (method_exists($product, 'get_upsell_ids')) {
            $ids = array_merge($ids, (array)$product->get_upsell_ids());
        }
        if (function_exists('wc_get_related_products')) {
            $ids = array_merge($ids, (array)wc_get_related_products($id, min(60, max(20, $limit * 5)), array($id)));
        }
        $found = array();
        $used = array($id => true);
        foreach ($ids as $candidate) {
            $pid = absint($candidate);
            if (!$pid || isset($used[$pid])) continue;
            $used[$pid] = true;
            $p = wc_get_product($pid);
            if (!$p || $p->get_status() !== 'publish' || !$p->is_visible() || !$p->is_in_stock() || $p->get_stock_status() !== 'instock') continue;
            if (method_exists($p, 'is_type') && $p->is_type('variation')) continue;
            $found[] = $p;
            if (count($found) >= $limit) break;
        }
        // Fallback: some catalogs have no WooCommerce related IDs or all linked
        // items are sold out. Gather available items from shared categories,
        // then from the same brand, and finally from recent available products.
        if (count($found) < $limit) {
            $categories = wp_get_post_terms($id, 'product_cat', array('fields' => 'ids'));
            $brands = array();
            foreach (array('pa_brand', 'product_brand', 'pwb-brand', 'yith_product_brand') as $taxonomy) {
                if (!taxonomy_exists($taxonomy)) continue;
                $terms = wp_get_post_terms($id, $taxonomy, array('fields' => 'ids'));
                if (!is_wp_error($terms) && $terms) { $brands[$taxonomy] = array_map('absint', $terms); break; }
            }
            $groups = array();
            if (!is_wp_error($categories) && $categories) {
                $groups[] = array(array('taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array_map('absint', $categories), 'include_children' => true));
            }
            foreach ($brands as $taxonomy => $term_ids) {
                $groups[] = array(array('taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => $term_ids));
            }
            $groups[] = array(); // Last resort: any published, in-stock products.
            foreach ($groups as $tax_filters) {
                if (count($found) >= $limit) break;
                $args = array(
                    'post_type' => 'product', 'post_status' => 'publish',
                    'posts_per_page' => min(48, max(12, $limit * 5)),
                    'post__not_in' => array_map('intval', array_keys($used)),
                    'fields' => 'ids', 'no_found_rows' => true,
                    'orderby' => 'date', 'order' => 'DESC',
                    'meta_query' => array(array('key' => '_stock_status', 'value' => 'instock')),
                );
                if ($tax_filters) $args['tax_query'] = $tax_filters;
                $query = new WP_Query($args);
                foreach ($query->posts as $pid) {
                    $pid = absint($pid);
                    if (!$pid || isset($used[$pid])) continue;
                    $used[$pid] = true;
                    $p = wc_get_product($pid);
                    if (!$p || $p->get_status() !== 'publish' || !$p->is_visible() || !$p->is_in_stock() || $p->get_stock_status() !== 'instock' || $p->is_type('variation')) continue;
                    $found[] = $p;
                    if (count($found) >= $limit) break;
                }
            }
        }
        if (!$found) return '';
        // This output uses the *same* card source/price/quantity/UTM selectors as
        // the homepage, not a reimplemented second buy button.
        ob_start(); ?>
        <section class="pgg-pdp__related" id="pgg-pdp-related" aria-label="محصولات مرتبط">
            <div class="pgg-pdp__related-heading">
                <div><span class="pgg-pdp__eyebrow-label">مخصوص دوست کوچولوت</span><h2>محصولات مرتبط و پیشنهادی</h2><p>کالاهای موجودی که ممکن است برای خریدت مناسب باشند</p></div>
                <a class="pgg-pdp__related-shop" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">مشاهده همه محصولات <span aria-hidden="true">←</span></a>
            </div>
            <div class="pgg-home pgg-home--mobile-2 pgg-pdp__related-home" dir="rtl">
                <div class="pgg-home__product-grid pgg-pdp__related-grid" data-pgg-related-products>
                    <?php foreach ($found as $p) $this->home->product_card($p, true); ?>
                </div>
            </div>
        </section>
        <?php return ob_get_clean();
    }
    public function shortcode($atts = array()) {
        // Prevent accidental recursion if someone inserts this shortcode into the product description.
        if ($this->rendering) return '';
        if (!function_exists('wc_get_product')) return current_user_can('manage_options') ? '<p>ابتدا افزونه ووکامرس را فعال کنید.</p>' : '';
        $atts = shortcode_atts(array('id' => 0, 'related' => 6, 'related_ids' => '', 'fast_buy' => 'yes', 'details' => 'yes'), $atts, 'pgg_product');
        $id = absint($atts['id']);
        if (!$id && function_exists('is_product') && is_product()) $id = (int)get_queried_object_id();
        if (!$id) {
            $id = get_the_ID();
            if (get_post_type($id) !== 'product') $id = 0;
        }
        $product = $id ? wc_get_product($id) : false;
        if (!$product || $product->get_status() !== 'publish' || !$product->is_visible()) {
            return current_user_can('manage_options') ? '<p class="pgg-pdp__notice">محصول عمومی و قابل نمایش پیدا نشد. در صفحه محصول از [pgg_product] و در برگه از [pgg_product id="123"] استفاده کنید.</p>' : '';
        }
        // The shortcode may execute in an Elementor layout rather than the main post loop.
        $previous_product = isset($GLOBALS['product']) ? $GLOBALS['product'] : null;
        $previous_post = isset($GLOBALS['post']) ? $GLOBALS['post'] : null;
        $needs_post_switch = !$previous_post instanceof WP_Post || (int)$previous_post->ID !== $id;
        if ($needs_post_switch) {
            $target = get_post($id);
            if ($target) { $GLOBALS['post'] = $target; setup_postdata($target); }
        }
        $GLOBALS['product'] = $product;
        $this->rendering = true;
        wp_enqueue_style('pgg-home-product');
        wp_enqueue_style('pgg-home-product-content');
        wp_enqueue_script('pgg-home-product');
        $this->home->mark_card_catalog_rendered();
        // All product cards (homepage and related section) use one shared cart engine.
        // Enqueue exactly one quantity controller and one set of card assets.
        $this->home->enqueue_card_assets();
        $quick = strtolower((string)$atts['fast_buy']) !== 'no' && $product->is_type('simple') && $product->is_purchasable() && $product->is_in_stock();
        $related_count = min(12, max(0, absint($atts['related'])));
        $description = $product->get_short_description();
        $link = $this->market_link($product);
        $categories = $this->categories($product);
        $brand = $this->home->product_brand_link($id);
        $stock_status = $product->get_stock_status();
        $rating = (float)$product->get_average_rating();
        $votes = (int)$product->get_rating_count();
        ob_start(); ?>
        <div class="pgg-pdp woocommerce" dir="rtl" data-pgg-pdp data-product-id="<?php echo (int)$product->get_id(); ?>">
            <?php if ($categories): ?><nav class="pgg-pdp__breadcrumbs" aria-label="دسته‌بندی‌های محصول"><a href="<?php echo esc_url(home_url('/shop/')); ?>">فروشگاه گوگولی</a><span aria-hidden="true"> / </span><?php echo wp_kses_post($categories); ?></nav><?php endif; ?>
            <div class="pgg-pdp__top">
                <?php echo $this->gallery($product); ?>
                <div class="pgg-pdp__content">
                    <div class="pgg-pdp__intro">
                        <div class="pgg-pdp__eyebrow"><span>🐾 انتخاب پت گوگولی</span>
                          <?php if (!$product->is_in_stock()): ?><span class="pgg-pdp__stock is-outstock">ناموجود</span>
                          <?php elseif ($stock_status === 'onbackorder'): ?><span class="pgg-pdp__stock is-backorder">قابل سفارش با تأخیر</span>
                          <?php else: ?><span class="pgg-pdp__stock is-instock">موجود در انبار</span><?php endif; ?>
                        </div>
                        <?php if ($brand): ?><a class="pgg-pdp__brand" href="<?php echo esc_url($brand['url']); ?>">برند <strong><?php echo esc_html($brand['name']); ?></strong></a><?php endif; ?>
                        <h1 class="pgg-pdp__title"><?php echo esc_html($product->get_name()); ?></h1>
                        <?php if ($votes > 0): ?><div class="pgg-pdp__rating"><span aria-hidden="true">★</span> <?php echo esc_html(number_format_i18n($rating, 1)); ?> از ۵ <small>(<?php echo esc_html(number_format_i18n($votes)); ?> نظر ثبت‌شده)</small></div><?php endif; ?>
                        
                        <nav class="pgg-pdp__jump-links" aria-label="دسترسی سریع به بخش‌های محصول"><a href="#pgg-pdp-purchase">قیمت و خرید</a><?php if (strtolower((string)$atts['details']) !== 'no'): ?><a href="#pgg-pdp-details">مشخصات و دیدگاه‌ها</a><?php endif; ?><?php if ($related_count): ?><a href="#pgg-pdp-related">محصولات مرتبط</a><?php endif; ?></nav>
                        <?php if ($description): ?><div class="pgg-pdp__lead"><?php echo wp_kses_post(apply_filters('woocommerce_short_description', $description)); ?></div><?php endif; ?>
                    </div>
                    <?php echo $this->highlight_attributes($product); ?>
                    <div class="pgg-pdp__purchase" id="pgg-pdp-purchase">
                        <div class="pgg-pdp__purchase-head"><span>قیمت و خرید</span><?php echo $this->discount($product); ?></div>
                        <div class="pgg-pdp__price"><?php echo wp_kses_post($product->get_price_html()); ?></div>
                        <?php if (!$product->is_in_stock()): ?>
                            <p class="pgg-pdp__unavailable">این کالا در حال حاضر موجود نیست.</p>
                        <?php elseif (!$product->is_purchasable()): ?>
                            <p class="pgg-pdp__unavailable">برای اطلاع از شرایط خرید با فروشگاه تماس بگیرید.</p>
                        <?php elseif ($quick): ?>
                            <?php echo $this->fast_buy($product); ?>
                        <?php else: ?>
                            <?php
                            $native_cart_html = $this->native_cart($product);
                            echo $native_cart_html;
                            // Some gateway versions inject their widget through the native WooCommerce form;
                            // others only register the shortcode. Show it once, never duplicate provider UI.
                            if (shortcode_exists('bwdk_add_to_cart_button')
                                && strpos($native_cart_html, 'digify-clickable-box-modal') === false
                                && strpos($native_cart_html, 'data-bwdk-context') === false) {
                                $provider_widget = do_shortcode('[bwdk_add_to_cart_button]');
                                if (is_string($provider_widget) && trim($provider_widget) !== '') {
                                    echo '<div class="pgg-pdp__provider-widget">'.$provider_widget.'</div>';
                                }
                            }
                            ?>
                        <?php endif; ?>
                        <?php if (class_exists('PGG_Home_Badge')) echo PGG_Home_Badge::instance()->render($product); ?>
                        <?php if ($link): ?><div class="pgg-pdp__market-wrap"><?php echo $link; ?></div><?php endif; ?>
                        <?php
                        // Keep the checkout/provider shortcode independently from the removed payment-options box.
                        // Only insert if the currently active gateway plugin has registered it. Avoid a
                        // second widget if WooCommerce's native add-to-cart form already rendered it.
                        if ($product->is_in_stock() && $product->is_purchasable() && shortcode_exists('bwdk_add_to_cart_button') && $quick) {
                            $provider_widget = do_shortcode('[bwdk_add_to_cart_button]');
                            if (is_string($provider_widget) && trim($provider_widget) !== '') {
                                echo '<div class="pgg-pdp__provider-widget">'.$provider_widget.'</div>'; // Shortcode is trusted plugin-generated HTML.
                            }
                        }
                        // Backward-compatible integration point for vendor-provided badge HTML.
                        // Legacy arbitrary payment HTML could contain nonfunctional buttons.
                        // Off by default; third-party extensions must explicitly opt in.
                        if (apply_filters('pgg_home_allow_legacy_payment_html',false,$product) === true) {
                            $payment_html = apply_filters('pgg_home_single_product_payment_html', '', $product);
                            if (is_string($payment_html) && $payment_html !== '') echo '<div class="pgg-pdp__payment-provider">'.wp_kses_post($payment_html).'</div>';
                        }
                        ?>
                        <p class="pgg-pdp__checkout-note">مبلغ نهایی و روش‌های پرداخت و ارسال در تسویه‌حساب نمایش داده می‌شوند.</p>
                    </div>
                </div>
            </div>
            <?php // Details first: on mobile the related grid no longer pushes WC tabs far down. ?>
            <?php if (strtolower((string)$atts['details']) !== 'no'): ?>
            <section class="pgg-pdp__details" id="pgg-pdp-details" aria-label="اطلاعات تکمیلی محصول">
                <div class="pgg-pdp__section-title"><div><span>قبل از خرید بیشتر بدان</span><h2>توضیحات، مشخصات و دیدگاه‌ها</h2></div></div>
                <?php if (function_exists('woocommerce_output_product_data_tabs')) woocommerce_output_product_data_tabs(); ?>
            </section>
            <?php endif; ?>
            <?php echo $this->related($product, $related_count, $atts['related_ids']); ?>
        </div>
        <?php
        $html = ob_get_clean();
        $this->rendering = false;
        $GLOBALS['product'] = $previous_product;
        if ($needs_post_switch) {
            $GLOBALS['post'] = $previous_post;
            if ($previous_post instanceof WP_Post) setup_postdata($previous_post);
        }
        return $html;
    }
}
