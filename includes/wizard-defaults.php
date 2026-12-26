<?php
/**
 * What the welcome wizard leaves configured in Speed and Media.
 *
 * The wizard used to set the cleanup and little else: the page cache, the CSS/JavaScript
 * optimization and most of «Page & browser» stayed off, and had to be switched on by hand on every
 * new site. These are the values used on real shops (two shops, 26/12/2026),
 * without what belongs to one site only: exclusions, object cache connection, CDN.
 *
 * Two halves. The settings are saved with the rest of the wizard, before the import, so what is
 * brought over from another plugin wins. Switching the page cache on waits for the next load: in
 * the wizard's own request a plugin it has just deactivated is still running.
 *
 * @package WPOptimizing
 * @since   0.1.12
 */

defined( 'ABSPATH' ) || exit;

/** Option: what is left to switch on, on the page the wizard goes to (deleted when done). */
const WPOPTIMIZING_WIZARD_FINISH_OPTION = 'wpoptimizing_wizard_finish';

/**
 * The settings behind the wizard's speed switches. Pure.
 *
 * @since 0.1.12
 * @param string $what 'page_cache' or 'browser'.
 * @param bool   $pro  Whether an active license lets the Pro ones in.
 * @return array<string,array<string,mixed>> Option name => the keys it sets.
 */
function wpoptimizing_wizard_defaults( $what, $pro = false ) {
	if ( 'page_cache' === $what ) {
		$out = array(
			'wpoptimizing_page_cache' => array(
				'ttl'             => 10 * HOUR_IN_SECONDS,
				'gzip'            => true,
				'mobile_separate' => true,
			),
		);
		return $out;
	}
	if ( 'browser' !== $what ) {
		return array();
	}
	$out = array(
		'wpoptimizing_asset_optimize' => array(
			'minify_css' => true,
			'minify_js'  => true,
			'test_mode'  => false,
		),
		'wpoptimizing_frontend_perf'  => array(
			'server_timing'  => 1,
			'lazy_embeds'    => 1,
			'image_opt_page' => 1,
			'image_lcp'      => 1,
			'lazy_bg'        => 1,
		),
	);
	return $out;
}

/**
 * Save one group on the current site, over what is there (exclusions and lists are kept).
 *
 * @since 0.1.12
 * @param string $what 'page_cache' or 'browser'.
 * @return void
 */
function wpoptimizing_wizard_defaults_save( $what ) {
	$pro = false;
	// Read on every request by the front end, so autoloaded; the other two are not.
	$autoload = array( 'wpoptimizing_asset_optimize', 'wpoptimizing_frontend_perf', 'wpoptimizing_delay_js' );
	foreach ( wpoptimizing_wizard_defaults( $what, $pro ) as $option => $values ) {
		$now = get_option( $option, array() );
		$new = array_merge( is_array( $now ) ? $now : array(), $values );
		if ( 'wpoptimizing_frontend_perf' === $option ) {
			$new = wpoptimizing_frontend_perf_sanitize( $new );
		}
		update_option( $option, $new, in_array( $option, $autoload, true ) );
	}
}

/**
 * The second half, on the current site: switch the page cache on, serve it without PHP where the
 * server allows it (Pro) and queue the reduced copies of the stylesheets (Pro).
 *
 * @since 0.1.12
 * @param array $todo 'page_cache' and 'browser', as chosen in the wizard.
 * @return string '' when all went well or there was nothing to do; otherwise why the page cache is off.
 */
function wpoptimizing_wizard_finish_site( array $todo ) {
	$code = '';
	if ( ! empty( $todo['page_cache'] ) ) {
		$code = (string) wpoptimizing_importer_page_cache_takeover();
	}
	return $code;
}

/**
 * Run the second half on the page the wizard redirects to (the address carries its mark, so no
 * other admin page pays for the check). After the import's own second half, which removes what the
 * old plugin left behind.
 *
 * @since 0.1.12
 * @return void
 */
function wpoptimizing_wizard_finish() {
	if ( ! isset( $_GET['wpopt_scan_started'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only its presence; what is done was saved by the wizard behind its nonce.
		return;
	}
	$todo = get_option( WPOPTIMIZING_WIZARD_FINISH_OPTION );
	if ( ! is_array( $todo ) || ! current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) {
		return;
	}
	delete_option( WPOPTIMIZING_WIZARD_FINISH_OPTION );
	$code = wpoptimizing_wizard_finish_site( $todo );
	if ( '' === $code ) {
		return;
	}
	$flash        = wpoptimizing_flash_get();
	$flash        = is_array( $flash ) ? $flash : array(
		'code' => 'wpoptimizing_wizard_finish',
		'msg'  => '',
		'type' => 'warning',
	);
	$flash['msg'] = trim(
		$flash['msg'] . ' ' . sprintf(
			/* translators: %s: reason code. */
			__( 'The page cache could not be switched on (%s): see Speed › Cache.', 'wpoptimizing' ),
			$code
		)
	);
	set_transient( 'wpoptimizing_flash', $flash, 120 );
}
add_action( 'admin_init', 'wpoptimizing_wizard_finish', 30 );
