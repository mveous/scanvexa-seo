<?php
/**
 * Classic site output settings: crawler rules, verification, head cleanup, feeds, and external links.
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
		$o           = $this->values['output'];
		$tools       = $this->values['tools'];
		$robots_file = file_exists( ABSPATH . 'robots.txt' );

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

			</div>

			<h3><?php esc_html_e( 'External links', 'scanvexa-seo' ); ?></h3>
			<?php
			$this->checkbox( $o, 'external_nofollow', __( 'Add rel="nofollow" to external links in post content', 'scanvexa-seo' ) );
			$this->checkbox( $o, 'external_new_tab', __( 'Open external links in a new tab (adds rel="noopener")', 'scanvexa-seo' ) );
			?>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="tools" />
			<input type="hidden" name="settings_part" value="robots_txt" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
			<h3><?php esc_html_e( 'robots.txt editor', 'scanvexa-seo' ); ?></h3>
			<?php if ( $robots_file ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'A physical robots.txt file exists in your site root. The web server serves it directly, so the rules below have no effect until you delete or rename that file.', 'scanvexa-seo' ); ?></p></div>
			<?php endif; ?>
			<div class="scvx-field scvx-field--checkbox"><label><input type="checkbox" name="settings[robots_txt_enabled]" value="1" <?php checked( ! empty( $tools['robots_txt_enabled'] ) ); ?> /> <?php esc_html_e( 'Use the rules below instead of the WordPress default', 'scanvexa-seo' ); ?></label></div>
			<textarea class="large-text code" rows="8" name="settings[robots_txt]" placeholder="User-agent: *&#10;Disallow: /wp-admin/&#10;Allow: /wp-admin/admin-ajax.php"><?php echo esc_textarea( (string) $tools['robots_txt'] ); ?></textarea>
			<p class="scvx-field__help"><?php esc_html_e( 'Your XML sitemap link is added automatically when the sitemap is enabled.', 'scanvexa-seo' ); ?></p>
			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save robots.txt rules', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
