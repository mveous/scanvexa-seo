<?php
/**
 * Classic social metadata and developer endpoints.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FeaturesTab implements View {

	/** @param array<string,mixed> $values Saved Settings. */
	public function __construct( private array $values ) {}

	public function render(): void {
		$features = $this->values['features'];
		$fields   = array(
			'open_graph'      => __( 'Open Graph data', 'scanvexa-seo' ),
			'twitter_card'    => __( 'X card data', 'scanvexa-seo' ),
			'slack_sharing'   => __( 'Slack sharing', 'scanvexa-seo' ),
			'schema_endpoint' => __( 'Schema endpoint', 'scanvexa-seo' ),
			'rest_endpoint'   => __( 'Public SEO metadata endpoint', 'scanvexa-seo' ),
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="features" />
			<input type="hidden" name="settings_part" value="feature_output" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
			<?php foreach ( $fields as $key => $label ) : ?>
				<div class="scvx-field scvx-field--checkbox">
					<label><input type="checkbox" name="settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $features[ $key ] ) ); ?> /> <?php echo esc_html( $label ); ?></label>
				</div>
			<?php endforeach; ?>
			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
