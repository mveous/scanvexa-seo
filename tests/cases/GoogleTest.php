<?php
/**
 * Google integrations (OAuth, Search Console, Analytics 4, PageSpeed) against
 * a fake network. Checks the master switch, token handling, parsing, insight
 * thresholds, and that secrets, tokens and identifiers never reach the log.
 */

use Scvx\Admin\Settings;
use Scvx\DataSharing\Inventory;
use Scvx\DataSharing\Logger;
use Scvx\Google\Analytics;
use Scvx\Google\Connection;
use Scvx\Google\Credentials;
use Scvx\Google\GoogleData;
use Scvx\Google\Insights;
use Scvx\Google\PageSpeed;
use Scvx\Google\SearchConsole;
use Scvx\Google\Transport;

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
	'trailingslashit'                  => function ( $s ) {
		return rtrim( (string) $s, '/' ) . '/';
	},
) as $name => $fn ) {
	if ( ! function_exists( $name ) ) {
		eval( 'function ' . $name . '(...$a) { return ( $GLOBALS["scvx_g_fn"]["' . $name . '"] )( ...$a ); }' );
	}
	$GLOBALS['scvx_g_fn'][ $name ] = $GLOBALS['scvx_g_fn'][ $name ] ?? $fn;
}

const SCVX_G_SECRET   = 'client-secret-XYZ';
const SCVX_G_REFRESH  = 'refresh-token-ABC';
const SCVX_G_ACCESS   = 'access-token-123';
const SCVX_G_APIKEY   = 'AIza-api-key-999';
const SCVX_G_PROPERTY = 'https://example.test/';

/**
 * @param array<string,mixed> $google Settings 'google' overrides.
 * @param callable|null       $handler fn( $method, $url, $args ): array|WP_Error ; default 200 {}.
 */
function scvx_g_setup( array $google = array(), bool $connected = true, ?callable $handler = null ): void {
	scvx_reset_options();
	$GLOBALS['scvx_g_calls'] = array();
	$GLOBALS['scvx_posts']   = array();
	update_option( Settings::OPTION, array( 'google' => array_replace( array( 'enabled' => true, 'sc_property' => SCVX_G_PROPERTY, 'ga4_property' => 'properties/123456', 'pagespeed_enabled' => true ), $google ) ) );
	Credentials::set( 'client_id', 'client-id-123.apps.googleusercontent.com' );
	Credentials::set( 'client_secret', SCVX_G_SECRET );
	if ( $connected ) {
		Credentials::set( 'refresh_token', SCVX_G_REFRESH );
	}
	Transport::$override = function ( $method, $url, $args ) use ( $handler ) {
		$GLOBALS['scvx_g_calls'][] = array( $method, $url, $args );
		if ( false !== strpos( $url, 'oauth2.googleapis.com/token' ) && null === $handler ) {
			return scvx_g_json( array( 'access_token' => SCVX_G_ACCESS, 'expires_in' => 3600 ) );
		}
		return $handler ? $handler( $method, $url, $args ) : scvx_g_json( array() );
	};
}

function scvx_g_json( array $body, int $code = 200 ): array {
	return array( 'response' => array( 'code' => $code ), 'body' => json_encode( $body ) );
}

function scvx_g_log_dump(): string {
	return json_encode( get_option( Logger::OPTION ) );
}

/** Default handler serving the API shapes the clients parse. */
function scvx_g_api( $method, $url, $args ) {
	if ( false !== strpos( $url, 'oauth2.googleapis.com/token' ) ) {
		return scvx_g_json( array( 'access_token' => SCVX_G_ACCESS, 'expires_in' => 3600 ) );
	}
	if ( false !== strpos( $url, 'searchAnalytics/query' ) ) {
		$dims = json_decode( $args['body'], true )['dimensions'];
		if ( array() === $dims ) {
			return scvx_g_json( array( 'rows' => array( array( 'clicks' => 120, 'impressions' => 4000, 'ctr' => 0.03, 'position' => 9.5 ) ) ) );
		}
		if ( array( 'page' ) === $dims ) {
			return scvx_g_json( array( 'rows' => array(
				array( 'keys' => array( 'https://example.test/a/' ), 'clicks' => 80, 'impressions' => 1000, 'ctr' => 0.08, 'position' => 3.0 ),
				array( 'keys' => array( 'https://example.test/b/' ), 'clicks' => 2, 'impressions' => 900, 'ctr' => 0.002, 'position' => 6.0 ),
				array( 'keys' => array( 'https://example.test/c/' ), 'clicks' => 5, 'impressions' => 300, 'ctr' => 0.016, 'position' => 14.0 ),
			) ) );
		}
		return scvx_g_json( array( 'rows' => array( array( 'keys' => array( 'blue widgets' ), 'clicks' => 10, 'impressions' => 500, 'ctr' => 0.02, 'position' => 12.0 ) ) ) );
	}
	if ( false !== strpos( $url, 'accountSummaries' ) ) {
		return scvx_g_json( array( 'accountSummaries' => array( array( 'propertySummaries' => array( array( 'property' => 'properties/123456', 'displayName' => 'My site' ) ) ) ) ) );
	}
	if ( false !== strpos( $url, ':runReport' ) ) {
		return scvx_g_json( array( 'rows' => array(
			array( 'dimensionValues' => array( array( 'value' => '/a/' ) ), 'metricValues' => array( array( 'value' => '500' ), array( 'value' => '300' ), array( 'value' => '0.62' ) ) ),
			array( 'dimensionValues' => array( array( 'value' => '/b/' ) ), 'metricValues' => array( array( 'value' => '250' ), array( 'value' => '200' ), array( 'value' => '0.12' ) ) ),
		) ) );
	}
	if ( false !== strpos( $url, '/webmasters/v3/sites' ) ) {
		return scvx_g_json( array( 'siteEntry' => array(
			array( 'siteUrl' => 'sc-domain:example.test', 'permissionLevel' => 'siteOwner' ),
			array( 'siteUrl' => 'https://other.test/', 'permissionLevel' => 'siteOwner' ),
			array( 'siteUrl' => 'https://unverified.test/', 'permissionLevel' => 'siteUnverifiedUser' ),
		) ) );
	}
	if ( false !== strpos( $url, 'runPagespeed' ) ) {
		return scvx_g_json( array(
			'lighthouseResult' => array( 'categories' => array( 'performance' => array( 'score' => 0.87 ) ), 'audits' => array(
				'largest-contentful-paint' => array( 'numericValue' => 2100.4 ), 'cumulative-layout-shift' => array( 'numericValue' => 0.05 ), 'total-blocking-time' => array( 'numericValue' => 150 ),
			) ),
			'loadingExperience' => array( 'metrics' => array(
				'LARGEST_CONTENTFUL_PAINT_MS' => array( 'percentile' => 2300, 'category' => 'AVERAGE' ),
				'CUMULATIVE_LAYOUT_SHIFT_SCORE' => array( 'percentile' => 8, 'category' => 'FAST' ),
			) ),
		) );
	}
	return scvx_g_json( array() );
}

scvx_test(
	'Google: nothing is requested while the master switch is off, and nothing is logged',
	function () {
		scvx_g_setup( array( 'enabled' => false ), true, 'scvx_g_api' );
		$conn = new Connection();

		$r = $conn->access_token();
		assert_true( is_wp_error( $r ) && 'scvx_google_disabled' === $r->get_error_code() );
		assert_true( is_wp_error( ( new SearchConsole( $conn ) )->properties() ) );
		assert_true( is_wp_error( ( new Analytics( $conn ) )->top_pages( '2026-01-01', '2026-01-28' ) ) );
		assert_true( is_wp_error( ( new PageSpeed() )->run( 'https://example.test/' ) ) );
		assert_same( array(), $GLOBALS['scvx_g_calls'], 'no network call at all' );
		assert_same( array(), Logger::entries() );

		// Add-ons asking for a token / connection status get nothing either.
		assert_same( false, $conn->filter_connected( false ) );
		assert_same( null, $conn->filter_access_token( null, 'search_console' ) );
	}
);

scvx_test(
	'Google credentials: secrets are encrypted at rest, the client ID is readable, blank clears',
	function () {
		scvx_g_setup();
		$raw = json_encode( get_option( Credentials::OPTION ) );
		foreach ( array( SCVX_G_SECRET, SCVX_G_REFRESH ) as $secret ) {
			assert_true( false === strpos( $raw, $secret ), 'plaintext secret not stored' );
		}
		assert_contains( 'client-id-123', $raw );
		assert_same( SCVX_G_SECRET, Credentials::get( 'client_secret' ) );
		assert_same( SCVX_G_REFRESH, Credentials::get( 'refresh_token' ) );
		assert_true( Credentials::is_connected() && Credentials::has_oauth_client() );

		Credentials::set( 'api_key', SCVX_G_APIKEY );
		assert_true( false === strpos( json_encode( get_option( Credentials::OPTION ) ), SCVX_G_APIKEY ) );
		Credentials::set( 'api_key', '' );
		assert_true( ! Credentials::has( 'api_key' ) );

		Credentials::clear_tokens();
		assert_true( ! Credentials::is_connected() );
	}
);

scvx_test(
	'Google token: refreshed once and cached, errors surface Google\'s reason, and no secret or token is logged',
	function () {
		scvx_g_setup();
		$conn = new Connection();

		assert_same( SCVX_G_ACCESS, $conn->access_token() );
		assert_same( SCVX_G_ACCESS, $conn->access_token() );
		assert_same( 1, count( $GLOBALS['scvx_g_calls'] ), 'second call served from the cache' );

		list( $method, $url, $args ) = $GLOBALS['scvx_g_calls'][0];
		assert_same( 'POST', $method );
		assert_same( 'https://oauth2.googleapis.com/token', $url );
		assert_same( 'refresh_token', $args['body']['grant_type'] );
		assert_same( SCVX_G_SECRET, $args['body']['client_secret'], 'the request itself carries the secret (as OAuth requires)' );

		$dump = scvx_g_log_dump();
		foreach ( array( SCVX_G_SECRET, SCVX_G_REFRESH, SCVX_G_ACCESS, 'client-id-123' ) as $secret ) {
			assert_true( false === strpos( $dump, $secret ), "log must not contain {$secret}" );
		}
		$e = Logger::entries()[0];
		assert_same( 'google_oauth', $e['destination'] );
		assert_same( 'oauth_token', $e['purpose'] );
		assert_same( 'ok', $e['outcome'] );

		scvx_g_setup( array(), true, fn() => scvx_g_json( array( 'error' => 'invalid_grant', 'error_description' => 'Token has been revoked.' ), 400 ) );
		$r = ( new Connection() )->access_token();
		assert_true( is_wp_error( $r ) );
		assert_contains( 'revoked', $r->get_error_message() );
		assert_same( 'error', Logger::entries()[0]['outcome'] );
		assert_same( 'http_400', Logger::entries()[0]['error_code'] );

		scvx_g_setup( array(), false, 'scvx_g_api' );
		assert_same( 'scvx_google_not_connected', ( new Connection() )->access_token()->get_error_code() );
	}
);

scvx_test(
	'Google OAuth code exchange stores only the refresh token (encrypted); a response without one is an error',
	function () {
		scvx_g_setup( array(), false, fn() => scvx_g_json( array( 'access_token' => 'a', 'refresh_token' => SCVX_G_REFRESH ) ) );
		assert_true( true === ( new Connection() )->exchange_code( 'auth-code' ) );
		assert_same( SCVX_G_REFRESH, Credentials::get( 'refresh_token' ) );
		assert_same( 'authorization_code', $GLOBALS['scvx_g_calls'][0][2]['body']['grant_type'] );
		assert_same( 'auth-code', $GLOBALS['scvx_g_calls'][0][2]['body']['code'] );
		assert_true( false === strpos( scvx_g_log_dump(), 'auth-code' ) );

		scvx_g_setup( array(), false, fn() => scvx_g_json( array( 'access_token' => 'a' ) ) );
		$r = ( new Connection() )->exchange_code( 'auth-code' );
		assert_same( 'scvx_google_no_refresh', $r->get_error_code() );
		assert_true( ! Credentials::is_connected() );
	}
);

scvx_test(
	'Search Console: lists verified properties, guesses the right one, parses queries; property and token stay out of the log',
	function () {
		scvx_g_setup( array(), true, 'scvx_g_api' );
		$sc = new SearchConsole( new Connection() );

		$props = $sc->properties();
		assert_same( array( 'sc-domain:example.test', 'https://other.test/' ), array_column( $props, 'url' ), 'unverified user entries dropped' );
		assert_same( 'sc-domain:example.test', SearchConsole::guess_property( $props, 'https://www.example.test' ), 'domain property matches www host' );
		assert_same( 'https://example.test/', SearchConsole::guess_property( array( array( 'url' => 'https://example.test/', 'permission' => 'x' ), array( 'url' => 'sc-domain:example.test', 'permission' => 'x' ) ), 'https://example.test' ), 'URL prefix preferred' );
		assert_same( '', SearchConsole::guess_property( $props, 'https://nothing.test' ) );

		$rows = $sc->query( '2026-01-01', '2026-01-28', array( 'query', 'bogus' ) );
		assert_same( array( array( 'query' => 'blue widgets', 'clicks' => 10, 'impressions' => 500, 'ctr' => 0.02, 'position' => 12.0 ) ), $rows );
		$call = end( $GLOBALS['scvx_g_calls'] );
		assert_contains( 'searchAnalytics/query', $call[1] );
		assert_same( 'Bearer ' . SCVX_G_ACCESS, $call['2']['headers']['Authorization'] );
		assert_same( array( 'query' ), json_decode( $call[2]['body'], true )['dimensions'], 'unknown dimensions dropped' );

		$dump = scvx_g_log_dump();
		foreach ( array( SCVX_G_ACCESS, 'example.test', 'blue widgets', '3A' ) as $leak ) {
			assert_true( false === strpos( $dump, $leak ), "log must not contain {$leak}" );
		}
		$purposes = array_column( Logger::entries(), 'purpose' );
		assert_true( in_array( 'search_analytics', $purposes, true ) && in_array( 'list_properties', $purposes, true ) );

		scvx_g_setup( array( 'sc_property' => '' ), true, 'scvx_g_api' );
		assert_same( 'scvx_google_no_property', ( new SearchConsole( new Connection() ) )->query( 'a', 'b', array( 'page' ) )->get_error_code() );
	}
);

scvx_test(
	'Analytics 4: whole-site totals use one request without dimensions; no data gives an empty list',
	function () {
		$rows = array( array( 'metricValues' => array( array( 'value' => '1234' ), array( 'value' => '800' ), array( 'value' => '640' ), array( 'value' => '0.61' ), array( 'value' => '500' ) ) ) );
		scvx_g_setup( array(), true, static fn( $m, $url ) => false !== strpos( $url, ':runReport' ) ? array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'rows' => $rows ) ) ) : array( 'response' => array( 'code' => 200 ), 'body' => '{"access_token":"t","expires_in":3600}' ) );
		$totals = ( new Analytics( new Connection() ) )->totals( '2026-01-01', '2026-01-28' );
		assert_same( 640.0, $totals['totalUsers'] );
		assert_same( 0.61, $totals['engagementRate'] );
		assert_true( ! array_key_exists( 'dimensions', json_decode( end( $GLOBALS['scvx_g_calls'] )[2]['body'], true ) ) );

		$rows = array();
		scvx_g_setup( array(), true, static fn() => array( 'response' => array( 'code' => 200 ), 'body' => '{"access_token":"t","expires_in":3600}' ) );
		assert_same( array(), ( new Analytics( new Connection() ) )->totals( '2026-01-01', '2026-01-28' ) );
	}
);

scvx_test(
	'Search Console: an add-on can filter the search terms',
	function () {
		scvx_g_setup();
		$filters = array( array( 'filters' => array( array( 'dimension' => 'query', 'operator' => 'includingRegex', 'expression' => '^(tea)$' ) ) ) );
		( new SearchConsole( new Connection() ) )->query( '2026-01-01', '2026-01-28', array( 'query' ), 10, $filters );
		assert_same( $filters, json_decode( end( $GLOBALS['scvx_g_calls'] )[2]['body'], true )['dimensionFilterGroups'] );
		( new SearchConsole( new Connection() ) )->query( '2026-01-01', '2026-01-28', array( 'query' ), 10 );
		assert_true( ! array_key_exists( 'dimensionFilterGroups', json_decode( end( $GLOBALS['scvx_g_calls'] )[2]['body'], true ) ) );
	}
);

scvx_test(
	'Analytics 4: lists properties, parses the page report, rejects a malformed property, logs no property id',
	function () {
		scvx_g_setup( array(), true, 'scvx_g_api' );
		$ga = new Analytics( new Connection() );

		assert_same( array( array( 'id' => 'properties/123456', 'name' => 'My site' ) ), $ga->properties() );
		$rows = $ga->top_pages( '2026-01-01', '2026-01-28' );
		assert_same( array( 'path' => '/a/', 'views' => 500, 'sessions' => 300, 'engagement_rate' => 0.62 ), $rows[0] );
		assert_contains( 'properties/123456:runReport', end( $GLOBALS['scvx_g_calls'] )[1] );

		$dump = scvx_g_log_dump();
		assert_true( false === strpos( $dump, '123456' ), 'GA4 property id not logged' );
		assert_true( in_array( 'https://analyticsdata.googleapis.com/v1beta/properties/_:runReport', array_column( Logger::entries(), 'endpoint' ), true ), 'generic endpoint logged' );

		scvx_g_setup( array( 'ga4_property' => 'properties/../etc' ), true, 'scvx_g_api' );
		assert_same( 'scvx_google_no_ga4', ( new Analytics( new Connection() ) )->top_pages( 'a', 'b' )->get_error_code() );
	}
);

scvx_test(
	'PageSpeed: own-site URLs only, cached for a day, API key sent but never logged, only the URL size is recorded',
	function () {
		scvx_g_setup( array(), true, 'scvx_g_api' );
		Credentials::set( 'api_key', SCVX_G_APIKEY );
		$psi = new PageSpeed();

		$r = $psi->run( 'https://evil.test/' );
		assert_same( 'scvx_google_foreign_url', $r->get_error_code() );
		assert_same( 'scvx_google_foreign_url', $psi->run( 'javascript:alert(1)' )->get_error_code() );
		assert_same( array(), $GLOBALS['scvx_g_calls'], 'rejected before any request' );

		$r = $psi->run( 'https://example.test/page/', 'desktop' );
		assert_same( 87, $r['score'] );
		assert_same( 'desktop', $r['strategy'] );
		assert_same( 2100.4, $r['lab']['lcp_ms'] );
		assert_same( array( 'value' => 2300.0, 'rating' => 'average' ), $r['field']['lcp_ms'] );
		assert_same( array( 'value' => 0.08, 'rating' => 'fast' ), $r['field']['cls'] );
		assert_same( null, $r['field']['inp_ms'], 'missing field data is null, not 0' );
		assert_contains( 'key=' . SCVX_G_APIKEY, $GLOBALS['scvx_g_calls'][0][1], 'key is sent to Google' );
		assert_contains( 'strategy=desktop', $GLOBALS['scvx_g_calls'][0][1] );

		$psi->run( 'https://example.test/page/', 'desktop' );
		assert_same( 1, count( $GLOBALS['scvx_g_calls'] ), 'cached' );
		$psi->run( 'https://example.test/page/', 'desktop', true );
		assert_same( 2, count( $GLOBALS['scvx_g_calls'] ), 'force bypasses the cache' );

		$e = Logger::entries()[0];
		assert_same( 'google_pagespeed', $e['destination'] );
		assert_same( 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed', $e['endpoint'] );
		assert_same( array( 'page_url' => strlen( 'https://example.test/page/' ) ), $e['sent'] );
		$dump = scvx_g_log_dump();
		assert_true( false === strpos( $dump, SCVX_G_APIKEY ) && false === strpos( $dump, 'example.test' ) && false === strpos( $dump, '/page/' ), 'no key, no URL in the log' );

		scvx_g_setup( array( 'pagespeed_enabled' => false ), true, 'scvx_g_api' );
		assert_same( 'scvx_google_pagespeed_off', ( new PageSpeed() )->run( 'https://example.test/' )->get_error_code() );
	}
);

scvx_test(
	'Insights: weighted totals and the rule-of-thumb thresholds',
	function () {
		$rows = array(
			array( 'page' => 'a', 'clicks' => 80, 'impressions' => 1000, 'ctr' => 0.08, 'position' => 3.0 ),
			array( 'page' => 'b', 'clicks' => 2, 'impressions' => 900, 'ctr' => 0.002, 'position' => 6.0 ),
			array( 'page' => 'c', 'clicks' => 5, 'impressions' => 300, 'ctr' => 0.016, 'position' => 14.0 ),
			array( 'page' => 'd', 'clicks' => 1, 'impressions' => 50, 'ctr' => 0.02, 'position' => 12.0 ),
		);
		$t = Insights::totals( $rows );
		assert_same( 88, $t['clicks'] );
		assert_same( 2250, $t['impressions'] );
		assert_true( abs( $t['position'] - ( 3000 + 5400 + 4200 + 600 ) / 2250 ) < 1e-9, 'impression-weighted position' );
		assert_same( array( 'clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0 ), Insights::totals( array() ) );

		assert_same( array( 'a', 'c' ), array_column( Insights::top( $rows, 2 ), 'page' ) );
		assert_same( array( 'c' ), array_column( Insights::striking_distance( $rows ), 'page' ), 'positions 8-20 with 100+ impressions (d has too few)' );
		assert_same( array( 'b' ), array_column( Insights::low_ctr( $rows ), 'page' ), 'page one, 200+ impressions, CTR < 2%' );

		$ga = array(
			array( 'path' => '/x', 'views' => 500, 'sessions' => 1, 'engagement_rate' => 0.1 ),
			array( 'path' => '/y', 'views' => 500, 'sessions' => 1, 'engagement_rate' => 0.6 ),
			array( 'path' => '/z', 'views' => 20, 'sessions' => 1, 'engagement_rate' => 0.05 ),
		);
		assert_same( array( '/x' ), array_column( Insights::low_engagement( $ga ), 'path' ) );
	}
);

scvx_test(
	'GoogleData: refresh stores totals/top lists/insights, keeps only error codes on failure, and does nothing when disconnected',
	function () {
		scvx_g_setup( array(), true, 'scvx_g_api' );
		$data = new GoogleData( new Connection() );
		$now  = strtotime( '2026-06-30 12:00:00 UTC' );

		assert_same( array( 'start' => '2026-05-31', 'end' => '2026-06-27' ), GoogleData::window( $now ), 'window ends 3 days ago and spans 28 days' );

		$out = $data->refresh( $now );
		assert_same( array(), $out['errors'] );
		assert_same( 120, $out['search_console']['totals']['clicks'] );
		assert_same( 'blue widgets', $out['search_console']['top_queries'][0]['query'] );
		assert_same( array( 'https://example.test/c/' ), array_column( $out['search_console']['striking_pages'], 'page' ) );
		assert_same( array( 'https://example.test/b/' ), array_column( $out['search_console']['low_ctr_pages'], 'page' ) );
		assert_same( array( '/b/' ), array_column( $out['analytics']['low_engagement'], 'path' ), '250 views at 12% engagement' );
		assert_same( $out, $data->cached() );
		assert_true( false === strpos( json_encode( get_option( GoogleData::DATA_OPTION ) ), SCVX_G_ACCESS ), 'no token in cached data' );

		scvx_g_setup( array(), true, fn( $m, $u, $a ) => false !== strpos( $u, 'oauth2' ) ? scvx_g_api( $m, $u, $a ) : scvx_g_json( array( 'error' => array( 'message' => 'Quota exceeded for SECRET-DETAIL' ) ), 429 ) );
		$out = ( new GoogleData( new Connection() ) )->refresh( $now );
		assert_same( 'scvx_google_http_429', $out['errors']['search_console'] );
		assert_same( 'scvx_google_http_429', $out['errors']['analytics'] );
		assert_true( ! isset( $out['search_console'] ) );

		scvx_g_setup( array(), false, 'scvx_g_api' );
		( new GoogleData( new Connection() ) )->refresh( $now );
		assert_same( array(), $GLOBALS['scvx_g_calls'], 'not connected -> no requests' );

		scvx_g_setup( array(), true, 'scvx_g_api' );
		$lists = ( new GoogleData( new Connection() ) )->load_property_lists();
		assert_same( 2, count( $lists['sc'] ) );
		assert_same( 'properties/123456', $lists['ga4'][0]['id'] );
		assert_same( $lists['sc'], GoogleData::property_lists()['sc'] );
	}
);

scvx_test(
	'Google add-on bridge: Pro gets the shared token/connection/property only when enabled and connected, and never overrides an existing token',
	function () {
		scvx_g_setup( array(), true, 'scvx_g_api' );
		$conn = new Connection();

		assert_true( true === $conn->filter_connected( false ) );
		assert_same( SCVX_G_ACCESS, $conn->filter_access_token( null, 'search_console' ) );
		assert_same( 'pro-token', $conn->filter_access_token( 'pro-token', 'search_console' ), 'an existing token is kept' );
		assert_same( SCVX_G_PROPERTY, $conn->filter_sc_property( 'https://default.test/' ) );

		scvx_g_setup( array( 'sc_property' => '' ), true, 'scvx_g_api' );
		assert_same( 'https://default.test/', ( new Connection() )->filter_sc_property( 'https://default.test/' ), 'falls back to the add-on default' );

		scvx_g_setup( array(), false, 'scvx_g_api' );
		assert_same( false, ( new Connection() )->filter_connected( false ) );
		assert_same( null, ( new Connection() )->filter_access_token( null, 'search_console' ) );
	}
);

scvx_test(
	'Google settings and inventory: only valid property formats are saved; every Google destination is declared and loggable',
	function () {
		scvx_reset_options();
		$m = new ReflectionMethod( Settings::class, 'sanitize_google' );
		$m->setAccessible( true );
		$clean = fn( array $raw ) => $m->invoke( new Settings(), $raw );

		$c = $clean( array( 'enabled' => '1', 'sc_property' => 'sc-domain:example.com', 'ga4_property' => 'properties/42' ) );
		assert_same( array( true, 'sc-domain:example.com', 'properties/42', false ), array( $c['enabled'], $c['sc_property'], $c['ga4_property'], $c['pagespeed_enabled'] ) );
		assert_same( 'https://example.com/', $clean( array( 'sc_property' => 'https://example.com/' ) )['sc_property'] );
		foreach ( array( 'example.com', 'javascript:alert(1)', 'https://example.com', "sc-domain:bad domain" ) as $bad ) {
			assert_same( '', $clean( array( 'sc_property' => $bad ) )['sc_property'], "rejects {$bad}" );
		}
		assert_same( '', $clean( array( 'ga4_property' => 'properties/abc' ) )['ga4_property'] );
		assert_same( false, $clean( array() )['enabled'], 'off unless ticked' );
		assert_same( false, Settings::defaults()['google']['enabled'], 'off by default' );

		$dest = Inventory::destinations();
		foreach ( array( 'google_oauth', 'google_sc', 'google_ga4', 'google_pagespeed' ) as $id ) {
			assert_true( isset( $dest[ $id ] ) && '' !== $dest[ $id ]['trigger'] && '' !== $dest[ $id ]['credentials'], "{$id} declared with trigger and credentials" );
			assert_true( null !== Logger::sanitize( array( 'destination' => $id, 'purpose' => 'x' ) ), "{$id} accepted by the log" );
		}
		assert_same( array( 'page_url' ), $dest['google_pagespeed']['data_types'], 'PageSpeed is the only Google call that sends site data' );
		foreach ( array( 'google_oauth', 'google_sc', 'google_ga4' ) as $id ) {
			assert_same( array(), $dest[ $id ]['data_types'] );
		}
		Transport::$override = null;
	}
);

scvx_test(
	'Google direct link: connect URL carries the nonce, clicking Connect turns integrations on, and console deep links are fixed Google URLs',
	function () {
		if ( ! function_exists( 'wp_nonce_url' ) ) {
			eval( 'function wp_nonce_url( $url, $action ) { return $url . "&_wpnonce=nonce123"; }' );
		}
		if ( ! function_exists( 'admin_url' ) ) {
			eval( 'function admin_url( $p = "" ) { return "http://example.test/wp-admin/" . $p; }' );
		}
		scvx_g_setup( array( 'enabled' => false ), false, 'scvx_g_api' );
		$conn = new Connection();

		$url = $conn->connect_url();
		assert_contains( 'admin-post.php?action=scvx_google_connect', $url );
		assert_contains( '_wpnonce=', $url );

		assert_same( false, Credentials::enabled() );
		$conn->ensure_enabled();
		assert_same( true, Credentials::enabled(), 'Connect click turns the master switch on' );
		assert_same( SCVX_G_PROPERTY, Credentials::settings()['sc_property'], 'other Google settings untouched' );
		$conn->ensure_enabled();
		assert_same( true, Credentials::enabled() );

		foreach ( Connection::console_links() as $link ) {
			assert_true( 0 === strpos( $link, 'https://console.cloud.google.com/apis/' ), 'only Google Cloud Console links' );
		}
		Transport::$override = null;
	}
);
