<?php
/**
 * "SEO" admin bar menu with the site score and per-page shortcuts.
 *
 * @package Scvx\Modules\AdminBar
 */

namespace Scvx\Modules\AdminBar;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;
use Scvx\Database\Migrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdminBarMenu {

	public function register(): void {
		add_action( 'admin_bar_menu', array( $this, 'add_nodes' ), 90 );
	}

	public static function band( ?int $score ): string {
		if ( null === $score ) {
			return 'none';
		}

		return $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'poor' );
	}

	/**
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public function add_nodes( $bar ): void {
		// Logged-out visitors never see the bar: return before any work.
		if ( ! is_user_logged_in() || ! is_admin_bar_showing() || ! \Scvx\Admin\Settings::feature( 'admin_bar' ) ) {
			return;
		}
		$plugin = Plugin::instance();
		$caps   = $plugin->get( 'capabilities' );
		if ( ! $caps || ! $caps->current_user_can( 'view_dashboard' ) || ( Plugin::premium() && ! \Scvx\Modules\Reports\ReportsOptions::get()['admin_bar'] ) ) {
			return;
		}

		$auditor = $plugin->get( 'seo.auditor' );
		$summary = $auditor ? $auditor->get_latest_summary() : null;
		$score   = isset( $summary['overall'] ) ? (int) $summary['overall'] : null;
		$band    = self::band( $score );

		$colors = array(
			'good' => '#008a20',
			'ok'   => '#996800',
			'poor' => '#b32d2e',
			'none' => '#646970',
		);
		$words  = array(
			'good' => __( 'Good', 'scanvexa-seo' ),
			'ok'   => __( 'Fair', 'scanvexa-seo' ),
			'poor' => __( 'Needs work', 'scanvexa-seo' ),
			'none' => __( 'No scan', 'scanvexa-seo' ),
		);

		$badge = sprintf(
			'<span style="display:inline-block;background:%1$s;color:#fff;border-radius:3px;padding:0 6px;margin-left:6px;line-height:18px;font-size:11px;font-weight:600;vertical-align:middle;">%2$s</span>',
			esc_attr( $colors[ $band ] ),
			esc_html( null === $score ? $words['none'] : $score . ' ' . $words[ $band ] )
		);

		$bar->add_node(
			array(
				'id'    => 'scvx-seo',
				'title' => '<span class="ab-label">' . esc_html__( 'SEO', 'scanvexa-seo' ) . '</span>' . $badge,
				'href'  => admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ),
				'meta'  => array( 'title' => __( 'Scanvexa SEO', 'scanvexa-seo' ) ),
			)
		);

		$children = array(
			'scvx-seo-dashboard' => array( __( 'Dashboard', 'scanvexa-seo' ), admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ) ),
			'scvx-seo-audit'     => array( __( 'Site Audit', 'scanvexa-seo' ), admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG . '&view=issues' ) ),
			'scvx-seo-redirects' => array( __( 'Redirects', 'scanvexa-seo' ), admin_url( 'admin.php?page=' . Menu::REDIRECTS_SLUG ) ),
			'scvx-seo-settings'  => array( __( 'Settings', 'scanvexa-seo' ), admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG ) ),
		);
		if ( ! Plugin::premium() ) {
			unset( $children['scvx-seo-redirects'] );
		}
		foreach ( $children as $id => $child ) {
			$bar->add_node(
				array(
					'id'     => $id,
					'parent' => 'scvx-seo',
					'title'  => esc_html( $child[0] ),
					'href'   => $child[1],
				)
			);
		}

		if ( is_admin() || ! is_singular() ) {
			return;
		}

		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$edit = get_edit_post_link( $post_id, 'raw' );
		if ( $edit ) {
			$page_score = $this->page_score( $post_id );
			$label      = null === $page_score
				? __( 'Edit SEO for this page', 'scanvexa-seo' )
				/* translators: %d: this page's SEO score out of 100 */
				: sprintf( __( 'Edit SEO for this page (score %d)', 'scanvexa-seo' ), $page_score );

			$bar->add_node(
				array(
					'id'     => 'scvx-seo-edit',
					'parent' => 'scvx-seo',
					'title'  => esc_html( $label ),
					'href'   => $edit,
				)
			);
		}

		$meta    = $plugin->get( 'seo.meta_repository' );
		$noindex = $meta ? (bool) $meta->get( $post_id, 'robots_noindex' ) : false;
		$bar->add_node(
			array(
				'id'     => 'scvx-seo-robots',
				'parent' => 'scvx-seo',
				'title'  => esc_html( $noindex ? __( 'This page is set to noindex', 'scanvexa-seo' ) : __( 'This page can be indexed', 'scanvexa-seo' ) ),
				'href'   => $edit ?: false,
				'meta'   => array( 'title' => __( 'Search engines are told to skip this page when it is noindex.', 'scanvexa-seo' ) ),
			)
		);
	}

	private function page_score( int $post_id ): ?int {
		$key   = 'page_score_' . $post_id;
		$found = false;
		$value = wp_cache_get( $key, 'scvx_reports', false, $found );
		if ( $found ) {
			return '' === $value ? null : (int) $value;
		}

		global $wpdb;
		$table = Migrator::table( 'index' );
		$score = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- single read, cached for the request below; $table is from Migrator::table().
			$wpdb->prepare( "SELECT seo_score FROM {$table} WHERE object_id = %d AND object_type = %s LIMIT 1", $post_id, get_post_type( $post_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		wp_cache_set( $key, null === $score ? '' : (int) $score, 'scvx_reports', 300 );

		return null === $score ? null : (int) $score;
	}
}
