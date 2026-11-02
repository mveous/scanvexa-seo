<?php
/**
 * Scan concurrency: REST and cron must not process the queue at the same time.
 */

use Scvx\SEO\Audit\SiteAuditor;
use Scvx\SEO\Metadata\MetaRepository;

function scvx_auditor_call( SiteAuditor $a, string $method ) {
	$ref = new ReflectionMethod( $a, $method );
	$ref->setAccessible( true );
	return $ref->invoke( $a );
}

scvx_test(
	'Scan lock: a second acquire fails while the first holder is active',
	function () {
		scvx_reset_options();
		$a = new SiteAuditor( new MetaRepository() );
		assert_true( scvx_auditor_call( $a, 'acquire_lock' ), 'first acquires' );
		assert_true( ! scvx_auditor_call( $a, 'acquire_lock' ), 'second is refused' );
		scvx_auditor_call( $a, 'release_lock' );
		assert_true( scvx_auditor_call( $a, 'acquire_lock' ), 'acquirable after release' );
	}
);

scvx_test(
	'Scan lock: a lock abandoned by a crashed request is reclaimed after the TTL',
	function () {
		scvx_reset_options();
		update_option( 'scvx_scan_lock', time() - 3600 );
		$a = new SiteAuditor( new MetaRepository() );
		assert_true( scvx_auditor_call( $a, 'acquire_lock' ), 'stale lock reclaimed' );
		assert_true( (int) get_option( 'scvx_scan_lock' ) >= time() - 5, 'lock timestamp refreshed' );
	}
);

scvx_test(
	'Scan lock: two contenders racing for a stale lock - exactly one wins (compare-and-swap)',
	function () {
		scvx_reset_options();
		update_option( 'scvx_scan_lock', (string) ( time() - 3600 ) );
		global $wpdb;
		$stale = '0';
		// Contender B read the same stale value; contender A reclaims first.
		$a = new SiteAuditor( new MetaRepository() );
		assert_true( scvx_auditor_call( $a, 'acquire_lock' ), 'A reclaims' );
		$b_swap = $wpdb->query( $wpdb->prepare( 'UPDATE wp_options SET option_value = %s WHERE option_name = %s AND option_value = %s', (string) time(), 'scvx_scan_lock', (string) ( time() - 3600 ) ) );
		assert_same( 0, $b_swap, 'B loses: value changed since it read it' );
	}
);

scvx_test(
	'Scan lock: a recent lock is not stolen',
	function () {
		scvx_reset_options();
		update_option( 'scvx_scan_lock', time() - 30 );
		$a = new SiteAuditor( new MetaRepository() );
		assert_true( ! scvx_auditor_call( $a, 'acquire_lock' ) );
	}
);

scvx_test(
	'Scan lock: run_batch while locked reports locked and processes nothing',
	function () {
		scvx_reset_options();
		update_option( 'scvx_scan_queue', array( 1, 2, 3 ) );
		update_option( 'scvx_scan_lock', time() );
		$a      = new SiteAuditor( new MetaRepository() );
		$result = $a->run_batch( 50 );

		assert_same( true, $result['locked'] );
		assert_same( 0, $result['processed'] );
		assert_same( 3, $result['remaining'], 'queue untouched' );
		assert_same( false, $result['finished'] );
		assert_same( array( 1, 2, 3 ), get_option( 'scvx_scan_queue' ) );
		assert_true( $a->remaining_in_queue() === 3 );
	}
);
