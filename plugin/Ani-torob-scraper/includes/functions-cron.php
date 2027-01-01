<?php
if (!defined('ABSPATH')) exit;
// در ابتدای فایل function-cron.php یا ajax-handler.php:
if (!function_exists('torob_scraper_get_fallback_min_price')) {
    require_once plugin_dir_path(__FILE__) . '/../includes/pricing-helpers.php';
}
if (!function_exists('torob_scraper_log_debug_apply')) {
    require_once plugin_dir_path(__FILE__) . '/../includes/scraper.php';
}

// 📦 بارگذاری درصد پیش‌فرض کف قیمت فروش اگر قیمت تعیین نشده باشد
//require_once plugin_dir_path(__FILE__) . '/../includes/pricing-helpers.php';
function torob_scraper_apply_prices_for_ids($ids) {
    $result = [];
    $processed_ids = [];

    foreach ($ids as $id) {
        if (in_array($id, $processed_ids)) continue;

        $product = wc_get_product($id);
        if (!$product) continue;

        // 🔹 محصول ساده
        if ($product->is_type('simple')) {
            $min = (float)get_post_meta($id, '_torob_scraper_min_price', true);
            if ($min <= 0) {
                $min = torob_scraper_get_fallback_min_price($id);
                update_post_meta($id, '_torob_scraper_min_price', $min);
            }

            $discount = (float)get_post_meta($id, '_torob_scraper_discount', true);
            $cheapest = (float)get_post_meta($id, '_torob_scraper_cheapest_price', true);
//            $suggested = ($cheapest > 0) ? max($min, $cheapest - $discount) : $min;
            if (
                $cheapest > 0 &&
                $cheapest != $product->get_regular_price() &&
                $cheapest >= 0.8 * $min
            ) {
                $suggested = max($min, $cheapest - $discount);
            } else {
                $suggested = $product->get_regular_price();
            }

            if ($suggested > 0) {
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
                

                // ✅ ثبت در لاگ دیباگ اگر حالت دیباگ فعال باشد
                torob_scraper_log_debug_apply(
                    $id,
                    $suggested,
                    $min,
                    $discount,
                    $cheapest,
                    $rate > 0 ? $rate : null,
                    ($is_currency_based && $rate > 0) ? $price_in_currency : null
                );
                }

                $result[] = ['id' => $id, 'type' => 'simple', 'new_price' => $suggested];
            }
        }


        // 🔹 محصول متغیر
        elseif ($product->is_type('variable')) {
            $cheapest = (float)get_post_meta($id, '_torob_scraper_cheapest_price', true);
            $children = $product->get_children();
            $updated_count = 0;

            foreach ($children as $variation_id) {
                $variation = wc_get_product($variation_id);
                if (!$variation || !$variation->is_type('variation')) continue;

                $min = (float)get_post_meta($variation_id, '_torob_scraper_min_price', true);
                if ($min <= 0) {
                    $min = torob_scraper_get_fallback_min_price($variation_id);
                    update_post_meta($variation_id, '_torob_scraper_min_price', $min);
                }                
                $discount = (float)get_post_meta($variation_id, '_torob_scraper_discount', true);
//                $suggested = ($cheapest > 0) ? max($min, $cheapest - $discount) : $min;
                if (
                    $cheapest > 0 &&
                    $cheapest != $variation->get_regular_price() &&
                    $cheapest >= 0.8 * $min
                ) {
                    $suggested = max($min, $cheapest - $discount);
                } else {
                    $suggested = $variation->get_regular_price();
                }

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
                

                // ✅ ثبت لاگ دیباگ برای هر ورییشن
                torob_scraper_log_debug_apply(
                    $variation_id,
                    $suggested,
                    $min,
                    $discount,
                    $cheapest,
                    ($rate > 0 ? $rate : null),
                    ($is_currency_based && $rate > 0) ? $price_in_currency : null
                );
                }

                $updated_count++;
                $processed_ids[] = $variation_id;
            }


            // اگر هیچ متغیری بروزرسانی نشد، بروزرسانی روی والد انجام شود
//            if ($updated_count === 0) {
//                $min = (float)get_post_meta($id, '_torob_scraper_min_price', true);
//                if ($min <= 0) {
//                    $min = torob_scraper_get_fallback_min_price($id);
//                    update_post_meta($id, '_torob_scraper_min_price', $min);
//                }
//                $discount = (float)get_post_meta($id, '_torob_scraper_discount', true);
//                $suggested = ($cheapest > 0) ? max($min, $cheapest - $discount) : $min;
//
//                $is_currency_based = get_post_meta($id, '_mnswmc_active', true) === 'yes';
//                $currency_id = get_post_meta($id, '_mnswmc_currency_id', true);
//                $rate = $currency_id ? (float)get_post_meta($currency_id, '_mnswmc_currency_value', true) : 0;
//                if ($is_currency_based && $rate > 0) {
//                    $price_in_currency = round($suggested / $rate, 2);
//                    update_post_meta($id, '_mnswmc_regular_price', $price_in_currency);
//                } else {
//                    $product->set_regular_price($suggested);
//                    $product->save();
//                }
//            }
//
//            $result[] = ['id' => $id, 'type' => 'variable', 'updated_count' => $updated_count];
//        }

        // 🔹 متغیر مستقل
       } elseif ($product->is_type('variation')) {
            $parent_id = wp_get_post_parent_id($id);
            $variation = wp_get_post_product($id);  // child product
            $cheapest = (float)get_post_meta($parent_id, '_torob_scraper_cheapest_price', true);
            $min = (float)get_post_meta($id, '_torob_scraper_min_price', true);
            if ($min <= 0) {
                $min = torob_scraper_get_fallback_min_price($id);
                update_post_meta($id, '_torob_scraper_min_price', $min);
            }
            $discount = (float)get_post_meta($id, '_torob_scraper_discount', true);
//            $suggested = ($cheapest > 0) ? max($min, $cheapest - $discount) : $min;
            if (
                $cheapest > 0 &&
                $cheapest != $variation->get_regular_price() &&
                $cheapest >= 0.8 * $min
            )  {
                $suggested = max($min, $cheapest - $discount);
            } else {
                $suggested = $variation->get_regular_price();
            }                  
                    
            if ($suggested > 0) {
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

                
                // ✅ ثبت لاگ دیباگ
                torob_scraper_log_debug_apply(
                    $id,
                    $suggested,
                    $min,
                    $discount,
                    $cheapest,
                    ($rate > 0 ? $rate : null),
                    ($is_currency_based && $rate > 0) ? $price_in_currency : null
                ); 
                }

                $result[] = ['id' => $id, 'type' => 'variation', 'new_price' => $suggested];
            }
        }

        $processed_ids[] = $id;
    }

    return $result;
}

//I add check function hear to test. And ewvery thing is ok
function torob_scraper_check_prices_for_ids($ids, &$lock_token = null, $batch_key = null) {
    $result = [];
    foreach ($ids as $id) {
        $product = wc_get_product($id);
        if (!$product) continue;

        if ($product->is_type('simple') || $product->is_type('variable')) {
            $url = get_post_meta($id, '_torob_scraper_link', true);
            if (!$url) continue;

            $price = torob_scraper_get_price($url, 'CHECK', $lock_token, $batch_key);
            if ($lock_token === false) {
                // Lock lost during check — stop processing immediately.
                break;
            }
            if ($price > 0) {
                update_post_meta($id, '_torob_scraper_cheapest_price', $price);
                $result[] = ['id' => $id, 'cheapest_price' => $price];
            }
        }
    }
    return $result;
}