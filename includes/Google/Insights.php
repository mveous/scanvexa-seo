<?php
/**
 * Turns raw Search Console / Analytics rows into SEO insights. Pure functions.
 * Thresholds are rules of thumb, so every insight is a prompt to look, not a
 * verdict, and the UI says so.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Insights {

	/**
	 * Impression-weighted totals for a set of rows.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 *
	 * @return array{clicks:int,impressions:int,ctr:float,position:float}
	 */
	public static function totals( array $rows ): array {
		$clicks      = 0;
		$impressions = 0;
		$pos_weight  = 0.0;

		foreach ( $rows as $row ) {
			$clicks      += (int) $row['clicks'];
			$impressions += (int) $row['impressions'];
			$pos_weight  += (float) $row['position'] * (int) $row['impressions'];
		}

		return array(
			'clicks'      => $clicks,
			'impressions' => $impressions,
			'ctr'         => $impressions > 0 ? $clicks / $impressions : 0.0,
			'position'    => $impressions > 0 ? $pos_weight / $impressions : 0.0,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 *
	 * @return array<int,array<string,mixed>> Top rows by clicks (ties: impressions).
	 */
	public static function top( array $rows, int $limit = 10 ): array {
		usort(
			$rows,
			static fn( $a, $b ) => array( $b['clicks'], $b['impressions'] ) <=> array( $a['clicks'], $a['impressions'] )
		);

		return array_slice( $rows, 0, $limit );
	}

	/**
	 * Queries/pages ranking just off page one that already get impressions:
	 * the cheapest place to gain clicks.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function striking_distance( array $rows, int $limit = 10 ): array {
		$hits = array_filter( $rows, static fn( $r ) => $r['position'] >= 8 && $r['position'] <= 20 && $r['impressions'] >= 100 );
		usort( $hits, static fn( $a, $b ) => $b['impressions'] <=> $a['impressions'] );

		return array_slice( array_values( $hits ), 0, $limit );
	}

	/**
	 * Pages that rank on page one and get many impressions but few clicks:
	 * usually a title/description that does not earn the click.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function low_ctr( array $rows, int $limit = 10 ): array {
		$hits = array_filter( $rows, static fn( $r ) => $r['position'] <= 10 && $r['impressions'] >= 200 && $r['ctr'] < 0.02 );
		usort( $hits, static fn( $a, $b ) => $b['impressions'] <=> $a['impressions'] );

		return array_slice( array_values( $hits ), 0, $limit );
	}

	/**
	 * Pages with real traffic but low engagement (Analytics 4).
	 *
	 * @param array<int,array{path:string,views:int,sessions:int,engagement_rate:float}> $rows
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function low_engagement( array $rows, int $limit = 10 ): array {
		$hits = array_filter( $rows, static fn( $r ) => $r['views'] >= 100 && $r['engagement_rate'] < 0.3 );
		usort( $hits, static fn( $a, $b ) => $b['views'] <=> $a['views'] );

		return array_slice( array_values( $hits ), 0, $limit );
	}
}
