<?php
/**
 * Definitions and callbacks for every Scanvexa ability. Every callback returns
 * an explicit allow-list of fields, so nothing that is not named here (API
 * keys, tokens, raw option rows) can ever reach an assistant.
 *
 * @package Scvx\Modules\Abilities
 */

namespace Scvx\Modules\Abilities;

use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\Features\CapabilityManager;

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
			'scanvexa/get-post-content' => array(
				'label'               => __( 'Get post content', 'scanvexa-seo' ),
				'description'         => __( 'Returns the title, excerpt, address and the first part of the plain-text body of one post, plus its saved SEO fields, so an assistant can write accurate SEO text for it. Password-protected posts return no body.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), array( 'post_id' ) ),
				'output_schema'       => self::schema_object(
					array(
						'post_id'   => array( 'type' => 'integer' ),
						'post_type' => array( 'type' => 'string' ),
						'status'    => array( 'type' => 'string' ),
						'title'     => array( 'type' => 'string' ),
						'excerpt'   => array( 'type' => 'string' ),
						'url'       => array( 'type' => 'string' ),
						'word_count' => array( 'type' => 'integer' ),
						'content'   => array( 'type' => 'string' ),
						'seo'       => array( 'type' => 'object' ),
					)
				),
				'execute_callback'    => array( self::class, 'get_post_content' ),
				'permission_callback' => array( self::class, 'can_edit_post_seo' ),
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

		if ( $with_writes ) {
			$defs['scanvexa/dismiss-issue'] = array(
				'label'               => __( 'Dismiss or reopen an SEO issue', 'scanvexa-seo' ),
				'description'         => __( 'Marks one issue as dismissed (kept closed on rescans) or reopens it. Use it only for findings that are intentional; fixed issues close themselves on the next scan.', 'scanvexa-seo' ),
				'input_schema'        => self::schema_object(
					array(
						'issue_id' => array( 'type' => 'integer', 'minimum' => 1 ),
						'status'   => array( 'type' => 'string', 'enum' => array( 'dismissed', 'open' ), 'default' => 'dismissed' ),
					),
					array( 'issue_id' )
				),
				'output_schema'       => self::schema_object( array( 'issue_id' => array( 'type' => 'integer' ), 'status' => array( 'type' => 'string' ) ) ),
				'execute_callback'    => array( self::class, 'dismiss_issue' ),
				'permission_callback' => array( self::class, 'can_write_issues' ),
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

	/**
	 * The same rule as on the Issues screen: only for pages the person can edit.
	 *
	 * @param mixed $input
	 */
	public static function can_write_issues( $input = null ) {
		$caps    = Plugin::instance()->get( 'capabilities' );
		$auditor = Plugin::instance()->get( 'seo.auditor' );
		if ( ! $caps || ! $auditor || ! AbilitiesModule::options()['allow_writes'] || ! $caps->current_user_can( 'edit_seo_meta' ) ) {
			return false;
		}
		$issue = $auditor->get_issue( is_array( $input ) ? (int) ( $input['issue_id'] ?? 0 ) : 0 );

		return $auditor->can_change_issue( $issue ?? array() );
	}

	// -----------------------------------------------------------------
	// Callbacks.
	// -----------------------------------------------------------------

	/**
	 * @param mixed $input
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function get_post_content( $input = null ) {
		$post_id = is_array( $input ) ? (int) ( $input['post_id'] ?? 0 ) : 0;
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		$seo     = self::post_payload( $post_id );
		if ( ! $post || is_wp_error( $seo ) ) {
			return new \WP_Error( 'scvx_not_found', __( 'Post not found.', 'scanvexa-seo' ), array( 'status' => 404 ) );
		}

		$text = '';
		if ( '' === $post->post_password ) {
			$rendered = function_exists( 'do_blocks' ) ? do_blocks( (string) $post->post_content ) : (string) $post->post_content;
			$text     = Text::plain( Text::without_shortcodes( $rendered ) );
		}

		return array(
			'post_id'    => $post_id,
			'post_type'  => (string) $post->post_type,
			'status'     => (string) $post->post_status,
			'title'      => Text::plain( get_the_title( $post ) ),
			'excerpt'    => Text::plain( $post->post_excerpt ),
			'url'        => (string) get_permalink( $post ),
			'word_count' => Text::count_words( $text ),
			'content'    => mb_substr( $text, 0, 6000 ),
			'seo'        => (object) array_diff_key( $seo, array( 'post_id' => 1, 'post_title' => 1 ) ),
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function dismiss_issue( $input = null ) {
		$input    = is_array( $input ) ? $input : array();
		$issue_id = (int) ( $input['issue_id'] ?? 0 );
		$status   = 'open' === ( $input['status'] ?? '' ) ? 'open' : 'dismissed';
		$auditor  = Plugin::instance()->get( 'seo.auditor' );

		if ( ! self::can_write_issues( $input ) ) {
			return new \WP_Error( 'scvx_forbidden', __( 'Changing issues through AI assistants is not allowed for this user or is switched off.', 'scanvexa-seo' ), array( 'status' => 403 ) );
		}
		if ( ! $auditor || $issue_id < 1 || ! $auditor->get_issue( $issue_id ) ) {
			return new \WP_Error( 'scvx_not_found', __( 'Issue not found.', 'scanvexa-seo' ), array( 'status' => 404 ) );
		}
		if ( ! $auditor->set_issue_status( $issue_id, $status ) ) {
			return new \WP_Error( 'scvx_failed', __( 'The issue could not be updated.', 'scanvexa-seo' ), array( 'status' => 500 ) );
		}

		return array( 'issue_id' => $issue_id, 'status' => $status );
	}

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
		if ( ( isset( $input['noindex'] ) || isset( $input['canonical'] ) ) && ! CapabilityManager::can_edit_advanced() ) {
			return new \WP_Error( 'scvx_forbidden', __( 'On this site only editors and administrators can change the noindex flag and the canonical address. Nothing was changed.', 'scanvexa-seo' ), array( 'status' => 403 ) );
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
			'post_title'      => Text::plain( get_the_title( $post ) ),
			'seo_title'       => (string) $repository->get( $post_id, 'title' ),
			'seo_description' => (string) $repository->get( $post_id, 'description' ),
			'focus_keyword'   => (string) $repository->get( $post_id, 'focus_keyword' ),
			'noindex'         => (bool) $repository->get( $post_id, 'robots_noindex' ),
			'canonical'       => (string) $repository->get( $post_id, 'canonical' ),
		);
	}
}
