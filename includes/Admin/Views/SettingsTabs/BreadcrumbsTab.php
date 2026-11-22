<?php
/**
 * "Breadcrumbs" settings tab: global defaults for the [scvx_breadcrumbs]
 * shortcode (shortcode attributes override them).
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BreadcrumbsTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	public function render(): void {
		$bc         = $this->values['breadcrumbs'];
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'], $post_types['page'] );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="breadcrumbs" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<p class="scvx-field__help">
				<?php
				printf(
					/* translators: %s: shortcode */
					esc_html__( 'Defaults for the %s shortcode. Attributes set on the shortcode itself (separator, max_depth, home_label, taxonomy) override these.', 'scanvexa-seo' ),
					'<code>[scvx_breadcrumbs]</code>'
				);
				?>
			</p>

			<div class="scvx-field">
				<label for="scvx-bc-separator"><?php esc_html_e( 'Separator', 'scanvexa-seo' ); ?></label>
				<input type="text" id="scvx-bc-separator" name="settings[separator]" maxlength="10" size="6" value="<?php echo esc_attr( (string) ( $bc['separator'] ?? '›' ) ); ?>" />
				<p class="scvx-field__help"><?php esc_html_e( 'Shown between crumbs only, never after the last one.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field">
				<label for="scvx-bc-home"><?php esc_html_e( 'Home label', 'scanvexa-seo' ); ?></label>
				<input type="text" id="scvx-bc-home" name="settings[home_label]" maxlength="60" value="<?php echo esc_attr( (string) ( $bc['home_label'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Home', 'scanvexa-seo' ); ?>" />
			</div>

			<div class="scvx-field">
				<label for="scvx-bc-depth"><?php esc_html_e( 'Maximum depth', 'scanvexa-seo' ); ?></label>
				<input type="number" id="scvx-bc-depth" name="settings[max_depth]" min="0" max="20" value="<?php echo esc_attr( (string) (int) ( $bc['max_depth'] ?? 0 ) ); ?>" />
				<p class="scvx-field__help"><?php esc_html_e( 'Maximum number of crumbs including Home and the current page (0 = no limit). The oldest middle crumbs are dropped first.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field">
				<span class="scvx-field__label"><?php esc_html_e( 'Taxonomy crumb per post type', 'scanvexa-seo' ); ?></span>
				<?php foreach ( $post_types as $post_type ) : ?>
					<?php
					$taxonomies = get_object_taxonomies( $post_type->name, 'objects' );
					$taxonomies = array_filter(
						$taxonomies,
						static fn( $taxonomy ) => ! empty( $taxonomy->public )
					);
					if ( empty( $taxonomies ) ) {
						continue;
					}
					$current = (string) ( $bc['taxonomies'][ $post_type->name ] ?? '' );
					?>
					<p>
						<label for="scvx-bc-tax-<?php echo esc_attr( $post_type->name ); ?>"><?php echo esc_html( $post_type->labels->name ); ?></label>
						<select id="scvx-bc-tax-<?php echo esc_attr( $post_type->name ); ?>" name="settings[taxonomies][<?php echo esc_attr( $post_type->name ); ?>]">
							<option value=""><?php esc_html_e( 'Default', 'scanvexa-seo' ); ?></option>
							<?php foreach ( $taxonomies as $taxonomy ) : ?>
								<option value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php selected( $current, $taxonomy->name ); ?>><?php echo esc_html( $taxonomy->labels->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php endforeach; ?>
				<p class="scvx-field__help"><?php esc_html_e( 'Default keeps the built-in behavior (first category for posts, the archive link for other types). A chosen taxonomy uses the post\'s primary term (Yoast SEO / Rank Math) when set, otherwise its first assigned term; with no term it falls back to the default.', 'scanvexa-seo' ); ?></p>
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
