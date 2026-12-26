<?php
/**
 * Runs on plugin deactivation. Deliberately non-destructive: data,
 * options and tables are preserved so re-activating restores state.
 * Permanent removal only happens in uninstall.php, and only if the
 * user opted into it.
 *
 * @package Scvx\Core
 */

namespace Scvx\Core;

use Scvx\Cron\Scheduler;
use Scvx\Google\GoogleData;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Deactivator {

	public static function deactivate(): void {
		wp_clear_scheduled_hook( Scheduler::HOOK_SITE_SCAN );
		wp_clear_scheduled_hook( GoogleData::CRON_HOOK );

		// Background jobs added by feature modules. Data is kept; they are re-scheduled on re-activation.
		foreach ( array( 'scvx_prune_404_log', 'scvx_weekly_report', 'scvx_content_decay_run', 'scvx_link_health_run' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		// WordPress rebuilds these on the next request, without our sitemap addresses.
		delete_option( 'rewrite_rules' );
	}
}
