<?php
/**
 * Settings of the WooCommerce module (option `scvx_woocommerce`).
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Options {

	public const OPTION = 'scvx_woocommerce';

	public const STOCK_POLICIES = array( 'keep', 'noindex', 'sitemap' );

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'schema_enabled'              => true,
			'replace_woo_schema'          => true,
			'reviews_in_schema'           => true,
			'og_enabled'                  => true,
			'noindex_utility'             => true,
			'noindex_tags'                => false,
			'stock_policy'                => 'keep',
			'sitemap_hide_catalog_hidden' => true,
			'product_title'               => '',
			'product_description'         => '',
			'category_title'              => '',
			'category_description'        => '',
			'shop_title'                  => '',
			'shop_description'            => '',
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );

		return array_replace( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Sanitize and store posted settings (shared by the classic form and REST).
	 *
	 * @param array<string,mixed> $raw Unslashed input.
	 * @return array<string,mixed>
	 */
	public static function save( array $raw ): array {
		update_option( self::OPTION, self::sanitize( $raw ), false );

		// Sitemap contents depend on these settings.
		foreach ( array( 'index', 'product', 'page' ) as $key ) {
			delete_transient( 'scvx_sitemap_' . $key );
		}

		return self::get();
	}

	/**
	 * Whitelist-sanitize a posted form.
	 *
	 * @param array<string,mixed> $raw Unslashed input.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $raw ): array {
		$out = array();

		foreach ( array( 'schema_enabled', 'replace_woo_schema', 'reviews_in_schema', 'og_enabled', 'noindex_utility', 'noindex_tags', 'sitemap_hide_catalog_hidden' ) as $flag ) {
			$out[ $flag ] = ! empty( $raw[ $flag ] );
		}

		$policy              = isset( $raw['stock_policy'] ) ? sanitize_key( (string) $raw['stock_policy'] ) : 'keep';
		$out['stock_policy'] = in_array( $policy, self::STOCK_POLICIES, true ) ? $policy : 'keep';

		foreach ( array( 'product_title', 'product_description', 'category_title', 'category_description', 'shop_title', 'shop_description' ) as $field ) {
			$out[ $field ] = isset( $raw[ $field ] ) ? sanitize_text_field( (string) $raw[ $field ] ) : '';
		}

		return $out;
	}
}
