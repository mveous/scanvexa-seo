<?php
/**
 * Stores one revocable MCP connection per WordPress site.
 *
 * @package Scvx\Modules\Abilities
 */

namespace Scvx\Modules\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class McpCredential {
	public const OPTION = 'scvx_mcp_credential';

	public static function secure_transport(): bool {
		return is_ssl() || in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	public static function status(): array {
		$record = self::record();

		return array(
			'expires_at'  => (int) ( $record['expires_at'] ?? 0 ),
			'allow_write' => ! empty( $record['allow_write'] ),
		);
	}

	/**
	 * Return the token only when it is issued. WordPress stores its verifier.
	 *
	 * @return string|\WP_Error
	 */
	public static function create( int $user_id, bool $allow_write ) {
		$token = 'scvxmcp_' . bin2hex( random_bytes( 32 ) );
		$saved = update_option(
			self::OPTION,
			array(
				'verifier'    => wp_fast_hash( $token ),
				'user_id'     => $user_id,
				'expires_at'  => time() + 30 * DAY_IN_SECONDS,
				'allow_write' => $allow_write,
			),
			false
		);

		return $saved ? $token : new \WP_Error( 'scvx_mcp_save', __( 'Could not save the MCP connection.', 'scanvexa-seo' ), array( 'status' => 500 ) );
	}

	public static function revoke(): bool {
		return delete_option( self::OPTION ) || array() === self::record();
	}

	/**
	 * Resolve the token without authenticating it for any other WordPress route.
	 */
	public static function verify( string $authorization ): array {
		if ( ! preg_match( '/^Bearer (scvxmcp_[a-f0-9]{64})$/iD', $authorization, $matches ) ) {
			return array();
		}

		$record   = self::record();
		$user_id  = (int) ( $record['user_id'] ?? 0 );
		$verifier = $record['verifier'] ?? '';
		if ( (int) ( $record['expires_at'] ?? 0 ) <= time()
			|| ! is_string( $verifier ) || '' === $verifier
			|| ! wp_verify_fast_hash( $matches[1], $verifier )
			|| ! user_can( $user_id, 'edit_posts' )
			|| ( is_multisite() && ! is_user_member_of_blog( $user_id ) )
		) {
			return array();
		}

		return $record;
	}

	private static function record(): array {
		$record = get_option( self::OPTION, array() );

		return is_array( $record ) ? $record : array();
	}
}
