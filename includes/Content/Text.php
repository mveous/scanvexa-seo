<?php
/**
 * Plain-text helpers shared by the public output, the scan and the editor
 * checks, so every part of the plugin reads a page the same way.
 *
 * @package Scvx\Content
 */

namespace Scvx\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Text {

	/** Stands in for "%" while WordPress sanitizes a value (a private-use character, never typed). */
	private const PERCENT = "\u{E000}";

	/** Tags that separate words without a space in the source ("<li>One</li><li>Two</li>"). */
	private const BLOCK_TAGS = '#<(?:/?(?:p|div|h[1-6]|li|ul|ol|dl|dt|dd|tr|td|th|table|blockquote|figure|figcaption|section|article|header|footer|main|aside|nav|pre|address|form|details|summary)|br|hr)\b[^>]*>#i';

	/**
	 * Visible text of a piece of HTML: no tags, no entities, single spaces.
	 * The result is text, not markup: escape it on output.
	 *
	 * @param mixed $html
	 */
	public static function plain( $html ): string {
		$text = self::strip( $html, ' ' );

		// The u modifier fails on invalid UTF-8: fall back to ASCII spaces.
		return trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) ?? (string) preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * Like plain(), with every paragraph, heading and list item on a line of its own.
	 *
	 * @param mixed $html
	 */
	public static function lines( $html ): string {
		$lines = array_map( array( self::class, 'plain' ), explode( "\n", self::strip( $html, "\n" ) ) );

		return implode( "\n", array_filter( $lines, static fn( string $line ): bool => '' !== $line ) );
	}

	/**
	 * Remove tags and decode entities; $separator goes where a block starts or ends.
	 *
	 * @param mixed $html
	 */
	private static function strip( $html, string $separator ): string {
		$text = (string) $html;
		if ( false !== strpos( $text, '<' ) ) {
			$text = wp_strip_all_tags( (string) preg_replace( self::BLOCK_TAGS, $separator . '$0', $text ) );
		}

		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Short public summary of a post: its excerpt, else the start of its content.
	 * Empty for a password-protected post, whose text visitors cannot see.
	 */
	public static function summary( \WP_Post $post, int $words = 30 ): string {
		if ( '' !== (string) $post->post_password ) {
			return '';
		}

		$source = '' !== trim( (string) $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
		$text   = wp_trim_words( self::plain( self::without_shortcodes( (string) $source ) ), $words, '…' );

		// Text without spaces (Chinese, Japanese, Thai) counts as one long word.
		$limit = $words * 10;

		return mb_strlen( $text ) > $limit ? rtrim( mb_substr( $text, 0, $limit ) ) . '…' : $text;
	}

	/**
	 * Remove shortcodes the way a visitor would never see them. When a page
	 * builder keeps the whole text inside its shortcodes, only the tags go.
	 */
	public static function without_shortcodes( string $content ): string {
		// Block comments hold JSON that can contain square brackets.
		$content = (string) preg_replace( '/<!--.*?-->/s', '', $content );
		if ( false === strpos( $content, '[' ) ) {
			return $content;
		}

		$text = self::without_unknown_shortcodes( strip_shortcodes( $content ) );

		return '' !== self::plain( $text ) ? $text : self::without_unknown_shortcodes( $content );
	}

	/**
	 * Tags of shortcodes that are not registered (any more). Ordinary text in
	 * brackets, such as "[sic]" or "[1]", stays.
	 */
	private static function without_unknown_shortcodes( string $content ): string {
		return (string) preg_replace_callback(
			'#\[(/?)([a-zA-Z][\w-]*)([^\[\]]*)\]#',
			static function ( array $m ): string {
				$is_shortcode = '' !== $m[1] || shortcode_exists( $m[2] ) || false !== strpos( $m[3], '=' ) || false !== strpbrk( $m[2], '_-' );

				return $is_shortcode ? '' : $m[0];
			},
			$content
		);
	}

	/**
	 * Sanitize one line of text. WordPress drops "%" followed by two hex digits,
	 * which turns %category% into "tegory%" and "20%ab" into "20": keep them.
	 *
	 * Takes one argument on purpose: it is also used as a meta sanitize
	 * callback, which WordPress calls with more.
	 *
	 * @param mixed $value
	 */
	public static function sanitize_line( $value ): string {
		return self::sanitize( $value, 'sanitize_text_field' );
	}

	/**
	 * Sanitize text that may have several lines (see sanitize_line()).
	 *
	 * @param mixed $value
	 */
	public static function sanitize_lines( $value ): string {
		return self::sanitize( $value, 'sanitize_textarea_field' );
	}

	/**
	 * @param mixed $value
	 */
	private static function sanitize( $value, callable $sanitizer ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = str_replace( array( self::PERCENT, '%' ), array( '', self::PERCENT ), (string) $value );

		return str_replace( self::PERCENT, '%', (string) $sanitizer( $value ) );
	}

	/**
	 * Number of words in any language. Scripts written without spaces are
	 * estimated from their characters.
	 *
	 * @param mixed $html Text or HTML.
	 */
	public static function count_words( $html ): int {
		$text = self::plain( $html );
		if ( '' === $text ) {
			return 0;
		}

		$words = 0;
		foreach ( array(
			'/[\p{Han}\p{Hiragana}\p{Katakana}\x{30FC}]/u' => 2,
			'/[\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u' => 5,
		) as $pattern => $characters_per_word ) {
			$text = preg_replace( $pattern, ' ', $text, -1, $characters );
			if ( null === $text ) {
				return str_word_count( self::plain( $html ) ); // Invalid UTF-8.
			}
			$words += (int) ceil( $characters / $characters_per_word );
		}

		return $words + (int) preg_match_all( "/[\p{L}\p{N}][\p{L}\p{M}\p{N}'’\-]*/u", $text );
	}

	/** Whether $text contains $phrase, ignoring case in any script. */
	public static function contains( string $text, string $phrase ): bool {
		return self::occurrences( $text, $phrase ) > 0;
	}

	/** How often $phrase appears in $text, ignoring case in any script. */
	public static function occurrences( string $text, string $phrase ): int {
		$phrase = trim( $phrase );

		return '' === $phrase ? 0 : substr_count( mb_strtolower( $text, 'UTF-8' ), mb_strtolower( $phrase, 'UTF-8' ) );
	}

	/**
	 * The content of a post as a visitor gets it. Shortcodes and blocks read the
	 * current post, and some print instead of returning, so the post is set up
	 * first and printed output is collected rather than sent.
	 */
	public static function render( \WP_Post $post ): string {
		$previous = $GLOBALS['post'] ?? null;
		$level    = ob_get_level();
		$html     = '';

		ob_start();
		try {
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored below.
			setup_postdata( $post );
			$html = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
		} finally {
			$printed = '';
			while ( ob_get_level() > $level ) {
				$printed = (string) ob_get_clean() . $printed;
			}
			$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back what was there.
			if ( $previous instanceof \WP_Post ) {
				setup_postdata( $previous );
			}
		}

		return $printed . $html;
	}
}
