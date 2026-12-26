<?php
/**
 * REST routes for the "Site tools" tab: automatic image ALT text, header and
 * footer code, and per-role access. Uses the same option (`scvx_extras`) and
 * the same rules as Scvx\Admin\ExtrasActions.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Core\Plugin;
use Scvx\Extras\ExtrasModule;
use Scvx\Features\CapabilityManager;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExtrasApi extends AbstractController {

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/extras',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'read' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/extras/(?P<section>image_seo|code|roles)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
	}

	private function caps(): ?CapabilityManager {
		$caps = $this->plugin->get( 'capabilities' );

		return $caps instanceof CapabilityManager ? $caps : null;
	}

	private function snapshot(): array {
		$o    = ExtrasModule::options();
		$caps = $this->caps();

		return array(
			'image_seo'         => $o['image_seo'],
			'code'              => $o['code'],
			'roles'             => (object) $o['roles'],
			'actions'           => $caps ? $caps->actions() : array(),
			'sensitive_actions' => ExtrasModule::SENSITIVE_ACTIONS,
			'role_slugs'        => array_keys( ExtrasModule::ROLE_CAPS ),
			'can_unfiltered'    => current_user_can( 'unfiltered_html' ),
		);
	}

	public function read(): \WP_REST_Response {
		return $this->success( $this->snapshot() );
	}

	public function save( \WP_REST_Request $request ): \WP_REST_Response {
		$section = (string) $request['section'];
		$raw     = $request->get_json_params();
		$raw     = is_array( $raw ) ? $raw : array();
		$current = get_option( ExtrasModule::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		$message = '';

		switch ( $section ) {
			case 'image_seo':
				$current['image_seo'] = ExtrasModule::image_settings_for_save(
					! empty( $raw['enabled'] ),
					is_string( $raw['template'] ?? null ) ? $raw['template'] : '%title%'
				);
				break;

			case 'code':
				if ( ! current_user_can( 'unfiltered_html' ) ) {
					return $this->error( new \WP_Error( 'scvx_forbidden', __( 'Only users who are allowed to add unfiltered HTML (normally administrators) can save custom code.', 'scanvexa-seo' ) ), 403 );
				}
				$code            = array_map( static fn( $value ): string => is_string( $value ) ? $value : '', $raw );
				$current['code'] = array(
					'head'        => $code['head'] ?? '',
					'body'        => $code['body'] ?? '',
					'footer'      => $code['footer'] ?? '',
					'skip_admins' => ! empty( $raw['skip_admins'] ),
				);
				break;

			case 'roles':
				$caps    = $this->caps();
				$roles   = array();
				$allowed = array_keys( ExtrasModule::ROLE_CAPS );
				$input   = isset( $raw['roles'] ) && is_array( $raw['roles'] ) ? $raw['roles'] : array();
				foreach ( $caps ? $caps->actions() : array() as $action ) {
					$role = sanitize_key( $input[ $action ] ?? '' );
					if ( ! in_array( $role, $allowed, true ) ) {
						continue;
					}
					if ( in_array( $action, ExtrasModule::SENSITIVE_ACTIONS, true ) && ! in_array( $role, array( 'administrator', 'editor' ), true ) ) {
						$message = __( 'Some sensitive actions can only be given to administrators or editors; those were kept at their safer setting.', 'scanvexa-seo' );
						continue;
					}
					$roles[ $action ] = $role;
				}
				$current['roles'] = $roles;
				break;
		}

		update_option( ExtrasModule::OPTION, $current, false );

		$data            = $this->snapshot();
		$data['message'] = $message;

		return $this->success( $data );
	}
}
