<?php
// ✅ تابع کمکی: کف قیمت پیش‌فرض در صورت نبود مقدار مشخص‌شده
if (!function_exists('torob_scraper_get_fallback_min_price')) {
    function torob_scraper_get_fallback_min_price($product_id) {
        $option_percent = (float) get_option('torob_scraper_fallback_min_percent', 99);
        $product = wc_get_product($product_id);
        if (!$product) return 0;

        $current_price = (float) $product->get_regular_price();
        if ($option_percent > 0 && $current_price > 0) {
            return round($current_price * $option_percent / 100);
        }

        return 0;
    }
}
