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
	 * @return array<string,string> Variable name => description (for the settings help text).
	 */
	public static function documented(): array {
		return array(
			'title'            => __( 'Title of the post, page, term or archive', 'scanvexa-seo' ),
			'sitename'         => __( 'Site title', 'scanvexa-seo' ),
			'tagline'          => __( 'Site tagline', 'scanvexa-seo' ),
			'sep'              => __( 'Title separator (SEO tab)', 'scanvexa-seo' ),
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

		$out = (string) preg_replace_callback(
			'/%%?([a-z_]+)%%?/i',
			static function ( array $m ) use ( $vars ) {
				$name = strtolower( $m[1] );

				return array_key_exists( $name, $vars ) ? (string) $vars[ $name ] : $m[0];
			},
			$template
		);

		return self::tidy( $out, (string) ( $vars['sep'] ?? '' ) );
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
