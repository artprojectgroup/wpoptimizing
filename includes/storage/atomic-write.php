<?php
/**
 * One rule for every atomic write in the plugin.
 *
 * Its own file, and required at file scope, for two reasons: always-loaded code calls it (the
 * scan encryptor), and the test suite has to exercise the real function rather than a copy that
 * would drift from it.
 *
 * @package WPOptimizing
 * @since   0.1.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * A temp path for an atomic write, unique to this attempt.
 *
 * Every atomic writer in this plugin followed the same shape — write "<dest>.tmp", then
 * rename it over the destination — and every one of them used that FIXED name. Two requests
 * writing the same destination therefore shared one temp file: the second truncates and
 * rewrites it while the first is still working, and then whichever reaches rename() first
 * publishes the other's bytes. The window is small and the failure is silent, which is why it
 * survived: the destination ends up holding a half-written file, and for the encrypted ones
 * that means the whole file stops decrypting and its contents are simply gone.
 *
 * rename() is atomic within a filesystem; sharing the source of that rename is what was not.
 * wpoptimizing_atomic_install_file() already got this right for the drop-ins; this is the same
 * rule for everything that writes data.
 *
 * Unique names cannot be overwritten by the next attempt the way a fixed one was, so a process
 * killed mid-write leaves its temp behind. Each call sweeps the stale ones for its own
 * destination first — bounded, and only the files this destination created.
 *
 * @since 0.1.0
 * @param string $path Destination path.
 * @return string Temp path to write to.
 */
function wpoptimizing_atomic_tmp_path( $path ) {
	$path = (string) $path;

	// Opportunistic sweep: temps older than an hour cannot belong to a live request.
	$stale = glob( $path . '.tmp.*' );
	if ( is_array( $stale ) ) {
		$cutoff = time() - HOUR_IN_SECONDS;
		$seen   = 0;
		foreach ( $stale as $file ) {
			if ( ++$seen > 50 ) {
				break; // Never turn a write into a directory scan.
			}
			if ( is_file( $file ) && (int) filemtime( $file ) < $cutoff ) {
				wp_delete_file( $file );
			}
		}
	}

	// uniqid() and not wp_generate_password(): this can run at plugins_loaded, before
	// pluggable.php. The suffix only has to be unique, never unpredictable.
	return $path . '.tmp.' . uniqid( '', true );
}

/**
 * The folder the site is served from, worked out from the two addresses of the site. Pure.
 *
 * Only the paths of the addresses are compared, never the hosts: see wpoptimizing_home_dir().
 *
 * @since 0.2.1
 * @param string $abspath ABSPATH.
 * @param string $home    Site address.
 * @param string $siteurl WordPress address.
 * @return string Folder with its trailing slash; '' when the addresses do not settle it.
 */
function wpoptimizing_home_dir_from_urls( $abspath, $home, $siteurl ) {
	$abspath = rtrim( str_replace( '\\', '/', (string) $abspath ), '/' ) . '/';
	$home    = trim( (string) wp_parse_url( (string) $home, PHP_URL_PATH ), '/' );
	$site    = trim( (string) wp_parse_url( (string) $siteurl, PHP_URL_PATH ), '/' );
	if ( 0 === strcasecmp( $home, $site ) ) {
		return $abspath;
	}
	if ( '' !== $home && 0 !== stripos( $site . '/', $home . '/' ) ) {
		return '';
	}
	$below = '/' . trim( substr( $site, strlen( $home ) ), '/' ) . '/'; // WordPress in a folder of its own.
	return 0 === strcasecmp( substr( $abspath, -strlen( $below ) ), $below )
		? substr( $abspath, 0, -strlen( $below ) ) . '/'
		: '';
}

/**
 * The folder the site is served from, where its .htaccess lives, with its trailing slash.
 *
 * WordPress's get_home_path() answers "/" when the WordPress address and the site address have
 * different domains (a shop, 27/12/2026: siteurl on .es, home on .com), and every rule was
 * being written to /.htaccess, which no site may touch. It also depends on SCRIPT_FILENAME, which
 * is another file under WP-CLI. It is only asked when the addresses do not settle the answer, and
 * believed only when WordPress is inside the folder it gives.
 *
 * @since 0.2.1
 * @return string
 */
function wpoptimizing_home_dir() {
	$dir = wpoptimizing_home_dir_from_urls( ABSPATH, (string) get_option( 'home' ), (string) get_option( 'siteurl' ) );
	if ( '' !== $dir ) {
		return $dir;
	}
	$abspath = rtrim( str_replace( '\\', '/', ABSPATH ), '/' ) . '/';
	if ( ! function_exists( 'get_home_path' ) && is_readable( ABSPATH . 'wp-admin/includes/file.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$dir = function_exists( 'get_home_path' ) ? (string) get_home_path() : '';
	return '' !== trim( $dir, '/' ) && 0 === strpos( $abspath, $dir ) ? $dir : $abspath;
}

/**
 * Run a write on a file its owner left read-only, and leave its permissions as they were.
 *
 * Solid Security (now Kadence Security) recommends 0444 for .htaccess and wp-config.php: nothing
 * could be written there and «Serve without PHP» and the browser cache answered «check file
 * permissions» on a file that belongs to PHP itself (a shop, 27/12/2026). The owner of a file
 * may change its mode, so the write bit is given to the owner alone, only while $write runs.
 *
 * @since 0.2.0
 * @param string   $path  File; when it does not exist, its folder has to be writable.
 * @param callable $write What to do once it can be written.
 * @return mixed What $write returns; null when the file cannot be made writable (another owner,
 *               chmod() disabled by the host, an immutable file) and $write did not run.
 */
function wpoptimizing_file_unlocked( $path, callable $write ) {
	$path = (string) $path;
	clearstatcache( true, $path );
	if ( ! file_exists( $path ) ) {
		return wp_is_writable( dirname( $path ) ) ? $write() : null;
	}
	$mode = @fileperms( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Unreadable mode: nothing to put back.
	if ( ! wp_is_writable( $path ) ) {
		if ( false === $mode || ! function_exists( 'chmod' ) ) {
			return null;
		}
		@chmod( $path, ( $mode & 0777 ) | 0200 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Refused when the file is not ours; checked below.
		clearstatcache( true, $path );
		if ( ! wp_is_writable( $path ) ) {
			@chmod( $path, $mode & 0777 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			return null;
		}
	}
	try {
		return $write();
	} finally {
		// The write may have swapped a new file in, or deleted it.
		clearstatcache( true, $path );
		if ( false !== $mode && function_exists( 'chmod' ) && file_exists( $path ) && ( fileperms( $path ) & 0777 ) !== ( $mode & 0777 ) ) {
			@chmod( $path, $mode & 0777 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			clearstatcache( true, $path );
		}
	}
}

/**
 * Does the disk take new data here? Writes a probe and deletes it.
 *
 * disk_free_space() answers for the server's disk, not for the hosting account's quota: a shop
 * had 79 GB free and could not write one more byte (26/12/2026).
 *
 * @since 0.1.12
 * @param string $dir   Folder.
 * @param int    $bytes Size of the probe.
 * @return bool
 */
function wpoptimizing_disk_accepts( $dir, $bytes = 1048576 ) {
	$dir = rtrim( (string) $dir, '/' );
	if ( '' === $dir || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
		return false;
	}
	$bytes = max( 1, (int) $bytes );
	$probe = $dir . '/.wpopt-disk.tmp.' . uniqid( '', true );
	$wrote = @file_put_contents( $probe, str_repeat( '0', $bytes ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- A refusal is the answer being looked for.
	if ( file_exists( $probe ) ) {
		wp_delete_file( $probe );
	}
	return $bytes === $wrote;
}

/**
 * Write a file whole and swap it in, or leave the previous one and no leftovers.
 *
 * @since 0.1.12
 * @param string $path Destination.
 * @param string $data Contents.
 * @return string '' when done; 'disk' when there is no room; 'write' for any other failure.
 */
function wpoptimizing_atomic_put( $path, $data ) {
	$tmp = wpoptimizing_atomic_tmp_path( $path );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
	if ( strlen( (string) $data ) === @file_put_contents( $tmp, (string) $data ) && @rename( $tmp, $path ) ) {
		return '';
	}
	if ( file_exists( $tmp ) ) {
		wp_delete_file( $tmp );
	}
	$dir = dirname( (string) $path );
	return is_dir( $dir ) && wp_is_writable( $dir ) && ! wpoptimizing_disk_accepts( $dir, max( 65536, strlen( (string) $data ) ) ) ? 'disk' : 'write';
}

/**
 * Was this CSV written to the end? A full disk cuts it: empty, or with half a last row.
 *
 * @since 0.1.12
 * @param string $path CSV just written.
 * @return bool
 */
function wpoptimizing_csv_complete( $path ) {
	clearstatcache( true, (string) $path );
	$size = is_file( $path ) ? (int) filesize( $path ) : 0;
	return $size > 0 && "\n" === file_get_contents( $path, false, null, $size - 1, 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- One byte of our own file.
}

/**
 * Write a DB-scan result CSV (shared header) through a temp file and swap it in.
 *
 * The extension-attribution scan and the empty-values scan write the same CSV shape to the
 * same kind of path. rename() is atomic within the same directory and overwrites the
 * destination in one step, so a reader never sees a missing or partially written file
 * (copy()+delete left a window where the destination did not exist).
 *
 * @param string $path Destination CSV.
 * @param array  $rows Rows: type, value, suggested_status, project_status, project_origins,
 *                     project_slugs, size_bytes, count_rows, confianza.
 * @return bool Whether the file was swapped in. When it could not be written whole, the previous
 *              one stays: an empty list in its place read as «nothing found».
 */
function wpoptimizing_write_db_scan_csv( $path, $rows ) {
	$tmp_path = wpoptimizing_atomic_tmp_path( $path );
	if ( file_exists( $tmp_path ) ) {
		wp_delete_file( $tmp_path );
	}
	$fh = fopen( $tmp_path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( false === $fh ) {
		return false;
	}
	$ok = false !== fputcsv( $fh, array( 'type', 'value', 'suggested_status', 'project_status', 'project_origins', 'project_slugs', 'size_bytes', 'count_rows', 'confianza' ), ',', '"', '\\' );
	foreach ( (array) $rows as $item ) {
		$ok = $ok && false !== fputcsv( $fh, $item, ',', '"', '\\' );
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	if ( ! $ok || ! wpoptimizing_csv_complete( $tmp_path ) ) {
		wp_delete_file( $tmp_path );
		return false;
	}
	return rename( $tmp_path, $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rename, WordPress.WP.AlternativeFunctions.rename_rename
}
