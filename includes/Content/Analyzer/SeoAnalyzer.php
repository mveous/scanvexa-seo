<?php
/**
 * On-page SEO analysis for a single post: title/description length,
 * focus-keyword usage, heading structure, content length, image ALT
 * coverage, internal linking, and basic readability. Produces a 0-100
 * score plus a checklist of pass/warn/fail results.
 *
 * @package Scvx\Content\Analyzer
 */

namespace Scvx\Content\Analyzer;

use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\SEO\Metadata\MetaRepository;
use Scvx\SEO\Templates\SearchAppearance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SeoAnalyzer {

	private ContentScanner $scanner;

	public function __construct() {
		$this->scanner = new ContentScanner();
	}

	/**
	 * @param string|null              $html      Pre-rendered post HTML, if the caller has it.
	 * @param array<string,mixed>|null $structure Pre-parsed ContentScanner result for $html.
	 *
	 * @return array{
	 *     score:int,
	 *     breakdown: array<string,int>,
	 *     checks: array<int,array{id:string,status:string,message:string}>
	 * }
	 */
	public function analyze_post( int $post_id, ?string $html = null, ?array $structure = null ): array {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return array(
				'score'     => 0,
				'breakdown' => array(),
				'checks'    => array(),
			);
		}

		/** @var MetaRepository|null $repository */
		$repository = Plugin::instance()->get( 'seo.meta_repository' );

		// Title and description as visitors see them: they can contain variables such as %title%.
		$appearance  = new SearchAppearance();
		$title       = $repository ? $appearance->resolve_for_post( $post, (string) $repository->get( $post_id, 'title' ) ) : '';
		$title       = '' !== $title ? $title : Text::plain( get_the_title( $post ) );
		$description = $repository ? $appearance->resolve_for_post( $post, (string) $repository->get( $post_id, 'description' ) ) : '';
		$keyword     = $repository ? (string) $repository->get( $post_id, 'focus_keyword' ) : '';

		// Callers that already rendered/parsed the post (the site auditor) pass
		// $html/$structure in to avoid doing that work twice.
		$html      = $html ?? Text::render( $post );
		$structure = $structure ?? $this->scanner->analyze( $html );
		$text      = Text::plain( $html );

		$checks     = array();
		$breakdown  = array();

		$breakdown['title']       = $this->score_title( $title, $keyword, $checks );
		$breakdown['description'] = $this->score_description( $description, $keyword, $checks );
		$breakdown['keyword']     = $this->score_keyword_usage( $keyword, $structure, $text, $checks );
		$breakdown['headings']    = $this->score_headings( $structure, self::theme_prints_title( $post ), $checks );
		$breakdown['content']     = $this->score_content_length( $structure, $checks );
		$breakdown['images']      = $this->score_images( $structure, $checks );
		$breakdown['links']       = $this->score_links( $structure, $checks );
		$breakdown['readability'] = $this->score_readability( $text, $structure, $checks );

		$weights = array(
			'title'       => 15,
			'description' => 15,
			'keyword'     => 15,
			'headings'    => 10,
			'content'     => 20,
			'images'      => 10,
			'links'       => 5,
			'readability' => 10,
		);

		$total  = 0;
		$weight_sum = 0;
		foreach ( $weights as $key => $weight ) {
			$total      += ( $breakdown[ $key ] ?? 0 ) * $weight;
			$weight_sum += $weight;
		}

		$score = $weight_sum > 0 ? (int) round( $total / $weight_sum ) : 0;

		return array(
			'score'     => max( 0, min( 100, $score ) ),
			'breakdown' => $breakdown,
			'checks'    => $checks,
		);
	}

	/**
	 * Whether the theme shows the title of this page above its content. Nearly
	 * every theme does, as the H1; templates that leave it out say so in their name.
	 */
	public static function theme_prints_title( \WP_Post $post ): bool {
		$prints = '' !== Text::plain( $post->post_title )
			&& ! preg_match( '/blank|canvas|no-?title|header_footer|full-?screen|landing/i', (string) get_page_template_slug( $post ) );

		/**
		 * Whether the theme prints the page title as the H1 heading, so that a page
		 * without an H1 in its content is fine.
		 *
		 * @param bool     $prints
		 * @param \WP_Post $post
		 */
		return (bool) apply_filters( 'scvx/theme_prints_title', $prints, $post );
	}

	private function add_check( array &$checks, string $id, string $status, string $message ): void {
		$checks[] = array(
			'id'      => $id,
			'status'  => $status,
			'message' => $message,
		);
	}

	private function score_title( string $title, string $keyword, array &$checks ): int {
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );

		if ( '' === $title ) {
			$this->add_check( $checks, 'title_missing', 'bad', __( 'No SEO title is set.', 'scanvexa-seo' ) );
			return 0;
		}

		$score = 100;

		if ( $len < 30 || $len > 60 ) {
			$score -= 30;
			$this->add_check( $checks, 'title_length', 'warning', __( 'Title length is outside the recommended 30-60 characters.', 'scanvexa-seo' ) );
		} else {
			$this->add_check( $checks, 'title_length', 'good', __( 'Title length looks good.', 'scanvexa-seo' ) );
		}

		if ( '' !== $keyword && ! Text::contains( $title, $keyword ) ) {
			$score -= 30;
			$this->add_check( $checks, 'title_keyword', 'warning', __( 'Focus keyword is missing from the title.', 'scanvexa-seo' ) );
		} elseif ( '' !== $keyword ) {
			$this->add_check( $checks, 'title_keyword', 'good', __( 'Focus keyword found in the title.', 'scanvexa-seo' ) );
		}

		return max( 0, $score );
	}

	private function score_description( string $description, string $keyword, array &$checks ): int {
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $description ) : strlen( $description );

		if ( '' === $description ) {
			$this->add_check( $checks, 'description_missing', 'bad', __( 'No meta description is set.', 'scanvexa-seo' ) );
			return 0;
		}

		$score = 100;

		if ( $len < 70 || $len > 160 ) {
			$score -= 30;
			$this->add_check( $checks, 'description_length', 'warning', __( 'Meta description length is outside the recommended 70-160 characters.', 'scanvexa-seo' ) );
		} else {
			$this->add_check( $checks, 'description_length', 'good', __( 'Meta description length looks good.', 'scanvexa-seo' ) );
		}

		if ( '' !== $keyword && ! Text::contains( $description, $keyword ) ) {
			$score -= 30;
			$this->add_check( $checks, 'description_keyword', 'warning', __( 'Focus keyword is missing from the meta description.', 'scanvexa-seo' ) );
		}

		return max( 0, $score );
	}

	/**
	 * @param array<string,mixed> $structure
	 * @param string              $text      Visible text of the page.
	 */
	private function score_keyword_usage( string $keyword, array $structure, string $text, array &$checks ): int {
		if ( '' === $keyword ) {
			$this->add_check( $checks, 'keyword_missing', 'warning', __( 'No focus keyword is set.', 'scanvexa-seo' ) );
			return 50; // Neutral — not every page needs one, but we can't score usage.
		}

		$score = 0;

		if ( Text::contains( mb_substr( $text, 0, 300 ), $keyword ) ) {
			$score += 40;
			$this->add_check( $checks, 'keyword_intro', 'good', __( 'Focus keyword appears early in the content.', 'scanvexa-seo' ) );
		} else {
			$this->add_check( $checks, 'keyword_intro', 'warning', __( 'Focus keyword does not appear at the start of the content.', 'scanvexa-seo' ) );
		}

		$in_heading = false;
		foreach ( $structure['headings'] as $heading ) {
			if ( Text::contains( $heading['text'], $keyword ) ) {
				$in_heading = true;
				break;
			}
		}
		if ( $in_heading ) {
			$score += 30;
			$this->add_check( $checks, 'keyword_heading', 'good', __( 'Focus keyword appears in a heading.', 'scanvexa-seo' ) );
		} else {
			$this->add_check( $checks, 'keyword_heading', 'warning', __( 'Focus keyword does not appear in any heading.', 'scanvexa-seo' ) );
		}

		$density_count = Text::occurrences( $text, $keyword );
		$word_count    = max( 1, $structure['word_count'] );
		$density       = ( $density_count / $word_count ) * 100;

		if ( $density >= 0.5 && $density <= 2.5 ) {
			$score += 30;
			$this->add_check( $checks, 'keyword_density', 'good', __( 'Keyword density is within a healthy range.', 'scanvexa-seo' ) );
		} else {
			$this->add_check( $checks, 'keyword_density', 'warning', __( 'Keyword density is too low or too high.', 'scanvexa-seo' ) );
		}

		return min( 100, $score );
	}

	/**
	 * @param array<string,mixed> $structure
	 * @param bool                $title_is_h1 The theme prints the page title as the H1.
	 */
	private function score_headings( array $structure, bool $title_is_h1, array &$checks ): int {
		$h1_count = count( array_filter( $structure['headings'], static fn( $h ) => 1 === $h['level'] ) );
		$has_h2   = count( array_filter( $structure['headings'], static fn( $h ) => 2 === $h['level'] ) ) > 0;

		$score = 100;

		if ( 0 === $h1_count && $title_is_h1 ) {
			$this->add_check( $checks, 'h1_single', 'good', __( 'The page title is the H1 heading.', 'scanvexa-seo' ) );
		} elseif ( 0 === $h1_count ) {
			$score -= 40;
			$this->add_check( $checks, 'h1_missing', 'bad', __( 'No H1 heading found.', 'scanvexa-seo' ) );
		} elseif ( $h1_count > 1 ) {
			$score -= 20;
			$this->add_check( $checks, 'h1_multiple', 'warning', __( 'Multiple H1 headings found — use only one per page.', 'scanvexa-seo' ) );
		} else {
			$this->add_check( $checks, 'h1_single', 'good', __( 'Exactly one H1 heading found.', 'scanvexa-seo' ) );
		}

		if ( $structure['word_count'] > 300 && ! $has_h2 ) {
			$score -= 20;
			$this->add_check( $checks, 'h2_missing', 'warning', __( 'Longer content should be broken up with H2 subheadings.', 'scanvexa-seo' ) );
		}

		return max( 0, $score );
	}

	/**
	 * @param array<string,mixed> $structure
	 */
	private function score_content_length( array $structure, array &$checks ): int {
		$count = $structure['word_count'];

		if ( $count < 100 ) {
			$this->add_check( $checks, 'content_thin', 'bad', __( 'Content is very thin (under 100 words).', 'scanvexa-seo' ) );
			return 10;
		}
		if ( $count < 300 ) {
			$this->add_check( $checks, 'content_short', 'warning', __( 'Content is shorter than the recommended 300 words.', 'scanvexa-seo' ) );
			return 50;
		}

		$this->add_check( $checks, 'content_length', 'good', __( 'Content length looks good.', 'scanvexa-seo' ) );

		return 100;
	}

	/**
	 * @param array<string,mixed> $structure
	 */
	private function score_images( array $structure, array &$checks ): int {
		$images = $structure['images'];

		if ( empty( $images ) ) {
			return 100; // No images is not a failure.
		}

		$missing = count( array_filter( $images, static fn( $img ) => ! $img['has_alt'] ) );

		if ( 0 === $missing ) {
			$this->add_check( $checks, 'images_alt', 'good', __( 'All images have ALT text.', 'scanvexa-seo' ) );
			return 100;
		}

		$this->add_check(
			$checks,
			'images_alt',
			'warning',
			sprintf(
				/* translators: %d: number of images missing alt text */
				_n( '%d image is missing ALT text.', '%d images are missing ALT text.', $missing, 'scanvexa-seo' ),
				$missing
			)
		);

		return (int) max( 0, round( 100 - ( $missing / count( $images ) ) * 100 ) );
	}

	/**
	 * @param array<string,mixed> $structure
	 */
	private function score_links( array $structure, array &$checks ): int {
		$internal = count( array_filter( $structure['links'], static fn( $l ) => $l['internal'] ) );

		if ( $internal > 0 ) {
			$this->add_check( $checks, 'internal_links', 'good', __( 'Content includes internal links.', 'scanvexa-seo' ) );
			return 100;
		}

		$this->add_check( $checks, 'internal_links_missing', 'warning', __( 'No internal links found in this content.', 'scanvexa-seo' ) );

		return 40;
	}

	/**
	 * A lightweight, dependency-free readability heuristic based on
	 * average sentence length and average word length — not a full
	 * Flesch-Kincaid implementation, but a useful directional signal.
	 *
	 * @param string              $text      Visible text of the page.
	 * @param array<string,mixed> $structure
	 */
	private function score_readability( string $text, array $structure, array &$checks ): int {
		if ( '' === $text ) {
			return 50;
		}

		// Also the full stops of Chinese, Japanese, Hindi, Arabic and Urdu.
		$sentences      = max( 1, (int) preg_match_all( '/[.!?…。！？।॥؟۔]+/u', $text ) );
		$words          = max( 1, $structure['word_count'] );
		$avg_sentence   = $words / $sentences;
		$avg_word_chars = mb_strlen( str_replace( ' ', '', $text ) ) / $words;

		$score = 100;

		if ( $avg_sentence > 25 ) {
			$score -= 30;
			$this->add_check( $checks, 'readability_sentences', 'warning', __( 'Sentences are long on average — consider shortening them.', 'scanvexa-seo' ) );
		} else {
			$this->add_check( $checks, 'readability_sentences', 'good', __( 'Sentence length looks reasonable.', 'scanvexa-seo' ) );
		}

		if ( $avg_word_chars > 6.5 ) {
			$score -= 20;
			$this->add_check( $checks, 'readability_words', 'warning', __( 'Vocabulary is complex on average — consider simpler words.', 'scanvexa-seo' ) );
		}

		return max( 0, $score );
	}
}
