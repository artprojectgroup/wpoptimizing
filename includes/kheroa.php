<?php
/**
 * Living with Kheroa, which publishes pages as finished HTML.
 *
 * Each page has one owner. Kheroa's are stored and served by our page cache, but never rewritten;
 * the ones WordPress draws are optimized as always. The filter and the two actions declared here
 * are open to any other plugin that delivers finished pages.
 *
 * Loaded on every request: only functions and three cheap hooks, nothing runs at file scope.
 *
 * @package WPOptimizing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is this header Kheroa's own signature? It reads a page through WordPress to publish it, and
 * proves it with «<time>.<signature>», good for 60 seconds. Pure. The must-use file of the plugin
 * rules has its own copy (apg_wpopt_pr_kheroa_signed()): it runs before any plugin.
 *
 * @since 0.5.0
 * @param string $pass   Header X-Kheroa-Native.
 * @param string $secret KHEROA_SECRET, '' when it is not defined: then nothing is valid.
 * @param int    $now    Current time.
 * @return bool
 */
function wpoptimizing_kheroa_signed( $pass, $secret, $now ) {
	list( $time, $sign ) = array_pad( explode( '.', (string) $pass, 2 ), 2, '' );
	return '' !== (string) $secret && ctype_digit( $time ) && abs( $now - (int) $time ) < 60
		&& hash_equals( hash_hmac( 'sha256', 'native.' . $time, (string) $secret ), $sign );
}

/**
 * Must this page be left exactly as it comes? Asked once, in `wp`, when the page is known.
 *
 * @since 0.5.0
 * @return bool
 */
function wpoptimizing_skip_optimization() {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with a signature.
	$pass = isset( $_SERVER['HTTP_X_KHEROA_NATIVE'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_KHEROA_NATIVE'] ) : '';
	$skip = '' !== $pass && wpoptimizing_kheroa_signed( $pass, defined( 'KHEROA_SECRET' ) ? (string) KHEROA_SECRET : '', time() );
	if ( $skip && ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared by every page cache.
	}
	/**
	 * Filters whether this page is left as it comes: no minification, delayed scripts, critical
	 * CSS, lazy loading nor any change to its HTML. It is still stored by the page cache, and the
	 * rules that unload plugins, styles and scripts still apply.
	 *
	 * @since 0.5.0
	 * @param bool $skip Default: false.
	 */
	return (bool) apply_filters( 'wpoptimizing_skip_optimization', $skip );
}

/**
 * Is this drop-in Kheroa's? Ours takes its place without asking and without a copy: Kheroa puts
 * its own back when our page cache is switched off.
 *
 * @since 0.5.0
 * @param string $file Path.
 * @return bool
 */
function wpoptimizing_kheroa_dropin( $file ) {
	return is_file( $file ) && false !== strpos( (string) file_get_contents( $file, false, null, 0, 4096 ), '@package Kheroa\\Headless' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
}

/**
 * Kheroa has published or withdrawn a page: only that address goes, everywhere it is stored.
 *
 * @since 0.5.0
 * @param mixed  $place What the page is of (not used).
 * @param string $url   Its address.
 * @return void
 */
function wpoptimizing_kheroa_page_changed( $place, $url = '' ) {
	unset( $place );
	if ( is_string( $url ) && '' !== $url ) {
		wpoptimizing_page_cache_purge_everywhere( array( $url ), false );
	}
}
add_action( 'kheroa_page_changed', 'wpoptimizing_kheroa_page_changed', 10, 2 );

/**
 * Does Kheroa publish the page at this address? Read from the page itself, whoever serves it.
 *
 * @since 0.5.0
 * @param string $url Address.
 * @return bool
 */
function wpoptimizing_kheroa_page( $url ) {
	if ( ! defined( 'KHEROA_HEADLESS_DIR' ) ) {
		return false;
	}
	$r = wp_remote_get(
		$url,
		array(
			'timeout'   => 15,
			/** This filter is documented in wp-includes/class-wp-http-streams.php */
			'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for loopback requests.
		)
	);
	return ! is_wp_error( $r ) && wpoptimizing_kheroa_html( (string) wp_remote_retrieve_body( $r ) );
}

/**
 * Does this HTML carry Kheroa's generator tag? Pure.
 *
 * @since 0.5.0
 * @param string $html Page.
 * @return bool
 */
function wpoptimizing_kheroa_html( $html ) {
	return 1 === preg_match( '/<meta\b(?=[^>]*\bname=["\']?generator\b)(?=[^>]*\bcontent=["\']?Kheroa\b)/i', (string) $html );
}

