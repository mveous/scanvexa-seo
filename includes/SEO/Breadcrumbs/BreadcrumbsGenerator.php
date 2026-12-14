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
		$trail   = array(
			array(
				'label' => $options['home_label'],
				'url'   => home_url( '/' ),
			),
		);

		if ( is_front_page() ) {
			return $trail;
		}

		if ( is_singular() ) {
			$post = get_queried_object();

			if ( $post instanceof \WP_Post ) {
				$taxonomy = 'page' === $post->post_type ? '' : $this->taxonomy_for( $post->post_type, $options );

				if ( 'page' === $post->post_type && $post->post_parent ) {
					$ancestors = array_reverse( get_post_ancestors( $post ) );
					foreach ( $ancestors as $ancestor_id ) {
						$trail[] = array(
							'label' => get_the_title( $ancestor_id ),
							'url'   => (string) get_permalink( $ancestor_id ),
						);
					}
				} elseif ( '' !== $taxonomy ) {
					$crumb = $this->term_crumb( $post, $taxonomy );
					if ( ! $crumb && 'post' !== $post->post_type ) {
						$crumb = $this->archive_crumb( $post->post_type ); // No term assigned: keep the default crumb.
					}
					if ( $crumb ) {
						$trail[] = $crumb;
					}
				} elseif ( 'post' === $post->post_type ) {
					$categories = get_the_category( $post->ID );
					if ( ! empty( $categories ) ) {
						$trail[] = array(
							'label' => $categories[0]->name,
							'url'   => (string) get_category_link( $categories[0] ),
						);
					}
				} elseif ( 'page' !== $post->post_type ) {
					$crumb = $this->archive_crumb( $post->post_type );
					if ( $crumb ) {
						$trail[] = $crumb;
					}
				}

				$trail[] = array(
					'label' => get_the_title( $post ),
					'url'   => '',
				);
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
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
	 * Primary term of the post in $taxonomy (Yoast SEO / Rank Math primary
	 * term, or the scvx/breadcrumbs_primary_term_id filter), falling back to
	 * the first assigned term. Null when the post has no term in it.
	 *
	 * @return array{label:string,url:string}|null
	 */
	private function term_crumb( \WP_Post $post, string $taxonomy ): ?array {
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

		$chosen = $chosen ?? reset( $terms );
		$link   = get_term_link( $chosen );

		if ( is_wp_error( $link ) ) {
			return null;
		}

		return array(
			'label' => (string) $chosen->name,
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
