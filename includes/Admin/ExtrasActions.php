<?php
/**
 * Saves the "Site tools" settings tab (image ALT text, header/footer code,
 * role access).
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Extras\ExtrasModule;
use Scvx\Features\CapabilityManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExtrasActions implements Registrable {

	public function register(): void {
		add_action( 'admin_post_scvx_save_extras', array( $this, 'handle_save' ) );
	}

	public function handle_save(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'scvx_settings' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		/** @var CapabilityManager|null $caps */
		$caps = Plugin::instance()->get( 'capabilities' );
		if ( ! $caps || ! $caps->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$raw     = isset( $_POST['extras'] ) && is_array( $_POST['extras'] ) ? wp_unslash( $_POST['extras'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is whitelisted and sanitized below.
		$current = get_option( ExtrasModule::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		$message = '';

		switch ( $section ) {
			case 'image_seo':
				$current['image_seo'] = ExtrasModule::image_settings_for_save(
					! empty( $raw['image_enabled'] ),
					is_string( $raw['image_template'] ?? null ) ? $raw['image_template'] : '%title%'
				);
				break;

			case 'code':
				if ( ! current_user_can( 'unfiltered_html' ) ) {
					$this->back( 'error', __( 'Only users who are allowed to add unfiltered HTML (normally administrators) can save custom code.', 'scanvexa-seo' ) );
				}
				$code            = array_map( static fn( $value ): string => is_string( $value ) ? $value : '', $raw );
				$current['code'] = array(
					'head'        => $code['code_head'] ?? '',
					'body'        => $code['code_body'] ?? '',
					'footer'      => $code['code_footer'] ?? '',
					'skip_admins' => ! empty( $raw['code_skip_admins'] ),
				);
				break;

			case 'roles':
				$roles   = array();
				$allowed = array_keys( ExtrasModule::ROLE_CAPS );
				foreach ( $caps->actions() as $action ) {
					$role = sanitize_key( $raw['roles'][ $action ] ?? '' );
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

			default:
				$this->back( 'error', __( 'Unknown section.', 'scanvexa-seo' ) );
		}

		update_option( ExtrasModule::OPTION, $current, false );

		$this->back( 'saved', $message );
	}

	private function back( string $status, string $message = '' ): void {
		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'page'    => Menu::SETTINGS_SLUG,
						'tab'     => 'extras',
						'status'  => $status,
						'message' => $message,
					)
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
