<?php
/**
 * Suggests internal links. Candidate pages are chosen locally (same category,
 * same tags, keyword match); the AI only ranks them and picks an anchor phrase.
 * Every suggestion is verified: the target must be one of the local
 * candidates and the anchor must really appear in the text, so the AI can
 * neither invent a URL nor a phrase.
 *
 * @package Scvx\AI\Generators
 */

namespace Scvx\AI\Generators;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class InternalLinkSuggester extends AbstractGenerator {

	private const MAX_CANDIDATES = 25;
	private const MAX_LINKS      = 3;

	/**
	 * @return array<int,array{post_id:int,title:string,url:string,anchor:string}>|\WP_Error
	 */
	public function suggest_for_post( int $post_id, string $editor_content = '' ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'scvx_not_found', __( 'Post not found.', 'scanvexa-seo' ) );
		}

		$text = $this->plain_text( $post, $editor_content );
		if ( strlen( $text ) < 200 ) {
			return new \WP_Error( 'scvx_no_content', __( 'Write a little more text first; there is not enough to suggest links from.', 'scanvexa-seo' ) );
		}

		$html       = '' !== trim( $editor_content ) ? $editor_content : $post->post_content;
		$candidates = $this->candidates( $post, $html );

		if ( ! $candidates ) {
			return new \WP_Error( 'scvx_no_candidates', __( 'No other published pages were found to link to.', 'scanvexa-seo' ) );
		}

		$lines = array();
		foreach ( $candidates as $candidate ) {
			$lines[] = $candidate['id'] . ' | ' . $candidate['title'];
		}

		$context                    = $this->build_post_context( $post );
		$context['body']            = $text;
		$context['link_candidates'] = implode( "\n", $lines );

		$result = $this->run( 'internal_link_suggestions', $this->prompts->for_internal_links( $context ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$json = $result->json();
		if ( null === $json || ! isset( $json['links'] ) || ! is_array( $json['links'] ) ) {
			return new \WP_Error( 'scvx_invalid_ai_response', __( 'The AI response could not be read as link suggestions.', 'scanvexa-seo' ) );
		}

		$by_id = array();
		foreach ( $candidates as $candidate ) {
			$by_id[ $candidate['id'] ] = $candidate;
		}

		$links = array();
		$used  = array();

		foreach ( $json['links'] as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['candidate_id'], $entry['anchor'] ) || ! is_scalar( $entry['anchor'] ) ) {
				continue;
			}

			$id = (int) $entry['candidate_id'];
			if ( ! isset( $by_id[ $id ] ) || isset( $used[ $id ] ) ) {
				continue;
			}

			$anchor = $this->find_anchor( $text, trim( wp_strip_all_tags( (string) $entry['anchor'] ) ) );
			if ( '' === $anchor ) {
				continue;
			}

			$used[ $id ] = true;
			$links[]     = array(
				'post_id' => $id,
				'title'   => $by_id[ $id ]['title'],
				'url'     => $by_id[ $id ]['url'],
				'anchor'  => $anchor,
			);

			if ( count( $links ) >= self::MAX_LINKS ) {
				break;
			}
		}

		return $links;
	}

	/**
	 * Return the anchor exactly as written in the text (2-6 words), or '' if absent.
	 */
	private function find_anchor( string $text, string $anchor ): string {
		$words = preg_split( '/\s+/', $anchor ) ?: array();
		if ( count( $words ) < 2 || count( $words ) > 6 || strlen( $anchor ) > 80 ) {
			return '';
		}

		$pos = stripos( $text, $anchor );
		if ( false === $pos ) {
			return '';
		}

		return substr( $text, $pos, strlen( $anchor ) );
	}

	/**
	 * Local candidate pool: same categories and tags first, then a keyword
	 * search, excluding this post and pages it already links to.
	 *
	 * @return array<int,array{id:int,title:string,url:string}>
	 */
	private function candidates( \WP_Post $post, string $html ): array {
		$ids = array();

		$taxonomies = array_filter( get_object_taxonomies( $post->post_type ), 'is_taxonomy_viewable' );
		$terms      = array();
		foreach ( $taxonomies as $taxonomy ) {
			$terms[ $taxonomy ] = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
		}

		$base = array(
			'post_type'              => $post->post_type,
			'post_status'            => 'publish',
			'post__not_in'           => array( $post->ID ),
			'posts_per_page'         => self::MAX_CANDIDATES,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'has_password'           => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'orderby'                => 'date',
			'order'                  => 'DESC',
		);

		$tax_query = array( 'relation' => 'OR' );
		foreach ( $terms as $taxonomy => $term_ids ) {
			if ( is_array( $term_ids ) && $term_ids ) {
				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $term_ids,
				);
			}
		}
		if ( count( $tax_query ) > 1 ) {
			$ids = array_merge( $ids, get_posts( $base + array( 'tax_query' => $tax_query ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small, capped, editor-triggered query.
		}

		$keywords = trim( (string) get_post_meta( $post->ID, '_scvx_focus_keyword', true ) );
		$search   = '' !== $keywords ? $keywords : wp_strip_all_tags( get_the_title( $post ) );
		if ( '' !== $search ) {
			$ids = array_merge( $ids, get_posts( $base + array( 's' => $search ) ) );
		}

		$ids = array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), 0, self::MAX_CANDIDATES );

		$out = array();
		foreach ( $ids as $id ) {
			$url = get_permalink( $id );
			if ( ! $url || false !== strpos( $html, $url ) ) {
				continue; // Already linked.
			}
			if ( '1' === (string) get_post_meta( $id, '_scvx_robots_noindex', true ) ) {
				continue;
			}
			$out[] = array(
				'id'    => $id,
				'title' => wp_strip_all_tags( get_the_title( $id ) ),
				'url'   => $url,
			);
		}

		return $out;
	}
}
