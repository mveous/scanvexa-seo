<?php
/**
 * Pulls links out of post HTML and edits them safely.
 *
 * Pure string/DOM helpers with no database access, so they are easy to test.
 *
 * @package Scvx\Modules\LinkHealth
 */

namespace Scvx\Modules\LinkHealth;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkExtractor {

	private const SKIP_SCHEMES = array( 'mailto', 'tel', 'javascript', 'sms', 'data', 'ftp', 'file', 'whatsapp', 'skype', 'callto', 'geo' );

	/**
	 * Find every checkable link in an HTML fragment.
	 *
	 * @param string $html Post content.
	 * @param string $home Site home URL (used to resolve relative links).
	 * @return array<int,array{url:string,anchor:string,internal:bool}> Unique by URL.
	 */
	public static function extract( string $html, string $home ): array {
		if ( '' === trim( $html ) || false === stripos( $html, '<a' ) ) {
			return array();
		}

		$prev = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$ok   = $dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		if ( ! $ok ) {
			return array();
		}

		$found = array();
		foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
			$href = trim( (string) $a->getAttribute( 'href' ) );
			$url  = self::normalize( $href, $home );
			if ( '' === $url || isset( $found[ $url ] ) ) {
				continue;
			}

			$anchor = trim( preg_replace( '/\s+/u', ' ', (string) $a->textContent ) ?? '' );
			if ( '' === $anchor ) {
				$anchor = $a->getElementsByTagName( 'img' )->length ? '[image]' : '';
			}

			$found[ $url ] = array(
				'url'      => $url,
				'anchor'   => mb_substr( $anchor, 0, 190 ),
				'internal' => self::is_internal( $url, $home ),
			);
		}

		return array_values( $found );
	}

	/**
	 * Turn an href into an absolute http(s) URL without fragment, or '' to skip it.
	 */
	public static function normalize( string $href, string $home ): string {
		$href = trim( html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $href || '#' === $href[0] ) {
			return '';
		}

		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $href, $m ) && ! preg_match( '#^https?://#i', $href ) ) {
			// Any other scheme (mailto:, tel:, javascript: ...) is not a page we can check.
			return '';
		}

		$parts = wp_parse_url( $home );
		$base  = ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );

		if ( 0 === strpos( $href, '//' ) ) {
			$href = ( $parts['scheme'] ?? 'http' ) . ':' . $href;
		} elseif ( '/' === $href[0] ) {
			$href = $base . $href;
		} elseif ( '?' === $href[0] ) {
			$href = trailingslashit( $home ) . $href;
		} elseif ( ! preg_match( '#^https?://#i', $href ) ) {
			$href = trailingslashit( $home ) . ltrim( $href, './' );
		}

		$href = preg_replace( '/#.*$/', '', $href ) ?? '';
		if ( '' === $href || ! wp_parse_url( $href, PHP_URL_HOST ) || strlen( $href ) > 2000 ) {
			return '';
		}

		return $href;
	}

	public static function is_internal( string $url, string $home ): bool {
		$a = self::bare_host( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$b = self::bare_host( (string) wp_parse_url( $home, PHP_URL_HOST ) );

		return '' !== $a && $a === $b;
	}

	private static function bare_host( string $host ): string {
		$host = strtolower( $host );

		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Replace the href of every link pointing at $old with $new (exact match
	 * on the normalised value; nothing else in the content is touched).
	 *
	 * @return array{0:string,1:int} New content and number of changed links.
	 */
	public static function replace_href( string $html, string $old, string $new, string $home ): array {
		$count = 0;
		$out   = preg_replace_callback(
			'/(<a\b[^>]*?\bhref\s*=\s*)(["\'])(.*?)\2/is',
			static function ( array $m ) use ( $old, $new, $home, &$count ) {
				if ( self::normalize( $m[3], $home ) !== $old ) {
					return $m[0];
				}
				++$count;

				return $m[1] . $m[2] . esc_url( $new ) . $m[2];
			},
			$html
		);

		return array( null === $out ? $html : $out, $count );
	}

	/**
	 * Remove the <a> wrapper of every link pointing at $old, keeping its inner HTML.
	 *
	 * @return array{0:string,1:int}
	 */
	public static function unlink( string $html, string $old, string $home ): array {
		$count = 0;
		$out   = preg_replace_callback(
			'/<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is',
			static function ( array $m ) use ( $old, $home, &$count ) {
				if ( self::normalize( $m[2], $home ) !== $old ) {
					return $m[0];
				}
				++$count;

				return $m[3];
			},
			$html
		);

		return array( null === $out ? $html : $out, $count );
	}
}
