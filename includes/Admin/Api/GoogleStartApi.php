<?php
/**
 * REST: how the admin can start "Sign in with Google" on this site.
 *
 *   GET scvx/v1/google/start[?return=dashboard|settings-google]
 *
 * Returns { connected, method: broker|oauth|none, start_url, can_manage,
 * status_text, last_refreshed, setup_url_tab }. Never tokens, secrets or the
 * OAuth client ID. The same payload is embedded in the dashboard page through
 * the scvx/react_initial_data filter so the card needs no second request.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Core\Plugin;
use Scvx\Google\Connection;
use Scvx\Google\Credentials;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GoogleStartApi extends AbstractController {

	public function __construct( private Plugin $plugin ) {}

	/**
	 * Called from Connection::register() on every request (the controller itself
	 * is only built for REST requests).
	 */
	public static function register_hooks(): void {
		add_filter( 'scvx/react_initial_data', array( self::class, 'embed' ), 10, 2 );
	}

	/**
	 * @param mixed  $data
	 * @param string $screen
	 * @return mixed
	 */
	public static function embed( $data, $screen = '' ) {
		if ( ! is_array( $data ) || ! in_array( $screen, array( 'dashboard', 'setup' ), true ) ) {
			return $data;
		}

		try {
			$data['google/start'] = self::payload( 'dashboard' === $screen ? 'dashboard' : '' );
		} catch ( \Throwable $e ) {
			unset( $e ); // The component fetches normally.
		}

		return $data;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/google/start',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'start' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
				'args'                => array(
					'return' => array(
						'type'              => 'string',
						'default'           => '',
						'enum'              => array_merge( array( '' ), Connection::RETURN_SLUGS ),
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	public function start( \WP_REST_Request $request ): \WP_REST_Response {
		return $this->success( self::payload( (string) $request->get_param( 'return' ) ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function payload( string $return = '' ): array {
		$plugin     = Plugin::instance();
		$connection = $plugin->get( 'google.connection' );
		$caps       = $plugin->get( 'capabilities' );
		$can        = $caps ? $caps->current_user_can( 'manage_settings' ) : current_user_can( 'manage_options' );
		$connected  = Credentials::enabled() && Credentials::is_connected();

		$method = 'none';
		$url    = '';
		if ( $connection && $can ) {
			if ( $connection->broker_available() ) {
				$method = 'broker';
				$url    = str_replace( '&amp;', '&', $connection->broker_connect_url( $return ) );
			} elseif ( Credentials::has_oauth_client() ) {
				$method = 'oauth';
				$url    = str_replace( '&amp;', '&', $connection->connect_url( $return ) );
			}
		}

		$refreshed = 0;
		$hint      = '';
		if ( $connected ) {
			$data      = $plugin->get( 'google.data' );
			$cached    = $data ? $data->cached() : array();
			$refreshed = (int) ( $cached['refreshed'] ?? 0 );
			$settings  = Credentials::settings();
			$hint      = '' !== $settings['sc_property'] ? $settings['sc_property'] : '';
		}

		if ( $connected ) {
			$text = __( 'Google is connected (read-only access to Search Console and Analytics).', 'scanvexa-seo' );
		} elseif ( Credentials::is_connected() ) {
			$text = __( 'Google is signed in, but the integration is switched off in Settings.', 'scanvexa-seo' );
		} elseif ( 'none' === $method ) {
			$text = __( 'Google sign-in is not set up on this site yet.', 'scanvexa-seo' );
		} else {
			$text = __( 'Not connected yet.', 'scanvexa-seo' );
		}

		return array(
			'connected'      => $connected,
			'site_kit'       => \Scvx\Google\SiteKit::cta(),
			'signed_in'      => Credentials::is_connected(),
			'method'         => $method,
			'start_url'      => $url,
			'can_manage'     => (bool) $can,
			'status_text'    => $text,
			'account_hint'   => $hint,
			'last_refreshed' => $refreshed,
		);
	}
}
