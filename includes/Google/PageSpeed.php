<?php
/**
 * PageSpeed Insights API client: Lighthouse performance score (lab data) and
 * Core Web Vitals field data from the Chrome UX Report, per URL and device.
 *
 * This is the one Google call that sends site data: the page URL. It only
 * accepts URLs on this site, only runs when the admin turned PageSpeed on, and
 * results are cached for a day. The API key (optional, raises quota) is sent
 * in the query string by Google's design and is never logged.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PageSpeed {

	public const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';
	private const TTL     = DAY_IN_SECONDS;

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	public function run( string $url, string $strategy = 'mobile', bool $force = false ) {
		if ( ! Credentials::settings()['pagespeed_enabled'] ) {
			return new \WP_Error( 'scvx_google_pagespeed_off', __( 'PageSpeed Insights is switched off in Settings → Google.', 'scanvexa-seo' ) );
		}

		$strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';

		// Never send a URL that is not this site's own.
		$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$parts     = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || strtolower( (string) ( $parts['host'] ?? '' ) ) !== $home_host ) {
			return new \WP_Error( 'scvx_google_foreign_url', __( 'PageSpeed can only test pages on this site.', 'scanvexa-seo' ) );
		}

		$cache_key = 'scvx_psi_' . md5( $url . '|' . $strategy );
		$cached    = $force ? false : get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$query = array(
			'url'      => $url,
			'strategy' => $strategy,
			'category' => 'performance',
		);
		$key   = Credentials::get( 'api_key' );
		if ( '' !== $key ) {
			$query['key'] = $key;
		}

		$result = Transport::request( 'google_pagespeed', 'pagespeed_test', 'GET', add_query_arg( $query, self::ENDPOINT ), array( 'timeout' => 60 ), strlen( $url ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$summary  = self::summarize( is_array( $result['body'] ) ? $result['body'] : array() );
		$summary += array(
			'url'      => $url,
			'strategy' => $strategy,
			'fetched'  => time(),
		);
		set_transient( $cache_key, $summary, self::TTL );

		return $summary;
	}

	/**
	 * Reduce the (large) API response to the few numbers worth keeping.
	 *
	 * @param array<string,mixed> $body
	 *
	 * @return array{score:int|null,lab:array<string,float|null>,field:array<string,array{value:float,rating:string}|null>}
	 */
	public static function summarize( array $body ): array {
		$score = $body['lighthouseResult']['categories']['performance']['score'] ?? null;
		$audit = static fn( string $id ) => isset( $body['lighthouseResult']['audits'][ $id ]['numericValue'] ) ? (float) $body['lighthouseResult']['audits'][ $id ]['numericValue'] : null;

		$field_metric = static function ( string $name, float $divisor = 1.0 ) use ( $body ) {
			$m = $body['loadingExperience']['metrics'][ $name ] ?? null;
			if ( ! is_array( $m ) || ! isset( $m['percentile'] ) ) {
				return null;
			}

			return array(
				'value'  => (float) $m['percentile'] / $divisor,
				'rating' => strtolower( (string) ( $m['category'] ?? '' ) ),
			);
		};

		return array(
			'score' => is_numeric( $score ) ? (int) round( (float) $score * 100 ) : null,
			'lab'   => array(
				'lcp_ms' => $audit( 'largest-contentful-paint' ),
				'cls'    => $audit( 'cumulative-layout-shift' ),
				'tbt_ms' => $audit( 'total-blocking-time' ),
			),
			'field' => array(
				'lcp_ms' => $field_metric( 'LARGEST_CONTENTFUL_PAINT_MS' ),
				'inp_ms' => $field_metric( 'INTERACTION_TO_NEXT_PAINT' ),
				'cls'    => $field_metric( 'CUMULATIVE_LAYOUT_SHIFT_SCORE', 100.0 ),
			),
		);
	}
}
