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
		register_rest_route(
			self::NAMESPACE,
			'/abilities/mcp-credential',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_credential' ),
					'permission_callback' => $this->permission( 'manage_settings' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'revoke_credential' ),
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
				'write' => in_array( $row[0], array( 'scanvexa/update-post-seo', 'scanvexa/dismiss-issue' ), true ),
			);
		}

		return array(
			'values'  => AbilitiesModule::options(),
			'has_api' => function_exists( 'wp_register_ability' ),
			'mcp'     => array(
				'url'        => McpServer::url(),
				'secure'     => McpCredential::secure_transport(),
				'credential' => McpCredential::status(),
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

	public function create_credential( \WP_REST_Request $request ): \WP_REST_Response {
		$options = AbilitiesModule::options();
		if ( ! $options['mcp_enabled'] || ! current_user_can( 'edit_posts' ) || ! McpCredential::secure_transport() ) {
			return $this->error( new \WP_Error( 'scvx_mcp_unavailable', __( 'Enable MCP and open this page over HTTPS with an account that can edit posts.', 'scanvexa-seo' ) ), 403 );
		}

		$allow_write = true === $request->get_param( 'allow_write' );
		if ( $allow_write && ! $options['allow_writes'] ) {
			return $this->error( new \WP_Error( 'scvx_mcp_write', __( 'Save the setting that allows SEO changes before issuing a write token.', 'scanvexa-seo' ) ), 403 );
		}

		$token = McpCredential::create( get_current_user_id(), $allow_write );
		if ( is_wp_error( $token ) ) {
			return $this->error( $token, 500 );
		}

		$response = $this->success( array( 'token' => $token, 'credential' => McpCredential::status() ), 201 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	public function revoke_credential(): \WP_REST_Response {
		if ( ! McpCredential::revoke() ) {
			return $this->error( new \WP_Error( 'scvx_mcp_revoke', __( 'Could not revoke the MCP connection.', 'scanvexa-seo' ) ), 500 );
		}

		return $this->success( McpCredential::status() );
	}
}
