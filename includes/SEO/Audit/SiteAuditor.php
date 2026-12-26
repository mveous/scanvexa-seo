<?php
/**
 * Full-site SEO scanner. Runs in small batches (never a single expensive
 * synchronous pass over the whole site) so it's safe to call from a REST
 * request (one batch, for instant dashboard feedback).
 *
 * @package Scvx\SEO\Audit
 */

namespace Scvx\SEO\Audit;

use Scvx\Admin\Settings;
use Scvx\Content\Analyzer\ContentScanner;
use Scvx\Content\Analyzer\SeoAnalyzer;
use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Database\Migrator;
use Scvx\Schema\SchemaGenerator;
use Scvx\SEO\Metadata\MetaRepository;
use Scvx\SEO\Templates\SearchAppearance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SiteAuditor implements Registrable, BatchScanner {

	/**
	 * Legacy (<= 1.0.3) full list of post IDs still to scan. No longer written;
	 * only read once to migrate a scan that was in progress during an upgrade.
	 */
	private const QUEUE_OPTION       = 'scvx_scan_queue';
	/**
	 * Bounded scan state: array{cursor:int,boundary:int,post_types:string[]}.
	 * A scan covers published posts of post_types with cursor < ID <= boundary,
	 * in ascending ID order. boundary is the highest matching ID when the scan
	 * started, so posts published mid-scan wait for the next scan instead of
	 * extending (or duplicating into) this one.
	 *
	 * While a batch runs, "current" is the post being read and "done" how many of
	 * the batch came before it: see recover_from_crash().
	 */
	private const STATE_OPTION       = 'scvx_scan_state';
	private const ACCUMULATOR_OPTION = 'scvx_scan_accumulator';
	private const CURRENT_SCAN_OPTION = 'scvx_current_scan_id';
	private const SUMMARY_OPTION     = 'scvx_last_scan_summary';
	private const LOCK_OPTION        = 'scvx_scan_lock';
	private const LOCK_TTL           = 300; // Seconds before a lock is considered abandoned.

	/** Links, images or headings stored with one finding. */
	private const MAX_EVIDENCE = 50;

	/** Days that applied fixes stay in the "Resolved" list. */
	private const KEEP_RESOLVED_DAYS = 365;

	private const CATEGORY_WEIGHTS = array(
		'technical' => 20,
		'on_page'   => 25,
		'content'   => 25,
		'schema'    => 15,
		'images'    => 15,
	);

	private MetaRepository $repository;

	private SeoAnalyzer $analyzer;

	private ContentScanner $scanner;

	private SearchAppearance $appearance;

	private LinkResolver $links;

	private bool $holds_lock = false;

	public function __construct( MetaRepository $repository ) {
		$this->repository = $repository;
		$this->analyzer   = new SeoAnalyzer();
		$this->scanner    = new ContentScanner();
		$this->appearance = new SearchAppearance();
		$this->links      = new LinkResolver();
	}

	public function register(): void {
		add_action( 'before_delete_post', array( $this, 'forget_post' ) );
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
	}

	/**
	 * A post that stops being published must not linger in the audit index
	 * (where it would still count towards "duplicate" groups) or the open
	 * issue list.
	 */
	public function on_status_change( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( 'publish' === $old_status && 'publish' !== $new_status ) {
			$this->forget_post( (int) $post->ID );
		}
	}

	/**
	 * Remove a post's audit index row and issues. Scan history, activity and
	 * the post itself are untouched.
	 */
	public function forget_post( int $post_id ): void {
		global $wpdb;

		$object_type = get_post_type( $post_id );
		if ( ! $object_type ) {
			return;
		}

		$where        = array(
			'object_type' => $object_type,
			'object_id'   => $post_id,
		);
		$where_format = array( '%s', '%d' );

		$wpdb->delete( Migrator::table( 'index' ), $where, $where_format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table from Migrator::table(), no core API exists.
		if ( $wpdb->delete( Migrator::table( 'issues' ), $where, $where_format ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table from Migrator::table(), no core API exists.
			$this->refresh_open_counts();
		}
	}

	/** Keep the numbers on the dashboard right between two scans. */
	private function refresh_open_counts(): void {
		$summary = $this->get_latest_summary();
		if ( null !== $summary ) {
			$summary['issues_by_severity'] = $this->count_open_issues_by_severity();
			update_option( self::SUMMARY_OPTION, $summary, false );
		}
	}

	public function is_scan_in_progress(): bool {
		return null !== $this->read_state();
	}

	public function active_scan_category(): ?string {
		return $this->read_state()['category'] ?? null;
	}

	/** Last completed scan of this scope, in UTC. */
	public function last_completed_scan_at( string $category ): ?string {
		global $wpdb;

		$table = Migrator::table( 'scans' );
		$finished_at = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			$wpdb->prepare(
				"SELECT finished_at FROM {$table} WHERE scan_type = %s AND status = %s AND finished_at IS NOT NULL ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from Migrator::table().
				'' === $category ? 'full_site' : $category,
				'completed'
			)
		);

		if ( is_string( $finished_at ) && '' !== $finished_at ) {
			return $finished_at;
		}

		return '' === $category ? ( $this->get_latest_summary()['last_scan_at'] ?? null ) : null;
	}

	/**
	 * Current scan state, or null when no scan is in progress. A scan queued by
	 * the pre-cursor version is translated in memory (no write) so read-only
	 * callers such as the dashboard see it too.
	 *
	 * @return array{cursor:int,boundary:int,post_types:string[],category:string,current:int,done:int}|null
	 */
	private function read_state(): ?array {
		$state = get_option( self::STATE_OPTION, null );
		if ( is_array( $state ) && isset( $state['cursor'], $state['boundary'], $state['post_types'] ) ) {
			return array(
				'cursor'     => (int) $state['cursor'],
				'boundary'   => (int) $state['boundary'],
				'post_types' => array_values( array_map( 'strval', (array) $state['post_types'] ) ),
				'category'   => (string) ( $state['category'] ?? '' ),
				'current'    => (int) ( $state['current'] ?? 0 ),
				'done'       => (int) ( $state['done'] ?? 0 ),
			);
		}

		$legacy = get_option( self::QUEUE_OPTION, array() );
		if ( ! is_array( $legacy ) || empty( $legacy ) ) {
			return null;
		}

		// The old queue was the remaining IDs in ascending order, so everything
		// below its first entry is already done and its last entry was the
		// scan's upper bound. Its post-type filter is not recorded; the current
		// settings apply to the remainder.
		$ids = array_map( 'intval', $legacy );

		return array(
			'cursor'     => max( 0, min( $ids ) - 1 ),
			'boundary'   => max( $ids ),
			'post_types' => $this->scannable_post_types(),
			'category'   => '',
			'current'    => 0,
			'done'       => 0,
		);
	}

	/**
	 * Persist a legacy queue as cursor state and drop the queue option.
	 * Called under the scan lock, before the first batch after an upgrade.
	 */
	private function migrate_legacy_queue(): void {
		if ( ! is_array( get_option( self::STATE_OPTION, null ) ) ) {
			$state = $this->read_state();
			if ( null !== $state ) {
				update_option( self::STATE_OPTION, $state, false );
			}
		}

		if ( false !== get_option( self::QUEUE_OPTION, false ) ) {
			delete_option( self::QUEUE_OPTION );
		}
	}

	/**
	 * @return string[]
	 */
	private function scannable_post_types(): array {
		$settings   = get_option( Settings::OPTION, array() );
		$excluded   = (array) ( $settings['sitemap']['exclude_post_types'] ?? array() );
		$post_types = array_diff( get_post_types( array( 'public' => true ), 'names' ), $excluded );
		unset( $post_types['attachment'] );

		return array_values( $post_types );
	}

	/**
	 * Published post IDs in (cursor, boundary], ascending. Keyset pagination on
	 * the primary key: stable under inserts/deletes and never re-reads a page.
	 *
	 * @param array{cursor:int,boundary:int,post_types:string[]} $state
	 *
	 * @return int[]
	 */
	private function fetch_ids( array $state, int $limit ): array {
		global $wpdb;

		if ( empty( $state['post_types'] ) || $limit < 1 ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $state['post_types'] ), '%s' ) );
		$args         = array_merge( $state['post_types'], array( $state['cursor'], $state['boundary'], $limit ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- core posts table; $placeholders is a runtime-built '%s,%s' list matching the post types; keyset paging has no WP_Query equivalent.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders}) AND ID > %d AND ID <= %d ORDER BY ID ASC LIMIT %d",
				...$args
			)
		);
		// phpcs:enable

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * @param array{cursor:int,boundary:int,post_types:string[]} $state
	 */
	private function count_remaining( array $state ): int {
		global $wpdb;

		if ( empty( $state['post_types'] ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $state['post_types'] ), '%s' ) );
		$args         = array_merge( $state['post_types'], array( $state['cursor'], $state['boundary'] ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see fetch_ids().
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders}) AND ID > %d AND ID <= %d",
				...$args
			)
		);
		// phpcs:enable
	}

	/**
	 * Process the next batch. Only callers that allow a new scan can start
	 * one when no queue exists.
	 *
	 * @param int    $batch_size    Maximum number of posts to fetch for this batch.
	 * @param int    $time_budget   Time to spend processing posts in seconds, or zero for no limit.
	 * @param bool   $start_if_idle Whether the caller can start a new scan.
	 * @param string $category      Issue category to scan. An empty string scans the whole site.
	 * @param int    $scan_id       ID of the active scan when continuing a previous request.
	 * @return array Batch progress, or a scope conflict if another scan owns the queue.
	 */
	public function run_batch(
		int $batch_size = 50,
		int $time_budget = 0,
		bool $start_if_idle = true,
		string $category = '',
		int $scan_id = 0
	): array {
		// REST and cron can both call this; the lock stops them processing the
		// same queue slice (and double-counting it) at the same time.
		if ( ! $this->acquire_lock() ) {
			return array(
				'processed' => 0,
				'failed'    => 0,
				'skipped'   => 0,
				'remaining' => $this->remaining_in_queue(),
				'finished'  => false,
				'locked'    => true,
			);
		}

		$this->holds_lock = true;
		// "finally" does not run when a page ends PHP while it is read (a fatal error, or exit in a shortcode).
		register_shutdown_function(
			function (): void {
				$this->release_lock();
			}
		);

		try {
			return $this->run_locked_batch( $batch_size, $time_budget, $start_if_idle, $category, $scan_id );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * The last request ended while it was reading a post. Count that post as failed
	 * and go on after it: starting the batch again would end the same way every time.
	 *
	 * @param array<string,mixed> $state
	 * @return array<string,mixed>
	 */
	private function recover_from_crash( array $state ): array {
		$this->bump_processed_count( $state['done'] + 1 );
		$this->bump_accumulator_counts( 1, 0 );

		$state = array_merge( $state, array( 'cursor' => $state['current'], 'current' => 0, 'done' => 0 ) );
		update_option( self::STATE_OPTION, $state, false );

		return $state;
	}

	/**
	 * @return array{processed:int,failed:int,skipped:int,remaining:int,finished:bool,locked:bool}
	 */
	private function run_locked_batch( int $batch_size, int $time_budget, bool $start_if_idle, string $category, int $scan_id ): array {
		$this->migrate_legacy_queue();

		$state        = $this->read_state();
		$current_scan = (int) get_option( self::CURRENT_SCAN_OPTION, 0 );
		// A continuation must match the active category and, when supplied, the scan ID.
		if ( null !== $state && ( $state['category'] !== $category || ( $scan_id && $scan_id !== $current_scan ) ) ) {
			return array( 'scope_conflict' => true );
		}
		if ( null === $state ) {
			if ( ! $start_if_idle || $scan_id ) {
				return array(
					'processed' => 0,
					'failed'    => 0,
					'skipped'   => 0,
					'remaining' => 0,
					'finished'  => true,
					'locked'    => false,
				);
			}
			$state = $this->start_new_scan( $category );
			$current_scan = (int) get_option( self::CURRENT_SCAN_OPTION, 0 );
		} elseif ( $state['current'] ) {
			$state = $this->recover_from_crash( $state );
		}

		$batch = $this->fetch_ids( $state, max( 1, $batch_size ) );

		$run = BatchRunner::run(
			$batch,
			function ( int $post_id ) use ( &$state, $category ): bool {
				if ( $state['current'] ) {
					$state['cursor'] = $state['current'];
					++$state['done'];
				}
				$state['current'] = $post_id;
				update_option( self::STATE_OPTION, $state, false );

				return $this->process_post( $post_id, $category );
			},
			$time_budget > 0 ? microtime( true ) + $time_budget : null
		);

		$processed = $run['processed'];
		$failed    = $run['failed'];
		$skipped   = $run['skipped'];

		// Resume after the last post actually attempted: if the time budget cut
		// the slice short, the untouched tail is fetched again next run.
		if ( ! empty( $run['attempted'] ) ) {
			$state['cursor'] = max( $run['attempted'] );
		}
		$state['current'] = 0;
		$state['done']    = 0;

		$remaining = $this->count_remaining( $state );
		$finished  = 0 === $remaining;

		if ( ! $finished ) {
			update_option( self::STATE_OPTION, $state, false );
		}
		$this->bump_processed_count( count( $run['attempted'] ) );
		$this->bump_accumulator_counts( $failed, $skipped );

		if ( $finished ) {
			$this->finalize_scan( $category ); // Also clears the scan state.
		}

		return array(
			'processed' => $processed,
			'failed'    => $failed,
			'skipped'   => $skipped,
			'remaining' => $remaining,
			'finished'  => $finished,
			'locked'    => false,
			'scan_id'   => $current_scan,
		);
	}

	/**
	 * Atomic lock, using the same technique as WP_Upgrader::create_lock():
	 * a single INSERT IGNORE succeeds for exactly one caller (add_option() is
	 * check-then-insert and would let two simultaneous requests both win).
	 * A lock older than LOCK_TTL is treated as abandoned by a crashed request
	 * and reclaimed with a compare-and-swap UPDATE so only one contender wins.
	 */
	private function acquire_lock(): bool {
		global $wpdb;

		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$now = (string) time();

			$created = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock row in the core options table; no core API provides an atomic insert-if-absent.
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
					self::LOCK_OPTION,
					$now,
					'no'
				)
			);

			if ( $created ) {
				return true;
			}

			$held = (string) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must bypass the options cache to see the live lock row.
				$wpdb->prepare(
					"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
					self::LOCK_OPTION
				)
			);

			if ( '' === $held ) {
				continue; // Released between our INSERT and SELECT: try once more.
			}

			if ( ( (int) $now - (int) $held ) < self::LOCK_TTL ) {
				return false;
			}

			return (bool) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-swap reclaim of a stale lock.
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
					$now,
					self::LOCK_OPTION,
					$held
				)
			);
		}

		return false;
	}

	private function release_lock(): void {
		if ( $this->holds_lock ) {
			$this->holds_lock = false;
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Posts still waiting in the current scan's queue.
	 */
	public function remaining_in_queue(): int {
		$state = $this->read_state();

		return null === $state ? 0 : $this->count_remaining( $state );
	}

	private function bump_accumulator_counts( int $failed, int $skipped ): void {
		if ( 0 === $failed && 0 === $skipped ) {
			return;
		}

		$acc = get_option( self::ACCUMULATOR_OPTION, array() );
		if ( empty( $acc ) ) {
			return;
		}

		$acc['failed']  = (int) ( $acc['failed'] ?? 0 ) + $failed;
		$acc['skipped'] = (int) ( $acc['skipped'] ?? 0 ) + $skipped;

		update_option( self::ACCUMULATOR_OPTION, $acc, false );
	}

	/**
	 * @return array{cursor:int,boundary:int,post_types:string[],category:string,current:int,done:int}
	 */
	private function start_new_scan( string $category ): array {
		global $wpdb;

		$post_types = $this->scannable_post_types();
		$state      = array(
			'cursor'     => 0,
			'boundary'   => 0,
			'post_types' => $post_types,
			'category'   => $category,
			'current'    => 0,
			'done'       => 0,
		);

		$total = 0;
		if ( ! empty( $post_types ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

			// One aggregate row instead of every ID: bounded memory at any site size.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see fetch_ids().
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT MAX(ID) AS max_id, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders})", ...$post_types ), ARRAY_A );
			if ( is_array( $row ) ) {
				$state['boundary'] = (int) $row['max_id'];
				$total             = (int) $row['total'];
			}
		}

		update_option( self::STATE_OPTION, $state, false );
		update_option(
			self::ACCUMULATOR_OPTION,
			array(
				'count'                => 0,
				'sum_title'            => 0,
				'sum_description'      => 0,
				'sum_keyword'          => 0,
				'sum_headings'         => 0,
				'sum_content'          => 0,
				'sum_images'           => 0,
				'sum_links'            => 0,
				'sum_readability'      => 0,
				'posts_with_broken_links' => 0,
			),
			false
		);

		$table = Migrator::table( 'scans' );

		// A scan row still 'running' here belongs to a scan whose queue is gone
		// (interrupted/reset); retire it so history never shows a stuck scan.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists.
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, finished_at = %s WHERE status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				'abandoned',
				current_time( 'mysql', true ),
				'running'
			)
		);

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is from Migrator::table(), custom plugin table, no core API exists.
			$table,
			array(
				'scan_type'    => '' === $category ? 'full_site' : $category,
				'status'       => 'running',
				'total_items'  => $total,
				'processed_items' => 0,
				'triggered_by' => wp_doing_cron() || ! get_current_user_id() ? 'cron' : 'user',
				'started_at'   => current_time( 'mysql', true ),
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);

		update_option( self::CURRENT_SCAN_OPTION, (int) $wpdb->insert_id, false );

		return $state;
	}

	private function bump_processed_count( int $delta ): void {
		global $wpdb;

		$scan_id = (int) get_option( self::CURRENT_SCAN_OPTION, 0 );
		if ( ! $scan_id ) {
			return;
		}

		$table = Migrator::table( 'scans' );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists; caching is a possible future optimization.
			$wpdb->prepare(
				"UPDATE {$table} SET processed_items = processed_items + %d WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$delta,
				$scan_id
			)
		);
	}

	/**
	 * @return bool True if the post was scanned, false if it no longer exists.
	 */
	private function process_post( int $post_id, string $category ): bool {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return false;
		}

		$full = '' === $category;
		$html = '';
		$structure = array();
		if ( 'schema' !== $category ) {
			$html      = Text::render( $post );
			$structure = $this->scanner->analyze( $html );
		}
		$broken = $full || 'technical' === $category ? $this->find_broken_links( $structure['links'], (string) get_permalink( $post ) ) : array();

		$title = '';
		$description = '';
		if ( $full || 'on_page' === $category ) {
			// As visitors see them: a field can contain variables such as %title%.
			$title       = $this->appearance->resolve_for_post( $post, (string) $this->repository->get( $post_id, 'title' ) );
			$title       = '' !== $title ? $title : Text::plain( get_the_title( $post ) );
			$description = $this->appearance->post_description( $post, (string) $this->repository->get( $post_id, 'description' ) );
		}

		if ( $full ) {
			$analysis = $this->analyzer->analyze_post( $post_id, $html, $structure );
			$this->upsert_index_row( $post, $title, $description, $structure, $analysis );
			$this->accumulate( $analysis, $broken );
		} elseif ( 'on_page' === $category ) {
			$this->refresh_duplicate_index( $post, $title, $description );
		}

		$schema = $full || 'schema' === $category ? $this->schema_issues( $post ) : array();
		$this->write_issues( $post, $title, $description, $structure, $broken, $category, $schema );

		return true;
	}

	/** Refresh only the fields used by duplicate checks, preserving existing scores. */
	private function refresh_duplicate_index( \WP_Post $post, string $title, string $description ): void {
		global $wpdb;

		$table = Migrator::table( 'index' );
		$hash  = '' === $description ? '' : md5( mb_strtolower( $description, 'UTF-8' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom plugin table from Migrator::table().
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (object_type, object_id, title, description_hash, updated_at)
				VALUES (%s, %d, %s, NULLIF(%s, ''), %s)
				ON DUPLICATE KEY UPDATE title = VALUES(title), description_hash = VALUES(description_hash)",
				$post->post_type,
				$post->ID,
				mb_substr( $title, 0, 255 ),
				$hash,
				current_time( 'mysql', true )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @param array<string,mixed> $structure
	 * @param array<string,mixed> $analysis
	 */
	private function upsert_index_row( \WP_Post $post, string $title, string $description, array $structure, array $analysis ): void {
		global $wpdb;

		$table = Migrator::table( 'index' );

		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is from Migrator::table(), custom plugin table, no core API exists; caching is a possible future optimization.
			$table,
			array(
				'object_type'        => $post->post_type,
				'object_id'          => $post->ID,
				'title'              => mb_substr( $title, 0, 255 ), // The length of the column.
				'content_hash'       => md5( wp_strip_all_tags( $post->post_content ) ),
				'description_hash'   => '' !== $description ? md5( mb_strtolower( $description, 'UTF-8' ) ) : null,
				'word_count'         => $structure['word_count'],
				'keywords'           => wp_json_encode( array_filter( array( (string) $this->repository->get( $post->ID, 'focus_keyword' ) ) ) ),
				'internal_links_out' => wp_json_encode( wp_list_pluck( array_filter( $structure['links'], static fn( $l ) => $l['internal'] ), 'href' ) ),
				'seo_score'          => $analysis['score'],
				'score_breakdown'    => wp_json_encode( $analysis['breakdown'] ),
				'updated_at'         => current_time( 'mysql', true ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * @param array<string,mixed> $structure
	 * @param string[]            $broken    Broken internal link hrefs for this post.
	 */
	private function write_issues( \WP_Post $post, string $title, string $description, array $structure, array $broken, string $category = '', array $schema = array() ): void {
		$dismissed = $this->dismissed_types_for_object( $post->post_type, $post->ID );
		$this->delete_issues_for_object( $post->post_type, $post->ID, $category );

		$issues = $schema;
		$full = '' === $category;

		// How a page looks in search results does not matter when search engines are asked to leave it out.
		$own_noindex = (bool) $this->repository->get( $post->ID, 'robots_noindex' );
		$in_search   = ! $own_noindex && ! in_array( $post->post_type, $this->noindex_post_types(), true );
		$on_page     = $in_search && ( $full || 'on_page' === $category );

		if ( $on_page && '' === trim( $title ) ) {
			$issues[] = $this->issue( $post, 'missing_title', 'on_page', 'high', __( 'Missing SEO title', 'scanvexa-seo' ), __( 'This page has no SEO title set and no fallback title could be derived.', 'scanvexa-seo' ) );
		}

		if ( $on_page && '' === trim( $description ) ) {
			$issues[] = $this->issue( $post, 'missing_description', 'on_page', 'medium', __( 'Missing meta description', 'scanvexa-seo' ), __( 'This page has no custom or automatic meta description.', 'scanvexa-seo' ) );
		}

		$h1_count = $on_page ? count( array_filter( $structure['headings'], static fn( $h ) => 1 === $h['level'] ) ) : null;
		if ( 0 === $h1_count && ! SeoAnalyzer::theme_prints_title( $post ) ) {
			$issues[] = $this->issue( $post, 'missing_h1', 'on_page', 'medium', __( 'Missing H1 heading', 'scanvexa-seo' ), __( 'The content has no H1 heading, and the theme does not seem to show the page title.', 'scanvexa-seo' ) );
		} elseif ( $h1_count > 1 ) {
			$issues[] = $this->issue( $post, 'multiple_h1', 'on_page', 'low', __( 'Multiple H1 headings', 'scanvexa-seo' ), sprintf( /* translators: %d: number of H1 headings */ __( '%d H1 headings were found; use only one per page.', 'scanvexa-seo' ), $h1_count ) );
		}

		$missing_alt = $full || 'images' === $category ? array_values( array_filter( $structure['images'], static fn( $img ) => ! $img['has_alt'] ) ) : array();
		if ( ! empty( $missing_alt ) ) {
			$issues[] = $this->issue(
				$post,
				'missing_alt',
				'images',
				'low',
				__( 'Images missing ALT text', 'scanvexa-seo' ),
				sprintf( /* translators: %d: number of images */ _n( '%d image is missing ALT text.', '%d images are missing ALT text.', count( $missing_alt ), 'scanvexa-seo' ), count( $missing_alt ) ),
				self::evidence( 'images', wp_list_pluck( $missing_alt, 'src' ) )
			);
		}

		$words = (int) $structure['word_count'];
		if ( $in_search && ( $full || 'content' === $category ) && $words < 300 && ( $words > 0 || ! self::is_filled_elsewhere( $post ) ) ) {
			$issues[] = $this->issue(
				$post,
				'thin_content',
				'content',
				$words > 0 && $words < 100 ? 'high' : 'medium',
				__( 'Thin content', 'scanvexa-seo' ),
				0 === $words
					? __( 'No text was found on this page.', 'scanvexa-seo' )
					: sprintf( /* translators: %d: word count */ _n( 'This page has only %d word.', 'This page has only %d words.', $words, 'scanvexa-seo' ), $words )
			);
		}

		if ( ( $full || 'technical' === $category ) && ! empty( $broken ) ) {
			$issues[] = $this->issue(
				$post,
				'broken_internal_link',
				'technical',
				'medium',
				__( 'Broken internal link', 'scanvexa-seo' ),
				sprintf( /* translators: %d: number of broken links */ _n( '%d internal link leads to a page that does not exist or is not published.', '%d internal links lead to pages that do not exist or are not published.', count( $broken ), 'scanvexa-seo' ), count( $broken ) ),
				self::evidence( 'links', $broken )
			);
		}

		$jumps = $on_page ? $this->heading_jumps( $structure['headings'] ) : array();
		if ( ! empty( $jumps ) ) {
			$issues[] = $this->issue(
				$post,
				'heading_hierarchy',
				'on_page',
				'low',
				__( 'Heading levels skipped', 'scanvexa-seo' ),
				sprintf( /* translators: %d: number of places where a heading level is skipped */ _n( '%d place skips a heading level (for example H2 followed by H4).', '%d places skip a heading level (for example H2 followed by H4).', count( $jumps ), 'scanvexa-seo' ), count( $jumps ) ),
				self::evidence( 'headings', $jumps )
			);
		}

		$insecure = $full || 'technical' === $category ? array_values( array_unique( wp_list_pluck( array_filter( $structure['links'], static fn( $l ) => ! $l['internal'] && 'http' === $l['scheme'] ), 'href' ) ) ) : array();
		if ( ! empty( $insecure ) ) {
			$issues[] = $this->issue(
				$post,
				'insecure_external_link',
				'technical',
				'low',
				__( 'External links use http://', 'scanvexa-seo' ),
				sprintf( /* translators: %d: number of links */ _n( '%d external link uses an insecure http:// address.', '%d external links use an insecure http:// address.', count( $insecure ), 'scanvexa-seo' ), count( $insecure ) ),
				self::evidence( 'links', $insecure )
			);
		}

		$empty_links = $full || 'content' === $category ? array_values( array_unique( wp_list_pluck( array_filter( $structure['links'], static fn( $l ) => '' === $l['text'] && empty( $l['has_image'] ) ), 'href' ) ) ) : array();
		if ( ! empty( $empty_links ) ) {
			$issues[] = $this->issue(
				$post,
				'empty_link_text',
				'content',
				'low',
				__( 'Links without text', 'scanvexa-seo' ),
				sprintf( /* translators: %d: number of links */ _n( '%d link has no visible text.', '%d links have no visible text.', count( $empty_links ), 'scanvexa-seo' ), count( $empty_links ) ),
				self::evidence( 'links', $empty_links )
			);
		}

		if ( ( $full || 'technical' === $category ) && $own_noindex ) {
			$issues[] = $this->issue( $post, 'noindex_page', 'technical', 'low', __( 'Page set to noindex', 'scanvexa-seo' ), __( 'This page is excluded from search engine indexing.', 'scanvexa-seo' ) );
		}

		foreach ( $issues as $key => $issue ) {
			if ( in_array( $issue['issue_type'], $dismissed, true ) ) {
				$issues[ $key ]['status'] = 'dismissed';
			}
		}

		if ( ! empty( $issues ) ) {
			$this->insert_issues( $issues );
		}
	}

	/**
	 * What a finding is based on: the first items, and how many more there are.
	 *
	 * @param array<int,mixed> $items
	 * @return array<string,mixed>
	 */
	private static function evidence( string $key, array $items ): array {
		$more = count( $items ) - self::MAX_EVIDENCE;

		return array( $key => array_slice( array_values( $items ), 0, self::MAX_EVIDENCE ) ) + ( $more > 0 ? array( 'more' => $more ) : array() );
	}

	/**
	 * Content types that Settings, Search appearance asks search engines to leave out.
	 *
	 * @return string[]
	 */
	private function noindex_post_types(): array {
		return array_map( 'strval', (array) $this->appearance->settings()['noindex_post_types'] );
	}

	/**
	 * Pages whose text is not in their content field: the homepage, the posts page
	 * and the shop, and pages with a template of their own in the theme.
	 */
	private static function is_filled_elsewhere( \WP_Post $post ): bool {
		$special = array_map( 'intval', array( get_option( 'page_on_front' ), get_option( 'page_for_posts' ), get_option( 'woocommerce_shop_page_id' ) ) );

		return in_array( $post->ID, $special, true ) || '' !== (string) get_page_template_slug( $post );
	}

	/** Check the structure of Scanvexa's own JSON-LD, when Scanvexa owns schema output. */
	private function schema_issues( \WP_Post $post ): array {
		$detector = Plugin::instance()->get( 'compat.seo_plugins' );
		if ( $detector && ! $detector->controls( 'schema' ) ) {
			return array();
		}

		$graph = ( new SchemaGenerator( $this->repository ) )->preview( $post->ID );
		foreach ( $graph as $node ) {
			$types = is_array( $node ) ? (array) ( $node['@type'] ?? array() ) : array();
			$has_reference = is_array( $node ) && is_string( $node['@id'] ?? null ) && '' !== trim( $node['@id'] );
			if ( ( ! $types && ! $has_reference ) || array_filter( $types, static fn( $type ) => ! is_string( $type ) || '' === trim( $type ) ) ) {
				return array( $this->issue(
					$post,
					'invalid_schema_node',
					'schema',
					'medium',
					__( 'Invalid structured data item', 'scanvexa-seo' ),
					__( 'A structured data item has an invalid @type or is missing both @type and @id.', 'scanvexa-seo' )
				) );
			}
		}

		return array();
	}

	/**
	 * @param array<int,array{href:string,text:string,internal:bool}> $links
	 * @param string                                                  $page_url Address of the page the links are on.
	 *
	 * @return string[]
	 */
	private function find_broken_links( array $links, string $page_url ): array {
		$broken = array();
		foreach ( $links as $link ) {
			if ( $link['internal'] && $this->links->is_broken( $link['href'], $page_url ) ) {
				$broken[] = $link['href'];
			}
		}

		return array_values( array_unique( $broken ) );
	}

	/**
	 * @param array<string,mixed> $meta
	 *
	 * @return array<string,mixed>
	 */
	private function issue( \WP_Post $post, string $type, string $category, string $severity, string $title, string $description, array $meta = array() ): array {
		$guide = $this->issue_guide()[ $type ] ?? null;
		if ( null !== $guide ) {
			// Each finding says how to fix it and how far to trust it, so nothing
			// is presented as more certain than the detection method allows.
			$meta['recommendation'] = $guide['fix'];
			$meta['confidence']     = $guide['confidence'];
			$meta['limitations']    = $guide['note'];
		}

		return array(
			'object_type' => $post->post_type,
			'object_id'   => $post->ID,
			'issue_type'  => $type,
			'category'    => $category,
			'severity'    => $severity,
			'title'       => $title,
			'description' => $description,
			'status'      => 'open',
			'meta'        => wp_json_encode( $meta ),
			'detected_at' => current_time( 'mysql', true ),
		);
	}

	/**
	 * Resolve current fix guidance for findings stored before it was available.
	 *
	 * @param array<string,mixed> $issue Stored finding.
	 * @return array<string,mixed>
	 */
	public function finding_details( array $issue ): array {
		$details = json_decode( (string) ( $issue['meta'] ?? '' ), true );
		$details = is_array( $details ) ? $details : array();
		$guide   = $this->issue_guide()[ $issue['issue_type'] ?? '' ] ?? null;

		if ( null !== $guide ) {
			$details['recommendation'] = $guide['fix'];
			$details['confidence']      = $guide['confidence'];
			$details['limitations']     = $guide['note'];
		} elseif ( empty( $details['recommendation'] ) ) {
			$details['recommendation'] = __( 'Review the issue description and the evidence for the affected page or setting. Make the relevant change, then scan again to check the result.', 'scanvexa-seo' );
		}

		return $details;
	}

	/**
	 * Evidence lists of a finding as text, for the Issues screens.
	 *
	 * @param array<string,mixed> $details
	 * @return array<string,string[]>
	 */
	public static function evidence_lists( array $details ): array {
		$out = array();
		foreach ( array( 'images', 'links', 'headings', 'shared_with' ) as $key ) {
			if ( empty( $details[ $key ] ) || ! is_array( $details[ $key ] ) ) {
				continue;
			}
			foreach ( array_slice( $details[ $key ], 0, self::MAX_EVIDENCE ) as $item ) {
				$text          = is_array( $item ) ? Text::plain( $item['title'] ?? '' ) : (string) $item;
				$out[ $key ][] = '' === $text && is_array( $item ) ? '#' . (string) ( $item['id'] ?? '' ) : $text;
			}
			if ( ! empty( $details['more'] ) ) {
				/* translators: %s: number of further items */
				$out[ $key ][] = sprintf( __( '…and %s more', 'scanvexa-seo' ), number_format_i18n( (int) $details['more'] ) );
			}
		}

		return $out;
	}

	/**
	 * Fix advice and detection confidence per issue type.
	 *
	 * @return array<string,array{fix:string,confidence:string,note:string}>
	 */
	private function issue_guide(): array {
		return array(
			'missing_title'          => array(
				'fix'        => __( 'Edit the page, open the Scanvexa SEO panel, and enter a title that describes the page. Update the page to save it.', 'scanvexa-seo' ),
				'confidence' => 'high',
				'note'       => __( 'Detected from the stored SEO title and the post title.', 'scanvexa-seo' ),
			),
			'missing_description'    => array(
				'fix'        => __( 'Edit the page and open the Scanvexa SEO panel. In Meta description, write a short summary specific to this page, then update the page.', 'scanvexa-seo' ),
				'confidence' => 'high',
				'note'       => __( 'Only an explicitly saved description counts; search engines may still show an automatic snippet.', 'scanvexa-seo' ),
			),
			'duplicate_title'        => array(
				'fix'        => __( 'Use the pages listed under Evidence to find the duplicates. In the Scanvexa SEO panel, give each page a title that describes its own content.', 'scanvexa-seo' ),
				'confidence' => 'high',
				'note'       => __( 'Compared across published pages scanned by this plugin only.', 'scanvexa-seo' ),
			),
			'duplicate_description'  => array(
				'fix'        => __( 'Open each page listed under Evidence and edit its Meta description in the Scanvexa SEO panel. Summarize what is unique about each page.', 'scanvexa-seo' ),
				'confidence' => 'high',
				'note'       => __( 'Compared across explicitly saved descriptions of published pages.', 'scanvexa-seo' ),
			),
			'missing_h1'             => array(
				'fix'        => __( 'Preview the page. If it has no main heading, add one at the top of the content and set it to Heading 1.', 'scanvexa-seo' ),
				'confidence' => 'medium',
				'note'       => __( 'Only the post content is inspected. This page has no title, or uses a template that normally hides it, but the theme may still print a main heading.', 'scanvexa-seo' ),
			),
			'multiple_h1'            => array(
				'fix'        => __( 'Keep a single H1 and change the others to H2 or lower.', 'scanvexa-seo' ),
				'confidence' => 'medium',
				'note'       => __( 'Only the post content is inspected; the theme may add another H1.', 'scanvexa-seo' ),
			),
			'heading_hierarchy'      => array(
				'fix'        => __( 'Use headings in order (H2 then H3 then H4) without skipping levels.', 'scanvexa-seo' ),
				'confidence' => 'high',
				'note'       => __( 'Based on the heading order inside the post content.', 'scanvexa-seo' ),
			),
			'missing_alt'            => array(
				'fix'        => __( 'Add short descriptive ALT text to each informative image.', 'scanvexa-seo' ),
				'confidence' => 'high',
				'note'       => __( 'Decorative images may intentionally have empty ALT text.', 'scanvexa-seo' ),
			),
			'thin_content'           => array(
				'fix'        => __( 'If this page is meant to appear in search, add information that helps readers complete their task. Include details such as steps, examples, or answers that are missing from the page.', 'scanvexa-seo' ),
				'confidence' => 'medium',
				'note'       => __( 'Word count is a rough signal; short pages such as contact pages can be perfectly fine.', 'scanvexa-seo' ),
			),
			'broken_internal_link'   => array(
				'fix'        => __( 'Open each listed link and update or remove it if it does not load.', 'scanvexa-seo' ),
				'confidence' => 'medium',
				'note'       => __( 'Checked against the content and address rules of this site, not by opening the link. Redirects set up outside WordPress cannot be seen.', 'scanvexa-seo' ),
			),
			'insecure_external_link' => array(
				'fix'        => __( 'Change the link to https:// if the destination supports it.', 'scanvexa-seo' ),
				'confidence' => 'medium',
				'note'       => __( 'The destination was not contacted, so it may only be available over http.', 'scanvexa-seo' ),
			),
			'empty_link_text'        => array(
				'fix'        => __( 'Give each link visible text that says where it goes.', 'scanvexa-seo' ),
				'confidence' => 'medium',
				'note'       => __( 'Links that rely on an aria-label are not recognised.', 'scanvexa-seo' ),
			),
			'noindex_page'           => array(
				'fix'        => __( 'Confirm the noindex setting is intended; clear it if the page should appear in search.', 'scanvexa-seo' ),
				'confidence' => 'high',
				'note'       => __( 'Reflects this plugin\'s noindex setting for the page only.', 'scanvexa-seo' ),
			),
			'invalid_schema_node'    => array(
				'fix'        => __( 'Open the affected page’s Scanvexa schema settings. Correct the invalid @type in the custom JSON-LD or restore the default schema, then run the Schema scan again.', 'scanvexa-seo' ),
				'confidence' => 'medium',
				'note'       => __( 'Checks the structure of Scanvexa’s schema output. A theme or add-on can also modify that output.', 'scanvexa-seo' ),
			),
		);
	}

	/**
	 * Issue types a user has dismissed for an object, so a rescan keeps them dismissed.
	 *
	 * @return string[]
	 */
	private function dismissed_types_for_object( string $object_type, int $object_id ): array {
		global $wpdb;

		$table = Migrator::table( 'issues' );

		return (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists.
			$wpdb->prepare(
				"SELECT issue_type FROM {$table} WHERE object_type = %s AND object_id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				$object_type,
				$object_id,
				'dismissed'
			)
		);
	}

	/**
	 * Heading order problems: a heading more than one level deeper than the
	 * previous one (for example H2 followed by H4).
	 *
	 * @param array<int,array{level:int,text:string}> $headings In document order.
	 *
	 * @return string[]
	 */
	private function heading_jumps( array $headings ): array {
		$jumps = array();
		$prev  = 0;

		foreach ( $headings as $heading ) {
			if ( $prev > 0 && $heading['level'] > $prev + 1 ) {
				$jumps[] = sprintf( 'H%d → H%d: %s', $prev, $heading['level'], mb_substr( $heading['text'], 0, 60 ) );
			}
			$prev = $heading['level'];
		}

		return $jumps;
	}

	/**
	 * @param array<int,array<string,mixed>> $issues
	 */
	private function insert_issues( array $issues ): void {
		global $wpdb;

		$table = Migrator::table( 'issues' );

		foreach ( $issues as $issue ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is from Migrator::table(), custom plugin table, no core API exists.
				$table,
				$issue,
				array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);
		}
	}

	private function delete_issues_for_object( string $object_type, int $object_id, string $category ): void {
		global $wpdb;

		$table = Migrator::table( 'issues' );
		$where  = array( 'object_type' => $object_type, 'object_id' => $object_id );
		$format = array( '%s', '%d' );
		if ( 'on_page' === $category ) {
			// Duplicate findings are rebuilt on completion. Keep their dismissals until then.
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE object_type = %s AND object_id = %d AND category = %s AND issue_type NOT IN ( %s, %s ) AND status <> 'resolved'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom plugin table from Migrator::table().
					$object_type,
					$object_id,
					$category,
					'duplicate_title',
					'duplicate_description'
				)
			);
			return;
		}
		if ( '' !== $category ) {
			$where['category'] = $category;
			$format[] = '%s';
		}
		$format[] = '%s';
		// Fixes that were applied stay listed under "Resolved".
		foreach ( array( 'open', 'dismissed' ) as $status ) {
			$wpdb->delete( $table, $where + array( 'status' => $status ), $format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		}
	}

	/**
	 * @param array<string,mixed> $analysis
	 * @param string[]            $broken   Broken internal link hrefs for this post.
	 */
	private function accumulate( array $analysis, array $broken ): void {
		$acc = get_option( self::ACCUMULATOR_OPTION, array() );
		if ( empty( $acc ) ) {
			return;
		}

		$breakdown = $analysis['breakdown'];

		$acc['count']           += 1;
		$acc['sum_title']       += $breakdown['title'] ?? 0;
		$acc['sum_description'] += $breakdown['description'] ?? 0;
		$acc['sum_keyword']     += $breakdown['keyword'] ?? 0;
		$acc['sum_headings']    += $breakdown['headings'] ?? 0;
		$acc['sum_content']     += $breakdown['content'] ?? 0;
		$acc['sum_images']      += $breakdown['images'] ?? 0;
		$acc['sum_links']       += $breakdown['links'] ?? 0;
		$acc['sum_readability'] += $breakdown['readability'] ?? 0;

		if ( ! empty( $broken ) ) {
			$acc['posts_with_broken_links'] += 1;
		}

		update_option( self::ACCUMULATOR_OPTION, $acc, false );
	}

	/**
	 * Remove what is stored about posts that a scan no longer covers: deleted, not
	 * published any more, or of a content type that is now excluded. Also removes
	 * applied fixes from long ago.
	 */
	private function remove_stale_rows(): void {
		global $wpdb;

		$index   = Migrator::table( 'index' );
		$issues  = Migrator::table( 'issues' );
		$scanned = array_merge( $this->scannable_post_types(), array( '' ) ); // Never empty: "IN ()" is not valid SQL.
		$own     = array_keys( $this->issue_guide() ); // Add-ons look after their own findings.
		$types   = implode( ',', array_fill( 0, count( $scanned ), '%s' ) );
		$ours    = implode( ',', array_fill( 0, count( $own ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from Migrator::table(); $types and $ours hold one placeholder per value.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$index} WHERE object_type NOT IN ({$types}) OR NOT EXISTS
				( SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = {$index}.object_id AND p.post_type = {$index}.object_type AND p.post_status = 'publish' )",
				...$scanned
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$issues} WHERE issue_type IN ({$ours}) AND ( object_type NOT IN ({$types}) OR ( status = 'resolved' AND resolved_at < %s ) OR NOT EXISTS
				( SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = {$issues}.object_id AND p.post_status = 'publish' ) )",
				...array_merge( $own, $scanned, array( gmdate( 'Y-m-d H:i:s', time() - self::KEEP_RESOLVED_DAYS * DAY_IN_SECONDS ) ) )
			)
		);
		// phpcs:enable
	}

	private function finalize_scan( string $category ): void {
		$this->remove_stale_rows();

		if ( '' === $category || 'on_page' === $category ) {
			$this->detect_site_wide_duplicates();
		}

		if ( '' !== $category ) {
			$acc = get_option( self::ACCUMULATOR_OPTION, array() );
			$this->refresh_open_counts();
			$this->record_completed_scan(
				array(
					'category'      => $category,
					'items_failed'  => (int) ( $acc['failed'] ?? 0 ),
					'items_skipped' => (int) ( $acc['skipped'] ?? 0 ),
				)
			);
			return;
		}

		$acc   = get_option( self::ACCUMULATOR_OPTION, array() );
		$count = max( 1, (int) ( $acc['count'] ?? 0 ) );

		$avg = static fn( string $key ) => (int) round( ( $acc[ $key ] ?? 0 ) / $count );

		$on_page = (int) round( ( $avg( 'sum_title' ) + $avg( 'sum_description' ) + $avg( 'sum_keyword' ) + $avg( 'sum_headings' ) ) / 4 );
		$content = (int) round( ( $avg( 'sum_content' ) + $avg( 'sum_readability' ) ) / 2 );
		$images  = $avg( 'sum_images' );

		$issue_counts   = $this->count_open_issues_by_severity();
		$duplicate_count = $this->count_open_issues_by_type( array( 'duplicate_title', 'duplicate_description' ) );
		$technical_penalty = min( 100, ( ( (int) ( $acc['posts_with_broken_links'] ?? 0 ) + $duplicate_count ) / $count ) * 100 );
		$technical = (int) round( max( 0, 100 - $technical_penalty ) );

		$categories = array(
			'technical' => $technical,
			'on_page'   => $on_page,
			'content'   => $content,
			// The schema check finds mistakes but gives no score, so this area is
			// "not measured" (null) rather than a made-up 100, and is left out of
			// the weighted overall score below.
			'schema'    => null,
			'images'    => $images,
		);

		$overall_sum   = 0;
		$overall_weight = 0;
		foreach ( self::CATEGORY_WEIGHTS as $key => $weight ) {
			if ( null === ( $categories[ $key ] ?? null ) ) {
				continue;
			}
			$overall_sum   += $categories[ $key ] * $weight;
			$overall_weight += $weight;
		}
		$overall = $overall_weight > 0 ? (int) round( $overall_sum / $overall_weight ) : 0;

		$summary = array(
			'overall'             => max( 0, min( 100, $overall ) ),
			'categories'          => $categories,
			'issues_by_severity'  => $issue_counts,
			'last_scan_at'        => current_time( 'mysql', true ),
			'items_scanned'       => (int) ( $acc['count'] ?? 0 ),
			'items_failed'        => (int) ( $acc['failed'] ?? 0 ),
			'items_skipped'       => (int) ( $acc['skipped'] ?? 0 ),
		);

		update_option( self::SUMMARY_OPTION, $summary, false );

		$this->record_completed_scan( $summary );
	}

	private function record_completed_scan( array $summary ): void {
		global $wpdb;

		$scan_id = (int) get_option( self::CURRENT_SCAN_OPTION, 0 );
		if ( $scan_id ) {
			$table = Migrator::table( 'scans' );
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is from Migrator::table(), custom plugin table, no core API exists; caching is a possible future optimization.
				$table,
				array(
					'status'           => 'completed',
					'finished_at'      => current_time( 'mysql', true ),
					'results_summary'  => wp_json_encode( $summary ),
				),
				array( 'id' => $scan_id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
		}

		if ( isset( $summary['overall'] ) ) {
			$issue_counts = $summary['issues_by_severity'];
			$activity = Migrator::table( 'activity' );
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- $activity is from Migrator::table(), custom plugin table, no core API exists.
				$activity,
				array(
					'event_type'  => 'scan_completed',
					'description' => sprintf(
						/* translators: 1: number of pages scanned, 2: number of open issues, 3: pages that failed to scan, 4: pages skipped */
						__( 'SEO scan completed: %1$d pages scanned, %2$d issues found, %3$d failed, %4$d skipped.', 'scanvexa-seo' ),
						$summary['items_scanned'],
						array_sum( $issue_counts ),
						$summary['items_failed'],
						$summary['items_skipped']
					),
					'user_id'     => get_current_user_id() ?: null,
					'created_at'  => current_time( 'mysql', true ),
				),
				array( '%s', '%s', '%d', '%s' )
			);
		}

		delete_option( self::ACCUMULATOR_OPTION );
		delete_option( self::CURRENT_SCAN_OPTION );
		delete_option( self::STATE_OPTION );
		delete_option( self::QUEUE_OPTION );
	}

	private function detect_site_wide_duplicates(): void {
		global $wpdb;

		$issues_table = Migrator::table( 'issues' );

		// Remember dismissed duplicate findings so recomputing them below doesn't undo a dismissal.
		$dismissed = array();
		$rows      = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $issues_table is from Migrator::table(), custom plugin table, no core API exists.
			$wpdb->prepare(
				"SELECT object_type, object_id, issue_type FROM {$issues_table} WHERE status = %s AND issue_type IN ( %s, %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $issues_table is from Migrator::table(), not user input.
				'dismissed',
				'duplicate_title',
				'duplicate_description'
			),
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			$dismissed[ $row['object_type'] . ':' . $row['object_id'] . ':' . $row['issue_type'] ] = true;
		}

		// Clear previously-detected duplicate issues; they're recomputed
		// fresh on every full scan pass. Applied fixes stay listed.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$issues_table} WHERE issue_type IN ( %s, %s ) AND status <> 'resolved'", 'duplicate_title', 'duplicate_description' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $issues_table is from Migrator::table(), custom plugin table, no core API exists.

		$this->insert_duplicate_issues( 'title', 'duplicate_title', __( 'Duplicate SEO title', 'scanvexa-seo' ), __( 'This title is used by more than one page.', 'scanvexa-seo' ), $dismissed );
		$this->insert_duplicate_issues( 'description_hash', 'duplicate_description', __( 'Duplicate meta description', 'scanvexa-seo' ), __( 'This meta description is used by more than one page.', 'scanvexa-seo' ), $dismissed );
	}

	private function insert_duplicate_issues( string $column, string $issue_type, string $title, string $description, array $dismissed = array() ): void {
		global $wpdb;

		$index_table = Migrator::table( 'index' );
		$noindex     = $this->noindex_post_types();

		// Only published pages that search engines may show take part. $column is one
		// of two fixed names, see detect_site_wide_duplicates().
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from Migrator::table() and $wpdb; the content types are prepared.
		$pages = "SELECT i.object_id, i.{$column} AS value FROM {$index_table} i
			INNER JOIN {$wpdb->posts} p ON p.ID = i.object_id AND p.post_status = 'publish'"
			. ( $noindex ? $wpdb->prepare( ' AND p.post_type NOT IN (' . implode( ',', array_fill( 0, count( $noindex ), '%s' ) ) . ')', ...$noindex ) : '' )
			. " LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_scvx_robots_noindex' AND m.meta_value = '1'
			WHERE m.meta_id IS NULL AND i.{$column} <> ''";
		$rows  = $wpdb->get_results(
			"SELECT a.object_id, d.first_id FROM ( {$pages} ) a
			INNER JOIN ( SELECT b.value, MIN( b.object_id ) AS first_id FROM ( {$pages} ) b GROUP BY b.value HAVING COUNT(*) > 1 ) d ON d.value = a.value
			ORDER BY d.first_id, a.object_id",
			ARRAY_A
		);
		// phpcs:enable

		$groups = array();
		foreach ( (array) $rows as $row ) {
			$groups[ $row['first_id'] ][] = (int) $row['object_id'];
		}

		$issues = array();

		foreach ( $groups as $ids ) {
			foreach ( $ids as $object_id ) {
				$post = get_post( $object_id );
				if ( ! $post ) {
					continue;
				}

				// Evidence: which other pages share the value.
				$shared = array();
				foreach ( array_slice( array_diff( array_slice( $ids, 0, 6 ), array( $object_id ) ), 0, 5 ) as $other_id ) {
					$shared[] = array(
						'id'    => $other_id,
						'title' => Text::plain( get_the_title( $other_id ) ),
					);
				}
				$more  = count( $ids ) - 1 - count( $shared );
				$issue = $this->issue( $post, $issue_type, 'on_page', 'medium', $title, $description, array( 'shared_with' => $shared ) + ( $more > 0 ? array( 'more' => $more ) : array() ) );
				if ( isset( $dismissed[ $post->post_type . ':' . $post->ID . ':' . $issue_type ] ) ) {
					$issue['status'] = 'dismissed';
				}
				$issues[] = $issue;
			}
		}

		if ( ! empty( $issues ) ) {
			$this->insert_issues( $issues );
		}
	}

	/**
	 * @return array{high:int,medium:int,low:int}
	 */
	private function count_open_issues_by_severity(): array {
		global $wpdb;

		$table = Migrator::table( 'issues' );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists; caching is a possible future optimization.
			"SELECT severity, COUNT(*) AS c FROM {$table} WHERE status = 'open' GROUP BY severity", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
			ARRAY_A
		);

		$counts = array(
			'high'   => 0,
			'medium' => 0,
			'low'    => 0,
		);

		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row['severity'] ] ) ) {
				$counts[ $row['severity'] ] = (int) $row['c'];
			}
		}

		return $counts;
	}

	/**
	 * @param string[] $types
	 */
	private function count_open_issues_by_type( array $types ): int {
		global $wpdb;

		$table        = Migrator::table( 'issues' );
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists; caching is a possible future optimization.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status = 'open' AND issue_type IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $table is from Migrator::table(); $placeholders is a runtime-built '%s,%s,...' string matching count($types), the standard WP pattern for a dynamic IN() clause, which the sniff can't statically verify.
				...$types
			)
		);
	}

	/**
	 * @return array{overall:?int,categories:array<string,int>,issues_by_severity:array{high:int,medium:int,low:int},last_scan_at:?string}|null
	 */
	public function get_latest_summary(): ?array {
		$summary = get_option( self::SUMMARY_OPTION, null );

		return is_array( $summary ) ? $summary : null;
	}

	/**
	 * Issue types the AI can fix, mapped to the SEO meta field it rewrites.
	 */
	private const AI_FIXABLE = array(
		'missing_title'         => 'title',
		'duplicate_title'       => 'title',
		'missing_description'   => 'description',
		'duplicate_description' => 'description',
	);

	public static function ai_fix_field( string $issue_type ): ?string {
		return self::AI_FIXABLE[ $issue_type ] ?? null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function get_issue( int $issue_id ): ?array {
		global $wpdb;

		$table = Migrator::table( 'issues' );

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists.
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				$issue_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Whether the current person may fix, dismiss or reopen a finding: whoever can
	 * edit the page it is about, or run scans when it is about the whole site.
	 *
	 * @param array<string,mixed> $issue
	 */
	public function can_change_issue( array $issue ): bool {
		$post_id = (int) ( $issue['object_id'] ?? 0 );
		if ( $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		}
		$capabilities = Plugin::instance()->get( 'capabilities' );

		return $capabilities ? $capabilities->current_user_can( 'run_scan' ) : current_user_can( 'manage_options' );
	}

	public function resolve_issue( int $issue_id ): void {
		global $wpdb;

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is from Migrator::table(), custom plugin table, no core API exists.
			Migrator::table( 'issues' ),
			array(
				'status'      => 'resolved',
				'resolved_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $issue_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		$this->refresh_open_counts();
	}

	public function count_open_issues(): int {
		return $this->count_issues();
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function get_open_issues( int $limit = 50, int $offset = 0 ): array {
		return $this->query_issues( array( 'limit' => $limit, 'offset' => $offset ) );
	}

	public const ISSUE_STATUSES   = array( 'open', 'dismissed', 'resolved' );
	public const ISSUE_SEVERITIES = array( 'high', 'medium', 'low' );
	public const ISSUE_CATEGORIES = array( 'technical', 'on_page', 'content', 'schema', 'images' );

	/**
	 * Build the WHERE clause shared by query_issues() and count_issues().
	 *
	 * @param array{status?:string,severity?:string,category?:string,search?:string} $args
	 *
	 * @return array{0:string,1:array<int,string>} SQL fragment and its prepare() arguments.
	 */
	private function issue_filter( array $args ): array {
		global $wpdb;

		$status = $args['status'] ?? 'open';
		$where  = array();
		$params = array();

		if ( 'all' !== $status ) {
			$where[]  = 'i.status = %s';
			$params[] = in_array( $status, self::ISSUE_STATUSES, true ) ? $status : 'open';
		}

		if ( ! empty( $args['severity'] ) && in_array( $args['severity'], self::ISSUE_SEVERITIES, true ) ) {
			$where[]  = 'i.severity = %s';
			$params[] = $args['severity'];
		}

		if ( ! empty( $args['category'] ) && in_array( $args['category'], self::ISSUE_CATEGORIES, true ) ) {
			$where[]  = 'i.category = %s';
			$params[] = $args['category'];
		}

		$search = isset( $args['search'] ) ? trim( (string) $args['search'] ) : '';
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '( i.title LIKE %s OR i.description LIKE %s OR p.post_title LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		return array( empty( $where ) ? '1=1' : implode( ' AND ', $where ), $params );
	}

	/**
	 * Filtered, paginated findings (default: open ones).
	 *
	 * @param array{status?:string,severity?:string,category?:string,search?:string,limit?:int,offset?:int,group?:bool} $args
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function query_issues( array $args = array() ): array {
		global $wpdb;

		$table                 = Migrator::table( 'issues' );
		list( $where, $params ) = $this->issue_filter( $args );
		$params[]              = max( 1, min( 200, (int) ( $args['limit'] ?? 50 ) ) );
		$params[]              = max( 0, (int) ( $args['offset'] ?? 0 ) );
		// 'group' keeps findings of the same type next to each other (within a severity), so
		// a screen that groups them by type gets whole groups on one page.
		$order = ! empty( $args['group'] )
			? "FIELD(i.severity,'high','medium','low'), i.issue_type ASC, i.detected_at DESC, i.id DESC"
			: "FIELD(i.severity,'high','medium','low'), i.detected_at DESC, i.id DESC";

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(); $where is built only from fixed column fragments with %s placeholders in issue_filter().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholder count equals the spread $params (fixed filter fragments plus LIMIT/OFFSET); the count is dynamic.
				"SELECT i.* FROM {$table} i LEFT JOIN {$wpdb->posts} p ON p.ID = i.object_id WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $table is from Migrator::table(); $where is fixed fragments with placeholders matching the spread $params (the count is dynamic); $order is one of two fixed strings.
				...$params
			),
			ARRAY_A
		);

		return (array) $rows;
	}

	/**
	 * @param array{status?:string,severity?:string,category?:string,search?:string} $args
	 */
	public function count_issues( array $args = array() ): int {
		global $wpdb;

		$table                 = Migrator::table( 'issues' );
		list( $where, $params ) = $this->issue_filter( $args );

		$sql = "SELECT COUNT(*) FROM {$table} i LEFT JOIN {$wpdb->posts} p ON p.ID = i.object_id WHERE {$where}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(); $where is fixed fragments with placeholders.

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- $sql is built from fixed fragments; arguments are bound via prepare() when present.
			empty( $params ) ? $sql : $wpdb->prepare( $sql, ...$params ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		);
	}

	/**
	 * Manually dismiss or reopen a finding. 'resolved' is reserved for fixes
	 * actually applied. A dismissal survives rescans.
	 */
	public function set_issue_status( int $issue_id, string $status ): bool {
		global $wpdb;

		if ( ! in_array( $status, array( 'open', 'dismissed' ), true ) ) {
			return false;
		}

		$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table from Migrator::table(), no core API exists.
			Migrator::table( 'issues' ),
			array(
				'status'      => $status,
				'resolved_at' => null,
			),
			array( 'id' => $issue_id ),
			array( '%s', null ),
			array( '%d' )
		);
		$this->refresh_open_counts();

		return false !== $updated;
	}

	/**
	 * Most recent scans, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_scan_history( int $limit = 10 ): array {
		global $wpdb;

		$table = Migrator::table( 'scans' );

		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists.
			$wpdb->prepare(
				"SELECT id, scan_type, status, total_items, processed_items, results_summary, triggered_by, started_at, finished_at FROM {$table} ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				max( 1, min( 50, $limit ) )
			),
			ARRAY_A
		);
	}

	/**
	 * Most recent activity log entries, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_recent_activity( int $limit = 10 ): array {
		global $wpdb;

		$table = Migrator::table( 'activity' );

		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists.
			$wpdb->prepare(
				"SELECT event_type, description, user_id, created_at FROM {$table} ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				max( 1, min( 50, $limit ) )
			),
			ARRAY_A
		);
	}
}
