<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * گرفتن نرخ ارز فعلی از گزینه‌ها
 */
function torob_get_current_rate() {
    $rates_serialized = get_option('mnswmc_currency_rates');
    if (!$rates_serialized) return false;

    $rates = maybe_unserialize($rates_serialized);
    if (!is_array($rates)) return false;

    // فیلتر مقادیر معتبر (غیر صفر و غیر 1)
    $valid_rates = array_filter($rates, function($v) {
        return is_numeric($v) && $v > 1;
    });

    if (empty($valid_rates)) return false;

    return end($valid_rates); // آخرین مقدار معتبر
}



if (!defined('ABSPATH')) exit;

/**
 * 📦 دکمه ۱: اعمال کف قیمت فروش تومانی (انبوه)
 *
 * @param float $percentage درصدی که کاربر وارد کرده (مثلاً 99)
 * @return int تعداد محصولات بروزرسانی شده
 */
function torob_apply_min_price_toman_bulk($percentage) {
    global $wpdb;

    $updated_count = 0;

    // همه محصولات ساده و متغیر + وارییشن‌ها
    $product_ids = $wpdb->get_col("
        SELECT ID FROM {$wpdb->posts}
        WHERE post_type IN ('product', 'product_variation')
          AND post_status = 'publish'
    ");

    if (empty($product_ids)) {
        return 0;
    }

    foreach ($product_ids as $product_id) {
        // رد شدن از محصولات وابسته به ارز
        $is_currency = get_post_meta($product_id, '_mnswmc_active', true);
        if ($is_currency === 'yes') {
            continue;
        }

        // رد شدن اگر قبلاً کف قیمت داشته
        $min_price = get_post_meta($product_id, '_torob_scraper_min_price', true);
        if (!empty($min_price)) {
            continue;
        }

        // گرفتن قیمت اصلی (تومانی)
        $regular_price = get_post_meta($product_id, '_regular_price', true);
        if ($regular_price === '' || $regular_price <= 0) {
            continue;
        }

        // محاسبه کف قیمت
        $calculated = round(($percentage / 100) * floatval($regular_price));

        // ذخیره متا
        update_post_meta($product_id, '_torob_scraper_min_price', $calculated);

        $updated_count++;
    }

    return $updated_count;
}




/**
 * 📦 دکمه ۲: اعمال کف قیمت فروش ارزی (انبوه)
 *
 * @param float $percentage درصدی که کاربر وارد کرده
 * @return int تعداد محصولات بروزرسانی شده
 */
function torob_apply_min_price_currency_bulk($percentage) {
    global $wpdb;

    $updated = 0;
    // نرخ ارز از جدول options
    $rate = torob_get_current_rate();
    if (!$rate) {
        return 0;
    }
    // گرفتن محصولات
    $products = $wpdb->get_results("
        SELECT p.ID, pm1.meta_value AS mnswmc_price, pm2.meta_value AS active, pm3.meta_value AS min_price_currency
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id AND pm1.meta_key = '_mnswmc_regular_price'
        LEFT JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_mnswmc_active'
        LEFT JOIN {$wpdb->postmeta} pm3 ON p.ID = pm3.post_id AND pm3.meta_key = '_torob_scraper_min_price_currency'
        WHERE p.post_type IN ('product','product_variation')
    ");

    foreach ($products as $prod) {

        if ($prod->active !== 'yes') {
            continue;
        }

        if (!empty($prod->min_price_currency) && floatval($prod->min_price_currency) > 0) {
            continue;
        }

        if (empty($prod->mnswmc_price) || floatval($prod->mnswmc_price) <= 0) {
            continue;
        }

        $new_min_currency = intval(floatval($prod->mnswmc_price) * ($percentage / 100));
        $new_min_toman    = intval($new_min_currency * $rate);

        update_post_meta($prod->ID, '_torob_scraper_min_price_currency', number_format((float)$new_min_currency, 2, '.', ''));
        update_post_meta($prod->ID, '_torob_scraper_min_price', $new_min_toman);

        $updated++;
    }

    return $updated;
}


/**
 * ✅ دکمه ۳: بروزرسانی کف قیمت فروش تومانی محصولات ارزی
 */
function torob_update_min_price_toman_currency($force = false) {
    global $wpdb;

    $rate = torob_get_current_rate();
    if (!$rate) {
        return wp_send_json_error(['message' => 'نرخ ارز یافت نشد.']);
    }

    $last_rate = get_option('torob_scraper_last_rate');
    if ($last_rate && $last_rate == $rate && !$force) {
        return wp_send_json_error([
            'message' => 'نرخ ارز تغییری نکرده است. آیا مایل به بروزرسانی هستید؟',
            'confirm_needed' => true
        ]);
    }

    $products = $wpdb->get_results("
        SELECT p.ID, pm1.meta_value AS min_price_currency, pm2.meta_value AS active
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id AND pm1.meta_key = '_torob_scraper_min_price_currency'
        LEFT JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_mnswmc_active'
        WHERE p.post_type IN ('product','product_variation')
    ");

    $updated = 0;
    foreach ($products as $prod) {

        if ($prod->active !== 'yes') {
            continue;
        }
        if (empty($prod->min_price_currency) || $prod->min_price_currency <= 0) {
            continue;
        }

        $new_min_toman = intval($prod->min_price_currency * $rate);
        update_post_meta($prod->ID, '_torob_scraper_min_price', $new_min_toman);
        $updated++;

    }

    // ذخیره وضعیت جدید
    update_option('torob_scraper_last_rate', $rate);
    update_option('torob_scraper_last_update', current_time('mysql'));

    $last_update = get_option('torob_scraper_last_update');
    $last_rate   = get_option('torob_scraper_last_rate');
    $current_rate = function_exists('torob_get_current_rate') ? torob_get_current_rate() : '';

    return wp_send_json_success([
        'message' => "$updated محصول بروزرسانی شد.",
        'meta' => [
            'last_update'  => $last_update ?: '—',
            'last_rate'    => $last_rate ?: '—',
            'current_rate' => $current_rate ?: '—'
        ]
    ]);
}
