<?php
/**
 * Discovers and registers feature modules.
 *
 * A module is a folder `includes/Modules/<Name>/` containing a class
 * `Scvx\Modules\<Name>\<Name>Module` that implements Scvx\Core\Registrable.
 * The loader starts it automatically, so a feature can be added or removed
 * by adding or deleting its folder, with no edits to shared files.
 *
 * A module may also declare:
 *  - `public const DB_VERSION = '1.0.0';` and `public static function schemas( string $charset ): array`
 *    returning dbDelta-formatted CREATE TABLE statements (run when the version changes).
 *  - Filters it hooks itself: `scvx/admin_submenu_items` and `scvx/settings_tabs`.
 *
 * A module that throws while loading is skipped and logged instead of taking
 * the whole site down.
 *
 * @package Scvx\Modules
 */

namespace Scvx\Modules;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ModuleLoader implements Registrable {

	/** @var array<string,object> Loaded modules by folder name. */
	private array $modules = array();

	public function register(): void {
		// Add-ons (Scanvexa SEO Pro) may supply more module folders.
		$folders = array();
		foreach ( (array) apply_filters( 'scvx/module_dirs', array( __DIR__ ) ) as $root ) {
			$folders = array_merge( $folders, glob( $root . '/*', GLOB_ONLYDIR ) ?: array() );
		}

		foreach ( $folders as $dir ) {
			$name  = basename( $dir );
			$class = __NAMESPACE__ . '\\' . $name . '\\' . $name . 'Module';

			if ( ! preg_match( '/^[A-Z][A-Za-z0-9]+$/', $name ) || ! is_readable( $dir . '/' . $name . 'Module.php' ) ) {
				continue;
			}

			try {
				if ( ! class_exists( $class ) || ! is_subclass_of( $class, Registrable::class ) ) {
					continue;
				}

				$this->maybe_install_schema( $name, $class );

				$module = new $class();
				$module->register();
				$this->modules[ $name ] = $module;
			} catch ( \Throwable $e ) {
				// Never let one module break the site. Visible in the PHP error log.
				error_log( sprintf( 'Scanvexa SEO: module "%s" failed to load: %s', $name, $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}

	/**
	 * @return array<string,object>
	 */
	public function modules(): array {
		return $this->modules;
	}

	private function maybe_install_schema( string $name, string $class ): void {
		if ( ! defined( $class . '::DB_VERSION' ) || ! method_exists( $class, 'schemas' ) ) {
			return;
		}

		$option = 'scvx_module_db_' . strtolower( $name );
		if ( get_option( $option ) === constant( $class . '::DB_VERSION' ) ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( (array) $class::schemas( $wpdb->get_charset_collate() ) as $sql ) {
			dbDelta( $sql );
		}

		update_option( $option, constant( $class . '::DB_VERSION' ), false );
	}
}
