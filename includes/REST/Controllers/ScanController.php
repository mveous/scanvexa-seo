<?php
/**
 * POST /scvx/v1/scan — run one batch of the site audit.
 * GET  /scvx/v1/issues — list open issues.
 * POST /scvx/v1/issues/{id}/fix — fix a title/description issue with AI.
 *
 * @package Scvx\REST\Controllers
 */

namespace Scvx\REST\Controllers;

use Scvx\AI\Generators\MetaDescriptionGenerator;
use Scvx\AI\Generators\TitleGenerator;
use Scvx\Core\Plugin;
use Scvx\SEO\Audit\SiteAuditor;
use Scvx\SEO\Metadata\MetaRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ScanController extends AbstractController {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/scan',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_scan' ),
				'permission_callback' => $this->permission( 'run_scan' ),
				'args'                => array(
					'category' => array( 'type' => 'string', 'default' => '', 'enum' => array_merge( array( '' ), SiteAuditor::ISSUE_CATEGORIES ) ),
					'scan_id'  => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/issues',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_issues' ),
				'permission_callback' => $this->permission( 'view_dashboard' ),
				'args'                => array(
					'per_page' => array(
						'default'           => 50,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'status'   => array(
						'type'              => 'string',
						'default'           => 'open',
						'enum'              => array( 'open', 'dismissed', 'resolved', 'all' ),
						'sanitize_callback' => 'sanitize_key',
					),
					'severity' => array(
						'type'              => 'string',
						'enum'              => array( '', 'high', 'medium', 'low' ),
						'sanitize_callback' => 'sanitize_key',
					),
					'category' => array(
						'type'              => 'string',
						'enum'              => array( '', 'technical', 'on_page', 'content', 'schema', 'images', 'geo' ),
						'sanitize_callback' => 'sanitize_key',
					),
					'search'   => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/issues/(?P<id>\d+)/status',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_issue_status' ),
				'permission_callback' => $this->permission( 'view_dashboard' ),
				'args'                => array(
					'id'     => array( 'sanitize_callback' => 'absint' ),
					'status' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'open', 'dismissed' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/issues/(?P<id>\d+)/fix',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'fix_issue' ),
				'permission_callback' => $this->permission( 'use_ai_generation' ),
				'args'                => array(
					'id'      => array( 'sanitize_callback' => 'absint' ),
					// preview=1: generate a suggestion and return it WITHOUT saving.
					'preview' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					// value: a (reviewed, possibly edited) suggestion to apply; no AI call.
					'value'   => array( 'type' => 'string' ),
				),
			)
		);
	}

	/**
	 * Generate a replacement title/description with AI, save it to the
	 * post's SEO meta, and mark the issue resolved.
	 */
	public function fix_issue( \WP_REST_Request $request ): \WP_REST_Response {
		$auditor    = $this->plugin->get( 'seo.auditor' );
		$repository = $this->plugin->get( 'seo.meta_repository' );
		$providers  = $this->plugin->get( 'ai.providers' );
		$prompts    = $this->plugin->get( 'ai.prompts' );
		$usage      = $this->plugin->get( 'ai.usage' );

		if ( ! $auditor || ! $repository || ! $providers || ! $prompts || ! $usage ) {
			return $this->error( new \WP_Error( 'unavailable', __( 'AI services are unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$issue = $auditor->get_issue( (int) $request->get_param( 'id' ) );
		if ( ! $issue || 'open' !== $issue['status'] ) {
			return $this->error( new \WP_Error( 'not_found', __( 'Issue not found or already resolved.', 'scanvexa-seo' ) ), 404 );
		}

		$field   = SiteAuditor::ai_fix_field( (string) $issue['issue_type'] );
		$post_id = (int) $issue['object_id'];

		if ( ! $field || ! $post_id ) {
			return $this->error( new \WP_Error( 'not_fixable', __( 'This issue cannot be fixed automatically.', 'scanvexa-seo' ) ), 422 );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->error( new \WP_Error( 'forbidden', __( 'You cannot edit this content.', 'scanvexa-seo' ) ), 403 );
		}

		// Step 2 of the review flow: the user has seen the suggestion and sends it
		// back (possibly edited) to be applied. No AI request is made here.
		$submitted = $request->get_param( 'value' );
		if ( is_string( $submitted ) && '' !== trim( $submitted ) ) {
			return $this->apply_fix( $auditor, $repository, $issue, $field, $post_id, $submitted );
		}

		$generator = 'title' === $field
			? new TitleGenerator( $providers, $prompts, $usage )
			: new MetaDescriptionGenerator( $providers, $prompts, $usage );

		$value = $generator->generate_for_post( $post_id );

		if ( is_wp_error( $value ) ) {
			return $this->error( $value, 422 );
		}

		if ( '' === $value ) {
			return $this->error( new \WP_Error( 'empty_result', __( 'The AI returned an empty result. Please try again.', 'scanvexa-seo' ) ), 422 );
		}

		// Preview mode: hand the suggestion back for review. Nothing is saved and
		// the issue stays open until the user approves it (see apply_fix()).
		if ( rest_sanitize_boolean( $request->get_param( 'preview' ) ) ) {
			return $this->success(
				array(
					'field'   => $field,
					'value'   => $value,
					'preview' => true,
				)
			);
		}

		// Legacy behaviour for API callers that don't use preview: apply directly.
		return $this->apply_fix( $auditor, $repository, $issue, $field, $post_id, $value );
	}

	/**
	 * Save a reviewed suggestion to the post's SEO meta and mark the issue resolved.
	 *
	 * @param array<string,mixed> $issue
	 */
	private function apply_fix( SiteAuditor $auditor, MetaRepository $repository, array $issue, string $field, int $post_id, string $value ): \WP_REST_Response {
		$is_title = 'title' === $field;
		$value    = $is_title ? sanitize_text_field( $value ) : sanitize_textarea_field( $value );

		// Same limits as the editor fields (metabox maxlength 70 / 320).
		$max = $is_title ? 70 : 320;
		if ( function_exists( 'mb_substr' ) ) {
			$value = mb_substr( $value, 0, $max );
		}

		if ( '' === $value ) {
			return $this->error( new \WP_Error( 'empty_result', __( 'The suggestion is empty. Please enter a value or generate a new one.', 'scanvexa-seo' ) ), 422 );
		}

		$repository->update( $post_id, array( $field => $value ) );
		$auditor->resolve_issue( (int) $issue['id'] );

		return $this->success(
			array(
				'field' => $field,
				'value' => $value,
			)
		);
	}

	public function run_scan( \WP_REST_Request $request ): \WP_REST_Response {
		$auditor = $this->plugin->get( 'seo.auditor' );

		if ( ! $auditor ) {
			return $this->error( new \WP_Error( 'unavailable', __( 'Site auditor is unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$category = (string) $request->get_param( 'category' );
		$scan_id  = (int) $request->get_param( 'scan_id' );
		$limits   = $this->plugin->get( 'cron.scheduler' )->throttle_settings();
		$size     = min( '' === $category ? 50 : 25, $limits['max_posts_per_run'] );
		$budget   = $limits['max_seconds_per_run'] ?: 10;
		if ( '' !== $category ) {
			$budget = min( 8, $budget );
		}
		$result = $auditor->run_batch( $size, $budget, 0 === $scan_id, $category, $scan_id );
		if ( ! empty( $result['scope_conflict'] ) ) {
			return $this->error( new \WP_Error( 'scan_scope_conflict', __( 'Another scan is unfinished. Resume it before starting a different scan.', 'scanvexa-seo' ) ), 409 );
		}

		return $this->success( $result );
	}

	public function get_issues( \WP_REST_Request $request ): \WP_REST_Response {
		$auditor = $this->plugin->get( 'seo.auditor' );

		if ( ! $auditor ) {
			return $this->error( new \WP_Error( 'unavailable', __( 'Site auditor is unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );

		$filters = array(
			'status'   => (string) $request->get_param( 'status' ),
			'severity' => (string) $request->get_param( 'severity' ),
			'category' => (string) $request->get_param( 'category' ),
			'search'   => (string) $request->get_param( 'search' ),
		);

		$issues = $auditor->query_issues( $filters + array( 'limit' => $per_page, 'offset' => ( $page - 1 ) * $per_page ) );

		// Expose the stored evidence/recommendation/confidence as structured data.
		foreach ( $issues as $key => $issue ) {
			$details                 = json_decode( (string) ( $issue['meta'] ?? '' ), true );
			$issues[ $key ]['details'] = is_array( $details ) ? $details : array();
		}

		return $this->success(
			array(
				'issues'   => $issues,
				'total'    => $auditor->count_issues( $filters ),
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
	}

	/**
	 * Dismiss or reopen a finding. A dismissal is kept across rescans.
	 */
	public function set_issue_status( \WP_REST_Request $request ): \WP_REST_Response {
		$auditor = $this->plugin->get( 'seo.auditor' );

		if ( ! $auditor ) {
			return $this->error( new \WP_Error( 'unavailable', __( 'Site auditor is unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$issue = $auditor->get_issue( (int) $request->get_param( 'id' ) );
		if ( ! $issue ) {
			return $this->error( new \WP_Error( 'not_found', __( 'Issue not found.', 'scanvexa-seo' ) ), 404 );
		}

		if ( 'resolved' === $issue['status'] ) {
			return $this->error( new \WP_Error( 'already_resolved', __( 'This issue has already been resolved.', 'scanvexa-seo' ) ), 409 );
		}

		$object_id = (int) $issue['object_id'];
		if ( $object_id && ! current_user_can( 'edit_post', $object_id ) ) {
			return $this->error( new \WP_Error( 'forbidden', __( 'You cannot edit this content.', 'scanvexa-seo' ) ), 403 );
		}

		$status = (string) $request->get_param( 'status' );

		if ( ! $auditor->set_issue_status( (int) $issue['id'], $status ) ) {
			return $this->error( new \WP_Error( 'update_failed', __( 'The issue could not be updated.', 'scanvexa-seo' ) ), 500 );
		}

		return $this->success(
			array(
				'id'     => (int) $issue['id'],
				'status' => $status,
			)
		);
	}
}
