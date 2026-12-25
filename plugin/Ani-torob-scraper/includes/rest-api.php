<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * ثبت REST API endpoint برای بررسی قیمت به کمک پراکسی
 */
add_action( 'rest_api_init', function() {
    register_rest_route( 'torob/v1', '/check', array(
        'methods'             => 'POST',
        'permission_callback' => function() {
            return current_user_can( 'edit_products' );
        },
        'callback'            => function( WP_REST_Request $request ) {
            $params     = $request->get_json_params();
            $product_id = intval( $params['product_id'] ?? 0 );
            $torob_url  = esc_url_raw( $params['torob_url'] ?? '' );

            if ( ! $product_id || ! $torob_url ) {
                return new WP_Error( 'missing_data', 'اطلاعات ناقص', array( 'status' => 400 ) );
            }

            $price = torob_scraper_get_price( $torob_url );

            if ( $price === false ) {
                return new WP_Error( 'no_price', 'قیمت دریافت نشد', array( 'status' => 500 ) );
            }

            return rest_ensure_response( array( 'price' => $price ) );
        }
    ) );
} );
