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
require_once TOROB_SCRAPER_PATH . 'includes/cron-coordinator.php';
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
    // رویداد روزانه (موجود).
    wp_clear_scheduled_hook('torob_scraper_cron_event');

    // رویدادهای ادامه و تعویق روزانه.
    wp_clear_scheduled_hook('torob_scraper_daily_cont');
    wp_clear_scheduled_hook('torob_scraper_daily_defer');

    // رویدادهای هر کرون‌جاب اختصاصی + حذف ترانزیت‌های دسته‌ای.
    $jobs = get_option('torob_scraper_cron_jobs', []);
    foreach ($jobs as $job) {
        if (empty($job['id'])) continue;
        $job_id = $job['id'];
        wp_clear_scheduled_hook('torob_scraper_run_job_' . $job_id);
        wp_clear_scheduled_hook('torob_scraper_job_cont_' . $job_id);
        wp_clear_scheduled_hook('torob_scraper_job_defer_' . $job_id);
        delete_transient('torob_scraper_batch_' . $job_id);
    }

    // ترانزیت دسته‌ای روزانه.
    delete_transient('torob_scraper_batch_daily');

    // بازنشانی قفل اجرای مشترک به حالت آزاد.
    global $wpdb;
    $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = '0' WHERE option_name = %s",
        'torob_scraper_exec_lock'
    ));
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
    // رویداد روزانه (H-01: اتصال رویداد روزانه به تابع به‌روزرسانی).
    add_action('torob_scraper_cron_event', 'torob_scraper_run_auto_update');

    // رویداد ادامه روزانه.
    add_action('torob_scraper_daily_cont', function () {
        torob_scraper_handle_cron_dispatch(null, 'continuation');
    });

    // رویداد تعویق روزانه (بازتلاش با منبع deferral — اجرای تازه نمی‌سازد).
    add_action('torob_scraper_daily_defer', function () {
        torob_scraper_handle_cron_dispatch(null, 'deferral');
    });

    $jobs = get_option('torob_scraper_cron_jobs', []);
    foreach ($jobs as $job) {
        if (empty($job['id'])) continue;
        $job_id = $job['id'];

        // رویداد کاری (تکرارشونده).
        add_action('torob_scraper_run_job_' . $job_id, function () use ($job) {
            torob_scraper_handle_cron_dispatch($job, 'recurring');
        });

        // رویداد ادامه.
        add_action('torob_scraper_job_cont_' . $job_id, function () use ($job) {
            torob_scraper_handle_cron_dispatch($job, 'continuation');
        });

        // رویداد تعویق (بازتلاش با منبع deferral — اجرای تازه نمی‌سازد).
        add_action('torob_scraper_job_defer_' . $job_id, function () use ($job) {
            torob_scraper_handle_cron_dispatch($job, 'deferral');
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
