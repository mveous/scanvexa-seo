<?php
/**
 * REST routes for the Redirects & 404s React screen.
 *
 * Thin layer over RedirectManager: it holds all rule and log logic, this class
 * only validates input and shapes responses.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Core\Plugin;
use Scvx\REST\Controllers\AbstractController;
use Scvx\Redirects\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RedirectsApi extends AbstractController {

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		$perm = $this->permission( 'manage_redirects' );
		$ids  = array(
			'type'              => 'array',
			'default'           => array(),
			'sanitize_callback' => static fn( $v ) => array_values( array_filter( array_map( 'absint', (array) $v ) ) ),
		);

		register_rest_route(
			self::NAMESPACE,
			'/redirects/overview',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'overview' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/redirects/rules',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_rules' ),
					'permission_callback' => $perm,
					'args'                => array(
						'search'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
						'orderby'  => array( 'type' => 'string', 'default' => 'created_at', 'enum' => array( 'hits', 'created_at', 'last_hit_at', 'source_path' ) ),
						'order'    => array( 'type' => 'string', 'default' => 'DESC', 'enum' => array( 'ASC', 'DESC', 'asc', 'desc' ) ),
						'page'     => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
						'per_page' => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_rule' ),
					'permission_callback' => $perm,
					'args'                => array(
						'id'            => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
						'source_path'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
						'target_path'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
						'redirect_type' => array( 'type' => 'integer', 'default' => 301, 'enum' => RedirectManager::TYPES ),
						'match_type'    => array( 'type' => 'string', 'default' => 'exact', 'enum' => array( 'exact', 'regex' ) ),
						'status'        => array( 'type' => 'string', 'default' => 'active', 'enum' => array( 'active', 'inactive' ) ),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/redirects/rules/bulk',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk_rules' ),
				'permission_callback' => $perm,
				'args'                => array(
					'action' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'activate', 'deactivate', 'delete' ) ),
					'ids'    => $ids,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/redirects/404',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_404' ),
				'permission_callback' => $perm,
				'args'                => array(
					'view'     => array( 'type' => 'string', 'default' => 'open', 'enum' => array( 'open', 'ignored' ) ),
					'search'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
					'page'     => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
					'per_page' => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/redirects/404/convert',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'convert_404' ),
				'permission_callback' => $perm,
				'args'                => array(
					'id'            => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
					'target_path'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
					'redirect_type' => array( 'type' => 'integer', 'default' => 301, 'enum' => RedirectManager::TYPES ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/redirects/404/bulk',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk_404' ),
				'permission_callback' => $perm,
				'args'                => array(
					'action' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'ignore', 'restore', 'delete' ) ),
					'ids'    => $ids,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/redirects/404/clear',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'clear_404' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/redirects/options',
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
						'log_404'        => array( 'type' => 'boolean', 'default' => false ),
						'skip_bots'      => array( 'type' => 'boolean', 'default' => false ),
						'auto_slug'      => array( 'type' => 'boolean', 'default' => false ),
						'retention_days' => array( 'type' => 'integer', 'default' => 30, 'sanitize_callback' => 'absint' ),
						'exclusions'     => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ),
					),
				),
			)
		);
	}

	private function manager(): ?RedirectManager {
		return RedirectManager::instance();
	}

	private function unavailable(): \WP_REST_Response {
		return $this->error( new \WP_Error( 'scvx_unavailable', __( 'The redirect module is not available.', 'scanvexa-seo' ) ), 503 );
	}

	/**
	 * @param mixed $value MySQL datetime or empty.
	 */
	private function date( $value ): string {
		return $value ? (string) mysql2date( 'c', (string) $value ) : '';
	}

	public function overview(): \WP_REST_Response {
		$m = $this->manager();

		return $m ? $this->success( array( 'stats' => $m->stats() ) ) : $this->unavailable();
	}

	public function list_rules( \WP_REST_Request $r ): \WP_REST_Response {
		$m = $this->manager();
		if ( ! $m ) {
			return $this->unavailable();
		}
		$per  = max( 1, min( 100, (int) $r['per_page'] ) );
		$list = $m->list_rules(
			array(
				'search'   => (string) $r['search'],
				'orderby'  => (string) $r['orderby'],
				'order'    => (string) $r['order'],
				'page'     => max( 1, (int) $r['page'] ),
				'per_page' => $per,
			)
		);
		$items = array_map(
			fn( $row ) => array(
				'id'            => (int) $row['id'],
				'source_path'   => (string) $row['source_path'],
				'target_path'   => (string) $row['target_path'],
				'redirect_type' => (int) $row['redirect_type'],
				'match_type'    => (string) $row['match_type'],
				'status'        => (string) $row['status'],
				'hits'          => (int) $row['hits'],
				'last_hit_at'   => $this->date( $row['last_hit_at'] ),
			),
			$list['items']
		);

		return $this->success( array( 'items' => $items, 'total' => $list['total'], 'per_page' => $per ) );
	}

	public function save_rule( \WP_REST_Request $r ): \WP_REST_Response {
		$m = $this->manager();
		if ( ! $m ) {
			return $this->unavailable();
		}
		$id     = (int) $r['id'];
		$result = $m->save_rule(
			array(
				'id'            => $id,
				'source_path'   => (string) $r['source_path'],
				'target_path'   => (string) $r['target_path'],
				'redirect_type' => (int) $r['redirect_type'],
				'match_type'    => (string) $r['match_type'],
				'status'        => (string) $r['status'],
			)
		);
		if ( is_wp_error( $result ) ) {
			return $this->error( $result, 400 );
		}

		return $this->success( array( 'id' => (int) $result ), $id ? 200 : 201 );
	}

	public function bulk_rules( \WP_REST_Request $r ): \WP_REST_Response {
		$m = $this->manager();
		if ( ! $m ) {
			return $this->unavailable();
		}
		if ( ! $r['ids'] ) {
			return $this->error( new \WP_Error( 'scvx_ids', __( 'Choose at least one redirect and an action.', 'scanvexa-seo' ) ), 400 );
		}

		return $this->success( array( 'count' => $m->bulk( (string) $r['action'], $r['ids'] ) ) );
	}

	public function list_404( \WP_REST_Request $r ): \WP_REST_Response {
		$m = $this->manager();
		if ( ! $m ) {
			return $this->unavailable();
		}
		$per  = max( 1, min( 100, (int) $r['per_page'] ) );
		$list = $m->list_404(
			array(
				'view'     => (string) $r['view'],
				'search'   => (string) $r['search'],
				'page'     => max( 1, (int) $r['page'] ),
				'per_page' => $per,
			)
		);
		$items = array_map(
			fn( $row ) => array(
				'id'           => (int) $row['id'],
				'path'         => (string) $row['path'],
				'hits'         => (int) $row['hits'],
				'last_seen'    => $this->date( $row['last_seen'] ),
				'referer'      => (string) ( $row['referer'] ?? '' ),
				'referer_host' => (string) ( wp_parse_url( (string) ( $row['referer'] ?? '' ), PHP_URL_HOST ) ?: '' ),
			),
			$list['items']
		);

		return $this->success( array( 'items' => $items, 'total' => $list['total'], 'per_page' => $per ) );
	}

	public function convert_404( \WP_REST_Request $r ): \WP_REST_Response {
		$m = $this->manager();
		if ( ! $m ) {
			return $this->unavailable();
		}
		$result = $m->convert_404( (int) $r['id'], (string) $r['target_path'], (int) $r['redirect_type'] );

		return is_wp_error( $result ) ? $this->error( $result, 400 ) : $this->success( array( 'id' => (int) $result ) );
	}

	public function bulk_404( \WP_REST_Request $r ): \WP_REST_Response {
		$m = $this->manager();
		if ( ! $m ) {
			return $this->unavailable();
		}
		if ( ! $r['ids'] ) {
			return $this->error( new \WP_Error( 'scvx_ids', __( 'Choose at least one broken URL and an action.', 'scanvexa-seo' ) ), 400 );
		}
		$action = (string) $r['action'];
		$count  = 'delete' === $action ? $m->delete_404( $r['ids'] ) : $m->ignore_404( $r['ids'], 'ignore' === $action );

		return $this->success( array( 'count' => $count ) );
	}

	public function clear_404(): \WP_REST_Response {
		$m = $this->manager();

		return $m ? $this->success( array( 'count' => $m->clear_404() ) ) : $this->unavailable();
	}

	public function get_options(): \WP_REST_Response {
		return $this->success( RedirectManager::options() );
	}

	public function save_options( \WP_REST_Request $r ): \WP_REST_Response {
		RedirectManager::save_options(
			array(
				'log_404'        => (bool) $r['log_404'],
				'skip_bots'      => (bool) $r['skip_bots'],
				'auto_slug'      => (bool) $r['auto_slug'],
				'retention_days' => (int) $r['retention_days'],
				'exclusions'     => (string) $r['exclusions'],
			)
		);

		return $this->success( RedirectManager::options() );
	}
}
