<?php
/**
 * "Reports" settings tab and its save / test-email handlers.
 *
 * @package Scvx\Modules\Reports
 */

namespace Scvx\Modules\Reports;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReportsSettings {

	private const TAB = 'reports';

	public function __construct( private WeeklyEmail $email ) {}

	public function register(): void {
		add_filter( 'scvx/settings_tabs', array( $this, 'add_tab' ) );
		add_action( 'admin_post_scvx_save_reports', array( $this, 'handle_save' ) );
		add_action( 'admin_post_scvx_reports_test', array( $this, 'handle_test' ) );
	}

	/**
	 * @param mixed $tabs Tabs added so far.
	 * @return array<string,mixed>
	 */
	public function add_tab( $tabs ): array {
		$tabs              = is_array( $tabs ) ? $tabs : array();
		$tabs[ self::TAB ] = array(
			'label'  => __( 'Reports', 'scanvexa-seo' ),
			'icon'   => 'chart-bar',
			'desc'   => __( 'Show your SEO score in the admin bar and WordPress Dashboard, and get a weekly summary by email.', 'scanvexa-seo' ),
			'render' => array( $this, 'render' ),
		);

		return $tabs;
	}

	public function render(): void {
		$o = ReportsOptions::get();
		?>
		<div class="scvx-extras">
			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Reports', 'scanvexa-seo' ); ?></h3></div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
					<input type="hidden" name="action" value="scvx_save_reports" />
					<?php wp_nonce_field( 'scvx_settings' ); ?>

					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="reports[admin_bar]" value="1" <?php checked( $o['admin_bar'] ); ?> /> <?php esc_html_e( 'Show the SEO menu in the admin bar', 'scanvexa-seo' ); ?></label>
						<p class="scvx-field__help"><?php esc_html_e( 'Shows your health score and quick links, and on the public site a shortcut to edit the SEO of the page you are viewing. Only people who can see the SEO dashboard get it.', 'scanvexa-seo' ); ?></p>
					</div>

					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="reports[widget]" value="1" <?php checked( $o['widget'] ); ?> /> <?php esc_html_e( 'Show the "SEO at a glance" widget on the WordPress Dashboard', 'scanvexa-seo' ); ?></label>
					</div>

					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="reports[email]" value="1" <?php checked( $o['email'] ); ?> /> <?php esc_html_e( 'Send a weekly email report', 'scanvexa-seo' ); ?></label>
						<p class="scvx-field__help"><?php esc_html_e( 'Off by default. The email contains your score and how it changed, new high-priority issues, the missing pages visitors hit most, and your most-used redirects. It never contains page content.', 'scanvexa-seo' ); ?></p>
					</div>

					<div class="scvx-field">
						<label for="scvx-report-recipients"><?php esc_html_e( 'Send the report to', 'scanvexa-seo' ); ?></label>
						<textarea id="scvx-report-recipients" class="large-text" rows="3" name="reports[recipients]" aria-describedby="scvx-report-recipients-help"><?php echo esc_textarea( implode( "\n", $o['recipients'] ) ); ?></textarea>
						<p class="scvx-field__help" id="scvx-report-recipients-help">
							<?php
							/* translators: %d: maximum number of email addresses */
							printf( esc_html__( 'One email address per line, up to %d. If you leave this empty, the site admin email is used.', 'scanvexa-seo' ), (int) ReportsOptions::MAX_EMAILS );
							?>
						</p>
					</div>

					<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
				</form>
			</section>

			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Send a test email', 'scanvexa-seo' ); ?></h3></div>
				<p class="scvx-field__help"><?php esc_html_e( 'Sends the report now to the saved addresses above, so you can see what it looks like. Save any changes first. A test does not affect the "change since last report" comparison.', 'scanvexa-seo' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
					<input type="hidden" name="action" value="scvx_reports_test" />
					<?php wp_nonce_field( 'scvx_settings' ); ?>
					<button type="submit" class="scvx-button"><?php esc_html_e( 'Send a test email now', 'scanvexa-seo' ); ?></button>
				</form>
			</section>
		</div>
		<?php
	}

	private function authorize(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'scvx_settings' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}
		$caps = Plugin::instance()->get( 'capabilities' );
		if ( ! $caps || ! $caps->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}
	}

	public function handle_save(): void {
		$this->authorize();

		$raw     = isset( $_POST['reports'] ) && is_array( $_POST['reports'] ) ? wp_unslash( $_POST['reports'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is whitelisted and sanitized below.
		$saved   = ReportsOptions::save( $raw );
		$message = '';
		if ( $saved['invalid'] > 0 ) {
			$message = __( 'Some email addresses were not valid and were left out.', 'scanvexa-seo' );
		}

		$this->email->sync_schedule();
		$this->back( 'saved', $message );
	}

	public function handle_test(): void {
		$this->authorize();

		$o = ReportsOptions::get();
		if ( $this->email->send( $o['recipients'], false ) ) {
			$this->back( 'saved', __( 'Test email sent.', 'scanvexa-seo' ) );
		}
		$this->back( 'error', __( 'The test email could not be sent. Check that WordPress can send email on this site.', 'scanvexa-seo' ) );
	}

	private function back( string $status, string $message = '' ): void {
		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'page'    => Menu::SETTINGS_SLUG,
						'tab'     => self::TAB,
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
