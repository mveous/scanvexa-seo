<?php
/**
 * "Search appearance" settings tab: title/description templates for every
 * kind of page, noindex per post type / taxonomy, and archive redirects.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;
use Scvx\SEO\Templates\Variables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TitlesTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	private function pair( string $title_name, string $description_name, string $label, string $title, string $description, string $placeholder_title = '' ): void {
		?>
		<div class="scvx-field">
			<strong><?php echo esc_html( $label ); ?></strong><br />
			<label><?php esc_html_e( 'Title template', 'scanvexa-seo' ); ?>
				<input type="text" class="large-text" name="<?php echo esc_attr( $title_name ); ?>" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $placeholder_title ); ?>" />
			</label><br />
			<label><?php esc_html_e( 'Description template', 'scanvexa-seo' ); ?>
				<input type="text" class="large-text" name="<?php echo esc_attr( $description_name ); ?>" value="<?php echo esc_attr( $description ); ?>" />
			</label>
		</div>
		<?php
	}

	public function render(): void {
		$t          = $this->values['titles'];
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="titles" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<p class="scvx-field__help">
				<?php esc_html_e( 'Templates control the title and meta description for each kind of page. Leave a field empty to keep the current behavior. A title or description set on an individual post always wins. Variables:', 'scanvexa-seo' ); ?>
				<?php foreach ( Variables::documented() as $name => $description ) : ?>
					<code title="<?php echo esc_attr( $description ); ?>">%<?php echo esc_html( $name ); ?>%</code>
				<?php endforeach; ?>
			</p>

			<h3><?php esc_html_e( 'Content types', 'scanvexa-seo' ); ?></h3>
			<?php foreach ( $post_types as $type ) : ?>
				<?php $this->pair( 'settings[post_types][' . $type->name . '][title]', 'settings[post_types][' . $type->name . '][description]', $type->labels->name, (string) ( $t['post_types'][ $type->name ]['title'] ?? '' ), (string) ( $t['post_types'][ $type->name ]['description'] ?? '' ), '%title% %sep% %sitename%' ); ?>
				<label class="scvx-checkbox-inline">
					<input type="checkbox" name="settings[noindex_post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $t['noindex_post_types'], true ) ); ?> />
					<?php
					/* translators: %s: post type name */
					echo esc_html( sprintf( __( 'Noindex all %s (also left out of the sitemap)', 'scanvexa-seo' ), $type->labels->name ) );
					?>
				</label>
			<?php endforeach; ?>

			<h3><?php esc_html_e( 'Taxonomies', 'scanvexa-seo' ); ?></h3>
			<?php foreach ( $taxonomies as $taxonomy ) : ?>
				<?php $this->pair( 'settings[taxonomies][' . $taxonomy->name . '][title]', 'settings[taxonomies][' . $taxonomy->name . '][description]', $taxonomy->labels->name, (string) ( $t['taxonomies'][ $taxonomy->name ]['title'] ?? '' ), (string) ( $t['taxonomies'][ $taxonomy->name ]['description'] ?? '' ) ); ?>
				<label class="scvx-checkbox-inline">
					<input type="checkbox" name="settings[noindex_taxonomies][]" value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php checked( in_array( $taxonomy->name, (array) $t['noindex_taxonomies'], true ) ); ?> />
					<?php
					/* translators: %s: taxonomy name */
					echo esc_html( sprintf( __( 'Noindex %s archives', 'scanvexa-seo' ), $taxonomy->labels->name ) );
					?>
				</label>
			<?php endforeach; ?>

			<h3><?php esc_html_e( 'Other pages', 'scanvexa-seo' ); ?></h3>
			<?php
			$this->pair( 'settings[home_title]', 'settings[home_description]', __( 'Blog home / front page (posts)', 'scanvexa-seo' ), (string) $t['home_title'], (string) $t['home_description'] );
			$this->pair( 'settings[author_title]', 'settings[author_description]', __( 'Author archives', 'scanvexa-seo' ), (string) $t['author_title'], (string) $t['author_description'] );
			$this->pair( 'settings[date_title]', 'settings[date_description]', __( 'Date archives', 'scanvexa-seo' ), (string) $t['date_title'], (string) $t['date_description'] );
			$this->pair( 'settings[search_title]', 'settings[search_description]', __( 'Search results', 'scanvexa-seo' ), (string) $t['search_title'], (string) $t['search_description'] );
			$this->pair( 'settings[not_found_title]', 'settings[not_found_description]', __( '404 page', 'scanvexa-seo' ), (string) $t['not_found_title'], (string) $t['not_found_description'] );
			$this->pair( 'settings[pt_archive_title]', 'settings[pt_archive_description]', __( 'Post type archives', 'scanvexa-seo' ), (string) $t['pt_archive_title'], (string) $t['pt_archive_description'] );
			?>

			<h3><?php esc_html_e( 'Archive clean-up', 'scanvexa-seo' ); ?></h3>
			<div class="scvx-field scvx-field--checkbox">
				<label><input type="checkbox" name="settings[disable_date_archives]" value="1" <?php checked( ! empty( $t['disable_date_archives'] ) ); ?> /> <?php esc_html_e( 'Redirect date archives to the home page (301)', 'scanvexa-seo' ); ?></label>
				<label><input type="checkbox" name="settings[disable_author_archives]" value="1" <?php checked( ! empty( $t['disable_author_archives'] ) ); ?> /> <?php esc_html_e( 'Redirect author archives to the home page (301) — useful on single-author sites', 'scanvexa-seo' ); ?></label>
				<label><input type="checkbox" name="settings[redirect_attachments]" value="1" <?php checked( ! empty( $t['redirect_attachments'] ) ); ?> /> <?php esc_html_e( 'Redirect attachment pages to their parent post (301)', 'scanvexa-seo' ); ?></label>
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
