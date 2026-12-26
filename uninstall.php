<?php
/**
 * Uninstall handler. Only runs when the plugin is deleted from the
 * Plugins screen (not on simple deactivation).
 *
 * Data is only removed if the user explicitly opted in via the
 * "Remove all data on uninstall" setting, to avoid silently destroying
 * SEO metadata, scan history and activity logs. On a network every site
 * has its own setting, and its own answer.
 *
 * @package Scvx
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove what the plugin stored on the current site, if its owner asked for that.
 */
function scvx_uninstall_site(): void {
	global $wpdb;

	$settings = get_option( 'scvx_settings', array() );
	if ( empty( $settings['advanced']['remove_data_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'scans', 'issues', 'actions', 'activity', 'index', 'keywords', 'redirects', 'log_404', 'ai_usage' ) as $name ) {
		$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}scvx_{$name}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- $name is from the fixed list above, never user input; dropping the plugin's own tables is the purpose of this file, and only happens with the setting checked above.
	}

	// The AI keys that WordPress shares between plugins (wp_ai_client_provider_credentials) are not ours to delete.
	$options = array(
		'scvx_settings',
		'scvx_extras',
		'scvx_abilities',
		'scvx_onboarding',
		'scvx_db_version',
		'scvx_activated_at',
		'scvx_flush_rewrite',
		'scvx_ai_credentials',
		'scvx_mcp_credential',
		'scvx_scan_queue',
		'scvx_scan_accumulator',
		'scvx_current_scan_id',
		'scvx_last_scan_summary',
		'scvx_scan_state',
		'scvx_scan_lock',
		'scvx_cron_status',
		'scvx_data_sharing_log',
		'scvx_google_credentials',
		'scvx_google_data',
		'scvx_google_property_lists',
		'scvx_redirect_options',
		'scvx_sitemap_version',
		'scvx_llms_version',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
		delete_site_option( $option );
	}

	foreach ( array( 'scvx/cron/site_scan', 'scvx/cron/google_refresh', 'scvx_prune_404_log', 'scvx_weekly_report', 'scvx_content_decay_run', 'scvx_link_health_run' ) as $hook ) {
		wp_unschedule_hook( $hook );
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes the plugin's own rows by prefix; WordPress has no function for that.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_scvx_' ) . '%' ) );

	// Cached files and answers. The Pro add-on removes its own ("scvx_pro_").
	foreach ( array( '_transient_', '_transient_timeout_' ) as $prefix ) {
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s",
				$wpdb->esc_like( $prefix . 'scvx_' ) . '%',
				$wpdb->esc_like( $prefix . 'scvx_pro_' ) . '%'
			)
		);
	}
	// phpcs:enable

	wp_cache_flush();
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $scvx_site_id ) {
		switch_to_blog( (int) $scvx_site_id );
		scvx_uninstall_site();
		restore_current_blog();
	}
} else {
	scvx_uninstall_site();
}
