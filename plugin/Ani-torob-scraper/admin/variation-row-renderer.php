<?php
if (!defined('ABSPATH')) exit;

function torob_scraper_render_variation_row($variation, $parent_id) {
    $price     = (float) get_post_meta($variation->ID, '_regular_price', true);
    $min       = (float) get_post_meta($variation->ID, '_torob_scraper_min_price', true);
    $discount  = (float) get_post_meta($variation->ID, '_torob_scraper_discount', true);
    if (!$discount) {
        $discount = (float) get_option('torob_scraper_competitive_discount', 10000);
    }
    $cheapest = (float) get_post_meta($parent_id, '_torob_scraper_cheapest_price', true);
    $diff     = ($cheapest > 0) ? ($price - $cheapest) : null;
//    $suggested = ($cheapest > 0) ? max($min, $cheapest - $discount) : null;
    $suggested = (
        $cheapest > 0 &&
        $cheapest != $price &&
        $cheapest >= 0.8 * $min
    ) ? max($min, $cheapest - $discount) : null;

    echo '<tr id="torob-row-' . $variation->ID . '" class="torob-sub-variation torob-variation-row" data-parent-id="' . $parent_id . '">';
    echo '<td><input type="checkbox" name="selected_products[]" value="' . esc_attr($variation->ID) . '"></td>';

    // 🟦 نام محصول (از والد)
    echo '<td>' . esc_html(get_the_title($parent_id)) . '</td>';

    // 🟨 ویژگی متغیر (مثل رنگ)
    $variation_product = wc_get_product($variation->ID);
    $attributes = $variation_product->get_attributes();
    $decoded_values = array_map('urldecode', array_values($attributes));
    $attribute_string = implode(' / ', $decoded_values);
    echo '<td>' . esc_html($attribute_string) . '</td>';

    // 🟩 ستون جدید: نوع قیمت (ارزی / تومانی)
    $is_currency_based = get_post_meta($variation->ID, '_mnswmc_active', true) === 'yes';
    echo '<td>
        <select name="torob_price_type[' . $variation->ID . ']">
            <option value="toman" ' . selected(!$is_currency_based, true, false) . '>تومانی</option>
            <option value="currency" ' . selected($is_currency_based, true, false) . '>ارزی</option>
        </select>
    </td>';

    echo '<td>' . ($variation_product->is_in_stock() ? 'موجود' : 'ناموجود') . '</td>';
    echo '<td class="our-price">' . number_format($price) . ' تومان</td>';
    echo '<td>' . ($cheapest > 0 ? number_format($cheapest) . ' تومان' : 'نامشخص') . '</td>';
    echo '<td class="price-diff ' . ($diff <= 0 ? 'price-diff-green' : 'price-diff-red') . '">' .
         (is_numeric($diff) ? number_format($diff) . ' تومان' : '—') . '</td>';
//    echo '<td class="min-price"><input type="number" name="torob_variation_min[' . $variation->ID . ']" value="' . esc_attr($min) . '" /></td>';
    // 🟦 ستون کف قیمت فروش (تومانی / ارزی)
    $is_currency_based = get_post_meta($variation->ID, '_mnswmc_active', true) === 'yes';

    // نرخ ارز برای محاسبه
    $currency_id = get_post_meta($variation->ID, '_mnswmc_currency_id', true);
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

    // متاهای کف قیمت
    $min_toman    = (float) get_post_meta($variation->ID, '_torob_scraper_min_price', true);
    $min_currency = (float) get_post_meta($variation->ID, '_torob_scraper_min_price_currency', true);

    if ($is_currency_based) {
        // متغیر ارزی: تومانی محاسبه‌ای (readonly و گرد شده به هزار)، ارزی قابل ویرایش
        $display_toman = ($min_currency > 0 && $rate > 0) 
            ? round($min_currency * $rate, -3) 
            : round($min_toman, -3);

        echo '<td class="min-price">
            <input type="number" step="1" value="' . esc_attr($display_toman) . '" readonly />
            <span class="unit-label">تومان</span>
          </td>';
        echo '<td class="min-price-currency">
            <input type="number" step="0.01" name="torob_variation_min_currency[' . $variation->ID . ']" value="' . esc_attr(number_format((float)$min_currency, 2, '.', '')) . '" />
          </td>';
    } else {
        // متغیر تومانی: تومانی قابل ویرایش (عدد صحیح)، ارزی محاسبه‌ای با دو رقم اعشار
        $display_currency = ($rate > 0 && $min_toman > 0) 
            ? number_format(round($min_toman / $rate, 2), 2, '.', '') 
            : '';

        echo '<td class="min-price">
                <input type="number" step="1" name="torob_variation_min[' . $variation->ID . ']" value="' . esc_attr((int)$min_toman) . '" />
                    <span class="unit-label">تومان</span>
              </td>';
        echo '<td class="min-price-currency">
                <input type="number" step="0.01" value="' . esc_attr($display_currency) . '" readonly />
              </td>';
    }


    echo '<td class="discount-input"><input type="number" name="torob_variation_discount[' . $variation->ID . ']" value="' . esc_attr($discount) . '" /></td>';
    echo '<td class="suggested-price"><input type="number" value="' . (is_numeric($suggested) ? esc_attr($suggested) : '') . '" readonly /></td>';

    // ستون خالی برای تراز کردن با ردیف اصلی (جای لینک ترب)
    echo '<td></td>';

    echo '</tr>';

}


