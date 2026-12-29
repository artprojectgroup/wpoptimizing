<?php
/**
 * Damaged tables: repair them, keep the healthy ones optimized, and warn.
 *
 * Decided with Emilio, 29/12/2026, after a damaged InnoDB table stopped a client's server:
 *
 * - MyISAM and Aria are checked every day (CHECK TABLE … QUICK reads the index) and repaired on
 *   their own. The database is built for that and it does not stop the server.
 * - An InnoDB table is NEVER checked, optimized or altered on suspicion: all of them read it whole
 *   and a damaged page stops the server, with every site on it. It is marked from the errors it
 *   gives (includes/db-health-watch.php), left alone, and explained. MySQL has no REPAIR for it:
 *   APG Backup Suite rebuilds it, because it has a backup to fill in what cannot be read.
 * - One restart of the server proves nothing (an update, no memory left): it takes three while
 *   reading the same table, within a week.
 *
 * @package WPOptimizing
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/db-rebuild.php';
require_once __DIR__ . '/db-autoinc.php';

/**
 * Marked tables, for the whole network: {tables: {name: {motivo, estado, desde, detalle, dudosa,
 * avisada, ts}}, crashes: list of {table, boot, ts}}.
 */
const WPOPTIMIZING_DBH_OPTION = 'wpoptimizing_db_health';

/**
 * Restarts of the database server while reading a table, in a week, to take it as damaged.
 */
const WPOPTIMIZING_DBH_CRASHES = 3;

/**
 * Whether a table is the saved copy of a damaged one, or the new one still being filled: nobody
 * else reads it. APG Backup Suite names them without the WordPress prefix on purpose. Pure.
 *
 * @param string $table Table.
 * @return bool
 */
function wpoptimizing_table_is_quarantined( $table ) {
	return 1 === preg_match( '/^(?:apgbd|apgbs|apgdanada)_/', (string) $table );
}

/**
 * State, normalised.
 *
 * @return array{tables:array<string,array>,crashes:array[]}
 */
function wpoptimizing_db_health_state() {
	$s = get_site_option( WPOPTIMIZING_DBH_OPTION, array() );
	return array(
		'tables'  => array_filter( (array) ( $s['tables'] ?? array() ), 'is_array' ),
		'crashes' => array_values( array_filter( (array) ( $s['crashes'] ?? array() ), 'is_array' ) ),
	);
}

/**
 * Save the state. Not autoloaded.
 *
 * @param array $s State.
 * @return void
 */
function wpoptimizing_db_health_save( array $s ) {
	if ( is_multisite() ) {
		update_site_option( WPOPTIMIZING_DBH_OPTION, $s );
	} else {
		update_option( WPOPTIMIZING_DBH_OPTION, $s, false );
	}
}

/**
 * Engine of a table, in lower case, or '' when it does not exist. It does not read the table.
 *
 * @param string $table Table.
 * @return string
 */
function wpoptimizing_db_health_engine( $table ) {
	global $wpdb;
	static $engines = array();
	if ( ! isset( $engines[ $table ] ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Kept in the static above.
		$engines[ $table ] = strtolower( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ) );
	}
	return $engines[ $table ];
}

/**
 * Tables this plugin has marked and are still bad, as APG Backup Suite expects them.
 *
 * @return array<string,array{motivo:string,estado:string,desde:int,copia:int,reparable:bool,url:string}>
 */
function wpoptimizing_db_health_own() {
	$out = array();
	$can = (bool) has_action( 'apg_backup_repara_tabla' ); // Not in its free edition.
	foreach ( wpoptimizing_db_health_state()['tables'] as $table => $t ) {
		if ( 'danada' === ( $t['estado'] ?? '' ) ) {
			$out[ $table ] = array(
				'motivo'    => (string) ( $t['motivo'] ?? 'corrupta' ),
				'estado'    => 'danada',
				'desde'     => (int) ( $t['desde'] ?? 0 ),
				'copia'     => 0,
				// It does not list a table until it finds or repairs it, so here it is up to us.
				'reparable' => $can && 'innodb' === wpoptimizing_db_health_engine( $table ),
				'url'       => wpoptimizing_db_health_url(),
			);
		}
	}
	return $out;
}

/**
 * Every damaged table known: ours and those APG Backup Suite found while copying. Its word goes
 * first: it knows whether it can repair them.
 *
 * @return array<string,array>
 */
function wpoptimizing_db_health_damaged() {
	/**
	 * Damaged tables APG Backup Suite knows of.
	 *
	 * @since 0.4.0
	 * @param array<string,array> $tables Table => motivo, estado, desde, copia, reparable, url.
	 */
	$theirs = array_filter( (array) apply_filters( 'apg_backup_tablas_danadas', array() ), 'is_array' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- APG Backup Suite's hook.
	return $theirs + wpoptimizing_db_health_own();
}

/**
 * Whether a table must not be read, optimized or altered.
 *
 * @param string $table Table.
 * @return bool
 */
function wpoptimizing_table_is_damaged( $table ) {
	return wpoptimizing_table_is_quarantined( $table ) || isset( wpoptimizing_db_health_damaged()[ $table ] );
}

/**
 * Tables tab.
 *
 * @return string
 */
function wpoptimizing_db_health_url() {
	return add_query_arg(
		array(
			'page' => 'wpoptimizing',
			'tab'  => 'tables',
		),
		admin_url( 'admin.php' )
	);
}

/**
 * When the database server started, or 0.
 *
 * @return int
 */
function wpoptimizing_db_health_boot() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A live status value.
	$up = $wpdb->get_row( "SHOW GLOBAL STATUS LIKE 'Uptime'", ARRAY_N );
	return isset( $up[1] ) ? time() - (int) $up[1] : 0;
}

/**
 * Add the restarts that match, and say which tables have reached the limit. Pure.
 *
 * A cut connection only counts if the server started around that moment; otherwise it was a
 * timeout or a packet too large. The restarts of a week count, each once for each table.
 *
 * @param array[]             $crashes Known: table, boot, ts.
 * @param array<string,array> $seen    Table => its error, with ts.
 * @param int                 $boot    When the server started.
 * @param int                 $now     Now.
 * @return array{0:array[],1:string[]} [ crashes, tables over the limit ]
 */
function wpoptimizing_db_health_count_crashes( array $crashes, array $seen, $boot, $now ) {
	$crashes = array_values(
		array_filter(
			$crashes,
			static function ( $c ) use ( $now ) {
				return (int) ( $c['ts'] ?? 0 ) > $now - WEEK_IN_SECONDS;
			}
		)
	);
	foreach ( $seen as $table => $e ) {
		$ts = (int) ( $e['ts'] ?? 0 );
		if ( $boot <= 0 || $boot < $ts - 120 || $boot > $ts + 5 * MINUTE_IN_SECONDS ) {
			continue;
		}
		foreach ( $crashes as $c ) {
			if ( $c['table'] === $table && abs( (int) $c['boot'] - $boot ) < 10 ) {
				continue 2; // The same restart, seen by another request.
			}
		}
		$crashes[] = array(
			'table' => (string) $table,
			'boot'  => (int) $boot,
			'ts'    => $ts,
		);
	}
	$crashes = array_slice( $crashes, -100 );
	$over    = array_keys(
		array_filter(
			array_count_values( array_column( $crashes, 'table' ) ),
			static function ( $n ) {
				return $n >= WPOPTIMIZING_DBH_CRASHES;
			}
		)
	);
	return array( $crashes, array_map( 'strval', $over ) );
}

/**
 * Errors of a request: mark the tables and get them repaired in a moment.
 *
 * @param array<string,array> $seen Table => motivo, detalle, dudosa, ts.
 * @return void
 */
function wpoptimizing_db_health_seen( array $seen ) {
	$s    = wpoptimizing_db_health_state();
	$mark = array();
	$cut  = array();
	foreach ( $seen as $table => $e ) {
		if ( wpoptimizing_table_is_quarantined( $table ) || 'danada' === ( $s['tables'][ $table ]['estado'] ?? '' ) ) {
			continue;
		}
		if ( 'caida' === ( $e['motivo'] ?? '' ) ) {
			$cut[ $table ] = $e;
		} else {
			$mark[ $table ] = $e;
		}
	}
	if ( $cut ) {
		$before                  = $s['crashes'];
		[ $s['crashes'], $over ] = wpoptimizing_db_health_count_crashes( $s['crashes'], $cut, wpoptimizing_db_health_boot(), time() );
		foreach ( $over as $table ) {
			if ( isset( $cut[ $table ] ) ) {
				$mark[ $table ] = array( 'dudosa' => false ) + $cut[ $table ];
			}
		}
		if ( ! $mark && $before === $s['crashes'] ) {
			return;
		}
	}
	if ( ! $mark && ! $cut ) {
		return;
	}
	foreach ( $mark as $table => $e ) {
		$s['tables'][ $table ] = array(
			'motivo'  => (string) $e['motivo'],
			'estado'  => 'danada',
			'desde'   => (int) $e['ts'],
			'detalle' => (string) $e['detalle'],
			'dudosa'  => ! empty( $e['dudosa'] ),
			'avisada' => false,
		);
	}
	wpoptimizing_db_health_save( $s );
	if ( $mark && ! wp_next_scheduled( WPOPTIMIZING_DBH_NOW ) ) {
		wp_schedule_single_event( time(), WPOPTIMIZING_DBH_NOW );
	}
}

/**
 * Restarts noted in the file while there was no database.
 *
 * @return void
 */
function wpoptimizing_db_health_read_file() {
	$file = WPOPT_DIR . '/db-crash.json';
	if ( ! file_exists( $file ) ) {
		return;
	}
	$lines = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	wp_delete_file( $file );
	foreach ( (array) $lines as $line ) {
		$seen = json_decode( (string) $line, true );
		if ( is_array( $seen ) ) {
			wpoptimizing_db_health_seen( array_filter( $seen, 'is_array' ) );
		}
	}
}

/**
 * What a CHECK TABLE or REPAIR TABLE result says is wrong, or '' when the table is fine. The last
 * «status» row decides («OK», «Table is already up to date»); an «error» row anywhere, or no
 * status row at all, is a problem. Pure.
 *
 * @param mixed $rows Result rows (Table, Op, Msg_type, Msg_text).
 * @return string
 */
function wpoptimizing_table_check_problem( $rows ) {
	if ( ! is_array( $rows ) || ! $rows ) {
		return __( 'the database gave no answer', 'wpoptimizing' );
	}
	$status = null;
	$error  = '';
	foreach ( $rows as $row ) {
		$type = strtolower( (string) ( $row['Msg_type'] ?? '' ) );
		$text = trim( (string) ( $row['Msg_text'] ?? '' ) );
		if ( 'error' === $type && '' === $error ) {
			$error = $text;
		} elseif ( 'status' === $type ) {
			$status = $text;
		}
	}
	if ( null !== $status && in_array( strtolower( $status ), array( 'ok', 'table is already up to date' ), true ) && '' === $error ) {
		return '';
	}
	return '' !== $error ? $error : (string) ( $status ?? __( 'the check did not finish', 'wpoptimizing' ) );
}

/**
 * Engine and size of the tables, from SHOW TABLE STATUS: it does not read their rows. A crashed
 * MyISAM or Aria table comes without an engine, with the error as its comment.
 *
 * @param string $like One table, or '' for all of them.
 * @return array<string,array{engine:string,file:bool,bytes:int,free:int}> file: MyISAM or Aria.
 */
function wpoptimizing_db_health_tables( $like = '' ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A live look at the tables.
	$rows = '' === $like
		? $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A )
		: $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $like ) ), ARRAY_A );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$out = array();
	foreach ( (array) $rows as $r ) {
		$engine = strtolower( (string) ( $r['Engine'] ?? '' ) );
		$note   = (string) ( $r['Comment'] ?? '' );
		$file   = in_array( $engine, array( 'myisam', 'aria' ), true )
			|| ( '' === $engine && preg_match( '/crashed|incorrect key file|got error 1\d\d/i', $note ) );

		$out[ (string) ( $r['Name'] ?? '' ) ] = array(
			'engine' => $engine,
			'file'   => (bool) $file,
			'bytes'  => (int) ( $r['Data_length'] ?? 0 ) + (int) ( $r['Index_length'] ?? 0 ),
			'free'   => (int) ( $r['Data_free'] ?? 0 ),
		);
	}
	unset( $out[''] );
	return $out;
}

/**
 * Check a MyISAM or Aria table and repair it if it is damaged. The caller has checked the engine.
 *
 * @param string $table Table, existing.
 * @param bool   $quick Only the index (the daily check).
 * @return array{bad:string,repaired:bool,note:string} bad: what the check said, '' if it is fine.
 *         note: what REPAIR said about the rows, or why it could not.
 */
function wpoptimizing_db_health_check( $table, $quick ) {
	global $wpdb;
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A repair cut halfway leaves the table crashed.
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table maintenance, never cached.
	$rows = $quick
		? $wpdb->get_results( $wpdb->prepare( 'CHECK TABLE %i QUICK', $table ), ARRAY_A )
		: $wpdb->get_results( $wpdb->prepare( 'CHECK TABLE %i', $table ), ARRAY_A );
	$bad  = '' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : wpoptimizing_table_check_problem( $rows );
	$out  = array(
		'bad'      => $bad,
		'repaired' => false,
		'note'     => '',
	);
	if ( '' === $bad ) {
		return $out;
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'REPAIR TABLE %i', $table ), ARRAY_A );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$still           = '' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : wpoptimizing_table_check_problem( $rows );
	$out['repaired'] = '' === $still;
	$out['note']     = $still;
	foreach ( (array) $rows as $r ) {
		// «Number of rows changed from 120 to 118»: what the repair could not save.
		if ( '' === $still && 'warning' === strtolower( (string) ( $r['Msg_type'] ?? '' ) ) ) {
			$out['note'] = (string) ( $r['Msg_text'] ?? '' );
		}
	}
	return $out;
}

/**
 * Note a table as repaired: here, or by APG Backup Suite.
 *
 * @param string $table Table.
 * @param string $note  What the repair said, if anything.
 * @param bool   $told  Whether the user already knows: APG Backup Suite writes about its own repairs.
 * @return void
 */
function wpoptimizing_db_health_repaired( $table, $note = '', $told = false ) {
	$s                     = wpoptimizing_db_health_state();
	$t                     = $s['tables'][ $table ] ?? array();
	$s['tables'][ $table ] = array(
		'estado'  => 'reparada',
		'detalle' => $note,
		'ts'      => time(),
		'avisada' => $told || ! empty( $t['avisada'] ),
	) + $t + array( 'desde' => time() );
	$s['crashes']          = wpoptimizing_db_health_forget( $s['crashes'], $table );
	wpoptimizing_db_health_save( $s );
	if ( function_exists( 'wpoptimizing_audit_log' ) ) {
		wpoptimizing_audit_log(
			'tables_repair',
			array(
				'count' => 1,
				'table' => $table,
				'note'  => $note,
			)
		);
	}
}

/**
 * Restarts without those of a table. Pure.
 *
 * @param array[] $crashes Restarts.
 * @param string  $table   Table.
 * @return array[]
 */
function wpoptimizing_db_health_forget( array $crashes, $table ) {
	return array_values(
		array_filter(
			$crashes,
			static function ( $c ) use ( $table ) {
				return ( $c['table'] ?? '' ) !== $table;
			}
		)
	);
}

/**
 * Take the mark off a table: it is fine, or the user says so.
 *
 * @param string $table Table.
 * @return void
 */
function wpoptimizing_db_health_clear( $table ) {
	$s = wpoptimizing_db_health_state();
	unset( $s['tables'][ $table ] );
	$s['crashes'] = wpoptimizing_db_health_forget( $s['crashes'], $table );
	wpoptimizing_db_health_save( $s );
}

/**
 * Deal with the marked tables: repair those that can be, and warn about what happened.
 *
 * @return void
 */
function wpoptimizing_db_health_fix_marked() {
	wpoptimizing_db_health_read_file();
	set_site_transient( 'wpoptimizing_db_health_running', 1, HOUR_IN_SECONDS );
	foreach ( wpoptimizing_db_health_state()['tables'] as $table => $t ) {
		if ( 'danada' !== ( $t['estado'] ?? '' ) ) {
			if ( (int) ( $t['ts'] ?? 0 ) < time() - WEEK_IN_SECONDS && ! empty( $t['avisada'] ) ) {
				wpoptimizing_db_health_clear( $table );
			}
			continue;
		}
		$now = wpoptimizing_db_health_tables( $table );
		if ( ! isset( $now[ $table ] ) ) {
			wpoptimizing_db_health_clear( $table ); // Deleted meanwhile.
			continue;
		}
		if ( $now[ $table ]['file'] ) {
			$r = wpoptimizing_db_health_check( $table, false );
			if ( '' === $r['bad'] ) {
				wpoptimizing_db_health_clear( $table );
			} elseif ( $r['repaired'] ) {
				wpoptimizing_db_health_repaired( $table, $r['note'] );
			} else {
				$s = wpoptimizing_db_health_state();

				$s['tables'][ $table ]['detalle'] = $r['note'];
				wpoptimizing_db_health_save( $s );
			}
		} elseif ( ! empty( $t['dudosa'] ) ) {
			// The error did not name it and the query had several: not enough to accuse it.
			wpoptimizing_db_health_clear( $table );
		} elseif ( empty( $t['avisada'] ) ) {
			/**
			 * A table that cannot be repaired here has just been found damaged.
			 *
			 * @since 0.4.0
			 * @param string $table Table.
			 * @param array  $info  motivo, estado, desde, copia, reparable, url.
			 */
			do_action( 'wpoptimizing_tabla_danada', $table, wpoptimizing_db_health_own()[ $table ] );
		}
	}
	delete_site_transient( 'wpoptimizing_db_health_running' );
	wpoptimizing_db_health_notify();
}

/**
 * Whether the maintenance must wait: a backup is reading the tables, or the server is busy.
 *
 * @return bool
 */
function wpoptimizing_db_health_must_wait() {
	if ( class_exists( 'APG_Backup_Runner' ) && is_callable( array( 'APG_Backup_Runner', 'current' ) ) ) {
		$job = APG_Backup_Runner::current();
		if ( is_array( $job ) && 'running' === ( $job['status'] ?? '' ) ) {
			return true;
		}
	}
	if ( class_exists( 'WPOPT_General_Cleanup' ) ) {
		$pct = WPOPT_General_Cleanup::server_load_pct();
		return null !== $pct && WPOPT_General_Cleanup::load_blocks( $pct, WPOPT_General_Cleanup::max_load(), false );
	}
	return false;
}

/**
 * The daily task looks after a table of this site: its own ones and, from the main site, those of
 * the network. Never the tables of another application in the same database. Pure.
 *
 * @param string $table   Table.
 * @param string $base    Base prefix.
 * @param bool   $network Whether it is a network.
 * @param int    $blog    Site.
 * @param bool   $main    Whether it is the main site.
 * @return bool
 */
function wpoptimizing_db_health_is_ours( $table, $base, $network, $blog, $main ) {
	if ( '' === $base || 0 !== strpos( $table, $base ) || wpoptimizing_table_is_quarantined( $table ) ) {
		return false;
	}
	if ( ! $network ) {
		return true;
	}
	return preg_match( '/^(\d+)_/', substr( $table, strlen( $base ) ), $m ) ? (int) $m[1] === (int) $blog : $main;
}

/**
 * Daily task: check and repair the MyISAM and Aria tables, give back numbers to the ids that lost
 * AUTO_INCREMENT, and optimize what has space to recover.
 *
 * @return void
 */
function wpoptimizing_db_health_daily() {
	global $wpdb;
	/**
	 * Whether the database is checked, repaired and optimized on its own every day.
	 *
	 * @since 0.4.0
	 * @param bool $enabled Default true.
	 */
	if ( ! apply_filters( 'wpoptimizing_db_health_enabled', true ) ) {
		return;
	}
	wpoptimizing_db_health_fix_marked();
	if ( wpoptimizing_db_health_must_wait() ) {
		if ( ! wp_next_scheduled( WPOPTIMIZING_DBH_DAILY, array( 'retry' ) ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, WPOPTIMIZING_DBH_DAILY, array( 'retry' ) );
		}
		return;
	}
	set_site_transient( 'wpoptimizing_db_health_running', 1, HOUR_IN_SECONDS );
	$start    = time();
	$damaged  = wpoptimizing_db_health_damaged();
	$reviewed = (array) get_option( 'wpoptimizing_db_reviewed', array() );
	$tables   = array();
	foreach ( wpoptimizing_db_health_tables() as $table => $info ) {
		if ( wpoptimizing_db_health_is_ours( $table, (string) $wpdb->base_prefix, is_multisite(), get_current_blog_id(), is_main_site() ) && ! isset( $damaged[ $table ] ) ) {
			$tables[ $table ] = $info;
		}
	}
	$reviewed = array_intersect_key( $reviewed, $tables );
	// The ones not looked at for longest first: if today there is no time for all, tomorrow goes on.
	uksort(
		$tables,
		static function ( $a, $b ) use ( $reviewed ) {
			return (int) ( $reviewed[ $a ] ?? 0 ) <=> (int) ( $reviewed[ $b ] ?? 0 );
		}
	);
	$settings = class_exists( 'WPOPT_General_Cleanup' ) ? ( new WPOPT_General_Cleanup() )->get_settings() : array();
	$optimize = ! isset( $settings['optimize_tables'] ) || ! empty( $settings['optimize_tables'] );
	$excluded = array_flip( (array) ( $settings['excluded_optimize_tables'] ?? array() ) );
	$queue    = array();
	// One restart while reading it is not proof, but enough not to read it whole again.
	$suspect = array_flip( array_column( wpoptimizing_db_health_state()['crashes'], 'table' ) );
	foreach ( $tables as $table => $info ) {
		if ( time() - $start > 2 * MINUTE_IN_SECONDS ) {
			break;
		}
		if ( $info['file'] ) {
			$r = wpoptimizing_db_health_check( $table, true );
			if ( '' !== $r['bad'] ) {
				if ( $r['repaired'] ) {
					wpoptimizing_db_health_repaired( $table, $r['note'] );
				} else {
					wpoptimizing_db_health_seen(
						array(
							$table => array(
								'motivo'  => 'corrupta',
								'detalle' => $r['note'],
								'ts'      => time(),
							),
						)
					);
					continue;
				}
			}
			if ( $optimize && ! isset( $excluded[ $table ] ) && $info['bytes'] <= wpoptimizing_autoinc_max_bytes() && wpoptimizing_rebuild_worth( $info['bytes'], $info['free'], MB_IN_BYTES ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table maintenance.
				$wpdb->get_results( $wpdb->prepare( 'OPTIMIZE TABLE %i', $table ), ARRAY_A );
			}
			$reviewed[ $table ] = time();
		} elseif ( 'innodb' === $info['engine'] && $optimize && ! isset( $excluded[ $table ] ) && ! isset( $suspect[ $table ] ) && count( $queue ) < 2
			&& $info['bytes'] >= wpoptimizing_rebuild_min_free()
			&& (int) ( $reviewed[ $table ] ?? 0 ) < time() - 30 * DAY_IN_SECONDS
			&& wpoptimizing_db_health_room_for( $info['bytes'] ) ) {
			// Weighed in the background and rebuilt only if it gives back at least a tenth.
			$queue[]            = 'auto:' . $table;
			$reviewed[ $table ] = time();
		}
	}
	update_option( 'wpoptimizing_db_reviewed', $reviewed, false );
	if ( $queue ) {
		wpoptimizing_rebuild_enqueue( $queue );
	}
	foreach ( wpoptimizing_autoinc_findings() as $table => $f ) {
		if ( ! isset( $damaged[ $table ] ) && '' === wpoptimizing_autoinc_blocker( $f, wpoptimizing_autoinc_max_bytes() ) ) {
			wpoptimizing_autoinc_fix( $table );
		}
	}
	delete_site_transient( 'wpoptimizing_db_health_running' );
	wpoptimizing_db_health_notify();
}

/**
 * Whether the disk has room for the copy a rebuild makes. Where it cannot be known, only small ones.
 *
 * @param int $bytes Size of the table.
 * @return bool
 */
function wpoptimizing_db_health_room_for( $bytes ) {
	$free = function_exists( 'disk_free_space' ) ? @disk_free_space( ABSPATH ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Blocked by open_basedir on some hosts.
	return false === $free ? $bytes <= GB_IN_BYTES : $free > 2 * $bytes + GB_IN_BYTES;
}

/**
 * What happened to a table and what to do, in one sentence.
 *
 * @param array $t Entry: ours, or from APG Backup Suite.
 * @return string
 */
function wpoptimizing_db_health_text( array $t ) {
	if ( 'reparada' === ( $t['estado'] ?? '' ) ) {
		return '' !== (string) ( $t['detalle'] ?? '' )
			/* translators: %s: what the database said, e.g. «Number of rows changed from 120 to 118». */
			? sprintf( __( 'it was damaged and has been repaired. The database says: %s', 'wpoptimizing' ), $t['detalle'] )
			: __( 'it was damaged and has been repaired.', 'wpoptimizing' );
	}
	if ( 'reparando' === ( $t['estado'] ?? '' ) ) {
		return __( 'it is damaged and APG Backup Suite is repairing it.', 'wpoptimizing' );
	}
	$what = 'caida' === ( $t['motivo'] ?? '' )
		? __( 'the database server restarts when it is read, and that stops every site on the server for a few seconds. It is no longer checked or optimized.', 'wpoptimizing' )
		: __( 'the database reports it as damaged and it could not be repaired automatically.', 'wpoptimizing' );
	if ( ! empty( $t['reparable'] ) ) {
		$copy = (int) ( $t['copia'] ?? 0 );
		return $what . ' ' . ( $copy > 0
			/* translators: %s: date of the backup. */
			? sprintf( __( 'APG Backup Suite can repair it, taking what cannot be read from the backup of %s.', 'wpoptimizing' ), wp_date( get_option( 'date_format' ), $copy ) )
			: __( 'APG Backup Suite can repair it.', 'wpoptimizing' ) );
	}
	return $what . ' ' . __( 'Restore it from a backup, with APG Backup Suite for example, or ask your hosting provider.', 'wpoptimizing' );
}

/**
 * One email for what is new: tables repaired or that need somebody. Only those found here: APG
 * Backup Suite writes about the ones it finds.
 *
 * @return void
 */
function wpoptimizing_db_health_notify() {
	$s   = wpoptimizing_db_health_state();
	$new = array_filter(
		$s['tables'],
		static function ( $t ) {
			return empty( $t['avisada'] );
		}
	);
	if ( ! $new ) {
		return;
	}
	foreach ( array_keys( $new ) as $table ) {
		$s['tables'][ $table ]['avisada'] = true;
	}
	wpoptimizing_db_health_save( $s ); // Before sending: a mail server that hangs must not repeat it every day.

	// On a network the tables are the network's business, and any site can set its own address.
	$to = is_multisite() ? array( (string) get_site_option( 'admin_email' ) ) : wpoptimizing_notification_recipients();
	$to = array_filter( $to, 'is_email' );
	if ( ! $to ) {
		return;
	}
	$known = wpoptimizing_db_health_damaged();
	$items = '';
	$bad   = false;
	foreach ( $new as $table => $t ) {
		$t      = 'danada' === $t['estado'] ? ( $known[ $table ] ?? $t ) : $t;
		$bad    = $bad || 'reparada' !== $t['estado'];
		$items .= '<li><code>' . esc_html( $table ) . '</code>: ' . esc_html( wpoptimizing_db_health_text( $t ) ) . '</li>';
	}
	$name    = wp_specialchars_decode( is_multisite() ? get_network()->site_name : get_bloginfo( 'name' ), ENT_QUOTES );
	$subject = $bad
		/* translators: %s: site name. */
		? sprintf( __( '[%s] There are damaged tables in the database', 'wpoptimizing' ), $name )
		/* translators: %s: site name. */
		: sprintf( __( '[%s] Damaged tables repaired in the database', 'wpoptimizing' ), $name );
	require_once __DIR__ . '/email-template.php';
	$html = wpoptimizing_email_html(
		array(
			'subtitle'  => __( 'Database', 'wpoptimizing' ),
			'body'      => '<tr><td style="padding:22px 28px 4px;font-size:14px;color:#1d2327;line-height:1.6"><ul>' . $items . '</ul></td></tr>',
			'cta_url'   => wpoptimizing_db_health_url(),
			'cta_label' => __( 'See the tables', 'wpoptimizing' ),
			'footer'    => esc_html__( 'Sent by WPOptimizing.', 'wpoptimizing' ),
		)
	);
	wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
}

/**
 * Who sees the warning and may act on it.
 *
 * @return bool
 */
function wpoptimizing_db_health_can() {
	return current_user_can( is_multisite() ? 'manage_network_options' : wpoptimizing_cap() );
}

/**
 * Warning on every admin screen while a table is damaged, whoever found it: APG Backup Suite only
 * warns on its own screen and in Site Health. The Tables tab also lists the ones repaired this week.
 *
 * @return void
 */
function wpoptimizing_db_health_notice() {
	if ( ! wpoptimizing_db_health_can() ) {
		return;
	}
	$tables = wpoptimizing_db_health_damaged();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which screen this is.
	$here = 'wpoptimizing' === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) && 'tables' === sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) );
	if ( $here ) {
		$items = '';
		foreach ( wpoptimizing_db_health_state()['tables'] as $table => $t ) {
			if ( 'reparada' === ( $t['estado'] ?? '' ) ) {
				$items .= '<li><code>' . esc_html( $table ) . '</code>: ' . esc_html( wpoptimizing_db_health_text( $t ) ) . '</li>';
			}
		}
		if ( '' !== $items ) {
			echo '<div class="notice notice-success"><p><strong>' . esc_html__( 'Damaged tables repaired this week', 'wpoptimizing' ) . '</strong></p><ul class="ul-disc">' . $items . '</ul></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}
	}
	if ( ! $tables ) {
		return;
	}
	$can = has_action( 'apg_backup_repara_tabla' );
	echo '<div class="notice notice-error"><p><strong>' . esc_html(
		sprintf(
			/* translators: %s: plugin name. */
			__( '%s: there are damaged tables in the database', 'wpoptimizing' ),
			wpoptimizing_brand_name()
		)
	) . '</strong></p>';
	foreach ( $tables as $table => $t ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p><code>' . esc_html( $table ) . '</code>: ' . esc_html( wpoptimizing_db_health_text( $t ) ) . ' ';
		wp_nonce_field( 'wpoptimizing_db_health', '_wpnonce', true, true );
		echo '<input type="hidden" name="action" value="wpoptimizing_db_health"><input type="hidden" name="table" value="' . esc_attr( $table ) . '">';
		if ( $can && ! empty( $t['reparable'] ) && 'reparando' !== ( $t['estado'] ?? '' ) ) {
			echo '<button type="submit" class="button button-primary" name="do" value="repair">' . esc_html__( 'Repair with APG Backup Suite', 'wpoptimizing' ) . '</button> ';
		}
		if ( isset( wpoptimizing_db_health_own()[ $table ] ) ) {
			echo '<button type="submit" class="button-link" name="do" value="dismiss">' . esc_html__( 'It is already fixed', 'wpoptimizing' ) . '</button>';
		}
		echo '</p></form>';
	}
	echo '</div>';
}
add_action( 'admin_notices', 'wpoptimizing_db_health_notice' );
add_action( 'network_admin_notices', 'wpoptimizing_db_health_notice' );

/**
 * The buttons of the warning.
 *
 * @return void
 */
function wpoptimizing_db_health_action() {
	if ( ! wpoptimizing_db_health_can() ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'wpoptimizing' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'wpoptimizing_db_health' );
	$table = isset( $_POST['table'] ) ? sanitize_text_field( wp_unslash( $_POST['table'] ) ) : '';
	$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$known = wpoptimizing_db_health_damaged();
	if ( isset( $known[ $table ] ) ) {
		if ( 'dismiss' === $do ) {
			wpoptimizing_db_health_clear( $table );
		} elseif ( 'repair' === $do && ! empty( $known[ $table ]['reparable'] ) ) {
			/**
			 * Ask APG Backup Suite to repair a table.
			 *
			 * @since 0.4.0
			 * @param string $table Table.
			 */
			do_action( 'apg_backup_repara_tabla', $table ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- APG Backup Suite's hook.
		}
	}
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : wpoptimizing_db_health_url() );
	exit;
}
add_action( 'admin_post_wpoptimizing_db_health', 'wpoptimizing_db_health_action' );
