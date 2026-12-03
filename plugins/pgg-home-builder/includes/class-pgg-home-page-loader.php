<?php
/**
 * Petgoogooli page transition progress spinner + lightweight page-shaped skeleton.
 * Progressive enhancement: normal server-rendered content is never removed or hidden;
 * boot-time loader only exists when JS is available, and clears on DOMContentLoaded.
 */
if (!defined('ABSPATH')) exit;

final class PGG_Home_Page_Loader {
    private static $instance = null;

    public static function instance() {
        if (!self::$instance) self::$instance = new self();
        return self::$instance;
    }
    private function __construct() {
        add_action('wp_enqueue_scripts', array($this,'assets'), 20);
        // Early hook is important: it runs ahead of deferred or optimized scripts.
        // v2.7.47: correct layout on the FIRST PAINT, before Perfmatters' delayed CSS.
        add_filter('body_class', array($this, 'first_paint_body_class'), 10, 1);
        add_action('wp_head', array($this, 'critical_first_paint_css'), 0);
        add_action('wp_head', array($this,'boot_script'), 1);
        add_action('wp_body_open', array($this,'overlay'), 1);
    }
    private function enabled() {
        if (is_admin() || wp_doing_ajax() || is_feed() || is_robots() || is_trackback()) return false;
        if (function_exists('wp_is_json_request') && wp_is_json_request()) return false;
        return (bool)apply_filters('pgg_home_page_loader_enabled', true);
    }
    public function assets() {
        if (!$this->enabled()) return;
        wp_enqueue_style('pgg-home-page-loader', plugins_url('../assets/page-loader.css',__FILE__), array(), PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-home-page-loader', plugins_url('../assets/page-loader.js',__FILE__), array(), PGG_Home_Builder::VERSION, true);
    }
    /** Only pages powered by the Home Builder should receive these layout resets. */
    private function first_paint_context() {
        if (function_exists('is_shop') && is_shop()) return 'shop';
        if (function_exists('wc_get_page_id')) {
            $shop_page = (int) wc_get_page_id('shop');
            if ($shop_page > 0 && is_page($shop_page)) return 'shop';
        }
        if (is_front_page()) return 'home';
        return '';
    }

    public function first_paint_body_class($classes) {
        $context = $this->first_paint_context();
        if ($context !== '') {
            $classes[] = 'pgg-hb-first-paint';
            $classes[] = 'pgg-hb-first-paint--' . $context;
        }
        return $classes;
    }

    /**
     * Inline critical geometry ahead of all deferred CSS. This deliberately has
     * no JS, network request, or site-specific Elementor/template IDs. It fixes:
     * - the 100px top margin set by the Woo shop Elementor container;
     * - Woodmart's extra page-wrapper margin and content padding;
     * - mobile/desktop header double-render before theme CSS becomes available.
     * More detailed visual styles stay in the existing plugin CSS files.
     */
    public function critical_first_paint_css() {
        if (!$this->enabled() || $this->first_paint_context() === '') return;
        ?>
<style id="pgg-hb-critical-first-paint">
body.pgg-hb-first-paint .wd-page-content.main-page-wrapper{margin-top:0!important}
body.pgg-hb-first-paint .wd-content-layout{padding-block-start:1px!important}
body.pgg-hb-first-paint--shop .wd-content-area>.elementor>.e-con:first-child,
body.pgg-hb-first-paint--shop .wd-content-area>.elementor>.elementor-section:first-child{
  --margin-top:0px!important;--margin-block-start:0px!important;
  margin-top:0!important;margin-block-start:0!important
}
body.pgg-hb-first-paint .pgg-home{width:100%;max-width:100%;min-width:0;direction:rtl;box-sizing:border-box}
body.pgg-hb-first-paint .pgg-home__wrap{width:min(calc(100% - 32px),1240px);margin-inline:auto}
/* Reserve the same banner margins as frontend.css before optimized CSS arrives. */
body.pgg-hb-first-paint .pgg-home__hero{position:relative;margin-block:10px 22px}
body.pgg-hb-first-paint .pgg-home__hero-link{display:block;position:relative;width:100%;aspect-ratio:1521/530;overflow:hidden}
body.pgg-hb-first-paint .pgg-home__hero-slide{flex:0 0 100%;min-width:0;width:100%}
body.pgg-hb-first-paint .pgg-home__hero-track{display:flex;direction:ltr;overflow-x:auto;overflow-y:hidden}
@media(max-width:767px){
 body.pgg-hb-first-paint .pgg-home__wrap{width:calc(100% - 20px)}
 body.pgg-hb-first-paint .pgg-home__hero{margin-top:8px;margin-bottom:16px}
 body.pgg-hb-first-paint .pgg-home__hero-link{aspect-ratio:4/3}
}
@media(max-width:370px){
 body.pgg-hb-first-paint .pgg-home__wrap{width:calc(100% - 16px)}
}
@media(min-width:1025px){
 body.pgg-hb-first-paint .whb-hidden-desktop,
 body.pgg-hb-first-paint .pgg-hdr--mobile-only,
 body.pgg-hb-first-paint .pgg-hdr--full .pgg-hdr__mobile-header,
 body.pgg-hb-first-paint .pgg-hdr--full .pgg-hdr__full-mobile-search{display:none!important}
 body.pgg-hb-first-paint .pgg-hdr--full .pgg-hdr__desktop-header{
  display:grid!important;grid-template-columns:max-content minmax(0,1fr) max-content;
  min-height:56px;align-items:center;gap:8px;padding:4px 6px
 }
}
@media(max-width:1024px){
 body.pgg-hb-first-paint .whb-hidden-mobile,
 body.pgg-hb-first-paint .whb-visible-lg,
 body.pgg-hb-first-paint .pgg-hdr--full .pgg-hdr__desktop-header{display:none!important}
 body.pgg-hb-first-paint .pgg-hdr--full .pgg-hdr__mobile-header,
 body.pgg-hb-first-paint .pgg-hdr--mobile-only .pgg-hdr__mobile-header{
  display:grid!important;direction:rtl;grid-template-columns:40px minmax(0,1fr) 40px;
  align-items:center;gap:5px;min-height:40px;padding:0 9px
 }
 body.pgg-hb-first-paint .pgg-hdr__mobile-header>.pgg-hdr__logo{
  grid-column:2;grid-row:1;display:flex;align-items:center;justify-content:center;
  max-width:100%;min-width:0
 }
 body.pgg-hb-first-paint .pgg-hdr__mobile-action--menu{grid-column:1;grid-row:1}
 body.pgg-hb-first-paint .pgg-hdr__mobile-action--cart{grid-column:3;grid-row:1}
 body.pgg-hb-first-paint .pgg-hdr__mobile-action>a{display:flex;align-items:center;justify-content:center;flex-direction:column;min-height:40px;background:#fff9ec;border:1px solid #eccb88;border-radius:12px}
 body.pgg-hb-first-paint .pgg-hdr--mobile-only{display:block!important}
 body.pgg-hb-first-paint .pgg-hdr--full .pgg-hdr__full-mobile-search{display:flex!important}
 body.pgg-hb-first-paint .pgg-hdr__full-mobile-search{padding:2px 10px 7px}
 body.pgg-hb-first-paint .pgg-hdr__mobile-search{position:static!important;padding:2px 9px 4px;inset:auto!important}
 body.pgg-hb-first-paint .pgg-hdr__mobile-header>.pgg-hdr__logo img{
  display:block;max-height:34px;max-width:128px;width:auto;height:auto;object-fit:contain
 }
}
</style>
        <?php
    }

    public function boot_script() {
        // Dismiss at DOM readiness, independently of delayed footer scripts or images.
        if (!$this->enabled() || !apply_filters('pgg_home_initial_skeleton_enabled', true)) return;
        // No network dependency: the initial loader can dismiss even if the
        // enqueued JS is delayed by Perfmatters, an ad blocker, or a theme.
        ?>
<script id="pgg-page-loader-boot">(function(){
  var html=document.documentElement;
  html.classList.add('pgg-loader-booting');
  function ready(){html.classList.remove('pgg-loader-booting','pgg-loader-navigating');}
  document.addEventListener('DOMContentLoaded',ready,{once:true});
  window.addEventListener('pageshow',ready);
  document.addEventListener('keydown',function(e){if(e.key==='Escape')ready();});
  if(document.readyState!=='loading')ready();
  // Fail safe: never keep a loader above usable content indefinitely.
  setTimeout(ready,8000);
})();</script>
        <?php
    }
    private function context() {
        if (function_exists('is_checkout') && is_checkout()) return 'checkout';
        if (function_exists('is_cart') && is_cart()) return 'cart';
        if (function_exists('is_product') && is_product()) return 'product';
        if ((function_exists('is_shop') && is_shop()) || (function_exists('is_product_category') && is_product_category()) || (function_exists('is_product_tag') && is_product_tag())) return 'catalog';
        if (is_front_page()) return 'home';
        if (is_page()) {
            $page = get_queried_object();
            if ($page instanceof WP_Post) {
                // Elementor shortcodes may not be present in post_content,
                // so use the known category/brand page slug as an extra hint.
                $slug = $page->post_name;
                if ($slug==='product-category' || $slug==='brands') return 'categories';
            }
        }
        return 'generic';
    }
    public function overlay() {
        if (!$this->enabled()) return;
        $kind = $this->context();
        ?>
<div class="pgg-page-loader pgg-page-loader--<?php echo esc_attr($kind); ?>" role="status" aria-label="در حال آماده‌سازی صفحه" aria-live="polite">
  <div class="pgg-page-loader__shell" dir="rtl">
    <div class="pgg-page-loader__header" aria-hidden="true"><span class="pgg-page-loader__mark"></span><span class="pgg-page-loader__header-lines"><i></i><i></i></span><span class="pgg-page-loader__header-pill"></span></div>
    <div class="pgg-page-loader__message"><svg class="pgg-page-loader__spinner" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><circle class="pgg-page-loader__spinner-track" cx="24" cy="24" r="20"/><circle class="pgg-page-loader__spinner-arc" cx="24" cy="24" r="20"/></svg><span data-pgg-loader-message>در حال آماده‌سازی صفحه…</span></div>
    <div class="pgg-page-loader__hero pgg-page-loader__shimmer" aria-hidden="true"><span></span><span></span></div>
    <div class="pgg-page-loader__layout"><aside class="pgg-page-loader__sidebar" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></aside>
    <div class="pgg-page-loader__cards" aria-hidden="true">
      <?php for($i=0;$i<4;$i++): ?><div class="pgg-page-loader__card"><span class="pgg-page-loader__image pgg-page-loader__shimmer"></span><span class="pgg-page-loader__line pgg-page-loader__shimmer"></span><span class="pgg-page-loader__line pgg-page-loader__line--short pgg-page-loader__shimmer"></span><span class="pgg-page-loader__price pgg-page-loader__shimmer"></span></div><?php endfor; ?>
    </div></div>
  </div>
</div>
        <?php
    }
}
