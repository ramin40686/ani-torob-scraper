<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * torob_scraper_get_price
 * ========================================================================
 * دریافت قیمت از سرویس فعال به‌صورت لود بالانس (round-robin)
 * همراه با Failover در صورت بروز خطا
 * ثبت سرویس انتخاب‌شده برای هر محصول در لاگ
 *
 * @param string $url لینک محصول در سایت ترب
 * @param string $operation نوع عملیات (CHECK یا APPLY)
 * @param string|null $lock_token Token قفل اجرا (by reference; updated on renewal)
 * @param string|null $batch_key Transient key for heartbeat updates during failover
 * @return int|false قیمت به تومان یا false در صورت خطا
 */
function torob_scraper_get_price( $url, $operation = 'CHECK', &$lock_token = null, $batch_key = null ) {
    $services     = get_option('torob_scraper_crawl_services', []);
    $debug_file   = __DIR__ . '/../admin/torob-scraper-debug.txt';
    $log_file     = __DIR__ . '/../admin/torob-scraper-log.txt';
    $debug_mode   = get_option('torob_scraper_debug_mode', false);

    if ($debug_mode) {
        file_put_contents($debug_file, "\n\n🟠 [NEW] شروع دریافت قیمت برای URL: {$url}\n", FILE_APPEND);
    }

    $active_services = array_values(array_filter($services, function($svc) {
        return !empty($svc['active']) && !empty($svc['url']);
    }));

    if (empty($active_services)) {
        if ($debug_mode) file_put_contents($debug_file, "❌ [NEW] هیچ سرویس فعالی برای کرال وجود ندارد.\n", FILE_APPEND);
        return false;
    }

    $index_key = 'torob_scraper_last_service_index';
    $last_index = (int) get_transient($index_key);

    $tested = 0;
    $price = false;
    $chosen_service = null;
    $status = 'FAIL';

    while ($tested < count($active_services)) {
        $current_index = ($last_index + $tested) % count($active_services);
        $active_service = $active_services[$current_index];

        if ($debug_mode) {
            file_put_contents($debug_file, "🧭 تلاش با سرویس [{$current_index}] برای URL: {$url}\n" . print_r($active_service, true) . "\n", FILE_APPEND);
        }

        $proxy_api = trailingslashit($active_service['url']) . 'api/proxy?url=' . urlencode($url);

        if ($debug_mode) file_put_contents($debug_file, "🟢 ارسال درخواست به URL: {$proxy_api}\n", FILE_APPEND);

        $response = wp_remote_get( $proxy_api, array(
            'timeout' => 15,
            'headers' => array(
                'Accept'      => 'application/json',
                'User-Agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            if ($debug_mode) file_put_contents($debug_file, "❌ خطای wp_remote_get از سرویس {$active_service['name']}: " . $response->get_error_message() . "\n", FILE_APPEND);
            $tested++;
            if ( $lock_token ) {
                $lock_token = torob_scraper_renew_exec_lock( $lock_token );
                if ( ! $lock_token ) {
                    return false;
                }
                torob_scraper_update_heartbeat( $batch_key );
            }
            continue;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        if ($debug_mode) {
            file_put_contents($debug_file, "🟡 کد پاسخ ({$active_service['name']}): {$code}\n", FILE_APPEND);
            file_put_contents($debug_file, "🟡 بدنه پاسخ ({$active_service['name']}): {$body}\n", FILE_APPEND);
        }

        $json = json_decode( $body, true );

        if ( $code !== 200 || empty($json['price']) || ! is_numeric($json['price']) ) {
            if ($debug_mode) file_put_contents($debug_file, "❌ پاسخ نامعتبر یا بدون قیمت از سرویس {$active_service['name']}\n", FILE_APPEND);
            $tested++;
            if ( $lock_token ) {
                $lock_token = torob_scraper_renew_exec_lock( $lock_token );
                if ( ! $lock_token ) {
                    return false;
                }
                torob_scraper_update_heartbeat( $batch_key );
            }
            continue;
        }

        $price = intval($json['price']);
        $chosen_service = $active_service;
        $status = 'SUCCESS';

        if ($debug_mode) file_put_contents($debug_file, "✅ قیمت دریافت‌شده از سرویس {$active_service['name']}: {$price}\n", FILE_APPEND);
        break;
    }

    if ($price !== false && isset($current_index)) {
        set_transient($index_key, ($current_index + 1) % count($active_services), 5 * MINUTE_IN_SECONDS);
    }

// ثبت لاگ خلاصه (حتی در صورت ناموفق بودن)
$tz = get_option('timezone_string') ?: 'UTC';
$now = new DateTime('now', new DateTimeZone($tz));
$timestamp = $now->format('Y-m-d H:i:s');

$log_line = sprintf("%s\t%s\t%s\t%s\t%s\t%s\n",
    $timestamp,
    strtoupper($operation),
    $url,
    $chosen_service['name'] ?? '-',
    $status,
    $price !== false ? $price : '-'
);

// جلوگیری از بزرگ شدن فایل لاگ
$max_lines = 5000;
if (file_exists($log_file)) {
    $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (count($lines) >= $max_lines) {
        // فقط آخرین 4000 خط را نگه می‌داریم
        $lines = array_slice($lines, -4000);
        file_put_contents($log_file, implode("\n", $lines) . "\n");
    }
}

// نوشتن لاگ جدید به انتهای فایل
file_put_contents($log_file, $log_line, FILE_APPEND);


    return $price;
}

// تابع torob_scraper_log_apply() در includes/scraper.php
function torob_scraper_log_apply($product_id, $price, $status = 'SUCCESS') {
    $log_file = __DIR__ . '/../admin/torob-scraper-log.txt';

    $product = get_post($product_id);
    if (!$product) return;

    $title = get_the_title($product_id);
    $url = get_edit_post_link($product_id, '');

    // لینک محصول با عنوان
    $product_link = $url ? "[$title]($url)" : $title;

    // ⏰ ساعت بر اساس timezone وردپرس
    $tz = get_option('timezone_string') ?: 'UTC';
    $now = new DateTime('now', new DateTimeZone($tz));
    $timestamp = $now->format('Y-m-d H:i:s');

    // لاگ‌گیری نهایی
    $log_line = sprintf(
        "%s\tAPPLY\t%s\t-\t%s\t%s\n",
        $timestamp,
        $product_link,
        strtoupper($status),
        $price // بدون number_format
    );

    // جلوگیری از بزرگ شدن فایل لاگ
    $max_lines = 5000;
    if (file_exists($log_file)) {
        $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (count($lines) >= $max_lines) {
            $lines = array_slice($lines, -4000);
            file_put_contents($log_file, implode("\n", $lines) . "\n");
        }
    }

    file_put_contents($log_file, $log_line, FILE_APPEND);
}
// ساختار تابع torob_scraper_log_debug_apply() برای حالت  debug mode
// ✅ تابع ثبت لاگ کامل عملیات APPLY برای حالت دیباگ
function torob_scraper_log_debug_apply($product_id, $suggested_price, $min, $discount, $cheapest, $rate = null, $price_in_currency = null) {
    // بررسی فعال بودن دیباگ‌مد به‌صورت انعطاف‌پذیر
    $debug_mode = (bool) get_option('torob_scraper_debug_mode');
    if (!$debug_mode) return;

    $debug_file = __DIR__ . '/../admin/torob-scraper-debug.txt';
    $product = get_post($product_id);
    if (!$product) return;

    $title = get_the_title($product_id);
    $url   = get_edit_post_link($product_id, '');
    $link  = $url ? "[{$title}]({$url})" : $title;
    // ⏰ ساعت بر اساس timezone وردپرس
    $tz = get_option('timezone_string') ?: 'UTC';
    $now = new DateTime('now', new DateTimeZone($tz));
    $timestamp = $now->format('Y-m-d H:i:s');
    file_put_contents($debug_file, "\n\n🟢 شروع اعمال قیمت برای محصول: {$link}\n", FILE_APPEND);
    file_put_contents($debug_file, "[{$timestamp}] 🕘 \n", FILE_APPEND);
    file_put_contents($debug_file, "   🔹 کف قیمت: {$min}\n", FILE_APPEND);
    file_put_contents($debug_file, "   🔹 تخفیف رقابتی: {$discount}\n", FILE_APPEND);
    file_put_contents($debug_file, "   🔹 کمترین قیمت ترب: {$cheapest}\n", FILE_APPEND);
    file_put_contents($debug_file, "   💡 قیمت پیشنهادی نهایی (تومانی): {$suggested_price}\n", FILE_APPEND);

    if (!is_null($rate)) {
        file_put_contents($debug_file, "   💱 نرخ ارز: {$rate}\n", FILE_APPEND);
    }
    if (!is_null($price_in_currency)) {
        file_put_contents($debug_file, "   💰 قیمت نهایی به ارز: {$price_in_currency}\n", FILE_APPEND);
    }

    file_put_contents($debug_file, "✅ عملیات اعمال قیمت با موفقیت انجام شد برای ID: {$product_id}\n", FILE_APPEND);
}

// ساخت تابع torob_scraper_log_debug_cron()جهت اجرای کرون جاب ها 
function torob_scraper_log_debug_cron($message) {
    $debug_mode = get_option('torob_scraper_debug_mode') === 'yes';
    if (!$debug_mode) return;

    $debug_file = __DIR__ . '/../admin/torob-scraper-debug.txt';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($debug_file, "[{$timestamp}] 🕘 {$message}\n", FILE_APPEND);
}
