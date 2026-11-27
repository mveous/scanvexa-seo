<?php
/**
 * WPML adapter (wpml_* filters).
 *
 * @package Scvx\Modules\Multilingual
 */

namespace Scvx\Modules\Multilingual;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WpmlAdapter implements LanguageAdapter {

	public function name(): string {
		return 'WPML';
	}

	public function is_active(): bool {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	public function current_language(): ?string {
		$code = apply_filters( 'wpml_current_language', null );

		return is_string( $code ) && '' !== $code && 'all' !== $code ? $code : null;
	}

	public function default_language(): ?string {
		$code = apply_filters( 'wpml_default_language', null );

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	public function languages(): array {
		$list = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $code => $lang ) {
			$lang  = (array) $lang;
			$out[] = array(
				'code'     => (string) $code,
				'locale'   => (string) ( $lang['default_locale'] ?? $code ),
				'name'     => (string) ( $lang['native_name'] ?? $code ),
				'home_url' => (string) apply_filters( 'wpml_permalink', home_url( '/' ), (string) $code ),
			);
		}

		return $out;
	}

	public function translations_of( int $post_id ): array {
		$type = get_post_type( $post_id );
		if ( ! $type ) {
			return array();
		}
		$out = array();
		foreach ( $this->languages() as $lang ) {
			$id = apply_filters( 'wpml_object_id', $post_id, $type, false, $lang['code'] );
			if ( $id ) {
				$out[ $lang['code'] ] = (int) $id;
			}
		}

		return $out;
	}

	public function term_translations_of( int $term_id, string $taxonomy ): array {
		$out = array();
		foreach ( $this->languages() as $lang ) {
			$id = apply_filters( 'wpml_object_id', $term_id, $taxonomy, false, $lang['code'] );
			if ( $id ) {
				$out[ $lang['code'] ] = (int) $id;
			}
		}

		return $out;
	}

	public function language_of( int $post_id ): ?string {
		$details = apply_filters( 'wpml_post_language_details', null, $post_id );
		$code    = is_array( $details ) ? ( $details['language_code'] ?? '' ) : '';

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	public function outputs_hreflang(): bool {
		return true;
	}

	public function disable_native_hreflang(): void {
		// WPML passes its language => URL map through this filter before printing.
		add_filter( 'wpml_hreflangs', '__return_empty_array', 100 );
	}
}
