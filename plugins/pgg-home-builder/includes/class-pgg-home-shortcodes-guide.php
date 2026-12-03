<?php
/** Complete, copyable list of Home Builder shortcodes; admin-only output. */
if (!defined('ABSPATH')) exit;
final class PGG_Home_Shortcodes_Guide {
    public static function groups() {
        // Each entry is [registered shortcode name, Persian display label, example].
        // Aliases are included but need not all be placed on the same page.
        return array(
            'صفحات اصلی و محتوایی' => array(
                array('pgg_home','صفحه اصلی گوگولی','[pgg_home]'),
                array('pgg_blog','مجله و وبلاگ جدید','[pgg_blog per_page="9"]'),
                array('pgg_home_faq','پرسش‌های متداول','[pgg_home_faq]'),
                array('pgg_home_location','اطلاعات و مسیر فروشگاه','[pgg_home_location]'),
                array('pgg_home_categories','بخش دسته‌بندی‌های صفحه اصلی','[pgg_home_categories]'),
                array('pgg_categories','فهرست درختی دسته‌بندی‌ها','[pgg_categories]'),
                array('pgg_brands','دایرکتوری برندها','[pgg_brands]'),
            ),
            'فروشگاه، محصول و سبد' => array(
                array('pgg_shop','فروشگاه هوشمند','[pgg_shop per_page="12"]'),
                array('pgg_product','صفحه اختصاصی محصول','[pgg_product id="123"]'),
                array('pgg_cart_modern','سبد خرید مدرن','[pgg_cart_modern]'),
                array('pgg_bulk','محصولات فله‌ای','[pgg_bulk]'),
                array('pgg_tag_shop','فروشگاه بر اساس برچسب','[pgg_tag_shop tag="bulk"]'),
                array('pgg_campaign','فهرست محصولات کمپین','[pgg_campaign]'),
                array('pet_googooli_landing','لندینگ پویای قبلی','[pet_googooli_landing]'),
                array('pgg_discovery','شروع خرید تعاملی','[pgg_discovery]'),
                array('pgg_dynamic_iframe','نام جایگزین شروع تعاملی','[pgg_dynamic_iframe]'),
            ),
            'جشنواره، پیشنهاد و تخفیف' => array(
                array('pgg_amazing','پیشنهادهای شگفت‌انگیز','[pgg_amazing count="12"]'),
                array('pgg_amazing_shop','فروشگاه شگفت‌انگیز','[pgg_amazing_shop]'),
                array('pgg_festivals','جشنواره‌های فعال','[pgg_festivals]'),
                array('pgg_today_codes','کدهای تخفیف امروز','[pgg_today_codes]'),
            ),
            'هدر و اجزای جداگانه' => array(
                array('pgg_header','هدر کامل','[pgg_header]'),
                array('pgg_header_logo','لوگو','[pgg_header_logo]'),
                array('pgg_header_menu','منوی اصلی','[pgg_header_menu]'),
                array('pgg_header_categories','منوی دسته‌ها','[pgg_header_categories]'),
                array('pgg_header_dog','بخش سگ','[pgg_header_dog]'),
                array('pgg_header_cat','بخش گربه','[pgg_header_cat]'),
                array('pgg_header_search','جست‌وجوی هدر','[pgg_header_search]'),
                array('pgg_header_cart','سبد هدر','[pgg_header_cart]'),
                array('pgg_header_account','حساب کاربری','[pgg_header_account]'),
                array('pgg_header_wishlist','علاقه‌مندی‌ها','[pgg_header_wishlist]'),
                array('pgg_header_compare','مقایسه','[pgg_header_compare]'),
                array('pgg_header_mobile','هدر موبایل','[pgg_header_mobile]'),
            ),
            'نشان‌های پرداخت' => array(
                array('digipay_badge','نشان پرداخت (سازگاری)','[digipay_badge]'),
                array('petgoogooli-bnpl-badge','نشان اقساطی','[petgoogooli-bnpl-badge]'),
                array('petgoogooli_bnpl_badge','نام جایگزین نشان اقساطی','[petgoogooli_bnpl_badge]'),
                array('digipay_badge_list','نشان‌های پرداخت فهرستی','[digipay_badge_list]'),
                array('petgoogooli-bnpl-badge-list','نشان‌های اقساطی فهرستی','[petgoogooli-bnpl-badge-list]'),
                array('petgoogooli_bnpl_badge_list','نام جایگزین نشان فهرستی','[petgoogooli_bnpl_badge_list]'),
            ),
        );
    }
    public static function render() {
        if (!current_user_can('manage_options')) return;
        $groups = self::groups();
        $count=0;
        foreach ($groups as $items) $count+=count($items);
        ?>
        <div class="pgg-admin-box pgg-admin-shortcodes-guide" data-pgg-group="shortcodes">
          <h2>راهنمای همه شورت‌کدهای Home Builder</h2>
          <p class="pgg-admin-help">در این نسخه <?php echo esc_html(number_format_i18n($count)); ?> شورت‌کد و نام جایگزین ثبت شده است. وضعیت «ثبت‌شده» یعنی کد در وردپرس شناسایی می‌شود؛ نه اینکه لازم باشد همه آن‌ها را هم‌زمان در یک صفحه قرار بدهی. روی هر کارت کلیک کن تا شورت‌کد کپی شود.</p>
          <p class="pgg-admin-guide-hint">برای بازطراحی وبلاگ: <code dir="ltr">[pgg_blog per_page="9"]</code> را در ویجت Shortcode برگه وبلاگ قرار بده. اگر صفحه در «تنظیمات ← خواندن» به‌عنوان برگه نوشته‌ها ثبت شده، از گزینه «جایگزینی آرشیو نوشته‌ها» در تنظیمات همین پنل استفاده کن.</p>
          <div class="pgg-admin-shortcodes-groups">
          <?php foreach ($groups as $heading=>$items): ?>
            <section class="pgg-admin-shortcode-group" aria-label="<?php echo esc_attr($heading); ?>">
              <h3><?php echo esc_html($heading); ?></h3>
              <div class="pgg-admin-shortcode-cards">
              <?php foreach ($items as $item): ?>
                <button type="button" class="pgg-admin-shortcode-card" data-pgg-copy="<?php echo esc_attr($item[2]); ?>" aria-label="کپی <?php echo esc_attr($item[1]); ?>">
                  <span class="pgg-admin-shortcode-card__name"><?php echo esc_html($item[1]); ?></span>
                  <code dir="ltr"><?php echo esc_html($item[2]); ?></code>
                  <small class="<?php echo shortcode_exists($item[0]) ? 'pgg-guide-on' : 'pgg-guide-off'; ?>"><?php echo shortcode_exists($item[0]) ? '● ثبت‌شده' : '○ در این اجرا ثبت نشده'; ?></small>
                </button>
              <?php endforeach; ?>
              </div>
            </section>
          <?php endforeach; ?>
          </div>
          <p class="pgg-admin-help">نکته: بعضی شورت‌کدها جایگزین یکدیگرند (مانند نشان اقساطی و شروع خرید تعاملی). هدر کامل را با اجزای هدر تکراری در یک صفحه قرار نده. تغییرات تنظیمات تنها با دکمه ذخیره ثبت می‌شوند.</p>
        </div>
        <?php
    }
}
