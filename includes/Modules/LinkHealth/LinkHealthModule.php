<?php
/**
 * Link Health: finds broken links inside published content.
 *
 * Off by default because checking external links makes outbound requests from
 * the server. Only the URL being checked is sent.
 *
 * @package Scvx\Modules\LinkHealth
 */

namespace Scvx\Modules\LinkHealth;

use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkHealthModule implements Registrable {

	public const DB_VERSION = '1.0.0';
	public const OPTION     = 'scvx_link_health';
	public const CRON_HOOK  = 'scvx_link_health_run';
	public const PAGE_SLUG  = 'scanvexa-seo-links';
	private const CRAWL_OPT = 'scvx_link_health_crawl';
	private const BATCH     = 25;

	/**
	 * @return string[]
	 */
	public static function schemas( string $charset ): array {
		$table = $GLOBALS['wpdb']->prefix . 'scvx_links';

		return array(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source_post_id bigint(20) unsigned NOT NULL,
  url text NOT NULL,
  url_hash char(32) NOT NULL,
  is_internal tinyint(1) NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'unchecked',
  status_code smallint(6) NOT NULL DEFAULT 0,
  final_url text NULL,
  anchor varchar(200) NOT NULL DEFAULT '',
  last_checked datetime NULL,
  fail_count tinyint(3) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_url (source_post_id,url_hash),
  KEY status (status),
  KEY queue (is_internal,last_checked)
) {$charset};",
		);
	}

	/**
	 * @return array{enabled:bool,check_external:bool,excluded:string,max_per_run:int,recheck_days:int}
	 */
	public static function options(): array {
		$o = wp_parse_args(
			(array) get_option( self::OPTION, array() ),
			array(
				'enabled'        => false,
				'check_external' => true,
				'excluded'       => '',
				'max_per_run'    => 20,
				'recheck_days'   => 7,
			)
		);

		return array(
			'enabled'        => (bool) $o['enabled'],
			'check_external' => (bool) $o['check_external'],
			'excluded'       => (string) $o['excluded'],
			'max_per_run'    => max( 1, min( 100, (int) $o['max_per_run'] ) ),
			'recheck_days'   => max( 1, min( 90, (int) $o['recheck_days'] ) ),
		);
	}

	/**
	 * Number of links currently confirmed broken (0 while the feature is off).
	 * Other modules may call this to show an issue indicator.
	 */
	public static function broken_count(): int {
		static $count = null;
		if ( null !== $count ) {
			return $count;
		}
		if ( ! self::options()['enabled'] ) {
			return $count = 0;
		}
		$cached = get_transient( 'scvx_lh_broken' );
		if ( false === $cached ) {
			$cached = LinkStore::broken_count();
			set_transient( 'scvx_lh_broken', $cached, 10 * MINUTE_IN_SECONDS );
		}

		return $count = (int) $cached;
	}

	public static function forget_counts(): void {
		delete_transient( 'scvx_lh_broken' );
	}

	/**
	 * @return string[]
	 */
	public static function excluded_domains(): array {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', self::options()['excluded'] ) ?: array() ) ) );
	}

	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'add_schedule' ) );
		add_action( 'init', array( $this, 'maintain_schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run' ) );
		add_action( 'save_post', array( $this, 'on_save_post' ), 20, 2 );
		add_action( 'deleted_post', array( LinkStore::class, 'delete_for_post' ) );
		add_filter( 'scvx/admin_submenu_items', array( $this, 'menu_item' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'scvx/rest_controllers', array( $this, 'add_controller' ) );

		( new LinkActions() )->register();
	}

	/**
	 * @param array<string,array<string,mixed>> $schedules
	 * @return array<string,array<string,mixed>>
	 */
	public function add_schedule( $schedules ) {
		$schedules['scvx_fifteen_minutes'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes', 'scanvexa-seo' ),
		);

		return $schedules;
	}

	/**
	 * Schedule while there is work; unschedule when the feature is off.
	 */
	public function maintain_schedule(): void {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( ! self::options()['enabled'] ) {
			if ( $scheduled ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}

		if ( $scheduled ) {
			return;
		}

		// Look for pending work at most once an hour.
		if ( false !== get_transient( 'scvx_lh_idle' ) ) {
			return;
		}
		if ( $this->has_work() ) {
			wp_schedule_event( time() + 60, 'scvx_fifteen_minutes', self::CRON_HOOK );
		} else {
			set_transient( 'scvx_lh_idle', 1, HOUR_IN_SECONDS );
		}
	}

	private function has_work(): bool {
		$o = self::options();

		return ! $this->crawl_state()['done'] || LinkStore::has_due( $o['check_external'], $o['recheck_days'] );
	}

	/**
	 * @return array{last_id:int,done:bool}
	 */
	private function crawl_state(): array {
		$s = (array) get_option( self::CRAWL_OPT, array() );

		return array(
			'last_id' => (int) ( $s['last_id'] ?? 0 ),
			'done'    => (bool) ( $s['done'] ?? false ),
		);
	}

	/**
	 * Start a fresh crawl of existing content.
	 */
	public static function restart_crawl(): void {
		update_option( self::CRAWL_OPT, array( 'last_id' => 0, 'done' => false ), false );
		delete_transient( 'scvx_lh_idle' );
	}

	/**
	 * @return string[]
	 */
	private function post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		return array_values( $types );
	}

	/**
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public function on_save_post( $post_id, $post ): void {
		if ( ! self::options()['enabled'] || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, $this->post_types(), true ) ) {
			LinkStore::delete_for_post( (int) $post_id );
			self::forget_counts();
			return;
		}

		$this->scan_post( $post );
		delete_transient( 'scvx_lh_idle' );
	}

	public function scan_post( \WP_Post $post ): void {
		$links = LinkExtractor::extract( (string) $post->post_content, home_url() );
		LinkStore::sync_post( (int) $post->ID, $links );
		self::forget_counts();
	}

	/**
	 * Cron: crawl one batch of posts, then check due links.
	 */
	public function run(): void {
		$o = self::options();
		if ( ! $o['enabled'] ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$started = microtime( true );

		$this->crawl_batch();

		$checker  = new LinkChecker();
		$excluded = self::excluded_domains();

		foreach ( LinkStore::due( true, 200, $o['recheck_days'] ) as $row ) {
			$checker->check_row( $row, $excluded );
		}

		if ( $o['check_external'] ) {
			foreach ( LinkStore::due( false, $o['max_per_run'], $o['recheck_days'] ) as $row ) {
				if ( microtime( true ) - $started > 60 ) {
					break;
				}
				$checker->check_row( $row, $excluded );
			}
		}

		self::forget_counts();

		if ( ! $this->has_work() ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			set_transient( 'scvx_lh_idle', 1, HOUR_IN_SECONDS );
		}
	}

	private function crawl_batch(): void {
		$state = $this->crawl_state();
		if ( $state['done'] ) {
			return;
		}

		global $wpdb;
		$types = $this->post_types();
		if ( ! $types ) {
			update_option( self::CRAWL_OPT, array( 'last_id' => 0, 'done' => true ), false );
			return;
		}

		$ph  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND ID > %d AND post_type IN ({$ph}) ORDER BY ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( $state['last_id'] ), $types, array( self::BATCH ) )
			)
		);

		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( $post ) {
				$this->scan_post( $post );
			}
		}

		update_option(
			self::CRAWL_OPT,
			array(
				'last_id' => $ids ? (int) end( $ids ) : $state['last_id'],
				'done'    => count( $ids ) < self::BATCH,
			),
			false
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $items
	 * @return array<int,array<string,mixed>>
	 */
	public function menu_item( $items ) {
		$items   = (array) $items;
		$items[] = array(
			'label'    => __( 'Link Health', 'scanvexa-seo' ),
			'slug'     => self::PAGE_SLUG,
			'cap'      => 'manage_redirects',
			'callback' => array( $this, 'render_page' ),
		);

		return $items;
	}

	/**
	 * React screen first; the classic PHP view when it is not built or classic=1.
	 */
	public function render_page(): void {
		if ( \Scvx\Admin\ReactApp::render( 'links' ) ) {
			return;
		}
		( new LinkHealthView() )->render();
	}

	/**
	 * @param mixed $controllers REST controllers.
	 * @return array<int,object>
	 */
	public function add_controller( $controllers ): array {
		$controllers   = (array) $controllers;
		$controllers[] = new LinkHealthApi();

		return $controllers;
	}

	public function enqueue( string $hook ): void {
		if ( false === strpos( $hook, self::PAGE_SLUG ) || \Scvx\Admin\ReactApp::available( 'links' ) ) {
			return;
		}

		$dir = defined( 'SCVX_DIR' ) ? SCVX_DIR : '';
		$url = defined( 'SCVX_URL' ) ? SCVX_URL : plugin_dir_url( __DIR__ . '/../../../scanvexa-seo.php' );

		$css = $dir . 'admin/modules/link-health/link-health.css';
		$js  = $dir . 'admin/modules/link-health/link-health.js';

		wp_enqueue_style( 'scvx-link-health', $url . 'admin/modules/link-health/link-health.css', array(), file_exists( $css ) ? (string) filemtime( $css ) : '1.0.0' );
		wp_enqueue_script( 'scvx-link-health', $url . 'admin/modules/link-health/link-health.js', array(), file_exists( $js ) ? (string) filemtime( $js ) : '1.0.0', true );
	}

	/**
	 * Whether the current user may manage link health (redirect permission).
	 */
	public static function user_can_manage(): bool {
		$caps = Plugin::instance()->get( 'capabilities' );

		return $caps ? (bool) $caps->current_user_can( 'manage_redirects' ) : current_user_can( 'manage_options' );
	}
}
