<?php
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
require_once WP_PLUGIN_DIR . '/theme-check/checkbase.php';
$ok = run_themechecks_against_theme( wp_get_theme(), get_stylesheet() );
$report = strip_tags( str_replace( '</li>', "\n", display_themechecks() ) );
file_put_contents( '/review/theme-check.txt', ( $ok ? 'PASS' : 'FAIL' ) . ' ' . $GLOBALS['checkcount'] . " checks\n" . $report );
WC_Install::create_pages();
update_option( 'woocommerce_bacs_settings', array( 'enabled' => 'yes', 'title' => 'Direct bank transfer' ) );
update_option( 'woocommerce_store_address', '1 Test Street' );
update_option( 'woocommerce_default_country', 'US:CA' );
update_option( 'woocommerce_coming_soon', 'no' );
$product = new WC_Product_Simple();
$product->set_name( 'Studio Notebook' );
$product->set_regular_price( '24' );
$product->set_virtual( true );
$product->set_status( 'publish' );
$product->save();
$id = wp_insert_post( array(
    'post_type' => 'page', 'post_title' => 'Studio', 'post_status' => 'publish',
) );
update_post_meta( $id, '_elementor_edit_mode', 'builder' );
update_post_meta( $id, '_elementor_template_type', 'wp-page' );
update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( array(
    array( 'id' => 'ab12dec', 'elType' => 'container', 'settings' => array(), 'elements' => array(
        array( 'id' => 'ad987fe', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Studio portfolio' ), 'elements' => array() ),
    ) ),
) ) ) );
$customer = new WC_Customer( 1 );
$customer->set_billing_first_name( 'Playground' );
$customer->set_billing_last_name( 'Tester' );
$customer->set_billing_address_1( '1 Test Street' );
$customer->set_billing_city( 'San Francisco' );
$customer->set_billing_state( 'CA' );
$customer->set_billing_country( 'US' );
$customer->set_billing_postcode( '94105' );
$customer->set_billing_email( 'customer@example.test' );
$customer->save();
flush_rewrite_rules( false );
file_put_contents( '/review/site.json', wp_json_encode( array(
    'editor' => $id,
    'versions' => array( get_bloginfo( 'version' ), PHP_VERSION, WC_VERSION, ELEMENTOR_VERSION, get_plugin_data( WP_PLUGIN_DIR . '/theme-check/theme-check.php', false, false )['Version'] ),
    'routes' => array( 'home' => '/', 'elementor' => get_permalink( $id ), 'shop' => wc_get_page_permalink( 'shop' ), 'product' => get_permalink( $product->get_id() ), 'cart' => wc_get_cart_url(), 'checkout' => wc_get_checkout_url(), 'account' => wc_get_page_permalink( 'myaccount' ) ),
) ) );
