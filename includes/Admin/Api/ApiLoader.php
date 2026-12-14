<?php
/**
 * Auto-registers the REST controllers that back the React screens.
 *
 * Drop a class `Scvx\Admin\Api\<Name>Api` in includes/Admin/Api/<Name>Api.php
 * that extends Scvx\REST\Controllers\AbstractController and it is picked up:
 * no shared file needs editing. The list is read from the directory only on
 * REST requests (never on normal front-end or admin page loads).
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ApiLoader implements Registrable {

	public function register(): void {
		add_filter( 'scvx/rest_controllers', array( $this, 'add_controllers' ), 10, 2 );
	}

	/**
	 * @param array<int,object> $controllers
	 * @return array<int,object>
	 */
	public function add_controllers( $controllers, $plugin ) {
		$controllers = (array) $controllers;

		$files = array();
		foreach ( (array) apply_filters( 'scvx/api_dirs', array( __DIR__ ) ) as $root ) {
			$files = array_merge( $files, glob( $root . '/*Api.php' ) ?: array() );
		}

		foreach ( $files as $file ) {
			$class = __NAMESPACE__ . '\\' . basename( $file, '.php' );

			try {
				if ( class_exists( $class ) && is_subclass_of( $class, AbstractController::class ) ) {
					$controllers[] = new $class( $plugin instanceof Plugin ? $plugin : Plugin::instance() );
				}
			} catch ( \Throwable $e ) {
				error_log( sprintf( 'Scanvexa SEO: API "%s" failed to load: %s', $class, $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}

		return $controllers;
	}
}
