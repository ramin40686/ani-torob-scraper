<?php
if (!defined('ABSPATH')) exit;

/**
 * ثبت پست تایپ سفارشی برای اسکرپ‌لیست‌ها
 */
add_action('init', function () {
    register_post_type('torob_scrap_list', array(
        'labels' => array(
            'name'          => 'اسکرپ‌لیست‌ها',
            'singular_name' => 'اسکرپ‌لیست',
        ),
        'public'       => false,
        'show_ui'      => false,
        'supports'     => array('title'),
        'capability_type' => 'post',
        'hierarchical' => false,
    ));
});

/**
 * متاباکس محصولات لیست (برای توسعه آتی – فعلاً استفاده نمی‌شود در UI)
 */
add_action('add_meta_boxes', function () {
    add_meta_box(
        'torob_scraper_list_products_box',
        'محصولات این لیست',
        'torob_scraper_list_products_box_callback',
        'torob_scrap_list',
        'normal',
        'default'
    );
});

function torob_scraper_list_products_box_callback($post) {
    $product_ids = get_post_meta($post->ID, '_torob_scraper_product_ids', true);
    if (!is_array($product_ids)) $product_ids = [];

    echo '<ul>';
    foreach ($product_ids as $pid) {
        $product = wc_get_product($pid);
        if ($product) {
            echo '<li>' . esc_html($product->get_name()) . '</li>';
        }
    }
    echo '</ul>';
}

/**
 * ذخیره محصولات در متای لیست (فقط اگر از UI دستی توسعه داده شود – فعلاً غیر فعال است)
 */
add_action('save_post_torob_scrap_list', function ($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;

    if (isset($_POST['torob_scraper_product_ids'])) {
        $product_ids = array_map('intval', $_POST['torob_scraper_product_ids']);
        update_post_meta($post_id, '_torob_scraper_product_ids', $product_ids);
    }
});
