<?php
/**
 * Classic Site features settings.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FeaturesTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	public function render(): void {
		$action_url = admin_url( 'admin-post.php' );
		$features   = $this->values['features'];
		$content    = $this->values['content'];
		?>
		<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="features" />
			<input type="hidden" name="settings_part" value="editor_analysis" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
			<h3><?php esc_html_e( 'Editor analysis', 'scanvexa-seo' ); ?></h3>
			<div class="scvx-field scvx-field--checkbox">
				<label><input type="checkbox" name="settings[seo_analysis]" value="1" <?php checked( $features['seo_analysis'] ); ?> /> <?php esc_html_e( 'SEO analysis', 'scanvexa-seo' ); ?></label>
			</div>
			<div class="scvx-field scvx-field--checkbox">
				<label><input type="checkbox" name="settings[readability_analysis]" value="1" <?php checked( $features['readability_analysis'] ); ?> /> <?php esc_html_e( 'Readability analysis', 'scanvexa-seo' ); ?></label>
			</div>
			<h3><?php esc_html_e( 'Writing tools', 'scanvexa-seo' ); ?></h3>
			<div class="scvx-field scvx-field--checkbox">
				<label><input type="checkbox" name="settings[cornerstone]" value="1" <?php checked( $features['cornerstone'] ); ?> /> <?php esc_html_e( 'Cornerstone content', 'scanvexa-seo' ); ?></label>
			</div>
			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save features', 'scanvexa-seo' ); ?></button>
		</form>
		<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="content" />
			<input type="hidden" name="settings_part" value="focus_keyword" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
			<div class="scvx-field scvx-field--checkbox">
				<label><input type="checkbox" name="settings[focus_keyword_enabled]" value="1" <?php checked( $content['focus_keyword_enabled'] ); ?> /> <?php esc_html_e( 'Focus keyword and keyword-based analysis', 'scanvexa-seo' ); ?></label>
			</div>
			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save keyword analysis', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
