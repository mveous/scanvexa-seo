<?php
/**
 * Background scan throttling: time windows (WP timezone, overnight), per-run
 * budgets, overlapping runs, stalled cron, load, and cursor resume.
 */

use Scvx\Admin\Settings;
use Scvx\Cron\ScanWindow;
use Scvx\Cron\Scheduler;
use Scvx\SEO\Audit\BatchRunner;
use Scvx\SEO\Audit\BatchScanner;

if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() {
		return new DateTimeZone( $GLOBALS['scvx_tz'] ?? 'UTC' );
	}
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook ) {
		return $GLOBALS['scvx_next_scheduled'] ?? false;
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) {
		return abs( (int) $v );
	}
}

/** In-memory scanner with the same cursor and lock behavior as SiteAuditor. */
class Scvx_Fake_Scanner implements BatchScanner {
	public int $cursor = 0;
	public array $processed = array();
	public array $calls = array();
	public bool $locked = false;
	public $on_process = null;
	public $clock = null;

	public function __construct( public int $total = 25 ) {}

	public function is_scan_in_progress(): bool { return $this->remaining_in_queue() > 0; }
	public function get_latest_summary(): ?array { return null; }
	public function remaining_in_queue(): int { return max( 0, $this->total - $this->cursor ); }

	public function run_batch( int $batch_size = 50, int $time_budget = 0, bool $start_if_idle = true ): array {
		$this->calls[] = array( $batch_size, $time_budget );

		if ( $this->locked ) {
			return array( 'processed' => 0, 'remaining' => $this->remaining_in_queue(), 'finished' => false, 'locked' => true );
		}

		$this->locked = true;
		try {
			$ids   = array_slice( range( $this->cursor + 1, $this->total ), 0, $batch_size );
			$clock = $this->clock ?? static fn(): float => microtime( true );
			$run   = BatchRunner::run(
				$ids,
				function ( int $id ): bool {
					$this->processed[] = $id;
					if ( $this->on_process ) {
						( $this->on_process )( $id );
					}
					return true;
				},
				$time_budget > 0 ? $clock() + $time_budget : null,
				$clock
			);
			if ( $run['attempted'] ) {
				$this->cursor = max( $run['attempted'] );
			}
		} finally {
			$this->locked = false;
		}

		return array( 'processed' => $run['processed'], 'remaining' => $this->remaining_in_queue(), 'finished' => 0 === $this->remaining_in_queue(), 'locked' => false );
	}
}

function scvx_throttle_reset( array $advanced = array(), string $tz = 'UTC' ): void {
	scvx_reset_options();
	$GLOBALS['scvx_tz']             = $tz;
	$GLOBALS['scvx_next_scheduled'] = false;
	update_option( Settings::OPTION, array( 'advanced' => $advanced ) );
}

function scvx_ts( string $local, string $tz ): int {
	return ( new DateTimeImmutable( $local, new DateTimeZone( $tz ) ) )->getTimestamp();
}

scvx_test(
	'Window: overnight 22:00-06:00 is evaluated in the site timezone, not UTC',
	function () {
		$w = new ScanWindow( 22 * 60, 6 * 60, new DateTimeZone( 'Asia/Kolkata' ) );

		assert_true( $w->is_open( scvx_ts( '2026-06-10 23:00', 'Asia/Kolkata' ) ), '23:00 IST open (17:30 UTC would be closed if UTC were used)' );
		assert_true( $w->is_open( scvx_ts( '2026-06-11 02:30', 'Asia/Kolkata' ) ), 'after midnight still open' );
		assert_true( $w->is_open( scvx_ts( '2026-06-10 22:00', 'Asia/Kolkata' ) ), 'start is inclusive' );
		assert_true( ! $w->is_open( scvx_ts( '2026-06-11 06:00', 'Asia/Kolkata' ) ), 'end is exclusive' );
		assert_true( ! $w->is_open( scvx_ts( '2026-06-11 12:00', 'Asia/Kolkata' ) ), 'midday closed' );

		$utc = new ScanWindow( 22 * 60, 6 * 60, new DateTimeZone( 'UTC' ) );
		assert_true( ! $utc->is_open( scvx_ts( '2026-06-10 23:00', 'Asia/Kolkata' ) ), 'same instant is closed for a UTC site' );
	}
);

scvx_test(
	'Window: next_open / next_close across midnight and for same-day windows',
	function () {
		$tz = 'America/New_York';
		$w  = new ScanWindow( 22 * 60, 6 * 60, new DateTimeZone( $tz ) );

		assert_same( scvx_ts( '2026-06-10 22:00', $tz ), $w->next_open( scvx_ts( '2026-06-10 12:00', $tz ) ) );
		assert_same( scvx_ts( '2026-06-10 22:00', $tz ), $w->next_open( scvx_ts( '2026-06-10 06:00', $tz ) ), 'at close time -> opens that evening' );
		assert_same( scvx_ts( '2026-06-10 23:30', $tz ), $w->next_open( scvx_ts( '2026-06-10 23:30', $tz ) ), 'already open' );
		assert_same( scvx_ts( '2026-06-11 06:00', $tz ), $w->next_close( scvx_ts( '2026-06-10 23:30', $tz ) ), 'closes next morning' );
		assert_same( scvx_ts( '2026-06-10 06:00', $tz ), $w->next_close( scvx_ts( '2026-06-10 02:00', $tz ) ) );
		assert_same( null, $w->next_close( scvx_ts( '2026-06-10 12:00', $tz ) ), 'closed -> no close time' );

		$day = new ScanWindow( 9 * 60, 17 * 60, new DateTimeZone( $tz ) );
		assert_same( scvx_ts( '2026-06-11 09:00', $tz ), $day->next_open( scvx_ts( '2026-06-10 17:00', $tz ) ) );
		assert_same( scvx_ts( '2026-06-10 09:00', $tz ), $day->next_open( scvx_ts( '2026-06-10 03:00', $tz ) ) );
	}
);

scvx_test(
	'Window: DST spring-forward and fall-back keep the window on wall-clock time',
	function () {
		$tz = 'America/New_York';
		$w  = new ScanWindow( 2 * 60 + 30, 5 * 60, new DateTimeZone( $tz ) ); // 02:30 does not exist on 2026-03-08.

		$open = $w->next_open( scvx_ts( '2026-03-07 23:00', $tz ) );
		assert_true( $open > scvx_ts( '2026-03-07 23:00', $tz ), 'opens later' );
		assert_true( $w->is_open( $open ), 'resolved instant is inside the window' );

		$night = new ScanWindow( 22 * 60, 6 * 60, new DateTimeZone( $tz ) );
		// Fall back 2026-11-01: the night is 25 hours long but 01:30 (twice) is open both times.
		assert_true( $night->is_open( scvx_ts( '2026-11-01 00:30', $tz ) + 3600 ), 'first 01:30 EDT open' );
		assert_true( $night->is_open( scvx_ts( '2026-11-01 00:30', $tz ) + 7200 ), 'second 01:30 (EST) open' );
		assert_true( ! $night->is_open( scvx_ts( '2026-11-01 06:00', $tz ) ), 'closed at 06:00 EST' );
	}
);

scvx_test(
	'Window: start==end means unrestricted; malformed times are rejected',
	function () {
		$w = new ScanWindow( 0, 0, new DateTimeZone( 'UTC' ) );
		assert_true( $w->is_always_open() && $w->is_open( 12345 ) && null === $w->next_close( 12345 ) );
		assert_same( 90, ScanWindow::parse_time( '01:30' ) );
		assert_same( 90, ScanWindow::parse_time( '1:30' ) );
		foreach ( array( '', '24:00', '12:60', 'noon', '12', '12:5' ) as $bad ) {
			assert_same( null, ScanWindow::parse_time( $bad ), "reject '{$bad}'" );
		}
	}
);

scvx_test(
	'Scheduler: outside the window nothing runs and the reason is recorded; inside it runs with the configured budget',
	function () {
		$tz = 'America/New_York';
		scvx_throttle_reset( array( 'window_enabled' => true, 'window_start' => '22:00', 'window_end' => '06:00', 'max_posts_per_run' => 7, 'max_seconds_per_run' => 20 ), $tz );
		$scan = new Scvx_Fake_Scanner( 25 );
		$s    = new Scheduler( fn() => $scan );

		$noon = scvx_ts( '2026-06-10 12:00', $tz );
		$s->run_site_scan_tick( $noon );
		assert_same( array(), $scan->calls, 'scanner untouched while closed' );
		$st = $s->status( $noon );
		assert_same( 'paused', $st['last_run']['outcome'] );
		assert_same( 'outside_window', $st['last_run']['reason'] );
		assert_true( true === $st['window_enabled'] && false === $st['window_open'] );
		assert_same( scvx_ts( '2026-06-10 22:00', $tz ), $st['window_opens_at'], 'status shows next window' );

		$night = scvx_ts( '2026-06-10 23:00', $tz );
		$s->run_site_scan_tick( $night );
		assert_same( array( array( 7, 20 ) ), $scan->calls, 'budget passed through' );
		$st = $s->status( $night );
		assert_same( 'ran', $st['last_run']['outcome'] );
		assert_same( 7, $st['last_run']['processed'] );
		assert_same( 18, $st['last_run']['remaining'] );
		assert_same( scvx_ts( '2026-06-11 06:00', $tz ), $st['window_closes_at'] );
	}
);

scvx_test(
	'Scheduler: window disabled (default) behaves like before - one run of up to 100 posts, no time cap',
	function () {
		scvx_throttle_reset();
		$scan = new Scvx_Fake_Scanner( 250 );
		( new Scheduler( fn() => $scan ) )->run_site_scan_tick( 1000000 );
		assert_same( array( array( 100, 0 ) ), $scan->calls );
		assert_same( 100, count( $scan->processed ) );
	}
);

scvx_test(
	'Resume: paused ticks leave the cursor alone and a partial scan finishes with no duplicate or missed posts',
	function () {
		$tz = 'UTC';
		scvx_throttle_reset( array( 'window_enabled' => true, 'window_start' => '22:00', 'window_end' => '06:00', 'max_posts_per_run' => 10 ), $tz );
		$scan = new Scvx_Fake_Scanner( 25 );
		$s    = new Scheduler( fn() => $scan );

		$s->run_site_scan_tick( scvx_ts( '2026-06-10 22:00', $tz ) );
		assert_same( 10, $scan->cursor );
		$s->run_site_scan_tick( scvx_ts( '2026-06-10 22:15', $tz ) );
		assert_same( 20, $scan->cursor );

		// Daytime: paused, cursor and processed list unchanged.
		$before = $scan->processed;
		foreach ( array( '08:00', '08:15', '12:00' ) as $t ) {
			$s->run_site_scan_tick( scvx_ts( '2026-06-11 ' . $t, $tz ) );
		}
		assert_same( $before, $scan->processed );
		assert_same( 20, $scan->cursor );

		$s->run_site_scan_tick( scvx_ts( '2026-06-11 22:00', $tz ) );
		assert_same( range( 1, 25 ), $scan->processed, 'every post exactly once, in order' );
		assert_true( true === $s->status( scvx_ts( '2026-06-11 22:00', $tz ) )['last_run']['finished'] );
	}
);

scvx_test(
	'Resume: a time budget stops mid-batch, always makes progress, and the next run continues after the last attempted post',
	function () {
		scvx_throttle_reset( array( 'max_posts_per_run' => 50, 'max_seconds_per_run' => 5 ) );
		$scan = new Scvx_Fake_Scanner( 12 );
		$t    = 100.0;
		$scan->clock = function () use ( &$t ): float { return $t; };
		// Each post "takes" 2 seconds: with a 5 s budget a run handles 3 posts (0s,2s,4s; stops at 6s).
		$scan->on_process = function () use ( &$t ) { $t += 2.0; };
		$s = new Scheduler( fn() => $scan );

		$s->run_site_scan_tick( 1000 );
		assert_same( array( 1, 2, 3 ), $scan->processed );
		assert_same( 3, $scan->cursor );

		for ( $i = 0; $i < 6 && $scan->remaining_in_queue() > 0; $i++ ) {
			$s->run_site_scan_tick( 2000 + $i );
		}
		assert_same( range( 1, 12 ), $scan->processed, 'no duplicates, no gaps' );

		// A budget smaller than one post still processes one post.
		$r = BatchRunner::run( array( 5, 6, 7 ), fn( $id ) => true, 99.0, fn() => 100.0 );
		assert_same( array( 5 ), $r['attempted'] );
		assert_true( $r['stopped_early'] );
	}
);

scvx_test(
	'BatchRunner: a failing post is counted and not retried within the run; cursor moves past it',
	function () {
		$r = BatchRunner::run( array( 1, 2, 3 ), function ( int $id ) { if ( 2 === $id ) { throw new RuntimeException( 'boom' ); } return 3 !== $id; } );
		assert_same( array( 1, 2, 3 ), $r['attempted'] );
		assert_same( 1, $r['processed'] );
		assert_same( 1, $r['failed'] );
		assert_same( 1, $r['skipped'] );
		assert_true( ! $r['stopped_early'] );
	}
);

scvx_test(
	'Overlap: a tick that fires while a batch is running is locked out and does no duplicate work',
	function () {
		scvx_throttle_reset( array( 'max_posts_per_run' => 5 ) );
		$scan = new Scvx_Fake_Scanner( 10 );
		$s    = new Scheduler( fn() => $scan );
		$fired = false;
		$scan->on_process = function ( int $id ) use ( &$fired, $s ) {
			if ( 2 === $id && ! $fired ) {
				$fired = true;
				$s->run_site_scan_tick( 5000 ); // Second cron tick arrives mid-batch.
			}
		};

		$s->run_site_scan_tick( 4000 );

		assert_same( array( 1, 2, 3, 4, 5 ), $scan->processed, 'processed once each despite the overlap' );
		assert_same( 2, count( $scan->calls ), 'second tick did reach the scanner and was refused by its lock' );
		assert_same( 'ran', $s->status( 6000 )['last_work']['outcome'] );
		assert_true( 'locked' === $s->status( 6000 )['last_work']['outcome'] || 5 === $s->status( 6000 )['last_work']['processed'] );

		$s->run_site_scan_tick( 7000 );
		assert_same( range( 1, 10 ), $scan->processed );
	}
);

scvx_test(
	'Stalled cron: with the option on, a tick arriving long after the previous one pauses once, then work resumes when cron is on time',
	function () {
		scvx_throttle_reset( array( 'pause_on_stalled_cron' => true ) );
		$scan = new Scvx_Fake_Scanner( 300 );
		$s    = new Scheduler( fn() => $scan );

		$s->run_site_scan_tick( 10000 );                    // First tick ever: runs.
		assert_same( 100, $scan->cursor );
		$s->run_site_scan_tick( 10000 + 900 );              // On schedule: runs.
		assert_same( 200, $scan->cursor );

		$s->run_site_scan_tick( 10900 + 3 * HOUR_IN_SECONDS ); // Cron was dead for 3 h.
		assert_same( 200, $scan->cursor, 'paused' );
		assert_same( 'cron_unreliable', $s->status( 30000 )['last_run']['reason'] );

		$s->run_site_scan_tick( 10900 + 3 * HOUR_IN_SECONDS + 900 ); // Back on schedule.
		assert_same( 300, $scan->cursor );
		assert_same( range( 1, 300 ), $scan->processed );
	}
);

scvx_test(
	'Stalled cron: option off never pauses; status flags an overdue scheduled event',
	function () {
		scvx_throttle_reset();
		$scan = new Scvx_Fake_Scanner( 300 );
		$s    = new Scheduler( fn() => $scan );
		$s->run_site_scan_tick( 10000 );
		$s->run_site_scan_tick( 10000 + 5 * HOUR_IN_SECONDS );
		assert_same( 200, $scan->cursor, 'ran both times' );

		$GLOBALS['scvx_next_scheduled'] = 1000;
		assert_true( true === $s->status( 1000 + 2 * HOUR_IN_SECONDS )['cron_stalled'] );
		assert_true( false === $s->status( 1000 + 10 * MINUTE_IN_SECONDS )['cron_stalled'] );
	}
);

scvx_test(
	'Server load: pauses above the limit, ignores unknown load, off when limit is 0',
	function () {
		scvx_throttle_reset( array( 'max_load' => 4 ) );
		$scan = new Scvx_Fake_Scanner( 300 );
		$s    = new Scheduler( fn() => $scan );

		add_filter( 'scvx/cron_load_average', fn() => 9.5 );
		$s->run_site_scan_tick( 100 );
		assert_same( 0, $scan->cursor );
		assert_same( 'server_load', $s->status( 100 )['last_run']['reason'] );

		$GLOBALS['scvx_filters']['scvx/cron_load_average'] = array();
		add_filter( 'scvx/cron_load_average', fn() => 1.0 );
		$s->run_site_scan_tick( 1000 );
		assert_same( 100, $scan->cursor, 'runs once load drops' );

		$GLOBALS['scvx_filters']['scvx/cron_load_average'] = array();
		add_filter( 'scvx/cron_load_average', fn() => null );
		$s->run_site_scan_tick( 2000 );
		assert_same( 200, $scan->cursor, 'unknown load never blocks' );

		scvx_throttle_reset( array( 'max_load' => 0 ) );
		add_filter( 'scvx/cron_load_average', fn() => 99.0 );
		$scan2 = new Scvx_Fake_Scanner( 50 );
		( new Scheduler( fn() => $scan2 ) )->run_site_scan_tick( 100 );
		assert_same( 50, $scan2->cursor, 'limit 0 disables the check' );
	}
);

scvx_test(
	'Scheduler: idle ticks never start a scan even with a legacy daily schedule',
	function () {
		scvx_throttle_reset( array( 'scan_frequency' => 'daily' ) );
		$scan = new Scvx_Fake_Scanner( 0 );
		$s    = new Scheduler( fn() => $scan );
		$s->run_site_scan_tick( 100 );
		assert_same( array(), $scan->calls );
		assert_same( 'idle', $s->status( 100 )['last_run']['outcome'] );
	}
);

scvx_test(
	'Settings: throttle fields are validated and clamped on save',
	function () {
		scvx_throttle_reset();
		$m = new ReflectionMethod( Settings::class, 'sanitize_advanced' );
		$m->setAccessible( true );
		$c = $m->invoke( new Settings(), array( 'window_enabled' => '1', 'window_start' => '9:05', 'window_end' => '25:99', 'max_posts_per_run' => '99999', 'max_seconds_per_run' => '-5', 'max_load' => '-3', 'pause_on_stalled_cron' => '1' ) );

		assert_same( '09:05', $c['window_start'] );
		assert_same( '06:00', $c['window_end'], 'invalid time falls back to default' );
		assert_same( 500, $c['max_posts_per_run'] );
		assert_same( 5, $c['max_seconds_per_run'] );
		assert_same( 0.0, $c['max_load'] );
		assert_true( true === $c['window_enabled'] && true === $c['pause_on_stalled_cron'] );
		assert_true( ! array_key_exists( 'scan_frequency', $c ) );

		$d = $m->invoke( new Settings(), array() );
		assert_true( false === $d['window_enabled'] && 100 === $d['max_posts_per_run'] );
	}
);
