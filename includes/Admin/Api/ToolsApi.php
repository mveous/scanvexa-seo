<?php
/**
 * REST routes for the Tools settings tab (robots.txt status, import from other
 * SEO plugins, settings export/import) plus the public content-type lists the
 * sitemap, breadcrumbs and llms.txt tabs need.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Admin\Settings;
use Scvx\Core\Plugin;
use Scvx\REST\Controllers\AbstractController;
use Scvx\Tools\Importer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ToolsApi extends AbstractController {

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		$perm = $this->permission( 'manage_settings' );

		register_rest_route(
			self::NAMESPACE,
			'/tools/status',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/tools/content-types',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'content_types' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/tools/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_batch' ),
				'permission_callback' => $perm,
				'args'                => array(
					'source'    => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'after'     => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'overwrite' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/tools/export',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export_settings' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/tools/import-settings',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_settings' ),
				'permission_callback' => $perm,
				'args'                => array(
					'json' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	private function settings(): ?Settings {
		$settings = $this->plugin->get( 'admin.settings' );

		return $settings instanceof Settings ? $settings : null;
	}

	public function status(): \WP_REST_Response {
		$settings = $this->settings();
		$tools    = $settings ? (array) $settings->get_all()['tools'] : array();
		$key      = (string) ( $tools['indexnow_key'] ?? '' );

		$imports = array();
		foreach ( Importer::labels() as $source => $label ) {
			$imports[] = array(
				'source' => $source,
				'label'  => $label,
				'count'  => Importer::count_posts( $source ),
				'cursor' => (int) get_transient( 'scvx_import_cursor_' . $source ),
			);
		}

		return $this->success(
			array(
				'robots_file_exists' => file_exists( ABSPATH . 'robots.txt' ),
				'robots_url'         => home_url( '/robots.txt' ),
				'indexnow_key_url'   => ( ! empty( $tools['indexnow_enabled'] ) && '' !== $key ) ? home_url( '/' . $key . '.txt' ) : '',
				'imports'            => $imports,
			)
		);
	}

	public function content_types(): \WP_REST_Response {
		$taxonomies = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			$taxonomies[] = array(
				'name'  => $taxonomy->name,
				'label' => $taxonomy->labels->name,
			);
		}

		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			$tax = array();
			foreach ( get_object_taxonomies( $type->name, 'objects' ) as $taxonomy ) {
				if ( ! empty( $taxonomy->public ) ) {
					$tax[] = array(
						'name'  => $taxonomy->name,
						'label' => $taxonomy->labels->name,
					);
				}
			}
			$types[] = array(
				'name'       => $type->name,
				'label'      => $type->labels->name,
				'taxonomies' => $tax,
			);
		}

		return $this->success(
			array(
				'post_types'  => $types,
				'taxonomies'  => $taxonomies,
				'sitemap_url' => home_url( '/sitemap.xml' ),
			)
		);
	}

	public function import_batch( \WP_REST_Request $request ): \WP_REST_Response {
		$source = (string) $request['source'];
		if ( ! isset( Importer::labels()[ $source ] ) ) {
			return $this->error( new \WP_Error( 'scvx_bad_source', __( 'Unknown import source.', 'scanvexa-seo' ) ), 400 );
		}

		// Without an explicit cursor, continue where the last run stopped (same as the classic screen).
		$after  = null !== $request->get_param( 'after' ) ? absint( $request['after'] ) : (int) get_transient( 'scvx_import_cursor_' . $source );
		$result = Importer::import_batch( $source, $after, (bool) $request['overwrite'] );

		$cursor = $result['done'] ? 0 : (int) $result['next_after'];
		set_transient( 'scvx_import_cursor_' . $source, $cursor, HOUR_IN_SECONDS );

		return $this->success(
			array(
				'processed' => (int) $result['processed'],
				'fields'    => (int) $result['fields'],
				'cursor'    => $cursor,
				'done'      => (bool) $result['done'],
			)
		);
	}

	public function export_settings(): \WP_REST_Response {
		$settings = $this->settings();
		if ( ! $settings ) {
			return $this->error( new \WP_Error( 'scvx_unavailable', __( 'Settings are unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		return $this->success( $settings->export_data() );
	}

	public function import_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$settings = $this->settings();
		if ( ! $settings ) {
			return $this->error( new \WP_Error( 'scvx_unavailable', __( 'Settings are unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$result = $settings->import_data( (string) $request['json'] );
		if ( is_wp_error( $result ) ) {
			return $this->error( $result, 400 );
		}

		return $this->success( $result );
	}
}
