<?php
/**
 * Static facade: adapter detection, options and shared lookups.
 *
 * @package Scvx\Modules\Multilingual
 */

namespace Scvx\Modules\Multilingual;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Multilingual {

	public const OPTION = 'scvx_multilingual';

	private static ?LanguageAdapter $adapter = null;
	private static bool $resolved            = false;

	/** Allows tests to inject a stub adapter. */
	public static function set_adapter( ?LanguageAdapter $adapter ): void {
		self::$adapter  = $adapter;
		self::$resolved = true;
	}

	/** First active supported adapter, or null. */
	public static function adapter(): ?LanguageAdapter {
		if ( ! self::$resolved ) {
			self::$resolved = true;
			foreach ( array( new PolylangAdapter(), new WpmlAdapter() ) as $candidate ) {
				if ( $candidate->is_active() ) {
					self::$adapter = $candidate;
					break;
				}
			}
		}

		return self::$adapter;
	}

	/**
	 * @return array{output_hreflang:?bool,x_default:string,sitemap:bool,ai:bool}
	 */
	public static function options(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		return array(
			// null = automatic: on only when the other plugin prints no hreflang itself.
			'output_hreflang' => array_key_exists( 'output_hreflang', $saved ) && null !== $saved['output_hreflang'] ? (bool) $saved['output_hreflang'] : null,
			'x_default'       => isset( $saved['x_default'] ) ? sanitize_key( (string) $saved['x_default'] ) : '',
			'sitemap'         => ! isset( $saved['sitemap'] ) || (bool) $saved['sitemap'],
			'ai'              => ! isset( $saved['ai'] ) || (bool) $saved['ai'],
		);
	}

	/**
	 * Sanitize and store posted settings (shared by the classic form and REST).
	 * `output_hreflang` is 'auto', '1' or '0'.
	 *
	 * @param array<string,mixed> $raw Unslashed input.
	 * @return array{output_hreflang:?bool,x_default:string,sitemap:bool,ai:bool}
	 */
	public static function save( array $raw ): array {
		$mode = isset( $raw['output_hreflang'] ) && is_scalar( $raw['output_hreflang'] ) ? sanitize_key( (string) $raw['output_hreflang'] ) : 'auto';

		update_option(
			self::OPTION,
			array(
				'output_hreflang' => 'auto' === $mode ? null : ( '1' === $mode ),
				'x_default'       => isset( $raw['x_default'] ) && is_scalar( $raw['x_default'] ) ? sanitize_key( (string) $raw['x_default'] ) : '',
				'sitemap'         => ! empty( $raw['sitemap'] ),
				'ai'              => ! empty( $raw['ai'] ),
			),
			false
		);

		return self::options();
	}

	/**
	 * Detected plugin, languages and translation coverage for the settings tab.
	 *
	 * @return array<string,mixed>
	 */
	public static function status(): array {
		$adapter = self::adapter();
		if ( ! $adapter ) {
			return array( 'active' => false );
		}

		$ids        = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'lang'           => '', // Polylang: all languages.
			)
		);
		$translated = 0;
		foreach ( $ids as $id ) {
			if ( count( $adapter->translations_of( (int) $id ) ) > 1 ) {
				++$translated;
			}
		}

		$languages = array();
		foreach ( $adapter->languages() as $lang ) {
			$languages[] = array(
				'code'     => $lang['code'],
				'name'     => $lang['name'],
				'hreflang' => HreflangBuilder::bcp47( $lang['locale'], $lang['code'] ),
			);
		}

		return array(
			'active'           => true,
			'plugin'           => $adapter->name(),
			'languages'        => $languages,
			'default_language' => (string) self::default_language(),
			'hreflang_active'  => self::hreflang_enabled(),
			'translated'       => $translated,
			'checked'          => count( $ids ),
		);
	}

	public static function hreflang_enabled(): bool {
		$adapter = self::adapter();
		if ( ! $adapter ) {
			return false;
		}
		$opt = self::options()['output_hreflang'];

		return null === $opt ? ! $adapter->outputs_hreflang() : $opt;
	}

	/** Language code of a post, or null when no multilingual plugin is active. */
	public static function language_of_post( int $post_id ): ?string {
		$adapter = self::adapter();

		return $adapter ? $adapter->language_of( $post_id ) : null;
	}

	public static function default_language(): ?string {
		$adapter = self::adapter();
		if ( ! $adapter ) {
			return null;
		}
		$chosen = self::options()['x_default'];
		foreach ( $adapter->languages() as $lang ) {
			if ( '' !== $chosen && $lang['code'] === $chosen ) {
				return $chosen;
			}
		}

		return $adapter->default_language();
	}

	/** A translation may be advertised when it is published and not noindex. */
	public static function is_indexable_post( int $post_id ): bool {
		return 'publish' === get_post_status( $post_id ) && '1' !== (string) get_post_meta( $post_id, '_scvx_robots_noindex', true );
	}

	/**
	 * hreflang links for a post (empty when nothing to alternate).
	 *
	 * @return array<int,array{hreflang:string,href:string}>
	 */
	public static function post_links( int $post_id ): array {
		$adapter = self::adapter();
		if ( ! $adapter ) {
			return array();
		}
		$urls = array();
		foreach ( $adapter->translations_of( $post_id ) as $code => $id ) {
			if ( self::is_indexable_post( (int) $id ) ) {
				$url = get_permalink( (int) $id );
				if ( $url ) {
					$urls[ (string) $code ] = $url;
				}
			}
		}

		return HreflangBuilder::build( $adapter->languages(), $urls, (string) self::default_language() );
	}

	/** @return array<int,array{hreflang:string,href:string}> */
	public static function term_links( int $term_id, string $taxonomy ): array {
		$adapter = self::adapter();
		if ( ! $adapter ) {
			return array();
		}
		$urls = array();
		foreach ( $adapter->term_translations_of( $term_id, $taxonomy ) as $code => $id ) {
			$url = get_term_link( (int) $id, $taxonomy );
			if ( ! is_wp_error( $url ) ) {
				$urls[ (string) $code ] = $url;
			}
		}

		return HreflangBuilder::build( $adapter->languages(), $urls, (string) self::default_language() );
	}

	/** @return array<int,array{hreflang:string,href:string}> */
	public static function home_links(): array {
		$adapter = self::adapter();
		if ( ! $adapter ) {
			return array();
		}
		$urls = array();
		foreach ( $adapter->languages() as $lang ) {
			if ( '' !== $lang['home_url'] ) {
				$urls[ $lang['code'] ] = $lang['home_url'];
			}
		}

		return HreflangBuilder::build( $adapter->languages(), $urls, (string) self::default_language() );
	}

	/**
	 * Ready-made xhtml:link lines for a sitemap <url> entry (for SitemapGenerator
	 * to call once it has a hook). Empty when disabled or not translated.
	 */
	public static function sitemap_alternates( int $post_id ): string {
		if ( ! self::options()['sitemap'] ) {
			return '';
		}
		$xml = '';
		foreach ( self::post_links( $post_id ) as $link ) {
			$xml .= "\t\t" . '<xhtml:link rel="alternate" hreflang="' . esc_attr( $link['hreflang'] ) . '" href="' . esc_url( $link['href'] ) . '" />' . "\n";
		}

		return $xml;
	}
}
