<?php
/**
 * Which web server the site runs on: one answer for everything that writes a .htaccess or gives
 * the lines for a server that does not read it. On its own because page-cache-static.php needs
 * it on every page and the .htaccess writer is not wanted there.
 *
 * @package WPOptimizing
 * @since   0.3.3
 */

defined( 'ABSPATH' ) || exit;

/**
 * Which web server this is, for what it does with a .htaccess. Pure.
 *
 * The name is not enough: a host can sign LiteSpeed as anything («QemuSpeed», seen on
 * 28/12/2026), and it was taken for Nginx. LSWS_EDITION and X-LSCACHE are set by the server
 * itself, not by the visitor, and its PHP runs under its own interface («litespeed»). Apache's
 * name goes first because it can run PHP under that interface too.
 *
 * @since 0.3.3
 * @param array  $server $_SERVER.
 * @param string $sapi   PHP_SAPI.
 * @return string openlitespeed|apache|litespeed|nginx|other, or '' when there is no web server (WP-CLI).
 */
function wpoptimizing_web_server( array $server, $sapi ) {
	$name = strtolower( (string) ( $server['SERVER_SOFTWARE'] ?? '' ) );
	if ( 0 === stripos( (string) ( $server['LSWS_EDITION'] ?? '' ), 'openlitespeed' ) || false !== strpos( $name, 'openlitespeed' ) ) {
		return 'openlitespeed';
	}
	foreach ( array( 'apache', 'litespeed', 'nginx' ) as $known ) {
		if ( false !== strpos( $name, $known ) ) {
			return $known;
		}
	}
	if ( ! empty( $server['LSWS_EDITION'] ) || ! empty( $server['X-LSCACHE'] ) || 'litespeed' === $sapi ) {
		return 'litespeed';
	}
	return '' === $name ? '' : 'other';
}

/**
 * wpoptimizing_web_server() for this request.
 *
 * @since 0.3.3
 * @return string
 */
function wpoptimizing_current_web_server() {
	$server = array();
	foreach ( array( 'SERVER_SOFTWARE', 'LSWS_EDITION', 'X-LSCACHE' ) as $key ) {
		$server[ $key ] = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
	}
	return wpoptimizing_web_server( $server, PHP_SAPI );
}
