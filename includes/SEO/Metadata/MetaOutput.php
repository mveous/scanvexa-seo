<?php
/**
 * Frontend output: document title, meta description, canonical, robots
 * meta, Open Graph and Twitter Card tags. Lightweight by design — no
 * database writes, no AI calls, nothing synchronous beyond simple reads
 * of already-cached post data.
 *
 * Every output area is gated by SeoPluginDetector::controls() so this
 * never duplicates output alongside another active SEO plugin.
 *
 * @package Scvx\SEO\Metadata
 */

namespace Scvx\SEO\Metadata;

use Scvx\Admin\Settings;
use Scvx\Compatibility\SeoPluginDetector;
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
	}

	private function controls( string $area ): bool {
		return null === $this->detector || $this->detector->controls( $area );
	}

	public function filter_document_title( string $title ): string {
		if ( ! $this->controls( 'titles' ) ) {
			return $title;
		}

		if ( is_singular() ) {
			$post_id = get_queried_object_id();
			if ( ! $post_id ) {
				return $title;
			}

			// A per-post title wins; it may use %variables%. A pre_get_document_title
			// result bypasses core's own esc_html(), so escape here.
			$custom = (string) $this->repository->get( $post_id, 'title' );
			if ( '' !== $custom ) {
				return esc_html( wp_strip_all_tags( $this->appearance->resolve( $custom ) ) );
			}
		}

		// Templates (singular falls back to "%title% %sep% %sitename%"); other
		// page kinds are untouched unless a template has been configured.
		$resolved = $this->appearance->title_for_current();

		return '' === $resolved ? $title : esc_html( wp_strip_all_tags( $resolved ) );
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

		if ( is_singular() ) {
			$post_id = get_queried_object_id();

			if ( $post_id ) {
				if ( $this->repository->get( $post_id, 'robots_noindex' ) ) {
					$robots['noindex'] = true;
					unset( $robots['index'] );
				}
				if ( $this->repository->get( $post_id, 'robots_nofollow' ) ) {
					$robots['nofollow'] = true;
					unset( $robots['follow'] );
				}
				if ( $this->repository->get( $post_id, 'robots_noarchive' ) ) {
					$robots['noarchive'] = true;
				}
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

	public function output_meta_description(): void {
		if ( ! $this->controls( 'meta' ) ) {
			return;
		}

		if ( is_singular() ) {
			$description = $this->resolve_description( get_queried_object_id() );
		} else {
			// Non-singular pages only get a description when a template is configured.
			$description = esc_html( wp_strip_all_tags( $this->appearance->description_for_current() ) );
		}

		if ( '' === $description ) {
			return;
		}

		printf( "<meta name=\"description\" content=\"%s\" />\n", esc_attr( $description ) );
	}

	public function output_social_meta(): void {
		if ( ! $this->controls( 'opengraph' ) || ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return;
		}

		$settings = get_option( Settings::OPTION, array() );
		$social   = $settings['social'] ?? array();

		$title       = (string) $this->repository->get( $post_id, 'og_title' );
		$title       = '' !== $title ? $title : get_the_title( $post_id );
		$description = (string) $this->repository->get( $post_id, 'og_description' );
		$description = '' !== $description ? $description : $this->resolve_description( $post_id );
		$image       = (string) $this->repository->get( $post_id, 'og_image' );

		if ( '' === $image && has_post_thumbnail( $post_id ) ) {
			$image = (string) get_the_post_thumbnail_url( $post_id, 'large' );
		}
		if ( '' === $image ) {
			$type_images = (array) ( $settings['features']['type_images'] ?? array() );
			$image       = (string) ( $type_images[ get_post_type( $post_id ) ] ?? '' );
		}
		if ( '' === $image && ! empty( $social['default_og_image'] ) ) {
			$image = (string) $social['default_og_image'];
		}
		if ( '' === $image && ! empty( $settings['seo']['site_image'] ) ) {
			$image = (string) $settings['seo']['site_image'];
		}

		$tags = array(
			'og:type'        => is_singular( 'post' ) ? 'article' : 'website',
			'og:title'       => $title,
			'og:description' => $description,
			'og:url'         => (string) get_permalink( $post_id ),
			'og:site_name'   => get_bloginfo( 'name' ),
		);
		if ( '' !== $image ) {
			$tags['og:image'] = $image;
		}

		if ( Settings::feature( 'open_graph' ) ) {
			foreach ( $tags as $property => $value ) {
				if ( '' === $value ) {
					continue;
				}
				printf( "<meta property=\"%s\" content=\"%s\" />\n", esc_attr( $property ), esc_attr( $value ) );
			}
		}

		if ( Settings::feature( 'slack_sharing' ) ) {
			$post_obj = get_post( $post_id );
			if ( $post_obj ) {
				$minutes = max( 1, (int) ceil( str_word_count( wp_strip_all_tags( $post_obj->post_content ) ) / 200 ) );
				printf( "<meta name=\"twitter:label1\" content=\"%s\" />\n<meta name=\"twitter:data1\" content=\"%s\" />\n", esc_attr__( 'Written by', 'scanvexa-seo' ), esc_attr( get_the_author_meta( 'display_name', $post_obj->post_author ) ) );
				printf( "<meta name=\"twitter:label2\" content=\"%s\" />\n<meta name=\"twitter:data2\" content=\"%s\" />\n", esc_attr__( 'Est. reading time', 'scanvexa-seo' ), esc_attr( sprintf( /* translators: %d: minutes */ _n( '%d minute', '%d minutes', $minutes, 'scanvexa-seo' ), $minutes ) ) );
			}
		}

		if ( ! Settings::feature( 'twitter_card' ) ) {
			return;
		}

		$twitter_title       = (string) $this->repository->get( $post_id, 'twitter_title' );
		$twitter_description = (string) $this->repository->get( $post_id, 'twitter_description' );
		$twitter_image       = (string) $this->repository->get( $post_id, 'twitter_image' );

		$twitter_tags = array(
			'twitter:card'        => '' !== $image || '' !== $twitter_image ? 'summary_large_image' : 'summary',
			'twitter:title'       => '' !== $twitter_title ? $twitter_title : $title,
			'twitter:description' => '' !== $twitter_description ? $twitter_description : $description,
		);
		if ( ! empty( $social['twitter_username'] ) ) {
			$twitter_tags['twitter:site'] = '@' . ltrim( (string) $social['twitter_username'], '@' );
		}
		$final_twitter_image = '' !== $twitter_image ? $twitter_image : $image;
		if ( '' !== $final_twitter_image ) {
			$twitter_tags['twitter:image'] = $final_twitter_image;
		}

		foreach ( $twitter_tags as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}
			printf( "<meta name=\"%s\" content=\"%s\" />\n", esc_attr( $name ), esc_attr( $value ) );
		}
	}

	private function resolve_description( int $post_id ): string {
		if ( ! $post_id ) {
			return '';
		}

		$custom = (string) $this->repository->get( $post_id, 'description' );
		if ( '' !== $custom ) {
			return esc_html( wp_strip_all_tags( $this->appearance->resolve( $custom ) ) );
		}

		$templated = $this->appearance->description_for_current();
		if ( '' !== $templated ) {
			return esc_html( wp_strip_all_tags( $templated ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}

		$source = '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content;

		return wp_trim_words( wp_strip_all_tags( $source ), 30, '…' );
	}
}
