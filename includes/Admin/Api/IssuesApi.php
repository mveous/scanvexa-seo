<?php
/**
 * GET /scvx/v1/findings - one page of SEO findings with everything the React
 * list needs per row (page title, edit link, AI-fix eligibility, permissions).
 * Dismiss/reopen and AI fix reuse the existing /issues/{id}/status and
 * /issues/{id}/fix routes.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Core\Plugin;
use Scvx\REST\Controllers\AbstractController;
use Scvx\SEO\Audit\SiteAuditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class IssuesApi extends AbstractController {

	private const PER_PAGE = 50;

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/findings',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'findings' ),
				'permission_callback' => $this->permission( 'view_dashboard' ),
				'args'                => array(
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
					's'        => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'paged'    => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	public function findings( \WP_REST_Request $request ): \WP_REST_Response {
		$auditor      = $this->plugin->get( 'seo.auditor' );
		$providers    = $this->plugin->get( 'ai.providers' );
		$capabilities = $this->plugin->get( 'capabilities' );

		if ( ! $auditor ) {
			return $this->error( new \WP_Error( 'unavailable', __( 'Site auditor is unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$can_use_ai = $capabilities ? $capabilities->current_user_can( 'use_ai_generation' ) : current_user_can( 'edit_posts' );

		$filters = array(
			'status'   => (string) $request->get_param( 'status' ),
			'severity' => (string) $request->get_param( 'severity' ),
			'category' => (string) $request->get_param( 'category' ),
			'search'   => (string) $request->get_param( 's' ),
		);

		$finished_at = $auditor->last_completed_scan_at( $filters['category'] );
		$full_scan_fallback = null === $finished_at && '' !== $filters['category'];
		if ( $full_scan_fallback ) {
			$finished_at = $auditor->last_completed_scan_at( '' );
		}
		$scan_time = $finished_at ? strtotime( $finished_at . ' UTC' ) : false;

		$total       = $auditor->count_issues( $filters );
		$total_pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page        = min( max( 1, (int) $request->get_param( 'paged' ) ), $total_pages );
		$rows        = $auditor->query_issues(
			$filters + array(
				'limit'  => self::PER_PAGE,
				'offset' => ( $page - 1 ) * self::PER_PAGE,
				'group'  => true,
			)
		);

		// Counts for the severity chips (current status, category and search) and the
		// status tabs (current severity, category and search).
		$severity_counts = array();
		foreach ( SiteAuditor::ISSUE_SEVERITIES as $level ) {
			$severity_counts[ $level ] = $auditor->count_issues( array( 'severity' => $level ) + $filters );
		}
		$status_counts = array();
		foreach ( SiteAuditor::ISSUE_STATUSES as $state ) {
			$status_counts[ $state ] = $auditor->count_issues( array( 'status' => $state ) + $filters );
		}

		$issues = array();
		foreach ( $rows as $issue ) {
			$object_id = (int) $issue['object_id'];
			$details   = json_decode( (string) ( $issue['meta'] ?? '' ), true );
			$details   = is_array( $details ) ? $details : array();
			$ts        = strtotime( (string) $issue['detected_at'] . ' UTC' );

			$issues[] = array(
				'id'          => (int) $issue['id'],
				'type'        => (string) $issue['issue_type'],
				'severity'    => (string) $issue['severity'],
				'status'      => (string) $issue['status'],
				'category'    => (string) $issue['category'],
				'title'       => (string) $issue['title'],
				'description' => (string) ( $issue['description'] ?? '' ),
				'object_id'   => $object_id,
				'page_title'  => $object_id ? html_entity_decode( wp_strip_all_tags( get_the_title( $object_id ) ), ENT_QUOTES, 'UTF-8' ) : '',
				'edit_link'   => $object_id ? (string) get_edit_post_link( $object_id, 'raw' ) : '',
				'ai_field'    => SiteAuditor::ai_fix_field( (string) $issue['issue_type'] ),
				'can_edit'    => $object_id ? current_user_can( 'edit_post', $object_id ) : current_user_can( 'edit_posts' ),
				'detected'    => (string) $issue['detected_at'] . ' UTC',
				'ago'         => human_time_diff( $ts ? $ts : time() ),
				'details'     => array(
					'recommendation' => (string) ( $details['recommendation'] ?? '' ),
					'confidence'     => (string) ( $details['confidence'] ?? '' ),
					'limitations'    => (string) ( $details['limitations'] ?? '' ),
					'lists'          => (object) $this->lists( $details ),
				),
			);
		}

		return $this->success(
			array(
				'issues'        => $issues,
				'total'         => $total,
				'page'          => $page,
				'per_page'      => self::PER_PAGE,
				'by_severity'   => $severity_counts,
				'by_status'     => $status_counts,
				'scan_category' => $auditor->active_scan_category(),
				'last_scan'     => array(
					'category' => $filters['category'],
					'at'       => $scan_time ? wp_date( DATE_W3C, $scan_time ) : null,
					'label'    => $scan_time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $scan_time ) : '',
					'full_scan_fallback' => $full_scan_fallback && false !== $scan_time,
				),
				'ai_configured' => $providers ? (bool) $providers->is_configured() : false,
				'can_use_ai'    => (bool) $can_use_ai,
			)
		);
	}

	/**
	 * Evidence lists as plain strings, same keys the PHP view shows.
	 *
	 * @param array<string,mixed> $details
	 * @return array<string,array<int,string>>
	 */
	private function lists( array $details ): array {
		$out = array();
		foreach ( array( 'images', 'links', 'headings', 'shared_with' ) as $key ) {
			if ( empty( $details[ $key ] ) || ! is_array( $details[ $key ] ) ) {
				continue;
			}
			$items = array();
			foreach ( array_slice( $details[ $key ], 0, 50 ) as $item ) {
				if ( is_array( $item ) ) {
					$text    = (string) ( $item['title'] ?? '' );
					$items[] = '' !== $text ? $text : '#' . (string) ( $item['id'] ?? '' );
				} else {
					$items[] = (string) $item;
				}
			}
			$out[ $key ] = $items;
		}

		return $out;
	}
}
