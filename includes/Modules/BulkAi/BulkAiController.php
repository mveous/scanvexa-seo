<?php
/**
 * REST endpoints for Bulk AI: generate (saves nothing) and apply (saves
 * only what the user reviewed).
 *
 * @package Scvx\Modules\BulkAi
 */

namespace Scvx\Modules\BulkAi;

use Scvx\AI\Generators\MetaDescriptionGenerator;
use Scvx\AI\Generators\TitleGenerator;
use Scvx\Core\Plugin;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BulkAiController extends AbstractController {

	public const BATCH_SIZE = 5;

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/bulk-ai/generate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'generate' ),
				'permission_callback' => $this->permission( 'use_ai_generation' ),
				'args'                => array(
					'post_ids' => array(
						'required'          => true,
						'type'              => 'array',
						'sanitize_callback' => static function ( $value ) {
							return array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) ), 0, BulkAiController::BATCH_SIZE );
						},
					),
					'fields'   => array(
						'type'              => 'array',
						'sanitize_callback' => static function ( $value ) {
							return array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), array( 'title', 'description' ) ) );
						},
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/bulk-ai/apply',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'apply' ),
				'permission_callback' => $this->permission( 'use_ai_generation' ),
				'args'                => array(
					'items' => array(
						'required' => true,
						'type'     => 'array',
					),
				),
			)
		);
	}

	public function generate( \WP_REST_Request $request ): \WP_REST_Response {
		$plugin    = Plugin::instance();
		$providers = $plugin->get( 'ai.providers' );
		$prompts   = $plugin->get( 'ai.prompts' );
		$usage     = $plugin->get( 'ai.usage' );

		if ( ! $providers || ! $prompts || ! $usage ) {
			return $this->error( new \WP_Error( 'unavailable', __( 'AI services are unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$ids    = (array) $request->get_param( 'post_ids' );
		$fields = (array) $request->get_param( 'fields' );
		if ( ! $fields ) {
			$fields = array( 'title', 'description' );
		}

		$title_gen = new TitleGenerator( $providers, $prompts, $usage );
		$meta_gen  = new MetaDescriptionGenerator( $providers, $prompts, $usage );

		$results = array();
		$halt    = '';

		foreach ( $ids as $post_id ) {
			$post_id = (int) $post_id;
			$row     = array( 'post_id' => $post_id );

			if ( '' !== $halt ) {
				$row['error'] = $halt;
			} elseif ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				$row['error'] = __( 'You cannot edit this content.', 'scanvexa-seo' );
			} else {
				if ( in_array( 'title', $fields, true ) ) {
					$value = $title_gen->generate_for_post( $post_id );
					if ( is_wp_error( $value ) ) {
						$row['error'] = $value->get_error_message();
					} else {
						$row['title'] = $value;
					}
				}
				if ( ! isset( $row['error'] ) && in_array( 'description', $fields, true ) ) {
					$value = $meta_gen->generate_for_post( $post_id );
					if ( is_wp_error( $value ) ) {
						$row['error'] = $value->get_error_message();
					} else {
						$row['description'] = $value;
					}
				}
				// Stop spending requests once the usage limit is what is failing.
				if ( isset( $row['error'] ) && is_wp_error( $usage->can_make_request() ) ) {
					$halt = $row['error'];
				}
			}

			$results[] = $row;
		}

		return $this->success(
			array(
				'results' => $results,
				'halted'  => '' !== $halt,
			)
		);
	}

	public function apply( \WP_REST_Request $request ): \WP_REST_Response {
		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $repository ) {
			return $this->error( new \WP_Error( 'unavailable', __( 'Metadata service is unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$saved  = array();
		$failed = array();

		foreach ( array_slice( (array) $request->get_param( 'items' ), 0, 100 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$post_id = isset( $item['post_id'] ) ? absint( $item['post_id'] ) : 0;
			if ( ! $post_id || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				$failed[] = $post_id;
				continue;
			}

			$data = array();
			if ( isset( $item['title'] ) && is_string( $item['title'] ) && '' !== trim( $item['title'] ) ) {
				$data['title'] = mb_substr( sanitize_text_field( $item['title'] ), 0, 120 );
			}
			if ( isset( $item['description'] ) && is_string( $item['description'] ) && '' !== trim( $item['description'] ) ) {
				$data['description'] = mb_substr( sanitize_textarea_field( $item['description'] ), 0, 320 );
			}
			if ( ! $data ) {
				continue;
			}

			$repository->update( $post_id, $data );
			$saved[] = $post_id;
		}

		return $this->success(
			array(
				'saved'  => $saved,
				'failed' => $failed,
			)
		);
	}
}
