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

use Scvx\Admin\Settings;
use Scvx\Admin\Views\HeaderPartial;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OnboardingModule implements Registrable {

	public const PAGE_SLUG    = 'scanvexa-seo-setup';
	public const STATE_OPTION = 'scvx_onboarding';
	public const TOTAL_STEPS  = 5;

	/** Wizard site type => value stored in general.site_type. */
	public const SITE_TYPES = array(
		'blog'      => 'blog',
		'business'  => 'business',
		'shop'      => 'ecommerce',
		'portfolio' => 'portfolio',
		'news'      => 'news',
		'other'     => 'business',
	);

	private string $hook = '';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'maybe_render_notice' ) );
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
		$this->hook = (string) add_submenu_page(
			'options.php',
			__( 'Setup wizard', 'scanvexa-seo' ),
			__( 'Setup wizard', 'scanvexa-seo' ),
			$cap,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function enqueue( string $hook ): void {
		if ( '' === $this->hook || $hook !== $this->hook || ! $this->can_manage() ) {
			return;
		}

		wp_enqueue_media();

		// The React screen only needs the media library; it brings its own UI.
		if ( \Scvx\Admin\ReactApp::available( 'setup' ) ) {
			return;
		}

		$url = SCVX_URL . 'admin/modules/onboarding/';

		wp_enqueue_style(
			'scvx-onboarding',
			$url . 'onboarding.css',
			array(),
			SCVX_VERSION . '.' . (int) @filemtime( SCVX_DIR . 'admin/modules/onboarding/onboarding.css' ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		);

		wp_enqueue_script(
			'scvx-onboarding',
			$url . 'onboarding.js',
			array(),
			SCVX_VERSION . '.' . (int) @filemtime( SCVX_DIR . 'admin/modules/onboarding/onboarding.js' ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			true
		);

		$state = self::get_state();

		wp_localize_script(
			'scvx-onboarding',
			'scvxOnboarding',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'scvx/v1' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'step'      => $state['completed'] ? 1 : $state['step'],
				'total'     => self::TOTAL_STEPS,
				'dashboard' => esc_url_raw( admin_url( 'admin.php?page=scanvexa-seo' ) ),
				'i18n'      => array(
					/* translators: 1: current step, 2: total steps */
					'stepOf'      => __( 'Step %1$s of %2$s', 'scanvexa-seo' ),
					'saving'      => __( 'Saving…', 'scanvexa-seo' ),
					'error'       => __( 'Something went wrong. Please try again.', 'scanvexa-seo' ),
					'chooseLogo'  => __( 'Choose a logo', 'scanvexa-seo' ),
					'useLogo'     => __( 'Use this logo', 'scanvexa-seo' ),
					'removeLogo'  => __( 'Remove logo', 'scanvexa-seo' ),
					'selectLogo'  => __( 'Select logo', 'scanvexa-seo' ),
					/* translators: 1: pages scanned, 2: total pages */
					'scanning'    => __( 'Scanning… %1$s of %2$s pages', 'scanvexa-seo' ),
					'scanStart'   => __( 'Starting the scan…', 'scanvexa-seo' ),
					'scanLocked'  => __( 'A scan is already running. Please wait for it to finish, then try again.', 'scanvexa-seo' ),
					'scanStalled' => __( 'The scan stopped making progress. Please try again.', 'scanvexa-seo' ),
					'scanDone'    => __( 'Scan complete.', 'scanvexa-seo' ),
					/* translators: %d: health score */
					'scoreIs'     => __( 'Your health score is %d out of 100.', 'scanvexa-seo' ),
					'noScore'     => __( 'The scan finished, but there is no score yet (no published content to scan).', 'scanvexa-seo' ),
				),
			)
		);
	}

	public function render_page(): void {
		if ( ! $this->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), 403 );
		}

		if ( \Scvx\Admin\ReactApp::render( 'setup' ) ) {
			return;
		}

		$settings = Plugin::instance()->get( 'settings' );
		$all      = $settings instanceof Settings ? $settings->get_all() : ( new Settings() )->get_all();

		$detector  = Plugin::instance()->get( 'seo.detector' );
		$conflicts = ( is_object( $detector ) && method_exists( $detector, 'get_active_conflicts' ) ) ? $detector->get_active_conflicts() : array();
		if ( ! is_object( $detector ) && class_exists( '\Scvx\Compatibility\SeoPluginDetector' ) ) {
			$conflicts = ( new \Scvx\Compatibility\SeoPluginDetector() )->get_active_conflicts();
		}

		$stored_state = get_option( self::STATE_OPTION, array() );
		$type_choice  = is_array( $stored_state ) && isset( $stored_state['site_type'], self::SITE_TYPES[ $stored_state['site_type'] ] ) ? $stored_state['site_type'] : '';
		if ( '' === $type_choice ) {
			$type_choice = (string) ( array_search( $all['general']['site_type'] ?? 'business', self::SITE_TYPES, true ) ?: 'business' );
		}

		$org_name = (string) ( $all['schema']['organization_name'] ?? '' );
		$logo     = (string) ( $all['schema']['organization_logo'] ?? '' );
		$hidden   = '0' === (string) get_option( 'blog_public', '1' );

		$types = array(
			'blog'      => __( 'Blog', 'scanvexa-seo' ),
			'business'  => __( 'Business', 'scanvexa-seo' ),
			'shop'      => __( 'Online shop', 'scanvexa-seo' ),
			'portfolio' => __( 'Portfolio', 'scanvexa-seo' ),
			'news'      => __( 'News or magazine', 'scanvexa-seo' ),
			'other'     => __( 'Something else', 'scanvexa-seo' ),
		);

		$ai_url       = admin_url( 'admin.php?page=scanvexa-seo-settings&tab=ai' );
		$tools_url    = admin_url( 'admin.php?page=scanvexa-seo-settings&tab=tools' );
		$privacy_url  = admin_url( 'admin.php?page=scanvexa-seo-settings&tab=privacy' );
		$restart_url  = wp_nonce_url( admin_url( 'admin-post.php?action=scvx_onboarding_restart' ), 'scvx_onboarding' );
		$dashboard    = admin_url( 'admin.php?page=scanvexa-seo' );

		( new HeaderPartial( 'dashboard' ) )->render();
		?>
		<div class="scvx-page scvx-wizard" id="scvx-wizard">
			<div class="scvx-card scvx-wizard__card">
				<div class="scvx-wizard__progress">
					<p class="scvx-wizard__stepcount" id="scvx-wizard-stepcount" aria-live="polite"></p>
					<div class="scvx-wizard__bar" aria-hidden="true"><span id="scvx-wizard-bar"></span></div>
				</div>

				<noscript>
					<p class="scvx-notice scvx-notice--error"><?php esc_html_e( 'The setup wizard needs JavaScript. You can configure everything under Settings instead.', 'scanvexa-seo' ); ?></p>
				</noscript>

				<div class="scvx-wizard__status" id="scvx-wizard-status" role="status" aria-live="polite"></div>

				<section class="scvx-wizard__step" data-step="1" aria-labelledby="scvx-wiz-h1" tabindex="-1">
					<h2 id="scvx-wiz-h1"><?php esc_html_e( 'Welcome to Scanvexa SEO', 'scanvexa-seo' ); ?></h2>
					<p><?php esc_html_e( 'Scanvexa SEO scans your pages, gives your site a health score and shows exactly what to fix. Optional AI helpers can suggest titles and descriptions for you to review before anything changes.', 'scanvexa-seo' ); ?></p>
					<p><strong><?php esc_html_e( 'What leaves your site:', 'scanvexa-seo' ); ?></strong>
						<?php esc_html_e( 'nothing is sent anywhere unless you click an AI button yourself.', 'scanvexa-seo' ); ?>
						<a href="<?php echo esc_url( $privacy_url ); ?>"><?php esc_html_e( 'See Settings, Data sharing for details.', 'scanvexa-seo' ); ?></a></p>
				</section>

				<section class="scvx-wizard__step" data-step="2" aria-labelledby="scvx-wiz-h2" tabindex="-1" hidden>
					<h2 id="scvx-wiz-h2"><?php esc_html_e( 'About your site', 'scanvexa-seo' ); ?></h2>
					<?php if ( $hidden ) : ?>
						<div class="scvx-notice scvx-notice--error" role="alert">
							<strong><?php esc_html_e( 'Warning:', 'scanvexa-seo' ); ?></strong>
							<?php esc_html_e( 'Search engines are currently discouraged from indexing this site (Settings, Reading). Your pages will not appear in search results until you turn that off.', 'scanvexa-seo' ); ?>
							<a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Open Reading settings', 'scanvexa-seo' ); ?></a>
						</div>
					<?php else : ?>
						<p class="scvx-wizard__ok"><span aria-hidden="true">&#10003;</span> <?php esc_html_e( 'Search engines are allowed to index this site.', 'scanvexa-seo' ); ?></p>
					<?php endif; ?>

					<fieldset class="scvx-wizard__fieldset">
						<legend><?php esc_html_e( 'What kind of site is this?', 'scanvexa-seo' ); ?></legend>
						<div class="scvx-wizard__choices">
							<?php foreach ( $types as $value => $label ) : ?>
								<label class="scvx-wizard__choice">
									<input type="radio" name="site_type" value="<?php echo esc_attr( $value ); ?>" <?php checked( $type_choice, $value ); ?>>
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<div class="scvx-field">
						<label class="scvx-field__label" for="scvx-wiz-org"><?php esc_html_e( 'Site or organisation name', 'scanvexa-seo' ); ?></label>
						<input type="text" id="scvx-wiz-org" class="regular-text" maxlength="120" value="<?php echo esc_attr( $org_name ); ?>">
						<p class="scvx-field__help"><?php esc_html_e( 'Used in structured data so search engines know who runs the site.', 'scanvexa-seo' ); ?></p>
					</div>

					<div class="scvx-field">
						<span class="scvx-field__label" id="scvx-wiz-logo-label"><?php esc_html_e( 'Logo (optional)', 'scanvexa-seo' ); ?></span>
						<div class="scvx-wizard__logo">
							<img id="scvx-wiz-logo-img" src="<?php echo esc_url( $logo ); ?>" alt="" <?php echo '' === $logo ? 'hidden' : ''; ?>>
							<input type="hidden" id="scvx-wiz-logo" value="<?php echo esc_url( $logo ); ?>">
							<button type="button" class="scvx-button scvx-button--secondary" id="scvx-wiz-logo-pick" aria-describedby="scvx-wiz-logo-label"><?php esc_html_e( 'Select logo', 'scanvexa-seo' ); ?></button>
							<button type="button" class="scvx-button scvx-button--secondary" id="scvx-wiz-logo-remove" <?php echo '' === $logo ? 'hidden' : ''; ?>><?php esc_html_e( 'Remove logo', 'scanvexa-seo' ); ?></button>
						</div>
					</div>
				</section>

				<section class="scvx-wizard__step" data-step="3" aria-labelledby="scvx-wiz-h3" tabindex="-1" hidden>
					<h2 id="scvx-wiz-h3"><?php esc_html_e( 'AI provider (optional)', 'scanvexa-seo' ); ?></h2>
					<p><?php esc_html_e( 'AI features use your own API key (bring your own key). You pay your provider directly, and the key is stored on your site. You can skip this and add a key at any time.', 'scanvexa-seo' ); ?></p>
					<p><a class="scvx-button scvx-button--secondary" href="<?php echo esc_url( $ai_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open AI Providers settings (new tab)', 'scanvexa-seo' ); ?></a></p>
				</section>

				<section class="scvx-wizard__step" data-step="4" aria-labelledby="scvx-wiz-h4" tabindex="-1" hidden>
					<h2 id="scvx-wiz-h4"><?php esc_html_e( 'Essentials', 'scanvexa-seo' ); ?></h2>
					<p class="description"><?php esc_html_e( 'These map to the same options as Settings. You can change them later.', 'scanvexa-seo' ); ?></p>
					<div class="scvx-wizard__toggles">
						<label class="scvx-wizard__toggle"><input type="checkbox" id="scvx-wiz-sitemap" <?php checked( ! empty( $all['sitemap']['enabled'] ) ); ?>>
							<span><strong><?php esc_html_e( 'XML sitemap', 'scanvexa-seo' ); ?></strong><br><span class="description"><?php esc_html_e( 'Helps search engines discover your pages.', 'scanvexa-seo' ); ?></span></span></label>
						<label class="scvx-wizard__toggle"><input type="checkbox" id="scvx-wiz-schema" <?php checked( ! empty( $all['compatibility']['control_schema'] ) ); ?>>
							<span><strong><?php esc_html_e( 'Schema (structured data) output', 'scanvexa-seo' ); ?></strong><br><span class="description"><?php esc_html_e( 'Lets Scanvexa SEO print structured data. Turn off if another plugin handles it.', 'scanvexa-seo' ); ?></span></span></label>
						<?php if ( \Scvx\Core\Plugin::premium() ) : ?>
						<label class="scvx-wizard__toggle"><input type="checkbox" id="scvx-wiz-indexnow" <?php checked( ! empty( $all['tools']['indexnow_enabled'] ) ); ?>>
							<span><strong><?php esc_html_e( 'IndexNow', 'scanvexa-seo' ); ?></strong><br><span class="description"><?php esc_html_e( 'Tells participating search engines when you publish or update a page. Sends changed page URLs to them.', 'scanvexa-seo' ); ?></span></span></label>
						<?php endif; ?>
					</div>
					<?php if ( ! empty( $conflicts ) ) : ?>
						<div class="scvx-notice" role="note">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: list of SEO plugin names */
									__( 'We found another SEO plugin: %s. You can import its titles and descriptions from Settings, Tools.', 'scanvexa-seo' ),
									implode( ', ', array_map( 'sanitize_text_field', array_values( $conflicts ) ) )
								)
							);
							?>
							<a href="<?php echo esc_url( $tools_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Tools (new tab)', 'scanvexa-seo' ); ?></a>
						</div>
					<?php endif; ?>
				</section>

				<section class="scvx-wizard__step" data-step="5" aria-labelledby="scvx-wiz-h5" tabindex="-1" hidden>
					<h2 id="scvx-wiz-h5"><?php esc_html_e( 'Run your first scan', 'scanvexa-seo' ); ?></h2>
					<p><?php esc_html_e( 'The scan reads your published pages on this server and builds your health score. It can take a few minutes on large sites, so keep this page open.', 'scanvexa-seo' ); ?></p>
					<p><button type="button" class="scvx-button scvx-button--primary" id="scvx-wiz-scan"><?php esc_html_e( 'Start scan', 'scanvexa-seo' ); ?></button></p>
					<progress id="scvx-wiz-progress" max="100" value="0" hidden aria-label="<?php esc_attr_e( 'Scan progress', 'scanvexa-seo' ); ?>"></progress>
					<p id="scvx-wiz-scan-text" aria-live="polite"></p>
					<div id="scvx-wiz-summary" hidden>
						<p class="scvx-wizard__score"><span id="scvx-wiz-score">0</span><small>/100</small></p>
						<a class="scvx-button scvx-button--primary scvx-button--large" id="scvx-wiz-dashboard" href="<?php echo esc_url( $dashboard ); ?>"><?php esc_html_e( 'Go to dashboard', 'scanvexa-seo' ); ?></a>
					</div>
				</section>

				<div class="scvx-wizard__nav">
					<button type="button" class="scvx-button scvx-button--secondary" id="scvx-wiz-back" hidden><?php esc_html_e( 'Back', 'scanvexa-seo' ); ?></button>
					<span class="scvx-wizard__spacer"></span>
					<button type="button" class="scvx-button scvx-button--secondary" id="scvx-wiz-skip" hidden><?php esc_html_e( 'Skip this step', 'scanvexa-seo' ); ?></button>
					<button type="button" class="scvx-button scvx-button--primary" id="scvx-wiz-next"><?php esc_html_e( 'Continue', 'scanvexa-seo' ); ?></button>
				</div>

				<p class="scvx-wizard__again"><a href="<?php echo esc_url( $restart_url ); ?>"><?php esc_html_e( 'Run the setup wizard again', 'scanvexa-seo' ); ?></a></p>
			</div>
		</div>
		<?php
	}

	// -----------------------------------------------------------------
	// Notice and admin-post handlers.
	// -----------------------------------------------------------------

	public function maybe_render_notice(): void {
		if ( ! $this->can_manage() ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		if ( '' === $page || 0 !== strpos( $page, 'scanvexa-seo' ) || self::PAGE_SLUG === $page ) {
			return;
		}

		$state = self::get_state();
		if ( $state['completed'] || $state['dismissed'] ) {
			return;
		}

		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=scvx_onboarding_dismiss' ), 'scvx_onboarding' );
		?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'Finish setting up Scanvexa SEO', 'scanvexa-seo' ); ?></strong>
				&mdash; <?php esc_html_e( 'it takes about two minutes.', 'scanvexa-seo' ); ?>
				<a class="button button-primary" href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Open the setup wizard', 'scanvexa-seo' ); ?></a>
				<a class="button" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'scanvexa-seo' ); ?></a>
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
		$step     = max( 1, min( self::TOTAL_STEPS, absint( $request->get_param( 'step' ) ) ) );
		$next     = max( 1, min( self::TOTAL_STEPS, absint( $request->get_param( 'next' ) ?: $step ) ) );
		$skipped  = (bool) $request->get_param( 'skipped' );
		$complete = (bool) $request->get_param( 'complete' );
		$data     = $request->get_param( 'data' );
		$data     = is_array( $data ) ? $data : array();

		if ( 2 === $step && ! $skipped ) {
			$this->apply_identity( $data );
		} elseif ( 4 === $step && ! $skipped ) {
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
		$all   = ( new Settings() )->get_all();
		$state = self::get_state();

		$detector  = Plugin::instance()->get( 'seo.detector' );
		$conflicts = ( is_object( $detector ) && method_exists( $detector, 'get_active_conflicts' ) ) ? $detector->get_active_conflicts() : array();
		if ( ! is_object( $detector ) && class_exists( '\Scvx\Compatibility\SeoPluginDetector' ) ) {
			$conflicts = ( new \Scvx\Compatibility\SeoPluginDetector() )->get_active_conflicts();
		}

		$stored = get_option( self::STATE_OPTION, array() );
		$type   = is_array( $stored ) && isset( $stored['site_type'], self::SITE_TYPES[ $stored['site_type'] ] ) ? $stored['site_type'] : '';
		if ( '' === $type ) {
			$type = (string) ( array_search( $all['general']['site_type'] ?? 'business', self::SITE_TYPES, true ) ?: 'business' );
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'step'         => $state['completed'] ? 1 : $state['step'],
					'total'        => self::TOTAL_STEPS,
					'completed'    => $state['completed'],
					'siteType'     => $type,
					'orgName'      => (string) ( $all['schema']['organization_name'] ?? '' ),
					'logo'         => esc_url_raw( (string) ( $all['schema']['organization_logo'] ?? '' ) ),
					'hidden'       => '0' === (string) get_option( 'blog_public', '1' ),
					'sitemap'      => ! empty( $all['sitemap']['enabled'] ),
					'schema'       => ! empty( $all['compatibility']['control_schema'] ),
					'indexnow'     => ! empty( $all['tools']['indexnow_enabled'] ),
					'conflicts'    => array_values( array_map( 'sanitize_text_field', array_map( 'strval', array_values( (array) $conflicts ) ) ) ),
					'restartUrl'   => esc_url_raw( add_query_arg( array( 'action' => 'scvx_onboarding_restart', '_wpnonce' => wp_create_nonce( 'scvx_onboarding' ) ), admin_url( 'admin-post.php' ) ) ),
					'dashboardUrl' => admin_url( 'admin.php?page=scanvexa-seo' ),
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
	// Writing settings (whitelisted, same option structure as Settings).
	// -----------------------------------------------------------------

	private function apply_identity( array $data ): void {
		$type = isset( $data['site_type'] ) ? sanitize_key( (string) $data['site_type'] ) : '';
		$type = isset( self::SITE_TYPES[ $type ] ) ? $type : 'business';
		$name = isset( $data['org_name'] ) ? mb_substr( sanitize_text_field( (string) $data['org_name'] ), 0, 120 ) : '';
		$logo = isset( $data['logo'] ) ? esc_url_raw( (string) $data['logo'] ) : '';

		$this->update_settings(
			array(
				'general' => array( 'site_type' => self::SITE_TYPES[ $type ] ),
				'schema'  => array(
					'organization_name' => $name,
					'organization_logo' => $logo,
				),
			)
		);

		$state              = self::get_state();
		$state['site_type'] = $type;
		self::save_state( $state );
	}

	private function apply_essentials( array $data ): void {
		$stored = (array) ( new Settings() )->get_all();
		$tools  = (array) ( $stored['tools'] ?? array() );
		$key    = (string) ( $tools['indexnow_key'] ?? '' );
		$index  = ! empty( $data['indexnow'] );

		// Same key rule as Settings::sanitize_tools().
		if ( $index && ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
		}

		$this->update_settings(
			array(
				'sitemap'       => array( 'enabled' => ! empty( $data['sitemap'] ) ),
				'compatibility' => array( 'control_schema' => ! empty( $data['schema'] ) ),
				'tools'         => array(
					'indexnow_enabled' => $index,
					'indexnow_key'     => $key,
				),
			)
		);
	}

	/**
	 * Merge whitelisted keys into the stored option, one section at a time.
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
