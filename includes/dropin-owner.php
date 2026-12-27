<?php
/**
 * Whose drop-in is this, and may WPOptimizing take its place?
 *
 * WordPress loads one object-cache.php, one db.php and one advanced-cache.php. When another plugin
 * already put one there, WPOptimizing used to say "another plugin" and stop: no name, and no way
 * forward even when the file was a leftover of a plugin uninstalled long ago (a real site,
 * 14/10/2026). This names the owner, says whether it is still active, and lets WPOptimizing take
 * the slot when that is safe — keeping a copy of the original and putting it back when ours is
 * switched off.
 *
 * One function for the three files, so the three sections never disagree about who owns what.
 *
 * @package WPOptimizing
 */

defined( 'ABSPATH' ) || exit;

/** Where the originals wait while ours occupies their slot. */
const WPOPTIMIZING_DROPIN_BACKUPS_OPTION = 'wpoptimizing_dropin_backups';

/**
 * The drop-in kinds WPOptimizing can manage, and their path.
 *
 * @param string $kind 'object' | 'db' | 'page'.
 * @return string Absolute path, or '' for an unknown kind.
 */
function wpoptimizing_dropin_path( $kind ) {
	switch ( $kind ) {
		case 'object':
			return defined( 'WPOPT_DROPIN_DEST' ) ? WPOPT_DROPIN_DEST : WP_CONTENT_DIR . '/object-cache.php';
		case 'db':
			return defined( 'WPOPT_DB_DROPIN_DEST' ) ? WPOPT_DB_DROPIN_DEST : WP_CONTENT_DIR . '/db.php';
		case 'page':
			return defined( 'WPOPT_ADVCACHE_DEST' ) ? WPOPT_ADVCACHE_DEST : WP_CONTENT_DIR . '/advanced-cache.php';
	}
	return '';
}

/**
 * The start of a drop-in, line endings normalised the way get_file_data() does: a file saved with
 * a bare \r otherwise hides its whole header.
 *
 * @param string $path File.
 * @return string Up to 8 KB, or ''.
 */
function wpoptimizing_dropin_head( $path ) {
	if ( '' === (string) $path || ! is_readable( $path ) ) {
		return '';
	}
	$head = (string) file_get_contents( $path, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- A small local drop-in header.
	return str_replace( array( "\r\n", "\r" ), "\n", $head );
}

/**
 * The name a drop-in gives itself in its header, without the "(Drop-in)" suffix.
 *
 * @param string $head Normalised head of the file.
 * @return string
 */
function wpoptimizing_dropin_header_name( $head ) {
	if ( 1 !== preg_match( '/^[ \t\/*#@]*Plugin Name:[ \t]*([^\n]+)/mi', (string) $head, $m ) ) {
		return '';
	}
	$name = trim( preg_replace( '/\s*\(?\s*Drop-?in\s*\)?\s*$/i', '', trim( $m[1] ) ) );
	return trim( $name, " \t*/" );
}

/**
 * Plugin slugs a drop-in points at (`…/plugins/<slug>/…`), in order of appearance.
 *
 * @param string $head Normalised head of the file.
 * @return string[]
 */
function wpoptimizing_dropin_slugs( $head ) {
	preg_match_all( '#plugins/([a-z0-9][a-z0-9_.-]*)/#i', (string) $head, $m );
	return array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
}

/**
 * Drop-ins that carry neither a «Plugin Name:» header nor a path into their plugin's folder, only a
 * signature token on a line of their opening comment. Each was read in the plugin's own copy.
 *
 * - xSpeed 1.4.10: «XSPEED_DROPIN» heads its advanced-cache.php (the token its own
 *   xspeed_has_canonical_dropin_signature() checks) and «XSPEED_OBJECT_CACHE_DROPIN» its
 *   object-cache.php. Both files are copies baked at install time, so nothing else in them names it.
 * - LiteSpeed Cache up to 2.x: an empty advanced-cache.php headed «LiteSpeed Cache Plugin». It
 *   outlives the plugin (a shop had one of 2019, 27/12/2026).
 *
 * @return array<string,array{name:string,slug:string}> Token => the plugin's name and folder.
 */
function wpoptimizing_dropin_signatures() {
	return array(
		'XSPEED_DROPIN'              => array(
			'name' => 'xSpeed',
			'slug' => 'xspeed',
		),
		'XSPEED_OBJECT_CACHE_DROPIN' => array(
			'name' => 'xSpeed',
			'slug' => 'xspeed',
		),
		'LiteSpeed Cache Plugin'     => array(
			'name' => 'LiteSpeed Cache',
			'slug' => 'litespeed-cache',
		),
	);
}

/**
 * Who owns a drop-in.
 *
 * @param string $path File.
 * @return array{name:string,plugin:string,active:?bool,routes_db:bool}
 *         `plugin` is the owner's plugin file when it is installed here; `active` is null when the
 *         owner could not be matched to an installed plugin (a mu-plugin, a host, a leftover).
 *         `routes_db` marks HyperDB, LudicrousDB and SQLite drop-ins, which hold the database connection
 *         itself and must never be replaced.
 */
function wpoptimizing_dropin_owner( $path ) {
	$head  = wpoptimizing_dropin_head( $path );
	$name  = wpoptimizing_dropin_header_name( $head );
	$slugs = wpoptimizing_dropin_slugs( $head );
	$known = false;
	if ( '' === $name && empty( $slugs ) ) {
		// Only a line of the comment that is the token alone (« * XSPEED_DROPIN»): a file that merely
		// mentions it in passing is not that plugin's.
		foreach ( wpoptimizing_dropin_signatures() as $token => $sig ) {
			if ( 1 === preg_match( '/^[ \t\/*#]*' . preg_quote( $token, '/' ) . '[ \t]*$/m', $head ) ) {
				$name  = $sig['name'];
				$slugs = array( $sig['slug'] );
				$known = true;
				break;
			}
		}
	}
	$owner = array(
		'name'      => $name,
		'plugin'    => '',
		'active'    => null,
		'routes_db' => 1 === preg_match( '/hyperdb|ludicrousdb|db-config\.php|sqlite-database-integration|SQLITE_DB_DROPIN/i', $head ),
	);
	if ( '' === $head ) {
		return $owner;
	}
	if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$installed = function_exists( 'get_plugins' ) ? (array) get_plugins() : array();
	$needle    = strtolower( $name );
	foreach ( $installed as $file => $data ) {
		$dir     = strtolower( (string) dirname( (string) $file ) );
		$pname   = strtolower( (string) ( $data['Name'] ?? '' ) );
		$by_slug = '.' !== $dir && in_array( $dir, $slugs, true );
		$by_name = '' !== $needle && '' !== $pname && strlen( $pname ) >= 4
			&& ( false !== strpos( $needle, $pname ) || false !== strpos( $pname, $needle ) );
		if ( $by_slug || $by_name ) {
			$owner['plugin'] = (string) $file;
			$owner['name']   = '' !== $name ? $name : (string) ( $data['Name'] ?? '' );
			$owner['active'] = function_exists( 'is_plugin_active' ) ? is_plugin_active( (string) $file ) : null;
			break;
		}
	}
	if ( '' === $owner['name'] && ! empty( $slugs ) ) {
		$owner['name'] = $slugs[0];
	}
	// One of the plugins listed above, and not installed any more: what is left of it.
	if ( $known && '' === $owner['plugin'] ) {
		$owner['active'] = false;
	}
	return $owner;
}

/**
 * Whether WPOptimizing may take a foreign drop-in's slot, and if not, why.
 *
 * - advanced-cache.php: never while another page cache is active — two page caches fighting
 *   over the same page is worse than either alone.
 * - object-cache.php: only when its owner is no longer active (a leftover), or when the person
 *   chose ours for the object cache in Settings > Compatibility.
 * - db.php: yes, except a drop-in that routes the database connection (HyperDB, LudicrousDB, SQLite):
 *   without it the site may not reach its database at all. A profiler or Query Monitor only
 *   loses its query log while ours is in place.
 *
 * @param string $kind          'object' | 'db' | 'page'.
 * @param array  $owner         wpoptimizing_dropin_owner().
 * @param array  $active_caches Labels of the third-party page caches detected as active.
 * @return array{ok:bool,reason:string} reason: '' | active_cache | owner_active | routes_db.
 */
function wpoptimizing_dropin_can_replace( $kind, array $owner, array $active_caches = array() ) {
	// Ni tampoco cuando el plugin que firma el drop-in sigue activo, aunque no lo reconozca
	// ningún catálogo: su caché sigue viva y la nuestra le quitaría el sitio.
	if ( 'page' === $kind && ( ! empty( $active_caches ) || true === $owner['active'] ) ) {
		return array(
			'ok'     => false,
			'reason' => 'active_cache',
		);
	}
	// Unless the person chose ours over it in Settings > Compatibility: then «Enable now» kept
	// answering that the file belonged to Redis Object Cache, and nothing else happened
	// (a very large site, 27/10/2026). The original is still kept and put back.
	$elegido = function_exists( 'wpoptimizing_compat_overrides' ) && isset( wpoptimizing_compat_overrides()['object_cache'] );
	if ( 'object' === $kind && true === $owner['active'] && ! $elegido ) {
		return array(
			'ok'     => false,
			'reason' => 'owner_active',
		);
	}
	if ( 'db' === $kind && ! empty( $owner['routes_db'] ) ) {
		return array(
			'ok'     => false,
			'reason' => 'routes_db',
		);
	}
	return array(
		'ok'     => true,
		'reason' => '',
	);
}

/**
 * Where a kind's original is kept.
 *
 * @param string $kind Kind.
 * @return string
 */
function wpoptimizing_dropin_backup_file( $kind ) {
	$base = defined( 'WPOPT_PROTECTED_DIR' ) ? WPOPT_PROTECTED_DIR : WP_CONTENT_DIR . '/wpoptimizing/protected';
	return $base . '/dropin-backups/' . sanitize_key( $kind ) . '.php.bak';
}

/**
 * Keep the foreign drop-in before ours takes its slot. Verified by hash: a copy that cannot be
 * proven identical is not a backup, and then nothing is replaced.
 *
 * @param string $kind Kind.
 * @return bool
 */
function wpoptimizing_dropin_backup( $kind ) {
	$src = wpoptimizing_dropin_path( $kind );
	if ( '' === $src || ! is_readable( $src ) ) {
		return false;
	}
	if ( function_exists( 'wpoptimizing_ensure_protected_dir' ) ) {
		wpoptimizing_ensure_protected_dir();
	}
	$dest = wpoptimizing_dropin_backup_file( $kind );
	if ( ! wp_mkdir_p( dirname( $dest ) ) || ! @copy( $src, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return false;
	}
	if ( md5_file( $src ) !== md5_file( $dest ) ) {
		wp_delete_file( $dest );
		return false;
	}
	$all          = (array) get_option( WPOPTIMIZING_DROPIN_BACKUPS_OPTION, array() );
	$owner        = wpoptimizing_dropin_owner( $src );
	$all[ $kind ] = array(
		'name' => (string) $owner['name'],
		'time' => time(),
		// Query Monitor's db.php is a link into its folder and loads files next to the real one.
		'link' => is_link( $src ) ? (string) realpath( $src ) : '',
	);
	update_option( WPOPTIMIZING_DROPIN_BACKUPS_OPTION, $all, false );
	return true;
}

/**
 * The file a kept drop-in was a link to, '' when it was a file of its own.
 *
 * Copies kept before 0.2.0 did not say so: Query Monitor's is recognised by its header.
 *
 * @since 0.2.0
 * @param string $kind   Kind.
 * @param array  $kept   Its entry in the option.
 * @param string $backup The copy.
 * @return string
 */
function wpoptimizing_dropin_link_target( $kind, array $kept, $backup ) {
	if ( '' !== (string) ( $kept['link'] ?? '' ) ) {
		return (string) $kept['link'];
	}
	return 'db' === $kind && false !== strpos( wpoptimizing_dropin_head( $backup ), '@package query-monitor' )
		? WP_PLUGIN_DIR . '/query-monitor/wp-content/db.php'
		: '';
}

/**
 * Whether the welcome wizard may take a slot by itself: free, or held by something that loses
 * nothing that matters (what a plugin no longer active left behind; for db.php, Query Monitor).
 * Anything else is asked for in Speed › Cache.
 *
 * @since 0.2.0
 * @param string $kind 'object' | 'db' | 'page'.
 * @return string 'free' | 'replace' | ''.
 */
function wpoptimizing_dropin_wizard_slot( $kind ) {
	$path = wpoptimizing_dropin_path( $kind );
	if ( '' === $path || ! file_exists( $path ) ) {
		return '' === $path ? '' : 'free';
	}
	$owner = wpoptimizing_dropin_owner( $path );
	$gone  = false === $owner['active'];
	$qm    = 'db' === $kind && 'query-monitor/query-monitor.php' === $owner['plugin'];
	return ( ( $gone && 'db' !== $kind ) || $qm ) && wpoptimizing_dropin_can_replace( $kind, $owner )['ok'] ? 'replace' : '';
}

/**
 * Put the original back after ours left the slot.
 *
 * @param string $kind Kind.
 * @return string The owner's name when something was restored, '' otherwise.
 */
function wpoptimizing_dropin_restore( $kind ) {
	$all    = (array) get_option( WPOPTIMIZING_DROPIN_BACKUPS_OPTION, array() );
	$backup = wpoptimizing_dropin_backup_file( $kind );
	$dest   = wpoptimizing_dropin_path( $kind );
	if ( ! isset( $all[ $kind ] ) || ! is_readable( $backup ) || '' === $dest || file_exists( $dest ) ) {
		return '';
	}
	$link = wpoptimizing_dropin_link_target( $kind, (array) $all[ $kind ], $backup );
	if ( '' !== $link ) {
		// Put back as a link or not at all: a copy looks for its files in the wrong folder and stops
		// the site. Without it the plugin only loses its query list.
		if ( ! is_readable( $link ) || ! function_exists( 'symlink' ) || ! @symlink( $link, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $backup );
			unset( $all[ $kind ] );
			update_option( WPOPTIMIZING_DROPIN_BACKUPS_OPTION, $all, false );
			return '';
		}
	} else {
		$ok = function_exists( 'wpoptimizing_atomic_install_file' ) ? wpoptimizing_atomic_install_file( $backup, $dest ) : @copy( $backup, $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $ok ) {
			return '';
		}
	}
	if ( function_exists( 'opcache_invalidate' ) ) {
		@opcache_invalidate( $dest, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	$name = (string) ( $all[ $kind ]['name'] ?? '' );
	wp_delete_file( $backup );
	unset( $all[ $kind ] );
	update_option( WPOPTIMIZING_DROPIN_BACKUPS_OPTION, $all, false );
	return '' !== $name ? $name : basename( $dest );
}
