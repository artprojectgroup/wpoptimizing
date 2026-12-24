<?php
/**
 * Stored API tokens: encrypted while they sit in the database.
 *
 * THE PROBLEM: some features need a third-party credential kept between requests — the
 * Cloudflare API token the user enters, for instance. Written in clear text it is readable by
 * anyone with the dashboard, the database, or a backup of that site.
 *
 * THE KEY is the one every APG plugin shares, in wp-content/apg-claves/claves.php
 * (admin/clave-compartida.php). Until 0.1.7 it was derived from the salts of wp-config.php, and
 * changing those, a normal security measure, left the token unreadable without a word: the
 * Cloudflare purge stopped on artprojectgroup.es and nothing said so (24/12/2026). What the salts
 * encrypted is still read; they also remain the key where the file cannot be written.
 *
 * WHAT THIS FIXES AND WHAT IT DOES NOT. The key does not travel inside a SQL dump. Against the case that actually happens — a stray `.sql` in
 * a public directory, a backup that ends up somewhere it should not, a copy sent by e-mail
 * — the attacker gets a useless blob. Against somebody who already has the filesystem it
 * is worth nothing: they have the key and they decrypt. It does not claim otherwise.
 *
 * WHAT REALLY BOUNDS THE DAMAGE is the token's own scope, which is not decided here: give
 * each token the narrowest permissions its feature needs.
 *
 * @package WPOptimizing
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/admin/clave-compartida.php';

/**
 * Envelope prefix, key derived from the salts. Lets a reader tell an encrypted value from a plain one.
 */
const WPOPT_TOKEN_ENVELOPE = 'wpopt1|';

/**
 * Envelope prefix, shared key: wpopt2|<key id>|<base64>.
 */
const WPOPT_TOKEN_ENVELOPE_LOCAL = 'wpopt2|';

/**
 * Encryption key derived from this site's salts (envelope wpopt1).
 *
 * @since 0.1.0
 * @return string 32 raw bytes, or '' when there are no salts.
 */
function wpoptimizing_token_key() {
	if ( ! function_exists( 'wp_salt' ) ) {
		return '';
	}

	$salt = (string) wp_salt( 'auth' );

	return '' === $salt ? '' : hash( 'sha256', $salt . '|wpoptimizing-update-token', true );
}

/**
 * Whether PHP has the cipher.
 *
 * @since 0.1.7
 * @return bool
 */
function wpoptimizing_token_has_cipher() {
	static $has = null;

	if ( null === $has ) {
		$has = function_exists( 'openssl_encrypt' )
			&& in_array( 'aes-256-gcm', array_map( 'strtolower', (array) openssl_get_cipher_methods() ), true );
	}

	return $has;
}

/**
 * Wrap a token for storage: with the shared key, or with the salts where there is none.
 *
 * @since 0.1.0
 * @param string $token Plain token.
 * @return string Envelope, or the token unchanged when the server cannot encrypt.
 */
function wpoptimizing_token_encrypt( $token ) {
	$token = (string) $token;

	if ( '' === $token || ! wpoptimizing_token_has_cipher() ) {
		return $token;
	}

	$local  = wpoptimizing_clave_local();
	$key    = $local ? $local['clave'] : wpoptimizing_token_key();
	$prefix = $local ? WPOPT_TOKEN_ENVELOPE_LOCAL . $local['id'] . '|' : WPOPT_TOKEN_ENVELOPE;

	if ( '' === $key ) {
		return $token;
	}

	$iv     = random_bytes( 12 );
	$tag    = '';
	$cipher = openssl_encrypt( $token, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );

	if ( false === $cipher ) {
		return $token;
	}

	return $prefix . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary envelope, not obfuscation.
}

/**
 * Open a stored token and say how it went. «Nothing saved» and «cannot be read» are different
 * things: the first needs nothing, the second needs the person who knows the token.
 *
 * @since 0.1.7
 * @param mixed $stored Stored value.
 * @return array{state:string,value:string} State: empty|plain|local|salts|unreadable.
 */
function wpoptimizing_token_open( $stored ) {
	$stored = (string) $stored;

	if ( '' === $stored ) {
		return array(
			'state' => 'empty',
			'value' => '',
		);
	}

	if ( 0 === strpos( $stored, WPOPT_TOKEN_ENVELOPE_LOCAL ) ) {
		$parts = explode( '|', $stored, 3 );
		$state = 'local';
		$key   = isset( $parts[2] ) ? wpoptimizing_clave_local_por_id( $parts[1] ) : '';
		$body  = isset( $parts[2] ) ? $parts[2] : '';
	} elseif ( 0 === strpos( $stored, WPOPT_TOKEN_ENVELOPE ) ) {
		$state = 'salts';
		$key   = wpoptimizing_token_key();
		$body  = substr( $stored, strlen( WPOPT_TOKEN_ENVELOPE ) );
	} else {
		// No envelope: a plain value from an earlier version.
		return array(
			'state' => 'plain',
			'value' => $stored,
		);
	}

	$raw   = base64_decode( $body, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary envelope, not obfuscation.
	$plain = false;
	if ( '' !== $key && wpoptimizing_token_has_cipher() && false !== $raw && strlen( $raw ) > 28 ) {
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
	}

	return array(
		'state' => is_string( $plain ) ? $state : 'unreadable',
		'value' => is_string( $plain ) ? $plain : '',
	);
}

/**
 * Unwrap a stored token. Anything unexpected returns '' instead of guessing: a half-decoded
 * token sent to GitLab would be a silent update failure. Callers that need a person to enter the
 * token again ask wpoptimizing_token_open() instead.
 *
 * @since 0.1.0
 * @param mixed $stored Stored value.
 * @return string Plain token, or ''.
 */
function wpoptimizing_token_decrypt( $stored ) {
	return wpoptimizing_token_open( $stored )['value'];
}

/**
 * Whether a value is encrypted (in either envelope), so it may be saved.
 *
 * @since 0.1.7
 * @param string $value Value.
 * @return bool
 */
function wpoptimizing_token_is_sealed( $value ) {
	return 0 === strpos( (string) $value, WPOPT_TOKEN_ENVELOPE ) || 0 === strpos( (string) $value, WPOPT_TOKEN_ENVELOPE_LOCAL );
}
