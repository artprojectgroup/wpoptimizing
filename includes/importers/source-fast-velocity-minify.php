<?php
/**
 * Import source: Fast Velocity Minify.
 *
 * One option, `fvm_settings`: a JSON string (an array in older saves) by section, `html`, `css`,
 * `js`, `cdn`. Each section has `enable`; minification runs unless `min_disable` is set
 * (inc/common.php and inc/frontend.php, 3.5). Lists are one entry per line.
 *
 * @package WPOptimizing
 * @since   0.2.2
 */

defined( 'ABSPATH' ) || exit;

/**
 * The live configuration.
 *
 * @return array|null
 */
function wpoptimizing_import_src_fast_velocity_minify_read() {
	$settings = get_option( 'fvm_settings' );
	if ( is_string( $settings ) ) {
		$settings = json_decode( $settings, true );
	}
	return is_array( $settings ) && ! empty( $settings ) ? $settings : null;
}

/**
 * Translate it. Pure apart from translations.
 *
 * @param array $r The option, decoded.
 * @return array{changes:array,notes:array}
 */
function wpoptimizing_import_src_fast_velocity_minify_map( array $r ) {
	$c     = array();
	$notes = array();
	$on    = static function ( $section, $key ) use ( $r ) {
		return ! empty( $r[ $section ][ $key ] );
	};
	$list  = static function ( $section, $key ) use ( $r ) {
		$v = $r[ $section ][ $key ] ?? '';
		return is_string( $v ) ? array_values( array_filter( array_map( 'trim', (array) preg_split( '/[\r\n]+/', $v ) ), 'strlen' ) ) : array();
	};

	if ( $on( 'html', 'enable' ) ) {
		if ( ! $on( 'html', 'min_disable' ) ) {
			$c[] = wpoptimizing_importer_change( 'wpoptimizing_page_cache', 'minify_html', true, __( 'Minify HTML', 'wpoptimizing' ) );
		}
		if ( $on( 'html', 'disable_emojis' ) ) {
			$c[] = wpoptimizing_importer_change( 'wpoptimizing_core_tweaks', 'emojis', true, __( 'Disable Emojis', 'wpoptimizing' ) );
		}
		if ( $on( 'html', 'cleanup_header' ) ) {
			foreach ( array( 'generator', 'rsd_link', 'wlwmanifest', 'shortlink', 'rest_head_links' ) as $tweak ) {
				$c[] = wpoptimizing_importer_change( 'wpoptimizing_core_tweaks', $tweak, true, __( 'Header cleanup', 'wpoptimizing' ) );
			}
		}
	}
	$exclude = array();
	foreach ( array(
		'css' => array( 'minify_css', __( 'Minify CSS', 'wpoptimizing' ) ),
		'js'  => array( 'minify_js', __( 'Minify JavaScript', 'wpoptimizing' ) ),
	) as $section => $to ) {
		if ( $on( $section, 'enable' ) && ! $on( $section, 'min_disable' ) ) {
			$c[]     = wpoptimizing_importer_change( 'wpoptimizing_asset_optimize', $to[0], true, $to[1] );
			$exclude = array_merge( $exclude, $list( $section, 'ignore' ) );
		}
	}
	if ( $exclude ) {
		$c[] = wpoptimizing_importer_change( 'wpoptimizing_asset_optimize', 'exclude', array_values( array_unique( $exclude ) ), __( 'Excluded from Minification', 'wpoptimizing' ) );
	}
	if ( ( $on( 'css', 'enable' ) && $on( 'css', 'combine' ) ) || ( $on( 'js', 'enable' ) && $on( 'js', 'combine' ) ) ) {
		$notes[] = wpoptimizing_importer_note(
			'skipped',
			sprintf(
				/* translators: %s: the setting's name in the other plugin. */
				__( '%s: not imported. Combining files makes HTTP/2 sites slower and breaks scripts, so WPOptimizing does not do it.', 'wpoptimizing' ),
				__( 'Combine CSS and JavaScript files', 'wpoptimizing' )
			)
		);
	}
	// It defers and delays only the scripts and styles listed one by one; ours works the other
	// way round (everything but the listed ones), so switching ours on would not be the same.
	$none = array();
	foreach ( array(
		array( 'css', 'async', __( 'Load CSS files asynchronously', 'wpoptimizing' ) ),
		array( 'js', 'merge_defer', __( 'Defer JavaScript files', 'wpoptimizing' ) ),
		array( 'js', 'thirdparty', __( 'Delay third-party scripts', 'wpoptimizing' ) ),
	) as $item ) {
		if ( $on( $item[0], 'enable' ) && $list( $item[0], $item[1] ) ) {
			$none[] = $item[2];
		}
	}
	if ( $none ) {
		$notes[] = wpoptimizing_importer_note(
			'review',
			sprintf(
				/* translators: %s: list of settings in the other plugin. */
				__( '%s: not imported. The other plugin does it only with the files listed one by one; WPOptimizing does it with every file except the ones you exclude. Switch it on in Performance if you want it.', 'wpoptimizing' ),
				implode( ', ', $none )
			)
		);
	}
	if ( $on( 'cdn', 'enable' ) && ! empty( $r['cdn']['domain'] ) ) {
		$notes[] = wpoptimizing_importer_note(
			'review',
			sprintf(
				/* translators: %s: the setting's name in the other plugin. */
				__( '%s: not imported. It only applied to the files the other plugin optimized, while WPOptimizing\'s CDN rewrites every static file; set it up yourself if your CDN serves them all.', 'wpoptimizing' ),
				__( 'CDN URL', 'wpoptimizing' )
			)
		);
	}
	return array(
		'changes' => $c,
		'notes'   => $notes,
	);
}
