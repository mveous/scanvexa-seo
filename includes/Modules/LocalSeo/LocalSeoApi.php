<?php
/**
 * REST API for the Local SEO settings tab (React admin).
 *
 * @package Scvx\Modules\LocalSeo
 */

namespace Scvx\Modules\LocalSeo;

use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocalSeoApi extends AbstractController {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/local-seo',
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

	/**
	 * @return array<string,mixed>
	 */
	private function payload(): array {
		$o     = LocalSeoOptions::get();
		$pages = get_pages(
			array(
				'number'      => 300,
				'sort_column' => 'post_title',
				'post_status' => 'publish',
			)
		);

		return array(
			'values'        => $o,
			'checks'        => LocalSeoOptions::checks( $o ),
			'types'         => LocalSeoOptions::types(),
			'days'          => array_keys( LocalSeoOptions::DAYS ),
			'max_locations' => LocalSeoOptions::MAX_LOCATIONS,
			'range_slots'   => LocalSeoOptions::RANGE_SLOTS,
			'pages'         => array_map(
				static fn( $p ) => array(
					'id'    => (int) $p->ID,
					'title' => '' !== $p->post_title ? $p->post_title : '#' . $p->ID,
				),
				is_array( $pages ) ? $pages : array()
			),
		);
	}

	public function show(): \WP_REST_Response {
		return $this->success( $this->payload() );
	}

	public function save( \WP_REST_Request $request ): \WP_REST_Response {
		$values = $request->get_param( 'values' );
		if ( ! is_array( $values ) ) {
			return $this->error( new \WP_Error( 'scvx_bad_values', __( 'No settings were sent.', 'scanvexa-seo' ) ), 400 );
		}

		$result            = LocalSeoOptions::save( $values );
		$payload           = $this->payload();
		$payload['notice'] = $result['message'];

		return $this->success( $payload );
	}
}
