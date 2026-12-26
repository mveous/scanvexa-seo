<?php
/**
 * First-run setup wizard.
 *
 * Registers a hidden admin page, a REST route that saves each step through
 * the same option structure as the Settings screen, and a dismissible
 * "finish setting up" notice shown on the plugin's own screens.
 *
 * @package Scvx\Modules\Onboarding
 */

namespace Scvx\Modules\Onboarding;

use Scvx\Admin\Menu;
use Scvx\Admin\ReactApp;
use Scvx\Admin\Settings;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OnboardingModule implements Registrable {

	public const PAGE_SLUG    = 'scanvexa-seo-setup';
	public const STATE_OPTION = 'scvx_onboarding';
	public const TOTAL_STEPS  = 4;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_notices', array( $this, 'maybe_render_activation_notice' ) );
		add_action( 'scvx_after_admin_header', array( $this, 'render_setup_notice' ) );
		add_filter( 'scvx_setup_notice', array( $this, 'setup_notice' ), 10, 0 );
		add_action( 'admin_post_scvx_onboarding_dismiss', array( $this, 'handle_dismiss' ) );
		add_action( 'admin_post_scvx_onboarding_restart', array( $this, 'handle_restart' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	// -----------------------------------------------------------------
	// State.
	// -----------------------------------------------------------------

	/**
	 * @return array{completed:bool,step:int,skipped:array<int,int>,dismissed:bool,exists:bool}
	 */
	public static function get_state(): array {
		$raw    = get_option( self::STATE_OPTION, null );
		$exists = is_array( $raw );
		$raw    = $exists ? $raw : array();

		return array(
			'exists'    => $exists,
			'completed' => ! empty( $raw['completed'] ),
			'step'      => max( 1, min( self::TOTAL_STEPS, (int) ( $raw['step'] ?? 1 ) ) ),
			'skipped'   => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $raw['skipped'] ?? array() ) ) ) ) ),
			'dismissed' => ! empty( $raw['dismissed'] ),
		);
	}

	private static function save_state( array $state ): void {
		unset( $state['exists'] );
		update_option( self::STATE_OPTION, $state, false );
	}

	private function can_manage(): bool {
		$caps = Plugin::instance()->get( 'capabilities' );

		return $caps && $caps->current_user_can( 'manage_settings' );
	}

	public static function page_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	// -----------------------------------------------------------------
	// Page.
	// -----------------------------------------------------------------

	public function add_page(): void {
		$caps = Plugin::instance()->get( 'capabilities' );
		$cap  = $caps ? $caps->capability_for( 'manage_settings' ) : 'manage_options';

		// Hidden page: a real (not null) parent keeps core from passing a null page title to strip_tags() on PHP 8.1+.
		add_submenu_page(
			'options.php',
			__( 'Setup wizard', 'scanvexa-seo' ),
			__( 'Setup wizard', 'scanvexa-seo' ),
			$cap,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function render_page(): void {
		if ( ! $this->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), 403 );
		}

		if ( ReactApp::render( ReactApp::SETUP ) ) {
			return;
		}

		?>
		<div class="wrap scvx-wrap">
			<div class="notice notice-error inline">
				<p>
					<?php esc_html_e( 'The setup wizard could not load.', 'scanvexa-seo' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG ) ); ?>"><?php esc_html_e( 'Open Settings', 'scanvexa-seo' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}

	// -----------------------------------------------------------------
	// Notice and admin-post handlers.
	// -----------------------------------------------------------------

	/** @return array<string,string>|null */
	public function setup_notice(): ?array {
		if ( ! $this->can_manage() ) {
			return null;
		}

		$state = self::get_state();
		if ( $state['completed'] || $state['dismissed'] ) {
			return null;
		}

		return array(
			'title'        => __( 'Finish setting up Scanvexa SEO', 'scanvexa-seo' ),
			'description'  => __( 'Set your site details and SEO essentials.', 'scanvexa-seo' ),
			'setupLabel'   => __( 'Open the setup wizard', 'scanvexa-seo' ),
			'setupUrl'     => self::page_url(),
			'dismissLabel' => __( 'Dismiss', 'scanvexa-seo' ),
			'dismissUrl'   => add_query_arg(
				array( 'action' => 'scvx_onboarding_dismiss', '_wpnonce' => wp_create_nonce( 'scvx_onboarding' ) ),
				admin_url( 'admin-post.php' )
			),
		);
	}

	public function render_setup_notice(): void {
		$notice = $this->setup_notice();
		if ( ! $notice ) {
			return;
		}
		?>
		<aside class="scvx-setup-notice" aria-label="<?php echo esc_attr( $notice['title'] ); ?>">
			<div class="scvx-setup-notice__copy">
				<strong><?php echo esc_html( $notice['title'] ); ?></strong>
				<p><?php echo esc_html( $notice['description'] ); ?></p>
			</div>
			<div class="scvx-setup-notice__actions">
				<a class="scvx-button scvx-button--primary" href="<?php echo esc_url( $notice['setupUrl'] ); ?>"><?php echo esc_html( $notice['setupLabel'] ); ?></a>
				<a class="scvx-setup-notice__dismiss" href="<?php echo esc_url( $notice['dismissUrl'] ); ?>"><?php echo esc_html( $notice['dismissLabel'] ); ?></a>
			</div>
		</aside>
		<?php
	}

	public function maybe_render_activation_notice(): void {
		$screen = get_current_screen();
		// The Plugins screen is where people land after activating: point the way once, until the wizard was opened.
		if ( ! $screen || 'plugins' !== $screen->id || self::get_state()['exists'] ) {
			return;
		}
		$notice = $this->setup_notice();
		if ( ! $notice ) {
			return;
		}

		?>
		<div class="notice notice-info">
			<p>
				<strong><?php echo esc_html( $notice['title'] ); ?></strong>
				<a class="button button-primary" href="<?php echo esc_url( $notice['setupUrl'] ); ?>"><?php echo esc_html( $notice['setupLabel'] ); ?></a>
				<a class="button" href="<?php echo esc_url( $notice['dismissUrl'] ); ?>"><?php echo esc_html( $notice['dismissLabel'] ); ?></a>
			</p>
		</div>
		<?php
	}

	public function handle_dismiss(): void {
		$this->guard_link();

		$state              = self::get_state();
		$state['dismissed'] = true;
		self::save_state( $state );

		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=scanvexa-seo' ) );
		exit;
	}

	public function handle_restart(): void {
		$this->guard_link();

		self::save_state(
			array(
				'completed' => false,
				'step'      => 1,
				'skipped'   => array(),
				'dismissed' => false,
			)
		);

		wp_safe_redirect( self::page_url() );
		exit;
	}

	private function guard_link(): void {
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'scvx_onboarding' ) || ! $this->can_manage() ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), 403 );
		}
	}

	// -----------------------------------------------------------------
	// REST.
	// -----------------------------------------------------------------

	public function register_routes(): void {
		$permission = fn(): bool => $this->can_manage();

		register_rest_route(
			'scvx/v1',
			'/onboarding/step',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_save_step' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			'scvx/v1',
			'/onboarding/state',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_state' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			'scvx/v1',
			'/onboarding/summary',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_summary' ),
				'permission_callback' => $permission,
			)
		);
	}

	public function rest_save_step( \WP_REST_Request $request ): \WP_REST_Response {
		$requested_step = absint( $request->get_param( 'step' ) );
		$step     = max( 1, min( self::TOTAL_STEPS, $requested_step ) );
		$next     = max( 1, min( self::TOTAL_STEPS, absint( $request->get_param( 'next' ) ?: $step ) ) );
		$skipped  = (bool) $request->get_param( 'skipped' );
		$complete = (bool) $request->get_param( 'complete' );
		$data     = $request->get_param( 'data' );
		$data     = is_array( $data ) ? $data : array();

		if ( 2 === $step && ! $skipped ) {
			$this->apply_identity( $data );
		} elseif ( 4 === $requested_step && ! $skipped ) {
			$this->apply_essentials( $data );
		}

		$state            = self::get_state();
		$state['step']    = $next;
		$state['skipped'] = $skipped ? array_values( array_unique( array_merge( $state['skipped'], array( $step ) ) ) ) : array_values( array_diff( $state['skipped'], array( $step ) ) );
		if ( $complete ) {
			$state['completed'] = true;
		}
		self::save_state( $state );

		return new \WP_REST_Response( array( 'success' => true, 'data' => array( 'step' => $next ) ) );
	}

	/**
	 * Everything the React wizard needs on load (no secrets).
	 */
	public function rest_state(): \WP_REST_Response {
		$all      = ( new Settings() )->get_for_screens();
		$state    = self::get_state();
		$detector = new SeoPluginDetector();

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'step'         => $state['completed'] ? 1 : $state['step'],
					'total'        => self::TOTAL_STEPS,
					'completed'    => $state['completed'],
					'orgName'      => $all['schema']['organization_name'] ?: Text::plain( get_bloginfo( 'name' ) ),
					'hidden'       => '0' === (string) get_option( 'blog_public', '1' ),
					'sitemap'      => $all['sitemap']['enabled'] && $all['compatibility']['control_sitemap'],
					'schema'       => $all['compatibility']['control_schema'],
					'conflicts'    => array_values( $detector->get_active_conflicts() ),
					'stepsBack'    => $detector->steps_back(),
					'dashboardUrl' => admin_url( 'admin.php?page=scanvexa-seo' ),
					'settingsUrl'  => admin_url( 'admin.php?page=scanvexa-seo-settings' ),
					'readingUrl'   => admin_url( 'options-reading.php' ),
					'aiUrl'        => admin_url( 'admin.php?page=scanvexa-seo-settings&tab=ai' ),
					'toolsUrl'     => admin_url( 'admin.php?page=scanvexa-seo-settings&tab=tools' ),
					'privacyUrl'   => admin_url( 'admin.php?page=scanvexa-seo-settings&tab=privacy' ),
				),
			)
		);
	}

	public function rest_summary(): \WP_REST_Response {
		$auditor = Plugin::instance()->get( 'seo.auditor' );
		$summary = $auditor ? $auditor->get_latest_summary() : null;
		$score   = isset( $summary['overall'] ) && null !== $summary['overall'] ? (int) $summary['overall'] : null;

		return new \WP_REST_Response( array( 'success' => true, 'data' => array( 'score' => $score ) ) );
	}

	// -----------------------------------------------------------------
	// Writing settings (allowed keys only, same option structure as Settings).
	// -----------------------------------------------------------------

	private function apply_identity( array $data ): void {
		$name = mb_substr( Text::sanitize_line( $data['org_name'] ?? '' ), 0, 120 );

		$this->update_settings(
			array(
				'schema' => array(
					'organization_name' => $name,
				),
			)
		);
	}

	private function apply_essentials( array $data ): void {
		$sitemap  = ! empty( $data['sitemap'] );
		$schema   = ! empty( $data['schema'] );
		$detector = new SeoPluginDetector();

		if ( ! $detector->steps_back() ) {
			$this->update_settings(
				array(
					'sitemap'       => array( 'enabled' => $sitemap ),
					'compatibility' => array( 'control_schema' => $schema ),
				)
			);
			return;
		}

		// Both switches start off because another SEO plugin does this work. Turning
		// one on is a choice; everything else stays with that plugin.
		if ( $sitemap || $schema ) {
			$this->update_settings(
				array(
					'sitemap'       => $sitemap ? array( 'enabled' => true ) : array(),
					'compatibility' => array_replace(
						$detector->effective(),
						array(
							'control_sitemap' => $sitemap,
							'control_schema'  => $schema,
							'reviewed'        => true,
						)
					),
				)
			);
		}
	}

	/**
	 * Merge allowed keys into the stored option, one section at a time.
	 *
	 * @param array<string,array<string,mixed>> $changes
	 */
	private function update_settings( array $changes ): void {
		$all = ( new Settings() )->get_all();

		foreach ( $changes as $section => $values ) {
			if ( ! isset( $all[ $section ] ) || ! is_array( $all[ $section ] ) ) {
				continue;
			}
			$all[ $section ] = array_replace( $all[ $section ], array_intersect_key( $values, $all[ $section ] ) );
		}

		update_option( Settings::OPTION, $all );
	}
}
