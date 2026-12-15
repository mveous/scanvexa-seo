<?php
/**
 * Bulk editor: change SEO titles and meta descriptions for many posts on one screen.
 *
 * @package Scvx\Modules\BulkEditor
 */

namespace Scvx\Modules\BulkEditor;

use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BulkEditorModule implements Registrable {

	public const PAGE     = 'scanvexa-seo-bulk-editor';
	private const NONCE    = 'scvx_bulk_editor';
	private const PER_PAGE = 20;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_post_scvx_bulk_editor_save', array( $this, 'save' ) );
	}

	public function menu(): void {
		add_submenu_page( 'scanvexa-seo', __( 'Bulk editor', 'scanvexa-seo' ), __( 'Bulk editor', 'scanvexa-seo' ), $this->capability(), self::PAGE, array( $this, 'render' ) );
	}

	private function capability(): string {
		$capabilities = Plugin::instance()->get( 'capabilities' );

		return $capabilities ? $capabilities->capability_for( 'edit_seo_meta' ) : 'edit_posts';
	}

	/**
	 * @return array<string,string> name => label
	 */
	private function post_types(): array {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name && current_user_can( $type->cap->edit_posts ) ) {
				$out[ $type->name ] = $type->labels->name;
			}
		}

		return $out;
	}

	public function render(): void {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'scanvexa-seo' ) );
		}

		$types = $this->post_types();
		$type  = isset( $_GET['content_type'] ) ? sanitize_key( wp_unslash( $_GET['content_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type  = isset( $types[ $type ] ) ? $type : (string) array_key_first( $types );
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$saved = isset( $_GET['saved'] ) ? absint( $_GET['saved'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$query = new \WP_Query(
			array(
				'post_type'      => $type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => self::PER_PAGE,
				'paged'          => $paged,
				'orderby'        => 'modified',
				'perm'           => 'editable',
			)
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bulk editor', 'scanvexa-seo' ); ?></h1>
			<p><?php esc_html_e( 'Edit SEO titles and meta descriptions for many pages at once. Leave a field empty to use the automatic value. Only fields you change are saved.', 'scanvexa-seo' ); ?></p>

			<?php if ( null !== $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( /* translators: %d: number of posts */ _n( '%d page updated.', '%d pages updated.', $saved, 'scanvexa-seo' ), $saved ) ); ?></p></div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Content type', 'scanvexa-seo' ); ?>">
				<?php foreach ( $types as $name => $label ) : ?>
					<a class="nav-tab <?php echo $name === $type ? 'nav-tab-active' : ''; ?>" <?php echo $name === $type ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&content_type=' . $name ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( ! $query->posts ) : ?>
				<p><?php esc_html_e( 'Nothing to edit here yet.', 'scanvexa-seo' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="scvx_bulk_editor_save" />
					<input type="hidden" name="content_type" value="<?php echo esc_attr( $type ); ?>" />
					<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $paged ); ?>" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<table class="widefat striped" style="margin-block:12px">
						<thead><tr>
							<th scope="col" style="width:24%"><?php esc_html_e( 'Page', 'scanvexa-seo' ); ?></th>
							<th scope="col" style="width:32%"><?php esc_html_e( 'SEO title', 'scanvexa-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Meta description', 'scanvexa-seo' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $query->posts as $post ) : ?>
							<?php $name = wp_strip_all_tags( get_the_title( $post ) ); ?>
							<tr>
								<td><a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( $name ); ?></a></td>
								<td><input type="text" class="widefat" name="seo[<?php echo (int) $post->ID; ?>][title]" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_scvx_title', true ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: page name */ __( 'SEO title for %s', 'scanvexa-seo' ), $name ) ); ?>" /></td>
								<td><textarea class="widefat" rows="2" name="seo[<?php echo (int) $post->ID; ?>][description]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: page name */ __( 'Meta description for %s', 'scanvexa-seo' ), $name ) ); ?>"><?php echo esc_textarea( (string) get_post_meta( $post->ID, '_scvx_description', true ) ); ?></textarea></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Save changes', 'scanvexa-seo' ) ); ?>
				</form>
				<p>
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
								'total'   => (int) $query->max_num_pages,
							)
						)
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function save(): void {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE );

		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		$rows       = isset( $_POST['seo'] ) && is_array( $_POST['seo'] ) ? wp_unslash( $_POST['seo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized by MetaRepository.
		$saved      = 0;

		foreach ( array_slice( $rows, 0, self::PER_PAGE, true ) as $post_id => $row ) {
			$post_id = absint( $post_id );
			if ( ! $repository || ! is_array( $row ) || ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}

			$changes = array();
			foreach ( array( 'title' => 'sanitize_text_field', 'description' => 'sanitize_textarea_field' ) as $field => $clean ) {
				if ( isset( $row[ $field ] ) && $clean( (string) $row[ $field ] ) !== (string) $repository->get( $post_id, $field ) ) {
					$changes[ $field ] = (string) $row[ $field ];
				}
			}
			if ( $changes ) {
				$repository->update( $post_id, $changes );
				++$saved;
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => self::PAGE,
					'content_type' => sanitize_key( wp_unslash( $_POST['content_type'] ?? 'post' ) ),
					'paged'        => max( 1, absint( $_POST['paged'] ?? 1 ) ),
					'saved'        => $saved,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
