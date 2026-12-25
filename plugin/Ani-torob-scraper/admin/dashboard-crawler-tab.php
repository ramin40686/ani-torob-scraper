<?php
if (!defined('ABSPATH')) exit;

// دریافت لیست سرویس‌ها
$services = get_option('torob_scraper_crawl_services', [
    [ 'id' => 'vercel_proxy', 'name' => 'Vercel Proxy', 'url' => 'https://torob-proxy.vercel.app', 'active' => true ]
]);

// ساخت id یکتا ساده (مثلاً svc_xxxxxx)
function torob_generate_service_id() {
    return 'svc_' . substr(md5(uniqid('', true)), 0, 6);
}

// ذخیره تغییرات
if (isset($_POST['torob_save_crawlers'])) {
    $names = $_POST['services']['name'] ?? [];
    $urls = $_POST['services']['url'] ?? [];
    $actives = $_POST['services']['active'] ?? [];
    $ids = $_POST['services']['id'] ?? [];

    $new_services = [];
    foreach ($names as $i => $name) {
        $id = !empty($ids[$i]) ? sanitize_text_field($ids[$i]) : torob_generate_service_id();
        $new_services[] = [
            'id'     => $id,
            'name'   => sanitize_text_field($name),
            'url'    => esc_url_raw($urls[$i]),
            'active' => isset($actives[$i])
        ];
    }

    update_option('torob_scraper_crawl_services', $new_services);
    echo '<div class="notice notice-success"><p>✅ تغییرات با موفقیت ذخیره شد.</p></div>';
    echo '<script>setTimeout(function() { location.reload(); }, 1000);</script>';
}

// تست سرویس فعال (فرم تست)
if ( isset($_POST['torob_test_scraper']) && !empty($_POST['test_url']) ) {
    $services = get_option('torob_scraper_crawl_services', []);
    $active_services = array_filter($services, function($svc) {
        return !empty($svc['active']) && !empty($svc['url']);
    });

    if (count($active_services) !== 1) {
        echo '<div class="notice notice-error"><p>⚠️ لطفاً فقط یک سرویس را فعال نگه دارید و سپس دکمه "ذخیره تغییرات" را بزنید.<br>پس از آن دوباره تست را انجام دهید.</p></div>';
    } else {
        require_once plugin_dir_path(__FILE__) . '../includes/scraper.php';
        $test_price = torob_scraper_get_price( trim($_POST['test_url']), 'MANUAL_TEST' );

        if ($test_price !== false) {
            echo '<div class="notice notice-success"><p>✅ قیمت دریافت‌شده: ' . esc_html($test_price) . ' تومان</p></div>';
        } else {
            echo '<div class="notice notice-error"><p>❌ دریافت قیمت موفق نبود. لطفاً مطمئن شوید که لینک معتبر است و سرویس فعال درست کار می‌کند.</p></div>';
        }
    }
}

?>

<h3>🔧 مدیریت سرویس‌های کرال</h3>
<form method="post">
    <table id="torob-crawler-table" class="widefat torob-crawler-table">
        <thead><tr><th>نام</th><th>آدرس</th><th>فعال</th><th>☠</th></tr></thead>
        <tbody>
            <?php foreach ($services as $index => $svc): ?>
            <tr>
                <td>
                    <input type="hidden" name="services[id][]" value="<?php echo esc_attr($svc['id']); ?>" />
                    <input type="text" name="services[name][]" value="<?php echo esc_attr($svc['name']); ?>" />
                </td>
                <td><input type="text" name="services[url][]" value="<?php echo esc_url($svc['url']); ?>" /></td>
                <td><input type="checkbox" name="services[active][<?php echo $index; ?>]" value="1" <?php checked($svc['active'], true); ?> /></td>
                <td><span class="torob-remove-service">✖</span></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p class="torob-crawler-actions">
        <button id="torob-add-crawler-service" class="button">➕ افزودن سرویس جدید</button>
        <button type="submit" name="torob_save_crawlers" class="button button-primary">📂 ذخیره تغییرات</button>
    </p>
</form>

<hr>
<h3>🧪 تست سرویس فعال</h3>
<form id="torob-test-form" method="post">
    <p>
        <label for="test_url">🔗 لینک محصول ترب:</label><br>
        <input type="url" 
               id="test_url" 
               name="test_url" 
               style="width: 100%;" 
               required 
               placeholder="لطفا یک لینک محصول  ترب را جهت تست وارد کنید">
        <input type="hidden" name="torob_test_scraper" value="1">
    </p>
    <p style="margin: 0 0 10px; color: #555; font-size: 13px;">
        ⚠️ لطفا فقط یک سرویس را انتخاب و ذخیره نموده، سپس برای تست سرویس فعال اقدام کنید.
    </p>
    <p>
        <button type="submit" class="button button-secondary">📥 دریافت قیمت</button>
    </p>
</form>



<div id="torob-test-result" class="notice" style="margin-top:1rem;"></div>
