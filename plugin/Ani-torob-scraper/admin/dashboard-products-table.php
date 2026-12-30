<?php
if (!defined('ABSPATH')) exit;

// تابع استخراج قیمت پیش‌فرض یا ارزان‌ترین متغیر برای محصولات متغیر
if (!function_exists('torob_scraper_get_variable_product_price')) {
    function torob_scraper_get_variable_product_price($product) {
        if (!$product->is_type('variable')) return (float) $product->get_regular_price();

        $default_attributes = $product->get_default_attributes();
        $variations = $product->get_available_variations();

        // بررسی متغیر پیش‌فرض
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
            if ($match && $variation['is_in_stock'] && $variation['display_regular_price'] > 0) {
                return (float) $variation['display_regular_price'];
            }
        }

        // اگر پیش‌فرض نداشت، ارزان‌ترین متغیر موجود را پیدا کن
        $children = $product->get_children();
        $min_price = null;
        foreach ($children as $child_id) {
            $child = wc_get_product($child_id);
            if ($child && $child->is_in_stock()) {
                $child_price = (float) $child->get_regular_price();
                if ($child_price > 0 && (is_null($min_price) || $child_price < $min_price)) {
                    $min_price = $child_price;
                }
            }
        }

        return $min_price ?? 0;
    }
}

// دریافت ورودی فیلترها از فرم
$search_term = sanitize_text_field($_POST['torob_search'] ?? '');
$link_filter = sanitize_text_field($_POST['torob_link_filter'] ?? 'all');
$stock_filter = sanitize_text_field($_POST['torob_stock_filter'] ?? 'all');
$type_filter = sanitize_text_field($_POST['torob_type_filter'] ?? 'all');
$category_filter = $_POST['torob_category_filter'] ?? [];
$price_type_filter = sanitize_text_field($_POST['torob_price_type_filter'] ?? 'all');
$sort_by = sanitize_text_field($_POST['torob_sort_by'] ?? 'none');

// ساخت query اصلی برای محصولات بر اساس فیلترها
$args = [
    'post_type'      => 'product',
    'posts_per_page' => 50,
    'post_status'    => 'publish',
    's'              => $search_term,
    'meta_query'     => [],
];

// فیلتر لینک ترب
if ($link_filter === 'has_link') {
    $args['meta_query'][] = [
        'key'     => '_torob_scraper_link',
        'compare' => '!=',
        'value'   => ''
    ];
} elseif ($link_filter === 'no_link') {
    $args['meta_query'][] = [
        'relation' => 'OR',
        [
            'key'     => '_torob_scraper_link',
            'compare' => 'NOT EXISTS'
        ],
        [
            'key'     => '_torob_scraper_link',
            'value'   => '',
            'compare' => '='
        ]
    ];
}

// فیلتر نوع محصول
if ($type_filter !== 'all') {
    $args['tax_query'][] = [
        'taxonomy' => 'product_type',
        'field'    => 'slug',
        'terms'    => $type_filter
    ];
}

// فیلتر دسته بندی
if (!empty($category_filter)) {
    $args['tax_query'][] = [
        'taxonomy' => 'product_cat',
        'field'    => 'term_id',
        'terms'    => array_map('intval', $category_filter)
    ];
}

// فیلتر نوع قیمت (تومانی/ارزی)
//if ($price_type_filter === 'toman') {
//    $args['meta_query'][] = [
//        'key'     => '_mnswmc_active',
//        'compare' => 'NOT EXISTS'
//    ];
//} elseif ($price_type_filter === 'currency') {
//    $args['meta_query'][] = [
//        'key'   => '_mnswmc_active',
//        'value' => 'yes'
//    ];
//}

// واکشی محصولات با فیلترهای بالا
$products = get_posts($args);

// مرتب‌سازی بر اساس اختلاف قیمت در صورت انتخاب کاربر
if (in_array($sort_by, ['diff_asc', 'diff_desc'])) {
    usort($products, function ($a, $b) use ($sort_by) {
        $a_product = wc_get_product($a->ID);
        $b_product = wc_get_product($b->ID);
        $a_price = $a_product->get_type() === 'variable' ? torob_scraper_get_variable_product_price($a_product) : (float) $a_product->get_regular_price();
        $b_price = $b_product->get_type() === 'variable' ? torob_scraper_get_variable_product_price($b_product) : (float) $b_product->get_regular_price();
        $a_cheapest = (float) get_post_meta($a->ID, '_torob_scraper_cheapest_price', true);
        $b_cheapest = (float) get_post_meta($b->ID, '_torob_scraper_cheapest_price', true);
        $a_diff = $a_cheapest > 0 ? $a_price - $a_cheapest : -999999;
        $b_diff = $b_cheapest > 0 ? $b_price - $b_cheapest : -999999;
        return $sort_by === 'diff_asc' ? $a_diff <=> $b_diff : $b_diff <=> $a_diff;
    });
}

// دریافت دسته‌ها و انواع محصولات برای نمایش در فرم فیلترها
$all_categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
$product_types = [
    'simple'   => 'ساده',
    'variable' => 'متغیر'
];

?>

<form method="post">
    
<?php
if (!defined('ABSPATH')) exit;
?>

<form method="post">
    <div style="margin-bottom:10px; display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end">

        <!-- 🔍 جستجوی محصول -->
        <div style="display: flex; flex-direction: column;">
            <label style="font-weight:bold; margin-bottom: 4px;">جستجوی محصول:</label>
            <input type="text" name="torob_search" placeholder="نام محصول..." value="<?= esc_attr($search_term) ?>" />
        </div>

        <!-- ✅ وضعیت موجودی -->
        <div style="display: flex; flex-direction: column;">
            <label style="font-weight:bold;">وضعیت موجودی:</label>
            <select name="torob_stock_filter">
                <option value="all" <?= $stock_filter === 'all' ? 'selected' : '' ?>>همه‌ی موجودی‌ها</option>
                <option value="in_stock" <?= $stock_filter === 'in_stock' ? 'selected' : '' ?>>موجود</option>
                <option value="out_of_stock" <?= $stock_filter === 'out_of_stock' ? 'selected' : '' ?>>ناموجود</option>
            </select>
        </div>

        <!-- ✅ لینک ترب -->
        <div style="display: flex; flex-direction: column;">
            <label style="font-weight:bold;">لینک ترب:</label>
            <select name="torob_link_filter">
                <option value="all" <?= $link_filter === 'all' ? 'selected' : '' ?>> همه </option>
                <option value="has_link" <?= $link_filter === 'has_link' ? 'selected' : '' ?>>دارای لینک ترب</option>
                <option value="no_link" <?= $link_filter === 'no_link' ? 'selected' : '' ?>>بدون لینک ترب</option>
            </select>
        </div>

        <!-- ✅ نوع محصول -->
        <div style="display: flex; flex-direction: column;">
            <label style="font-weight:bold;">نوع محصول:</label>
            <select name="torob_type_filter">
                <option value="all" <?= $type_filter === 'all' ? 'selected' : '' ?>>همه‌ی انواع</option>
                <?php foreach ($product_types as $key => $label): ?>
                    <option value="<?= esc_attr($key) ?>" <?= $type_filter === $key ? 'selected' : '' ?>><?= esc_html($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- ✅ نوع قیمت -->
        <div style="display: flex; flex-direction: column;">
            <label style="font-weight:bold;">نوع قیمت:</label>
            <select id="torob-price-type-filter" name="torob_price_type_filter">
                <option value="all" <?= $price_type_filter === 'all' ? 'selected' : '' ?>>همه</option>
                <option value="toman" <?= $price_type_filter === 'toman' ? 'selected' : '' ?>>تومانی</option>
                <option value="currency" <?= $price_type_filter === 'currency' ? 'selected' : '' ?>>ارزی</option>
            </select>
        </div>

        <!-- ✅ دسته‌بندی -->
        <div style="display: flex; flex-direction: column; position: relative;">
            <label style="font-weight: bold; margin-bottom: 4px;">دسته‌بندی:</label>
            <button type="button" class="button" id="toggle-category-filter">انتخاب دسته‌ها</button>
            <div id="category-filter-popup" style="position:absolute; z-index:999; top:110%; right:0; background:#fff; border:1px solid #ccc; padding:10px; max-height:300px; overflow:auto; display:none; min-width:200px; box-shadow:0 4px 10px rgba(0,0,0,0.1);">
                <label style="display:block; margin-bottom:5px; font-weight:bold">
                    <input type="checkbox" id="select-all-categories" /> همه دسته‌ها
                </label>
                <?php foreach ($all_categories as $cat): ?>
                    <label style="display:block; margin:2px 0">
                        <input type="checkbox" name="torob_category_filter[]" value="<?= $cat->term_id ?>" <?= in_array($cat->term_id, $category_filter) ? 'checked' : '' ?> />
                        <?= esc_html($cat->name) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ✅ مرتب‌سازی -->
        <div style="display: flex; flex-direction: column;">
            <label style="font-weight:bold;">ترتیب نمایش:</label>
            <select name="torob_sort_by">
                <option value="none" <?= $sort_by === 'none' ? 'selected' : '' ?>>بدون مرتب‌سازی</option>
                <option value="diff_asc" <?= $sort_by === 'diff_asc' ? 'selected' : '' ?>>اختلاف قیمت (صعودی)</option>
                <option value="diff_desc" <?= $sort_by === 'diff_desc' ? 'selected' : '' ?>>اختلاف قیمت (نزولی)</option>
            </select>
        </div>

        <!-- ✅ دکمه فیلتر -->
        <div style="display: flex; flex-direction: column;">
            <label>&nbsp;</label>
            <button type="submit" class="button button-primary">اعمال فیلترها</button>
        </div>
    </div>
</form>

<script>
    jQuery(document).ready(function($){
        $('#toggle-category-filter').on('click', function(e){
            e.preventDefault();
            $('#category-filter-popup').toggle();
        });

        $('#select-all-categories').on('change', function(){
            let checked = $(this).is(':checked');
            $('#category-filter-popup input[type=checkbox][name^="torob_category_filter"]').prop('checked', checked);
        });
    });
</script>
<!-- ♦ــــ بخش عملیات گروهی -->


<!-- جدول نمایش محصولات مانند نسخه‌ی موجود -->
<form method="post">
    <?php wp_nonce_field('torob-scraper-dashboard', 'nonce'); ?>

    <div style="margin: 10px 0;">
        <button id="bulk-check-button" type="button" class="button button-primary">بررسی قیمت گروهی</button>
        <button id="bulk-apply-button" type="button" class="button">اعمال قیمت پیشنهادی گروهی</button>
    </div>
    <div style="margin-top: 10px; padding: 8px 12px; background: #f0f8ff; border: 1px solid #007cba; border-radius: 5px; color: #007cba; font-size: 14px;">
        ℹ️ نکته: انتخاب هر محصول متغیر منجر به بروزرسانی همه متغیرهای آن خواهد شد و برعکس.
    </div>

    <!-- 🔹 فیلتر نوع قیمت (جدید) -->
    <div style="margin:10px 0;">
        <label for="torob-price-type-filter">فیلتر نوع قیمت: </label>
        <select id="torob-price-type-filter">
            <option value="">همه</option>
            <option value="تومانی">تومانی</option>
            <option value="ارزی">ارزی</option>
        </select>
    </div>


    <table id="torob-scraper-products-table" class="widefat fixed striped">
        <thead>
            <tr>
                <th>
                     <label style="display: flex; align-items: center; gap: 4px;">
                        انتخاب
                        <input type="checkbox" id="torob-select-all">
                     </label>
                </th>

                <th>نام محصول</th>
                <th>نوع</th>
                <th>نوع قیمت</th>
                <th>موجودی</th>
                <th>قیمت فعلی ما</th>
                <th>کمترین قیمت ترب</th>
                <th>اختلاف قیمت</th>
                <th>کف قیمت فروش (تومانی)</th>
                <th>کف قیمت فروش (ارزی)</th>
                <th>کاهش رقابتی</th>
                <th>قیمت پیشنهادی</th>
                <th>لینک ترب</th>
            </tr>
        </thead>
        <tbody>
            <?php
            // تابع کمکی: بازگرداندن نوع قیمت برای یک محصول (ساده/والد متغیر/فرزندان)
            
            if (!function_exists('wcpm_get_price_type')) {
                function wcpm_get_price_type($product_id) {
                    $product = wc_get_product($product_id);
                    if (!$product) return '—';

                    // 🟩 محصول ساده: مستقیم از متا بخوان
                    if ($product->is_type('simple')) {
                        $is_currency = get_post_meta($product_id, '_mnswmc_active', true) === 'yes';
                        return $is_currency ? 'currency' : 'toman';
                    }

                    // 🟩 محصول متغیر (والد): باید نوع همه فرزندان رو بررسی کنیم
                    if ($product->is_type('variable')) {
                        $children = $product->get_children();
                        if (empty($children)) return '—';

                        $types = [];
                        foreach ($children as $child_id) {
                            $child_is_currency = get_post_meta($child_id, '_mnswmc_active', true) === 'yes';
                            $types[] = $child_is_currency ? 'ارزی' : 'تومانی';
                        }

                        $types = array_values(array_unique($types));

                        if (count($types) === 1) {
                            return $types[0]; // همه فرزندان یکسان (یا همگی ارزی یا همگی تومانی)
                        }
                        return 'ارزی&تومانی'; // ترکیبی
                    }

                    return '—';
                }
            }

            
            foreach ($products as $post):
                $product   = wc_get_product($post->ID);
                $type      = $product->get_type();
                $link      = get_post_meta($post->ID, '_torob_scraper_link', true);
                $cheapest  = (float) get_post_meta($post->ID, '_torob_scraper_cheapest_price', true);
                $min_price = (float) get_post_meta($post->ID, '_torob_scraper_min_price', true);
                $discount  = (float) get_post_meta($post->ID, '_torob_scraper_discount', true);
                if (!$discount) $discount = (float) get_option('torob_scraper_competitive_discount', 10000);

                $price = $type === 'variable'
                    ? torob_scraper_get_variable_product_price($product)
                    : (float) $product->get_regular_price();

                $diff      = ($cheapest > 0) ? ($price - $cheapest) : null;
                $suggested = (
                    $cheapest > 0 &&
                    $cheapest != $product->get_regular_price() &&
                    $cheapest >= 0.8 * $min_price
                ) ? max($min_price, $cheapest - $discount) : null;
                //$suggested = ($cheapest > 0) ? max($min_price, $cheapest - $discount) : null;

                $stock_status = 'ناموجود';
                $in_stock = false;
                if ($type === 'simple' && $product->is_in_stock()) {
                    $in_stock = true;
                    $stock_status = 'موجود';
                } elseif ($type === 'variable') {
                    foreach ($product->get_children() as $child_id) {
                        $child = wc_get_product($child_id);
                        if ($child && $child->is_in_stock()) {
                            $in_stock = true;
                            $stock_status = 'موجود';
                            break;
                        }
                    }
                }

                // فیلتر موجودی
                if (($stock_filter === 'in_stock' && !$in_stock) || ($stock_filter === 'out_of_stock' && $in_stock)) {
                    continue;
                }
                ?>
                <tr id="torob-row-<?= $post->ID ?>">
                    <td><input type="checkbox" name="selected_products[]" class="torob-product-checkbox" value="<?= $post->ID ?>"></td>
                    <td><a href="<?= get_edit_post_link($post->ID); ?>" target="_blank"><?= esc_html($post->post_title); ?></a></td>
                    <td><?= ucfirst($type); ?></td>

                   <td class="price-type">
                        <?php
                        // استفاده از تابع کمکی برای خروجی نوع قیمت
                        $price_type = wcpm_get_price_type($post->ID); // 'ارزی' | 'تومانی' | 'ارزی&تومانی' | '—'

                        if ($type === 'simple') {
                            // برای محصول ساده: نمایش select قابل ذخیره
                            ?>
                            <select name="torob_price_type[<?= esc_attr($post->ID) ?>]">
                                <option value="toman" <?= $price_type === 'toman' ? 'selected' : '' ?>>تومانی</option>
                                <option value="currency" <?= $price_type === 'currency' ? 'selected' : '' ?>>ارزی</option>
                            </select>

                            <?php
                        } else {
                            // برای والد متغیر: فقط نمایش رشته (ارزی / تومانی / ارزی&تومانی / —)
                            echo esc_html($price_type);
                        }
                        ?>
                    </td>



                    <td><?= $stock_status ?></td>
                    <td class="our-price"><?= number_format($price) ?> تومان</td>
                    <td class="torob-price"><?= $cheapest > 0 ? number_format($cheapest) . ' تومان' : 'نامشخص' ?></td>
                    <td class="price-diff <?= $diff <= 0 ? 'price-diff-green' : 'price-diff-red' ?>">
                        <?= is_numeric($diff) ? number_format($diff) . ' تومان' : '—' ?>
                    </td>
                    <?php
                    // ---------- شروع بلوک جایگزین برای کف قیمت تومانی و ارزی ----------
                    // تعیین نوع قیمت (از تابع کمکی)
                    $price_type = wcpm_get_price_type($post->ID);

                    // نرمال‌سازی => اگر 'currency' یا حاوی 'ارزی' باشد محسوب می‌شود ارزی
                    $is_currency = ($price_type === 'currency' || mb_stripos($price_type, 'ارزی') !== false);

                    // نرخ ارز و آی‌دی ارز (فایل نوسان ممکن است ذخیره کند)
                    $currency_id = get_post_meta($post->ID, '_mnswmc_currency_id', true);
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

                    // متاهای ذخیره‌شده کف قیمت
                    $min_toman = (float) get_post_meta($post->ID, '_torob_scraper_min_price', true);
                    $min_currency = (float) get_post_meta($post->ID, '_torob_scraper_min_price_currency', true);

                    // اگر محصول متغیر است → مقدار هر دو ستون = بیشینه (max) فرزندان و فقط readonly
                    if ($type === 'variable') {
                        $child_ids = $product->get_children();
                        $child_max_toman = 0;
                        $child_max_currency = 0;

                        foreach ($child_ids as $cid) {
                            $ct = (float) get_post_meta($cid, '_torob_scraper_min_price', true);
                            if ($ct > $child_max_toman) $child_max_toman = $ct;

                            $cc = (float) get_post_meta($cid, '_torob_scraper_min_price_currency', true);
                            if ($cc > $child_max_currency) $child_max_currency = $cc;
                        }

                        $min_toman = $child_max_toman;
                        $min_currency = $child_max_currency;

                        echo '<td class="min-price"><input type="number" value="' . esc_attr($min_toman) . '" readonly /></td>';
                        echo '<td class="min-price-currency"><input type="number" step="0.01" value="' . esc_attr($min_currency) . '" readonly /></td>';
                    }
                    // اگر محصول ساده یا فرزند → بر اساس نوع قیمت
                    else {
                        if ($is_currency) {
                            // محصول ارزی: نمایش مقدار تومانی محاسبه‌شده (readonly) و فیلد ارزی قابل ویرایش
                            $display_toman = ($min_currency > 0 && $rate > 0) 
                                ? round($min_currency * $rate, -3) 
                                : round($min_toman, -3);
                            
                            echo '<td class="min-price"><input type="number" step="1" name="torob_min[' . $post->ID . ']" value="' . esc_attr($display_toman) . '" readonly />
                                <span class="unit-label">تومان</span>
                            </td>';

                            // ✅ مقدار ذخیره‌شده کف قیمت ارزی را بخوان (نه صفرسازی، نه کلید اشتباه)
                            $saved_currency = get_post_meta($post->ID, '_torob_scraper_min_price_currency', true);
                            if ($saved_currency === '') {
                                    $saved_currency = $min_currency; // fallback
                            }
                            echo '<td class="min-price-currency"><input type="number" step="0.01" name="torob_min_currency[' . $post->ID . ']" value="' . esc_attr(number_format((float)$saved_currency, 2, '.', '')) . '" />
                              </td>';

                        } else {
                            // محصول تومانی: فیلد تومانی قابل ویرایش
                            echo '<td class="min-price"><input type="number" step="1" name="torob_min[' . $post->ID . ']" value="' . esc_attr((int)$min_toman) . '" />
                                <span class="unit-label">تومان</span>
                                  </td>';                

                            // ستون ارزی فقط نمایشی (همیشه از روی تومانی محاسبه میشه)
                            $display_currency = ($rate > 0 && $min_toman > 0) 
                                ? number_format(round($min_toman / $rate, 2), 2, '.', '') 
                                : '';

                            echo '<td class="min-price-currency"><input type="number" step="0.01" value="' . esc_attr($display_currency) . '" readonly /></td>';
                        }
                    }

                    // ---------- پایان بلوک جایگزین ----------
                    ?>

                    <td class="discount-input">
                      <input type="number" name="torob_discount[<?= $post->ID ?>]" value="<?= esc_attr($discount); ?>" />
                    </td>
                    <td class="suggested-price">
                      <input type="number" name="torob_suggested[<?= $post->ID ?>]" value="<?= is_numeric($suggested) ? esc_attr($suggested) : '' ?>" readonly />
                    </td>
                    <td class="torob-link">
                      <input type="url" name="torob_link[<?= $post->ID ?>]" value="<?= esc_attr($link); ?>" />
                    </td>
                </tr>
                <?php
                if ($type === 'variable') {
                    foreach ($product->get_children() as $child_id) {
                        $child_post = get_post($child_id);
                        torob_scraper_render_variation_row($child_post, $post->ID);
                    }
                }
            endforeach;
            ?>
<script>
jQuery(document).ready(function($) {

    // ✅ انتخاب همه
    $('#torob-select-all').on('change', function() {
        let checked = $(this).is(':checked');
        $('input[name="selected_products[]"]').prop('checked', checked);
    });

    // 🔹 فیلتر نوع قیمت
    $('#torob-price-type-filter').on('change', function() {
        var want = $(this).val(); // 'all' | 'toman' | 'currency'

        $('#torob-scraper-products-table tbody tr').each(function() {
            var row = $(this);
            var parentIdAttr = row.attr('data-parent-id');
            var priceType = '';

            // 📌 حالت محصول ساده یا فرزند → از select بخون
            if (row.find('.price-type select').length) {
                priceType = row.find('.price-type select').val(); // 'toman' | 'currency'
            } else {
                // 📌 حالت والد → از متن بخون
                priceType = row.find('.price-type').text().trim();
            }

            // نرمال‌سازی
            priceType = (priceType || '').replace(/\s+/g, ' ').trim();

            var hasToman = (priceType.indexOf('toman') !== -1 || priceType.indexOf('تومانی') !== -1);
            var hasCurrency = (priceType.indexOf('currency') !== -1 || priceType.indexOf('ارزی') !== -1);

            var match = false;
            if (want === 'all') {
                match = true;
            } else if (want === 'toman') {
                match = hasToman;
            } else if (want === 'currency') {
                match = hasCurrency;
            }

            // 📌 نمایش/مخفی‌سازی والد و فرزندان
            if (typeof parentIdAttr === 'undefined') {
                // ردیف والد → همراه با فرزندانش
                var rawId = row.attr('id') || '';
                var pid = rawId.replace('torob-row-', '');
                var children = $('#torob-scraper-products-table tbody tr[data-parent-id="' + pid + '"]');

                if (match) {
                    row.show();
                    children.show();
                } else {
                    row.hide();
                    children.hide();
                }
            } else {
                // فرزند به تنهایی مدیریت نمی‌شه (توسط والد کنترل می‌شه)
                // اگر اینجا لازم بود، میشه رفتار مستقل هم اضافه کرد
            }
        });
    });

    // اجرا روی بارگذاری صفحه
    $('#torob-price-type-filter').trigger('change');

});
</script>




            
        </tbody>
    </table>

    </p>
    <?php
if (!defined('ABSPATH')) exit;

// ... ( کدهای اسکرپ لیست)
?>

<p style="display: flex; gap: 8px; margin-top: 20px;">
  <button type="submit" class="button button-secondary">📂 ذخیره تغییرات</button>
  <button type="button" class="button button-primary" id="torob-add-to-list">➕ افزودن به اسکرپ‌لیست</button>
</p>

<div id="torob-add-list-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); z-index:9999; background:#fff; padding:20px; border:1px solid #ccc; box-shadow:0 5px 20px rgba(0,0,0,0.3); width:400px; max-width:90%;">
  <h3 style="margin-top:0">📋 افزودن به اسکرپ‌لیست</h3>
  <div style="margin-bottom:10px">
    <label style="display:block; font-weight:bold; margin-bottom:4px;">انتخاب لیست موجود:</label>
    <select id="torob-existing-lists" style="width:100%;"></select>
  </div>
  <div style="text-align:center; margin:10px 0; color:#666; font-size:12px;">یا</div>
  <div style="margin-bottom:10px">
    <label style="display:block; font-weight:bold; margin-bottom:4px;">ساخت لیست جدید:</label>
    <input type="text" id="torob-new-list-name" placeholder="نام لیست جدید" style="width:100%;">
  </div>
  <div style="display:flex; justify-content: space-between; gap:10px;">
    <button class="button" id="torob-cancel-add-list">انصراف</button>
    <button class="button button-primary" id="torob-confirm-add-list">افزودن</button>
  </div>
</div>

<!-- 🝉 نمایش لیست‌های ساخته‌شده -->
<div id="torob-saved-lists" style="margin-top:20px; padding:15px; border:1px solid #ddd; background:#f9f9f9;">
  <h3>📋 اسکرپ‌لیست‌های ساخته‌شده</h3>
  <div id="torob-saved-lists-container">
    در حال بارگذاری لیست‌ها...
  </div>
</div>

<script>
jQuery(document).ready(function($){
  $('#torob-add-to-list').on('click', function(){
    $('#torob-new-list-name').val('');
    $('#torob-existing-lists').html('<option>در حال بارگذاری...</option>');
    $('#torob-add-list-modal').fadeIn();

    $.post(torobScraper.ajax_url, {
      action: 'torob_scraper_get_scrap_lists',
      security: torobScraper.list_nonce
    }, function(response){
      if (response.success && Array.isArray(response.data)) {
        const lists = response.data;
        if (lists.length > 0) {
          let options = '<option value="">-- انتخاب لیست موجود --</option>';
          lists.forEach(item => {
            options += `<option value="${item.id}">${item.name}</option>`;
          });
          $('#torob-existing-lists').html(options);
        } else {
          $('#torob-existing-lists').html('<option value="">هیچ لیستی وجود ندارد</option>');
        }
      } else {
        $('#torob-existing-lists').html('<option value="">خطا در دریافت لیست‌ها</option>');
      }
    });
  });

  $('#torob-cancel-add-list').on('click', function(){
    $('#torob-add-list-modal').fadeOut();
  });

  $('#torob-confirm-add-list').on('click', function(e){
    e.preventDefault();

    const selected_ids = $('input[name="selected_products[]"]:checked')
      .map(function(){ return $(this).val(); }).get();

    if (selected_ids.length === 0) {
      alert('❗ هیچ محصولی انتخاب نشده است.');
      return;
    }

    let list_id = $('#torob-existing-lists').val();
    const new_name = $('#torob-new-list-name').val().trim();

    if (list_id === 'در حال بارگذاری...') list_id = '';

    if (!list_id && new_name === '') {
      alert('❗ یک لیست را انتخاب یا ایجاد کنید.');
      return;
    }

    $.post(torobScraper.ajax_url, {
      action: 'torob_scraper_add_to_scrap_list',
      security: torobScraper.list_nonce,
      existing_list_id: list_id,
      new_list_name: new_name,
      selected_ids: selected_ids
    }, function(response){
      if (response.success) {
        alert('✅ ' + response.data.message);
        $('#torob-add-list-modal').fadeOut();
        loadTorobSavedLists();
      } else {
        alert('❌ خطا: ' + response.data);
      }
    });
  });

  function loadTorobSavedLists() {
    $.post(torobScraper.ajax_url, {
      action: 'torob_scraper_get_scrap_lists',
      security: torobScraper.list_nonce
    }, function(response){
      if (response.success && Array.isArray(response.data)) {
        const $container = $('#torob-saved-lists-container');
        $container.empty();
        if (response.data.length === 0) {
          $container.text('هیچ لیستی وجود ندارد.');
          return;
        }
        response.data.forEach(item => {
          $container.append(`
            <div data-list-id="${item.id}" style="margin-bottom:8px; display:flex; align-items:center; justify-content:space-between;">
              <span class="torob-list-name" style="cursor:pointer;"><strong>📌 ${item.name}</strong></span>
              <span>
                <button class="button small torob-edit-list" data-id="${item.id}" data-name="${item.name}">✏️</button>
                <button class="button small torob-delete-list" data-id="${item.id}">🗑</button>
              </span>
            </div>
          `);
        });
      }
    });
  }

  loadTorobSavedLists();

  $(document).on('click', '.torob-delete-list', function(e){
    e.stopPropagation();
    const listId = $(this).data('id');
    if (!confirm('آیا از حذف این لیست مطمئن هستید؟')) return;

    $.post(torobScraper.ajax_url, {
      action: 'torob_scraper_delete_scrap_list',
      security: torobScraper.list_nonce,
      list_id: listId
    }, function(response){
      if (response.success) {
        alert('✅ لیست حذف شد.');
        loadTorobSavedLists();
      } else {
        alert('❌ خطا در حذف لیست: ' + response.data);
      }
    });
  });

// 🔒 بستن پنل نمایش محصولات لیست
$('#torob-close-list').on('click', function() {
  $('#torob-list-products').hide().data('list-id', '');
  $('#torob-list-products-ul').empty();
});



//اسکریپت ویرایش نام اسکرپ لیست
$(document).on('click', '.torob-edit-list', function(e){
  e.stopPropagation();
  const listId = $(this).data('id');
  const currentName = $(this).data('name');
  const newName = prompt('📝 ویرایش نام لیست:', currentName);
  if (!newName || newName.trim() === '' || newName === currentName) return;

  $.post(torobScraper.ajax_url, {
    action: 'torob_scraper_rename_scrap_list',
    security: torobScraper.list_nonce,
    list_id: listId,
    new_name: newName.trim()
  }, function(response){
    if (response.success) {
      alert('✅ نام لیست تغییر کرد.');
      loadTorobSavedLists();
    } else {
      alert('❌ خطا در تغییر نام: ' + response.data);
    }
  });
});

// از اینجا
  // ✅ کلیک روی نام لیست برای نمایش محصولات آن همراه با موجود بودن
  $(document).on('click', '.torob-list-name', function () {
    const listId = $(this).closest('[data-list-id]').data('list-id');
    if (!listId) return;

    const listName = $(this).text().trim().replace(/^📌\s*/, '');
    $('#torob-list-products-title').text(`📦 محصولات داخل لیست "${listName}"`);
    // 📡 ارسال درخواست AJAX برای دریافت محصولات این لیست
    $.post(torobScraper.ajax_url, {
        action: 'torob_scraper_get_scrap_list_products',
        security: torobScraper.list_nonce,
        list_id: listId
    }, function (response) {
      if (response.success && Array.isArray(response.data)) {
        const $ul = $('#torob-list-products-ul');
        $ul.empty();
        $('#torob-list-products').show().data('list-id', listId);

        if (response.data.length === 0) {
          $ul.html('<li>🔸 این لیست خالی است.</li>');
          return;
        }

        // 📝 نمایش هر محصول با وضعیت موجود بودن
        response.data.forEach(p => {
          const diffStr = (typeof p.diff === 'number') ? ` - اختلاف: ${p.diff.toLocaleString()} تومان` : '';
          const stockStatus = (typeof p.stock_status === 'string' && p.stock_status === 'outofstock') ? '❌ ناموجود' : '✅ موجود';

          $ul.append(`
            <li style="margin-bottom:6px;">
              <label>
                <input type="checkbox" name="remove_ids[]" value="${p.id}" />
                ${p.name} (${p.type}) - ${p.price.toLocaleString()} تومان ${diffStr} - ${stockStatus}
              </label>
            </li>
          `);
        });
      } else {
        alert('❌ خطا در دریافت محصولات لیست');
      }
    });
  });

}); // ✅ پایان تابع document.ready
</script>
</form>
<!-- حذف محصولات از اسکرپ لیست -->
<div id="torob-list-products" style="margin-top: 20px; display: none;">
<h4 id="torob-list-products-title">📦 محصولات داخل لیست انتخاب‌شده:</h4>
<form id="torob-delete-products-form">
  <ul id="torob-list-products-ul" style="list-style:none; padding:0; margin:10px 0;"></ul>
  <div style="display: flex; justify-content: flex-start; gap: 10px; margin-top: 10px;">
    <button type="submit" class="button button-danger">🗑 حذف محصولات انتخاب‌شده</button>
    <button type="button" class="button button-secondary" id="torob-close-list">بستن لیست</button>
  </div>
</form>

    <ul id="torob-list-products-ul" style="list-style:none; padding:0; margin:10px 0;"></ul>
  </form>
</div>

<!-- پایان کدهای اسکرپ لیست -->

<!-- اسکریپت انتخاب همه -->
<?php
if (!defined('ABSPATH')) exit;

// ... بخش‌های قبل کماکان بدون تغییر باقی می‌ماند

?>

<!-- 🟩 فرم فیلترها و جدول محصولات (بدون تغییر تا قبل از بخش اسکریپت) -->

<script>
jQuery(document).ready(function($){
  // ✅ اسکریپت انتخاب همه چکباکس‌ها
  $('#torob-select-all').on('change', function () {
    const checked = $(this).is(':checked');
    $('input[name="selected_products[]"]').prop('checked', checked);
  });

  // ✅ اجرای عملیات گروهی
  $('#torob-bulk-run').on('click', function () {
    const action = $('#torob-bulk-action').val();
    const ids = $('input[name="selected_products[]"]:checked')
      .map(function () {
        return $(this).val();
      })
      .get();

    if (!action || ids.length === 0) {
      alert('\u0644\u0637\u0641\u0627\u064b \u06cc\u06a9 \u0639\u0645\u0644\u06cc\u0627\u062a \u0648 \u062d\u062f\u0627\u0642\u0644 \u06cc\u06a9 \u0645\u062d\u0635\u0648\u0644 \u0631\u0627 \u0627\u0646\u062a\u062e\u0627\u0628 \u06a9\u0646\u06cc\u062f.');
      return;
    }

    if (action === 'apply_prices') {
      $.post(torobScraper.ajax_url, {
        action: 'torob_scraper_bulk_apply_prices',
        security: torobScraper.list_nonce,
        ids: ids
      }, function (response) {
        console.log('📥 پاسخ سرور:', response);
        if (response.success) {
          alert('\u2705 \u0642\u06cc\u0645\u062a\u200c\u0647\u0627 \u0628\u0627 \u0645\u0648\u0641\u0642\u06cc\u062a \u0627\u0639\u0645\u0627\u0644 \u0634\u062f\u0646\u062f.');
          location.reload();
        } else {
          alert('\u274c \u062e\u0637\u0627 \u062f\u0631 \u0627\u0639\u0645\u0627\u0644 \u0642\u06cc\u0645\u062a\u200c\u0647\u0627: ' + (response.data || ''));
        }
      });
    } else {
      $.post(torobScraper.ajax_url, {
        action: 'torob_scraper_bulk_action',
        security: torobScraper.list_nonce,
        selected_ids: ids,
        bulk_action: action
      }, function (response) {
        if (response.success) {
          alert('\u2705 \u0639\u0645\u0644\u06cc\u0627\u062a \u0628\u0627 \u0645\u0648\u0641\u0642\u06cc\u062a \u0627\u0646\u062c\u0627\u0645 \u0634\u062f.');
          location.reload();
        } else {
          alert('\u274c \u062e\u0637\u0627: ' + response.data);
        }
      });
    }
  });

//هندل حذف محصول از اسکرپ لیست در جاوااسکریپت
$('#torob-delete-products-form').on('submit', function(e){
  e.preventDefault();

  const listId = $('#torob-list-products').data('list-id');
  const removeIds = $('input[name="remove_ids[]"]:checked')
    .map(function(){ return $(this).val(); }).get();

  if (!listId || removeIds.length === 0) {
    alert('❗ لطفاً محصولات مورد نظر برای حذف را انتخاب کنید.');
    return;
  }

  if (!confirm('آیا از حذف محصولات انتخاب‌شده مطمئن هستید؟')) return;

  $.post(torobScraper.ajax_url, {
    action: 'torob_scraper_remove_products_from_list',
    security: torobScraper.list_nonce,
    list_id: listId,
    product_ids: removeIds
  }, function(response){
    if (response.success) {
      alert('✅ محصولات حذف شدند.');
      console.log('✅ تریگر کلیک برای لیست ID =', listId);
      $('.torob-list-name[data-id="' + listId + '"]').trigger('click');
    } else {
      alert('❌ خطا در حذف: ' + response.data);
    }
  });
});

// بستن لیست اسکرپ

  // ✅ هشدار هنگام اجرای عملیات بدون ذخیره تغییرات
  let unsavedChanges = false;

  $(document).on('input', 'input[name^="torob_min"], input[name^="torob_discount"]', function () {
    unsavedChanges = true;
  });

  $(document).on('click', '.torob-btn-check, .torob-btn-apply', function (e) {
    if (unsavedChanges) {
      alert('\u26a0\ufe0f \u0644\u0637\u0641\u0627\u064b \u0627\u0628\u062a\u062f\u0627 \u062a\u063a\u06cc\u06cc\u0631\u0627\u062a \u0631\u0627 \u0630\u062e\u06cc\u0631\u0647 \u06a9\u0646\u06cc\u062f \u062a\u0627 \u0645\u062d\u0627\u0633\u0628\u0627\u062a \u0642\u06cc\u0645\u062a \u062f\u0642\u06cc\u0642 \u0627\u0646\u062c\u0627\u0645 \u0634\u0648\u062f.');
      e.preventDefault();
    }
  });
});
</script>
