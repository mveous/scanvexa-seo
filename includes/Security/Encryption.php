<?php
/**
 * Symmetric encryption for at-rest secrets (AI provider API keys).
 *
 * Uses AES-256-GCM with a key derived from WordPress's own secret
 * authentication salts, so no additional secret management is required.
 * This protects keys against casual disclosure (DB dumps, backups,
 * read-only file access) — it is not a substitute for server hardening,
 * since anyone with PHP execution on the site can derive the same key.
 *
 * The stored format (`aiseo:v1:` prefix) is unchanged from earlier releases
 * so values written by the Pro add-on or older versions stay decryptable.
 *
 * @package Scvx\Security
 */

namespace Scvx\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Encryption {

	private const CIPHER = 'aes-256-gcm';
	private const PREFIX = 'aiseo:v1:';

	/**
	 * Whether a stored value looks like the output of encrypt().
	 */
	public static function is_encrypted( string $stored ): bool {
		return 0 === strpos( $stored, self::PREFIX );
	}

	/**
	 * Encrypt a plaintext string. Returns a self-describing, versioned
	 * string safe to store in an option/postmeta value, or '' on failure
	 * (never plaintext mislabeled as encrypted).
	 */
	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext || ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}

		$key    = self::key();
		$iv_len = openssl_cipher_iv_length( self::CIPHER );
		$iv     = random_bytes( $iv_len );
		$tag    = '';

		$ciphertext = openssl_encrypt( $plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag );

		if ( false === $ciphertext ) {
			return '';
		}

		return self::PREFIX . base64_encode( $iv . $tag . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodes binary ciphertext for storage in a text column; not code obfuscation.
	}

	/**
	 * Decrypt a value previously produced by encrypt(). Returns null if
	 * the value is empty, malformed, or fails authentication (for example
	 * after the site's salts were rotated).
	 */
	public static function decrypt( string $stored ): ?string {
		if ( '' === $stored || ! self::is_encrypted( $stored ) || ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}

		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decodes our own stored ciphertext (strict mode); not code obfuscation.
		if ( false === $raw ) {
			return null;
		}

		$iv_len  = openssl_cipher_iv_length( self::CIPHER );
		$tag_len = 16;

		if ( strlen( $raw ) < $iv_len + $tag_len ) {
			return null;
		}

		$iv         = substr( $raw, 0, $iv_len );
		$tag        = substr( $raw, $iv_len, $tag_len );
		$ciphertext = substr( $raw, $iv_len + $tag_len );

		$plaintext = openssl_decrypt( $ciphertext, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag );

		return false === $plaintext ? null : $plaintext;
	}

	/**
	 * Mask a secret for display purposes only, e.g. "sk-••••••a1B2".
	 */
	public static function mask( string $plaintext ): string {
		$len = strlen( $plaintext );
		if ( $len <= 8 ) {
			return str_repeat( '•', max( 4, $len ) );
		}

		return substr( $plaintext, 0, 3 ) . str_repeat( '•', 6 ) . substr( $plaintext, -4 );
	}

	private static function key(): string {
		$secret = '';

		if ( defined( 'AUTH_KEY' ) && AUTH_KEY ) {
			$secret .= AUTH_KEY;
		}
		if ( defined( 'SECURE_AUTH_KEY' ) && SECURE_AUTH_KEY ) {
			$secret .= SECURE_AUTH_KEY;
		}
		if ( defined( 'AUTH_SALT' ) && AUTH_SALT ) {
			$secret .= AUTH_SALT;
		}

		if ( '' === $secret ) {
			// Extremely unlikely on a real WP install, but never fatal.
			$secret = wp_salt( 'auth' );
		}

		return hash( 'sha256', $secret, true );
	}
}
