<?php
/**
 * SEO details and inline metadata editing on content list tables.
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Core\Registrable;
use Scvx\Core\Plugin;
use Scvx\Database\Migrator;
use Scvx\Features\CapabilityManager;
use Scvx\Schema\SchemaGenerator;
use Scvx\SEO\Metadata\MetaRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ListColumns implements Registrable {

	public const COLUMN = 'scvx_seo';
	public const TITLE_COLUMN = 'scvx_seo_title';
	public const DESCRIPTION_COLUMN = 'scvx_seo_description';
	private const QUICK_EDIT = 'scvx_quick_edit_seo';
	private const EDIT_FIELDS = array( 'title', 'description', 'focus_keyword', 'schema_type' );
	private const WC_NOTICE_META = '_scvx_dismissed_wc_pro_notice';
	private const WC_NOTICE_NONCE = 'scvx_dismiss_wc_pro_notice';

	/** @var array<int,int>|null post ID => score for the posts on the current list page. */
	private ?array $scores = null;

	public function __construct( private MetaRepository $repository ) {}

	public function register(): void {
		// Custom post types are registered on init, so hook the columns after that.
		add_action( 'admin_init', array( $this, 'hook_columns' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor' ) );
		add_action( 'quick_edit_custom_box', array( $this, 'render_quick_edit' ), 10, 2 );
		add_action( 'add_inline_data', array( $this, 'render_quick_edit_data' ) );
		add_action( 'save_post', array( $this, 'save_quick_edit' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'render_wc_pro_notice' ) );
		add_action( 'wp_ajax_scvx_dismiss_wc_pro_notice', array( $this, 'dismiss_wc_pro_notice' ) );
	}

	/**
	 * Show a dismissible Scanvexa SEO Pro notice on the WooCommerce products list.
	 */
	public function render_wc_pro_notice(): void {
		if ( defined( 'SCVX_PRO_VERSION' ) || ! current_user_can( 'edit_products' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}

		if ( get_user_meta( get_current_user_id(), self::WC_NOTICE_META, true ) ) {
			return;
		}

		$nonce = wp_create_nonce( self::WC_NOTICE_NONCE );
		?>
		<div id="scvx-wc-pro-notice" class="notice notice-info is-dismissible">
			<p>
				<strong><?php esc_html_e( 'Need better product SEO?', 'scanvexa-seo' ); ?></strong>
				<?php esc_html_e( 'Scanvexa SEO Pro adds product schema, store title templates, and product checks.', 'scanvexa-seo' ); ?>
				<a class="button button-primary" style="margin-inline-start:8px;vertical-align:middle;" href="<?php echo esc_url( ReactApp::PRO_URL ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Get Pro', 'scanvexa-seo' ); ?>
				</a>
			</p>
		</div>
		<script>
		(function () {
			const notice = document.getElementById('scvx-wc-pro-notice');
			if (!notice) {
				return;
			}
			notice.addEventListener('click', function (event) {
				if (!event.target.closest('.notice-dismiss')) {
					return;
				}
				const body = new URLSearchParams({
					action: 'scvx_dismiss_wc_pro_notice',
					_wpnonce: <?php echo wp_json_encode( $nonce ); ?>
				});
				fetch(ajaxurl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString()
				});
			});
		})();
		</script>
		<?php
	}

	/**
	 * Persist dismissal of the WooCommerce Pro notice for the current user.
	 */
	public function dismiss_wc_pro_notice(): void {
		check_ajax_referer( self::WC_NOTICE_NONCE );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array(), 403 );
		}

		update_user_meta( get_current_user_id(), self::WC_NOTICE_META, 1 );
		wp_send_json_success();
	}

	public function hook_columns(): void {
		foreach ( $this->post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( $this, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * @return string[]
	 */
	private function post_types(): array {
		$types = (array) get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		return array_values( $types );
	}

	private function can_edit_metadata(): bool {
		$capabilities = Plugin::instance()->get( 'capabilities' );

		return $capabilities ? $capabilities->current_user_can( 'edit_seo_meta' ) : current_user_can( 'edit_posts' );
	}

	public function enqueue_editor( string $hook ): void {
		$screen = get_current_screen();
		if ( 'edit.php' !== $hook || ! $screen || ! in_array( $screen->post_type, $this->post_types(), true ) ) {
			return;
		}

		Assets::enqueue_palette();
		$css = 'admin/css/list-editor.css';
		$js  = 'admin/js/list-editor.js';
		wp_enqueue_style( self::QUICK_EDIT, SCVX_URL . $css, array( Assets::PALETTE ), SCVX_VERSION . '.' . (int) filemtime( SCVX_DIR . $css ) );
		if ( $this->can_edit_metadata() ) {
			wp_enqueue_script( self::QUICK_EDIT, SCVX_URL . $js, array( 'inline-edit-post' ), SCVX_VERSION . '.' . (int) filemtime( SCVX_DIR . $js ), true );
		}
	}

	public function render_quick_edit( string $column, string $post_type ): void {
		if ( self::COLUMN !== $column || ! in_array( $post_type, $this->post_types(), true ) || ! $this->can_edit_metadata() ) {
			return;
		}
		?>
		<fieldset class="scvx-quick-edit" disabled hidden>
			<legend><?php esc_html_e( 'SEO', 'scanvexa-seo' ); ?></legend>
			<?php wp_nonce_field( self::QUICK_EDIT, '_scvx_quick_edit_nonce', false ); ?>
			<div class="scvx-quick-edit__fields">
				<label>
					<span><?php esc_html_e( 'SEO title', 'scanvexa-seo' ); ?></span>
					<input type="text" name="scvx_quick_edit[title]" data-scvx-field="title" />
				</label>
				<label>
					<span><?php esc_html_e( 'Focus keyword', 'scanvexa-seo' ); ?></span>
					<input type="text" name="scvx_quick_edit[focus_keyword]" data-scvx-field="focus_keyword" />
				</label>
				<label>
					<span><?php esc_html_e( 'Meta description', 'scanvexa-seo' ); ?></span>
					<textarea name="scvx_quick_edit[description]" data-scvx-field="description" rows="3"></textarea>
				</label>
				<?php if ( CapabilityManager::can_edit_advanced() ) : ?>
				<label>
					<span><?php esc_html_e( 'Schema type', 'scanvexa-seo' ); ?></span>
					<select name="scvx_quick_edit[schema_type]" data-scvx-field="schema_type">
						<option value=""><?php esc_html_e( 'Use default', 'scanvexa-seo' ); ?></option>
						<?php foreach ( SchemaGenerator::ARTICLE_TYPES as $value => $type ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( 'none' === $value ? __( 'WebPage only', 'scanvexa-seo' ) : $type ); ?></option>
						<?php endforeach; ?>
						<option value="custom" hidden><?php esc_html_e( 'Custom schema', 'scanvexa-seo' ); ?></option>
					</select>
					<small data-scvx-custom-schema hidden><?php esc_html_e( 'Edit custom schema in the full editor.', 'scanvexa-seo' ); ?></small>
				</label>
				<?php endif; ?>
			</div>
		</fieldset>
		<?php
	}

	/** Include saved SEO values in the row data WordPress returns after Quick Edit. */
	public function render_quick_edit_data( \WP_Post $post ): void {
		if ( ! $this->can_edit_post_metadata( $post ) ) {
			return;
		}

		$data = array();
		foreach ( self::EDIT_FIELDS as $field ) {
			$data[ $field ] = (string) $this->repository->get( $post->ID, $field );
		}
		$data['custom_schema'] = '' !== (string) $this->repository->get( $post->ID, 'schema_json' );

		echo '<span data-scvx-quick-edit="' . esc_attr( (string) wp_json_encode( $data ) ) . '"></span>';
	}

	/** Save SEO metadata during WordPress's inline save, before it rebuilds the row. */
	public function save_quick_edit( int $post_id, \WP_Post $post ): void {
		if (
			! wp_doing_ajax() ||
			'inline-save' !== ( $_POST['action'] ?? '' ) ||
			! isset( $_POST['post_ID'] ) ||
			(string) $post_id !== $_POST['post_ID']
		) {
			return;
		}

		if (
			! isset( $_POST['_scvx_quick_edit_nonce'], $_POST['scvx_quick_edit'] ) ||
			! is_string( $_POST['_scvx_quick_edit_nonce'] ) ||
			! is_array( $_POST['scvx_quick_edit'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_scvx_quick_edit_nonce'] ) ), self::QUICK_EDIT ) ||
			! $this->can_edit_post_metadata( $post )
		) {
			return;
		}

		$changes = array();
		foreach ( self::EDIT_FIELDS as $field ) {
			if ( isset( $_POST['scvx_quick_edit'][ $field ] ) && is_string( $_POST['scvx_quick_edit'][ $field ] ) ) {
				$changes[ $field ] = wp_unslash( $_POST['scvx_quick_edit'][ $field ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- MetaRepository sanitizes each allowlisted field.
			}
		}

		// Custom JSON-LD is only edited in the full editor; Quick Edit only changes article types.
		if ( isset( $changes['schema_type'] ) && (
			! CapabilityManager::can_edit_advanced() ||
			( '' !== $changes['schema_type'] && ! isset( SchemaGenerator::ARTICLE_TYPES[ $changes['schema_type'] ] ) ) ||
			'' !== (string) $this->repository->get( $post_id, 'schema_json' )
		) ) {
			unset( $changes['schema_type'] );
		}

		$this->repository->update( $post_id, $changes );
	}

	private function can_edit_post_metadata( \WP_Post $post ): bool {
		return 'trash' !== $post->post_status && in_array( $post->post_type, $this->post_types(), true ) &&
			$this->can_edit_metadata() && current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * @param array<string,string> $columns
	 *
	 * @return array<string,string>
	 */
	public function add_column( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}

		$columns[ self::COLUMN ]             = __( 'SEO Details', 'scanvexa-seo' );
		$columns[ self::TITLE_COLUMN ]       = __( 'SEO title', 'scanvexa-seo' );
		$columns[ self::DESCRIPTION_COLUMN ] = __( 'Meta description', 'scanvexa-seo' );

		return $columns;
	}

	public function render_column( $column, $post_id ): void {
		$post_id = (int) $post_id;
		if ( self::COLUMN === $column ) {
			$keyword = trim( (string) $this->repository->get( $post_id, 'focus_keyword' ) );
			$schema  = $this->schema_summary( $post_id );
			?>
			<div class="scvx-list-details">
				<div><?php echo esc_html( sprintf( /* translators: %s: focus keyword. */ __( 'Keyword: %s', 'scanvexa-seo' ), '' === $keyword ? __( 'Not set', 'scanvexa-seo' ) : $keyword ) ); ?></div>
				<div><?php echo esc_html( sprintf( /* translators: %s: schema types. */ __( 'Schema: %s', 'scanvexa-seo' ), $schema ) ); ?></div>
				<div>
					<?php
					echo wp_kses_post(
						self::cell_html(
							$this->scores_for_page( $post_id )[ $post_id ] ?? null,
							(bool) $this->repository->get( $post_id, 'robots_noindex' ),
							false,
							false
						)
					);
					?>
				</div>
			</div>
			<?php
			return;
		}

		if ( self::TITLE_COLUMN !== $column && self::DESCRIPTION_COLUMN !== $column ) {
			return;
		}

		$field = self::TITLE_COLUMN === $column ? 'title' : 'description';
		$value = (string) $this->repository->get( $post_id, $field );
		echo '<div class="scvx-list-meta">' . esc_html( '' === $value ? __( 'Not set', 'scanvexa-seo' ) : $value ) . '</div>';
	}

	/**
	 * @param int|null $score        Stored SEO score or null if the post has not been scanned.
	 */
	public static function cell_html( ?int $score, bool $noindex, bool $no_title, bool $no_description ): string {
		$parts = array();

		if ( $noindex ) {
			$parts[] = '<span class="scvx-flag">noindex</span>';
		}
		if ( $no_title ) {
			$parts[] = '<span class="scvx-flag">' . esc_html__( 'no SEO title', 'scanvexa-seo' ) . '</span>';
		}
		if ( $no_description ) {
			$parts[] = '<span class="scvx-flag">' . esc_html__( 'no description', 'scanvexa-seo' ) . '</span>';
		}
		if ( null === $score ) {
			$value = '<span title="' . esc_attr__( 'Not scanned yet', 'scanvexa-seo' ) . '">' . esc_html__( 'N/A', 'scanvexa-seo' ) . '</span>';
		} else {
			$class      = $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'poor' );
			$percentage = sprintf( /* translators: %d: SEO score as a percentage. */ __( '%d%%', 'scanvexa-seo' ), $score );
			$value      = '<strong class="scvx-score scvx-score--' . $class . '">' . esc_html( $percentage ) . '</strong>';
		}
		$parts[] = sprintf( /* translators: %s: SEO score or N/A. */ esc_html__( 'Score: %s', 'scanvexa-seo' ), $value );

		return implode( '<br />', $parts );
	}

	private function schema_summary( int $post_id ): string {
		$plugin    = Plugin::instance();
		$detector  = $plugin->get( 'compat.seo_plugins' );
		$generator = $plugin->get( 'schema.generator' );
		if ( ! $generator instanceof SchemaGenerator || ( $detector instanceof SeoPluginDetector && ! $detector->controls( 'schema' ) ) ) {
			return __( 'Unavailable', 'scanvexa-seo' );
		}

		try {
			$graph = $generator->preview( $post_id );
		} catch ( \Throwable $e ) {
			return __( 'Unavailable', 'scanvexa-seo' );
		}

		$types = array();
		foreach ( $graph as $node ) {
			$id = $node['@id'] ?? '';
			if ( is_string( $id ) && in_array( strstr( $id, '#' ), array( '#organization', '#website', '#breadcrumb' ), true ) ) {
				continue;
			}
			foreach ( (array) ( $node['@type'] ?? array() ) as $type ) {
				if ( is_string( $type ) && '' !== $type ) {
					$types[ $type ] = $type;
				}
			}
		}
		if ( count( $types ) > 1 ) {
			unset( $types['WebPage'] );
		}
		return $types ? implode( ', ', $types ) : __( 'Not set', 'scanvexa-seo' );
	}

	/**
	 * Scores for every post on the list page, in a single query.
	 *
	 * @return array<int,int>
	 */
	private function scores_for_page( int $post_id ): array {
		if ( null !== $this->scores ) {
			return $this->scores;
		}

		global $wp_query, $wpdb;

		// A Quick Edit response can render one row without a populated list query.
		$ids = array( $post_id );
		foreach ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ? $wp_query->posts : array() as $post ) {
			$ids[] = (int) $post->ID;
		}

		$this->scores = array();
		$ids          = array_values( array_unique( $ids ) );

		$table        = Migrator::table( 'index' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin table from Migrator::table(); $placeholders is a runtime-built '%d,%d' list.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, seo_score FROM {$table} WHERE object_id IN ({$placeholders})", ...$ids ), ARRAY_A );
		// phpcs:enable

		foreach ( (array) $rows as $row ) {
			$this->scores[ (int) $row['object_id'] ] = (int) $row['seo_score'];
		}

		return $this->scores;
	}
}
