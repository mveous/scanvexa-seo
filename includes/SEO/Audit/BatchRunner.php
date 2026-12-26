<?php
/**
 * Runs one batch of a scan within a post-count and time budget. Pure logic:
 * the caller saves the cursor from the returned list of attempted IDs, so
 * a batch that stops early picks up right after the last post it touched.
 *
 * @package Scvx\SEO\Audit
 */

namespace Scvx\SEO\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BatchRunner {

	/**
	 * @param int[]         $ids        Post IDs in ascending order.
	 * @param callable      $process    fn( int $id ): bool (true if scanned, false if skipped; may throw).
	 * @param float|null    $deadline   Unix time (float) after which no further post is started.
	 * @param callable|null $now        Clock, fn(): float. Defaults to microtime( true ).
	 *
	 * @return array{attempted:int[],processed:int,failed:int,skipped:int,stopped_early:bool}
	 */
	public static function run( array $ids, callable $process, ?float $deadline = null, ?callable $now = null ): array {
		$now       = $now ?? static fn(): float => microtime( true );
		$attempted = array();
		$processed = 0;
		$failed    = 0;
		$skipped   = 0;
		$stopped   = false;

		foreach ( $ids as $id ) {
			// Always do at least one post so every run makes progress.
			if ( null !== $deadline && ! empty( $attempted ) && $now() >= $deadline ) {
				$stopped = true;
				break;
			}

			$attempted[] = (int) $id;

			try {
				if ( $process( (int) $id ) ) {
					++$processed;
				} else {
					++$skipped;
				}
			} catch ( \Throwable $e ) {
				++$failed;
			}
		}

		return array(
			'attempted'     => $attempted,
			'processed'     => $processed,
			'failed'        => $failed,
			'skipped'       => $skipped,
			'stopped_early' => $stopped,
		);
	}
}
