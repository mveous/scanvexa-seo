<?php
/**
 * REST routes for the llms.txt tab: generator status, preview and structure check.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Core\Plugin;
use Scvx\LlmsTxt\LlmsTxtGenerator;
use Scvx\LlmsTxt\LlmsTxtValidator;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LlmsApi extends AbstractController {

	private const PREVIEW_LIMIT = 60000;

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/llms/status',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/llms/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
				'args'                => array(
					'full' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	private function generator(): ?LlmsTxtGenerator {
		$generator = $this->plugin->get( 'llms.generator' );

		return $generator instanceof LlmsTxtGenerator ? $generator : null;
	}

	public function status(): \WP_REST_Response {
		$generator = $this->generator();
		if ( ! $generator ) {
			return $this->error( new \WP_Error( 'scvx_unavailable', __( 'The llms.txt generator is unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$status = $generator->status();

		return $this->success(
			array(
				'enabled'      => (bool) $status['enabled'],
				'url'          => (string) $status['url'],
				'full_url'     => (string) $status['full_url'],
				'conflict'     => $status['conflict'] ? (string) ( $status['conflict']['message'] ?? '' ) : '',
				'errors'       => array_map( 'strval', (array) $status['errors'] ),
				'empty'        => (bool) $status['empty'],
				'include_full' => ! empty( $generator->settings()['include_full'] ),
			)
		);
	}

	/**
	 * Builds the file from the saved settings and runs the structure check,
	 * without caching or serving anything.
	 */
	public function preview( \WP_REST_Request $request ): \WP_REST_Response {
		$generator = $this->generator();
		if ( ! $generator ) {
			return $this->error( new \WP_Error( 'scvx_unavailable', __( 'The llms.txt generator is unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$full = (bool) $request['full'];
		$body = $generator->build( $full );

		if ( null === $body ) {
			return $this->success(
				array(
					'empty'     => true,
					'body'      => '',
					'bytes'     => 0,
					'truncated' => false,
					'errors'    => array(),
				)
			);
		}

		$errors    = LlmsTxtValidator::validate( $body, $full );
		$bytes     = strlen( $body );
		$truncated = $bytes > self::PREVIEW_LIMIT;

		return $this->success(
			array(
				'empty'     => false,
				'body'      => $truncated ? mb_strcut( $body, 0, self::PREVIEW_LIMIT, 'UTF-8' ) : $body,
				'bytes'     => $bytes,
				'truncated' => $truncated,
				'errors'    => $errors,
			)
		);
	}
}
