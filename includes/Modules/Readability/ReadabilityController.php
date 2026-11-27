<?php
/**
 * POST /scvx/v1/readability
 *
 * @package Scvx\Modules\Readability
 */

namespace Scvx\Modules\Readability;

use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReadabilityController extends AbstractController {

	private ReadabilityAnalyzer $analyzer;

	public function __construct( ReadabilityAnalyzer $analyzer ) {
		$this->analyzer = $analyzer;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/readability',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'analyze' ),
				'permission_callback' => $this->permission( 'edit_seo_meta' ),
				'args'                => array(
					'post_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'content' => array(
						'required' => false,
						'type'     => 'string',
					),
					'keyword' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	public function analyze( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id = (int) $request->get_param( 'post_id' );
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->error( new \WP_Error( 'forbidden', __( 'You cannot edit this content.', 'scanvexa-seo' ) ), 403 );
		}

		$content = $request->get_param( 'content' );
		if ( is_string( $content ) ) {
			$content = mb_substr( $content, 0, ReadabilityAnalyzer::MAX_CHARS, 'UTF-8' );
		} else {
			$content = (string) $post->post_content;
		}

		$keyword = $request->get_param( 'keyword' );
		if ( ! is_string( $keyword ) || '' === $keyword ) {
			$keyword = (string) get_post_meta( $post_id, '_scvx_focus_keyword', true );
		}

		return $this->success( $this->analyzer->analyze( ReadabilityModule::render_content( $content ), $keyword, determine_locale() ) );
	}
}
