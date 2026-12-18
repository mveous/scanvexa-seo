<?php
/**
 * Enqueues CSS/JS for the plugin's own admin screens only — never
 * globally on every wp-admin page.
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Assets implements Registrable {

	private const HANDLE = 'scanvexa-seo-admin';
	public const PALETTE = 'scanvexa-seo-palette';

	public static function enqueue_palette(): void {
		$path = 'admin/css/palette.css';
		wp_enqueue_style(
			self::PALETTE,
			SCVX_URL . $path,
			array(),
			SCVX_VERSION . '.' . (int) @filemtime( SCVX_DIR . $path ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cache-busting by file time.
		);
	}

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue( string $hook ): void {
		if ( ! $this->is_plugin_screen( $hook ) ) {
			return;
		}

		self::enqueue_palette();
		wp_enqueue_style(
			self::HANDLE,
			SCVX_URL . 'admin/css/admin.css',
			array( self::PALETTE ),
			SCVX_VERSION . '.' . (int) @filemtime( SCVX_DIR . 'admin/css/admin.css' ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cache-busting by file time.
		);

		wp_enqueue_script(
			self::HANDLE,
			SCVX_URL . 'admin/js/admin.js',
			array( 'wp-i18n' ),
			SCVX_VERSION . '.' . (int) @filemtime( SCVX_DIR . 'admin/js/admin.js' ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cache-busting by file time.
			true
		);

		wp_localize_script(
			self::HANDLE,
			'scvx',
			array(
				'restUrl'       => esc_url_raw( rest_url( 'scvx/v1' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'canManage'     => current_user_can( 'manage_options' ),
				'adminPostUrl'  => esc_url_raw( admin_url( 'admin-post.php' ) ),
				'settingsNonce' => wp_create_nonce( 'scvx_settings' ),
				'i18n'          => array(
					'confirmRunScan'   => __( 'Run a full SEO scan now? It scans in batches and may take a few minutes on large sites; keep this page open until it finishes.', 'scanvexa-seo' ),
					/* translators: 1: pages scanned so far, 2: total pages in this scan */
					'scanProgress'     => __( 'Scanning… %1$s / %2$s', 'scanvexa-seo' ),
					'scanLocked'       => __( 'A scan is already running. Please wait for it to finish, then try again.', 'scanvexa-seo' ),
					'scanStalled'      => __( 'The scan stopped making progress. Please try again.', 'scanvexa-seo' ),
					'genericError'     => __( 'Something went wrong. Please try again.', 'scanvexa-seo' ),
					'reviewTitle'      => __( 'Review the suggested SEO title (edit it if you like):', 'scanvexa-seo' ),
					'reviewDescription' => __( 'Review the suggested meta description (edit it if you like):', 'scanvexa-seo' ),
					'apply'            => __( 'Apply', 'scanvexa-seo' ),
					'applying'         => __( 'Applying…', 'scanvexa-seo' ),
					'discard'          => __( 'Discard', 'scanvexa-seo' ),
					'fixing'           => __( 'Fixing…', 'scanvexa-seo' ),
					'fixed'            => __( 'Fixed', 'scanvexa-seo' ),
					'newTitle'         => __( 'New title:', 'scanvexa-seo' ),
					'newDescription'   => __( 'New description:', 'scanvexa-seo' ),
					'confirmRemoveKey' => __( 'Remove this API key?', 'scanvexa-seo' ),
				),
			)
		);
	}

	private function is_plugin_screen( string $hook ): bool {
		return false !== strpos( $hook, 'scanvexa-seo' );
	}
}
