<?php
/**
 * Search appearance: title and meta-description templates for every kind of
 * page (post types, taxonomies, home, author, date, search, 404, post-type
 * archives). A template that is left empty changes nothing, so a site that
 * has not configured this keeps WordPress's / the plugin's previous output.
 *
 * @package Scvx\SEO\Templates
 */

namespace Scvx\SEO\Templates;

use Scvx\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SearchAppearance {

	/** Default singular title, matching the plugin's behavior before templates existed. */
	public const DEFAULT_SINGULAR_TITLE = '%title% %sep% %sitename%';

	/**
	 * @return array<string,mixed>
	 */
	public function settings(): array {
		$stored = get_option( Settings::OPTION, array() );
		$titles = is_array( $stored ) && isset( $stored['titles'] ) && is_array( $stored['titles'] ) ? $stored['titles'] : array();

		return array_replace( Settings::defaults()['titles'], $titles );
	}

	/**
	 * What kind of page is being rendered, and which settings key it maps to.
	 *
	 * @return array{kind:string,key:string}|null
	 */
	public function context(): ?array {
		if ( is_singular() ) {
			$post = get_queried_object();

			return $post instanceof \WP_Post ? array(
				'kind' => 'post',
				'key'  => $post->post_type,
			) : null;
		}
		if ( is_front_page() || is_home() ) {
			return array(
				'kind' => 'home',
				'key'  => '',
			);
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();

			return $term instanceof \WP_Term ? array(
				'kind' => 'term',
				'key'  => (string) ( $term->taxonomy ?? '' ),
			) : null;
		}
		if ( is_author() ) {
			return array(
				'kind' => 'author',
				'key'  => '',
			);
		}
		if ( is_date() ) {
			return array(
				'kind' => 'date',
				'key'  => '',
			);
		}
		if ( is_search() ) {
			return array(
				'kind' => 'search',
				'key'  => '',
			);
		}
		if ( is_404() ) {
			return array(
				'kind' => 'not_found',
				'key'  => '',
			);
		}
		if ( is_post_type_archive() ) {
			return array(
				'kind' => 'pt_archive',
				'key'  => '',
			);
		}

		return null;
	}

	/**
	 * Raw template for a context ('' when none is configured).
	 *
	 * @param array{kind:string,key:string} $ctx
	 */
	public function template( array $ctx, string $field ): string {
		$s = $this->settings();

		switch ( $ctx['kind'] ) {
			case 'post':
				return (string) ( $s['post_types'][ $ctx['key'] ][ $field ] ?? '' );
			case 'term':
				return (string) ( $s['taxonomies'][ $ctx['key'] ][ $field ] ?? '' );
			case 'home':
				return (string) $s[ 'home_' . $field ];
			case 'author':
				return (string) $s[ 'author_' . $field ];
			case 'date':
				return (string) $s[ 'date_' . $field ];
			case 'search':
				return (string) $s[ 'search_' . $field ];
			case 'not_found':
				return (string) $s[ 'not_found_' . $field ];
			case 'pt_archive':
				return (string) $s[ 'pt_archive_' . $field ];
		}

		return '';
	}

	/**
	 * Resolved title for the current request, or '' to leave it alone.
	 */
	public function title_for_current(): string {
		$ctx = $this->context();
		if ( null === $ctx ) {
			return '';
		}

		$template = $this->template( $ctx, 'title' );
		if ( '' === $template && 'post' === $ctx['kind'] ) {
			$template = self::DEFAULT_SINGULAR_TITLE; // Legacy behavior for singular content.
		}

		return '' === $template ? '' : Variables::replace( $template, $this->variables( $ctx ) );
	}

	/**
	 * Resolved meta description template for the current request ('' = none configured).
	 */
	public function description_for_current(): string {
		$ctx = $this->context();
		if ( null === $ctx ) {
			return '';
		}

		$template = $this->template( $ctx, 'description' );

		return '' === $template ? '' : Variables::replace( $template, $this->variables( $ctx ) );
	}

	/**
	 * Resolve any user-entered text (e.g. a per-post custom title) against the current context.
	 */
	public function resolve( string $text ): string {
		$ctx = $this->context();

		return null === $ctx ? $text : Variables::replace( $text, $this->variables( $ctx ) );
	}

	/**
	 * @param array{kind:string,key:string,post?:\WP_Post} $ctx (post: resolve for that post instead of the queried one)
	 *
	 * @return array<string,string>
	 */
	public function variables( array $ctx ): array {
		$stored    = get_option( Settings::OPTION, array() );
		$separator = (string) ( $stored['seo']['title_separator'] ?? '-' );

		$vars = array(
			'sitename'    => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
			'tagline'     => wp_strip_all_tags( (string) get_bloginfo( 'description' ) ),
			'sep'         => $separator,
			'currentyear' => gmdate( 'Y' ),
			'page'        => $this->page_label(),
			'title'       => '',
		);

		switch ( $ctx['kind'] ) {
			case 'post':
				$post = $ctx['post'] ?? get_queried_object();
				if ( $post instanceof \WP_Post ) {
					$vars = array_merge( $vars, $this->post_variables( $post ) );
				}
				break;
			case 'term':
				$term = get_queried_object();
				if ( $term instanceof \WP_Term ) {
					$vars['title']            = wp_strip_all_tags( (string) $term->name );
					$vars['term']             = $vars['title'];
					$vars['term_description'] = wp_trim_words( wp_strip_all_tags( (string) term_description( $term->term_id ) ), 30, '…' );
				}
				break;
			case 'author':
				$author         = get_queried_object();
				$vars['author'] = $author && isset( $author->display_name ) ? (string) $author->display_name : '';
				$vars['title']  = $vars['author'];
				break;
			case 'search':
				$vars['search'] = (string) get_search_query();
				$vars['title']  = $vars['search'];
				break;
			case 'home':
				$vars['title'] = $vars['sitename'];
				break;
			case 'pt_archive':
			case 'date':
				$vars['title'] = wp_strip_all_tags( (string) get_the_archive_title() );
				break;
			case 'not_found':
				$vars['title'] = __( 'Page not found', 'scanvexa-seo' );
				break;
		}

		return array_map( 'strval', $vars );
	}

	/**
	 * Variables for one post (shared by the front end and admin previews).
	 *
	 * @return array<string,string>
	 */
	private function post_variables( \WP_Post $post ): array {
		$obj        = get_post_type_object( $post->post_type );
		$categories = 'post' === $post->post_type ? get_the_category( $post->ID ) : array();
		$source     = '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content;

		return array(
			'title'     => wp_strip_all_tags( (string) get_the_title( $post ) ),
			'excerpt'   => wp_trim_words( wp_strip_all_tags( strip_shortcodes( $source ) ), 30, '…' ),
			'date'      => (string) get_the_date( '', $post ),
			'modified'  => (string) get_the_modified_date( '', $post ),
			'author'    => (string) get_the_author_meta( 'display_name', $post->post_author ),
			'category'  => ! empty( $categories ) ? (string) $categories[0]->name : '',
			'post_type' => $obj && isset( $obj->labels->singular_name ) ? (string) $obj->labels->singular_name : $post->post_type,
		);
	}

	/**
	 * The title or meta description a post gets when its own field is empty:
	 * the same template and fallbacks MetaOutput uses on the front end.
	 *
	 * @param string $field "title" or "description".
	 */
	public function automatic_for_post( \WP_Post $post, string $field ): string {
		$ctx      = array( 'kind' => 'post', 'key' => $post->post_type, 'post' => $post );
		$template = $this->template( $ctx, $field );
		if ( '' === $template && 'title' === $field ) {
			$template = self::DEFAULT_SINGULAR_TITLE;
		}
		if ( '' !== $template ) {
			return wp_strip_all_tags( Variables::replace( $template, $this->variables( $ctx ) ) );
		}
		if ( 'description' !== $field ) {
			return '';
		}

		$source = '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content;

		return wp_trim_words( wp_strip_all_tags( $source ), 30, '…' );
	}

	private function page_label(): string {
		global $wp_query;

		$paged = (int) get_query_var( 'paged' );
		$total = isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 0;

		if ( $paged < 2 ) {
			return '';
		}

		/* translators: 1: current page number, 2: total pages */
		return $total > 1 ? sprintf( __( 'Page %1$d of %2$d', 'scanvexa-seo' ), $paged, $total ) : sprintf( __( 'Page %d', 'scanvexa-seo' ), $paged );
	}
}
