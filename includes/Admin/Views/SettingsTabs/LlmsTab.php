<?php
/**
 * "llms.txt" settings tab.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;
use Scvx\LlmsTxt\LlmsTxtGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LlmsTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values, private ?LlmsTxtGenerator $generator ) {}

	public function render(): void {
		$llms       = $this->values['llms'];
		$selected   = (array) ( $llms['post_types'] ?? array() );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );
		$status = $this->generator ? $this->generator->status() : null;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="llms" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<p class="scvx-field__help">
				<?php esc_html_e( 'llms.txt gives AI assistants a Markdown index of your site (llmstxt.org). Only published, public, non-password-protected, indexable content is listed.', 'scanvexa-seo' ); ?>
			</p>

			<?php if ( $status && $status['conflict'] ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( $status['conflict']['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[enabled]" value="1" <?php checked( ! empty( $llms['enabled'] ) ); ?> />
					<?php esc_html_e( 'Enable llms.txt', 'scanvexa-seo' ); ?>
				</label>
			</div>

			<?php if ( $status && $status['enabled'] && ! $status['conflict'] ) : ?>
				<?php if ( ! empty( $status['errors'] ) ) : ?>
					<div class="notice notice-error inline">
						<p><?php esc_html_e( 'The generated file failed the llms.txt structure check and is not being served:', 'scanvexa-seo' ); ?></p>
						<ul>
							<?php foreach ( $status['errors'] as $error ) : ?>
								<li><?php echo esc_html( $error ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php elseif ( $status['empty'] ) : ?>
					<p class="scvx-field__help"><?php esc_html_e( 'No eligible content yet, so /llms.txt returns 404. Select at least one post type that has published, indexable content.', 'scanvexa-seo' ); ?></p>
				<?php else : ?>
					<p class="scvx-field__help">
						<?php
						printf(
							/* translators: %s: llms.txt URL */
							esc_html__( 'Serving %s (structure check passed).', 'scanvexa-seo' ),
							'<code>' . esc_html( $status['url'] ) . '</code>'
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>

			<div class="scvx-field">
				<span class="scvx-field__label"><?php esc_html_e( 'Post types to include', 'scanvexa-seo' ); ?></span>
				<?php foreach ( $post_types as $post_type ) : ?>
					<label class="scvx-checkbox-inline">
						<input type="checkbox" name="settings[post_types][]" value="<?php echo esc_attr( $post_type->name ); ?>"
							<?php checked( in_array( $post_type->name, $selected, true ) ); ?> />
						<?php echo esc_html( $post_type->labels->name ); ?>
					</label>
				<?php endforeach; ?>
			</div>

			<div class="scvx-field">
				<label for="scvx-llms-summary"><?php esc_html_e( 'Summary (optional)', 'scanvexa-seo' ); ?></label>
				<textarea id="scvx-llms-summary" name="settings[summary]" rows="2" class="large-text"><?php echo esc_textarea( (string) ( $llms['summary'] ?? '' ) ); ?></textarea>
				<p class="scvx-field__help"><?php esc_html_e( 'Shown as the blockquote under the title. Leave blank to use your site tagline.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field">
				<label for="scvx-llms-max"><?php esc_html_e( 'Maximum links per post type', 'scanvexa-seo' ); ?></label>
				<input type="number" id="scvx-llms-max" name="settings[max_links]" min="1" max="1000" value="<?php echo esc_attr( (string) (int) ( $llms['max_links'] ?? 200 ) ); ?>" />
			</div>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[include_full]" value="1" <?php checked( ! empty( $llms['include_full'] ) ); ?> />
					<?php esc_html_e( 'Also generate llms-full.txt (page text inline)', 'scanvexa-seo' ); ?>
				</label>
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
