<?php
/**
 * Bulk editor: change SEO titles and meta descriptions for many posts on one screen.
 *
 * @package Scvx\Modules\BulkEditor
 */

namespace Scvx\Modules\BulkEditor;

use Scvx\Admin\Views\HeaderPartial;
use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\SEO\Templates\SearchAppearance;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BulkEditorModule implements Registrable {

	public const PAGE      = 'scanvexa-seo-bulk-editor';
	private const NONCE    = 'scvx_bulk_editor';
	private const PER_PAGE = 10;
	private const PER_PAGE_OPTIONS = array( 10, 20, 50 );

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
	 * Address of this screen. Empty values are left out.
	 *
	 * @param array<string,mixed> $args
	 */
	private function url( array $args ): string {
		$args = array_filter( array_map( 'strval', $args ), 'strlen' );

		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php?page=' . self::PAGE ) );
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

		$types    = $this->post_types();
		$type     = isset( $_GET['content_type'] ) ? sanitize_key( wp_unslash( $_GET['content_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type     = isset( $types[ $type ] ) ? $type : (string) array_key_first( $types );
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = isset( $_GET['per_page'] ) ? absint( $_GET['per_page'] ) : self::PER_PAGE; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = in_array( $per_page, self::PER_PAGE_OPTIONS, true ) ? $per_page : self::PER_PAGE;
		$saved    = isset( $_GET['saved'] ) ? absint( $_GET['saved'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search   = isset( $_GET['s'] ) ? Text::sanitize_line( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only search, sanitized by Text.

		$base = array(
			'post_type'   => $type,
			'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'perm'        => 'editable',
		);
		if ( '' !== $search ) {
			$base['s']              = $search;
			$base['search_columns'] = array( 'post_title' );
		}

		$query = new \WP_Query(
			$base + array(
				'posts_per_page' => $per_page,
				'paged'          => $paged,
				'orderby'        => 'modified',
			)
		);

		$filtered = '' !== $search;
		$label    = $types[ $type ] ?? '';
		?>
		<div class="wrap scvx-react-wrap">
			<?php ( new HeaderPartial( 'bulk-editor', true ) )->render(); ?>
			<div class="scvx-page scvx-bulk-page"
				data-scvx-load-error="<?php esc_attr_e( 'Could not load this tab. Try again.', 'scanvexa-seo' ); ?>"
				data-scvx-discard="<?php esc_attr_e( 'Discard unsaved changes and switch content?', 'scanvexa-seo' ); ?>">
			<?php if ( null !== $saved ) : ?>
				<div class="notice notice-success inline is-dismissible"><p><?php echo esc_html( sprintf( /* translators: %d: number of posts */ _n( '%d page updated.', '%d pages updated.', $saved, 'scanvexa-seo' ), $saved ) ); ?></p></div>
			<?php endif; ?>

			<div class="scvx-card scvx-bulk scvx-bulk__toolbar">
				<header>
					<h1><?php esc_html_e( 'Bulk editor', 'scanvexa-seo' ); ?></h1>
					<p><?php esc_html_e( 'Edit SEO titles and descriptions for multiple pages.', 'scanvexa-seo' ); ?></p>
				</header>
				<form class="scvx-bulk__search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" role="search">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>" />
					<input type="hidden" name="content_type" value="<?php echo esc_attr( $type ); ?>" />
					<input type="hidden" name="per_page" value="<?php echo esc_attr( (string) $per_page ); ?>" />
					<label class="screen-reader-text" for="scvx-bulk-search"><?php esc_html_e( 'Search by page title', 'scanvexa-seo' ); ?></label>
					<input type="search" id="scvx-bulk-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by page title', 'scanvexa-seo' ); ?>" />
					<button type="submit" class="button button-primary scvx-bulk__search-btn">
						<span class="dashicons dashicons-search" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Search', 'scanvexa-seo' ); ?></span>
					</button>
					<?php if ( $filtered ) : ?>
						<a class="scvx-bulk__clear" href="<?php echo esc_url( $this->url( array( 'content_type' => $type, 'per_page' => $per_page ) ) ); ?>"><?php esc_html_e( 'Clear', 'scanvexa-seo' ); ?></a>
					<?php endif; ?>
				</form>
				<nav class="scvx-filter-tabs" aria-label="<?php esc_attr_e( 'Content type', 'scanvexa-seo' ); ?>">
					<?php foreach ( $types as $name => $type_label ) : ?>
						<a class="scvx-filter-tab" data-scvx-content-tab
							href="<?php echo esc_url( $this->url( array( 'content_type' => $name, 's' => $search, 'per_page' => $per_page ) ) ); ?>"
							<?php if ( $name === $type ) : ?>aria-current="page"<?php endif; ?>><?php echo esc_html( $type_label ); ?></a>
					<?php endforeach; ?>
				</nav>
			</div>

			<div class="scvx-card scvx-bulk scvx-bulk__results">
				<div class="scvx-bulk__loader" role="status" hidden>
					<span class="dashicons dashicons-update scvx-spin" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Loading content…', 'scanvexa-seo' ); ?></span>
				</div>
				<p class="scvx-bulk__load-status" role="status"></p>
				<div class="scvx-bulk__result-content">
			<?php if ( ! $query->posts ) : ?>
				<div class="scvx-bulk__empty">
					<?php if ( $filtered ) : ?>
						<p><strong><?php echo esc_html( sprintf( /* translators: %s: search words */ __( 'No pages match "%s".', 'scanvexa-seo' ), $search ) ); ?></strong></p>
						<p><a href="<?php echo esc_url( $this->url( array( 'content_type' => $type ) ) ); ?>"><?php esc_html_e( 'Clear search', 'scanvexa-seo' ); ?></a></p>
					<?php else : ?>
						<p><strong><?php esc_html_e( 'Nothing to edit here yet.', 'scanvexa-seo' ); ?></strong></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="scvx-bulk__meta">
					<p class="scvx-bulk__summary">
						<?php
						$first = ( $paged - 1 ) * $per_page + 1;
						echo esc_html(
							sprintf(
								/* translators: 1: first row number, 2: last row number, 3: total rows, 4: content type name, e.g. Posts */
								__( 'Showing %1$s–%2$s of %3$s %4$s, most recently edited first.', 'scanvexa-seo' ),
								number_format_i18n( $first ),
								number_format_i18n( $first + count( $query->posts ) - 1 ),
								number_format_i18n( (int) $query->found_posts ),
								$label
							)
						);
						?>
					</p>
					<form class="scvx-bulk__per-page" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>" />
						<input type="hidden" name="content_type" value="<?php echo esc_attr( $type ); ?>" />
						<?php if ( $filtered ) : ?>
							<input type="hidden" name="s" value="<?php echo esc_attr( $search ); ?>" />
						<?php endif; ?>
						<label for="scvx-bulk-per-page"><?php esc_html_e( 'Rows per page', 'scanvexa-seo' ); ?></label>
						<select id="scvx-bulk-per-page" name="per_page" onchange="this.form.submit()">
							<?php foreach ( self::PER_PAGE_OPTIONS as $option ) : ?>
								<option value="<?php echo (int) $option; ?>"<?php selected( $per_page, $option ); ?>><?php echo (int) $option; ?></option>
							<?php endforeach; ?>
						</select>
					</form>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-bulk__form" data-scvx-lengths="<?php echo esc_attr( (string) wp_json_encode( self::length_rules() ) ); ?>">
					<input type="hidden" name="action" value="scvx_bulk_editor_save" />
					<input type="hidden" name="content_type" value="<?php echo esc_attr( $type ); ?>" />
					<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $paged ); ?>" />
					<input type="hidden" name="per_page" value="<?php echo esc_attr( (string) $per_page ); ?>" />
					<input type="hidden" name="s" value="<?php echo esc_attr( $search ); ?>" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<table class="widefat striped" style="margin-block:12px">
						<thead><tr>
							<th scope="col" style="width:24%"><?php esc_html_e( 'Page', 'scanvexa-seo' ); ?></th>
							<th scope="col" style="width:32%"><?php esc_html_e( 'SEO title', 'scanvexa-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Meta description', 'scanvexa-seo' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $query->posts as $post ) : ?>
							<?php $name = Text::plain( get_the_title( $post ) ) ?: __( '(no title)', 'scanvexa-seo' ); ?>
							<tr>
								<td><a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( $name ); ?></a></td>
								<?php
								$seo_title = (string) get_post_meta( $post->ID, '_scvx_title', true );
								$seo_desc  = (string) get_post_meta( $post->ID, '_scvx_description', true );
								$auto      = $this->automatic( $post );
								?>
								<td>
									<input type="text" class="widefat" name="seo[<?php echo (int) $post->ID; ?>][title]" value="<?php echo esc_attr( $seo_title ); ?>" placeholder="<?php echo esc_attr( $auto['title'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: page name */ __( 'SEO title for %s', 'scanvexa-seo' ), $name ) ); ?>" aria-describedby="scvx-len-<?php echo (int) $post->ID; ?>-title" data-scvx-length="title" />
									<?php self::length_hint( $post->ID, 'title', $seo_title, $auto['title'], $name ); ?>
								</td>
								<td>
									<textarea class="widefat" rows="2" name="seo[<?php echo (int) $post->ID; ?>][description]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: page name */ __( 'Meta description for %s', 'scanvexa-seo' ), $name ) ); ?>" aria-describedby="scvx-len-<?php echo (int) $post->ID; ?>-description" data-scvx-length="description" placeholder="<?php echo esc_attr( $auto['description'] ); ?>"><?php echo esc_textarea( $seo_desc ); ?></textarea>
									<?php self::length_hint( $post->ID, 'description', $seo_desc, $auto['description'], $name ); ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<div class="scvx-bulk__savebar">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'scanvexa-seo' ); ?></button>
						<p class="scvx-bulk__dirty" role="status" data-scvx-dirty="<?php esc_attr_e( 'You have unsaved changes on this page.', 'scanvexa-seo' ); ?>"></p>
					</div>
				</form>
				<?php
				$total_pages = max( 1, (int) $query->max_num_pages );
				$pagination  = paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%', $this->url( array( 'content_type' => $type, 's' => $search, 'per_page' => $per_page ) ) ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $total_pages,
						'prev_text' => __( '&larr; Previous', 'scanvexa-seo' ),
						'next_text' => __( 'Next &rarr;', 'scanvexa-seo' ),
						'mid_size'  => 2,
					)
				);
				if ( $pagination ) :
					?>
					<nav class="scvx-bulk__pagination" aria-label="<?php esc_attr_e( 'Pagination', 'scanvexa-seo' ); ?>">
						<span class="scvx-bulk__page-info">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: current page, 2: total pages */
									__( 'Page %1$s of %2$s', 'scanvexa-seo' ),
									number_format_i18n( $paged ),
									number_format_i18n( $total_pages )
								)
							);
							?>
						</span>
						<div class="scvx-pagination"><?php echo wp_kses_post( (string) $pagination ); ?></div>
					</nav>
				<?php endif; ?>
			<?php endif; ?>
				</div>
			</div><!-- .scvx-bulk -->
			</div><!-- .scvx-page -->
			</div><!-- .scvx-wrap (opened by HeaderPartial) -->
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

		$per_page   = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : self::PER_PAGE;
		$per_page   = in_array( $per_page, self::PER_PAGE_OPTIONS, true ) ? $per_page : self::PER_PAGE;

		foreach ( array_slice( $rows, 0, $per_page, true ) as $post_id => $row ) {
			$post_id = absint( $post_id );
			if ( ! $repository || ! is_array( $row ) || ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}

			$changes = array();
			foreach ( array( 'title' => 'sanitize_line', 'description' => 'sanitize_lines' ) as $field => $clean ) {
				if ( isset( $row[ $field ] ) && is_string( $row[ $field ] ) && Text::$clean( $row[ $field ] ) !== (string) $repository->get( $post_id, $field ) ) {
					$changes[ $field ] = $row[ $field ];
				}
			}
			if ( $changes ) {
				$repository->update( $post_id, $changes );
				++$saved;
			}
		}

		wp_safe_redirect(
			$this->url(
				array(
					'content_type' => sanitize_key( wp_unslash( $_POST['content_type'] ?? 'post' ) ),
					'paged'        => max( 1, absint( $_POST['paged'] ?? 1 ) ),
					'per_page'     => $per_page,
					's'            => Text::sanitize_line( wp_unslash( $_POST['s'] ?? '' ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Text.
					'saved'        => $saved,
				)
			)
		);
		exit;
	}

	/**
	 * What a post shows in search when its field is left empty, for the field
	 * placeholders. Empty when another SEO plugin writes that tag instead.
	 *
	 * @return array{title:string,description:string}
	 */
	private function automatic( \WP_Post $post ): array {
		static $appearance = null, $detector = false;
		if ( null === $appearance ) {
			$appearance = new SearchAppearance();
			$detector   = Plugin::instance()->get( 'compat.seo_plugins' );
		}
		$ours = static fn( string $area ): bool => ! $detector || $detector->controls( $area );

		return array(
			'title'       => $ours( 'titles' ) ? $appearance->automatic_for_post( $post, 'title' ) : '',
			'description' => $ours( 'meta' ) ? $appearance->automatic_for_post( $post, 'description' ) : '',
		);
	}

	/**
	 * Recommended lengths, the same as the post editor's SEO panel and the Site audit.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function length_rules(): array {
		return array(
			'title'       => array( 'min' => 30, 'max' => 60 ),
			'description' => array( 'min' => 70, 'max' => 160 ),
			'labels'      => array(
				'empty' => __( 'Empty, automatic value used', 'scanvexa-seo' ),
				'short' => __( 'Short', 'scanvexa-seo' ),
				'good'  => __( 'Good length', 'scanvexa-seo' ),
				'long'  => __( 'Too long, may be cut off', 'scanvexa-seo' ),
			),
		);
	}

	/** Length state of a value: empty, short, good or long. */
	private static function length_state( string $field, int $length ): string {
		$rule = self::length_rules()[ $field ];
		if ( 0 === $length ) {
			return 'empty';
		}
		if ( $length > $rule['max'] ) {
			return 'long';
		}

		return $length < $rule['min'] ? 'short' : 'good';
	}

	/**
	 * Row under a field: the character count ("48 / 60 · Good length", updated as
	 * you type by admin/js/admin.js) and, while the field is empty, a button that
	 * copies the automatic value in so it can be edited. The button needs the
	 * script, so it starts hidden and admin.js shows it.
	 */
	private static function length_hint( int $post_id, string $field, string $value, string $automatic, string $name ): void {
		$rules  = self::length_rules();
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
		$state  = self::length_state( $field, $length );

		echo '<div class="scvx-len-row">';
		printf(
			'<p class="scvx-len is-%1$s" id="scvx-len-%2$d-%3$s"><span class="scvx-len__count">%4$s</span> <span class="scvx-len__verdict">%5$s</span></p>',
			esc_attr( $state ),
			(int) $post_id,
			esc_attr( $field ),
			esc_html( sprintf( /* translators: 1: characters typed, 2: recommended maximum */ __( '%1$d / %2$d', 'scanvexa-seo' ), $length, $rules[ $field ]['max'] ) ),
			esc_html( $rules['labels'][ $state ] )
		);
		if ( '' !== $automatic ) {
			$label = 'title' === $field
				/* translators: %s: page name */
				? __( 'Use the automatic SEO title for %s as a starting point', 'scanvexa-seo' )
				/* translators: %s: page name */
				: __( 'Use the automatic meta description for %s as a starting point', 'scanvexa-seo' );
			printf(
				'<button type="button" class="scvx-len__use" data-scvx-use="%1$s" aria-label="%2$s" hidden>%3$s</button>',
				esc_attr( 'scvx-len-' . $post_id . '-' . $field ),
				esc_attr( sprintf( $label, $name ) ),
				esc_html__( 'Use automatic text', 'scanvexa-seo' )
			);
		}
		echo '</div>';
	}
}
