<?php
/**
 * "AI assistants" settings tab and its save handler.
 *
 * @package Scvx\Modules\Abilities
 */

namespace Scvx\Modules\Abilities;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AbilitiesSettings {

	private const TAB = 'abilities';

	public function register(): void {
		add_filter( 'scvx/settings_tabs', array( $this, 'add_tab' ) );
		add_action( 'admin_post_scvx_save_abilities', array( $this, 'handle_save' ) );
	}

	/**
	 * @param mixed $tabs Tabs added so far.
	 * @return array<string,mixed>
	 */
	public function add_tab( $tabs ): array {
		$tabs              = is_array( $tabs ) ? $tabs : array();
		$tabs[ self::TAB ] = array(
			'label'  => __( 'AI assistants (MCP)', 'scanvexa-seo' ),
			'icon'   => 'superhero',
			'desc'   => __( 'Connect Claude Code (or another MCP client) to your site so it can read your SEO issues and, if you allow it, fix them.', 'scanvexa-seo' ),
			'render' => array( $this, 'render' ),
		);

		return $tabs;
	}

	public function render(): void {
		$o       = AbilitiesModule::options();
		$has_api = function_exists( 'wp_register_ability' );
		?>
		<div class="scvx-extras">
			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Abilities for AI assistants', 'scanvexa-seo' ); ?></h3></div>
				<?php if ( ! $has_api ) : ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( 'This version of WordPress does not include the Abilities API, so nothing is exposed. The settings below take effect after you update WordPress.', 'scanvexa-seo' ); ?></p></div>
				<?php endif; ?>
				<p class="scvx-field__help"><?php esc_html_e( 'WordPress can publish a list of things an AI assistant (for example one connected over MCP) is allowed to do on your site. Turning this on lists the Scanvexa SEO abilities below. An assistant can only use them when it is signed in as a WordPress user, and every ability checks that user\'s permissions first.', 'scanvexa-seo' ); ?></p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
					<input type="hidden" name="action" value="scvx_save_abilities" />
					<?php wp_nonce_field( 'scvx_save_abilities' ); ?>

					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="abilities[enabled]" value="1" <?php checked( $o['enabled'] ); ?> /> <?php esc_html_e( 'Expose SEO abilities to AI assistants', 'scanvexa-seo' ); ?></label>
						<p class="scvx-field__help"><?php esc_html_e( 'Read-only: health score, issues, post SEO fields, redirects, 404 log and AI-search readiness.', 'scanvexa-seo' ); ?></p>
					</div>
					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="abilities[allow_writes]" value="1" <?php checked( $o['allow_writes'] ); ?> /> <?php esc_html_e( 'Also allow AI assistants to change post SEO fields', 'scanvexa-seo' ); ?></label>
						<p class="scvx-field__help"><?php esc_html_e( 'Lets a signed-in user who can edit a post update its SEO title, description, focus keyword, noindex and canonical URL through an assistant. Off by default. Needs the option above.', 'scanvexa-seo' ); ?></p>
					</div>

					<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
				</form>
			</section>

			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'What is exposed, and to whom', 'scanvexa-seo' ); ?></h3></div>
				<div class="scvx-table-wrap">
					<table class="widefat striped scvx-table">
						<thead><tr><th><?php esc_html_e( 'Ability', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Data', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Who can use it', 'scanvexa-seo' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $this->summary_rows() as $row ) : ?>
								<tr>
									<td><code><?php echo esc_html( $row[0] ); ?></code></td>
									<td><?php echo esc_html( $row[1] ); ?></td>
									<td><?php echo esc_html( $row[2] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<p class="scvx-field__help"><?php esc_html_e( 'API keys, passwords, tokens and Google connection details are never included. Nothing is sent anywhere until an authorised assistant asks for it, and then the data goes to whichever AI service that assistant uses.', 'scanvexa-seo' ); ?></p>
			</section>
		</div>
		<?php
	}

	/**
	 * @return array<int,array{0:string,1:string,2:string}>
	 */
	public function summary_rows(): array {
		$dash  = __( 'Users who can see the dashboard (Contributor and above by default)', 'scanvexa-seo' );
		$redir = __( 'Users allowed to manage redirects (Administrators by default)', 'scanvexa-seo' );
		$post  = __( 'Users allowed to edit SEO fields, and only for posts they can edit', 'scanvexa-seo' );

		$rows = array(
			array( 'scanvexa/get-seo-overview', __( 'Health score, last scan time, issue counts', 'scanvexa-seo' ), $dash ),
			array( 'scanvexa/list-issues', __( 'Issue titles, descriptions, severity, affected post IDs', 'scanvexa-seo' ), $dash ),
			array( 'scanvexa/get-ai-readiness', __( 'AI-search readiness scores and robots.txt verdict', 'scanvexa-seo' ), $dash ),
			array( 'scanvexa/get-post-seo', __( 'SEO title, description, focus keyword, noindex, canonical for one post', 'scanvexa-seo' ), $post ),
			array( 'scanvexa/get-post-content', __( 'Title, excerpt, address and the first 6,000 characters of one post\'s text, so an assistant can write SEO text for it', 'scanvexa-seo' ), $post ),
			array( 'scanvexa/update-post-seo', __( 'Changes those fields (only when writes are allowed)', 'scanvexa-seo' ), $post ),
			array( 'scanvexa/dismiss-issue', __( 'Dismisses or reopens one SEO issue (only when writes are allowed)', 'scanvexa-seo' ), $post ),
			array( 'scanvexa/create-redirect', __( 'Adds a redirect rule (only when writes are allowed)', 'scanvexa-seo' ), $redir ),
			array( 'scanvexa/list-redirects', __( 'Redirect rules and hit counts', 'scanvexa-seo' ), $redir ),
			array( 'scanvexa/list-404s', __( 'Missing URLs visitors requested, with hit counts', 'scanvexa-seo' ), $redir ),
		);

		if ( \Scvx\Core\Plugin::premium() ) {
			return $rows;
		}

		$paid = array( 'scanvexa/create-redirect', 'scanvexa/list-redirects', 'scanvexa/list-404s' );

		return array_values( array_filter( $rows, static fn( $row ) => ! in_array( $row[0], $paid, true ) ) );
	}

	public function handle_save(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'scvx_save_abilities' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$caps = Plugin::instance()->get( 'capabilities' );
		if ( ! $caps || ! $caps->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$raw = isset( $_POST['abilities'] ) && is_array( $_POST['abilities'] ) ? wp_unslash( $_POST['abilities'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only checkbox presence is read.

		AbilitiesModule::save( $raw );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => Menu::SETTINGS_SLUG,
					'tab'    => self::TAB,
					'status' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
