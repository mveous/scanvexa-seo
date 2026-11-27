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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Deactivator {

	public static function deactivate(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		wp_clear_scheduled_hook( Scheduler::HOOK_SITE_SCAN );

		// Background jobs added by feature modules. Data is kept; they are re-scheduled on re-activation.
		foreach ( array( 'scvx_prune_404_log', 'scvx_weekly_report', 'scvx_content_decay_run', 'scvx_link_health_run' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		update_option( 'scvx_flush_rewrite', 1 );
	}
}
