<?php
/**
 * Google Analytics 4 client: list the GA4 properties the account can read and
 * run a page-level report (views, sessions, engagement). Read-only; only a
 * property id and date range are sent.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Analytics {

	private const ADMIN = 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries';
	private const DATA  = 'https://analyticsdata.googleapis.com/v1beta/';

	public function __construct( private Connection $connection ) {}

	/**
	 * @return array<int,array{id:string,name:string}>|\WP_Error id is "properties/123456".
	 */
	public function properties() {
		if ( SiteKit::active() ) {
			$id = SiteKit::properties()['ga4'];

			return '' !== $id ? array( array( 'id' => $id, 'name' => __( 'Site Kit property', 'scanvexa-seo' ) ) ) : array();
		}

		$result = $this->call( 'list_properties', 'GET', self::ADMIN );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$list = array();
		foreach ( (array) ( $result['accountSummaries'] ?? array() ) as $account ) {
			foreach ( (array) ( $account['propertySummaries'] ?? array() ) as $property ) {
				if ( ! empty( $property['property'] ) ) {
					$list[] = array(
						'id'   => (string) $property['property'],
						'name' => (string) ( $property['displayName'] ?? $property['property'] ),
					);
				}
			}
		}

		return $list;
	}

	/**
	 * Top pages by views for a date range.
	 *
	 * @return array<int,array{path:string,views:int,sessions:int,engagement_rate:float}>|\WP_Error
	 */
	public function top_pages( string $start, string $end, int $limit = 50 ) {
		$property = Credentials::settings()['ga4_property'];
		if ( 1 !== preg_match( '#^properties/\d+$#', $property ) ) {
			return new \WP_Error( 'scvx_google_no_ga4', __( 'Choose a Google Analytics 4 property in Settings → Google.', 'scanvexa-seo' ) );
		}

		if ( SiteKit::active() ) {
			return SiteKit::page_report( $start, $end, min( 1000, max( 1, $limit ) ) );
		}

		$result = $this->call(
			'page_report',
			'POST',
			self::DATA . $property . ':runReport',
			array(
				'dateRanges' => array(
					array(
						'startDate' => $start,
						'endDate'   => $end,
					),
				),
				'dimensions' => array( array( 'name' => 'pagePath' ) ),
				'metrics'    => array( array( 'name' => 'screenPageViews' ), array( 'name' => 'sessions' ), array( 'name' => 'engagementRate' ) ),
				'orderBys'   => array(
					array(
						'metric' => array( 'metricName' => 'screenPageViews' ),
						'desc'   => true,
					),
				),
				'limit'      => min( 1000, max( 1, $limit ) ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$rows = array();
		foreach ( (array) ( $result['rows'] ?? array() ) as $row ) {
			$rows[] = array(
				'path'            => (string) ( $row['dimensionValues'][0]['value'] ?? '' ),
				'views'           => (int) ( $row['metricValues'][0]['value'] ?? 0 ),
				'sessions'        => (int) ( $row['metricValues'][1]['value'] ?? 0 ),
				'engagement_rate' => (float) ( $row['metricValues'][2]['value'] ?? 0 ),
			);
		}

		return $rows;
	}

	/**
	 * Whole-site totals for a date range.
	 *
	 * @return array<string,float>|\WP_Error Empty when Google has no data for the range.
	 */
	public function totals( string $start, string $end ) {
		$property = Credentials::settings()['ga4_property'];
		if ( 1 !== preg_match( '#^properties/\d+$#', $property ) ) {
			return new \WP_Error( 'scvx_google_no_ga4', __( 'Choose a Google Analytics 4 property in Settings → Google.', 'scanvexa-seo' ) );
		}

		$metrics = array( 'screenPageViews', 'sessions', 'totalUsers', 'engagementRate', 'newUsers' );
		$result  = $this->call(
			'page_report',
			'POST',
			self::DATA . $property . ':runReport',
			array(
				'dateRanges' => array(
					array(
						'startDate' => $start,
						'endDate'   => $end,
					),
				),
				'metrics'    => array_map( static fn( $name ) => array( 'name' => $name ), $metrics ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$values = $result['rows'][0]['metricValues'] ?? array();
		$out    = array();
		foreach ( $values ? $metrics : array() as $i => $name ) {
			$out[ $name ] = (float) ( $values[ $i ]['value'] ?? 0 );
		}

		return $out;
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

		$result = Transport::request( 'google_ga4', $purpose, $method, $url, $args );

		return is_wp_error( $result ) ? $result : ( is_array( $result['body'] ) ? $result['body'] : array() );
	}
}
