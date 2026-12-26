<?php
/**
 * "Site tools" settings tab: image ALT text, header/footer code, HTML sitemap
 * shortcode, primary category and who can use each part of the plugin.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;
use Scvx\Extras\ExtrasModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExtrasTab implements View {

	/**
	 * @param array<string,mixed> $values Unused; the tools keep their own option.
	 */
	public function __construct( private array $values = array() ) {}

	private function open_form( string $section ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_extras" />
			<input type="hidden" name="section" value="<?php echo esc_attr( $section ); ?>" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
		<?php
	}

	private function save_button(): void {
		?>
			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}

	public function render(): void {
		$o = ExtrasModule::options();
		?>
		<div class="scvx-extras">

			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Automatic image ALT text', 'scanvexa-seo' ); ?></h3></div>
				<p class="scvx-field__help"><?php esc_html_e( 'Fills in ALT text on the public site for images that have none. Your media library is not changed, and ALT text you wrote yourself is never replaced.', 'scanvexa-seo' ); ?></p>
				<?php $this->open_form( 'image_seo' ); ?>
					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="extras[image_enabled]" value="1" <?php checked( $o['image_seo']['enabled'] ); ?> /> <?php esc_html_e( 'Add ALT text to images that are missing it', 'scanvexa-seo' ); ?></label>
					</div>
					<div class="scvx-field">
						<label for="scvx-alt-template"><?php esc_html_e( 'ALT text template', 'scanvexa-seo' ); ?></label>
						<input type="text" id="scvx-alt-template" name="extras[image_template]" value="<?php echo esc_attr( $o['image_seo']['template'] ); ?>" aria-describedby="scvx-alt-template-help" />
						<p class="scvx-field__help" id="scvx-alt-template-help"><?php esc_html_e( 'Available: %title% (media title), %filename%, %post_title% (page the image is attached to), %site_name%. Descriptive ALT text written by hand is always better for accessibility.', 'scanvexa-seo' ); ?></p>
					</div>
					<?php $previous = array_diff( $o['image_seo']['saved_templates'], array( $o['image_seo']['template'] ) ); ?>
					<?php if ( $previous ) : ?>
						<details>
							<summary><?php esc_html_e( 'Previously saved ALT templates', 'scanvexa-seo' ); ?></summary>
							<ul>
								<?php foreach ( $previous as $template ) : ?>
									<li><code><?php echo esc_html( $template ); ?></code></li>
								<?php endforeach; ?>
							</ul>
						</details>
					<?php endif; ?>
					<?php $this->save_button(); ?>
			</section>

			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Header and footer code', 'scanvexa-seo' ); ?></h3></div>
				<p class="scvx-field__help"><?php esc_html_e( 'Add tracking pixels or other snippets without editing your theme. The code is printed exactly as you write it, so only paste code you trust.', 'scanvexa-seo' ); ?></p>
				<?php if ( ! current_user_can( 'unfiltered_html' ) ) : ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( 'Your account is not allowed to add unfiltered HTML, so this section is read-only for you.', 'scanvexa-seo' ); ?></p></div>
				<?php endif; ?>
				<?php $this->open_form( 'code' ); ?>
					<div class="scvx-field">
						<label for="scvx-code-head"><?php esc_html_e( 'In the <head>', 'scanvexa-seo' ); ?></label>
						<textarea id="scvx-code-head" class="large-text code" rows="4" name="extras[code_head]" <?php disabled( ! current_user_can( 'unfiltered_html' ) ); ?>><?php echo esc_textarea( $o['code']['head'] ); ?></textarea>
					</div>
					<div class="scvx-field">
						<label for="scvx-code-body"><?php esc_html_e( 'After the opening <body> tag', 'scanvexa-seo' ); ?></label>
						<textarea id="scvx-code-body" class="large-text code" rows="3" name="extras[code_body]" <?php disabled( ! current_user_can( 'unfiltered_html' ) ); ?>><?php echo esc_textarea( $o['code']['body'] ); ?></textarea>
						<p class="scvx-field__help"><?php esc_html_e( 'Only works if your theme calls wp_body_open().', 'scanvexa-seo' ); ?></p>
					</div>
					<div class="scvx-field">
						<label for="scvx-code-footer"><?php esc_html_e( 'In the footer', 'scanvexa-seo' ); ?></label>
						<textarea id="scvx-code-footer" class="large-text code" rows="4" name="extras[code_footer]" <?php disabled( ! current_user_can( 'unfiltered_html' ) ); ?>><?php echo esc_textarea( $o['code']['footer'] ); ?></textarea>
					</div>
					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="extras[code_skip_admins]" value="1" <?php checked( $o['code']['skip_admins'] ); ?> /> <?php esc_html_e( 'Do not print this code for logged-in administrators', 'scanvexa-seo' ); ?></label>
						<p class="scvx-field__help"><?php esc_html_e( 'Keeps your own visits out of analytics. Search-engine verification codes are in Site output.', 'scanvexa-seo' ); ?></p>
					</div>
					<?php $this->save_button(); ?>
			</section>

			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'HTML sitemap', 'scanvexa-seo' ); ?></h3></div>
				<p class="scvx-field__help"><?php esc_html_e( 'A page of links for visitors, listing your pages and posts. Add this shortcode to any page:', 'scanvexa-seo' ); ?></p>
				<p><code>[scvx_sitemap]</code></p>
				<p class="scvx-field__help"><?php esc_html_e( 'Options: post_types="page,post" limit="500" dates="yes". Pages set to noindex and password-protected pages are left out. The list refreshes whenever you publish or change content.', 'scanvexa-seo' ); ?></p>
			</section>

			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Primary category', 'scanvexa-seo' ); ?></h3></div>
				<p class="scvx-field__help"><?php esc_html_e( 'When a post is in several categories, choose the main one in the post editor (Scanvexa SEO panel). It is used in breadcrumbs and in permalinks that contain the category. Nothing to configure here.', 'scanvexa-seo' ); ?></p>
			</section>

			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Who can use what', 'scanvexa-seo' ); ?></h3></div>
				<p class="scvx-field__help"><?php esc_html_e( 'Choose the lowest role allowed for each part of the plugin. Administrators can always do everything. Actions that change your site or settings can only be given to administrators or editors.', 'scanvexa-seo' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
					<input type="hidden" name="action" value="scvx_save_settings" />
					<input type="hidden" name="tab" value="seo" />
					<input type="hidden" name="settings_part" value="editor_access" />
					<?php wp_nonce_field( 'scvx_settings' ); ?>
					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="settings[restrict_advanced]" value="1" <?php checked( $this->values['seo']['restrict_advanced'] ); ?> /> <?php esc_html_e( 'Restrict advanced settings for authors', 'scanvexa-seo' ); ?></label>
					</div>
					<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save editor access', 'scanvexa-seo' ); ?></button>
				</form>
				<?php $this->open_form( 'roles' ); ?>
					<?php
					$labels = array(
						'view_dashboard'    => __( 'See the dashboard', 'scanvexa-seo' ),
						'edit_seo_meta'     => __( 'Edit SEO fields on posts', 'scanvexa-seo' ),
						'use_ai_generation' => __( 'Use AI generation', 'scanvexa-seo' ),
						'manage_redirects'  => __( 'Manage redirects and 404s', 'scanvexa-seo' ),
						'run_scan'          => __( 'Run site scans', 'scanvexa-seo' ),
						'approve_actions'   => __( 'Approve suggested changes', 'scanvexa-seo' ),
						'manage_settings'   => __( 'Change plugin settings', 'scanvexa-seo' ),
					);
					$role_names = array(
						'administrator' => __( 'Administrator', 'scanvexa-seo' ),
						'editor'        => __( 'Editor', 'scanvexa-seo' ),
						'author'        => __( 'Author', 'scanvexa-seo' ),
						'contributor'   => __( 'Contributor', 'scanvexa-seo' ),
					);
					?>
					<p class="scvx-field__help"><?php esc_html_e( 'AI requests cost you money. By default authors and higher roles can make them, and authors at most 60 an hour.', 'scanvexa-seo' ); ?></p>
					<div class="scvx-table-wrap">
						<table class="widefat striped scvx-table">
							<thead><tr><th><?php esc_html_e( 'Action', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Lowest role', 'scanvexa-seo' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $labels as $action => $label ) : ?>
									<?php
									$sensitive = in_array( $action, ExtrasModule::SENSITIVE_ACTIONS, true );
									$selected  = $o['roles'][ $action ] ?? '';
									?>
									<tr>
										<td><label for="scvx-role-<?php echo esc_attr( $action ); ?>"><?php echo esc_html( $label ); ?></label></td>
										<td>
											<select id="scvx-role-<?php echo esc_attr( $action ); ?>" name="extras[roles][<?php echo esc_attr( $action ); ?>]">
												<option value=""><?php esc_html_e( 'Default', 'scanvexa-seo' ); ?></option>
												<?php foreach ( $role_names as $slug => $name ) : ?>
													<?php
													if ( $sensitive && ! in_array( $slug, array( 'administrator', 'editor' ), true ) ) {
														continue;
													}
													?>
													<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $selected, $slug ); ?>><?php echo esc_html( $name ); ?></option>
												<?php endforeach; ?>
											</select>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php $this->save_button(); ?>
			</section>
		</div>
		<?php
	}
}
