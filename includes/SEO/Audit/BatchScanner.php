<?php
/**
 * What the cron scheduler needs from the site scanner. Lets the scheduler be
 * tested without the full SiteAuditor.
 *
 * @package Scvx\SEO\Audit
 */

namespace Scvx\SEO\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface BatchScanner {

	public function is_scan_in_progress(): bool;

	/**
	 * @return array<string,mixed>|null
	 */
	public function get_latest_summary(): ?array;

	public function remaining_in_queue(): int;

	/**
	 * @param int  $batch_size    Maximum posts to process.
	 * @param int  $time_budget   Soft cap in seconds (0 = none).
	 * @param bool $start_if_idle Whether to start a scan when no queue exists.
	 *
	 * @return array{processed:int,remaining:int,finished:bool,locked?:bool}
	 */
	public function run_batch( int $batch_size = 50, int $time_budget = 0, bool $start_if_idle = true ): array;
}
