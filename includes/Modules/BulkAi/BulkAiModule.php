<?php
/**
 * Bulk AI: generate SEO titles and meta descriptions for many posts at once,
 * review them, then apply only the rows the user approves.
 *
 * @package Scvx\Modules\BulkAi
 */

namespace Scvx\Modules\BulkAi;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BulkAiModule implements Registrable {

	public const SLUG = 'scanvexa-seo-bulk-ai';

	public function register(): void {
		add_filter( 'scvx/admin_submenu_items', array( $this, 'add_submenu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'rest_api_init', array( new BulkAiController(), 'register_routes' ) );
		add_filter( 'scvx/rest_controllers', array( $this, 'add_list_api' ) );
	}

	/**
	 * Adds the read route used by the React screen.
	 *
	 * @param mixed $controllers REST controllers.
	 * @return array<int,object>
	 */
	public function add_list_api( $controllers ): array {
		$controllers   = (array) $controllers;
		$controllers[] = new BulkAiListApi();

		return $controllers;
	}

	/** Page callback: React first, classic PHP view as the fallback. */
	public function render_page(): void {
		if ( \Scvx\Admin\ReactApp::render( 'bulk-ai' ) ) {
			return;
		}
		( new BulkAiView() )->render();
	}

	/**
	 * @param mixed $items Existing submenu items.
	 * @return array<int,array<string,mixed>>
	 */
	public function add_submenu( $items ): array {
		$items   = (array) $items;
		$items[] = array(
			'label'    => __( 'Bulk AI', 'scanvexa-seo' ),
			'slug'     => self::SLUG,
			'cap'      => 'use_ai_generation',
			'callback' => array( $this, 'render_page' ),
		);

		return $items;
	}

	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG !== $page || \Scvx\Admin\ReactApp::available( 'bulk-ai' ) ) {
			return;
		}

		$css = SCVX_DIR . 'admin/modules/bulk-ai/bulk-ai.css';
		$js  = SCVX_DIR . 'admin/modules/bulk-ai/bulk-ai.js';

		wp_enqueue_style( 'scvx-bulk-ai', SCVX_URL . 'admin/modules/bulk-ai/bulk-ai.css', array(), SCVX_VERSION . '.' . (int) @filemtime( $css ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_enqueue_script( 'scvx-bulk-ai', SCVX_URL . 'admin/modules/bulk-ai/bulk-ai.js', array(), SCVX_VERSION . '.' . (int) @filemtime( $js ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_localize_script(
			'scvx-bulk-ai',
			'scvxBulkAi',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'scvx/v1/bulk-ai' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'batchSize' => BulkAiController::BATCH_SIZE,
				'i18n'      => array(
					'selected'   => __( '%d selected', 'scanvexa-seo' ),
					'generating' => __( 'Generating %1$d of %2$d...', 'scanvexa-seo' ),
					'done'       => __( 'Finished. Review the suggestions, then click Apply.', 'scanvexa-seo' ),
					'stopped'    => __( 'Stopped. Suggestions generated so far are ready to review.', 'scanvexa-seo' ),
					'applied'    => __( 'Applied to %d posts.', 'scanvexa-seo' ),
					'failed'     => __( 'Failed', 'scanvexa-seo' ),
					'error'      => __( 'Something went wrong. Please try again.', 'scanvexa-seo' ),
					'none'       => __( 'Select at least one post.', 'scanvexa-seo' ),
					'nothing'    => __( 'Nothing to apply. Tick at least one reviewed row.', 'scanvexa-seo' ),
					'saved'      => __( 'Saved', 'scanvexa-seo' ),
				),
			)
		);
	}
}
