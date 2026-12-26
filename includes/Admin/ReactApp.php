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
 * be ported one at a time without breaking the others. Setup uses React only.
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\Admin\Views\HeaderPartial;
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
	public const SETUP    = 'setup';
	public const PRO_URL  = 'https://mveous.com/products/';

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
			Menu::PRO_SLUG             => 'pro',
			'scanvexa-seo-setup'       => self::SETUP,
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
	 * Handle of the script an add-on registered for this screen, or ''.
	 */
	private static function addon_script( string $screen ): string {
		/**
		 * Lets add-ons supply React screens: screen id => handle of a registered
		 * script that depends on ReactApp::HANDLE and calls
		 * window.scvxAdmin.registerScreen( id, Component ).
		 *
		 * @param array<string,string> $scripts
		 */
		$scripts = (array) apply_filters( 'scvx/react_screen_scripts', array() );

		return (string) ( $scripts[ $screen ] ?? '' );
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
			&& ( self::SETUP === $screen || ! isset( $_GET['classic'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only fallback switch.
			&& ( is_readable( SCVX_DIR . 'build/screen-' . $screen . '.js' ) || '' !== self::addon_script( $screen ) );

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
				<?php if ( self::SETUP === $screen ) : ?>
					<div class="scvx-wrap">
				<?php else : ?>
					<?php ( new HeaderPartial( keep_open: true ) )->render(); ?>
				<?php endif; ?>
					<div class="scvx-page">
						<div class="scvx-loading-cards" role="status">
							<span class="screen-reader-text"><?php esc_html_e( 'Loading…', 'scanvexa-seo' ); ?></span>
							<?php foreach ( array( 3, 2 ) as $lines ) : ?>
								<div class="scvx-card scvx-card--skeleton" aria-hidden="true">
									<span class="scvx-skel scvx-skel--title"></span>
									<?php for ( $line = 1; $line < $lines; ++$line ) : ?>
										<span class="scvx-skel"></span>
									<?php endfor; ?>
									<span class="scvx-skel scvx-skel--short"></span>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
			</div>
			<noscript>
				<p>
					<?php if ( self::SETUP === $screen ) : ?>
						<?php esc_html_e( 'The setup wizard needs JavaScript.', 'scanvexa-seo' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '&classic=1' ) ); ?>"><?php esc_html_e( 'Open Settings', 'scanvexa-seo' ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'This screen needs JavaScript. Add &classic=1 to the address to use the basic version.', 'scanvexa-seo' ); ?>
					<?php endif; ?>
				</p>
			</noscript>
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

		if ( '' !== self::addon_script( $screen ) ) {
			wp_enqueue_script( self::addon_script( $screen ) );
		}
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
			'external'  => '' !== self::addon_script( $screen ),
			'version'   => SCVX_VERSION,
			'restRoot'  => esc_url_raw( rest_url() ),
			'namespace' => 'scvx/v1',
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'adminUrl'  => esc_url_raw( admin_url( 'admin.php' ) ),
			'pluginUrl' => esc_url_raw( SCVX_URL ),
			'can'       => $can,
			'initial'   => (object) $this->initial_data( $screen ),
			'nav'       => self::nav(),
			'proUrl'    => self::PRO_URL,
			'proActive' => defined( 'SCVX_PRO_VERSION' ),
			'pages'     => array(
				'dashboard' => Menu::DASHBOARD_SLUG,
				'settings'  => Menu::SETTINGS_SLUG,
			),
			// "Run the setup wizard again" in the settings sidebar: resets the wizard to step 1.
			'setupRestartUrl' => has_action( 'admin_post_scvx_onboarding_restart' ) ? esc_url_raw( add_query_arg( array( 'action' => 'scvx_onboarding_restart', '_wpnonce' => wp_create_nonce( 'scvx_onboarding' ) ), admin_url( 'admin-post.php' ) ) ) : '',
			'setupNotice'     => self::SETUP === $screen ? null : apply_filters( 'scvx_setup_notice', null ),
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
	 * Top bar navigation: one flat tab per screen. Each link is
	 * { label, page, params?, icon?, exact?, match? } (match "page": active on any
	 * view of that page); a group has `children`. Items the user may not use are
	 * left out. Settings pages are listed only in the settings sidebar.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function nav(): array {
		/** @var CapabilityManager|null $caps */
		$caps = Plugin::instance()->get( 'capabilities' );
		$can  = static function ( string $action ) use ( $caps ): bool {
			return $caps ? $caps->current_user_can( $action ) : current_user_can( 'manage_options' );
		};

		$link = static function ( string $label, string $page, array $params = array() ): array {
			return array( 'label' => $label, 'page' => $page, 'params' => (object) $params );
		};

		// Keep the scan workflow visible and collect editing and maintenance tools together.
		$nav   = array(
			array_merge( $link( __( 'Dashboard', 'scanvexa-seo' ), Menu::DASHBOARD_SLUG ), array( 'exact' => true, 'icon' => 'dashboard' ) ),
			array_merge( $link( __( 'SEO issues', 'scanvexa-seo' ), Menu::DASHBOARD_SLUG, array( 'view' => 'issues' ) ), array( 'icon' => 'audit' ) ),
		);
		$tools = array();
		if ( $can( 'edit_seo_meta' ) ) {
			$tools[] = array_merge( $link( __( 'Bulk editor', 'scanvexa-seo' ), 'scanvexa-seo-bulk-editor' ), array( 'icon' => 'edit', 'match' => 'page' ) );
		}
		if ( $tools ) {
			$nav[] = array( 'label' => __( 'Tools', 'scanvexa-seo' ), 'icon' => 'admin-tools', 'children' => $tools );
		}

		if ( $can( 'manage_settings' ) ) {
			$nav[] = array_merge( $link( __( 'Settings', 'scanvexa-seo' ), Menu::SETTINGS_SLUG ), array( 'icon' => 'settings', 'match' => 'page' ) );
		}

		if ( ! defined( 'SCVX_PRO_VERSION' ) ) {
			$nav[] = array_merge(
				$link( __( 'Free vs Pro', 'scanvexa-seo' ), Menu::PRO_SLUG ),
				array(
					'icon'  => 'sparkles',
					'match' => 'page',
				)
			);
		}

		/**
		 * Lets modules add their own entries to the in-app navigation.
		 *
		 * @param array<int,array<string,mixed>> $nav
		 */
		return (array) apply_filters( 'scvx/react_nav', $nav );
	}
}
