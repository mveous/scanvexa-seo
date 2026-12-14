<?php
/**
 * "Tools" settings tab: robots.txt editor, IndexNow, import from other SEO
 * plugins, and settings export / import.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;
use Scvx\Tools\Importer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ToolsTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	public function render(): void {
		$tools       = $this->values['tools'];
		$robots_file = file_exists( ABSPATH . 'robots.txt' );
		$action_url  = admin_url( 'admin-post.php' );
		?>
		<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="tools" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<h3><?php esc_html_e( 'robots.txt editor', 'scanvexa-seo' ); ?></h3>
			<?php if ( $robots_file ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'A physical robots.txt file exists in your site root. The web server serves it directly, so the rules below have no effect until you delete or rename that file.', 'scanvexa-seo' ); ?></p></div>
			<?php endif; ?>
			<div class="scvx-field scvx-field--checkbox"><label><input type="checkbox" name="settings[robots_txt_enabled]" value="1" <?php checked( ! empty( $tools['robots_txt_enabled'] ) ); ?> /> <?php esc_html_e( 'Use the rules below instead of the WordPress default', 'scanvexa-seo' ); ?></label></div>
			<textarea class="large-text code" rows="8" name="settings[robots_txt]" placeholder="User-agent: *&#10;Disallow: /wp-admin/&#10;Allow: /wp-admin/admin-ajax.php"><?php echo esc_textarea( (string) $tools['robots_txt'] ); ?></textarea>
			<p class="scvx-field__help"><?php esc_html_e( 'Your sitemap line is added automatically. Blocking AI crawlers here is reflected in the AI-search readiness check.', 'scanvexa-seo' ); ?></p>

			<?php if ( \Scvx\Core\Plugin::premium() ) : ?>
			<h3><?php esc_html_e( 'IndexNow', 'scanvexa-seo' ); ?></h3>
			<div class="scvx-field scvx-field--checkbox"><label><input type="checkbox" name="settings[indexnow_enabled]" value="1" <?php checked( ! empty( $tools['indexnow_enabled'] ) ); ?> /> <?php esc_html_e( 'Notify search engines (Bing, Yandex and others) when a public page is published, updated or removed', 'scanvexa-seo' ); ?></label></div>
			<p class="scvx-field__help"><?php esc_html_e( 'Sends only the page URL and your IndexNow key to api.indexnow.org, never page content. Noindex and password-protected pages are not submitted. Each request appears in the Data sharing log.', 'scanvexa-seo' ); ?></p>
			<?php if ( ! empty( $tools['indexnow_enabled'] ) && ! empty( $tools['indexnow_key'] ) ) : ?>
				<p class="scvx-field__help"><?php esc_html_e( 'Key file:', 'scanvexa-seo' ); ?> <code><?php echo esc_html( home_url( '/' . $tools['indexnow_key'] . '.txt' ) ); ?></code></p>
			<?php endif; ?>
			<?php endif; ?>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>

		<h3><?php esc_html_e( 'Import from another SEO plugin', 'scanvexa-seo' ); ?></h3>
		<p class="scvx-field__help"><?php esc_html_e( 'Copies titles, descriptions, canonical URLs, noindex/nofollow, focus keywords and social fields. The other plugin\'s data is not changed or deleted. Fields you already filled in here are kept unless you tick "overwrite".', 'scanvexa-seo' ); ?></p>
		<?php foreach ( Importer::labels() as $source => $label ) : ?>
			<?php
			$count  = Importer::count_posts( $source );
			$cursor = (int) get_transient( 'scvx_import_cursor_' . $source );
			?>
			<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="margin-bottom:1em">
				<input type="hidden" name="action" value="scvx_import_from_plugin" />
				<input type="hidden" name="source" value="<?php echo esc_attr( $source ); ?>" />
				<input type="hidden" name="after" value="<?php echo esc_attr( (string) $cursor ); ?>" />
				<?php wp_nonce_field( 'scvx_settings' ); ?>
				<strong><?php echo esc_html( $label ); ?></strong>
				<?php
				/* translators: %d: number of posts with data from the other plugin */
				echo esc_html( sprintf( _n( '— %d post has data', '— %d posts have data', $count, 'scanvexa-seo' ), $count ) );
				?>
				<label><input type="checkbox" name="overwrite" value="1" /> <?php esc_html_e( 'overwrite existing', 'scanvexa-seo' ); ?></label>
				<button type="submit" class="scvx-button" <?php disabled( 0 === $count ); ?>>
					<?php echo esc_html( $cursor > 0 ? __( 'Continue import', 'scanvexa-seo' ) : __( 'Import', 'scanvexa-seo' ) ); ?>
				</button>
			</form>
		<?php endforeach; ?>

		<h3><?php esc_html_e( 'Export / import settings', 'scanvexa-seo' ); ?></h3>
		<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="margin-bottom:1em">
			<input type="hidden" name="action" value="scvx_export_settings" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
			<button type="submit" class="scvx-button"><?php esc_html_e( 'Download settings (JSON)', 'scanvexa-seo' ); ?></button>
			<span class="scvx-field__help"><?php esc_html_e( 'API keys and AI provider choices are never included.', 'scanvexa-seo' ); ?></span>
		</form>
		<form method="post" action="<?php echo esc_url( $action_url ); ?>">
			<input type="hidden" name="action" value="scvx_import_settings" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
			<textarea class="large-text code" rows="5" name="import_json" placeholder="<?php esc_attr_e( 'Paste an exported settings file here', 'scanvexa-seo' ); ?>"></textarea>
			<button type="submit" class="scvx-button"><?php esc_html_e( 'Import settings', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
