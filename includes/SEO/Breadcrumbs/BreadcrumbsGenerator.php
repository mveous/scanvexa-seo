<?php
/**
 * Basic breadcrumb trail: home → taxonomy/parent chain → current item.
 * Exposed as the [scvx_breadcrumbs] shortcode. Attributes (separator,
 * max_depth, home_label, taxonomy) override the global Breadcrumbs settings,
 * which in turn override the built-in defaults.
 *
 * @package Scvx\SEO\Breadcrumbs
 */

namespace Scvx\SEO\Breadcrumbs;

use Scvx\Admin\Settings;
use Scvx\Content\Text;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BreadcrumbsGenerator implements Registrable {

	public function register(): void {
		add_shortcode( 'scvx_breadcrumbs', array( $this, 'shortcode' ) );
	}

	/**
	 * Effective options: shortcode attributes > global settings > defaults.
	 * An attribute that is absent or empty falls through to the next level.
	 *
	 * @param array<string,mixed> $atts Raw shortcode attributes.
	 *
	 * @return array{separator:string,max_depth:int,home_label:string,taxonomy:string,taxonomies:array<string,string>}
	 */
	public function resolve_options( array $atts = array() ): array {
		$stored = get_option( Settings::OPTION, array() );
		$global = is_array( $stored ) && isset( $stored['breadcrumbs'] ) && is_array( $stored['breadcrumbs'] ) ? $stored['breadcrumbs'] : array();
		$global = array_replace( Settings::defaults()['breadcrumbs'], $global );

		$separator = $this->clean_text( $atts['separator'] ?? '', 10 );
		if ( '' === $separator ) {
			$separator = $this->clean_text( $global['separator'], 10 );
		}

		$home_label = $this->clean_text( $atts['home_label'] ?? '', 60 );
		if ( '' === $home_label ) {
			$home_label = $this->clean_text( $global['home_label'], 60 );
		}

		$has_depth = isset( $atts['max_depth'] ) && '' !== trim( (string) $atts['max_depth'] );

		return array(
			'separator'  => '' !== $separator ? $separator : '›',
			'max_depth'  => $has_depth ? absint( $atts['max_depth'] ) : absint( $global['max_depth'] ),
			'home_label' => '' !== $home_label ? $home_label : __( 'Home', 'scanvexa-seo' ),
			'taxonomy'   => sanitize_key( (string) ( $atts['taxonomy'] ?? '' ) ),
			'taxonomies' => array_map( 'strval', (array) $global['taxonomies'] ),
			'prefix'          => $this->clean_text( $global['prefix'] ?? '', 60 ),
			'archive_prefix'  => $this->clean_text( $global['archive_prefix'] ?? '', 60 ),
			'search_prefix'   => $this->clean_text( $global['search_prefix'] ?? '', 60 ),
			'not_found_label' => $this->clean_text( $global['not_found_label'] ?? '', 60 ),
		);
	}

	/**
	 * @param mixed $value
	 */
	private function clean_text( $value, int $max ): string {
		$value = trim( sanitize_text_field( (string) $value ) );

		return mb_strlen( $value ) > $max ? mb_substr( $value, 0, $max ) : $value;
	}

	/**
	 * @param array<string,mixed>|null $options Resolved options (see resolve_options()); defaults when null.
	 *
	 * @return array<int,array{label:string,url:string}>
	 */
	public function get_trail( ?array $options = null ): array {
		$options = $options ?? $this->resolve_options();
		$trail   = array( $this->home_crumb( $options ) );

		if ( is_front_page() ) {
			return $trail;
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$trail = array_merge( $trail, $this->post_crumbs( $post, $options ) );
			}
		} elseif ( is_home() ) {
			// The page that lists the posts, when the homepage is a static page.
			$page = get_queried_object();
			if ( $page instanceof \WP_Post ) {
				$trail[] = array(
					'label' => get_the_title( $page ),
					'url'   => '',
				);
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$trail   = array_merge( $trail, $this->parent_term_crumbs( $term ) );
				$trail[] = array(
					'label' => trim( ( $options['archive_prefix'] ?? '' ) . ' ' . $term->name ),
					'url'   => '',
				);
			}
		} elseif ( is_post_type_archive() ) {
			$trail[] = array(
				'label' => trim( ( $options['archive_prefix'] ?? '' ) . ' ' . post_type_archive_title( '', false ) ),
				'url'   => '',
			);
		} elseif ( is_search() ) {
			$trail[] = array(
				/* translators: %s: search query */
				'label' => trim( ( $options['search_prefix'] ?? '' ) . ' ' . sprintf( __( 'Search results for "%s"', 'scanvexa-seo' ), get_search_query() ) ),
				'url'   => '',
			);
		} elseif ( is_404() ) {
			$trail[] = array(
				'label' => '' !== ( $options['not_found_label'] ?? '' ) ? $options['not_found_label'] : __( 'Page not found', 'scanvexa-seo' ),
				'url'   => '',
			);
		}

		/**
		 * Filters the final breadcrumb trail.
		 *
		 * @param array<int,array{label:string,url:string}> $trail
		 */
		return (array) apply_filters( 'scvx/breadcrumbs_trail', $trail );
	}

	/**
	 * The trail of one post when it is not the page being viewed (previews and REST).
	 *
	 * @return array<int,array{label:string,url:string}>
	 */
	public function trail_for_post( \WP_Post $post ): array {
		$options = $this->resolve_options();
		$trail   = array( $this->home_crumb( $options ) );
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) {
			return $trail;
		}

		/** This filter is documented in get_trail(). */
		return (array) apply_filters( 'scvx/breadcrumbs_trail', array_merge( $trail, $this->post_crumbs( $post, $options ) ), $post );
	}

	/**
	 * @param array<string,mixed> $options
	 *
	 * @return array{label:string,url:string}
	 */
	private function home_crumb( array $options ): array {
		return array(
			'label' => $options['home_label'],
			'url'   => home_url( '/' ),
		);
	}

	/**
	 * Everything after Home for one post: its parents, terms or archive, then the post itself.
	 *
	 * @param array<string,mixed> $options
	 *
	 * @return array<int,array{label:string,url:string}>
	 */
	private function post_crumbs( \WP_Post $post, array $options ): array {
		$crumbs = array();

		if ( 'page' === $post->post_type ) {
			foreach ( $post->post_parent ? array_reverse( get_post_ancestors( $post ) ) : array() as $ancestor_id ) {
				$crumbs[] = array(
					'label' => get_the_title( $ancestor_id ),
					'url'   => (string) get_permalink( $ancestor_id ),
				);
			}
		} else {
			$is_post  = 'post' === $post->post_type;
			$taxonomy = $this->taxonomy_for( $post->post_type, $options );
			$taxonomy = '' === $taxonomy && $is_post ? 'category' : $taxonomy;
			$crumbs   = '' !== $taxonomy ? $this->term_crumbs( $post, $taxonomy ) : array();
			$archive  = ! $crumbs && ! $is_post ? $this->archive_crumb( $post->post_type ) : null; // No term assigned: keep the default crumb.
			if ( $archive ) {
				$crumbs[] = $archive;
			}
		}

		$crumbs[] = array(
			'label' => get_the_title( $post ),
			'url'   => '',
		);

		return $crumbs;
	}

	/**
	 * The taxonomy to build the middle crumb from for a post type, or '' to
	 * keep the built-in behaviour (first category for posts, archive link for
	 * other types). A shortcode attribute beats the per-post-type setting, and
	 * either is ignored unless it is a real taxonomy attached to the post type.
	 *
	 * @param array<string,mixed> $options
	 */
	private function taxonomy_for( string $post_type, array $options ): string {
		foreach ( array( (string) $options['taxonomy'], (string) ( $options['taxonomies'][ $post_type ] ?? '' ) ) as $taxonomy ) {
			if ( '' !== $taxonomy && taxonomy_exists( $taxonomy ) && object_in_taxonomy( $post_type, $taxonomy ) ) {
				return $taxonomy;
			}
		}

		return '';
	}

	/**
	 * Primary term of the post in $taxonomy (the one chosen in the editor, or a
	 * Yoast SEO / Rank Math primary term), falling back to the first assigned
	 * term. Null when the post has no term in it.
	 */
	public static function primary_term( \WP_Post $post, string $taxonomy ): ?\WP_Term {
		$terms = get_the_terms( $post->ID, $taxonomy );
		if ( ! is_array( $terms ) || empty( $terms ) ) {
			return null;
		}

		$primary_id = (int) get_post_meta( $post->ID, '_yoast_wpseo_primary_' . $taxonomy, true );
		if ( ! $primary_id ) {
			$primary_id = (int) get_post_meta( $post->ID, 'rank_math_primary_' . $taxonomy, true );
		}

		/**
		 * Filters the primary term ID used for the breadcrumb.
		 *
		 * @param int    $term_id  0 when none is known.
		 * @param int    $post_id
		 * @param string $taxonomy
		 */
		$primary_id = (int) apply_filters( 'scvx/breadcrumbs_primary_term_id', $primary_id, $post->ID, $taxonomy );
		$chosen     = null;

		foreach ( $terms as $term ) {
			if ( $primary_id && (int) $term->term_id === $primary_id ) {
				$chosen = $term; // Only a term actually assigned to the post can win.
				break;
			}
		}

		return $chosen ?? reset( $terms );
	}

	/**
	 * The post's primary term with its parents, highest level first.
	 *
	 * @return array<int,array{label:string,url:string}>
	 */
	private function term_crumbs( \WP_Post $post, string $taxonomy ): array {
		$term = self::primary_term( $post, $taxonomy );
		$own  = $term ? $this->term_crumb( $term, $taxonomy ) : null;

		return $own ? array_merge( $this->parent_term_crumbs( $term, $taxonomy ), array( $own ) ) : array();
	}

	/**
	 * @return array<int,array{label:string,url:string}>
	 */
	private function parent_term_crumbs( \WP_Term $term, string $taxonomy = '' ): array {
		$taxonomy = '' !== $taxonomy ? $taxonomy : (string) ( $term->taxonomy ?? '' );
		$crumbs   = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) ) as $parent_id ) {
			$parent = get_term( $parent_id, $taxonomy );
			$crumb  = $parent instanceof \WP_Term ? $this->term_crumb( $parent, $taxonomy ) : null;
			if ( $crumb ) {
				$crumbs[] = $crumb;
			}
		}

		return $crumbs;
	}

	/**
	 * @return array{label:string,url:string}|null
	 */
	private function term_crumb( \WP_Term $term, string $taxonomy ): ?array {
		$link = 'category' === $taxonomy ? get_category_link( $term ) : get_term_link( $term );
		if ( is_wp_error( $link ) || '' === (string) $link ) {
			return null;
		}

		return array(
			'label' => (string) $term->name,
			'url'   => (string) $link,
		);
	}

	/**
	 * @return array{label:string,url:string}|null
	 */
	private function archive_crumb( string $post_type ): ?array {
		$archive_link = get_post_type_archive_link( $post_type );
		if ( ! $archive_link ) {
			return null;
		}

		$post_type_obj = get_post_type_object( $post_type );

		return array(
			'label' => $post_type_obj ? $post_type_obj->labels->name : $post_type,
			'url'   => $archive_link,
		);
	}

	/**
	 * Keep the home crumb and the current page, dropping the oldest middle
	 * crumbs until at most $max_depth remain. 0 = unlimited; 1 behaves as 2.
	 *
	 * @param array<int,array{label:string,url:string}> $trail
	 *
	 * @return array<int,array{label:string,url:string}>
	 */
	private function limit_depth( array $trail, int $max_depth ): array {
		$trail = array_values( $trail );

		if ( $max_depth < 1 || count( $trail ) <= max( 2, $max_depth ) ) {
			return $trail;
		}

		$max_depth = max( 2, $max_depth );

		return array_merge( array( $trail[0] ), array_slice( $trail, -( $max_depth - 1 ) ) );
	}

	/**
	 * @param array<string,mixed> $atts Shortcode attributes.
	 */
	public function render( array $atts = array() ): void {
		$options = $this->resolve_options( $atts );
		$trail   = $this->limit_depth( $this->get_trail( $options ), $options['max_depth'] );

		if ( count( $trail ) < 2 ) {
			return;
		}

		echo '<nav class="scvx-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'scanvexa-seo' ) . '">';
		$last = count( $trail ) - 1;

		// Optional lead-in text such as "You are here:" (not part of the trail or its schema).
		if ( '' !== $options['prefix'] ) {
			echo '<span class="scvx-breadcrumbs__prefix">' . esc_html( $options['prefix'] ) . ' </span>';
		}

		foreach ( $trail as $index => $item ) {
			// Separators go between crumbs only: none before the first, none after the last.
			if ( $index > 0 ) {
				echo '<span class="scvx-breadcrumbs__sep"> ' . esc_html( $options['separator'] ) . ' </span>';
			}

			if ( '' !== $item['url'] && $index !== $last ) {
				printf( '<a href="%s">%s</a>', esc_url( $item['url'] ), esc_html( $item['label'] ) );
			} else {
				printf( '<span aria-current="page">%s</span>', esc_html( $item['label'] ) );
			}
		}

		echo '</nav>';
	}

	/**
	 * A trail as a schema.org BreadcrumbList, or null when there is nothing above the page.
	 *
	 * @param array<int,array{label:string,url:string}> $trail
	 *
	 * @return array<string,mixed>|null
	 */
	public static function schema( array $trail, string $page_url ): ?array {
		if ( count( $trail ) < 2 ) {
			return null;
		}

		$items = array();
		foreach ( array_values( $trail ) as $index => $item ) {
			$list_item = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => Text::plain( $item['label'] ),
			);
			if ( '' !== $item['url'] ) {
				$list_item['item'] = $item['url'];
			}
			$items[] = $list_item;
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $page_url . '#breadcrumb',
			'itemListElement' => $items,
		);
	}

	/**
	 * [scvx_breadcrumbs separator="/" max_depth="3" home_label="Start" taxonomy="genre"]
	 *
	 * @param array<string,mixed>|string $atts
	 */
	public function shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'separator'  => '',
				'max_depth'  => '',
				'home_label' => '',
				'taxonomy'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			'scvx_breadcrumbs'
		);

		ob_start();
		$this->render( $atts );

		return (string) ob_get_clean();
	}
}
