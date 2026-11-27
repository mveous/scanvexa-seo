<?php
/**
 * Google connection settings and secrets.
 *
 * Non-secret choices (master switch, selected properties) live in the normal
 * scvx_settings option. Secrets (OAuth client secret, refresh token, API key)
 * live in their own non-autoloaded option, encrypted with the same
 * Security\Encryption used for AI keys, and are never returned to the admin UI
 * or written to the request log.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

use Scvx\Admin\Settings;
use Scvx\Security\Encryption;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Credentials {

	public const OPTION = 'scvx_google_credentials';

	/** Stored without encryption: not secrets. */
	private const PLAIN_KEYS = array( 'client_id', 'auth_mode' );

	/**
	 * @return array{enabled:bool,sc_property:string,ga4_property:string,pagespeed_enabled:bool}
	 */
	public static function settings(): array {
		$stored = get_option( Settings::OPTION, array() );
		$google = is_array( $stored ) && is_array( $stored['google'] ?? null ) ? $stored['google'] : array();
		$google = array_replace( Settings::defaults()['google'], $google );

		$sc  = (string) $google['sc_property'];
		$ga4 = (string) $google['ga4_property'];
		if ( SiteKit::active() ) {
			// Site Kit already knows the properties; use them unless the admin picked others.
			$kit = SiteKit::properties();
			$sc  = '' !== $sc ? $sc : $kit['search_console'];
			$ga4 = '' !== $ga4 ? $ga4 : $kit['ga4'];
		}

		return array(
			'enabled'           => ! empty( $google['enabled'] ) || SiteKit::active(),
			'sc_property'       => $sc,
			'ga4_property'      => $ga4,
			'pagespeed_enabled' => ! empty( $google['pagespeed_enabled'] ),
		);
	}

	public static function enabled(): bool {
		return self::settings()['enabled'];
	}

	/**
	 * @return array<string,string>
	 */
	private static function raw(): array {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? array_map( 'strval', $stored ) : array();
	}

	public static function get( string $key ): string {
		$raw = self::raw();
		if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] ) {
			return '';
		}

		// The OAuth client ID and the auth mode are not secret; everything else is stored encrypted.
		if ( in_array( $key, self::PLAIN_KEYS, true ) ) {
			return $raw[ $key ];
		}

		return (string) Encryption::decrypt( $raw[ $key ] );
	}

	public static function set( string $key, string $value ): void {
		$raw = self::raw();

		if ( '' === $value ) {
			unset( $raw[ $key ] );
		} else {
			$raw[ $key ] = in_array( $key, self::PLAIN_KEYS, true ) ? $value : Encryption::encrypt( $value );
		}

		update_option( self::OPTION, $raw, false );
	}

	public static function has( string $key ): bool {
		return '' !== ( self::raw()[ $key ] ?? '' );
	}

	public static function is_connected(): bool {
		return self::has( 'refresh_token' ) || SiteKit::active();
	}

	public static function has_oauth_client(): bool {
		return self::has( 'client_id' ) && self::has( 'client_secret' );
	}

	public static function clear_tokens(): void {
		self::set( 'refresh_token', '' );
		self::set( 'auth_mode', '' );
		delete_transient( 'scvx_google_access_token' );
	}
}
