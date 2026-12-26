<?php
/**
 * Registers per-post SEO fields for both the block editor (via
 * register_post_meta + show_in_rest, consumed by the Gutenberg sidebar
 * panel JS) and the classic editor (a plain meta box + save_post).
 *
 * @package Scvx\SEO\Metadata
 */

namespace Scvx\SEO\Metadata;

use Scvx\Admin\Assets;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Features\CapabilityManager;
use Scvx\SEO\Templates\SearchAppearance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MetaboxManager implements Registrable {

	private const NONCE_ACTION = 'scvx_save_meta';
	private const NONCE_NAME   = 'scvx_meta_nonce';

	private MetaRepository $repository;

	public function __construct( MetaRepository $repository ) {
		$this->repository = $repository;
	}

	public function register(): void {
		add_action( 'init', array( $this, 'register_meta_fields' ), 20 );
		add_action( 'add_meta_boxes', array( $this, 'add_classic_metabox' ) );
		add_action( 'save_post', array( $this, 'save_classic_metabox' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic_styles' ) );
	}

	public function register_meta_fields(): void {
		$post_types = $this->supported_post_types();
		foreach ( $post_types as $post_type ) {
			add_filter( "rest_pre_insert_{$post_type}", array( $this, 'drop_advanced_fields' ), 10, 2 );
		}

		foreach ( $this->repository->field_sanitizers() as $field => $sanitizer ) {
			$key         = $this->repository->meta_key( $field );
			$type        = $this->is_bool_field( $field ) ? 'boolean' : 'string';
			$is_advanced = in_array( $field, CapabilityManager::ADVANCED_FIELDS, true );

			foreach ( $post_types as $post_type ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'single'            => true,
						'type'              => $type,
						'default'           => $this->is_bool_field( $field ) ? false : '',
						'show_in_rest'      => self::editors_only_in_rest(),
						'sanitize_callback' => static function ( $value ) use ( $sanitizer ) {
							return call_user_func( $sanitizer, $value );
						},
						'auth_callback'     => static function () use ( $is_advanced ) {
							return current_user_can( 'edit_posts' ) && ( ! $is_advanced || CapabilityManager::can_edit_advanced() );
						},
					)
				);
			}
		}
	}

	/**
	 * REST setting for SEO fields: the editor reads them, the public API does not
	 * show them (the focus keyword and noindex flags are the owner's business).
	 *
	 * @return array{schema:array{context:string[]}}
	 */
	public static function editors_only_in_rest(): array {
		return array( 'schema' => array( 'context' => array( 'edit' ) ) );
	}

	/**
	 * The block editor always sends every SEO field, changed or not. Leave the
	 * advanced ones out for people who may not change them, so their save still
	 * works and keeps what an editor chose.
	 *
	 * @param \stdClass        $prepared_post Passed through.
	 * @param \WP_REST_Request $request
	 *
	 * @return \stdClass
	 */
	public function drop_advanced_fields( $prepared_post, $request ) {
		$meta = $request['meta'];
		if ( is_array( $meta ) && ! CapabilityManager::can_edit_advanced() ) {
			foreach ( CapabilityManager::ADVANCED_FIELDS as $field ) {
				unset( $meta[ $this->repository->meta_key( $field ) ] );
			}
			$request['meta'] = $meta;
		}

		return $prepared_post;
	}

	public function add_classic_metabox(): void {
		foreach ( $this->supported_post_types() as $post_type ) {
			add_meta_box(
				'scanvexa-seo-meta',
				__( 'Scanvexa SEO', 'scanvexa-seo' ),
				array( $this, 'render_classic_metabox' ),
				$post_type,
				'normal',
				'high',
				// Classic editor only: the block editor has its own sidebar
				// panel for the same meta, and rendering both would let the
				// metabox's stale form values overwrite sidebar edits on save.
				array( '__back_compat_meta_box' => true )
			);
		}
	}

	public function render_classic_metabox( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$data = $this->repository->get_all( $post->ID );
		?>
		<div class="scvx-metabox" id="scanvexa-seo-root" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
			<p class="description">
				<?php esc_html_e( 'Choose how this page looks in search results. Empty fields use the templates from the Scanvexa SEO settings.', 'scanvexa-seo' ); ?>
			</p>
			<p>
				<label for="scvx_title"><strong><?php esc_html_e( 'SEO Title', 'scanvexa-seo' ); ?></strong></label><br />
				<input type="text" class="widefat" id="scvx_title" name="ai_seo[title]" value="<?php echo esc_attr( $data['title'] ); ?>" maxlength="70" />
			</p>
			<p>
				<label for="scvx_description"><strong><?php esc_html_e( 'Meta Description', 'scanvexa-seo' ); ?></strong></label><br />
				<textarea class="widefat" id="scvx_description" name="ai_seo[description]" rows="3" maxlength="320"><?php echo esc_textarea( $data['description'] ); ?></textarea>
			</p>
			<p>
				<label for="scvx_focus_keyword"><strong><?php esc_html_e( 'Focus Keyword', 'scanvexa-seo' ); ?></strong></label><br />
				<input type="text" class="widefat" id="scvx_focus_keyword" name="ai_seo[focus_keyword]" value="<?php echo esc_attr( $data['focus_keyword'] ); ?>" />
			</p>
			<?php if ( CapabilityManager::can_edit_advanced() ) : ?>
			<p>
				<label for="scvx_canonical"><strong><?php esc_html_e( 'Canonical URL', 'scanvexa-seo' ); ?></strong></label><br />
				<input type="url" class="widefat" id="scvx_canonical" name="ai_seo[canonical]" value="<?php echo esc_attr( $data['canonical'] ); ?>" placeholder="https://" />
			</p>
			<p>
				<label>
					<?php // Unchecked checkboxes are not submitted; the hidden 0 lets an unchecked box clear a previously saved noindex. ?>
					<input type="hidden" name="ai_seo[robots_noindex]" value="0" />
					<input type="checkbox" name="ai_seo[robots_noindex]" value="1" <?php checked( ! empty( $data['robots_noindex'] ) ); ?> />
					<?php esc_html_e( 'Discourage search engines from indexing this content (noindex)', 'scanvexa-seo' ); ?>
				</label>
			</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function save_classic_metabox( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['ai_seo'] ) || ! is_array( $_POST['ai_seo'] ) ) {
			return;
		}

		$raw = wp_unslash( $_POST['ai_seo'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified above; every field is whitelisted and sanitized in MetaRepository::update() via field_sanitizers().
		if ( ! CapabilityManager::can_edit_advanced() ) {
			$raw = array_diff_key( $raw, array_flip( CapabilityManager::ADVANCED_FIELDS ) );
		}
		$this->repository->update( $post_id, $raw );
	}

	public function enqueue_editor_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, $this->supported_post_types(), true ) ) {
			return;
		}

		if ( ! self::enqueue_react_bundle() ) {
			$this->enqueue_legacy_script();
		}

		self::enqueue_editor_styles();
	}

	public function enqueue_classic_styles( string $hook ): void {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();
		if ( $screen && ! $screen->is_block_editor() && in_array( $screen->post_type, $this->supported_post_types(), true ) ) {
			self::enqueue_editor_styles();
		}
	}

	private static function enqueue_editor_styles(): void {
		Assets::enqueue_palette();
		$editor_css_time = (int) @filemtime( SCVX_DIR . 'admin/css/editor.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		wp_enqueue_style(
			'scanvexa-seo-editor',
			SCVX_URL . 'admin/css/editor.css',
			array( Assets::PALETTE ),
			SCVX_VERSION . '.' . $editor_css_time
		);
	}

	/**
	 * Enqueue the React editor bundle (SEO + Readability panels) once.
	 *
	 * @return bool True when build/editor.js is in use, false to fall back to the legacy script.
	 */
	public static function enqueue_react_bundle(): bool {
		$file = SCVX_DIR . 'build/editor.js';
		if ( ! is_readable( $file ) ) {
			return false;
		}
		if ( wp_script_is( 'scanvexa-seo-editor', 'enqueued' ) ) {
			return true;
		}

		$asset_file = SCVX_DIR . 'build/editor.asset.php';
		$deps       = array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch', 'wp-editor' );
		$version    = SCVX_VERSION;
		if ( is_readable( $asset_file ) ) {
			$asset   = require $asset_file;
			$deps    = $asset['dependencies'] ?? $deps;
			$version = $asset['version'] ?? $version;
		}
		// Tie the cache-busting query string to the file itself.
		$version .= '.' . (int) @filemtime( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		wp_enqueue_script( 'scanvexa-seo-editor', SCVX_URL . 'build/editor.js', $deps, $version, true );
		wp_set_script_translations( 'scanvexa-seo-editor', 'scanvexa-seo', SCVX_DIR . 'languages' );

		$style = SCVX_DIR . 'build/style-editor.css';
		if ( is_readable( $style ) ) {
			wp_enqueue_style( 'scanvexa-seo-editor-build', SCVX_URL . 'build/style-editor.css', array(), SCVX_VERSION . '.' . (int) @filemtime( $style ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		self::localize_editor_config();
		return true;
	}

	private static function localize_editor_config(): void {
		$capabilities = Plugin::instance()->get( 'capabilities' );
		$post         = get_post();

		wp_localize_script(
			'scanvexa-seo-editor',
			'scvxEditor',
			array(
				'restUrl'          => esc_url_raw( rest_url( 'scvx/v1' ) ),
				'nonce'            => wp_create_nonce( 'wp_rest' ),
				'metaPrefix'       => '_scvx_',
				'titleLimit'       => 60,
				'descriptionLimit' => 160,
				// Templates and values for the live search preview.
				'preview'          => $post instanceof \WP_Post ? ( new SearchAppearance() )->preview_data( $post ) : null,
				'canUseAi'         => $capabilities instanceof CapabilityManager && $capabilities->current_user_can( 'use_ai_generation' ),
				'features'         => array(
					'seoAnalysis'  => \Scvx\Admin\Settings::feature( 'seo_analysis' ),
					'readability'  => \Scvx\Admin\Settings::feature( 'readability_analysis' ),
					'cornerstone'  => \Scvx\Admin\Settings::feature( 'cornerstone' ),
					'insights'     => \Scvx\Admin\Settings::feature( 'insights' ) || \Scvx\Admin\Settings::feature( 'link_counter' ) || \Scvx\Admin\Settings::feature( 'inclusive_language' ),
					// "Restrict advanced settings for authors": only editors and up see Advanced.
					'advanced'     => CapabilityManager::can_edit_advanced(),
				),
			)
		);
	}

	private function enqueue_legacy_script(): void {
		$asset_file = SCVX_DIR . 'admin/js/editor.asset.php';
		$deps       = array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch', 'wp-editor' );
		$version    = SCVX_VERSION;

		if ( is_readable( $asset_file ) ) {
			$asset   = require $asset_file;
			$deps    = $asset['dependencies'] ?? $deps;
			$version = $asset['version'] ?? $version;
		}

		// Tie the cache-busting query string to the file itself so an updated script is never served stale.
		$editor_js_time = (int) @filemtime( SCVX_DIR . 'admin/js/editor.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$version        = $version . '.' . $editor_js_time;

		wp_enqueue_script( 'scanvexa-seo-editor', SCVX_URL . 'admin/js/editor.js', $deps, $version, true );
		self::localize_editor_config();
	}

	/**
	 * @return string[]
	 */
	private function supported_post_types(): array {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		/**
		 * Filters which post types get SEO metadata fields.
		 *
		 * @param string[] $post_types
		 */
		return array_values( (array) apply_filters( 'scvx/supported_post_types', array_values( $post_types ) ) );
	}

	private function is_bool_field( string $field ): bool {
		return in_array( $field, array( 'robots_noindex', 'robots_nofollow', 'robots_noarchive', 'cornerstone' ), true );
	}
}
