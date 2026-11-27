<?php
/**
 * Local SEO module: business settings tab, LocalBusiness JSON-LD, shortcodes.
 *
 * @package Scvx\Modules\LocalSeo
 */

namespace Scvx\Modules\LocalSeo;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Features\CapabilityManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocalSeoModule implements Registrable {

	public const TAB = 'local';

	public function register(): void {
		( new LocalSeoSchema() )->register();
		( new LocalSeoShortcodes() )->register();

		add_filter( 'scvx/settings_tabs', array( $this, 'add_tab' ) );
		add_filter(
			'scvx/rest_controllers',
			static function ( $controllers ) {
				$controllers   = (array) $controllers;
				$controllers[] = new LocalSeoApi();
				return $controllers;
			}
		);
		add_action( 'admin_post_scvx_save_local_seo', array( $this, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * @param mixed $tabs
	 * @return array<string,mixed>
	 */
	public function add_tab( $tabs ): array {
		$tabs                = is_array( $tabs ) ? $tabs : array();
		$tabs[ self::TAB ] = array(
			'label'  => __( 'Local SEO', 'scanvexa-seo' ),
			'icon'   => 'location',
			'desc'   => __( 'Tell search engines where your business is, when it is open and how to reach you.', 'scanvexa-seo' ),
			'render' => array( new LocalSeoTab(), 'render' ),
		);
		return $tabs;
	}

	public function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( Menu::SETTINGS_SLUG !== $page || self::TAB !== $tab ) {
			return;
		}

		$dir = dirname( __DIR__, 3 ) . '/admin/modules/local-seo/';
		$css = $dir . 'local-seo.css';
		$js  = $dir . 'local-seo.js';

		wp_enqueue_media();
		wp_enqueue_style( 'scvx-local-seo', SCVX_URL . 'admin/modules/local-seo/local-seo.css', array(), file_exists( $css ) ? (string) filemtime( $css ) : SCVX_VERSION );
		wp_enqueue_script( 'scvx-local-seo', SCVX_URL . 'admin/modules/local-seo/local-seo.js', array( 'jquery' ), file_exists( $js ) ? (string) filemtime( $js ) : SCVX_VERSION, true );
		wp_localize_script(
			'scvx-local-seo',
			'scvxLocalSeo',
			array(
				'chooseTitle'  => __( 'Choose a logo or photo', 'scanvexa-seo' ),
				'chooseButton' => __( 'Use this image', 'scanvexa-seo' ),
			)
		);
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

		$raw = isset( $_POST['scvx_local'] ) && is_array( $_POST['scvx_local'] ) ? wp_unslash( $_POST['scvx_local'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is whitelisted and sanitized in LocalSeoOptions::sanitize().

		$message = LocalSeoOptions::save( $raw )['message'];

		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'page'    => Menu::SETTINGS_SLUG,
						'tab'     => self::TAB,
						'status'  => 'saved',
						'message' => $message,
					)
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
