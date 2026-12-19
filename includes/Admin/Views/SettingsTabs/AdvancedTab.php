<?php
/**
 * "Advanced" settings tab.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdvancedTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	public function render(): void {
		$advanced = $this->values['advanced'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="advanced" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<div class="scvx-field">
				<label for="scvx-max-posts"><?php esc_html_e( 'Maximum posts per batch', 'scanvexa-seo' ); ?></label>
				<input type="number" id="scvx-max-posts" name="settings[max_posts_per_run]" min="1" max="500" value="<?php echo esc_attr( (string) (int) ( $advanced['max_posts_per_run'] ?? 100 ) ); ?>" />
				<label for="scvx-max-seconds"><?php esc_html_e( 'Maximum seconds per batch (0 = default)', 'scanvexa-seo' ); ?></label>
				<input type="number" id="scvx-max-seconds" name="settings[max_seconds_per_run]" min="0" max="300" value="<?php echo esc_attr( (string) (int) ( $advanced['max_seconds_per_run'] ?? 0 ) ); ?>" />
				<p class="scvx-field__help"><?php esc_html_e( 'Each batch stops at the first limit and the next batch picks up where it stopped.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[remove_data_on_uninstall]"value="1" <?php checked( ! empty( $advanced['remove_data_on_uninstall'] ) ); ?> />
					<?php esc_html_e( 'Remove all plugin data when the plugin is deleted', 'scanvexa-seo' ); ?>
				</label>
				<p class="scvx-field__help"><?php esc_html_e( 'Deletes all scans, issues, activity history, redirects, AI usage records and SEO metadata. This cannot be undone.', 'scanvexa-seo' ); ?></p>
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
