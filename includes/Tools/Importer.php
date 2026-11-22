<?php
/**
 * One-click migration of per-post SEO data from other SEO plugins (Yoast SEO,
 * Rank Math, SEOPress). It only COPIES: the other plugin's data is never
 * modified or deleted, and by default only empty Scanvexa fields are filled so
 * running it twice, or after editing, never overwrites your own work.
 *
 * Meta key names below are the ones those plugins are documented/known to use;
 * if a vendor renames a key, that field is skipped, not guessed.
 *
 * @package Scvx\Tools
 */

namespace Scvx\Tools;

use Scvx\Core\Plugin;
use Scvx\SEO\Metadata\MetaRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Importer {

	/**
	 * Our field => source meta key, per source plugin.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function sources(): array {
		return array(
			'yoast'    => array(
				'title'               => '_yoast_wpseo_title',
				'description'         => '_yoast_wpseo_metadesc',
				'canonical'           => '_yoast_wpseo_canonical',
				'robots_noindex'      => '_yoast_wpseo_meta-robots-noindex',
				'robots_nofollow'     => '_yoast_wpseo_meta-robots-nofollow',
				'focus_keyword'       => '_yoast_wpseo_focuskw',
				'og_title'            => '_yoast_wpseo_opengraph-title',
				'og_description'      => '_yoast_wpseo_opengraph-description',
				'og_image'            => '_yoast_wpseo_opengraph-image',
				'twitter_title'       => '_yoast_wpseo_twitter-title',
				'twitter_description' => '_yoast_wpseo_twitter-description',
				'twitter_image'       => '_yoast_wpseo_twitter-image',
			),
			'rankmath' => array(
				'title'               => 'rank_math_title',
				'description'         => 'rank_math_description',
				'canonical'           => 'rank_math_canonical_url',
				'robots'              => 'rank_math_robots',
				'focus_keyword'       => 'rank_math_focus_keyword',
				'og_title'            => 'rank_math_facebook_title',
				'og_description'      => 'rank_math_facebook_description',
				'og_image'            => 'rank_math_facebook_image',
				'twitter_title'       => 'rank_math_twitter_title',
				'twitter_description' => 'rank_math_twitter_description',
				'twitter_image'       => 'rank_math_twitter_image',
			),
			'seopress' => array(
				'title'               => '_seopress_titles_title',
				'description'         => '_seopress_titles_desc',
				'canonical'           => '_seopress_robots_canonical',
				'robots_noindex'      => '_seopress_robots_index',
				'robots_nofollow'     => '_seopress_robots_follow',
				'focus_keyword'       => '_seopress_analysis_target_kw',
				'og_title'            => '_seopress_social_fb_title',
				'og_description'      => '_seopress_social_fb_desc',
				'og_image'            => '_seopress_social_fb_img',
				'twitter_title'       => '_seopress_social_twitter_title',
				'twitter_description' => '_seopress_social_twitter_desc',
				'twitter_image'       => '_seopress_social_twitter_img',
			),
		);
	}

	/**
	 * @return array<string,string> Source id => label.
	 */
	public static function labels(): array {
		return array(
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'seopress' => 'SEOPress',
		);
	}

	/**
	 * Foreign template variables -> this plugin's variable names. Anything not
	 * listed is removed rather than left as a literal "%%something%%".
	 *
	 * @return array<string,string>
	 */
	private static function variable_aliases(): array {
		return array(
			'title'              => 'title',
			'post_title'         => 'title',
			'sitename'           => 'sitename',
			'sitetitle'          => 'sitename',
			'sitedesc'           => 'tagline',
			'tagline'            => 'tagline',
			'sep'                => 'sep',
			'excerpt'            => 'excerpt',
			'post_excerpt'       => 'excerpt',
			'excerpt_only'       => 'excerpt',
			'category'           => 'category',
			'primary_category'   => 'category',
			'date'               => 'date',
			'post_date'          => 'date',
			'modified'           => 'modified',
			'post_modified_date' => 'modified',
			'name'               => 'author',
			'post_author'        => 'author',
			'currentyear'        => 'currentyear',
			'current_year'       => 'currentyear',
			'term_title'         => 'term',
			'term'               => 'term',
			'term_description'   => 'term_description',
			'pt_single'          => 'post_type',
			'searchphrase'       => 'search',
			'search'             => 'search',
			'page'               => 'page',
			'pagenumber'         => 'page',
		);
	}

	/**
	 * Convert a title/description template from another plugin to this plugin's variables.
	 */
	public static function convert_template( string $template ): string {
		$aliases = self::variable_aliases();

		$out = (string) preg_replace_callback(
			'/%%?([a-z_]+)(?:\([^)]*\))?%%?/i',
			static function ( array $m ) use ( $aliases ) {
				$name = strtolower( $m[1] );

				return isset( $aliases[ $name ] ) ? '%' . $aliases[ $name ] . '%' : '';
			},
			$template
		);

		return trim( (string) preg_replace( '/\s+/', ' ', $out ) );
	}

	/**
	 * Normalise one source value into a value for our field ('' = nothing to import).
	 *
	 * @param mixed $value
	 */
	private static function normalise( string $source, string $field, $value ): string {
		if ( is_array( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );

		switch ( $field ) {
			case 'title':
			case 'description':
			case 'og_title':
			case 'og_description':
			case 'twitter_title':
			case 'twitter_description':
				return self::convert_template( $value );
			case 'focus_keyword':
				$parts = explode( ',', $value );

				return trim( $parts[0] ); // Rank Math stores a comma-separated list; we keep the primary keyword.
			case 'robots_noindex':
				return 'yoast' === $source ? ( '1' === $value ? '1' : '' ) : ( 'yes' === $value ? '1' : '' );
			case 'robots_nofollow':
				return 'yoast' === $source ? ( '1' === $value ? '1' : '' ) : ( 'yes' === $value ? '1' : '' );
		}

		return $value;
	}

	/**
	 * Copy one post's SEO data from $source.
	 *
	 * @return array{imported:string[],skipped:string[]} Our field names.
	 */
	public static function import_post( int $post_id, string $source, bool $overwrite = false ): array {
		$map  = self::sources()[ $source ] ?? array();
		$repo = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $repo instanceof MetaRepository ) {
			$repo = new MetaRepository();
		}

		$data     = array();
		$imported = array();
		$skipped  = array();

		foreach ( $map as $field => $key ) {
			$raw = get_post_meta( $post_id, $key, true );

			if ( 'robots' === $field ) { // Rank Math: one array holding index/noindex/nofollow/noarchive.
				$flags = is_array( $raw ) ? $raw : array();
				foreach ( array(
					'robots_noindex'   => 'noindex',
					'robots_nofollow'  => 'nofollow',
					'robots_noarchive' => 'noarchive',
				) as $ours => $flag ) {
					if ( in_array( $flag, $flags, true ) ) {
						$data[ $ours ] = '1';
					}
				}
				continue;
			}

			$value = self::normalise( $source, $field, $raw );
			if ( '' !== $value ) {
				$data[ $field ] = $value;
			}
		}

		foreach ( $data as $field => $value ) {
			if ( ! $overwrite && '' !== (string) get_post_meta( $post_id, $repo->meta_key( $field ), true ) ) {
				$skipped[] = $field; // Never replace something already set here.
				unset( $data[ $field ] );
				continue;
			}
			$imported[] = $field;
		}

		if ( ! empty( $data ) ) {
			$repo->update( $post_id, $data );
		}

		return array(
			'imported' => $imported,
			'skipped'  => $skipped,
		);
	}

	/**
	 * Post IDs that carry data from $source, after $after_id, in ascending order.
	 *
	 * @return int[]
	 */
	public static function find_posts( string $source, int $after_id = 0, int $limit = 100 ): array {
		global $wpdb;

		$keys = array_values( self::sources()[ $source ] ?? array() );
		if ( empty( $keys ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$args         = array_merge( $keys, array( $after_id, $limit ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- core postmeta table; keyset paging by post_id; $placeholders is a runtime-built '%s,%s' list matching $keys.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ({$placeholders}) AND meta_value <> '' AND post_id > %d ORDER BY post_id ASC LIMIT %d",
				...$args
			)
		);
		// phpcs:enable

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * How many posts carry data from $source (for the "found N posts" hint).
	 */
	public static function count_posts( string $source ): int {
		global $wpdb;

		$keys = array_values( self::sources()[ $source ] ?? array() );
		if ( empty( $keys ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see find_posts().
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ({$placeholders}) AND meta_value <> ''", ...$keys )
		);
		// phpcs:enable
	}

	/**
	 * Import one batch. The cursor is the highest post ID handled, so the next
	 * call continues where this one stopped.
	 *
	 * @return array{processed:int,fields:int,next_after:int,done:bool}
	 */
	public static function import_batch( string $source, int $after_id, bool $overwrite, int $limit = 100 ): array {
		$ids    = self::find_posts( $source, $after_id, $limit );
		$fields = 0;

		foreach ( $ids as $post_id ) {
			$fields += count( self::import_post( $post_id, $source, $overwrite )['imported'] );
		}

		return array(
			'processed'  => count( $ids ),
			'fields'     => $fields,
			'next_after' => empty( $ids ) ? $after_id : max( $ids ),
			'done'       => count( $ids ) < $limit,
		);
	}
}
