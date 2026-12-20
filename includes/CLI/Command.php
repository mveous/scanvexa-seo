<?php
/**
 * WP-CLI commands: wp scanvexa scan | score | issues.
 *
 * @package Scvx\CLI
 */

namespace Scvx\CLI;

use Scvx\Core\Plugin;
use Scvx\SEO\Audit\SiteAuditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scan the site and read its SEO score and issues.
 */
final class Command {

	private const FIELDS = array( 'id', 'severity', 'category', 'issue_type', 'object_id', 'title' );

	public function __construct( private Plugin $plugin ) {}

	/**
	 * Scans all published content and saves the new score.
	 *
	 * Continues an unfinished scan instead of starting a second one.
	 *
	 * ## EXAMPLES
	 *
	 *     wp scanvexa scan
	 *
	 * @when after_wp_load
	 */
	public function scan(): void {
		$auditor  = $this->auditor();
		$category = $auditor->is_scan_in_progress() ? (string) $auditor->active_scan_category() : '';
		$bar      = null;
		$failed   = 0;
		$waited   = 0;

		do {
			$run = $auditor->run_batch( 50, 0, true, $category );

			if ( ! empty( $run['scope_conflict'] ) ) {
				\WP_CLI::error( __( 'Another scan has just been started. Try again when it has finished.', 'scanvexa-seo' ) );
			}
			if ( $run['locked'] ) {
				if ( ++$waited > 60 ) {
					\WP_CLI::error( __( 'A scan is already running in the background. Try again later.', 'scanvexa-seo' ) );
				}
				sleep( 1 );
				continue;
			}

			$done    = $run['processed'] + $run['failed'] + $run['skipped'];
			$failed += $run['failed'];
			$bar     = $bar ?? \WP_CLI\Utils\make_progress_bar( __( 'Scanning', 'scanvexa-seo' ), $done + $run['remaining'] );
			for ( $i = 0; $i < $done; $i++ ) {
				$bar->tick();
			}

			// Long scans: do not keep every post in memory.
			\WP_CLI\Utils\wp_clear_object_cache();
		} while ( ! $run['finished'] );

		$bar->finish();

		if ( $failed ) {
			/* translators: %d: number of posts */
			\WP_CLI::warning( sprintf( __( '%d items could not be scanned.', 'scanvexa-seo' ), $failed ) );
		}
		$summary = $auditor->get_latest_summary();
		/* translators: 1: score from 0 to 100, 2: number of open issues */
		\WP_CLI::success( sprintf( __( 'Scan finished. Score: %1$s/100, open issues: %2$d.', 'scanvexa-seo' ), $summary['overall'] ?? '-', $auditor->count_open_issues() ) );
	}

	/**
	 * Shows the score of the last scan.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp scanvexa score --format=json
	 *
	 * @when after_wp_load
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function score( $args, $assoc ): void {
		$summary = $this->auditor()->get_latest_summary();
		if ( ! $summary ) {
			\WP_CLI::error( __( 'There is no finished scan yet. Run: wp scanvexa scan', 'scanvexa-seo' ) );
		}

		$rows = array(
			array(
				'item'  => 'overall',
				'score' => $summary['overall'],
			),
		);
		foreach ( (array) $summary['categories'] as $category => $score ) {
			$rows[] = array(
				'item'  => $category,
				'score' => $score,
			);
		}

		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'item', 'score' ) );
	}

	/**
	 * Lists SEO issues, most serious first.
	 *
	 * ## OPTIONS
	 *
	 * [--severity=<severity>]
	 * : high, medium or low.
	 * ---
	 * options:
	 *   - high
	 *   - medium
	 *   - low
	 * ---
	 *
	 * [--category=<category>]
	 * : Only this category.
	 * ---
	 * options:
	 *   - technical
	 *   - on_page
	 *   - content
	 *   - schema
	 *   - images
	 * ---
	 *
	 * [--status=<status>]
	 * : Only issues with this status.
	 * ---
	 * default: open
	 * options:
	 *   - open
	 *   - dismissed
	 *   - resolved
	 *   - all
	 * ---
	 *
	 * [--search=<text>]
	 * : Only issues that contain this text.
	 *
	 * [--limit=<number>]
	 * : How many to show. 0 shows all.
	 * ---
	 * default: 50
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - ids
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp scanvexa issues --severity=high
	 *     wp scanvexa issues --format=count
	 *
	 * @when after_wp_load
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function issues( $args, $assoc ): void {
		$auditor = $this->auditor();
		$format  = $assoc['format'] ?? 'table';
		$filter  = array_intersect_key( $assoc, array_flip( array( 'severity', 'category', 'status', 'search' ) ) );

		if ( 'count' === $format ) {
			\WP_CLI::line( (string) $auditor->count_issues( $filter ) );
			return;
		}

		$limit = max( 0, (int) ( $assoc['limit'] ?? 50 ) );
		$rows  = array();
		do {
			$page = $auditor->query_issues(
				$filter + array(
					'limit'  => $limit ? min( 200, $limit - count( $rows ) ) : 200,
					'offset' => count( $rows ),
				)
			);
			$rows = array_merge( $rows, $page );
		} while ( $page && ( ! $limit || count( $rows ) < $limit ) );

		if ( 'ids' === $format ) {
			\WP_CLI::line( implode( ' ', array_column( $rows, 'id' ) ) );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, self::FIELDS );
	}

	private function auditor(): SiteAuditor {
		$auditor = $this->plugin->get( 'seo.auditor' );
		if ( ! $auditor instanceof SiteAuditor ) {
			\WP_CLI::error( __( 'Site auditor is unavailable.', 'scanvexa-seo' ) );
		}

		return $auditor;
	}
}
