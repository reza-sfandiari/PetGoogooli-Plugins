<?php
/**
 * Non-destructive navigation organizer for existing UTM Analytics pages.
 * Does not re-register/move the old callbacks: the old routes remain callable.
 */
if (!defined('ABSPATH')) exit;
final class PGG_Home_Menu_Organizer {
    const HUB = 'pgg-accounting-hub';
    private static $instance = null;
    private $links = array();
    private $pos_link = '';
    public static function instance() {
        if (!self::$instance) self::$instance = new self();
        return self::$instance;
    }
    private function __construct() {
        add_action('admin_menu',array($this,'organize'),9999);
        add_action('admin_footer',array($this,'hide_legacy_duplicates'));
    }
    public static function accounting_slugs() {
        return array('pgg-customer-sales','pgg-customer-rfm','pgg-product-sales','pgg-product-profitability','pgg-campaign-profitability','pgg-sales-reconciliation','pgga');
    }
    public static function extract_finance_rows($source) {
        $rows = array();
        foreach ((array)$source as $row) {
            if (!is_array($row) || !isset($row[2]) || !in_array($row[2],self::accounting_slugs(),true)) continue;
            $rows[$row[2]] = $row;
        }
        return $rows;
    }
    public static function find_pos_menu($menus, $submenus) {
        foreach (array_merge((array)$menus, ...array_values(array_map(function($v){return (array)$v;},(array)$submenus))) as $row) {
            if (!is_array($row) || !isset($row[0],$row[2])) continue;
            $text = wp_strip_all_tags((string)$row[0]);
            if (preg_match('/PetGoogooli\s*POS|فروش\s*حضوری|صندوق\s*فروش|صندوق\s*گوگولی/ui',$text)) return (string)$row[2];
        }
        return '';
    }
    public function organize() {
        global $menu, $submenu;
        if (!apply_filters('pgg_home_split_utm_menu',true)) return;
        if (empty($submenu['utm-analytics']) || !is_array($submenu['utm-analytics'])) return;
        $this->links = self::extract_finance_rows($submenu['utm-analytics']);
        if (!$this->links) return;
        $this->pos_link = self::find_pos_menu($menu,$submenu);
        foreach ($menu as &$entry) {
            if (isset($entry[2]) && $entry[2] === 'utm-analytics') {
                $entry[0] = 'داشبورد گوگولی';
                break;
            }
        }
        unset($entry);
        if (!current_user_can('manage_woocommerce')) return;
        add_menu_page('حسابداری پت گوگولی', 'حسابداری', 'manage_woocommerce',self::HUB,array($this,'hub_page'),'dashicons-chart-pie',58.4);
        add_submenu_page(self::HUB,'نمای کلی حسابداری','نمای کلی حسابداری','manage_woocommerce',self::HUB,array($this,'hub_page'));
        // These are plain links to original UTM-registered pages, not new pages/hooks.
        // The originals stay in $submenu['utm-analytics'] to preserve WP routing.
        foreach (self::accounting_slugs() as $slug) {
            if (!isset($this->links[$slug])) continue;
            $row = $this->links[$slug];
            if (!current_user_can($row[1])) continue;
            $submenu[self::HUB][] = array(wp_strip_all_tags((string)$row[0]), (string)$row[1], 'admin.php?page='.rawurlencode($slug));
        }
        if ($this->pos_link && $this->pos_link !== self::HUB) {
            $href = $this->pos_url($this->pos_link);
            if ($href) $submenu[self::HUB][] = array('صندوق فروش حضوری','manage_woocommerce',$href);
        }
    }
    private function pos_url($slug) {
        if (strpos($slug, '.php') !== false) {
            // only internal admin URLs: never use external links in the accounting menu.
            if (preg_match('~^(?:admin|edit|tools|options-general|post-new)\.php(?:\?.*)?$~',$slug)) return $slug;
            return '';
        }
        if (!preg_match('/^[a-zA-Z0-9_\-]+$/D',$slug)) return '';
        return 'admin.php?page='.rawurlencode($slug);
    }
    public function hide_legacy_duplicates() {
        if (empty($this->links) || !current_user_can('manage_woocommerce')) return;
        // JS hides only duplicate LIST ITEMS in UTM's visual submenu. Their original
        // registration/permission callbacks are untouched and direct URLs still work.
        $slugs = array_keys($this->links);
        ?>
        <script id="pgg-home-accounting-menu-ui">
        (function(){
          var slugs=<?php echo wp_json_encode(array_values($slugs)); ?>;
          function apply(){
            var container=document.getElementById('toplevel_page_utm-analytics');
            if(!container)return;
            container.querySelectorAll('.wp-submenu li a[href]').forEach(function(link){
              try{var url=new URL(link.href,window.location.origin);if(slugs.indexOf(url.searchParams.get('page'))!==-1){link.closest('li').style.display='none';}}catch(e){}
            });
            // The old admin callbacks remain registered under UTM for safety.
            // Only their visual active-menu state is transferred to Accounting.
            var current=new URLSearchParams(window.location.search).get('page');
            if(slugs.indexOf(current)!==-1){
              var finance=document.getElementById('toplevel_page_pgg-accounting-hub');
              if(finance){
                container.classList.remove('wp-has-current-submenu','wp-menu-open','current');
                finance.classList.add('wp-has-current-submenu','wp-menu-open','current');
                finance.querySelectorAll('.wp-submenu li a[href]').forEach(function(a){
                  try{if(new URL(a.href,window.location.origin).searchParams.get('page')===current){a.closest('li').classList.add('current');a.setAttribute('aria-current','page');}}catch(e){}
                });
              }
            }
          }
          if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',apply,{once:true});else apply();
        })();
        </script>
        <?php
    }
    public function hub_page() {
        if (!current_user_can('manage_woocommerce')) wp_die(esc_html__('دسترسی مجاز نیست.'));
        echo '<div class="wrap" dir="rtl"><h1>حسابداری پت گوگولی</h1>';
        echo '<p>دسترسی سریع به گزارش‌های مالی ثبت‌شده در UTM Analytics. هیچ گزارش یا سفارش جدیدی در این صفحه ایجاد نمی‌شود.</p>';
        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;max-width:1100px">';
        foreach (self::accounting_slugs() as $slug) {
            if (!isset($this->links[$slug]) || !current_user_can($this->links[$slug][1])) continue;
            $row = $this->links[$slug];
            echo '<a style="padding:16px;background:#fff;border:1px solid #dcdcde;border-radius:10px;text-decoration:none;font-size:15px" href="'.esc_url(admin_url('admin.php?page='.$slug)).'">'.esc_html(wp_strip_all_tags((string)$row[0])).' <span aria-hidden="true">←</span></a>';
        }
        if ($this->pos_link && ($href=$this->pos_url($this->pos_link))) echo '<a style="padding:16px;background:#fff;border:1px solid #dcdcde;border-radius:10px;text-decoration:none;font-size:15px" href="'.esc_url(admin_url($href)).'">صندوق فروش حضوری ←</a>';
        echo '</div><h2 style="margin-top:25px">وضعیت اتصال سرویس‌های پرداخت (فقط خواندنی)</h2>';
        $detected = class_exists('PGG_Home_Payments') ? PGG_Home_Payments::detect() : array();
        echo '<p>فهرست زیر فقط وضعیت ثبت و فعال‌بودن درگاه در ووکامرس است و تضمین پرداخت نیست. صفحه محصول روش‌های قابل‌استفاده را به‌صورت زنده برای سبد همان مشتری از API ووکامرس استعلام می‌کند. BWDK اگر مسیر مستقلی داشته باشد تا زمان تطبیق سورس، دکمه خرید ساخته نمی‌شود.</p>';
        echo '<ul style="list-style:disc;padding-right:22px">';
        foreach (array('digipay'=>'دیجی‌پی','tara'=>'تارا','bajet'=>'باجت') as $key=>$name) {
            $active = isset($detected[$key]);
            echo '<li>'.esc_html($name).' — '.($active ? 'فعال در ووکامرس ('.esc_html($detected[$key]['id']).')' : 'درگاه فعال شناسایی نشد').'</li>';
        }
        echo '<li>خرید با حساب دیجی‌کالا (BWDK) — '.(class_exists('PGG_Home_Payments') && PGG_Home_Payments::bwdk_active() ? 'افزونه نصب و فعال است؛ دسترس‌پذیری خرید فقط با اتصال واقعی به مسیر پرداخت احراز می‌شود' : 'افزونه فعال شناسایی نشد').'</li>';
        echo '</ul>';
        // Read-only troubleshooting inventory (IDs + display labels, never credentials).
        if (function_exists('WC') && WC() && is_callable(array(WC(),'payment_gateways'))) {
            $mgr=WC()->payment_gateways();
            $all=$mgr && is_callable(array($mgr,'payment_gateways')) ? $mgr->payment_gateways() : array();
            if (is_array($all) && $all) {
                echo '<h3>فهرست درگاه‌های ثبت‌شده ووکامرس (برای تشخیص اتصال)</h3>';
                echo '<table class="widefat striped" style="max-width:920px"><thead><tr><th>شناسه درگاه</th><th>نام نمایشی</th><th>وضعیت</th><th>سرویس شناسایی‌شده</th></tr></thead><tbody>';
                foreach ($all as $key=>$gw) {
                    if (!is_object($gw)) continue;
                    $gid=isset($gw->id)?(string)$gw->id:(string)$key;
                    $title=is_callable(array($gw,'get_title'))?(string)$gw->get_title():(isset($gw->title)?(string)$gw->title:'');
                    $enabled=isset($gw->enabled) && $gw->enabled==='yes';
                    $mapped=class_exists('PGG_Home_Payments') ? PGG_Home_Payments::identify($gid,$title,get_class($gw)) : '';
                    echo '<tr><td><code>'.esc_html($gid).'</code></td><td>'.esc_html(wp_strip_all_tags($title)).'</td><td>'.($enabled?'فعال':'غیرفعال').'</td><td>'.esc_html($mapped ?: 'ناشناس / سرویس دیگر').'</td></tr>';
                }
                echo '</tbody></table><p>این فهرست هیچ کلید API، توکن، اطلاعات سبد یا اطلاعات مشتری ندارد. «فعال» بودن، تأیید در مرحله تسویه‌حساب نیست.</p>';
            }
        }
        echo '<p style="margin-top:20px;color:#646970">سفارش‌های حضوری و آنلاین فقط با تعریف منبع و شناسه معتبر باید تطبیق شوند؛ این صفحه هیچ مبلغی را جمع یا دوباره ثبت نمی‌کند.</p></div>';
    }
}
