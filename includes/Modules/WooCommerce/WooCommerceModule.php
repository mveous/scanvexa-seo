<?php
/**
 * WooCommerce module: product schema, store titles, indexing rules, sitemap
 * choices, product edit helper and breadcrumbs. Completely inert (and no
 * WooCommerce code is loaded) unless WooCommerce is active.
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WooCommerceModule implements Registrable {

	private bool $booted = false;

	public function register(): void {
		// The routes answer 404 until WooCommerce is active.
		add_filter(
			'scvx/rest_controllers',
			static function ( $controllers ) {
				$controllers   = (array) $controllers;
				$controllers[] = new WooApi();
				return $controllers;
			}
		);

		// WooCommerce may load after this plugin: decide once all plugins are in.
		if ( did_action( 'plugins_loaded' ) ) {
			add_action( 'init', array( $this, 'boot' ), 1 );
		} else {
			add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
		}
	}

	public function boot(): void {
		if ( $this->booted || ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$this->booted = true;

		( new WooSettings() )->register();

		if ( is_admin() ) {
			( new ProductMetaBox() )->register();
		}

		// Registered everywhere so the editor/REST schema preview matches the front end.
		( new StoreSeo() )->register();
	}
}
