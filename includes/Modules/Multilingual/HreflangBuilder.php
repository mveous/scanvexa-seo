<?php
/**
 * Pure hreflang logic: no WordPress calls except escaping in render(), so it
 * can be tested with stubs.
 *
 * @package Scvx\Modules\Multilingual
 */

namespace Scvx\Modules\Multilingual;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HreflangBuilder {

	/**
	 * en_GB => en-GB, de_DE_formal => de-DE, zh_Hans_CN => zh-Hans-CN, fr => fr.
	 */
	public static function bcp47( string $locale, string $fallback = '' ): string {
		$locale = trim( str_replace( '-', '_', $locale ) );
		if ( '' === $locale ) {
			$locale = $fallback;
		}
		$parts = array_values( array_filter( explode( '_', $locale ), 'strlen' ) );
		if ( ! $parts ) {
			return '';
		}
		$out = array( strtolower( $parts[0] ) );
		if ( isset( $parts[1] ) ) {
			if ( 4 === strlen( $parts[1] ) ) {
				$out[] = ucfirst( strtolower( $parts[1] ) );
				if ( isset( $parts[2] ) && 2 === strlen( $parts[2] ) ) {
					$out[] = strtoupper( $parts[2] );
				}
			} elseif ( 2 === strlen( $parts[1] ) ) {
				$out[] = strtoupper( $parts[1] );
			}
		}

		return implode( '-', $out );
	}

	/**
	 * @param array<int,array{code:string,locale:string}> $languages    All languages.
	 * @param array<string,string>                        $urls         Language code => URL, already filtered to
	 *                                                                  published and indexable translations.
	 * @param string                                      $default_code Language used for x-default.
	 * @return array<int,array{hreflang:string,href:string}> Empty when there is nothing to alternate.
	 */
	public static function build( array $languages, array $urls, string $default_code ): array {
		if ( count( $urls ) < 2 ) {
			return array();
		}
		$out = array();
		foreach ( $languages as $lang ) {
			$code = (string) ( $lang['code'] ?? '' );
			if ( '' === $code || empty( $urls[ $code ] ) ) {
				continue;
			}
			$tag = self::bcp47( (string) ( $lang['locale'] ?? '' ), $code );
			if ( '' !== $tag ) {
				$out[] = array( 'hreflang' => $tag, 'href' => (string) $urls[ $code ] );
			}
		}
		if ( '' !== $default_code && ! empty( $urls[ $default_code ] ) ) {
			$out[] = array( 'hreflang' => 'x-default', 'href' => (string) $urls[ $default_code ] );
		}

		return count( $out ) >= 2 ? $out : array();
	}

	/**
	 * @param array<int,array{hreflang:string,href:string}> $links
	 */
	public static function render( array $links ): string {
		$html = '';
		foreach ( $links as $link ) {
			$html .= '<link rel="alternate" hreflang="' . esc_attr( $link['hreflang'] ) . '" href="' . esc_url( $link['href'] ) . '" />' . "\n";
		}

		return $html;
	}
}
