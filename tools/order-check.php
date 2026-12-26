<?php
// Only installed on the disposable guest checkout site.
add_action( 'woocommerce_checkout_order_processed', 'record_test_shipping' );
add_action( 'woocommerce_store_api_checkout_order_processed', 'record_test_shipping' );
function record_test_shipping( $order ) {
    $order = wc_get_order( $order );
    file_put_contents( '/review/shipping.json', wp_json_encode( array(
        'guest' => 0 === (int) $order->get_customer_id(),
        'delivery' => $order->get_shipping_method(),
        'cost' => (float) $order->get_shipping_total(),
        'total' => (float) $order->get_total(),
        'postcode' => $order->get_shipping_postcode(),
    ) ) );
}
