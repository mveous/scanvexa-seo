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
	 *     links: array<int,array{href:string,text:string,internal:bool,scheme:string,has_image:bool}>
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

		// Headings in document order (needed to detect skipped levels).
		$xpath = new \DOMXPath( $dom );
		foreach ( $xpath->query( '//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]' ) as $node ) {
			$result['headings'][] = array(
				'level' => (int) substr( $node->nodeName, 1 ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
				'text'  => trim( $node->textContent ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
			);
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
}
