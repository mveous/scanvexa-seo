<?php
/**
 * "General" settings tab.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Menu;
use Scvx\Admin\Views\View;
use Scvx\Core\Plugin;
use Scvx\DataSharing\Inventory;
use Scvx\DataSharing\Policy;
use Scvx\Google\Credentials;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeneralTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	private function tab_url( string $tab ): string {
		return admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '&tab=' . $tab );
	}

	/**
	 * @param string $state ok|warn|off
	 */
	private function chip( string $state, string $icon, string $text, string $url ): void {
		echo '<li><a class="scvx-chip scvx-chip--' . esc_attr( $state ) . '" href="' . esc_url( $url ) . '">';
		echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $text );
		echo '</a></li>';
	}

	/**
	 * One-glance status of the main features, from real stored state.
	 */
	private function render_overview(): void {
		$plugin    = Plugin::instance();
		$providers = $plugin->get( 'ai.providers' );
		$compat    = $plugin->get( 'compat.seo_plugins' );

		$ai_on      = $providers ? $providers->is_configured() : false;
		$google_on  = Credentials::enabled() && Credentials::is_connected();
		$sitemap_on = ! empty( $this->values['sitemap']['enabled'] );
		$schema_on  = $compat ? $compat->controls( 'schema' ) : true;
		$opted_out  = count( Policy::excluded_types() );
		$total      = count( Inventory::data_type_ids() );
		?>
		<h3 class="scvx-settings-overview__title"><?php esc_html_e( 'Status overview', 'scanvexa-seo' ); ?></h3>
		<ul class="scvx-chips scvx-settings-overview" aria-label="<?php esc_attr_e( 'Status overview', 'scanvexa-seo' ); ?>">
			<?php
			$this->chip( $ai_on ? 'ok' : 'off', $ai_on ? 'yes-alt' : 'minus', $ai_on ? __( 'AI provider connected', 'scanvexa-seo' ) : __( 'AI not connected', 'scanvexa-seo' ), $this->tab_url( 'ai' ) );
			$this->chip( $google_on ? 'ok' : 'off', $google_on ? 'yes-alt' : 'minus', $google_on ? __( 'Google connected', 'scanvexa-seo' ) : __( 'Google not connected', 'scanvexa-seo' ), $this->tab_url( 'google' ) );
			$this->chip( $sitemap_on ? 'ok' : 'off', $sitemap_on ? 'yes-alt' : 'minus', $sitemap_on ? __( 'Sitemap on', 'scanvexa-seo' ) : __( 'Sitemap off', 'scanvexa-seo' ), $this->tab_url( 'sitemap' ) );
			$this->chip( $schema_on ? 'ok' : 'warn', $schema_on ? 'yes-alt' : 'warning', $schema_on ? __( 'Schema on', 'scanvexa-seo' ) : __( 'Schema handled by another plugin', 'scanvexa-seo' ), $this->tab_url( $schema_on ? 'schema' : 'compatibility' ) );
			$this->chip(
				$opted_out > 0 ? 'ok' : 'off',
				'shield',
				sprintf(
					/* translators: 1: number of data types switched off for AI, 2: total number of data types */
					__( 'Data sharing: %1$d of %2$d types switched off', 'scanvexa-seo' ),
					$opted_out,
					$total
				),
				$this->tab_url( 'privacy' )
			);
			?>
		</ul>
		<?php
	}

	public function render(): void {
		$general = $this->values['general'];
		$this->render_overview();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="general" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<div class="scvx-field">
				<label for="site_type"><?php esc_html_e( 'What kind of website is this?', 'scanvexa-seo' ); ?></label>
				<select name="settings[site_type]" id="site_type">
					<?php
					$options = array(
						'blog'      => __( 'Blog', 'scanvexa-seo' ),
						'business'  => __( 'Business website', 'scanvexa-seo' ),
						'ecommerce' => __( 'Online store', 'scanvexa-seo' ),
						'portfolio' => __( 'Portfolio', 'scanvexa-seo' ),
						'news'      => __( 'News / publisher', 'scanvexa-seo' ),
						'local'     => __( 'Local business', 'scanvexa-seo' ),
					);
					foreach ( $options as $value => $label ) :
						?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $general['site_type'], $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<p class="scvx-field__help"><?php esc_html_e( 'Helps AI tailor recommendations and schema types to your site.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[disable_seo_plugin_notices]" value="1" <?php checked( ! empty( $general['disable_seo_plugin_notices'] ) ); ?> />
					<?php esc_html_e( 'Hide notices about other active SEO plugins', 'scanvexa-seo' ); ?>
				</label>
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
