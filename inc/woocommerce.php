<?php
/**
 * WooCommerce integration.
 *
 * Markup comes from WooCommerce block templates (see /templates) or, on
 * shortcode-based pages, from WooCommerce's classic templates. This file only
 * adds the small details from the design: category label on cards, sale
 * percentage, out-of-stock badge and the free-shipping progress bar.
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
		// Editorial demos show the gallery as an image grid instead of a slider (option wpessential_pdp_gallery = grid).
		if ( 'grid' !== get_option( 'wpessential_pdp_gallery', '' ) ) {
			add_theme_support( 'wc-product-gallery-zoom' );
			add_theme_support( 'wc-product-gallery-slider' );
		}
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

/**
 * Free-shipping progress bar above the classic cart and in the cart block.
 */
function wpessential_free_shipping_notice() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	$threshold = (float) apply_filters( 'wpessential_free_shipping_threshold', wpessential_free_shipping_min_amount() );
	if ( $threshold <= 0 ) {
		return;
	}
	$subtotal = (float) WC()->cart->get_displayed_subtotal();
	$percent  = min( 100, round( $subtotal / $threshold * 100 ) );
	if ( $subtotal >= $threshold ) {
		$message = esc_html__( 'You’ve unlocked free shipping on this order!', 'hi-wpessential' );
	} else {
		/* translators: %s: amount left for free shipping. */
		$message = sprintf( esc_html__( 'Add %s more to unlock free shipping.', 'hi-wpessential' ), wp_kses_post( wc_price( $threshold - $subtotal ) ) );
	}
	printf(
		'<div class="wpe-free-shipping">%1$s<div class="wpe-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="%2$d"><span style="width:%2$d%%"></span></div></div>',
		wp_kses_post( $message ),
		(int) $percent
	);
}
add_action( 'woocommerce_before_cart', 'wpessential_free_shipping_notice' );

/**
 * Smallest "Free shipping" minimum amount configured in any shipping zone.
 *
 * @return float 0 when no free-shipping minimum is set.
 */
function wpessential_free_shipping_min_amount() {
	$cached = get_transient( 'wpessential_free_shipping_min' );
	if ( false !== $cached ) {
		return (float) $cached;
	}
	$min   = 0;
	$zones = class_exists( 'WC_Shipping_Zones' ) ? WC_Shipping_Zones::get_zones() : array();
	foreach ( $zones as $zone ) {
		foreach ( $zone['shipping_methods'] as $method ) {
			if ( 'free_shipping' === $method->id && 'yes' === $method->enabled && in_array( $method->requires, array( 'min_amount', 'either' ), true ) ) {
				$amount = (float) $method->min_amount;
				$min    = $min ? min( $min, $amount ) : $amount;
			}
		}
	}
	set_transient( 'wpessential_free_shipping_min', $min, DAY_IN_SECONDS );
	return (float) $min;
}
add_action(
	'woocommerce_update_options_shipping',
	static function () {
		delete_transient( 'wpessential_free_shipping_min' );
	}
);

/*
 * WooCommerce hooks the account and mini-cart blocks after the header navigation.
 * Our header actions already place them next to search, so skip the auto-inserted copies.
 */
add_filter(
	'hooked_block_types',
	static function ( $hooked_blocks, $relative_position, $anchor_block ) {
		if ( 'core/navigation' === $anchor_block ) {
			$hooked_blocks = array_values( array_diff( $hooked_blocks, array( 'woocommerce/customer-account', 'woocommerce/mini-cart' ) ) );
		}
		return $hooked_blocks;
	},
	20,
	3
);

// Second gallery image fades in when a product card is hovered (assets/css/hover.css).
add_action(
	'woocommerce_before_shop_loop_item_title',
	static function () {
		global $product;
		if ( ! $product || ! apply_filters( 'wpessential_loop_hover_image', true ) ) {
			return;
		}
		$gallery = $product->get_gallery_image_ids();
		if ( $gallery ) {
			echo wp_get_attachment_image(
				(int) $gallery[0],
				'woocommerce_thumbnail',
				false,
				array(
					'class'       => 'wpe-hover-img',
					'alt'         => '',
					'aria-hidden' => 'true',
					'loading'     => 'lazy',
				)
			);
		}
	},
	11
);

/**
 * Shop title and intro a demo can set (options wpessential_shop_title / wpessential_shop_lead).
 */
add_filter(
	'woocommerce_page_title',
	static function ( $title ) {
		$custom = (string) get_option( 'wpessential_shop_title', '' );
		return ( is_shop() && '' !== $custom ) ? $custom : $title;
	}
);
add_action(
	'woocommerce_archive_description',
	static function () {
		$lead = (string) get_option( 'wpessential_shop_lead', '' );
		if ( is_shop() && '' !== $lead ) {
			echo '<p class="wpe-shop-lead">' . esc_html( $lead ) . '</p>';
		}
	},
	5
);

/**
 * Filter sidebar on product archives: categories, sizes (pa_size) and price ranges.
 * Uses WooCommerce's own query args (product_cat, filter_size, min_price/max_price), so no plugin is needed.
 * Turn it off with add_filter( 'wpessential_shop_filters', '__return_false' ).
 */
function wpessential_shop_filters_enabled() {
	return ( is_shop() || is_product_taxonomy() ) && apply_filters( 'wpessential_shop_filters', true );
}

/**
 * Link that keeps the current filters and changes one.
 *
 * @param array $args Query args to set; null removes.
 * @return string
 */
function wpessential_shop_filter_url( array $args ) {
	$base = is_product_taxonomy() ? get_term_link( get_queried_object() ) : wc_get_page_permalink( 'shop' );
	$keep = array();
	foreach ( array( 'filter_size', 'min_price', 'max_price', 'orderby' ) as $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter state.
		if ( isset( $_GET[ $key ] ) ) {
			$keep[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
	}
	$merged = array_filter( array_merge( $keep, $args ), static fn( $v ) => null !== $v && '' !== $v );
	return add_query_arg( $merged, is_wp_error( $base ) ? home_url( '/' ) : $base );
}

add_action(
	'woocommerce_before_shop_loop',
	static function () {
		if ( ! wpessential_shop_filters_enabled() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filter state.
		$size_now = isset( $_GET['filter_size'] ) ? sanitize_title( wp_unslash( $_GET['filter_size'] ) ) : '';
		$min_now  = isset( $_GET['min_price'] ) ? absint( $_GET['min_price'] ) : null;
		// phpcs:enable
		$current = is_product_category() ? get_queried_object_id() : 0;
		echo '<div class="wpe-shop-layout"><aside class="wpe-shop-filters" aria-label="' . esc_attr__( 'Filter products', 'hi-wpessential' ) . '">';

		$cats = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => 0,
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
			)
		);
		if ( $cats && ! is_wp_error( $cats ) ) {
			echo '<h2 class="wpe-shop-filters__title">' . esc_html__( 'Category', 'hi-wpessential' ) . '</h2><ul>';
			echo '<li><a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '"' . ( $current ? '' : ' aria-current="true"' ) . '>' . esc_html__( 'All', 'hi-wpessential' ) . '</a></li>';
			foreach ( $cats as $cat ) {
				printf(
					'<li><a href="%1$s"%2$s>%3$s <span>%4$d</span></a></li>',
					esc_url( get_term_link( $cat ) ),
					$current === $cat->term_id ? ' aria-current="true"' : '',
					esc_html( $cat->name ),
					(int) $cat->count
				);
			}
			echo '</ul>';
		}

		$sizes = taxonomy_exists( 'pa_size' ) ? get_terms(
			array(
				'taxonomy'   => 'pa_size',
				'hide_empty' => true,
			)
		) : array();
		if ( $sizes && ! is_wp_error( $sizes ) ) {
			echo '<h2 class="wpe-shop-filters__title">' . esc_html__( 'Size', 'hi-wpessential' ) . '</h2><ul class="wpe-shop-filters__chips">';
			foreach ( $sizes as $size ) {
				$on = $size_now === $size->slug;
				printf(
					'<li><a href="%1$s"%2$s>%3$s</a></li>',
					esc_url( wpessential_shop_filter_url( array( 'filter_size' => $on ? null : $size->slug ) ) ),
					$on ? ' aria-current="true"' : '',
					esc_html( $size->name )
				);
			}
			echo '</ul>';
		}

		$ranges = (array) apply_filters( 'wpessential_shop_price_ranges', array( array( 0, 100 ), array( 100, 250 ), array( 250, 500 ), array( 500, 0 ) ) );
		echo '<h2 class="wpe-shop-filters__title">' . esc_html__( 'Price', 'hi-wpessential' ) . '</h2><ul>';
		foreach ( $ranges as $range ) {
			list( $min, $max ) = array_map( 'absint', $range );
			$on                = null !== $min_now && $min_now === $min;
			$label             = $max ? wp_strip_all_tags( wc_price( $min ) . ' – ' . wc_price( $max ) ) : wp_strip_all_tags( wc_price( $min ) ) . '+';
			printf(
				'<li><a href="%1$s"%2$s>%3$s</a></li>',
				esc_url(
					wpessential_shop_filter_url(
						$on ? array(
							'min_price' => null,
							'max_price' => null,
						) : array(
							'min_price' => $min,
							'max_price' => $max ? $max : null,
						)
					)
				),
				$on ? ' aria-current="true"' : '',
				esc_html( html_entity_decode( $label ) )
			);
		}
		echo '</ul>';
		if ( $size_now || null !== $min_now ) {
			echo '<p><a class="wpe-shop-filters__clear" href="' . esc_url( remove_query_arg( array( 'filter_size', 'min_price', 'max_price' ) ) ) . '">' . esc_html__( 'Clear filters', 'hi-wpessential' ) . '</a></p>';
		}
		echo '</aside><div class="wpe-shop-main">';
	},
	5
);
add_action(
	'woocommerce_after_shop_loop',
	static function () {
		if ( wpessential_shop_filters_enabled() ) {
			echo '</div></div>';
		}
	},
	50
);

// The block cart does not fire woocommerce_before_cart, so the free-shipping bar goes in front of the block.
add_filter(
	'render_block_woocommerce/cart',
	static function ( $html ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $html;
		}
		ob_start();
		wpessential_free_shipping_notice();
		return ob_get_clean() . $html;
	}
);

// Cart page title a demo can set (option wpessential_cart_title), e.g. "Your bag".
add_filter(
	'the_title',
	static function ( $title, $id = 0 ) {
		$custom = (string) get_option( 'wpessential_cart_title', '' );
		if ( '' !== $custom && $id && function_exists( 'wc_get_page_id' ) && (int) wc_get_page_id( 'cart' ) === (int) $id ) {
			return $custom;
		}
		return $title;
	},
	10,
	2
);

/**
 * Delivery, returns and care promises under the add-to-cart button (option wpessential_pdp_perks, one per line).
 */
add_action(
	'woocommerce_single_product_summary',
	static function () {
		$perks = array_filter( array_map( 'trim', explode( "\n", (string) get_option( 'wpessential_pdp_perks', '' ) ) ) );
		if ( ! $perks ) {
			return;
		}
		echo '<ul class="wpe-pdp-perks">';
		foreach ( $perks as $perk ) {
			echo '<li>' . esc_html( $perk ) . '</li>';
		}
		echo '</ul>';
	},
	35
);

// WooCommerce turns the slider and zoom on for every block theme, so switch them off here for grid galleries.
add_filter( 'woocommerce_single_product_flexslider_enabled', static fn( $on ) => 'grid' === get_option( 'wpessential_pdp_gallery', '' ) ? false : $on );
add_filter( 'woocommerce_single_product_zoom_enabled', static fn( $on ) => 'grid' === get_option( 'wpessential_pdp_gallery', '' ) ? false : $on );

/**
 * Shop banner and round category links above the grid (Base demo and the default theme).
 * Demos with their own shop look turn it off with option wpessential_shop_banner = off.
 */
add_action(
	'woocommerce_before_shop_loop',
	static function () {
		if ( ! is_shop() || 'off' === get_option( 'wpessential_shop_banner', '' ) ) {
			return;
		}
		$cats = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => 0,
				'number'     => 6,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
			)
		);
		if ( ! $cats || is_wp_error( $cats ) ) {
			return;
		}
		echo '<ul class="wpe-shop-cats">';
		foreach ( $cats as $cat ) {
			$thumb = (int) get_term_meta( $cat->term_id, 'thumbnail_id', true );
			if ( ! $thumb ) {
				$ids = get_posts(
					array(
						'post_type'   => 'product',
						'numberposts' => 5,
						'fields'      => 'ids',
						'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Five IDs, shop page only.
							array(
								'taxonomy' => 'product_cat',
								'terms'    => $cat->term_id,
							),
						),
					)
				); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				foreach ( $ids as $pid ) {
					$thumb = (int) get_post_thumbnail_id( $pid );
					if ( $thumb ) {
						break;
					}
				}
			}
			printf(
				'<li><a href="%1$s">%2$s<span>%3$s</span></a></li>',
				esc_url( get_term_link( $cat ) ),
				$thumb ? wp_get_attachment_image( $thumb, 'woocommerce_thumbnail', false, array( 'alt' => '' ) ) : '<i aria-hidden="true">' . esc_html( mb_substr( $cat->name, 0, 1 ) ) . '</i>',
				esc_html( $cat->name )
			);
		}
		echo '</ul>';
	},
	1
);

/**
 * When WPEssential Pro's WooCommerce elements are active, the shop templates render with them
 * instead of WooCommerce's classic PHP templates. Without Pro, WooCommerce's own output is kept.
 *
 * @param string $html  Rendered block HTML.
 * @param array  $block Parsed block.
 * @return string
 */
function wpessential_woo_kit_template( $html, $block ) {
	if ( 'woocommerce/legacy-template' !== ( $block['blockName'] ?? '' ) || ! WP_Block_Type_Registry::get_instance()->is_registered( 'wpessential/woo-product-gallery' ) ) {
		return $html;
	}
	$template = (string) ( $block['attrs']['template'] ?? '' );
	if ( 'single-product' === $template && is_product() && has_term( 'demos', 'product_cat' ) ) {
		return wpessential_woo_demo_detail();
	}
	if ( 'single-product' === $template && is_product() && has_term( 'pro-addons', 'product_cat' ) ) {
		return wpessential_woo_addon_detail();
	}
	if ( 'single-product' === $template && is_product() ) {
		$markup = '<!-- wp:columns {"className":"wpe-product-top"} --><div class="wp-block-columns wpe-product-top">'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:wpessential/woo-product-gallery /--></div><!-- /wp:column -->'
			. '<!-- wp:column --><div class="wp-block-column">'
			. '<!-- wp:wpessential/woo-product-title {"link":false} /--><!-- wp:wpessential/woo-product-rating /--><!-- wp:wpessential/woo-product-price /-->'
			. '<!-- wp:wpessential/woo-product-excerpt /--><!-- wp:wpessential/woo-add-to-cart /--><!-- wp:wpessential/woo-product-meta /-->'
			. '</div><!-- /wp:column --></div><!-- /wp:columns -->'
			. '<!-- wp:wpessential/woo-product-tabs /--><!-- wp:wpessential/woo-related-products /-->';
		return do_blocks( $markup );
	}
	if ( in_array( $template, array( 'archive-product', 'taxonomy-product_cat', 'taxonomy-product_tag', 'product-search-results' ), true ) ) {
		return do_blocks( '<!-- wp:wpessential/woo-product-archive /-->' );
	}
	return $html;
}
add_filter( 'render_block', 'wpessential_woo_kit_template', 10, 2 );

/**
 * Demo detail page (Figma 05): breadcrumb and title, a framed live-site preview beside a buy box,
 * the description, then related demos. Built from WPEssential Pro WooCommerce elements.
 *
 * @return string
 */
function wpessential_woo_demo_detail() {
	$product = wc_get_product( get_the_ID() );
	if ( ! $product ) {
		return '';
	}
	$gallery = $product->get_gallery_image_ids();
	$shot    = $gallery ? (int) $gallery[0] : (int) $product->get_image_id();
	$cats    = wp_strip_all_tags( wc_get_product_category_list( $product->get_id(), ' · ' ) );
	$live    = (string) $product->get_meta( 'wpe_live_url' );
	$free    = 0.0 === (float) $product->get_price();
	$pages   = array_slice( $gallery, 1, 6 );
	$pricing = get_page_by_path( 'pricing' );
	$log     = get_page_by_path( 'changelog' );
	$plans   = $pricing ? (string) get_permalink( $pricing ) : '';
	$updated = $product->get_date_modified();
	$host    = $live ? (string) wp_parse_url( $live, PHP_URL_HOST ) . (string) wp_parse_url( $live, PHP_URL_PATH ) : '';
	$badge   = (string) $product->get_meta( 'wpe_badge' );
	$rating  = (string) $product->get_meta( '_wpe_rating_line' );
	$reviews = (int) $product->get_meta( 'wpe_reviews' );
	$pages_n = (int) $product->get_meta( 'wpe_pages' );
	$niche   = (string) $product->get_meta( '_wpe_niche_label' );
	$scope   = (string) $product->get_meta( 'wpe_includes_line' );
	$checks  = array(
		__( 'Gutenberg and Elementor versions', 'hi-wpessential' ),
		$scope,
		__( 'Real photography, hovers and dark mode', 'hi-wpessential' ),
		__( 'One-click import with undo', 'hi-wpessential' ),
		__( '1 year of updates and support', 'hi-wpessential' ),
	);
	$checks  = array_filter( $checks );
	$plugins = array(
		array( 'W', 'WooCommerce', __( 'Required', 'hi-wpessential' ) ),
		array( 'E', 'Elementor', __( 'Elementor version', 'hi-wpessential' ) ),
		array( 'C', 'WPEssential Core', __( 'Included', 'hi-wpessential' ) ),
	);
	ob_start();
	?>
	<div class="wpe-demo">
		<nav class="wpe-demo__crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'hi-wpessential' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'hi-wpessential' ); ?></a> /
			<a href="<?php echo esc_url( (string) get_permalink( wc_get_page_id( 'shop' ) ) ); ?>"><?php esc_html_e( 'Demos', 'hi-wpessential' ); ?></a> /
			<span aria-current="page"><?php echo esc_html( $product->get_name() ); ?></span>
		</nav>
		<p class="wpe-demo__badges"><span class="<?php echo $free ? 'is-free' : 'is-pro'; ?>"><?php echo $free ? esc_html__( 'Free', 'hi-wpessential' ) : esc_html__( 'Pro', 'hi-wpessential' ); ?></span><?php echo $badge ? '<span class="is-new">' . esc_html( $badge ) . '</span>' : ''; ?></p>
		<p class="wpe-demo__tools"><button type="button" class="wpe-demo__icon" aria-pressed="false" aria-label="<?php esc_attr_e( 'Save to favourites', 'hi-wpessential' ); ?>" onclick="this.setAttribute('aria-pressed',this.getAttribute('aria-pressed')==='true'?'false':'true')">♡</button><button type="button" class="wpe-demo__icon" aria-label="<?php esc_attr_e( 'Share', 'hi-wpessential' ); ?>" onclick="navigator.share?navigator.share({url:location.href}):navigator.clipboard&&navigator.clipboard.writeText(location.href)">↗</button></p>
		<h1 class="wpe-demo__title"><?php echo esc_html( preg_replace( '/\s+demo$/i', '', $product->get_name() ) ); ?></h1>
		<p class="wpe-demo__meta"><?php echo $rating ? '<span class="wpe-demo__stars" aria-hidden="true">★★★★★</span> ' . esc_html( $rating ) . '  ·  ' : ''; ?><?php echo esc_html( implode( '  ·  ', array_filter( array( $niche ? $niche : $cats, $pages_n ? sprintf( /* translators: %d: pages. */ _n( '%d page', '%d pages', $pages_n, 'hi-wpessential' ), $pages_n ) : ( $gallery ? sprintf( /* translators: %d: pages. */ _n( '%d page', '%d pages', count( $gallery ), 'hi-wpessential' ), count( $gallery ) ) : '' ), sprintf( /* translators: %s: date. */ __( 'Updated %s', 'hi-wpessential' ), $updated ? $updated->date_i18n( 'M Y' ) : '' ) ) ) ) ); ?></p>
		<div class="wpe-demo__grid">
			<div class="wpe-demo__main">
				<div class="wpe-demo__preview">
					<div class="wpe-demo__bar" aria-hidden="true"><span></span><span></span><span></span><?php echo $host ? '<em>' . esc_html( $host ) . '</em>' : ''; ?></div>
					<?php echo wp_get_attachment_image( $shot, 'large', false, array( 'class' => 'wpe-demo__shot' ) ); ?>
					<p class="wpe-demo__note"><?php esc_html_e( 'Live demo running in your browser — click, hover and browse every page before you import.', 'hi-wpessential' ); ?></p>
				</div>
				<nav class="wpe-demo__tabs" aria-label="<?php esc_attr_e( 'Sections', 'hi-wpessential' ); ?>"><a class="is-on" href="#overview"><?php esc_html_e( 'Overview', 'hi-wpessential' ); ?></a><?php echo $pages ? '<a href="#pages">' . esc_html__( 'Pages', 'hi-wpessential' ) . '</a>' : ''; ?><a href="<?php echo esc_url( $log ? (string) get_permalink( $log ) : '#overview' ); ?>"><?php esc_html_e( 'Changelog', 'hi-wpessential' ); ?></a><?php echo $reviews ? '<a href="#overview">' . esc_html__( 'Reviews', 'hi-wpessential' ) . ' <i>' . (int) $reviews . '</i></a>' : ''; ?></nav>
				<section id="overview" class="wpe-demo__overview">
					<?php if ( $product->get_short_description() ) : ?>
						<h2><?php echo esc_html( wp_strip_all_tags( $product->get_short_description() ) ); ?></h2>
					<?php endif; ?>
					<?php echo wp_kses_post( wpautop( $product->get_description() ) ); ?>
				</section>
				<?php if ( $pages ) : ?>
					<section id="pages" class="wpe-demo__pages">
						<p class="wpe-demo__label"><?php esc_html_e( 'Pages included', 'hi-wpessential' ); ?></p>
						<ul>
							<?php foreach ( $pages as $img ) : ?>
								<li><?php echo wp_get_attachment_image( $img, 'medium_large' ); ?><span><?php echo esc_html( (string) get_the_title( $img ) ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endif; ?>
			</div>
			<aside class="wpe-demo__buy">
				<div class="wpe-demo__pricebox"><?php echo do_blocks( '<!-- wp:wpessential/woo-product-price /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered blocks. ?><?php echo $free ? '' : '<span class="wpe-demo__per">' . esc_html__( 'one site · 1 year updates', 'hi-wpessential' ) . '</span>'; ?></div>
				<?php if ( ! $free ) : ?>
					<p class="wpe-demo__incl"><?php esc_html_e( 'Included free in Pro and Agency plans', 'hi-wpessential' ); ?></p>
					<?php if ( $plans ) : ?>
						<a class="wpe-demo__cta" href="<?php echo esc_url( $plans ); ?>"><?php esc_html_e( 'Get Pro', 'hi-wpessential' ); ?> <span aria-hidden="true">↗</span></a>
					<?php endif; ?>
				<?php endif; ?>
				<?php echo do_blocks( '<!-- wp:wpessential/woo-add-to-cart {"showQuantity":false,"fullWidth":true} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered blocks. ?>
				<?php if ( $live ) : ?>
					<a class="wpe-demo__live" href="<?php echo esc_url( $live ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open live preview', 'hi-wpessential' ); ?></a>
				<?php endif; ?>
				<p class="wpe-demo__label"><?php esc_html_e( 'What you get', 'hi-wpessential' ); ?></p>
				<ul class="wpe-demo__checks">
					<?php foreach ( $checks as $check ) : ?>
						<li><?php echo esc_html( $check ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p class="wpe-demo__label"><?php esc_html_e( 'Plugins (installed for you)', 'hi-wpessential' ); ?></p>
				<ul class="wpe-demo__plugins">
					<?php foreach ( $plugins as $plugin ) : ?>
						<li><b><?php echo esc_html( $plugin[0] ); ?></b><span><?php echo esc_html( $plugin[1] ); ?></span><em><?php echo esc_html( $plugin[2] ); ?></em></li>
					<?php endforeach; ?>
				</ul>
			</aside>
		</div>
		<?php
		$others = wc_get_products(
			array(
				'category' => array( 'demos' ),
				'exclude'  => array( $product->get_id() ),
				'limit'    => 3,
				'orderby'  => 'menu_order',
				'order'    => 'ASC',
			)
		);
		if ( $others ) :
			?>
			<section class="wpe-demo__related">
				<h2><?php esc_html_e( 'You might also like', 'hi-wpessential' ); ?></h2>
				<?php
				echo wpessential_demo_cards( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the function.
					array(
						'limit'   => 3,
						'exclude' => $product->get_id(),
					)
				);
				?>
			</section>
		<?php endif; ?>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Checkout (Figma 17): when nothing in the cart ships, ask only for name and email. Address,
 * company and phone are dropped for virtual-only carts; physical products keep every field.
 *
 * @param array $fields Checkout fields.
 * @return array
 */
function wpessential_woo_virtual_checkout_fields( $fields ) {
	if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->needs_shipping() ) {
		return $fields;
	}
	$keep               = array( 'billing_first_name', 'billing_last_name', 'billing_email' );
	$fields['billing']  = array_intersect_key( $fields['billing'] ?? array(), array_flip( $keep ) );
	$fields['shipping'] = array();
	return $fields;
}
add_filter( 'woocommerce_checkout_fields', 'wpessential_woo_virtual_checkout_fields', 20 );
add_filter( 'woocommerce_enable_order_notes_field', static fn( $on ) => ( function_exists( 'WC' ) && WC()->cart && ! WC()->cart->needs_shipping() ) ? false : $on );

/** True when the signed-out My Account page shows the Create account form (Figma 29). */
function wpessential_woo_is_register() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- View switch only.
	return isset( $_GET['register'] ) && 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
}

/**
 * Signed-out My Account (Figma 16): a dark intro panel beside the sign-in form, with Sign in /
 * Create account tabs. ?register shows the single register card (Figma 29).
 */
function wpessential_woo_login_open() {
	$register = wpessential_woo_is_register();
	$account  = (string) wc_get_page_permalink( 'myaccount' );
	?>
	<div class="wpe-auth<?php echo $register ? ' is-register' : ''; ?>">
		<div class="wpe-auth__intro">
			<p class="wpe-auth__over"><?php esc_html_e( 'Welcome back', 'hi-wpessential' ); ?></p>
			<h2 class="wpe-auth__title"><?php esc_html_e( 'Sign in to manage your licences, downloads and subscriptions.', 'hi-wpessential' ); ?></h2>
			<ul class="wpe-auth__list">
				<li><?php esc_html_e( 'Activate sites without copying keys', 'hi-wpessential' ); ?></li>
				<li><?php esc_html_e( 'Renew, upgrade or switch to lifetime', 'hi-wpessential' ); ?></li>
				<li><?php esc_html_e( 'Download themes and demo packages', 'hi-wpessential' ); ?></li>
			</ul>
		</div>
		<div class="wpe-auth__form">
			<?php if ( $register ) : ?>
				<h1 class="wpe-auth__heading"><?php esc_html_e( 'Create your account', 'hi-wpessential' ); ?></h1>
				<p class="wpe-auth__lead"><?php esc_html_e( 'Use it to buy Pro, download files and manage licences.', 'hi-wpessential' ); ?></p>
			<?php elseif ( 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ) : ?>
				<nav class="wpe-auth__tabs" aria-label="<?php esc_attr_e( 'Account', 'hi-wpessential' ); ?>"><a class="is-on" href="<?php echo esc_url( $account ); ?>" aria-current="page"><?php esc_html_e( 'Sign in', 'hi-wpessential' ); ?></a><a href="<?php echo esc_url( add_query_arg( 'register', '1', $account ) ); ?>"><?php esc_html_e( 'Create account', 'hi-wpessential' ); ?></a></nav>
			<?php endif; ?>
	<?php
}
add_action( 'woocommerce_before_customer_login_form', 'wpessential_woo_login_open' );

/** Closes the wrapper opened by wpessential_woo_login_open(), with the switch line under the form. */
function wpessential_woo_login_close() {
	$account = (string) wc_get_page_permalink( 'myaccount' );
	if ( wpessential_woo_is_register() ) {
		echo '<p class="wpe-auth__switch"><a href="' . esc_url( $account ) . '">' . esc_html__( 'Already have an account? Sign in', 'hi-wpessential' ) . '</a></p>';
	} elseif ( 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ) {
		/**
		 * Google sign-in link (Figma 16). Defaults to the Nextend Social Login URL; return '' to hide the button.
		 *
		 * @param string $url Sign-in URL.
		 */
		$google = (string) apply_filters( 'wpessential_google_login_url', add_query_arg( 'loginSocial', 'google', wp_login_url( $account ) ) );
		if ( '' !== $google ) {
			echo '<p class="wpe-auth__or"><span>' . esc_html__( 'or', 'hi-wpessential' ) . '</span></p><p><a class="wpe-auth__google" href="' . esc_url( $google ) . '"><svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>' . esc_html__( 'Continue with Google', 'hi-wpessential' ) . '</a></p>';
		}
		echo '<p class="wpe-auth__switch"><a href="' . esc_url( add_query_arg( 'register', '1', $account ) ) . '">' . esc_html__( 'New here? Create an account — it is free and takes 30 seconds.', 'hi-wpessential' ) . '</a></p>';
	}
	echo '</div></div>';
}
add_action( 'woocommerce_after_customer_login_form', 'wpessential_woo_login_close' );

/**
 * Figma 16 / 29 wording on the sign-in and register forms.
 *
 * @param string $text   Translated text.
 * @param string $source Original text.
 * @param string $domain Text domain.
 * @return string
 */
function wpessential_woo_auth_text( $text, $source, $domain ) {
	if ( 'woocommerce' !== $domain || ! did_action( 'wp' ) || ! ( is_cart() || is_checkout() || ( is_account_page() && ! is_user_logged_in() ) ) ) {
		return $text;
	}
	$map = array(
		'Cart totals'               => __( 'Order summary', 'hi-wpessential' ),
		'Billing details'           => __( 'Your account', 'hi-wpessential' ),
		'Your order'                => __( 'Order summary', 'hi-wpessential' ),
		'Place order'               => __( 'Pay now', 'hi-wpessential' ),
		'Log in'                    => __( 'Sign in', 'hi-wpessential' ),
		'Register'                  => __( 'Create account', 'hi-wpessential' ),
		'Username or email address' => __( 'Email', 'hi-wpessential' ),
		'Email address'             => __( 'Email', 'hi-wpessential' ),
		'Lost your password?'       => __( 'Forgot password?', 'hi-wpessential' ),
		'Username or email'         => __( 'Email', 'hi-wpessential' ),
		'Reset password'            => __( 'Send reset link', 'hi-wpessential' ),
		'Re-enter new password'     => __( 'Confirm password', 'hi-wpessential' ),
		'Save'                      => __( 'Save password', 'hi-wpessential' ),
	);
	return isset( $map[ $source ] ) ? $map[ $source ] : $text;
}
add_filter( 'gettext', 'wpessential_woo_auth_text', 20, 3 );

/** Register form (Figma 29): full name first, terms checkbox last. */
function wpessential_woo_register_name() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Refills the field; WooCommerce verifies the nonce.
	$name = isset( $_POST['wpe_full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['wpe_full_name'] ) ) : '';
	echo '<p class="woocommerce-form-row form-row form-row-wide"><label for="wpe_full_name">' . esc_html__( 'Full name', 'hi-wpessential' ) . '</label>'
		. '<input type="text" class="input-text" name="wpe_full_name" id="wpe_full_name" autocomplete="name" placeholder="' . esc_attr__( 'Your name', 'hi-wpessential' ) . '" value="' . esc_attr( $name ) . '"></p>';
}
add_action( 'woocommerce_register_form_start', 'wpessential_woo_register_name' );

/** Terms checkbox on the register form. */
function wpessential_woo_register_terms() {
	$terms   = get_page_by_path( 'terms' );
	$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
	echo '<p class="form-row wpe-auth__agree"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox"><input type="checkbox" class="woocommerce-form__input-checkbox" name="wpe_agree" value="1" required> <span>'
		. sprintf(
			/* translators: 1: terms link, 2: privacy link. */
			esc_html__( 'I agree to the %1$s and %2$s', 'hi-wpessential' ),
			$terms ? '<a href="' . esc_url( (string) get_permalink( $terms ) ) . '">' . esc_html__( 'Terms', 'hi-wpessential' ) . '</a>' : esc_html__( 'Terms', 'hi-wpessential' ),
			$privacy ? '<a href="' . esc_url( (string) get_permalink( $privacy ) ) . '">' . esc_html__( 'Privacy policy', 'hi-wpessential' ) . '</a>' : esc_html__( 'Privacy policy', 'hi-wpessential' )
		)
		. '</span></label></p>';
}
add_action( 'woocommerce_register_form', 'wpessential_woo_register_terms', 30 );

/**
 * Requires the terms checkbox.
 *
 * @param WP_Error $errors Registration errors.
 * @return WP_Error
 */
function wpessential_woo_register_validate( $errors ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the register nonce first.
	if ( empty( $_POST['wpe_agree'] ) ) {
		$errors->add( 'wpe_agree', __( 'Please accept the Terms and Privacy policy.', 'hi-wpessential' ) );
	}
	return $errors;
}
add_filter( 'woocommerce_registration_errors', 'wpessential_woo_register_validate' );

/**
 * Saves the full name on the new customer.
 *
 * @param int $customer_id New customer ID.
 */
function wpessential_woo_register_save( $customer_id ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the register nonce first.
	$name = isset( $_POST['wpe_full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['wpe_full_name'] ) ) : '';
	if ( '' === $name ) {
		return;
	}
	$parts = explode( ' ', $name, 2 );
	wp_update_user(
		array(
			'ID'           => $customer_id,
			'first_name'   => $parts[0],
			'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
			'display_name' => $name,
		)
	);
}
add_action( 'woocommerce_created_customer', 'wpessential_woo_register_save' );

/**
 * Lost / reset password cards (Figma 30-32): one centred card with a heading and lead line.
 *
 * @param string $title Card heading.
 * @param string $lead  Line under the heading.
 */
function wpessential_woo_card_open( $title, $lead ) {
	echo '<div class="wpe-auth is-register is-card"><div class="wpe-auth__form"><h1 class="wpe-auth__heading">' . esc_html( $title ) . '</h1><p class="wpe-auth__lead">' . esc_html( $lead ) . '</p>';
}
add_action( 'woocommerce_before_lost_password_form', static fn() => wpessential_woo_card_open( __( 'Forgot your password?', 'hi-wpessential' ), __( 'Enter your email and we will send a reset link.', 'hi-wpessential' ) ) );
add_action( 'woocommerce_before_reset_password_form', static fn() => wpessential_woo_card_open( __( 'Set a new password', 'hi-wpessential' ), __( 'Choose a strong password you do not use elsewhere.', 'hi-wpessential' ) ) );
add_action( 'woocommerce_before_lost_password_confirmation_message', static fn() => wpessential_woo_card_open( __( 'Check your inbox', 'hi-wpessential' ), __( 'We sent a reset link to your email. It expires in 60 minutes.', 'hi-wpessential' ) ) );
add_action(
	'woocommerce_after_lost_password_form',
	static function () {
		echo '<p class="wpe-auth__switch"><a href="' . esc_url( (string) wc_get_page_permalink( 'myaccount' ) ) . '"><span aria-hidden="true">←</span> ' . esc_html__( 'Back to sign in', 'hi-wpessential' ) . '</a></p></div></div>';
	}
);
add_action( 'woocommerce_after_reset_password_form', static fn() => print( '</div></div>' ) );
add_action(
	'woocommerce_after_lost_password_confirmation_message',
	static function () {
		echo '<p><a class="wpe-auth__cta" href="mailto:">' . esc_html__( 'Open email app', 'hi-wpessential' ) . '</a></p>'
			. '<p class="wpe-auth__switch"><a href="' . esc_url( wc_lostpassword_url() ) . '">' . esc_html__( "Didn't get it? Resend", 'hi-wpessential' ) . '</a></p></div></div>';
	}
);
add_filter( 'woocommerce_lost_password_message', '__return_empty_string' );
add_filter( 'woocommerce_reset_password_message', '__return_empty_string' );
add_filter( 'woocommerce_lost_password_confirmation_message', '__return_empty_string' );

/*
 * Cart (Figma 24 / 25): "Order summary" heading and the empty cart message with plan and free plugin buttons.
 */
add_filter(
	'render_block_woocommerce/cart-order-summary-heading-block',
	static fn( $html ) => str_replace( 'wp-block-woocommerce-cart-order-summary-heading-block"', 'wp-block-woocommerce-cart-order-summary-heading-block" data-content="' . esc_attr__( 'Order summary', 'hi-wpessential' ) . '"', $html )
);
/** Empty cart message with plan and free plugin buttons (Figma 25). */
function wpessential_woo_empty_cart() {
	$pricing = get_page_by_path( 'pricing' );
	$plugins = get_page_by_path( 'plugins' );
	return '<div class="wpe-cart-empty"><h2 class="wpe-cart-empty__title">' . esc_html__( 'Your cart is empty', 'hi-wpessential' ) . '</h2>'
		. '<p class="wpe-cart-empty__text">' . esc_html__( 'Pick a plan to get WPEssential Pro, or download the free plugin.', 'hi-wpessential' ) . '</p><p class="wpe-cart-empty__actions">'
		. ( $pricing ? '<a class="is-primary" href="' . esc_url( (string) get_permalink( $pricing ) ) . '">' . esc_html__( 'See pricing', 'hi-wpessential' ) . '</a>' : '' )
		. ( $plugins ? '<a href="' . esc_url( (string) get_permalink( $plugins ) ) . '">' . esc_html__( 'Download free', 'hi-wpessential' ) . '</a>' : '' )
		. '</p></div>';
}
add_filter( 'render_block_woocommerce/empty-cart-block', 'wpessential_woo_empty_cart' );
add_action(
	'init',
	static function () {
		remove_action( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', 10 );
	}
);
add_action( 'woocommerce_cart_is_empty', static fn() => print( wpessential_woo_empty_cart() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the function.

/** Licences of the signed-in customer from the WPEssential Server plugin, as key => label. */
function wpessential_woo_customer_licences() {
	if ( ! is_user_logged_in() || ! class_exists( '\\WPEssential\\Server\\Licenses' ) || ! method_exists( '\\WPEssential\\Server\\Licenses', 'for_user' ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) \WPEssential\Server\Licenses::for_user( get_current_user_id() ) as $licence ) {
		if ( 'active' === ( $licence['status'] ?? '' ) ) {
			$out[ (string) $licence['license_key'] ] = ucfirst( (string) $licence['plan'] ) . ' · ' . substr( (string) $licence['license_key'], 0, 12 ) . '…';
		}
	}
	return $out;
}

/**
 * Pro add-on product (Figma 23): licence, site URL and demo, then add to cart.
 *
 * @return string
 */
function wpessential_woo_addon_detail() {
	$product = wc_get_product( get_the_ID() );
	if ( ! $product ) {
		return '';
	}
	$demos    = wc_get_products(
		array(
			'category' => array( 'demos' ),
			'status'   => 'publish',
			'limit'    => -1,
			'orderby'  => 'menu_order',
			'order'    => 'ASC',
		)
	);
	$licences = wpessential_woo_customer_licences();
	$options  = '<option value="">' . esc_html__( 'Select your Pro licence', 'hi-wpessential' ) . '</option>';
	foreach ( $licences as $key => $label ) {
		$options .= '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
	}
	$demo_opts = '';
	foreach ( $demos as $demo ) {
		$demo_opts .= '<option>' . esc_html( preg_replace( '/\s+demo$/i', '', $demo->get_name() ) ) . '</option>';
	}
	$image = (int) $product->get_image_id();
	ob_start();
	?>
	<div class="wpe-ess-pro wpe-addon">
		<div class="wpe-ess-pro__media">
			<?php if ( $image ) : ?>
				<?php echo wp_get_attachment_image( $image, 'large', false, array( 'class' => 'wpe-addon__img' ) ); ?>
			<?php else : ?>
				<div class="wpe-ess-pro__art is-teal"><span><?php echo esc_html( $product->get_name() ); ?></span></div>
			<?php endif; ?>
		</div>
		<form class="wpe-ess-pro__buy wpe-addon__form" method="post" action="<?php echo esc_url( wc_get_cart_url() ); ?>">
			<span class="wpe-ess-pro__badge is-teal"><?php esc_html_e( 'Pro add-on', 'hi-wpessential' ); ?></span>
			<h1 class="wpe-ess-pro__title wpe-addon__title"><?php echo esc_html( $product->get_name() ); ?></h1>
			<div class="wpe-ess-pro__lead"><?php echo wp_kses_post( wpautop( $product->get_short_description() ) ); ?></div>
			<p><label for="wpe_licence"><?php esc_html_e( 'Licence', 'hi-wpessential' ); ?></label><select id="wpe_licence" name="wpe_licence" required><?php echo $options; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></select></p>
			<p><label for="wpe_site"><?php esc_html_e( 'Site URL', 'hi-wpessential' ); ?></label><input id="wpe_site" name="wpe_site" type="url" placeholder="https://yoursite.com" required></p>
			<?php if ( $demo_opts ) : ?>
				<p><label for="wpe_demo"><?php esc_html_e( 'Demo to import', 'hi-wpessential' ); ?></label><select id="wpe_demo" name="wpe_demo"><?php echo $demo_opts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></select></p>
			<?php endif; ?>
			<p class="wpe-pro-buy__price"><b><?php echo wp_kses_post( wc_price( (float) $product->get_price(), array( 'decimals' => 0 ) ) ); ?></b><span><?php esc_html_e( 'one-time', 'hi-wpessential' ); ?></span></p>
			<input type="hidden" name="add-to-cart" value="<?php echo (int) $product->get_id(); ?>">
			<button type="submit" class="wpe-addon__submit"><?php esc_html_e( 'Add to cart', 'hi-wpessential' ); ?></button>
			<p class="wpe-pro-buy__note is-warm"><?php esc_html_e( 'Requires an active WPEssential Pro licence. No licence? Add Pro to the cart first.', 'hi-wpessential' ); ?></p>
		</form>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Keeps the add-on details with the cart item.
 *
 * @param array $data       Cart item data.
 * @param int   $product_id Product ID.
 * @return array
 */
function wpessential_woo_addon_cart_data( $data, $product_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce add-to-cart form.
	if ( has_term( 'pro-addons', 'product_cat', $product_id ) ) {
		foreach ( array( 'wpe_licence', 'wpe_demo' ) as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$data[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
			}
		}
		if ( isset( $_POST['wpe_site'] ) ) {
			$data['wpe_site'] = esc_url_raw( wp_unslash( $_POST['wpe_site'] ) );
		}
	}
	// phpcs:enable
	return $data;
}
add_filter( 'woocommerce_add_cart_item_data', 'wpessential_woo_addon_cart_data', 10, 2 );

/** Labels for the add-on details. */
function wpessential_woo_addon_fields() {
	return array(
		'wpe_licence' => __( 'Licence', 'hi-wpessential' ),
		'wpe_site'    => __( 'Site URL', 'hi-wpessential' ),
		'wpe_demo'    => __( 'Demo', 'hi-wpessential' ),
	);
}
add_filter(
	'woocommerce_get_item_data',
	static function ( $items, $cart_item ) {
		foreach ( wpessential_woo_addon_fields() as $key => $label ) {
			if ( ! empty( $cart_item[ $key ] ) ) {
				$items[] = array(
					'key'   => $label,
					'value' => esc_html( $cart_item[ $key ] ),
				);
			}
		}
		return $items;
	},
	10,
	2
);
add_action(
	'woocommerce_checkout_create_order_line_item',
	static function ( $item, $cart_key, $values ) {
		foreach ( wpessential_woo_addon_fields() as $key => $label ) {
			if ( ! empty( $values[ $key ] ) ) {
				$item->add_meta_data( $label, $values[ $key ] );
			}
		}
	},
	10,
	3
);


/** Delete account card under Account details (Figma 44). Administrators keep their account. */
function wpessential_woo_delete_account_card() {
	if ( current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<form class="wpe-account__card wpe-account__danger" method="post" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Delete your account? This cannot be undone.', 'hi-wpessential' ) ) ) . ');">'
		. '<h3>' . esc_html__( 'Delete account', 'hi-wpessential' ) . '</h3><p>' . esc_html__( 'Removes your account. Active licences stop receiving updates.', 'hi-wpessential' ) . '</p>'
		. wp_nonce_field( 'wpessential_delete_account', 'wpe_delete_nonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core markup.
		. '<button type="submit" name="wpe_delete_account" value="1">' . esc_html__( 'Delete account', 'hi-wpessential' ) . '</button></form>';
}
add_action( 'woocommerce_after_edit_account_form', 'wpessential_woo_delete_account_card' );

/** Deletes the signed-in customer's account after the nonce check, then signs out. */
function wpessential_woo_delete_account() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is checked right below.
	if ( empty( $_POST['wpe_delete_account'] ) || ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'wpessential_delete_account', 'wpe_delete_nonce' );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$user_id = get_current_user_id();
	wp_logout();
	wp_delete_user( $user_id );
	wp_safe_redirect( home_url( '/' ) );
	exit;
}
add_action( 'template_redirect', 'wpessential_woo_delete_account' );
