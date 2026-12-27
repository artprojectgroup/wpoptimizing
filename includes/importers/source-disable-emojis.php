<?php
/**
 * Import source: Disable Emojis (GDPR friendly).
 *
 * It has no settings: being active is the setting. Offered while its folder is on the site.
 * Checked in Disable Emojis 1.9.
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
function wpoptimizing_import_src_disable_emojis_read() {
	return defined( 'WP_PLUGIN_DIR' ) && is_dir( WP_PLUGIN_DIR . '/disable-emojis' ) ? array( '_plugin' => true ) : null;
}

/**
 * Translate it. Pure.
 *
 * @param array $r `_plugin` marks that the plugin is there.
 * @return array{changes:array,notes:array}
 */
function wpoptimizing_import_src_disable_emojis_map( array $r ) {
	return array(
		'changes' => empty( $r['_plugin'] ) ? array() : array( wpoptimizing_importer_change( 'wpoptimizing_core_tweaks', 'emojis', true, 'Disable Emojis' ) ),
		'notes'   => array(),
	);
}
