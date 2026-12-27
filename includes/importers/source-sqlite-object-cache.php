<?php
/**
 * Import source: SQLite Object Cache.
 *
 * Using it is the setting: the object cache in a SQLite file, which is one of our backends. Its
 * option (`sqlite_object_cache_settings`) only holds retention and measuring details. Checked in
 * SQLite Object Cache 1.7.
 *
 * @package WPOptimizing
 * @since   0.2.2
 */

defined( 'ABSPATH' ) || exit;

/**
 * The live configuration: whether the plugin is on the site.
 *
 * @return array|null
 */
function wpoptimizing_import_src_sqlite_object_cache_read() {
	return defined( 'WP_PLUGIN_DIR' ) && is_dir( WP_PLUGIN_DIR . '/sqlite-object-cache' ) ? array( '_plugin' => true ) : null;
}

/**
 * Translate it. Pure apart from translations.
 *
 * @param array $r `_plugin` marks that the plugin is there.
 * @return array{changes:array,notes:array}
 */
function wpoptimizing_import_src_sqlite_object_cache_map( array $r ) {
	if ( empty( $r['_plugin'] ) ) {
		return array(
			'changes' => array(),
			'notes'   => array(),
		);
	}
	return array(
		'changes' => array( wpoptimizing_importer_change( 'wpoptimizing_cache_settings', 'backend', 'sqlite', 'SQLite Object Cache' ) ),
		'notes'   => array(
			wpoptimizing_importer_note(
				'review',
				sprintf(
					/* translators: %s: the setting's name in the other plugin. */
					__( '%s: not switched on by the import. Deactivate the other plugin first, then switch it on in Cache › Object cache.', 'wpoptimizing' ),
					__( 'Object Cache', 'wpoptimizing' )
				)
			),
		),
	);
}
