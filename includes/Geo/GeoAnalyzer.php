<?php
/**
 * AI-search (GEO) readiness checks for one page. Everything runs locally on
 * the page's own rendered content and metadata; nothing is sent anywhere and
 * nothing here observes whether any AI system actually cites the page.
 *
 * The result is a readiness HEURISTIC: it counts structural signals that are
 * commonly recommended for making content easy to extract and attribute. It
 * does not predict, measure or guarantee citations or traffic.
 *
 * @package Scvx\Geo
 */

namespace Scvx\Geo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeoAnalyzer {

	public const MIN_SCORED_CHECKS = 3;

	/** Check id => weight. Statuses "unavailable" and "info" are excluded from scoring. */
	public const WEIGHTS = array(
		'direct_answer'     => 25,
		'question_headings' => 15,
		'lists_tables'      => 15,
		'freshness'         => 20,
		'article_schema'    => 15,
		'faq_howto_schema'  => 10,
	);

	private const ARTICLE_TYPES  = array( 'article', 'blogposting', 'newsarticle', 'techarticle', 'scholarlyarticle', 'report' );
	private const QUESTION_START = '/^(who|what|when|where|why|how|which|can|could|should|would|does|do|did|is|are|was|were|will)\b/i';

	/**
	 * @return string One-sentence description shown wherever the score appears.
	 */
	public static function disclaimer(): string {
		return __( 'GEO readiness is a heuristic based on structural signals found in your own content and settings. It does not measure or predict whether any AI assistant or search feature will cite your pages.', 'scanvexa-seo' );
	}

	/**
	 * @return array<string,string> Check id => label.
	 */
	public static function labels(): array {
		return array(
			'direct_answer'     => __( 'Direct-answer paragraphs', 'scanvexa-seo' ),
			'question_headings' => __( 'Question-style headings', 'scanvexa-seo' ),
			'lists_tables'      => __( 'Lists and tables', 'scanvexa-seo' ),
			'freshness'         => __( 'Content freshness', 'scanvexa-seo' ),
			'article_schema'    => __( 'Article schema', 'scanvexa-seo' ),
			'faq_howto_schema'  => __( 'FAQ / HowTo schema', 'scanvexa-seo' ),
		);
	}

	/**
	 * @param array<string,mixed> $structure ContentScanner::analyze() result.
	 * @param array{post_type?:string,modified_ts?:int|null,now?:int,fresh_months?:int,schema_types?:string[]|null} $ctx
	 *        schema_types: null when the page's schema could not be inspected.
	 *
	 * @return array{score:int|null,checks:array<int,array{id:string,label:string,status:string,weight:int,message:string,fix:string}>}
	 */
	public static function analyze( array $structure, array $ctx = array() ): array {
		$labels = self::labels();
		$checks = array(
			self::check_direct_answer( $structure ),
			self::check_question_headings( $structure ),
			self::check_lists_tables( $structure ),
			self::check_freshness( $ctx ),
			self::check_article_schema( $structure, $ctx ),
			self::check_faq_howto( $structure, $ctx ),
		);

		foreach ( $checks as $i => $check ) {
			$checks[ $i ]['label']  = $labels[ $check['id'] ];
			$checks[ $i ]['weight'] = self::WEIGHTS[ $check['id'] ];
		}

		return array(
			'score'  => self::score( $checks ),
			'checks' => $checks,
		);
	}

	/**
	 * Weighted average of pass (100) / warn (50) / fail (0) over the checks that
	 * could be evaluated. Null when too few checks were available for a score
	 * to mean anything.
	 *
	 * @param array<int,array{status:string,weight:int}> $checks
	 */
	public static function score( array $checks ): ?int {
		$points = array(
			'pass' => 100,
			'warn' => 50,
			'fail' => 0,
		);
		$sum    = 0;
		$weight = 0;
		$count  = 0;

		foreach ( $checks as $check ) {
			if ( ! isset( $points[ $check['status'] ] ) ) {
				continue; // unavailable / info.
			}
			$sum    += $points[ $check['status'] ] * $check['weight'];
			$weight += $check['weight'];
			++$count;
		}

		return ( $count < self::MIN_SCORED_CHECKS || 0 === $weight ) ? null : (int) round( $sum / $weight );
	}

	/**
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function result( string $id, string $status, string $message, string $fix = '' ): array {
		return array(
			'id'      => $id,
			'status'  => $status,
			'message' => $message,
			'fix'     => $fix,
		);
	}

	private static function check_direct_answer( array $structure ): array {
		$paragraphs = (array) ( $structure['paragraphs'] ?? array() );

		if ( empty( $paragraphs ) ) {
			return self::result( 'direct_answer', 'unavailable', __( 'No paragraph text was found in the content, so this could not be checked.', 'scanvexa-seo' ) );
		}

		$leading = array_filter( $paragraphs, static fn( $p ) => ! empty( $p['is_lead'] ) || ! empty( $p['after_heading'] ) );
		$concise = array_filter( $leading, static fn( $p ) => $p['words'] >= 15 && $p['words'] <= 60 );

		if ( ! empty( $concise ) ) {
			return self::result( 'direct_answer', 'pass', __( 'The opening paragraph or a paragraph under a heading is a concise 15–60 word answer-style block.', 'scanvexa-seo' ) );
		}

		$fix = __( 'Open the page, and each section, with a one- to three-sentence paragraph (about 15–60 words) that answers the heading directly, then add detail below it.', 'scanvexa-seo' );

		if ( ! empty( $leading ) ) {
			return self::result( 'direct_answer', 'warn', __( 'The paragraphs that open the page or follow headings are all shorter than 15 or longer than 60 words.', 'scanvexa-seo' ), $fix );
		}

		return self::result( 'direct_answer', 'fail', __( 'No paragraph directly follows a heading or opens the content.', 'scanvexa-seo' ), $fix );
	}

	/**
	 * @return int Number of H2–H6 headings that read as questions.
	 */
	public static function question_heading_count( array $structure ): int {
		$count = 0;
		foreach ( (array) ( $structure['headings'] ?? array() ) as $heading ) {
			if ( $heading['level'] < 2 ) {
				continue;
			}
			$text = trim( (string) $heading['text'] );
			if ( '' !== $text && ( '?' === substr( $text, -1 ) || 1 === preg_match( self::QUESTION_START, $text ) ) ) {
				++$count;
			}
		}

		return $count;
	}

	private static function check_question_headings( array $structure ): array {
		$count = self::question_heading_count( $structure );

		if ( $count > 0 ) {
			/* translators: %d: number of question-style headings */
			return self::result( 'question_headings', 'pass', sprintf( _n( '%d question-style heading found.', '%d question-style headings found.', $count, 'scanvexa-seo' ), $count ) );
		}

		return self::result(
			'question_headings',
			'warn',
			__( 'No subheading is phrased as a question (for example "How does X work?").', 'scanvexa-seo' ),
			__( 'Where it is natural, phrase section headings as the questions your readers ask and answer them right underneath. Do not force it on pages where it does not fit.', 'scanvexa-seo' )
		);
	}

	private static function check_lists_tables( array $structure ): array {
		$lists  = (int) ( $structure['list_count'] ?? 0 );
		$tables = (int) ( $structure['table_count'] ?? 0 );

		if ( $lists + $tables > 0 ) {
			/* translators: 1: number of lists, 2: number of tables */
			return self::result( 'lists_tables', 'pass', sprintf( __( 'Found %1$d list(s) and %2$d table(s).', 'scanvexa-seo' ), $lists, $tables ) );
		}

		if ( (int) ( $structure['word_count'] ?? 0 ) < 300 ) {
			return self::result( 'lists_tables', 'info', __( 'No list or table, but the page is short, so this is not scored.', 'scanvexa-seo' ) );
		}

		return self::result(
			'lists_tables',
			'warn',
			__( 'No bulleted/numbered list or table was found in a longer page.', 'scanvexa-seo' ),
			__( 'Present steps, options or comparisons as a list or table where that is the clearest format.', 'scanvexa-seo' )
		);
	}

	private static function check_freshness( array $ctx ): array {
		$modified = (int) ( $ctx['modified_ts'] ?? 0 );

		if ( $modified <= 0 ) {
			return self::result( 'freshness', 'unavailable', __( 'The last-modified date is not available for this page.', 'scanvexa-seo' ) );
		}

		$fresh  = max( 1, (int) ( $ctx['fresh_months'] ?? 12 ) );
		$now    = (int) ( $ctx['now'] ?? time() );
		$months = max( 0, (int) floor( ( $now - $modified ) / ( 30.4375 * DAY_IN_SECONDS ) ) );
		/* translators: %d: months since last modification */
		$msg = sprintf( __( 'Last modified about %d month(s) ago. The modified date is only a proxy: a trivial edit does not make content current.', 'scanvexa-seo' ), $months );
		$fix = __( 'Review the page for outdated facts, figures and links and update it; evergreen pages that are still accurate can be left alone.', 'scanvexa-seo' );

		if ( $months <= $fresh ) {
			return self::result( 'freshness', 'pass', $msg );
		}

		return self::result( 'freshness', $months <= 2 * $fresh ? 'warn' : 'fail', $msg, $fix );
	}

	/**
	 * @return string[]|null Lower-cased schema @types, or null if none could be inspected.
	 */
	private static function types( array $structure, array $ctx ): ?array {
		$found = array_map( 'strtolower', (array) ( $structure['jsonld_types'] ?? array() ) );

		if ( null === ( $ctx['schema_types'] ?? null ) ) {
			return empty( $found ) ? null : $found;
		}

		return array_values( array_unique( array_merge( $found, array_map( 'strtolower', (array) $ctx['schema_types'] ) ) ) );
	}

	private static function check_article_schema( array $structure, array $ctx ): array {
		$types = self::types( $structure, $ctx );

		if ( null === $types ) {
			return self::result( 'article_schema', 'unavailable', __( 'The page\'s schema could not be inspected (another plugin may control schema output), so Article markup was not checked.', 'scanvexa-seo' ) );
		}

		if ( array_intersect( self::ARTICLE_TYPES, $types ) ) {
			return self::result( 'article_schema', 'pass', __( 'Article-type structured data was detected for this page.', 'scanvexa-seo' ) );
		}

		if ( 'post' !== ( $ctx['post_type'] ?? '' ) ) {
			return self::result( 'article_schema', 'info', __( 'No Article markup, but this is not a blog post, so it is not scored.', 'scanvexa-seo' ) );
		}

		return self::result(
			'article_schema',
			'warn',
			__( 'No Article/BlogPosting structured data was detected for this post.', 'scanvexa-seo' ),
			__( 'Enable Article schema output (Settings → Schema) or add Article JSON-LD so the author, headline and dates are machine-readable.', 'scanvexa-seo' )
		);
	}

	private static function check_faq_howto( array $structure, array $ctx ): array {
		$types = self::types( $structure, $ctx );

		if ( null === $types ) {
			return self::result( 'faq_howto_schema', 'unavailable', __( 'The page\'s schema could not be inspected, so FAQ/HowTo markup was not checked.', 'scanvexa-seo' ) );
		}

		$present = array_values( array_intersect( array( 'faqpage', 'howto' ), $types ) );
		if ( ! empty( $present ) ) {
			return self::result( 'faq_howto_schema', 'pass', __( 'FAQPage or HowTo structured data was detected.', 'scanvexa-seo' ) );
		}

		if ( self::question_heading_count( $structure ) >= 2 ) {
			return self::result(
				'faq_howto_schema',
				'warn',
				__( 'The page has several question-style headings but no FAQPage markup.', 'scanvexa-seo' ),
				__( 'If the page really is a list of questions with answers, add FAQPage structured data that matches the visible text. Do not add it to pages that are not FAQs.', 'scanvexa-seo' )
			);
		}

		return self::result( 'faq_howto_schema', 'info', __( 'No FAQ or HowTo markup was detected. It only applies to pages that are genuinely a FAQ or step-by-step guide, so it is not scored.', 'scanvexa-seo' ) );
	}
}
