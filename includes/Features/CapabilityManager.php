<?php
/**
 * Maps plugin actions to WordPress capabilities. Centralizing this means
 * a site owner can remap "who is allowed to do what" via a single filter
 * instead of hunting through every controller for a current_user_can() call.
 *
 * @package Scvx\Features
 */

namespace Scvx\Features;

use Scvx\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CapabilityManager {

	/** SEO fields of the editor's Advanced section, plus the structured data of a post. */
	public const ADVANCED_FIELDS = array( 'canonical', 'robots_noindex', 'robots_nofollow', 'robots_noarchive', 'cornerstone', 'primary_category', 'schema_type', 'schema_json' );

	/**
	 * AI requests cost the site owner money, so contributors need to be allowed
	 * explicitly (Settings, Roles and access).
	 *
	 * @var array<string,string> action => default WP capability
	 */
	private array $map = array(
		'manage_settings'   => 'manage_options',
		'view_dashboard'    => 'edit_posts',
		'run_scan'          => 'manage_options',
		'edit_seo_meta'     => 'edit_posts',
		'use_ai_generation' => 'publish_posts',
		'manage_redirects'  => 'manage_options',
		'approve_actions'   => 'manage_options',
	);

	/**
	 * @return string[]
	 */
	public function actions(): array {
		return array_keys( $this->map );
	}

	public function capability_for( string $action ): string {
		$default = $this->map[ $action ] ?? 'manage_options';

		/**
		 * Filters the WP capability required for a given plugin action.
		 *
		 * @param string $capability
		 * @param string $action
		 */
		return (string) apply_filters( 'scvx/capability', $default, $action );
	}

	public function current_user_can( string $action ): bool {
		return current_user_can( $this->capability_for( $action ) );
	}

	/**
	 * "Restrict advanced settings for authors": while it is on, only people who
	 * can edit other authors' posts may change the ADVANCED_FIELDS.
	 */
	public static function can_edit_advanced(): bool {
		$settings = get_option( Settings::OPTION, array() );

		return empty( $settings['seo']['restrict_advanced'] ?? true ) || current_user_can( 'edit_others_posts' );
	}

	/**
	 * Verify capability and die with a structured error if missing.
	 * Intended for REST permission_callback use.
	 */
	public function rest_permission( string $action ): bool {
		return $this->current_user_can( $action );
	}
}
