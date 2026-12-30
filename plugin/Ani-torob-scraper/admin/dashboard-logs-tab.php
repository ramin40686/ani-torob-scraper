<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// مسیر فایل لاگ خلاصه
$log_file = __DIR__ . '/torob-scraper-log.txt';
$debug_file_path = __DIR__ . '/torob-scraper-debug.txt';

// فرم ذخیره تنظیمات
if ( isset($_POST['torob_debug_mode_nonce']) && wp_verify_nonce($_POST['torob_debug_mode_nonce'], 'save_debug_mode') ) {
    update_option('torob_scraper_debug_mode', !empty($_POST['torob_debug_mode']) ? '1' : '0');
    echo '<div class="updated"><p>تنظیمات ذخیره شد.</p></div>';
}

// وضعیت فعلی لاگ کامل
$debug_mode = get_option('torob_scraper_debug_mode', '0');

// بررسی وجود فایل و خواندن محتوا
$logs = [];
if ( file_exists( $log_file ) ) {
    $lines = file( $log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
    $logs = array_reverse($lines); // نمایش جدیدترین لاگ‌ها در بالا
}

// فقط لاگ‌های 24 ساعت اخیر را نگه می‌داریم
$recent_logs = array_filter($logs, function($line) {
    if ( preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/', $line, $match) ) {
        $log_time = strtotime($match[1]);
        return $log_time >= ( time() - 86400 ); // 86400 ثانیه = 24 ساعت
    }
    return false;
});

// نمایش فقط 50 رکورد در ابتدا
$display_count = 50;
$total_logs = count($recent_logs);
$logs_to_show = array_slice($recent_logs, 0, $display_count);
?>

<div class="wrap">
  <h2>لاگ های دریافت قیمت از ترب و اعمال قیمت پیشنهادی</h2>

  <form method="post" style="margin-bottom:20px;padding:10px;background:#f9f9f9;border:1px solid #ccc">
    <?php wp_nonce_field('save_debug_mode', 'torob_debug_mode_nonce'); ?>
    <label>
      <input type="checkbox" name="torob_debug_mode" value="1" <?php checked($debug_mode, '1'); ?> />
      فعال‌سازی لاگ کامل (Debug Mode)  توجه: لطفا فقط در صورت نیاز به عیب یابی ، فعال کنید
    </label>
    <br/>
    <p style="margin-top:10px;">
      <input type="submit" class="button button-primary" value="ذخیره تنظیمات" />
    </p>
    <p>
      مسیر فایل دیباگ کامل: <code><?php echo esc_html($debug_file_path); ?></code>
      <?php if (file_exists($debug_file_path)) : ?>
        <a href="<?php echo esc_url(plugins_url('admin/torob-scraper-debug.txt', dirname(__FILE__))); ?>" target="_blank" class="button">🔍 باز کردن فایل</a>
      <?php endif; ?>
    </p>
  </form>

  <table class="widefat fixed">
    <thead>
      <tr>
        <th>زمان</th>
        <th>عملیات</th>
        <th>لینک محصول</th>
        <th>سرویس</th>
        <th>وضعیت</th>
        <th>قیمت (تومان)</th>
      </tr>
    </thead>
    <tbody id="torob-log-body">
      <?php if ( empty($logs_to_show) ) : ?>
        <tr><td colspan="6">لاگی در ۲۴ ساعت گذشته یافت نشد.</td></tr>
      <?php else: ?>
        <?php foreach ( $logs_to_show as $line ) :
          $parts = explode("\t", $line);
          if (count($parts) < 6) continue;
          list($datetime, $action, $url, $service_name, $status, $price) = $parts;
        ?>
          <tr>
            <td><?php echo esc_html($datetime); ?></td>
            <td><?php echo esc_html($action); ?></td>
            <td><a href="<?php echo esc_url($url); ?>" target="_blank">مشاهده</a></td>
            <td><?php echo esc_html($service_name); ?></td>
            <td><?php echo esc_html($status); ?></td>
            <td><?php echo number_format($price); ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if ( $total_logs > $display_count ) : ?>
    <p style="margin-top:15px;text-align:center">
      <button id="load-more-logs" class="button">بارگذاری لاگ بیشتر</button>
    </p>
  <?php endif; ?>
</div>

<script>
jQuery(document).ready(function($) {
  let offset = <?php echo $display_count; ?>;
  const allLogs = <?php echo json_encode(array_values($recent_logs), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

  $('#load-more-logs').on('click', function() {
    const $tbody = $('#torob-log-body');
    let next = allLogs.slice(offset, offset + 50);
    offset += 50;

    next.forEach(line => {
      const parts = line.split('\t');
      if (parts.length < 6) return;

      const tr = document.createElement('tr');

      const td1 = document.createElement('td');
      td1.textContent = parts[0];
      tr.appendChild(td1);

      const td2 = document.createElement('td');
      td2.textContent = parts[1];
      tr.appendChild(td2);

      const td3 = document.createElement('td');
      let safeUrl = null;
      try {
        const parsed = new URL(parts[2]);
        if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
          safeUrl = parsed.href;
        }
      } catch (e) {}
      if (safeUrl) {
        const a = document.createElement('a');
        a.href = safeUrl;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        a.textContent = 'مشاهده';
        td3.appendChild(a);
      } else {
        td3.textContent = parts[2];
      }
      tr.appendChild(td3);

      const td4 = document.createElement('td');
      td4.textContent = parts[3];
      tr.appendChild(td4);

      const td5 = document.createElement('td');
      td5.textContent = parts[4];
      tr.appendChild(td5);

      const td6 = document.createElement('td');
      td6.textContent = Number(parts[5]).toLocaleString();
      tr.appendChild(td6);

      $tbody.append(tr);
    });

    if (offset >= allLogs.length) {
      $(this).remove();
    }
  });
});
</script>
