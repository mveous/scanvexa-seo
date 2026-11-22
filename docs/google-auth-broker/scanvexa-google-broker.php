<?php
/**
 * Plugin Name: Scanvexa Google Sign-in Broker
 * Description: Hosted sign-in service for Scanvexa SEO's "Sign in with Google". Holds the Google OAuth client secret so it never ships inside the plugin. Install on YOUR server (a WordPress site), not on customer sites.
 * Version:     1.0.0
 * Requires PHP: 7.4
 *
 * Setup (wp-config.php on the broker site):
 *   define( 'SCVX_BROKER_CLIENT_ID',     'xxxx.apps.googleusercontent.com' );
 *   define( 'SCVX_BROKER_CLIENT_SECRET', 'GOCSPX-xxxx' );
 *
 * Google Cloud Console (once):
 *   - OAuth client type "Web application".
 *   - Authorized redirect URI: https://YOUR-BROKER/wp-json/scvx-broker/v1/callback
 *   - Scopes: webmasters.readonly and analytics.readonly (sensitive scopes: submit the app for Google verification).
 *
 * Then, in each Scanvexa SEO install (or as the plugin default):
 *   define( 'SCVX_GOOGLE_BROKER_URL', 'https://YOUR-BROKER/wp-json/scvx-broker/v1' );
 *
 * Flow: site -> /connect -> Google -> /callback -> site (one-time grant) -> /redeem (server to server)
 *       later: site -> /refresh (server to server) for short-lived access tokens.
 * The broker stores nothing permanently: state and grants live in short-lived transients and are single use.
 * Keep it on HTTPS, behind rate limiting (the host or a WAF) in production.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Scvx_Google_Broker {

	public const NS            = 'scvx-broker/v1';
	public const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
	public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
	public const SCOPES        = array(
		'search_console' => 'https://www.googleapis.com/auth/webmasters.readonly',
		'analytics'      => 'https://www.googleapis.com/auth/analytics.readonly',
	);

	/** @var (callable(string,array<string,mixed>):mixed)|null Test hook replacing wp_remote_post(): ( $url, $args ) => response|WP_Error. */
	public static $http = null;

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route( self::NS, '/connect', array( 'methods' => 'GET', 'callback' => array( self::class, 'rest_connect' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/callback', array( 'methods' => 'GET', 'callback' => array( self::class, 'rest_callback' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/redeem', array( 'methods' => 'POST', 'callback' => array( self::class, 'rest_redeem' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/refresh', array( 'methods' => 'POST', 'callback' => array( self::class, 'rest_refresh' ), 'permission_callback' => '__return_true' ) );
	}

	// ---------------------------------------------------------------------
	// Pure helpers (unit-tested).
	// ---------------------------------------------------------------------

	/**
	 * The return URL must belong to the site that started the flow and point at
	 * Scanvexa's callback, so the broker can never be used as an open redirect.
	 */
	public static function valid_return( string $site, string $return ): bool {
		$s = wp_parse_url( $site );
		$r = wp_parse_url( $return );

		if ( ! is_array( $s ) || ! is_array( $r ) || empty( $s['host'] ) || empty( $r['host'] ) ) {
			return false;
		}
		if ( isset( $r['user'] ) || isset( $r['pass'] ) || strtolower( $s['host'] ) !== strtolower( $r['host'] ) ) {
			return false;
		}

		$scheme_ok = 'https' === ( $r['scheme'] ?? '' ) || ( 'http' === ( $r['scheme'] ?? '' ) && in_array( strtolower( $r['host'] ), array( 'localhost', '127.0.0.1' ), true ) );
		parse_str( (string) ( $r['query'] ?? '' ), $query );

		return $scheme_ok
			&& substr( (string) ( $r['path'] ?? '' ), -strlen( '/wp-admin/admin-post.php' ) ) === '/wp-admin/admin-post.php'
			&& 'scvx_google_broker_callback' === ( $query['action'] ?? '' );
	}

	/**
	 * Map the requested scope names to Google scopes (unknown names are dropped).
	 *
	 * @return string[]
	 */
	public static function scopes_for( string $requested ): array {
		$out = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $requested ) ) ) as $name ) {
			if ( isset( self::SCOPES[ $name ] ) ) {
				$out[] = self::SCOPES[ $name ];
			}
		}

		return array_values( array_unique( $out ) );
	}

	private static function token( int $bytes = 24 ): string {
		return bin2hex( random_bytes( $bytes ) );
	}

	private static function post( string $url, array $body ) {
		$args = array(
			'timeout' => 15,
			'body'    => $body,
		);

		$response = null !== self::$http ? ( self::$http )( $url, $args ) : wp_remote_post( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return 200 === (int) wp_remote_retrieve_response_code( $response ) && is_array( $data ) ? $data : new WP_Error( 'google_error', 'Google rejected the request.' );
	}

	// ---------------------------------------------------------------------
	// Flow steps (unit-tested; the REST handlers below are thin wrappers).
	// ---------------------------------------------------------------------

	/**
	 * Step 1: remember the site's request and return the Google authorization URL.
	 *
	 * @return string|WP_Error
	 */
	public static function begin( string $site, string $return, string $site_state, string $scopes, string $callback_url ) {
		if ( ! defined( 'SCVX_BROKER_CLIENT_ID' ) || ! self::valid_return( $site, $return ) || 1 !== preg_match( '/^[A-Za-z0-9]{16,64}$/', $site_state ) ) {
			return new WP_Error( 'bad_request', 'Invalid sign-in request.' );
		}

		$scope_list = self::scopes_for( $scopes );
		if ( empty( $scope_list ) ) {
			return new WP_Error( 'bad_scope', 'No valid scope requested.' );
		}

		$broker_state = self::token();
		set_transient(
			'scvxb_state_' . hash( 'sha256', $broker_state ),
			array(
				'site'       => $site,
				'return'     => $return,
				'site_state' => $site_state,
			),
			10 * MINUTE_IN_SECONDS
		);

		return self::AUTH_ENDPOINT . '?' . http_build_query(
			array(
				'client_id'     => SCVX_BROKER_CLIENT_ID,
				'redirect_uri'  => $callback_url,
				'response_type' => 'code',
				'scope'         => implode( ' ', $scope_list ),
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $broker_state,
			)
		);
	}

	/**
	 * Step 2: Google came back with a code. Exchange it, park the tokens behind a
	 * one-time grant, and return the URL to send the browser back to the site.
	 *
	 * @return string URL on the site's own return address (with grant or error).
	 */
	public static function finish( string $broker_state, string $code, string $callback_url ): string {
		$key  = 'scvxb_state_' . hash( 'sha256', $broker_state );
		$ctx  = get_transient( $key );
		delete_transient( $key ); // Single use.

		if ( ! is_array( $ctx ) ) {
			return ''; // Unknown/expired state: nowhere safe to send the browser.
		}

		$fail = static fn( string $why ) => add_query_arg( array( 'state' => $ctx['site_state'], 'error' => $why ), $ctx['return'] );

		if ( '' === $code || ! defined( 'SCVX_BROKER_CLIENT_ID' ) || ! defined( 'SCVX_BROKER_CLIENT_SECRET' ) ) {
			return $fail( 'denied' );
		}

		$tokens = self::post(
			self::TOKEN_ENDPOINT,
			array(
				'client_id'     => SCVX_BROKER_CLIENT_ID,
				'client_secret' => SCVX_BROKER_CLIENT_SECRET,
				'code'          => $code,
				'redirect_uri'  => $callback_url,
				'grant_type'    => 'authorization_code',
			)
		);

		if ( is_wp_error( $tokens ) || empty( $tokens['refresh_token'] ) ) {
			return $fail( 'no_refresh' );
		}

		$grant = self::token( 20 );
		set_transient(
			'scvxb_grant_' . hash( 'sha256', $grant ),
			array(
				'site'          => $ctx['site'],
				'refresh_token' => (string) $tokens['refresh_token'],
				'access_token'  => (string) ( $tokens['access_token'] ?? '' ),
				'expires_in'    => (int) ( $tokens['expires_in'] ?? 3600 ),
			),
			2 * MINUTE_IN_SECONDS
		);

		return add_query_arg( array( 'state' => $ctx['site_state'], 'grant' => $grant ), $ctx['return'] );
	}

	/**
	 * Step 3 (server to server): trade the grant for the tokens, once, for the same site.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function redeem( string $grant, string $site ) {
		$key  = 'scvxb_grant_' . hash( 'sha256', $grant );
		$data = get_transient( $key );
		delete_transient( $key ); // Single use, even on mismatch.

		if ( ! is_array( $data ) || 1 !== preg_match( '/^[A-Za-z0-9]{20,128}$/', $grant ) || $data['site'] !== $site ) {
			return new WP_Error( 'bad_grant', 'The sign-in code is invalid or expired.' );
		}

		return array(
			'refresh_token' => $data['refresh_token'],
			'access_token'  => $data['access_token'],
			'expires_in'    => $data['expires_in'],
		);
	}

	/**
	 * Later (server to server): a fresh access token for a refresh token.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function refresh( string $refresh_token ) {
		if ( '' === $refresh_token || ! defined( 'SCVX_BROKER_CLIENT_ID' ) || ! defined( 'SCVX_BROKER_CLIENT_SECRET' ) ) {
			return new WP_Error( 'bad_request', 'Missing refresh token.' );
		}

		$tokens = self::post(
			self::TOKEN_ENDPOINT,
			array(
				'client_id'     => SCVX_BROKER_CLIENT_ID,
				'client_secret' => SCVX_BROKER_CLIENT_SECRET,
				'refresh_token' => $refresh_token,
				'grant_type'    => 'refresh_token',
			)
		);

		if ( is_wp_error( $tokens ) || empty( $tokens['access_token'] ) ) {
			return new WP_Error( 'refresh_failed', 'Google did not return an access token.' );
		}

		return array(
			'access_token' => (string) $tokens['access_token'],
			'expires_in'   => (int) ( $tokens['expires_in'] ?? 3600 ),
		);
	}

	// ---------------------------------------------------------------------
	// REST handlers.
	// ---------------------------------------------------------------------

	private static function go( string $url ): void {
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- validated Google URL or a return URL validated by valid_return().
		exit;
	}

	public static function rest_connect( WP_REST_Request $r ) {
		$url = self::begin( (string) $r['site'], (string) $r['return'], (string) $r['state'], (string) $r['scopes'], rest_url( self::NS . '/callback' ) );

		return is_wp_error( $url ) ? new WP_REST_Response( array( 'error' => $url->get_error_message() ), 400 ) : self::go( $url );
	}

	public static function rest_callback( WP_REST_Request $r ) {
		$back = self::finish( (string) $r['state'], (string) $r['code'], rest_url( self::NS . '/callback' ) );

		return '' === $back ? new WP_REST_Response( array( 'error' => 'Sign-in request expired.' ), 400 ) : self::go( $back );
	}

	public static function rest_redeem( WP_REST_Request $r ) {
		$out = self::redeem( (string) $r['grant'], (string) $r['site'] );

		return is_wp_error( $out ) ? new WP_REST_Response( array( 'error' => $out->get_error_message() ), 400 ) : new WP_REST_Response( $out, 200 );
	}

	public static function rest_refresh( WP_REST_Request $r ) {
		$out = self::refresh( (string) $r['refresh_token'] );

		return is_wp_error( $out ) ? new WP_REST_Response( array( 'error' => $out->get_error_message() ), 400 ) : new WP_REST_Response( $out, 200 );
	}
}

Scvx_Google_Broker::register();
