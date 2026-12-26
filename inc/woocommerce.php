<?php
/**
 * WooCommerce integration.
 *
 * Markup comes from WooCommerce block templates (see /templates) or, on
 * shortcode-based pages, from WooCommerce's classic templates. This file only
 * adds the small details from the design: category label on cards, sale
 * percentage and out-of-stock badge.
 *
 * @package WPEssential
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function () {
		add_theme_support(
			'woocommerce',
			array(
				'thumbnail_image_width' => 600,
				'single_image_width'    => 900,
				'product_grid'          => array(
					'default_columns' => 4,
					'min_columns'     => 2,
					'max_columns'     => 4,
					'default_rows'    => 3,
				),
			)
		);
		add_theme_support( 'wc-product-gallery-lightbox' );
		add_theme_support( 'wc-product-gallery-zoom' );
		add_theme_support( 'wc-product-gallery-slider' );
	}
);

/**
 * Sale badge shows the real discount ("-20%") instead of "Sale!".
 */
add_filter(
	'woocommerce_sale_flash',
	static function ( $html, $post, $product ) {
		$percent = wpessential_product_discount( $product );
		if ( ! $percent ) {
			return $html;
		}
		/* translators: %d: discount percentage. */
		return '<span class="onsale">' . esc_html( sprintf( __( '-%d%%', 'hi-wpessential' ), $percent ) ) . '</span>';
	},
	10,
	3
);

/**
 * Largest discount of a product (variable products: best variation).
 *
 * @param WC_Product $product Product.
 * @return int Whole percent, 0 when not on sale.
 */
function wpessential_product_discount( $product ) {
	if ( ! $product || ! $product->is_on_sale() ) {
		return 0;
	}
	$pairs = array();
	if ( $product->is_type( 'variable' ) ) {
		foreach ( $product->get_variation_prices()['regular_price'] as $id => $regular ) {
			$pairs[] = array( (float) $regular, (float) $product->get_variation_prices()['sale_price'][ $id ] );
		}
	} else {
		$pairs[] = array( (float) $product->get_regular_price(), (float) $product->get_sale_price() );
	}
	$best = 0;
	foreach ( $pairs as $pair ) {
		if ( $pair[0] > 0 && $pair[1] > 0 && $pair[1] < $pair[0] ) {
			$best = max( $best, (int) round( ( 1 - $pair[1] / $pair[0] ) * 100 ) );
		}
	}
	return $best;
}

/**
 * Classic loop: out-of-stock badge and category label above the title.
 */
add_action(
	'woocommerce_before_shop_loop_item_title',
	static function () {
		global $product;
		if ( $product && ! $product->is_in_stock() ) {
			echo '<span class="wpe-badge-oos">' . esc_html__( 'Out of stock', 'hi-wpessential' ) . '</span>';
		}
	},
	9
);

add_action(
	'woocommerce_shop_loop_item_title',
	static function () {
		global $product;
		if ( ! $product ) {
			return;
		}
		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		if ( $terms && ! is_wp_error( $terms ) ) {
			echo '<span class="wpe-loop-cat">' . esc_html( $terms[0]->name ) . '</span>';
		}
	},
	5
);

/**
 * Four related products in one row, matching the design.
 */
add_filter(
	'woocommerce_output_related_products_args',
	static function ( $args ) {
		$args['posts_per_page'] = 4;
		$args['columns']        = 4;
		return $args;
	}
);
