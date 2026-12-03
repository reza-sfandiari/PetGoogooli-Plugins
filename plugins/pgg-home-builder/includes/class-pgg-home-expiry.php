<?php
if (!defined('ABSPATH')) exit;
final class PGG_Home_Expiry {
    public static function boot() {
        add_action('woocommerce_before_shop_loop_item_title', array(__CLASS__, 'loop_badge'), 11);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'));
    }
    public static function assets() {
        wp_enqueue_style('pgg-home-expiry', plugins_url('assets/expiry.css', dirname(__DIR__).'/pgg-home-builder.php'), array(), PGG_Home_Builder::VERSION);
    }
    public static function loop_badge() {
        global $product;
        echo self::badge($product);
    }
    public static function dates($product) {
        if (!$product) return array();
        $values = array();
        $terms = taxonomy_exists('pa_expired') ? get_the_terms($product->get_id(), 'pa_expired') : false;
        if (is_array($terms)) foreach ($terms as $term) {
            $values[] = $term->slug;
            if (isset($term->name)) $values[] = $term->name;
        }
        // Imports may store the displayed Persian attribute under another taxonomy
        // or as a local product attribute instead of pa_expired.
        if (method_exists($product, 'get_attributes')) foreach ($product->get_attributes() as $attribute) {
            if (!is_object($attribute) || !method_exists($attribute, 'get_name')) continue;
            $name = $attribute->get_name();
            $label = function_exists('wc_attribute_label') ? wc_attribute_label($name, $product) : $name;
            if (!preg_match('/expir|best.?before|انقضا|انقضاء|تاریخ.*مصرف/iu', urldecode($name).' '.$label)) continue;
            if ($attribute->is_taxonomy()) {
                $attribute_terms = get_the_terms($product->get_id(), $name);
                if (is_array($attribute_terms)) foreach ($attribute_terms as $term) {
                    $values[] = $term->name; $values[] = $term->slug;
                }
            } else $values = array_merge($values, (array)$attribute->get_options());
        }
        $dates = array();
        foreach ($values as $value) {
            $value = strtr(urldecode((string)$value), array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'));
            foreach (preg_split('/[,،|]+/u', $value) as $date) {
                if (preg_match('/^(20\d{2})\s*[-\/]\s*(0?[1-9]|1[0-2])(?:\s*[-\/]\s*(0?[1-9]|[12]\d|3[01]))?$/D', trim($date), $m)) {
                    if (isset($m[3]) && !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) continue;
                    $dates[] = sprintf('%04d-%02d', $m[1], $m[2]).(isset($m[3]) ? sprintf('-%02d', $m[3]) : '');
                }
            }
        }
        $dates = array_values(array_unique($dates)); sort($dates);
        return $dates;
    }
    public static function status($date, $today) {
        $months = ((int)substr($date,0,4)-(int)substr($today,0,4))*12
            + (int)substr($date,5,2)-(int)substr($today,5,2);
        if ($months < 0 || (strlen($date) === 10 && strcmp($date,$today) < 0)) return 'expired';
        return $months <= 3 ? 'near' : 'later';
    }
    public static function badge($product) {
        $dates = self::dates($product);
        if (!$dates) return '';
        // Multiple batches/variations must not be presented as one guaranteed date.
        $label = count($dates) > 1 ? 'تاریخ‌های انقضاء' : 'تاریخ انقضاء';
        $status = self::status($dates[0], wp_date('Y-m-d'));
        $messages = array('expired'=>'تاریخ گذشته؛ پیش از خرید بررسی کنید', 'near'=>'نزدیک انقضا؛ ماه جاری تا سه ماه آینده', 'later'=>'بیش از سه ماه تا ماه انقضا');
        $description = $label.': '.implode(' / ', $dates).' — '.$messages[$status];
        return '<span role="img" class="pgg-expiry-badge pgg-expiry-badge--'.$status.'" title="'.esc_attr($description).'" aria-label="'.esc_attr($description).'"><bdi dir="ltr" aria-hidden="true">'.esc_html(implode(' / ', $dates)).'</bdi></span>';
    }
}
