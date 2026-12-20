<?php
/**
 * Search Console API client: list verified properties and query search
 * analytics (queries, pages, devices, countries, dates). Read-only. Only a
 * property address and a date range are sent; no site content.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SearchConsole {

	private const BASE = 'https://www.googleapis.com/webmasters/v3/sites';

	public function __construct( private Connection $connection ) {}

	/**
	 * Properties the connected Google account can read.
	 *
	 * @return array<int,array{url:string,permission:string}>|\WP_Error
	 */
	public function properties() {
		if ( SiteKit::active() ) {
			$url = SiteKit::properties()['search_console'];

			return '' !== $url ? array( array( 'url' => $url, 'permission' => 'site_kit' ) ) : array();
		}

		$result = $this->call( 'list_properties', 'GET', self::BASE );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$list = array();
		foreach ( (array) ( $result['siteEntry'] ?? array() ) as $entry ) {
			if ( ! empty( $entry['siteUrl'] ) && 'siteUnverifiedUser' !== ( $entry['permissionLevel'] ?? '' ) ) {
				$list[] = array(
					'url'        => (string) $entry['siteUrl'],
					'permission' => (string) ( $entry['permissionLevel'] ?? '' ),
				);
			}
		}

		return $list;
	}

	/**
	 * Best default property for this site from the account's list: the URL-prefix
	 * property matching home_url(), else the domain property for its host.
	 *
	 * @param array<int,array{url:string,permission:string}> $properties
	 */
	public static function guess_property( array $properties, string $home_url ): string {
		$home = trailingslashit( $home_url );
		$host = strtolower( (string) wp_parse_url( $home_url, PHP_URL_HOST ) );
		$host = (string) preg_replace( '/^www\./', '', $host );

		foreach ( $properties as $p ) {
			if ( trailingslashit( $p['url'] ) === $home ) {
				return $p['url'];
			}
		}
		foreach ( $properties as $p ) {
			if ( 'sc-domain:' . $host === strtolower( $p['url'] ) ) {
				return $p['url'];
			}
		}

		return '';
	}

	/**
	 * @param string[]                       $dimensions One or more of query, page, device, country, date.
	 * @param array<int,array<string,mixed>> $filters    Google's dimensionFilterGroups. Site Kit cannot filter and returns all rows.
	 *
	 * @return array<int,array<string,mixed>>|\WP_Error Rows keyed by dimension name plus clicks/impressions/ctr/position.
	 */
	public function query( string $start, string $end, array $dimensions, int $limit = 250, array $filters = array() ) {
		$property = Credentials::settings()['sc_property'];
		if ( '' === $property ) {
			return new \WP_Error( 'scvx_google_no_property', __( 'Choose a Search Console property in Settings → Google.', 'scanvexa-seo' ) );
		}

		$allowed = array_values( array_intersect( array( 'query', 'page', 'device', 'country', 'date' ), $dimensions ) );
		if ( SiteKit::active() ) {
			return SiteKit::search_analytics( $start, $end, $allowed, min( 25000, max( 1, $limit ) ) );
		}

		$result = $this->call(
			'search_analytics',
			'POST',
			self::BASE . '/' . rawurlencode( $property ) . '/searchAnalytics/query',
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => $allowed,
				'rowLimit'   => min( 25000, max( 1, $limit ) ),
			) + ( $filters ? array( 'dimensionFilterGroups' => $filters ) : array() )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$rows = array();
		foreach ( (array) ( $result['rows'] ?? array() ) as $row ) {
			$out = array();
			foreach ( $allowed as $i => $dimension ) {
				$out[ $dimension ] = (string) ( $row['keys'][ $i ] ?? '' );
			}
			$rows[] = $out + array(
				'clicks'      => (int) ( $row['clicks'] ?? 0 ),
				'impressions' => (int) ( $row['impressions'] ?? 0 ),
				'ctr'         => (float) ( $row['ctr'] ?? 0 ),
				'position'    => (float) ( $row['position'] ?? 0 ),
			);
		}

		return $rows;
	}

	/**
	 * @param array<string,mixed>|null $json_body
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	private function call( string $purpose, string $method, string $url, ?array $json_body = null ) {
		$token = $this->connection->access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$args = array( 'headers' => array( 'Authorization' => 'Bearer ' . $token ) );
		if ( null !== $json_body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $json_body );
		}

		$result = Transport::request( 'google_sc', $purpose, $method, $url, $args );

		return is_wp_error( $result ) ? $result : ( is_array( $result['body'] ) ? $result['body'] : array() );
	}
}
