<?php
/**
 * Import source: Cachify.
 *
 * One option, `cachify` (per site), merged over the defaults of Cachify::_get_options():
 * `cache_expires` (hours, 12), `compress_html` (0 none, 1 HTML, 2 HTML and inline JS),
 * `without_ids`, `without_agents` (comma lists), `only_guests`, `use_apc` (where it stores).
 * Read in Cachify 2.4.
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
function wpoptimizing_import_src_cachify_read() {
	$settings = get_option( 'cachify' );
	if ( is_array( $settings ) && ! empty( $settings ) ) {
		return $settings;
	}
	// Nothing saved: while it is active, it works with its defaults.
	return wpoptimizing_importer_is_active( 'cachify' ) ? array( '_plugin' => true ) : null;
}

/**
 * Translate it. Pure apart from translations.
 *
 * @param array $r The option.
 * @return array{changes:array,notes:array}
 */
function wpoptimizing_import_src_cachify_map( array $r ) {
	$notes = array();
	$text  = static function ( $key ) use ( $r ) {
		return is_scalar( $r[ $key ] ?? null ) ? trim( (string) $r[ $key ] ) : '';
	};
	$c     = array(
		wpoptimizing_importer_change( 'wpoptimizing_page_cache', 'ttl', wpoptimizing_importer_ttl( (int) ( $r['cache_expires'] ?? 12 ) * HOUR_IN_SECONDS, $notes ), __( 'Cache expiration', 'wpoptimizing' ) ),
	);
	if ( (int) $text( 'compress_html' ) > 0 ) {
		$c[] = wpoptimizing_importer_change( 'wpoptimizing_page_cache', 'minify_html', true, __( 'Cache minify', 'wpoptimizing' ) );
	}
	$agents = array_values( array_filter( array_map( 'trim', explode( ',', $text( 'without_agents' ) ) ), 'strlen' ) );
	if ( $agents ) {
		$c[] = wpoptimizing_importer_change( 'wpoptimizing_page_cache', 'reject_ua', $agents, __( 'Browser User Agents', 'wpoptimizing' ) );
	}
	if ( '' !== $text( 'without_ids' ) ) {
		$notes[] = wpoptimizing_importer_note(
			'skipped',
			sprintf(
				/* translators: 1: the setting's name in the other plugin, 2: list of post IDs. */
				__( '%1$s (%2$s): not imported; WPOptimizing excludes pages by their address. Add those pages\' paths to «Never cache these URL paths».', 'wpoptimizing' ),
				__( 'Post IDs', 'wpoptimizing' ),
				$text( 'without_ids' )
			)
		);
	}
	if ( isset( $r['only_guests'] ) && empty( $r['only_guests'] ) ) {
		$notes[] = wpoptimizing_importer_note(
			'info',
			sprintf(
				/* translators: %s: the setting's name in the other plugin. */
				__( '%s: not imported; WPOptimizing never serves cached pages to logged-in users.', 'wpoptimizing' ),
				__( 'Logged-in Users', 'wpoptimizing' )
			)
		);
	}
	return array(
		'changes' => $c,
		'notes'   => $notes,
	);
}
