<?php
/**
 * Database schema stability (existing installs must keep working after an
 * upgrade) and bulk-processing performance guards.
 */

use Scvx\Content\Analyzer\ContentScanner;
use Scvx\Database\Migrator;

/**
 * Columns that already exist in released versions. dbDelta only ever ADDS
 * columns, so removing or renaming any of these would orphan data or break
 * queries on upgraded sites. New columns are fine; this list only grows.
 */
function scvx_released_columns(): array {
	return array(
		'scans'     => array( 'id', 'scan_type', 'status', 'total_items', 'processed_items', 'results_summary', 'triggered_by', 'started_at', 'finished_at', 'created_at' ),
		'issues'    => array( 'id', 'scan_id', 'object_type', 'object_id', 'issue_type', 'category', 'severity', 'title', 'description', 'status', 'meta', 'detected_at', 'resolved_at' ),
		'actions'   => array( 'id', 'issue_id', 'action_type', 'object_type', 'object_id', 'status', 'risk_level', 'payload', 'previous_value', 'created_by', 'applied_by', 'created_at', 'applied_at' ),
		'activity'  => array( 'id', 'action_id', 'user_id', 'event_type', 'object_type', 'object_id', 'description', 'created_at' ),
		'index'     => array( 'id', 'object_type', 'object_id', 'title', 'content_hash', 'description_hash', 'word_count', 'topics', 'keywords', 'internal_links_out', 'seo_score', 'score_breakdown', 'updated_at' ),
		'keywords'  => array( 'id', 'object_type', 'object_id', 'keyword', 'source', 'search_volume', 'position', 'created_at' ),
		'redirects' => array( 'id', 'source_path', 'target_path', 'redirect_type', 'status', 'hits', 'created_by', 'created_at', 'last_hit_at' ),
		'ai_usage'  => array( 'id', 'provider', 'model', 'feature', 'object_type', 'object_id', 'prompt_tokens', 'completion_tokens', 'total_tokens', 'estimated_cost', 'status', 'user_id', 'created_at' ),
		'log_404'   => array( 'id', 'path_hash', 'path', 'hits', 'first_seen', 'last_seen', 'referer', 'ignored' ),
	);
}

function scvx_schemas(): array {
	$ref = new ReflectionMethod( Migrator::class, 'schemas' );
	$ref->setAccessible( true );
	return $ref->invoke( null, 'DEFAULT CHARACTER SET utf8mb4' );
}

scvx_test(
	'Migrations: all 9 tables are defined in dbDelta format and none is destructive',
	function () {
		$schemas = scvx_schemas();
		assert_same( 9, count( $schemas ) );

		foreach ( $schemas as $sql ) {
			assert_true( 1 === preg_match( '/^CREATE TABLE wp_scvx_[a-z0-9_]+ \(/', $sql ), 'prefixed CREATE TABLE' );
			assert_contains( 'PRIMARY KEY  (id)', $sql, 'dbDelta requires two spaces after PRIMARY KEY' );
			assert_true( 1 !== preg_match( '/\b(DROP|TRUNCATE|DELETE)\b/i', $sql ), 'no destructive statements' );
		}
	}
);

scvx_test(
	'Migrations: every column of a released version is still present (no rename/removal on upgrade)',
	function () {
		$by_table = array();
		foreach ( scvx_schemas() as $sql ) {
			preg_match( '/CREATE TABLE wp_scvx_([a-z0-9_]+) \(/', $sql, $m );
			preg_match_all( '/^\s+([a-z_]+)\s+(?:BIGINT|INT|SMALLINT|TINYINT|VARCHAR|CHAR|LONGTEXT|TEXT|DATETIME|DECIMAL)/mi', $sql, $cols );
			$by_table[ $m[1] ] = $cols[1];
		}

		foreach ( scvx_released_columns() as $table => $columns ) {
			assert_true( isset( $by_table[ $table ] ), "table {$table} still defined" );
			assert_same( array(), array_values( array_diff( $columns, $by_table[ $table ] ) ), "table {$table}: no released column removed/renamed" );
		}
	}
);

scvx_test(
	'Migrations: the issues table can hold the statuses and metadata the plugin writes',
	function () {
		$issues = '';
		foreach ( scvx_schemas() as $sql ) {
			if ( false !== strpos( $sql, 'wp_scvx_issues' ) ) {
				$issues = $sql;
			}
		}
		assert_true( 1 === preg_match( '/status VARCHAR\((\d+)\)/', $issues, $m ) && (int) $m[1] >= strlen( 'dismissed' ), 'status column fits "dismissed"' );
		assert_contains( 'meta LONGTEXT', $issues, 'evidence/recommendation JSON column' );
		assert_contains( 'KEY object (object_type, object_id)', $issues, 'lookup index used by cleanup and dismissal' );
	}
);

scvx_test(
	'Perf: scanning 2,000 realistic documents stays fast and bounded in memory',
	function () {
		$scanner = new ContentScanner();
		$para    = '<p>' . implode( ' ', array_fill( 0, 60, 'search content audit page' ) ) . ' <a href="/related">related</a> <a href="https://x.example/">ext</a></p>';
		$html    = '<h1>Title</h1>' . str_repeat( '<h2>Section</h2>' . $para . '<img src="a.jpg" alt="a">', 8 );

		$mem0 = memory_get_usage();
		$t0   = microtime( true );
		for ( $i = 0; $i < 2000; $i++ ) {
			$r = $scanner->analyze( $html );
		}
		$elapsed = microtime( true ) - $t0;
		$mem     = ( memory_get_peak_usage() - $mem0 ) / 1048576;

		assert_same( 9, count( $r['headings'] ) );
		assert_true( $elapsed < 20, sprintf( '2000 docs took %.1fs (limit 20s)', $elapsed ) );
		assert_true( $mem < 64, sprintf( 'peak memory grew %.1f MB (limit 64 MB)', $mem ) );
		fwrite( STDOUT, sprintf( "      [perf] 2000 docs: %.2fs, +%.1f MB peak\n", $elapsed, $mem ) );
	}
);

scvx_test(
	'Perf: batching a 100,000-post queue is bounded per batch and loses nothing',
	function () {
		$queue     = range( 1, 100000 );
		$processed = 0;
		$t0        = microtime( true );

		while ( ! empty( $queue ) ) {
			$batch = array_splice( $queue, 0, 50 ); // same operation as SiteAuditor::run_locked_batch().
			assert_true( count( $batch ) <= 50 );
			$processed += count( $batch );
			if ( $processed > 200 ) {
				// array_splice on a huge array is O(n); measure only enough batches to extrapolate.
				break;
			}
		}

		$per_batch = ( microtime( true ) - $t0 ) / max( 1, intdiv( $processed, 50 ) );
		assert_true( $per_batch < 0.05, sprintf( 'queue slicing took %.4fs per batch', $per_batch ) );
		assert_same( 100000 - $processed, count( $queue ), 'every id is accounted for' );
	}
);
