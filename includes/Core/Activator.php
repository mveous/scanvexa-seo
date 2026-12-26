<?php
/**
 * Runs on plugin activation.
 *
 * @package Scvx\Core
 */

namespace Scvx\Core;

use Scvx\Admin\Settings;
use Scvx\Database\Migrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activator {

	/**
	 * WordPress has already checked that the person may activate plugins. There is
	 * no person when WP-CLI, a host's installer or a network activation does it.
	 */
	public static function activate(): void {
		self::prepare_site();
	}

	/**
	 * Tables, default settings and the one-time changes of this version, for the
	 * current site. Safe to run again: nothing that exists is overwritten.
	 */
	public static function prepare_site(): void {
		$is_update = '' !== (string) get_option( 'scvx_db_version', '' );

		Migrator::install();
		if ( $is_update ) {
			Migrator::remove_readiness_data();
			Migrator::follow_site_title();
		}

		add_option( 'scvx_settings', Settings::defaults() );
		add_option( 'scvx_activated_at', time() );
		update_option( 'scvx_db_version', SCVX_DB_VERSION );

		// Sitemap/robots rely on rewrite rules; flush them once.
		update_option( 'scvx_flush_rewrite', 1 );
	}
}
