<?php
/**
 * Browser cache + compression (.htaccess) — Fase 2.
 *
 * Adds a managed block to the site's .htaccess with mod_expires (far-future
 * Cache-Control/Expires for static assets), mod_deflate (GZIP compression) and
 * mod_headers (public Cache-Control). This is what makes a returning visitor's
 * browser reuse CSS/JS/images/fonts instead of re-downloading them, and serve
 * everything compressed — a big, safe win that complements the page cache.
 *
 * Apache/LiteSpeed only (Nginx ignores .htaccess; the rules are shown for manual
 * copy there). The block is written with WordPress' own insert_with_markers(), so
 * it only ever touches OUR marker and never a third-party plugin's rules. The
 * rule builder is pure and unit-tested; apply/remove/status wrap the filesystem.
 *
 * @package WPOptimizing
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/htaccess-block.php';

/**
 * Marker name for our managed .htaccess block.
 *
 * @return string
 */
function wpoptimizing_browser_cache_marker() {
	return 'WPOptimizing Browser Cache';
}

/**
 * Build the .htaccess rule lines (array, no BEGIN/END markers — insert_with_markers
 * adds those). Pure and unit-tested. TTLs mirror the industry defaults (WP Rocket):
 * HTML not cached by the browser, CSS/JS a year, images/fonts four months, favicon
 * a week, feeds an hour.
 *
 * @return array<string>
 */
function wpoptimizing_browser_cache_rules() {
	return array(
		'<IfModule mod_deflate.c>',
		'  AddOutputFilterByType DEFLATE text/html text/plain text/css text/javascript application/javascript application/json application/xml application/rss+xml image/svg+xml application/font-woff application/font-woff2 font/woff font/woff2 application/vnd.ms-fontobject application/x-font-ttf',
		'  <IfModule mod_headers.c>',
		'    Header append Vary: Accept-Encoding',
		'  </IfModule>',
		'</IfModule>',
		'<IfModule mod_brotli.c>',
		'  AddOutputFilterByType BROTLI_COMPRESS text/html text/plain text/css text/javascript application/javascript application/json application/xml image/svg+xml',
		'</IfModule>',
		'<IfModule mod_expires.c>',
		'  ExpiresActive On',
		'  ExpiresByType text/html "access plus 0 seconds"',
		'  ExpiresByType text/css "access plus 1 year"',
		'  ExpiresByType application/javascript "access plus 1 year"',
		'  ExpiresByType text/javascript "access plus 1 year"',
		'  ExpiresByType image/jpeg "access plus 4 months"',
		'  ExpiresByType image/png "access plus 4 months"',
		'  ExpiresByType image/gif "access plus 4 months"',
		'  ExpiresByType image/webp "access plus 4 months"',
		'  ExpiresByType image/avif "access plus 4 months"',
		'  ExpiresByType image/svg+xml "access plus 4 months"',
		'  ExpiresByType image/x-icon "access plus 1 week"',
		'  ExpiresByType font/woff "access plus 4 months"',
		'  ExpiresByType font/woff2 "access plus 4 months"',
		'  ExpiresByType application/font-woff "access plus 4 months"',
		// Legacy names many servers still send: Avada's awb-icons.woff arrives as font/x-woff,
		// and without its own line it got no max-age at all (PSI, artprojectgroup.es, 12/11/2026).
		'  ExpiresByType font/x-woff "access plus 4 months"',
		'  ExpiresByType application/x-font-woff "access plus 4 months"',
		'  ExpiresByType font/ttf "access plus 4 months"',
		'  ExpiresByType font/otf "access plus 4 months"',
		'  ExpiresByType application/x-font-ttf "access plus 4 months"',
		'  ExpiresByType application/vnd.ms-fontobject "access plus 1 month"',
		'  ExpiresByType application/rss+xml "access plus 1 hour"',
		'</IfModule>',
		'<IfModule mod_headers.c>',
		'  <FilesMatch "\.(css|js|woff2?|ttf|otf|eot|svg|jpe?g|png|gif|webp|avif|ico)$">',
		'    Header append Cache-Control "public"',
		'    Header unset Pragma',
		'  </FilesMatch>',
		// llms.txt as a file on disk (Native AEO Pack writes one): the web server answers it without
		// WordPress, so without the lifetime the page cache gives its own. Same one as there.
		'  <FilesMatch "^llms(-full)?\.txt$">',
		'    Header set Cache-Control "public, max-age=300, s-maxage=3600, stale-while-revalidate=86400"',
		'  </FilesMatch>',
		'</IfModule>',
		// Text files on disk went out as bare «text/plain», and browsers read them as windows-1252:
		// every accent of llms.txt came out broken (wpoptimizing.com, 27/12/2026).
		'<IfModule mod_mime.c>',
		'  AddCharset UTF-8 .txt .md',
		'</IfModule>',
	);
}

/**
 * Bring a block written by an older version up to date.
 *
 * It was only ever written by its button, so a rule added later never reached the sites that had
 * it on (wpoptimizing.com, 27/12/2026). Once per change of the rules, on an admin page of someone
 * who may write .htaccess.
 *
 * @since 0.3.0
 * @return void
 */
function wpoptimizing_browser_cache_refresh() {
	if ( wp_doing_ajax() || ! wpoptimizing_user_can_manage_dropin() ) {
		return;
	}
	$hash = md5( implode( "\n", wpoptimizing_browser_cache_rules() ) );
	// One .htaccess for the whole network: the network's option, so each site does not rewrite it.
	if ( get_site_option( 'wpoptimizing_browser_cache_rules' ) === $hash ) {
		return;
	}
	// First: a write that fails is not tried again on every page.
	if ( is_multisite() ) {
		update_site_option( 'wpoptimizing_browser_cache_rules', $hash );
	} else {
		update_option( 'wpoptimizing_browser_cache_rules', $hash, false );
	}
	if ( wpoptimizing_browser_cache_active() ) {
		wpoptimizing_browser_cache_apply( true );
	}
}
add_action( 'admin_init', 'wpoptimizing_browser_cache_refresh', 30 );

/**
 * Absolute path to the site's .htaccess (home path).
 *
 * @return string
 */
function wpoptimizing_browser_cache_htaccess_path() {
	return wpoptimizing_home_dir() . '.htaccess';
}

/**
 * Is the server Apache/LiteSpeed (so .htaccess is honoured)?
 * On OpenLiteSpeed that is only known by asking: wpoptimizing_browser_cache_check().
 *
 * @return bool
 */
function wpoptimizing_browser_cache_supported() {
	// '' is unknown (e.g. CLI): allow; writing the block is harmless on Nginx.
	return in_array( wpoptimizing_current_web_server(), array( '', 'apache', 'litespeed', 'openlitespeed' ), true );
}

/**
 * Write (or remove) our managed .htaccess block. Enabling uses WordPress'
 * insert_with_markers (only touches our marker); disabling strips the whole block
 * (markers included) and writes atomically.
 *
 * @param bool $enable True to write the rules, false to remove the block.
 * @return array { ok:bool, code:string, owner?:string } code: done|notwritable|writefail|foreign|nobackup.
 */
function wpoptimizing_browser_cache_apply( $enable ) {
	// Refuse to ADD a second block when another plugin already manages browser caching. Each
	// plugin's block has its own markers so both survive the write, and then the same file
	// types get two sets of Expires/Cache-Control headers with the last one silently winning —
	// nobody can tell from the UI which TTL is in effect. Checked here, at the write, and not
	// only in the screen that offers the button: removal is always allowed, so a site that
	// installs a competitor afterwards can still take our block out.
	$owner = $enable ? wpoptimizing_compat_owner( 'browser_cache' ) : '';
	if ( '' !== $owner ) {
		return array(
			'ok'    => false,
			'code'  => 'foreign',
			'owner' => $owner,
		);
	}
	$code = wpoptimizing_htaccess_block_apply(
		wpoptimizing_browser_cache_htaccess_path(),
		wpoptimizing_browser_cache_marker(),
		$enable ? wpoptimizing_browser_cache_rules() : null
	);
	// The same charset line, added by hand on our own sites before the plugin carried it.
	if ( $enable && 'done' === $code && wpoptimizing_htaccess_block_present( wpoptimizing_browser_cache_htaccess_path(), 'APG Charset' ) ) {
		wpoptimizing_htaccess_block_apply( wpoptimizing_browser_cache_htaccess_path(), 'APG Charset', null );
	}
	return array(
		'ok'   => 'done' === $code,
		'code' => $code,
	);
}

/**
 * Whether a Cache-Control header carries the year the block gives to scripts. Pure.
 *
 * @since 0.3.3
 * @param string $header Cache-Control header.
 * @return bool
 */
function wpoptimizing_browser_cache_has_expiry( $header ) {
	return 1 === preg_match( '/(?:^|[\s,])max-age=(\d+)/i', (string) $header, $m ) && (int) $m[1] >= 31536000;
}

/**
 * Does the server apply the block? OpenLiteSpeed only obeys the rewrite rules of a .htaccess, but
 * some hosts add a module for the rest: comparing two of them (28/12/2026), one gave our lifetimes
 * and the other did not. So one of WordPress' own scripts is asked for. The other servers are not
 * asked: what they do is known.
 *
 * @since 0.3.3
 * @param bool $fresh Ask again instead of using the last answer (kept for 12 hours).
 * @return string applied|ignored|unknown, or '' on a server that needs no check.
 */
function wpoptimizing_browser_cache_check( $fresh = false ) {
	if ( 'openlitespeed' !== wpoptimizing_current_web_server() ) {
		return '';
	}
	$last = $fresh ? false : get_transient( 'wpoptimizing_browser_cache_check' );
	if ( is_string( $last ) && '' !== $last ) {
		return $last;
	}
	$result = 'unknown';
	// A fresh .htaccess may take a few seconds to be read, as in wpoptimizing_pc_static_probe().
	foreach ( $fresh ? array( 0, 1, 2, 3 ) : array( 0 ) as $wait ) {
		if ( $wait ) {
			sleep( $wait );
		}
		$response = ( function_exists( 'wpoptimizing_loopback_get' ) ? 'wpoptimizing_loopback_get' : 'wp_remote_get' )(
			add_query_arg( 'wpopt', wp_rand(), includes_url( 'js/jquery/jquery.min.js' ) ),
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'sslverify'   => false,
				'cookies'     => array(),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$result = 'unknown';
			break;
		}
		$header = wp_remote_retrieve_header( $response, 'cache-control' );
		$result = wpoptimizing_browser_cache_has_expiry( implode( ', ', (array) $header ) ) ? 'applied' : 'ignored';
		if ( 'applied' === $result ) {
			break;
		}
	}
	set_transient( 'wpoptimizing_browser_cache_check', $result, 'unknown' === $result ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
	return $result;
}

/**
 * Switch the block on, and take it out again if the server ignores it.
 *
 * @since 0.3.3
 * @return array As wpoptimizing_browser_cache_apply(), plus the code 'ignored'.
 */
function wpoptimizing_browser_cache_enable() {
	$r = wpoptimizing_browser_cache_apply( true );
	if ( ! empty( $r['ok'] ) && 'ignored' === wpoptimizing_browser_cache_check( true ) ) {
		wpoptimizing_browser_cache_apply( false );
		return array(
			'ok'   => false,
			'code' => 'ignored',
		);
	}
	return $r;
}

/**
 * What to say when the server ignores the block.
 *
 * @since 0.3.3
 * @return string
 */
function wpoptimizing_browser_cache_ignored_message() {
	return __( 'This server is OpenLiteSpeed and does not apply these .htaccess rules: a test file came back without its expiry. Whoever manages the server can set expiry and compression in its own configuration.', 'wpoptimizing' );
}

/**
 * Is our managed block currently present in the .htaccess?
 *
 * @return bool
 */
function wpoptimizing_browser_cache_active() {
	return wpoptimizing_htaccess_block_present( wpoptimizing_browser_cache_htaccess_path(), wpoptimizing_browser_cache_marker() );
}

/**
 * Status snapshot for the admin UI.
 *
 * @return array
 */
function wpoptimizing_browser_cache_status() {
	$path = wpoptimizing_browser_cache_htaccess_path();
	return array(
		'active'    => wpoptimizing_browser_cache_active(),
		'supported' => wpoptimizing_browser_cache_supported(),
		'path'      => $path,
		'writable'  => file_exists( $path ) ? wp_is_writable( $path ) : wp_is_writable( dirname( $path ) ),
	);
}
