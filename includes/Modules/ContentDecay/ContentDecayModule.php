<?php
/**
 * Content Decay module: finds posts that are going stale or losing search
 * traffic and scores them for refresh priority.
 *
 * @package Scvx\Modules\ContentDecay
 */

namespace Scvx\Modules\ContentDecay;

use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ContentDecayModule implements Registrable {

	public const SLUG        = 'scanvexa-seo-refresh';
	public const CRON_HOOK   = 'scvx_content_decay_run';
	public const NONCE       = 'scvx_decay_action';
	public const META_UNTIL  = '_scvx_decay_reviewed_until';
	public const META_HIDDEN = '_scvx_decay_dismissed';
	public const SNOOZE_DAYS = 90;

	public function register(): void {
		add_filter( 'scvx/admin_submenu_items', array( $this, 'menu_item' ) );
		add_filter( 'cron_schedules', array( $this, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- weekly.
		add_action( 'init', array( $this, 'maybe_schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'cron_run' ) );
		add_action( 'admin_post_scvx_decay_recalc', array( $this, 'handle_recalc' ) );
		add_action( 'admin_post_scvx_decay_post', array( $this, 'handle_post_action' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'scvx/rest_controllers', array( $this, 'add_controller' ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $items
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function menu_item( $items ): array {
		$items   = is_array( $items ) ? $items : array();
		$items[] = array(
			'label'    => __( 'Content Refresh', 'scanvexa-seo' ),
			'slug'     => self::SLUG,
			'cap'      => 'view_dashboard',
			'callback' => array( $this, 'render_page' ),
		);

		return $items;
	}

	public function render(): void {
		( new DecayView() )->render();
	}

	/**
	 * @param array<string,mixed> $schedules
	 *
	 * @return array<string,mixed>
	 */
	public function schedules( $schedules ): array {
		$schedules = is_array( $schedules ) ? $schedules : array();
		if ( ! isset( $schedules['scvx_weekly'] ) ) {
			$schedules['scvx_weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once weekly', 'scanvexa-seo' ),
			);
		}

		return $schedules;
	}

	public function maybe_schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'scvx_weekly', self::CRON_HOOK );
		}
	}

	/**
	 * Weekly run, and its own continuation: each call handles one batch and
	 * queues the next, so large sites never hit a time limit.
	 *
	 * @param mixed $continue Truthy when continuing a run already in progress.
	 */
	public function cron_run( $continue = false ): void {
		$collector = new DecayCollector();
		$more      = $continue ? $collector->step() : $collector->start();

		if ( $more ) {
			wp_schedule_single_event( time() + 20, self::CRON_HOOK, array( true ) );
		}
	}

	private function allowed(): bool {
		$caps = Plugin::instance()->get( 'capabilities' );

		return $caps ? (bool) $caps->current_user_can( 'view_dashboard' ) : current_user_can( 'manage_options' );
	}

	private function back( string $notice, array $args = array() ): void {
		$url = add_query_arg( array_merge( array( 'page' => self::SLUG, 'scvx_notice' => $notice ), $args ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public function handle_recalc(): void {
		check_admin_referer( self::NONCE );
		if ( ! $this->allowed() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$more = ( new DecayCollector() )->start();
		if ( $more ) {
			wp_schedule_single_event( time() + 5, self::CRON_HOOK, array( true ) );
		}

		$this->back( $more ? 'running' : 'done' );
	}

	/**
	 * Snooze, dismiss or restore one post. Shared by the classic handler and the REST API.
	 * The caller checks capabilities.
	 *
	 * @param string $op review|dismiss|restore.
	 * @return bool False for an unknown operation.
	 */
	public static function apply_post_action( int $post_id, string $op ): bool {
		switch ( $op ) {
			case 'review':
				update_post_meta( $post_id, self::META_UNTIL, time() + self::SNOOZE_DAYS * DAY_IN_SECONDS );
				return true;
			case 'dismiss':
				update_post_meta( $post_id, self::META_HIDDEN, 1 );
				return true;
			case 'restore':
				delete_post_meta( $post_id, self::META_UNTIL );
				delete_post_meta( $post_id, self::META_HIDDEN );
				return true;
		}

		return false;
	}

	/**
	 * React screen first; the classic PHP view when it is not built or classic=1.
	 */
	public function render_page(): void {
		if ( \Scvx\Admin\ReactApp::render( 'refresh' ) ) {
			return;
		}
		$this->render();
	}

	/**
	 * @param mixed $controllers REST controllers.
	 * @return array<int,object>
	 */
	public function add_controller( $controllers ): array {
		$controllers   = (array) $controllers;
		$controllers[] = new ContentDecayApi();

		return $controllers;
	}

	public function handle_post_action(): void {
		check_admin_referer( self::NONCE );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$op      = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';

		if ( ! $this->allowed() || ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		if ( ! self::apply_post_action( $post_id, $op ) ) {
			$this->back( 'error' );
			return;
		}
		$notice = array(
			'review'  => 'reviewed',
			'dismiss' => 'dismissed',
			'restore' => 'restored',
		)[ $op ];

		$args = array();
		foreach ( array( 'view', 'level', 'type' ) as $key ) {
			if ( ! empty( $_POST['return'][ $key ] ) ) {
				$args[ $key ] = sanitize_key( wp_unslash( $_POST['return'][ $key ] ) );
			}
		}
		$this->back( $notice, $args );
	}

	public function enqueue( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) || \Scvx\Admin\ReactApp::available( 'refresh' ) ) {
			return;
		}
		$rel  = 'admin/modules/content-decay/content-decay.css';
		$file = SCVX_DIR . $rel;
		wp_enqueue_style(
			'scvx-content-decay',
			plugins_url( $rel, SCVX_FILE ),
			array(),
			file_exists( $file ) ? (string) filemtime( $file ) : '1'
		);
	}
}
