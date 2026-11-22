<?php
/**
 * "Content" settings tab.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ContentTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	public function render(): void {
		$content = $this->values['content'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="content" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[focus_keyword_enabled]" value="1" <?php checked( ! empty( $content['focus_keyword_enabled'] ) ); ?> />
					<?php esc_html_e( 'Enable focus keyword field and keyword-based content analysis in the editor', 'scanvexa-seo' ); ?>
				</label>
			</div>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[geo_enabled]" value="1" <?php checked( ! empty( $content['geo_enabled'] ) ); ?> />
					<?php esc_html_e( 'Include AI-search (GEO) readiness checks in scans', 'scanvexa-seo' ); ?>
				</label>
				<p class="scvx-field__help"><?php esc_html_e( 'Local heuristics only: robots.txt rules for AI crawlers, direct-answer paragraphs, question headings, lists/tables, content freshness and Article/FAQ/HowTo schema. The score is a readiness heuristic and does not measure or predict citations.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field">
				<label for="scvx-geo-fresh"><?php esc_html_e( 'Treat content as fresh for (months)', 'scanvexa-seo' ); ?></label>
				<input type="number" id="scvx-geo-fresh" name="settings[geo_fresh_months]" min="1" max="60" value="<?php echo esc_attr( (string) (int) ( $content['geo_fresh_months'] ?? 12 ) ); ?>" />
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
