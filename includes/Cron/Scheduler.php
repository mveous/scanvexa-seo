<?php
/**
 * WP-Cron scheduling. Keeps the site scan running in small batches in
 * the background so it never has to run synchronously on a page load,
 * and so large sites finish scanning over several cron ticks instead of
 * one long-running request.
 *
 * Each scvx_15min tick is gated by a throttle: an optional daily time window
 * (evaluated in the WordPress timezone), a per-run post/time budget, a server
 * load ceiling and an optional pause when WP-Cron has been firing late.
 *
 * @package Scvx\Cron
 */

namespace Scvx\Cron;

use Scvx\Admin\Settings;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\SEO\Audit\BatchScanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Scheduler implements Registrable {

	public const HOOK_SITE_SCAN = 'scvx/cron/site_scan';
	public const STATUS_OPTION  = 'scvx_cron_status';

	private const RESCAN_INTERVAL = DAY_IN_SECONDS;
	private const TICK_INTERVAL   = 15 * MINUTE_IN_SECONDS;

	/** @var (callable():?object)|null Scanner factory (tests); defaults to the container's auditor. */
	private $scanner_provider;

	public function __construct( ?callable $scanner_provider = null ) {
		$this->scanner_provider = $scanner_provider;
	}

	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'add_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
		add_action( 'init', array( $this, 'maybe_schedule' ) );
		add_action( self::HOOK_SITE_SCAN, array( $this, 'run_site_scan_tick' ) );
	}

	/**
	 * @param array<string,array{interval:int,display:string}> $schedules
	 *
	 * @return array<string,array{interval:int,display:string}>
	 */
	public function add_schedules( array $schedules ): array {
		$schedules['scvx_15min'] = array(
			'interval' => self::TICK_INTERVAL,
			'display'  => __( 'Every 15 Minutes (Scanvexa SEO — AI Website Analyzer)', 'scanvexa-seo' ),
		);

		return $schedules;
	}

	public function maybe_schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK_SITE_SCAN ) ) {
			wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'scvx_15min', self::HOOK_SITE_SCAN );
		}
	}

	/**
	 * Runs on every cron tick: continues an in-progress scan, or starts a
	 * fresh one if the last completed scan is older than the rescan interval.
	 * At most one budgeted batch is processed per tick, and only when the
	 * throttle allows it. The scanner's saved cursor means a paused or
	 * budget-limited run resumes exactly where it stopped. Manual (REST)
	 * scans are not throttled.
	 *
	 * @param int|null $now Unix time override (tests). WP-Cron passes no argument.
	 */
	public function run_site_scan_tick( ?int $now = null ): void {
		$now     = $now ?? time();
		$state   = $this->read_run_state();
		$late    = $this->is_tick_late( $state, $now );
		$auditor = $this->scanner();

		$state['last_tick'] = $now;

		if ( ! $auditor ) {
			$this->save_run_state( $state );
			return;
		}

		if ( ! $auditor->is_scan_in_progress() && ! $this->scan_is_due( $auditor, $now ) ) {
			$this->record( $state, $now, 'idle', '' );
			return;
		}

		$reason = $this->pause_reason( $now, $late );
		if ( '' !== $reason ) {
			$this->record( $state, $now, 'paused', $reason );
			return;
		}

		$settings = $this->throttle_settings();
		$started  = microtime( true );
		$result   = $auditor->run_batch( $settings['max_posts_per_run'], $settings['max_seconds_per_run'] );

		$this->record(
			$state,
			$now,
			! empty( $result['locked'] ) ? 'locked' : 'ran',
			'',
			array(
				'processed' => (int) ( $result['processed'] ?? 0 ),
				'remaining' => (int) ( $result['remaining'] ?? 0 ),
				'finished'  => ! empty( $result['finished'] ),
				'seconds'   => round( microtime( true ) - $started, 2 ),
			)
		);
	}

	private function scan_is_due( BatchScanner $auditor, int $now ): bool {
		$interval = $this->rescan_interval();
		if ( null === $interval ) {
			return false; // Automatic scans are switched off; manual scans still work.
		}

		$summary      = $auditor->get_latest_summary();
		$last_scan_at = $summary['last_scan_at'] ?? null;

		return null === $last_scan_at || ( $now - strtotime( $last_scan_at . ' UTC' ) ) >= $interval;
	}

	/**
	 * Why this tick must not process anything ('' = go ahead).
	 */
	private function pause_reason( int $now, bool $late ): string {
		$t = $this->throttle_settings();

		if ( $t['window_enabled'] && ! $this->window()->is_open( $now ) ) {
			return 'outside_window';
		}

		if ( $t['pause_on_stalled_cron'] && $late ) {
			return 'cron_unreliable';
		}

		if ( $t['max_load'] > 0 ) {
			$load = $this->load_average();
			if ( null !== $load && $load > $t['max_load'] ) {
				return 'server_load';
			}
		}

		return '';
	}

	/**
	 * A tick is late when far more time passed since the previous one than the
	 * schedule allows, i.e. WP-Cron was not firing. Pausing that one tick means
	 * heavy work waits until cron is demonstrably back on schedule.
	 *
	 * @param array<string,mixed> $state
	 */
	private function is_tick_late( array $state, int $now ): bool {
		$last = (int) ( $state['last_tick'] ?? 0 );

		return $last > 0 && ( $now - $last ) > ( self::TICK_INTERVAL + $this->late_threshold() );
	}

	/**
	 * Seconds beyond the 15-minute schedule after which cron counts as stalled.
	 */
	private function late_threshold(): int {
		return max( MINUTE_IN_SECONDS, (int) apply_filters( 'scvx/cron_late_threshold', 30 * MINUTE_IN_SECONDS ) );
	}

	private function load_average(): ?float {
		$load = null;
		if ( function_exists( 'sys_getloadavg' ) ) {
			$avg  = sys_getloadavg();
			$load = is_array( $avg ) && isset( $avg[0] ) ? (float) $avg[0] : null;
		}

		/**
		 * Filters the 1-minute server load average used for throttling.
		 * Return null when unknown (e.g. Windows hosts without sys_getloadavg()).
		 *
		 * @param float|null $load
		 */
		$load = apply_filters( 'scvx/cron_load_average', $load );

		return null === $load ? null : (float) $load;
	}

	private function scanner(): ?BatchScanner {
		$scanner = null !== $this->scanner_provider
			? ( $this->scanner_provider )()
			: Plugin::instance()->get( 'seo.auditor' );

		return $scanner instanceof BatchScanner ? $scanner : null;
	}

	/**
	 * @return array{window_enabled:bool,window_start:string,window_end:string,max_posts_per_run:int,max_seconds_per_run:int,max_load:float,pause_on_stalled_cron:bool}
	 */
	public function throttle_settings(): array {
		$stored = get_option( Settings::OPTION, array() );
		$adv    = is_array( $stored ) && isset( $stored['advanced'] ) && is_array( $stored['advanced'] ) ? $stored['advanced'] : array();
		$adv    = array_replace( Settings::defaults()['advanced'], $adv );

		return array(
			'window_enabled'        => ! empty( $adv['window_enabled'] ),
			'window_start'          => (string) $adv['window_start'],
			'window_end'            => (string) $adv['window_end'],
			'max_posts_per_run'     => max( 1, min( 500, (int) $adv['max_posts_per_run'] ) ),
			'max_seconds_per_run'   => max( 0, min( 300, (int) $adv['max_seconds_per_run'] ) ),
			'max_load'              => max( 0.0, (float) $adv['max_load'] ),
			'pause_on_stalled_cron' => ! empty( $adv['pause_on_stalled_cron'] ),
		);
	}

	/**
	 * The configured window in the site's timezone. Malformed times fall back
	 * to "always open" rather than silently blocking the scanner.
	 */
	public function window(): ScanWindow {
		$t     = $this->throttle_settings();
		$start = ScanWindow::parse_time( $t['window_start'] );
		$end   = ScanWindow::parse_time( $t['window_end'] );

		if ( null === $start || null === $end ) {
			$start = 0;
			$end   = 0;
		}

		return new ScanWindow( $start, $end, wp_timezone() );
	}

	// -----------------------------------------------------------------
	// Run state + status panel.
	// -----------------------------------------------------------------

	/**
	 * @return array<string,mixed>
	 */
	private function read_run_state(): array {
		$state = get_option( self::STATUS_OPTION, array() );

		return is_array( $state ) ? $state : array();
	}

	/**
	 * @param array<string,mixed> $state
	 */
	private function save_run_state( array $state ): void {
		update_option( self::STATUS_OPTION, $state, false );
	}

	/**
	 * @param array<string,mixed> $state
	 * @param array<string,mixed> $extra
	 */
	private function record( array $state, int $now, string $outcome, string $reason, array $extra = array() ): void {
		$state['last_run'] = array_merge(
			array(
				'at'        => $now,
				'outcome'   => $outcome,
				'reason'    => $reason,
				'processed' => 0,
				'remaining' => null,
				'finished'  => false,
				'seconds'   => 0,
			),
			$extra
		);

		// Remembered separately so a later idle/paused tick does not hide the last real work.
		if ( 'ran' === $outcome || 'locked' === $outcome ) {
			$state['last_work'] = $state['last_run'];
		}

		$this->save_run_state( $state );
	}

	/**
	 * Data for the settings status panel.
	 *
	 * @param int|null $now Unix time override (tests).
	 *
	 * @return array<string,mixed>
	 */
	public function status( ?int $now = null ): array {
		$now      = $now ?? time();
		$state    = $this->read_run_state();
		$settings = $this->throttle_settings();
		$window   = $this->window();
		$open     = $window->is_open( $now );
		$next     = wp_next_scheduled( self::HOOK_SITE_SCAN );
		$auditor  = $this->scanner();
		$last     = (int) ( $state['last_tick'] ?? 0 );

		return array(
			'last_run'         => $state['last_run'] ?? null,
			'last_work'        => $state['last_work'] ?? null,
			'last_tick'        => $last ? $last : null,
			'next_tick'        => $next ? (int) $next : null,
			'window_enabled'   => $settings['window_enabled'] && ! $window->is_always_open(),
			'window_open'      => $open,
			'window_opens_at'  => $open ? null : $window->next_open( $now ),
			'window_closes_at' => $window->next_close( $now ),
			'cron_stalled'     => $next && ( $now - (int) $next ) > $this->late_threshold(),
			'cron_disabled'    => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'load'             => $this->load_average(),
			'max_load'         => $settings['max_load'],
			'scan_in_progress' => $auditor ? $auditor->is_scan_in_progress() : false,
			'remaining'        => $auditor ? $auditor->remaining_in_queue() : 0,
			'auto_scans'       => null !== $this->rescan_interval(),
		);
	}

	/**
	 * Seconds between automatic scans per the "Automatic scans" setting, or
	 * null when they are turned off.
	 */
	public function rescan_interval(): ?int {
		$settings  = get_option( 'scvx_settings', array() );
		$frequency = is_array( $settings ) ? (string) ( $settings['advanced']['scan_frequency'] ?? 'daily' ) : 'daily';

		if ( 'manual' === $frequency ) {
			return null;
		}

		return 'weekly' === $frequency ? WEEK_IN_SECONDS : self::RESCAN_INTERVAL;
	}
}
