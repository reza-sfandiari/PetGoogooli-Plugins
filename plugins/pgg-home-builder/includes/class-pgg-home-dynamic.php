<?php
if (!defined('ABSPATH')) exit;
/** Dynamic landing merged into Home Builder, with native cards (no iframe). */
final class PGG_Home_Dynamic {
    private $home;
    public function __construct($home) {
        $this->home = $home;
        add_action('init', array($this,'register_shortcode'), 99);
        add_action('wp_enqueue_scripts', array($this,'register_assets'));
        add_action('wp_enqueue_scripts', array($this,'preload_assets'), 35);
        add_action('rest_api_init', array($this,'register_api'));
    }
    public function register_shortcode() { add_shortcode('pet_googooli_landing', array($this,'render')); }
    public function register_assets() {
        $base = plugins_url('../assets/', __FILE__);
        wp_register_style('pgg-home-dynamic', $base.'dynamic.css', array('pgg-home-cards-v2'), PGG_Home_Builder::VERSION);
        wp_register_script('pgg-home-dynamic', $base.'dynamic.js', array(), PGG_Home_Builder::VERSION, true);
    }
    public function preload_assets() {
        $page = is_singular() ? get_post() : null;
        if (!($page instanceof WP_Post)) return;
        $content = $page->post_content;
        $elementor = get_post_meta($page->ID, '_elementor_data', true);
        if (has_shortcode($content,'pet_googooli_landing') || (is_string($elementor) && strpos($elementor,'pet_googooli_landing')!==false)) {
            $this->home->enqueue_card_assets();
            wp_enqueue_style('pgg-home-dynamic');
            wp_enqueue_script('pgg-home-dynamic');
        }
    }
    private function roots() {
        return array('cat'=>array('cat','cats'),'dog'=>array('dogs','dog'),'bird'=>array('birds','bird'),'rodents'=>array('rodents','rodent'));
    }
    private function category_root($group) {
        $ids = array('cat'=>17,'dog'=>15,'bird'=>18,'rodents'=>2111);
        foreach ($this->roots()[$group] ?? array() as $slug) {
            $t=get_term_by('slug',$slug,'product_cat'); if($t && !is_wp_error($t)) return (int)$t->term_id;
        }
        $t = get_term($ids[$group] ?? 0,'product_cat');
        return $t && !is_wp_error($t) ? (int)$t->term_id : 0;
    }
    public function render() {
        if (!function_exists('wc_get_product')) return '<p>برای نمایش محصولات، ووکامرس باید فعال باشد.</p>';
        $this->home->enqueue_card_assets();
        wp_enqueue_style('pgg-home-dynamic');
        wp_enqueue_script('pgg-home-dynamic');
        wp_add_inline_script('pgg-home-dynamic', 'window.PGGDynamic='.wp_json_encode(array('endpoint'=>esc_url_raw(rest_url('pgg-home/v1/dynamic')),'nonce'=>wp_create_nonce('wp_rest'))).';','before');
        ob_start(); ?>
        <div class="pgg-home pgg-dynamic" dir="rtl" data-pgg-dynamic>
          <section class="pgg-dynamic__hero" aria-label="انتخاب حیوان خانگی">
            <span class="pgg-dynamic__eyebrow">دنیای دوست کوچولوی شما 🐾</span>
            <h2>دوست کوچولوت کیه؟</h2><p>یک دسته رو انتخاب کن تا بهترین محصولات رو ببینی.</p>
            <div class="pgg-dynamic__pets">
              <button type="button" data-pgg-group="cat">🐱 <strong>گربه</strong></button>
              <button type="button" data-pgg-group="dog">🐶 <strong>سگ</strong></button>
              <button type="button" data-pgg-group="bird">🐦 <strong>پرنده</strong></button>
              <button type="button" data-pgg-group="rodents">🐹 <strong>جوندگان</strong></button>
              <button type="button" data-pgg-group="toys">🧸 <strong>اسباب‌بازی</strong></button>
              <button type="button" data-pgg-group="campaign">🎁 <strong>کمپین گوگولی</strong></button>
            </div>
          </section>
          <section class="pgg-dynamic__catalog" aria-label="محصولات" data-pgg-dynamic-catalog hidden>
            <div class="pgg-dynamic__heading"><h2 data-pgg-dynamic-title>محصولات</h2><button type="button" data-pgg-dynamic-back>تغییر انتخاب</button></div>
            <div class="pgg-dynamic__categories" data-pgg-dynamic-categories></div>
            <form class="pgg-dynamic__filters" data-pgg-dynamic-filters>
              <label class="pgg-dynamic__checkbox"><input type="checkbox" name="discount" value="1"> فقط تخفیف‌دارها</label>
              <label>مرتب‌سازی <select name="sort"><option value="newest">جدیدترین</option><option value="discount">بیشترین تخفیف</option><option value="expiry">نزدیک‌ترین انقضا</option></select></label>
              <label>ماندگاری <select name="expiry_filter"><option value="all">همه تاریخ‌ها</option><option value="near">تا سه ماه آینده</option><option value="long">حداقل شش ماه</option></select></label>
              <label>ماه انقضا <select name="expiry_month"><option value="">همه ماه‌ها</option><?php if(taxonomy_exists('pa_expired')): $months=get_terms(array('taxonomy'=>'pa_expired','hide_empty'=>true)); if(!is_wp_error($months)): foreach($months as $month): if(preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month->slug)): ?><option value="<?php echo esc_attr($month->slug); ?>"><?php echo esc_html($month->slug); ?></option><?php endif; endforeach; endif; endif; ?></select></label>
            </form>
            <div data-pgg-dynamic-status class="pgg-dynamic__status" role="status" aria-live="polite"></div>
            <div class="pgg-home__product-grid" data-pgg-dynamic-results></div>
            <button type="button" class="pgg-dynamic__more" data-pgg-dynamic-more hidden>نمایش محصولات بیشتر</button>
          </section>
        </div><?php return ob_get_clean();
    }
    public function register_api(){
        register_rest_route('pgg-home/v1','/dynamic',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>array($this,'api'),'args'=>array('group'=>array('required'=>true,'sanitize_callback'=>'sanitize_key'))));
    }
    public function api($request) {
        if(!function_exists('wc_get_product')) return new WP_Error('pgg_wc_missing','WooCommerce unavailable',array('status'=>503));
        $group=sanitize_key($request['group']);
        if(!in_array($group,array('cat','dog','bird','rodents','toys','campaign'),true)) return new WP_Error('pgg_bad_group','Invalid group',array('status'=>400));
        $selected=absint($request['category_id']); $sort=sanitize_key($request['sort'] ?: 'newest');
        $filter=sanitize_key($request['expiry_filter'] ?: 'all'); $month=sanitize_text_field($request['expiry_month'] ?: '');
        $discount=filter_var($request['discount'], FILTER_VALIDATE_BOOLEAN); $page=max(1,min(25,absint($request['page']) ?: 1));
        if(!in_array($sort,array('newest','discount','expiry'),true))$sort='newest';
        if(!in_array($filter,array('all','near','long'),true))$filter='all';
        if($month && !preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/',$month))return new WP_Error('pgg_bad_month','Invalid month',array('status'=>400));
        $tax=array('relation'=>'AND'); $root=0;
        if($group==='campaign') {
            $term=get_term_by('name','کمپین گوگولی','product_tag');
            if(!$term)$term=get_term_by('slug','کمپین-گوگولی','product_tag');
            if(!$term) return rest_ensure_response(array('html'=>'','more'=>false,'categories'=>array()));
            $tax[]=array('taxonomy'=>'product_tag','field'=>'term_id','terms'=>array((int)$term->term_id));
        } elseif($group==='toys') {
            $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false,'slug'=>array('cat-toys','dog-toys')));
            $ids=!is_wp_error($terms)?array_map('intval',wp_list_pluck($terms,'term_id')):array();
            if(!$ids)return rest_ensure_response(array('html'=>'','more'=>false,'categories'=>array()));
            $tax[]=array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$ids,'include_children'=>true);
        } else {
            $root=$this->category_root($group);
            if(!$root)return rest_ensure_response(array('html'=>'','more'=>false,'categories'=>array()));
            $tax[]=array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array($root),'include_children'=>true);
        }
        $categories=array();
        if($page===1){
            $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>true,'parent'=>$root,'number'=>30));
            if($root && !is_wp_error($terms))foreach($terms as $term)$categories[]=array('id'=>(int)$term->term_id,'name'=>$term->name);
        }
        if($selected){
            $term=get_term($selected,'product_cat');
            if(!$term||is_wp_error($term))return new WP_Error('pgg_bad_category','Invalid category',array('status'=>400));
            if($group==='campaign')return new WP_Error('pgg_bad_category','Category unavailable for campaign',array('status'=>400));
            if($root && $selected!==$root && !term_is_ancestor_of($root,$selected,'product_cat'))return new WP_Error('pgg_bad_category','Outside selected group',array('status'=>400));
            if($group==='toys'){
                $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false,'slug'=>array('cat-toys','dog-toys')));
                $valid=false; if(!is_wp_error($terms))foreach($terms as $t){if($selected===(int)$t->term_id||term_is_ancestor_of($t->term_id,$selected,'product_cat'))$valid=true;}
                if(!$valid)return new WP_Error('pgg_bad_category','Outside selected group',array('status'=>400));
            }
            $tax[]=array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>array($selected),'include_children'=>true);
        }
        if($month && taxonomy_exists('pa_expired'))$tax[]=array('taxonomy'=>'pa_expired','field'=>'slug','terms'=>array($month));
        $lease = PGG_Home_Work_Lock::acquire_catalog_slot();
        if (!$lease) {
            $response = new WP_REST_Response(array('message'=>'فروشگاه شلوغ است؛ چند لحظه دیگر تلاش کنید.'), 503);
            $response->header('Retry-After', '2');
            return $response;
        }
        try {
            return $this->render_results($tax, $discount, $sort, $filter, $page, $categories);
        } finally {
            PGG_Home_Work_Lock::release_catalog_slot($lease);
        }
    }
    private function render_results($tax, $discount, $sort, $filter, $page, $categories) {
        // Use bounded lookup, then apply exact WooCommerce stock/discount/expiry checks.
        $ids=get_posts(array('post_type'=>'product','post_status'=>'publish','posts_per_page'=>180,'fields'=>'ids','orderby'=>'date','order'=>'DESC','tax_query'=>$tax,'no_found_rows'=>true,'suppress_filters'=>false));
        if ($ids && function_exists('_prime_post_caches')) _prime_post_caches($ids, true, true);
        $items=array();$current=wp_date('Y-m');
        $has_expiry = taxonomy_exists('pa_expired');
        foreach($ids as $id){
            $p=wc_get_product($id); if(!$p||!$p->is_visible()||!$p->is_in_stock()||$p->get_stock_status()!=='instock')continue;
            if($discount&&!$p->is_on_sale())continue;
            $expiry='';if($has_expiry){
                $terms=get_the_terms($id,'pa_expired');
                if($terms && !is_wp_error($terms))foreach($terms as $term){
                    $slug = $term->slug;
                    if(preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/',$slug) && (!$expiry||strcmp($slug,$expiry)<0))$expiry=$slug;
                }
            }
            $left=$expiry ? (((int)substr($expiry,0,4)-(int)substr($current,0,4))*12+(int)substr($expiry,5,2)-(int)substr($current,5,2)) : null;
            if($filter==='near' && ($left===null||$left<0||$left>3))continue;
            if($filter==='long' && ($left===null||$left<6))continue;
            if($sort==='expiry' && ($left===null||$left<0))continue;
            $regular=(float)$p->get_regular_price();$price=(float)$p->get_price();
            $pct=$p->is_on_sale()&&$regular>0&&$price>0?round(100*($regular-$price)/$regular):0;
            $items[]=array('p'=>$p,'expiry'=>$expiry,'discount'=>$pct);
        }
        if($sort==='discount')usort($items,function($a,$b){return $b['discount']<=>$a['discount'];});
        if($sort==='expiry')usort($items,function($a,$b){return strcmp($a['expiry'],$b['expiry']);});
        $slice=array_slice($items,($page-1)*12,12);ob_start();
        foreach($slice as $row)$this->home->product_card($row['p']);
        $html=ob_get_clean();return rest_ensure_response(array('html'=>$html,'more'=>count($items)>$page*12,'categories'=>$categories));
    }
}
