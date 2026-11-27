<?php
/**
 * Redirect manager and 404 monitor.
 *
 * - Exact and regex redirect rules (301, 302, 307, 308, 410 Gone) with hit counts.
 * - Aggregated 404 log (one row per unique URL) with one-click conversion to a redirect.
 * - Optional automatic 301 when a published post's slug changes.
 * - Daily pruning of old 404 entries.
 *
 * Nothing leaves the site: this module makes no external requests.
 *
 * @package Scvx\Redirects
 */

namespace Scvx\Redirects;

use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Database\Migrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin-owned tables with fixed names built by Migrator::table(); values always go through $wpdb->prepare().

final class RedirectManager implements Registrable {

	public const OPTION     = 'scvx_redirect_options';
	public const CRON_HOOK  = 'scvx_prune_404_log';
	public const CACHE_GRP  = 'scvx_redirects';
	public const MAX_REGEX  = 200;
	public const TYPES      = array( 301, 302, 307, 308, 410 );

	/** @var int[] Rule ids hit during this request, flushed on shutdown. */
	private array $pending_hits = array();

	public function register(): void {
		// Front end: match redirects first, log 404s last.
		add_action( 'template_redirect', array( $this, 'handle_request' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_log_404' ), 99 );
		add_action( 'post_updated', array( $this, 'maybe_redirect_on_slug_change' ), 10, 3 );

		add_action( self::CRON_HOOK, array( $this, 'prune_404_log' ) );
		add_action( 'init', array( $this, 'schedule_prune' ) );
	}

	// -----------------------------------------------------------------
	// Options.
	// -----------------------------------------------------------------

	/**
	 * @return array{log_404:bool,skip_bots:bool,retention_days:int,auto_slug:bool,exclusions:string}
	 */
	public static function options(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		return array(
			'log_404'        => array_key_exists( 'log_404', $saved ) ? (bool) $saved['log_404'] : true,
			'skip_bots'      => array_key_exists( 'skip_bots', $saved ) ? (bool) $saved['skip_bots'] : true,
			'retention_days' => isset( $saved['retention_days'] ) ? max( 1, min( 365, (int) $saved['retention_days'] ) ) : 30,
			'auto_slug'      => ! empty( $saved['auto_slug'] ),
			'exclusions'     => isset( $saved['exclusions'] ) ? (string) $saved['exclusions'] : "/feed*\n/wp-admin/*\n/wp-json/*\n/xmlrpc.php",
		);
	}

	/**
	 * @param array<string,mixed> $input Raw form input.
	 */
	public static function save_options( array $input ): void {
		update_option(
			self::OPTION,
			array(
				'log_404'        => ! empty( $input['log_404'] ),
				'skip_bots'      => ! empty( $input['skip_bots'] ),
				'retention_days' => max( 1, min( 365, (int) ( $input['retention_days'] ?? 30 ) ) ),
				'auto_slug'      => ! empty( $input['auto_slug'] ),
				'exclusions'     => sanitize_textarea_field( (string) ( $input['exclusions'] ?? '' ) ),
			),
			false
		);
	}

	public function schedule_prune(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	// -----------------------------------------------------------------
	// Path helpers.
	// -----------------------------------------------------------------

	/**
	 * Normalise a path for storage and comparison: leading slash, no query
	 * string or fragment, no trailing slash (except the root), no home-folder
	 * prefix when WordPress lives in a sub-directory.
	 */
	public static function normalize_path( string $path ): string {
		$path = trim( $path );

		if ( preg_match( '#^https?://#i', $path ) ) {
			$parsed = wp_parse_url( $path );
			$path   = (string) ( $parsed['path'] ?? '/' );
		}

		$path = (string) strtok( $path, '?#' );
		$path = '/' . ltrim( $path, '/' );

		$home = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$home = untrailingslashit( $home );
		if ( '' !== $home && 0 === stripos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) );
		} elseif ( '' !== $home && strtolower( $path ) === strtolower( $home ) ) {
			$path = '/';
		}

		$path = rawurldecode( $path );

		return '/' === $path ? '/' : untrailingslashit( $path );
	}

	private function request_path(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalised and only compared / stored via prepare().

		return self::normalize_path( (string) $uri );
	}

	/**
	 * Validate and normalise a redirect target. Returns '' when it is unsafe
	 * (anything other than a site-relative path or an http(s) URL).
	 */
	public static function sanitize_target( string $target ): string {
		$target = trim( $target );

		if ( '' === $target ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $target ) ) {
			return esc_url_raw( $target );
		}
		if ( '/' === $target[0] && ( ! isset( $target[1] ) || ( '/' !== $target[1] && '\\' !== $target[1] ) ) ) {
			return $target;
		}

		return '';
	}

	// -----------------------------------------------------------------
	// Front end: redirect matching.
	// -----------------------------------------------------------------

	public function handle_request(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}

		$path = $this->request_path();
		$rule = $this->find_rule( $path );

		if ( ! $rule ) {
			return;
		}

		$type = (int) $rule['redirect_type'];

		if ( 410 === $type ) {
			$this->queue_hit( (int) $rule['id'] );
			status_header( 410 );
			nocache_headers();
			wp_die(
				esc_html__( 'This page has been permanently removed.', 'scanvexa-seo' ),
				esc_html__( 'Gone', 'scanvexa-seo' ),
				array( 'response' => 410 )
			);
		}

		$target = (string) $rule['target_path'];

		if ( 'regex' === ( $rule['match_type'] ?? 'exact' ) ) {
			$target = (string) preg_replace( '#' . $this->regex_body( (string) $rule['source_path'] ) . '#i', $target, $path );
		}

		$target = self::sanitize_target( $target );
		if ( '' === $target ) {
			return;
		}

		// Never redirect a URL to itself (loop guard).
		if ( self::normalize_path( $target ) === $path && ! preg_match( '#^https?://#i', $target ) ) {
			return;
		}

		$url = preg_match( '#^https?://#i', $target ) ? $target : home_url( $target );

		// Preserve the original query string for site-relative targets.
		$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- appended via add_query_arg after parse_str.
		if ( '' !== $query && false === strpos( $url, '?' ) && ! preg_match( '#^https?://#i', $target ) ) {
			parse_str( $query, $args );
			if ( is_array( $args ) && $args ) {
				$url = add_query_arg( array_map( 'sanitize_text_field', array_map( 'strval', array_filter( $args, 'is_scalar' ) ) ), $url );
			}
		}

		$this->queue_hit( (int) $rule['id'] );

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- target is an admin-authored redirect rule, validated by sanitize_target(); external targets are intentional.
		wp_redirect( $url, $type ? $type : 301, 'Scanvexa SEO' );
		exit;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function find_rule( string $path ): ?array {
		global $wpdb;

		$table = Migrator::table( 'redirects' );

		$cache_key = 'exact_' . md5( strtolower( $path ) );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GRP );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = 'active' AND match_type = 'exact' AND source_path IN (%s, %s) LIMIT 1",
				$path,
				'/' === $path ? '/' : $path . '/'
			),
			ARRAY_A
		);

		if ( ! $row ) {
			$row = $this->find_regex_rule( $path );
		}

		wp_cache_set( $cache_key, $row ? $row : 0, self::CACHE_GRP, 300 );

		return $row ? $row : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function find_regex_rule( string $path ): ?array {
		global $wpdb;

		$table = Migrator::table( 'redirects' );
		$rules = wp_cache_get( 'regex_rules', self::CACHE_GRP );

		if ( false === $rules ) {
			$rules = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'active' AND match_type = 'regex' ORDER BY id ASC LIMIT %d", self::MAX_REGEX ),
				ARRAY_A
			);
			$rules = is_array( $rules ) ? $rules : array();
			wp_cache_set( 'regex_rules', $rules, self::CACHE_GRP, 300 );
		}

		foreach ( $rules as $rule ) {
			$result = @preg_match( '#' . $this->regex_body( (string) $rule['source_path'] ) . '#i', $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad stored pattern must never break the front end.
			if ( 1 === $result ) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * Delimiter-safe body for a stored regex (the delimiter is "#").
	 */
	private function regex_body( string $pattern ): string {
		return str_replace( '#', '\#', $pattern );
	}

	public static function is_valid_regex( string $pattern ): bool {
		return false !== @preg_match( '#' . str_replace( '#', '\#', $pattern ) . '#i', '/test' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- validating user input.
	}

	private function queue_hit( int $id ): void {
		if ( ! $this->pending_hits ) {
			add_action( 'shutdown', array( $this, 'flush_hits' ), 99 );
		}
		$this->pending_hits[] = $id;
	}

	public function flush_hits(): void {
		global $wpdb;

		$table = Migrator::table( 'redirects' );

		foreach ( array_count_values( $this->pending_hits ) as $id => $count ) {
			$wpdb->query(
				$wpdb->prepare( "UPDATE {$table} SET hits = hits + %d, last_hit_at = %s WHERE id = %d", $count, current_time( 'mysql' ), $id )
			);
		}

		$this->pending_hits = array();
	}

	private function flush_cache(): void {
		if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( self::CACHE_GRP );
			return;
		}
		wp_cache_delete( 'regex_rules', self::CACHE_GRP );
		// Exact-match entries expire on their own (5 minutes) on caches without group flush.
	}

	// -----------------------------------------------------------------
	// 404 monitor.
	// -----------------------------------------------------------------

	public function maybe_log_404(): void {
		if ( is_admin() || ! is_404() ) {
			return;
		}

		$options = self::options();
		if ( ! $options['log_404'] ) {
			return;
		}

		$path = $this->request_path();

		if ( $this->is_asset_path( $path ) || $this->is_excluded( $path, $options['exclusions'] ) ) {
			return;
		}
		if ( $options['skip_bots'] && $this->is_crawler() ) {
			return;
		}

		global $wpdb;

		$table   = Migrator::table( 'log_404' );
		$now     = current_time( 'mysql' );
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$path    = substr( $path, 0, 500 );

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (path_hash, path, hits, first_seen, last_seen, referer, ignored)
				VALUES (%s, %s, 1, %s, %s, %s, 0)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referer = IF(VALUES(referer) <> '', VALUES(referer), referer)",
				md5( strtolower( $path ) ),
				$path,
				$now,
				$now,
				substr( $referer, 0, 500 )
			)
		);
	}

	private function is_asset_path( string $path ): bool {
		return (bool) preg_match( '/\.(?:png|jpe?g|gif|webp|avif|svg|ico|css|js|map|woff2?|ttf|eot|otf|mp4|webm|mp3|pdf|zip)$/i', $path );
	}

	private function is_excluded( string $path, string $patterns ): bool {
		foreach ( preg_split( '/\R/', $patterns ) ?: array() as $pattern ) {
			$pattern = trim( $pattern );
			if ( '' === $pattern ) {
				continue;
			}
			$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
			if ( preg_match( $regex, $path ) ) {
				return true;
			}
		}

		return false;
	}

	private function is_crawler(): bool {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';

		return '' === $agent || (bool) preg_match( '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|headless|monitor|curl|wget|python-requests/', $agent );
	}

	public function prune_404_log(): void {
		global $wpdb;

		$table = Migrator::table( 'log_404' );
		$days  = self::options()['retention_days'];

		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$table} WHERE last_seen < %s", gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $days * DAY_IN_SECONDS ) ) // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared against site-local DATETIME values.
		);
	}

	// -----------------------------------------------------------------
	// Auto redirect on slug change.
	// -----------------------------------------------------------------

	/**
	 * @param int      $post_id     Post id.
	 * @param \WP_Post $post_after  Post after the update.
	 * @param \WP_Post $post_before Post before the update.
	 */
	public function maybe_redirect_on_slug_change( $post_id, $post_after, $post_before ): void {
		if ( ! self::options()['auto_slug'] ) {
			return;
		}
		if ( ! $post_after instanceof \WP_Post || ! $post_before instanceof \WP_Post ) {
			return;
		}
		if ( 'publish' !== $post_after->post_status || 'publish' !== $post_before->post_status ) {
			return;
		}
		if ( $post_after->post_name === $post_before->post_name || '' === $post_before->post_name ) {
			return;
		}
		if ( ! is_post_type_viewable( $post_after->post_type ) ) {
			return;
		}

		$old = get_permalink( $post_before );
		$new = get_permalink( $post_after );

		if ( ! $old || ! $new ) {
			return;
		}

		$old_path = self::normalize_path( $old );
		$new_path = self::normalize_path( $new );

		if ( $old_path === $new_path ) {
			return;
		}

		$this->save_rule(
			array(
				'source_path'   => $old_path,
				'target_path'   => $new_path,
				'redirect_type' => 301,
				'match_type'    => 'exact',
			),
			true
		);
	}

	// -----------------------------------------------------------------
	// Rule CRUD.
	// -----------------------------------------------------------------

	/**
	 * Create or update a rule.
	 *
	 * @param array<string,mixed> $data           source_path, target_path, redirect_type, match_type, status, id.
	 * @param bool                $skip_if_exists When true, an existing active rule for the same source is kept.
	 * @return int|\WP_Error Rule id or error.
	 */
	public function save_rule( array $data, bool $skip_if_exists = false ) {
		global $wpdb;

		$table = Migrator::table( 'redirects' );
		$match = 'regex' === ( $data['match_type'] ?? 'exact' ) ? 'regex' : 'exact';
		$type  = (int) ( $data['redirect_type'] ?? 301 );
		$type  = in_array( $type, self::TYPES, true ) ? $type : 301;
		$id    = (int) ( $data['id'] ?? 0 );

		$source = trim( (string) ( $data['source_path'] ?? '' ) );
		if ( '' === $source ) {
			return new \WP_Error( 'scvx_source', __( 'Enter the old URL to redirect from.', 'scanvexa-seo' ) );
		}

		if ( 'regex' === $match ) {
			if ( ! self::is_valid_regex( $source ) ) {
				return new \WP_Error( 'scvx_regex', __( 'That regular expression is not valid.', 'scanvexa-seo' ) );
			}
		} else {
			$source = self::normalize_path( $source );
		}

		$target = '';
		if ( 410 !== $type ) {
			$target = self::sanitize_target( (string) ( $data['target_path'] ?? '' ) );
			if ( '' === $target ) {
				return new \WP_Error( 'scvx_target', __( 'Enter a target that starts with "/" or "https://".', 'scanvexa-seo' ) );
			}
			if ( 'exact' === $match && ! preg_match( '#^https?://#i', $target ) && self::normalize_path( $target ) === $source ) {
				return new \WP_Error( 'scvx_loop', __( 'The old and new URL are the same, which would cause a redirect loop.', 'scanvexa-seo' ) );
			}
		}

		$status = ( 'inactive' === ( $data['status'] ?? 'active' ) ) ? 'inactive' : 'active';

		if ( 'exact' === $match ) {
			$existing = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE match_type = 'exact' AND source_path = %s AND id <> %d LIMIT 1",
					$source,
					$id
				)
			);
			if ( $existing ) {
				if ( $skip_if_exists ) {
					return $existing;
				}
				return new \WP_Error( 'scvx_duplicate', __( 'A redirect from that URL already exists.', 'scanvexa-seo' ) );
			}
		}

		$row = array(
			'source_path'   => substr( $source, 0, 500 ),
			'target_path'   => substr( $target, 0, 500 ),
			'redirect_type' => $type,
			'match_type'    => $match,
			'status'        => $status,
		);

		if ( $id > 0 ) {
			$wpdb->update( $table, $row, array( 'id' => $id ) );
		} else {
			$row['created_by'] = get_current_user_id() ? get_current_user_id() : null;
			$row['created_at'] = current_time( 'mysql' );
			$wpdb->insert( $table, $row );
			$id = (int) $wpdb->insert_id;
		}

		$this->flush_cache();

		return $id;
	}

	/**
	 * @param int[] $ids
	 */
	public function delete_rules( array $ids ): int {
		return $this->bulk( 'delete', $ids );
	}

	/**
	 * @param string $action delete|activate|deactivate.
	 * @param int[]  $ids
	 */
	public function bulk( string $action, array $ids ): int {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}

		$table        = Migrator::table( 'redirects' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		switch ( $action ) {
			case 'delete':
				$sql = "DELETE FROM {$table} WHERE id IN ({$placeholders})";
				break;
			case 'activate':
				$sql = "UPDATE {$table} SET status = 'active' WHERE id IN ({$placeholders})";
				break;
			case 'deactivate':
				$sql = "UPDATE {$table} SET status = 'inactive' WHERE id IN ({$placeholders})";
				break;
			default:
				return 0;
		}

		$affected = (int) $wpdb->query( $wpdb->prepare( $sql, $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are generated above.
		$this->flush_cache();

		return $affected;
	}

	/**
	 * @param array<string,mixed> $args status, search, orderby, order, per_page, page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public function list_rules( array $args = array() ): array {
		global $wpdb;

		$table    = Migrator::table( 'redirects' );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$where    = array( '1=1' );
		$params   = array();

		if ( in_array( $args['status'] ?? '', array( 'active', 'inactive' ), true ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(source_path LIKE %s OR target_path LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$orderby = in_array( $args['orderby'] ?? '', array( 'hits', 'created_at', 'last_hit_at', 'source_path' ), true ) ? $args['orderby'] : 'created_at';
		$order   = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
		$where   = implode( ' AND ', $where );

		$total = (int) ( $params
			? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );

		$params[] = $per_page;
		$params[] = ( $page - 1 ) * $per_page;

		$items = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d", $params ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * @return array{rules:int,active:int,hits:int,open_404:int,hits_404:int}
	 */
	public function stats(): array {
		global $wpdb;

		$redirects = Migrator::table( 'redirects' );
		$log       = Migrator::table( 'log_404' );

		$r = $wpdb->get_row( "SELECT COUNT(*) AS total, SUM(status = 'active') AS active, COALESCE(SUM(hits),0) AS hits FROM {$redirects}", ARRAY_A );
		$l = $wpdb->get_row( "SELECT COUNT(*) AS total, COALESCE(SUM(hits),0) AS hits FROM {$log} WHERE ignored = 0", ARRAY_A );

		return array(
			'rules'    => (int) ( $r['total'] ?? 0 ),
			'active'   => (int) ( $r['active'] ?? 0 ),
			'hits'     => (int) ( $r['hits'] ?? 0 ),
			'open_404' => (int) ( $l['total'] ?? 0 ),
			'hits_404' => (int) ( $l['hits'] ?? 0 ),
		);
	}

	// -----------------------------------------------------------------
	// 404 log CRUD.
	// -----------------------------------------------------------------

	/**
	 * @param array<string,mixed> $args view (open|ignored), search, orderby, order, per_page, page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public function list_404( array $args = array() ): array {
		global $wpdb;

		$table    = Migrator::table( 'log_404' );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$where    = array( 'ignored = %d' );
		$params   = array( 'ignored' === ( $args['view'] ?? 'open' ) ? 1 : 0 );

		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'path LIKE %s';
			$params[] = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
		}

		$orderby = in_array( $args['orderby'] ?? '', array( 'hits', 'last_seen', 'first_seen', 'path' ), true ) ? $args['orderby'] : 'hits';
		$order   = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
		$where   = implode( ' AND ', $where );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$params[] = $per_page;
		$params[] = ( $page - 1 ) * $per_page;

		$items = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d", $params ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Turn a 404 entry into a redirect rule and drop it from the log.
	 *
	 * @return int|\WP_Error New rule id.
	 */
	public function convert_404( int $log_id, string $target, int $type = 301 ) {
		global $wpdb;

		$table = Migrator::table( 'log_404' );
		$path  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT path FROM {$table} WHERE id = %d", $log_id ) );

		if ( '' === $path ) {
			return new \WP_Error( 'scvx_missing', __( 'That 404 entry no longer exists.', 'scanvexa-seo' ) );
		}

		$result = $this->save_rule(
			array(
				'source_path'   => $path,
				'target_path'   => $target,
				'redirect_type' => $type,
				'match_type'    => 'exact',
			)
		);

		if ( ! is_wp_error( $result ) ) {
			$wpdb->delete( $table, array( 'id' => $log_id ) );
		}

		return $result;
	}

	/**
	 * @param int[] $ids
	 */
	public function ignore_404( array $ids, bool $ignored = true ): int {
		return $this->log_bulk( $ignored ? 'ignore' : 'restore', $ids );
	}

	/**
	 * @param int[] $ids
	 */
	public function delete_404( array $ids ): int {
		return $this->log_bulk( 'delete', $ids );
	}

	public function clear_404(): int {
		global $wpdb;

		$table = Migrator::table( 'log_404' );

		return (int) $wpdb->query( "DELETE FROM {$table} WHERE ignored = 0" );
	}

	/**
	 * @param int[] $ids
	 */
	private function log_bulk( string $action, array $ids ): int {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}

		$table        = Migrator::table( 'log_404' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		$sql = match ( $action ) {
			'ignore'  => "UPDATE {$table} SET ignored = 1 WHERE id IN ({$placeholders})",
			'restore' => "UPDATE {$table} SET ignored = 0 WHERE id IN ({$placeholders})",
			default   => "DELETE FROM {$table} WHERE id IN ({$placeholders})",
		};

		return (int) $wpdb->query( $wpdb->prepare( $sql, $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are generated above.
	}

	public static function instance(): ?self {
		$service = Plugin::instance()->get( 'redirects.manager' );

		return $service instanceof self ? $service : null;
	}
}
