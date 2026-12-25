<?php
if (!defined('ABSPATH')) exit;

add_filter('woocommerce_product_data_tabs', function($tabs) {
    $tabs['torob_scraper'] = array(
        'label'    => __('Torob Scraper', 'torob-scraper'),
        'target'   => 'torob_scraper_data',
        'class'    => array('show_if_simple', 'show_if_variable'),
        'priority' => 60,
    );
    return $tabs;
});

add_action('woocommerce_product_data_panels', function() {
    global $post;
    $product = wc_get_product($post->ID);
    $product_type = $product->get_type();

    $link         = get_post_meta($post->ID, '_torob_scraper_link', true);
    $cheapest     = (float) get_post_meta($post->ID, '_torob_scraper_cheapest_price', true);
    $discount     = (float) get_option('torob_scraper_competitive_discount', 10000);

    echo '<div id="torob_scraper_data" class="panel woocommerce_options_panel">';
    echo '<div class="options_group">';

    woocommerce_wp_text_input([
        'id'          => '_torob_scraper_link',
        'label'       => 'لینک محصول در ترب',
        'type'        => 'url',
        'placeholder' => 'https://torob.com/...',
        'desc_tip'    => true,
        'description' => 'لینک دقیق محصول در سایت ترب',
        'value'       => $link,
    ]);

    woocommerce_wp_text_input([
        'id'          => '_torob_scraper_discount',
        'label'       => 'مقدار کاهش برای رقابت (تومان)',
        'type'        => 'number',
        'description' => 'مبلغی که باید از قیمت ترب کمتر باشیم',
        'value'       => $discount,
    ]);

    echo '<p><strong>کمترین قیمت در ترب: </strong> <span id="torob_cheapest_price_display" data-value="' . $cheapest . '">' . ($cheapest ? wc_price($cheapest) : 'نامشخص') . '</span></p>';

    echo '<p>';
    if ($link) {
        echo '<a href="' . esc_url($link) . '" class="button" target="_blank">بررسی در ترب</a> ';
    }
    echo '<button type="button" class="button button-primary torob-check-price-btn" data-product-id="' . esc_attr($post->ID) . '">بررسی ترب</button>';
    echo '</p>';

    if ($product_type === 'variable') {
        echo '<h4>لیست متغیرها:</h4>';
        echo '<table class="widefat"><thead><tr>';
        echo '<th>نام متغیر</th><th>قیمت فعلی</th><th>اختلاف با ترب</th><th>حداقل قیمت فروش</th><th>کاهش رقابتی</th><th>قیمت پیشنهادی</th><th>✔</th>';
        echo '</tr></thead><tbody>';

        foreach ($product->get_children() as $variation_id) {
            $variation = wc_get_product($variation_id);
            $price     = (float) $variation->get_regular_price();

            $min_price  = (float) get_post_meta($variation_id, '_torob_scraper_min_price', true);
            $discount_v = (float) get_post_meta($variation_id, '_torob_scraper_discount', true);
            if (!$discount_v) $discount_v = $discount;
//            $suggested = ($price <= $cheapest) ? $price : max($min_price, $cheapest - $discount_v);

            $suggested = (
                $price <= $cheapest  &&
                $cheapest >= 0.8 * $min_price
            ) ? $price : max($min_price, $cheapest - $discount_v);
            $diff_torob = $price - $cheapest;

            echo '<tr>';
            echo '<td>' . $variation->get_formatted_name() . '</td>';
            echo '<td><span class="torob-price-var" data-value="' . esc_attr($price) . '">' . wc_price($price) . '</span></td>';
            echo '<td><span class="torob-diff-var">' . wc_price($diff_torob) . '</span></td>';
            echo '<td><input type="number" class="torob-min-var" name="torob_scraper_min_price[' . $variation_id . ']" value="' . esc_attr($min_price) . '" style="width:100px" /></td>';
            echo '<td><input type="number" class="torob-discount-var" name="torob_scraper_discount[' . $variation_id . ']" value="' . esc_attr($discount_v) . '" style="width:100px" /></td>';
            echo '<td><input type="number" class="torob-suggested-var" name="torob_scraper_suggested_price[' . $variation_id . ']" value="' . esc_attr($suggested) . '" style="width:100px" /></td>';
            echo '<td><input type="checkbox" name="torob_scraper_update[]" value="' . $variation_id . '" /></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '<p><button type="button" class="button button-primary torob-apply-variations-btn">اعمال قیمت پیشنهادی متغیرهای انتخاب‌شده</button></p>';
    } else {
        $min_price     = (float) get_post_meta($post->ID, '_torob_scraper_min_price', true);
        $current_price = (float) $product->get_regular_price();

        //$suggested_price = ($current_price <= $cheapest && $cheapest > 0)
        //    ? $current_price : max($min_price, $cheapest - $discount);
        $suggested_price = $current_price; // مقدار پیش‌فرض

        $suggested_price = (
            $current_price <= $cheapest &&
            $cheapest > 0 &&
            $cheapest >= 0.8 * $min_price
        ) ? $current_price : max($min_price, $cheapest - $discount);


        $diff_torob = $current_price - $cheapest;
        $diff_min   = $current_price - $min_price;

        woocommerce_wp_text_input([
            'id'          => '_torob_scraper_min_price',
            'label'       => 'حداقل قیمت قابل فروش (تومان)',
            'type'        => 'number',
            'desc_tip'    => true,
            'description' => 'قیمتی که پایین‌تر از آن فروش مجاز نیست',
            'value'       => $min_price,
        ]);

        echo '<p><strong>قیمت فعلی ما: </strong> <span id="torob_current_price_display" data-value="' . esc_attr($current_price) . '">' . wc_price($current_price) . '</span></p>';
        echo '<p><strong>اختلاف ما با ترب: </strong> <span id="torob_diff_torob_display">' . wc_price($diff_torob) . '</span></p>';
        echo '<p><strong>اختلاف ما با حداقل قیمت قابل فروش: </strong> <span id="torob_diff_min_display">' . wc_price($diff_min) . '</span></p>';
        echo '<p><strong>قیمت پیشنهادی جهت رقابت: </strong> <span id="torob_suggested_price_display">' . wc_price($suggested_price) . '</span></p>';

        echo '<button type="button" class="button torob-apply-price-btn" data-product-id="' . esc_attr($post->ID) . '" data-min-price="' . $min_price . '" data-cheapest-price="' . $cheapest . '" data-discount="' . $discount . '">اعمال قیمت پیشنهادی</button>';
    }

    echo '</div></div>';
});

add_action('woocommerce_process_product_meta', function($post_id) {
    if (isset($_POST['_torob_scraper_link'])) {
        update_post_meta($post_id, '_torob_scraper_link', esc_url_raw($_POST['_torob_scraper_link']));
    }
    if (isset($_POST['_torob_scraper_discount'])) {
        update_option('torob_scraper_competitive_discount', floatval($_POST['_torob_scraper_discount']));
    }
    if (isset($_POST['_torob_scraper_min_price'])) {
        update_post_meta($post_id, '_torob_scraper_min_price', floatval($_POST['_torob_scraper_min_price']));
    }

    if (!empty($_POST['torob_scraper_min_price'])) {
        foreach ($_POST['torob_scraper_min_price'] as $vid => $val) {
            update_post_meta($vid, '_torob_scraper_min_price', floatval($val));
        }
    }
    if (!empty($_POST['torob_scraper_discount'])) {
        foreach ($_POST['torob_scraper_discount'] as $vid => $val) {
            update_post_meta($vid, '_torob_scraper_discount', floatval($val));
        }
    }
    if (!empty($_POST['torob_scraper_suggested_price']) && !empty($_POST['torob_scraper_update'])) {
        foreach ($_POST['torob_scraper_update'] as $vid) {
            if (isset($_POST['torob_scraper_suggested_price'][$vid])) {
                $new_price = floatval($_POST['torob_scraper_suggested_price'][$vid]);
                $variation = wc_get_product($vid);
                if ($variation) {
                    $variation->set_regular_price($new_price);
                    $variation->save();
                }
            }
        }
    }
});

add_action('admin_enqueue_scripts', function($hook) {
    if ($hook !== 'post.php' && $hook !== 'post-new.php') return;

    global $post;
    if (!isset($post) || get_post_type($post) !== 'product') return;

    wp_enqueue_script(
        'torob-scraper-admin',
        TOROB_SCRAPER_URL . 'assets/js/admin-scripts.js',
        ['jquery'],
        '1.5',
        true
    );

    wp_enqueue_style(
        'torob-scraper-admin-css',
        TOROB_SCRAPER_URL . 'assets/css/admin-style.css',
        [],
        '1.0'
    );

    wp_localize_script('torob-scraper-admin', 'torob_scraper_vars', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('torob-scraper-nonce')
    ]);
});
