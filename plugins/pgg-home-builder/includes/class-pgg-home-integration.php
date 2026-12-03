<?php
/**
 * The UTM bridge and Home integrations are part of the EXISTING Home Builder plugin.
 * Only supported v2.48 event names are sent to the Tracker endpoint by default.
 * No custom reports/marketing rows are created by this class.
 */
if (!defined('ABSPATH')) exit;
final class PGG_Home_Integration {
    private static $instance;
    private $home;
    public static function instance($home = null) {
        if (!self::$instance) self::$instance = new self();
        if ($home) self::$instance->home = $home;
        return self::$instance;
    }
    private function __construct() {
        add_action('rest_api_init', array($this,'rest_routes'));
        // Authenticated AJAX is reliable even if a full-page cache serves the public homepage.
        add_action('wp_ajax_pgg_home_orders', array($this,'ajax_orders'));
        // Visitors must receive an explicit, non-private response instead of WordPress's generic HTTP 400.
        add_action('wp_ajax_nopriv_pgg_home_orders', array($this,'ajax_orders_guest'));
        add_action('wp_ajax_pgg_home_reorder', array($this,'ajax_reorder'));
        add_action('wp_enqueue_scripts', array($this,'journey_asset'), 4);
        add_action('woocommerce_payment_complete', array($this,'mark_payment_complete'), 20, 1);
        add_action('woocommerce_order_status_changed', array($this,'mark_paid_status'), 20, 4);
        add_action('woocommerce_add_to_cart', array($this,'successful_add_to_cart'), 20, 6);
        add_action('woocommerce_checkout_create_order', array($this,'capture_order'), 20, 2);
        add_action('woocommerce_checkout_update_order_meta', array($this,'capture_legacy_order'), 20, 1);
        add_action('woocommerce_store_api_checkout_update_order_meta', array($this,'capture_order'), 20, 1);
        add_action('woocommerce_store_api_checkout_update_order_from_request', array($this,'capture_order'), 20, 2);
    }
    private function config() {
        $d = PGG_Home_Builder::defaults();
        $c = get_option(PGG_Home_Builder::OPTION, array());
        if (!is_array($c)) $c = array();
        $o = array_merge($d, $c);
        $o['sections'] = $d['sections'];
        if (isset($c['sections']) && is_array($c['sections'])) {
            foreach (PGG_Home_Builder::SECTION_KEYS as $k) {
                if (isset($c['sections'][$k]) && is_array($c['sections'][$k])) $o['sections'][$k] = array_merge($d['sections'][$k], $c['sections'][$k]);
            }
        }
        return $o;
    }
    public function journey_asset() {
        if (is_admin() || wp_doing_ajax()) return;
        $o=$this->config();
        if (empty($o['journey_enabled'])) return;
        wp_enqueue_script('pgg-home-journey', plugins_url('assets/journey-bridge.js', dirname(__DIR__).'/pgg-home-builder.php'), array(), PGG_Home_Builder::VERSION, false);
        // First-party endpoint only. The Tracker itself must implement its contract.
        wp_add_inline_script('pgg-home-journey', 'window.PGGHomeJourneySettings='.wp_json_encode(array(
            'endpoint'=>esc_url_raw(rest_url('pgg-journey/v1/event')),
            // Native UTM script owns all journey event submissions when active.
            'nativeTracker'=>function_exists('pgg_utm_tracker_contract'),
            // Tracker developers may opt in to v2.49 event names through a WP filter.
            'supported'=>array_values(array_intersect((array)apply_filters('pgg_home_tracker_supported_events',array('category_click','product_click','product_view','cart_intent','cart_add','checkout_start')),array('category_click','product_click','product_view','cart_intent','cart_add','checkout_start','banner_click','brand_click','campaign_click','campaign_impression'))),
            'checkoutPath'=>wp_parse_url(function_exists('wc_get_checkout_url')?wc_get_checkout_url():home_url('/checkout/'),PHP_URL_PATH),
            'productId'=>is_singular('product') ? (int)get_queried_object_id() : 0,
            // By default Tracker owns the product_view event to avoid duplicate collection.
            'emitProductView'=> (bool)apply_filters('pgg_home_emit_product_view',false),
        )).';','before');
    }
    public function rest_routes() {
        register_rest_route('pgg-home/v1','/products',array('methods'=>'GET','callback'=>array($this,'rest_products'),'permission_callback'=>'__return_true','args'=>array('section'=>array('required'=>true,'sanitize_callback'=>'sanitize_key'),'sort'=>array('sanitize_callback'=>'sanitize_key'),'pet'=>array('sanitize_callback'=>'sanitize_key'))));
        register_rest_route('pgg-home/v1','/orders',array('methods'=>'GET','callback'=>array($this,'rest_orders'),'permission_callback'=>function(){return is_user_logged_in();}));
        register_rest_route('pgg-home/v1','/reorder',array(
            'methods'=>'POST','callback'=>array($this,'rest_reorder'),
            'permission_callback'=>function(){return is_user_logged_in();},
            'args'=>array('order_id'=>array('required'=>true,'sanitize_callback'=>'absint')),
        ));
    }
    public function rest_products($request) {
        if (!function_exists('wc_get_product') || !$this->home) return new WP_Error('pgg_wc_missing','ووکامرس در دسترس نیست',array('status'=>503));
        $o=$this->config();
        $key=sanitize_key($request->get_param('section'));
        if (!in_array($key, PGG_Home_Builder::SECTION_KEYS,true) || empty($o['sections'][$key]['enabled'])) return new WP_Error('pgg_section_invalid','بخش غیرفعال است',array('status'=>404));
        $sort=sanitize_key($request->get_param('sort') ?: $o['sections'][$key]['default_sort']);
        if (!array_key_exists($sort,PGG_Home_Builder::sort_options())) $sort='newest';
        $pet=sanitize_key($request->get_param('pet') ?: '');
        $allowed=$key==='latest' ? array('','cat','dogs','birds','toys','other') : array('','cat','dogs');
        if (!in_array($pet,$allowed,true)) $pet='';
        $light = $request->get_param('presentation') === 'light' && !empty($o['home_light_mode']);
        if ($light) $o['sections'][$key]['count'] = min((int)$o['sections'][$key]['count'], max(2, min(4, (int)($o['home_light_card_limit'] ?? 4))));
        return $this->home->with_home_card_mode($light, function() use ($key, $o, $sort, $pet) {
        $ids=$this->home->query_ids($key,$o['sections'][$key],$sort,$pet);
        if ($ids && function_exists('_prime_post_caches')) _prime_post_caches($ids,true,true);
        // The HTML returned for AJAX sort must keep the same Amazing carousel
        // structure as the initial server render, including nested image slides.
        $is_amazing_carousel = $key === 'amazing' && ($o['sections'][$key]['source'] ?? '') === 'woodmart_special';
        $rendered = 0;
        ob_start();
        if ($ids) {
            echo $is_amazing_carousel
                ? '<div class="pgg-home__product-grid pgg-home__product-grid--woodmart-carousel" data-pgg-amazing-track>'
                : '<div class="pgg-home__product-grid">';
            foreach ($ids as $id) {
                $p=wc_get_product($id);
                if ($p && $p->is_visible() && $p->get_stock_status() === 'instock') { $this->home->product_card($p,false,$is_amazing_carousel); $rendered++; }
            }
            echo '</div>';
        } else {
            echo '<p class="pgg-home__empty" role="status">فعلاً محصول مرتبط موجود نیست. بخش‌های دیگر را ببینید.</p>';
        }
        $html=ob_get_clean();
        $response=rest_ensure_response(array('html'=>$html,'count'=>$rendered,'sort'=>$sort,'section'=>$key));
        // Rendered prices may depend on customer/currency plugins. Share ID caches, not HTML.
        $response->header('Cache-Control','private, no-store');
        return $response;
        });
    }
    /** Public endpoint never exposes orders, user IDs or reusable nonces. Full-page cache safe. */
    public function ajax_orders_guest() {
        nocache_headers();
        wp_send_json_success(array('auth_required' => true, 'products' => array()), 200);
    }
    /** GET via authenticated admin-ajax. Response is never cacheable and includes a fresh reorder nonce. */
    public function ajax_orders() {
        nocache_headers();
        if (!is_user_logged_in()) wp_send_json_error(array('message'=>'ورود به حساب لازم است'),401);
        $res=$this->rest_orders(null);
        if (is_wp_error($res)) wp_send_json_error(array('message'=>$res->get_error_message()),403);
        $data=$res instanceof WP_REST_Response ? $res->get_data() : array();
        $data['reorder_nonce']=wp_create_nonce('pgg_home_reorder');
        wp_send_json_success($data,200);
    }
    /** CSRF-protected reorder for the authenticated current account only. */
    public function ajax_reorder() {
        nocache_headers();
        if (!is_user_logged_in()) wp_send_json_error(array('message'=>'ورود به حساب لازم است'),401);
        if (!check_ajax_referer('pgg_home_reorder','nonce',false)) wp_send_json_error(array('message'=>'نشست شما منقضی شده؛ صفحه را تازه‌سازی کنید'),403);
        $id=isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
        $request=new WP_REST_Request('POST','/pgg-home/v1/reorder');
        $request->set_param('order_id',$id);
        $res=$this->rest_reorder($request);
        if (is_wp_error($res)) wp_send_json_error(array('message'=>$res->get_error_message()),$res->get_error_data('status') ?: 400);
        wp_send_json_success($res instanceof WP_REST_Response ? $res->get_data() : array(),200);
    }
    /** Private list of distinct previously purchased products, HPOS-safe WooCommerce API. */
    public function rest_orders($request) {
        if (!is_user_logged_in() || !function_exists('wc_get_orders')) return new WP_Error('rest_forbidden','دسترسی مجاز نیست',array('status'=>403));
        $user=get_current_user_id();
        // Read the latest successful purchases, not cancelled/failed/pending orders.
        $orders=wc_get_orders(array('customer_id'=>$user,'type'=>'shop_order','status'=>array('wc-completed','wc-processing'),'limit'=>80,'orderby'=>'date','order'=>'DESC','return'=>'ids'));
        $products=array();
        $seen=array();
        foreach ((array)$orders as $order_id) {
            // wc_get_orders(return=ids) avoids eager-hydrating up to 80 orders.
            $order=wc_get_order((int)$order_id);
            if (!$order instanceof WC_Order || (int)$order->get_customer_id()!==$user) continue;
            foreach ($order->get_items('line_item') as $item) {
                if (!$item instanceof WC_Order_Item_Product) continue;
                // Order item carries the parent product ID, even for purchased variations.
                // No need to hydrate a WC_Product object for every historical line item.
                $id=(int)$item->get_product_id();
                if (!$id || isset($seen[$id])) continue;
                $seen[$id]=true;
                $display=wc_get_product($id);
                if (!$display || !$display->exists() || $display->get_status()!=='publish' || !$display->is_visible()) continue;
                $in_stock=$display->is_in_stock();
                $can_add=$in_stock && $display->is_type('simple') && $display->is_purchasable();
                $image_id=$display->get_image_id();
                $image=$image_id ? wp_get_attachment_image_url($image_id,'woocommerce_thumbnail') : wc_placeholder_img_src('woocommerce_thumbnail');
                $products[]=array(
                    'id'=>$id,
                    'name'=>wp_strip_all_tags($display->get_name()),
                    'url'=>esc_url_raw(get_permalink($id)),
                    'image'=>esc_url_raw($image ?: ''),
                    'price'=>html_entity_decode(wp_strip_all_tags(wc_price(wc_get_price_to_display($display))),ENT_QUOTES,'UTF-8'),
                    'available'=>(bool)$in_stock,
                    'can_add'=>(bool)$can_add,
                    'add_url'=>$can_add ? esc_url_raw(add_query_arg('add-to-cart',$id,wc_get_cart_url())) : '',
                );
                if (count($products)>=12) break 2;
            }
        }
        $r=rest_ensure_response(array('products'=>$products));
        $r->header('Cache-Control','private, no-store, max-age=0');
        $r->header('Vary','Cookie');
        return $r;
    }
    public function render_orders() {
        // Public HTML has no personalized purchase data; AJAX is authenticated and private.
        $url=function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('orders') : home_url('/my-account/orders/');
        if (!is_user_logged_in()) {
            // Guest pages are typically served from full-page cache. Rendering their
            // sign-in CTA directly avoids booting admin-ajax.php for every guest scroll.
            echo '<section class="pgg-home__orders pgg-home__wrap"><div class="pgg-home__section-head"><div><h2>محصولاتی که قبلاً خریده‌ام</h2></div></div><div class="pgg-home__orders-list"><div class="pgg-home__orders-guest"><p>برای مشاهده خریدهای قبلی وارد حساب کاربری شوید.</p><a class="pgg-home__purchased-action pgg-home__login-link" href="'.esc_url($url).'">ورود / عضویت</a></div></div></section>';
            return;
        }
        echo '<section class="pgg-home__orders pgg-home__wrap" data-pgg-orders><div class="pgg-home__section-head"><div><h2>محصولاتی که قبلاً خریده‌ام</h2><p>انتخاب سریع از خریدهای موفق قبلی شما</p></div><a class="pgg-home__view-all" href="'.esc_url($url).'">تاریخچه سفارش‌ها</a></div><div data-pgg-orders-list class="pgg-home__orders-list" aria-live="polite"><p>در حال دریافت خریدهای قبلی…</p></div></section>';
    }
    /** Reorder only the CURRENT authenticated customer's own order, via POST. */
    public function rest_reorder($request) {
        if (!is_user_logged_in() || !function_exists('wc_get_order')) return new WP_Error('rest_forbidden','ورود لازم است',array('status'=>403));
        $oid=absint($request->get_param('order_id'));
        $order=wc_get_order($oid);
        if (!$order instanceof WC_Order || (int)$order->get_customer_id() !== get_current_user_id()) {
            return new WP_Error('pgg_order_forbidden','این سفارش متعلق به حساب شما نیست',array('status'=>403));
        }
        if (!in_array($order->get_status(),array('completed','processing'),true)) {
            return new WP_Error('pgg_order_not_eligible','سفارش برای خرید مجدد آماده نیست',array('status'=>400));
        }
        if (!function_exists('WC')) return new WP_Error('pgg_cart_missing','سبد خرید در دسترس نیست',array('status'=>503));
        if (!WC()->cart && function_exists('wc_load_cart')) wc_load_cart();
        if (!WC()->cart) return new WP_Error('pgg_cart_missing','سبد خرید در دسترس نیست',array('status'=>503));
        $added=0; $skipped=0;
        foreach($order->get_items() as $item) {
            if (!$item instanceof WC_Order_Item_Product) continue;
            $product=$item->get_product();
            if (!$product || !$product->exists() || !$product->is_purchasable() || !$product->is_in_stock()) { $skipped++; continue; }
            $parent_id=$item->get_product_id();
            $variation_id=$item->get_variation_id();
            $quantity=max(1,min(30,(int)$item->get_quantity()));
            if ($product->is_sold_individually()) $quantity=1;
            $variation=$variation_id ? (array)$item->get_variation() : array();
            $result=WC()->cart->add_to_cart($parent_id,$quantity,$variation_id,$variation);
            if ($result) $added++; else $skipped++;
        }
        if (!$added) return new WP_Error('pgg_no_reorder_items','کالای قابل افزودن از این سفارش موجود نیست',array('status'=>409));
        $r=rest_ensure_response(array('added'=>$added,'skipped'=>$skipped,'cart_url'=>esc_url_raw(wc_get_cart_url())));
        $r->header('Cache-Control','private, no-store, max-age=0');
        return $r;
    }
    /** Payment callbacks vary; only record completion when WC reports a paid state. */
    public function mark_paid_status($order_id,$old_status,$new_status,$order=null) {
        if (in_array($new_status,array('processing','completed'),true)) $this->mark_payment_complete($order_id);
    }
    public function mark_payment_complete($order_id) {
        if (!function_exists('wc_get_order')) return;
        $order=wc_get_order(absint($order_id));
        if ($order instanceof WC_Order && $order->get_date_paid() && !$order->get_meta('_pgg_home_payment_completed_at',true)) {
            $order->update_meta_data('_pgg_home_payment_completed_at',gmdate('c'));
            $order->save();
        }
    }
    public function successful_add_to_cart($cart_item_key,$product_id,$quantity,$variation_id=0,$variation=array(),$cart_item_data=array()) {
        if (!empty($_GET['wc-ajax']) && sanitize_key(wp_unslash($_GET['wc-ajax'])) === 'pgg_home_cart_update') return;
        // Non-AJAX redirects need proof of success, not a guessed click event.
        if (!headers_sent()) setcookie('pgg_hb_cart_ok',(string)absint($product_id),array(
            'expires'=>time()+150,'path'=>COOKIEPATH ?: '/','secure'=>is_ssl(),'httponly'=>false,'samesite'=>'Lax'
        ));
    }
    public function capture_legacy_order($order_id) {
        if (!function_exists('wc_get_order')) return;
        $order=wc_get_order($order_id);
        if ($order instanceof WC_Order) { $this->capture_order($order);$order->save(); }
    }
    private function cookie_value($name, $max=180) {
        if (empty($_COOKIE[$name]) || !is_string($_COOKIE[$name])) return '';
        return substr(sanitize_text_field(wp_unslash($_COOKIE[$name])) ,0,$max);
    }
    public function capture_order($order, $request=null) {
        if (!$order instanceof WC_Order) return;
        // Never write/replace Tracker-owned meta. Values here use distinct Home Builder keys.
        foreach (array('pgg_hb_vid'=>'_pgg_home_visitor_id','pgg_hb_sid'=>'_pgg_home_session_id') as $cookie=>$meta) {
            $v=$this->cookie_value($cookie,90);
            if ($v && preg_match('/^[a-zA-Z0-9_-]{8,90}$/',$v) && !$order->get_meta($meta,true)) $order->update_meta_data($meta,$v);
        }
        foreach (array('pgg_hb_first'=>'_pgg_home_first_touch','pgg_hb_last'=>'_pgg_home_last_touch') as $cookie=>$meta) {
            $raw=$this->cookie_value($cookie,1000);
            if (!$raw || $order->get_meta($meta,true)) continue;
            $decoded=json_decode($raw,true);
            if (!is_array($decoded)) continue;
            $safe=array();
            foreach (array('source','medium','campaign','referrer','landing') as $k) {
                if (isset($decoded[$k]) && is_scalar($decoded[$k])) $safe[$k]=substr(sanitize_text_field((string)$decoded[$k]),0,180);
            }
            if ($safe) $order->update_meta_data($meta,wp_json_encode($safe));
        }
        // An UTM Tracker deployment can explicitly declare its cookie keys.
        // Unknown cookie names are never guessed or incorrectly labelled as Tracker IDs.
        $tracker_cookies=apply_filters('pgg_home_tracker_identity_cookies',array());
        if (is_array($tracker_cookies)) foreach(array('visitor'=>'_pgg_home_tracker_visitor_id','session'=>'_pgg_home_tracker_session_id') as $kind=>$meta) {
            $name=isset($tracker_cookies[$kind]) ? (string)$tracker_cookies[$kind] : '';
            if ($name && preg_match('/^[A-Za-z0-9_-]{1,90}$/',$name)) {
                $value=$this->cookie_value($name,90);
                if ($value && preg_match('/^[A-Za-z0-9_-]{8,90}$/',$value) && !$order->get_meta($meta,true)) $order->update_meta_data($meta,$value);
            }
        }
        $last=$this->cookie_value('pgg_hb_last_action',220);
        if ($last && !$order->get_meta('_pgg_home_last_action',true)) $order->update_meta_data('_pgg_home_last_action',$last);
    }
    /** Read URL target as a REAL WooCommerce product or category. No text heuristics. */
    public function link_data_attributes($url, $prefer='', $explicit=0) {
        $id=absint($explicit);
        if ($id && $prefer==='category' && term_exists($id,'product_cat')) return ' data-pgg-action="category" data-term-id="'.(int)$id.'"';
        if (!$url || !is_string($url)) return '';
        $path=wp_parse_url($url,PHP_URL_PATH);
        if (!$path) return '';
        $absolute=home_url('/'.ltrim($path,'/'));
        if ($prefer!=='category') {
            $pid=url_to_postid($absolute);
            if ($pid && get_post_type($pid)==='product') return ' data-product-id="'.(int)$pid.'"';
        }
        $slug=sanitize_title(rawurldecode(basename(rtrim($path,'/'))));
        if ($slug) {
            $term=get_term_by('slug',$slug,'product_cat');
            if ($term instanceof WP_Term && $term->taxonomy==='product_cat') {
                // Use a real taxonomy term but never assign IDs by card text or icon.
                return ' data-term-id="'.(int)$term->term_id.'"';
            }
        }
        return '';
    }
    /** Only relevant fallback sources; never fill bulk-food slots with arbitrary products. */
    public function relevant_fallback_ids($key,$cfg,$sort,$pet='') {
        if (!function_exists('wc_get_product')) return array();
        $count=max(2,min(12,absint($cfg['count'] ?? 8)));
        $base=array('post_type'=>'product','post_status'=>'publish','fields'=>'ids','posts_per_page'=>min(90,max($count*6,24)),'no_found_rows'=>true);
        if ($key==='bulk') {
            $term_ids=array();
            $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>true,'number'=>300));
            if (!is_wp_error($terms)) foreach($terms as $term) {
                if (preg_match('/فله|bulk|یک.کیلوی|1[ -]?kg|1[ -]?kilo/ui',(string)$term->name.' '.$term->slug)) $term_ids[]=(int)$term->term_id;
            }
            if($term_ids) $base['tax_query']=array(array('taxonomy'=>'product_cat','field'=>'term_id','terms'=>$term_ids,'include_children'=>true));
            else $base['s']='فله';
        } elseif($key==='campaign') {
            $tag=get_term_by('slug','googooli-campaign','product_tag');
            if ($tag instanceof WP_Term) $base['tax_query']=array(array('taxonomy'=>'product_tag','field'=>'term_id','terms'=>array($tag->term_id)));
            else $base['post__in']=array_slice(array_map('absint',wc_get_product_ids_on_sale()),0,1500);
        } elseif ($key==='amazing') {
            $base['post__in']=array_slice(array_map('absint',wc_get_product_ids_on_sale()),0,1500);
        } else return array();
        if (array_key_exists('post__in',$base) && !$base['post__in']) return array();
        // When manual IDs are gone, popular/sale/category products still rank by selected sort.
        switch($sort) {
            case 'price_asc': case 'price_desc': $base['meta_key']='_price';$base['orderby']='meta_value_num';$base['order']=$sort==='price_asc'?'ASC':'DESC';break;
            case 'bestselling':$base['meta_key']='total_sales';$base['orderby']='meta_value_num';$base['order']='DESC';break;
            case 'views':$base['meta_key']=PGG_Home_Builder::VIEW_META;$base['orderby']='meta_value_num';$base['order']='DESC';break;
            default:$base['orderby']='date';$base['order']='DESC';
        }
        $q=new WP_Query($base);
        $ids=array();
        foreach((array)$q->posts as $id){
            $p=wc_get_product($id);
            if (!$p || !$p->is_visible() || $p->get_stock_status() !== 'instock' || !$p->is_in_stock()) continue;
            if ($pet && !$this->home->matches_pet_filter($id,$pet)) continue;
            if ($key==='bulk' && !preg_match('/یک\s*کیلوی|[1۱]\s*(کیلو|kg)|۱۰۰۰\s*گرم|1000\s*gram/ui',$p->get_name())) continue;
            $ids[]=(int)$id;
        }
        return array_slice($ids,0,$count);
    }
    public function admin_diagnostics($o) {
        if (!current_user_can('manage_options') || !$this->home) return;
        echo '<h3>عیب‌یابی منابع محصول</h3><table class="widefat striped"><thead><tr><th>بخش</th><th>منبع</th><th>نتیجه</th></tr></thead><tbody>';
        foreach (PGG_Home_Builder::SECTION_KEYS as $key) {
            $s=$o['sections'][$key];
            $ids=$this->home->query_ids($key,$s,$s['default_sort']);
            $note='';
            if (($s['source'] ?? '')==='manual') {
                $chosen=array_filter(array_map('absint',explode(',',(string)$s['ids'])));
                $valid=0;foreach($chosen as $id)if(get_post_type($id)==='product' && get_post_status($id)==='publish')$valid++;
                $note='شناسه معتبر: '.$valid.' از '.count($chosen).' — ';
                if (!$valid) $note.='شناسه‌های قدیمی: منبع را به دسته یا برچسب تغییر دهید. ';
            }
            if(in_array($s['source'],array('category','tag'),true) && !get_term_by('slug',(string)$s['term'],$s['source']==='category'?'product_cat':'product_tag')) $note.='نامک دسته/برچسب نامعتبر است. ';
            echo '<tr><td>'.esc_html($s['title']).'</td><td>'.esc_html($s['source']).'</td><td>'.esc_html($note.count($ids).' محصول قابل دریافت').'</td></tr>';
        }
        echo '</tbody></table>';
    }
    /** Explicitly public, approved, live campaigns only. No private coupon codes. */
    public function public_campaign_items() {
        $items=apply_filters('pgg_home_public_campaigns',array());
        if (!is_array($items)) $items=array();
        // Provider filters still execute for EVERY request: only optional DB introspection is cached.
        // Fail closed when the legacy table is absent or its approval columns are unknown.
        global $wpdb;
        $schema_key='pgg_hb_public_schema_v101_'.md5($wpdb->prefix);
        $schema=get_transient($schema_key);
        if (!is_array($schema)) {
            $schema=array('table'=>'','pub'=>'');
            $tables=array_unique(array($wpdb->prefix.'pgg_marketing_campaigns','pgg_marketing_campaigns'));
            foreach ($tables as $table) {
                if(!preg_match('/^[a-zA-Z0-9_]+$/',$table)) continue;
                $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
                if ($exists!==$table) continue;
                $cols=$wpdb->get_col('SHOW COLUMNS FROM `'.$table.'`');
                if (!is_array($cols)) continue;
                $pub='';
                foreach (array('public_approved','approved_for_public','is_public','public_visible') as $column) {
                    if (in_array($column,$cols,true)) {$pub=$column; break;}
                }
                if (!$pub || !in_array('status',$cols,true) || !in_array('title',$cols,true)) continue;
                $schema=array('table'=>$table,'pub'=>$pub);
                break;
            }
            if (empty($wpdb->last_error)) set_transient($schema_key,$schema,10 * MINUTE_IN_SECONDS);
        }
        if (!empty($schema['table']) && !empty($schema['pub'])) {
            // Do not cache approved rows: revoking a campaign's public approval must
            // take effect immediately even while the schema cache is still warm.
            $rows=$wpdb->get_results('SELECT * FROM `'.$schema['table'].'` WHERE `'.$schema['pub'].'` = 1 LIMIT 40',ARRAY_A);
            foreach ((array)$rows as $row) $items[]=$row;
        }
        $out=array();$now=time(); // compare Unix timestamps to strtotime() output
        foreach($items as $row) {
            if(!is_array($row))continue;
            $public=!empty($row['public_approved'])||!empty($row['approved_for_public'])||!empty($row['is_public'])||!empty($row['public_visible']);
            if (!$public) continue;
            $status=strtolower(sanitize_key($row['status'] ?? ''));
            if (!in_array($status,array('active','running','published'),true))continue;
            // Private/segmented campaigns must never be public even with a wrong public flag.
            foreach (array('is_private','customer_id','customer_email','customer_ids','target_users','target_customer_ids','target_mobile','customer_mobile','target_phone','mobile_list_id') as $sensitive) {
                if (!empty($row[$sensitive])) continue 2;
            }
            if (!empty($row['audience']) && !in_array(strtolower((string)$row['audience']),array('all','public','everyone'),true)) continue;
            foreach(array('starts_at','start_date','start_at') as $k){if(!empty($row[$k]) && strtotime($row[$k]) && strtotime($row[$k])>$now)continue 2;}
            foreach(array('ends_at','end_date','end_at','expires_at') as $k){if(!empty($row[$k]) && strtotime($row[$k]) && strtotime($row[$k])<$now)continue 2;}
            $coupon=sanitize_text_field($row['coupon_code'] ?? '');
            if($coupon && function_exists('wc_get_coupon_id_by_code')) {
                $cid=wc_get_coupon_id_by_code($coupon);
                if (!$cid) continue;
                $cp=new WC_Coupon($cid);
                if ($cp->get_email_restrictions()) continue;
                $exp=$cp->get_date_expires(); if ($exp && $exp->getTimestamp()<$now) continue;
                if ($cp->get_usage_limit() && $cp->get_usage_count()>=$cp->get_usage_limit()) continue;
            }
            $product_ids=array_filter(array_map('absint',preg_split('/[^0-9]+/',(string)($row['product_ids'] ?? ''))));
            if($product_ids) {
                $available=false;
                foreach(array_slice($product_ids,0,25) as $pid){$p=wc_get_product($pid);if($p && $p->is_visible() && $p->get_stock_status() === 'instock' && $p->is_in_stock()){$available=true;break;}}
                if(!$available)continue;
            }
            $name=sanitize_text_field($row['title'] ?? '');
            $link=esc_url_raw($row['public_url'] ?? $row['url'] ?? $row['link'] ?? '');
            // Public campaigns must lead to a trustworthy internal landing page.
            // Never publish customer-specific or off-site coupon redemption URLs.
            if (!$name || !$link || !wp_validate_redirect($link, '')) continue;
            $out[]=array('id'=>sanitize_text_field((string)($row['id'] ?? '')),'title'=>$name,'text'=>sanitize_text_field($row['subtitle'] ?? $row['description'] ?? ''),'url'=>$link);
            if(count($out)>=6)break;
        }
        // Remove duplicates from the filter provider and DB adapter.
        $unique=array();foreach($out as $item){$key=md5($item['url'].'|'.$item['id']);$unique[$key]=$item;}
        return array_slice(array_values($unique),0,6);
    }
    public function render_campaigns($o) {
        $items=$this->public_campaign_items();
        if (!$items)return;
        echo '<section class="pgg-home__public-campaigns pgg-home__wrap"><div class="pgg-home__section-head"><div><h2>جشنواره‌های فعال گوگولی</h2><p>پیشنهادهای عمومی و معتبر فروشگاه</p></div></div><div class="pgg-home__campaign-grid">';
        $registered = function_exists('pgg_utm_public_campaign_registry') ? pgg_utm_public_campaign_registry() : array();
        foreach($items as $it){
            $legacy_id = is_scalar($it['id'] ?? null) ? (string)$it['id'] : '';
            $utm_id = preg_match('/^pggfest_([a-f0-9]{16})$/D', $legacy_id, $m) ? 'hb_'.$m[1] : '';
            $utm_attrs = ($utm_id !== '' && isset($registered[$utm_id]))
                ? ' data-pgg-campaign-id="'.esc_attr($utm_id).'" data-pgg-placement="home_campaign" data-pgg-track-impression="1"' : '';
            echo '<a class="pgg-home__campaign-card" href="'.esc_url($it['url']).'" data-pgg-action="campaign" data-campaign-id="'.esc_attr($legacy_id).'"'.$utm_attrs.'><strong>'.esc_html($it['title']).'</strong><span>'.esc_html($it['text']).'</span><em>مشاهده پیشنهاد ←</em></a>';
        }
        echo '</div></section>';
    }
}
