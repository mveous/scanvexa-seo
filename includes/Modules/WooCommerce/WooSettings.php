<?php
/**
 * "WooCommerce" settings tab and its save handler.
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WooSettings {

	private const TAB = 'woocommerce';

	public function register(): void {
		add_filter( 'scvx/settings_tabs', array( $this, 'add_tab' ) );
		add_action( 'admin_post_scvx_save_woocommerce', array( $this, 'handle_save' ) );
	}

	/**
	 * @param mixed $tabs
	 * @return array<string,mixed>
	 */
	public function add_tab( $tabs ): array {
		$tabs              = is_array( $tabs ) ? $tabs : array();
		$tabs[ self::TAB ] = array(
			'label'  => __( 'WooCommerce', 'scanvexa-seo' ),
			'icon'   => 'cart',
			'desc'   => __( 'Product structured data, store titles, indexing rules and sitemap choices for your shop.', 'scanvexa-seo' ),
			'render' => array( $this, 'render' ),
		);

		return $tabs;
	}

	private function checkbox( string $name, bool $on, string $label, string $help = '' ): void {
		?>
		<div class="scvx-field scvx-field--checkbox">
			<label><input type="checkbox" name="woo[<?php echo esc_attr( $name ); ?>]" value="1" <?php checked( $on ); ?> /> <?php echo esc_html( $label ); ?></label>
			<?php if ( '' !== $help ) : ?>
				<p class="scvx-field__help"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function text( string $name, string $value, string $label ): void {
		$id = 'scvx-woo-' . $name;
		?>
		<div class="scvx-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>" name="woo[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $value ); ?>" class="large-text" />
		</div>
		<?php
	}

	public function render(): void {
		$o = Options::get();
		?>
		<div class="scvx-extras">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
				<input type="hidden" name="action" value="scvx_save_woocommerce" />
				<?php wp_nonce_field( 'scvx_settings' ); ?>

				<section class="scvx-card">
					<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Product structured data', 'scanvexa-seo' ); ?></h3></div>
					<?php
					$this->checkbox( 'schema_enabled', (bool) $o['schema_enabled'], __( 'Add product schema (name, price, stock, brand, GTIN, images) to product pages', 'scanvexa-seo' ) );
					$this->checkbox( 'replace_woo_schema', (bool) $o['replace_woo_schema'], __( 'Turn off WooCommerce\'s own product markup so it is not repeated', 'scanvexa-seo' ), __( 'Recommended. Only applies while product schema above is on.', 'scanvexa-seo' ) );
					$this->checkbox( 'reviews_in_schema', (bool) $o['reviews_in_schema'], __( 'Include real customer reviews and the average rating', 'scanvexa-seo' ), __( 'Ratings are only ever taken from approved WooCommerce reviews; nothing is made up.', 'scanvexa-seo' ) );
					$this->checkbox( 'og_enabled', (bool) $o['og_enabled'], __( 'Add price and availability tags for social sharing', 'scanvexa-seo' ) );
					?>
				</section>

				<section class="scvx-card">
					<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Titles and descriptions', 'scanvexa-seo' ); ?></h3></div>
					<p class="scvx-field__help">
						<?php
						$names = array();
						foreach ( TemplateRenderer::documented() as $var => $desc ) {
							$names[] = '%' . $var . '% (' . $desc . ')';
						}
						echo esc_html( __( 'Leave a field empty to keep the default. A title or description written on a product itself always wins. Store variables:', 'scanvexa-seo' ) . ' ' . implode( ', ', $names ) . '. ' . __( 'The usual %title%, %sitename%, %sep% and %term% variables also work.', 'scanvexa-seo' ) );
						?>
					</p>
					<?php
					$this->text( 'product_title', (string) $o['product_title'], __( 'Product title', 'scanvexa-seo' ) );
					$this->text( 'product_description', (string) $o['product_description'], __( 'Product description', 'scanvexa-seo' ) );
					$this->text( 'category_title', (string) $o['category_title'], __( 'Product category title', 'scanvexa-seo' ) );
					$this->text( 'category_description', (string) $o['category_description'], __( 'Product category description', 'scanvexa-seo' ) );
					$this->text( 'shop_title', (string) $o['shop_title'], __( 'Shop page title', 'scanvexa-seo' ) );
					$this->text( 'shop_description', (string) $o['shop_description'], __( 'Shop page description', 'scanvexa-seo' ) );
					?>
				</section>

				<section class="scvx-card">
					<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Indexing and sitemap', 'scanvexa-seo' ); ?></h3></div>
					<?php
					$this->checkbox( 'noindex_utility', (bool) $o['noindex_utility'], __( 'Hide the cart, checkout and account pages from search engines', 'scanvexa-seo' ), __( 'They are also left out of the page sitemap.', 'scanvexa-seo' ) );
					$this->checkbox( 'noindex_tags', (bool) $o['noindex_tags'], __( 'Hide product tag archives from search engines', 'scanvexa-seo' ) );
					$this->checkbox( 'sitemap_hide_catalog_hidden', (bool) $o['sitemap_hide_catalog_hidden'], __( 'Leave products hidden from the catalog out of the sitemap', 'scanvexa-seo' ) );
					?>
					<div class="scvx-field">
						<label for="scvx-woo-stock"><?php esc_html_e( 'Out-of-stock products', 'scanvexa-seo' ); ?></label>
						<select id="scvx-woo-stock" name="woo[stock_policy]">
							<option value="keep" <?php selected( $o['stock_policy'], 'keep' ); ?>><?php esc_html_e( 'Keep indexed and in the sitemap', 'scanvexa-seo' ); ?></option>
							<option value="sitemap" <?php selected( $o['stock_policy'], 'sitemap' ); ?>><?php esc_html_e( 'Keep indexed, but remove from the sitemap', 'scanvexa-seo' ); ?></option>
							<option value="noindex" <?php selected( $o['stock_policy'], 'noindex' ); ?>><?php esc_html_e( 'Hide from search engines and the sitemap', 'scanvexa-seo' ); ?></option>
						</select>
						<p class="scvx-field__help"><?php esc_html_e( 'Individual products can also be kept out of the sitemap from the product edit screen.', 'scanvexa-seo' ); ?></p>
					</div>
				</section>

				<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
			</form>
		</div>
		<?php
	}

	public function handle_save(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'scvx_settings' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$caps = Plugin::instance()->get( 'capabilities' );
		if ( ! $caps || ! $caps->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$raw = isset( $_POST['woo'] ) && is_array( $_POST['woo'] ) ? wp_unslash( $_POST['woo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- whitelisted and sanitized in Options::sanitize().

		Options::save( $raw );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => Menu::SETTINGS_SLUG,
					'tab'    => self::TAB,
					'status' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
