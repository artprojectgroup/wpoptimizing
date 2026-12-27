<?php
/**
 * What a network shares: plugins, themes, files, users and network options.
 *
 * Each site of a network has its own list of active plugins, but there is one plugins folder, one
 * usermeta table and one table of network options. Anything shared is in use when ANY site uses
 * its owner, and a plugin that goes leaves data in every site that ever ran it, not only in the
 * one it was uninstalled from.
 *
 * @package WPOptimizing
 * @since   0.2.4
 */

defined( 'ABSPATH' ) || exit;

/** Network option with the uninstalls whose leftovers the other sites still have to delete. */
const WPOPT_NET_CASCADE = 'wpoptimizing_net_cascade';

/** Event each site runs to delete its own part. */
const WPOPT_NET_CASCADE_HOOK = 'wpoptimizing_net_cascade_run';

/**
 * Folder (or single file) name of a plugin file. Pure.
 *
 * @param string $file Plugin file, as WordPress stores it.
 * @return string
 */
function wpoptimizing_plugin_file_slug( $file ) {
	$file = (string) $file;
	return false !== strpos( $file, '/' ) ? explode( '/', $file, 2 )[0] : basename( $file, '.php' );
}

/**
 * Every site of the installation, archived and deactivated ones too: their data is still there
 * and they can come back. All the networks of a multi-network, which share the same folders.
 *
 * @return int[]
 */
function wpoptimizing_network_all_sites() {
	return array_map(
		'intval',
		(array) get_sites(
			array(
				'number'  => 0,
				'fields'  => 'ids',
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		)
	);
}

/**
 * Which sites use each plugin and theme, read from the database: a delete is decided with it.
 *
 * @param bool $fresh Read it again instead of using this request's copy.
 * @return array{plugin:array<string,int[]>,theme:array<string,int[]>} Lowercase slug => site ids; 0 is «the whole network».
 */
function wpoptimizing_network_usage( $fresh = false ) {
	static $memo = null;
	if ( null !== $memo && ! $fresh ) {
		return $memo;
	}
	$out = array(
		'plugin' => array(),
		'theme'  => array(),
	);
	if ( ! is_multisite() ) {
		return $out;
	}
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Three indexed rows per site, and a cached answer must not decide a delete.
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE meta_key = %s', $wpdb->sitemeta, 'active_sitewide_plugins' ) ) as $raw ) {
		foreach ( array_keys( (array) maybe_unserialize( $raw ) ) as $file ) {
			$out['plugin'][ strtolower( wpoptimizing_plugin_file_slug( (string) $file ) ) ][] = 0;
		}
	}
	$quiet = $wpdb->suppress_errors( true ); // A site whose tables are gone has nothing in use.
	foreach ( wpoptimizing_network_all_sites() as $id ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM %i WHERE option_name IN ('active_plugins', 'stylesheet', 'template')", $wpdb->get_blog_prefix( $id ) . 'options' ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			if ( 'active_plugins' === $row['option_name'] ) {
				foreach ( (array) maybe_unserialize( $row['option_value'] ) as $file ) {
					$out['plugin'][ strtolower( wpoptimizing_plugin_file_slug( (string) $file ) ) ][] = $id;
				}
			} elseif ( '' !== (string) $row['option_value'] ) {
				$slug = strtolower( (string) $row['option_value'] );
				if ( ! in_array( $id, $out['theme'][ $slug ] ?? array(), true ) ) {
					$out['theme'][ $slug ][] = $id;
				}
			}
		}
	}
	$wpdb->suppress_errors( $quiet );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	$memo = $out;
	return $out;
}

/**
 * The sites that use a plugin or theme right now (0: the whole network). Empty on a single site.
 *
 * @param string $origin plugin|theme.
 * @param string $slug   Folder name.
 * @return int[]
 */
function wpoptimizing_network_used_on( $origin, $slug ) {
	return wpoptimizing_network_usage()[ (string) $origin ][ strtolower( (string) $slug ) ] ?? array();
}

/**
 * Names of the sites that use a plugin or theme, for a message.
 *
 * @param int[] $ids Site ids.
 * @param int   $max Names before «and N more».
 * @return string
 */
function wpoptimizing_network_site_names( array $ids, $max = 3 ) {
	if ( in_array( 0, $ids, true ) ) {
		return __( 'the whole network', 'wpoptimizing' );
	}
	$names = array();
	foreach ( array_slice( $ids, 0, $max ) as $id ) {
		$name    = trim( (string) get_blog_option( (int) $id, 'blogname', '' ) );
		$names[] = '' !== $name ? wp_specialchars_decode( $name, ENT_QUOTES ) : (string) get_home_url( (int) $id );
	}
	$text = implode( ', ', $names );
	$more = count( $ids ) - count( $names );
	if ( $more > 0 ) {
		/* translators: 1: names of sites, 2: number of further sites. */
		$text = sprintf( _n( '%1$s and %2$d more', '%1$s and %2$d more', $more, 'wpoptimizing' ), $text, $more );
	}
	return $text;
}

/**
 * Whether what a row names is shared by the whole network: files, user meta, network options, and
 * the tables without a site number, which a plugin may use from any site.
 *
 * @param array $row Scan row.
 * @return bool
 */
function wpoptimizing_network_row_is_shared( array $row ) {
	if ( ! is_multisite() ) {
		return false;
	}
	if ( isset( $row['relative_path'] ) ) {
		return true;
	}
	$type = strtolower( trim( (string) ( $row['type'] ?? '' ) ) );
	return in_array( $type, array( 'user_meta', 'network_option' ), true ) || ( 'table' === $type && is_main_site() );
}

/**
 * Network options that belong to WordPress itself.
 *
 * @param string $key Name.
 * @return bool
 */
function wpoptimizing_network_option_is_core( $key ) {
	static $core = null;
	if ( null === $core ) {
		$core = array_flip(
			array(
				'active_sitewide_plugins',
				'add_new_users',
				'admin_email',
				'admin_user_id',
				'allowed_themes',
				'allowedthemes',
				'auth_key',
				'auth_salt',
				'auto_core_update_failed',
				'auto_core_update_notified',
				'auto_plugin_theme_update_emails',
				'auto_update_core_dev',
				'auto_update_core_major',
				'auto_update_core_minor',
				'auto_update_plugins',
				'auto_update_themes',
				'banned_email_domains',
				'blog_count',
				'blog_upload_space',
				'can_compress_scripts',
				'customize_stashed_theme_mods',
				'dashboard_blog',
				'delete_blog_hash',
				'fileupload_maxk',
				'first_comment',
				'first_comment_author',
				'first_comment_email',
				'first_comment_url',
				'first_page',
				'first_post',
				'global_terms_enabled',
				'illegal_names',
				'initial_db_version',
				'limited_email_domains',
				'logged_in_key',
				'logged_in_salt',
				'main_site',
				'menu_items',
				'mu_media_buttons',
				'ms_files_rewriting',
				'network_admin_hash',
				'new_admin_email',
				'nonce_key',
				'nonce_salt',
				'recently_activated',
				'registration',
				'registrationnotification',
				'secret_key',
				'secure_auth_key',
				'secure_auth_salt',
				'site_admins',
				'site_meta_supported',
				'site_name',
				'siteurl',
				'subdomain_install',
				'upload_filetypes',
				'upload_space_check_disabled',
				'user_count',
				'using_application_passwords',
				'welcome_email',
				'welcome_user_email',
				'wp_force_deactivated_plugins',
				'wp_plugin_dependencies_plugin_data',
				'wplang',
				'wpmu_sitewide_plugins',
				'wpmu_upgrade_site',
			)
		);
	}
	$key = strtolower( (string) $key );
	// Site transients expire and are rebuilt on their own.
	return isset( $core[ $key ] ) || 0 === strpos( $key, '_site_transient_' );
}

/**
 * Names and sizes of the network options that are not WordPress' own. Only from the main site:
 * they are the network's, and each one is listed once.
 *
 * @return array<int,array{name:string,size:int,count:int}>
 */
function wpoptimizing_network_option_sizes() {
	if ( ! is_multisite() || ! is_main_site() ) {
		return array();
	}
	global $wpdb;
	$out = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one pass per analysis.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT meta_key AS name, SUM( LENGTH( meta_value ) ) AS size, COUNT(*) AS cnt FROM %i WHERE meta_key NOT LIKE %s GROUP BY meta_key', $wpdb->sitemeta, $wpdb->esc_like( '_site_transient_' ) . '%' ), ARRAY_A ) as $row ) {
		if ( '' !== (string) $row['name'] && ! wpoptimizing_network_option_is_core( $row['name'] ) ) {
			$out[] = array(
				'name'  => (string) $row['name'],
				'size'  => (int) $row['size'],
				'count' => (int) $row['cnt'],
			);
		}
	}
	return $out;
}

/**
 * The stored rows of a network option, one per network.
 *
 * @param string $key Name.
 * @return array<int,array<string,mixed>>
 */
function wpoptimizing_network_option_rows( $key ) {
	global $wpdb;
	if ( ! is_multisite() || '' === (string) $key ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one option, by key, to copy it before a delete or to see whether it is gone.
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT meta_id, site_id, meta_key, meta_value FROM %i WHERE meta_key = %s', $wpdb->sitemeta, (string) $key ), ARRAY_A );
}

/**
 * Put a network option back from a backup row.
 *
 * @param array $row site_id, meta_key, meta_value (as stored).
 * @return void
 */
function wpoptimizing_network_option_restore( array $row ) {
	if ( ! is_multisite() || empty( $row['meta_key'] ) || empty( $row['site_id'] ) ) {
		return;
	}
	update_network_option( (int) $row['site_id'], (string) $row['meta_key'], maybe_unserialize( (string) ( $row['meta_value'] ?? '' ) ) );
}

/**
 * Ask every other site to delete what the uninstalled extensions left in it.
 *
 * Each site does its part in a request of its own, with its analysis and its backup, so it can be
 * undone from there. Where WPOptimizing is not active nothing would run the event: those sites
 * are counted and told.
 *
 * @param string[] $plugins Plugin slugs whose folder is gone.
 * @param string[] $themes  Theme slugs whose folder is gone.
 * @param string[] $entries «type::name» entries this site attributed to them.
 * @return array{queued:int,without:int}
 */
function wpoptimizing_net_cascade_add( array $plugins, array $themes, array $entries ) {
	$out = array(
		'queued'  => 0,
		'without' => 0,
	);
	if ( ! is_multisite() || ( ! $plugins && ! $themes ) || ! current_user_can( 'manage_network_options' ) ) {
		return $out;
	}
	$here  = get_current_blog_id();
	$ours  = wpoptimizing_network_used_on( 'plugin', wpoptimizing_plugin_file_slug( WPOPTIMIZING_BASENAME ) );
	$token = substr( md5( wp_rand() . microtime() ), 0, 12 );
	$lists = array_filter(
		(array) get_site_option( WPOPT_NET_CASCADE, array() ),
		static function ( $l ) {
			return (int) ( $l['time'] ?? 0 ) > time() - 14 * DAY_IN_SECONDS;
		}
	);

	$lists[ $token ] = array(
		'time'    => time(),
		'user'    => get_current_user_id(),
		'plugins' => array_values( $plugins ),
		'themes'  => array_values( $themes ),
		'entries' => array_values( $entries ),
	);
	update_site_option( WPOPT_NET_CASCADE, $lists );

	foreach ( wpoptimizing_network_all_sites() as $id ) {
		if ( $id === $here ) {
			continue;
		}
		if ( ! in_array( 0, $ours, true ) && ! in_array( $id, $ours, true ) ) {
			++$out['without'];
			continue;
		}
		switch_to_blog( $id );
		// Not all in the same minute: they share the server.
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS * ( $out['queued'] % 15 ), WPOPT_NET_CASCADE_HOOK, array( $token ) );
		restore_current_blog();
		++$out['queued'];
	}
	return $out;
}

/**
 * This site's part of an uninstall made from another one.
 *
 * As the person who uninstalled, who must still be able to delete plugins; and only for what is
 * still gone: an extension installed again meanwhile keeps its data.
 *
 * @param string $token Which uninstall.
 * @return void
 */
function wpoptimizing_net_cascade_run( $token ) {
	$list = is_multisite() ? ( (array) get_site_option( WPOPT_NET_CASCADE, array() ) )[ (string) $token ] ?? null : null;
	if ( ! is_array( $list ) || ! class_exists( 'WPOPT_Admin_UI' ) || ! user_can( (int) $list['user'], 'manage_network_options' ) ) {
		return;
	}
	$before = get_current_user_id();
	wp_set_current_user( (int) $list['user'] );
	( new WPOPT_Admin_UI() )->cascade_from_network( (array) $list['plugins'], (array) $list['themes'], (array) $list['entries'] );
	wp_set_current_user( $before );
}
add_action( WPOPT_NET_CASCADE_HOOK, 'wpoptimizing_net_cascade_run' );
