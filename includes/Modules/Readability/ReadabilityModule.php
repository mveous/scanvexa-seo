<?php
/**
 * Readability module: local writing-quality analysis in the block editor
 * and over REST. No AI, no external requests.
 *
 * @package Scvx\Modules\Readability
 */

namespace Scvx\Modules\Readability;

use Scvx\Admin\Assets;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReadabilityModule implements Registrable {

	public const META_SCORE = '_scvx_readability_score';

	private ReadabilityAnalyzer $analyzer;

	public function __construct() {
		$this->analyzer = new ReadabilityAnalyzer();
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
		add_action( 'save_post', array( $this, 'store_score' ), 20, 2 );
	}

	public function register_routes(): void {
		( new ReadabilityController( $this->analyzer ) )->register_routes();
	}

	/**
	 * Render dynamic blocks so the analysed text matches what visitors read.
	 */
	public static function render_content( string $content ): string {
		if ( false !== strpos( $content, '<!-- wp:' ) ) {
			try {
				return do_blocks( $content );
			} catch ( \Throwable $e ) {
				return $content;
			}
		}
		return $content;
	}

	/**
	 * @return string[]
	 */
	private function post_types(): array {
		$types = (array) get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		return array_values( (array) apply_filters( 'scvx/readability_post_types', array_values( $types ) ) );
	}

	public function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! \Scvx\Admin\Settings::feature( 'readability_analysis' ) ) {
			return;
		}
		if ( ! $screen || ! in_array( $screen->post_type, $this->post_types(), true ) || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$dir = SCVX_DIR . 'admin/modules/readability/';
		$url = SCVX_URL . 'admin/modules/readability/';
		$js  = (int) @filemtime( $dir . 'readability.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$css = (int) @filemtime( $dir . 'readability.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		Assets::enqueue_palette();
		wp_enqueue_style( 'scvx-readability', $url . 'readability.css', array( Assets::PALETTE ), (string) ( $css ? $css : SCVX_VERSION ) );
		// The React bundle registers both plugins (SEO + Readability): load it
		// instead of, never in addition to, the legacy readability script.
		if ( \Scvx\SEO\Metadata\MetaboxManager::enqueue_react_bundle() ) {
			return;
		}

		wp_enqueue_script(
			'scvx-readability',
			$url . 'readability.js',
			array( 'wp-plugins', 'wp-element', 'wp-data', 'wp-i18n', 'wp-editor', 'wp-edit-post' ),
			(string) ( $js ? $js : SCVX_VERSION ),
			true
		);
		wp_localize_script(
			'scvx-readability',
			'scvxReadability',
			array(
				'restUrl' => esc_url_raw( rest_url( 'scvx/v1/readability' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public function store_score( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! \Scvx\Admin\Settings::feature( 'readability_analysis' ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, $this->post_types(), true ) ) {
			return;
		}

		$keyword = (string) get_post_meta( $post_id, '_scvx_focus_keyword', true );
		$result  = $this->analyzer->analyze( (string) $post->post_content, $keyword, determine_locale() );
		update_post_meta( $post_id, self::META_SCORE, (int) $result['score'] );
	}
}
