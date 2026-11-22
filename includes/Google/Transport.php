<?php
/**
 * The only place Scanvexa SEO talks to Google. Every request:
 *  - is refused unless the admin switched Google integrations on,
 *  - is recorded in the data-sharing log (destination, endpoint without query
 *    string, purpose, status, size of any site data sent) and nothing else.
 *
 * Tokens, API keys, client secrets, response bodies and property IDs are never
 * logged. Tests replace the network with Transport::$override.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

use Scvx\DataSharing\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Transport {

	/** @var (callable(string,string,array<string,mixed>):mixed)|null Test hook: ( $method, $url, $args ) => WP-style response or WP_Error. */
	public static $override = null;

	/**
	 * Endpoint as it is logged: no query string, and the Search Console property
	 * and GA4 property id in the path are replaced by "_", so the log never
	 * carries site or account identifiers.
	 */
	public static function log_endpoint( string $url ): string {
		$url = (string) preg_replace( '#(/sites/)[^/?]+#', '$1_', $url );

		return (string) preg_replace( '#(/properties/)[^/:?]+#', '$1_', $url );
	}

	/**
	 * @param string              $destination Inventory id: google_oauth|google_sc|google_ga4|google_pagespeed.
	 * @param string              $purpose     Purpose slug for the log.
	 * @param array<string,mixed> $args        wp_remote_request() args.
	 * @param int                 $site_data_chars Characters of site data (e.g. a page URL) in the request, for the log.
	 *
	 * @return array{code:int,body:mixed}|\WP_Error
	 */
	public static function request( string $destination, string $purpose, string $method, string $url, array $args = array(), int $site_data_chars = 0 ) {
		if ( ! Credentials::enabled() ) {
			return new \WP_Error( 'scvx_google_disabled', __( 'Google integrations are switched off in Settings → Google.', 'scanvexa-seo' ) );
		}

		$args = array_merge(
			array(
				'timeout' => 20,
				'method'  => strtoupper( $method ),
			),
			$args
		);

		$response = null !== self::$override
			? ( self::$override )( strtoupper( $method ), $url, $args )
			: wp_remote_request( $url, $args );

		$code = is_wp_error( $response ) ? null : (int) wp_remote_retrieve_response_code( $response );
		$ok   = null !== $code && $code >= 200 && $code < 300;

		Logger::record(
			array(
				'destination' => $destination,
				'endpoint'    => self::log_endpoint( $url ),
				'method'      => $method,
				'purpose'     => $purpose,
				'trigger'     => function_exists( 'wp_doing_cron' ) && wp_doing_cron() ? 'scheduled' : 'admin_request',
				'outcome'     => $ok ? 'ok' : 'error',
				'status'      => $code,
				'error_code'  => is_wp_error( $response ) ? (string) $response->get_error_code() : ( $ok ? '' : 'http_' . (int) $code ),
				'sent'        => $site_data_chars > 0 ? array( 'page_url' => $site_data_chars ) : array(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'scvx_google_unreachable', __( 'Could not reach Google.', 'scanvexa-seo' ) );
		}

		$raw  = (string) wp_remote_retrieve_body( $response );
		$body = json_decode( $raw, true );

		if ( ! $ok ) {
			$message = is_array( $body ) && isset( $body['error']['message'] ) && is_string( $body['error']['message'] )
				? $body['error']['message']
				: ( is_array( $body ) && isset( $body['error_description'] ) ? (string) $body['error_description'] : __( 'Google returned an error.', 'scanvexa-seo' ) );

			return new \WP_Error( 'scvx_google_http_' . (int) $code, wp_strip_all_tags( $message ), array( 'status' => (int) $code ) );
		}

		return array(
			'code' => (int) $code,
			'body' => null === $body ? $raw : $body,
		);
	}
}
