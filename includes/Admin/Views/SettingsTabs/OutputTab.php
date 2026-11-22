<?php
/**
 * "Site output" settings tab: webmaster verification, <head> clean-up, RSS
 * text, automatic image ALT, and external link handling.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OutputTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	private function checkbox( array $o, string $key, string $label ): void {
		?>
		<div class="scvx-field scvx-field--checkbox"><label><input type="checkbox" name="settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $o[ $key ] ) ); ?> /> <?php echo esc_html( $label ); ?></label></div>
		<?php
	}

	public function render(): void {
		$o = $this->values['output'];

		$verification = array(
			'verify_google'    => 'Google Search Console',
			'verify_bing'      => 'Bing Webmaster Tools',
			'verify_yandex'    => 'Yandex Webmaster',
			'verify_pinterest' => 'Pinterest',
			'verify_baidu'     => 'Baidu',
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="output" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<h3><?php esc_html_e( 'Webmaster verification', 'scanvexa-seo' ); ?></h3>
			<p class="scvx-field__help"><?php esc_html_e( 'Paste the verification code, or the whole meta tag the service gives you. It is output on the home page only.', 'scanvexa-seo' ); ?></p>
			<?php foreach ( $verification as $key => $label ) : ?>
				<div class="scvx-field">
					<label for="scvx-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
					<input type="text" id="scvx-<?php echo esc_attr( $key ); ?>" class="regular-text" name="settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $o[ $key ] ); ?>" />
				</div>
			<?php endforeach; ?>

			<h3><?php esc_html_e( 'Clean up the page head', 'scanvexa-seo' ); ?></h3>
			<?php
			$this->checkbox( $o, 'clean_generator', __( 'Remove the WordPress version (generator) tag', 'scanvexa-seo' ) );
			$this->checkbox( $o, 'clean_wlw_rsd', __( 'Remove Windows Live Writer and RSD links', 'scanvexa-seo' ) );
			$this->checkbox( $o, 'clean_shortlink', __( 'Remove the shortlink tag and header', 'scanvexa-seo' ) );
			$this->checkbox( $o, 'clean_feed_links', __( 'Remove RSS feed links from the head', 'scanvexa-seo' ) );
			$this->checkbox( $o, 'clean_rest_link', __( 'Remove the REST API link tag and header', 'scanvexa-seo' ) );
			?>

			<h3><?php esc_html_e( 'RSS feed', 'scanvexa-seo' ); ?></h3>
			<p class="scvx-field__help"><?php esc_html_e( 'Text added before / after each post in your feeds. Variables: %title%, %1$sitename%, %author%, %postlink%, %2$bloglink%.', 'scanvexa-seo' ); ?></p>
			<div class="scvx-field">
				<label for="scvx-rss-before"><?php esc_html_e( 'Before each post', 'scanvexa-seo' ); ?></label>
				<textarea id="scvx-rss-before" class="large-text" rows="2" name="settings[rss_before]"><?php echo esc_textarea( (string) $o['rss_before'] ); ?></textarea>
				<label for="scvx-rss-after"><?php esc_html_e( 'After each post', 'scanvexa-seo' ); ?></label>
				<textarea id="scvx-rss-after" class="large-text" rows="2" name="settings[rss_after]"><?php echo esc_textarea( (string) $o['rss_after'] ); ?></textarea>
			</div>

			<h3><?php esc_html_e( 'Images', 'scanvexa-seo' ); ?></h3>
			<?php $this->checkbox( $o, 'auto_alt', __( 'Add ALT text automatically to images that have none', 'scanvexa-seo' ) ); ?>
			<div class="scvx-field">
				<label for="scvx-alt-pattern"><?php esc_html_e( 'ALT text pattern', 'scanvexa-seo' ); ?></label>
				<input type="text" id="scvx-alt-pattern" class="regular-text" name="settings[alt_pattern]" value="<?php echo esc_attr( (string) $o['alt_pattern'] ); ?>" />
				<p class="scvx-field__help"><?php esc_html_e( 'Variables: %1$filename%, %title% (page title), %2$sitename%. Images with an empty alt="" in post content are left alone (they mark decorative images).', 'scanvexa-seo' ); ?></p>
			</div>

			<h3><?php esc_html_e( 'External links', 'scanvexa-seo' ); ?></h3>
			<?php
			$this->checkbox( $o, 'external_nofollow', __( 'Add rel="nofollow" to external links in post content', 'scanvexa-seo' ) );
			$this->checkbox( $o, 'external_new_tab', __( 'Open external links in a new tab (adds rel="noopener")', 'scanvexa-seo' ) );
			?>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
