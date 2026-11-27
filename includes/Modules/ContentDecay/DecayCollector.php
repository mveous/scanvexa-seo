<?php
/**
 * Gathers local and (cached) Search Console signals for a batch of posts,
 * scores them with FreshnessScorer and stores the results.
 *
 * @package Scvx\Modules\ContentDecay
 */

namespace Scvx\Modules\ContentDecay;

use Scvx\Database\Migrator;
use Scvx\Google\Credentials;
use Scvx\Google\GoogleData;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DecayCollector {

	public const RESULTS   = 'scvx_decay_results';
	public const STATE     = 'scvx_decay_state';
	public const SNAPSHOTS = 'scvx_decay_gsc_snapshots';
	public const BATCH     = 100;
	/** Results below this score are not stored (keeps the option small on big sites). */
	public const MIN_STORE = 10;

	/**
	 * Start a fresh run and process the first batch.
	 *
	 * @return bool True when more batches remain.
	 */
	public function start(): bool {
		update_option(
			self::STATE,
			array(
				'status'  => 'running',
				'last_id' => 0,
				'started' => time(),
				'seen'    => 0,
				'rows'    => array(),
				'gsc'     => $this->gsc_map(),
			),
			false
		);

		return $this->step();
	}

	/**
	 * Process one batch. Returns true when more batches remain.
	 */
	public function step(): bool {
		global $wpdb;

		$state = get_option( self::STATE );
		if ( ! is_array( $state ) || 'running' !== ( $state['status'] ?? '' ) ) {
			return false;
		}

		$types = self::post_types();
		if ( ! $types ) {
			$this->finish( $state );
			return false;
		}

		$in  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql = $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built from count().
			"SELECT ID, post_type, post_title, post_content, post_date_gmt, post_modified_gmt FROM {$wpdb->posts} WHERE post_status = 'publish' AND ID > %d AND post_type IN ($in) ORDER BY ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			array_merge( array( (int) $state['last_id'] ), $types, array( self::BATCH ) )
		);
		$posts = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

		if ( ! $posts ) {
			$this->finish( $state );
			return false;
		}

		$index = $this->index_rows( wp_list_pluck( $posts, 'ID' ) );
		$now   = time();
		$year  = (int) wp_date( 'Y' );

		foreach ( $posts as $p ) {
			$id               = (int) $p->ID;
			$state['last_id'] = $id;
			++$state['seen'];

			$idx   = $index[ $id ] ?? null;
			$words = $idx ? (int) $idx->word_count : str_word_count( wp_strip_all_tags( $p->post_content ) );
			$links = null;
			if ( $idx && null !== $idx->internal_links_out ) {
				$decoded = json_decode( (string) $idx->internal_links_out, true );
				$links   = is_array( $decoded ) ? count( $decoded ) : null;
			}

			$permalink = get_permalink( $id );
			$gsc       = $permalink ? ( $state['gsc']['pages'][ untrailingslashit( $permalink ) ] ?? null ) : null;
			$published = (int) strtotime( $p->post_date_gmt . ' UTC' );
			$modified  = (int) strtotime( $p->post_modified_gmt . ' UTC' );

			$result = FreshnessScorer::score(
				array(
					'age_days'      => (int) floor( ( $now - $published ) / DAY_IN_SECONDS ),
					'modified_days' => (int) floor( ( $now - $modified ) / DAY_IN_SECONDS ),
					'word_count'    => $words,
					'title'         => $p->post_title,
					'text'          => $p->post_content,
					'current_year'  => $year,
					'links_out'     => $links,
					'gsc'           => $gsc,
				)
			);

			if ( $result['score'] < self::MIN_STORE ) {
				continue;
			}

			$state['rows'][ $id ] = array(
				't'  => mb_substr( wp_strip_all_tags( $p->post_title ), 0, 120 ),
				'pt' => $p->post_type,
				'pd' => $published,
				'md' => $modified,
				's'  => $result['score'],
				'f'  => $result['flags'],
				'dc' => $result['declining'],
				'cc' => $result['clicks_change'],
			);
		}

		if ( count( $posts ) < self::BATCH ) {
			$this->finish( $state );
			return false;
		}

		update_option( self::STATE, $state, false );

		return true;
	}

	/**
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );

		return array_values( array_filter( (array) apply_filters( 'scvx/content_decay_post_types', $types ), 'is_string' ) );
	}

	/**
	 * @param array<string,mixed> $state
	 */
	private function finish( array $state ): void {
		update_option(
			self::RESULTS,
			array(
				'generated' => time(),
				'scanned'   => (int) $state['seen'],
				'gsc'       => (string) ( $state['gsc']['status'] ?? 'off' ),
				'rows'      => $state['rows'],
			),
			false
		);
		delete_option( self::STATE );
	}

	/**
	 * @param int[] $ids
	 *
	 * @return array<int,object>
	 */
	private function index_rows( array $ids ): array {
		global $wpdb;

		$ids = array_map( 'intval', $ids );
		if ( ! $ids ) {
			return array();
		}
		$table = Migrator::table( 'index' );
		$in    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table, placeholders from count().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, word_count, internal_links_out FROM {$table} WHERE object_id IN ($in)", $ids ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->object_id ] = $r;
		}

		return $out;
	}

	/**
	 * Per-page Search Console numbers from the plugin's own cache (no requests).
	 * Compared against an older snapshot this module keeps itself.
	 *
	 * @return array{status:string,pages:array<string,array<string,?int>>}
	 */
	public function gsc_map(): array {
		if ( ! Credentials::enabled() || ! Credentials::is_connected() ) {
			return array( 'status' => 'off', 'pages' => array() );
		}
		$cache = get_option( GoogleData::DATA_OPTION, array() );
		$sc    = is_array( $cache ) ? ( $cache['search_console'] ?? null ) : null;
		if ( ! is_array( $sc ) || empty( $sc['top_pages'] ) ) {
			return array( 'status' => 'empty', 'pages' => array() );
		}

		$end   = (string) ( $sc['range']['end'] ?? '' );
		$pages = array();
		foreach ( $sc['top_pages'] as $row ) {
			$url = untrailingslashit( (string) ( $row['page'] ?? '' ) );
			if ( '' !== $url ) {
				$pages[ $url ] = array(
					'c' => (int) $row['clicks'],
					'i' => (int) $row['impressions'],
				);
			}
		}

		$snaps = get_option( self::SNAPSHOTS, array() );
		$snaps = is_array( $snaps ) ? $snaps : array();
		if ( $end && ! isset( $snaps[ $end ] ) ) {
			$snaps[ $end ] = $pages;
			krsort( $snaps );
			$snaps = array_slice( $snaps, 0, 4, true );
			update_option( self::SNAPSHOTS, $snaps, false );
		}

		// Previous period: newest snapshot at least 21 days older than the current one.
		$prev = array();
		foreach ( $snaps as $date => $data ) {
			if ( $end && strtotime( (string) $date ) <= strtotime( $end ) - 21 * DAY_IN_SECONDS ) {
				$prev = $data;
				break;
			}
		}

		$out = array();
		foreach ( $pages as $url => $v ) {
			$out[ $url ] = array(
				'clicks'           => $v['c'],
				'impressions'      => $v['i'],
				'prev_clicks'      => isset( $prev[ $url ] ) ? $prev[ $url ]['c'] : null,
				'prev_impressions' => isset( $prev[ $url ] ) ? $prev[ $url ]['i'] : null,
			);
		}

		return array( 'status' => $prev ? 'ok' : 'no_previous', 'pages' => $out );
	}
}
