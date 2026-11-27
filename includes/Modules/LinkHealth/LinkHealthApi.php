<?php
/**
 * REST routes for the Link Health React screen.
 *
 * Reuses LinkStore for data and LinkActions for every write, so the classic
 * admin-post screen and this API behave identically.
 *
 * @package Scvx\Modules\LinkHealth
 */

namespace Scvx\Modules\LinkHealth;

use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkHealthApi extends AbstractController {

	public function register_routes(): void {
		$perm = $this->permission( 'manage_redirects' );

		register_rest_route(
			self::NAMESPACE,
			'/links',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $perm,
				'args'                => array(
					'status'   => array( 'type' => 'string', 'default' => 'all', 'enum' => array_merge( array( 'all' ), LinkStore::STATUSES ) ),
					'type'     => array( 'type' => 'string', 'default' => 'all', 'enum' => array( 'all', 'internal', 'external' ) ),
					'search'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
					'page'     => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
					'per_page' => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/links/bulk',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk' ),
				'permission_callback' => $perm,
				'args'                => array(
					'action' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'recheck', 'ignore', 'delete' ) ),
					'ids'    => array(
						'type'              => 'array',
						'default'           => array(),
						'sanitize_callback' => static fn( $v ) => array_values( array_filter( array_map( 'absint', (array) $v ) ) ),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/links/action',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'act' ),
				'permission_callback' => $perm,
				'args'                => array(
					'op'    => array( 'type' => 'string', 'required' => true, 'enum' => array( 'recheck', 'ignore', 'unignore', 'fix', 'unlink', 'redirect' ) ),
					'id'    => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
					'value' => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/links/rescan',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rescan' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/links/options',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_options' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_options' ),
					'permission_callback' => $perm,
					'args'                => array(
						'enabled'        => array( 'type' => 'boolean', 'default' => false ),
						'check_external' => array( 'type' => 'boolean', 'default' => false ),
						'excluded'       => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ),
						'max_per_run'    => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
						'recheck_days'   => array( 'type' => 'integer', 'default' => 7, 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);
	}

	/**
	 * @param mixed $utc UTC MySQL datetime or empty.
	 */
	private function utc( $utc ): string {
		$ts = $utc ? strtotime( $utc . ' UTC' ) : 0;

		return $ts ? gmdate( 'c', $ts ) : '';
	}

	private function stats_payload(): array {
		$s = LinkStore::stats();

		return array(
			'total'        => $s['total'],
			'by_status'    => $s['by_status'],
			'last_checked' => $this->utc( $s['last_checked'] ),
		);
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		$per  = max( 1, min( 100, (int) $r['per_page'] ) );
		$list = LinkStore::list(
			array(
				'status'   => (string) $r['status'],
				'type'     => (string) $r['type'],
				'search'   => (string) $r['search'],
				'per_page' => $per,
				'page'     => max( 1, (int) $r['page'] ),
			)
		);

		$items = array();
		foreach ( $list['items'] as $row ) {
			$post_id = (int) $row['source_post_id'];
			$exists  = $post_id && get_post( $post_id );
			$can     = $exists && current_user_can( 'edit_post', $post_id );
			$items[] = array(
				'id'           => (int) $row['id'],
				'url'          => (string) $row['url'],
				'is_internal'  => ! empty( $row['is_internal'] ),
				'status'       => (string) $row['status'],
				'status_code'  => (int) $row['status_code'],
				'final_url'    => (string) ( $row['final_url'] ?? '' ),
				'anchor'       => (string) $row['anchor'],
				'last_checked' => $this->utc( $row['last_checked'] ),
				'post_id'      => $exists ? $post_id : 0,
				'post_title'   => $exists ? (string) $row['post_title'] : '',
				'edit_url'     => $can ? (string) get_edit_post_link( $post_id, 'raw' ) : '',
				'can_edit'     => (bool) $can,
			);
		}

		return $this->success(
			array(
				'items'    => $items,
				'total'    => $list['total'],
				'per_page' => $per,
				'stats'    => $this->stats_payload(),
				'enabled'  => LinkHealthModule::options()['enabled'],
			)
		);
	}

	public function bulk( \WP_REST_Request $r ): \WP_REST_Response {
		if ( ! $r['ids'] ) {
			return $this->error( new \WP_Error( 'scvx_ids', __( 'Choose some links and an action first.', 'scanvexa-seo' ) ), 400 );
		}

		return $this->success( array( 'count' => LinkActions::bulk( (string) $r['action'], $r['ids'] ) ) );
	}

	public function act( \WP_REST_Request $r ): \WP_REST_Response {
		$id   = (int) $r['id'];
		$op   = (string) $r['op'];
		$link = LinkStore::get( $id );
		if ( ! $link ) {
			return $this->error( new \WP_Error( 'scvx_link_gone', __( 'That link no longer exists.', 'scanvexa-seo' ) ), 404 );
		}

		switch ( $op ) {
			case 'recheck':
			case 'unignore':
				LinkActions::bulk( 'recheck', array( $id ) );
				return $this->success( array( 'message' => __( 'The link will be checked again shortly.', 'scanvexa-seo' ) ) );
			case 'ignore':
				LinkActions::bulk( 'ignore', array( $id ) );
				return $this->success( array( 'message' => __( 'Link ignored.', 'scanvexa-seo' ) ) );
			case 'fix':
			case 'unlink':
				$result = LinkActions::edit_post_link( $link, $op, (string) $r['value'] );
				break;
			default:
				$result = LinkActions::create_redirect( $link, (string) $r['value'] );
		}

		if ( is_wp_error( $result ) ) {
			return $this->error( $result, 'scvx_link_forbidden' === $result->get_error_code() ? 403 : 400 );
		}

		return $this->success( array( 'message' => $result ) );
	}

	public function rescan(): \WP_REST_Response {
		LinkHealthModule::restart_crawl();
		LinkActions::kick();

		return $this->success( array( 'message' => __( 'Scan started. Links are collected in batches and checked in the background.', 'scanvexa-seo' ) ) );
	}

	public function get_options(): \WP_REST_Response {
		return $this->success( LinkHealthModule::options() );
	}

	public function save_options( \WP_REST_Request $r ): \WP_REST_Response {
		return $this->success(
			LinkActions::save_options(
				array(
					'enabled'        => (bool) $r['enabled'],
					'check_external' => (bool) $r['check_external'],
					'excluded'       => (string) $r['excluded'],
					'max_per_run'    => (int) $r['max_per_run'],
					'recheck_days'   => (int) $r['recheck_days'],
				)
			)
		);
	}
}
