<?php
/**
 * Plugin Name: Petgoogooli Home Builder
 * Description: صفحه اصلی سبک، واکنش‌گرا و قابل مدیریت برای ووکامرس و وودمارت؛ همراه مرتب‌سازی واقعی محصولات.
 * Version: 2.7.144
 * Requires at least: 6.1
 * Requires PHP: 7.4
 * Text Domain: pgg-home-builder
 * Author: Petgoogooli
 */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/includes/class-pgg-home-url-router.php';
require_once __DIR__ . '/includes/class-pgg-home-work-lock.php';
require_once __DIR__ . '/includes/class-pgg-home-perfmatters.php';
require_once __DIR__ . '/includes/class-pgg-home-expiry.php';
require_once __DIR__ . '/includes/class-pgg-home-brand.php';
require_once __DIR__ . '/includes/class-pgg-home-search-terms.php';
require_once __DIR__ . '/includes/class-pgg-home-environment.php';
PGG_Home_Environment::boot();
PGG_Home_Expiry::boot();

final class PGG_Home_Builder {
    const VERSION = '2.7.144';
    const OPTION = 'pgg_home_builder_options';
    const VIEW_META = '_pgg_home_view_count';
    const SECTION_KEYS = array('campaign', 'amazing', 'bulk', 'economic', 'accessories', 'latest');
    private const LEGACY_BULK_IDS = array(6332,6321,4943,7030,4342,15657,3307,15788);
    private static $instance = null;
    private $rendered_home = false;
    private $product_revision_bumped = false;
    private $options_cache = null;
    private $light_home_rendering = false;

    public static function instance() {
        if (!self::$instance) self::$instance = new self();
        return self::$instance;
    }
    private function __construct() {
        add_action('admin_menu', array($this, 'admin_menu'));
        add_action('admin_post_pgg_home_save', array($this, 'save_settings'));
        add_action('admin_enqueue_scripts', array($this, 'admin_assets'));
        add_shortcode('pgg_home', array($this, 'shortcode'));
        add_shortcode('pgg_home_categories', array($this, 'categories_shortcode'));
        add_shortcode('pgg_home_faq', array($this, 'faq_shortcode'));
        add_shortcode('pgg_home_location', array($this, 'location_shortcode'));
        add_shortcode('pgg_brands', array($this, 'brands_directory_shortcode'));
        PGG_Home_Blog::boot();
        // Classic WooCommerce cart with Petgoogooli visuals. The cart and checkout logic remain native.
        PGG_Home_Modern_Cart::boot();
        PGG_Home_Elementor_Woodmart::boot();
        new PGG_Home_Categories();
        if (class_exists('PGG_Home_Landings')) new PGG_Home_Landings($this);
        if (class_exists('PGG_Home_Festivals')) PGG_Home_Festivals::instance();
        // Upgrade legacy campaign shortcode output to the shared product cards.
        add_filter('do_shortcode_tag', array($this, 'campaign_cards_shortcode_output'), 20, 4);
        add_action('wp_enqueue_scripts', array($this, 'campaign_cards_page_assets'), 30);
        if (class_exists('PGG_Home_Dynamic')) new PGG_Home_Dynamic($this);
        add_action('wp_footer',array($this,'render_floating_cart'),5);
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_sitewide_card_polish'), 60);
        add_action('wp_enqueue_scripts', array($this, 'woodmart_search_assets'), 25);
        // Preload the ACTUAL first hero image before the HTML is parsed (responsive mobile/desktop).
        add_action('wp_head', array($this, 'preload_first_hero_image'), 2);
        add_action('template_redirect', array($this, 'count_product_view'), 11);
        // Short-lived product-list caches are refreshed on catalog edits.
        add_action('save_post_product', array($this, 'invalidate_product_cache'), 20, 1);
        // Term-only edits (campaign tag/expiry/category) may not call save_post_product.
        add_action('set_object_terms', array($this, 'invalidate_product_terms_cache'), 20, 6);
        add_action('woocommerce_product_set_stock', array($this, 'invalidate_product_cache'), 20, 1);
        add_action('woocommerce_variation_set_stock', array($this, 'invalidate_product_cache'), 20, 1);
        add_action('woocommerce_product_set_stock_status', array($this, 'invalidate_product_cache'), 20, 1);
        add_action('woocommerce_variation_set_stock_status', array($this, 'invalidate_product_cache'), 20, 1);
        add_action('created_product_cat', array($this, 'invalidate_product_cache'), 20, 1);
        add_action('edited_product_cat', array($this, 'invalidate_product_cache'), 20, 1);
        add_action('delete_product_cat', array($this, 'invalidate_product_cache'), 20, 1);
        add_action('woocommerce_product_query', array($this, 'catalog_filters'), 99, 2);
        // Enforce a public in-stock catalog across WooCommerce, Woodmart and product widgets.
        // Never touch admin, POS, REST, checkout, order records or the product's direct URL.
        add_filter('option_woocommerce_hide_out_of_stock_items', array($this, 'public_hide_unavailable_option'), 20, 1);
        add_action('pre_get_posts', array($this, 'public_instock_product_queries'), 90, 1);
        // Extend the existing plugin in place; no parallel plugin or options table.
        if (class_exists('PGG_Home_Integration')) PGG_Home_Integration::instance($this);
        if (class_exists('PGG_Home_Shell')) PGG_Home_Shell::instance($this);
        if (class_exists('PGG_Home_Page_Loader')) PGG_Home_Page_Loader::instance();
        if (class_exists('PGG_Home_Shop')) PGG_Home_Shop::instance($this);
        if (class_exists('PGG_Home_Product')) PGG_Home_Product::instance($this);
        if (class_exists('PGG_Home_Badge')) PGG_Home_Badge::instance();
        if (class_exists('PGG_Home_Menu_Organizer')) PGG_Home_Menu_Organizer::instance();
        if (class_exists('PGG_Home_Header_Shortcodes')) PGG_Home_Header_Shortcodes::instance($this);
        add_action('add_meta_boxes_product', array($this,'market_box'));
        add_action('save_post_product', array($this,'save_market'),15,2);

    }

    /**
     * v2.7.58: Prioritize the true first-slide LCP asset instead of an unrelated
     * blog/card image. Media queries ensure only one variant is requested.
     * This does not expose session/cart data and does not rely on JS.
     */
    public function preload_first_hero_image() {
        if (is_admin() || !is_front_page() || is_feed()) return;
        $options = $this->options();
        if (empty($options['slides']) || !is_array($options['slides'])) return;
        $first = null;
        foreach ($options['slides'] as $slide) {
            if (!is_array($slide)) continue;
            if (!empty($slide['desktop']) || !empty($slide['mobile'])) {
                $first = $slide;
                break;
            }
        }
        if (!$first) return;
        $desktop = !empty($first['desktop']) ? $first['desktop'] : $first['mobile'];
        $mobile = !empty($first['mobile']) ? $first['mobile'] : $desktop;
        if (!is_string($desktop) || !is_string($mobile)) return;
        if ($desktop === $mobile) {
            echo '<link rel="preload" as="image" href="' . esc_url($desktop) . '" fetchpriority="high">' . "\n";
            return;
        }
        echo '<link rel="preload" as="image" href="' . esc_url($mobile) . '" media="(max-width: 767px)" fetchpriority="high">' . "\n";
        echo '<link rel="preload" as="image" href="' . esc_url($desktop) . '" media="(min-width: 768px)" fetchpriority="high">' . "\n";
    }

    /** Keep AJAX cards identical to the initial lightweight homepage. */
    public function with_home_card_mode($light, $render) {
        $previous = $this->light_home_rendering;
        $this->light_home_rendering = (bool)$light;
        try { return $render(); }
        finally { $this->light_home_rendering = $previous; }
    }
    public function invalidate_product_cache($unused=null) {
        // WooCommerce can emit several stock hooks in the same request;
        // prevent duplicate cache revision writes under checkout/POS load.
        if ($this->product_revision_bumped) return;
        $this->product_revision_bumped = true;
        update_option('pgg_home_product_revision', (int)get_option('pgg_home_product_revision', 0)+1, false);
    }

    public function invalidate_product_terms_cache($object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids) {
        if (!in_array((string)$taxonomy, array('product_cat', 'product_tag', 'pa_expired'), true)) return;
        if (get_post_type((int)$object_id) !== 'product') return;
        $this->invalidate_product_cache();
    }

    public static function blog_url($options = array()) {
        if (!empty($options['blog_link'])) return PGG_Home_URL_Router::resolve($options['blog_link']);
        $posts_page = (int) get_option('page_for_posts');
        $url = $posts_page ? get_permalink($posts_page) : false;
        return $url ?: home_url('/وبلاگ/');
    }

    public static function defaults() {
        return array(
            'slides' => array(),
            'intro_title' => 'پت گوگولی؛ همراه دوست‌های پشمالوی شما',
            'intro_text' => 'عشق به حیوانات از گوگولی شروع میشه!',
            'intro_link' => '/shop/',
            'intro_link_text' => 'مشاهده محصولات',
            'blog_text' => 'راهنمای نگهداری از حیوانات خانگی',
            'blog_archive_override_enabled' => 0,
            'blog_link' => self::blog_url(),
            'blog_image' => '',
            'blog_image_alt' => 'فندوق خانم، گربه پت گوگولی',
            // New lightweight presentation is view-only: saved sections are never deleted.
            'home_light_mode' => 1,
            'home_light_card_limit' => 4,
            'home_light_sections' => 'campaign,amazing,bulk,latest',
            'orders_enabled' => 1,
            'journey_enabled' => 1,
            'campaign_provider_enabled' => 1,
            'campaign_provider_order' => 25,
            'location_title' => 'فروشگاه پت گوگولی',
            'location_link' => '',
            'location_cta_text' => 'برای مسیریابی کلیک کنید',
            'location_image' => '',
            'location_image_alt' => 'تصویر مسیریابی به فروشگاه پت گوگولی',
            'views_enabled' => 1,
            'views_live_writes' => 0,
            'mobile_cols' => 2,
            'quick_nav_enabled' => 1,
            'shell_enabled'=>0, 'shell_scope'=>'home', 'shell_hide_theme'=>1, 'shell_mobile_bottom'=>1, 'shell_desktop_layout'=>'modern',
            'floating_cart_enabled'=>1, 'discovery_entry_enabled'=>1,
            'woodmart_search_ui_enabled'=>1, 'woodmart_search_suggestions'=>8,
            'woodmart_elementor_cards_enabled'=>0,
            'woodmart_elementor_cards_sitewide'=>0,
            'woodmart_elementor_fast_quickview'=>1,
            'shop_archive_enabled'=>0,
            'shell_logo'=>'', 'shell_promo'=>'به دنیای پت گوگولی خوش آمدید 🐾', 'shell_promo_url'=>'/shop/',
            'shell_search_placeholder'=>'غذای گربه، سگ، برند یا محصول را جست‌وجو کن…', 'shell_contact'=>'',
            'mobile_sidebar_enabled'=>1, 'mobile_sidebar_min_order'=>0, 'mobile_sidebar_free_tehran'=>0,
            'shell_nav_category_label'=>'دسته‌بندی', 'shell_nav_category_url'=>'/product-category/',
            'shell_nav_offers_label'=>'پیشنهادها', 'shell_nav_offers_url'=>'/#pgg-section-amazing',
            'cards_advanced'=>1,'cards_auto_preview'=>1,'cards_preview_delay'=>4000,
            'cards_show_brand'=>1,'cards_show_rating'=>1,'cards_show_specs'=>1,'cards_show_description'=>1,
            // Off by default until payment-provider eligibility / installment terms are verified.
            'cards_installment_mode'=>'off',
            'sections' => array(
                'campaign' => array('enabled'=>1,'order'=>10,'title'=>'کمپین گوگولی','subtitle'=>'پیشنهادهای منتخب فروشگاه','source'=>'manual','term'=>'','ids'=>'18990,18994,19140,7144,5787,4241,14436,13913','count'=>8,'default_sort'=>'newest','url'=>'/product-tag/googooli-campaign/','sorting'=>1,'only_instock'=>1,'button_enabled'=>1,'button_text'=>'مشاهده کمپین گوگولی'),
                'amazing' => array('enabled'=>1,'order'=>20,'title'=>'شگفت‌انگیز','subtitle'=>'انتخاب‌های ویژه با تنوع روزانه و قیمت به‌روز','source'=>'woodmart_special','term'=>'','ids'=>'1923,5031,6003,8912,15233,7057','woodmart_terms'=>'2274,2581,2013','count'=>12,'default_sort'=>'newest','url'=>'/پیشنهاد-شگفت-انگیز-پت-گوگولی/','sorting'=>1,'only_instock'=>1,'button_enabled'=>1,'button_text'=>'مشاهده پیشنهادهای شگفت‌انگیز'),
                'bulk' => array('enabled'=>1,'order'=>40,'title'=>'غذای خشک فله‌ای','subtitle'=>'در بسته‌بندی یک کیلویی','source'=>'tag','term'=>'bulk','ids'=>'','count'=>8,'default_sort'=>'bestselling','url'=>'/product-tag/bulk/','sorting'=>1,'only_instock'=>1,'button_enabled'=>1,'button_text'=>'مشاهده غذای فله‌ای'),
                'economic' => array('enabled'=>1,'order'=>45,'title'=>'اقتصادی','subtitle'=>'محصولات تخفیف‌دار با قیمت مناسب','source'=>'sale','term'=>'','ids'=>'','count'=>8,'default_sort'=>'price_asc','url'=>'/shop/?orderby=price','sorting'=>1,'only_instock'=>1,'button_enabled'=>1,'button_text'=>'مشاهده محصولات اقتصادی'),
                'accessories' => array('enabled'=>1,'order'=>48,'title'=>'اکسسوری و اسباب‌بازی','subtitle'=>'بازی، سرگرمی و لوازم جانبی دوست‌های گوگولی','source'=>'accessories','term'=>'','ids'=>'','count'=>8,'default_sort'=>'bestselling','url'=>'/shop/','sorting'=>1,'only_instock'=>1,'button_enabled'=>1,'button_text'=>'مشاهده همه اکسسوری‌ها و اسباب‌بازی‌ها'),
                'latest' => array('enabled'=>1,'order'=>50,'title'=>'جدیدترین محصولات','subtitle'=>'تازه به پت گوگولی رسیده‌اند','source'=>'all','term'=>'','ids'=>'','count'=>8,'default_sort'=>'newest','url'=>'/shop/','sorting'=>1,'only_instock'=>1,'button_enabled'=>0,'button_text'=>'مشاهده همه محصولات'),
            ),
            'tiles' => array(
                array('title'=>'غذای گربه','subtitle'=>'غذای خشک و تر','link'=>'/product-category/cat/cat-food/','emoji'=>'🐈'),
                array('title'=>'غذای سگ','subtitle'=>'انتخاب‌های متنوع','link'=>'/product-category/dogs/dog-food/','emoji'=>'🐕'),
                array('title'=>'تشویقی گربه','subtitle'=>'خوشمزه و مقوی','link'=>'/product-category/cat/cat-treats/','emoji'=>'🐟'),
                array('title'=>'تشویقی سگ','subtitle'=>'جایزه و آموزش','link'=>'/product-category/dogs/dog-treats-supplements/','emoji'=>'🦴'),
                array('title'=>'اسباب‌بازی','subtitle'=>'بازی و سرگرمی','link'=>'/shop/','emoji'=>'🎾'),
                array('title'=>'خاک گربه','subtitle'=>'بهداشت و نظافت','link'=>'/shop/','emoji'=>'✨'),
            ),
            'tiles_enabled' => 1,
            'tiles_order' => 30,
            // Brands can be loaded from WooCommerce brand terms or entered manually.
            'brands_enabled' => 1,
            'brands_order' => 35,
            'brands_title' => 'برندهای محبوب',
            'brands_subtitle' => 'برندهای موردعلاقه دوست‌های گوگولی',
            'brands_source' => 'taxonomy',
            'brands_taxonomy' => 'auto',
            'brands_sort' => 'popular',
            'brands_term_ids' => '',
            'brands_count' => 12,
            'brands_show_count' => 0,
            'brands_all_link' => '/brands/',
            'brands_manual' => array(),
            'faq_enabled' => 1,
            'faq_order' => 60,
            'faq_image' => '',
            'faq_image_alt' => 'پرسش‌های متداول پت گوگولی',
            'faqs' => array(
                array('q'=>'آیا می‌توانم محصولات را در محل تحویل بگیرم؟','a'=>'بله، پس از ثبت سفارش محصولات به آدرس شما در شهرهای مختلف ایران، با روش‌های حمل‌ونقل موجود ارسال می‌شوند. اگر در شهر شما امکان تحویل حضوری از انبار پت گوگولی وجود داشته باشد، می‌توانید با هماهنگی پشتیبانی سفارش را حضوری تحویل بگیرید. امکان تحویل حضوری به موقعیت و انبارهای فعال فروشگاه بستگی دارد.'),
                array('q'=>'آیا تمامی محصولات موجود در پت گوگولی اصل هستند؟','a'=>'بله، محصولات پت گوگولی از تأمین‌کنندگان معتبر داخلی و خارجی تهیه می‌شوند و با ضمانت اصالت کالا عرضه می‌گردند.'),
                array('q'=>'چقدر زمان می‌برد تا سفارش من تحویل داده شود؟','a'=>'بسته به منطقه و روش ارسال انتخابی، زمان تحویل سفارش می‌تواند از چند ساعت تا ۵ روز کاری متغیر باشد. برای پیگیری وضعیت سفارش می‌توانید به بخش سفارش‌های حساب کاربری مراجعه کنید.'),
            ),
        );
    }
    private function options() {
        if (is_array($this->options_cache)) return $this->options_cache;
        $current = get_option(self::OPTION, array());
        if (!is_array($current)) $current = array();
        $defaults = self::defaults();
        $merged = array_merge($defaults, $current);
        // Upgrade the unchanged starter slogan and lightweight section selection at read time.
        // Custom admin text and manually configured non-default section lists remain untouched.
        if (($current['intro_text'] ?? '') === 'غذا، تشویقی و لوازم حیوانات خانگی را با انتخابی ساده و خریدی مطمئن پیدا کنید.') {
            $merged['intro_text'] = $defaults['intro_text'];
        }
        if (($current['home_light_sections'] ?? '') === 'campaign,bulk,latest') {
            $merged['home_light_sections'] = $defaults['home_light_sections'];
        }
        $merged['home_light_card_limit'] = max(2, min(4, (int)($merged['home_light_card_limit'] ?? 4)));
        // Safely refresh only the three untouched legacy FAQ defaults. Never overwrite
        // genuinely customized questions or answers saved by the shop administrator.
        $legacy_questions = array('آیا محصولات پت گوگولی اصل هستند؟', 'ارسال سفارش‌ها چگونه انجام می‌شود؟', 'آیا امکان دریافت مشاوره قبل از خرید وجود دارد؟');
        $stored_faqs = isset($current['faqs']) && is_array($current['faqs']) ? array_values($current['faqs']) : array();
        $legacy_answers = array(
            'محصولات فروشگاه از تأمین‌کنندگان معتبر تهیه می‌شوند. برای اطلاعات بیشتر می‌توانید با پشتیبانی تماس بگیرید.',
            'روش و هزینه ارسال در مرحله ثبت سفارش با توجه به آدرس و گزینه‌های موجود مشخص می‌شود.',
            'بله، برای انتخاب محصول مناسب می‌توانید با پشتیبانی فروشگاه تماس بگیرید.',
        );
        if (count($stored_faqs) === 3) {
            $is_legacy = true;
            foreach ($stored_faqs as $idx => $row) {
                if (!is_array($row) || ($row['q'] ?? '') !== $legacy_questions[$idx] || ($row['a'] ?? '') !== $legacy_answers[$idx]) {
                    $is_legacy = false;
                    break;
                }
            }
            if ($is_legacy) $merged['faqs'] = $defaults['faqs'];
        }
        $merged['sections'] = $defaults['sections'];
        if (isset($current['sections']) && is_array($current['sections'])) {
            foreach (self::SECTION_KEYS as $key) {
                if (isset($current['sections'][$key]) && is_array($current['sections'][$key])) {
                    $merged['sections'][$key] = array_merge($defaults['sections'][$key], $current['sections'][$key]);
                }
            }
        }
        // v2.7.35: migrate ONLY the untouched starter Amazing IDs to the real
        // Woodmart-editor source. Explicitly curated store selections survive.
        $stored_amazing = isset($current['sections']['amazing']) && is_array($current['sections']['amazing']) ? $current['sections']['amazing'] : array();
        $starter_amazing_ids = '14907,12222,4064,8270,2091,6291,12211,14887';
        $stored_ids = implode(',',array_values(array_filter(array_map('absint',preg_split('/[^0-9]+/',(string)($stored_amazing['ids'] ?? ''))))));
        if (($stored_amazing['source'] ?? '') === 'manual' && $stored_ids === $starter_amazing_ids) {
            $merged['sections']['amazing']['source'] = 'woodmart_special';
            $merged['sections']['amazing']['ids'] = $defaults['sections']['amazing']['ids'];
            $merged['sections']['amazing']['woodmart_terms'] = $defaults['sections']['amazing']['woodmart_terms'];
            if ((int)($stored_amazing['count'] ?? 8) === 8) $merged['sections']['amazing']['count'] = 12;
        }
        // Route only the former stock one-kilogram bulk landing to its canonical WooCommerce tag.
        // Preserve any URL explicitly customized by the store administrator.
        $bulk_url = (string)($merged['sections']['bulk']['url'] ?? '');
        $bulk_path = wp_parse_url($bulk_url, PHP_URL_PATH);
        if (is_string($bulk_path) && in_array(rtrim(rawurldecode($bulk_path), '/'), array('/غذا-خشک-فله-ای-در-بسته-بندی-یک-کیلویی'), true)) {
            $merged['sections']['bulk']['url'] = '/product-tag/bulk/';
        }
        // v2.4.3: Retire the broken public 'featured' sort without mutating
        // stored section settings or deleting manually curated WooCommerce IDs.
        foreach (self::SECTION_KEYS as $section_key) {
            if (($merged['sections'][$section_key]['default_sort'] ?? '') === 'featured') {
                $merged['sections'][$section_key]['default_sort'] = 'newest';
            }
        }
        // v2.7.105: there is only one Home Builder card renderer. This flag is
        // read-only compatibility metadata, not a switch back to legacy markup.
        $merged['cards_advanced'] = 1;
        // Numeric arrays must be replaced, not recursively merged: deleting a slide must persist.
        $this->options_cache = PGG_Home_URL_Router::options($merged);
        return $this->options_cache;
    }
    public function get_options(){return $this->options();}
    public function market_box(){add_meta_box('pgg_market_link','لینک خرید دیجی‌کالا (اختیاری)',array($this,'market_box_html'),'product','side');}
    public function market_box_html($post){
        wp_nonce_field('pgg_market_link','pgg_market_nonce');
        $val=get_post_meta($post->ID,'_pgg_digikala_url',true);
        echo '<p>لینک معتبر همین محصول را ثبت کنید. بدون لینک دکمه خارجی نمایش داده نمی‌شود.</p><input name="pgg_digikala_url" type="url" style="width:100%" value="'.esc_attr($val).'" placeholder="https://www.digikala.com/product/...">';
    }
    public function save_market($id,$post){
        if(wp_is_post_revision($id)||!current_user_can('edit_post',$id)||empty($_POST['pgg_market_nonce'])||!is_string($_POST['pgg_market_nonce']))return;
        if(!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pgg_market_nonce'])),'pgg_market_link'))return;
        $val=isset($_POST['pgg_digikala_url'])&&is_string($_POST['pgg_digikala_url'])?esc_url_raw(wp_unslash($_POST['pgg_digikala_url'])):'';
        $host=strtolower((string)wp_parse_url($val,PHP_URL_HOST));
        if($val&&in_array($host,array('www.digikala.com','digikala.com'),true))update_post_meta($id,'_pgg_digikala_url',$val);
        else delete_post_meta($id,'_pgg_digikala_url');
    }
    public function admin_menu() {
        add_menu_page('صفحه اصلی گوگولی', 'خانه گوگولی', 'manage_options', 'pgg-home-builder', array($this, 'admin_page'), 'dashicons-store', 58);
    }
    public function admin_assets($hook) {
        if ($hook !== 'toplevel_page_pgg-home-builder') return;
        wp_enqueue_media();
        wp_enqueue_style('pgg-home-admin-ui', plugins_url('assets/admin-ui.css', __FILE__), array(), self::VERSION);
        wp_enqueue_style('pgg-home-admin-shortcodes', plugins_url('assets/shortcodes-admin.css', __FILE__), array('pgg-home-admin-ui'), self::VERSION);
        wp_enqueue_script('pgg-home-admin', plugins_url('assets/admin.js', __FILE__), array(), self::VERSION, true);
        wp_enqueue_script('pgg-home-admin-ui', plugins_url('assets/admin-ui.js', __FILE__), array(), self::VERSION, true);
    }
    private function allowed_sources() { return array('manual','category','tag','sale','featured','all','accessories','woodmart_special'); }
    public static function sort_options() {
        return array('views'=>'پربازدیدترین','bestselling'=>'پرفروش‌ترین','price_asc'=>'ارزان‌ترین','price_desc'=>'گران‌ترین','newest'=>'جدیدترین');
    }
    private function sanitize_link($val) {
        $val = trim((string)$val);
        if ($val === '') return '';
        // WordPress escapes and sanitizes relative or absolute URLs; forbid scripts.
        return esc_url_raw($val);
    }
    public function save_settings() {
        if (!current_user_can('manage_options')) wp_die('دسترسی غیرمجاز');
        check_admin_referer('pgg_home_save');
        $raw = isset($_POST['pgg']) && is_array($_POST['pgg']) ? wp_unslash($_POST['pgg']) : array();
        $old = $this->options();
        $next = array();
        foreach (array('intro_title','intro_text','intro_link_text','blog_text','blog_image_alt','faq_image_alt','location_title','location_cta_text','location_image_alt','brands_title','brands_subtitle','shell_promo','shell_search_placeholder','shell_contact','shell_nav_category_label','shell_nav_offers_label') as $key) {
            $next[$key] = sanitize_text_field($raw[$key] ?? '');
        }
        foreach (array('intro_link','blog_link','blog_image','faq_image','location_link','location_image','brands_all_link','shell_logo','shell_promo_url','shell_nav_category_url','shell_nav_offers_url') as $key) $next[$key] = $this->sanitize_link($raw[$key] ?? '');
        foreach (array('home_light_mode','views_live_writes','tiles_enabled','faq_enabled','brands_enabled','brands_show_count','orders_enabled','journey_enabled','campaign_provider_enabled','quick_nav_enabled','mobile_sidebar_enabled','shell_enabled','shell_hide_theme','shell_mobile_bottom','floating_cart_enabled','discovery_entry_enabled','blog_archive_override_enabled','woodmart_search_ui_enabled','woodmart_elementor_cards_enabled','woodmart_elementor_cards_sitewide','woodmart_elementor_fast_quickview','shop_archive_enabled','cards_advanced','cards_auto_preview','cards_show_brand','cards_show_rating','cards_show_specs') as $key) $next[$key] = !empty($raw[$key]) ? 1 : 0;
        $next['views_enabled'] = $old['views_enabled']; // Retain the old option for rollback.
        // Legacy rendering was retired; preserve the setting as enabled.
        $next['cards_advanced'] = 1;
        // Deprecated description setting is kept in saved options for rollback compatibility.
        $next['cards_show_description'] = !empty($old['cards_show_description']) ? 1 : 0;
        $installment_mode = isset($raw['cards_installment_mode']) ? sanitize_key($raw['cards_installment_mode']) : 'off';
        $next['cards_installment_mode'] = in_array($installment_mode,array('off','verified'),true) ? $installment_mode : 'off';
        $next['shell_scope']=(($raw['shell_scope']??'home')==='sitewide')?'sitewide':'home';
        $next['shell_desktop_layout'] = (($raw['shell_desktop_layout'] ?? 'modern') === 'legacy') ? 'legacy' : 'modern';
        $next['cards_preview_delay']=max(2000,min(10000,absint($raw['cards_preview_delay']??4000)));
        $next['woodmart_search_suggestions'] = max(4,min(12,absint($raw['woodmart_search_suggestions']??8)));
        // Amounts in the store's displayed currency (typically تومان). Zero disables numeric claims.
        foreach (array('mobile_sidebar_min_order','mobile_sidebar_free_tehran') as $amount_key) {
            $next[$amount_key] = min(10000000000, max(0, absint($raw[$amount_key] ?? 0)));
        }
        $next['home_light_card_limit'] = max(2, min(4, absint($raw['home_light_card_limit'] ?? $old['home_light_card_limit'] ?? 4)));
        $requested_light_sections = array_map('sanitize_key', array_map('trim', explode(',', (string)($raw['home_light_sections'] ?? 'campaign,amazing,bulk,latest'))));
        $requested_light_sections = array_slice(array_values(array_unique(array_intersect($requested_light_sections, self::SECTION_KEYS))), 0, 4);
        $next['home_light_sections'] = $requested_light_sections ? implode(',', $requested_light_sections) : 'campaign,amazing,bulk,latest';
        $next['campaign_provider_order'] = max(0, min(100, absint($raw['campaign_provider_order'] ?? 25)));
        $next['mobile_cols'] = (isset($raw['mobile_cols']) && (string)$raw['mobile_cols'] === '1') ? 1 : 2;
        $next['tiles_order'] = max(0, min(100, absint($raw['tiles_order'] ?? 30)));
        // v1.0.0 rendered this setting but never saved it.
        $next['faq_order'] = max(0, min(100, absint($raw['faq_order'] ?? 60)));
        $next['brands_order'] = max(0, min(100, absint($raw['brands_order'] ?? 35)));
        $next['brands_count'] = max(2, min(24, absint($raw['brands_count'] ?? 12)));
        $next['brands_source'] = (isset($raw['brands_source']) && $raw['brands_source'] === 'manual') ? 'manual' : 'taxonomy';
        $next['brands_sort'] = (isset($raw['brands_sort']) && $raw['brands_sort'] === 'name') ? 'name' : 'popular';
        $next['brands_taxonomy'] = sanitize_key($raw['brands_taxonomy'] ?? 'auto');
        if (!in_array($next['brands_taxonomy'],array('auto','product_brand','pwb-brand','yith_product_brand','pa_brand','woodmart_brand'),true)) {
            $next['brands_taxonomy'] = 'auto';
        }
        $brand_ids = array_unique(array_filter(array_map('absint',preg_split('/[^0-9]+/',(string)($raw['brands_term_ids'] ?? '')))));
        $next['brands_term_ids'] = implode(',',array_slice($brand_ids,0,24));
        $next['brands_manual'] = array();
        if (!empty($raw['brands_manual']) && is_array($raw['brands_manual'])) {
            foreach(array_slice($raw['brands_manual'],0,16) as $b) {
                if (!is_array($b)) continue;
                $row = array(
                    'name' => sanitize_text_field($b['name'] ?? ''),
                    'url' => $this->sanitize_link($b['url'] ?? ''),
                    'image' => $this->sanitize_link($b['image'] ?? ''),
                );
                if ($row['name'] !== '' && $row['url'] !== '') $next['brands_manual'][] = $row;
            }
        }
        $next['slides'] = array();
        if (isset($raw['slides']) && is_array($raw['slides'])) {
            foreach (array_slice($raw['slides'],0,8) as $slide) {
                if (!is_array($slide)) continue;
                $item = array('title'=>sanitize_text_field($slide['title'] ?? ''),'subtitle'=>sanitize_text_field($slide['subtitle'] ?? ''),'link'=>$this->sanitize_link($slide['link'] ?? ''),'desktop'=>$this->sanitize_link($slide['desktop'] ?? ''),'mobile'=>$this->sanitize_link($slide['mobile'] ?? ''));
                if ($item['desktop'] || $item['mobile']) $next['slides'][] = $item;
            }
        }
        $next['sections'] = array();
        foreach (self::SECTION_KEYS as $key) {
            $r = isset($raw['sections'][$key]) && is_array($raw['sections'][$key]) ? $raw['sections'][$key] : array();
            $previous = $old['sections'][$key];
            $source = sanitize_key($r['source'] ?? 'all');
            if (!in_array($source,$this->allowed_sources(),true)) $source='all';
            $sort = sanitize_key($r['default_sort'] ?? 'newest');
            if (!isset(self::sort_options()[$sort])) $sort='newest';
            $ids_raw = (string)($r['ids'] ?? '');
            $ids = array_slice(array_unique(array_filter(array_map('absint',preg_split('/[^0-9]+/',$ids_raw)))),0,150);
            $next['sections'][$key] = array(
                'enabled'=>!empty($r['enabled']) ? 1 : 0,
                'sorting'=>!empty($r['sorting']) ? 1 : 0,
                'only_instock'=>1, // Mandatory store-wide homepage policy: no out-of-stock cards.
                'button_enabled'=>!empty($r['button_enabled']) ? 1 : 0,
                'button_text'=>sanitize_text_field($r['button_text'] ?? $previous['button_text'] ?? 'مشاهده همه'),
                'order'=>max(0,min(100,absint($r['order'] ?? $previous['order']))),
                'title'=>sanitize_text_field($r['title'] ?? ''),
                'subtitle'=>sanitize_text_field($r['subtitle'] ?? ''),
                'source'=>$source,
                'term'=>sanitize_title($r['term'] ?? ''),
                'ids'=>implode(',',$ids),
                // Term IDs are editable; they are resolved to their real WooCommerce taxonomies at query time.
                'woodmart_terms'=>implode(',',array_slice(array_values(array_unique(array_filter(array_map('absint',preg_split('/[^0-9]+/',(string)($r['woodmart_terms'] ?? $previous['woodmart_terms'] ?? '')))))),0,24)),
                'count'=>max(2,min(12,absint($r['count'] ?? 8))),
                'default_sort'=>$sort,
                'url'=>$this->sanitize_link($r['url'] ?? ''),
            );
        }
        $next['tiles'] = array();
        if (isset($raw['tiles']) && is_array($raw['tiles'])) {
            foreach (array_slice($raw['tiles'],0,8) as $tile) {
                if (!is_array($tile)) continue;
                $item=array('title'=>sanitize_text_field($tile['title'] ?? ''),'subtitle'=>sanitize_text_field($tile['subtitle'] ?? ''),'link'=>$this->sanitize_link($tile['link'] ?? ''),'emoji'=>sanitize_text_field($tile['emoji'] ?? ''));
                if ($item['title'] !== '') $next['tiles'][]=$item;
            }
        }
        $next['faqs'] = array();
        if (isset($raw['faqs']) && is_array($raw['faqs'])) {
            foreach (array_slice($raw['faqs'],0,8) as $faq) {
                if (!is_array($faq)) continue;
                $q=sanitize_text_field($faq['q'] ?? '');
                if ($q !== '') $next['faqs'][]=array('q'=>$q,'a'=>sanitize_textarea_field($faq['a'] ?? ''));
            }
        }
        update_option(self::OPTION,$next,false);
        $this->invalidate_product_cache();
        wp_safe_redirect(add_query_arg(array('page'=>'pgg-home-builder','saved'=>'1'),admin_url('admin.php')));
        exit;
    }
    private function input($name, $value, $label, $type='text', $class='regular-text') {
        echo '<label class="pgg-admin-field"><span>'.esc_html($label).'</span>';
        echo '<input class="'.esc_attr($class).'" type="'.esc_attr($type).'" name="pgg['.esc_attr($name).']" value="'.esc_attr($value).'">';
        echo '</label>';
    }
    private function media_field($name,$value,$label) {
        echo '<div class="pgg-admin-field pgg-media-field"><label><span>'.esc_html($label).'</span><input class="regular-text pgg-media-url" type="text" name="pgg['.esc_attr($name).']" value="'.esc_attr($value).'" placeholder="https://... یا /wp-content/..."></label> <button type="button" class="button pgg-media-button">انتخاب از رسانه</button></div>';
    }
    private function checkbox($name,$checked,$label) {
        echo '<label style="display:inline-flex;align-items:center;gap:7px;margin:6px 0 12px"><input type="checkbox" name="pgg['.esc_attr($name).']" value="1" '.checked((bool)$checked,true,false).'>'.esc_html($label).'</label>';
    }
    public function admin_page() {
        if (!current_user_can('manage_options')) return;
        $o=$this->options();
        ?>
        <div class="wrap pgg-admin-ui" dir="rtl">
          <header class="pgg-admin-hero">
            <div class="pgg-admin-hero__copy">
              <span class="pgg-admin-eyebrow"><span class="dashicons dashicons-store" aria-hidden="true"></span> پیشخوان مدیریت گوگولی <b>نسخه <?php echo esc_html(self::VERSION); ?></b></span>
              <h1>مدیریت سایت پت گوگولی</h1>
              <p>بنرها، محصولات، طراحی فروشگاه و اتصال‌ها را از یک پنل منظم مدیریت کن. هر تغییر فقط پس از زدن «ذخیره تغییرات» اعمال می‌شود.</p>
              <div class="pgg-admin-hero__actions">
                <a class="pgg-admin-link" href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external" aria-hidden="true"></span> مشاهده سایت</a>
                <a class="pgg-admin-link" href="<?php echo esc_url(home_url('/cart/')); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-cart" aria-hidden="true"></span> مشاهده سبد</a>
                <a class="pgg-admin-link pgg-admin-link--focus" href="<?php echo esc_url(admin_url('admin.php?page=pgg-home-festivals')); ?>"><span class="dashicons dashicons-tickets-alt" aria-hidden="true"></span> مدیریت جشنواره‌ها</a>
                <a class="pgg-admin-link" href="<?php echo esc_url(home_url('/brands/')); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-tag" aria-hidden="true"></span> صفحه برندها</a>
                <span class="pgg-admin-hero__hint">برای مدیریت محصولات و اسلایدرها از منوی زیر استفاده کن.</span>
              </div>
            </div>
            <div class="pgg-admin-hero__mark" aria-hidden="true"><span>🐾</span><small>Petgoogooli</small></div>
          </header>
          <?php if (!empty($_GET['saved'])): ?><div class="notice notice-success is-dismissible"><p>تغییرات با موفقیت ذخیره شد.</p></div><?php endif; ?>
          <div class="pgg-admin-status" aria-label="وضعیت تنظیمات مهم">
            <div class="pgg-admin-status__item"><span>کارت‌های Elementor</span><strong class="<?php echo !empty($o['woodmart_elementor_cards_enabled']) ? 'is-on' : 'is-off'; ?>"><?php echo !empty($o['woodmart_elementor_cards_enabled']) ? 'فعال' : 'غیرفعال'; ?></strong></div>
            <div class="pgg-admin-status__item"><span>اجرای سراسری کارت‌ها</span><strong class="<?php echo !empty($o['woodmart_elementor_cards_sitewide']) ? 'is-alert' : 'is-off'; ?>"><?php echo !empty($o['woodmart_elementor_cards_sitewide']) ? 'فعال · بررسی شود' : 'خاموش · امن'; ?></strong></div>
            <div class="pgg-admin-status__item"><span>فروشگاه اختصاصی</span><strong class="<?php echo !empty($o['shop_archive_enabled']) ? 'is-on' : 'is-off'; ?>"><?php echo !empty($o['shop_archive_enabled']) ? 'فعال' : 'غیرفعال'; ?></strong></div>
            <div class="pgg-admin-status__item"><span>هدر جدید</span><strong class="<?php echo !empty($o['shell_enabled']) ? 'is-on' : 'is-off'; ?>"><?php echo !empty($o['shell_enabled']) ? 'فعال' : 'غیرفعال'; ?></strong></div>
          </div>
          <div class="pgg-admin-toolbar" role="search" aria-label="جست‌وجوی تنظیمات">
            <label for="pgg-admin-setting-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><span class="screen-reader-text">جست‌وجو در تنظیمات افزونه</span></label>
            <input type="search" id="pgg-admin-setting-search" placeholder="جست‌وجو در تنظیمات؛ مثلاً «برند»، «تخفیف»، «موبایل» یا «المنتور»" autocomplete="off">
            <button type="button" id="pgg-admin-clear-search" class="button" hidden>پاک کردن جست‌وجو</button>
            <span id="pgg-admin-search-result" role="status" aria-live="polite"></span>
          </div>
        <form method="post" class="pgg-admin-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <input type="hidden" name="action" value="pgg_home_save">
          <?php wp_nonce_field('pgg_home_save'); ?>
          <style>
          .pgg-admin-box{background:#fff;border:1px solid #dcdfe5;border-radius:12px;padding:18px 20px;margin:17px 0;direction:rtl}
          .pgg-admin-box h2{margin:0 0 15px}.pgg-admin-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
          .pgg-admin-field{display:block;margin:7px 0 12px}.pgg-admin-field>span,.pgg-media-field label>span{display:block;font-weight:600;margin-bottom:5px}.pgg-admin-field input,.pgg-admin-field select,.pgg-admin-field textarea{box-sizing:border-box;max-width:100%;width:100%;direction:rtl}
          .pgg-admin-row{border:1px solid #ebe5dd;padding:14px;border-radius:10px;margin:10px 0;background:#fffdf9}
          .pgg-admin-small{max-width:100px !important}.pgg-admin-field .pgg-media-button{margin-top:5px}.pgg-admin-help{color:#687582;font-size:12px}
          @media(max-width:900px){.pgg-admin-grid{grid-template-columns:1fr}}
          </style>
          <div class="pgg-admin-layout">
            <aside class="pgg-admin-sidebar" aria-label="منوی مدیریت Home Builder">
              <div class="pgg-admin-sidebar__head">بخش‌های مدیریت</div>
              <nav class="pgg-admin-nav" aria-label="دسته‌بندی تنظیمات">
                <button type="button" class="is-active" data-pgg-nav="overview" aria-current="page"><span class="dashicons dashicons-dashboard" aria-hidden="true"></span> نمای کلی</button>
                <button type="button" data-pgg-nav="homepage"><span class="dashicons dashicons-format-image" aria-hidden="true"></span> صفحه اصلی و محتوا</button>
                <button type="button" data-pgg-nav="products"><span class="dashicons dashicons-products" aria-hidden="true"></span> بخش‌های محصولات</button>
                <button type="button" data-pgg-nav="store"><span class="dashicons dashicons-cart" aria-hidden="true"></span> فروشگاه و کارت‌ها</button>
                <button type="button" data-pgg-nav="appearance"><span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span> هدر و موبایل</button>
                <button type="button" data-pgg-nav="marketing"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span> اتصال‌ها و آمار</button>
                <button type="button" data-pgg-nav="shortcodes"><span class="dashicons dashicons-shortcode" aria-hidden="true"></span> همه شورت‌کدها</button>
              </nav>
              <div class="pgg-admin-sidebar__tip"><strong>نکته مهم</strong><p>با عوض کردن تب، اطلاعات پاک نمی‌شوند. برای اعمال تنظیمات حتماً ذخیره کن.</p></div>
            </aside>
            <div class="pgg-admin-content">
              <div class="pgg-admin-overview" data-pgg-overview>
                <div class="pgg-admin-overview__heading"><span class="dashicons dashicons-dashboard" aria-hidden="true"></span><div><h2>از کجا شروع کنیم؟</h2><p>بخش موردنیاز را انتخاب کن. همه تنظیمات قبلی محفوظ هستند.</p></div></div>
                <div class="pgg-admin-fast-steps" aria-label="میانبرهای سریع مدیریت">
                  <a href="<?php echo esc_url(admin_url('admin.php?page=pgg-home-festivals')); ?>">🎁 جشنواره‌ها و کدهای تخفیف</a>
                  <a href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener noreferrer">👁 مشاهده صفحه اصلی</a>
                  <a href="<?php echo esc_url(home_url('/shop/')); ?>" target="_blank" rel="noopener noreferrer">🛍 بررسی فروشگاه</a>
                </div>
                <div class="pgg-admin-shortcuts">
                  <button type="button" data-pgg-goto="homepage"><span class="dashicons dashicons-images-alt2" aria-hidden="true"></span><strong>بنر و محتوای صفحه اصلی</strong><small>اسلایدر، معرفی، برند و پرسش‌های متداول</small></button>
                  <button type="button" data-pgg-goto="products"><span class="dashicons dashicons-grid-view" aria-hidden="true"></span><strong>مدیریت محصولات صفحه اصلی</strong><small>محصولات منتخب، فله‌ای و شگفت‌انگیز</small></button>
                  <button type="button" data-pgg-goto="store"><span class="dashicons dashicons-cart" aria-hidden="true"></span><strong>کارت‌های Elementor و فروشگاه</strong><small>تست محدود، طراحی کارت و سبد خرید</small></button>
                  <button type="button" data-pgg-goto="appearance"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span><strong>هدر، موبایل و جست‌وجو</strong><small>تنظیم ظاهر و رفتار ناوبری سایت</small></button>
                  <button type="button" data-pgg-goto="marketing"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><strong>کمپین و تحلیل رفتار مشتری</strong><small>اتصال UTM، سفارش‌های قبلی و آمار بازدید</small></button>
                  <button type="button" data-pgg-goto="shortcodes"><span class="dashicons dashicons-shortcode" aria-hidden="true"></span><strong>همه شورت‌کدها</strong><small>لیست کامل، کپی سریع و راهنمای فعال‌سازی</small></button>
                </div>
                <div class="pgg-admin-overview__codes"><h3>شورت‌کدهای آماده</h3><p>برای قرار دادن هر بخش در Elementor از ویجت Shortcode استفاده کن.</p>
                  <div class="pgg-admin-code-grid">
                    <button type="button" data-pgg-copy="[pgg_home]"><span>صفحه اصلی</span><code dir="ltr">[pgg_home]</code><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
                    <button type="button" data-pgg-copy="[pgg_shop]"><span>فروشگاه</span><code dir="ltr">[pgg_shop]</code><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
                    <button type="button" data-pgg-copy="[pgg_cart_modern]"><span>سبد خرید</span><code dir="ltr">[pgg_cart_modern]</code><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
                    <button type="button" data-pgg-copy="[pgg_blog]"><span>وبلاگ</span><code dir="ltr">[pgg_blog]</code><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
                    <button type="button" data-pgg-copy="[pgg_home_categories]"><span>دسته‌بندی‌ها</span><code dir="ltr">[pgg_home_categories]</code><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
                  </div><p id="pgg-admin-copy-status" role="status" aria-live="polite"></p>
                </div>
                <p class="pgg-admin-overview__warning"><span class="dashicons dashicons-shield" aria-hidden="true"></span> در سایت اصلی، تغییرات سراسری کارت‌ها، هدر و آرشیو فروشگاه را فقط بعد از تست محدود فعال کن.</p>
              </div>
              <div id="pgg-admin-section-index" class="pgg-admin-section-index" aria-label="دسترسی سریع به تنظیمات همین بخش" hidden></div>
              <?php PGG_Home_Shortcodes_Guide::render(); ?>
              <div class="pgg-admin-box" data-pgg-group="homepage">
                <h2>حالت سبک صفحه اصلی — کاهش فشار روی هاست</h2>
                <?php $this->checkbox('home_light_mode', $o['home_light_mode'] ?? 1, 'فعال: صفحه اصلی خلوت با حداکثر ۳ ردیف محصول و بدون بخش‌های سنگین'); ?>
                <p class="pgg-admin-help">در این حالت فقط ۲ بنر، دسته‌بندی‌های منتخب، ۳ ردیف کالا و دکمه فروشگاه نمایش داده می‌شود. برندها، وبلاگ، درخواست خریدهای قبلی، FAQ و بلوک کمپین دوم فقط از صفحه اصلی حذف می‌شوند؛ تنظیمات و شورت‌کدهای مستقلشان باقی می‌مانند. منطق خرید و موجودی دست‌نخورده است.</p>
                <div class="pgg-admin-grid">
                  <?php $this->input('home_light_card_limit', $o['home_light_card_limit'] ?? 4, 'حداکثر کالا در هر ردیف (۲ تا ۴)', 'number', 'pgg-admin-small'); ?>
                  <p class="description">چیدمان سبک: کمپین گوگولی، شگفت‌انگیز، غذای خشک فله‌ای و جدیدترین محصولات؛ چهار بخش ثابت برای دسترسی سریع.</p>
                </div>
                <p class="pgg-admin-help">کلیدهای مجاز: <code dir="ltr">campaign, amazing, bulk, economic, accessories, latest</code>. پیش‌فرض: کمپین، فله‌ای و جدیدترین. برای بازگشت به صفحه اصلی کامل، تیک این حالت را بردار و ذخیره کن.</p>
              </div>
              <div class="pgg-admin-box" data-pgg-group="homepage"><h2>وبلاگ و مجله گوگولی — طراحی جدید</h2>
                <p class="pgg-admin-help">شورت‌کد وبلاگ: <code dir="ltr">[pgg_blog per_page="9"]</code>. این شورت‌کد از نوشته‌های منتشرشده وردپرس، تصاویر شاخص و دسته‌بندی‌های واقعی استفاده می‌کند. برای برگه عادی یا Elementor کافی است یک ویجت Shortcode اضافه کنی.</p>
                <?php $posts_page_id=(int)get_option('page_for_posts',0); ?>
                <p class="pgg-admin-help">برگه نوشته‌ها در تنظیمات خواندن: <strong><?php echo $posts_page_id ? esc_html(get_the_title($posts_page_id)) : 'تعیین نشده'; ?></strong>. اگر صفحه وبلاگ به‌عنوان «برگه نوشته‌ها» تنظیم شده باشد، محتوای Elementor آن به‌صورت معمول رندر نمی‌شود؛ گزینه زیر در همان حالت یک قالب مستقل و قابل بازگشت جایگزین می‌کند.</p>
                <?php $this->checkbox('blog_archive_override_enabled', $o['blog_archive_override_enabled'] ?? 0, 'جایگزین کردن ظاهر آرشیو نوشته‌های وردپرس با مجله گوگولی (فقط اگر برگه نوشته‌ها مشخص شده باشد)'); ?>
                <p class="pgg-admin-help">پیش‌فرض خاموش. این گزینه روی صفحه اصلی و نوشته‌های تکی اثری ندارد. اگر صفحه «وبلاگ» یک برگه عادی است، گزینه را خاموش نگه دار و فقط شورت‌کد را داخل همان صفحه بگذار.</p>
              </div>
          <div class="pgg-admin-box" data-pgg-group="homepage"><h2>۱. اسلایدر اصلی (تا ۸ اسلاید)</h2>
          <p class="pgg-admin-help">بنرهای مربعی موبایل و بنرهای عریض دسکتاپ جداگانه انتخاب می‌شوند. ردیف بدون تصویر نمایش داده نمی‌شود.</p>
          <?php for($i=0;$i<8;$i++): $r=$o['slides'][$i] ?? array('title'=>'','subtitle'=>'','link'=>'','desktop'=>'','mobile'=>''); ?>
            <details class="pgg-admin-row" <?php echo $i===0?'open':''; ?>><summary><strong>اسلاید <?php echo esc_html($i+1); ?> — <?php echo esc_html($r['title']); ?></strong></summary>
            <div class="pgg-admin-grid">
            <?php foreach(array('title'=>'عنوان','subtitle'=>'توضیح کوتاه','link'=>'لینک مقصد') as $k=>$lab) $this->input('slides]['.$i.']['.$k,$r[$k],$lab); ?>
            <?php $this->media_field('slides]['.$i.'][desktop',$r['desktop'],'بنر دسکتاپ (نسبت حدود ۳:۱)'); $this->media_field('slides]['.$i.'][mobile',$r['mobile'],'بنر موبایل (مربعی)'); ?>
            </div></details>
          <?php endfor; ?></div>
          <div class="pgg-admin-box" data-pgg-group="homepage"><h2>۲. معرفی فروشگاه</h2><div class="pgg-admin-grid">
          <?php $this->input('intro_title',$o['intro_title'],'تیتر معرفی'); $this->input('intro_text',$o['intro_text'],'توضیح'); $this->input('intro_link_text',$o['intro_link_text'],'متن دکمه'); $this->input('intro_link',$o['intro_link'],'لینک دکمه'); $this->input('blog_text',$o['blog_text'],'عنوان بلاگ'); $this->input('blog_link',$o['blog_link'],'لینک بلاگ'); $this->media_field('blog_image',$o['blog_image'],'تصویر فندوق خانم (۴۰۰×۳۰۰)'); $this->input('blog_image_alt',$o['blog_image_alt'],'متن جایگزین تصویر'); $this->input('location_title',$o['location_title'],'عنوان فروشگاه حضوری'); $this->input('location_link',$o['location_link'],'لینک مسیریابی'); $this->input('location_cta_text',$o['location_cta_text'],'متن دکمه مسیریابی'); $this->media_field('location_image',$o['location_image'],'تصویر کارت مسیریابی'); $this->input('location_image_alt',$o['location_image_alt'],'متن جایگزین تصویر مسیریابی'); ?>
          </div></div>
          <div class="pgg-admin-box" data-pgg-group="store"><h2>فروشگاه اختصاصی گوگولی — شورت‌کد [pgg_shop]</h2>
            <p class="pgg-admin-help">در یک برگه عادی (نه برگه اختصاص‌یافته به آرشیو ووکامرس) شورت‌کد <code dir="ltr">[pgg_shop]</code> یا <code dir="ltr">[pgg_shop per_page="12"]</code> را قرار دهید. فیلتر، مرتب‌سازی، صفحه‌بندی و کارت خرید + / − از امکانات همان افزونه استفاده می‌کنند.</p>
            <?php $this->checkbox('shop_archive_enabled',$o['shop_archive_enabled'],'جایگزینی خودکار طراحی آرشیو اصلی ووکامرس /shop/ (در ابتدا خاموش باشد؛ ابتدا روی استیجینگ تست کنید)'); ?>
            <p class="pgg-admin-help">نکته: برگه‌ای که در ووکامرس به‌عنوان «فروشگاه» ثبت شده، مانند برگه عادی شورت‌کدها را لزوماً اجرا نمی‌کند. برای تغییر مستقیم /shop/ بعد از تست، گزینه بالا را فعال کنید. تغییر اصلی کاتالوگ رخ نمی‌دهد و با خاموش‌کردن گزینه فوراً به آرشیو قالب Woodmart برمی‌گردید.</p>
          </div>
          <div class="pgg-admin-box" data-pgg-group="products"><h2>۳. بخش‌های محصولات (ووکامرس)</h2>
          <label class="pgg-admin-field"><span>تعداد ستون کارت محصول در موبایل</span><select name="pgg[mobile_cols]"><option value="2" <?php selected((int)$o['mobile_cols'],2); ?>>دو ستون (پیش‌فرض)</option><option value="1" <?php selected((int)$o['mobile_cols'],1); ?>>یک ستون (خواناتر)</option></select></label>
          <?php $this->checkbox('quick_nav_enabled',$o['quick_nav_enabled'],'نمایش منوی بالای صفحه: کمپین، شگفت‌انگیز، فله‌ای، اقتصادی، اکسسوری و اسباب‌بازی'); ?>
          <p class="pgg-admin-help">برای بخش «اکسسوری و اسباب‌بازی»، منبع خودکار فقط دسته‌های واقعاً موجود اکسسوری و اسباب‌بازی را می‌خواند؛ اگر دسته‌ای پیدا نشود محصول نامرتبط نمایش نمی‌دهد. منبع «شناسه‌های دستی» مناسب محصولات منتخب فعلی است؛ برای نمایش خودکار محصولات آینده، «دسته‌بندی» یا «برچسب» را انتخاب و نامک را وارد کنید. اعداد ترتیب، جایگاه بخش در صفحه هستند.</p>
          <?php foreach(self::SECTION_KEYS as $key): $r=$o['sections'][$key]; ?>
            <fieldset class="pgg-admin-row"><legend><strong><?php echo esc_html($key); ?> — <?php echo esc_html($r['title']); ?></strong></legend>
            <?php $this->checkbox('sections]['.$key.'][enabled',$r['enabled'],'نمایش این بخش'); ?>
            <?php $this->checkbox('sections]['.$key.'][sorting',$r['sorting'],'نمایش مرتب‌سازی به مشتری'); ?>
            <?php echo '<p class="pgg-admin-help">نمایش صرفاً کالاهای موجود در تمام بخش‌ها اجباری است (شامل تب‌ها و حالت AJAX).</p>'; ?>
            <?php if($key!=='latest'): ?>
            <?php $this->checkbox('sections]['.$key.'][button_enabled',$r['button_enabled'] ?? 1,'نمایش دکمه پایین این بخش'); ?>
            <?php $this->input('sections]['.$key.'][button_text',$r['button_text'] ?? 'مشاهده همه','متن دکمه بخش'); ?>
            <?php endif; ?>
            <div class="pgg-admin-grid">
            <?php $this->input('sections]['.$key.'][title',$r['title'],'عنوان بخش');$this->input('sections]['.$key.'][subtitle',$r['subtitle'],'زیرعنوان'); ?>
            <label class="pgg-admin-field"><span>منبع محصولات</span><select name="pgg[sections][<?php echo esc_attr($key); ?>][source]">
            <?php foreach(array('manual'=>'شناسه‌های دستی','category'=>'دسته‌بندی محصول','tag'=>'برچسب محصول','sale'=>'محصولات تخفیف‌دار','featured'=>'محصولات شاخص ووکامرس','accessories'=>'خودکار: اکسسوری و اسباب‌بازی','all'=>'همه محصولات') + ($key==='amazing' ? array('woodmart_special'=>'همان کوئری شگفت‌انگیز وودمارت (۶ + ۶)') : array()) as $code=>$label) echo '<option value="'.esc_attr($code).'" '.selected($r['source'],$code,false).'>'.esc_html($label).'</option>'; ?>
            </select></label>
            <?php $this->input('sections]['.$key.'][term',$r['term'],'نامک دسته / برچسب (فقط در حالت دسته یا برچسب)'); ?>
            <?php $this->input('sections]['.$key.'][ids',$r['ids'],$key==='amazing' ? 'شناسه ۶ کالای منتخب ردیف اول (در حالت وودمارت)' : 'شناسه محصولات (مثال: 6332,6321,4943)'); ?>
            <?php if($key==='amazing'): ?>
              <?php $this->input('sections]['.$key.'][woodmart_terms',$r['woodmart_terms'] ?? '2274,2581,2013','شناسه ترم‌های ردیف دوم وودمارت (دسته/برچسب/برند)'); ?>
              <p class="pgg-admin-help">منبع «کوئری وودمارت» دو ردیف را ادغام می‌کند: ابتدا ۶ کالای منتخب موجود (و در صورت نیاز گران‌ترین محصولات موجود)، سپس ۶ محصول متنوع روزانه از ترم‌های واقعیِ ثبت‌شده؛ بدون تکرار. برچسب‌ها و قیمت‌ها مستقیماً از ووکامرس خوانده می‌شوند. اگر ترم در این سایت وجود نداشته باشد، محصول نامرتبطی جایگزین نمی‌شود.</p>
            <?php endif; ?>
            <?php $this->input('sections]['.$key.'][url',$r['url'],'لینک مشاهده همه'); ?>
            <?php $this->input('sections]['.$key.'][count',$r['count'],'تعداد محصولات (۲ تا ۱۲)','number','pgg-admin-small'); ?>
            <?php $this->input('sections]['.$key.'][order',$r['order'],'ترتیب نمایش (عدد)','number','pgg-admin-small'); ?>
            <label class="pgg-admin-field"><span>مرتب‌سازی پیش‌فرض</span><select name="pgg[sections][<?php echo esc_attr($key); ?>][default_sort]">
            <?php foreach(self::sort_options() as $code=>$label) echo '<option value="'.esc_attr($code).'" '.selected($r['default_sort'],$code,false).'>'.esc_html($label).'</option>'; ?>
            </select></label></div></fieldset>
          <?php endforeach; ?></div>
          <div class="pgg-admin-box" data-pgg-group="homepage"><h2>۴. دسته‌بندی‌های منتخب</h2>
          <p class="pgg-admin-help">برای قراردادن بخش در محل دلخواه Elementor از <code dir="ltr">[pgg_home_categories]</code> استفاده کنید. گروه‌های سگ، گربه، اسباب‌بازی، اکسسوری، پرنده، جوندگان و سایر دسته‌ها در تب‌های واکنش‌گرا نمایش داده می‌شوند. برای جلوگیری از تکرار در صفحه اصلی، تیک «نمایش خودکار دسته‌بندی‌ها» را بردارید. نسخه مستقلِ هر گروه: <code dir="ltr">[pgg_home_categories group="toys"]</code>.</p>
          <?php $this->checkbox('tiles_enabled',$o['tiles_enabled'],'نمایش خودکار دسته‌بندی‌ها در [pgg_home]'); $this->input('tiles_order',$o['tiles_order'],'ترتیب نمایش','number','pgg-admin-small'); ?>
          <?php for($i=0;$i<8;$i++): $r=$o['tiles'][$i] ?? array('title'=>'','subtitle'=>'','link'=>'','emoji'=>''); ?>
            <div class="pgg-admin-row pgg-admin-grid"><?php foreach(array('title'=>'عنوان','subtitle'=>'زیرعنوان','link'=>'لینک','emoji'=>'نماد (ایموجی)') as $k=>$label) $this->input('tiles]['.$i.']['.$k,$r[$k],$label); ?></div>
          <?php endfor; ?></div>
          <div class="pgg-admin-box" data-pgg-group="homepage"><h2>۵. برندهای محبوب</h2>
          <p class="pgg-admin-help">به‌صورت خودکار از «محصولات ← برندها» لوگو و لینک آرشیو برند را می‌خواند. برای انتخاب ترتیب دلخواه، شناسه اصطلاحات برند را با کاما وارد کنید؛ یا حالت دستی را برای لوگوهای اختصاصی فعال کنید. نمایش برندها با گرید واکنش‌گرا است و اسکرول داخلی ندارد.</p>
          <?php $this->checkbox('brands_enabled',$o['brands_enabled'],'نمایش بخش برندها'); ?>
          <?php $this->checkbox('brands_show_count',$o['brands_show_count'],'نمایش تعداد محصولات زیر نام برند'); ?>
          <div class="pgg-admin-grid">
          <?php $this->input('brands_title',$o['brands_title'],'عنوان بخش'); $this->input('brands_subtitle',$o['brands_subtitle'],'زیرعنوان'); ?>
          <?php $this->input('brands_order',$o['brands_order'],'ترتیب نمایش در صفحه','number','pgg-admin-small'); ?>
          <?php $this->input('brands_count',$o['brands_count'],'حداکثر برندهای قابل نمایش (۲ تا ۲۴)','number','pgg-admin-small'); ?>
          <?php $this->input('brands_all_link',$o['brands_all_link'],'لینک مشاهده همه برندها (اختیاری)'); ?>
          <?php $this->input('brands_term_ids',$o['brands_term_ids'],'شناسه برندهای منتخب و ترتیب دلخواه (مثال: 12,45,78)'); ?>
          <label class="pgg-admin-field"><span>منبع نمایش برندها</span><select name="pgg[brands_source]">
          <option value="taxonomy" <?php selected($o['brands_source'],'taxonomy'); ?>>از برندهای ووکامرس (پویا)</option>
          <option value="manual" <?php selected($o['brands_source'],'manual'); ?>>ورود دستی (نام / لینک / لوگو)</option>
          </select></label>
          <label class="pgg-admin-field"><span>دسته‌بندی برندها</span><select name="pgg[brands_taxonomy]">
          <?php foreach(array('auto'=>'تشخیص خودکار (پیشنهادی)','product_brand'=>'WooCommerce / Woodmart (product_brand)','pwb-brand'=>'Perfect WooCommerce Brands','yith_product_brand'=>'YITH Brands','pa_brand'=>'ویژگی برند (pa_brand)','woodmart_brand'=>'woodmart_brand') as $k=>$v): ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($o['brands_taxonomy'],$k); ?>><?php echo esc_html($v); ?></option>
          <?php endforeach; ?></select></label>
          <label class="pgg-admin-field"><span>مرتب‌سازی خودکار</span><select name="pgg[brands_sort]">
          <option value="popular" <?php selected($o['brands_sort'],'popular'); ?>>محبوب‌ترین (تعداد محصولات)</option>
          <option value="name" <?php selected($o['brands_sort'],'name'); ?>>الفبایی بر اساس نام</option>
          </select></label>
          </div>
          <h3>برندهای دستی (حداکثر ۱۶ برند)</h3>
          <p class="pgg-admin-help">فقط وقتی منبع «ورود دستی» باشد استفاده می‌شوند؛ ترتیب ردیف‌ها، ترتیب نمایش را مشخص می‌کند. ردیف بدون نام یا لینک ذخیره نمی‌شود. بدون تصویر، نام برند به‌صورت کارت متنی نمایش داده می‌شود.</p>
          <?php for($i=0;$i<16;$i++): $r=$o['brands_manual'][$i] ?? array('name'=>'','url'=>'','image'=>''); ?>
          <details class="pgg-admin-row" <?php echo $i===0?'open':''; ?>><summary><strong>برند <?php echo esc_html($i+1); ?><?php echo $r['name'] ? ' — '.esc_html($r['name']) : ''; ?></strong></summary>
          <div class="pgg-admin-grid">
          <?php $this->input('brands_manual]['.$i.'][name',$r['name'],'نام برند'); ?>
          <?php $this->input('brands_manual]['.$i.'][url',$r['url'],'لینک برند'); ?>
          <?php $this->media_field('brands_manual]['.$i.'][image',$r['image'],'تصویر یا لوگوی برند'); ?>
          </div></details>
          <?php endfor; ?>
          </div>
          <div class="pgg-admin-box" data-pgg-group="homepage"><h2>۶. سؤالات متداول</h2><?php $this->checkbox('faq_enabled',$o['faq_enabled'],'نمایش سؤالات متداول'); $this->input('faq_order',$o['faq_order'],'ترتیب نمایش','number','pgg-admin-small'); ?>
          <?php $this->media_field('faq_image',$o['faq_image'],'تصویر کنار سؤالات متداول (پیشنهاد ۴۰۰×۳۰۰)'); $this->input('faq_image_alt',$o['faq_image_alt'],'متن جایگزین تصویر سؤالات'); ?>
          <p class="pgg-admin-help">سؤالات اختصاصی ذخیره‌شده حفظ می‌شوند. اگر متن قبلی را تغییر داده‌اید، سؤالات نمونه جدید را از همین قسمت وارد کنید.</p>
          <?php for($i=0;$i<8;$i++): $r=$o['faqs'][$i] ?? array('q'=>'','a'=>''); ?>
           <div class="pgg-admin-row"><?php $this->input('faqs]['.$i.'][q',$r['q'],'سؤال '.($i+1)); ?><label class="pgg-admin-field"><span>پاسخ</span><textarea name="pgg[faqs][<?php echo esc_attr($i); ?>][a]" rows="2"><?php echo esc_textarea($r['a']); ?></textarea></label></div>
          <?php endfor; ?></div>
          <div class="pgg-admin-box" data-pgg-group="marketing"><h2>۷. اتصال مشتری، کمپین و سفارش‌ها</h2>
          <?php $this->checkbox('journey_enabled',$o['journey_enabled'],'اتصال به UTM Tracker (تنها رویدادهای موردپشتیبانی نسخه ۲.۴۸)'); ?>
          <?php $this->checkbox('campaign_provider_enabled',$o['campaign_provider_enabled'],'نمایش خودکار کمپین‌های فعال و تأییدشده عمومی'); ?>
          <?php $this->input('campaign_provider_order',$o['campaign_provider_order'],'موقعیت کمپین‌های خودکار','number','pgg-admin-small'); ?>
          <?php $this->checkbox('orders_enabled',$o['orders_enabled'],'محصولات خریداری‌شده قبلی (فقط کاربران واردشده)'); ?>
          <p class="pgg-admin-help">اطلاعات سفارش از درخواست خصوصی و غیرقابل‌کش با بررسی مالکیت حساب می‌آید. کمپین‌های خصوصی/فردی نمایش داده نمی‌شوند. شناسه‌ها و رویدادها در پنل UTM Tracker نیز باید تأیید شوند.</p>
          <?php if (class_exists('PGG_Home_Integration')) PGG_Home_Integration::instance()->admin_diagnostics($o); ?>
          </div>
          <div class="pgg-admin-box" data-pgg-group="marketing"><h2>۸. پربازدیدترین محصولات</h2><?php $this->checkbox('views_live_writes',$o['views_live_writes'],'ثبت بازدید جدید هنگام باز کردن صفحه محصول'); ?>
          <p class="description">در حالت خاموش، مرتب‌سازی با آمار ثبت‌شده قبلی انجام می‌شود. فعال‌کردن این گزینه بار نوشتن روی دیتابیس را افزایش می‌دهد.</p>
          <p class="pgg-admin-help">بازدیدها از زمان فعال‌سازی افزونه جمع می‌شوند. در صورت استفاده از کش کامل صفحه، بخشی از بازدیدها ممکن است ثبت نشود. این بخش به ابزار آنالیتیکس دیگری وابسته نیست.</p></div>
          <div class="pgg-admin-box" data-pgg-group="appearance"><h2>۹. هدر جدید دسکتاپ و موبایل و ناوبری پایین</h2><p class="pgg-admin-help">پیش‌فرض غیرفعال است؛ ابتدا روی استیجینگ و فقط صفحه اصلی تست کنید. با خاموش‌کردن هدر، وودمارت بازمی‌گردد. در تسویه‌حساب، هدر اصلی برای جلوگیری از اختلال پرداخت حفظ می‌شود.</p>
          <?php $this->checkbox('shell_enabled',$o['shell_enabled'],'فعال‌سازی هدر گوگولی'); ?>
          <label class="pgg-admin-field"><span>محدوده اجرا</span><select name="pgg[shell_scope]"><option value="home" <?php selected($o['shell_scope'],'home'); ?>>صفحه اصلی/پیش‌نمایش</option><option value="sitewide" <?php selected($o['shell_scope'],'sitewide'); ?>>کل سایت به‌جز پرداخت</option></select></label>
          <?php $this->checkbox('shell_hide_theme',$o['shell_hide_theme'],'مخفی کردن هدر پیش‌فرض Woodmart'); ?>
          <label class="pgg-admin-field"><span>سبک هدر دسکتاپ</span><select name="pgg[shell_desktop_layout]"><option value="modern" <?php selected($o['shell_desktop_layout'],'modern'); ?>>افقی مدرن (مشابه مرجع، طراحی گوگولی)</option><option value="legacy" <?php selected($o['shell_desktop_layout'],'legacy'); ?>>دو ردیفه قبلی (بازگشت فوری)</option></select></label>
          <?php $this->checkbox('shell_mobile_bottom',$o['shell_mobile_bottom'],'جایگزینی نوار پایین موبایل'); ?>
          <p class="pgg-admin-help">سبد شناور زیر جداگانه قابل کنترل است؛ روی صفحه اصلی در گوشی و بالای ناوبری پایین ظاهر می‌شود.</p>
          <?php $this->media_field('shell_logo',$o['shell_logo'],'لوگو'); ?>
          <?php $this->input('shell_promo',$o['shell_promo'],'متن نوار اطلاع‌رسانی'); ?>
          <?php $this->input('shell_promo_url',$o['shell_promo_url'],'لینک اطلاع‌رسانی'); ?>
          <?php $this->input('shell_search_placeholder',$o['shell_search_placeholder'],'راهنمای جست‌وجو'); ?>
          <?php $this->input('shell_contact',$o['shell_contact'],'شماره پشتیبانی'); ?>
          <div class="pgg-admin-grid">
          <?php $this->input('shell_nav_category_label',$o['shell_nav_category_label'],'نام دسته‌بندی در ناوبری موبایل'); ?>
          <?php $this->input('shell_nav_category_url',$o['shell_nav_category_url'],'لینک دسته‌بندی'); ?>
          <?php $this->input('shell_nav_offers_label',$o['shell_nav_offers_label'],'نام پیشنهادها'); ?>
          <?php $this->input('shell_nav_offers_url',$o['shell_nav_offers_url'],'لینک پیشنهادها'); ?>
          </div><p class="pgg-admin-help">منوی دسکتاپ از «نمایش ← فهرست‌ها ← منوی بالای گوگولی» گرفته می‌شود.</p></div>
          <div class="pgg-admin-box" data-pgg-group="appearance"><h2>سایدبار موبایل گوگولی (داخل منوی Woodmart)</h2>
          <?php $this->checkbox('mobile_sidebar_enabled',$o['mobile_sidebar_enabled'],'طراحی اختصاصی داخل سایدبار اصلی Woodmart؛ بدون ایجاد پنل دوم'); ?>
          <p class="pgg-admin-help">منوی پیش‌فرض سگ، گربه، برندها و سایر لینک‌ها باقی می‌ماند. بخش معرفی، جست‌وجوی زنده و راهنمای مبلغ خرید در بالای آن افزوده می‌شوند. مبالغ فقط از سبد زنده دریافت می‌شوند.</p>
          <?php $this->input('mobile_sidebar_min_order',$o['mobile_sidebar_min_order'],'حداقل خرید (تومان؛ صفر یعنی هنوز مشخص نشده)','number','pgg-admin-small'); ?>
          <?php $this->input('mobile_sidebar_free_tehran',$o['mobile_sidebar_free_tehran'],'آستانه ارسال رایگان شهر تهران (تومان؛ صفر یعنی هنوز مشخص نشده)','number','pgg-admin-small'); ?>
          <p class="pgg-admin-help">مبالغ را مطابق قوانین واقعی فروشگاه/روش ارسال وارد کنید. نوار پیشرفت صرفاً راهنماست؛ تأیید ارسال رایگان، شهر مقصد و هزینه نهایی در تسویه‌حساب انجام می‌شود. در صورت تفاوت واحد پول فعال ووکامرس با تومان، ابتدا تبدیل مبلغ را بررسی کنید.</p></div>
          <div class="pgg-admin-box" data-pgg-group="appearance"><h2>جست‌وجوی وودمارت — طراحی سریع و حرفه‌ای</h2>
          <?php $this->checkbox('woodmart_search_ui_enabled',$o['woodmart_search_ui_enabled'],'بهبود ظاهر جست‌وجوی تمام‌صفحه Woodmart (بدون تغییر موتور جست‌وجو)'); ?>
          <?php $this->input('woodmart_search_suggestions',$o['woodmart_search_suggestions'],'حداکثر پیشنهاد قابل نمایش (۴ تا ۱۲)','number','pgg-admin-small'); ?>
          <p class="pgg-admin-help">این بخش فقط پنجره جست‌وجوی قدیمی Woodmart را مرتب می‌کند؛ API و رتبه‌بندی جست‌وجو را عوض نمی‌کند. جست‌وجوی اختصاصی Home Builder یا Smart Search جداگانه دست‌نخورده می‌ماند. در صورت تداخل، همین گزینه را خاموش کن و ذخیره کن.</p>
          </div>
          <div class="pgg-admin-box" data-pgg-group="store"><h2>۱۰. سبد خرید سریع و شناور موبایل</h2>
          <?php $this->checkbox('floating_cart_enabled',$o['floating_cart_enabled'],'نمایش خلاصه شناور سبد خرید در موبایل و دسکتاپ هنگام وجود کالا'); ?>
          <?php $this->checkbox('discovery_entry_enabled',$o['discovery_entry_enabled'],'نمایش دکمه شناور «شروع خرید» برای ورود به خرید تعاملی (در صفحات سایت به‌جز سبد، تسویه‌حساب و حساب کاربری)'); ?>
          <p class="pgg-admin-help">صفحه خرید تعاملی در آدرس /pgg-discover/ ساخته می‌شود. فیلترها در IndexedDB دستگاه ذخیره می‌شوند؛ سبد ووکامرس فقط با تأیید صریح مشتری پاک می‌شود. همه امکانات از همین افزونه هستند.</p>
          <p class="pgg-admin-help">تعداد کالا بلافاصله با لمس + / − تغییر می‌کند. جمع سبد تنها بعد از تأیید ووکامرس به‌روزرسانی می‌شود؛ اطلاعات خصوصی در HTML کش‌شده قرار نمی‌گیرند. نوار با ناوبری پایین گوگولی و Woodmart فاصله مناسب دارد.</p></div>
          <div class="pgg-admin-box" data-pgg-group="store"><h2>۱۱. کارت‌های پیشرفته محصول</h2>
          <p class="pgg-admin-help"><strong>نسخه 2.7.105:</strong> کارت‌های اختصاصی صفحه اصلی، فروشگاه و لندینگ با یک طراحی جدید نمایش داده می‌شوند؛ تنظیمات قدیمی دیگر آن‌ها را به کارت Legacy برنمی‌گردانند.</p>
          <?php $this->checkbox('woodmart_elementor_cards_enabled',$o['woodmart_elementor_cards_enabled'] ?? 0,'فعال‌سازی کارت‌های جدید برای ویجت‌های Elementor در سایر صفحات (در صفحه اصلی خودکار فعال است)'); ?>
          <p class="pgg-admin-help"><strong>صفحه اصلی:</strong> هماهنگی کارت‌های Woodmart به‌صورت خودکار اجرا می‌شود. برای صفحات دیگر این گزینه به‌تنهایی ظاهر هیچ ویجتی را تغییر نمی‌دهد. در Elementor، روی ویجت محصولات آزمایشی کلیک کن و در پیشرفته ← CSS Classes کلاس <code>pgg-wdb-enable</code> را قرار بده. فقط کارت‌های داخل همان ویجت تغییر می‌کنند. برای بازگشت، کلاس را پاک کن یا گزینه بالا را خاموش کن.</p>
          <p class="pgg-admin-help">در کارت‌های هماهنگ‌شده، به‌جای «مشاهده سریع»، دکمه «جزئیات محصول» مستقیماً صفحه محصول را باز می‌کند؛ هیچ پنجره یا اسکلتونی اجرا نمی‌شود. دکمه‌های مقایسه و علاقه‌مندی از خود Woodmart هستند.</p>
          <?php $this->checkbox('woodmart_elementor_cards_sitewide',$o['woodmart_elementor_cards_sitewide'] ?? 0,'اعمال روی تمام ویجت‌های Elementor در سایر صفحات (صفحه اصلی مستثنا و همیشه هماهنگ)'); ?>
          <p class="pgg-admin-help">گزینه سراسری برای تست اولیه روی سایت اصلی توصیه نمی‌شود. به صفحه‌های سبد، تسویه‌حساب، حساب کاربری و پیش‌نمایش ویرایشگر اعمال نمی‌شود. دکمه اصلی خرید در صورت آماده‌نبودن کنترل تعداد حفظ می‌شود. هیچ تغییر مستقیمی در قیمت، موجودی، سفارش یا دیتابیس ایجاد نمی‌کند.</p>
          <?php $this->checkbox('cards_auto_preview',$o['cards_auto_preview'],'پیش‌نمایش خودکار نرم توضیح (بدون تغییر ارتفاع کارت)'); ?>
          <?php $this->input('cards_preview_delay',$o['cards_preview_delay'],'تأخیر میلی‌ثانیه (۲۰۰۰ تا ۱۰۰۰۰)','number','pgg-admin-small'); ?>
          <?php $this->checkbox('cards_show_brand',$o['cards_show_brand'],'نمایش برند'); ?>
          <?php $this->checkbox('cards_show_rating',$o['cards_show_rating'],'نمایش امتیاز واقعی'); ?>
          <?php $this->checkbox('cards_show_specs',$o['cards_show_specs'],'نمایش ویژگی‌های محصول'); ?>
          <label class="pgg-admin-field"><span>نشان پرداخت ۴ قسط دیجی‌پی روی کارت</span>
          <select name="pgg[cards_installment_mode]">
            <option value="off" <?php selected($o['cards_installment_mode'] ?? 'off','off'); ?>>خاموش (پیش‌فرض امن)</option>
            <option value="verified" <?php selected($o['cards_installment_mode'] ?? 'off','verified'); ?>>فقط از اتصال تأییدشده دیجی‌پی</option>
          </select></label>
          <p class="pgg-admin-help">حالت محاسبه اقساط تقریبی در نسخه ۲.۴.۰ غیرفعال شده است. نمایش نشان اقساط فقط با اتصال تأییدشده و اعتبارسنجی اختصاصی سرویس مجاز است؛ در نبود اتصال معتبر، نشان نمایش داده نمی‌شود.</p>
          <p class="pgg-admin-help">دکمه «توضیحات بیشتر» حذف شده است؛ پیش‌نمایش توضیحات روی تصویر از تنظیم بالا قابل کنترل است. خرید محصول ساده با دکمه‌های + و − انجام می‌شود.</p>
          </div>
              <div class="pgg-admin-savebar">
                <span id="pgg-admin-save-state" class="pgg-admin-savebar__state" role="status" aria-live="polite">تغییری ثبت نشده است</span>
                <?php submit_button('ذخیره همه تغییرات', 'primary', 'submit', false); ?>
              </div>
            </div><!-- /.pgg-admin-content -->
          </div><!-- /.pgg-admin-layout -->
        </form>
        </div><?php
    }

    /** Restyle Woodmart's EXISTING AJAX suggestion markup. No parallel request or search index. */
    public function woodmart_search_assets() {
        if (is_admin() || is_feed() || is_embed()) return;
        $o = $this->options();
        if (empty($o['woodmart_search_ui_enabled'])) return;
        wp_enqueue_style('pgg-home-woodmart-search', plugins_url('assets/woodmart-search.css', __FILE__), array(), self::VERSION);
        wp_enqueue_script('pgg-home-woodmart-search', plugins_url('assets/woodmart-search.js', __FILE__), array(), self::VERSION, true);
        wp_add_inline_script('pgg-home-woodmart-search', 'window.PGGWoodmartSearchUI=' . wp_json_encode(array('limit'=>(int)$o['woodmart_search_suggestions'], 'userId'=>get_current_user_id(), 'shopUrl'=>(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/')))) . ';', 'before');
    }

    public function register_assets() {
        // Hide incorrect third-party suggestion panel and suppress live requests
        // from the Home Builder's own native product search only.
        wp_enqueue_style('pgg-home-search-fix',plugins_url('assets/search-fix.css',__FILE__),array(),self::VERSION);
        wp_enqueue_script('pgg-home-search-fix',plugins_url('assets/search-fix.js',__FILE__),array(),self::VERSION,false);
        wp_register_style('pgg-home-front',plugins_url('assets/frontend.css',__FILE__),array(),self::VERSION);
        wp_register_style('pgg-home-light',plugins_url('assets/home-light.css',__FILE__),array('pgg-home-front'),self::VERSION);
        wp_register_script('pgg-home-front',plugins_url('assets/frontend.js',__FILE__),array(),self::VERSION,true);
        wp_register_style('pgg-home-floating-cart',plugins_url('assets/floating-cart.css',__FILE__),array(),self::VERSION);
        wp_register_style('pgg-home-shop',plugins_url('assets/shop.css',__FILE__),array('pgg-home-front'),self::VERSION);
        wp_register_script('pgg-home-shop-filters',plugins_url('assets/shop-filters.js',__FILE__),array(),self::VERSION,true);
        wp_add_inline_script('pgg-home-shop-filters', 'window.PGGShopAJAX=' . wp_json_encode(array('endpoint'=>admin_url('admin-ajax.php'), 'action'=>'pgg_home_shop_filter', 'searchRest'=>class_exists('PGG_Smart_Search') ? untrailingslashit(rest_url('pgg-search/v1')) : '')) . ';', 'before');
        wp_register_script('pgg-home-interactions',plugins_url('assets/interactions.js',__FILE__),array(),self::VERSION,true);
        wp_register_script('pgg-home-category-tabs',plugins_url('assets/categories-tabs.js',__FILE__),array(),self::VERSION,true);
        wp_register_script('pgg-home-context',plugins_url('assets/home-context.js',__FILE__),array('pgg-home-interactions'),self::VERSION,true);
        wp_localize_script('pgg-home-interactions','PGGHomeV14',array(
            'restProducts'=>esc_url_raw(rest_url('pgg-home/v1/products')),
            'restOrders'=>esc_url_raw(rest_url('pgg-home/v1/orders')),
            'restReorder'=>esc_url_raw(rest_url('pgg-home/v1/reorder')),
            'cartUrl'=>function_exists('wc_get_cart_url') ? esc_url_raw(wc_get_cart_url()) : esc_url_raw(home_url('/cart/')),
            'restNonce'=>wp_create_nonce('wp_rest'),
            'adminAjax'=>esc_url_raw(admin_url('admin-ajax.php')),
        ));
        // Load CSS before markup; Elementor stores shortcodes in post meta rather
        // than post_content, so checking content alone can cause a CSS flash.
        $page = (is_front_page() || is_singular()) ? get_post() : null;
        $has_shortcode = ($page instanceof WP_Post) && (has_shortcode($page->post_content,'pgg_home') || has_shortcode($page->post_content,'pgg_home_categories') || has_shortcode($page->post_content,'pgg_shop') || has_shortcode($page->post_content,'pgg_brands') || has_shortcode($page->post_content,'pet_googooli_landing') || has_shortcode($page->post_content,'pgg_campaign') || has_shortcode($page->post_content,'pgg_bulk') || has_shortcode($page->post_content,'pgg_tag_shop') || has_shortcode($page->post_content,'pgg_amazing') || has_shortcode($page->post_content,'pgg_amazing_shop') || has_shortcode($page->post_content,'pgg_festivals'));
        if (!$has_shortcode && ($page instanceof WP_Post)) {
            $builder_data = get_post_meta($page->ID,'_elementor_data',true);
            $has_shortcode = is_string($builder_data) && (strpos($builder_data,'pgg_home') !== false || strpos($builder_data,'pgg_home_categories') !== false || strpos($builder_data,'pgg_shop') !== false || strpos($builder_data,'pgg_brands') !== false || strpos($builder_data,'pet_googooli_landing') !== false || strpos($builder_data,'pgg_campaign') !== false || strpos($builder_data,'pgg_amazing') !== false || strpos($builder_data,'pgg_amazing_shop') !== false || strpos($builder_data,'pgg_festivals') !== false);
        }
        // Search result requests render the Petgoogooli shop even when the optional
        // default-archive takeover is disabled. Load styles before wp_head here,
        // otherwise the result page can appear unstyled after a successful search.
        $is_pgg_shop_search = function_exists('is_shop') && is_shop()
            && isset($_GET['pgg_shop_q']) && is_scalar($_GET['pgg_shop_q'])
            && trim((string) wp_unslash($_GET['pgg_shop_q'])) !== '';
        $is_custom_shop = function_exists('is_shop') && is_shop()
            && (!empty($this->options()['shop_archive_enabled']) || $is_pgg_shop_search);
        if ($has_shortcode) {
            wp_enqueue_style('pgg-home-landing', plugins_url('assets/landings.css', __FILE__), array('pgg-home-front'), self::VERSION);
            $is_festivals = ($page instanceof WP_Post) && (has_shortcode($page->post_content,'pgg_festivals') || (isset($builder_data) && is_string($builder_data) && strpos($builder_data,'pgg_festivals')!==false));
            if ($is_festivals) {
                wp_enqueue_style('pgg-home-shop');
                wp_enqueue_style('pgg-home-festivals-refresh', plugins_url('assets/festivals-refresh.css', __FILE__), array('pgg-home-landing','pgg-home-shop'), self::VERSION);
                wp_enqueue_script('pgg-home-landing-promos', plugins_url('assets/landing-promos.js', __FILE__), array(), self::VERSION, true);
            }
        }
        if ((is_front_page() || $has_shortcode) && !empty($this->options()['home_light_mode'])) wp_enqueue_style('pgg-home-light');
        if (is_front_page() || $has_shortcode || (function_exists('is_product_category') && is_product_category()) || $is_custom_shop || is_tax('product_tag') || (is_tax($this->brand_taxonomy()) && $this->brand_taxonomy())){wp_enqueue_style('pgg-home-floating-cart');wp_enqueue_style('pgg-home-front');wp_enqueue_style('pgg-home-cards-v2',plugins_url('assets/cards-v2.css',__FILE__),array('pgg-home-front'),self::VERSION);wp_enqueue_style('pgg-home-quantity-css',plugins_url('assets/quantity.css',__FILE__),array('pgg-home-cards-v2'),self::VERSION);
            if (($page instanceof WP_Post && (has_shortcode($page->post_content,'pgg_shop') || has_shortcode($page->post_content,'pgg_campaign') || has_shortcode($page->post_content,'pgg_bulk') || has_shortcode($page->post_content,'pgg_tag_shop') || has_shortcode($page->post_content,'pgg_amazing') || has_shortcode($page->post_content,'pgg_amazing_shop') || (isset($builder_data) && is_string($builder_data) && (strpos($builder_data,'pgg_shop')!==false || strpos($builder_data,'pgg_campaign')!==false || strpos($builder_data,'pgg_bulk')!==false || strpos($builder_data,'pgg_tag_shop')!==false || strpos($builder_data,'pgg_amazing')!==false || strpos($builder_data,'pgg_amazing_shop')!==false)))) || (function_exists('is_product_category') && is_product_category()) || $is_custom_shop || is_tax('product_tag') || ($this->brand_taxonomy() && is_tax($this->brand_taxonomy()))) { wp_enqueue_style('pgg-home-shop'); wp_enqueue_script('pgg-home-shop-filters'); }
            // Critical placement survives deferred CSS optimization and prevents a first-paint shift.
            wp_add_inline_style('pgg-home-front','.pgg-home .pgg-home__card-media{position:relative}.pgg-home .pgg-home__card-media>.pgg-home__quantity{position:absolute;z-index:6;bottom:8px;left:8px}.pgg-home .pgg-home__quantity[data-quantity="0"] .pgg-home__qty-minus,.pgg-home .pgg-home__quantity[data-quantity="0"] .pgg-home__qty-value{display:none!important;}');
        }
    }
    public function render_floating_cart() {
        if (!$this->rendered_home || is_admin() || !function_exists('WC')) return;
        $o=$this->options();
        if (empty($o['floating_cart_enabled'])) return;
        if (function_exists('is_checkout') && is_checkout()) return;
        $cart_url=function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
        ?>
        <aside class="pgg-floating-cart" dir="rtl" data-pgg-floating-cart hidden aria-label="خلاصه سبد خرید شما" data-collapsed="1">
          <div class="pgg-floating-cart__inner" id="pgg-floating-cart-summary" hidden>
            <div class="pgg-floating-cart__summary">
              <span class="pgg-floating-cart__eyebrow">سبد خرید شما <b data-pgg-floating-count>۰</b> کالا</span>
              <strong class="pgg-floating-cart__total" data-pgg-cart-total>—</strong>
              <span class="pgg-floating-cart__state" data-pgg-floating-status aria-live="polite"></span>
            </div>
            <a class="pgg-floating-cart__link" data-pgg-floating-link href="<?php echo esc_url($cart_url); ?>">مشاهده سبد <span dir="ltr">(<span data-pgg-floating-count>۰</span>)</span><span aria-hidden="true">←</span></a>
            <button type="button" class="pgg-floating-cart__collapse" data-pgg-floating-collapse aria-label="کوچک کردن سبد خرید" title="کوچک کردن">−</button>
          </div>
          <button type="button" class="pgg-floating-cart__minimized" data-pgg-floating-expand aria-controls="pgg-floating-cart-summary" aria-expanded="false" aria-label="باز کردن خلاصه سبد خرید">
            <svg class="pgg-floating-cart__dock-icon" aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12a1 1 0 0 1 1 1l1 10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2L5 9a1 1 0 0 1 1-1Z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/></svg>
            <span class="pgg-floating-cart__dock-count" data-pgg-floating-count aria-hidden="true">۰</span>
          </button>
          <div class="pgg-floating-cart__error" role="alert" data-pgg-floating-error hidden></div>
        </aside>
        <?php
    }
    /** Load card assets in the head for the known Elementor campaign page. */
    public function campaign_cards_page_assets() {
        if (is_admin() || !is_page(20207)) return;
        $this->enqueue_card_assets();
    }

    /**
     * Adapt campaign shortcodes, without modifying their coupon/hero or source data.
     * A valid native product must exist: no static HTML price or stock is trusted.
     */
    public function campaign_cards_shortcode_output($output, $tag, $attr, $m) {
        if (!is_string($output) || strpos($output, 'gg-campaign__card') === false ||
            strpos($output, 'gg-campaign__grid') === false ||
            !function_exists('wc_get_product')) return $output;

        $converted = 0;
        $builder = $this;
        $changed = preg_replace_callback(
            '~<article\s+class=["\']gg-campaign__card["\'][^>]*>.*?</article>~su',
            static function ($match) use ($builder, &$converted) {
                $html = $match[0];
                if (!preg_match('~<a\s+class=["\']gg-campaign__image["\'][^>]*\shref=["\']([^"\']+)["\']~iu', $html, $url_match)) {
                    return $html;
                }
                $url = html_entity_decode($url_match[1], ENT_QUOTES, 'UTF-8');
                $path = wp_parse_url($url, PHP_URL_PATH);
                if (!is_string($path) || strpos($path, '/product/') === false) return $html;
                $parts = explode('/', trim(rawurldecode($path), '/'));
                $slug = end($parts);
                if (!$slug) return $html;
                $post = get_page_by_path($slug, OBJECT, 'product');
                $id = ($post instanceof WP_Post) ? (int)$post->ID : 0;
                if (!$id) return $html; // Preserve the old card if the catalog differs.
                $product = wc_get_product($id);
                if (!$product || !$product->is_visible()) return $html;
                // Product card intentionally hides unavailable products across Home Builder.
                if (!$product->is_in_stock()) return ''; 
                ob_start();
                $builder->product_card($product);
                $card = trim((string)ob_get_clean());
                if ($card === '') return $html;
                ++$converted;
                return $card;
            },
            $output
        );
        if (!is_string($changed) || !$converted) return $output;

        // Keep the existing landing/coupon intact; only share layout hooks.
        $changed = preg_replace('~(<section\s+id=["\']gg-campaign-[^"\']+["\']\s+class=["\'])gg-campaign(["\'])~iu', '$1gg-campaign pgg-home pgg-home--campaign$2', $changed, 1);
        $changed = preg_replace('~class=["\']gg-campaign__grid["\']~u', 'class="gg-campaign__grid pgg-home__product-grid"', $changed, 1);
        // Count successfully rendered native products, not stale shortcode count.
        $changed = preg_replace('~(<div\s+class=["\']gg-campaign__toolbar["\']>.*?<span>)\s*[0-9۰-۹٠-٩]+\s*محصول(</span>)~su', '$1' . esc_html(number_format_i18n($converted)) . ' محصول$2', $changed, 1);
        $changed .= '<style id="pgg-campaign-shared-cards">'
            . '.gg-campaign.pgg-home .gg-campaign__grid.pgg-home__product-grid{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:14px!important;align-items:stretch!important}'
            . '@media(max-width:1024px){.gg-campaign.pgg-home .gg-campaign__grid.pgg-home__product-grid{grid-template-columns:repeat(3,minmax(0,1fr))!important}}'
            . '@media(max-width:767px){.gg-campaign.pgg-home .gg-campaign__grid.pgg-home__product-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:9px!important}}'
            . '</style>';
        // Scripts can be queued when Elementor invokes the shortcode; the known
        // campaign page also registers their styles before wp_head.
        $this->enqueue_card_assets();
        $this->mark_card_catalog_rendered();
        return $changed;
    }

    /** Shared assets: [pgg_home] and [pgg_shop] use one cart engine. */
    public function enqueue_card_assets() {
        $o = $this->options();
        if (!empty($o['floating_cart_enabled'])) wp_enqueue_style('pgg-home-floating-cart');
        wp_enqueue_style('pgg-home-front');
        wp_enqueue_style('pgg-home-cards-v2',plugins_url('assets/cards-v2.css',__FILE__),array('pgg-home-front'),self::VERSION);
        wp_enqueue_style('pgg-home-quantity-css',plugins_url('assets/quantity.css',__FILE__),array('pgg-home-cards-v2'),self::VERSION);
        wp_enqueue_script('pgg-home-front');
        wp_enqueue_script('pgg-home-interactions');
        wp_enqueue_script('pgg-home-cards-v2',plugins_url('assets/cards-v2.js',__FILE__),array(),self::VERSION,true);
        if(function_exists('WC')) {
            // Do not force wc-cart-fragments on every homepage view; the quantity
            // controller refreshes Woodmart fragments after cart changes if needed.
            wp_enqueue_script('pgg-home-quantity',plugins_url('assets/quantity.js',__FILE__),array(),self::VERSION,true);
            if (!empty($o['floating_cart_enabled'])) wp_enqueue_script('pgg-home-floating-cart',plugins_url('assets/floating-cart.js',__FILE__),array('pgg-home-quantity'),self::VERSION,true);
            $state_url = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_state') : add_query_arg('wc-ajax','pgg_home_cart_state',home_url('/'));
            $update_url = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_update') : add_query_arg('wc-ajax','pgg_home_cart_update',home_url('/'));
            $fragments_url = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_fragments') : add_query_arg('wc-ajax','pgg_home_cart_fragments',home_url('/'));
            wp_add_inline_script('pgg-home-quantity','window.PGGHomeQuantity='.wp_json_encode(array(
                'stateUrl'=>esc_url_raw($state_url),
                'authenticatedCart'=>is_user_logged_in(),
                'updateUrl'=>esc_url_raw($update_url),
                'fragmentsUrl'=>esc_url_raw($fragments_url),
            )).';','before');
        }
        $o=$this->options();
        wp_add_inline_script('pgg-home-cards-v2','window.PGGCardOptions={autoPreview:false};','before');
    }
    /** Product detail needs only the shared quantity engine, not homepage carousels. */
    public function enqueue_product_cart_assets() {
        if (!function_exists('WC')) return;
        $o = $this->options();
        if (!empty($o['floating_cart_enabled'])) wp_enqueue_style('pgg-home-floating-cart');
        wp_enqueue_script('pgg-home-quantity', plugins_url('assets/quantity.js', __FILE__), array(), self::VERSION, true);
        if (!empty($o['floating_cart_enabled'])) {
            wp_enqueue_script('pgg-home-floating-cart', plugins_url('assets/floating-cart.js', __FILE__), array('pgg-home-quantity'), self::VERSION, true);
        }
        $state_url = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_state') : add_query_arg('wc-ajax', 'pgg_home_cart_state', home_url('/'));
        $update_url = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_update') : add_query_arg('wc-ajax', 'pgg_home_cart_update', home_url('/'));
        $fragments_url = class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('pgg_home_cart_fragments') : add_query_arg('wc-ajax', 'pgg_home_cart_fragments', home_url('/'));
        wp_add_inline_script('pgg-home-quantity', 'window.PGGHomeQuantity=' . wp_json_encode(array(
            'stateUrl' => esc_url_raw($state_url),
            'authenticatedCart' => is_user_logged_in(),
            'updateUrl' => esc_url_raw($update_url),
            'fragmentsUrl' => esc_url_raw($fragments_url),
        )) . ';', 'before');
    }
    public function mark_card_catalog_rendered() { $this->rendered_home = true; }
    /** Home animal selection is a shareable, narrowly validated URL state. */
    private function home_pet_context() {
        $pet = isset($_GET['pgg_home_pet']) && is_string($_GET['pgg_home_pet'])
            ? sanitize_key(wp_unslash($_GET['pgg_home_pet'])) : '';
        return in_array($pet,array('dogs','cat'),true) ? $pet : '';
    }
    /** Recent native WordPress posts, not hardcoded blog links or fake content. */
    private function home_blog_section($o) {
        $posts = get_posts(array('post_type'=>'post','post_status'=>'publish','posts_per_page'=>3,
            'orderby'=>'date','order'=>'DESC','no_found_rows'=>true,'ignore_sticky_posts'=>true));
        $blog_url = self::blog_url($o);
        ?>
        <section class="pgg-home__journal pgg-home__wrap" id="pgg-section-blog" aria-label="مطالب وبلاگ پت گوگولی">
          <div class="pgg-home__section-head"><div><h2>مجله و وبلاگ گوگولی</h2><p>راهنمای نگهداری، آموزش و انتخاب بهتر برای دوست کوچولوت</p></div>
          <a class="pgg-home__view-all" href="<?php echo esc_url($blog_url); ?>">مشاهده همه مطالب <span aria-hidden="true">←</span></a></div>
          <?php if ($posts): ?><div class="pgg-home__journal-grid">
            <?php foreach ($posts as $post): ?>
            <article class="pgg-home__journal-card"><a href="<?php echo esc_url(get_permalink($post)); ?>">
              <?php if (has_post_thumbnail($post)): ?><span class="pgg-home__journal-photo"><?php echo get_the_post_thumbnail($post,'medium_large',array('loading'=>'lazy','decoding'=>'async','alt'=>get_the_title($post))); ?></span><?php endif; ?>
              <span class="pgg-home__journal-card-content"><strong><?php echo esc_html(get_the_title($post)); ?></strong>
              <span><?php echo esc_html(wp_trim_words(wp_strip_all_tags(get_the_excerpt($post)),14,'…')); ?></span>
              <small>مطالعه مطلب <span aria-hidden="true">←</span></small></span></a></article>
            <?php endforeach; ?></div>
          <?php else: ?><p class="pgg-home__journal-empty">برای دیدن راهنماهای آموزشی، به صفحه وبلاگ گوگولی سر بزنید.</p><?php endif; ?>
        </section><?php
    }
    public function shortcode($atts=array()) {
        if (!function_exists('wc_get_product')) {
            return current_user_can('manage_options') ? '<p>برای نمایش بخش محصولات، ووکامرس باید فعال باشد.</p>' : '';
        }
        $this->rendered_home = true;
        $this->enqueue_card_assets();
        wp_enqueue_script('pgg-home-context');
        $o = $this->options();
        $light = !empty($o['home_light_mode']);
        $this->light_home_rendering = $light;
        if ($light) wp_enqueue_style('pgg-home-light');
        $home_pet = $this->home_pet_context();
        $home_context_labels = array('dogs'=>array('title'=>'خانه سگ‌های گوگولی 🐶','subtitle'=>'غذا، تشویقی و لوازم مناسب سگ‌ها؛ فقط از دسته‌بندی واقعی سگ در ووکامرس'),
            'cat'=>array('title'=>'خانه گربه‌های گوگولی 🐱','subtitle'=>'غذا، تشویقی و لوازم مخصوص گربه‌ها؛ فقط از دسته‌بندی واقعی گربه در ووکامرس'));
        $context_info = isset($home_context_labels[$home_pet]) ? $home_context_labels[$home_pet] : array('title'=>'دوست کوچولوت کیه؟ 🐾','subtitle'=>'یک حیوان رو انتخاب کن تا محصولات مرتبط در همین صفحه نمایش داده بشن.');
        ob_start(); ?>
        <div class="pgg-home<?php echo $light ? ' pgg-home--light' : ''; ?> pgg-home--mobile-<?php echo (int)$o['mobile_cols']; ?>" dir="rtl" id="pgg-home" data-pgg-home-context="<?php echo esc_attr($home_pet ?: 'all'); ?>">

        <?php $this->hero($light ? array_slice((array)$o['slides'], 0, 2) : $o['slides']); ?>
        <section class="pgg-home__pet-explorer pgg-home__wrap" aria-label="انتخاب حیوان و شخصی‌سازی صفحه اصلی" data-pgg-home-pet-explorer>
          <div class="pgg-home__pet-explorer-copy"><strong data-pgg-home-pet-title><?php echo esc_html($context_info['title']); ?></strong><p data-pgg-home-pet-desc><?php echo esc_html($context_info['subtitle']); ?></p></div>
          <nav class="pgg-home__pet-explorer-actions" aria-label="انتخاب صفحه محصولات">
            <a data-pgg-home-pet="" href="<?php echo esc_url(home_url('/#pgg-home')); ?>" <?php echo !$home_pet ? 'aria-current="page"' : ''; ?>>🐾 همه محصولات</a>
            <a data-pgg-home-pet="dogs" href="<?php echo esc_url(add_query_arg('pgg_home_pet','dogs',home_url('/')).'#pgg-home'); ?>" <?php echo $home_pet==='dogs' ? 'aria-current="page"' : ''; ?>>🐶 سگ</a>
            <a data-pgg-home-pet="cat" href="<?php echo esc_url(add_query_arg('pgg_home_pet','cat',home_url('/')).'#pgg-home'); ?>" <?php echo $home_pet==='cat' ? 'aria-current="page"' : ''; ?>>🐱 گربه</a>
          </nav>
        </section>
        <section class="pgg-home__intro pgg-home__wrap" aria-label="معرفی پت گوگولی">
          <div class="pgg-home__intro-main"><span class="pgg-home__eyebrow">به پت گوگولی خوش آمدید</span><h1><?php echo esc_html($o['intro_title']); ?></h1><p><?php echo esc_html($o['intro_text']); ?></p><a class="pgg-home__primary-link" href="<?php echo esc_url($o['intro_link']); ?>"><?php echo esc_html($o['intro_link_text']); ?></a></div>
          <?php if (!$light && $o['blog_link']): ?><?php
            $blog_home_link = self::blog_url($o);
          ?><a class="pgg-home__blog" href="<?php echo esc_url($blog_home_link); ?>">
            <?php if(!empty($o['blog_image'])): ?><img class="pgg-home__blog-image" src="<?php echo esc_url($o['blog_image']); ?>" width="400" height="300" loading="lazy" decoding="async" alt="<?php echo esc_attr($o['blog_image_alt']); ?>"><?php else: ?><span class="pgg-home__blog-symbol" aria-hidden="true">🐾</span><?php endif; ?>
            <span><?php echo esc_html($o['blog_text']); ?></span><small>مطالب آموزشی و کاربردی</small></a><?php endif; ?>
        </section>
        <?php
        if (!$light && !empty($o['quick_nav_enabled'])) $this->product_nav($o);
        if ($light) {
            // This is the ONLY path changed by the lightweight mode. Neither product data
            // nor the admin's saved section configuration is mutated.
            if (!empty($o['tiles_enabled'])) $this->light_home_categories($o['tiles']);
            // Render at most four small collections: 4 x 4 = 16 cards by default.
            // Capture markup once, then link the quick nav only to sections that have stock.
            $requested = array('campaign', 'amazing', 'bulk', 'latest');
            $shown_keys = array();
            ob_start();
            foreach ($requested as $key) {
                if (empty($o['sections'][$key]['enabled'])) continue;
                $cfg = $o['sections'][$key];
                $cfg['count'] = min((int)$cfg['count'], max(2, min(4, (int)$o['home_light_card_limit'])));
                // Keep the saved bulk sorting switch in the compact homepage.
                if ($key !== 'bulk') $cfg['sorting'] = $key === 'latest' ? 1 : 0;
                if ($this->products_section($key, $cfg, true)) $shown_keys[] = $key;
            }
            $section_html = ob_get_clean();
            if (!empty($o['quick_nav_enabled']) && $shown_keys) {
                $this->product_nav($o, $shown_keys);
            }
            echo $section_html; // Already escaped by the individual section renderers.
            // The lightweight home stays focused on shopping. The persistent
            // header now links directly to /brands/, so no duplicate brand query
            // or brand strip is necessary on the home page.
            echo '<nav class="pgg-home__light-footer pgg-home__wrap" aria-label="ادامه خرید">';
            echo '<a class="pgg-home__light-shop" href="' . esc_url(home_url('/shop/')) . '">مشاهده همه محصولات موجود <span aria-hidden="true">←</span></a>';
            if (is_user_logged_in()) {
                echo '<a class="pgg-home__light-orders" href="' . esc_url(function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('orders') : home_url('/my-account/orders/')) . '">خریدهای قبلی من</a>';
            }
            echo '</nav>';
        } else {
        $blocks=array();
        foreach(self::SECTION_KEYS as $k) { if (!empty($o['sections'][$k]['enabled'])) $blocks[]=array('type'=>'products','key'=>$k,'order'=>intval($o['sections'][$k]['order'])); }
        if (!empty($o['tiles_enabled'])) $blocks[]=array('type'=>'tiles','order'=>intval($o['tiles_order']));
        if (!empty($o['brands_enabled'])) $blocks[]=array('type'=>'brands','order'=>intval($o['brands_order']));
        if (!empty($o['faq_enabled'])) $blocks[]=array('type'=>'faq','order'=>intval($o['faq_order']));
        if (!empty($o['campaign_provider_enabled'])) $blocks[]=array('type'=>'active_campaigns','order'=>intval($o['campaign_provider_order']));
        usort($blocks,function($a,$b){return $a['order'] <=> $b['order'];});
        foreach($blocks as $block) {
            if ($block['type']==='products') $this->products_section($block['key'],$o['sections'][$block['key']]);
            elseif($block['type']==='tiles') $this->tiles($o['tiles']);
            elseif($block['type']==='brands') $this->brands_section($o);
            elseif ($block['type']==='active_campaigns' && class_exists('PGG_Home_Integration')) PGG_Home_Integration::instance()->render_campaigns($o);
            else $this->faq($o);
        }
        if (!empty($o['orders_enabled']) && class_exists('PGG_Home_Integration')) PGG_Home_Integration::instance()->render_orders();
        $this->home_blog_section($o);
        $this->location_banner($o);
        }
        ?></div><?php
        $html = ob_get_clean();
        $this->light_home_rendering = false;
        return $html;
    }
    /** Low-query homepage category shortcuts; preserve the full category explorer shortcode. */
    private function light_home_categories($items) {
        if (!taxonomy_exists('product_cat')) return;
        $available = PGG_Home_Categories::available_term_ids(); // Existing 5-minute availability cache.
        if (!$available) return;
        $tiles = array();
        $seen = array();
        foreach (array_slice((array)$items, 0, 8) as $item) {
            if (!is_array($item)) continue;
            $destination = $this->home_tile_destination($item);
            $id = (int)($destination['term_id'] ?? 0);
            if (!$id || !isset($available[$id]) || isset($seen[$id])) continue;
            $term = get_term($id, 'product_cat');
            if (!($term instanceof WP_Term) || is_wp_error($term)) continue;
            $seen[$id] = true;
            $tiles[] = array('label'=>$term->name, 'url'=>$destination['url'], 'id'=>$id,
                'icon'=>!empty($item['emoji']) ? $item['emoji'] : $this->home_category_icon($this->home_category_group($term), $term));
            if (count($tiles) >= 6) break;
        }
        if (!$tiles) return;
        echo '<section class="pgg-home__light-categories pgg-home__wrap" aria-label="دسته‌بندی محصولات موجود">';
        echo '<div class="pgg-home__section-head"><h2>دسته‌بندی‌های محبوب</h2><a class="pgg-home__view-all" href="' . esc_url(home_url('/product-category/')) . '">همه دسته‌ها ←</a></div>';
        echo '<div class="pgg-home__light-category-grid">';
        foreach ($tiles as $tile) {
            echo '<a class="pgg-home__light-category" href="' . esc_url($tile['url']) . '"';
            if (class_exists('PGG_Home_Integration')) echo PGG_Home_Integration::instance()->link_data_attributes($tile['url'], 'category', $tile['id']);
            echo '><span aria-hidden="true">' . esc_html($tile['icon']) . '</span><strong>' . esc_html($tile['label']) . '</strong></a>';
        }
        echo '</div></section>';
    }

    /** Stable anchor buttons for product collections; no new JavaScript or UTM parameters. */
    private function product_nav($o, $present_keys = null) {
        $keys=array('campaign','amazing','bulk','latest');
        if (is_array($present_keys)) $keys = array_values(array_intersect($keys, $present_keys));
        $enabled=array();
        foreach($keys as $key) {
            if (!empty($o['sections'][$key]['enabled'])) $enabled[$key]=$o['sections'][$key]['title'];
        }
        if (!$enabled) return;
        echo '<nav class="pgg-home__quick-nav pgg-home__wrap" aria-label="دسترسی سریع به پیشنهادهای فروشگاه">';
        echo '<span class="pgg-home__quick-caption">دسترسی سریع</span><div class="pgg-home__quick-links">';
        foreach($enabled as $key=>$label) {
            echo '<a class="pgg-home__quick-button pgg-home__quick-button--'.esc_attr($key).'" href="#pgg-section-'.esc_attr($key).'">'.esc_html($label).'<span aria-hidden="true">↓</span></a>';
        }
        echo '</div></nav>';
    }
    private function hero($slides) {
        // Keep the visible slide count and the first eager-loaded image in sync.
        $slides = array_values(array_filter((array)$slides, function($slide) {
            return is_array($slide) && (!empty($slide['desktop']) || !empty($slide['mobile']));
        }));
        if (!$slides) return; ?>
        <section class="pgg-home__hero pgg-home__wrap" aria-label="پیشنهادهای ویژه پت گوگولی" data-pgg-slider>
          <div class="pgg-home__hero-track" data-pgg-track>
            <?php foreach($slides as $i=>$s):
                $desktop=$s['desktop'] ?: $s['mobile'];
                $mobile=$s['mobile'] ?: $desktop;
                if(!$desktop) continue; ?>
              <article class="pgg-home__hero-slide" data-pgg-slide>
                <a href="<?php echo esc_url($s['link'] ?: '/shop/'); ?>" class="pgg-home__hero-link" data-pgg-action="slide" data-pgg-slot="<?php echo (int)$i; ?>"<?php if(class_exists('PGG_Home_Integration')) echo PGG_Home_Integration::instance()->link_data_attributes($s['link'] ?? ''); ?>>
                  <picture><source media="(max-width: 767px)" srcset="<?php echo esc_url($mobile); ?>">
                    <img src="<?php echo esc_url($desktop); ?>" alt="<?php echo esc_attr($s['title']); ?>" width="1521" height="530" <?php echo $i===0 ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"'; ?> decoding="async">
                  </picture>
                  <div class="pgg-home__hero-copy"><strong><?php echo esc_html($s['title']); ?></strong><?php if ($s['subtitle']): ?><span><?php echo esc_html($s['subtitle']); ?></span><?php endif; ?></div>
                </a>
              </article>
            <?php endforeach; ?>
          </div>
          <?php if(count($slides)>1): ?><div class="pgg-home__hero-controls" role="group" aria-label="کنترل بنرهای ویژه"><button type="button" class="pgg-home__hero-nav pgg-home__hero-nav--next" data-pgg-next aria-label="بنر بعدی" title="بنر بعدی"><span aria-hidden="true" class="pgg-home__hero-chevron"></span></button><span class="pgg-home__hero-pagination" aria-label="شماره بنر"><span data-pgg-current>۱</span><span class="pgg-home__hero-separator" aria-hidden="true">/</span><span data-pgg-total><?php echo esc_html(strtr((string)count($slides), '0123456789', '۰۱۲۳۴۵۶۷۸۹')); ?></span></span><button type="button" class="pgg-home__hero-nav pgg-home__hero-nav--prev" data-pgg-prev aria-label="بنر قبلی" title="بنر قبلی"><span aria-hidden="true" class="pgg-home__hero-chevron"></span></button></div><?php endif; ?>
        </section><?php
    }
    private function sort_value($key,$cfg) {
        $param='pgg_sort_'.$key;
        // Sorting is public UI state; whitelist and ignore any unknown value.
        $value=(isset($_GET[$param]) && is_string($_GET[$param]))
            ? sanitize_key(wp_unslash($_GET[$param])) : $cfg['default_sort'];
        return isset(self::sort_options()[$value]) ? $value : 'newest';
    }
    /** Preserve safe campaign attribution and other section controls on full-page sorting. */
    private function public_query_args($omit='') {
        $keys=array('utm_source','utm_medium','utm_campaign','utm_term','utm_content','gclid','fbclid','pgg_home_pet','pgg_pet_latest','pgg_pet_bulk','pgg_pet_economic','pgg_pet_accessories');
        foreach (self::SECTION_KEYS as $section_key) $keys[]='pgg_sort_'.$section_key;
        $result=array();
        foreach ($keys as $key) {
            if ($key===$omit || !isset($_GET[$key]) || !is_string($_GET[$key])) continue;
            $value=substr(sanitize_text_field(wp_unslash($_GET[$key])),0,200);
            if ($value==='') continue;
            if (strpos($key,'pgg_sort_')===0) {
                $value=sanitize_key($value);
                if (!isset(self::sort_options()[$value])) continue;
            } elseif ($key==='pgg_home_pet' && !in_array($value,array('cat','dogs'),true)) {
                continue;
            } elseif (strpos($key,'pgg_pet_')===0 && !in_array($value,array('cat','dogs','birds','toys','other'),true)) {
                continue;
            }
            $result[$key]=$value;
        }
        return $result;
    }
    /** Category IDs are resolved from registered WooCommerce terms, never from visual labels. */
    private function pet_tax_clause($pet) {
        if (!$pet || !taxonomy_exists('product_cat')) return array();
        $pet=sanitize_key($pet);
        static $terms=null;
        if ($terms===null) {
            $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false,'number'=>0));
            if (is_wp_error($terms) || !is_array($terms)) $terms=array();
        }
        $groups=array('cat'=>array(), 'dogs'=>array(), 'birds'=>array(), 'toys'=>array());
        foreach ($terms as $term) {
            if (!$term instanceof WP_Term) continue;
            $slug=(string)$term->slug;
            $name=(string)$term->name;
            if (in_array($slug,array('cat','cats','cat-products','cat-supplies'),true) || in_array($name,array('گربه','گربه‌ها'),true)) $groups['cat'][]=(int)$term->term_id;
            if (in_array($slug,array('dogs','dog','dog-products','dog-supplies'),true) || in_array($name,array('سگ','سگ‌ها'),true)) $groups['dogs'][]=(int)$term->term_id;
            if (in_array($slug,array('birds','bird','pet-birds','bird-products','parrots'),true) || in_array($name,array('پرنده','پرندگان','طوطی'),true)) $groups['birds'][]=(int)$term->term_id;
            if (preg_match('/(^|[-_])toys?($|[-_])/i',$slug) || strpos($name,'اسباب بازی')!==false || strpos($name,'اسباب‌بازی')!==false) $groups['toys'][]=(int)$term->term_id;
        }
        if ($pet==='other') {
            $exclude=array_unique(array_merge($groups['cat'],$groups['dogs'],$groups['birds']));
            return $exclude ? array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$exclude,'operator'=>'NOT IN','include_children'=>true) : array();
        }
        if (empty($groups[$pet])) {
            // Unknown category mapping must not silently display unrelated products.
            return array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array(0),'operator'=>'IN');
        }
        return array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array_unique($groups[$pet]),'include_children'=>true);
    }

    /** Discover existing product-category IDs. This never edits WooCommerce data. */
    public function archive_pet_tax_clause($pet) {
        return $this->pet_tax_clause($pet);
    }
    public function archive_accessories_tax_clause() {
        return $this->accessories_tax_clause();
    }
    private function accessories_tax_clause() {
        static $clause=null;
        if ($clause!==null) return $clause;
        $ids=array();
        if (taxonomy_exists('product_cat')) {
            $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false,'number'=>0));
            if (!is_wp_error($terms) && is_array($terms)) foreach($terms as $term) {
                if (!($term instanceof WP_Term)) continue;
                $slug=strtolower((string)$term->slug);
                $name=preg_replace('/[\x{200C}\x{200D}]/u',' ',(string)$term->name);
                $match_slug=preg_match('/(^|[-_])(toy|toys|accessory|accessories|pet-accessories|plaything|playthings|collar|collars|leash|leashes|harness|harnesses)([-_]|$)/i',$slug);
                $match_name=preg_match('/اسباب\s*بازی|اکسسوری|لوازم\s*جانبی|سرگرمی|قلاده|بند\s*قلاده|هارنس/u',$name);
                if ($match_slug || $match_name) $ids[]=(int)$term->term_id;
            }
        }
        $clause=array('taxonomy'=>'product_cat','field'=>'term_id',
            'terms'=> $ids ? array_values(array_unique($ids)) : array(0),
            'operator'=>'IN','include_children'=>true);
        return $clause;
    }

    private function pet_values($key) {
        if ($key==='latest') return array(''=>'همه','cat'=>'گربه','dogs'=>'سگ','birds'=>'پرنده','toys'=>'اسباب‌بازی','other'=>'بقیه گوگولی');
        if ($key==='bulk' || $key==='economic' || $key==='accessories') return array(''=>'همه','cat'=>'گربه','dogs'=>'سگ');
        return array();
    }
    public static function catalog_url($base,$sort,$pet,$scope='') {
        if (!$base) $base=home_url('/shop/');
        // Product archive WooCommerce's real sort values.
        $values=array('bestselling'=>'popularity','price_asc'=>'price','price_desc'=>'price-desc','newest'=>'date');
        $base=remove_query_arg(array('orderby','pgg_shop_sort','pgg_hb_sort','pgg_hb_pet','pgg_hb_stock','pgg_hb_scope'),$base);
        $sort=isset(self::sort_options()[$sort]) ? $sort : 'newest';
        // The Home Builder shop reads pgg_shop_sort; legacy WC archives read orderby.
        // Send both representations so every target keeps the selected ordering.
        $params=array('pgg_hb_stock'=>1,'pgg_shop_sort'=>$sort);
        if (isset($values[$sort])) $params['orderby']=$values[$sort];
        elseif ($sort === 'views') $params['pgg_hb_sort']=$sort;
        if ($pet) $params['pgg_hb_pet']=$pet;
        if (in_array($scope,array('economic','accessories'),true)) $params['pgg_hb_scope']=$scope;
        return add_query_arg($params,$base);
    }
    /** Tiny stylesheet for native Woodmart/WooCommerce cards outside our shortcode. */
    public function enqueue_sitewide_card_polish() {
        if (is_admin() || !class_exists('WooCommerce')) return;
        if ((function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout())
            || (function_exists('is_account_page') && is_account_page())) return;
        wp_enqueue_style('pgg-hb-sitewide-cards', plugins_url('assets/sitewide-cards.css', __FILE__), array(), self::VERSION);
        // Some home Elementor/Woodmart widgets are not fully recognized by the
        // optional JS bridge. Give them a consistent, compact CSS-only card shape
        // rather than leaving a mixture of old/new presentation.
        // No AJAX, DOM replacements or database lookups are added here.
        if (is_front_page()) {
            wp_enqueue_style('pgg-hb-home-unified-cards', plugins_url('assets/home-unified-cards.css', __FILE__), array('pgg-hb-sitewide-cards'), self::VERSION);
        }
    }

    /** Frontend-only catalog policy; do not persist changes to WooCommerce settings. */
    public function public_hide_unavailable_option($value) {
        if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI)) return $value;
        return 'yes';
    }

    /** Recursively detect an existing strict instock condition to avoid duplicate joins. */
    private function query_has_instock_clause($clauses) {
        foreach ((array) $clauses as $clause) {
            if (!is_array($clause)) continue;
            if (isset($clause['key'], $clause['value']) && $clause['key'] === '_stock_status'
                && $clause['value'] === 'instock' && (!isset($clause['compare']) || $clause['compare'] === '=')) return true;
            if ($this->query_has_instock_clause($clause)) return true;
        }
        return false;
    }

    /**
     * Apply to frontend product-only WP_Query grids, including native Woodmart and
     * Elementor collections that don't go through the Home Builder shortcodes.
     * A SQL-level filter avoids rendering then removing unavailable items with JS.
     * Preserve existing OR conditions by nesting them under a new AND constraint.
     */
    public function public_instock_product_queries($query) {
        if (!($query instanceof WP_Query) || is_admin() || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('WP_CLI') && WP_CLI) || $query->is_singular() || $query->get('pgg_include_unavailable')) return;
        $types = array_values(array_unique((array) $query->get('post_type')));
        // A WooCommerce variation-only/product-and-variation query is still product-only.
        if (!in_array('product', $types, true) || array_diff($types, array('product', 'product_variation'))) return;
        $meta = $query->get('meta_query');
        if ($this->query_has_instock_clause($meta)) return;
        $stock = array('key'=>'_stock_status', 'value'=>'instock', 'compare'=>'=');
        $query->set('meta_query', $meta && is_array($meta)
            ? array('relation'=>'AND', $meta, $stock)
            : array($stock));
    }

    /** Keep 'view all' sorting and pet filtering meaningful on WC product archives. */
    public function catalog_filters($query,$wc_query=null) {
        if (is_admin() || !$query->is_main_query()) return;
        $pet=isset($_GET['pgg_hb_pet']) && is_string($_GET['pgg_hb_pet']) ? sanitize_key(wp_unslash($_GET['pgg_hb_pet'])) : '';
        $sort=isset($_GET['pgg_hb_sort']) && is_string($_GET['pgg_hb_sort']) ? sanitize_key(wp_unslash($_GET['pgg_hb_sort'])) : '';
        if ($pet) {
            $tax=$this->pet_tax_clause($pet);
            if ($tax) {
                $current=(array)$query->get('tax_query',array());$current[]=$tax;
                $query->set('tax_query',$current);
            }
        }
        // Every public WooCommerce archive is strictly in stock, regardless of URL parameters.
        $mq=(array)$query->get('meta_query',array());
        if (!$this->query_has_instock_clause($mq)) {
            $stock=array('key'=>'_stock_status','value'=>'instock','compare'=>'=');
            $query->set('meta_query',$mq ? array('relation'=>'AND',$mq,$stock) : array($stock));
        }
        $scope=isset($_GET['pgg_hb_scope']) && is_string($_GET['pgg_hb_scope']) ? sanitize_key(wp_unslash($_GET['pgg_hb_scope'])) : '';
        if ($scope==='accessories') {
            $clause=$this->accessories_tax_clause();
            $current=(array)$query->get('tax_query',array());$current[]=$clause;
            $query->set('tax_query',$current);
        }
        if ($scope==='economic' && function_exists('wc_get_product_ids_on_sale')) {
            $sales=array_values(array_unique(array_map('absint',(array)wc_get_product_ids_on_sale())));
            $original=(array)$query->get('post__in',array());
            $query->set('post__in',$original ? (array_values(array_intersect($original,$sales)) ?: array(0)) : ($sales ?: array(0)));
        }
        if ($sort==='views') {
            $mq=(array)$query->get('meta_query',array());
            // Products with no view counter are still eligible after viewed products.
            $mq[]=array('relation'=>'OR','pgg_visited'=>array('key'=>self::VIEW_META,'compare'=>'EXISTS','type'=>'NUMERIC'), 'pgg_unvisited'=>array('key'=>self::VIEW_META,'compare'=>'NOT EXISTS'));
            $query->set('meta_query',$mq);
            $query->set('orderby',array('pgg_visited'=>'DESC','date'=>'DESC'));
        }
    }
    public function matches_pet_filter($product_id,$pet) {
        if (!$pet) return true;
        $clause=$this->pet_tax_clause($pet);
        if (!$clause) return true;
        $terms=wp_get_post_terms(absint($product_id),'product_cat',array('fields'=>'ids'));
        if (is_wp_error($terms) || !is_array($terms)) return false;
        $ids=array_map('intval',$terms);
        $roots=array_map('intval',(array)$clause['terms']);
        $hit=false;
        foreach($ids as $id) {
            if(in_array($id,$roots,true)) {$hit=true;break;}
            foreach((array)get_ancestors($id,'product_cat','taxonomy') as $ancestor) {
                if (in_array((int)$ancestor,$roots,true)) {$hit=true;break 2;}
            }
        }
        return ($clause['operator'] ?? 'IN')==='NOT IN' ? !$hit : $hit;
    }
    /**
     * Mirrors the two widgets on the existing Woodmart "پیشنهاد شگفت انگیز" design:
     *  1) six in-stock high-price products (the six observed live products can be pinned),
     *  2) six rotating products from term IDs 2274 / 2581 / 2013, OR-matched.
     * Terms are resolved by their actual taxonomy, not guessed from ID.
     * Extra candidates support category/brand/sort filters in the full amazing shop.
     * This query NEVER edits catalog or prices.
     */
    public function amazing_woodmart_candidate_ids($cfg,$max=360) {
        if (!function_exists('wc_get_product') || !class_exists('WP_Query')) return array();
        $max=max(12,min(600,absint($max)));
        $day=wp_date('Y-m-d');
        $revision=(int)get_option('pgg_home_product_revision',0);
        $key='pgg_woodmart_amazing_'.md5(wp_json_encode(array(
            (string)($cfg['ids']??''),(string)($cfg['woodmart_terms']??''),$max,$day,self::VERSION
        )));
        $cached=get_transient($key);
        if (is_array($cached) && isset($cached['revision'], $cached['ids'])
            && (int)$cached['revision']===$revision && is_array($cached['ids'])) return $cached['ids'];
        $stock=array('key'=>'_stock_status','value'=>'instock','compare'=>'=');
        $visible=array('taxonomy'=>'product_visibility','field'=>'name','terms'=>array('exclude-from-catalog'),'operator'=>'NOT IN');
        $base=array('post_type'=>'product','post_status'=>'publish','fields'=>'ids','no_found_rows'=>true,
            'ignore_sticky_posts'=>true,'meta_query'=>array($stock),'tax_query'=>array($visible));
        $valid=function($id) {
            $p=wc_get_product((int)$id);
            return $p && $p->is_visible() && $p->is_in_stock() && $p->get_stock_status()==='instock';
        };
        $seen=array();
        $first=array();
        $pins=array_slice(array_values(array_unique(array_filter(array_map('absint',preg_split('/[^0-9]+/',(string)($cfg['ids']??'')))))),0,6);
        foreach ($pins as $id) {
            if (get_post_type($id)!=='product' || get_post_status($id)!=='publish' || !$valid($id)) continue;
            $first[]=$id; $seen[$id]=true;
        }
        // WooCommerce's _price is maintained for sortable sale and regular prices.
        $highest=new WP_Query(array_merge($base,array('posts_per_page'=>$max<=24 ? 24 : max(100,min($max,180)),
            'meta_key'=>'_price','orderby'=>array('meta_value_num'=>'DESC','ID'=>'DESC'))));
        $premium_pool=array();
        foreach ((array)$highest->posts as $raw) {
            $id=(int)$raw;
            if (!$id || isset($seen[$id])) continue;
            // The WP_Query already enforces published, visible-in-catalog and in-stock.
            $premium_pool[]=$id;
            if(count($first)<6 && $valid($id)){$first[]=$id;$seen[$id]=true;}
        }
        // Elementor/Woodmart stores numeric term IDs for ANY product taxonomy.
        // Resolve each ID against WordPress; don't assume all three are categories.
        $term_ids=array_slice(array_values(array_unique(array_filter(array_map('absint',preg_split('/[^0-9]+/',(string)($cfg['woodmart_terms']??'2274,2581,2013')))))),0,24);
        $groups=array();
        foreach($term_ids as $id) {
            $term=get_term($id);
            if (!($term instanceof WP_Term)) continue;
            $taxonomy=get_taxonomy($term->taxonomy);
            if (!$taxonomy || !in_array('product',(array)$taxonomy->object_type,true)) continue;
            $groups[$term->taxonomy][]=(int)$term->term_id;
        }
        $term_pool=array();
        if ($groups) {
            $any=array('relation'=>'OR');
            foreach($groups as $taxonomy=>$ids) $any[]=array('taxonomy'=>$taxonomy,'field'=>'term_id',
                'terms'=>array_values(array_unique($ids)),'operator'=>'IN','include_children'=>$taxonomy==='product_cat');
            $filtered=new WP_Query(array_merge($base,array('posts_per_page'=>$max<=24 ? 30 : min(450,max(120,$max)),
                'orderby'=>array('date'=>'DESC','ID'=>'DESC'),'tax_query'=>array('relation'=>'AND',$visible,$any))));
            foreach((array)$filtered->posts as $raw) {
                $id=(int)$raw;
                if (!$id || isset($seen[$id])) continue;
                $term_pool[]=$id;
            }
            // A deterministic daily rotation is cheaper and more cache-friendly than SQL ORDER BY RAND().
            usort($term_pool,static function($a,$b) use ($day) {
                return strcmp(hash('sha256',$day.'|pgg-amazing|'.$a),hash('sha256',$day.'|pgg-amazing|'.$b));
            });
        }
        $second=array();
        foreach($term_pool as $id) {
            if (!$valid($id)) continue;
            $second[]=$id; $seen[$id]=true;
            if (count($second)>=6) break;
        }
        $results=array_merge($first,$second);
        // Additional valid candidates power the full paginated catalog without repeating IDs.
        foreach(array_merge($term_pool,$premium_pool) as $id) {
            if(isset($seen[$id])) continue;
            $results[]=$id; $seen[$id]=true;
            if(count($results)>=$max) break;
        }
        $results=array_slice($results,0,$max);
        set_transient($key,array('revision'=>$revision,'ids'=>$results),15*MINUTE_IN_SECONDS);
        return $results;
    }
    /** Sort via SQL on the already curated candidate IDs, avoiding 360 WC product hydrations. */
    private function sort_amazing_woodmart_ids($ids,$sort,$limit=12) {
        if($sort==='newest' || !$ids) return $ids; // Default = reference widget's 6 + 6 ranking.
        $args=array('post_type'=>'product','post_status'=>'publish','fields'=>'ids','no_found_rows'=>true,
            'ignore_sticky_posts'=>true,'posts_per_page'=>max(2,min(12,(int)$limit)),'post__in'=>$ids,
            'tax_query'=>array(array('taxonomy'=>'product_visibility','field'=>'name','terms'=>array('exclude-from-catalog'),'operator'=>'NOT IN')),
            'meta_query'=>array(array('key'=>'_stock_status','value'=>'instock','compare'=>'=')));
        if($sort==='price_asc' || $sort==='price_desc') {
            $args['meta_key']='_price';$args['orderby']='meta_value_num';
            $args['order']=$sort==='price_asc'?'ASC':'DESC';
        } else {
            $meta_key=$sort==='bestselling'?'total_sales':self::VIEW_META;
            $args['meta_query'][]=array('relation'=>'OR',
                'pgg_rank_present'=>array('key'=>$meta_key,'compare'=>'EXISTS','type'=>'NUMERIC'),
                'pgg_rank_missing'=>array('key'=>$meta_key,'compare'=>'NOT EXISTS'));
            $args['orderby']=array('pgg_rank_present'=>'DESC','date'=>'DESC');
        }
        $query=new WP_Query($args);
        return array_values(array_map('absint',(array)$query->posts));
    }
    public function query_ids($key,$cfg,$sort,$pet='') {
        $revision=(int)get_option('pgg_home_product_revision',0);
        $cache_key='pgg_hq_'.md5(wp_json_encode(array($key,$cfg,$sort,$pet,self::VERSION)));
        $cached=get_transient($cache_key);
        if (is_array($cached) && isset($cached['revision'], $cached['ids'])
            && (int)$cached['revision']===$revision && is_array($cached['ids'])) return $cached['ids'];
        // A shared curated pool also drives [pgg_amazing_shop] and its faceted AJAX.
        if($key==='amazing' && ($cfg['source']??'')==='woodmart_special') {
            // Cold-cache lightweight home needs only a small candidate pool.
            // The full amazing-shop still keeps its existing 360-product source.
            $ids=$this->amazing_woodmart_candidate_ids($cfg,
                ($this->light_home_rendering && $sort==='newest') ? 24 : 360);
            if($pet!=='') $ids=array_values(array_filter($ids,function($id)use($pet){return $this->matches_pet_filter($id,$pet);}));
            $limit=max(2,min(12,(int)($cfg['count']??12)));
            $ids=$this->sort_amazing_woodmart_ids($ids,$sort,$limit);
            $ids=array_slice($ids,0,$limit);
            set_transient($cache_key,array('revision'=>$revision,'ids'=>$ids),8*MINUTE_IN_SECONDS);
            return $ids;
        }
        $args=array('post_type'=>'product','post_status'=>'publish','posts_per_page'=>max(2,min(12,intval($cfg['count']))),'fields'=>'ids','no_found_rows'=>true,'ignore_sticky_posts'=>true,'suppress_filters'=>false);
        // Hidden catalog products must not consume the limited result slots.
        $tax=array(array('taxonomy'=>'product_visibility','field'=>'name','terms'=>array('exclude-from-catalog'),'operator'=>'NOT IN'));
        $source=$cfg['source'];
        $manual_ids = $source === 'manual'
            ? array_values(array_unique(array_filter(array_map('absint', explode(',', $cfg['ids'] ?? '')))))
            : array();
        if ($key === 'bulk' && $source === 'manual' &&
            (!$manual_ids || (count($manual_ids) === count(self::LEGACY_BULK_IDS) && !array_diff($manual_ids, self::LEGACY_BULK_IDS))) &&
            get_term_by('slug', 'bulk', 'product_tag') instanceof WP_Term) {
            // Legacy defaults were exported product IDs. Use the actual archive that the section links to.
            $source = 'tag';
            $cfg['term'] = 'bulk';
        }
        // Never display unrelated products when a selected taxonomy has no slug.
        if (in_array($source,array('category','tag'),true) && $cfg['term']==='') return array();
        if ($source==='manual') {
            // Old export IDs may no longer exist on staging. Allow a strictly
            // section-relevant fallback after the empty query, not arbitrary items.
            $args['post__in']=$manual_ids ?: array(0);
        } elseif ($source==='category' && $cfg['term']!=='') {
            $tax[]=array('taxonomy'=>'product_cat','field'=>'slug','terms'=>$cfg['term'],'include_children'=>true);
        } elseif ($source==='tag' && $cfg['term']!=='') {
            $tax[]=array('taxonomy'=>'product_tag','field'=>'slug','terms'=>$cfg['term']);
        } elseif ($source==='sale') {
            $sale_ids=wc_get_product_ids_on_sale();
            if (!$sale_ids) return array();
            $args['post__in']=array_slice(array_map('absint',$sale_ids),0,5000);
        } elseif ($source==='accessories') {
            $tax[]=$this->accessories_tax_clause();
        } elseif ($source==='featured') {
            $tax[]=array('taxonomy'=>'product_visibility','field'=>'slug','terms'=>array('featured'));
        }
        // Latest products may additionally be filtered by the existing cat/dogs terms.
        $pet_tax=$this->pet_tax_clause($pet);
        if ($pet_tax) $tax[]=$pet_tax;
        switch($sort) {
            case 'views':
                $args['meta_query']=array('relation'=>'OR','pgg_count'=>array('key'=>self::VIEW_META,'type'=>'NUMERIC','compare'=>'EXISTS'),'pgg_no_count'=>array('key'=>self::VIEW_META,'compare'=>'NOT EXISTS'));
                $args['orderby']=array('pgg_count'=>'DESC','date'=>'DESC');
                break;
            case 'bestselling':
                $args['meta_query']=array('relation'=>'OR','pgg_sales'=>array('key'=>'total_sales','type'=>'NUMERIC','compare'=>'EXISTS'),'pgg_no_sales'=>array('key'=>'total_sales','compare'=>'NOT EXISTS'));
                $args['orderby']=array('pgg_sales'=>'DESC','date'=>'DESC');
                break;
            case 'price_asc':
            case 'price_desc':
                $args['meta_key']='_price';
                $args['orderby']='meta_value_num';
                $args['order']=$sort==='price_asc'?'ASC':'DESC';
                break;
            case 'featured':
                if ($source==='manual') $args['orderby']='post__in';
                else {
                    $tax[]=array('taxonomy'=>'product_visibility','field'=>'slug','terms'=>array('featured'));
                    $args['orderby']='date';$args['order']='DESC';
                }
                break;
            default: $args['orderby']='date';$args['order']='DESC';break;
        }
        // Enforce stock availability in the query before LIMIT (also on AJAX).
        {
            $only_stock=array('key'=>'_stock_status','value'=>'instock','compare'=>'=');
            if (isset($args['meta_query']) && $args['meta_query']) {
                $args['meta_query']=array('relation'=>'AND','pgg_stock_only'=>$only_stock,'pgg_sort_filters'=>$args['meta_query']);
            } else {
                $args['meta_query']=array('pgg_stock_only'=>$only_stock);
            }
        }
        if ($tax) $args['tax_query']=count($tax)===1 ? $tax : array_merge(array('relation'=>'AND'),$tax);
        $q=new WP_Query($args);
        $ids=array_values(array_filter(array_map('intval',$q->posts),function($id) use ($cfg) {
            $p=wc_get_product($id);
            return $p && $p->is_visible() && $p->get_stock_status() === 'instock' && $p->is_in_stock();
        }));
        if ($sort === 'featured' && $source === 'manual' && count($ids) < (int)$args['posts_per_page']) {
            // Manual picks have priority; when some saved IDs are obsolete, fill the
            // remaining slots with ACTUAL WooCommerce featured products. Never
            // silently substitute recent products for the user's "منتخب" choice.
            $featured_args = $args;
            unset($featured_args['post__in']);
            $featured_tax = $tax;
            $featured_tax[] = array('taxonomy'=>'product_visibility','field'=>'slug','terms'=>array('featured'));
            $featured_args['tax_query'] = array_merge(array('relation'=>'AND'), $featured_tax);
            $featured_args['post__not_in'] = $ids;
            $featured_args['posts_per_page'] = max(1, (int)$args['posts_per_page'] - count($ids));
            $featured_args['orderby'] = array('date'=>'DESC', 'ID'=>'DESC');
            $featured_query = new WP_Query($featured_args);
            foreach ($featured_query->posts as $candidate_id) {
                $candidate = wc_get_product((int)$candidate_id);
                if ($candidate && $candidate->is_visible() && $candidate->is_in_stock()
                    && $candidate->get_stock_status() === 'instock') $ids[] = (int)$candidate_id;
            }
        }
        if (!$ids && $key === 'bulk' && $source === 'manual' && $sort !== 'featured' &&
            get_term_by('slug', 'bulk', 'product_tag') instanceof WP_Term) {
            $archive_config = array_merge($cfg, array('source'=>'tag', 'term'=>'bulk', 'ids'=>''));
            $ids = $this->query_ids($key, $archive_config, $sort, $pet);
        } elseif (!$ids && $sort !== 'featured' && !($key === 'bulk' && $source === 'tag' && $cfg['term'] === 'bulk') &&
            class_exists('PGG_Home_Integration')) {
            $ids=PGG_Home_Integration::instance()->relevant_fallback_ids($key,$cfg,$sort,$pet);
        }
        set_transient($cache_key,array('revision'=>$revision,'ids'=>$ids),8*MINUTE_IN_SECONDS);
        return $ids;
    }
    private function products_section($key,$cfg,$light=false) {
        $sort=$this->sort_value($key,$cfg);
        $pet_param='pgg_pet_'.$key;
        $pet=(($key==='latest' || $key==='bulk' || $key==='economic' || $key==='accessories') && isset($_GET[$pet_param]) && is_string($_GET[$pet_param]))
            ? sanitize_key(wp_unslash($_GET[$pet_param])) : '';
        if (!array_key_exists($pet,$this->pet_values($key))) $pet='';
        $global_pet=$this->home_pet_context();
        if ($global_pet) $pet=$global_pet;
        $ids=$this->query_ids($key,$cfg,$sort,$pet);
        if ($light && !$ids) return false; // Do not print empty rows in the lightweight homepage.
        // WP_Query(fields=ids) may not prime post/meta/term caches; WC product
        // hydration would otherwise issue repeated DB queries for each card.
        if ($ids && function_exists('_prime_post_caches')) {
            _prime_post_caches($ids, true, true);
        }
        $all=$cfg['url'];
        if (!$all && $cfg['source']==='category' && $cfg['term']) {
            $term=get_term_by('slug',$cfg['term'],'product_cat');
            if ($term && !is_wp_error($term)) $all=get_term_link($term);
        }
        if (!$all && $cfg['source']==='tag' && $cfg['term']) {
            $term=get_term_by('slug',$cfg['term'],'product_tag');
            if ($term && !is_wp_error($term)) $all=get_term_link($term);
        }
        // Bulk CTA must point to the real tag archive configured on this install
        // (correct Stage permalink too), not a stale hard-coded production path.
        if ($key === 'bulk' && taxonomy_exists('product_tag')) {
            $bulk_term = get_term_by('slug', 'bulk', 'product_tag');
            if ($bulk_term instanceof WP_Term) {
                $bulk_link = get_term_link($bulk_term);
                if (!is_wp_error($bulk_link)) $all = $bulk_link;
            }
        }
        $catalog_base=$all ?: home_url('/shop/');
        $catalog_link=self::catalog_url($catalog_base,$sort,$pet,$key);
        ?>
        <section class="pgg-home__products pgg-home__wrap" id="pgg-section-<?php echo esc_attr($key); ?>" data-pgg-default-sort="<?php echo esc_attr($sort); ?>" <?php if ($global_pet && !$ids) echo 'hidden'; ?>>
          <div class="pgg-home__section-head"><div><h2><?php echo esc_html($cfg['title']); ?></h2><p><?php echo esc_html($cfg['subtitle']); ?></p></div>
          <?php if($all && $key==='latest'): ?><a class="pgg-home__view-all" href="<?php echo esc_url($catalog_link); ?>" data-pgg-catalog-link data-pgg-catalog-base="<?php echo esc_attr($catalog_base); ?>">مشاهده همه <span aria-hidden="true">←</span></a><?php endif; ?></div>
          <?php if ($key==='amazing' && ($cfg['source']??'')==='woodmart_special'): ?>
            <div class="pgg-home__amazing-controls" aria-hidden="true"><span>✨ انتخاب‌های ویژه و متنوع امروز</span></div>
          <?php endif; ?>
          <?php if ($this->pet_values($key)): ?><nav class="pgg-home__pet-tabs" aria-label="فیلتر حیوان و محصولات">
          <?php foreach($this->pet_values($key) as $pet_val=>$pet_label):
            $tab_url=get_permalink(get_queried_object_id()) ?: home_url('/');
            $params=$this->public_query_args('pgg_pet_'.$key);
            unset($params['pgg_home_pet']);
            if ($pet_val!=='') $params['pgg_pet_'.$key]=$pet_val;
            if ($params) $tab_url=add_query_arg($params,$tab_url); ?>
            <a href="<?php echo esc_url($tab_url.'#pgg-section-'.$key); ?>" data-pgg-pet="<?php echo esc_attr($pet_val); ?>" <?php echo $pet===$pet_val?'aria-current="true"':''; ?>><?php echo esc_html($pet_label); ?></a>
          <?php endforeach; ?></nav><?php endif; ?>
          <?php if (!empty($cfg['sorting'])): ?><nav class="pgg-home__sort-tabs" aria-label="مرتب‌سازی محصولات" data-pgg-sort-tabs data-section="<?php echo esc_attr($key); ?>">
            <?php foreach(self::sort_options() as $val=>$label):
              $tab_url=get_permalink(get_queried_object_id()) ?: home_url('/');
              $params=$this->public_query_args('pgg_sort_'.$key);
              $params['pgg_sort_'.$key]=$val;
              $tab_url=add_query_arg($params,$tab_url);
            ?><a href="<?php echo esc_url($tab_url.'#pgg-section-'.$key); ?>" data-pgg-sort-value="<?php echo esc_attr($val); ?>" <?php echo $sort===$val?'aria-current="true"':''; ?>><?php echo esc_html($key==='amazing' && ($cfg['source']??'')==='woodmart_special' && $val==='newest' ? 'پیشنهادهای منتخب' : $label); ?></a><?php endforeach; ?>
          </nav><?php endif; ?>
          <?php $is_amazing_carousel = $key==='amazing' && ($cfg['source']??'')==='woodmart_special'; ?>
          <?php if($is_amazing_carousel): ?><div class="pgg-home__amazing-stage" data-pgg-amazing-stage><?php endif; ?>
          <div class="pgg-home__product-results" data-pgg-product-results aria-live="polite" aria-busy="false">
          <?php if (!$ids): ?><p class="pgg-home__empty" role="status">فعلاً کالای موجودی برای این انتخاب پیدا نشد. تب دیگری را امتحان کنید.<?php if(current_user_can('manage_options')): ?> <small>منبع محصولات را در پنل خانه گوگولی بررسی کنید.</small><?php endif; ?></p>
          <?php else: ?><div class="pgg-home__product-grid<?php echo $key==='amazing' && ($cfg['source']??'')==='woodmart_special' ? ' pgg-home__product-grid--woodmart-carousel' : ''; ?>" <?php if($key==='amazing' && ($cfg['source']??'')==='woodmart_special') echo 'data-pgg-amazing-track'; ?>>
          <?php foreach($ids as $id) { $product=wc_get_product($id); if ($product && $product->is_visible() && $product->get_stock_status() === 'instock') $this->product_card($product,false,$is_amazing_carousel); } ?>
          </div><?php endif; ?>
          </div>
          <?php if($is_amazing_carousel): ?>
            <button type="button" class="pgg-home__amazing-edge pgg-home__amazing-edge--prev" data-pgg-amazing-back aria-label="نمایش محصولات قبلی، حرکت به راست">
              <span class="pgg-home__amazing-edge-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" /></svg></span>
            </button>
            <button type="button" class="pgg-home__amazing-edge pgg-home__amazing-edge--next" data-pgg-amazing-next aria-label="نمایش محصولات بعدی، حرکت به چپ">
              <span class="pgg-home__amazing-edge-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M15 5l-7 7 7 7" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" /></svg></span>
            </button>
          </div><?php endif; ?>
          <?php if ($key!=='latest' && $all && !empty($cfg['button_enabled'])): ?>
            <div class="pgg-home__section-cta-wrap"><a class="pgg-home__section-cta" href="<?php echo esc_url($catalog_link); ?>" data-pgg-catalog-link data-pgg-catalog-base="<?php echo esc_attr($catalog_base); ?>">
              <?php echo esc_html(trim((string)($cfg['button_text'] ?? '')) ?: 'مشاهده همه'); ?><span aria-hidden="true">←</span>
            </a></div>
          <?php endif; ?>
        </section><?php
        return true;
    }
    /** v2.7.96: Keep attachment captions out of product-image tooltips, without changing media data. */
    private function pgg_product_card_image($attachment_id, $size, $attrs) {
        $html = wp_get_attachment_image($attachment_id, $size, false, $attrs);
        return preg_replace('/\s+title\s*=\s*"[^"]*"/i', '', (string) $html);
    }
    public function product_card($product, $compact = false, $amazing_swiper = false){
        if(!$product||!$product->is_visible()||$product->get_stock_status()!=='instock'||!$product->is_in_stock())return;
        // Home, landing, shop and related-product cards all use the same modern renderer.
        // Older saved `cards_advanced=0` must not silently switch just some pages back to legacy markup.
        $o=$this->options();
        $id=$product->get_id();$url=get_permalink($id);
        $imgid=$product->get_image_id();$img=$imgid?$this->pgg_product_card_image($imgid,'woocommerce_thumbnail',array('loading'=>'lazy','decoding'=>'async','alt'=>$product->get_name(),'sizes'=>'(max-width:420px) 46vw,(max-width:900px) 30vw,260px')):wc_placeholder_img('woocommerce_thumbnail');
        // Parent gallery: read-only. Four low-cost thumbs, no external image service.
        $gallery_ids = $this->light_home_rendering ? array() : array_values(array_unique(array_filter(array_map('absint', array_merge(
            $imgid ? array($imgid) : array(),
            (array) $product->get_gallery_image_ids()
        )))));
        $gallery_ids = array_slice($gallery_ids, 0, 4);
        $gallery_items = array();
        foreach ($gallery_ids as $gallery_id) {
            $image_data = wp_get_attachment_image_src($gallery_id, 'woocommerce_thumbnail');
            if (!$image_data || empty($image_data[0])) continue;
            $gallery_items[] = array('id'=>$gallery_id,'src'=>$image_data[0],
                'alt'=>get_post_meta($gallery_id,'_wp_attachment_image_alt',true) ?: $product->get_name());
        }
        $has_gallery = count($gallery_items) > 1;
        // Variation labels are previews, NOT a false claim that every combination is in stock.
        $variation_choice = array();
        if (!$this->light_home_rendering && $product->is_type('variable')) {
            foreach ((array)$product->get_variation_attributes() as $taxonomy=>$values) {
                if (!$values) continue;
                $labels = array();
                foreach (array_slice((array)$values,0,4) as $value) {
                    if (!$value) continue;
                    $term = taxonomy_exists($taxonomy) ? get_term_by('slug',$value,$taxonomy) : null;
                    $labels[] = $term && !is_wp_error($term) ? $term->name : $value;
                }
                if ($labels) $variation_choice = array('label'=>wc_attribute_label($taxonomy),'values'=>$labels,'total'=>count((array)$values));
                break;
            }
        }

        $simple=$product->is_type('simple')&&$product->is_purchasable();
        $regular=(float)$product->get_regular_price();$sale=(float)$product->get_sale_price();
        $discount=($product->is_on_sale()&&$regular>0&&$sale>0&&$sale<$regular)?min(99,(int)round(100*($regular-$sale)/$regular)):0;
        $brand = !empty($o['cards_show_brand']) ? $this->product_brand_link($id) : null;
        $specs=array();if(!$this->light_home_rendering && !empty($o['cards_show_specs'])){
            if($product->get_weight())$specs[]=array('وزن',$product->get_weight().' کیلوگرم');
            foreach($product->get_attributes() as $attr){if(count($specs)>=2)break;if(!is_object($attr)||!$attr->get_visible())continue;
            $val=trim(wp_strip_all_tags($product->get_attribute($attr->get_name())));if($val)$specs[]=array(wc_attribute_label($attr->get_name()),wp_trim_words($val,6,'…'));}
        }
        $external=get_post_meta($id,'_pgg_digikala_url',true);$host=strtolower((string)wp_parse_url($external,PHP_URL_HOST));if(!in_array($host,array('digikala.com','www.digikala.com'),true))$external='';
        $rating=$this->light_home_rendering ? 0.0 : (float)$product->get_average_rating();$votes=$this->light_home_rendering ? 0 : (int)$product->get_rating_count();
        ?>
        <article class="pgg-home__product pgg-home__product--advanced<?php echo $compact ? ' pgg-home__product--related' : ''; ?>" data-product-id="<?php echo (int)$id; ?>" data-pgg-card<?php if($has_gallery): ?> data-pgg-gallery<?php endif; ?><?php if($amazing_swiper): ?> data-pgg-amazing-card<?php endif; ?>>
          <div class="pgg-home__card-media">
          <?php echo PGG_Home_Expiry::badge($product); ?>
          <?php if($amazing_swiper && $has_gallery): ?>
            <div class="pgg-home__gallery-swiper" data-pgg-gallery-swiper role="region" aria-roledescription="اسلایدر" aria-label="تصاویر <?php echo esc_attr($product->get_name()); ?>">
              <div class="pgg-home__gallery-swiper-track" data-pgg-gallery-slides dir="rtl" tabindex="0" aria-label="برای دیدن عکس‌های بیشتر ورق بزنید">
                <?php foreach($gallery_items as $index=>$item): ?>
                  <a class="pgg-home__product-img pgg-home__gallery-slide" data-pgg-gallery-slide="<?php echo (int)$index; ?>" href="<?php echo esc_url($url); ?>" data-pgg-action="product" data-product-id="<?php echo (int)$id; ?>" draggable="false" aria-label="عکس <?php echo (int)($index+1); ?> از <?php echo (int)count($gallery_items); ?>، <?php echo esc_attr($product->get_name()); ?>">
                    <?php if($index===0): ?><?php echo wp_kses_post($img); ?><?php else: ?><?php echo wp_kses_post($this->pgg_product_card_image($item['id'],'woocommerce_thumbnail',array('loading'=>'lazy','decoding'=>'async','draggable'=>'false','alt'=>$product->get_name(),'sizes'=>'(max-width:420px) 75vw,(max-width:900px) 40vw,290px'))); ?><?php endif; ?>
                  </a>
                <?php endforeach; ?>
              </div>
            </div>
          <?php else: ?>
            <a class="pgg-home__product-img" href="<?php echo esc_url($url); ?>" data-pgg-action="product" data-product-id="<?php echo (int)$id; ?>"><?php echo wp_kses_post($img); ?></a>
          <?php endif; ?>
          <?php if($discount): ?><span class="pgg-home__sale"><?php echo (int)$discount; ?>%</span><?php elseif($product->is_on_sale()): ?><span class="pgg-home__sale">پیشنهاد ویژه</span><?php endif; ?>
          <?php if($has_gallery): ?>
            <button type="button" class="pgg-home__gallery-arrow pgg-home__gallery-arrow--prev" data-pgg-gallery-move="-1" aria-label="عکس قبلی <?php echo esc_attr($product->get_name()); ?>"><span aria-hidden="true">‹</span></button>
            <button type="button" class="pgg-home__gallery-arrow pgg-home__gallery-arrow--next" data-pgg-gallery-move="1" aria-label="عکس بعدی <?php echo esc_attr($product->get_name()); ?>"><span aria-hidden="true">›</span></button>
            <span class="pgg-home__gallery-counter" data-pgg-gallery-counter aria-live="polite">۱ / <?php echo esc_html(number_format_i18n(count($gallery_items))); ?></span>
          <?php endif; ?>
          </div>
          <?php if($has_gallery): ?><div class="pgg-home__gallery-thumbs" role="group" aria-label="انتخاب عکس محصول">
            <?php foreach($gallery_items as $index=>$item): ?>
              <button class="pgg-home__gallery-thumb<?php echo $index===0 ? ' is-active' : ''; ?>" type="button" data-pgg-gallery-thumb="<?php echo (int)$index; ?>" data-gallery-url="<?php echo esc_url($item['src']); ?>" data-gallery-alt="<?php echo esc_attr($item['alt']); ?>" aria-label="نمایش عکس <?php echo (int)($index+1); ?> از <?php echo count($gallery_items); ?>" aria-pressed="<?php echo $index===0 ? 'true' : 'false'; ?>">
                <?php // Gallery URLs stay in button attributes for arrow navigation; avoid hidden thumbnail image requests. ?>
              </button>
            <?php endforeach; ?>
          </div><?php endif; ?>
          <div class="pgg-home__product-details">
          <div class="pgg-home__card-mini">
            <span class="pgg-home__in-stock">موجود در انبار</span>
            <?php if ($brand): ?>
              <a class="pgg-home__card-brand" href="<?php echo esc_url($brand['url']); ?>" aria-label="مشاهده محصولات برند <?php echo esc_attr($brand['name']); ?>">
                <span class="pgg-home__card-brand-label">برند</span>
                <span class="pgg-home__card-brand-name"><?php echo esc_html($brand['name']); ?></span>
              </a>
            <?php endif; ?>
          </div>
          <a class="pgg-home__product-title" href="<?php echo esc_url($url); ?>" data-pgg-action="product" data-product-id="<?php echo (int)$id; ?>"><?php echo esc_html($product->get_name()); ?></a>
          <?php if(!$this->light_home_rendering && !empty($o['cards_show_rating'])&&$votes>0): ?><div class="pgg-home__rating" aria-label="امتیاز <?php echo esc_attr($rating); ?> از ۵"><span aria-hidden="true">★</span><?php echo esc_html(number_format_i18n($rating,1)); ?> <small>(<?php echo (int)$votes; ?>)</small></div><?php endif; ?>
          <div class="pgg-home__product-price"><?php echo wp_kses_post($product->get_price_html()); ?></div>
          <?php
          // Keep the same compact BNPL badge in both regular and low-CPU home cards.
          // The renderer uses the current product price; it does not run product queries,
          // alter checkout or add any asynchronous requests.
          if (class_exists('PGG_Home_Badge')) {
              echo PGG_Home_Badge::instance()->render($product, true);
          } elseif (!$this->light_home_rendering) {
              $this->installments_badge($product, $o);
          }
          ?>
          <?php if($simple): ?><div class="pgg-home__card-actions pgg-home__card-actions--buy"><?php $this->quantity_control($product); ?></div><?php endif; ?>
          <?php if(!$simple): ?>
            <div class="pgg-home__card-actions"><a class="pgg-home__card-view pgg-home__card-options pgg-home__card-options--premium" href="<?php echo esc_url($url); ?>" data-pgg-action="product" data-product-id="<?php echo (int)$id; ?>"><span class="pgg-home__options-icon" aria-hidden="true">🛒</span><span class="pgg-home__options-copy"><strong><?php echo esc_html($product->is_type('variable') ? 'انتخاب گزینه‌ها و خرید' : 'مشاهده و خرید محصول'); ?></strong></span><span class="pgg-home__options-chevron" aria-hidden="true">‹</span></a></div>
          <?php endif; ?>
          <?php
          // Text is local product content; do not perform another query or a remote request.
          $summary_text = trim(wp_strip_all_tags((string) $product->get_short_description()));
          $summary_text = $summary_text ? wp_trim_words($summary_text, $this->light_home_rendering ? 12 : 25, '…') : '';
          ?>
          <details class="pgg-home__card-description">
            <summary><span>توضیحات بیشتر</span><span class="pgg-home__card-description-toggle" aria-hidden="true">+</span></summary>
            <div class="pgg-home__card-description-body">
              <?php if($summary_text): ?><p><?php echo esc_html($summary_text); ?></p><?php endif; ?>
              <?php if($specs): ?><div class="pgg-home__card-specs"><?php foreach($specs as $sp): ?><span><?php echo esc_html($sp[0]); ?>: <b><?php echo esc_html($sp[1]); ?></b></span><?php endforeach; ?></div><?php endif; ?>
              <?php if($variation_choice): ?><div class="pgg-home__variation-preview"><span class="pgg-home__variation-label"><?php echo esc_html($variation_choice['label']); ?></span><div class="pgg-home__variation-tags"><?php foreach($variation_choice['values'] as $name): ?><span><?php echo esc_html($name); ?></span><?php endforeach; ?></div></div><?php endif; ?>
              <a href="<?php echo esc_url($url); ?>">مشاهده مشخصات کامل محصول ←</a>
            </div>
          </details>
          <?php if($external): ?><a class="pgg-home__marketplace" href="<?php echo esc_url($external); ?>" target="_blank" rel="nofollow sponsored noopener noreferrer">مشاهده محصول در دیجی‌کالا ↗</a><?php endif; ?>

          </div></article><?php
    }
    /**
     * Financial display never invents eligibility: use a payment-provider filter for
     * verified quotes, or explicitly opt into an approximate four-way split.
     * Only derived HTML; does not write product meta or modify gateway data.
     */
    private function installments_badge($product,$options) {
        if (!$product || !$product->is_in_stock()) return;
        $mode = isset($options['cards_installment_mode']) ? $options['cards_installment_mode'] : 'off';
        if ($mode !== 'verified') return;
        if ($mode === 'verified') {
            if (apply_filters('pgg_home_installment_provider_verified',false,$product) !== true) return;
            // Actual Digipay plugin API is not available. Integrators may supply
            // their *validated* gateway badge without duplicating their logic.
            $provided = apply_filters('pgg_home_installment_badge_html','',$product);
            if (is_string($provided) && trim($provided) !== '') {
                echo '<div class="pgg-home__digipay-provider" aria-label="طرح اقساطی پرداخت">'.wp_kses_post($provided).'</div>';
            }
            return;
        }
    }
    /** Cart quantity is deliberately not rendered server-side: public HTML is cacheable. */
    private function quantity_control($product) {
        $id = (int) $product->get_id();
        $name = $product->get_name();
        $single = $product->is_sold_individually() ? 1 : 0;
        $max = $product->managing_stock() && !$product->backorders_allowed() ? max(0,(int)$product->get_stock_quantity()) : 0;
        ?>
        <div class="pgg-home__quantity" data-pgg-qty-product="<?php echo $id; ?>" data-pgg-qty-single="<?php echo $single; ?>" data-pgg-qty-max="<?php echo $max; ?>" data-quantity="0" role="group" aria-label="<?php echo esc_attr('تعداد خرید '.$name); ?>">
          <button type="button" class="pgg-home__qty-btn pgg-home__qty-minus" data-pgg-qty-change="minus" aria-label="<?php echo esc_attr('کم‌کردن '.$name); ?>" disabled>−</button>
          <output class="pgg-home__qty-value" data-pgg-qty-value aria-live="polite">۰</output>
          <button type="button" class="pgg-home__qty-btn pgg-home__qty-plus" data-pgg-qty-change="plus" aria-label="<?php echo esc_attr('افزودن یک عدد '.$name); ?>"><span class="pgg-home__qty-symbol" aria-hidden="true">+</span><span class="pgg-home__qty-add-label" aria-hidden="true">افزودن به سبد خرید</span></button>
          <span class="pgg-home__qty-error" data-pgg-qty-error role="status" aria-live="polite"></span>
        </div><?php
    }
    private function legacy_card($product){

        if (!$product || !$product->is_visible() || $product->get_stock_status() !== 'instock' || !$product->is_in_stock()) return;
        $url=get_permalink($product->get_id());
        $img_id=$product->get_image_id();
        $img=$img_id ? $this->pgg_product_card_image($img_id,'woocommerce_thumbnail',array('loading'=>'lazy','decoding'=>'async','alt'=>$product->get_name(),'sizes'=>'(max-width: 480px) 46vw, (max-width: 900px) 30vw, 220px')) : wc_placeholder_img('woocommerce_thumbnail');
        $is_simple=$product->is_type('simple') && $product->is_purchasable() && $product->is_in_stock();
        ?>
        <article class="pgg-home__product" data-product-id="<?php echo (int)$product->get_id(); ?>"><a class="pgg-home__product-img" href="<?php echo esc_url($url); ?>" data-pgg-action="product" data-product-id="<?php echo (int)$product->get_id(); ?>"><?php echo wp_kses_post($img); ?><?php if($product->is_on_sale()): ?><span class="pgg-home__sale">تخفیف</span><?php endif; ?></a>
          <div class="pgg-home__product-details"><a class="pgg-home__product-title" href="<?php echo esc_url($url); ?>" data-pgg-action="product" data-product-id="<?php echo (int)$product->get_id(); ?>"><?php echo esc_html($product->get_name()); ?></a>
          <div class="pgg-home__product-price"><?php echo wp_kses_post($product->get_price_html()); ?></div>
          <?php $this->installments_badge($product,$this->options()); ?>
          <?php if($is_simple): $this->quantity_control($product); else: ?><a class="pgg-home__card-view" href="<?php echo esc_url($url); ?>" data-pgg-action="product" data-product-id="<?php echo (int)$product->get_id(); ?>">انتخاب گزینه‌ها</a><?php endif; ?></div>
        </article><?php
    }
    /** Resolve home tiles to canonical WooCommerce category URLs; never guess missing taxonomy terms. */
    private function home_tile_destination($item) {
        $directory = home_url('/product-category/');
        $raw = trim((string)($item['link'] ?? ''));
        $title = trim((string)($item['title'] ?? ''));
        $term = null;
        // Resolve explicitly configured category links against the real current taxonomy.
        if ($raw && taxonomy_exists('product_cat')) {
            $parts = wp_parse_url($raw);
            $path = isset($parts['path']) ? trim((string)$parts['path'],'/') : '';
            $path_parts = $path === '' ? array() : explode('/',$path);
            $cat_pos = array_search('product-category',$path_parts,true);
            if ($cat_pos !== false && count($path_parts) > $cat_pos+1) {
                $slug = rawurldecode(end($path_parts));
                $candidate = get_term_by('slug',sanitize_title($slug),'product_cat');
                if ($candidate instanceof WP_Term) $term = $candidate;
            }
        }
        // Historic default /shop/ tiles must not send a category click to generic shop.
        if (!$term && (!$raw || trim((string)wp_parse_url($raw,PHP_URL_PATH),'/') === 'shop')) {
            $slugs = array(
                'اسباب‌بازی'=>'cat-toys', 'اسباب بازی'=>'cat-toys',
                'خاک گربه'=>'cat-litter-sand',
            );
            if (isset($slugs[$title])) {
                $candidate = get_term_by('slug',$slugs[$title],'product_cat');
                if ($candidate instanceof WP_Term) $term = $candidate;
            }
            if (!$term && $title !== '') {
                $candidate = get_term_by('name',$title,'product_cat');
                if ($candidate instanceof WP_Term) $term = $candidate;
            }
            if (!$term) return array('url'=>$directory,'term_id'=>0);
        }
        if ($term instanceof WP_Term) {
            $url = get_term_link($term,'product_cat');
            if (!is_wp_error($url)) return array('url'=>$url,'term_id'=>(int)$term->term_id);
        }
        // Keep intentionally customized non-category links unchanged.
        return array('url'=>$raw ? $this->sanitize_link($raw) : $directory,'term_id'=>0);
    }
    /** Shortcode for Elementor or any normal WordPress content; placement is manual. */
    public function categories_shortcode($atts=array()) {
        if (!taxonomy_exists('product_cat') || !function_exists('wc_get_product')) return '';
        $a=shortcode_atts(array('group'=>'all','limit'=>'10','title'=>'دسته‌بندی‌های محبوب'),$atts,'pgg_home_categories');
        $group=sanitize_key((string)$a['group']);
        if (!in_array($group,array('all','dog','cat','toys','accessories','birds','rodents','other'),true)) $group='all';
        $limit=max(2,min(24,absint($a['limit'])));
        // Shortcodes inside Elementor are not necessarily discoverable in post_content.
        wp_enqueue_style('pgg-home-front');
        wp_enqueue_script('pgg-home-category-tabs',plugins_url('assets/categories-tabs.js',__FILE__),array(),self::VERSION,true);
        $o=$this->options();
        ob_start(); ?>
        <div class="pgg-home pgg-home--categories-shortcode pgg-home--mobile-<?php echo (int)$o['mobile_cols']; ?>" dir="rtl">
            <?php $this->tiles($o['tiles'],$group,$limit,(string)$a['title']); ?>
        </div>
        <?php return ob_get_clean();
    }

    /** One deterministic category group, favoring taxonomy ancestors over misleading card text. */
    private function home_category_group($term) {
        if (!($term instanceof WP_Term)) return 'other';
        $own=mb_strtolower($term->name.' '.$term->slug,'UTF-8');
        // Toys and accessories are cross-animal departments and take precedence over pet roots.
        if (preg_match('/اسباب[‌\\s-]*بازی|بازی[‌\\s-]*کردن|\\btoys?\\b|plaything|سرگرمی/u',$own)) return 'toys';
        if (preg_match('/اکسسوری|لوازم[‌\\s-]*جانبی|پوشاک|لباس|قلاده|گردنبند|بند[‌\\s-]*قلاده|جای[‌\\s-]*خواب|تشک|ظرف[‌\\s-]*(غذا|آب)|باکس[‌\\s-]*حمل|کیف[‌\\s-]*حمل|\\baccessor|collar|leash|bed|carrier|apparel|clothing/u',$own)) return 'accessories';
        $ancestors=get_ancestors((int)$term->term_id,'product_cat','taxonomy');
        $root=$term;
        if ($ancestors) {
            $candidate=get_term((int)end($ancestors),'product_cat');
            if ($candidate instanceof WP_Term && !is_wp_error($candidate)) $root=$candidate;
        }
        $family=mb_strtolower($root->name.' '.$root->slug,'UTF-8');
        if (preg_match('/dogs?|سگ/u',$family)) return 'dog';
        if (preg_match('/cat|گربه/u',$family)) return 'cat';
        if (preg_match('/birds?|brid|پرنده|طوطی|مینا/u',$family)) return 'birds';
        if (preg_match('/rodent|جوند|همستر|خرگوش|خوکچه/u',$family)) return 'rodents';
        // The root may be a generic accessories/toys parent.
        if (preg_match('/اسباب[‌\\s-]*بازی|\\btoys?\\b/u',$family)) return 'toys';
        if (preg_match('/اکسسوری|لوازم[‌\\s-]*جانبی|\\baccessor/u',$family)) return 'accessories';
        return 'other';
    }

    private function home_category_icon($group,$term) {
        $label=mb_strtolower($term->name.' '.$term->slug,'UTF-8');
        if (preg_match('/تشویقی|treat/u',$label)) return '🦴';
        if (preg_match('/خاک[‌\\s-]*گربه|litter/u',$label)) return '✨';
        if (preg_match('/غذا|food|خوراک/u',$label)) return $group==='birds' ? '🌾' : '🥣';
        return array('dog'=>'🐕','cat'=>'🐈','toys'=>'🎾','accessories'=>'🎀','birds'=>'🦜','rodents'=>'🐹','other'=>'🐾')[$group] ?? '🐾';
    }

    /** Available WooCommerce taxonomy terms, grouped into responsive department cards. */
    private function tiles($items,$chosen='all',$limit=10,$title='دسته‌بندی‌های محبوب') {
        if (!taxonomy_exists('product_cat')) return;
        $available=PGG_Home_Categories::available_term_ids();
        if (!$available) return;
        $spec=array(
            'dog'=>array('title'=>'سگ','icon'=>'🐶','desc'=>'غذا، تشویقی و نیازهای سگ‌ها'),
            'cat'=>array('title'=>'گربه','icon'=>'🐱','desc'=>'غذا، تشویقی و نیازهای گربه‌ها'),
            'toys'=>array('title'=>'اسباب‌بازی','icon'=>'🎾','desc'=>'سرگرمی و بازی برای دوست کوچولوت'),
            'accessories'=>array('title'=>'اکسسوری و لوازم','icon'=>'🎀','desc'=>'لوازم جانبی و وسایل کاربردی'),
            'birds'=>array('title'=>'پرندگان','icon'=>'🦜','desc'=>'محصولات و ملزومات پرندگان'),
            'rodents'=>array('title'=>'جوندگان','icon'=>'🐹','desc'=>'محصولات همستر، خرگوش و سایر جوندگان'),
            'other'=>array('title'=>'سایر دسته‌ها','icon'=>'🐾','desc'=>'دسته‌های دیگر فروشگاه'),
        );
        $groups=array_fill_keys(array_keys($spec),array());
        $seen=array();
        // Curated tiles lead their departments; legacy settings are preserved.
        foreach ((array)$items as $item) {
            if (!is_array($item)) continue;
            $destination=$this->home_tile_destination($item);
            $id=(int)$destination['term_id'];
            if (!$id || !isset($available[$id]) || isset($seen[$id])) continue;
            $term=get_term($id,'product_cat');
            if (!($term instanceof WP_Term) || is_wp_error($term)) continue;
            $key=$this->home_category_group($term);
            $item['title']=$term->name; // Use the real taxonomy name, not a stale hand-entered label.
            $groups[$key][]=array('item'=>$item,'term'=>$term,'destination'=>$destination);
            $seen[$id]=true;
        }
        // Offer enough choices in each department without rendering the entire deep taxonomy.
        $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false,'number'=>0));
        if (!is_wp_error($terms) && is_array($terms)) {
            usort($terms,function($a,$b){
                $ar=(int)$a->parent===0?0:1; $br=(int)$b->parent===0?0:1;
                if ($ar!==$br) return $ar<=>$br;
                $c=(int)$b->count<=>(int)$a->count;
                return $c!==0?$c:strnatcasecmp($a->name,$b->name);
            });
            foreach ($terms as $term) {
                $id=(int)$term->term_id;
                if (!isset($available[$id]) || isset($seen[$id])) continue;
                $key=$this->home_category_group($term);
                if ($chosen!=='all' && $chosen!==$key) continue;
                if (count($groups[$key]) >= $limit) continue;
                $url=get_term_link($term,'product_cat');
                if (is_wp_error($url)) continue;
                $groups[$key][]=array(
                    'item'=>array('title'=>$term->name,'subtitle'=>'محصولات موجود','emoji'=>$this->home_category_icon($key,$term)),
                    'term'=>$term,
                    'destination'=>array('url'=>$url,'term_id'=>$id),
                );
                $seen[$id]=true;
            }
        }
        foreach ($groups as $key=>$rows) $groups[$key]=array_slice($rows,0,$limit);
        if ($chosen!=='all') {
            $groups=array($chosen=>$groups[$chosen] ?? array());
        }
        $groups=array_filter($groups,function($rows){return !empty($rows);});
        if (!$groups) return;
        // First screen is a curated, genuinely stocked selection; never render every
        // department expanded on initial paint. Existing group shortcodes stay intact.
        $featured=array();
        if ($chosen==='all' && count($groups)>1) {
            $picks=array('dog'=>2,'cat'=>2,'toys'=>1,'accessories'=>1,'birds'=>1,'rodents'=>1,'other'=>1);
            foreach ($picks as $department=>$max) {
                if (empty($groups[$department])) continue;
                $candidates=$groups[$department];
                usort($candidates,static function($a,$b){
                    $rank=static function($row){
                        $term=$row['term'];
                        $name=mb_strtolower((string)$term->name.' '.$term->slug,'UTF-8');
                        $score=(int)$term->parent===0 ? 40 : 0;
                        if (preg_match('/غذا|food|خوراک/u',$name)) $score-=30;
                        elseif (preg_match('/تشویقی|treat|خاک|litter/u',$name)) $score-=20;
                        return $score;
                    };
                    return $rank($a)<=>$rank($b);
                });
                foreach (array_slice($candidates,0,$max) as $row) $featured[]=$row;
            }
            $featured=array_slice($featured,0,8);
        }
        $compact_initial=6;
        wp_enqueue_script('pgg-home-category-tabs',plugins_url('assets/categories-tabs.js',__FILE__),array(),self::VERSION,true);
        $unique=wp_unique_id('pgg-home-categories-');
        ?>
        <section class="pgg-home__categories pgg-home__wrap pgg-home__categories--grouped" data-pgg-category-groups="" dir="rtl" aria-labelledby="<?php echo esc_attr($unique); ?>">
          <div class="pgg-home__section-head">
            <div><h2 id="<?php echo esc_attr($unique); ?>"><?php echo esc_html($title); ?></h2><p>دسته‌های کاربردی و موجود؛ با یک لمس انتخاب کن</p></div>
            <a class="pgg-home__categories-all" href="<?php echo esc_url(home_url('/product-category/')); ?>">همه دسته‌بندی‌ها <span aria-hidden="true">←</span></a>
          </div>
          <?php if (count($groups)>1): ?>
          <nav class="pgg-home__category-tabs" aria-label="فیلتر گروه دسته‌بندی‌ها" data-pgg-category-tabs="">
            <button type="button" class="is-active" data-pgg-cat-filter="all" aria-pressed="true">✨ همه</button>
            <?php foreach ($groups as $key=>$rows): ?><button type="button" data-pgg-cat-filter="<?php echo esc_attr($key); ?>" aria-pressed="false"><?php echo esc_html($spec[$key]['icon'].' '.$spec[$key]['title']); ?></button><?php endforeach; ?>
          </nav>
          <?php endif; ?>
          <div class="pgg-home__category-departments" data-pgg-category-departments="">
            <?php if ($featured): ?>
            <section class="pgg-home__category-department pgg-home__category-department--featured" data-pgg-cat-group="all" aria-label="دسته‌های منتخب و موجود">
              <div class="pgg-home__category-department-head"><div><span class="pgg-home__category-department-emoji" aria-hidden="true">✨</span><div><h3>پیشنهادهای محبوب</h3><p>دسترسی سریع به دسته‌های پرکاربرد</p></div></div></div>
              <div class="pgg-home__category-grid">
              <?php foreach ($featured as $row): $item=$row['item']; $destination=$row['destination']; $key=$this->home_category_group($row['term']); ?>
                <a class="pgg-home__category" href="<?php echo esc_url($destination['url']); ?>" <?php if(class_exists('PGG_Home_Integration')) echo PGG_Home_Integration::instance()->link_data_attributes($destination['url'],'category',(int)$destination['term_id']); ?>>
                  <span class="pgg-home__category-icon" aria-hidden="true"><?php echo esc_html((string)(!empty($item['emoji'])?$item['emoji']:$this->home_category_icon($key,$row['term']))); ?></span>
                  <strong><?php echo esc_html($item['title']); ?></strong><small><?php echo esc_html((string)($item['subtitle']??'محصولات موجود')); ?></small>
                </a>
              <?php endforeach; ?>
              </div>
            </section>
            <?php endif; ?>
            <?php foreach ($groups as $key=>$rows): ?>
            <section class="pgg-home__category-department" data-pgg-cat-group="<?php echo esc_attr($key); ?>" aria-label="<?php echo esc_attr($spec[$key]['title']); ?>"<?php if ($featured) echo ' hidden'; ?>>
              <div class="pgg-home__category-department-head"><div><span class="pgg-home__category-department-emoji" aria-hidden="true"><?php echo esc_html($spec[$key]['icon']); ?></span><div><h3><?php echo esc_html($spec[$key]['title']); ?></h3><p><?php echo esc_html($spec[$key]['desc']); ?></p></div></div><span class="pgg-home__category-department-count"><?php echo esc_html(number_format_i18n(count($rows))); ?> دسته</span></div>
              <div class="pgg-home__category-grid">
                <?php foreach ($rows as $row_index=>$row): $item=$row['item']; $destination=$row['destination']; ?>
                  <a class="pgg-home__category" href="<?php echo esc_url($destination['url']); ?>" <?php if($row_index >= $compact_initial) echo ' data-pgg-cat-extra hidden'; ?> <?php if(class_exists('PGG_Home_Integration')) echo PGG_Home_Integration::instance()->link_data_attributes($destination['url'],'category',(int)$destination['term_id']); ?>>
                    <span class="pgg-home__category-icon" aria-hidden="true"><?php echo esc_html((string)(!empty($item['emoji'])?$item['emoji']:$this->home_category_icon($key,$row['term']))); ?></span>
                    <strong><?php echo esc_html($item['title']); ?></strong><small><?php echo esc_html((string)($item['subtitle']??'محصولات موجود')); ?></small>
                  </a>
                <?php endforeach; ?>
              </div>
              <?php if (count($rows)>$compact_initial): ?>
              <button type="button" class="pgg-home__category-more" data-pgg-cat-more aria-expanded="false"
                data-more-label="نمایش <?php echo esc_attr(number_format_i18n(count($rows)-$compact_initial)); ?> دسته دیگر"
                data-less-label="نمایش کمتر">نمایش <?php echo esc_html(number_format_i18n(count($rows)-$compact_initial)); ?> دسته دیگر <span aria-hidden="true">⌄</span></button>
              <?php endif; ?>
            </section>
            <?php endforeach; ?>
          </div>
        </section>
        <?php
    }
    public function product_brand_link($product_id) {
        return PGG_Home_Brand::link($product_id, $this->options()['brands_taxonomy'] ?? 'auto');
    }

    /** Find the registered product brand taxonomy without assuming the theme plugin. */
    private function brand_taxonomy($choice='auto') {
        $known = PGG_Home_Brand::TAXONOMIES;
        if ($choice!=='auto' && in_array($choice,$known,true)) {
            return taxonomy_exists($choice) ? $choice : '';
        }
        foreach ($known as $taxonomy) {
            if (taxonomy_exists($taxonomy)) return $taxonomy;
        }
        return '';
    }
    /** Return normalized brand cards: name, archive URL, optional attachment/logo, count. */
    private function brand_items($o) {
        $max=max(2,min(24,intval($o['brands_count'] ?? 12)));
        $items=array();
        if (($o['brands_source'] ?? 'taxonomy')==='manual') {
            foreach ((array)($o['brands_manual'] ?? array()) as $b) {
                $name=trim((string)($b['name'] ?? ''));
                $url=trim((string)($b['url'] ?? ''));
                if ($name==='' || $url==='') continue;
                $items[]=array('name'=>$name,'url'=>$url,'img_id'=>0,'image'=>(string)($b['image'] ?? ''),'count'=>null);
                if(count($items)>=$max) break;
            }
            return $items;
        }
        $tax=$this->brand_taxonomy($o['brands_taxonomy'] ?? 'auto');
        if (!$tax) return array();
        $ids=array_values(array_unique(array_filter(array_map('absint',explode(',',(string)($o['brands_term_ids'] ?? ''))))));
        $args=array('taxonomy'=>$tax,'hide_empty'=>true,'number'=>$max);
        if($ids) {
            $args['include']=array_slice($ids,0,24);
            $args['orderby']='include';
            // Chosen brands may have 0 assigned products on a staging copy.
            $args['hide_empty']=false;
        } elseif(($o['brands_sort'] ?? 'popular')==='name') {
            $args['orderby']='name';$args['order']='ASC';
        } else {
            $args['orderby']='count';$args['order']='DESC';
        }
        $terms=get_terms($args);
        if (is_wp_error($terms) || !is_array($terms)) return array();
        foreach ($terms as $term) {
            if (!($term instanceof WP_Term)) continue;
            $url=get_term_link($term);
            if(is_wp_error($url) || !$url) continue;
            $img_id=absint(get_term_meta($term->term_id,'thumbnail_id',true));
            $items[]=array('name'=>$term->name,'url'=>$url,'img_id'=>$img_id,'image'=>'','count'=>intval($term->count),'term_id'=>(int)$term->term_id);
            if(count($items)>=$max) break;
        }
        return $items;
    }
    /** Lightweight brand destination for home/header anchors: no logo images or AJAX. */
    private function light_home_brands($o) {
        $brands = array();
        if (!empty($o['brands_enabled'])) {
            $cfg = $o;
            $cfg['brands_count'] = min(6, max(2, (int)($o['brands_count'] ?? 6)));
            $brands = $this->brand_items($cfg);
        }
        $all_link = !empty($o['brands_all_link']) ? $o['brands_all_link'] : home_url('/brands/');
        echo '<section class="pgg-home__brands pgg-home__brands--light pgg-home__wrap" id="pgg-section-brands" aria-label="برندهای پت گوگولی">';
        echo '<div class="pgg-home__section-head"><h2>برندهای گوگولی</h2><a class="pgg-home__view-all" href="' . esc_url($all_link) . '">مشاهده همه برندها <span aria-hidden="true">←</span></a></div>';
        if ($brands) {
            echo '<nav class="pgg-home__brand-light-links" aria-label="برندهای محبوب">';
            foreach ($brands as $brand) {
                echo '<a href="' . esc_url($brand['url']) . '">' . esc_html($brand['name']) . '</a>';
            }
            echo '</nav>';
        }
        echo '</section>';
    }
    private function brands_section($o) {
        $items=$this->brand_items($o);
        if (!$items) {
            // Do not expose placeholder/empty section to customers. Inform administrators.
            if(!current_user_can('manage_options')) return;
        }
        ?>
        <section class="pgg-home__brands pgg-home__wrap" id="pgg-section-brands" aria-label="برندهای پت گوگولی">
          <div class="pgg-home__section-head"><div><h2><?php echo esc_html($o['brands_title']); ?></h2><p><?php echo esc_html($o['brands_subtitle']); ?></p></div>
          <a class="pgg-home__view-all" href="<?php echo esc_url(!empty($o['brands_all_link']) ? $o['brands_all_link'] : home_url('/brands/')); ?>">مشاهده همه برندها <span aria-hidden="true">←</span></a></div>
          <?php if (!$items): ?><p class="pgg-home__empty">هنوز برندی برای نمایش یافت نشد. در پنل خانه گوگولی، منبع برندها و شناسه‌ها را بررسی کنید.</p>
          <?php else: ?><div class="pgg-home__brand-grid">
            <?php foreach($items as $b): ?>
            <a class="pgg-home__brand-card" data-pgg-action="brand" <?php if(!empty($b['term_id'])): ?>data-brand-id="<?php echo (int)$b['term_id']; ?>"<?php endif; ?> href="<?php echo esc_url($b['url']); ?>" aria-label="<?php echo esc_attr('مشاهده محصولات برند '.$b['name']); ?>">
                <span class="pgg-home__brand-media">
                  <?php if(!empty($b['img_id'])):
                     echo wp_get_attachment_image($b['img_id'],'medium',false,array('class'=>'pgg-home__brand-logo','loading'=>'lazy','decoding'=>'async','alt'=>$b['name'],'sizes'=>'(max-width: 767px) 42vw, 180px'));
                   elseif(!empty($b['image'])): ?>
                     <img class="pgg-home__brand-logo" src="<?php echo esc_url($b['image']); ?>" alt="<?php echo esc_attr($b['name']); ?>" width="160" height="100" loading="lazy" decoding="async">
                   <?php else: ?><span class="pgg-home__brand-placeholder" aria-hidden="true">برند</span><?php endif; ?>
                </span>
                <strong class="pgg-home__brand-name"><?php echo esc_html($b['name']); ?></strong>
                <?php if(!empty($o['brands_show_count']) && $b['count']!==null): ?><small class="pgg-home__brand-count"><?php echo esc_html(number_format_i18n($b['count'])); ?> محصول</small><?php endif; ?>
            </a>
            <?php endforeach; ?>
          </div><?php endif; ?>
        </section><?php
    }
    /** Cached brand availability and historical product sales from WooCommerce lookup. */
    private function brand_directory_metrics($tax, $terms) {
        global $wpdb;
        $revision = (int)get_option('pgg_home_product_revision', 0);
        $cache_key = 'pgg_brand_rank_' . md5($tax . '|' . $revision);
        $cached = get_transient($cache_key);
        if (is_array($cached)) return $cached;
        $metrics = array();
        $tax_ids = array();
        foreach ($terms as $term) {
            if (!($term instanceof WP_Term)) continue;
            $tax_ids[] = (int)$term->term_taxonomy_id;
            $metrics[(int)$term->term_id] = array('available'=>0,'sales'=>0);
        }
        if (!$tax_ids) return $metrics;
        // One aggregate query, not one request per brand; uses product lookup indexed stock status.
        $placeholders = implode(',', array_fill(0, count($tax_ids), '%d'));
        $sql = "SELECT tt.term_id AS term_id, COUNT(DISTINCT p.ID) AS available, 
                       COALESCE(SUM(COALESCE(l.total_sales, 0)), 0) AS sales
                FROM {$wpdb->term_relationships} tr
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
                INNER JOIN {$wpdb->prefix}wc_product_meta_lookup l ON l.product_id = p.ID
                WHERE tr.term_taxonomy_id IN ($placeholders)
                  AND p.post_type = 'product' AND p.post_status = 'publish'
                  AND l.stock_status = 'instock'
                GROUP BY tt.term_id";
        $rows = $wpdb->get_results($wpdb->prepare($sql, $tax_ids));
        if (is_array($rows)) foreach ($rows as $row) {
            $id = (int)$row->term_id;
            if (isset($metrics[$id])) {
                $metrics[$id] = array('available'=>(int)$row->available,'sales'=>(int)$row->sales);
            }
        }
        set_transient($cache_key, $metrics, 20 * MINUTE_IN_SECONDS);
        return $metrics;
    }
    /** Native brand directory, without a second catalog or an iframe. */
    public function brands_directory_shortcode($atts = array()) {
        $atts = shortcode_atts(array('hide_empty'=>'0','show_count'=>'1'),$atts,'pgg_brands');
        $tax=$this->brand_taxonomy($this->options()['brands_taxonomy'] ?? 'auto');
        if (!$tax) return '<p class="pgg-brands-directory__empty">برندهای فروشگاه هنوز تعریف نشده‌اند.</p>';
        $terms=get_terms(array('taxonomy'=>$tax,'hide_empty'=>($atts['hide_empty']==='1'),'orderby'=>'name','order'=>'ASC','number'=>0));
        if (is_wp_error($terms) || !$terms) return '<p class="pgg-brands-directory__empty">برندی برای نمایش یافت نشد.</p>';
        $metrics = $this->brand_directory_metrics($tax, $terms);
        usort($terms, static function($a, $b) use ($metrics) {
            $av = $metrics[(int)$a->term_id] ?? array('available'=>0,'sales'=>0);
            $bv = $metrics[(int)$b->term_id] ?? array('available'=>0,'sales'=>0);
            if (($av['available'] > 0) !== ($bv['available'] > 0)) return ($av['available'] > 0) ? -1 : 1;
            if ($av['sales'] !== $bv['sales']) return $bv['sales'] <=> $av['sales'];
            if ($av['available'] !== $bv['available']) return $bv['available'] <=> $av['available'];
            return strnatcasecmp($a->name, $b->name);
        });
        wp_enqueue_style('pgg-home-front');
        $this->enqueue_card_assets();
        wp_enqueue_style('pgg-home-brands-directory',plugins_url('assets/brands-directory.css',__FILE__),array('pgg-home-front'),self::VERSION);
        ob_start(); ?>
        <section class="pgg-brands-directory" dir="rtl" aria-label="برندهای فروشگاه پت گوگولی">
          <div class="pgg-brands-directory__hero"><span>🐾 برندهای پت گوگولی</span><h1>همه برندها، یک‌جا</h1><p>برندهای پرفروش و دارای کالای موجود در ابتدای فهرست قرار دارند.</p>
          <label class="pgg-brands-directory__search"><span aria-hidden="true">⌕</span><input type="search" placeholder="جست‌وجوی نام برند..." aria-label="جست‌وجوی برند" data-pgg-brand-search></label></div>
          <div class="pgg-brands-directory__grid" data-pgg-brand-grid>
          <?php foreach ($terms as $term): if (!($term instanceof WP_Term)) continue; $url=get_term_link($term); if(is_wp_error($url)) continue;
            $img_id=absint(get_term_meta($term->term_id,'thumbnail_id',true)); ?>
            <?php $available = (int)($metrics[(int)$term->term_id]['available'] ?? 0); ?>
            <a class="pgg-brands-directory__card<?php echo $available ? '' : ' pgg-brands-directory__card--unavailable'; ?>" data-pgg-brand-name="<?php echo esc_attr($term->name); ?>" href="<?php echo esc_url($url); ?>">
              <span class="pgg-brands-directory__logo"><?php if ($img_id) echo wp_get_attachment_image($img_id,'medium',false,array('alt'=>$term->name,'loading'=>'lazy','decoding'=>'async')); else echo '<span aria-hidden="true">🐾</span>'; ?></span>
              <strong><?php echo esc_html($term->name); ?></strong>
              <?php if($atts['show_count']==='1'): ?><small><?php echo $available ? esc_html(number_format_i18n($available).' محصول موجود') : 'فعلاً ناموجود'; ?></small><?php endif; ?>
            </a>
          <?php endforeach; ?></div><p class="pgg-brands-directory__empty" data-pgg-brand-empty hidden>برندی با این نام پیدا نشد.</p>
        </section>
        <script>(function(){document.querySelectorAll('.pgg-brands-directory').forEach(function(root){if(root.dataset.ready)return;root.dataset.ready='1';var field=root.querySelector('[data-pgg-brand-search]');var cards=root.querySelectorAll('[data-pgg-brand-name]');var empty=root.querySelector('[data-pgg-brand-empty]');field.addEventListener('input',function(){var q=field.value.trim().replace(/[يى]/g,'ی').replace(/ك/g,'ک').toLocaleLowerCase();var n=0;cards.forEach(function(card){var name=card.getAttribute('data-pgg-brand-name').replace(/[يى]/g,'ی').replace(/ك/g,'ک').toLocaleLowerCase();var match=!q||name.includes(q);card.hidden=!match;if(match)n++;});empty.hidden=n>0;});});})();</script>
        <?php return ob_get_clean();
    }
    /** Original store FAQ upgraded to an accessible, responsive accordion and side image. */
    private function faq($o) {
        $faqs = isset($o['faqs']) && is_array($o['faqs']) ? $o['faqs'] : array();
        if (!$faqs) return;
        $faq_group = function_exists('wp_unique_id') ? wp_unique_id('pgg-home-faq-') : 'pgg-home-faq';
        ?>
        <section class="pgg-home__faq pgg-home__wrap" aria-labelledby="pgg-home-faq-heading">
            <div class="pgg-home__section-head"><div><h2 id="pgg-home-faq-heading">سؤالات متداول</h2><p>پاسخ پرسش‌های پرتکرار خرید و تحویل سفارش</p></div></div>
            <div class="pgg-home__faq-layout<?php echo empty($o['faq_image']) ? ' pgg-home__faq-layout--no-image' : ''; ?>">
              <div class="pgg-home__faq-items">
                <?php foreach($faqs as $i=>$f):
                  if (empty($f['q'])) continue; ?>
                  <details class="pgg-home__faq-item" name="<?php echo esc_attr($faq_group); ?>" <?php echo $i === 2 ? 'open' : ''; ?>>
                    <summary><?php echo esc_html($f['q']); ?><span class="pgg-home__faq-chevron" aria-hidden="true"></span></summary>
                    <div class="pgg-home__faq-answer"><p><?php echo nl2br(esc_html($f['a'] ?? '')); ?></p></div>
                  </details>
                <?php endforeach; ?>
              </div>
              <?php if(!empty($o['faq_image'])): ?>
                <div class="pgg-home__faq-visual"><img src="<?php echo esc_url($o['faq_image']); ?>" width="400" height="300" alt="<?php echo esc_attr($o['faq_image_alt'] ?? 'سؤالات متداول پت گوگولی'); ?>" loading="lazy" decoding="async"></div>
              <?php endif; ?>
            </div>
        </section>
        <?php
    }
    /** One visual link, keeping the canonical store directions URL intact. */
    private function location_banner($o) {
        if (empty($o['location_link'])) return;
        ?>
        <section class="pgg-home__location-banner pgg-home__wrap" aria-label="مسیریابی فروشگاه پت گوگولی">
          <a class="pgg-home__location-card" href="<?php echo esc_url($o['location_link']); ?>" aria-label="<?php echo esc_attr($o['location_cta_text'] ?? 'مسیریابی فروشگاه'); ?> — <?php echo esc_attr($o['location_title'] ?? 'پت گوگولی'); ?>">
            <span class="pgg-home__location-copy"><strong><?php echo esc_html($o['location_cta_text'] ?? 'برای مسیریابی کلیک کنید'); ?><span class="pgg-home__location-arrow" aria-hidden="true">←</span></strong><span>📍 <?php echo esc_html($o['location_title'] ?? 'فروشگاه پت گوگولی'); ?></span></span>
            <?php if(!empty($o['location_image'])): ?><img class="pgg-home__location-photo" src="<?php echo esc_url($o['location_image']); ?>" width="480" height="320" loading="lazy" decoding="async" alt="<?php echo esc_attr($o['location_image_alt'] ?? 'مسیریابی به فروشگاه پت گوگولی'); ?>"><?php endif; ?>
          </a>
        </section>
        <?php
    }
    public function faq_shortcode($atts = array()) {
        $o = $this->options();
        if (empty($o['faq_enabled'])) return '';
        wp_enqueue_style('pgg-home-front');
        ob_start(); echo '<div class="pgg-home" dir="rtl">';
        $this->faq($o);
        echo '</div>';
        return ob_get_clean();
    }
    public function location_shortcode($atts = array()) {
        $o = $this->options();
        wp_enqueue_style('pgg-home-front');
        ob_start(); echo '<div class="pgg-home" dir="rtl">';
        $this->location_banner($o);
        echo '</div>';
        return ob_get_clean();
    }
    public function count_product_view() {
        if (is_admin() || !is_singular('product') || is_preview() || !function_exists('wc_get_product')) return;
        $o=$this->options(); if (empty($o['views_live_writes'])) return;
        $id=get_queried_object_id(); if (!$id) return;
        $ua=isset($_SERVER['HTTP_USER_AGENT']) && is_string($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        if ($ua==='' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|HeadlessChrome/i',$ua)) return;
        $cookie_name='pgg_h_views';
        $day=(int)floor(time()/DAY_IN_SECONDS);
        $seen=array();
        if (!empty($_COOKIE[$cookie_name]) && is_string($_COOKIE[$cookie_name])) {
            foreach(explode(',',sanitize_text_field(wp_unslash($_COOKIE[$cookie_name]))) as $token) {
                $parts=explode(':',$token,2);
                if (count($parts)===2 && ctype_digit($parts[0]) && ctype_digit($parts[1]) && (int)$parts[1] >= $day-1) $seen[(int)$parts[0]]=(int)$parts[1];
            }
        }
        if (isset($seen[$id]) && $seen[$id]>=$day) return;
        // Counts distinct browser/product per day; page caches may bypass this hook.
        $views=(int)get_post_meta($id,self::VIEW_META,true);
        update_post_meta($id,self::VIEW_META,$views+1);
        $seen[$id]=$day;
        $seen=array_slice($seen,-12,null,true);
        $pieces=array();foreach($seen as $pid=>$stamp) $pieces[]=$pid.':'.$stamp;
        if (!headers_sent()) setcookie($cookie_name,implode(',',$pieces),array('expires'=>time()+2*DAY_IN_SECONDS,'path'=>COOKIEPATH ?: '/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax'));
    }
}
require_once __DIR__ . '/includes/class-pgg-home-categories.php';
require_once __DIR__ . '/includes/class-pgg-home-dynamic.php';
require_once __DIR__ . '/includes/class-pgg-home-discovery.php';
require_once __DIR__ . '/includes/class-pgg-home-integration.php';
require_once __DIR__ . '/includes/class-pgg-home-shell.php';
require_once __DIR__ . '/includes/class-pgg-home-page-loader.php';
require_once __DIR__ . '/includes/class-pgg-home-quantity.php';
require_once __DIR__ . '/includes/class-pgg-home-shop.php';
require_once __DIR__ . '/includes/class-pgg-home-landings.php';
require_once __DIR__ . '/includes/class-pgg-home-festivals.php';
require_once __DIR__ . '/includes/class-pgg-home-product.php';
require_once __DIR__ . '/includes/class-pgg-home-payments.php';
require_once __DIR__ . '/includes/class-pgg-home-badge.php';
require_once __DIR__ . '/includes/class-pgg-home-menu-organizer.php';
require_once __DIR__ . '/includes/class-pgg-home-header-shortcodes.php';
require_once __DIR__ . '/includes/class-pgg-home-modern-cart.php';
require_once __DIR__ . '/includes/class-pgg-home-blog.php';
require_once __DIR__ . '/includes/class-pgg-home-shortcodes-guide.php';
require_once __DIR__ . '/includes/class-pgg-home-elementor-woodmart.php';
PGG_Home_Builder::instance();
PGG_Home_Discovery::boot();
register_activation_hook(__FILE__, array('PGG_Home_Discovery', 'ensure_page'));
