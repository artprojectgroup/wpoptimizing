<?php
/**
 * What the welcome wizard leaves configured in Speed and Media.
 *
 * The wizard used to set the cleanup and little else: the page cache, the CSS/JavaScript
 * optimization and most of «Page & browser» stayed off, and had to be switched on by hand on every
 * new site. These are the values used on real shops (two shops, 26/12/2026),
 * without what belongs to one site only: exclusions, object cache connection, CDN.
 *
 * Since 0.2.0 also what was still ticked by hand after every installation: the browser cache in
 * .htaccess, the critical CSS and, once the first analysis has seen the site, autoload cut down to
 * the essential options and the plugins the pages do not need.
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

/** Option: what waits for the first analysis to end (deleted when done). */
const WPOPTIMIZING_WIZARD_AFTER_SCAN_OPTION = 'wpoptimizing_wizard_after_scan';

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
			'speculation'    => 'conservative',
			'image_opt'      => 1,
			'resource_hints' => 1,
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
 * server allows it (Pro), the browser cache, and launch the job that does the rest (Pro: see
 * wizard-setup.php).
 *
 * @since 0.1.12
 * @param array $todo 'page_cache', 'browser', 'gfonts' and 'plugins', as chosen in the wizard.
 * @return string '' when all went well or there was nothing to do; otherwise why the page cache is off.
 */
function wpoptimizing_wizard_finish_site( array $todo ) {
	$code = '';
	if ( ! empty( $todo['page_cache'] ) ) {
		$code = (string) wpoptimizing_importer_page_cache_takeover();
	}
	if ( ! empty( $todo['browser'] ) && wpoptimizing_browser_cache_supported() && ! wpoptimizing_browser_cache_active() ) {
		wpoptimizing_browser_cache_enable(); // Leaves it alone when another plugin already writes these rules.
	}
	return $code;
}

/**
 * Why the page cache was not switched on, in words.
 *
 * @since 0.2.0
 * @param string $code wpoptimizing_page_cache_install() code.
 * @return string
 */
function wpoptimizing_wizard_page_cache_reason( $code ) {
	switch ( $code ) {
		case 'host_cache':
			return __( 'your hosting already keeps one', 'wpoptimizing' );
		case 'conflict':
			return __( 'another plugin already keeps one', 'wpoptimizing' );
		case 'foreign_dropin':
			return __( 'wp-content/advanced-cache.php belongs to something else', 'wpoptimizing' );
		case 'wpconfig-notwritable':
			return __( 'wp-config.php cannot be written', 'wpoptimizing' );
	}
	return (string) $code;
}

/**
 * What the wizard left for when the first analysis ends: autoload cut down to the essential
 * options (reversible: they keep their data).
 *
 * @since 0.2.0
 * @return void
 */
function wpoptimizing_wizard_after_scan() {
	$todo = get_option( WPOPTIMIZING_WIZARD_AFTER_SCAN_OPTION );
	if ( ! is_array( $todo ) ) {
		return;
	}
	delete_option( WPOPTIMIZING_WIZARD_AFTER_SCAN_OPTION );
	if ( ! empty( $todo['autoload'] ) && function_exists( 'wpoptimizing_autoload_deactivate_nonessential' ) ) {
		$res = wpoptimizing_autoload_deactivate_nonessential();
		if ( function_exists( 'wpoptimizing_audit_log' ) ) {
			wpoptimizing_audit_log(
				'autoload_aggressive',
				array(
					'count' => (int) $res['deactivated'],
					'bytes' => (int) $res['bytes'],
					'items' => array_slice( $res['names'], 0, 50 ),
				)
			);
		}
	}
}
add_action( 'wpoptimizing_after_scan', 'wpoptimizing_wizard_after_scan', 20, 0 );

/**
 * Run the second half on the page the wizard redirects to, or on the next screen of the plugin if
 * that one was never loaded (no other admin page pays for the check). After the import's own second
 * half, which removes what the old plugin left behind.
 *
 * @since 0.1.12
 * @return void
 */
function wpoptimizing_wizard_finish() {
	if ( wp_doing_ajax() || ! isset( $_GET['page'] ) || 0 !== strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'wpoptimizing' ) || isset( $_GET['wpopt_run_async'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which screen it is; what is done was saved by the wizard behind its nonce.
		return;
	}
	$todo = get_option( WPOPTIMIZING_WIZARD_FINISH_OPTION );
	if ( ! is_array( $todo ) || ! current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) {
		return;
	}
	delete_option( WPOPTIMIZING_WIZARD_FINISH_OPTION );
	$code = wpoptimizing_wizard_finish_site( $todo );
	$said = array();
	if ( '' !== $code ) {
		$said[] = sprintf(
			/* translators: %s: reason. */
			__( 'The page cache has not been switched on: %s. See Speed › Cache.', 'wpoptimizing' ),
			wpoptimizing_wizard_page_cache_reason( $code )
		);
	}
	if ( ! empty( $todo['browser'] ) && wpoptimizing_browser_cache_supported() && ! wpoptimizing_browser_cache_active() && '' === wpoptimizing_compat_owner( 'browser_cache' ) ) {
		$said[] = 'ignored' === wpoptimizing_browser_cache_check() ? wpoptimizing_browser_cache_ignored_message() : wpoptimizing_htaccess_notwritable_message();
	}
	if ( ! $said ) {
		return;
	}
	$flash        = wpoptimizing_flash_get();
	$flash        = is_array( $flash ) ? $flash : array(
		'code' => 'wpoptimizing_wizard_finish',
		'msg'  => '',
		'type' => 'warning',
	);
	$flash['msg'] = trim( $flash['msg'] . ' ' . implode( ' ', $said ) );
	set_transient( 'wpoptimizing_flash', $flash, 120 );
}
add_action( 'admin_init', 'wpoptimizing_wizard_finish', 30 );
