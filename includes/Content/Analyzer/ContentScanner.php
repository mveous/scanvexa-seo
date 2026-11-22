<?php
/**
 * Parses rendered post HTML into structural facts (headings, images,
 * links, word count) that SeoAnalyzer and SiteAuditor both build on.
 * Pure, stateless, no I/O — safe to call as often as needed.
 *
 * @package Scvx\Content\Analyzer
 */

namespace Scvx\Content\Analyzer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ContentScanner {

	/**
	 * @return array{
	 *     word_count:int,
	 *     paragraph_count:int,
	 *     headings: array<int,array{level:int,text:string}>,
	 *     images: array<int,array{src:string,alt:string,has_alt:bool}>,
	 *     links: array<int,array{href:string,text:string,internal:bool,scheme:string,has_image:bool}>,
	 *     paragraphs: array<int,array{words:int,after_heading:bool,is_lead:bool}>,
	 *     list_count:int,
	 *     table_count:int,
	 *     jsonld_types:string[]
	 * }
	 */
	public function analyze( string $html ): array {
		$plain_text = trim( wp_strip_all_tags( $html ) );
		$word_count = '' === $plain_text ? 0 : str_word_count( $plain_text );

		$result = array(
			'word_count'      => $word_count,
			'paragraph_count' => 0,
			'headings'        => array(),
			'images'          => array(),
			'links'           => array(),
			'paragraphs'      => array(),
			'list_count'      => 0,
			'table_count'     => 0,
			'jsonld_types'    => array(),
		);

		if ( '' === trim( $html ) ) {
			return $result;
		}

		$dom = new \DOMDocument();
		$internal_errors = libxml_use_internal_errors( true );

		$dom->loadHTML(
			'<?xml encoding="utf-8" ?><div id="scvx-root">' . $html . '</div>',
			LIBXML_NOERROR | LIBXML_NOWARNING
		);

		libxml_clear_errors();
		libxml_use_internal_errors( $internal_errors );

		$result['paragraph_count'] = $dom->getElementsByTagName( 'p' )->length;
		$result['jsonld_types']    = $this->jsonld_types( $html );

		// Headings in document order (needed to detect skipped levels).
		$xpath = new \DOMXPath( $dom );
		foreach ( $xpath->query( '//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]' ) as $node ) {
			$result['headings'][] = array(
				'level' => (int) substr( $node->nodeName, 1 ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
				'text'  => trim( $node->textContent ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
			);
		}

		// Paragraph facts for answer-readiness checks: length, whether the paragraph
		// directly follows a heading, and whether it is the first paragraph.
		foreach ( $xpath->query( '//p' ) as $i => $node ) {
			$text = trim( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
			if ( '' === $text ) {
				continue;
			}
			$prev = $xpath->query( 'preceding-sibling::*[1]', $node )->item( 0 );

			$result['paragraphs'][] = array(
				'words'         => (int) preg_match_all( '/\S+/u', $text ),
				'after_heading' => $prev instanceof \DOMElement && 1 === preg_match( '/^h[1-6]$/', $prev->nodeName ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
				'is_lead'       => empty( $result['paragraphs'] ),
			);
		}

		// A list counts when it has at least two items; a table when it has at least two rows.
		foreach ( $xpath->query( '//ul | //ol' ) as $node ) {
			if ( $xpath->query( './li', $node )->length >= 2 ) {
				++$result['list_count'];
			}
		}
		foreach ( $xpath->query( '//table' ) as $node ) {
			if ( $xpath->query( './/tr', $node )->length >= 2 ) {
				++$result['table_count'];
			}
		}

		$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		foreach ( $dom->getElementsByTagName( 'img' ) as $node ) {
			/** @var \DOMElement $node */
			$alt = $node->hasAttribute( 'alt' ) ? trim( $node->getAttribute( 'alt' ) ) : '';
			$result['images'][] = array(
				'src'     => $node->getAttribute( 'src' ),
				'alt'     => $alt,
				'has_alt' => '' !== $alt,
			);
		}

		foreach ( $dom->getElementsByTagName( 'a' ) as $node ) {
			/** @var \DOMElement $node */
			$href = trim( $node->getAttribute( 'href' ) );
			if ( '' === $href || 0 === strpos( $href, '#' ) ) {
				continue;
			}

			// mailto:, tel:, javascript: etc. are not page links.
			if ( preg_match( '#^(mailto|tel|sms|javascript|data):#i', $href ) ) {
				continue;
			}

			// Internal means the link's host is this site's host; a link with no
			// host (relative) is internal. Substring matching would misclassify
			// protocol-relative links and URLs that merely contain the home URL.
			$host   = wp_parse_url( $href, PHP_URL_HOST );
			$host   = is_string( $host ) ? strtolower( $host ) : '';
			$scheme = wp_parse_url( $href, PHP_URL_SCHEME );

			$result['links'][] = array(
				'href'      => $href,
				'text'      => trim( $node->textContent ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
				'internal'  => '' === $host || $host === $home_host,
				'scheme'    => is_string( $scheme ) ? strtolower( $scheme ) : '',
				'has_image' => $node->getElementsByTagName( 'img' )->length > 0,
			);
		}

		return $result;
	}
	/**
	 * schema.org @type values declared in JSON-LD blocks embedded in the content.
	 *
	 * @return string[]
	 */
	private function jsonld_types( string $html ): array {
		$types = array();

		if ( ! preg_match_all( '#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $matches ) ) {
			return $types;
		}

		$walk = static function ( $node ) use ( &$walk, &$types ): void {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( isset( $node['@type'] ) ) {
				foreach ( (array) $node['@type'] as $type ) {
					if ( is_string( $type ) ) {
						$types[] = $type;
					}
				}
			}
			foreach ( $node as $child ) {
				$walk( $child );
			}
		};

		foreach ( $matches[1] as $json ) {
			$walk( json_decode( trim( $json ), true ) );
		}

		return array_values( array_unique( $types ) );
	}
}
