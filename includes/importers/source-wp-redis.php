<?php
/**
 * Import source: WP Redis (Pantheon).
 *
 * No settings screen and no option: the connection is the global `$redis_server` of
 * wp-config.php (host, port, auth, database) or, without it, CACHE_HOST, CACHE_PORT, CACHE_DB
 * and CACHE_PASSWORD of the server's environment (wp-redis.php, 1.4). Only offered while its
 * folder is on the site.
 *
 * Never imported, nor read: the password. Whether there is one is told in the note.
 *
 * @package WPOptimizing
 * @since   0.2.2
 */

defined( 'ABSPATH' ) || exit;

/**
 * The live configuration, without credentials.
 *
 * @return array|null
 */
function wpoptimizing_import_src_wp_redis_read() {
	if ( ! defined( 'WP_PLUGIN_DIR' ) || ! is_dir( WP_PLUGIN_DIR . '/wp-redis' ) ) {
		return null;
	}
	$server = $GLOBALS['redis_server'] ?? null;
	$out    = array( '_plugin' => true );
	foreach ( array(
		'host'     => 'CACHE_HOST',
		'port'     => 'CACHE_PORT',
		'database' => 'CACHE_DB',
	) as $key => $env ) {
		$value = is_array( $server ) ? ( $server[ $key ] ?? null ) : ( isset( $_SERVER[ $env ] ) && is_scalar( $_SERVER[ $env ] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER[ $env ] ) ) : null );
		if ( is_scalar( $value ) && '' !== (string) $value ) {
			$out[ $key ] = $value;
		}
	}
	return $out;
}

/**
 * Translate it. Pure apart from translations.
 *
 * @param array $r {host, port, database} when set.
 * @return array{changes:array,notes:array}
 */
function wpoptimizing_import_src_wp_redis_map( array $r ) {
	$c    = array( wpoptimizing_importer_change( 'wpoptimizing_cache_settings', 'backend', 'redis', 'WP Redis' ) );
	$host = trim( (string) ( $r['host'] ?? '' ) );
	if ( '' !== $host ) {
		$c[] = wpoptimizing_importer_change( 'wpoptimizing_cache_settings', 'redis_host', 'localhost' === $host ? '127.0.0.1' : $host, 'WP Redis' );
	}
	if ( (int) ( $r['port'] ?? 0 ) > 0 ) {
		$c[] = wpoptimizing_importer_change( 'wpoptimizing_cache_settings', 'redis_port', (int) $r['port'], 'WP Redis' );
	}
	if ( isset( $r['database'] ) ) {
		$c[] = wpoptimizing_importer_change( 'wpoptimizing_cache_settings', 'redis_database', max( 0, (int) $r['database'] ), 'WP Redis' );
	}
	return array(
		'changes' => $c,
		'notes'   => array(
			wpoptimizing_importer_note(
				'review',
				sprintf(
					/* translators: %s: the setting's name in the other plugin. */
					__( '%s: the connection was imported, but not switched on and without any password. If the server needs one, type it again in Cache › Object cache.', 'wpoptimizing' ),
					__( 'Object Cache', 'wpoptimizing' )
				)
			),
		),
	);
}
