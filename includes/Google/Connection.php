<?php
/**
 * Google OAuth 2.0 connection (authorization-code flow, offline access) for
 * Search Console and Analytics 4 read-only data, plus the handlers behind the
 * Settings → Google tab. Uses your own OAuth client: the site owner creates a
 * client in Google Cloud and pastes its ID/secret; nothing goes through
 * Scanvexa.
 *
 * Also exposes the connection to add-ons (Pro) through filters, so there is
 * one Google login per site instead of one per plugin.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

use Scvx\Admin\Api\GoogleStartApi;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Connection implements Registrable {

	public const AUTH_ENDPOINT  = 'https://accounts.google.com/o/oauth2/v2/auth';
	public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
	public const SCOPES         = array(
		'https://www.googleapis.com/auth/webmasters.readonly',
		'https://www.googleapis.com/auth/analytics.readonly',
	);

	private const TOKEN_CACHE = 'scvx_google_access_token';
	private const STATE_KEY   = 'scvx_google_oauth_state';
	private const RETURN_KEY  = 'scvx_google_return';

	/** Pages the sign-in may send the admin back to (slug => page/tab). */
	public const RETURN_SLUGS = array( 'dashboard', 'settings-google' );

	public function register(): void {
		GoogleStartApi::register_hooks();

		add_action( 'admin_post_scvx_google_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_scvx_google_broker_connect', array( $this, 'handle_broker_connect' ) );
		add_action( 'admin_post_scvx_google_broker_callback', array( $this, 'handle_broker_callback' ) );
		add_action( 'admin_post_scvx_google_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_scvx_google_callback', array( $this, 'handle_callback' ) );
		add_action( 'admin_post_scvx_google_disconnect', array( $this, 'handle_disconnect' ) );

		// One Google login for the whole suite: add-ons ask Free for a token.
		add_filter( 'scvx/google_connected', array( $this, 'filter_connected' ) );
		add_filter( 'scvx/google_access_token', array( $this, 'filter_access_token' ), 10, 2 );
		add_filter( 'scvx/google_sc_property', array( $this, 'filter_sc_property' ) );
	}

	// -----------------------------------------------------------------
	// "Sign in with Google" through the hosted sign-in service (broker).
	//
	// The Google OAuth client secret lives only on the broker. The site never
	// sees it: it receives a one-time grant, redeems it server-to-server for a
	// refresh token, and asks the broker to exchange that token for short-lived
	// access tokens.
	// -----------------------------------------------------------------

	/**
	 * Base URL of the sign-in service (…/wp-json/scvx-broker/v1), or '' when none
	 * is configured. Set the SCVX_GOOGLE_BROKER_URL constant or use the
	 * scvx/google_broker_url filter. Must be https (http only for localhost).
	 */
	public function broker_url(): string {
		$url = defined( 'SCVX_GOOGLE_BROKER_URL' ) ? (string) SCVX_GOOGLE_BROKER_URL : '';
		$url = rtrim( trim( (string) apply_filters( 'scvx/google_broker_url', $url ) ), '/' );

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$secure = 'https' === ( $parts['scheme'] ?? '' );
		$local  = 'http' === ( $parts['scheme'] ?? '' ) && in_array( $parts['host'], array( 'localhost', '127.0.0.1' ), true );

		return ( $secure || $local ) ? $url : '';
	}

	public function broker_available(): bool {
		return '' !== $this->broker_url();
	}

	public function broker_connect_url( string $return = '' ): string {
		return $this->with_return( wp_nonce_url( admin_url( 'admin-post.php?action=scvx_google_broker_connect' ), 'scvx_settings' ), $return );
	}

	/**
	 * Adds the optional, allowed `return` query arg to a connect URL.
	 */
	private function with_return( string $url, string $return ): string {
		return in_array( $return, self::RETURN_SLUGS, true ) ? add_query_arg( 'return', $return, $url ) : $url;
	}

	/**
	 * Remember (10 minutes, like the OAuth state) where to land after sign-in. Only allowed slugs are stored.
	 */
	private function remember_return(): void {
		$return = isset( $_GET['return'] ) ? sanitize_key( wp_unslash( $_GET['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
		if ( in_array( $return, self::RETURN_SLUGS, true ) ) {
			set_transient( self::RETURN_KEY, $return, 10 * MINUTE_IN_SECONDS );
		} else {
			delete_transient( self::RETURN_KEY );
		}
	}

	public function broker_callback_url(): string {
		return admin_url( 'admin-post.php?action=scvx_google_broker_callback' );
	}

	public function handle_broker_connect(): void {
		$this->guard();

		if ( ! $this->broker_available() ) {
			$this->redirect_back( 'error', __( 'The Google sign-in service is not configured.', 'scanvexa-seo' ) );
		}

		$this->ensure_enabled();
		$this->remember_return();

		$state = wp_generate_password( 32, false );
		set_transient( self::STATE_KEY, $state, 10 * MINUTE_IN_SECONDS );

		wp_redirect( // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the configured sign-in service is external by design.
			add_query_arg(
				array(
					'site'   => home_url(),
					'return' => $this->broker_callback_url(),
					'state'  => $state,
					'scopes' => 'search_console,analytics',
				),
				$this->broker_url() . '/connect'
			)
		);
		exit;
	}

	public function handle_broker_callback(): void {
		$capabilities = Plugin::instance()->get( 'capabilities' );
		if ( ! $capabilities || ! $capabilities->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), 403 );
		}

		$state    = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the state value is verified below.
		$expected = get_transient( self::STATE_KEY );
		delete_transient( self::STATE_KEY );

		if ( '' === $state || ! is_string( $expected ) || ! hash_equals( $expected, $state ) ) {
			$this->redirect_back( 'error', __( 'The sign-in request expired or was invalid. Please try again.', 'scanvexa-seo' ) );
		}

		if ( isset( $_GET['error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->redirect_back( 'error', __( 'Google sign-in was cancelled or denied.', 'scanvexa-seo' ) );
		}

		$grant = isset( $_GET['grant'] ) ? sanitize_text_field( wp_unslash( $_GET['grant'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$done  = $this->redeem_grant( $grant );

		if ( is_wp_error( $done ) ) {
			$this->redirect_back( 'error', $done->get_error_message() );
		}

		$this->redirect_back( 'connected' );
	}

	/**
	 * Exchange the one-time grant for the refresh token (server to server).
	 *
	 * @return true|\WP_Error
	 */
	public function redeem_grant( string $grant ) {
		if ( ! $this->broker_available() || 1 !== preg_match( '/^[A-Za-z0-9]{20,128}$/', $grant ) ) {
			return new \WP_Error( 'scvx_google_bad_grant', __( 'The sign-in response was not valid. Please try again.', 'scanvexa-seo' ) );
		}

		$result = Transport::request(
			'google_broker',
			'broker_redeem',
			'POST',
			$this->broker_url() . '/redeem',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'grant' => $grant,
						'site'  => home_url(),
					)
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$body = is_array( $result['body'] ) ? $result['body'] : array();
		if ( empty( $body['refresh_token'] ) ) {
			return new \WP_Error( 'scvx_google_no_refresh', __( 'Google did not return a refresh token. Remove this app\'s earlier access in your Google Account and sign in again.', 'scanvexa-seo' ) );
		}

		Credentials::set( 'refresh_token', (string) $body['refresh_token'] );
		Credentials::set( 'auth_mode', 'broker' );
		delete_transient( self::TOKEN_CACHE );

		if ( ! empty( $body['access_token'] ) ) {
			set_transient( self::TOKEN_CACHE, (string) $body['access_token'], max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 60 ) );
		}

		return true;
	}

	/**
	 * @return string|\WP_Error
	 */
	private function broker_access_token( string $refresh ) {
		if ( ! $this->broker_available() ) {
			return new \WP_Error( 'scvx_google_no_broker', __( 'The Google sign-in service is not configured.', 'scanvexa-seo' ) );
		}

		$result = Transport::request(
			'google_broker',
			'broker_refresh',
			'POST',
			$this->broker_url() . '/refresh',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'refresh_token' => $refresh,
						'site'          => home_url(),
					)
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$body = is_array( $result['body'] ) ? $result['body'] : array();
		if ( empty( $body['access_token'] ) ) {
			return new \WP_Error( 'scvx_google_token_failed', __( 'Could not refresh the Google connection. Try signing in again.', 'scanvexa-seo' ) );
		}

		set_transient( self::TOKEN_CACHE, (string) $body['access_token'], max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 60 ) );

		return (string) $body['access_token'];
	}

	/**
	 * One-click link that starts the Google sign-in (nonce included). Opening it
	 * turns Google integrations on, then sends the admin straight to Google.
	 */
	public function connect_url( string $return = '' ): string {
		return $this->with_return( wp_nonce_url( admin_url( 'admin-post.php?action=scvx_google_connect' ), 'scvx_settings' ), $return );
	}

	/**
	 * Clicking Connect is the admin's decision to use Google, so switch the master toggle on.
	 */
	public function ensure_enabled(): void {
		if ( Credentials::enabled() ) {
			return;
		}

		$stored           = get_option( \Scvx\Admin\Settings::OPTION, array() );
		$stored           = is_array( $stored ) ? $stored : array();
		$stored['google'] = array_replace( \Scvx\Admin\Settings::defaults()['google'], is_array( $stored['google'] ?? null ) ? $stored['google'] : array(), array( 'enabled' => true ) );
		update_option( \Scvx\Admin\Settings::OPTION, $stored );
	}

	/**
	 * Direct links into Google Cloud Console for the one-time setup.
	 *
	 * @return array<string,string> label => URL
	 */
	public static function console_links(): array {
		return array(
			__( 'Create OAuth client (Credentials)', 'scanvexa-seo' )   => 'https://console.cloud.google.com/apis/credentials',
			__( 'OAuth consent screen', 'scanvexa-seo' )                => 'https://console.cloud.google.com/apis/credentials/consent',
			__( 'Enable Search Console API', 'scanvexa-seo' )           => 'https://console.cloud.google.com/apis/library/searchconsole.googleapis.com',
			__( 'Enable Analytics Data API', 'scanvexa-seo' )           => 'https://console.cloud.google.com/apis/library/analyticsdata.googleapis.com',
			__( 'Enable Analytics Admin API', 'scanvexa-seo' )          => 'https://console.cloud.google.com/apis/library/analyticsadmin.googleapis.com',
			__( 'Enable PageSpeed Insights API', 'scanvexa-seo' )       => 'https://console.cloud.google.com/apis/library/pagespeedonline.googleapis.com',
		);
	}

	public function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=scvx_google_callback' );
	}

	// -----------------------------------------------------------------
	// Tokens.
	// -----------------------------------------------------------------

	/**
	 * A valid access token, refreshed when the cached one has expired.
	 *
	 * @return string|\WP_Error
	 */
	public function access_token() {
		if ( ! Credentials::enabled() ) {
			return new \WP_Error( 'scvx_google_disabled', __( 'Google integrations are switched off in Settings → Google.', 'scanvexa-seo' ) );
		}

		$cached = get_transient( self::TOKEN_CACHE );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$refresh = Credentials::get( 'refresh_token' );
		if ( '' === $refresh ) {
			return new \WP_Error( 'scvx_google_not_connected', __( 'Google is not connected.', 'scanvexa-seo' ) );
		}

		if ( 'broker' === Credentials::get( 'auth_mode' ) ) {
			return $this->broker_access_token( $refresh );
		}

		$result = Transport::request(
			'google_oauth',
			'oauth_token',
			'POST',
			self::TOKEN_ENDPOINT,
			array(
				'body' => array(
					'client_id'     => Credentials::get( 'client_id' ),
					'client_secret' => Credentials::get( 'client_secret' ),
					'refresh_token' => $refresh,
					'grant_type'    => 'refresh_token',
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$body = is_array( $result['body'] ) ? $result['body'] : array();
		if ( empty( $body['access_token'] ) ) {
			return new \WP_Error( 'scvx_google_token_failed', __( 'Could not refresh the Google connection. Try reconnecting.', 'scanvexa-seo' ) );
		}

		set_transient( self::TOKEN_CACHE, (string) $body['access_token'], max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 60 ) );

		return (string) $body['access_token'];
	}

	// -----------------------------------------------------------------
	// Filters used by add-ons.
	// -----------------------------------------------------------------

	/**
	 * @param mixed $connected
	 */
	public function filter_connected( $connected ): bool {
		return (bool) $connected || ( Credentials::enabled() && Credentials::is_connected() );
	}

	/**
	 * @param mixed  $token   Token already supplied by someone else (kept if non-empty).
	 * @param string $service 'search_console' | 'analytics'.
	 *
	 * @return string|\WP_Error|null
	 */
	public function filter_access_token( $token, $service = '' ) {
		if ( ( is_string( $token ) && '' !== $token ) || ! Credentials::enabled() || ! Credentials::is_connected() ) {
			return $token;
		}

		return $this->access_token();
	}

	/**
	 * @param string $default Site URL the add-on would use by default.
	 */
	public function filter_sc_property( $default ): string {
		$property = Credentials::settings()['sc_property'];

		return '' !== $property ? $property : (string) $default;
	}

	// -----------------------------------------------------------------
	// Admin-post handlers.
	// -----------------------------------------------------------------

	private function guard(): void {
		if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'scvx_settings' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), 403 );
		}

		$capabilities = Plugin::instance()->get( 'capabilities' );
		if ( ! $capabilities || ! $capabilities->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), 403 );
		}
	}

	private function redirect_back( string $status, string $message = '' ): void {
		$return = get_transient( self::RETURN_KEY );
		delete_transient( self::RETURN_KEY );
		$home   = 'dashboard' === $return;

		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'page'    => $home ? \Scvx\Admin\Menu::DASHBOARD_SLUG : 'scanvexa-seo-settings',
						'tab'     => $home ? '' : 'google',
						'status'  => $status,
						'message' => $message ? rawurlencode( $message ) : '',
					)
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Save the OAuth client and PageSpeed key. A blank secret field keeps the stored value.
	 */
	public function handle_save(): void {
		$this->guard();

		Credentials::set( 'client_id', isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().

		foreach ( array( 'client_secret', 'api_key' ) as $field ) {
			$value = isset( $_POST[ $field ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( '' !== $value ) {
				Credentials::set( $field, $value );
			}
		}

		if ( ! empty( $_POST['clear_api_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			Credentials::set( 'api_key', '' );
		}

		$this->redirect_back( 'saved' );
	}

	public function handle_connect(): void {
		$this->guard();

		if ( ! Credentials::has_oauth_client() ) {
			$this->redirect_back( 'error', __( 'Add your Google OAuth Client ID and Secret first.', 'scanvexa-seo' ) );
		}

		$this->ensure_enabled();
		$this->remember_return();

		$state = wp_generate_password( 32, false );
		set_transient( self::STATE_KEY, $state, 10 * MINUTE_IN_SECONDS );

		wp_redirect( // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google's authorization endpoint (fixed constant) is external by design.
			add_query_arg(
				array(
					'client_id'     => Credentials::get( 'client_id' ),
					'redirect_uri'  => $this->redirect_uri(),
					'response_type' => 'code',
					'scope'         => implode( ' ', self::SCOPES ),
					'access_type'   => 'offline',
					'prompt'        => 'consent',
					'state'         => $state,
				),
				self::AUTH_ENDPOINT
			)
		);
		exit;
	}

	public function handle_callback(): void {
		$capabilities = Plugin::instance()->get( 'capabilities' );
		if ( ! $capabilities || ! $capabilities->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), 403 );
		}

		$state    = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth state is verified below.
		$expected = get_transient( self::STATE_KEY );
		delete_transient( self::STATE_KEY );

		if ( '' === $state || ! is_string( $expected ) || ! hash_equals( $expected, $state ) ) {
			$this->redirect_back( 'error', __( 'The connection request expired or was invalid. Please try again.', 'scanvexa-seo' ) );
		}

		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $code ) {
			$this->redirect_back( 'error', __( 'Google did not return an authorization code.', 'scanvexa-seo' ) );
		}

		$result = $this->exchange_code( $code );
		if ( is_wp_error( $result ) ) {
			$this->redirect_back( 'error', $result->get_error_message() );
		}

		$this->redirect_back( 'connected' );
	}

	/**
	 * @return true|\WP_Error
	 */
	public function exchange_code( string $code ) {
		$result = Transport::request(
			'google_oauth',
			'oauth_token',
			'POST',
			self::TOKEN_ENDPOINT,
			array(
				'body' => array(
					'client_id'     => Credentials::get( 'client_id' ),
					'client_secret' => Credentials::get( 'client_secret' ),
					'code'          => $code,
					'redirect_uri'  => $this->redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$body = is_array( $result['body'] ) ? $result['body'] : array();
		if ( empty( $body['refresh_token'] ) ) {
			return new \WP_Error( 'scvx_google_no_refresh', __( 'Google did not return a refresh token. Remove this app\'s earlier access in your Google Account and connect again.', 'scanvexa-seo' ) );
		}

		Credentials::set( 'refresh_token', (string) $body['refresh_token'] );
		delete_transient( self::TOKEN_CACHE );

		return true;
	}

	public function handle_disconnect(): void {
		$this->guard();
		Credentials::clear_tokens();
		$this->redirect_back( 'disconnected' );
	}
}
