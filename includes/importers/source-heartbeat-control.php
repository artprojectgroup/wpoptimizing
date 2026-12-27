<?php
/**
 * Import source: Heartbeat Control (WP Media).
 *
 * One option, `heartbeat_control_settings`: a rule per area (`rules_dash`, `rules_front`,
 * `rules_editor`), each a one-row list with `heartbeat_control_behavior` (allow, disable, modify)
 * and `heartbeat_control_frequency` (seconds, only used with modify). Read in Heartbeat.php, 2.0.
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
function wpoptimizing_import_src_heartbeat_control_read() {
	$settings = get_option( 'heartbeat_control_settings' );
	return is_array( $settings ) && ! empty( $settings ) ? $settings : null;
}

/**
 * Translate it. Pure apart from translations.
 *
 * @param array $r The option.
 * @return array{changes:array,notes:array}
 */
function wpoptimizing_import_src_heartbeat_control_map( array $r ) {
	$notes = array();
	$zones = array();
	foreach ( array(
		'rules_dash'   => 'admin',
		'rules_editor' => 'editor',
		'rules_front'  => 'front',
	) as $key => $zone ) {
		$rule = is_array( $r[ $key ] ?? null ) ? reset( $r[ $key ] ) : null;
		$how  = is_array( $rule ) ? (string) ( $rule['heartbeat_control_behavior'] ?? '' ) : '';
		if ( 'disable' === $how ) {
			$zones[ $zone ] = 'off';
		} elseif ( 'modify' === $how && (int) ( $rule['heartbeat_control_frequency'] ?? 0 ) > 0 ) {
			$zones[ $zone ] = (int) $rule['heartbeat_control_frequency'];
		} elseif ( 'allow' === $how ) {
			$zones[ $zone ] = 'default';
		}
	}
	return array(
		'changes' => wpoptimizing_importer_heartbeat( $zones, __( 'Heartbeat Behavior', 'wpoptimizing' ), $notes ),
		'notes'   => $notes,
	);
}
