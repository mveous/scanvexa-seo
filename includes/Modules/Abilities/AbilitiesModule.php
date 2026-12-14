<?php
/**
 * Exposes Scanvexa SEO data and actions to AI assistants through the
 * WordPress Abilities API (and so to MCP clients that read it).
 *
 * @package Scvx\Modules\Abilities
 */

namespace Scvx\Modules\Abilities;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AbilitiesModule implements Registrable {

	public const OPTION   = 'scvx_abilities';
	public const CATEGORY = 'scanvexa-seo';

	/**
	 * @return array{enabled:bool,allow_writes:bool,mcp_enabled:bool}
	 */
	public static function options(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'enabled'      => ! array_key_exists( 'enabled', $stored ) || ! empty( $stored['enabled'] ),
			'allow_writes' => ! empty( $stored['allow_writes'] ),
			// The built-in MCP endpoint is off until someone switches it on.
			'mcp_enabled'  => ! empty( $stored['mcp_enabled'] ) && ( ! array_key_exists( 'enabled', $stored ) || ! empty( $stored['enabled'] ) ),
		);
	}

	/**
	 * Sanitize and store posted settings (shared by the classic form and REST).
	 * Writes can only be allowed while the abilities are exposed.
	 *
	 * @param array<string,mixed> $raw Unslashed input.
	 * @return array{enabled:bool,allow_writes:bool}
	 */
	public static function save( array $raw ): array {
		update_option(
			self::OPTION,
			array(
				'enabled'      => ! empty( $raw['enabled'] ),
				'allow_writes' => ! empty( $raw['enabled'] ) && ! empty( $raw['allow_writes'] ),
				'mcp_enabled'  => ! empty( $raw['enabled'] ) && ! empty( $raw['mcp_enabled'] ),
			),
			false
		);

		return self::options();
	}

	public function register(): void {
		// The settings tab works on every WordPress version; the abilities need the Abilities API.
		( new AbilitiesSettings() )->register();
		( new McpServer() )->register();
		add_filter(
			'scvx/rest_controllers',
			static function ( $controllers ) {
				$controllers   = (array) $controllers;
				$controllers[] = new AbilitiesApi();
				return $controllers;
			}
		);

		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	public function register_category(): void {
		if ( ! self::options()['enabled'] ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Scanvexa SEO', 'scanvexa-seo' ),
				'description' => __( 'Read SEO health, issues, redirects and post SEO settings from this site.', 'scanvexa-seo' ),
			)
		);
	}

	public function register_abilities(): void {
		$options = self::options();
		if ( ! $options['enabled'] ) {
			return;
		}

		foreach ( AbilityDefinitions::all( $options['allow_writes'] ) as $name => $args ) {
			try {
				wp_register_ability( $name, $args );
			} catch ( \Throwable $e ) {
				error_log( sprintf( 'Scanvexa SEO: ability "%s" failed to register: %s', $name, $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}
}
