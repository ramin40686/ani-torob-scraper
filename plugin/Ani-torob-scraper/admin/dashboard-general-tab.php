<?php
if (!defined('ABSPATH')) exit;
// دریافت لیست‌های اسکرپ از پست‌تایپ سفارشی
$scrap_lists = get_posts([
    'post_type'      => 'torob_scrap_list',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'title',
    'order'          => 'ASC',
]);
?>

<!-- 📦 کادر اصلی تنظیمات -->
<div class="postbox" style="margin-top: 10px; padding: 10px; border: 1px solid #ccd0d4; background: #f9f9f9;">
  <h2 style="margin-top: 0;">⚙️ منطق محاسبه قیمت پیشنهادی و تنظیمات عمومی افزونه TOROB SCRAPER</h2>
  
  <!-- 📉 توضیحات مربوط به منطق تعیین قیمت پیشنهادی -->
  <div style="margin-bottom: 15px;">
    <ul style="padding-right: 20px; line-height: 1.6;">
      <li>قیمت پیشنهادی از <strong>کمترین قیمت ترب</strong> منهای <strong>کاهش رقابتی</strong> محاسبه می‌شود و در صورتی که از <strong>کف قیمت فروش</strong> کمتر باشد، فقط کف قیمت اعمال خواهد شد.</li>  
      <li>اگر قیمت ترب در دسترس نباشد (مثلاً لینک اشتباه باشد)، یا قیمت ترب با قیمت فعلی فروشگاه برابر باشد یا قیمت ترب بیش از 20 درصد کمتر از کف قیمت فروشگاه باشد،
      ، <strong>هیچ تغییری</strong> در قیمت انجام نمی‌شود.</li>
    </ul>
  </div>

  <hr style="margin: 10px 0; border: 0; border-top: 1px solid #ddd;">

  <!-- 📦 تنظیمات عمومی -->
  <form method="post" action="options.php">
    <?php
    settings_fields('torob_scraper_settings_group');
    do_settings_sections('torob_scraper_settings');

    global $wpdb;
    // گرفتن لیست ارزهای ثبت‌شده
    $currencies = $wpdb->get_results("
        SELECT ID, post_title 
        FROM {$wpdb->posts} 
        WHERE post_type = 'mnswmc'
        AND post_status = 'publish'
    ");
    $saved_currency = get_option('torob_scraper_default_currency_id', '');
    // گرفتن مقادیر یکتا از متای محصولات
    $dependence_types = $wpdb->get_col("
        SELECT DISTINCT meta_value 
        FROM {$wpdb->postmeta} 
        WHERE meta_key = '_mnswmc_dependence_type' 
        AND meta_value <> ''
    ");
    if (empty($dependence_types)) {
        $dependence_types = ['simple'];
    }
    $saved_dependence_type = get_option('torob_scraper_default_dependence_type', 'simple');
    ?>

    <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:5px;">

      <!-- ستون: فعال‌سازی بررسی روزانه -->
      <div style="flex:1; min-width:220px; border:1px solid #e1e1e1; padding:8px; border-radius:4px; background:#fff;">
        <label style="font-weight:bold; display:block; margin-bottom:6px;">
          بررسی روزانه خودکار
        </label>
        <input type="checkbox" name="torob_scraper_enable_daily_update" value="1" 
               <?php checked(get_option('torob_scraper_enable_daily_update'), 1); ?> />
        <span>فعال‌سازی بررسی روزانه برای محصولات دارای لینک ترب</span>
      </div>

      <!-- ستون: ارز پیش‌فرض -->
      <div style="flex:1; min-width:220px; border:1px solid #e1e1e1; padding:8px; border-radius:4px; background:#fff;">
        <label style="font-weight:bold; display:block; margin-bottom:6px;">
          💰 ارز پیش‌فرض محصولات ارزی
        </label>
        <select name="torob_scraper_default_currency_id" style="width:100%;">
          <option value="">— انتخاب کنید —</option>
          <?php foreach ($currencies as $currency): ?>
            <option value="<?php echo esc_attr($currency->ID); ?>" <?php selected($saved_currency, $currency->ID); ?>>
              <?php echo esc_html($currency->post_title); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- ستون: نوع وابستگی -->
      <div style="flex:1; min-width:220px; border:1px solid #e1e1e1; padding:8px; border-radius:4px; background:#fff;">
        <label style="font-weight:bold; display:block; margin-bottom:6px;">
          🔧 نوع وابستگی پیش‌فرض
        </label>
        <select name="torob_scraper_default_dependence_type" style="width:100%;">
          <?php foreach ($dependence_types as $type): ?>
            <option value="<?php echo esc_attr($type); ?>" <?php selected($saved_dependence_type, $type); ?>>
              <?php echo esc_html($type); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- ستون: درصد کف قیمت پیش‌فرض -->
      <div style="flex:1; min-width:220px; border:1px solid #e1e1e1; padding:8px; border-radius:4px; background:#fff;">
        <label style="font-weight:bold; display:block; margin-bottom:6px;">
          ٪ کف قیمت فروش پیش‌فرض
        </label>
        <input type="number" name="torob_scraper_fallback_min_percent"
               value="<?php echo esc_attr(get_option('torob_scraper_fallback_min_percent', 99)); ?>"
               min="1" max="100" step="1"
               style="width:100%; direction:ltr; text-align:center;">
        <p class="description" style="margin-top:6px;">
          اگر کف قیمت مشخص نباشد، این درصد از قیمت فعلی اعمال می‌شود.
        </p>
      </div>
    </div>

    <div style="text-align:left; margin-top:12px;">
      <?php submit_button('💾 ذخیره تنظیمات'); ?>
    </div>
  </form>
</div>


<!-- 📦 بروزرسانی انبوه کف قیمت فروش محصولات -->
<div class="postbox" style="margin-top:25px; padding:15px; border:1px solid #ccd0d4; background:#f9f9f9;">
    <h2 style="margin-top:0;">📦 بروزرسانی انبوه کف قیمت فروش محصولات</h2>
    <p style="margin-bottom:15px;">
        از این بخش می‌توانید کف قیمت فروش را برای محصولات فاقد کف قیمت تعیین کنید، یا در صورت تغییر نرخ ارز، محصولات ارزی را بروزرسانی نمایید:
    </p>

    <div style="display:flex; gap:20px; align-items:flex-start; justify-content:space-between; flex-wrap:wrap;">

<!-- ستون ۱: کف قیمت تومانی -->
<div style="flex:1; min-width:250px; border:1px solid #e1e1e1; padding:10px; border-radius:4px; background:#fff;">
    <button type="button" id="torob-apply-minimum-toman-btn" class="button button-primary" style="margin-bottom:10px;">
        اعمال کف قیمت فروش تومانی (انبوه)
    </button>
    <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px; flex-wrap:wrap;">
        <input type="number" id="torob_minimum_toman_percent" name="torob_minimum_toman_percent"
               value="<?php echo esc_attr(get_option('torob_scraper_minimum_toman_percent', 99)); ?>"
               min="1" max="100" step="1"
               style="width:70px; direction:ltr; text-align:center;">
        <span>% درصد از قیمت فروش تومانی محصول</span>
    </div>
    <p class="description">برای محصولات تومانی فاقد <code>_torob_scraper_min_price</code></p>
</div>

<!-- ستون ۲: کف قیمت ارزی -->
<div style="flex:1; min-width:250px; border:1px solid #e1e1e1; padding:10px; border-radius:4px; background:#fff;">
    <button type="button" id="torob-apply-minimum-currency-btn" class="button button-primary" style="margin-bottom:10px;">
        اعمال کف قیمت فروش ارزی (انبوه)
    </button>
    <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px; flex-wrap:wrap;">
        <input type="number" id="torob_minimum_currency_percent" name="torob_minimum_currency_percent"
               value="<?php echo esc_attr(get_option('torob_scraper_minimum_currency_percent', 99)); ?>"
               min="1" max="100" step="1"
               style="width:70px; direction:ltr; text-align:center;">
        <span>% درصد از قیمت فروش ارزی محصول</span>
    </div>
    <p class="description">برای محصولات ارزی فاقد <code>_torob_scraper_min_price_currency</code></p>
</div>


        <!-- ستون ۳: بروزرسانی نرخ ارز -->
        <div style="flex:1; min-width:300px; border:1px solid #e1e1e1; padding:10px; border-radius:4px; background:#fff;">
            <button type="button" id="torob-update-from-currency-btn" class="button button-primary" style="margin-bottom:10px;">
                بروزرسانی کف قیمت تومانی محصولات ارزی
            </button>
            <p class="description" style="margin-bottom:8px;">
                در صورت تغییر نرخ ارز، کف قیمت تومانی محصولات ارزی بروزرسانی می‌شود.
            </p>
            <div id="torob-currency-update-info" style="margin-top:8px; padding:6px; border:1px solid #ddd; background:#f9f9f9; border-radius:3px;">
                <table style="width:100%; border-collapse:collapse; text-align:center; font-size:13px;">
                    <thead>
                        <tr style="font-weight:bold; background:#f1f1f1;">
                            <th style="padding:4px; border-right:1px solid #ccc;">تاریخ بروزرسانی</th>
                            <th style="padding:4px; border-right:1px solid #ccc;">نرخ ارز (قدیم)</th>
                            <th style="padding:4px;">نرخ ارز لحظه‌ای</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr id="torob-currency-update-values" style="color:#333;">
                            <td style="padding:4px; border-right:1px solid #eee;">
                                <?php $last_update = get_option('torob_scraper_last_update'); echo $last_update ? esc_html($last_update) : '—'; ?>
                            </td>
                            <td style="padding:4px; border-right:1px solid #eee;">
                                <?php $last_rate = get_option('torob_scraper_last_rate'); echo $last_rate ? esc_html($last_rate) : '—'; ?>
                            </td>
                            <td style="padding:4px;">
                                <?php $current_rate = function_exists('torob_get_current_rate') ? torob_get_current_rate() : ''; echo $current_rate ? esc_html($current_rate) : '—'; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<hr>
<!-- ف
رم افزودن کرون‌جاب جدید -->
    <h3>⚙️ تنظیمات کرون جاب</h3>

<form id="torob-add-cron-form" method="post" style="margin-bottom: 30px; display: flex; flex-wrap: wrap; gap: 15px; align-items: flex-end; direction: rtl;">

    <div style="display: flex; flex-direction: column;">
        <label for="cron_name">نام کرون‌جاب</label>
        <input type="text" id="cron_name" name="cron_name" class="regular-text" required>
    </div>
    <div style="display: flex; flex-direction: column;">
        <label for="cron_action">نوع عملیات</label>
        <select name="cron_action" id="cron_action">
            <option value="check">فقط بررسی قیمت</option>
            <option value="apply">فقط اعمال قیمت</option>
            <option value="check_apply">بررسی + اعمال قیمت</option>
        </select>
    </div>
    <div style="display: flex; flex-direction: column;">
        <label for="cron_list_id">انتخاب لیست اسکرپ</label>
        <select name="cron_list_id" id="cron_list_id">
            <?php foreach ($scrap_lists as $list): ?>
                <option value="<?php echo esc_attr($list->ID); ?>"><?php echo esc_html($list->post_title); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="display: flex; flex-direction: column;">
        <label for="cron_interval_value">بازه اجرای خودکار</label>
        <div style="display: flex; gap: 5px; align-items: center;">
            <input type="number" name="cron_interval_value" id="cron_interval_value" value="1" min="1" style="width: 70px;">
            <select name="cron_interval_unit" id="cron_interval_unit">
                <option value="minute">دقیقه</option>
                <option value="hour">ساعت</option>
                <option value="day">روز</option>
            </select>
        </div>
    </div>
    <div>
        <button type="button" id="add-cron-job-btn" class="button button-primary">➕ افزودن کرون‌جاب</button>
    </div>
</form>
<h3>🕑 کرون‌جاب‌های ثبت‌شده</h3>
<!-- جدول لیست کرون‌جاب‌ها -->
<table class="widefat fixed striped">
    <thead>
        <tr>
            <th>🆔 نام</th>
            <th>⚙️ عملیات</th>
            <th>📂 اسکرپ‌لیست</th>
            <th>⏰ اجرای بعدی</th>
            <th>📆 آخرین اجرا</th>
            <th>📋 سایر جزئیات</th>
            <th>📦 وضعیت</th>
            <th>🔧 کنترل‌ها</th>
        </tr>
    </thead>
    <tbody id="torob-cron-table-body">
        <!-- آیتم‌ها بعداً با Ajax بارگذاری خواهند شد -->
    </tbody>
</table>