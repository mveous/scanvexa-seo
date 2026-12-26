<?php
/**
 * "Schema" settings tab.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SchemaTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	public function render(): void {
		$schema = $this->values['schema'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="schema" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<div class="scvx-field">
				<label for="organization_name"><?php esc_html_e( 'Organization name', 'scanvexa-seo' ); ?></label>
				<input type="text" name="settings[organization_name]" id="organization_name" value="<?php echo esc_attr( $schema['organization_name'] ); ?>" aria-describedby="organization_name-help" />
				<p class="scvx-field__help" id="organization_name-help"><?php esc_html_e( 'Leave empty to use your site title.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field">
				<label for="organization_type"><?php esc_html_e( 'Organization type', 'scanvexa-seo' ); ?></label>
				<select name="settings[organization_type]" id="organization_type">
					<?php foreach ( array( 'Organization', 'LocalBusiness', 'Corporation', 'EducationalOrganization', 'NGO' ) as $type ) : ?>
						<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $schema['organization_type'], $type ); ?>><?php echo esc_html( $type ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="scvx-field">
				<label for="organization_logo"><?php esc_html_e( 'Organization logo URL', 'scanvexa-seo' ); ?></label>
				<input type="url" name="settings[organization_logo]" id="organization_logo" value="<?php echo esc_attr( $schema['organization_logo'] ); ?>" placeholder="https://" />
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
