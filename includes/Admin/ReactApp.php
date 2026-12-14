<?php
/**
 * Mounts the React admin app.
 *
 * React, @wordpress/components, @wordpress/api-fetch and @wordpress/i18n are
 * WordPress's own copies (declared as script dependencies in
 * build/index.asset.php), so none of them is shipped with the plugin. Each
 * screen is a separate lazy chunk (build/screen-<id>.js) fetched only when
 * that screen opens.
 *
 * A screen is served by React once its chunk exists in build/. Until then, or
 * when the URL has `classic=1`, the original PHP view is used, so screens can
 * be ported one at a time without breaking the others.
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\Admin\Views\SettingsView;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Features\CapabilityManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReactApp implements Registrable {

	public const HANDLE = 'scanvexa-seo-app';

	/** Screen id used by the settings shell (tabs are chosen inside the app). */
	public const SETTINGS = 'settings';

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Screen id for the current admin request, or '' outside plugin pages.
	 */
	public static function current_screen(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$map = array(
			Menu::DASHBOARD_SLUG       => 'issues' === $view ? 'issues' : 'dashboard',
			Menu::SETTINGS_SLUG        => self::SETTINGS,
			Menu::REDIRECTS_SLUG       => 'redirects',
			'scanvexa-seo-bulk-ai'     => 'bulk-ai',
			'scanvexa-seo-links'       => 'links',
			'scanvexa-seo-refresh'     => 'refresh',
			'scanvexa-seo-setup'       => 'setup',
		);

		/**
		 * Lets modules map their own page slug to a React screen id.
		 *
		 * @param array<string,string> $map page slug => screen id.
		 */
		$map = (array) apply_filters( 'scvx/react_screens', $map );

		return $map[ $page ] ?? '';
	}

	/**
	 * Has this screen been built (and is the user not forcing the PHP view)?
	 */
	public static function available( string $screen ): bool {
		// Decided once per request so the script enqueue and the mount point always agree
		// (a rebuild can change build/ between the two calls).
		static $cache = array();

		if ( isset( $cache[ $screen ] ) ) {
			return $cache[ $screen ];
		}

		$ok = '' !== $screen
			&& is_readable( SCVX_DIR . 'build/index.js' )
			&& ! isset( $_GET['classic'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only fallback switch.
			&& is_readable( SCVX_DIR . 'build/screen-' . $screen . '.js' );

		$cache[ $screen ] = $ok;

		return $ok;
	}

	/**
	 * Echo the mount point. Returns false (and echoes nothing) when the screen is
	 * not built yet, so the caller can render its PHP view instead.
	 */
	public static function render( string $screen = '' ): bool {
		$screen = '' !== $screen ? $screen : self::current_screen();
		if ( ! self::available( $screen ) ) {
			return false;
		}
		?>
		<div class="wrap scvx-react-wrap">
			<div id="scvx-app" class="scvx-app" data-screen="<?php echo esc_attr( $screen ); ?>">
				<p class="scvx-app__loading"><?php esc_html_e( 'Loading…', 'scanvexa-seo' ); ?></p>
			</div>
			<noscript><p><?php esc_html_e( 'This screen needs JavaScript. Add &classic=1 to the address to use the basic version.', 'scanvexa-seo' ); ?></p></noscript>
		</div>
		<?php

		return true;
	}

	public function enqueue( string $hook ): void {
		if ( false === strpos( $hook, 'scanvexa-seo' ) ) {
			return;
		}

		$screen = self::current_screen();
		if ( ! self::available( $screen ) ) {
			return;
		}

		$asset_file = SCVX_DIR . 'build/index.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array( 'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ), 'version' => SCVX_VERSION );

		if ( self::SETTINGS === $screen ) {
			wp_enqueue_media(); // Image pickers on the settings pages.
		}

		wp_enqueue_script( self::HANDLE, SCVX_URL . 'build/index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'scanvexa-seo' );

		if ( is_readable( SCVX_DIR . 'build/style-index.css' ) ) {
			wp_enqueue_style( self::HANDLE, SCVX_URL . 'build/style-index.css', array( 'wp-components' ), $asset['version'] );
		} else {
			wp_enqueue_style( 'wp-components' );
		}

		wp_add_inline_script(
			self::HANDLE,
			'window.scvxApp = ' . wp_json_encode( $this->config( $screen ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * Data the app needs on first paint. Never contains secrets.
	 *
	 * @return array<string,mixed>
	 */
	private function config( string $screen ): array {
		/** @var CapabilityManager|null $caps */
		$caps = Plugin::instance()->get( 'capabilities' );
		$can  = array();
		foreach ( $caps ? $caps->actions() : array() as $action ) {
			$can[ $action ] = $caps->current_user_can( $action );
		}

		return array(
			'screen'    => $screen,
			'version'   => SCVX_VERSION,
			'restRoot'  => esc_url_raw( rest_url() ),
			'namespace' => 'scvx/v1',
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'adminUrl'  => esc_url_raw( admin_url( 'admin.php' ) ),
			'premium'   => \Scvx\Core\Plugin::premium(),
			'pluginUrl' => esc_url_raw( SCVX_URL ),
			'can'       => $can,
			'initial'   => (object) $this->initial_data( $screen ),
			'nav'       => $this->nav(),
			'pages'     => array(
				'dashboard' => Menu::DASHBOARD_SLUG,
				'settings'  => Menu::SETTINGS_SLUG,
			),
			'settings'  => self::SETTINGS === $screen ? ( new SettingsView( Plugin::instance()->get( 'admin.settings' ) ) )->nav_data() : null,
			'locale'    => get_user_locale(),
			'dateFormat' => get_option( 'date_format' ),
		);
	}

	/**
	 * Data embedded in the page so the first screen paints without a second
	 * request. Keyed by REST path (the same path the screen would fetch). Built by
	 * the same code as the REST route, so the numbers are identical. Any failure
	 * just means the screen fetches normally.
	 *
	 * @return array<string,mixed>
	 */
	private function initial_data( string $screen ): array {
		$data = array();

		if ( 'dashboard' === $screen ) {
			try {
				/** @var CapabilityManager|null $caps */
				$caps = Plugin::instance()->get( 'capabilities' );
				if ( ! $caps || $caps->current_user_can( 'view_dashboard' ) ) {
					$response = ( new Api\DashboardApi( Plugin::instance() ) )->overview( new \WP_REST_Request( 'GET', '/scvx/v1/overview' ) );
					$body     = $response->get_data();
					if ( is_array( $body ) && ! empty( $body['success'] ) && isset( $body['data'] ) ) {
						$data['overview'] = $body['data'];
					}
				}
			} catch ( \Throwable $e ) {
				unset( $e ); // Fall back to the normal request.
			}
		}

		/**
		 * Lets screens embed their first data: path => data.
		 *
		 * @param array<string,mixed> $data
		 * @param string              $screen
		 */
		return (array) apply_filters( 'scvx/react_initial_data', $data, $screen );
	}

	/**
	 * Top bar navigation: a few top-level entries, most of them dropdown groups,
	 * so every feature is one click or two away. Each link is
	 * { label, page, params?, heading? }; a group has `children`. Items the user
	 * may not use are left out. Settings tabs come from the same source as the
	 * settings sidebar, so module tabs appear here automatically.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function nav(): array {
		/** @var CapabilityManager|null $caps */
		$caps = Plugin::instance()->get( 'capabilities' );
		$can  = static function ( string $action ) use ( $caps ): bool {
			return $caps ? $caps->current_user_can( $action ) : current_user_can( 'manage_options' );
		};

		$link = static function ( string $label, string $page, array $params = array() ): array {
			return array( 'label' => $label, 'page' => $page, 'params' => (object) $params );
		};

		// Two menus only: "Dashboard" (overview and every working tool) and "Settings".
		$home = array(
			array_merge( $link( __( 'Overview', 'scanvexa-seo' ), Menu::DASHBOARD_SLUG ), array( 'exact' => true ) ),
			array( 'heading' => __( 'Audit', 'scanvexa-seo' ) ),
			$link( __( 'Site Audit', 'scanvexa-seo' ), Menu::DASHBOARD_SLUG, array( 'view' => 'issues' ) ),
		);
		$premium = \Scvx\Core\Plugin::premium();
		if ( $can( 'edit_seo_meta' ) ) {
			$home[] = $link( __( 'Bulk editor', 'scanvexa-seo' ), 'scanvexa-seo-bulk-editor' );
		}
		if ( $premium && $can( 'view_dashboard' ) ) {
			$home[] = $link( __( 'Content Refresh', 'scanvexa-seo' ), 'scanvexa-seo-refresh' );
		}
		if ( $premium && $can( 'manage_redirects' ) ) {
			$home[] = $link( __( 'Link Health', 'scanvexa-seo' ), 'scanvexa-seo-links' );
		}
		if ( $premium && $can( 'use_ai_generation' ) ) {
			$home[] = array( 'heading' => __( 'Create', 'scanvexa-seo' ) );
			$home[] = $link( __( 'Bulk AI titles & descriptions', 'scanvexa-seo' ), 'scanvexa-seo-bulk-ai' );
		}
		if ( $premium && $can( 'manage_redirects' ) ) {
			$home[] = array( 'heading' => __( 'Redirects', 'scanvexa-seo' ) );
			$home[] = $link( __( 'Redirects', 'scanvexa-seo' ), Menu::REDIRECTS_SLUG );
			$home[] = $link( __( '404 Monitor', 'scanvexa-seo' ), Menu::REDIRECTS_SLUG, array( 'tab' => 'log' ) );
		}

		$nav = array(
			array( 'label' => __( 'Dashboard', 'scanvexa-seo' ), 'children' => $home ),
		);

		if ( $can( 'manage_settings' ) ) {
			$settings = array();
			$tabs     = ( new SettingsView( Plugin::instance()->get( 'admin.settings' ) ) )->nav_data();
			foreach ( $tabs as $group ) {
				$settings[] = array( 'heading' => $group['label'] );
				foreach ( $group['tabs'] as $tab ) {
					$settings[] = $link( $tab['label'], Menu::SETTINGS_SLUG, array( 'tab' => $tab['key'] ) );
				}
			}
			$settings[] = array( 'heading' => __( 'Help', 'scanvexa-seo' ) );
			$settings[] = $link( __( 'Setup wizard', 'scanvexa-seo' ), 'scanvexa-seo-setup' );

			$nav[] = array( 'label' => __( 'Settings', 'scanvexa-seo' ), 'children' => $settings, 'wide' => true );
		}

		/**
		 * Lets modules add their own entries to the in-app navigation.
		 *
		 * @param array<int,array<string,mixed>> $nav
		 */
		return (array) apply_filters( 'scvx/react_nav', $nav );
	}
}
