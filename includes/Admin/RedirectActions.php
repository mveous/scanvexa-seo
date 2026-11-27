<?php
/**
 * admin-post.php handlers for the Redirects & 404s screen.
 *
 * One endpoint (`scvx_redirects_do`) dispatches on a fixed allow-list of
 * operations. Every request checks the nonce and the `manage_redirects`
 * capability, then redirects back with a status message.
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Features\CapabilityManager;
use Scvx\Redirects\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RedirectActions implements Registrable {

	public const ACTION = 'scvx_redirects_do';
	public const NONCE  = 'scvx_redirects';

	public static function flash_key(): string {
		return 'scvx_redirects_flash_' . get_current_user_id();
	}

	/**
	 * Read and clear the pending notice.
	 *
	 * @return array{0:string,1:string}|null Status (saved|error) and message.
	 */
	public static function take_flash(): ?array {
		$flash = get_transient( self::flash_key() );
		if ( ! is_array( $flash ) || 2 !== count( $flash ) ) {
			return null;
		}
		delete_transient( self::flash_key() );

		return array( 'error' === $flash[0] ? 'error' : 'saved', (string) $flash[1] );
	}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	public function handle(): void {
		check_admin_referer( self::NONCE );

		/** @var CapabilityManager|null $caps */
		$caps = Plugin::instance()->get( 'capabilities' );
		$can  = $caps ? $caps->current_user_can( 'manage_redirects' ) : current_user_can( 'manage_options' );

		if ( ! $can ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$manager = RedirectManager::instance();
		if ( ! $manager ) {
			$this->back( 'error', __( 'The redirect module is not available.', 'scanvexa-seo' ), array() );
		}

		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$return = isset( $_POST['return'] ) && is_array( $_POST['return'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['return'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised via array_map.
		$ids    = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to int via array_map.

		switch ( $op ) {
			case 'save_rule':
				$result = $manager->save_rule(
					array(
						'id'            => isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0,
						'source_path'   => isset( $_POST['source_path'] ) ? sanitize_text_field( wp_unslash( $_POST['source_path'] ) ) : '',
						'target_path'   => isset( $_POST['target_path'] ) ? sanitize_text_field( wp_unslash( $_POST['target_path'] ) ) : '',
						'redirect_type' => isset( $_POST['redirect_type'] ) ? absint( $_POST['redirect_type'] ) : 301,
						'match_type'    => isset( $_POST['match_type'] ) ? sanitize_key( wp_unslash( $_POST['match_type'] ) ) : 'exact',
					)
				);
				if ( is_wp_error( $result ) ) {
					$this->back( 'error', $result->get_error_message(), $return );
				}
				$this->back( 'saved', __( 'Redirect saved.', 'scanvexa-seo' ), $return );
				break;

			case 'bulk_rules':
				$bulk = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
				if ( ! $ids || ! in_array( $bulk, array( 'delete', 'activate', 'deactivate' ), true ) ) {
					$this->back( 'error', __( 'Choose at least one redirect and an action.', 'scanvexa-seo' ), $return );
				}
				$count = $manager->bulk( $bulk, $ids );
				/* translators: %d: number of redirects changed */
				$this->back( 'saved', sprintf( _n( '%d redirect updated.', '%d redirects updated.', $count, 'scanvexa-seo' ), $count ), $return );
				break;

			case 'convert_404':
				$result = $manager->convert_404(
					isset( $_POST['log_id'] ) ? absint( $_POST['log_id'] ) : 0,
					isset( $_POST['target_path'] ) ? sanitize_text_field( wp_unslash( $_POST['target_path'] ) ) : '',
					isset( $_POST['redirect_type'] ) ? absint( $_POST['redirect_type'] ) : 301
				);
				if ( is_wp_error( $result ) ) {
					$this->back( 'error', $result->get_error_message(), $return );
				}
				$this->back( 'saved', __( 'Redirect created and the broken URL removed from the log.', 'scanvexa-seo' ), $return );
				break;

			case 'bulk_404':
				$bulk = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
				if ( ! $ids || ! in_array( $bulk, array( 'ignore', 'restore', 'delete' ), true ) ) {
					$this->back( 'error', __( 'Choose at least one broken URL and an action.', 'scanvexa-seo' ), $return );
				}
				$count = 'delete' === $bulk ? $manager->delete_404( $ids ) : $manager->ignore_404( $ids, 'ignore' === $bulk );
				/* translators: %d: number of log entries changed */
				$this->back( 'saved', sprintf( _n( '%d entry updated.', '%d entries updated.', $count, 'scanvexa-seo' ), $count ), $return );
				break;

			case 'clear_404':
				$manager->clear_404();
				$this->back( 'saved', __( '404 log cleared.', 'scanvexa-seo' ), $return );
				break;

			case 'save_options':
				RedirectManager::save_options(
					array(
						'log_404'        => isset( $_POST['log_404'] ),
						'skip_bots'      => isset( $_POST['skip_bots'] ),
						'auto_slug'      => isset( $_POST['auto_slug'] ),
						'retention_days' => isset( $_POST['retention_days'] ) ? absint( $_POST['retention_days'] ) : 30,
						'exclusions'     => isset( $_POST['exclusions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['exclusions'] ) ) : '',
					)
				);
				$this->back( 'saved', __( 'Options saved.', 'scanvexa-seo' ), $return );
				break;
		}

		$this->back( 'error', __( 'Unknown action.', 'scanvexa-seo' ), $return );
	}

	/**
	 * @param array<string,string> $return Query args to restore (tab, filters).
	 */
	private function back( string $status, string $message, array $return ): void {
		$allowed = array( 'tab', 'view', 's', 'paged', 'orderby', 'order' );
		$args    = array( 'page' => Menu::REDIRECTS_SLUG );

		foreach ( $return as $key => $value ) {
			if ( in_array( $key, $allowed, true ) && '' !== $value ) {
				$args[ $key ] = $value;
			}
		}

		// The message travels in a short-lived per-user transient, not the URL,
		// so a crafted link cannot show an arbitrary notice.
		set_transient( self::flash_key(), array( $status, $message ), MINUTE_IN_SECONDS );

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
