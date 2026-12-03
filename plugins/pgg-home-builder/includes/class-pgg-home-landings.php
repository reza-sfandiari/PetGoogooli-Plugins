<?php
/** Elementor-friendly landings; all product links/cards from WooCommerce, not duplicate static datasets. */
if (!defined('ABSPATH')) exit;
final class PGG_Home_Landings {
    private $home;
    public function __construct($home) {
        $this->home=$home;
        add_shortcode('pgg_amazing',array($this,'amazing'));
        add_shortcode('pgg_amazing_shop',array($this,'amazing_shop'));
        add_shortcode('pgg_festivals',array($this,'festivals'));
        add_shortcode('pgg_today_codes',array($this,'today_codes'));
    }
    private function assets() {
        wp_enqueue_style('pgg-home-front');
        wp_enqueue_style('pgg-home-cards-v2');
        wp_enqueue_style('pgg-home-quantity-css');
        wp_enqueue_style('pgg-home-landing',plugins_url('../assets/landings.css',__FILE__),array('pgg-home-front'),PGG_Home_Builder::VERSION);
        $this->home->mark_card_catalog_rendered();
        $this->home->enqueue_card_assets();
    }
    /** Full shop layout is now the default; layout=grid keeps the previous limited grid. */
    public function amazing_shop($atts=array()) {
        if (!class_exists('PGG_Home_Shop')) return '';
        return PGG_Home_Shop::instance($this->home)->amazing_shortcode($atts);
    }
    public function amazing($atts=array()) {
        if (!is_array($atts)) $atts=array();
        if (!isset($atts['layout']) || sanitize_key($atts['layout'])!=='grid') return $this->amazing_shop($atts);

        if (!function_exists('wc_get_product')) return '';
        $a=shortcode_atts(array('count'=>12,'title'=>'پیشنهادهای شگفت‌انگیز گوگولی'),$atts,'pgg_amazing');
        $cfg=$this->home->get_options()['sections']['amazing'] ?? array();
        if (!$cfg) return '';
        $cfg['count']=max(2,min(12,absint($a['count'])));
        $sort_map=array('date'=>'newest','popularity'=>'bestselling','price'=>'price_asc','price-desc'=>'price_desc');
        $raw=isset($_GET['orderby']) && is_scalar($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : 'date';
        $sort=$sort_map[$raw] ?? 'newest';
        $ids=$this->home->query_ids('amazing',$cfg,$sort);
        $this->assets();
        $title=sanitize_text_field($a['title']);
        ob_start();
        ?>
        <section class="pgg-home pgg-landing pgg-landing--amazing" dir="rtl" aria-label="<?php echo esc_attr($title); ?>">
          <div class="pgg-landing__hero"><span>✨ پیشنهادهای ویژه پت گوگولی</span><h2><?php echo esc_html($title); ?></h2></div>
          <nav class="pgg-landing__sort" aria-label="مرتب‌سازی پیشنهادها">
            <?php foreach(array('date'=>'جدیدترین','popularity'=>'پرفروش‌ترین','price'=>'ارزان‌ترین','price-desc'=>'گران‌ترین') as $key=>$label): ?>
              <a href="<?php echo esc_url(add_query_arg(array('orderby'=>$key,'pgg_hb_stock'=>1),get_permalink(get_queried_object_id()) ?: home_url('/'))); ?>" <?php if($key===$raw) echo 'aria-current="page"'; ?>><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
          </nav>
          <?php if(!$ids): ?><div class="pgg-landing__empty">در حال حاضر محصول موجودی برای پیشنهاد شگفت‌انگیز ثبت نشده است.</div>
          <?php else: ?><div class="pgg-home__product-grid"><?php foreach($ids as $id){$product=wc_get_product((int)$id);if($product&&$product->is_visible()&&$product->is_in_stock())$this->home->product_card($product);} ?></div><?php endif; ?>
        </section>
        <?php return ob_get_clean();
    }
    /** Vertical festival timeline with WP-admin dates and daily coupon schedules. */
    public function festivals($atts=array()) {
        if (!class_exists('PGG_Home_Festivals')) return '';
        return PGG_Home_Festivals::instance()->shortcode($atts);
    }
    /** Reusable code-of-the-day spotlight for Elementor blocks. */
    public function today_codes($atts=array()) {
        return class_exists('PGG_Home_Festivals') ? PGG_Home_Festivals::instance()->today_shortcode($atts) : '';
    }
}
