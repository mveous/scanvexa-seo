<?php
/**
 * REST routes for the Advanced tab (background scan status) and the
 * Compatibility tab (other active SEO plugins).
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Core\Plugin;
use Scvx\Cron\Scheduler;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdvancedApi extends AbstractController {

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/advanced/status',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/compatibility/conflicts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'conflicts' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
	}

	private function when( ?int $ts ): string {
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '';
	}

	public function status(): \WP_REST_Response {
		$scheduler = $this->plugin->get( 'cron.scheduler' );
		if ( ! $scheduler instanceof Scheduler ) {
			return $this->error( new \WP_Error( 'scvx_unavailable', __( 'The scan scheduler is unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$s    = $scheduler->status();
		$last = $s['last_run'];

		return $this->success(
			array(
				'last_run'         => $last ? array(
					'at'        => $this->when( (int) $last['at'] ),
					'outcome'   => (string) $last['outcome'],
					'reason'    => (string) ( $last['reason'] ?? '' ),
					'processed' => (int) ( $last['processed'] ?? 0 ),
					'remaining' => (int) ( $last['remaining'] ?? 0 ),
				) : null,
				'window_enabled'   => (bool) $s['window_enabled'],
				'window_open'      => (bool) $s['window_open'],
				'window_opens_at'  => $this->when( $s['window_opens_at'] ?? null ),
				'window_closes_at' => $this->when( $s['window_closes_at'] ?? null ),
				'next_tick'        => $this->when( $s['next_tick'] ),
				'cron_stalled'     => (bool) $s['cron_stalled'],
				'cron_disabled'    => (bool) $s['cron_disabled'],
				'load'             => null === $s['load'] ? null : (float) $s['load'],
				'max_load'         => (float) $s['max_load'],
				'scan_in_progress' => (bool) $s['scan_in_progress'],
				'remaining'        => (int) $s['remaining'],
			)
		);
	}

	public function conflicts(): \WP_REST_Response {
		$detector = $this->plugin->get( 'compat.seo_plugins' );
		$found    = $detector instanceof SeoPluginDetector;

		return $this->success(
			array(
				'conflicts'  => $found ? array_values( $detector->get_active_conflicts() ) : array(),
				'steps_back' => $found && $detector->steps_back(),
			)
		);
	}
}
