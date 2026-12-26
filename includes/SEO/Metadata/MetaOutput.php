<?php
/**
 * Frontend output: document title, meta description, canonical, robots
 * meta, Open Graph and Twitter Card tags, for single posts and pages and for
 * the homepage and archives. Lightweight by design — no database writes, no
 * AI calls, nothing synchronous beyond simple reads of already-cached post
 * data.
 *
 * Every output area is gated by SeoPluginDetector::controls() so this
 * never duplicates output alongside another active SEO plugin.
 *
 * @package Scvx\SEO\Metadata
 */

namespace Scvx\SEO\Metadata;

use Scvx\Admin\Settings;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\SEO\Templates\SearchAppearance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MetaOutput implements Registrable {

	private MetaRepository $repository;

	private ?SeoPluginDetector $detector = null;

	private SearchAppearance $appearance;

	public function __construct( MetaRepository $repository ) {
		$this->repository = $repository;
		$this->appearance = new SearchAppearance();
	}

	public function register(): void {
		/** @var SeoPluginDetector|null $detector */
		$detector       = Plugin::instance()->get( 'compat.seo_plugins' );
		$this->detector = $detector;

		add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 15 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ) );
		add_filter( 'get_canonical_url', array( $this, 'filter_canonical' ), 10, 2 );
		add_action( 'wp_head', array( $this, 'output_meta_description' ), 1 );
		add_action( 'wp_head', array( $this, 'output_social_meta' ), 2 );
		add_action( 'wp_head', array( $this, 'output_archive_canonical' ) );
	}

	private function controls( string $area ): bool {
		return null === $this->detector || $this->detector->controls( $area );
	}

	/** The post whose own SEO fields apply to this page: a single post or page, or the page that lists the posts. */
	private function current_post(): ?\WP_Post {
		return $this->appearance->context()['post'] ?? null;
	}

	/** What was typed for this post in a text field, with its %variables% filled in ('' when empty). */
	private function own_text( \WP_Post $post, string $field ): string {
		$value = (string) $this->repository->get( $post->ID, $field );

		return '' === $value ? '' : $this->appearance->resolve_for_post( $post, $value );
	}

	public function filter_document_title( string $title ): string {
		if ( ! $this->controls( 'titles' ) ) {
			return $title;
		}

		// A per-post title wins; it may use %variables%. After it come the templates
		// (singular falls back to "%title% %sep% %sitename%"); other page kinds are
		// untouched unless a template has been configured.
		$post     = $this->current_post();
		$resolved = $post ? $this->own_text( $post, 'title' ) : '';
		if ( '' === $resolved ) {
			$resolved = $this->appearance->title_for_current();
		}

		// A pre_get_document_title result bypasses core's own esc_html(), so escape here.
		return '' === $resolved ? $title : esc_html( $resolved );
	}

	/**
	 * @param array<string,bool> $robots
	 *
	 * @return array<string,bool>
	 */
	public function filter_robots( array $robots ): array {
		// Robots directives are page meta: if another SEO plugin has been given
		// control of meta output, don't add a second set of directives.
		if ( ! $this->controls( 'meta' ) ) {
			return $robots;
		}

		$settings = get_option( Settings::OPTION, array() );
		$seo      = $settings['seo'] ?? array();

		if ( ! empty( $seo['noindex_paginated'] ) && is_paged() && ! is_singular() ) {
			$robots['noindex'] = true;
		}

		$titles_s = $settings['titles'] ?? array();
		if ( ( ! empty( $seo['noindex_archives'] ) && ( is_date() || is_author() ) ) || ( ! empty( $titles_s['noindex_author'] ) && is_author() ) || ( ! empty( $titles_s['noindex_date'] ) && is_date() ) ) {
			$robots['noindex'] = true;
		}

		$titles = $this->appearance->settings();

		if ( ( is_category() || is_tag() || is_tax() ) && in_array( (string) ( get_queried_object()->taxonomy ?? '' ), (array) $titles['noindex_taxonomies'], true ) ) {
			$robots['noindex'] = true;
		}

		if ( is_singular() && in_array( get_post_type( get_queried_object_id() ), (array) $titles['noindex_post_types'], true ) ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
		}

		$post = $this->current_post();
		if ( $post ) {
			if ( $this->repository->get( $post->ID, 'robots_noindex' ) ) {
				$robots['noindex'] = true;
				unset( $robots['index'] );
			}
			if ( $this->repository->get( $post->ID, 'robots_nofollow' ) ) {
				$robots['nofollow'] = true;
				unset( $robots['follow'] );
			}
			if ( $this->repository->get( $post->ID, 'robots_noarchive' ) ) {
				$robots['noarchive'] = true;
			}
		}

		return $robots;
	}

	public function filter_canonical( string $canonical_url, \WP_Post $post ): string {
		if ( ! $this->controls( 'canonical' ) ) {
			return $canonical_url;
		}

		$custom = (string) $this->repository->get( $post->ID, 'canonical' );

		return '' !== $custom ? $custom : $canonical_url;
	}

	/** WordPress prints a canonical address for single posts and pages only: add it to lists of posts. */
	public function output_archive_canonical(): void {
		if ( is_singular() || ! $this->controls( 'canonical' ) ) {
			return;
		}

		$post = $this->current_post();
		$url  = $post && ! is_paged() ? (string) $this->repository->get( $post->ID, 'canonical' ) : '';
		$url  = '' !== $url ? $url : $this->appearance->url_for_current();
		if ( '' !== $url ) {
			printf( "<link rel=\"canonical\" href=\"%s\" />\n", esc_url( $url ) );
		}
	}

	public function output_meta_description(): void {
		if ( ! $this->controls( 'meta' ) ) {
			return;
		}

		$description = $this->current_description();
		if ( '' !== $description ) {
			printf( "<meta name=\"description\" content=\"%s\" />\n", esc_attr( $description ) );
		}
	}

	private function current_description(): string {
		$post = $this->current_post();
		if ( $post ) {
			return $this->description_for( $post );
		}

		$description = $this->appearance->description_for_current();

		return '' !== $description ? $description : $this->appearance->automatic_description_for_current();
	}

	private function description_for( \WP_Post $post ): string {
		$own = $this->own_text( $post, 'description' );

		return '' !== $own ? $own : $this->appearance->automatic_for_post( $post, 'description' );
	}

	/**
	 * What the front end prints for one post, as plain values. For consumers
	 * outside the page itself, such as the REST endpoint.
	 *
	 * @return array{title:string,description:string,canonical:string,robots:array{noindex:bool,nofollow:bool,noarchive:bool},og:array{title:string,description:string,image:string},twitter:array{title:string,description:string,image:string}}
	 */
	public function describe( \WP_Post $post ): array {
		$title       = $this->own_text( $post, 'title' );
		$description = $this->description_for( $post );
		$canonical   = (string) $this->repository->get( $post->ID, 'canonical' );
		$hidden      = in_array( $post->post_type, (array) $this->appearance->settings()['noindex_post_types'], true ) || ! get_option( 'blog_public', 1 );

		return array(
			'title'       => '' !== $title ? $title : $this->appearance->automatic_for_post( $post, 'title' ),
			'description' => $description,
			'canonical'   => '' !== $canonical ? $canonical : (string) get_permalink( $post ),
			'robots'      => array(
				'noindex'   => $hidden || $this->repository->get( $post->ID, 'robots_noindex' ),
				'nofollow'  => (bool) $this->repository->get( $post->ID, 'robots_nofollow' ),
				'noarchive' => (bool) $this->repository->get( $post->ID, 'robots_noarchive' ),
			),
		) + $this->share_data( $post, Text::plain( get_the_title( $post ) ), $description );
	}

	/**
	 * Title, text and image for shared links. The post's own social fields win.
	 *
	 * @return array{og:array{title:string,description:string,image:string},twitter:array{title:string,description:string,image:string}}
	 */
	private function share_data( ?\WP_Post $post, string $title, string $description ): array {
		$own = fn( string $field ): string => $post ? $this->own_text( $post, $field ) : '';
		$og  = array(
			'title'       => $own( 'og_title' ),
			'description' => $own( 'og_description' ),
			'image'       => $this->share_image( $post ),
		);
		$og['title']       = '' !== $og['title'] ? $og['title'] : $title;
		$og['description'] = '' !== $og['description'] ? $og['description'] : $description;

		$twitter = array(
			'title'       => $own( 'twitter_title' ),
			'description' => $own( 'twitter_description' ),
			'image'       => $post ? (string) $this->repository->get( $post->ID, 'twitter_image' ) : '',
		);
		foreach ( $twitter as $field => $value ) {
			$twitter[ $field ] = '' !== $value ? $value : $og[ $field ];
		}

		return array(
			'og'      => $og,
			'twitter' => $twitter,
		);
	}

	/** The post's own image, its featured image, the default of its type, then the site's default image. */
	private function share_image( ?\WP_Post $post ): string {
		$settings = get_option( Settings::OPTION, array() );
		$image    = '';

		if ( $post ) {
			$image = (string) $this->repository->get( $post->ID, 'og_image' );
			if ( '' === $image && has_post_thumbnail( $post->ID ) ) {
				$image = (string) get_the_post_thumbnail_url( $post->ID, 'large' );
			}
			if ( '' === $image ) {
				$type_images = (array) ( $settings['features']['type_images'] ?? array() );
				$image       = (string) ( $type_images[ $post->post_type ] ?? '' );
			}
		}
		if ( '' === $image ) {
			$image = (string) ( $settings['social']['default_og_image'] ?? '' );
		}

		return '' !== $image ? $image : (string) ( $settings['seo']['site_image'] ?? '' );
	}

	public function output_social_meta(): void {
		if ( ! $this->controls( 'opengraph' ) ) {
			return;
		}

		$post = $this->current_post();
		if ( is_singular() ) {
			if ( ! $post ) {
				return;
			}
			$title = Text::plain( get_the_title( $post ) );
			$url   = (string) wp_get_canonical_url( $post );
			$url   = '' !== $url ? $url : (string) get_permalink( $post );
		} else {
			$url = $this->appearance->url_for_current();
			if ( '' === $url ) {
				return; // Search results and missing pages are not shared.
			}
			$title = $this->appearance->variables( $this->appearance->context() )['title'];
		}

		$settings = get_option( Settings::OPTION, array() );
		$social   = $settings['social'] ?? array();
		$share    = $this->share_data( $post, $title, $this->current_description() );

		$tags = array(
			'og:type'        => is_singular( 'post' ) ? 'article' : 'website',
			'og:title'       => $share['og']['title'],
			'og:description' => $share['og']['description'],
			'og:url'         => $url,
			'og:site_name'   => Text::plain( get_bloginfo( 'name' ) ),
			'og:image'       => $share['og']['image'],
		);

		if ( Settings::feature( 'open_graph' ) ) {
			foreach ( $tags as $property => $value ) {
				if ( '' === $value ) {
					continue;
				}
				printf( "<meta property=\"%s\" content=\"%s\" />\n", esc_attr( $property ), esc_attr( $value ) );
			}
		}

		if ( is_singular() && Settings::feature( 'slack_sharing' ) ) {
			$minutes = max( 1, (int) ceil( Text::count_words( $post->post_content ) / 200 ) );
			printf( "<meta name=\"twitter:label1\" content=\"%s\" />\n<meta name=\"twitter:data1\" content=\"%s\" />\n", esc_attr__( 'Written by', 'scanvexa-seo' ), esc_attr( Text::plain( get_the_author_meta( 'display_name', $post->post_author ) ) ) );
			printf( "<meta name=\"twitter:label2\" content=\"%s\" />\n<meta name=\"twitter:data2\" content=\"%s\" />\n", esc_attr__( 'Est. reading time', 'scanvexa-seo' ), esc_attr( sprintf( /* translators: %d: minutes */ _n( '%d minute', '%d minutes', $minutes, 'scanvexa-seo' ), $minutes ) ) );
		}

		if ( ! Settings::feature( 'twitter_card' ) ) {
			return;
		}

		$twitter_tags = array(
			'twitter:card'        => '' !== $share['twitter']['image'] ? 'summary_large_image' : 'summary',
			'twitter:title'       => $share['twitter']['title'],
			'twitter:description' => $share['twitter']['description'],
			'twitter:site'        => empty( $social['twitter_username'] ) ? '' : '@' . ltrim( (string) $social['twitter_username'], '@' ),
			'twitter:image'       => $share['twitter']['image'],
		);

		foreach ( $twitter_tags as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}
			printf( "<meta name=\"%s\" content=\"%s\" />\n", esc_attr( $name ), esc_attr( $value ) );
		}
	}
}
