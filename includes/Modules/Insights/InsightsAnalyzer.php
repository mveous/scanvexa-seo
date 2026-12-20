<?php
/**
 * Local text insights for the editor: reading time, prominent words, link
 * counts and inclusive-language suggestions. Pure functions, no AI and no
 * external requests.
 *
 * @package Scvx\Modules\Insights
 */

namespace Scvx\Modules\Insights;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class InsightsAnalyzer {

	public const MAX_CHARS = 200000;

	/** Average adult reading speed, words per minute. */
	private const WPM = 200;

	/** Words that say nothing about a page's topic (English). */
	private const STOPWORDS = array(
		'about',
		'above',
		'after',
		'again',
		'against',
		'also',
		'always',
		'among',
		'because',
		'been',
		'before',
		'being',
		'below',
		'between',
		'both',
		'cannot',
		'could',
		'does',
		'doing',
		'done',
		'down',
		'during',
		'each',
		'either',
		'else',
		'even',
		'ever',
		'every',
		'from',
		'further',
		'gets',
		'give',
		'goes',
		'going',
		'good',
		'have',
		'having',
		'here',
		'hers',
		'herself',
		'himself',
		'however',
		'into',
		'itself',
		'just',
		'keep',
		'know',
		'like',
		'made',
		'make',
		'many',
		'might',
		'more',
		'most',
		'much',
		'must',
		'myself',
		'need',
		'never',
		'once',
		'only',
		'other',
		'ought',
		'ours',
		'ourselves',
		'over',
		'same',
		'should',
		'since',
		'some',
		'still',
		'such',
		'take',
		'than',
		'that',
		'their',
		'theirs',
		'them',
		'themselves',
		'then',
		'there',
		'these',
		'they',
		'thing',
		'things',
		'this',
		'those',
		'though',
		'through',
		'thus',
		'under',
		'until',
		'upon',
		'very',
		'want',
		'were',
		'what',
		'when',
		'where',
		'whether',
		'which',
		'while',
		'whom',
		'whose',
		'will',
		'with',
		'within',
		'without',
		'would',
		'your',
		'yours',
		'yourself',
		'yourselves',
	);

	/** Flagged term => suggestion. Whole words or phrases, case-insensitive. */
	private const INCLUSIVE = array(
		'blacklist'          => 'blocklist, denylist',
		'whitelist'          => 'allowlist',
		'master/slave'       => 'primary/replica, leader/follower',
		'slave'              => 'replica, follower',
		'grandfathered'      => 'legacy, exempt',
		'sanity check'       => 'confidence check, quick check',
		'dummy'              => 'placeholder, sample',
		'crazy'              => 'wild, unexpected',
		'insane'             => 'extreme, unbelievable',
		'lame'               => 'weak, uninspiring',
		'handicapped'        => 'person with a disability',
		'wheelchair-bound'   => 'wheelchair user',
		'suffers from'       => 'has, lives with',
		'committed suicide'  => 'died by suicide',
		'senior citizens'    => 'older adults',
		'the elderly'        => 'older people',
		'blind spot'         => 'gap, oversight',
		'mankind'            => 'humankind, people',
		'manpower'           => 'workforce, staff',
		'man-hours'          => 'person-hours, working hours',
		'chairman'           => 'chair, chairperson',
		'policeman'          => 'police officer',
		'fireman'            => 'firefighter',
		'businessman'        => 'businessperson',
		'stewardess'         => 'flight attendant',
		'guys'               => 'everyone, folks, team',
		'cripple'            => 'person with a disability',
		'retarded'           => 'delayed, slowed',
	);

	/**
	 * Plain text of an HTML fragment.
	 */
	public static function plain_text( string $html ): string {
		$html = mb_substr( $html, 0, self::MAX_CHARS, 'UTF-8' );
		$html = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * @return string[] Lower-cased words.
	 */
	public static function words( string $text ): array {
		preg_match_all( "/[\p{L}\p{N}]+(?:['’\-][\p{L}\p{N}]+)*/u", mb_strtolower( $text, 'UTF-8' ), $m );

		return $m[0];
	}

	public static function reading_minutes( int $words ): int {
		return $words < 1 ? 0 : (int) ceil( $words / self::WPM );
	}

	/**
	 * Most-used meaningful words, most frequent first.
	 *
	 * @return array<int,array{word:string,count:int}>
	 */
	public static function prominent_words( string $text, int $limit = 5 ): array {
		$stop   = array_flip( self::STOPWORDS );
		$counts = array();
		foreach ( self::words( $text ) as $word ) {
			if ( mb_strlen( $word, 'UTF-8' ) < 4 || isset( $stop[ $word ] ) || ctype_digit( $word ) ) {
				continue;
			}
			$counts[ $word ] = ( $counts[ $word ] ?? 0 ) + 1;
		}

		// A word used once is not "prominent".
		$counts = array_filter( $counts, static fn( $n ) => $n >= 2 );
		uksort(
			$counts,
			static fn( $a, $b ) => $counts[ $b ] <=> $counts[ $a ] ?: strcmp( (string) $a, (string) $b )
		);

		$out = array();
		foreach ( array_slice( $counts, 0, max( 1, $limit ), true ) as $word => $count ) {
			$out[] = array( 'word' => (string) $word, 'count' => (int) $count );
		}

		return $out;
	}

	/**
	 * Count links in HTML. A link is internal when it is relative or points at $home_host.
	 *
	 * @return array{internal:int,external:int,nofollow:int,no_text:int}
	 */
	public static function count_links( string $html, string $home_host ): array {
		$out = array( 'internal' => 0, 'external' => 0, 'nofollow' => 0, 'no_text' => 0 );
		if ( ! preg_match_all( '#<a\b([^>]*)>(.*?)</a>#is', mb_substr( $html, 0, self::MAX_CHARS, 'UTF-8' ), $m, PREG_SET_ORDER ) ) {
			return $out;
		}

		$home_host = strtolower( preg_replace( '/^www\./i', '', $home_host ) );
		foreach ( $m as $link ) {
			if ( ! preg_match( '#\bhref\s*=\s*(["\'])(.*?)\1#is', $link[1], $h ) ) {
				continue;
			}
			$href = trim( html_entity_decode( $h[2], ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto|tel|javascript):#i', $href ) ) {
				continue;
			}

			$host     = wp_parse_url( $href, PHP_URL_HOST );
			$internal = ! $host || strtolower( preg_replace( '/^www\./i', '', (string) $host ) ) === $home_host;
			++$out[ $internal ? 'internal' : 'external' ];

			if ( preg_match( '#\brel\s*=\s*(["\'])[^"\']*\bnofollow\b#i', $link[1] ) ) {
				++$out['nofollow'];
			}
			if ( '' === trim( wp_strip_all_tags( $link[2] ) ) && false === stripos( $link[2], '<img' ) ) {
				++$out['no_text'];
			}
		}

		return $out;
	}

	/**
	 * Wording that may exclude people, with an alternative and the sentence it is in.
	 *
	 * @return array<int,array{term:string,suggestion:string,context:string,count:int}>
	 */
	public static function inclusive_language( string $text ): array {
		$out = array();
		foreach ( self::INCLUSIVE as $term => $suggestion ) {
			$pattern = '/(?<![\p{L}\p{N}])' . str_replace( '\/', '\/', preg_quote( $term, '/' ) ) . '(?![\p{L}\p{N}])/iu';
			if ( ! preg_match_all( $pattern, $text, $m, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}

			$offset  = (int) $m[0][0][1];
			$start   = max( 0, $offset - 40 );
			$snippet = mb_strcut( $text, $start, 100 + strlen( $term ), 'UTF-8' );

			$out[] = array(
				'term'       => $term,
				'suggestion' => $suggestion,
				'context'    => trim( ( $start > 0 ? '…' : '' ) . $snippet . '…' ),
				'count'      => count( $m[0] ),
			);
		}

		return $out;
	}
}
