<?php
/**
 * "SEO" settings tab.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SeoTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	public function render(): void {
		$seo = $this->values['seo'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="seo" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<div class="scvx-field">
				<label for="title_separator"><?php esc_html_e( 'Title separator', 'scanvexa-seo' ); ?></label>
				<input type="text" name="settings[title_separator]" id="title_separator" maxlength="10" size="6" value="<?php echo esc_attr( $seo['title_separator'] ); ?>" />
			</div>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[noindex_paginated]" value="1" <?php checked( ! empty( $seo['noindex_paginated'] ) ); ?> />
					<?php esc_html_e( 'Noindex paginated archives (page 2, 3, …)', 'scanvexa-seo' ); ?>
				</label>
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
