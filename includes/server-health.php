<?php
/**
 * Redis and MySQL: what their own counters say is wrong, in a sentence somebody can act on.
 *
 * Same idea as the OPcache diagnosis: no gauges to interpret, only findings, each with the
 * setting that fixes it. A server that is fine produces no findings at all.
 *
 * The finders are pure (arrays in, findings out); the collectors only read: INFO from Redis,
 * SHOW GLOBAL VARIABLES / STATUS and the schema size from MySQL. Admin only.
 *
 * @package WPOptimizing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Findings from Redis INFO. Pure.
 *
 * @param array $info INFO as an associative array (all sections flattened).
 * @return array<int,array{code:string,severity:string,data:array}>
 */
function wpoptimizing_redis_findings( array $info ) {
	$out    = array();
	$used   = (float) ( $info['used_memory'] ?? 0 );
	$max    = (float) ( $info['maxmemory'] ?? 0 );
	$policy = strtolower( (string) ( $info['maxmemory_policy'] ?? '' ) );
	$uptime = (int) ( $info['uptime_in_seconds'] ?? 0 );
	$hits   = (float) ( $info['keyspace_hits'] ?? 0 );
	$misses = (float) ( $info['keyspace_misses'] ?? 0 );

	if ( $max > 0 && $used / $max >= 0.9 ) {
		$out[] = array(
			'code'     => 'redis_full',
			'severity' => 'high',
			'data'     => array(
				'used' => (int) $used,
				'max'  => (int) $max,
			),
		);
	}
	if ( 'noeviction' === $policy && $max > 0 ) {
		// Full + noeviction = every write fails: WordPress then works without its cache.
		$out[] = array(
			'code'     => 'redis_noeviction',
			'severity' => 'high',
			'data'     => array(),
		);
	}
	if ( (int) ( $info['evicted_keys'] ?? 0 ) > 0 && $uptime > 0 && ( (int) $info['evicted_keys'] / max( 1, $uptime / 3600 ) ) > 100 ) {
		$out[] = array(
			'code'     => 'redis_evicting',
			'severity' => 'medium',
			'data'     => array(
				'per_hour' => (int) round( (int) $info['evicted_keys'] / max( 1, $uptime / 3600 ) ),
				'max'      => (int) $max,
			),
		);
	}
	if ( $uptime >= 3600 && ( $hits + $misses ) >= 10000 && $hits / ( $hits + $misses ) < 0.8 ) {
		$out[] = array(
			'code'     => 'redis_low_hits',
			'severity' => 'medium',
			'data'     => array( 'ratio' => (int) round( 100 * $hits / ( $hits + $misses ) ) ),
		);
	}
	if ( (int) ( $info['rejected_connections'] ?? 0 ) > 0 ) {
		$out[] = array(
			'code'     => 'redis_rejected',
			'severity' => 'high',
			'data'     => array( 'count' => (int) $info['rejected_connections'] ),
		);
	}
	$frag = (float) ( $info['mem_fragmentation_ratio'] ?? 0 );
	if ( $frag >= 1.5 && $used >= 64 * 1048576 ) {
		$out[] = array(
			'code'     => 'redis_fragmented',
			'severity' => 'low',
			'data'     => array( 'ratio' => round( $frag, 1 ) ),
		);
	}
	return $out;
}

/**
 * The table cache worth having: twice the current one in whole thousands (at least 4000), but
 * never more than the server can fill (each connection holds its own handle of each table, plus
 * a margin) nor more than half the files MySQL may open.
 *
 * @param int $current     table_open_cache.
 * @param int $tables      Tables on the server (0 when unknown).
 * @param int $connections Most connections at once since it started (0 when unknown).
 * @param int $files       open_files_limit (0 when unknown).
 * @return int
 */
function wpoptimizing_mysql_table_cache_want( $current, $tables, $connections, $files ) {
	$want = (int) max( 4000, ceil( 2 * (int) $current / 1000 ) * 1000 );
	if ( $tables > 0 && $connections > 0 ) {
		$want = min( $want, (int) ( ceil( 1.1 * $tables * $connections / 1000 ) * 1000 ) );
	}
	if ( $files > 0 ) {
		$want = min( $want, (int) ( floor( $files / 2000 ) * 1000 ) );
	}
	return $want;
}

/**
 * Findings from MySQL/MariaDB global variables and status. Pure.
 *
 * @param array $vars       SHOW GLOBAL VARIABLES (name => value), names lower-cased, plus what
 *                          wpoptimizing_mysql_snapshot() adds: tables, log_tables, server_memory.
 * @param array $status     SHOW GLOBAL STATUS (name => value), names lower-cased.
 * @param int   $innodb_size Data + indexes of this database's InnoDB tables, in bytes.
 * @return array<int,array{code:string,severity:string,data:array}>
 */
function wpoptimizing_mysql_findings( array $vars, array $status, $innodb_size ) {
	$out    = array();
	$pool   = (float) ( $vars['innodb_buffer_pool_size'] ?? 0 );
	$uptime = (int) ( $status['uptime'] ?? 0 );

	// Data larger than the pool is no problem by itself: what matters is how often a read has to
	// go to the disk. Under 1 % the tables in use do fit. Without counters, or before an hour of
	// them, it is only worth a look (a very large site, 27/12/2026: 12 GB of data, 11.6 of them logs).
	$asked   = (float) ( $status['innodb_buffer_pool_read_requests'] ?? 0 );
	$from_hd = (float) ( $status['innodb_buffer_pool_reads'] ?? 0 );
	$known   = $uptime >= 3600 && $asked >= 100000;
	if ( $pool > 0 && (float) $innodb_size > $pool && ( ! $known || $from_hd / $asked > 0.01 ) ) {
		$out[] = array(
			'code'     => 'mysql_pool_small',
			'severity' => $known ? 'high' : 'low',
			'data'     => array(
				'pool'   => (int) $pool,
				'data'   => (int) $innodb_size,
				'logs'   => (array) ( $vars['log_tables'] ?? array() ),
				'memory' => (int) ( $vars['server_memory'] ?? 0 ),
			),
		);
	}
	$tmp      = (float) ( $status['created_tmp_tables'] ?? 0 );
	$tmp_disk = (float) ( $status['created_tmp_disk_tables'] ?? 0 );
	if ( $uptime >= 3600 && $tmp >= 1000 && $tmp_disk / $tmp > 0.25 ) {
		$out[] = array(
			'code'     => 'mysql_tmp_disk',
			'severity' => 'medium',
			'data'     => array(
				'ratio' => (int) round( 100 * $tmp_disk / $tmp ),
				'tmp'   => (int) ( $vars['tmp_table_size'] ?? 0 ),
				'heap'  => (int) ( $vars['max_heap_table_size'] ?? 0 ),
			),
		);
	}
	$max_conn  = (float) ( $vars['max_connections'] ?? 0 );
	$used_conn = (float) ( $status['max_used_connections'] ?? 0 );
	if ( $max_conn > 0 && $used_conn / $max_conn >= 0.85 ) {
		$out[] = array(
			'code'     => 'mysql_connections',
			'severity' => 'high',
			'data'     => array(
				'used' => (int) $used_conn,
				'max'  => (int) $max_conn,
			),
		);
	}
	$opened = (float) ( $status['opened_tables'] ?? 0 );
	$cache  = (float) ( $vars['table_open_cache'] ?? 0 );
	// Too small only while it is full: tables are reopened because there is no room. Once raised,
	// Open_tables stays below it and the finding goes, whatever the average says (it kept asking
	// for twice as much after every raise, artprojectgroup.es 01/12/2026). Without the figure
	// (an older snapshot), the rate alone decides, as before.
	$full = ! isset( $status['open_tables'] ) || $cache <= 0 || (float) $status['open_tables'] >= 0.95 * $cache;
	// And only while it misses. A full cache is normal: every connection holds its own handle of
	// each table, so 442 tables and 31 connections fill 8000 slots and still hit 98.8 % of the
	// time (artprojectgroup.es, 01/12/2026). Opened tables per hour grow with traffic, not with a
	// problem. MySQL 5.6+ and MariaDB count the hits; without them, the rate alone decides.
	$hits = (float) ( $status['table_open_cache_hits'] ?? 0 );
	$miss = (float) ( $status['table_open_cache_misses'] ?? 0 );
	$fine = isset( $status['table_open_cache_hits'], $status['table_open_cache_misses'] ) && $hits + $miss >= 1000 && $miss / ( $hits + $miss ) < 0.05;
	$want = wpoptimizing_mysql_table_cache_want( (int) $cache, (int) ( $vars['tables'] ?? 0 ), (int) $used_conn, (int) ( $vars['open_files_limit'] ?? 0 ) );
	if ( $full && ! $fine && $want > $cache && $uptime >= 3600 && $opened / ( $uptime / 3600 ) > 500 ) {
		$out[] = array(
			'code'     => 'mysql_table_cache',
			'severity' => 'low',
			'data'     => array(
				'per_hour' => (int) round( $opened / ( $uptime / 3600 ) ),
				'current'  => (int) ( $vars['table_open_cache'] ?? 0 ),
				'want'     => $want,
				'tables'   => (int) ( $vars['tables'] ?? 0 ),
				'def'      => (int) ( $vars['table_definition_cache'] ?? 0 ),
			),
		);
	}
	$version = (string) ( $vars['version'] ?? '' );
	if ( '' !== $version && wpoptimizing_mysql_version_is_old( $version ) ) {
		$out[] = array(
			'code'     => 'mysql_old',
			'severity' => 'medium',
			'data'     => array( 'version' => $version ),
		);
	}
	return $out;
}

/**
 * Is this server version out of support? MySQL before 8.0, MariaDB before 10.6. Pure.
 *
 * @param string $version e.g. "8.0.36", "10.5.23-MariaDB".
 * @return bool
 */
function wpoptimizing_mysql_version_is_old( $version ) {
	if ( ! preg_match( '/^(\d+)\.(\d+)/', (string) $version, $m ) ) {
		return false;
	}
	$num = (int) $m[1] * 100 + (int) $m[2];
	return false !== stripos( (string) $version, 'mariadb' ) ? $num < 1006 : $num < 800;
}

/**
 * Redis INFO for the active object cache: ours, or the connection of Redis Object Cache.
 * Empty when Redis is not the backend or the server refuses INFO.
 *
 * @return array
 */
function wpoptimizing_redis_info() {
	global $wp_object_cache;
	if ( ! is_object( $wp_object_cache ) ) {
		return array();
	}
	$info = array();
	try {
		if ( method_exists( $wp_object_cache, 'backend_info' ) ) {
			$info = (array) $wp_object_cache->backend_info();
		} elseif ( method_exists( $wp_object_cache, 'redis_instance' ) ) {
			$redis = $wp_object_cache->redis_instance();
			$info  = is_object( $redis ) && method_exists( $redis, 'info' ) ? (array) $redis->info() : array();
		}
	} catch ( \Throwable $e ) {
		return array();
	}
	// phpredis returns sections flattened; Predis nests them by section.
	$flat = array();
	foreach ( $info as $k => $v ) {
		if ( is_array( $v ) ) {
			foreach ( $v as $k2 => $v2 ) {
				$flat[ strtolower( (string) $k2 ) ] = $v2;
			}
		} else {
			$flat[ strtolower( (string) $k ) ] = $v;
		}
	}
	return isset( $flat['redis_version'] ) ? $flat : array();
}

/**
 * The tables that only keep a record of what happened, when they are more than half of the data:
 * then the answer is to keep fewer months of them, not more memory. Pure.
 *
 * @since 0.3.2
 * @param array $rows  Largest tables: name, bytes.
 * @param int   $total Bytes of all the tables.
 * @return array<string,int> Name => bytes, largest first, at most five. Empty when they are not.
 */
function wpoptimizing_mysql_log_tables( array $rows, $total ) {
	$logs = array();
	foreach ( $rows as $row ) {
		$row  = array_change_key_case( (array) $row );
		$name = (string) ( $row['name'] ?? '' );
		if ( 1 === preg_match( '/(^|_)(logs?|logmeta|activity|history|heartbeat)(_|$)/i', $name ) ) {
			$logs[ $name ] = (int) ( $row['bytes'] ?? 0 );
		}
	}
	arsort( $logs );
	return $total > 0 && array_sum( $logs ) > $total / 2 ? array_slice( $logs, 0, 5, true ) : array();
}

/**
 * The server's memory, when PHP can read it and the database runs on the same machine.
 *
 * @since 0.3.2
 * @param string $db_host DB_HOST.
 * @return int Bytes, 0 when it cannot be known.
 */
function wpoptimizing_server_memory( $db_host ) {
	if ( 1 !== preg_match( '#^(localhost|127\.0\.0\.1|\[?::1\]?)?(:|$)#i', (string) $db_host ) ) {
		return 0;
	}
	// open_basedir often closes /proc: then there is no answer, and no warning either.
	$info = @is_readable( '/proc/meminfo' ) ? (string) @file_get_contents( '/proc/meminfo' ) : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local kernel file; its absence is an answer.
	return wpoptimizing_server_memory_parse( $info );
}

/**
 * MemTotal of /proc/meminfo, in bytes. Pure.
 *
 * @since 0.3.2
 * @param string $info Contents.
 * @return int
 */
function wpoptimizing_server_memory_parse( $info ) {
	return preg_match( '/^MemTotal:\s+(\d+)\s*kB/mi', (string) $info, $m ) ? (int) $m[1] * 1024 : 0;
}

/**
 * The buffer pool to ask for, in whole 128 MB steps. Pure.
 *
 * Never the size of the data without looking at the machine: it asked for 16 GB on a server with
 * 3.8 (a very large site, 27/12/2026). At most a quarter of its memory, because PHP and the web
 * server live there too; when the memory cannot be known, twice the current pool, one step at a
 * time. Log tables do not count: nobody reads them on a visit.
 *
 * @since 0.3.2
 * @param array $d Finding data: pool, data, logs, memory.
 * @return int Bytes, 0 when there is no room to raise it.
 */
function wpoptimizing_mysql_pool_want( array $d ) {
	$chunk  = 134217728;
	$pool   = (float) ( $d['pool'] ?? 0 );
	$memory = (float) ( $d['memory'] ?? 0 );
	$data   = max( 0, (float) ( $d['data'] ?? 0 ) - array_sum( (array) ( $d['logs'] ?? array() ) ) );
	$cap    = $memory > 0 ? floor( $memory / 4 / $chunk ) * $chunk : ceil( 2 * $pool / $chunk ) * $chunk;
	$want   = (int) min( ceil( $data * 1.25 / $chunk ) * $chunk, $cap );
	return $want > $pool ? $want : 0;
}

/**
 * MySQL figures: the variables and status counters the finder reads, plus this database's
 * InnoDB size. Admin only; read-only queries.
 *
 * @return array{vars:array,status:array,innodb:int}
 */
function wpoptimizing_mysql_snapshot() {
	global $wpdb;
	$want_vars   = array( 'version', 'innodb_buffer_pool_size', 'max_connections', 'tmp_table_size', 'max_heap_table_size', 'table_open_cache', 'table_definition_cache', 'open_files_limit', 'slow_query_log' );
	$want_status = array( 'uptime', 'created_tmp_tables', 'created_tmp_disk_tables', 'max_used_connections', 'opened_tables', 'open_tables', 'threads_connected', 'table_open_cache_hits', 'table_open_cache_misses', 'innodb_buffer_pool_read_requests', 'innodb_buffer_pool_reads' );
	$vars        = array();
	$status      = array();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live server counters, read once on an admin screen.
	foreach ( (array) $wpdb->get_results( 'SHOW GLOBAL VARIABLES', ARRAY_N ) as $row ) {
		$name = strtolower( (string) $row[0] );
		if ( in_array( $name, $want_vars, true ) ) {
			$vars[ $name ] = $row[1];
		}
	}
	foreach ( (array) $wpdb->get_results( 'SHOW GLOBAL STATUS', ARRAY_N ) as $row ) {
		$name = strtolower( (string) $row[0] );
		if ( in_array( $name, $want_status, true ) ) {
			$status[ $name ] = $row[1];
		}
	}
	$innodb = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s AND engine = %s', DB_NAME, 'InnoDB' ) );
	// Every table this user can see: what the table cache has to hold, once per connection.
	$vars['tables']     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM information_schema.TABLES WHERE table_schema NOT IN ('mysql','sys','performance_schema','information_schema')" );
	$vars['log_tables'] = wpoptimizing_mysql_log_tables( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT table_name AS name, data_length + index_length AS bytes FROM information_schema.TABLES WHERE table_schema = %s AND engine = %s ORDER BY bytes DESC LIMIT 20', DB_NAME, 'InnoDB' ), ARRAY_A ), $innodb );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$vars['server_memory'] = wpoptimizing_server_memory( defined( 'DB_HOST' ) ? (string) DB_HOST : '' );
	$window                = wpoptimizing_mysql_window( $vars, $status, get_option( 'wpoptimizing_mysql_window', array() ), time() );
	update_option( 'wpoptimizing_mysql_window', $window['store'], false );
	return array(
		'vars'     => $vars,
		'status'   => $window['status'],
		'innodb'   => $innodb,
		'measured' => $window['measured'],
	);
}

/**
 * What to do about a small buffer pool: keep fewer logs, raise it, or neither.
 *
 * @since 0.3.2
 * @param array $d Finding data: pool, data, logs, memory.
 * @return string
 */
function wpoptimizing_mysql_pool_tip( array $d ) {
	$tip = array();
	if ( ! empty( $d['logs'] ) ) {
		$list = array();
		foreach ( (array) $d['logs'] as $name => $bytes ) {
			$list[] = $name . ' (' . size_format( $bytes, 1 ) . ')';
		}
		/* translators: %s: list of tables with their sizes. */
		$tip[] = sprintf( __( 'Most of it is logs: %s. Keep them for less time in the plugin that writes them, instead of giving them memory.', 'wpoptimizing' ), implode( ', ', $list ) );
	} else {
		$tip[] = __( 'What does not fit in memory is read from the disk.', 'wpoptimizing' );
	}
	if ( wpoptimizing_mysql_pool_want( $d ) > 0 ) {
		$tip[] = empty( $d['memory'] )
			? __( 'The memory of the server cannot be seen from here: raise it in steps, checking that there is free memory after each one.', 'wpoptimizing' )
			: __( 'The value below leaves room for PHP and the web server.', 'wpoptimizing' );
	} elseif ( ! empty( $d['memory'] ) ) {
		/* translators: %s: memory of the server. */
		$tip[] = sprintf( __( 'Do not raise it: the server has %s of memory, and PHP and the web server need the rest.', 'wpoptimizing' ), size_format( $d['memory'], 1 ) );
	}
	return implode( ' ', $tip );
}

/**
 * The sentence for a finding.
 *
 * @param array $f Finding.
 * @return array{title:string,tip:string}
 */
function wpoptimizing_server_finding_text( array $f ) {
	$d = (array) $f['data'];
	switch ( $f['code'] ) {
		case 'redis_full':
			return array(
				/* translators: 1: used memory, 2: memory limit. */
				'title' => sprintf( __( 'Redis is almost full (%1$s of %2$s)', 'wpoptimizing' ), size_format( $d['used'] ), size_format( $d['max'] ) ),
				'tip'   => __( 'When it fills up it starts throwing away keys or refusing writes. Raise maxmemory, or ask your host for a bigger Redis.', 'wpoptimizing' ),
			);
		case 'redis_noeviction':
			return array(
				'title' => __( 'Redis is set to refuse writes when it fills up', 'wpoptimizing' ),
				'tip'   => __( 'With maxmemory-policy noeviction, a full Redis rejects every write and WordPress quietly works without its cache. For a cache, allkeys-lru is the right policy.', 'wpoptimizing' ),
			);
		case 'redis_evicting':
			return array(
				/* translators: %d: keys per hour. */
				'title' => sprintf( __( 'Redis throws away about %d keys an hour to make room', 'wpoptimizing' ), $d['per_hour'] ),
				'tip'   => __( 'Every evicted key is a query that runs again. More memory for Redis makes the cache keep what it already computed.', 'wpoptimizing' ),
			);
		case 'redis_low_hits':
			return array(
				/* translators: %d: hit percentage. */
				'title' => sprintf( __( 'Only %d%% of Redis lookups are hits', 'wpoptimizing' ), $d['ratio'] ),
				'tip'   => __( 'Something is flushing the cache often or keys expire too soon. Check for plugins that flush the whole cache on every save, and that Redis has enough memory.', 'wpoptimizing' ),
			);
		case 'redis_rejected':
			return array(
				/* translators: %d: number of connections. */
				'title' => sprintf( __( 'Redis has refused %d connections', 'wpoptimizing' ), $d['count'] ),
				'tip'   => __( 'It hit maxclients: on those requests the site ran without a cache. Raise maxclients or ask your host.', 'wpoptimizing' ),
			);
		case 'redis_fragmented':
			return array(
				/* translators: %s: fragmentation ratio. */
				'title' => sprintf( __( 'Redis memory is fragmented (%s×)', 'wpoptimizing' ), number_format_i18n( $d['ratio'], 1 ) ),
				'tip'   => __( 'It holds more memory than its data needs. activedefrag yes, or a restart in a quiet hour, gives it back.', 'wpoptimizing' ),
			);
		case 'mysql_pool_small':
			return array(
				/* translators: 1: buffer pool size, 2: data size. */
				'title' => sprintf( __( 'The InnoDB buffer pool (%1$s) is smaller than your data (%2$s)', 'wpoptimizing' ), size_format( $d['pool'], 1 ), size_format( $d['data'], 1 ) ),
				'tip'   => wpoptimizing_mysql_pool_tip( $d ),
			);
		case 'mysql_tmp_disk':
			return array(
				/* translators: %d: percentage. */
				'title' => sprintf( __( '%d%% of MySQL temporary tables go to disk', 'wpoptimizing' ), $d['ratio'] ),
				'tip'   => __( 'Sorting and grouping that does not fit in memory is written to disk. Raise tmp_table_size and max_heap_table_size together.', 'wpoptimizing' ),
			);
		case 'mysql_connections':
			return array(
				/* translators: 1: connections used, 2: maximum. */
				'title' => sprintf( __( 'MySQL has used %1$d of its %2$d connections', 'wpoptimizing' ), $d['used'], $d['max'] ),
				'tip'   => __( 'At the limit, new visits get "Error establishing a database connection". Raise max_connections or find what holds connections open.', 'wpoptimizing' ),
			);
		case 'mysql_table_cache':
			return array(
				/* translators: %d: tables per hour. */
				'title' => sprintf( __( 'MySQL opens about %d tables an hour', 'wpoptimizing' ), $d['per_hour'] ),
				'tip'   => __( 'Its table cache is too small for the number of tables, so it keeps closing and reopening them. Raise table_open_cache.', 'wpoptimizing' ),
			);
		case 'mysql_old':
			return array(
				/* translators: %s: server version. */
				'title' => sprintf( __( 'Your database server (%s) is out of support', 'wpoptimizing' ), $d['version'] ),
				'tip'   => __( 'It no longer receives security fixes and is slower than current versions. Ask your host to move you to MySQL 8 or MariaDB 10.6 or later.', 'wpoptimizing' ),
			);
	}
	return array(
		'title' => (string) $f['code'],
		'tip'   => '',
	);
}

/**
 * A size as MySQL and Redis write it in their configuration: whole gigabytes as «2G», anything
 * else rounded up to whole megabytes, «1536M». Pure.
 *
 * @param float $bytes Bytes.
 * @return string
 */
function wpoptimizing_server_conf_size( $bytes ) {
	$mb = (int) ceil( max( 1, (float) $bytes ) / 1048576 );
	return 0 === $mb % 1024 ? ( $mb / 1024 ) . 'G' : $mb . 'M';
}

/**
 * How to apply a finding, for whoever has to do it (support, the host, the owner): the value to
 * set, worked out from the server's own figures, the line for the configuration file and the
 * command that applies it without a restart. A sentence that only said «raise table_open_cache»
 * left them to find the current value, choose a new one and look up where it goes (Emilio,
 * 01/12/2026). Empty when there is nothing to type. Pure.
 *
 * MySQL 8 keeps a SET PERSIST across restarts by itself; MariaDB and older MySQL only have SET
 * GLOBAL, which is lost on restart unless the same line goes into the configuration file too.
 *
 * @param array  $f       Finding.
 * @param string $version Database server version (SHOW VARIABLES «version»).
 * @return array{file:string,conf:string[],live:string[]}
 */
function wpoptimizing_server_finding_fix( array $f, $version = '' ) {
	$d       = (array) $f['data'];
	$mariadb = false !== stripos( (string) $version, 'mariadb' );
	$persist = ! $mariadb && preg_match( '/^(\d+)\./', (string) $version, $m ) && (int) $m[1] >= 8;
	$set     = $persist ? 'SET PERSIST' : 'SET GLOBAL';
	$mysql   = static function ( array $pairs ) use ( $set ) {
		$conf = array( '[mysqld]' );
		$live = array();
		foreach ( $pairs as $name => $value ) {
			$conf[] = $name . ' = ' . $value;
			$live[] = $set . ' ' . $name . ' = ' . ( is_int( $value ) ? $value : wpoptimizing_server_conf_bytes( $value ) ) . ';';
		}
		return array(
			'file' => 'my.cnf',
			'conf' => $conf,
			'live' => $live,
		);
	};
	$redis   = static function ( $name, $value ) {
		return array(
			'file' => 'redis.conf',
			'conf' => array( $name . ' ' . $value ),
			'live' => array( 'redis-cli CONFIG SET ' . $name . ' ' . $value, 'redis-cli CONFIG REWRITE' ),
		);
	};
	switch ( $f['code'] ) {
		case 'redis_full':
		case 'redis_evicting':
			// Half as much again as it holds now, or as its limit when that is all we know.
			$base = max( (float) ( $d['used'] ?? 0 ), (float) ( $d['max'] ?? 0 ) );
			return $base > 0 ? $redis( 'maxmemory', strtolower( wpoptimizing_server_conf_size( $base * 1.5 ) ) . 'b' ) : array(
				'file' => '',
				'conf' => array(),
				'live' => array(),
			);
		case 'redis_noeviction':
			return $redis( 'maxmemory-policy', 'allkeys-lru' );
		case 'redis_rejected':
			return array(
				'file' => 'redis.conf',
				'conf' => array( 'maxclients 10000' ),
				'live' => array( 'redis-cli CONFIG GET maxclients', 'redis-cli CONFIG SET maxclients 10000', 'redis-cli CONFIG REWRITE' ),
			);
		case 'redis_fragmented':
			return $redis( 'activedefrag', 'yes' );
		case 'redis_low_hits':
			// Nothing to set: what to look at.
			return array(
				'file' => '',
				'conf' => array(),
				'live' => array( 'redis-cli INFO stats | grep -E "keyspace_(hits|misses)|expired_keys|evicted_keys"', 'redis-cli INFO commandstats | grep -i flush' ),
			);
		case 'mysql_pool_small':
			$want = wpoptimizing_mysql_pool_want( $d );
			return $want > 0 ? $mysql( array( 'innodb_buffer_pool_size' => wpoptimizing_server_conf_size( $want ) ) ) : array(
				'file' => '',
				'conf' => array(),
				'live' => array(),
			);
		case 'mysql_tmp_disk':
			// The smaller of the two is the real limit: both to twice that, at least 64 MB and at
			// most 256 MB (memory per temporary table and per connection). At 256 MB or more, more
			// does not help: what still goes to disk are queries with TEXT/BLOB columns, which go
			// there at any size, so it would ask for twice as much after every raise.
			$cur = min( array_filter( array( (int) ( $d['tmp'] ?? 0 ), (int) ( $d['heap'] ?? 0 ) ) ) ?: array( 16777216 ) );
			if ( $cur >= 268435456 ) {
				return array(
					'file' => '',
					'conf' => array(),
					'live' => array( "SHOW GLOBAL STATUS LIKE 'Created_tmp%';", 'SET GLOBAL slow_query_log = ON;   # then look for GROUP BY / ORDER BY on TEXT columns' ),
				);
			}
			$size = wpoptimizing_server_conf_size( min( 268435456, max( 67108864, 2 * $cur ) ) );
			return $mysql(
				array(
					'tmp_table_size'      => $size,
					'max_heap_table_size' => $size,
				)
			);
		case 'mysql_connections':
			return $mysql( array( 'max_connections' => (int) ( ceil( (int) $d['max'] * 1.5 / 10 ) * 10 ) ) );
		case 'mysql_table_cache':
			$want = (int) ( $d['want'] ?? wpoptimizing_mysql_table_cache_want( (int) ( $d['current'] ?? 0 ), 0, 0, 0 ) );
			$set  = array( 'table_open_cache' => $want );
			// Definitions are one per table, not one per connection: enough for every table.
			$def = ! empty( $d['tables'] ) ? (int) max( 400, ceil( 1.2 * (int) $d['tables'] / 100 ) * 100 ) : $want;
			if ( empty( $d['tables'] ) || (int) ( $d['def'] ?? 0 ) < $def ) {
				$set['table_definition_cache'] = $def;
			}
			return $mysql( $set );
	}
	return array(
		'file' => '',
		'conf' => array(),
		'live' => array(),
	);
}

/**
 * «1536M» as bytes, for SET GLOBAL (which does not take the suffixes in every version). Pure.
 *
 * @param string $size «2G», «1536M».
 * @return int
 */
function wpoptimizing_server_conf_bytes( $size ) {
	$n = (int) $size;
	switch ( strtoupper( substr( (string) $size, -1 ) ) ) {
		case 'G':
			return $n * 1073741824;
		case 'M':
			return $n * 1048576;
	}
	return $n;
}

/**
 * The counters MySQL keeps since it started (opened tables, temporary tables) averaged over the
 * right period. Since the server started, a setting raised an hour ago still showed the old
 * average for days; so the counters are measured from a mark, moved when a setting they depend
 * on changes. Pure.
 *
 * - No mark yet: the averages since the server started, and the mark is set.
 * - A setting changed or the server restarted since the mark: a new mark, and nothing is judged
 *   until an hour has passed (uptime 0 below the 3600 every finder asks for).
 * - A mark at least an hour old: what happened since it.
 * - Younger and nothing changed: since the server started.
 * - A mark older than a week moves to now, so the figures follow the site.
 *
 * @param array $vars   Variables (names lower-cased).
 * @param array $status Status counters (names lower-cased).
 * @param mixed $mark   The stored mark.
 * @param int   $now    Now.
 * @return array{status:array,store:array,measured:string} measured: start|change|mark.
 */
function wpoptimizing_mysql_window( array $vars, array $status, $mark, $now ) {
	$keys = array( 'table_open_cache', 'table_definition_cache', 'tmp_table_size', 'max_heap_table_size', 'innodb_buffer_pool_size' );
	$sig  = array();
	foreach ( $keys as $k ) {
		$sig[ $k ] = (string) ( $vars[ $k ] ?? '' );
	}
	$counters = array( 'opened_tables', 'created_tmp_tables', 'created_tmp_disk_tables', 'table_open_cache_hits', 'table_open_cache_misses', 'innodb_buffer_pool_read_requests', 'innodb_buffer_pool_reads' );
	$here     = array(
		'time'   => (int) $now,
		'uptime' => (int) ( $status['uptime'] ?? 0 ),
		'sig'    => $sig,
	);
	foreach ( $counters as $c ) {
		$here[ $c ] = (float) ( $status[ $c ] ?? 0 );
	}
	if ( ! is_array( $mark ) || ! isset( $mark['time'], $mark['uptime'], $mark['sig'] ) ) {
		return array(
			'status'   => $status,
			'store'    => $here,
			'measured' => 'start',
		);
	}
	$restarted = $here['uptime'] < (int) $mark['uptime'];
	if ( $restarted || $mark['sig'] !== $sig ) {
		$here['changed'] = true;
		$out             = $status;
		$out['uptime']   = 0;
		return array(
			'status'   => $out,
			'store'    => $here,
			'measured' => 'change',
		);
	}
	$age = $here['uptime'] - (int) $mark['uptime'];
	if ( $age < 3600 ) {
		// Too young to judge on its own: after a change, wait; otherwise, since the server started.
		$out = $status;
		if ( ! empty( $mark['changed'] ) ) {
			$out['uptime'] = 0;
		}
		return array(
			'status'   => $out,
			'store'    => $mark,
			'measured' => ! empty( $mark['changed'] ) ? 'change' : 'start',
		);
	}
	$out           = $status;
	$out['uptime'] = $age;
	foreach ( $counters as $c ) {
		$out[ $c ] = max( 0, $here[ $c ] - (float) ( $mark[ $c ] ?? 0 ) );
	}
	return array(
		'status'   => $out,
		'store'    => $age > 7 * DAY_IN_SECONDS ? $here : $mark,
		'measured' => 'mark',
	);
}
