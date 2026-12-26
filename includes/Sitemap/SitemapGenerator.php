<?php
/**
 * Lightweight XML sitemap: /sitemap.xml (index) + /sitemap-{post_type}.xml,
 * continued in /sitemap-{post_type}-2.xml and so on for large sites.
 * Rendered on-demand via a rewrite rule + template_redirect, with output
 * cached in a transient so repeat crawler requests don't rebuild the
 * query on every hit. While it is on it replaces WordPress's own
 * /wp-sitemap.xml, so a site has one sitemap.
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

	/** Changes whenever the sitemap may have changed; cached files made before that are ignored. */
	private const VERSION_OPTION = 'scvx_sitemap_version';

	private ?SeoPluginDetector $detector = null;

	public function register(): void {
		/** @var SeoPluginDetector|null $detector */
		$this->detector = Plugin::instance()->get( 'compat.seo_plugins' );

		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrite' ), 20 );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_sitemap' ) );
		add_filter( 'redirect_canonical', array( $this, 'skip_canonical_redirect' ) );
		add_filter( 'wp_sitemaps_enabled', array( $this, 'replace_core_sitemap' ) );

		add_action( 'save_post', array( $this, 'purge_cache' ) );
		add_action( 'deleted_post', array( $this, 'purge_cache' ) );
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( $this, 'purge_all' ) );
		}
		// Settings that decide which addresses are listed, and what they look like.
		foreach ( array( Settings::OPTION, 'permalink_structure', 'home', 'show_on_front', 'page_on_front' ) as $option ) {
			add_action( "update_option_{$option}", array( $this, 'purge_all' ) );
		}
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'purge_on_noindex_change' ), 10, 3 );
		}
		// Add-ons that change what belongs in the sitemap delete this transient.
		add_action( 'delete_transient_scvx_sitemap_index', array( $this, 'purge_all' ) );
	}

	/**
	 * Address of the sitemap index, or of one of its files.
	 *
	 * @param string $target "index", a post type ("post", "post-2") or a taxonomy ("tax-category").
	 */
	public function url( string $target = 'index' ): string {
		global $wp_rewrite;

		if ( ! $wp_rewrite->using_permalinks() ) {
			return home_url( '/?' . self::QUERY_VAR . '=' . $target );
		}
		$root = $wp_rewrite->using_index_permalinks() ? '/' . $wp_rewrite->index . '/' : '/';

		return home_url( $root . ( 'index' === $target ? 'sitemap.xml' : "sitemap-{$target}.xml" ) );
	}

	/**
	 * Two sitemaps with different contents confuse search engines: switch
	 * WordPress's own one off while this one is published.
	 *
	 * @param bool $enabled
	 */
	public function replace_core_sitemap( $enabled ): bool {
		return $enabled && ! $this->is_enabled();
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

		if ( ! ( $settings['sitemap']['enabled'] ?? Settings::defaults()['sitemap']['enabled'] ) ) {
			return false;
		}

		return null === $this->detector || $this->detector->controls( 'sitemap' );
	}

	public function maybe_render_sitemap(): void {
		// Search engines that know /wp-sitemap.xml find the one that replaced it. Only
		// WordPress's own names: other SEO plugins use the same variable for their files.
		if ( in_array( get_query_var( 'sitemap' ), array( 'index', 'posts', 'taxonomies', 'users' ), true ) && $this->is_enabled() ) {
			wp_safe_redirect( $this->url(), 301 );
			exit;
		}

		$target = get_query_var( self::QUERY_VAR );

		if ( '' === $target || false === $target ) {
			return;
		}

		$xml = $this->is_enabled() && is_string( $target ) ? $this->xml_for( sanitize_key( $target ) ) : null;
		if ( null === $xml ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		header( 'Content-Type: application/xml; charset=UTF-8' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-built, escaped XML.
		exit;
	}

	/** One sitemap file, from the cache when nothing changed since it was made. Null when there is no such file. */
	private function xml_for( string $target ): ?string {
		$cache_key = 'scvx_sitemap_' . $target;
		$version   = self::version();
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['version'], $cached['xml'] ) && $cached['version'] === $version ) {
			return (string) $cached['xml'];
		}

		if ( 'index' === $target ) {
			$xml = $this->build_index();
		} elseif ( 0 === strpos( $target, 'tax-' ) ) {
			list( $taxonomy, $page ) = self::split_page( substr( $target, 4 ), $this->indexable_taxonomies() );
			$xml                     = $this->build_taxonomy_urlset( $taxonomy, $page );
		} else {
			list( $post_type, $page ) = self::split_page( $target, $this->indexable_post_types() );
			$xml                      = $this->build_urlset( $post_type, $page );
		}

		if ( null !== $xml ) {
			set_transient(
				$cache_key,
				array(
					'version' => $version,
					'xml'     => $xml,
				),
				self::CACHE_TTL
			);
		}

		return $xml;
	}

	/**
	 * "post" is the first file of posts, "post-2" the second. A name that exists
	 * as it is written wins, because post type names may end in a number too.
	 *
	 * @param string[] $names
	 *
	 * @return array{0:string,1:int}
	 */
	private static function split_page( string $target, array $names ): array {
		if ( ! in_array( $target, $names, true ) && preg_match( '/^(.+)-(\d+)$/', $target, $m ) && (int) $m[2] > 1 ) {
			return array( $m[1], (int) $m[2] );
		}

		return array( $target, 1 );
	}

	private function build_index(): string {
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( $this->indexable_post_types() as $post_type ) {
			$latest = $this->query_posts( $post_type, 1, 1, true );
			$files  = (int) ceil( $latest->found_posts / self::MAX_PER_MAP );
			if ( 0 === $files && $this->lists_homepage( $post_type ) ) {
				$files = 1;
			}

			for ( $page = 1; $page <= $files; $page++ ) {
				$xml .= "\t<sitemap>\n";
				$xml .= "\t\t<loc>" . esc_url( $this->url( $post_type . ( $page > 1 ? "-{$page}" : '' ) ) ) . "</loc>\n";
				// The most recently changed post is always in the first file.
				if ( 1 === $page && ! empty( $latest->posts ) ) {
					$xml .= "\t\t<lastmod>" . esc_html( get_post_modified_time( 'c', true, $latest->posts[0] ) ) . "</lastmod>\n";
				}
				$xml .= "\t</sitemap>\n";
			}
		}

		foreach ( $this->indexable_taxonomies() as $taxonomy ) {
			$count = wp_count_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => true,
				)
			);
			$files = is_wp_error( $count ) ? 1 : max( 1, (int) ceil( (int) $count / self::MAX_PER_MAP ) );
			for ( $page = 1; $page <= $files; $page++ ) {
				$xml .= "\t<sitemap>\n";
				$xml .= "\t\t<loc>" . esc_url( $this->url( "tax-{$taxonomy}" . ( $page > 1 ? "-{$page}" : '' ) ) ) . "</loc>\n";
				$xml .= "\t</sitemap>\n";
			}
		}

		$xml .= '</sitemapindex>';

		return $xml;
	}

	/**
	 * Published, public posts that search engines may index, most recently changed first.
	 *
	 * @param bool $count Whether to count all matching posts too.
	 */
	private function query_posts( string $post_type, int $per_page, int $page, bool $count ): \WP_Query {
		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $repository instanceof MetaRepository ) {
			$repository = new MetaRepository();
		}

		return new \WP_Query(
			array(
				'post_type'           => $post_type,
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => $per_page,
				'offset'              => ( $page - 1 ) * $per_page,
				'orderby'             => array(
					'modified' => 'DESC',
					'ID'       => 'DESC', // Posts changed in the same second keep one order across files.
				),
				'ignore_sticky_posts' => true,
				'no_found_rows'       => ! $count,
				// A post is indexable unless noindex is actually on. Toggling noindex
				// off in the block editor leaves an empty ('') or '0' row rather than
				// deleting it, so "no row" alone would drop such pages from the sitemap.
				'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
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
	}

	/**
	 * A homepage that shows the latest posts is not a post of its own: it goes
	 * into the file of pages, or into the first file there is.
	 */
	private function lists_homepage( string $post_type ): bool {
		if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) {
			return false;
		}
		$types = $this->indexable_post_types();

		return ( in_array( 'page', $types, true ) ? 'page' : ( $types[0] ?? '' ) ) === $post_type;
	}

	private function build_urlset( string $post_type, int $page = 1 ): ?string {
		if ( ! in_array( $post_type, $this->indexable_post_types(), true ) ) {
			return null;
		}

		$query    = $this->query_posts( $post_type, self::MAX_PER_MAP, $page, false );
		$has_home = 1 === $page && $this->lists_homepage( $post_type );
		if ( $page > 1 && empty( $query->posts ) ) {
			return null; // Beyond the last file.
		}

		$images = $this->include_images();
		$xml    = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml   .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . (string) apply_filters( 'scvx/sitemap_urlset_namespaces', '' ) . '>' . "\n";

		if ( $has_home ) {
			$xml .= "\t<url>\n\t\t<loc>" . esc_url( home_url( '/' ) ) . "</loc>\n\t</url>\n";
		}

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

	private function build_taxonomy_urlset( string $taxonomy, int $page = 1 ): ?string {
		if ( ! in_array( $taxonomy, $this->indexable_taxonomies(), true ) ) {
			return null;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'term_id',
				'number'     => self::MAX_PER_MAP,
				'offset'     => ( $page - 1 ) * self::MAX_PER_MAP,
			)
		);
		if ( $page > 1 && ( ! is_array( $terms ) || empty( $terms ) ) ) {
			return null; // Beyond the last file.
		}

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

	/** Stamp to store with anything made from the pages in the sitemap. */
	public static function version(): string {
		return (string) get_option( self::VERSION_OPTION, '' );
	}

	/** Ignore every sitemap file made so far, whatever cache it is in. */
	public function purge_all(): void {
		update_option( self::VERSION_OPTION, str_replace( '.', '', uniqid( '', true ) ), false );
	}

	/**
	 * @param int|int[] $meta_id
	 * @param int       $post_id
	 * @param string    $meta_key
	 */
	public function purge_on_noindex_change( $meta_id, $post_id, $meta_key ): void {
		if ( '_scvx_robots_noindex' === $meta_key ) {
			$this->purge_all();
		}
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
	 * A post changed. Revisions and autosaves never change the sitemap.
	 */
	public function purge_cache( int $post_id = 0 ): void {
		if ( $post_id && ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) ) {
			return;
		}

		$this->purge_all();
	}
}
