<?php
/**
 * Database access for the link table.
 *
 * @package Scvx\Modules\LinkHealth
 */

namespace Scvx\Modules\LinkHealth;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkStore {

	public const STATUSES = array( 'unchecked', 'ok', 'broken', 'redirect', 'timeout', 'ignored' );

	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'scvx_links';
	}

	/**
	 * Make the stored links of one post match the given list.
	 *
	 * @param array<int,array{url:string,anchor:string,internal:bool}> $links
	 */
	public static function sync_post( int $post_id, array $links ): void {
		global $wpdb;
		$t = self::table();

		$existing = (array) $wpdb->get_col( $wpdb->prepare( "SELECT url_hash FROM {$t} WHERE source_post_id = %d", $post_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$keep     = array();

		foreach ( $links as $link ) {
			$hash   = md5( $link['url'] );
			$keep[] = $hash;
			if ( in_array( $hash, $existing, true ) ) {
				$wpdb->update( $t, array( 'anchor' => $link['anchor'] ), array( 'source_post_id' => $post_id, 'url_hash' => $hash ) );
				continue;
			}
			$wpdb->insert(
				$t,
				array(
					'source_post_id' => $post_id,
					'url'            => $link['url'],
					'url_hash'       => $hash,
					'is_internal'    => $link['internal'] ? 1 : 0,
					'status'         => 'unchecked',
					'anchor'         => $link['anchor'],
					'created_at'     => current_time( 'mysql', true ),
				)
			);
		}

		foreach ( array_diff( $existing, $keep ) as $gone ) {
			$wpdb->delete( $t, array( 'source_post_id' => $post_id, 'url_hash' => $gone ) );
		}
	}

	public static function delete_for_post( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'source_post_id' => $post_id ) );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $row ? $row : null;
	}

	/**
	 * Links waiting for a check.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function due( bool $internal, int $limit, int $interval_days ): array {
		global $wpdb;
		$t     = self::table();
		$now   = time();
		$stale = gmdate( 'Y-m-d H:i:s', $now - max( 1, $interval_days ) * DAY_IN_SECONDS );
		$retry = gmdate( 'Y-m-d H:i:s', $now - HOUR_IN_SECONDS );

		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE is_internal = %d AND status <> 'ignored'
				AND ( last_checked IS NULL OR last_checked < %s OR ( fail_count > 0 AND fail_count < 2 AND last_checked < %s ) )
				ORDER BY last_checked IS NULL DESC, last_checked ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$internal ? 1 : 0,
				$stale,
				$retry,
				$limit
			),
			ARRAY_A
		);
	}

	public static function has_due( bool $external, int $interval_days ): bool {
		global $wpdb;
		$t     = self::table();
		$stale = gmdate( 'Y-m-d H:i:s', time() - max( 1, $interval_days ) * DAY_IN_SECONDS );
		$ext   = $external ? '' : ' AND is_internal = 1';

		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE status <> 'ignored'{$ext} AND ( last_checked IS NULL OR last_checked < %s ) LIMIT 1", $stale ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * @param array<string,mixed> $fields
	 */
	public static function update( int $id, array $fields ): void {
		global $wpdb;
		$wpdb->update( self::table(), $fields, array( 'id' => $id ) );
	}

	/**
	 * Mark links for a re-check on the next run.
	 *
	 * @param int[] $ids
	 */
	public static function reset( array $ids ): int {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$t  = self::table();
		$in = implode( ',', $ids );

		return (int) $wpdb->query( "UPDATE {$t} SET status = 'unchecked', last_checked = NULL, fail_count = 0 WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @param int[] $ids
	 */
	public static function set_status( array $ids, string $status ): int {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids || ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}
		if ( 'unchecked' === $status ) {
			return self::reset( $ids );
		}
		$t  = self::table();
		$in = implode( ',', $ids );

		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = %s, fail_count = 0 WHERE id IN ({$in})", $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * @param int[] $ids
	 */
	public static function delete( array $ids ): int {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$t  = self::table();
		$in = implode( ',', $ids );

		return (int) $wpdb->query( "DELETE FROM {$t} WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @return array{total:int,by_status:array<string,int>,last_checked:?string}
	 */
	public static function stats(): array {
		global $wpdb;
		$t    = self::table();
		$rows = (array) $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$t} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by   = array_fill_keys( self::STATUSES, 0 );
		$sum  = 0;
		foreach ( $rows as $r ) {
			$by[ $r['status'] ] = (int) $r['c'];
			$sum               += (int) $r['c'];
		}

		return array(
			'total'        => $sum,
			'by_status'    => $by,
			'last_checked' => $wpdb->get_var( "SELECT MAX(last_checked) FROM {$t}" ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * @param array{status?:string,type?:string,search?:string,per_page?:int,page?:int} $args
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function list( array $args ): array {
		global $wpdb;
		$t     = self::table();
		$where = array( '1=1' );
		$vals  = array();

		$status = $args['status'] ?? 'all';
		if ( in_array( $status, self::STATUSES, true ) ) {
			$where[] = 'l.status = %s';
			$vals[]  = $status;
		}
		$type = $args['type'] ?? 'all';
		if ( 'internal' === $type || 'external' === $type ) {
			$where[] = 'l.is_internal = %d';
			$vals[]  = 'internal' === $type ? 1 : 0;
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '( l.url LIKE %s OR l.anchor LIKE %s )';
			$vals[]  = $like;
			$vals[]  = $like;
		}

		$per    = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$offset = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per;
		$w      = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$t} l WHERE {$w}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total     = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $count_sql, $vals ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$sql   = "SELECT l.*, p.post_title FROM {$t} l LEFT JOIN {$wpdb->posts} p ON p.ID = l.source_post_id WHERE {$w}
			ORDER BY FIELD(l.status,'broken','timeout','redirect','unchecked','ok','ignored'), l.id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$items = (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $vals, array( $per, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array( 'items' => $items, 'total' => $total );
	}

	public static function broken_count(): int {
		global $wpdb;
		$t = self::table();

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE status = 'broken'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
