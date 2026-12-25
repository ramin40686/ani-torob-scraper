<?php
/**
 * Plugin Name: Torob Scraper
 * Description: استخراج کمترین قیمت از سایت ترب برای محصولات ووکامرس و بروزرسانی خودکار قیمت فروش.
 * Version: 1.0.0
 * Author: Ramin Naeemi
 */

defined('ABSPATH') || exit;

define('TOROB_SCRAPER_PATH', plugin_dir_path(__FILE__));
define('TOROB_SCRAPER_URL', plugin_dir_url(__FILE__));

// بارگذاری فایل‌های افزونه
require_once TOROB_SCRAPER_PATH . 'includes/functions-cron.php';
require_once TOROB_SCRAPER_PATH . 'admin/ajax-handler.php';
require_once TOROB_SCRAPER_PATH . 'includes/meta-box.php';
require_once TOROB_SCRAPER_PATH . 'includes/scraper.php';
require_once TOROB_SCRAPER_PATH . 'includes/updater.php';
require_once TOROB_SCRAPER_PATH . 'admin/dashboard-page.php';
require_once TOROB_SCRAPER_PATH . 'includes/rest-api.php';
require_once TOROB_SCRAPER_PATH . 'admin/variation-row-renderer.php';
require_once TOROB_SCRAPER_PATH . 'includes/lists-post-type.php';
//require_once TOROB_SCRAPER_PATH . 'includes/min-prices.php';
// اسکریپت‌ها و استایل‌ها
add_action('admin_enqueue_scripts', function($hook) {
    if ($hook === 'woocommerce_page_torob-scraper-dashboard') {
        wp_enqueue_script('torob-scraper-dashboard', TOROB_SCRAPER_URL . 'assets/js/dashboard.js', ['jquery'], '1.0', true);
        wp_enqueue_style('torob-scraper-admin-style', TOROB_SCRAPER_URL . 'assets/css/admin-style.css', [], '1.0');
        wp_localize_script('torob-scraper-dashboard', 'torobScraper', [
            'nonce'         => wp_create_nonce('apply_prices'),
            'list_nonce'    => wp_create_nonce('torob-scraper-nonce'),
            'cron_nonce'    => wp_create_nonce('torob_cron_nonce'),
            'ajax_url'      => admin_url('admin-ajax.php'),
        ]);
    }
    if ($hook === 'toplevel_page_torob_scraper') {
        wp_enqueue_script('torob-admin-scripts', TOROB_SCRAPER_URL . 'assets/js/admin-scripts.js', ['jquery'], '1.0', true);
    }
});

// پاکسازی کرون‌جاب هنگام غیرفعال‌سازی افزونه
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('torob_scraper_cron_event');
});

// بررسی وضعیت چک‌باکس و ثبت رویداد کرون در زمان بارگذاری افزونه
add_action('init', function () {
    if (get_option('torob_scraper_enable_daily_update') && !wp_next_scheduled('torob_scraper_cron_event')) {
        wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event');
    }
});

// حذف یا افزودن رویداد زمان‌بندی هنگام تغییر مقدار چک‌باکس
add_action('update_option_torob_scraper_enable_daily_update', function ($old_value, $new_value) {
    if ($new_value && !wp_next_scheduled('torob_scraper_cron_event')) {
        wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event');
    } elseif (!$new_value) {
        wp_clear_scheduled_hook('torob_scraper_cron_event');
    }
}, 10, 2);

// زیرمنوی افزونه در پنل مدیریت
add_action('admin_menu', function () {
    add_submenu_page(
        'woocommerce',
        'Torob Scraper',
        'Torob Scraper',
        'manage_options',
        'torob-scraper-dashboard',
        'torob_scraper_dashboard_page'
    );
});

// ✅ اجرای واقعی کرون‌جاب‌ها هنگام فراخوانی توسط wp-cron
add_action('init', function () {
    $jobs = get_option('torob_scraper_cron_jobs', []);

    foreach ($jobs as $job) {
        if (empty($job['id'])) continue;

        $hook_name = 'torob_scraper_run_job_' . $job['id'];

        add_action($hook_name, function () use ($job) {
            $job_id = $job['id'];
            $timestamp = current_time('Y-m-d H:i:s');
            torob_scraper_log_debug_cron("{$timestamp} 🔁 اجرای کرون‌جاب: {$job_id}");

            $list_ids = $job['scrap_lists'] ?? [];
            if (empty($list_ids)) {
                torob_scraper_log_debug_cron("{$timestamp} ⚠️ لیست‌های خالی در کرون {$job_id}");
                return;
            }

            $product_ids = [];
            foreach ($list_ids as $list_id) {
                $ids = get_post_meta($list_id, '_torob_scraper_product_ids', true);
                if (is_array($ids)) $product_ids = array_merge($product_ids, $ids);
            }

            $product_ids = array_unique(array_map('intval', $product_ids));

            if (empty($product_ids)) {
                torob_scraper_log_debug_cron("{$timestamp} ❌ هیچ محصولی یافت نشد برای کرون {$job_id}");
                return;
            }

            switch ($job['action_type']) {
                case 'check':
                    $results = torob_scraper_check_prices_for_ids($product_ids);
                    torob_scraper_log_debug_cron("{$timestamp} ✅ بررسی قیمت انجام شد ({$job_id}) برای " . count($results) . " محصول");
                    break;

                case 'apply':
                    $results = torob_scraper_apply_prices_for_ids($product_ids);
                    torob_scraper_log_debug_cron("{$timestamp} ✅ اعمال قیمت انجام شد ({$job_id}) برای " . count($results) . " محصول");
                    break;

                case 'check_apply':
                    $results_check = torob_scraper_check_prices_for_ids($product_ids);
                    torob_scraper_log_debug_cron("{$timestamp} ✅ بررسی قیمت انجام شد ({$job_id}) برای " . count($results_check) . " محصول");
                    sleep(10);
                    $results_apply = torob_scraper_apply_prices_for_ids($product_ids);
                    torob_scraper_log_debug_cron("{$timestamp} ✅ اعمال قیمت انجام شد ({$job_id}) برای " . count($results_apply) . " محصول");
                    break;

                default:
                    torob_scraper_log_debug_cron("{$timestamp} ❌ عملیات نامعتبر برای کرون {$job_id}");
                    return;
            }

            $jobs_all = get_option('torob_scraper_cron_jobs', []);
            foreach ($jobs_all as &$j) {
                if ($j['id'] === $job_id) {
                    $j['last_run'] = current_time('mysql');
                    break;
                }
            }
            update_option('torob_scraper_cron_jobs', $jobs_all);
            torob_scraper_log_debug_cron("{$timestamp} 🕓 به‌روزرسانی زمان آخرین اجرا برای {$job_id}");
        });
    }
});


// ثبت مقدار اولیه درصد کف قیمت فروش پیش‌فرض هنگام فعال‌سازی افزونه
function torob_scraper_activate() {
    if (get_option('torob_scraper_fallback_min_percent') === false) {
        add_option('torob_scraper_fallback_min_percent', 99);
    }
}
register_activation_hook(__FILE__, 'torob_scraper_activate');

// غیر فعال کردن فوتر پیشخوان وردپرس
// torob-scraper.php

if (is_admin()) {
    // حذف متن و نسخه وردپرس از فوتر پیشخوان
    add_filter('admin_footer_text', '__return_empty_string');
    add_filter('update_footer', '__return_empty_string', 11);
}
