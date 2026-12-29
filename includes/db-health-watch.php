<?php
/**
 * Damaged tables, noticed from the errors the site already gets. Loaded on every request.
 *
 * Nothing here reads a table to find out. On a client's site (29/12/2026) an InnoDB table had a damaged
 * page and MariaDB went down, with every site on it, each time somebody read those rows: a CHECK
 * TABLE would have done the same, and WordPress only saw «Error reconnecting to the database».
 * So at the end of a request that had database errors, and only then, they are read: one that
 * names a damaged table marks it at once; a connection cut counts against the tables of the
 * query, and only if the database server did restart at that moment.
 *
 * The rest (repair, optimize, warn) is in includes/db-health.php, loaded when there is work.
 *
 * @package WPOptimizing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Daily task: check, repair and optimize.
 */
const WPOPTIMIZING_DBH_DAILY = 'wpoptimizing_db_health_daily';

/**
 * The same for the tables just marked, without waiting for the daily task.
 */
const WPOPTIMIZING_DBH_NOW = 'wpoptimizing_db_health_now';

/**
 * What a database error says about the tables. Pure.
 *
 * «Incorrect key file» also appears when the disk fills up, but then it names a temporary table,
 * which wpoptimizing_db_error_tables() discards.
 *
 * @param string $error Error text.
 * @return string corrupta | caida (the connection was cut) | ''.
 */
function wpoptimizing_db_error_kind( $error ) {
	$error = (string) $error;
	if ( preg_match( '/marked as crashed|incorrect key file|is corrupt|corrupted|corrupt or contains bad data|doesn\'t exist in engine|tablespace is missing|got error (?:126|127|134|141|144|145|180)\b/i', $error ) ) {
		return 'corrupta';
	}
	return preg_match( '/server has gone away|lost connection to/i', $error ) ? 'caida' : '';
}

/**
 * Tables of this WordPress an error is about: the one it names or, if it names none, those of the
 * query. Pure.
 *
 * @param string $error Error text.
 * @param string $query Query.
 * @param string $base  Base table prefix.
 * @return string[]
 */
function wpoptimizing_db_error_tables( $error, $query, $base ) {
	if ( preg_match( '/table:? [\'"`]([^\'"`]+)[\'"`]/i', (string) $error, $m ) ) {
		$found = array( preg_replace( '/\.(?:MYI|MYD|MAI|MAD|ibd)$/i', '', basename( str_replace( array( '\\', '.' . $base ), array( '/', '/' . $base ), $m[1] ) ) ) );
	} elseif ( preg_match( '/\b(?:index|table) ([A-Za-z0-9_$]+) is corrupted/i', (string) $error, $m ) && '' !== $base && 0 === strpos( $m[1], $base ) ) {
		$found = array( $m[1] ); // MariaDB and MySQL say «Index <table> is corrupted», without quotes.
	} else {
		// Only the start: an INSERT may carry megabytes of somebody's text.
		preg_match_all( '/\b(?:FROM|JOIN|INTO|UPDATE|TABLE)\s+[`(\s]*([A-Za-z0-9_$]+)/i', substr( (string) $query, 0, 5000 ), $m );
		$found = $m[1];
	}
	$out = array();
	foreach ( $found as $table ) {
		if ( '' !== $base && 0 === strpos( $table, $base ) && preg_match( '/^[A-Za-z0-9_$]+$/', $table ) ) {
			$out[ $table ] = $table;
		}
	}
	return array_values( $out );
}

/**
 * Load what repairs and warns.
 *
 * @return void
 */
function wpoptimizing_db_health_load() {
	if ( function_exists( 'wpoptimizing_load_engine' ) ) {
		wpoptimizing_load_engine();
	}
	require_once __DIR__ . '/db-health.php';
}

/**
 * End of the request: look at its database errors, if there were any.
 *
 * @return void
 */
function wpoptimizing_db_health_watch() {
	global $wpdb, $EZSQL_ERROR; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- WordPress's own global.
	if ( ! $wpdb instanceof wpdb ) {
		return;
	}
	$errors = is_array( $EZSQL_ERROR ) ? array_slice( $EZSQL_ERROR, -50 ) : array(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Same.
	// WordPress could not connect again after a query: it ended with «Error reconnecting to the
	// database» without noting anything.
	$gone = null === $wpdb->dbh && '' !== (string) $wpdb->last_query;
	if ( $gone ) {
		$errors[] = array(
			'error_str' => 'server has gone away',
			'query'     => $wpdb->last_query,
		);
	}
	$seen = array();
	foreach ( $errors as $e ) {
		$error = (string) ( $e['error_str'] ?? '' );
		$kind  = wpoptimizing_db_error_kind( $error );
		if ( '' === $kind ) {
			continue;
		}
		$tables = wpoptimizing_db_error_tables( $error, (string) ( $e['query'] ?? '' ), (string) $wpdb->base_prefix );
		foreach ( $tables as $table ) {
			$seen[ $table ] = array(
				'motivo'  => $kind,
				'detalle' => substr( $error, 0, 300 ),
				'dudosa'  => count( $tables ) > 1,
				'ts'      => time(),
			);
		}
	}
	if ( ! $seen ) {
		return;
	}
	if ( $gone ) {
		// Without a database it waits in a file: the next request with errors, or the daily task, reads it.
		$file = WPOPT_DIR . '/db-crash.json';
		if ( is_dir( WPOPT_DIR ) && ( ! file_exists( $file ) || filesize( $file ) < 65536 ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- One line appended to our own file while the database is down.
			file_put_contents( $file, wp_json_encode( $seen ) . "\n", FILE_APPEND | LOCK_EX );
		}
		return;
	}
	wpoptimizing_db_health_load();
	wpoptimizing_db_health_seen( $seen );
}
add_action( 'shutdown', 'wpoptimizing_db_health_watch', 1 );

/**
 * Keep the daily task scheduled, at the start of the quiet hours of the analysis (02:00-06:00 by
 * default) and at a different minute on each site.
 *
 * @return void
 */
function wpoptimizing_db_health_schedule() {
	if ( wp_next_scheduled( WPOPTIMIZING_DBH_DAILY ) ) {
		return;
	}
	$hour = max( 0, min( 23, (int) get_option( 'wpoptimizing_scan_offpeak_start', 2 ) ) );
	$when = ( new DateTimeImmutable( 'now', wp_timezone() ) )->setTime( $hour, crc32( home_url( '/' ) ) % 60 )->getTimestamp();
	wp_schedule_event( $when <= time() ? $when + DAY_IN_SECONDS : $when, 'daily', WPOPTIMIZING_DBH_DAILY );
}
add_action( 'init', 'wpoptimizing_db_health_schedule' );

add_action(
	WPOPTIMIZING_DBH_DAILY,
	static function () {
		wpoptimizing_db_health_load();
		wpoptimizing_in_admin_locale( 'wpoptimizing_db_health_daily' );
	}
);
add_action(
	WPOPTIMIZING_DBH_NOW,
	static function () {
		wpoptimizing_db_health_load();
		wpoptimizing_in_admin_locale( 'wpoptimizing_db_health_fix_marked' );
	}
);

/*
 * APG Backup Suite. The backup reads whole tables, so it asks first which ones are damaged and
 * which were checked today. It repairs the InnoDB ones, because it has the copy to fill the gaps.
 */
add_filter(
	'wpoptimizing_tablas_danadas',
	static function ( $tables ) {
		wpoptimizing_db_health_load();
		return (array) $tables + wpoptimizing_db_health_own();
	}
);
add_filter(
	'wpoptimizing_tablas_revisadas',
	static function ( $tables ) {
		return (array) $tables + (array) get_option( 'wpoptimizing_db_reviewed', array() );
	}
);
add_filter(
	'wpoptimizing_mantenimiento_en_curso',
	static function ( $running ) {
		if ( $running || get_site_transient( 'wpoptimizing_db_health_running' ) ) {
			return true;
		}
		$queue = get_option( 'wpoptimizing_rebuild_queue', array() );
		return is_array( $queue ) && ! empty( $queue['running'] );
	}
);
add_action(
	'apg_backup_tabla_reparada',
	static function ( $table ) {
		wpoptimizing_db_health_load();
		wpoptimizing_db_health_repaired( (string) $table, '', true );
	}
);
