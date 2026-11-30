<?php
/**
 * Google Fonts for the Site Settings, the block editor and the kit.
 *
 * The full Google Fonts list ships with the theme (assets/data/google-fonts.json, built by
 * tools/fonts/google.py). A chosen font is downloaded to the site on save (uploads/wpessential-fonts,
 * no request to Google from visitors) or, when the site prefers, loaded from Google's CDN.
 * Chosen fonts become theme.json font families, so they also appear in every block's
 * typography panel, in the kit elements and in Elementor.
 *
 * @package WPEssential
 */

defined( 'ABSPATH' ) || exit;

/**
 * Google Fonts list: family => [ category, weights, italic, variable range|null ].
 *
 * @return array
 */
function wpessential_google_fonts() {
	static $fonts = null;
	if ( null === $fonts ) {
		$fonts = array();
		$file  = WPESSENTIAL_DIR . '/assets/data/google-fonts.json';
		$rows  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		foreach ( (array) $rows as $r ) {
			$fonts[ $r[0] ] = array( $r[1], $r[2], (bool) $r[3], $r[4] );
		}
	}
	return $fonts;
}

/**
 * CSS fallback stack for a Google Fonts category.
 *
 * @param string $family Family.
 * @return string
 */
function wpessential_google_stack( $family ) {
	$cat   = wpessential_google_fonts()[ $family ][0] ?? 'sans';
	$after = array(
		'serif'   => 'Georgia, serif',
		'mono'    => 'ui-monospace, monospace',
		'hand'    => 'cursive',
		'display' => 'system-ui, sans-serif',
	)[ $cat ] ?? 'system-ui, sans-serif';
	return '"' . str_replace( '"', '', $family ) . '", ' . $after;
}

/**
 * Google Fonts CSS2 URL for families.
 *
 * @param string[] $families Families.
 * @return string
 */
function wpessential_google_url( array $families ) {
	$parts = array();
	foreach ( array_unique( $families ) as $family ) {
		$f = wpessential_google_fonts()[ $family ] ?? null;
		if ( ! $f ) {
			continue;
		}
		if ( $f[3] ) {
			$axis = ( $f[2] ? 'ital,wght@0,' . $f[3][0] . '..' . $f[3][1] . ';1,' . $f[3][0] . '..' . $f[3][1] : 'wght@' . $f[3][0] . '..' . $f[3][1] );
		} else {
			$weights = $f[1] ? $f[1] : array( 400 );
			$axis    = $f[2] ? 'ital,wght@' . implode( ';', array_merge( array_map( static fn( $w ) => '0,' . $w, $weights ), array_map( static fn( $w ) => '1,' . $w, $weights ) ) ) : 'wght@' . implode( ';', $weights );
		}
		$parts[] = 'family=' . str_replace( '%20', '+', rawurlencode( $family ) ) . ':' . $axis;
	}
	return $parts ? 'https://fonts.googleapis.com/css2?' . implode( '&', $parts ) . '&display=swap' : '';
}

/**
 * Google families the site uses (body/heading/mono choices and the extra list).
 *
 * @return string[]
 */
function wpessential_google_families() {
	$v   = function_exists( 'wpessential_site_values' ) ? wpessential_site_values() : array();
	$out = array();
	foreach ( array( 'font_body', 'font_heading', 'font_mono' ) as $key ) {
		if ( ! empty( $v[ $key ] ) && 0 === strpos( $v[ $key ], 'google:' ) ) {
			$out[] = substr( $v[ $key ], 7 );
		}
	}
	foreach ( array_filter( array_map( 'trim', explode( '|', (string) ( $v['fonts_extra'] ?? '' ) ) ) ) as $family ) {
		$out[] = $family;
	}
	// Families picked in the Global typography sets.
	foreach ( $v as $key => $val ) {
		if ( 0 === strpos( $key, 'typo_' ) && function_exists( 'wpessential_site_json' ) ) {
			$family = (string) ( wpessential_site_json( $val )['family'] ?? '' );
			if ( 0 === strpos( $family, 'google:' ) ) {
				$out[] = substr( $family, 7 );
			}
		}
	}
	return array_values( array_unique( array_filter( $out, static fn( $f ) => isset( wpessential_google_fonts()[ $f ] ) ) ) );
}

/**
 * Fonts are served from the site (default) or from Google.
 *
 * @return bool
 */
function wpessential_fonts_local() {
	$v = function_exists( 'wpessential_site_values' ) ? wpessential_site_values() : array();
	return 'google' !== ( $v['fonts_delivery'] ?? '' );
}

/**
 * A theme.json font family entry for a Google family.
 *
 * @param string $slug   Slug.
 * @param string $family Family.
 * @return array
 */
function wpessential_google_family_entry( $slug, $family ) {
	$entry = array(
		'slug'       => $slug,
		'name'       => $family,
		'fontFamily' => wpessential_google_stack( $family ),
	);
	if ( wpessential_fonts_local() ) {
		$saved = (array) get_option( 'wpessential_fonts_local', array() );
		if ( ! empty( $saved[ $family ] ) ) {
			$entry['fontFace'] = $saved[ $family ];
		}
	}
	return $entry;
}

// Download the chosen fonts after the Site Settings are saved.
add_action(
	'customize_save_after',
	static function () {
		if ( ! wpessential_fonts_local() ) {
			return;
		}
		foreach ( wpessential_google_families() as $family ) {
			wpessential_font_download( $family );
		}
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		}
	},
	5
);

/**
 * Google families that still need Google's CDN (CDN mode, or the download failed).
 *
 * @return string[]
 */
function wpessential_google_remote() {
	$saved = wpessential_fonts_local() ? (array) get_option( 'wpessential_fonts_local', array() ) : array();
	return array_values( array_filter( wpessential_google_families(), static fn( $f ) => empty( $saved[ $f ] ) ) );
}

// Google Fonts are requested from the provider only in the explicitly selected CDN mode.
add_action(
	'wp_enqueue_scripts',
	static function () {
		$url = wpessential_google_url( wpessential_google_remote() );
		if ( $url ) {
			wp_enqueue_style( 'wpessential-google-fonts', $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts URL.
		}
	}
);/**
 * A theme.json font family entry for a Google family.
 *
 * @param string $slug   Slug.
 * @param string $family Family.
 * @return array
 */
function wpessential_google_family_entry( $slug, $family ) {
	return array(
		'slug'       => $slug,
		'name'       => $family,
		'fontFamily' => wpessential_google_stack( $family ),
	);
}

/**
 * Google families loaded only when the site owner selects CDN delivery.
 *
 * @return string[]
 */
function wpessential_google_remote() {
	return 'google' === ( wpessential_site_values()['fonts_delivery'] ?? '' ) ? wpessential_google_families() : array();
}

// Front end: Google Fonts are requested from the provider only in the explicitly selected CDN mode.
add_action(
	'wp_enqueue_scripts',
	static function () {
		$url = wpessential_google_url( wpessential_google_remote() );
		if ( $url ) {
			wp_enqueue_style( 'wpessential-google-fonts', $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts URL.
		}
	}
);
/**
 * A theme.json font family entry for a Google family.
 *
 * @param string $slug   Slug.
 * @param string $family Family.
 * @return array
 */
function wpessential_google_family_entry( $slug, $family ) {
	$entry = array(
		'slug'       => $slug,
		'name'       => $family,
		'fontFamily' => wpessential_google_stack( $family ),
	);
	if ( wpessential_fonts_local() ) {
		$saved = (array) get_option( 'wpessential_fonts_local', array() );
		if ( ! empty( $saved[ $family ] ) ) {
			$entry['fontFace'] = $saved[ $family ];
		}
	}
	return $entry;
}

// Download the chosen fonts after the Site Settings are saved.
add_action(
	'customize_save_after',
	static function () {
		if ( ! wpessential_fonts_local() ) {
			return;
		}
		foreach ( wpessential_google_families() as $family ) {
			wpessential_font_download( $family );
		}
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		}
	},
	5
);

/**
 * Google families that still need Google's CDN (CDN mode, or the download failed).
 *
 * @return string[]
 */
function wpessential_google_remote() {
	$saved = wpessential_fonts_local() ? (array) get_option( 'wpessential_fonts_local', array() ) : array();
	return array_values( array_filter( wpessential_google_families(), static fn( $f ) => empty( $saved[ $f ] ) ) );
}

// Google Fonts are requested from the provider only in the explicitly selected CDN mode.
add_action(
	'wp_enqueue_scripts',
	static function () {
		$url = wpessential_google_url( wpessential_google_remote() );
		if ( $url ) {
			wp_enqueue_style( 'wpessential-google-fonts', $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts URL.
		}
	}
);
