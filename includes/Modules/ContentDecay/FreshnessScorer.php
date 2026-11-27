<?php
/**
 * Pure freshness-risk scoring. No WordPress calls: every input is passed in,
 * so the maths can be tested on its own.
 *
 * @package Scvx\Modules\ContentDecay
 */

namespace Scvx\Modules\ContentDecay;

final class FreshnessScorer {

	public const HIGH   = 60;
	public const MEDIUM = 35;

	/**
	 * @param array<string,mixed> $in {
	 *     @type int         $age_days      Days since first published.
	 *     @type int         $modified_days Days since last modified.
	 *     @type int|null    $word_count    Null when unknown.
	 *     @type string      $title         Post title.
	 *     @type string      $text          Post content (HTML allowed).
	 *     @type int         $current_year  Four-digit year "now".
	 *     @type int|null    $links_out     Internal links out; null when unknown.
	 *     @type array|null  $gsc           {clicks,impressions,prev_clicks,prev_impressions} or null.
	 * }
	 *
	 * @return array{score:int,level:string,flags:array<int,array{key:string,weight:int}>,declining:bool,clicks_change:?float,impressions_change:?float}
	 */
	public static function score( array $in ): array {
		$flags = array();
		$year  = (int) ( $in['current_year'] ?? 0 );
		$mod   = max( 0, (int) ( $in['modified_days'] ?? 0 ) );
		$age   = max( 0, (int) ( $in['age_days'] ?? 0 ) );
		$title = (string) ( $in['title'] ?? '' );
		$text  = (string) ( $in['text'] ?? '' );

		if ( $mod > 730 ) {
			$flags[] = self::flag( 'not_updated_2y', 30 );
		} elseif ( $mod > 365 ) {
			$flags[] = self::flag( 'not_updated_1y', 20 );
		} elseif ( $mod > 180 ) {
			$flags[] = self::flag( 'not_updated_6m', 10 );
		}

		if ( $age > 1095 ) {
			$flags[] = self::flag( 'old_post', 5 );
		}

		if ( $year > 0 ) {
			if ( ! empty( self::old_years( $title, $year ) ) ) {
				$flags[] = self::flag( 'old_year_title', 20 );
			}
			$mentions = count( self::old_years( self::strip_tags( $text ), $year ) );
			if ( $mentions >= 3 ) {
				$flags[] = self::flag( 'old_year_content_many', 12 );
			} elseif ( $mentions >= 1 ) {
				$flags[] = self::flag( 'old_year_content', 8 );
			}
		}

		$words = $in['word_count'] ?? null;
		if ( null !== $words ) {
			if ( (int) $words < 300 ) {
				$flags[] = self::flag( 'thin', 15 );
			} elseif ( (int) $words < 600 ) {
				$flags[] = self::flag( 'short', 6 );
			}
		}

		if ( isset( $in['links_out'] ) && 0 === (int) $in['links_out'] ) {
			$flags[] = self::flag( 'no_internal_links', 8 );
		}

		$broken = self::broken_patterns( $text );
		if ( $broken > 0 ) {
			$flags[] = self::flag( 'broken_patterns', min( 12, $broken * 4 ) );
		}

		$clicks_change = null;
		$impr_change   = null;
		$declining     = false;
		$gsc           = $in['gsc'] ?? null;
		if ( is_array( $gsc ) ) {
			$clicks_change = self::change( $gsc['clicks'] ?? null, $gsc['prev_clicks'] ?? null, 10 );
			$impr_change   = self::change( $gsc['impressions'] ?? null, $gsc['prev_impressions'] ?? null, 100 );

			if ( null !== $clicks_change && $clicks_change <= -30 ) {
				$flags[]   = self::flag( 'clicks_down_big', 25 );
				$declining = true;
			} elseif ( null !== $clicks_change && $clicks_change <= -15 ) {
				$flags[]   = self::flag( 'clicks_down', 12 );
				$declining = true;
			}
			if ( null !== $impr_change && $impr_change <= -30 ) {
				$flags[]   = self::flag( 'impressions_down', 10 );
				$declining = true;
			}
		}

		usort( $flags, static fn( $a, $b ) => $b['weight'] <=> $a['weight'] );
		$score = min( 100, array_sum( array_column( $flags, 'weight' ) ) );

		return array(
			'score'              => $score,
			'level'              => self::level( $score ),
			'flags'              => $flags,
			'declining'          => $declining,
			'clicks_change'      => $clicks_change,
			'impressions_change' => $impr_change,
		);
	}

	public static function level( int $score ): string {
		return $score >= self::HIGH ? 'high' : ( $score >= self::MEDIUM ? 'medium' : 'low' );
	}

	/**
	 * Percentage change, or null when the previous value is too small to trust.
	 */
	public static function change( $now, $prev, int $min_prev ): ?float {
		if ( null === $now || null === $prev || (int) $prev < $min_prev ) {
			return null;
		}

		return round( ( ( (int) $now - (int) $prev ) / (int) $prev ) * 100, 1 );
	}

	/**
	 * Years (1990 .. current-1) mentioned in the text. A year that is part of a
	 * longer number (e.g. 12019) is ignored.
	 *
	 * @return int[]
	 */
	public static function old_years( string $text, int $current_year ): array {
		if ( ! preg_match_all( '/(?<![\d.,\/-])(19[9]\d|20\d\d)(?![\d])/', $text, $m ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'intval', $m[1] ), static fn( $y ) => $y < $current_year ) );
	}

	/**
	 * Count of locally detectable "looks broken" patterns.
	 */
	public static function broken_patterns( string $html ): int {
		$n = 0;
		$n += (int) preg_match_all( '/<a\b[^>]*\shref\s*=\s*(["\'])\s*(#?)\1/i', $html );
		$n += (int) preg_match_all( '#href\s*=\s*["\']https?://(localhost|127\.0\.0\.1|[^"\'/]*\.local)[/:"\']#i', $html );
		$n += (int) preg_match_all( '/lorem ipsum/i', $html );
		$n += (int) preg_match_all( '/\[\s*(?:shortcode|todo|insert)[^\]]*\]/i', $html );

		return $n;
	}

	/**
	 * @return array{key:string,weight:int}
	 */
	private static function flag( string $key, int $weight ): array {
		return array( 'key' => $key, 'weight' => $weight );
	}

	private static function strip_tags( string $html ): string {
		return preg_replace( '/<[^>]*>/', ' ', $html ) ?? '';
	}
}
