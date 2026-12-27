<?php
/**
 * The .htaccess that closes the plugin's private folders to the web.
 *
 * One body for all of them. OpenLiteSpeed only obeys the rewrite rules of a .htaccess and ignores
 * «Require all denied» and «Deny from all»: the activity log and the lists of the analysis could be
 * downloaded there by whoever knew their name (a very large site, 27/12/2026). The rewrite rule closes
 * the folder on every server that reads the file.
 *
 * @package WPOptimizing
 * @since   0.3.2
 */

defined( 'ABSPATH' ) || exit;

/**
 * The body of the .htaccess. Pure.
 *
 * @return string
 */
function wpoptimizing_private_folder_rules() {
	return "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
		. "<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n"
		. "<IfModule mod_autoindex.c>\nOptions -Indexes\n</IfModule>\n"
		. "<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule .* - [F,L]\n</IfModule>\n";
}

/**
 * Must the file be written? When it is missing, or when it is one of ours without the rewrite
 * rule. One changed by hand is left alone. Pure.
 *
 * @param string|null $current Contents, null when there is no file.
 * @return bool
 */
function wpoptimizing_private_folder_outdated( $current ) {
	if ( null === $current ) {
		return true;
	}
	$ours = array(
		"<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n<IfModule mod_autoindex.c>\nOptions -Indexes\n</IfModule>\n",
		"Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
	);
	return in_array( (string) $current, $ours, true );
}

/**
 * Close a private folder: write its .htaccess, or bring an older one up to date.
 *
 * @param string        $dir    Folder, without trailing slash.
 * @param callable|null $writer Writer( path, contents ); file_put_contents() by default.
 * @return void
 */
function wpoptimizing_private_folder_close( $dir, $writer = null ) {
	$file    = $dir . '/.htaccess';
	$current = file_exists( $file ) ? (string) file_get_contents( $file ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
	if ( ! wpoptimizing_private_folder_outdated( $current ) ) {
		return;
	}
	if ( null !== $writer ) {
		$writer( $file, wpoptimizing_private_folder_rules() );
		return;
	}
	file_put_contents( $file, wpoptimizing_private_folder_rules(), LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The plugin's own data folder, before WP_Filesystem is available.
}
