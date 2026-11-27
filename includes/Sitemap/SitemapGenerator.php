<?php
/**
 * Lightweight XML sitemap: /sitemap.xml (index) + /sitemap-{post_type}.xml.
 * Rendered on-demand via a rewrite rule + template_redirect, with output
 * cached in a transient so repeat crawler requests don't rebuild the
 * query on every hit.
 *
 * @package Scvx\Sitemap
 */

namespace Scvx\Sitemap;

use Scvx\Admin\Settings;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\SEO\Metadata\MetaRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SitemapGenerator implements Registrable {

	private const QUERY_VAR   = 'scvx_sitemap';
	private const MAX_PER_MAP = 2000;
	private const CACHE_TTL   = HOUR_IN_SECONDS;

	private ?SeoPluginDetector $detector = null;

	public function register(): void {
		/** @var SeoPluginDetector|null $detector */
		$this->detector = Plugin::instance()->get( 'compat.seo_plugins' );

		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrite' ), 20 );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_sitemap' ) );
		add_filter( 'redirect_canonical', array( $this, 'skip_canonical_redirect' ) );

		add_action( 'save_post', array( $this, 'purge_cache' ) );
		add_action( 'created_term', array( $this, 'purge_all' ) );
		add_action( 'edited_term', array( $this, 'purge_all' ) );
		add_action( 'delete_term', array( $this, 'purge_all' ) );
		add_action( 'deleted_post', array( $this, 'purge_cache' ) );
	}

	public function add_rewrite_rules(): void {
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?' . self::QUERY_VAR . '=index', 'top' );
		add_rewrite_rule( '^sitemap-([^/]+)\.xml$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	public function maybe_flush_rewrite(): void {
		if ( get_option( 'scvx_flush_rewrite' ) ) {
			flush_rewrite_rules( false );
			delete_option( 'scvx_flush_rewrite' );
		}
	}

	/**
	 * @param string[] $vars
	 *
	 * @return string[]
	 */
	public function add_query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Serve /sitemap.xml as-is instead of 301-ing it to /sitemap.xml/.
	 *
	 * @param string|false $redirect Canonical redirect target.
	 *
	 * @return string|false
	 */
	public function skip_canonical_redirect( $redirect ) {
		$target = get_query_var( self::QUERY_VAR );

		return ( '' !== $target && false !== $target ) ? false : $redirect;
	}

	public function is_enabled(): bool {
		$settings = get_option( Settings::OPTION, array() );

		if ( empty( $settings['sitemap']['enabled'] ) ) {
			return false;
		}

		return null === $this->detector || $this->detector->controls( 'sitemap' );
	}

	public function maybe_render_sitemap(): void {
		$target = get_query_var( self::QUERY_VAR );

		if ( '' === $target || false === $target ) {
			return;
		}

		if ( ! $this->is_enabled() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		$cache_key = 'scvx_sitemap_' . sanitize_key( $target );
		$xml       = get_transient( $cache_key );

		if ( false === $xml ) {
			if ( 'index' === $target ) {
				$xml = $this->build_index();
			} elseif ( 0 === strpos( $target, 'tax-' ) ) {
				$xml = $this->build_taxonomy_urlset( sanitize_key( substr( $target, 4 ) ) );
			} else {
				$xml = $this->build_urlset( sanitize_key( $target ) );
			}

			if ( null === $xml ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				return;
			}

			set_transient( $cache_key, $xml, self::CACHE_TTL );
		}

		header( 'Content-Type: application/xml; charset=UTF-8' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-built, escaped XML.
		exit;
	}

	private function build_index(): string {
		$post_types = $this->indexable_post_types();

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( $post_types as $post_type ) {
			$last_post = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
				)
			);

			if ( empty( $last_post ) ) {
				continue;
			}

			$xml .= "\t<sitemap>\n";
			$xml .= "\t\t<loc>" . esc_url( home_url( "/sitemap-{$post_type}.xml" ) ) . "</loc>\n";
			$xml .= "\t\t<lastmod>" . esc_html( get_post_modified_time( 'c', true, $last_post[0] ) ) . "</lastmod>\n";
			$xml .= "\t</sitemap>\n";
		}

		foreach ( $this->indexable_taxonomies() as $taxonomy ) {
			$xml .= "\t<sitemap>\n";
			$xml .= "\t\t<loc>" . esc_url( home_url( "/sitemap-tax-{$taxonomy}.xml" ) ) . "</loc>\n";
			$xml .= "\t</sitemap>\n";
		}

		$xml .= '</sitemapindex>';

		return $xml;
	}

	private function build_urlset( string $post_type ): ?string {
		if ( ! in_array( $post_type, $this->indexable_post_types(), true ) ) {
			return null;
		}

		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $repository instanceof MetaRepository ) {
			$repository = new MetaRepository();
		}

		$query = new \WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_PER_MAP,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				// A post is indexable unless noindex is actually on. Toggling noindex
				// off in the block editor leaves an empty ('') or '0' row rather than
				// deleting it, so "no row" alone would drop such pages from the sitemap.
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => $repository->meta_key( 'robots_noindex' ),
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => $repository->meta_key( 'robots_noindex' ),
						'value'   => array( '', '0' ),
						'compare' => 'IN',
					),
				),
			)
		);

		$images = $this->include_images();
		$xml    = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml   .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . (string) apply_filters( 'scvx/sitemap_urlset_namespaces', '' ) . '>' . "\n";

		foreach ( $query->posts as $post ) {
			$xml .= "\t<url>\n";
			$xml .= "\t\t<loc>" . esc_url( get_permalink( $post ) ) . "</loc>\n";
			$xml .= "\t\t<lastmod>" . esc_html( get_post_modified_time( 'c', true, $post ) ) . "</lastmod>\n";
			if ( $images ) {
				foreach ( self::image_urls( $post ) as $image_url ) {
					$xml .= "\t\t<image:image><image:loc>" . esc_url( $image_url ) . "</image:loc></image:image>\n";
				}
			}
			/**
			 * Extra, already-escaped XML for one sitemap <url> (for example hreflang
			 * alternates). Declare any new XML namespace with scvx/sitemap_urlset_namespaces.
			 *
			 * @param string   $extra
			 * @param \WP_Post $post
			 */
			$xml .= (string) apply_filters( 'scvx/sitemap_url_extra', '', $post );
			$xml .= "\t</url>\n";
		}

		$xml .= '</urlset>';

		return $xml;
	}

	private function include_images(): bool {
		$settings = get_option( Settings::OPTION, array() );

		return ! empty( $settings['sitemap']['include_images'] );
	}

	/**
	 * Featured image plus images embedded in the content (max 10, http(s) only, de-duplicated).
	 *
	 * @return string[]
	 */
	public static function image_urls( \WP_Post $post ): array {
		$urls = array();

		if ( function_exists( 'get_the_post_thumbnail_url' ) ) {
			$thumb = get_the_post_thumbnail_url( $post, 'full' );
			if ( $thumb ) {
				$urls[] = (string) $thumb;
			}
		}

		if ( preg_match_all( '/<img\b[^>]*\ssrc\s*=\s*["\']([^"\']+)["\']/i', (string) $post->post_content, $m ) ) {
			$urls = array_merge( $urls, $m[1] );
		}

		$urls = array_filter( $urls, static fn( $u ) => 1 === preg_match( '#^https?://#i', (string) $u ) );

		return array_slice( array_values( array_unique( $urls ) ), 0, 10 );
	}

	/**
	 * Taxonomies chosen for the sitemap that have at least one term and are not set to noindex.
	 *
	 * @return string[]
	 */
	private function indexable_taxonomies(): array {
		$settings = get_option( Settings::OPTION, array() );
		$chosen   = (array) ( $settings['sitemap']['include_taxonomies'] ?? array() );
		$noindex  = (array) ( $settings['titles']['noindex_taxonomies'] ?? array() );
		$public   = array_values( (array) get_taxonomies( array( 'public' => true ), 'names' ) );
		$result   = array();

		foreach ( array_diff( array_intersect( $chosen, $public ), $noindex ) as $taxonomy ) {
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'number' => 1, 'fields' => 'ids' ) );
			if ( is_array( $terms ) && ! empty( $terms ) ) {
				$result[] = $taxonomy;
			}
		}

		return $result;
	}

	private function build_taxonomy_urlset( string $taxonomy ): ?string {
		if ( ! in_array( $taxonomy, $this->indexable_taxonomies(), true ) ) {
			return null;
		}

		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'number' => self::MAX_PER_MAP ) );

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$xml .= "\t<url>\n\t\t<loc>" . esc_url( (string) $link ) . "</loc>\n\t</url>\n";
		}

		return $xml . '</urlset>';
	}

	public function purge_all(): void {
		$this->purge_cache();
	}

	/**
	 * @return string[]
	 */
	private function indexable_post_types(): array {
		$settings = get_option( Settings::OPTION, array() );
		$excluded = (array) ( $settings['sitemap']['exclude_post_types'] ?? array() );

		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		$noindex    = (array) ( $settings['titles']['noindex_post_types'] ?? array() );
		$post_types = array_diff( $post_types, $excluded, $noindex );

		return array_values( $post_types );
	}

	/**
	 * Drop the cached sitemaps. Uses delete_transient() so it is correct with
	 * and without a persistent object cache, and ignores revisions/autosaves
	 * (which never change the sitemap).
	 */
	public function purge_cache( int $post_id = 0 ): void {
		if ( $post_id && ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) ) {
			return;
		}

		delete_transient( 'scvx_sitemap_index' );

		foreach ( $this->indexable_post_types() as $post_type ) {
			delete_transient( 'scvx_sitemap_' . sanitize_key( $post_type ) );
		}

		foreach ( (array) get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
			delete_transient( 'scvx_sitemap_tax-' . sanitize_key( $taxonomy ) );
		}
	}
}
