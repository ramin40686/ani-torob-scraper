<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * torob_scraper_run_auto_update
 * ========================================================================
 * کرون‌جاب روزانه؛ بررسی همه محصولات لینک‌شده و به‌روزرسانی متای
 * _torob_scraper_cheapest_price با قیمت دریافتی از پراکسی.
 *
 * این تابع فقط «بررسی» انجام می‌دهد (چک-آن‌لی، بدون اعمال قیمت) و از طریق
 * هماهنگ‌ساز کرون (قفل مشترک + دسته‌بندی محدود + ادامه) اجرا می‌شود تا
 * هم‌زمانی با کرون‌جاب‌های اختصاصی و اجرای نامحدود جلوگیری شود.
 *
 * @return void
 */
function torob_scraper_run_auto_update() {
    torob_scraper_handle_cron_dispatch( null, 'recurring' );
}
