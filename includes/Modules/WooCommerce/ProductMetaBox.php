<?php
/**
 * Product edit screen helper: search snippet preview, SEO checklist and a
 * per-product "keep out of the sitemap" switch.
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

use Scvx\Admin\Settings;
use Scvx\SEO\Templates\Variables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ProductMetaBox {

	private const NONCE = 'scvx_wc_product_box';

	public function register(): void {
		add_action( 'add_meta_boxes_product', array( $this, 'add' ) );
		add_action( 'save_post_product', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function add(): void {
		add_meta_box( 'scvx-wc-seo', __( 'Product SEO check', 'scanvexa-seo' ), array( $this, 'render' ), 'product', 'side', 'default' );
	}

	public function enqueue( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
			return;
		}

		$dir = SCVX_DIR . 'admin/modules/woocommerce/';
		wp_enqueue_style( 'scvx-wc-box', SCVX_URL . 'admin/modules/woocommerce/product-box.css', array(), (string) filemtime( $dir . 'product-box.css' ) );
		wp_enqueue_script( 'scvx-wc-box', SCVX_URL . 'admin/modules/woocommerce/product-box.js', array(), (string) filemtime( $dir . 'product-box.js' ), true );
	}

	public function render( \WP_Post $post ): void {
		$product = wc_get_product( $post->ID );
		$o       = Options::get();

		$custom_title = (string) get_post_meta( $post->ID, '_scvx_title', true );
		$custom_desc  = (string) get_post_meta( $post->ID, '_scvx_description', true );
		$focus        = (string) get_post_meta( $post->ID, '_scvx_focus_keyword', true );

		$settings  = get_option( Settings::OPTION, array() );
		$sep       = (string) ( $settings['seo']['title_separator'] ?? '-' );
		$vars      = array(
			'title'       => wp_strip_all_tags( get_the_title( $post ) ),
			'sitename'    => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
			'tagline'     => wp_strip_all_tags( (string) get_bloginfo( 'description' ) ),
			'sep'         => $sep,
			'currentyear' => gmdate( 'Y' ),
		);
		$store     = $product ? ProductData::variables( $product ) : array();
		$core_vars = $vars;

		$title_tpl = '' !== $custom_title ? $custom_title : ( '' !== (string) $o['product_title'] ? (string) $o['product_title'] : '%title% %sep% %sitename%' );
		$title     = Variables::replace( TemplateRenderer::replace( $title_tpl, $store ), $core_vars );

		$desc = $custom_desc;
		if ( '' === $desc && '' !== (string) $o['product_description'] ) {
			$desc = Variables::replace( TemplateRenderer::replace( (string) $o['product_description'], $store ), $core_vars );
		}
		if ( '' === $desc ) {
			$desc = wp_trim_words( wp_strip_all_tags( '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content ), 30, '…' );
		}
		$desc = wp_strip_all_tags( $desc );

		$image_id = $product ? (int) $product->get_image_id() : 0;
		$rows     = Checklist::evaluate(
			array(
				'focus_keyword' => $focus,
				'description'   => $desc,
				'has_image'     => $image_id > 0,
				'image_alt'     => $image_id > 0 && '' !== trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ),
				'has_sku'       => $product && '' !== (string) $product->get_sku(),
				'has_gtin'      => $product && '' !== ProductData::gtin( $product ),
				'review_count'  => $product ? (int) $product->get_review_count() : 0,
			)
		);

		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		?>
		<div class="scvx-wc-box" data-title-template="<?php echo esc_attr( $title_tpl ); ?>">
			<p class="scvx-wc-box__label"><?php esc_html_e( 'Search result preview', 'scanvexa-seo' ); ?></p>
			<div class="scvx-wc-snippet">
				<div class="scvx-wc-snippet__url"><?php echo esc_html( preg_replace( '#^https?://#', '', (string) get_permalink( $post ) ) ); ?></div>
				<div class="scvx-wc-snippet__title" id="scvx-wc-snippet-title"><?php echo esc_html( $title ); ?></div>
				<div class="scvx-wc-snippet__desc" id="scvx-wc-snippet-desc"><?php echo esc_html( $desc ); ?></div>
			</div>
			<p class="scvx-wc-box__hint"><?php esc_html_e( 'Edit the title and description in the Scanvexa SEO panel for this product. Titles over 60 or descriptions over 160 characters may be cut off.', 'scanvexa-seo' ); ?></p>

			<ul class="scvx-wc-check">
				<?php foreach ( $rows as $row ) : ?>
					<li class="<?php echo $row['ok'] ? 'is-ok' : 'is-bad'; ?>">
						<span class="scvx-wc-check__mark" aria-hidden="true"><?php echo $row['ok'] ? '&#10003;' : '&#10007;'; ?></span>
						<span class="screen-reader-text"><?php echo $row['ok'] ? esc_html__( 'Passed:', 'scanvexa-seo' ) : esc_html__( 'To do:', 'scanvexa-seo' ); ?></span>
						<?php echo esc_html( $row['label'] ); ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<label class="scvx-wc-box__exclude">
				<input type="checkbox" name="scvx_wc_exclude_sitemap" value="1" <?php checked( '1', (string) get_post_meta( $post->ID, StoreSeo::EXCLUDE_META, true ) ); ?> />
				<?php esc_html_e( 'Keep this product out of the sitemap', 'scanvexa-seo' ); ?>
			</label>
		</div>
		<?php
	}

	public function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['scvx_wc_exclude_sitemap'] ) ) {
			update_post_meta( $post_id, StoreSeo::EXCLUDE_META, '1' );
		} else {
			delete_post_meta( $post_id, StoreSeo::EXCLUDE_META );
		}
	}
}
