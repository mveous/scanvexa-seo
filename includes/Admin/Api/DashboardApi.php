<?php
/**
 * GET /scvx/v1/overview - everything the React dashboard shows, built from the
 * same services the classic DashboardView uses.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Core\Plugin;
use Scvx\Google\Credentials;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DashboardApi extends AbstractController {

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/overview',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'overview' ),
				'permission_callback' => $this->permission( 'view_dashboard' ),
			)
		);
	}

	private static function ago( ?string $mysql_utc ): string {
		$ts = $mysql_utc ? strtotime( $mysql_utc . ' UTC' ) : false;

		return human_time_diff( $ts ? $ts : time() );
	}

	public function overview( \WP_REST_Request $request ): \WP_REST_Response {
		$auditor   = $this->plugin->get( 'seo.auditor' );
		$usage     = $this->plugin->get( 'ai.usage' );
		$providers = $this->plugin->get( 'ai.providers' );
		$scheduler = $this->plugin->get( 'cron.scheduler' );

		$summary     = $auditor ? $auditor->get_latest_summary() : null;
		$last_scan   = $summary['last_scan_at'] ?? null;
		$scan_active = $auditor && $auditor->is_scan_in_progress();

		$cron     = $scheduler ? $scheduler->status() : array();
		$time     = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$cron_out = array();
		if ( ! empty( $cron ) ) {
			$cron_out = array(
				'window_paused'   => ! empty( $cron['window_enabled'] ) && empty( $cron['window_open'] ) && ! empty( $cron['window_opens_at'] ),
				'window_opens_at' => ! empty( $cron['window_opens_at'] ) ? wp_date( $time, (int) $cron['window_opens_at'] ) : '',
				'stalled'         => ! empty( $cron['cron_stalled'] ),
			);
		}

		$google_data = $this->plugin->get( 'google.data' );
		$google_sc   = $google_data ? ( $google_data->cached()['search_console'] ?? null ) : null;
		$google_sc   = is_array( $google_sc ) && isset( $google_sc['totals'], $google_sc['range'] ) ? array(
			'start'       => (string) $google_sc['range']['start'],
			'end'         => (string) $google_sc['range']['end'],
			'clicks'      => (int) $google_sc['totals']['clicks'],
			'impressions' => (int) $google_sc['totals']['impressions'],
			'ctr'         => (float) $google_sc['totals']['ctr'],
			'position'    => (float) $google_sc['totals']['position'],
		) : null;

		// Last scans, and a 10-scan trend of real stored overall scores (oldest first).
		$history = array();
		foreach ( $auditor ? $auditor->get_scan_history( 5 ) : array() as $scan ) {
			$sum       = json_decode( (string) ( $scan['results_summary'] ?? '' ), true );
			$history[] = array(
				'id'        => (int) $scan['id'],
				'ago'       => self::ago( (string) $scan['started_at'] ),
				'started'   => (string) $scan['started_at'] . ' UTC',
				'status'    => (string) $scan['status'],
				'processed' => (int) $scan['processed_items'],
				'total'     => (int) $scan['total_items'],
				'failed'    => is_array( $sum ) ? (int) ( $sum['items_failed'] ?? 0 ) : 0,
				'trigger'   => 'cron' === $scan['triggered_by'] ? 'cron' : 'manual',
			);
		}

		$trend = array();
		foreach ( array_reverse( $auditor ? $auditor->get_scan_history( 10 ) : array() ) as $scan ) {
			$sum = json_decode( (string) ( $scan['results_summary'] ?? '' ), true );
			if ( 'completed' === ( $scan['status'] ?? '' ) && is_array( $sum ) && isset( $sum['overall'] ) ) {
				$trend[] = max( 0, min( 100, (int) $sum['overall'] ) );
			}
		}

		$activity = array();
		foreach ( $auditor ? $auditor->get_recent_activity( 5 ) : array() as $entry ) {
			$activity[] = array(
				'description' => (string) $entry['description'],
				'ago'         => self::ago( (string) $entry['created_at'] ),
			);
		}

		return $this->success(
			array(
				'summary'          => $summary ? array(
					'overall'            => $summary['overall'] ?? null,
					'categories'         => (object) ( $summary['categories'] ?? array() ),
					'issues_by_severity' => $summary['issues_by_severity'] ?? array(
						'high'   => 0,
						'medium' => 0,
						'low'    => 0,
					),
					'last_scan_at'       => $last_scan,
					'items_scanned'      => $summary['items_scanned'] ?? null,
				) : null,
				'last_scan_ago'    => $last_scan ? self::ago( (string) $last_scan ) : '',
				'scan_running'     => (bool) $scan_active,
				'scan_category'    => $auditor ? $auditor->active_scan_category() : null,
				'scan_remaining'   => $scan_active ? (int) $auditor->remaining_in_queue() : 0,
				'ai_configured'    => $providers ? (bool) $providers->is_configured() : false,
				'google_connected' => Credentials::enabled() && Credentials::is_connected(),
				'cron'             => $cron_out,
				'geo'              => is_array( $summary['geo'] ?? null ) ? $summary['geo'] : null,
				'google'           => $google_sc,
				'usage'            => $usage ? $usage->get_summary( 30 ) : array(
					'requests' => 0,
					'tokens'   => 0,
					'cost'     => 0,
				),
				'history'          => $history,
				'trend'            => $trend,
				'activity'         => $activity,
			)
		);
	}
}
