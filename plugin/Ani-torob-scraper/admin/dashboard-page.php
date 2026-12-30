<?php
if (!defined('ABSPATH')) exit;

// ذخیره تغییرات فرم محصولات
if (is_admin() && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['torob_link'])) {
    check_admin_referer('torob-scraper-dashboard', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to do this.', 'torob-scraper'));
    }

    // 🟢 محصولات اصلی
    foreach ($_POST['torob_link'] as $product_id => $link) {
        $product_id = intval($product_id);

        // لینک همیشه امن شده و ذخیره می‌شود
        $link = esc_url_raw($link);
        update_post_meta($product_id, '_torob_scraper_link', $link);

        // دریافت مقادیر ورودی (فقط در صورتی که در POST وجود داشته باشند)
        $has_min = isset($_POST['torob_min'][$product_id]) && trim($_POST['torob_min'][$product_id]) !== '';
        $min_raw = $has_min ? $_POST['torob_min'][$product_id] : null;
        $min = $has_min ? floatval($min_raw) : null;

        $has_min_currency = isset($_POST['torob_min_currency'][$product_id]) && trim($_POST['torob_min_currency'][$product_id]) !== '';
        $min_currency_raw = $has_min_currency ? $_POST['torob_min_currency'][$product_id] : null;
        $min_currency = $has_min_currency ? floatval($min_currency_raw) : null;

        $has_discount = isset($_POST['torob_discount'][$product_id]) && trim($_POST['torob_discount'][$product_id]) !== '';
        $discount = $has_discount ? floatval($_POST['torob_discount'][$product_id]) : null;

        // ذخیره تخفیف تنها در صورت ارسال
        if ($has_discount) {
            update_post_meta($product_id, '_torob_scraper_discount', $discount);
        }

        // تعیین نوع قیمت (اگر ارسال شده، ذخیره می‌کنیم؛ در غیر اینصورت دست‌نخورده می‌ماند)
        $price_type = isset($_POST['torob_price_type'][$product_id]) ? $_POST['torob_price_type'][$product_id] : null;
        if ($price_type !== null) {
            // (اختیاری) می‌توان نوع انتخابی را نیز ثبت کرد؛ اگر لازم نیست، خط بعدی را حذف کن.
            update_post_meta($product_id, '_torob_price_type', $price_type);
        }

        // نرخ ارز مرتبط با محصول (اگر موجود باشد)
        $currency_id = get_post_meta($product_id, '_mnswmc_currency_id', true);
        if (empty($currency_id)) {
            $currency_id = get_option('torob_scraper_default_currency_id', '');
        }
        $rate = 0;
        if (!empty($currency_id)) {
            $rate = (float) get_post_meta($currency_id, '_mnswmc_currency_value', true);
            if (empty($rate)) {
                $rate = (float) get_post_meta($currency_id, '_mnswmc_rate', true); // fallback
            }
        }

        // اگر نوع قیمت ارسال شده، براساس آن تصمیم بگیر
        if ($price_type === 'currency') {
            // محصول ارزی: اگر مقدار ارزی ارسال شده باشد، آن را ذخیره کن و معادل تومانی را محاسبه و ذخیره کن
            if ($has_min_currency) {
                // ذخیره مقدار ارزی با دو رقم اعشار
                update_post_meta($product_id, '_torob_scraper_min_price_currency', number_format($min_currency, 2, '.', ''));

                if ($rate > 0) {
                    $calculated_min = intval(round($min_currency * $rate, -3)); // گرد به هزار و تبدیل به عدد صحیح
                    $current_min = get_post_meta($product_id, '_torob_scraper_min_price', true);

                    if ($current_min === '' || floatval($current_min) != floatval($calculated_min)) {
                        update_post_meta($product_id, '_torob_scraper_min_price', $calculated_min);
                    }
                }
            }
            // اگر مقدار ارزی ارسال نشده، مقادیر قبلی دست‌نخورده باقی می‌مانند
        } else {
            // محصول تومانی: اگر مقدار تومانی ارسال شده باشد، آن را ذخیره کن و معادل ارزی را محاسبه و ذخیره کن
            if ($has_min) {
                // ذخیره تومانی به صورت عدد صحیح (یکان تومان)
                $to_store_min = intval(round($min));
                update_post_meta($product_id, '_torob_scraper_min_price', $to_store_min);

                if ($rate > 0) {
                    $calculated_currency = round($to_store_min / $rate, 2);
                    $current_currency = get_post_meta($product_id, '_torob_scraper_min_price_currency', true);

                    if ($current_currency === '' || floatval($current_currency) != floatval($calculated_currency)) {
                        update_post_meta($product_id, '_torob_scraper_min_price_currency', number_format($calculated_currency, 2, '.', ''));
                    }
                }
            }
            // اگر مقدار تومانی ارسال نشده، مقادیر قبلی دست‌نخورده باقی می‌مانند
        }
    }

    // 🟢 متغیرها - کف قیمت (تومانی) — فقط آنهایی که واقعاً مقدار ارسال شده دارند را به‌روز کن
    if (isset($_POST['torob_variation_min']) && is_array($_POST['torob_variation_min'])) {
        foreach ($_POST['torob_variation_min'] as $variation_id => $min_raw) {
            // اگر فیلد موجود باشد اما خالی باشد (مثلاً '') از آن رد می‌شویم
            if (!isset($min_raw) || trim($min_raw) === '') continue;

            $variation_id = intval($variation_id);
            $min = floatval($min_raw);

            // ذخیره تومانی ورییشن به صورت عدد صحیح (یکان تومان)
            $to_store_min = intval(round($min));
            update_post_meta($variation_id, '_torob_scraper_min_price', $to_store_min);

            // محاسبه معادل ارزی و ذخیره (اگر نرخ موجود باشد)
            $product_id  = wp_get_post_parent_id($variation_id);
            $currency_id = get_post_meta($product_id, '_mnswmc_currency_id', true);
            if (empty($currency_id)) {
                $currency_id = get_option('torob_scraper_default_currency_id', '');
            }
            $rate = $currency_id ? floatval(get_post_meta($currency_id, '_mnswmc_currency_value', true)) : 0;
            if ($rate > 0 && $to_store_min > 0) {
                $calculated_currency = round($to_store_min / $rate, 2);
                $current_currency = get_post_meta($variation_id, '_torob_scraper_min_price_currency', true);
                if ($current_currency === '' || floatval($current_currency) != floatval($calculated_currency)) {
                    update_post_meta($variation_id, '_torob_scraper_min_price_currency', number_format($calculated_currency, 2, '.', ''));
                }
            }
        }
    }

    // 🟢 متغیرها - کف قیمت ارزی — فقط آنهایی که واقعاً مقدار ارسال شده دارند را به‌روز کن
    if (isset($_POST['torob_variation_min_currency']) && is_array($_POST['torob_variation_min_currency'])) {
        foreach ($_POST['torob_variation_min_currency'] as $variation_id => $min_currency_raw) {
            if (!isset($min_currency_raw) || trim($min_currency_raw) === '') continue;

            $variation_id = intval($variation_id);
            $min_currency = floatval($min_currency_raw);

            // ذخیره مقدار ارزی با دو رقم اعشار
            update_post_meta($variation_id, '_torob_scraper_min_price_currency', number_format($min_currency, 2, '.', ''));

            // محاسبه معادل تومانی و ذخیره (اگر نرخ موجود باشد)
            $product_id  = wp_get_post_parent_id($variation_id);
            $currency_id = get_post_meta($product_id, '_mnswmc_currency_id', true);
            if (empty($currency_id)) {
                $currency_id = get_option('torob_scraper_default_currency_id', '');
            }
            $rate = $currency_id ? floatval(get_post_meta($currency_id, '_mnswmc_currency_value', true)) : 0;
            if ($rate > 0 && $min_currency > 0) {
                $calculated_min = intval(round($min_currency * $rate, -3));
                $current_min = get_post_meta($variation_id, '_torob_scraper_min_price', true);
                if ($current_min === '' || floatval($current_min) != floatval($calculated_min)) {
                    update_post_meta($variation_id, '_torob_scraper_min_price', $calculated_min);
                }
            }
        }
    }

    // 🟢 متغیرها - تخفیف
    if (isset($_POST['torob_variation_discount']) && is_array($_POST['torob_variation_discount'])) {
        foreach ($_POST['torob_variation_discount'] as $variation_id => $discount_raw) {
            if (!isset($discount_raw) || trim($discount_raw) === '') continue;
            update_post_meta(intval($variation_id), '_torob_scraper_discount', floatval($discount_raw));
        }
    }

    // 🟢 نوع قیمت (تومانی/ارزی) — بهبود یافته (این بخش فقط حالت فعال/غیرفعال ارزی را تنظیم می‌کند
    // و در مورد قیمت ارزی اصلی ( _mnswmc_regular_price ) تبدیل را تنها وقتی انجام می‌دهد که قیمت ارزی وجود نداشته باشد)
    if (isset($_POST['torob_price_type']) && is_array($_POST['torob_price_type'])) {
        foreach ($_POST['torob_price_type'] as $product_id => $price_type) {
            $product_id = intval($product_id);

            if ($price_type === 'currency') {
                // 1) فعال‌سازی حالت ارزی
                update_post_meta($product_id, '_mnswmc_active', 'yes');

                // 2) ست کردن ارز پیش‌فرض اگر خالی است
                $currency_id = get_post_meta($product_id, '_mnswmc_currency_id', true);
                if (empty($currency_id)) {
                    $currency_id = get_option('torob_scraper_default_currency_id', '');
                    if (!empty($currency_id)) {
                        update_post_meta($product_id, '_mnswmc_currency_id', $currency_id);
                    }
                }

                // 3) ست کردن نوع وابستگی پیش‌فرض اگر خالی است
                $dependence_type = get_post_meta($product_id, '_mnswmc_dependence_type', true);
                if (empty($dependence_type)) {
                    $dependence_type = get_option('torob_scraper_default_dependence_type', 'simple');
                    update_post_meta($product_id, '_mnswmc_dependence_type', $dependence_type);
                }

                // 4) تبدیل قیمت تومانی → ارزی **فقط در صورتی که قیمت ارزی از قبل ثبت نشده باشد**
                $existing_currency_price = get_post_meta($product_id, '_mnswmc_regular_price', true);
                if ($existing_currency_price === '' || $existing_currency_price === null) {
                    // مقدار قیمت تومانی فعلی (از متای ووکامرس)
                    $regular_price = get_post_meta($product_id, '_regular_price', true);
                    if ($regular_price === '' || $regular_price === null) {
                        // fallback: از آبجکت محصول بخوان
                        $prod_obj = wc_get_product($product_id);
                        $regular_price = $prod_obj ? (string)$prod_obj->get_regular_price() : '';
                    }

                    if ($regular_price !== '' && !empty($currency_id)) {
                        // نرخ ارز را از متاِ ارز بخوان؛ چند کلید ممکن است موجود باشد — بررسی می‌کنیم
                        $rate = get_post_meta($currency_id, '_mnswmc_currency_value', true);
                        if (empty($rate)) {
                            $rate = get_post_meta($currency_id, '_mnswmc_rate', true); // fallback
                        }

                        if (!empty($rate) && floatval($rate) > 0) {
                            // نحوه‌ی گرد کردن:  تا از صفر شدن قیمت تومانی جلوگیری شود.
                            $new_currency_price = round(floatval($regular_price) / floatval($rate), 2);
                            update_post_meta($product_id, '_mnswmc_regular_price', $new_currency_price);
                        }
                    }
                }

            } else {
                // برگشت به حالت تومانی: فقط حالت ارزی را غیرفعال می‌کنیم.
                delete_post_meta($product_id, '_mnswmc_active');
            }
        }
    }

    // پیام موفقیت
    echo '<div class="updated notice is-dismissible"><p>✔ تغییرات با موفقیت ذخیره شدند.</p></div>';
}



function torob_scraper_render_products_tab() {
    include_once __DIR__ . '/dashboard-products-table.php';
}

function torob_scraper_render_general_tab() {
    include_once __DIR__ . '/dashboard-general-tab.php';
}

function torob_scraper_render_crawler_tab() {
    include_once __DIR__ . '/dashboard-crawler-tab.php';
}

function torob_scraper_render_logs_tab() {
    include_once __DIR__ . '/dashboard-logs-tab.php';
}

function torob_scraper_render_help_tab() {
    include_once __DIR__ . '/dashboard-help-tab.php';
}

function torob_scraper_get_variable_product_price($product) {
    if (! $product->is_type('variable')) return 0;

    $default_attributes = $product->get_default_attributes();
    $variations = $product->get_available_variations();

    foreach ($variations as $variation) {
        if (!isset($variation['attributes'])) continue;
        $match = true;
        foreach ($default_attributes as $key => $val) {
            $attr_key = 'attribute_' . $key;
            if (!isset($variation['attributes'][$attr_key]) || $variation['attributes'][$attr_key] != $val) {
                $match = false;
                break;
            }
        }
        if ($match && $variation['is_in_stock']) {
            return (float) $variation['display_regular_price'];
        }
    }

    $children = $product->get_children();
    $min_price = null;
    foreach ($children as $child_id) {
        $child = wc_get_product($child_id);
        if ($child && $child->is_in_stock() && $child->get_regular_price() > 0) {
            $price = (float) $child->get_regular_price();
            if (is_null($min_price) || $price < $min_price) {
                $min_price = $price;
            }
        }
    }

    return $min_price ?? 0;
}

function torob_scraper_dashboard_page() {
?>
<div class="wrap">
    <h1>Torob Scraper مدیریت</h1>
    <h2 class="nav-tab-wrapper">
        <a href="#general" class="nav-tab">عمومی</a>
        <a href="#crawler" class="nav-tab">سرویس کرال</a>
        <a href="#products" class="nav-tab">اسکرپ محصولات</a>
        <a href="#logs" class="nav-tab">لاگ‌ها</a>
        <a href="#help" class="nav-tab">راهنما</a>
    </h2>
    <div id="torob-tab-content">
        <div id="tab-general" class="torob-tab-section" style="display:none;">
            <?php torob_scraper_render_general_tab(); ?>
        </div>
        <div id="tab-crawler" class="torob-tab-section" style="display:none;">
            <?php torob_scraper_render_crawler_tab(); ?>
        </div>
        <div id="tab-products" class="torob-tab-section" style="display:none;">
            <?php torob_scraper_render_products_tab(); ?>
        </div>
        <div id="tab-logs" class="torob-tab-section" style="display:none;">
            <?php torob_scraper_render_logs_tab(); ?>
        </div>
        <div id="tab-help" class="torob-tab-section" style="display:none;">
            <?php torob_scraper_render_help_tab(); ?>
        </div>
    </div>
</div>

<style>
    .torob-tab-section { padding-top: 20px; }
    .torob-crawler-table input[type="text"] { width: 100%; }
    .torob-crawler-actions { margin-top: 10px; }
    .torob-crawler-actions button { margin-right: 5px; }
    .torob-remove-service { color: red; cursor: pointer; font-weight: bold; }
</style>
<script>
    jQuery(document).ready(function($){
        const lastTab = localStorage.getItem('torob_active_tab');
        if (lastTab) {
            $('.nav-tab').removeClass('nav-tab-active');
            $('.torob-tab-section').hide();
            $(`.nav-tab[href="#${lastTab}"]`).addClass('nav-tab-active');
            $(`#tab-${lastTab}`).show();
        } else {
            $('.nav-tab').first().addClass('nav-tab-active');
            $('.torob-tab-section').first().show();
        }

        $('.nav-tab-wrapper a').click(function(e){
            e.preventDefault();
            $('.nav-tab').removeClass('nav-tab-active');
            $(this).addClass('nav-tab-active');

            $('.torob-tab-section').hide();
            let tabId = $(this).attr('href').replace('#', 'tab-');
            $('#' + tabId).show();
            localStorage.setItem('torob_active_tab', $(this).attr('href').replace('#', ''));
        });

        $('#torob-add-crawler-service').click(function(e){
            e.preventDefault();
            let row = `<tr>
                <td><input type="text" name="services[name][]" placeholder="نام سرویس" /></td>
                <td><input type="text" name="services[url][]" placeholder="آدرس سرویس" /></td>
                <td><input type="checkbox" name="services[active][]" value="1" checked /></td>
                <td><span class="torob-remove-service">✖</span></td>
            </tr>`;
            $('#torob-crawler-table tbody').append(row);
        });

        $(document).on('click', '.torob-remove-service', function(){
            $(this).closest('tr').remove();
        });
    });
</script>
<?php
}

add_action('admin_init', function () {
    // ثبت گزینه کاهش قیمت رقابتی
    register_setting('torob_scraper_settings_group', 'torob_scraper_competitive_discount');

    // 🔧 ثبت گزینه درصد کف قیمت (برای حل مشکل ذخیره نشدن)
    register_setting('torob_scraper_settings_group', 'torob_scraper_fallback_min_percent');
    // 🟩 این خط رو اضافه کن:
    register_setting('torob_scraper_settings_group', 'torob_scraper_enable_daily_update');
    // بخش تنظیمات عمومی
    add_settings_section('default', 'تنظیمات عمومی', null, 'torob_scraper_settings');
    
    // فیلد کاهش رقابتی
    add_settings_field('torob_scraper_competitive_discount', 'مقدار کاهش قیمت رقابتی (تومان)', function () {
        $val = get_option('torob_scraper_competitive_discount', 10000);
        echo '<input type="number" name="torob_scraper_competitive_discount" value="' . esc_attr($val) . '" />';
    }, 'torob_scraper_settings', 'default');
    // 🟦 ثبت گزینه ارز پیش‌فرض برای محصولات ارزی
    register_setting('torob_scraper_settings_group', 'torob_scraper_default_currency_id');

    // 🟧 ثبت گزینه نوع وابستگی پیش‌فرض
    register_setting('torob_scraper_settings_group', 'torob_scraper_default_dependence_type');

});
