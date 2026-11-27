<?php
/**
 * REST API for the Multilingual settings tab (React admin).
 *
 * @package Scvx\Modules\Multilingual
 */

namespace Scvx\Modules\Multilingual;

use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MultilingualApi extends AbstractController {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/multilingual',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => $this->permission( 'manage_settings' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => $this->permission( 'manage_settings' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/multilingual/status',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
	}

	/**
	 * Options in the form the UI edits: output_hreflang is 'auto', '1' or '0'.
	 *
	 * @return array<string,mixed>
	 */
	private function values(): array {
		$o = Multilingual::options();

		return array(
			'output_hreflang' => null === $o['output_hreflang'] ? 'auto' : ( $o['output_hreflang'] ? '1' : '0' ),
			'x_default'       => $o['x_default'],
			'sitemap'         => $o['sitemap'],
			'ai'              => $o['ai'],
		);
	}

	public function show(): \WP_REST_Response {
		return $this->success(
			array(
				'values' => $this->values(),
				'status' => Multilingual::status(),
			)
		);
	}

	public function save( \WP_REST_Request $request ): \WP_REST_Response {
		$values = $request->get_param( 'values' );
		if ( ! is_array( $values ) ) {
			return $this->error( new \WP_Error( 'scvx_bad_values', __( 'No settings were sent.', 'scanvexa-seo' ) ), 400 );
		}

		Multilingual::save( $values );

		return $this->success(
			array(
				'values' => $this->values(),
				'status' => Multilingual::status(),
			)
		);
	}

	public function status(): \WP_REST_Response {
		return $this->success( Multilingual::status() );
	}
}
