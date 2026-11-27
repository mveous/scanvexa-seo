<?php
/**
 * REST routes for the Content Refresh React screen.
 *
 * Reads the stored results (DecayCollector::RESULTS), drives the batched
 * recalculation from the browser (so progress can be shown) and applies the
 * review / dismiss / restore actions through ContentDecayModule.
 *
 * @package Scvx\Modules\ContentDecay
 */

namespace Scvx\Modules\ContentDecay;

use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ContentDecayApi extends AbstractController {

	public function register_routes(): void {
		$perm = $this->permission( 'view_dashboard' );

		register_rest_route(
			self::NAMESPACE,
			'/refresh',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $perm,
				'args'                => array(
					'view'    => array( 'type' => 'string', 'default' => 'active', 'enum' => array( 'active', 'hidden' ) ),
					'level'   => array( 'type' => 'string', 'default' => '', 'enum' => array( '', 'high', 'medium', 'low' ) ),
					'type'    => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_key' ),
					's'       => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
					'orderby' => array( 'type' => 'string', 'default' => 'score', 'enum' => array( 'score', 'title', 'updated', 'clicks' ) ),
					'order'   => array( 'type' => 'string', 'default' => 'desc', 'enum' => array( 'asc', 'desc' ) ),
					'page'    => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/refresh/recalc',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'recalc' ),
				'permission_callback' => $perm,
				'args'                => array(
					'restart' => array( 'type' => 'boolean', 'default' => true ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/refresh/post',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'post_action' ),
				'permission_callback' => $perm,
				'args'                => array(
					'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
					'op' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'review', 'dismiss', 'restore' ) ),
				),
			)
		);
	}

	/**
	 * Progress of a run in progress, or null when idle.
	 *
	 * @return array{seen:int,total:int}|null
	 */
	private function progress(): ?array {
		$state = get_option( DecayCollector::STATE );
		if ( ! is_array( $state ) || 'running' !== ( $state['status'] ?? '' ) ) {
			return null;
		}
		$total = 0;
		foreach ( DecayCollector::post_types() as $type ) {
			$total += (int) ( wp_count_posts( $type )->publish ?? 0 );
		}

		return array( 'seen' => (int) ( $state['seen'] ?? 0 ), 'total' => $total );
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		$data   = get_option( DecayCollector::RESULTS, array() );
		$rows   = is_array( $data ) && is_array( $data['rows'] ?? null ) ? $data['rows'] : array();
		$view   = (string) $r['view'];
		$level  = (string) $r['level'];
		$type   = (string) $r['type'];
		$search = (string) $r['s'];
		$hidden = DecayView::hidden_state( array_keys( $rows ) );
		$labels = DecayView::reasons();

		$visible = array();
		$hid     = 0;
		foreach ( $rows as $id => $row ) {
			$is_hidden = isset( $hidden[ $id ] );
			$hid      += $is_hidden ? 1 : 0;
			if ( ( 'hidden' === $view ) === $is_hidden ) {
				$visible[ $id ] = $row;
			}
		}

		$counts = array( 'high' => 0, 'medium' => 0, 'low' => 0 );
		foreach ( $visible as $row ) {
			++$counts[ FreshnessScorer::level( (int) $row['s'] ) ];
		}
		$declining = count( array_filter( $visible, static fn( $row ) => ! empty( $row['dc'] ) ) );

		$types = array();
		foreach ( array_unique( wp_list_pluck( $visible, 'pt' ) ) as $pt ) {
			$types[] = array( 'value' => (string) $pt, 'label' => DecayView::type_label( (string) $pt ) );
		}
		usort( $types, static fn( $a, $b ) => strcmp( $a['value'], $b['value'] ) );

		$list = array_filter(
			$visible,
			static function ( $row ) use ( $level, $type, $search ) {
				if ( $level && FreshnessScorer::level( (int) $row['s'] ) !== $level ) {
					return false;
				}
				if ( $type && $row['pt'] !== $type ) {
					return false;
				}
				return '' === $search || false !== stripos( (string) $row['t'], $search );
			}
		);

		$dir     = 'asc' === $r['order'] ? 1 : -1;
		$orderby = (string) $r['orderby'];
		uasort(
			$list,
			static function ( $a, $b ) use ( $orderby, $dir ) {
				switch ( $orderby ) {
					case 'title':
						$cmp = strcasecmp( (string) $a['t'], (string) $b['t'] );
						break;
					case 'updated':
						$cmp = (int) $a['md'] <=> (int) $b['md'];
						break;
					case 'clicks':
						$cmp = (float) ( $a['cc'] ?? 0 ) <=> (float) ( $b['cc'] ?? 0 );
						break;
					default:
						$cmp = array( (int) $a['s'], -(int) $a['md'] ) <=> array( (int) $b['s'], -(int) $b['md'] );
				}
				return $dir * $cmp;
			}
		);

		$per   = 20;
		$total = count( $list );
		$page  = max( 1, (int) $r['page'] );
		$slice = array_slice( $list, ( $page - 1 ) * $per, $per, true );

		$items = array();
		foreach ( $slice as $id => $row ) {
			$reasons = array();
			foreach ( array_slice( (array) $row['f'], 0, 3 ) as $flag ) {
				if ( isset( $labels[ $flag['key'] ] ) ) {
					$reasons[] = array( 'key' => (string) $flag['key'], 'label' => $labels[ $flag['key'] ], 'weight' => (int) $flag['weight'] );
				}
			}
			$edit    = get_edit_post_link( (int) $id, 'raw' );
			$items[] = array(
				'id'            => (int) $id,
				'title'         => (string) $row['t'],
				'type'          => (string) $row['pt'],
				'type_label'    => DecayView::type_label( (string) $row['pt'] ),
				'modified'      => gmdate( 'c', (int) $row['md'] ),
				'published'     => gmdate( 'c', (int) $row['pd'] ),
				'score'         => (int) $row['s'],
				'level'         => FreshnessScorer::level( (int) $row['s'] ),
				'reasons'       => $reasons,
				'declining'     => ! empty( $row['dc'] ),
				'clicks_change' => isset( $row['cc'] ) ? (float) $row['cc'] : null,
				'hidden'        => (string) ( $hidden[ $id ] ?? '' ),
				'edit_url'      => $edit ? (string) $edit : '',
				'can_edit'      => current_user_can( 'edit_post', (int) $id ),
			);
		}

		$gsc = is_array( $data ) ? (string) ( $data['gsc'] ?? 'off' ) : 'off';

		return $this->success(
			array(
				'items'     => $items,
				'total'     => $total,
				'per_page'  => $per,
				'counts'    => $counts,
				'declining' => $declining,
				'hidden'    => $hid,
				'types'     => $types,
				'generated' => ! empty( $data['generated'] ) ? gmdate( 'c', (int) $data['generated'] ) : '',
				'scanned'   => (int) ( $data['scanned'] ?? 0 ),
				'gsc'       => $gsc,
				'gsc_note'  => DecayView::gsc_note( $gsc ),
				'running'   => $this->progress(),
			)
		);
	}

	/**
	 * Start a run (restart=true) or process the next batch (restart=false).
	 * The browser calls it repeatedly until `more` is false, which gives the
	 * screen real progress and needs no background cron.
	 */
	public function recalc( \WP_REST_Request $r ): \WP_REST_Response {
		$collector = new DecayCollector();
		$more      = $r['restart'] ? $collector->start() : $collector->step();
		$progress  = $this->progress();

		return $this->success(
			array(
				'more'  => $more,
				'seen'  => $progress ? $progress['seen'] : 0,
				'total' => $progress ? $progress['total'] : 0,
			)
		);
	}

	public function post_action( \WP_REST_Request $r ): \WP_REST_Response {
		$id = (int) $r['id'];
		if ( ! $id || ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return $this->error( new \WP_Error( 'scvx_forbidden', __( 'You do not have permission to do this.', 'scanvexa-seo' ) ), 403 );
		}
		ContentDecayModule::apply_post_action( $id, (string) $r['op'] );

		return $this->success( array( 'id' => $id, 'op' => (string) $r['op'] ) );
	}
}
