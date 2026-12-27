<?php
/**
 * Import source: Lazy Load for Videos.
 *
 * Two loose options decide it: `lly_opt` (YouTube) and `llv_opt` (Vimeo), where «1» means that
 * lazy loading is DISABLED for that service; anything else, or no option at all, means it is on
 * (class-frontend.php, 2.18). The rest (colours, titles, thumbnail sizes) is its player's look.
 *
 * @package WPOptimizing
 * @since   0.2.2
 */

defined( 'ABSPATH' ) || exit;

/**
 * The live configuration. Its defaults leave no option behind, so its folder counts too.
 *
 * @return array|null
 */
function wpoptimizing_import_src_lazy_load_for_videos_read() {
	$youtube = get_option( 'lly_opt', null );
	$vimeo   = get_option( 'llv_opt', null );
	if ( null === $youtube && null === $vimeo && ! ( defined( 'WP_PLUGIN_DIR' ) && is_dir( WP_PLUGIN_DIR . '/lazy-load-for-videos' ) ) ) {
		return null;
	}
	return array(
		'youtube' => '1' !== (string) $youtube,
		'vimeo'   => '1' !== (string) $vimeo,
	);
}

/**
 * Translate it. Pure apart from translations.
 *
 * @param array $r {youtube: bool, vimeo: bool} — lazy loading on for each.
 * @return array{changes:array,notes:array}
 */
function wpoptimizing_import_src_lazy_load_for_videos_map( array $r ) {
	$on = ! empty( $r['youtube'] ) || ! empty( $r['vimeo'] );
	return array(
		'changes' => array( wpoptimizing_importer_change( 'wpoptimizing_frontend_perf', 'lazy_embeds', $on, __( 'Lazy Load for YouTube and Vimeo', 'wpoptimizing' ) ) ),
		'notes'   => array(),
	);
}
