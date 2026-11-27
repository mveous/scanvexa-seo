<?php
/**
 * Polylang adapter (pll_* functions).
 *
 * @package Scvx\Modules\Multilingual
 */

namespace Scvx\Modules\Multilingual;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PolylangAdapter implements LanguageAdapter {

	public function name(): string {
		return 'Polylang';
	}

	public function is_active(): bool {
		return function_exists( 'pll_languages_list' ) && function_exists( 'pll_get_post_translations' );
	}

	public function current_language(): ?string {
		$code = function_exists( 'pll_current_language' ) ? pll_current_language() : false;

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	public function default_language(): ?string {
		$code = function_exists( 'pll_default_language' ) ? pll_default_language() : false;

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	public function languages(): array {
		if ( ! $this->is_active() ) {
			return array();
		}
		$slugs   = array_values( (array) pll_languages_list( array( 'fields' => 'slug' ) ) );
		$locales = array_values( (array) pll_languages_list( array( 'fields' => 'locale' ) ) );
		$names   = array_values( (array) pll_languages_list( array( 'fields' => 'name' ) ) );
		$out     = array();
		foreach ( $slugs as $i => $slug ) {
			$out[] = array(
				'code'     => (string) $slug,
				'locale'   => (string) ( $locales[ $i ] ?? $slug ),
				'name'     => (string) ( $names[ $i ] ?? $slug ),
				'home_url' => function_exists( 'pll_home_url' ) ? (string) pll_home_url( (string) $slug ) : home_url( '/' ),
			);
		}

		return $out;
	}

	public function translations_of( int $post_id ): array {
		return function_exists( 'pll_get_post_translations' ) ? array_map( 'intval', (array) pll_get_post_translations( $post_id ) ) : array();
	}

	public function term_translations_of( int $term_id, string $taxonomy ): array {
		return function_exists( 'pll_get_term_translations' ) ? array_map( 'intval', (array) pll_get_term_translations( $term_id ) ) : array();
	}

	public function language_of( int $post_id ): ?string {
		$code = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post_id ) : false;

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	public function outputs_hreflang(): bool {
		return true;
	}

	public function disable_native_hreflang(): void {
		// Documented Polylang filter: an empty list makes it print nothing.
		add_filter( 'pll_rel_hreflang_attributes', '__return_empty_array', 100 );
	}
}
