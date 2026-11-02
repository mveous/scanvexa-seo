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
				<label for="scvx-scan-frequency"><?php esc_html_e( 'Automatic scans', 'scanvexa-seo' ); ?></label>
				<select id="scvx-scan-frequency" name="settings[scan_frequency]">
					<option value="daily" <?php selected( $advanced['scan_frequency'] ?? 'daily', 'daily' ); ?>><?php esc_html_e( 'Daily', 'scanvexa-seo' ); ?></option>
					<option value="weekly" <?php selected( $advanced['scan_frequency'] ?? 'daily', 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'scanvexa-seo' ); ?></option>
					<option value="manual" <?php selected( $advanced['scan_frequency'] ?? 'daily', 'manual' ); ?>><?php esc_html_e( 'Off (manual scans only)', 'scanvexa-seo' ); ?></option>
				</select>
				<p class="scvx-field__help"><?php esc_html_e( 'How often a full content scan starts on its own. A scan in progress always finishes. Scans run in small batches through WP-Cron, so they depend on your site receiving visits (or a real cron job).', 'scanvexa-seo' ); ?></p>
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
