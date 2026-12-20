<?php
/**
 * "Sign in with Google" through the hosted broker: the broker's flow steps, the
 * site-side connection, and the two wired together over a fake network.
 */

use Scvx\DataSharing\Inventory;
use Scvx\DataSharing\Logger;
use Scvx\Google\Connection;
use Scvx\Google\Credentials;
use Scvx\Google\Transport;

if ( ! defined( 'SCVX_BROKER_CLIENT_ID' ) ) {
	define( 'SCVX_BROKER_CLIENT_ID', 'broker-client-id.apps.googleusercontent.com' );
	define( 'SCVX_BROKER_CLIENT_SECRET', 'broker-client-secret-ZZZ' );
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {}
}
require_once SCVX_DIR . 'docs/google-auth-broker/scanvexa-google-broker.php';

foreach ( array(
	'wp_remote_retrieve_response_code' => function ( $r ) {
		return $r['response']['code'] ?? 0;
	},
	'wp_remote_retrieve_body'          => function ( $r ) {
		return $r['body'] ?? '';
	},
	'add_query_arg'                    => function ( $args, $url = '' ) {
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
	},
	'wp_nonce_url'                     => function ( $url, $action ) {
		return $url . '&_wpnonce=nonce123';
	},
	'admin_url'                        => function ( $p = '' ) {
		return 'http://example.test/wp-admin/' . $p;
	},
) as $name => $fn ) {
	if ( ! function_exists( $name ) ) {
		eval( 'function ' . $name . '(...$a) { return ( $GLOBALS["scvx_gb_fn"]["' . $name . '"] )( ...$a ); }' );
	}
	$GLOBALS['scvx_gb_fn'][ $name ] = $GLOBALS['scvx_gb_fn'][ $name ] ?? $fn;
}

const SCVX_GB_SITE     = 'http://example.test';
const SCVX_GB_RETURN   = 'https://shop.example.com/wp-admin/admin-post.php?action=scvx_google_broker_callback';
const SCVX_GB_BROKER   = 'https://broker.example.net/wp-json/scvx-broker/v1';

function scvx_gb_json( array $body, int $code = 200 ): array {
	return array( 'response' => array( 'code' => $code ), 'body' => json_encode( $body ) );
}

/** Fake Google token endpoint used by the broker. */
function scvx_gb_google( string $url, array $args ) {
	$body = $args['body'];
	if ( 'authorization_code' === ( $body['grant_type'] ?? '' ) ) {
		return 'good-code' === $body['code']
			? scvx_gb_json( array( 'access_token' => 'g-access-1', 'refresh_token' => 'g-refresh-SECRET', 'expires_in' => 3600 ) )
			: scvx_gb_json( array( 'error' => 'invalid_grant' ), 400 );
	}
	if ( 'refresh_token' === ( $body['grant_type'] ?? '' ) ) {
		return 'g-refresh-SECRET' === $body['refresh_token'] && 'broker-client-secret-ZZZ' === $body['client_secret']
			? scvx_gb_json( array( 'access_token' => 'g-access-2', 'expires_in' => 1800 ) )
			: scvx_gb_json( array( 'error' => 'invalid_grant' ), 400 );
	}
	return scvx_gb_json( array(), 400 );
}

/** Site -> broker over a fake network, calling the broker code directly. */
function scvx_gb_site_setup( bool $with_broker = true ): void {
	scvx_reset_options();
	$GLOBALS['scvx_filters']['scvx/google_broker_url'] = array();
	$GLOBALS['scvx_gb_calls'] = array();
	if ( $with_broker ) {
		add_filter( 'scvx/google_broker_url', fn() => SCVX_GB_BROKER . '/' );
	}
	update_option( 'scvx_settings', array( 'google' => array( 'enabled' => true ) ) );
	Scvx_Google_Broker::$http = 'scvx_gb_google';
	Transport::$override      = function ( $method, $url, $args ) {
		$GLOBALS['scvx_gb_calls'][] = array( $method, $url, $args );
		$in = json_decode( $args['body'] ?? '{}', true );
		if ( substr( $url, -7 ) === '/redeem' ) {
			$r = Scvx_Google_Broker::redeem( (string) ( $in['grant'] ?? '' ), (string) ( $in['site'] ?? '' ) );
		} elseif ( substr( $url, -8 ) === '/refresh' ) {
			$r = Scvx_Google_Broker::refresh( (string) ( $in['refresh_token'] ?? '' ) );
		} else {
			return scvx_gb_json( array(), 404 );
		}
		return is_wp_error( $r ) ? scvx_gb_json( array( 'error' => 'denied' ), 400 ) : scvx_gb_json( $r );
	};
}

/** Run the browser leg: begin -> (Google) -> finish; returns the grant from the final return URL. */
function scvx_gb_grant(): string {
	$auth = Scvx_Google_Broker::begin( 'https://shop.example.com', SCVX_GB_RETURN, str_repeat( 'a', 32 ), 'search_console,analytics', SCVX_GB_BROKER . '/callback' );
	parse_str( (string) wp_parse_url( $auth, PHP_URL_QUERY ), $q );
	$back = Scvx_Google_Broker::finish( $q['state'], 'good-code', SCVX_GB_BROKER . '/callback' );
	parse_str( (string) wp_parse_url( $back, PHP_URL_QUERY ), $b );
	return (string) ( $b['grant'] ?? '' );
}

scvx_test(
	'Broker: the return URL must be the same site\'s Scanvexa callback (no open redirect)',
	function () {
		$site = 'https://shop.example.com';
		assert_true( Scvx_Google_Broker::valid_return( $site, SCVX_GB_RETURN ) );
		assert_true( Scvx_Google_Broker::valid_return( 'https://shop.example.com', 'https://SHOP.example.com/blog/wp-admin/admin-post.php?action=scvx_google_broker_callback' ), 'subdirectory install, host case-insensitive' );
		assert_true( Scvx_Google_Broker::valid_return( 'http://localhost', 'http://localhost/wp-admin/admin-post.php?action=scvx_google_broker_callback' ), 'localhost may use http' );

		foreach ( array(
			'other host'      => 'https://evil.test/wp-admin/admin-post.php?action=scvx_google_broker_callback',
			'wrong action'    => 'https://shop.example.com/wp-admin/admin-post.php?action=something_else',
			'wrong path'      => 'https://shop.example.com/steal.php?action=scvx_google_broker_callback',
			'userinfo'        => 'https://x:y@shop.example.com/wp-admin/admin-post.php?action=scvx_google_broker_callback',
			'http non-local'  => 'http://shop.example.com/wp-admin/admin-post.php?action=scvx_google_broker_callback',
			'javascript'      => 'javascript:alert(1)',
			'empty'           => '',
		) as $why => $bad ) {
			assert_true( ! Scvx_Google_Broker::valid_return( $site, $bad ), "rejects {$why}" );
		}

		assert_same( array( 'https://www.googleapis.com/auth/webmasters.readonly' ), Scvx_Google_Broker::scopes_for( 'search_console, nope,search_console' ) );
		assert_same( array(), Scvx_Google_Broker::scopes_for( 'gmail.send,drive' ), 'unknown scopes are never requested' );
	}
);

scvx_test(
	'Broker: begin builds the Google URL with the broker client; bad requests are refused',
	function () {
		scvx_reset_options();
		$url = Scvx_Google_Broker::begin( 'https://shop.example.com', SCVX_GB_RETURN, str_repeat( 'a', 32 ), 'search_console,analytics', SCVX_GB_BROKER . '/callback' );
		assert_contains( 'https://accounts.google.com/o/oauth2/v2/auth?', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		assert_same( SCVX_BROKER_CLIENT_ID, $q['client_id'] );
		assert_same( 'offline', $q['access_type'] );
		assert_same( 'consent', $q['prompt'] );
		assert_same( SCVX_GB_BROKER . '/callback', $q['redirect_uri'] );
		assert_contains( 'webmasters.readonly', $q['scope'] );
		assert_contains( 'analytics.readonly', $q['scope'] );
		assert_true( false === strpos( $url, 'broker-client-secret' ), 'secret never in the browser URL' );
		assert_true( false === strpos( $url, str_repeat( 'a', 32 ) ), 'the site\'s own state is not exposed to Google' );

		foreach ( array(
			array( 'https://shop.example.com', 'https://evil.test/wp-admin/admin-post.php?action=scvx_google_broker_callback', str_repeat( 'a', 32 ), 'search_console' ),
			array( 'https://shop.example.com', SCVX_GB_RETURN, 'short', 'search_console' ),
			array( 'https://shop.example.com', SCVX_GB_RETURN, str_repeat( 'a', 32 ), 'drive' ),
		) as $args ) {
			assert_true( is_wp_error( Scvx_Google_Broker::begin( $args[0], $args[1], $args[2], $args[3], SCVX_GB_BROKER . '/callback' ) ) );
		}
	}
);

scvx_test(
	'Broker: Google\'s code is exchanged once, tokens are parked behind a one-time grant, and the browser only carries the grant',
	function () {
		scvx_reset_options();
		Scvx_Google_Broker::$http = 'scvx_gb_google';

		$auth = Scvx_Google_Broker::begin( 'https://shop.example.com', SCVX_GB_RETURN, str_repeat( 'b', 32 ), 'search_console', SCVX_GB_BROKER . '/callback' );
		parse_str( (string) wp_parse_url( $auth, PHP_URL_QUERY ), $q );

		$back = Scvx_Google_Broker::finish( $q['state'], 'good-code', SCVX_GB_BROKER . '/callback' );
		assert_true( 0 === strpos( $back, SCVX_GB_RETURN ), 'returns to the site\'s callback' );
		parse_str( (string) wp_parse_url( $back, PHP_URL_QUERY ), $b );
		assert_same( str_repeat( 'b', 32 ), $b['state'], 'the site\'s own state is echoed back for CSRF checking' );
		assert_true( 1 === preg_match( '/^[a-f0-9]{40}$/', $b['grant'] ) );
		assert_true( false === strpos( $back, 'g-refresh-SECRET' ) && false === strpos( $back, 'g-access-1' ), 'no token in the redirect' );

		assert_same( '', Scvx_Google_Broker::finish( $q['state'], 'good-code', SCVX_GB_BROKER . '/callback' ), 'the state is single use' );
		assert_same( '', Scvx_Google_Broker::finish( 'unknown', 'x', 'y' ), 'unknown state has nowhere to redirect' );

		// Denied / failed exchange comes back as an error on the site's return URL, with no grant.
		$auth = Scvx_Google_Broker::begin( 'https://shop.example.com', SCVX_GB_RETURN, str_repeat( 'c', 32 ), 'search_console', SCVX_GB_BROKER . '/callback' );
		parse_str( (string) wp_parse_url( $auth, PHP_URL_QUERY ), $q );
		$back = Scvx_Google_Broker::finish( $q['state'], 'bad-code', SCVX_GB_BROKER . '/callback' );
		assert_contains( 'error=no_refresh', $back );
		assert_true( false === strpos( $back, 'grant=' ) );
	}
);

scvx_test(
	'Broker: a grant redeems once, only for the site that asked, and refresh needs a valid token',
	function () {
		scvx_reset_options();
		Scvx_Google_Broker::$http = 'scvx_gb_google';

		$grant = scvx_gb_grant();
		$r     = Scvx_Google_Broker::redeem( $grant, 'https://shop.example.com' );
		assert_same( 'g-refresh-SECRET', $r['refresh_token'] );
		assert_true( is_wp_error( Scvx_Google_Broker::redeem( $grant, 'https://shop.example.com' ) ), 'second redemption fails' );

		$grant = scvx_gb_grant();
		assert_true( is_wp_error( Scvx_Google_Broker::redeem( $grant, 'https://evil.example.org' ) ), 'wrong site' );
		assert_true( is_wp_error( Scvx_Google_Broker::redeem( $grant, 'https://shop.example.com' ) ), 'and the grant is burned by the failed attempt' );
		assert_true( is_wp_error( Scvx_Google_Broker::redeem( 'not-a-grant', 'https://shop.example.com' ) ) );

		assert_same( array( 'access_token' => 'g-access-2', 'expires_in' => 1800 ), Scvx_Google_Broker::refresh( 'g-refresh-SECRET' ) );
		assert_true( is_wp_error( Scvx_Google_Broker::refresh( 'wrong' ) ) );
		assert_true( is_wp_error( Scvx_Google_Broker::refresh( '' ) ) );
	}
);

scvx_test(
	'Site broker config: https required (http only on localhost); inventory and log know the broker only when configured',
	function () {
		$check = function ( string $url ): string {
			scvx_reset_options();
			$GLOBALS['scvx_filters']['scvx/google_broker_url'] = array();
			add_filter( 'scvx/google_broker_url', fn() => $url );
			return ( new Connection() )->broker_url();
		};
		assert_same( SCVX_GB_BROKER, $check( SCVX_GB_BROKER . '/' ) );
		assert_same( 'http://localhost/wp-json/scvx-broker/v1', $check( 'http://localhost/wp-json/scvx-broker/v1' ) );
		foreach ( array( '', 'http://broker.example.net/v1', 'javascript:alert(1)', 'not a url', 'ftp://broker.example.net/v1' ) as $bad ) {
			assert_same( '', $check( $bad ), "rejects '{$bad}'" );
		}

		scvx_gb_site_setup( false );
		assert_true( ! isset( Inventory::destinations()['google_broker'] ), 'not declared when unconfigured' );
		assert_true( ! ( new Connection() )->broker_available() );

		scvx_gb_site_setup( true );
		$d = Inventory::destinations()['google_broker'];
		assert_same( 'broker.example.net', $d['host'] );
		assert_contains( 'site address', $d['credentials'] );
		assert_true( null !== Logger::sanitize( array( 'destination' => 'google_broker', 'purpose' => 'broker_redeem' ) ) );
	}
);

scvx_test(
	'Sign in with Google end to end: redeem stores the token encrypted, later access tokens come from the broker, and the log holds no secrets',
	function () {
		scvx_gb_site_setup();
		$conn = new Connection();

		assert_contains( 'scvx_google_broker_connect', $conn->broker_connect_url() ) ;
		assert_same( 'http://example.test/wp-admin/admin-post.php?action=scvx_google_broker_callback', $conn->broker_callback_url() );

		// Bad / malformed grants never reach the network.
		assert_same( 'scvx_google_bad_grant', $conn->redeem_grant( 'short' )->get_error_code() );
		assert_same( array(), $GLOBALS['scvx_gb_calls'] );

		// The broker thinks this grant belongs to the site's own home URL.
		$auth = Scvx_Google_Broker::begin( SCVX_GB_SITE, 'https://example.test/wp-admin/admin-post.php?action=scvx_google_broker_callback', str_repeat( 'd', 32 ), 'search_console,analytics', SCVX_GB_BROKER . '/callback' );
		assert_true( is_string( $auth ), 'begin returned a URL: ' . ( is_wp_error( $auth ) ? 'WP_Error' : '' ) );
		parse_str( (string) wp_parse_url( $auth, PHP_URL_QUERY ), $q );
		parse_str( (string) wp_parse_url( Scvx_Google_Broker::finish( $q['state'], 'good-code', SCVX_GB_BROKER . '/callback' ), PHP_URL_QUERY ), $b );

		$redeemed = $conn->redeem_grant( $b['grant'] ?? '' );
		assert_true( true === $redeemed, 'redeem_grant: ' . ( is_wp_error( $redeemed ) ? $redeemed->get_error_code() . ' ' . $redeemed->get_error_message() : 'ok' ) );
		assert_true( Credentials::is_connected() );
		assert_same( 'broker', Credentials::get( 'auth_mode' ) );
		assert_same( 'g-refresh-SECRET', Credentials::get( 'refresh_token' ) );
		assert_true( false === strpos( json_encode( get_option( Credentials::OPTION ) ), 'g-refresh-SECRET' ), 'refresh token encrypted at rest' );
		assert_same( 'g-access-1', get_transient( 'scvx_google_access_token' ), 'the access token that came with the grant is cached' );
		assert_same( 'g-access-1', $conn->access_token() );

		// Cache expires -> the broker is asked for a fresh one (Google is never contacted directly).
		delete_transient( 'scvx_google_access_token' );
		$GLOBALS['scvx_gb_calls'] = array();
		assert_same( 'g-access-2', $conn->access_token() );
		assert_same( 1, count( $GLOBALS['scvx_gb_calls'] ) );
		assert_same( SCVX_GB_BROKER . '/refresh', $GLOBALS['scvx_gb_calls'][0][1] );
		assert_same( 'g-access-2', $conn->access_token(), 'cached again' );
		assert_same( 1, count( $GLOBALS['scvx_gb_calls'] ) );

		$dump = json_encode( get_option( Logger::OPTION ) );
		foreach ( array( 'g-refresh-SECRET', 'g-access', 'broker-client-secret', $b['grant'], 'example.test', 'good-code' ) as $secret ) {
			assert_true( false === strpos( $dump, $secret ), "log must not contain {$secret}" );
		}
		$purposes = array_column( Logger::entries(), 'purpose' );
		assert_true( in_array( 'broker_redeem', $purposes, true ) && in_array( 'broker_refresh', $purposes, true ) );
		assert_same( 'google_broker', Logger::entries()[0]['destination'] );

		// Add-ons (Pro) get the same token through the shared filter.
		assert_same( 'g-access-2', $conn->filter_access_token( null, 'search_console' ) );

		// Disconnecting forgets the mode as well as the token.
		Credentials::clear_tokens();
		assert_same( '', Credentials::get( 'auth_mode' ) );
		assert_true( ! Credentials::is_connected() );
	}
);

scvx_test(
	'Broker mode: a failed redeem stores nothing; if the broker is later unconfigured the connection reports it instead of guessing',
	function () {
		scvx_gb_site_setup();
		$conn = new Connection();

		$r = $conn->redeem_grant( str_repeat( 'f', 40 ) );
		assert_true( is_wp_error( $r ) );
		assert_true( ! Credentials::is_connected() && '' === Credentials::get( 'auth_mode' ), 'nothing stored on failure' );

		Credentials::set( 'refresh_token', 'g-refresh-SECRET' );
		Credentials::set( 'auth_mode', 'broker' );
		delete_transient( 'scvx_google_access_token' );
		$GLOBALS['scvx_filters']['scvx/google_broker_url'] = array();
		assert_same( 'scvx_google_no_broker', ( new Connection() )->access_token()->get_error_code() );

		// Own-client mode is unaffected by the broker.
		Credentials::set( 'auth_mode', '' );
		Credentials::set( 'client_id', 'own-id' );
		Credentials::set( 'client_secret', 'own-secret' );
		Transport::$override = fn( $m, $u, $a ) => scvx_gb_json( array( 'access_token' => 'own-access', 'expires_in' => 3600 ) );
		assert_same( 'own-access', ( new Connection() )->access_token() );
		Transport::$override      = null;
		Scvx_Google_Broker::$http = null;
	}
);
