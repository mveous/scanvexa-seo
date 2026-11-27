<?php
/**
 * Definitions and callbacks for every Scanvexa ability. Every callback returns
 * an explicit allow-list of fields, so nothing that is not named here (API
 * keys, tokens, raw option rows) can ever reach an assistant.
 *
 * @package Scvx\Modules\Abilities
 */

namespace Scvx\Modules\Abilities;

use Scvx\Core\Plugin;
use Scvx\Redirects\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AbilityDefinitions {

	/**
	 * @return array<string,array<string,mixed>> Ability name => wp_register_ability() args.
	 */
	public static function all( bool $with_writes ): array {
		$defs = array(
			'scanvexa/get-seo-overview' => array(
				'label'               => __( 'Get SEO overview', 'scanvexa-seo' ),
				'description'         => __( 'Returns the latest site SEO health score, when the last scan finished, and open issue counts by severity and category.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object( array() ),
				'output_schema'       => self::schema_object(
					array(
						'scanned'        => array( 'type' => 'boolean' ),
						'health_score'   => array( 'type' => array( 'integer', 'null' ) ),
						'last_scan_at'   => array( 'type' => array( 'string', 'null' ), 'description' => 'UTC, Y-m-d H:i:s.' ),
						'pages_scanned'  => array( 'type' => 'integer' ),
						'scan_running'   => array( 'type' => 'boolean' ),
						'open_by_severity' => array( 'type' => 'object' ),
						'open_total'     => array( 'type' => 'integer' ),
						'category_scores' => array( 'type' => 'object' ),
					)
				),
				'execute_callback'    => array( self::class, 'get_overview' ),
				'permission_callback' => self::can( 'view_dashboard' ),
				'readonly'            => true,
			),
			'scanvexa/list-issues'      => array(
				'label'               => __( 'List SEO issues', 'scanvexa-seo' ),
				'description'         => __( 'Lists SEO issues found by the last scan, filtered by status, severity, category or search text, with pagination.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object(
					array(
						'status'   => array( 'type' => 'string', 'enum' => array( 'open', 'dismissed', 'resolved', 'all' ), 'default' => 'open' ),
						'severity' => array( 'type' => 'string', 'enum' => array( 'high', 'medium', 'low' ) ),
						'category' => array( 'type' => 'string', 'enum' => array( 'technical', 'on_page', 'content', 'schema', 'images' ) ),
						'search'   => array( 'type' => 'string', 'maxLength' => 200 ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
						'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
					)
				),
				'output_schema'       => self::schema_object(
					array(
						'total'    => array( 'type' => 'integer' ),
						'page'     => array( 'type' => 'integer' ),
						'per_page' => array( 'type' => 'integer' ),
						'items'    => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					)
				),
				'execute_callback'    => array( self::class, 'list_issues' ),
				'permission_callback' => self::can( 'view_dashboard' ),
				'readonly'            => true,
			),
			'scanvexa/get-post-seo'     => array(
				'label'               => __( 'Get post SEO settings', 'scanvexa-seo' ),
				'description'         => __( 'Returns the SEO title, meta description, focus keyword, noindex flag and canonical URL saved for one post.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), array( 'post_id' ) ),
				'output_schema'       => self::post_schema(),
				'execute_callback'    => array( self::class, 'get_post_seo' ),
				'permission_callback' => array( self::class, 'can_edit_post_seo' ),
				'readonly'            => true,
			),
			'scanvexa/list-redirects'   => array(
				'label'               => __( 'List redirects', 'scanvexa-seo' ),
				'description'         => __( 'Lists redirect rules with their targets, type and hit counts.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object(
					array(
						'status'   => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ) ),
						'search'   => array( 'type' => 'string', 'maxLength' => 200 ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
						'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
					)
				),
				'output_schema'       => self::schema_object(
					array(
						'total' => array( 'type' => 'integer' ),
						'items' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					)
				),
				'execute_callback'    => array( self::class, 'list_redirects' ),
				'permission_callback' => self::can( 'manage_redirects' ),
				'readonly'            => true,
			),
			'scanvexa/list-404s'        => array(
				'label'               => __( 'List 404 errors', 'scanvexa-seo' ),
				'description'         => __( 'Lists missing URLs that visitors or crawlers requested, most requested first.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object(
					array(
						'view'     => array( 'type' => 'string', 'enum' => array( 'open', 'ignored' ), 'default' => 'open' ),
						'search'   => array( 'type' => 'string', 'maxLength' => 200 ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
						'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
					)
				),
				'output_schema'       => self::schema_object(
					array(
						'total' => array( 'type' => 'integer' ),
						'items' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					)
				),
				'execute_callback'    => array( self::class, 'list_404s' ),
				'permission_callback' => self::can( 'manage_redirects' ),
				'readonly'            => true,
			),
			'scanvexa/get-ai-readiness' => array(
				'label'               => __( 'Get AI-search readiness', 'scanvexa-seo' ),
				'description'         => __( 'Returns the site-wide AI-search (GEO) readiness score, the score per check, and whether robots.txt blocks AI crawlers. A heuristic, not a prediction of citations.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object( array() ),
				'output_schema'       => self::schema_object(
					array(
						'available'    => array( 'type' => 'boolean' ),
						'score'        => array( 'type' => array( 'integer', 'null' ) ),
						'pages_scored' => array( 'type' => 'integer' ),
						'pages_total'  => array( 'type' => 'integer' ),
						'checks'       => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
						'robots_txt'   => array( 'type' => 'object' ),
						'disclaimer'   => array( 'type' => 'string' ),
					)
				),
				'execute_callback'    => array( self::class, 'get_ai_readiness' ),
				'permission_callback' => self::can( 'view_dashboard' ),
				'readonly'            => true,
			),
		);

		if ( $with_writes ) {
			$defs['scanvexa/update-post-seo'] = array(
				'label'               => __( 'Update post SEO settings', 'scanvexa-seo' ),
				'description'         => __( 'Changes the SEO title, meta description, focus keyword, noindex flag and/or canonical URL of one post. Only the fields you send are changed; an empty string clears a field.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object(
					array(
						'post_id'       => array( 'type' => 'integer', 'minimum' => 1 ),
						'seo_title'     => array( 'type' => 'string', 'maxLength' => 300 ),
						'seo_description' => array( 'type' => 'string', 'maxLength' => 1000 ),
						'focus_keyword' => array( 'type' => 'string', 'maxLength' => 200 ),
						'noindex'       => array( 'type' => 'boolean' ),
						'canonical'     => array( 'type' => 'string', 'maxLength' => 500 ),
					),
					array( 'post_id' )
				),
				'output_schema'       => self::post_schema(),
				'execute_callback'    => array( self::class, 'update_post_seo' ),
				'permission_callback' => array( self::class, 'can_write_post_seo' ),
				'readonly'            => false,
			);
		}

		foreach ( $defs as $name => $def ) {
			$readonly = (bool) $def['readonly'];
			unset( $def['readonly'] );

			$def['category'] = AbilitiesModule::CATEGORY;
			$def['meta']     = array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => $readonly,
					'destructive' => false,
					'idempotent'  => true,
				),
			);

			$defs[ $name ] = $def;
		}

		return $defs;
	}

	// -----------------------------------------------------------------
	// Schemas.
	// -----------------------------------------------------------------

	/**
	 * @param array<string,mixed> $properties
	 * @param string[]            $required
	 * @return array<string,mixed>
	 */
	private static function schema_object( array $properties, array $required = array() ): array {
		$schema = array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
			'default'              => array(),
		);
		if ( $required ) {
			$schema['required'] = $required;
		}

		return $schema;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function post_schema(): array {
		return self::schema_object(
			array(
				'post_id'         => array( 'type' => 'integer' ),
				'post_title'      => array( 'type' => 'string' ),
				'seo_title'       => array( 'type' => 'string' ),
				'seo_description' => array( 'type' => 'string' ),
				'focus_keyword'   => array( 'type' => 'string' ),
				'noindex'         => array( 'type' => 'boolean' ),
				'canonical'       => array( 'type' => 'string' ),
			)
		);
	}

	// -----------------------------------------------------------------
	// Permissions.
	// -----------------------------------------------------------------

	/**
	 * @return callable
	 */
	private static function can( string $action ) {
		return static function () use ( $action ) {
			$caps = Plugin::instance()->get( 'capabilities' );

			return $caps ? $caps->current_user_can( $action ) : current_user_can( 'manage_options' );
		};
	}

	/**
	 * @param mixed $input
	 */
	public static function can_edit_post_seo( $input = null ) {
		$post_id = is_array( $input ) ? (int) ( $input['post_id'] ?? 0 ) : 0;
		$caps    = Plugin::instance()->get( 'capabilities' );

		if ( $caps && ! $caps->current_user_can( 'edit_seo_meta' ) ) {
			return false;
		}

		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * @param mixed $input
	 */
	public static function can_write_post_seo( $input = null ) {
		return AbilitiesModule::options()['allow_writes'] && self::can_edit_post_seo( $input );
	}

	// -----------------------------------------------------------------
	// Callbacks.
	// -----------------------------------------------------------------

	/**
	 * @param mixed $input
	 * @return array<string,mixed>
	 */
	public static function get_overview( $input = null ): array {
		unset( $input );
		$auditor = Plugin::instance()->get( 'seo.auditor' );
		$summary = $auditor ? $auditor->get_latest_summary() : null;
		$summary = is_array( $summary ) ? $summary : array();

		$severity = array( 'high' => 0, 'medium' => 0, 'low' => 0 );
		foreach ( (array) ( $summary['issues_by_severity'] ?? array() ) as $key => $count ) {
			if ( isset( $severity[ $key ] ) ) {
				$severity[ $key ] = (int) $count;
			}
		}

		$categories = array();
		foreach ( (array) ( $summary['categories'] ?? array() ) as $key => $score ) {
			$categories[ sanitize_key( (string) $key ) ] = null === $score ? null : (int) $score;
		}

		return array(
			'scanned'          => isset( $summary['last_scan_at'] ),
			'health_score'     => isset( $summary['overall'] ) ? (int) $summary['overall'] : null,
			'last_scan_at'     => isset( $summary['last_scan_at'] ) ? (string) $summary['last_scan_at'] : null,
			'pages_scanned'    => (int) ( $summary['items_scanned'] ?? 0 ),
			'scan_running'     => $auditor ? (bool) $auditor->is_scan_in_progress() : false,
			'open_by_severity' => (object) $severity,
			'open_total'       => array_sum( $severity ),
			'category_scores'  => (object) $categories,
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function list_issues( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$auditor = Plugin::instance()->get( 'seo.auditor' );
		if ( ! $auditor ) {
			return new \WP_Error( 'scvx_unavailable', __( 'The SEO auditor is not available.', 'scanvexa-seo' ), array( 'status' => 503 ) );
		}

		$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
		$args     = array(
			'status'   => sanitize_key( (string) ( $input['status'] ?? 'open' ) ),
			'severity' => sanitize_key( (string) ( $input['severity'] ?? '' ) ),
			'category' => sanitize_key( (string) ( $input['category'] ?? '' ) ),
			'search'   => sanitize_text_field( (string) ( $input['search'] ?? '' ) ),
		);

		$rows  = $auditor->query_issues( $args + array( 'limit' => $per_page, 'offset' => ( $page - 1 ) * $per_page ) );
		$items = array();
		foreach ( $rows as $row ) {
			$meta    = json_decode( (string) ( $row['meta'] ?? '' ), true );
			$meta    = is_array( $meta ) ? $meta : array();
			$items[] = array(
				'id'             => (int) $row['id'],
				'type'           => (string) $row['issue_type'],
				'category'       => (string) $row['category'],
				'severity'       => (string) $row['severity'],
				'status'         => (string) $row['status'],
				'title'          => (string) $row['title'],
				'description'    => (string) ( $row['description'] ?? '' ),
				'post_id'        => (int) ( $row['object_id'] ?? 0 ),
				'post_type'      => (string) $row['object_type'],
				'detected_at'    => (string) $row['detected_at'],
				'recommendation' => isset( $meta['recommendation'] ) ? (string) $meta['recommendation'] : '',
				'confidence'     => isset( $meta['confidence'] ) ? (string) $meta['confidence'] : '',
			);
		}

		return array(
			'total'    => $auditor->count_issues( $args ),
			'page'     => $page,
			'per_page' => $per_page,
			'items'    => $items,
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function get_post_seo( $input = null ) {
		$post_id = is_array( $input ) ? (int) ( $input['post_id'] ?? 0 ) : 0;

		return self::post_payload( $post_id );
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update_post_seo( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$post_id = (int) ( $input['post_id'] ?? 0 );

		// Re-check at run time: the toggle could have changed since registration.
		if ( ! self::can_write_post_seo( $input ) ) {
			return new \WP_Error( 'scvx_forbidden', __( 'Changing SEO fields through AI assistants is not allowed for this user or is switched off.', 'scanvexa-seo' ), array( 'status' => 403 ) );
		}
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'scvx_not_found', __( 'Post not found.', 'scanvexa-seo' ), array( 'status' => 404 ) );
		}

		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $repository ) {
			return new \WP_Error( 'scvx_unavailable', __( 'The SEO meta service is not available.', 'scanvexa-seo' ), array( 'status' => 503 ) );
		}

		$map  = array(
			'seo_title'       => 'title',
			'seo_description' => 'description',
			'focus_keyword'   => 'focus_keyword',
			'noindex'         => 'robots_noindex',
			'canonical'       => 'canonical',
		);
		$data = array();
		foreach ( $map as $in => $field ) {
			if ( array_key_exists( $in, $input ) ) {
				$data[ $field ] = 'noindex' === $in ? (bool) $input[ $in ] : (string) $input[ $in ];
			}
		}

		// The repository applies its own per-field sanitizers.
		$repository->update( $post_id, $data );

		return self::post_payload( $post_id );
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function post_payload( int $post_id ) {
		$post       = $post_id > 0 ? get_post( $post_id ) : null;
		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $post || ! $repository ) {
			return new \WP_Error( 'scvx_not_found', __( 'Post not found.', 'scanvexa-seo' ), array( 'status' => 404 ) );
		}

		return array(
			'post_id'         => $post_id,
			'post_title'      => get_the_title( $post ),
			'seo_title'       => (string) $repository->get( $post_id, 'title' ),
			'seo_description' => (string) $repository->get( $post_id, 'description' ),
			'focus_keyword'   => (string) $repository->get( $post_id, 'focus_keyword' ),
			'noindex'         => (bool) $repository->get( $post_id, 'robots_noindex' ),
			'canonical'       => (string) $repository->get( $post_id, 'canonical' ),
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>
	 */
	public static function list_redirects( $input = null ): array {
		$input   = is_array( $input ) ? $input : array();
		$manager = RedirectManager::instance();
		if ( ! $manager ) {
			return array( 'total' => 0, 'items' => array() );
		}

		$result = $manager->list_rules(
			array(
				'status'   => sanitize_key( (string) ( $input['status'] ?? '' ) ),
				'search'   => sanitize_text_field( (string) ( $input['search'] ?? '' ) ),
				'per_page' => (int) ( $input['per_page'] ?? 20 ),
				'page'     => (int) ( $input['page'] ?? 1 ),
			)
		);

		$items = array();
		foreach ( $result['items'] as $row ) {
			$items[] = array(
				'id'          => (int) $row['id'],
				'source'      => (string) $row['source_path'],
				'target'      => (string) $row['target_path'],
				'type'        => (int) $row['redirect_type'],
				'match_type'  => (string) $row['match_type'],
				'status'      => (string) $row['status'],
				'hits'        => (int) $row['hits'],
				'last_hit_at' => isset( $row['last_hit_at'] ) ? (string) $row['last_hit_at'] : null,
			);
		}

		return array(
			'total' => (int) $result['total'],
			'items' => $items,
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>
	 */
	public static function list_404s( $input = null ): array {
		$input   = is_array( $input ) ? $input : array();
		$manager = RedirectManager::instance();
		if ( ! $manager ) {
			return array( 'total' => 0, 'items' => array() );
		}

		$result = $manager->list_404(
			array(
				'view'     => 'ignored' === ( $input['view'] ?? '' ) ? 'ignored' : 'open',
				'search'   => sanitize_text_field( (string) ( $input['search'] ?? '' ) ),
				'per_page' => (int) ( $input['per_page'] ?? 20 ),
				'page'     => (int) ( $input['page'] ?? 1 ),
			)
		);

		$items = array();
		foreach ( $result['items'] as $row ) {
			$items[] = array(
				'id'         => (int) $row['id'],
				'path'       => (string) $row['path'],
				'hits'       => (int) $row['hits'],
				'first_seen' => (string) $row['first_seen'],
				'last_seen'  => (string) $row['last_seen'],
			);
		}

		return array(
			'total' => (int) $result['total'],
			'items' => $items,
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>
	 */
	public static function get_ai_readiness( $input = null ): array {
		unset( $input );
		$auditor = Plugin::instance()->get( 'seo.auditor' );
		$summary = $auditor ? $auditor->get_latest_summary() : null;
		$geo     = is_array( $summary ) && is_array( $summary['geo'] ?? null ) ? $summary['geo'] : null;

		$disclaimer = \Scvx\Geo\GeoAnalyzer::disclaimer();
		if ( null === $geo ) {
			return array(
				'available'    => false,
				'score'        => null,
				'pages_scored' => 0,
				'pages_total'  => 0,
				'checks'       => array(),
				'robots_txt'   => (object) array(),
				'disclaimer'   => $disclaimer,
			);
		}

		$checks = array();
		foreach ( (array) ( $geo['pillars'] ?? array() ) as $id => $pillar ) {
			$checks[] = array(
				'id'    => sanitize_key( (string) $id ),
				'label' => (string) ( $pillar['label'] ?? '' ),
				'score' => isset( $pillar['score'] ) ? (int) $pillar['score'] : null,
			);
		}

		$robots = (array) ( $geo['robots']['summary'] ?? array() );

		return array(
			'available'    => true,
			'score'        => isset( $geo['score'] ) ? (int) $geo['score'] : null,
			'pages_scored' => (int) ( $geo['pages_scored'] ?? 0 ),
			'pages_total'  => (int) ( $geo['pages_total'] ?? 0 ),
			'checks'       => $checks,
			'robots_txt'   => (object) array(
				'status'  => (string) ( $robots['status'] ?? '' ),
				'message' => isset( $robots['message'] ) ? (string) $robots['message'] : '',
			),
			'disclaimer'   => $disclaimer,
		);
	}
}
