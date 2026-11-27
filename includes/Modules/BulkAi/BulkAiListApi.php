<?php
/**
 * Read route for the React Bulk AI screen: the filtered, paginated post list.
 * Mirrors the query the classic BulkAiView builds server-side.
 *
 * @package Scvx\Modules\BulkAi
 */

namespace Scvx\Modules\BulkAi;

use Scvx\Core\Plugin;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BulkAiListApi extends AbstractController {

	public const PER_PAGE = 50;

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/bulk-ai/posts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_posts' ),
				'permission_callback' => $this->permission( 'use_ai_generation' ),
				'args'                => array(
					'post_type' => array(
						'type'              => 'string',
						'default'           => 'post',
						'sanitize_callback' => 'sanitize_key',
					),
					'missing'   => array(
						'type'              => 'string',
						'default'           => 'any',
						'sanitize_callback' => 'sanitize_key',
					),
					's'         => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'paged'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	public function list_posts( \WP_REST_Request $request ): \WP_REST_Response {
		$plugin     = Plugin::instance();
		$providers  = $plugin->get( 'ai.providers' );
		$repository = $plugin->get( 'seo.meta_repository' );

		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );

		$type    = (string) $request->get_param( 'post_type' );
		$missing = (string) $request->get_param( 'missing' );
		$search  = (string) $request->get_param( 's' );
		$paged   = max( 1, (int) $request->get_param( 'paged' ) );

		if ( ! isset( $types[ $type ] ) ) {
			$type = isset( $types['post'] ) ? 'post' : (string) key( $types );
		}
		if ( ! in_array( $missing, array( 'any', 'title', 'description', 'either' ), true ) ) {
			$missing = 'any';
		}

		$args = array(
			'post_type'      => $type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $paged,
			's'              => $search,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( $repository && 'any' !== $missing ) {
			$not_set = static function ( string $key ): array {
				return array(
					'relation' => 'OR',
					array(
						'key'     => $key,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => $key,
						'value'   => '',
						'compare' => '=',
					),
				);
			};
			$title_q = $not_set( $repository->meta_key( 'title' ) );
			$desc_q  = $not_set( $repository->meta_key( 'description' ) );

			if ( 'title' === $missing ) {
				$args['meta_query'] = $title_q; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			} elseif ( 'description' === $missing ) {
				$args['meta_query'] = $desc_q; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			} else {
				$args['meta_query'] = array( 'relation' => 'OR', $title_q, $desc_q ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			}
		}

		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$items[] = array(
				'id'          => (int) $post->ID,
				'title'       => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
				'status'      => $post->post_status,
				'seoTitle'    => $repository ? (string) $repository->get( $post->ID, 'title' ) : '',
				'description' => $repository ? (string) $repository->get( $post->ID, 'description' ) : '',
			);
		}

		$type_list = array();
		foreach ( $types as $slug => $obj ) {
			$type_list[] = array(
				'value' => (string) $slug,
				'label' => $obj->labels->name,
			);
		}

		return $this->success(
			array(
				'items'      => $items,
				'total'      => (int) $query->found_posts,
				'perPage'    => self::PER_PAGE,
				'types'      => $type_list,
				'postType'   => $type,
				'configured' => $providers ? (bool) $providers->is_configured() : false,
				'batchSize'  => BulkAiController::BATCH_SIZE,
			)
		);
	}
}
