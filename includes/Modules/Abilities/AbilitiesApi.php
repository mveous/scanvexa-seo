<?php
/**
 * REST API for the "AI assistants" settings tab (React admin).
 *
 * @package Scvx\Modules\Abilities
 */

namespace Scvx\Modules\Abilities;

use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AbilitiesApi extends AbstractController {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/abilities',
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
		$rows = array();
		foreach ( ( new AbilitiesSettings() )->summary_rows() as $row ) {
			$rows[] = array(
				'name'  => $row[0],
				'data'  => $row[1],
				'who'   => $row[2],
				'write' => in_array( $row[0], array( 'scanvexa/update-post-seo', 'scanvexa/dismiss-issue', 'scanvexa/create-redirect' ), true ),
			);
		}

		return array(
			'values'  => AbilitiesModule::options(),
			'has_api' => function_exists( 'wp_register_ability' ),
			'mcp'     => array(
				'url'          => McpServer::url(),
				'username'     => (string) wp_get_current_user()->user_login,
				'profile_url'  => admin_url( 'profile.php#application-passwords-section' ),
				'passwords_ok' => function_exists( 'wp_is_application_passwords_available_for_user' ) ? (bool) wp_is_application_passwords_available_for_user( get_current_user_id() ) : false,
			),
			'rows'    => $rows,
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

		AbilitiesModule::save( $values );

		return $this->success( $this->payload() );
	}
}
