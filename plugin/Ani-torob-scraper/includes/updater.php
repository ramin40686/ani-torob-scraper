<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * torob_scraper_run_auto_update
 * ========================================================================
 * کرون‌جاب؛ بررسی همه محصولات ووکامرس و به‌روزرسانی متای
 * _torob_scraper_cheapest_price  با قیمت دریافتی از پراکسی
 */
function torob_scraper_run_auto_update() {
    $products = get_posts( array(
        'post_type'      => 'product',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
    ) );

    foreach ( $products as $post ) {
        $link = get_post_meta( $post->ID, '_torob_scraper_link', true );
        if ( ! $link ) {
            continue;
        }

        $price = torob_scraper_get_price( $link );
        if ( $price !== false ) {
            update_post_meta( $post->ID, '_torob_scraper_cheapest_price', $price );
        }
    }
}
