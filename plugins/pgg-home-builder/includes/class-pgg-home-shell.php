<?php
if(!defined('ABSPATH'))exit;
/** Opt-in theme shell. Uses the SAME Home Builder settings and plugin folder. */
final class PGG_Home_Shell {
 private static $instance; private $home;
 public static function instance($home=null){if(!self::$instance&&$home)self::$instance=new self($home);return self::$instance;}
 private function __construct($home){$this->home=$home;add_action('init',array($this,'menus'));add_filter('body_class',array($this,'classes'));add_action('wp_enqueue_scripts',array($this,'assets'),20);add_action('wp_body_open',array($this,'render'),5);}
 public function menus(){register_nav_menus(array('pgg_home_top_menu'=>'منوی بالای گوگولی'));}
 public function active(){if(is_admin()||is_feed()||is_embed()||is_404())return false;if(function_exists('is_checkout')&&is_checkout())return false;
  $o=$this->home->get_options();if(empty($o['shell_enabled']))return false;
  if(($o['shell_scope']??'home')==='sitewide')return true;if(is_front_page())return true;if(!is_singular())return false;
  $post=get_post();if(!$post)return false;if(has_shortcode($post->post_content,'pgg_home'))return true;
  $d=get_post_meta($post->ID,'_elementor_data',true);return is_string($d)&&strpos($d,'pgg_home')!==false;
 }
 public function classes($c){if(!$this->active())return $c;$o=$this->home->get_options();$c[]='pgg-shell-on';if(!empty($o['shell_hide_theme']))$c[]='pgg-shell--replace';if(!empty($o['shell_mobile_bottom']))$c[]='pgg-shell--mobile-nav';return $c;}
 public function assets(){if(!$this->active())return;wp_enqueue_style('pgg-home-shell',plugins_url('assets/shell.css',dirname(__DIR__).'/pgg-home-builder.php'),array(),PGG_Home_Builder::VERSION);wp_enqueue_script('pgg-home-shell',plugins_url('assets/shell.js',dirname(__DIR__).'/pgg-home-builder.php'),array(),PGG_Home_Builder::VERSION,true);}
 private function icon($type){$paths=array('home'=>'<path d="m3 11 9-8 9 8v9h-6v-7H9v7H3z"/>','search'=>'<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>','grid'=>'<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>','tag'=>'<path d="M4 12V4h8l9 9-8 8z"/><circle cx="8" cy="8" r="1"/>','cart'=>'<path d="M2 3h2l3 12h12l3-9H5"/><circle cx="9" cy="20" r="1"/><circle cx="19" cy="20" r="1"/>','user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>','moon'=>'<path d="M20.5 14.5a8.5 8.5 0 0 1-11-11A8.5 8.5 0 1 0 20.5 14.5z"/>','sun'=>'<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/>');return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$paths[$type].'</svg>';}
 private function logo($o){echo '<a class="pgg-shell__logo" href="'.esc_url(home_url('/')).'" aria-label="پت گوگولی">';if($o['shell_logo'])echo '<img src="'.esc_url($o['shell_logo']).'" width="146" height="52" alt="پت گوگولی">';else echo '<span class="pgg-shell__logo-icon">🐾</span><span>پت <b>گوگولی</b></span>';echo '</a>';}
 private function search($id,$o){
  // Send all header searches to our real shop catalog, not the theme search archive.
  $query = isset($_GET['pgg_shop_q']) && is_scalar($_GET['pgg_shop_q']) ? sanitize_text_field(wp_unslash($_GET['pgg_shop_q'])) : '';
  $shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
  echo '<form class="pgg-shell__search" method="get" role="search" action="'.esc_url($shop_url).'" data-pgg-native-search="1">';
  echo '<label class="pgg-shell__sr" for="'.esc_attr($id).'">جست‌وجوی محصولات</label>'.$this->icon('search');
  echo '<input id="'.esc_attr($id).'" type="search" name="pgg_shop_q" value="'.esc_attr($query).'" autocomplete="off" aria-autocomplete="none" placeholder="'.esc_attr($o['shell_search_placeholder']).'">';
  echo '<button type="submit">جست‌وجو</button></form>';
 }

 private function render_links($home){
  if(has_nav_menu('pgg_home_top_menu')){
   wp_nav_menu(array('theme_location'=>'pgg_home_top_menu','container'=>false,'menu_class'=>'pgg-shell__menu','depth'=>2,'fallback_cb'=>false));
  } else {
   echo '<div class="pgg-shell__menu"><a href="'.esc_url($home).'">خانه</a>';
   foreach(array('cat'=>'برای گربه‌ها','dogs'=>'برای سگ‌ها') as $slug=>$label){
    $term=get_term_by('slug',$slug,'product_cat');
    if($term&&!is_wp_error($term))echo '<a href="'.esc_url(get_term_link($term)).'" data-pgg-action="category" data-term-id="'.(int)$term->term_id.'">'.esc_html($label).'</a>';
   }
   echo '<a href="'.esc_url(home_url('/shop/')).'">فروشگاه</a><a href="'.esc_url($home.'#pgg-section-amazing').'">شگفت‌انگیز</a><a href="'.esc_url($home.'#pgg-section-economic').'">اقتصادی</a></div>';
  }
 }
 private function catalog_menu($home){
  echo '<details class="pgg-shell__catalog"><summary aria-label="باز کردن منوی دسته‌بندی‌ها">'.$this->icon('grid').'<span class="pgg-shell__catalog-text">دسته‌بندی‌ها</span></summary><nav class="pgg-shell__catalog-panel" aria-label="دسترسی سریع به دسته‌بندی‌های گوگولی">';
  echo '<a href="'.esc_url(home_url('/shop/')).'">همه محصولات</a>';
  foreach(array('cat'=>'محصولات گربه','dogs'=>'محصولات سگ') as $slug=>$label){
   $term=get_term_by('slug',$slug,'product_cat');
   if($term&&!is_wp_error($term))echo '<a href="'.esc_url(get_term_link($term)).'" data-pgg-action="category" data-term-id="'.(int)$term->term_id.'">'.esc_html($label).'</a>';
  }
  echo '<a href="'.esc_url(home_url('/product-tag/bulk/')).'">غذای فله‌ای</a><a href="'.esc_url($home.'#pgg-section-accessories').'">اکسسوری و اسباب‌بازی</a></nav></details>';
 }
 public function render(){if(!$this->active())return;$o=$this->home->get_options();$home=home_url('/');$cart=function_exists('wc_get_cart_url')?wc_get_cart_url():home_url('/cart/');$account=function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):home_url('/my-account/');
  $modern = ($o['shell_desktop_layout'] ?? 'modern') !== 'legacy';
  echo '<header class="pgg-shell'.($modern ? ' pgg-shell--desktop-modern' : '').'" id="pgg-shell" dir="rtl">';
  if($o['shell_promo'])echo '<div class="pgg-shell__promo"><a href="'.esc_url($o['shell_promo_url']?:'/shop/').'">'.esc_html($o['shell_promo']).' ←</a></div>';
  if($modern){
   echo '<div class="pgg-shell__desktop pgg-shell__desktop--modern"><div class="pgg-shell__modern-row"><div class="pgg-shell__brand-side">';
   $this->catalog_menu($home);$this->logo($o);echo '</div>';
   echo '<nav class="pgg-shell__modern-nav" aria-label="فهرست اصلی فروشگاه">';$this->render_links($home);echo '</nav>';
   echo '<div class="pgg-shell__modern-tools">';$this->search('pgg-shell-search-d',$o);
   echo '<button type="button" class="pgg-shell__theme-toggle" aria-label="تغییر رنگ هدر" title="حالت روز یا شب هدر" aria-pressed="false">'.$this->icon('moon').$this->icon('sun').'</button>';
   echo '<div class="pgg-shell__actions">';
   echo '<a class="pgg-shell__auth" href="'.esc_url($account).'">'.$this->icon('user').'<span>'.(is_user_logged_in()?'حساب من':'ورود / عضویت').'</span></a>';
   echo '<a class="pgg-shell__cart-action" href="'.esc_url($cart).'" aria-label="مشاهده سبد خرید">'.$this->icon('cart').'<span class="pgg-shell__cart-label">سبد خرید</span><span class="pgg-shell__cart-count" data-pgg-cart-count>۰</span></a>';
   echo '</div></div></div></div>';
  } else {
   echo '<div class="pgg-shell__desktop"><div class="pgg-shell__bar">';$this->logo($o);$this->search('pgg-shell-search-d',$o);
   echo '<div class="pgg-shell__actions"><a href="'.esc_url($account).'">'.$this->icon('user').' حساب من</a><a href="'.esc_url($cart).'">'.$this->icon('cart').' سبد خرید <span class="pgg-shell__cart-count" data-pgg-cart-count>۰</span></a></div></div><nav class="pgg-shell__top-nav" aria-label="فهرست فروشگاه">';
   $this->render_links($home);
   if($o['shell_contact'])echo '<a class="pgg-shell__phone" href="tel:'.esc_attr(preg_replace('/[^+0-9]/','',$o['shell_contact'])).'">پشتیبانی: '.esc_html($o['shell_contact']).'</a>';
  }
  if(!$modern)echo '</nav></div>';
  echo '<div class="pgg-shell__mobile"><div class="pgg-shell__mobile-head">';$this->logo($o);echo '<a class="pgg-shell__mobile-cart" href="'.esc_url($cart).'">'.$this->icon('cart').'<span class="pgg-shell__cart-count" data-pgg-cart-count>۰</span></a></div>';$this->search('pgg-shell-search-m',$o);echo '</div></header>';
  if(!empty($o['shell_mobile_bottom'])){echo '<nav class="pgg-shell__bottom" dir="rtl" aria-label="ناوبری پایین موبایل">';$items=array(array('home','خانه',$home,is_front_page()),array('grid',$o['shell_nav_category_label'],$o['shell_nav_category_url'],false),array('tag',$o['shell_nav_offers_label'],$o['shell_nav_offers_url'],false),array('cart','سبد خرید',$cart,false),array('user','حساب من',$account,false));foreach($items as $it)echo '<a class="pgg-shell__bottom-link'.($it[3]?' is-active':'').'" href="'.esc_url($it[2]).'" '.($it[3]?'aria-current="page"':'').'>'.$this->icon($it[0]).'<span>'.esc_html($it[1]).'</span>'.($it[0]==='cart' ? '<b class="pgg-shell__bottom-count" data-pgg-cart-count>۰</b>' : '').'</a>';echo '</nav>';}
 }
}
