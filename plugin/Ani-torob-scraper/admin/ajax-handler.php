<?php
if (!defined('ABSPATH')) exit;
// نمایش نرخ ارز بالای صفحات پیشخوان
add_action('admin_notices', function () {
    global $wpdb;

    // گرفتن اولین ارز ثبت شده (مثلاً "درهم" یا هرچی فعال باشه)
    $currency_post = $wpdb->get_row("
        SELECT ID, post_title 
        FROM {$wpdb->posts} 
        WHERE post_type = 'mnswmc' 
          AND post_status = 'publish'
        ORDER BY ID ASC
        LIMIT 1
    ");

    if ($currency_post) {
        $rate = get_post_meta($currency_post->ID, '_mnswmc_currency_value', true);

        echo '<div class="notice notice-info"><p>';
        echo '💰 نرخ فعلی ارز (' . esc_html($currency_post->post_title) . '): ';
        echo esc_html($rate);
        echo '</p></div>';
    } else {
        echo '<div class="notice notice-warning"><p>هیچ ارزی برای نوسان یافت نشد.</p></div>';
    }
});

// در ابتدای فایل function-cron.php یا ajax-handler.php:
if (!function_exists('torob_scraper_get_fallback_min_price')) {
    require_once plugin_dir_path(__FILE__) . '/../includes/pricing-helpers.php';
}
if (!function_exists('torob_scraper_log_debug_apply')) {
    require_once plugin_dir_path(__FILE__) . '/../includes/scraper.php';
}


// 📦 بارگذاری درصد پیش‌فرض کف قیمت فروش اگر قیمت تعیین نشده باشد
//require_once plugin_dir_path(__FILE__) . '/../includes/pricing-helpers.php';


// ✅ عملیات گروهی با خروجی دقیق‌تر (قابل استفاده در جاوااسکریپت)
add_action('wp_ajax_torob_scraper_bulk_action', function () {
    check_ajax_referer('apply_prices', 'security');

    if (!current_user_can('edit_products')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $ids = $_POST['selected_ids'] ?? [];
    $action = $_POST['bulk_action'] ?? '';
    if (!is_array($ids) || empty($ids)) {
        wp_send_json_error('هیچ محصولی انتخاب نشده است.');
    }

    $response_data = [];
    $selected_ids = array_map('intval', $ids);
    
    foreach ($selected_ids as $id) {
        $product = wc_get_product($id);
        if (!$product) continue;

        if ($product->is_type('simple')) {
            if ($action === 'apply' || $action === 'apply_prices') {
                $min = (float)get_post_meta($id, '_torob_scraper_min_price', true);
                if ($min <= 0) {
                    $min = torob_scraper_get_fallback_min_price($id);
                    update_post_meta($id, '_torob_scraper_min_price', $min);
                }
                $discount = (float)get_post_meta($id, '_torob_scraper_discount', true);
                $cheapest = (float)get_post_meta($id, '_torob_scraper_cheapest_price', true);
                if (
                    $cheapest > 0 &&
                    $cheapest != $product->get_regular_price() &&
                    $cheapest >= 0.8 * $min
                ) {
                    $suggested = max($min, $cheapest - $discount);
                } else {
                    $suggested = $product->get_regular_price();
                }

                // 🟩 از اینجا این کدها اضافه شد
                $is_currency_based = get_post_meta($id, '_mnswmc_active', true) === 'yes';
                $currency_id = get_post_meta($id, '_mnswmc_currency_id', true);
                $rate = $currency_id ? (float)get_post_meta($currency_id, '_mnswmc_currency_value', true) : 0;
                if ($is_currency_based && $rate > 0) {
                    $price_in_currency = round($suggested / $rate, 2);
                    update_post_meta($id, '_mnswmc_regular_price', $price_in_currency);
                } else {
                    $product->set_regular_price($suggested);
                    $product->save();
                    torob_scraper_log_apply($id, $suggested);

                }
                torob_scraper_log_debug_apply(
                    $id,
                    $suggested,
                    $min,
                    $discount,
                    $cheapest,
                    $rate > 0 ? $rate : null,
                    $is_currency_based && $rate > 0 ? $price_in_currency : null
                );

                // 🟩 تا اینجا اضافه شد

                $response_data[$id] = [
                    'type' => 'simple',
                    'new_price' => $suggested,
                    'cheapest_price' => $cheapest,
                    'price_diff' => $suggested - $cheapest
                ];
            } elseif ($action === 'check' || $action === 'check_prices') {
                $url = get_post_meta($id, '_torob_scraper_link', true);
                if (!$url) continue;

                $price = torob_scraper_get_price($url);
                if ($price > 0) {
                    update_post_meta($id, '_torob_scraper_cheapest_price', $price);
                    $response_data[$id] = [
                        'type' => 'simple',
                        'cheapest_price' => $price
                    ];
                }
            }
        }

        elseif ($product->is_type('variable')) {
            $children = $product->get_children();

            if ($action === 'check' || $action === 'check_prices') {
                $url = get_post_meta($id, '_torob_scraper_link', true);
                if (!$url) continue;

                $price = torob_scraper_get_price($url);
                if ($price > 0) {
                    update_post_meta($id, '_torob_scraper_cheapest_price', $price);
                    $response_data[$id] = [
                        'type' => 'variable',
                        'cheapest_price' => $price
                    ];
                }
            }

            elseif ($action === 'apply' || $action === 'apply_prices') {
                $cheapest = (float)get_post_meta($id, '_torob_scraper_cheapest_price', true);
                $response_data[$id] = [
                    'type' => 'variable',
                    'new_price' => null,
                    'updated_count' => 0,
                    'variations' => []
                ];

                foreach ($children as $variation_id) {
                    $min = (float)get_post_meta($variation_id, '_torob_scraper_min_price', true);
                    if ($min <= 0) {
                        $min = torob_scraper_get_fallback_min_price($variation_id);
                        update_post_meta($variation_id, '_torob_scraper_min_price', $min);
                    }
                    $discount = (float)get_post_meta($variation_id, '_torob_scraper_discount', true);

                    $variation = wc_get_product($variation_id);
                    if ($variation && $variation->is_type('variation')) {
                        if (
                            $cheapest > 0 &&
                            $cheapest != $variation->get_regular_price() &&
                            $cheapest >= 0.8 * $min
                        )  {
                            $suggested = max($min, $cheapest - $discount);
                        } else {
                            $suggested = $variation->get_regular_price();
                        }

                        // 🟩 از اینجا این کدها اضافه شد
                        $is_currency_based = get_post_meta($variation_id, '_mnswmc_active', true) === 'yes';
                        $currency_id = get_post_meta($variation_id, '_mnswmc_currency_id', true);
                        $rate = $currency_id ? (float)get_post_meta($currency_id, '_mnswmc_currency_value', true) : 0;
                        if ($is_currency_based && $rate > 0) {
                            $price_in_currency = round($suggested / $rate, 2);
                            update_post_meta($variation_id, '_mnswmc_regular_price', $price_in_currency);
                        } else {
                            $variation->set_regular_price($suggested);
                            $variation->save();
                            torob_scraper_log_apply($variation_id, $suggested);

                        }
                        torob_scraper_log_debug_apply(
                            $variation_id,
                            $suggested,
                            $min,
                            $discount,
                            $cheapest,
                            $rate > 0 ? $rate : null,
                            $is_currency_based && $rate > 0 ? $price_in_currency : null
                        );

                        // 🟩 تا اینجا اضافه شد

                        $response_data[$id]['variations'][$variation_id] = [
                            'new_price' => $suggested,
                            'cheapest_price' => $cheapest,
                            'price_diff' => $suggested - $cheapest
                        ];

                        $response_data[$id]['updated_count']++;
                    }
                }

                if (in_array($id, $selected_ids) && $response_data[$id]['updated_count'] === 0) {
                    $min = (float)get_post_meta($id, '_torob_scraper_min_price', true);
                    if ($min <= 0) {
                        $min = torob_scraper_get_fallback_min_price($id);
                        update_post_meta($id, '_torob_scraper_min_price', $min);
                    }
                    $discount = (float)get_post_meta($id, '_torob_scraper_discount', true);

                    if (
                        $cheapest > 0 &&
                        $cheapest != $product->get_regular_price() &&
                        $cheapest >= 0.8 * $min
                    )  {
                        $suggested = max($min, $cheapest - $discount);
                    } else {
                        $suggested = $product->get_regular_price();
                    }

                    // 🟩 از اینجا این کدها اضافه شد
                    $is_currency_based = get_post_meta($id, '_mnswmc_active', true) === 'yes';
                    $currency_id = get_post_meta($id, '_mnswmc_currency_id', true);
                    $rate = $currency_id ? (float)get_post_meta($currency_id, '_mnswmc_currency_value', true) : 0;
                    if ($is_currency_based && $rate > 0) {
                        $price_in_currency = round($suggested / $rate, 2);
                        update_post_meta($id, '_mnswmc_regular_price', $price_in_currency);
                    } else {
                        $product->set_regular_price($suggested);
                        $product->save();
                        torob_scraper_log_apply($id, $suggested);

                    }
                    torob_scraper_log_debug_apply(
                        $id,
                        $suggested,
                        $min,
                        $discount,
                        $cheapest,
                        $rate > 0 ? $rate : null,
                        $is_currency_based && $rate > 0 ? $price_in_currency : null
                    );

                    // 🟩 تا اینجا اضافه شد

                    $response_data[$id]['new_price'] = $suggested;
                    $response_data[$id]['cheapest_price'] = $cheapest;
                    $response_data[$id]['price_diff'] = $suggested - $cheapest;
                }
            }
        }

        // حتی اگر variation بود و والد انتخاب نشده بود
        elseif ($product->is_type('variation') && ($action === 'apply' || $action === 'apply_prices')) {
            $min       = (float) get_post_meta($id, '_torob_scraper_min_price', true);
            if ($min <= 0) {
                $min = torob_scraper_get_fallback_min_price($id);
                update_post_meta($id, '_torob_scraper_min_price', $min);
            }
            $discount  = (float) get_post_meta($id, '_torob_scraper_discount', true);
            $parent_id = wp_get_post_parent_id($id);
            $cheapest  = (float) get_post_meta($parent_id, '_torob_scraper_cheapest_price', true);

            if (
                $cheapest > 0 &&
                $cheapest != $product->get_regular_price() &&
                $cheapest >= 0.8 * $min
            )  {
                $suggested = max($min, $cheapest - $discount);
            } else {
                $suggested = $product->get_regular_price();
            }

            // 🟩 از اینجا این کدها اضافه شد
            $is_currency_based = get_post_meta($id, '_mnswmc_active', true) === 'yes';
            $currency_id = get_post_meta($id, '_mnswmc_currency_id', true);
            $rate = $currency_id ? (float)get_post_meta($currency_id, '_mnswmc_currency_value', true) : 0;
            if ($is_currency_based && $rate > 0) {
                $price_in_currency = round($suggested / $rate, 2);
                update_post_meta($id, '_mnswmc_regular_price', $price_in_currency);
            } else {
                $product->set_regular_price($suggested);
                $product->save();
                torob_scraper_log_apply($id, $suggested);

            }
            torob_scraper_log_debug_apply(
                $id,
                $suggested,
                $min,
                $discount,
                $cheapest,
                $rate > 0 ? $rate : null,
                $is_currency_based && $rate > 0 ? $price_in_currency : null
            );

            // 🟩 تا اینجا اضافه شد

            $response_data[$id] = [
                'type' => 'variation',
                'new_price' => $suggested,
                'cheapest_price' => $cheapest,
                'price_diff' => $suggested - $cheapest
            ];
        }
    }
    wp_send_json_success($response_data);
});


  // ✅ عملیات ذخیره لیست جدید یا افزودن به لیست موجود (نسخه نهایی ترکیبی)
add_action('wp_ajax_torob_scraper_add_to_scrap_list', function () {
    check_ajax_referer('torob-scraper-nonce', 'security');

    if (!current_user_can('edit_products')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $selected_ids      = array_map('intval', $_POST['selected_ids'] ?? []);
    $new_list_name     = sanitize_text_field($_POST['new_list_name'] ?? '');
    $existing_list_id  = intval($_POST['existing_list_id'] ?? 0);

    if (empty($selected_ids)) {
        wp_send_json_error('هیچ محصولی انتخاب نشده است.');
    }

    // 🛑 اگر نه لیست جدید و نه لیست موجود انتخاب شده بود
    if (!$new_list_name && !$existing_list_id) {
        wp_send_json_error('هیچ لیستی انتخاب یا ساخته نشده است.');
    }

    // ✅ حالت ساخت لیست جدید
    if ($new_list_name) {
        $existing = get_page_by_title($new_list_name, OBJECT, 'torob_scrap_list');
        if ($existing) {
            wp_send_json_error('⚠️ لیستی با این نام قبلاً ساخته شده است.');
        }

        $list_id = wp_insert_post([
            'post_title'  => $new_list_name,
            'post_type'   => 'torob_scrap_list',
            'post_status' => 'publish',
        ]);

        if (is_wp_error($list_id)) {
            wp_send_json_error('خطا در ساخت لیست جدید');
        }

        update_post_meta($list_id, '_torob_scraper_product_ids', $selected_ids);

        wp_send_json_success([
            'list_id' => $list_id,
            'count'   => count($selected_ids),
            'message' => '✅ لیست جدید ساخته شد و محصولات افزوده شدند.'
        ]);
    }

    // ✅ حالت افزودن به لیست موجود
    if ($existing_list_id > 0) {
        $existing_products = get_post_meta($existing_list_id, '_torob_scraper_product_ids', true);
        if (!is_array($existing_products)) $existing_products = [];

        $merged = array_unique(array_merge($existing_products, $selected_ids));
        update_post_meta($existing_list_id, '_torob_scraper_product_ids', $merged);

        wp_send_json_success([
            'list_id' => $existing_list_id,
            'count'   => count($merged),
            'message' => '✅ محصولات با موفقیت به لیست موجود افزوده شدند.'
        ]);
    }

    wp_send_json_error('خطای ناشناخته.');
});


// 📦 گرفتن محصولات داخل یک اسکرپ‌لیست خاص
add_action('wp_ajax_torob_scraper_get_scrap_list_products', function () {
    check_ajax_referer('torob-scraper-nonce', 'security');

    if (!current_user_can('edit_products')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $list_id = intval($_POST['list_id'] ?? 0);
    if (!$list_id) {
        wp_send_json_error('شناسه لیست نامعتبر است.');
    }

    // 🔧 این خط اصلاح شد
    $product_ids = get_post_meta($list_id, '_torob_scraper_product_ids', true);

    if (!is_array($product_ids) || empty($product_ids)) {
        wp_send_json_success([]); // لیست خالی
    }

    $result = [];
    foreach ($product_ids as $pid) {
        $product = wc_get_product($pid);
        if (!$product) continue;

        $type = $product->get_type();
        $price = (float) $product->get_regular_price();
        $cheapest = (float) get_post_meta($pid, '_torob_scraper_cheapest_price', true);
        $min = (float) get_post_meta($pid, '_torob_scraper_min_price', true);
        if ($min <= 0) {
            $min = torob_scraper_get_fallback_min_price($id);
        }

        $diff = ($cheapest > 0) ? ($price - $cheapest) : null;

        $result[] = [
            'id'       => $pid,
            'name'     => $product->get_name(),
            'type'     => $type,
            'price'    => $price,
            'cheapest'=> $cheapest,
            'diff'     => $diff,
            'min'      => $min
        ];
    }

    wp_send_json_success($result);
});

// هوک PHP برای حذف محصولات از لیست
add_action('wp_ajax_torob_scraper_remove_products_from_list', function () {
    check_ajax_referer('torob-scraper-nonce', 'security');

    if (!current_user_can('edit_products')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $list_id     = intval($_POST['list_id'] ?? 0);
    $product_ids = array_map('intval', $_POST['product_ids'] ?? []);

    if (!$list_id || empty($product_ids)) {
        wp_send_json_error('اطلاعات ناقص');
    }

    $existing = get_post_meta($list_id, '_torob_scraper_product_ids', true);
    if (!is_array($existing)) $existing = [];

    $remaining = array_diff($existing, $product_ids);

    update_post_meta($list_id, '_torob_scraper_product_ids', $remaining);

    wp_send_json_success('محصولات حذف شدند.');
});


//تغییر نام یک اسکرپ لیست
add_action('wp_ajax_torob_scraper_rename_scrap_list', function () {
  check_ajax_referer('torob-scraper-nonce', 'security');

  if (!current_user_can('edit_products')) {
      wp_send_json_error('دسترسی غیرمجاز');
  }

  $list_id = intval($_POST['list_id'] ?? 0);
  $new_name = sanitize_text_field($_POST['new_name'] ?? '');

  if (!$list_id || !$new_name) {
      wp_send_json_error('شناسه یا نام جدید معتبر نیست.');
  }

  // بررسی تکراری نبودن نام
  $existing = get_page_by_title($new_name, OBJECT, 'torob_scrap_list');
  if ($existing && $existing->ID != $list_id) {
      wp_send_json_error('❌ لیستی با این نام قبلاً وجود دارد.');
  }

  wp_update_post([
    'ID'         => $list_id,
    'post_title' => $new_name
  ]);

  wp_send_json_success('نام لیست بروزرسانی شد.');
});



add_action('wp_ajax_torob_scraper_delete_scrap_list', function () {
    check_ajax_referer('torob-scraper-nonce', 'security');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $list_id = intval($_POST['list_id'] ?? 0);
    if (!$list_id || get_post_type($list_id) !== 'torob_scrap_list') {
        wp_send_json_error('شناسه لیست معتبر نیست.');
    }

    wp_delete_post($list_id, true);
    wp_send_json_success('لیست حذف شد.');
});
add_action('wp_ajax_torob_scraper_get_scrap_lists', function () {
    check_ajax_referer('torob-scraper-nonce', 'security');

    if (!current_user_can('edit_products')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $lists = get_posts([
        'post_type'      => 'torob_scrap_list',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ]);

    $result = [];
    foreach ($lists as $list) {
        $result[] = [
            'id'   => $list->ID,
            'name' => get_the_title($list),
        ];
    }

    wp_send_json_success($result);
});

// 📦 تست قیمت از سرویس فعال از طریق Ajax
add_action('wp_ajax_torob_test_scraper_ajax', function () {
    check_ajax_referer('torob-scraper-nonce', 'security');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }

    if (empty($_POST['test_url'])) {
        wp_send_json_error(['message' => 'لینک ارسال نشده است.']);
    }

    $test_url = esc_url_raw(wp_unslash($_POST['test_url']));

    if (!wp_http_validate_url($test_url)) {
        wp_send_json_error(['message' => 'لینک معتبر نیست.']);
    }

    require_once TOROB_SCRAPER_PATH . 'includes/scraper.php';

    $price = torob_scraper_get_price(trim($test_url));

    if ($price) {
        wp_send_json_success(['price' => number_format($price)]);
    } else {
        wp_send_json_error(['message' => 'عدم دریافت قیمت از سرویس فعال.']);
    }
});

// ✅ افزودن کرون‌جاب جدید
add_action('wp_ajax_torob_scraper_add_cron_job', function () {
   // error_log('✅ شروع torob_scraper_add_cron_job');

    check_ajax_referer('torob_cron_nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $name     = sanitize_text_field($_POST['cron_name'] ?? '');
    $action   = sanitize_text_field($_POST['cron_action'] ?? '');
    $list_id  = intval($_POST['cron_list_id'] ?? 0);
    $interval = sanitize_text_field(($_POST['cron_interval_value'] ?? '') . ' ' . ($_POST['cron_interval_unit'] ?? ''));

    if (!$name || !$action || !$list_id || !$interval) {
      //  error_log('❌ داده‌های ناقص: ' . json_encode($_POST));
        wp_send_json_error('مقادیر ورودی نامعتبر است.');
    }

    $jobs = get_option('torob_scraper_cron_jobs', []);
    $new_id = uniqid('cron_', true);

    $jobs[] = [
        'id'          => $new_id,
        'name'        => $name,
        'action_type' => $action,
        'scrap_lists' => [$list_id],
        'interval'    => $interval,
        'active'      => false,
        'last_run'    => null
    ];

    update_option('torob_scraper_cron_jobs', $jobs);

   // error_log("✅ کرون‌جاب جدید ذخیره شد: $new_id");
    $scrap_list_name = get_the_title($list_id) ?: '—';

    wp_send_json_success([
        'id'             => $new_id,
        'name'           => $name,
        'action_type'    => $action,
        'scrap_list_name'=> $scrap_list_name,
        'interval'       => $interval,
        'last_run'       => '—',
        'status'         => 'inactive',
        'details'        => ''
    ]);
});


// ✅ فعال یا غیرفعال کردن کرون‌جاب (به‌همراه زمان‌بندی واقعی)
add_action('wp_ajax_torob_scraper_toggle_cron_status', function () {
    check_ajax_referer('torob_cron_nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $job_id = sanitize_text_field($_POST['job_id'] ?? '');
    if (!$job_id) wp_send_json_error('شناسه نامعتبر است.');

    $jobs = get_option('torob_scraper_cron_jobs', []);
    $updated = false;

    foreach ($jobs as &$job) {
        if ($job['id'] === $job_id) {
            $job['active'] = !$job['active'];
            $updated = true;

            $interval_str = $job['interval'] ?? '1 day';
            [$value, $unit] = explode(' ', $interval_str);
            $interval_sec = 0;

            switch ($unit) {
                case 'minute': $interval_sec = intval($value) * 60; break;
                case 'hour':   $interval_sec = intval($value) * 3600; break;
                case 'day':    $interval_sec = intval($value) * 86400; break;
            }

            $schedule_key = 'torob_custom_' . $job_id;
            $hook_name = 'torob_scraper_run_job_' . $job_id;

            if ($job['active']) {
                // ⏱ اگر زمان‌بندی وجود نداشت، ایجاد کن
                if (!wp_next_scheduled($hook_name)) {
                    wp_schedule_event(time() + 10, $schedule_key, $hook_name);
                }
            } else {
                // ❌ لغو زمان‌بندی
                $timestamp = wp_next_scheduled($hook_name);
                if ($timestamp) {
                    wp_unschedule_event($timestamp, $hook_name, []);
                }
                // پاک‌سازی هر تعویق، ادامه، و ترانزیت دسته‌ای (بدون تغییر زمان‌بندی).
                wp_clear_scheduled_hook('torob_scraper_job_defer_' . $job_id);
                wp_clear_scheduled_hook('torob_scraper_job_cont_' . $job_id);
                delete_transient('torob_scraper_batch_' . $job_id);
            }

            break;
        }
    }

    if ($updated) {
        update_option('torob_scraper_cron_jobs', $jobs);
        wp_send_json_success(['new_status' => $job['active'] ? 'active' : 'inactive']);
    } else {
        wp_send_json_error('کرون‌جاب پیدا نشد.');
    }
});

// ✅ تعریف زمان‌بندی‌های اختصاصی براساس job_id
add_filter('cron_schedules', function ($schedules) {
    $jobs = get_option('torob_scraper_cron_jobs', []);
    foreach ($jobs as $job) {
        $job_id = $job['id'];
        $interval_str = $job['interval'] ?? '1 day';
        [$value, $unit] = explode(' ', $interval_str);
        $interval_sec = 0;

        switch ($unit) {
            case 'minute': $interval_sec = intval($value) * 60; break;
            case 'hour':   $interval_sec = intval($value) * 3600; break;
            case 'day':    $interval_sec = intval($value) * 86400; break;
        }

        if ($interval_sec > 0) {
            $schedules['torob_custom_' . $job_id] = [
                'interval' => $interval_sec,
                'display'  => "Torob Job $job_id ($interval_sec ثانیه)"
            ];
        }
    }
    return $schedules;
});



// ✅ دریافت لیست کرون‌جاب‌ها
add_action('wp_ajax_torob_scraper_get_cron_jobs', function () {
    check_ajax_referer('torob_cron_nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $jobs = get_option('torob_scraper_cron_jobs', []);
    $data = [];

    foreach ($jobs as $job) {
        $list_id = $job['scrap_lists'][0] ?? 0;

        // آیا لیست وجود دارد؟
        $list_exists = $list_id && get_post($list_id);

        $scrap_list_name = $list_exists ? get_the_title($list_id) : '❌ لیست حذف شده';
        $hook_name = 'torob_scraper_run_job_' . $job['id'];
        $next_timestamp = wp_next_scheduled($hook_name);
//        $next_run = $next_timestamp ? date_i18n('Y-m-d H:i:s', $next_timestamp) : '—';
        $next_run       = $next_timestamp 
            ? gmdate('Y-m-d\TH:i:s\Z', $next_timestamp) // UTC in ISO 8601
            : '—';
        $product_count = 0;
        if ($list_exists) {
            //// NOTE: هماهنگ با متای استاندارد ذخیره محصولات لیست: _torob_scraper_product_idsبه جای استفاده از _torob_list_products
            $ids = get_post_meta($list_id, '_torob_scraper_product_ids', true);
            if (is_array($ids)) {
                $product_count = count($ids);
            }
        }

        $details = $list_exists ? "📦 $product_count محصول" : "⚠️ لیست حذف شده";

        $data[] = [
            'id'              => $job['id'],
            'name'            => $job['name'],
            'action_type'     => $job['action_type'],
            'scrap_list_name' => $scrap_list_name,
            'interval'        => $job['interval'],
//            'last_run'        => !empty($job['last_run']) ? date_i18n('Y-m-d H:i:s', strtotime($job['last_run'])) : '—',
            'last_run'        => !empty($job['last_run'])
                ? date('Y-m-d\TH:i:s', strtotime($job['last_run'])) // ❗ زمان محلی
                : '—',
            'next_run'        => $next_run,
            'details'         => $details,
            'status'          => $job['active'] ? 'active' : 'inactive'
        ];
    }

    wp_send_json_success($data);
});
// delete cron jobs
add_action('wp_ajax_torob_scraper_delete_cron_job', function () {
    check_ajax_referer('torob_cron_nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
    }

    $cron_id = isset($_POST['cron_id']) ? sanitize_text_field($_POST['cron_id']) : '';
    $crons_before = get_option('torob_scraper_cron_jobs', []);

    if (empty($cron_id)) {
        wp_send_json_error(['message' => 'شناسه کرون‌جاب ارسال نشده']);
    }

    // حذف در صورت وجود
    $found = false;
    foreach ($crons_before as $index => $cron) {
        if (!empty($cron['id']) && $cron['id'] === $cron_id) {
            if (!empty($cron['active'])) {
                wp_send_json_error(['message' => 'این کرون‌جاب فعال است. لطفاً قبل از حذف، آن را غیرفعال کنید.']);
            }

            unset($crons_before[$index]);
            update_option('torob_scraper_cron_jobs', array_values($crons_before));
            $found = true;
            // پاک‌سازی هر تعویق، ادامه، و ترانزیت دسته‌ای.
            wp_clear_scheduled_hook('torob_scraper_job_defer_' . $cron_id);
            wp_clear_scheduled_hook('torob_scraper_job_cont_' . $cron_id);
            delete_transient('torob_scraper_batch_' . $cron_id);
            break;
        }
    }

    if (!$found) {
        wp_send_json_error(['message' => 'کرون‌جاب پیدا نشد']);
    }

    wp_send_json_success(['message' => 'کرون‌جاب با موفقیت حذف شد']);
});

// ajax code for min price buttons on general tab
//<?php
// اطمینان از امنیت
if (!defined('ABSPATH')) exit;

require_once plugin_dir_path(__FILE__) . '../includes/min-prices.php';

/**
 * دکمه ۱: اعمال کف قیمت فروش تومانی (انبوه)
 */
add_action('wp_ajax_torob_apply_min_price_toman_bulk', function() {
    check_ajax_referer('apply_prices', 'security'); // ✅ هماهنگ با torobScraper.nonce

    if (!current_user_can('manage_options')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $percentage = isset($_POST['percentage']) ? floatval($_POST['percentage']) : 0;
    if ($percentage <= 0) {
        wp_send_json_error(['message' => '⛔ درصد نامعتبر است.']);
    }

    $updated = torob_apply_min_price_toman_bulk($percentage);
    wp_send_json_success(['message' => "✅ عملیات انجام شد. $updated محصول بروزرسانی شد."]);
});

/**
 * دکمه ۲: اعمال کف قیمت فروش ارزی (انبوه)
 */
add_action('wp_ajax_torob_apply_min_price_currency_bulk', function() {
    check_ajax_referer('apply_prices', 'security'); // ✅ هماهنگ با torobScraper.nonce

    if (!current_user_can('manage_options')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $percentage = isset($_POST['percentage']) ? floatval($_POST['percentage']) : 0;
    if ($percentage <= 0) {
        wp_send_json_error(['message' => '⛔ درصد نامعتبر است.']);
    }

    $updated = torob_apply_min_price_currency_bulk($percentage);
    wp_send_json_success(['message' => "✅ عملیات انجام شد. $updated محصول بروزرسانی شد."]);
});

/**
 * دکمه ۳: بروزرسانی کف قیمت فروش تومانی محصولات وابسته به ارز
 */
add_action('wp_ajax_torob_update_min_price_toman_currency', function() {
    check_ajax_referer('apply_prices', 'security'); // ✅ هماهنگ با torobScraper.nonce

    if (!current_user_can('manage_options')) {
        wp_send_json_error('دسترسی غیرمجاز');
    }

    $force = isset($_POST['force']) && $_POST['force'] === 'yes';

    $result = torob_update_min_price_toman_currency($force);
    if ($result['status'] === 'no_change') {
        wp_send_json_error([
            'message' => $result['message'],
            'confirm_needed' => true
        ]);
    } else {
        wp_send_json_success(['message' => $result['message']]);
    }
});
