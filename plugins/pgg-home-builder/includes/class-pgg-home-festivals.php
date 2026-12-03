<?php
/** Petgoogooli festival calendar + scheduled site/payment-gateway offers. Display-only: coupons are never created here. */
if (!defined('ABSPATH')) { exit; }

final class PGG_Home_Festivals {
    const OPTION = 'pgg_home_festivals_v1';
    private static $instance;
    private $rendered_festival_pages = array();
    private $rendered_daily_pages = array();

    public static function instance() {
        if (!self::$instance) { self::$instance = new self(); }
        return self::$instance;
    }
    private function __construct() {
        add_action('admin_menu', array($this, 'admin_menu'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_today_stylesheet'), 20);
        add_action('admin_post_pgg_festivals_save', array($this, 'save'));
        // Existing Home Builder public-campaign provider. No UTM hook name is guessed.
        add_filter('pgg_home_public_campaigns', array($this, 'home_public_campaigns'), 10, 1);
        // Verified UTM Tracker v2.81.x contract: register a native, read-only public provider.
        add_filter('pgg_utm_public_campaign_registry', array($this, 'utm_public_registry'), 10, 1);
        add_action('wp_ajax_pgg_festivals_daily_codes', array($this, 'daily_codes'));
        add_action('wp_ajax_nopriv_pgg_festivals_daily_codes', array($this, 'daily_codes'));
        add_action('wp_ajax_pgg_festivals_today_codes', array($this, 'today_codes_ajax'));
        add_action('wp_ajax_nopriv_pgg_festivals_today_codes', array($this, 'today_codes_ajax'));
    }
    /** Enqueue the small scoped stylesheet before wp_head: Elementor shortcodes can render too late for CSS enqueue. */
    public function enqueue_today_stylesheet() {
        wp_enqueue_style('pgg-home-today-codes',plugins_url('../assets/today-codes.css',__FILE__),array(),PGG_Home_Builder::VERSION);
    }
    private function defaults() {
        return array();
    }
    public function items() {
        $stored = get_option(self::OPTION, null);
        if (is_array($stored)) { return $stored; }
        $items=$this->defaults();
        if (class_exists('PGG_Home_Integration')) {
            $integration=PGG_Home_Integration::instance();
            if ($integration && method_exists($integration,'public_campaign_items')) {
                $seen=array();
                foreach($items as $row) { $seen[rtrim((string)$row['url'],'/')]=true; }
                foreach((array)$integration->public_campaign_items() as $entry) {
                    $url=isset($entry['url']) && is_string($entry['url']) ? trim($entry['url']) : '';
                    $path=wp_parse_url($url,PHP_URL_PATH);
                    $key=is_string($path) ? rtrim($path,'/') : '';
                    if (!$url || !$key || isset($seen[$key])) { continue; }
                    $seen[$key]=true;
                    $item=$this->cleaned_item(array('title'=>$entry['title'] ?? '', 'description'=>$entry['text'] ?? '', 'url'=>$url,'icon'=>'🐾','enabled'=>1,'uid'=>substr(hash('sha256',(string)($entry['title'] ?? '').'|'.$url),0,16)));
                    if ($item) { $items[]=$item; }
                    if (count($items)>=25) { break; }
                }
            }
        }
        return $items;
    }
    private function date($raw) {
        if (!is_scalar($raw)) { return ''; }
        $raw=trim((string)$raw);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$raw)) { return ''; }
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$raw);
        return $date && $date->format('Y-m-d')===$raw ? $raw : '';
    }
    private function clock($raw) {
        if (!is_scalar($raw)) { return ''; }
        $raw=trim((string)$raw);
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$raw) ? $raw : '';
    }
    private function clean_codes($raw) {
        // Backward-compatible legacy rows: date|CODE|label, or date..date|CODE|label.
        if (!is_scalar($raw)) { return ''; }
        $valid=array();
        foreach(array_slice(preg_split('/\r\n|\r|\n/',substr((string)$raw,0,7000)),0,35) as $line) {
            $parts=array_map('trim',explode('|',$line,3));
            if (count($parts)<2 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$/D',$parts[1])) { continue; }
            $dates=explode('..',$parts[0],2);
            $from=$this->date($dates[0]);$to=$this->date($dates[1] ?? $dates[0]);
            if (!$from || !$to || $from>$to) { continue; }
            $valid[]=$from.($to!==$from?'..'.$to:'').'|'.$parts[1].'|'.sanitize_text_field($parts[2] ?? '');
        }
        return implode("\n",array_slice(array_unique($valid),0,30));
    }
    private function channel_names() {
        return array('site'=>'تخفیف خود سایت','digipay'=>'دیجی‌پی','digikala'=>'دیجی‌کالا / بازار دیجی‌کالا','tara'=>'تارا','torobpay'=>'ترب‌پی','azkivam'=>'ازکی‌وام','bajet'=>'باجت','zibal'=>'زیبال','other'=>'درگاه دیگر / همکاری اختصاصی');
    }
    private function occasion_names() {
        return array('general'=>'عمومی / اختصاصی','black-friday'=>'بلک فرایدی','yalda'=>'شب یلدا','christmas'=>'کریسمس','nowruz'=>'نوروز / شب عید','eid'=>'عید و مناسبت مذهبی','other'=>'مناسبت دیگر');
    }
    private function cleaned_offer($row) {
        if (!is_array($row)) { return null; }
        $title=substr(sanitize_text_field($row['title'] ?? ''),0,180);
        $start=$this->date($row['start'] ?? '');$end=$this->date($row['end'] ?? '');
        // A draft offer may be saved without dates, but it is NEVER public or redeemable.
        // This lets one-day externally-issued coupons be prepared before the exact day is verified.
        if ($title==='' || ($start==='' xor $end==='') || ($start!=='' && $end!=='' && $start>$end)) { return null; }
        $daily=!empty($row['daily']);
        $from_time=$this->clock($row['start_time'] ?? '');$to_time=$this->clock($row['end_time'] ?? '');
        // A daily code covers one calendar day in the WordPress timezone, never several days.
        // If dates conflict, preserve the record as a disabled draft instead of deleting it.
        if ($daily) { $from_time='00:00';$to_time='23:59'; }
        if ($start===$end && $from_time && $to_time && $from_time>$to_time) { return null; }
        $channels=$this->channel_names();$channel=sanitize_key($row['channel'] ?? 'site');
        if (!isset($channels[$channel])) { $channel='other'; }
        $kind=sanitize_key($row['kind'] ?? 'fixed');
        if (!in_array($kind,array('fixed','percent','shipping','custom'),true)) { $kind='custom'; }
        $value=isset($row['value']) && is_scalar($row['value']) ? absint($row['value']) : 0;
        if ($kind==='percent') { $value=min(100,$value); }
        else { $value=min(1000000000,$value); }
        $min_order=isset($row['min_order']) && is_scalar($row['min_order']) ? min(1000000000,absint($row['min_order'])) : 0;
        $code=is_scalar($row['code'] ?? '') ? trim((string)($row['code'] ?? '')) : '';
        if ($code!=='' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$/D',$code)) { $code=''; }
        return array(
            'title'=>$title,
            'channel'=>$channel,
            'channel_other'=>substr(sanitize_text_field($row['channel_other'] ?? ''),0,90),
            'start'=>$start,'end'=>$end,'start_time'=>$from_time,'end_time'=>$to_time,
            'daily'=>$daily?1:0,
            'kind'=>$kind,'value'=>$value,'min_order'=>$min_order,'code'=>$code,
            'terms'=>substr(sanitize_textarea_field($row['terms'] ?? ''),0,550),
            'enabled'=>(!empty($row['enabled']) && $start!=='' && $end!=='' && (!$daily || $start===$end))?1:0,
        );
    }
    private function cleaned_item($row) {
        if (!is_array($row)) { return null; }
        $title=substr(sanitize_text_field($row['title'] ?? ''),0,250);
        if ($title==='') { return null; }
        $url=isset($row['url']) && is_scalar($row['url']) ? trim((string)$row['url']) : '';
        $url=$url!=='' ? esc_url_raw($url) : '';
        if ($url!=='' && !preg_match('#^https?://#i',$url) && strpos($url,'/')!==0) { $url=''; }
        $tone=sanitize_key($row['tone'] ?? 'amber');
        if (!in_array($tone,array('amber','rose','green','violet'),true)) { $tone='amber'; }
        $occasion=sanitize_key($row['occasion'] ?? 'general');
        if (!isset($this->occasion_names()[$occasion])) { $occasion='general'; }
        $offers=array();
        foreach(array_slice(is_array($row['offers'] ?? null)?$row['offers']:array(),0,40) as $offer) {
            $clean=$this->cleaned_offer($offer);
            if ($clean) { $offers[]=$clean; }
        }
        // A persistent public lookup ID survives name/link changes. New rows receive a random ID on first save.
        $uid=is_scalar($row['uid']??'')?strtolower(trim((string)($row['uid']??''))):'';
        if (!preg_match('/^[a-f0-9]{16}$/D',$uid)) { $uid=substr(str_replace('-','',wp_generate_uuid4()),0,16); }
        return array(
            'uid'=>$uid,
            'title'=>$title,
            'description'=>substr(sanitize_textarea_field($row['description'] ?? ''),0,1200),
            'url'=>$url,'icon'=>substr(sanitize_text_field($row['icon'] ?? '🎁'),0,32),
            'start'=>$this->date($row['start'] ?? ''),'end'=>$this->date($row['end'] ?? ''),
            'codes'=>$this->clean_codes($row['codes'] ?? ''),'enabled'=>!empty($row['enabled'])?1:0,
            // Requires an independent affirmative action per festival; legacy rows remain unapproved.
            'utm_approved'=>!empty($row['utm_approved'])?1:0,
            'tone'=>$tone,'occasion'=>$occasion,'image'=>esc_url_raw($row['image'] ?? ''),
            'product_source'=>in_array(sanitize_key($row['product_source'] ?? 'auto'),array('auto','tag','category','sale','all','none'),true) ? sanitize_key($row['product_source'] ?? 'auto') : 'auto',
            'product_term'=>sanitize_title($row['product_term'] ?? ''),
            'offers'=>$offers,
        );
    }
    /**
     * Public-only read model. It is deliberately empty until an administrator
     * explicitly approves a live festival. No offer/code/customer data exits.
     * Compatible with the verified UTM Tracker v2.81.3 public registry schema.
     * This read model is also used by existing Home Builder integrations.
     */
    public function utm_public_items() {
        $stored = get_option(self::OPTION, array());
        if (!is_array($stored)) return array();
        $today = current_time('Y-m-d');
        $result = array();
        foreach (array_slice($stored, 0, 32) as $row) {
            if (!is_array($row) || empty($row['enabled']) || empty($row['utm_approved'])) continue;
            if ($this->state($row, $today) !== 'active') continue;
            $uid = strtolower((string) ($row['uid'] ?? ''));
            if (!preg_match('/^[a-f0-9]{16}$/D', $uid)) continue;
            $url = PGG_Home_URL_Router::resolve((string) ($row['url'] ?? ''));
            if (!is_string($url) || !$url) continue;
            $parts = wp_parse_url($url);
            $home_parts = wp_parse_url(home_url('/'));
            if (!is_array($parts) || !is_array($home_parts)) continue;
            if (!empty($parts['query']) || !empty($parts['fragment'])) continue; // No personalized URLs.
            if (empty($parts['host']) || strcasecmp($parts['host'], $home_parts['host'] ?? '') !== 0) continue;
            if (!in_array(strtolower((string) ($parts['scheme'] ?? '')), array('http','https'), true)) continue;
            list($start, $end) = $this->effective_range($row);
            if (!$start || !$end) continue;
            $title = sanitize_text_field($row['title'] ?? '');
            if (!$title) continue;
            $result[] = array(
                'id' => 'pggfest_' . $uid,
                'title' => $title,
                'public_url' => esc_url_raw($url),
                'status' => 'active',
                'public_approved' => true,
                'audience' => 'public',
                'starts_at' => $start . ' 00:00:00',
                'ends_at' => $end . ' 23:59:59',
                'placement' => 'home_festivals',
            );
        }
        return array_slice($result, 0, 32);
    }

    /**
     * Native UTM Tracker 2.81.x campaign registry provider (contract 2.49).
     * The legacy Home Builder provider remains unchanged for existing consumers.
     * The UTM registry validates again before returning anything to a visitor.
     */
    public function utm_public_registry($registry) {
        if (!is_array($registry)) { $registry = array(); }
        $seen = array();
        foreach ($registry as $key => $existing) {
            if (!is_array($existing)) { continue; }
            $id = isset($existing['public_id']) && is_string($existing['public_id']) ? $existing['public_id'] : (is_string($key) ? $key : '');
            if ($id !== '') { $seen[$id] = true; }
        }
        foreach ($this->utm_public_items() as $festival) {
            $legacy_id = isset($festival['id']) ? (string)$festival['id'] : '';
            if (!preg_match('/^pggfest_([a-f0-9]{16})$/D', $legacy_id, $matches)) { continue; }
            // Same stable ID as the UTM 2.81.3 option adapter; no duplicate identifiers.
            $id = 'hb_' . $matches[1];
            if (isset($seen[$id])) { continue; }
            $seen[$id] = true;
            $registry[] = array(
                'public_id'          => $id,
                'source_campaign_id' => $id,
                'public_approved'    => true,
                'status'             => 'active',
                'title'              => $festival['title'],
                'landing_url'        => $festival['public_url'],
                'start_at'           => $festival['starts_at'],
                'end_at'             => $festival['ends_at'],
                'placements'         => array('home_campaign'),
                'product_ids'        => array(),
            );
        }
        return $registry;
    }

    /** Connect the opt-in festivals only to Home Builder's documented provider. */
    public function home_public_campaigns($items) {
        if (!is_array($items)) $items = array();
        foreach ($this->utm_public_items() as $entry) {
            // Keep the shape intentionally tiny: no codes, offers or customer metadata.
            $items[] = $entry;
        }
        return $items;
    }

    public function admin_menu() {
        add_submenu_page('pgg-home-builder','جشنواره‌های گوگولی','جشنواره‌ها','manage_options','pgg-home-festivals',array($this,'admin_page'));
    }
    public function save() {
        if (!current_user_can('manage_options')) { wp_die('دسترسی غیرمجاز'); }
        check_admin_referer('pgg_festivals_save');
        $rows=isset($_POST['pgg_festivals']) && is_array($_POST['pgg_festivals']) ? wp_unslash($_POST['pgg_festivals']) : array();
        $saved=array();
        foreach(array_slice($rows,0,32) as $row) {
            $item=$this->cleaned_item($row);
            if ($item) { $saved[]=$item; }
        }
        update_option(self::OPTION,$saved,false);
        wp_safe_redirect(add_query_arg(array('page'=>'pgg-home-festivals','saved'=>1),admin_url('admin.php')));
        exit;
    }
    private function admin_offer_row($item,$festival_index,$offer_index) {
        $base='pgg_festivals['.$festival_index.'][offers]['.$offer_index.']';
        $channels=$this->channel_names();
        $kinds=array('fixed'=>'تخفیف مبلغ ثابت (تومان)','percent'=>'تخفیف درصدی','shipping'=>'ارسال رایگان','custom'=>'شرایط اختصاصی / بدون مبلغ');
        ob_start(); ?>
        <div class="pgg-festival-offer-row">
            <div class="pgg-festival-offer-head"><strong>پیشنهاد <span data-pgg-offer-number><?php echo is_numeric($offer_index)?(int)$offer_index+1:''; ?></span></strong><div class="pgg-festival-row-actions"><button type="button" class="button button-small" data-pgg-schedule-today>📆 امروز تا ساعت ۲۴</button><button type="button" class="button button-small" data-pgg-copy-parent-dates>استفاده از تاریخ جشنواره</button><button type="button" class="button button-small" data-pgg-duplicate-offer>کپی پیشنهاد</button><button type="button" class="button-link-delete" data-pgg-remove-offer>حذف پیشنهاد</button></div></div>
            <div class="pgg-festival-offer-fields">
                <label><span>عنوان پیشنهاد</span><input type="text" name="<?php echo esc_attr($base.'[title]'); ?>" value="<?php echo esc_attr($item['title'] ?? ''); ?>" placeholder="مثلاً تخفیف ویژه روز اول یلدا"></label>
                <label><span>محل استفاده</span><select name="<?php echo esc_attr($base.'[channel]'); ?>"><?php foreach($channels as $key=>$value): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($item['channel']??'site',$key); ?>><?php echo esc_html($value); ?></option><?php endforeach; ?></select></label>
                <label><span>نام درگاه دیگر (در صورت انتخاب)</span><input type="text" name="<?php echo esc_attr($base.'[channel_other]'); ?>" value="<?php echo esc_attr($item['channel_other'] ?? ''); ?>" placeholder="مثلاً درگاه اختصاصی"></label>
                <label><span>نوع تخفیف</span><select name="<?php echo esc_attr($base.'[kind]'); ?>"><?php foreach($kinds as $key=>$value): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($item['kind']??'fixed',$key); ?>><?php echo esc_html($value); ?></option><?php endforeach; ?></select></label>
                <label><span>مقدار تخفیف (تومان یا درصد)</span><input type="number" min="0" step="1" name="<?php echo esc_attr($base.'[value]'); ?>" value="<?php echo esc_attr($item['value'] ?? ''); ?>" placeholder="750000"></label>
                <label><span>حداقل سبد خرید (تومان، اختیاری)</span><input type="number" min="0" step="1" name="<?php echo esc_attr($base.'[min_order]'); ?>" value="<?php echo esc_attr($item['min_order'] ?? ''); ?>" placeholder="5000000"></label>
                <label><span>شروع پیشنهاد (میلادی)</span><input type="date" name="<?php echo esc_attr($base.'[start]'); ?>" value="<?php echo esc_attr($item['start'] ?? ''); ?>"></label>
                <label><span>پایان پیشنهاد (میلادی)</span><input type="date" name="<?php echo esc_attr($base.'[end]'); ?>" value="<?php echo esc_attr($item['end'] ?? ''); ?>"></label>
                <label><span>ساعت شروع (اختیاری)</span><input type="time" name="<?php echo esc_attr($base.'[start_time]'); ?>" value="<?php echo esc_attr($item['start_time'] ?? ''); ?>"></label>
                <label><span>ساعت پایان (اختیاری)</span><input type="time" name="<?php echo esc_attr($base.'[end_time]'); ?>" value="<?php echo esc_attr($item['end_time'] ?? ''); ?>"></label>
                <label><span>کد یا شناسه کمپین (اختیاری؛ لزوماً کوپن ووکامرس نیست)</span><input dir="ltr" type="text" autocomplete="off" name="<?php echo esc_attr($base.'[code]'); ?>" value="<?php echo esc_attr($item['code'] ?? ''); ?>" placeholder="مثلاً DEMO-CODE"></label>
                <label class="wide"><span>شرایط استفاده / نکات درگاه</span><textarea rows="2" name="<?php echo esc_attr($base.'[terms]'); ?>" placeholder="مثلاً شناسه کمپین دیجی‌پی است و در کادر کوپن ووکامرس وارد نمی‌شود."><?php echo esc_textarea($item['terms'] ?? ''); ?></textarea></label>
                <label class="wide pgg-festival-toggle pgg-festival-daily-toggle"><input type="checkbox" name="<?php echo esc_attr($base.'[daily]'); ?>" value="1" <?php checked(!empty($item['daily'])); ?>> کد روزانه (فقط یک روز، از ۰۰:۰۰ تا ۲۳:۵۹ به وقت وردپرس)</label>
                <label class="wide pgg-festival-toggle"><input type="checkbox" name="<?php echo esc_attr($base.'[enabled]'); ?>" value="1" <?php checked(!empty($item['enabled'])); ?>> فعال‌بودن این پیشنهاد در زمان تعیین‌شده</label>
            </div>
        </div>
        <?php return ob_get_clean();
    }
    private function admin_row($item,$index) {
        $base='pgg_festivals['.$index.']';
        $occasion=$this->occasion_names();
        ob_start(); ?>
        <div class="pgg-festival-admin-row" data-pgg-occasion="<?php echo esc_attr($item['occasion'] ?? 'general'); ?>">
            <input type="hidden" name="<?php echo esc_attr($base.'[uid]'); ?>" value="<?php echo esc_attr($item['uid'] ?? (!empty($item['title']) ? $this->event_id($item) : '')); ?>">
            <div class="pgg-festival-admin-head"><strong>جشنواره <span data-pgg-festival-number><?php echo is_numeric($index)?(int)$index+1:''; ?></span> <small class="pgg-festival-inline-title" data-pgg-festival-inline-title><?php echo esc_html((string)($item['title'] ?? '')); ?></small></strong><div class="pgg-festival-row-actions"><button type="button" class="button button-small" data-pgg-toggle-festival aria-expanded="true">جمع‌کردن فرم</button><button type="button" class="button button-small" data-pgg-duplicate-festival>کپی جشنواره</button><button type="button" class="button-link-delete" data-pgg-remove-festival>حذف جشنواره</button></div></div>
            <div class="pgg-festival-admin-fields">
                <label><span>عنوان جشنواره</span><input data-pgg-festival-title required type="text" name="<?php echo esc_attr($base.'[title]'); ?>" value="<?php echo esc_attr($item['title'] ?? ''); ?>"></label>
                <label><span>مناسبت / تم بصری</span><select data-pgg-festival-occasion name="<?php echo esc_attr($base.'[occasion]'); ?>"><?php foreach($occasion as $key=>$value): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($item['occasion']??'general',$key); ?>><?php echo esc_html($value); ?></option><?php endforeach; ?></select></label>
                <label><span>لینک صفحه / آرشیو محصولات</span><input dir="ltr" type="text" name="<?php echo esc_attr($base.'[url]'); ?>" value="<?php echo esc_attr($item['url'] ?? ''); ?>" placeholder="/product-tag/googooli-campaign/"></label>
                <label><span>آیکن / ایموجی</span><input data-pgg-festival-icon type="text" name="<?php echo esc_attr($base.'[icon]'); ?>" value="<?php echo esc_attr($item['icon'] ?? '🎁'); ?>"></label>
                <label><span>تاریخ شروع کل جشنواره (میلادی)</span><input type="date" name="<?php echo esc_attr($base.'[start]'); ?>" value="<?php echo esc_attr($item['start'] ?? ''); ?>"></label>
                <label><span>تاریخ پایان کل جشنواره (میلادی)</span><input type="date" name="<?php echo esc_attr($base.'[end]'); ?>" value="<?php echo esc_attr($item['end'] ?? ''); ?>"></label>
                <label><span>محصولات نمایشی جشنواره</span><select name="<?php echo esc_attr($base.'[product_source]'); ?>"><?php foreach(array('auto'=>'تشخیص از لینک جشنواره','tag'=>'برچسب محصولات','category'=>'دسته‌بندی محصولات','sale'=>'فقط کالاهای تخفیف‌دار','all'=>'تمام کالاهای موجود','none'=>'بدون پیش‌نمایش محصول') as $key=>$label): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($item['product_source']??'auto',$key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                <label><span>نامک برچسب یا دسته (در صورت انتخاب)</span><input dir="ltr" type="text" name="<?php echo esc_attr($base.'[product_term]'); ?>" value="<?php echo esc_attr($item['product_term']??''); ?>" placeholder="googooli-campaign"></label>
                <label><span>رنگ کارت</span><select name="<?php echo esc_attr($base.'[tone]'); ?>"><?php foreach(array('amber'=>'طلایی','rose'=>'مرجانی','green'=>'سبز','violet'=>'بنفش') as $key=>$label): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($item['tone']??'amber',$key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                <label class="wide"><span>توضیحات</span><textarea rows="2" name="<?php echo esc_attr($base.'[description]'); ?>"><?php echo esc_textarea($item['description'] ?? ''); ?></textarea></label>
                <label class="wide"><span>لینک تصویر یا بنر تبلیغاتی (اختیاری)</span><input dir="ltr" type="url" name="<?php echo esc_attr($base.'[image]'); ?>" value="<?php echo esc_attr($item['image'] ?? ''); ?>" placeholder="https://...webp"></label>
                <label class="wide pgg-festival-toggle"><input type="checkbox" name="<?php echo esc_attr($base.'[enabled]'); ?>" value="1" <?php checked(!empty($item['enabled'])); ?>> نمایش جشنواره در سایت</label>
                <label class="wide pgg-festival-toggle" style="padding:10px 12px;border-radius:10px;border:1px solid #dce8e2;background:#f5fcf8"><input type="checkbox" name="<?php echo esc_attr($base.'[utm_approved]'); ?>" value="1" <?php checked(!empty($item['utm_approved'])); ?>> تأیید انتشار اطلاعات عمومی این جشنواره در گزارش UTM (بدون کد تخفیف یا اطلاعات مشتری)</label>
            </div>
            <div class="pgg-festival-admin-offers">
                <h3>🎟️ پیشنهادهای روزانه / تخفیف هر درگاه</h3>
                <p>برای هر روز و هر درگاه یک ردیف مستقل بساز. پیشنهادهای غیرفعال را می‌توان بدون تاریخ به‌صورت پیش‌نویس ذخیره کرد. کدهای روزهای آینده در HTML عمومی منتشر نمی‌شوند.</p>
                <div data-pgg-offer-rows><?php foreach((array)($item['offers']??array()) as $j=>$offer) { echo $this->admin_offer_row($offer,$index,$j); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                <button type="button" class="button button-secondary" data-pgg-add-offer>+ افزودن تخفیف / درگاه برای یک روز</button>
                <details class="pgg-festival-legacy"><summary>کدهای روزانه نسخه قبلی (برای حفظ سازگاری)</summary>
                    <label><span>هر خط: تاریخ | کد | توضیح</span><textarea dir="ltr" rows="3" name="<?php echo esc_attr($base.'[codes]'); ?>" placeholder="2026-11-15|EXAMPLE20|پیشنهاد یک‌روزه"><?php echo esc_textarea($item['codes']??''); ?></textarea></label>
                    <p>کدهای ثبت‌شده قبلی حذف نمی‌شوند. برای تعریف مبلغ و درگاه از بخش «پیشنهادهای روزانه» بالا استفاده کن.</p>
                </details>
            </div>
        </div>
        <?php return ob_get_clean();
    }
    public function admin_page() {
        if (!current_user_can('manage_options')) { return; }
        $items=$this->items();
        wp_enqueue_script('pgg-home-festivals-admin',plugins_url('../assets/festivals-admin.js',__FILE__),array(),PGG_Home_Builder::VERSION,true);
        ?>
        <div class="wrap pgg-festival-admin" dir="rtl" style="max-width:1220px">
            <h1>مدیریت جشنواره‌های پت گوگولی</h1>
            <?php
            $festival_total = count($items);
            $festival_enabled = 0;
            $festival_offer_total = 0;
            foreach ($items as $festival_overview_item) {
                if (!empty($festival_overview_item['enabled'])) ++$festival_enabled;
                $festival_offer_total += count((array)($festival_overview_item['offers'] ?? array()));
            }
            ?>
            <div class="pgg-festival-dashboard" aria-label="خلاصه جشنواره‌ها">
                <div><span>کل جشنواره‌ها</span><strong><?php echo esc_html(number_format_i18n($festival_total)); ?></strong></div>
                <div><span>فعال در تنظیمات</span><strong><?php echo esc_html(number_format_i18n($festival_enabled)); ?></strong></div>
                <div><span>پیشنهادها و کدها</span><strong><?php echo esc_html(number_format_i18n($festival_offer_total)); ?></strong></div>
                <div class="pgg-festival-dashboard__actions"><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=pgg-home-builder')); ?>">تنظیمات صفحه اصلی</a><a class="button" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url(home_url('/جشنوارهها/')); ?>">مشاهده جشنواره‌ها</a></div>
            </div>
            <p class="pgg-festival-dashboard__hint">برای ویرایش سریع، نام جشنواره را جست‌وجو کن. دکمه «جمع‌کردن فرم» فقط نمایش را تغییر می‌دهد و اطلاعات حذف نمی‌شوند. پس از هر تغییر ذخیره کن.</p>
            <?php
            $utm_installed = function_exists('pgg_utm_tracker_contract') && function_exists('pgg_utm_public_campaign_registry');
            $native_registered = has_filter('pgg_utm_public_campaign_registry', array($this, 'utm_public_registry')) !== false;
            $utm_registry = $utm_installed ? pgg_utm_public_campaign_registry() : array();
            $utm_accepted = array();
            if (is_array($utm_registry)) foreach ($utm_registry as $public_id => $campaign) {
                if (is_string($public_id) && preg_match('/^hb_[a-f0-9]{16}$/D', $public_id) && is_array($campaign)) {
                    $utm_accepted[$public_id] = $campaign;
                }
            }
            ?>
            <div style="margin:14px 0;padding:15px 18px;border:1px solid #d8e7e0;border-radius:14px;background:#f6fbf8;line-height:1.9">
                <strong>🔗 اتصال واقعی Home Builder به UTM Tracker</strong>
                <div style="display:flex;flex-wrap:wrap;gap:9px;margin:9px 0">
                    <span style="background:#fff;border-radius:8px;padding:4px 11px;border:1px solid #d8e7e0">UTM: <strong><?php echo $utm_installed ? 'شناسایی شد' : 'در این محیط فعال نیست'; ?></strong></span>
                    <span style="background:#fff;border-radius:8px;padding:4px 11px;border:1px solid #d8e7e0">Provider بومی: <strong><?php echo $native_registered ? 'ثبت شده' : 'ثبت نشده'; ?></strong></span>
                    <span style="background:#fff;border-radius:8px;padding:4px 11px;border:1px solid #d8e7e0">تأییدشده و فعال: <strong><?php echo esc_html(number_format_i18n(count($this->utm_public_items()))); ?></strong></span>
                    <span style="background:#fff;border-radius:8px;padding:4px 11px;border:1px solid #d8e7e0">پذیرفته‌شده توسط UTM: <strong><?php echo $utm_installed ? esc_html(number_format_i18n(count($utm_accepted))) : '—'; ?></strong></span>
                </div>
                <p style="margin:5px 0 0;color:#53655c">انتشار هر جشنواره نیازمند تأیید مستقل و اعتبار زمانی است. ثبت رویدادهای بازدیدکنندگان فقط پس از آزمایش در Stage قابل تأیید است؛ وجود Provider به‌تنهایی اثبات ثبت نمایش یا کلیک نیست.</p>
                <?php if ($utm_installed): ?><a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page=pgg-home-utm-bridge')); ?>">مشاهده عیب‌یابی در UTM</a><?php endif; ?>
            </div>
            <details style="margin:10px 0 18px;padding:10px 12px;background:#fff;border:1px solid #e4e6e8;border-radius:10px"><summary style="cursor:pointer;font-weight:700">مشاهده JSON عمومی پذیرفته‌شده (فقط مدیر)</summary><pre dir="ltr" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:280px;overflow:auto"><?php echo esc_html(wp_json_encode($utm_installed ? array_values($utm_accepted) : $this->utm_public_registry(array()), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); ?></pre><p class="description">خروجی فقط شامل اطلاعات عمومی است؛ کد تخفیف، اطلاعات مشتری و پیشنهادهای خصوصی در آن قرار ندارند.</p></details>
            <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p>اطلاعات جشنواره‌ها و تخفیف‌های روزانه ذخیره شد.</p></div><?php endif; ?>
            <p>شورت‌کد Elementor: <code dir="ltr">[pgg_festivals]</code> و <code dir="ltr">[pgg_today_codes]</code> برای نمایش کدهای فعال روز. برای بلک‌فرایدی، شب یلدا، کریسمس، شب عید یا مناسبت دلخواه، یک جشنواره اضافه کن و تاریخ و پیشنهادهای مربوط به هر درگاه را جداگانه ثبت کن.</p>
            <div class="pgg-festival-admin-toolbar"><label for="pgg-festival-admin-search">جست‌وجو در جشنواره‌ها</label><input id="pgg-festival-admin-search" type="search" data-pgg-admin-search placeholder="نام جشنواره یا مناسبت…" autocomplete="off"><label for="pgg-festival-admin-state">نمایش</label><select id="pgg-festival-admin-state" data-pgg-admin-state><option value="all">همه جشنواره‌ها</option><option value="enabled">فقط فعال‌ها</option><option value="disabled">فقط غیرفعال‌ها</option></select><span data-pgg-admin-count aria-live="polite"></span></div>
            <style>
             .pgg-festival-quick-panel{margin:20px 0 14px;padding:18px 20px;border-radius:18px;border:1px solid #edd4a3;background:linear-gradient(120deg,#fff8e9,#fff);box-shadow:0 6px 18px #00000008}.pgg-festival-quick-panel h2{margin:0 0 8px;font-size:18px}.pgg-festival-quick-panel p{margin:8px 0;line-height:1.9}.pgg-festival-quick-actions{display:flex;flex-wrap:wrap;gap:10px;margin:14px 0}.pgg-festival-quick-actions .button{min-height:40px;border-radius:9px}.pgg-festival-quick-message:not(:empty){margin:12px 0;padding:10px;border-radius:10px;background:#effaf0;border:1px solid #bde3c3;font-weight:600}.pgg-festival-daily-toggle{padding:10px 12px;border-radius:10px;background:#fff9e9}.pgg-festival-admin-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;border-radius:14px;padding:13px;background:#fff5df;border:1px solid #e9d29f;margin-top:20px}.pgg-festival-admin-toolbar input{width:260px;max-width:100%}.pgg-festival-admin-toolbar [data-pgg-admin-count]{font-weight:700;color:#795316}.pgg-festival-row-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px}.pgg-festival-admin-row[hidden]{display:none!important}
             .pgg-festival-admin-row{border:1px solid #dfd9c9;background:#fff;border-radius:16px;padding:20px;margin:18px 0;box-shadow:0 8px 22px #00000009}
             .pgg-festival-admin-head,.pgg-festival-offer-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:15px}
             .pgg-festival-admin-fields,.pgg-festival-offer-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
             .pgg-festival-admin-fields label,.pgg-festival-offer-fields label{display:grid;gap:6px;font-weight:600}
             .pgg-festival-admin-fields input:not([type=checkbox]),.pgg-festival-admin-fields select,.pgg-festival-admin-fields textarea,.pgg-festival-offer-fields input:not([type=checkbox]),.pgg-festival-offer-fields select,.pgg-festival-offer-fields textarea{width:100%;max-width:100%;box-sizing:border-box}
             .pgg-festival-admin-fields .wide,.pgg-festival-offer-fields .wide{grid-column:1/-1}
             .pgg-festival-toggle{display:flex!important;align-items:center;gap:8px}.pgg-festival-admin-offers{background:#fffbf3;border:1px solid #f3dfb8;border-radius:14px;padding:15px;margin-top:19px}
             .pgg-festival-admin-offers>h3{margin:0 0 8px}.pgg-festival-admin-offers>p{color:#695e4e}
             .pgg-festival-offer-row{border:1px solid #e7ddc9;border-radius:14px;padding:17px;margin:12px 0;background:#fff}
             .pgg-festival-offer-head strong{color:#614626}.pgg-festival-legacy{margin:14px 0 0;padding:10px;border:1px dashed #dfca9e;border-radius:9px}
             .pgg-festival-legacy textarea{width:100%;box-sizing:border-box}.pgg-festival-presets{background:#f8fbff;border:1px solid #cddfed;border-radius:12px;padding:14px;display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin-top:15px}
             .pgg-festival-dashboard{display:grid;grid-template-columns:repeat(3,minmax(0,1fr)) minmax(180px,1.4fr);gap:10px;margin:14px 0 10px}
             .pgg-festival-dashboard>div{display:flex;flex-direction:column;justify-content:center;gap:5px;border:1px solid #eadfc9;border-radius:14px;padding:13px;background:#fff}
             .pgg-festival-dashboard>div>span{color:#756d62;font-size:12px}.pgg-festival-dashboard>div>strong{font-size:23px;color:#59401c}
             .pgg-festival-dashboard__actions{display:flex!important;flex-direction:row!important;flex-wrap:wrap;align-items:center;gap:7px}
             .pgg-festival-dashboard__actions .button{min-height:36px;white-space:normal}
             .pgg-festival-dashboard__hint{color:#786e62;margin:5px 0 14px;line-height:1.8}
             .pgg-festival-admin .pgg-festival-inline-title{display:inline-block;font-size:12px;font-weight:650;color:#76614b;max-width:320px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:middle}
             .pgg-festival-admin-row.is-collapsed>.pgg-festival-admin-fields,.pgg-festival-admin-row.is-collapsed>.pgg-festival-admin-offers{display:none!important}
             .pgg-festival-admin-row.is-collapsed{padding-block:14px}.pgg-festival-admin-row.is-collapsed .pgg-festival-admin-head{margin-bottom:0}
             .pgg-festival-admin .pgg-festival-admin-toolbar{position:sticky;top:32px;z-index:20;box-shadow:0 5px 18px rgba(50,37,18,.08)}
             .pgg-festival-admin .pgg-festival-admin-row:focus-within{border-color:#e6bb66}
             .pgg-festival-admin .pgg-festival-savebar{position:sticky;bottom:10px;z-index:21;padding:12px 15px;border-radius:13px;border:1px solid #d9c5a2;background:#fffdf8;box-shadow:0 8px 28px rgba(45,32,13,.12);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
             .pgg-festival-admin .pgg-festival-savebar p.submit{padding:0;margin:0}
             .pgg-festival-admin .pgg-festival-savebar .button-primary{min-height:43px;background:#e5aa36;border-color:#d49c29;color:#281e0e;font-weight:800;border-radius:10px}
             @media(max-width:1040px){.pgg-festival-dashboard{grid-template-columns:repeat(3,minmax(0,1fr))}.pgg-festival-dashboard__actions{grid-column:1/-1}}
             @media(max-width:780px){.pgg-festival-dashboard{grid-template-columns:repeat(3,minmax(0,1fr))}.pgg-festival-dashboard>div{padding:9px}.pgg-festival-dashboard__actions{grid-column:1/-1}.pgg-festival-admin .pgg-festival-admin-toolbar{top:45px}.pgg-festival-admin .pgg-festival-admin-head{align-items:flex-start;flex-wrap:wrap}.pgg-festival-admin .pgg-festival-inline-title{max-width:200px}.pgg-festival-admin-fields,.pgg-festival-offer-fields{grid-template-columns:1fr}.pgg-festival-admin-toolbar input{width:100%}.pgg-festival-admin-toolbar select{max-width:100%}.pgg-festival-row-actions{justify-content:flex-start}}
            </style>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="pgg_festivals_save"><?php wp_nonce_field('pgg_festivals_save'); ?>
                <div data-pgg-festival-rows data-pgg-server-date="<?php echo esc_attr(current_time('Y-m-d')); ?>"><?php foreach($items as $i=>$item) { echo $this->admin_row($item,$i); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                <div class="pgg-festival-presets"><strong>افزودن جشنواره مناسبتی:</strong>
                    <select data-pgg-preset><option value="general">جشنواره دلخواه</option><option value="black-friday">🖤 بلک‌فرایدی</option><option value="yalda">🍉 شب یلدا</option><option value="christmas">🎄 کریسمس</option><option value="nowruz">🌸 نوروز / شب عید</option><option value="eid">🌙 مناسبت عید</option></select>
                    <button type="button" class="button button-secondary" data-pgg-add-festival>+ افزودن جشنواره از قالب</button>
                </div>
                <div class="pgg-festival-savebar"><span>تغییرات فقط پس از ذخیره اعمال می‌شوند.</span><?php submit_button('ذخیره همه جشنواره‌ها و تخفیف‌ها'); ?></div>
            </form>
            <template id="pgg-festival-new-template"><?php echo $this->admin_row(array('title'=>'','description'=>'','url'=>'','icon'=>'🎁','start'=>'','end'=>'','codes'=>'','enabled'=>0,'tone'=>'amber','image'=>'','occasion'=>'general','offers'=>array()),'__INDEX__'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></template>
            <template id="pgg-festival-new-offer-template"><?php echo $this->admin_offer_row(array('title'=>'','channel'=>'site','kind'=>'fixed','enabled'=>1),'__INDEX__','__OFFER__'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></template>
        </div>
        <?php
    }
    private function effective_range($item) {
        $start=$this->date($item['start']??'');$end=$this->date($item['end']??'');
        if ($start && $end && $start<=$end) { return array($start,$end); }
        // When the overall dates are omitted, derive them from enabled scheduled offers.
        // Do not use disabled/draft offers or arbitrary calendar dates.
        if ($start || $end) { return array('',''); }
        $starts=array();$ends=array();
        foreach((array)($item['offers']??array()) as $offer) {
            if (empty($offer['enabled'])) { continue; }
            $from=$this->date($offer['start']??'');$to=$this->date($offer['end']??'');
            if ($from && $to && $from<=$to) { $starts[]=$from;$ends[]=$to; }
        }
        if ($starts && $ends) { return array(min($starts),max($ends)); }
        return array('','');
    }
    private function state($item,$today) {
        list($start,$end)=$this->effective_range($item);
        if (!$start || !$end) { return 'unscheduled'; }
        if ($today<$start) { return 'upcoming'; }
        if ($today>$end) { return 'ended'; }
        return 'active';
    }
    private function offer_is_now($offer,$today,$time) {
        if (empty($offer['enabled']) || empty($offer['start']) || empty($offer['end'])) { return false; }
        if ($today<$offer['start'] || $today>$offer['end']) { return false; }
        $start_time=$offer['start_time']??''; $end_time=$offer['end_time']??'';
        if ($today===$offer['start'] && $start_time!=='' && $time<$start_time) { return false; }
        if ($today===$offer['end'] && $end_time!=='' && $time>$end_time) { return false; }
        return true;
    }
    private function channel_label($offer) {
        $channels=$this->channel_names();
        $channel=$offer['channel']??'site';
        if ($channel==='other' && !empty($offer['channel_other'])) { return $offer['channel_other']; }
        return $channels[$channel]??$channels['other'];
    }
    private function discount_label($offer) {
        $kind=$offer['kind']??'custom';$value=absint($offer['value']??0);
        if ($kind==='fixed' && $value>0) { return number_format_i18n($value).' تومان تخفیف'; }
        if ($kind==='percent' && $value>0) { return number_format_i18n($value).'٪ تخفیف'; }
        if ($kind==='shipping') { return 'ارسال رایگان'; }
        return 'پیشنهاد ویژه';
    }
    private function active_codes($item,$today,$time) {
        if ($this->state($item,$today)!=='active') { return array(); }
        $out=array();
        foreach((array)($item['offers']??array()) as $offer) {
            if (!$this->offer_is_now($offer,$today,$time)) { continue; }
            $out[]=array(
                'code'=>$offer['code']??'', 'label'=>$offer['title']??'',
                'channel'=>$this->channel_label($offer),
                'channel_key'=>sanitize_key($offer['channel']??'site'),
                'discount'=>$this->discount_label($offer),
                'min_order'=>!empty($offer['min_order'])?number_format_i18n($offer['min_order']).' تومان حداقل خرید':'',
                'terms'=>$offer['terms']??'',
                'end_date'=>$offer['end']??'',
                'end_time'=>$offer['end_time']??'',
            );
        }
        foreach(explode("\n",(string)($item['codes']??'')) as $line) {
            $pieces=explode('|',$line,3);if(count($pieces)<2) { continue; }
            $dates=explode('..',$pieces[0],2);
            $from=$this->date($dates[0]);$to=$this->date($dates[1]??$dates[0]);
            if ($from && $to && $from<=$today && $to>=$today && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$/D',$pieces[1])) {
                $out[]=array('code'=>$pieces[1],'label'=>sanitize_text_field($pieces[2]??'کد ویژه امروز'),'channel'=>'طبق شرایط کد','channel_key'=>'','discount'=>'','min_order'=>'','terms'=>'','end_date'=>$to,'end_time'=>'23:59');
            }
        }
        return array_slice($out,0,30);
    }
    private function event_id($item) {
        $uid=is_scalar($item['uid']??'')?strtolower((string)($item['uid']??'')):'';
        if (preg_match('/^[a-f0-9]{16}$/D',$uid)) { return $uid; }
        return substr(hash('sha256',(string)($item['title']??'').'|'.(string)($item['url']??'')),0,16);
    }
    public function daily_codes() {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST') { wp_send_json_error(array('message'=>'روش نامعتبر'),405); }
        nocache_headers();
        $id=isset($_POST['festival']) && is_scalar($_POST['festival'])?sanitize_key(wp_unslash($_POST['festival'])):'';
        if (!preg_match('/^[a-f0-9]{16}$/D',$id)) { wp_send_json_error(array('message'=>'شناسه نامعتبر'),400); }
        $today=current_time('Y-m-d');$time=current_time('H:i');
        foreach($this->items() as $row) {
            if (empty($row['enabled']) || $this->event_id($row)!==$id) { continue; }
            wp_send_json_success(array('codes'=>$this->active_codes($row,$today,$time),'state'=>$this->state($row,$today),'date'=>$today,'time'=>$time));
        }
        wp_send_json_success(array('codes'=>array(),'state'=>'ended','date'=>$today,'time'=>$time));
    }
    /** Public, no-cache endpoint for currently active coupon codes across every enabled festival.
     * No draft, future, expired or disabled code is emitted, even for cached Elementor pages.
     * This endpoint never creates or validates coupons with third-party providers.
     */
    public function today_codes_ajax() {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            wp_send_json_error(array('message' => 'روش نامعتبر'), 405);
        }
        nocache_headers();
        $today=current_time('Y-m-d');
        $time=current_time('H:i');
        $all=array();$seen=array();
        foreach ($this->items() as $row) {
            if (empty($row['enabled'])) { continue; }
            foreach ($this->active_codes($row,$today,$time) as $offer) {
                $code=(string)($offer['code']??'');
                if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$/D',$code)) { continue; }
                $dedup=strtoupper($code);
                if (isset($seen[$dedup])) { continue; }
                $seen[$dedup]=true;
                $end_date=$this->date($offer['end_date']??'')?:$today;
                $end_time=$this->clock($offer['end_time']??'')?:'23:59';
                $ending=$end_date.' '.$end_time.':59';
                $until=$end_date===$today
                    ? ($end_time==='23:59' ? 'فقط تا ۱۲ امشب' : 'امروز تا ساعت '.$end_time)
                    : 'تا تاریخ '.$end_date.' ساعت '.$end_time;
                $url=(string)($row['url']??'');
                $url = PGG_Home_URL_Router::resolve($url);
                // Never accept a dangerous URL as a rendered link.
                $url=$url!==''?esc_url_raw($url):'';
                $all[]=array(
                    'code'=>$code,'label'=>sanitize_text_field($offer['label']??''),
                    'channel'=>sanitize_text_field($offer['channel']??''),
                    'channel_key'=>in_array((string)($offer['channel_key']??''),array_keys($this->channel_names()),true) ? (string)$offer['channel_key'] : '',
                    'discount'=>sanitize_text_field($offer['discount']??''),
                    'min_order'=>sanitize_text_field($offer['min_order']??''),
                    'terms'=>sanitize_text_field($offer['terms']??''),
                    'until'=>$until,
                    'expires_at'=>(new DateTimeImmutable($ending,wp_timezone()))->format(DateTimeInterface::ATOM),
                    'festival'=>sanitize_text_field($row['title']??''),
                    'url'=>$url,
                );
                if (count($all)>=12) { break 2; }
            }
        }
        wp_send_json_success(array('codes'=>$all,'date'=>$today,'time'=>$time));
    }
    /** Duplicate Elementor shortcode widgets must not produce duplicate coupon spotlights on one frontend page. */
    private function first_render_on_page($bucket) {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_preview()) { return true; }
        if (class_exists('\\Elementor\\Plugin')) {
            try { if (\Elementor\Plugin::$instance->editor->is_edit_mode()) { return true; } } catch (\Throwable $e) {}
        }
        $page = (int)get_queried_object_id();
        if ($bucket === 'festival') {
            if (isset($this->rendered_festival_pages[$page])) return false;
            $this->rendered_festival_pages[$page] = true;
        } else {
            if (isset($this->rendered_daily_pages[$page])) return false;
            $this->rendered_daily_pages[$page] = true;
        }
        return true;
    }
    /** Elementor-friendly coupon spotlight. Codes themselves are supplied only by uncached AJAX. */
    public function today_shortcode($atts=array()) {
        if (!$this->first_render_on_page('daily')) return '';
        $atts=is_array($atts)?$atts:array();
        $a=shortcode_atts(array('empty'=>'hide'),$atts,'pgg_today_codes');
        $hide_empty=$a['empty']!=='show';
        wp_enqueue_style('pgg-home-today-codes',plugins_url('../assets/today-codes.css',__FILE__),array(),PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-home-today-codes',plugins_url('../assets/today-codes.js',__FILE__),array(),PGG_Home_Builder::VERSION,true);
        wp_add_inline_script('pgg-home-today-codes', 'window.PGGTodayCodesConfig='.wp_json_encode(array(
            'endpoint'=>admin_url('admin-ajax.php'), 'action'=>'pgg_festivals_today_codes'
        )).';','before');
        ob_start(); ?>
        <section class="pgg-today-coupons" data-pgg-today-coupons data-pgg-hide-empty="<?php echo $hide_empty?'1':'0'; ?>" dir="rtl" aria-label="کدهای تخفیف امروز">
            <div class="pgg-today-coupons__head"><span class="pgg-today-coupons__eyebrow">🔥 کدهای تخفیف روز پت گوگولی</span><h2>پیشنهادهای ویژه امروز</h2><p>کدهای فعال مخصوص سایت و درگاه‌های همکار؛ تاریخ انقضا و شرایط هر کد را پیش از خرید بررسی کن.</p></div>
            <div class="pgg-today-coupons__status" data-pgg-today-status role="status" aria-live="polite">در حال بررسی کدهای امروز…</div>
            <div class="pgg-today-coupons__grid" data-pgg-today-host></div>
        </section>
        <?php return ob_get_clean();
    }
    /** Resolve only the actual product taxonomy/selection configured for this event. */
    private function product_scope($row) {
        $source=sanitize_key($row['product_source']??'auto');
        $term=sanitize_title($row['product_term']??'');
        if ($source==='none') return array('none','');
        if (in_array($source,array('tag','category'),true)) return array($source,$term);
        if (in_array($source,array('sale','all'),true)) return array($source,'');
        $url=(string)($row['url']??'');
        $path=wp_parse_url($url,PHP_URL_PATH);
        $path=is_string($path)?rawurldecode($path):'';
        if (preg_match('~/product-tag/([^/]+)/?~u',$path,$m)) return array('tag',sanitize_title($m[1]));
        if (preg_match('~/product-category/(?:[^/]+/)*([^/]+)/?~u',$path,$m)) return array('category',sanitize_title($m[1]));
        $title=(string)($row['title']??'');
        if (strpos($title,'شگفت')!==false || strpos($path,'شگفت')!==false) return array('amazing','');
        return array('none',''); // Never show unrelated shop items for unknown links.
    }
    /** Lightweight, read-only product preview, strictly filtered by real WooCommerce data. */
    private function festival_products($row,&$seen,$limit=4) {
        if (!function_exists('wc_get_products')) return array();
        list($source,$slug)=$this->product_scope($row);
        if ($source==='none') return array();
        if ($source==='amazing') {
            // Stay aligned with Home Builder's configured Amazing source (manual/category/tag/etc).
            $home=PGG_Home_Builder::instance();
            $cfg=$home->get_options()['sections']['amazing']??array();
            if (!is_array($cfg) || empty($cfg['source'])) return array();
            $cfg['count']=12;
            $result=array();
            foreach((array)$home->query_ids('amazing',$cfg,'newest') as $id) {
                $id=absint($id);
                if (!$id || isset($seen[$id])) continue;
                $product=wc_get_product($id);
                if (!$product || !$product->is_visible() || !$product->is_in_stock() || $product->get_stock_status()!=='instock') continue;
                $result[]=$product;$seen[$id]=true;
                if (count($result)>=$limit) break;
            }
            // Retired manual product IDs may leave the homepage's optional list empty.
            if ($result || ($cfg['source']??'')!=='manual') return $result;
            $source='sale';
        }
        $args=array('status'=>'publish','stock_status'=>'instock','limit'=>18,
            'orderby'=>'date','order'=>'DESC','exclude'=>array_keys($seen));
        if ($source==='tag' || $source==='category') {
            $taxonomy=$source==='tag'?'product_tag':'product_cat';
            if (!$slug || !get_term_by('slug',$slug,$taxonomy)) return array();
            $args[$source==='tag'?'tag':'category']=array($slug);
        } elseif ($source==='sale') { $args['on_sale']=true; }
        $result=array();
        foreach((array)wc_get_products($args) as $product) {
            if (!$product || !$product->is_visible() || !$product->is_in_stock() || $product->get_stock_status()!=='instock') continue;
            $id=(int)$product->get_id();
            if (isset($seen[$id])) continue;
            $result[]=$product;$seen[$id]=true;
            if (count($result)>=$limit) break;
        }
        return $result;
    }
    /** The festival hub is dedicated to daily coupons and seasonal events, not evergreen shop archives.
     * Preserve saved rows for admin editing, external integrations and other Home Builder sections.
     */
    private function is_legacy_shop_promo($row) {
        $title=is_scalar($row['title']??null)?(string)$row['title']:'';
        $normalized=preg_replace('/[\s\x{200C}\x{200D}]+/u','',$title);
        // Match only these specific old card titles: future seasonal campaigns are allowed
        // to link to /product-tag/bulk/ or other shop archives without being hidden.
        return in_array($normalized,array('کمپینگوگولی','پیشنهادهایشگفتانگیز','غذایخشکفلهایواقتصادی'),true);
    }
    /** Do not render a second festival card for a one-day offer already shown by
     * the live daily-coupon spotlight. Keep the saved row and public provider
     * entirely unchanged. Different or future offers remain in the festival list.
     */
    private function already_in_today_spotlight($row, $today, $time) {
        if (($row['state'] ?? '') !== 'active' || !empty($row['codes'])
            || !empty($row['occasion']) && ($row['occasion'] !== 'general')
            || strpos((string)($row['title'] ?? ''), 'روزانه') === false) { return false; }
        $offers=(array)($row['offers'] ?? array());
        if (!$offers) { return false; }
        foreach ($offers as $offer) {
            if (!is_array($offer) || empty($offer['daily']) || empty($offer['code'])
                || ($offer['start'] ?? '') !== $today || ($offer['end'] ?? '') !== $today
                || !$this->offer_is_now($offer,$today,$time)) { return false; }
        }
        return true;
    }
    public function shortcode($atts=array()) {
        if (!$this->first_render_on_page('festival')) return '';
        $items=array();$today=current_time('Y-m-d');
        foreach($this->items() as $row) {
            if (empty($row['enabled']) || $this->is_legacy_shop_promo($row)) { continue; }
            $row['state']=$this->state($row,$today);
            $row['uid']=$this->event_id($row);
            $items[]=$row;
        }
        $rank=array('active'=>0,'upcoming'=>1,'unscheduled'=>2,'ended'=>3);
        usort($items,static function($a,$b) use($rank) {
            $order=($rank[$a['state']]??4)<=>($rank[$b['state']]??4);
            return $order!==0?$order:strcmp((string)($a['start']??''),(string)($b['start']??''));
        });
        $other_items = array();
        foreach ($items as $entry) {
            if (!$this->already_in_today_spotlight($entry, $today, current_time('H:i'))) {
                $other_items[] = $entry;
            }
        }
        $items = $other_items;
        wp_enqueue_style('pgg-home-front');wp_enqueue_style('pgg-home-shop');
        wp_enqueue_style('pgg-home-landing',plugins_url('../assets/landings.css',__FILE__),array('pgg-home-front'),PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-home-festivals',plugins_url('../assets/festivals.js',__FILE__),array(),PGG_Home_Builder::VERSION,true);
        wp_enqueue_style('pgg-home-festivals-refresh',plugins_url('../assets/festivals-refresh.css',__FILE__),array('pgg-home-landing'),PGG_Home_Builder::VERSION);
        // A scoped final layer keeps festival styles predictable with Woodmart/Perfmatters.
        wp_enqueue_style('pgg-home-festivals-clean',plugins_url('../assets/festivals-clean.css',__FILE__),array('pgg-home-festivals-refresh','pgg-home-today-codes'),PGG_Home_Builder::VERSION);
        wp_enqueue_script('pgg-home-landing-promos',plugins_url('../assets/landing-promos.js',__FILE__),array(),PGG_Home_Builder::VERSION,true);
        $home=PGG_Home_Builder::instance();
        $home->mark_card_catalog_rendered();
        $home->enqueue_card_assets();
        $seen_product_ids=array();
        wp_add_inline_script('pgg-home-festivals','window.PGGFestivalCodes = '.wp_json_encode(array('endpoint'=>admin_url('admin-ajax.php'),'action'=>'pgg_festivals_daily_codes')).';','before');
        $utm_ids = array();
        foreach ($this->utm_public_items() as $entry) {
            if (preg_match('/^pggfest_([a-f0-9]{16})$/D', (string)($entry['id'] ?? ''), $matches)) {
                $utm_ids[$matches[1]] = 'hb_' . $matches[1];
            }
        }
        $group_labels=array('active'=>'جشنواره‌های در حال اجرا','upcoming'=>'جشنواره‌های پیش رو','unscheduled'=>'در حال آماده‌سازی','ended'=>'جشنواره‌های پایان‌یافته');
        $status_labels=array('active'=>'در حال اجرا','upcoming'=>'به‌زودی','unscheduled'=>'در انتظار زمان‌بندی','ended'=>'پایان‌یافته');
        ob_start(); ?>
        <section class="pgg-home pgg-shop pgg-festivals pgg-festivals--premium pgg-festivals--streamlined pgg-home--mobile-2" dir="rtl" aria-label="جشنواره‌های پت گوگولی">
            <div class="pgg-home__wrap">
                <header class="pgg-shop__hero pgg-festivals__hero"><div><span class="pgg-shop__eyebrow">🐾 تخفیف‌های منتخب فروشگاه</span><h1>جشنواره‌های پت گوگولی</h1><p>تخفیف‌های امروز و پیشنهادهای ویژه برای خرید پتت</p></div><span class="pgg-festivals__hero-icon" aria-hidden="true">🎁</span></header>
                <?php echo $this->today_shortcode(array('empty'=>'hide')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if($items): ?>
                <?php if(count($items)>3): ?>
                <div class="pgg-festivals__filters" role="search" aria-label="پیدا کردن جشنواره و تخفیف">
                    <label>جست‌وجوی جشنواره<input type="search" data-pgg-festival-search placeholder="نام جشنواره، مناسبت…" autocomplete="off"></label>
                    <label>وضعیت<select data-pgg-festival-state><option value="all">همه جشنواره‌ها</option><option value="active">در حال اجرا</option><option value="upcoming">پیش رو</option><option value="unscheduled">در حال آماده‌سازی</option><option value="ended">پایان‌یافته</option></select></label>
                    <label>روش پرداخت<select data-pgg-festival-channel><option value="all">تمام درگاه‌ها و سایت</option><?php foreach($this->channel_names() as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                    <span class="pgg-festivals__filter-count" data-pgg-festival-count aria-live="polite"></span>
                </div>
                <p class="pgg-festivals__filter-empty" data-pgg-festival-empty hidden>جشنواره‌ای مطابق فیلتر انتخابی پیدا نشد؛ فیلترها را تغییر بده.</p>
                <nav class="pgg-festivals__jump" aria-label="دسترسی سریع به جشنواره‌ها">
                    <?php foreach($group_labels as $state=>$label): $count=count(array_filter($items,static function($row) use($state){return $row['state']===$state;}));if(!$count)continue; ?><a href="#pgg-festivals-<?php echo esc_attr($state); ?>"><?php echo esc_html($label); ?><span><?php echo esc_html(number_format_i18n($count)); ?></span></a><?php endforeach; ?>
                </nav>
                <?php endif; ?>
                <?php foreach($group_labels as $state=>$group): $filtered=array_values(array_filter($items,static function($row) use($state){return $row['state']===$state;}));if(!$filtered)continue; ?>
                <div class="pgg-festivals__group" id="pgg-festivals-<?php echo esc_attr($state); ?>" data-pgg-festival-group>
                    <div class="pgg-festivals__group-title"><h2><?php echo esc_html($group); ?></h2><span><?php echo esc_html(number_format_i18n(count($filtered))); ?> جشنواره</span></div>
                    <div class="pgg-festivals__list">
                    <?php foreach($filtered as $row):
                        $url=isset($row['url'])&&is_string($row['url'])?$row['url']:'';
                        $url = PGG_Home_URL_Router::resolve($url);
                        $tone=in_array($row['tone']??'',array('amber','rose','green','violet'),true)?$row['tone']:'amber';
                        $occasion=sanitize_key($row['occasion']??'general');if(!isset($this->occasion_names()[$occasion])){$occasion='general';}
                        $offers=array_values(array_filter((array)($row['offers']??array()),function($offer){return !empty($offer['enabled']);}));
                        $legacy=array_filter(explode("\n",(string)($row['codes']??'')));
                        $image=isset($row['image'])?esc_url(PGG_Home_URL_Router::resolve((string)$row['image'])):'';
                        list($event_start,$event_end)=$this->effective_range($row);
                        $visible_channels=array();
                        foreach($offers as $offer){$ch=sanitize_key($offer['channel']??'site');if($ch!==''){$visible_channels[$ch]=true;}}
                        $products=$this->festival_products($row,$seen_product_ids,4);
                        $row_utm_id = $state === 'active' ? ($utm_ids[(string)($row['uid'] ?? '')] ?? '') : '';
                    ?>
                        <article class="pgg-festivals__card pgg-festivals__card--<?php echo esc_attr($tone); ?> pgg-festivals__card--<?php echo esc_attr($state); ?> pgg-festivals__card--occasion-<?php echo esc_attr($occasion); ?>" data-pgg-festival-card data-pgg-festival-title="<?php echo esc_attr($row['title'].' '.($row['description']??'').' '.$this->occasion_names()[$occasion]); ?>" data-pgg-festival-state="<?php echo esc_attr($state); ?>" data-pgg-festival-channels="<?php echo esc_attr(implode(',',array_keys($visible_channels))); ?>" aria-label="<?php echo esc_attr($row['title']); ?>">
                            <div class="pgg-festivals__art" <?php if($image): ?>style="--pgg-festivals-image:url('<?php echo esc_attr($image); ?>')"<?php endif; ?>><span aria-hidden="true"><?php echo esc_html($row['icon']?:'🐾'); ?></span></div>
                            <div class="pgg-festivals__body">
                                <div class="pgg-festivals__top" <?php if ($row_utm_id): ?>data-pgg-campaign-id="<?php echo esc_attr($row_utm_id); ?>" data-pgg-placement="home_campaign" data-pgg-track-impression="1"<?php endif; ?>><span class="pgg-festivals__status"><?php echo esc_html($status_labels[$state]); ?></span><span class="pgg-festivals__time">📅 <?php echo $event_start ? esc_html($event_start . (($event_end && $event_end !== $event_start) ? ' تا '.$event_end : '')) : 'زمان‌بندی نشده'; ?></span></div>
                                <h3><?php echo esc_html($row['title']); ?></h3>
                                <?php
                                // A daily code belongs in the single live coupon spotlight, not a repeated description.
                                $show_description = !empty($row['description']);
                                if ($show_description && in_array($state, array('active', 'upcoming'), true)) {
                                    foreach ($offers as $offer) {
                                        $code_text = (string)($offer['code'] ?? '');
                                        if ($code_text !== '' && stripos((string)$row['description'], $code_text) !== false) {
                                            $show_description = false; break;
                                        }
                                    }
                                }
                                ?>
                                <?php if($show_description): ?><p><?php echo esc_html($row['description']); ?></p><?php endif; ?>
                                <?php if($offers||$legacy): ?>
                                <details class="pgg-festivals__daily">
                                    <summary>مشاهده شرایط و زمان‌بندی</summary>
                                    <div class="pgg-festivals__schedule-content">
                                    <div class="pgg-festivals__offer-schedule">
                                    <?php foreach(array_slice($offers,0,16) as $offer): ?>
                                        <div class="pgg-festivals__offer-item" data-pgg-festival-offer-channel="<?php echo esc_attr(sanitize_key($offer['channel']??'site')); ?>">
                                            <span class="pgg-festivals__offer-channel"><?php echo esc_html($this->channel_label($offer)); ?></span>
                                            <span class="pgg-festivals__offer-title"><?php echo esc_html($offer['title']); ?></span>
                                            <span class="pgg-festivals__offer-amount"><?php echo esc_html($this->discount_label($offer)); ?></span>
                                            <small>📅 <?php echo esc_html($offer['start']); ?><?php if($offer['end']!==$offer['start'])echo ' تا '.esc_html($offer['end']); ?><?php if(!empty($offer['start_time'])||!empty($offer['end_time']))echo ' · '.esc_html(($offer['start_time']?:'00:00').' تا '.($offer['end_time']?:'23:59')); ?></small>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php foreach(array_slice($legacy,0,5) as $line): $parts=explode('|',$line,3);if(count($parts)<2)continue; ?><span class="pgg-festivals__legacy-schedule">📆 <?php echo esc_html(str_replace('..',' تا ',$parts[0])); ?><?php if(!empty($parts[2]))echo ' · '.esc_html($parts[2]); ?></span><?php endforeach; ?>
                                    </div>
                                    </div>
                                    
                                </details>
                                <?php endif; ?>
                                <?php if($url): ?><a class="pgg-festivals__cta" href="<?php echo esc_url($url); ?>" <?php if ($row_utm_id): ?>data-pgg-campaign-id="<?php echo esc_attr($row_utm_id); ?>" data-pgg-placement="home_campaign"<?php endif; ?>><?php echo $state==='ended'?'مشاهده صفحه جشنواره':'مشاهده محصولات و پیشنهادها'; ?> <span aria-hidden="true">←</span></a><?php endif; ?>
                            </div>
                            <?php if($products): ?>
                            <details class="pgg-festivals__products pgg-festivals__product-details" aria-label="محصولات موجود <?php echo esc_attr($row['title']); ?>">
                                <summary>🐾 مشاهده کالاهای این جشنواره</summary>
                                <div class="pgg-festivals__products-head"><div><span>محصولات موجود</span><h4>انتخاب‌های این جشنواره</h4></div><?php if($url): ?><a href="<?php echo esc_url($url); ?>">مشاهده همه محصولات ←</a><?php endif; ?></div>
                                <div class="pgg-home__product-grid">
                                    <?php foreach($products as $product) { $home->product_card($product,true); } ?>
                                </div>
                            </details>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
                
            </div>
        </section>
        <?php return ob_get_clean();
    }
}
