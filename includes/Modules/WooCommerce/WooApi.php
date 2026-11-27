<?php
/**
 * REST API for the WooCommerce settings tab (React admin).
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WooApi extends AbstractController {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/woocommerce',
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
	}

	private function inactive(): ?\WP_REST_Response {
		if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' ) ) {
			return null;
		}

		return $this->error( new \WP_Error( 'scvx_woo_inactive', __( 'WooCommerce is not active on this site.', 'scanvexa-seo' ) ), 404 );
	}

	/**
	 * @return array<string,mixed>
	 */
	private function payload(): array {
		return array(
			'values'    => Options::get(),
			'variables' => TemplateRenderer::documented(),
			'policies'  => Options::STOCK_POLICIES,
		);
	}

	public function show(): \WP_REST_Response {
		return $this->inactive() ?? $this->success( $this->payload() );
	}

	public function save( \WP_REST_Request $request ): \WP_REST_Response {
		$blocked = $this->inactive();
		if ( $blocked ) {
			return $blocked;
		}
		$values = $request->get_param( 'values' );
		if ( ! is_array( $values ) ) {
			return $this->error( new \WP_Error( 'scvx_bad_values', __( 'No settings were sent.', 'scanvexa-seo' ) ), 400 );
		}

		Options::save( $values );

		return $this->success( $this->payload() );
	}
}
