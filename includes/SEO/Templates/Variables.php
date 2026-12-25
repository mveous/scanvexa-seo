<?php
/**
 * Replaces %variable% placeholders in SEO title / description templates.
 * Accepts both %name% and the %%name%% form used by other SEO plugins, and
 * leaves unknown placeholders untouched so ordinary text such as "100% off"
 * is never mangled. Pure string logic.
 *
 * @package Scvx\SEO\Templates
 */

namespace Scvx\SEO\Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Variables {

	/**
	 * Separators that rarely belong to a title. tidy() also drops these when they
	 * are typed straight into a template, as in "%title% - %sitename%".
	 */
	private const COMMON_SEPARATORS = array( '-', '–', '—', ':', '·', '•', '*', '⋆', '|', '~', '«', '»', '>', '<' );

	/**
	 * @return array<string,string> Variable name => description (for the settings help text).
	 */
	public static function documented(): array {
		return array(
			'title'            => __( 'Title of the post, page, term or archive', 'scanvexa-seo' ),
			'sitename'         => __( 'Site title', 'scanvexa-seo' ),
			'tagline'          => __( 'Site tagline', 'scanvexa-seo' ),
			'sep'              => __( 'Title separator (Site basics)', 'scanvexa-seo' ),
			'excerpt'          => __( 'Excerpt or start of the content', 'scanvexa-seo' ),
			'date'             => __( 'Publish date', 'scanvexa-seo' ),
			'modified'         => __( 'Last modified date', 'scanvexa-seo' ),
			'author'           => __( 'Author display name', 'scanvexa-seo' ),
			'category'         => __( 'First category of the post', 'scanvexa-seo' ),
			'term'             => __( 'Current category/tag/term name', 'scanvexa-seo' ),
			'term_description' => __( 'Current term description', 'scanvexa-seo' ),
			'post_type'        => __( 'Post type label', 'scanvexa-seo' ),
			'search'           => __( 'Search query', 'scanvexa-seo' ),
			'page'             => __( 'Page number, e.g. "Page 2 of 5" (empty on page 1)', 'scanvexa-seo' ),
			'currentyear'      => __( 'Current year', 'scanvexa-seo' ),
		);
	}

	/**
	 * @param array<string,string> $vars Known variable values.
	 */
	public static function replace( string $template, array $vars ): string {
		if ( false === strpos( $template, '%' ) ) {
			return trim( $template );
		}

		// Any other separator could also be part of a title or site name ("by" in
		// "Derby"), so a stand-in character marks the ones that came from %sep%.
		$sep  = (string) ( $vars['sep'] ?? '' );
		$mark = '' === $sep || in_array( $sep, self::COMMON_SEPARATORS, true ) ? $sep : "\x1F";
		if ( isset( $vars['sep'] ) ) {
			$vars['sep'] = $mark;
		}

		$out = (string) preg_replace_callback(
			'/%%?([a-z_]+)%%?/i',
			static function ( array $m ) use ( $vars ) {
				$name = strtolower( $m[1] );

				return array_key_exists( $name, $vars ) ? (string) $vars[ $name ] : $m[0];
			},
			$template
		);

		return str_replace( $mark, $sep, self::tidy( $out, $mark ) );
	}

	/**
	 * Collapse whitespace and drop a separator left dangling by an empty
	 * variable (e.g. an empty %title% in "%title% - Site").
	 */
	private static function tidy( string $text, string $sep ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		if ( '' === $sep ) {
			return $text;
		}

		$quoted = preg_quote( $sep, '/' );
		$text   = (string) preg_replace( '/(?:\s*' . $quoted . '\s*){2,}/u', ' ' . $sep . ' ', $text );

		return trim( (string) preg_replace( '/^\s*' . $quoted . '\s*|\s*' . $quoted . '\s*$/u', '', $text ) );
	}
}
