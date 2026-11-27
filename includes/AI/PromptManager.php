<?php
/**
 * Central home for every AI prompt used by the plugin.
 *
 * No other class should build a raw prompt string — they call one of the
 * `for_*()` methods here and get back a {system, user} pair plus the
 * generation options (temperature, JSON mode, etc.) appropriate for that
 * feature. This keeps prompts versioned, reviewable in one place, and
 * consistently token-optimized (all free-form content is truncated
 * before injection).
 *
 * @package Scvx\AI
 */

namespace Scvx\AI;

use Scvx\DataSharing\Inventory;
use Scvx\DataSharing\Policy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PromptManager {

	private const PROMPT_VERSION = '1';

	/** @var array<string,int> Data type id => characters included in the prompt being built (no content). */
	private array $sent = array();

	/** @var string[] Data type ids the admin opted out of that would otherwise have been included. */
	private array $omitted = array();

	/*
	 * max_tokens is an upper bound, not a target: the length of each answer is set
	 * by the prompt and re-validated/capped by the generators. The bounds are
	 * generous because "thinking" models (e.g. Gemini 2.5) spend part of the same
	 * budget on hidden reasoning; with a tiny limit they return nothing, or a
	 * sentence cut off after two words.
	 */

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_title( array $context ): array {
		$system = $this->base_system_prompt() . "\n"
			. __( 'Write a single SEO title tag. 50-60 characters. No quotation marks. No clickbait. Reflect the page content and target keyword accurately.', 'scanvexa-seo' );

		$user = $this->render_context( $context, array( 'content_title', 'excerpt', 'focus_keyword', 'site_name' ) )
			. "\n\n" . __( 'Return only the title text, nothing else.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.5,
				'max_tokens'  => 1024,
				'json'        => false,
			),
		);
	}

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_meta_description( array $context ): array {
		$system = $this->base_system_prompt() . "\n"
			. __( 'Write a single SEO meta description. 140-160 characters. Active voice, includes the target keyword naturally, ends with a reason to click. No quotation marks.', 'scanvexa-seo' );

		$user = $this->render_context( $context, array( 'content_title', 'excerpt', 'focus_keyword', 'site_name' ) )
			. "\n\n" . __( 'Return only the meta description text, nothing else.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.5,
				'max_tokens'  => 1024,
				'json'        => false,
			),
		);
	}

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_alt_text( array $context ): array {
		$system = $this->base_system_prompt() . "\n"
			. __( 'Write concise, descriptive ALT text for an image, for accessibility and SEO. Describe what is visually in the image. Under 125 characters. No "image of" or "picture of" prefixes. No filler.', 'scanvexa-seo' );

		// Same opt-out rules as render_context(): an excluded field is left out entirely.
		$parts = array();
		if ( ! empty( $context['file_name'] ) && $this->allow( 'file_name' ) ) {
			$value   = $this->truncate( (string) $context['file_name'], 120 );
			$parts[] = sprintf( 'File name: %s', $value );
			$this->note( 'file_name', $value );
		}
		if ( ! empty( $context['surrounding_context'] ) && $this->allow( 'surrounding_context' ) ) {
			$value   = $this->truncate( (string) $context['surrounding_context'], 500 );
			$parts[] = sprintf( "Surrounding page context:\n%s", $value );
			$this->note( 'surrounding_context', $value );
		}
		if ( ! empty( $context['content_title'] ) && $this->allow( 'content_title' ) ) {
			$value   = $this->truncate( (string) $context['content_title'], 200 );
			$parts[] = sprintf( 'Page title: %s', $value );
			$this->note( 'content_title', $value );
		}

		$user = implode( "\n", $parts ) . "\n\n" . __( 'Return only the ALT text, nothing else.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.3,
				'max_tokens'  => 512,
				'json'        => false,
			),
		);
	}

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_keyword_suggestions( array $context ): array {
		$system = $this->base_system_prompt() . "\n"
			. __( 'Suggest relevant SEO keyword phrases for the given content. Mix short-tail and long-tail phrases. Favor realistic search intent over generic terms.', 'scanvexa-seo' );

		$user = $this->render_context( $context, array( 'content_title', 'excerpt', 'site_name' ) )
			. "\n\n" . __( 'Return strict JSON: {"keywords": [{"keyword": string, "intent": "informational|transactional|navigational|commercial", "priority": "high|medium|low"}]}. Suggest at most 10 keywords.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.4,
				'max_tokens'  => 2048,
				'json'        => true,
			),
		);
	}

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_basic_schema( array $context ): array {
		$type   = $context['schema_type'] ?? 'Article';
		$system = $this->base_system_prompt() . "\n"
			. sprintf(
				/* translators: %s: schema.org type */
				__( 'Generate schema.org JSON-LD of type "%s" for the given content. Use only fields you can support from the provided context — never invent facts, prices, ratings, or reviews.', 'scanvexa-seo' ),
				$type
			);

		$user = $this->render_context( $context, array( 'content_title', 'excerpt', 'url', 'author', 'published_date', 'modified_date', 'site_name' ) )
			. "\n\n" . __( 'Return strict JSON representing only the value of "@graph" or the schema object itself — no markdown fences, no commentary.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.2,
				'max_tokens'  => 4096,
				'json'        => true,
			),
		);
	}

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_content_analysis( array $context ): array {
		$system = $this->base_system_prompt() . "\n"
			. __( 'You are analyzing on-page SEO. Identify missing topics, weak structure, and search-intent mismatches. Be specific and actionable, not generic.', 'scanvexa-seo' );

		$user = $this->render_context( $context, array( 'content_title', 'body', 'focus_keyword' ) )
			. "\n\n" . __( 'Return strict JSON: {"summary": string, "issues": [string], "recommendations": [string]}. Limit to the 5 most important issues and 5 most important recommendations.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.3,
				'max_tokens'  => 4096,
				'json'        => true,
			),
		);
	}

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_excerpt( array $context ): array {
		$system = $this->base_system_prompt() . "\n"
			. __( 'Write a single plain-text excerpt that summarises the page for a reader. 80-160 characters. Natural wording, no quotation marks, no emoji, no clickbait. Use only facts present in the content.', 'scanvexa-seo' );

		$user = $this->render_context( $context, array( 'content_title', 'body', 'focus_keyword' ) )
			. "\n\n" . __( 'Return only the excerpt text, nothing else.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.4,
				'max_tokens'  => 1024,
				'json'        => false,
			),
		);
	}

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_grammar( array $context ): array {
		$system = $this->base_system_prompt() . "\n"
			. __( 'You are a careful proofreader. Find only clear spelling mistakes, typos, repeated words and grammar errors in the text. Do not change style, tone, facts or word choice, and do not fix anything that is merely a matter of taste. Each fix must quote the original text exactly, including 3-5 words of surrounding context, so it can be found and replaced.', 'scanvexa-seo' );

		$user = $this->render_context( $context, array( 'body' ) )
			. "\n\n" . __( 'Return strict JSON: {"fixes": [{"find": string, "replace": string}]}. "find" must be copied character-for-character from the text. Return at most 8 fixes, or {"fixes": []} if the text is clean.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.1,
				'max_tokens'  => 8192,
				'json'        => true,
			),
		);
	}

	/**
	 * @return array{system:string,user:string,options:array<string,mixed>}
	 */
	public function for_internal_links( array $context ): array {
		$system = $this->base_system_prompt() . "\n"
			. __( 'You suggest internal links. From the list of candidate pages, choose only those that are clearly useful to a reader of this page, and for each give an anchor phrase of 2-6 words that already appears word-for-word in the text. Never invent pages, URLs or anchor text.', 'scanvexa-seo' );

		$user = $this->render_context( $context, array( 'content_title', 'body', 'link_candidates' ) )
			. "\n\n" . __( 'Return strict JSON: {"links": [{"candidate_id": number, "anchor": string}]}. Choose at most 3 links, each with a different candidate, or {"links": []} if none fit.', 'scanvexa-seo' );

		return array(
			'system'  => $system,
			'user'    => $user,
			'payload' => $this->payload( $system, $user ),
			'options' => array(
				'temperature' => 0.2,
				'max_tokens'  => 4096,
				'json'        => true,
			),
		);
	}

	private function base_system_prompt(): string {
		if ( Policy::is_excluded( 'site_identity' ) ) {
			// Opted out: no site name or language leaves the site.
			$this->omitted[] = 'site_identity';

			return (string) apply_filters(
				'scvx/base_system_prompt',
				sprintf(
					/* translators: %s: prompt version */
					__( 'You are the AI SEO assistant inside the Scanvexa SEO — AI Website Analyzer WordPress plugin. Be precise, factual, and never invent information not present in the provided context. [prompt v%s]', 'scanvexa-seo' ),
					self::PROMPT_VERSION
				)
			);
		}

		$site_name = get_bloginfo( 'name' );
		$language  = get_bloginfo( 'language' );
		$this->sent['site_identity'] = strlen( (string) $site_name ) + strlen( (string) $language );

		$prompt = sprintf(
			/* translators: 1: site name, 2: content language, 3: prompt version */
			__( "You are the AI SEO assistant inside the Scanvexa SEO — AI Website Analyzer WordPress plugin, working on the website \"%1\$s\". Respond in the site's content language (%2\$s). Be precise, factual, and never invent information not present in the provided context. [prompt v%3\$s]", 'scanvexa-seo' ),
			$site_name,
			$language,
			self::PROMPT_VERSION
		);

		/**
		 * Filters the base system prompt injected into every AI request.
		 *
		 * @param string $prompt
		 */
		return (string) apply_filters( 'scvx/base_system_prompt', $prompt );
	}

	/**
	 * Render a whitelist of context keys as a compact, labeled block,
	 * truncating any free-form text fields to keep token usage low.
	 *
	 * @param array<string,mixed> $context
	 * @param string[]            $keys
	 */
	private function render_context( array $context, array $keys ): string {
		$limits = array(
			'body'            => 4000,
			'excerpt'         => 800,
			'link_candidates' => 2500,
		);

		$lines = array();

		foreach ( $keys as $key ) {
			if ( empty( $context[ $key ] ) ) {
				continue;
			}

			// Opt-outs are enforced here, the single place prompt fields are assembled.
			if ( ! $this->allow( $key ) ) {
				continue;
			}

			$value = (string) $context[ $key ];
			$limit = $limits[ $key ] ?? 300;
			$value = $this->truncate( $value, $limit );
			$this->note( $key, $value );

			$lines[] = sprintf( '%s: %s', ucwords( str_replace( '_', ' ', $key ) ), $value );
		}

		return implode( "\n", $lines );
	}

	/**
	 * May this prompt field be sent? Records the omission when it may not.
	 */
	private function allow( string $field ): bool {
		if ( Policy::field_allowed( $field ) ) {
			return true;
		}

		$type = Inventory::field_map()[ $field ] ?? '';
		if ( '' !== $type && ! in_array( $type, $this->omitted, true ) ) {
			$this->omitted[] = $type;
		}

		return false;
	}

	/**
	 * Remember how many characters of a data type went into the prompt. Only the
	 * length is kept, never the text.
	 */
	private function note( string $field, string $value ): void {
		$type = Inventory::field_map()[ $field ] ?? '';
		if ( '' !== $type ) {
			$this->sent[ $type ] = ( $this->sent[ $type ] ?? 0 ) + strlen( $value );
		}
	}

	/**
	 * Content-free summary of the prompt just built, for the data-sharing log:
	 * which data types it contains, their sizes, and which were left out
	 * because of an opt-out. Resets the collectors for the next prompt.
	 *
	 * @return array{fields:array<string,int>,omitted:string[],system_chars:int,user_chars:int}
	 */
	private function payload( string $system, string $user ): array {
		$summary = array(
			'fields'       => $this->sent,
			'omitted'      => array_values( array_unique( $this->omitted ) ),
			'system_chars' => strlen( $system ),
			'user_chars'   => strlen( $user ),
		);

		$this->sent    = array();
		$this->omitted = array();

		return $summary;
	}

	private function truncate( string $text, int $max_chars ): string {
		$text = wp_strip_all_tags( $text );

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $max_chars ) {
			return mb_substr( $text, 0, $max_chars ) . '…';
		}

		if ( strlen( $text ) > $max_chars ) {
			return substr( $text, 0, $max_chars ) . '…';
		}

		return $text;
	}
}
