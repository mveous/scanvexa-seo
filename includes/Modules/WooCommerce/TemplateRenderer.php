<?php
/**
 * Replaces the store-specific %variables% in a string. Anything else is left
 * alone so the core variable replacer can handle it afterwards.
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TemplateRenderer {

	/**
	 * @return array<string,string> name => description
	 */
	public static function documented(): array {
		return array(
			'price'       => __( 'Product price (plain number)', 'scanvexa-seo' ),
			'currency'    => __( 'Store currency code', 'scanvexa-seo' ),
			'sku'         => __( 'Product SKU', 'scanvexa-seo' ),
			'brand'       => __( 'Product brand', 'scanvexa-seo' ),
			'stock'       => __( 'Stock status text', 'scanvexa-seo' ),
			'product_cat' => __( 'First product category', 'scanvexa-seo' ),
			'shortdesc'   => __( 'Short description (or excerpt)', 'scanvexa-seo' ),
		);
	}

	/**
	 * @param array<string,string> $vars
	 */
	public static function replace( string $template, array $vars ): string {
		return (string) preg_replace_callback(
			'/%%?(price|currency|sku|brand|stock|product_cat|shortdesc)%%?/i',
			static function ( array $m ) use ( $vars ) {
				return $vars[ strtolower( $m[1] ) ] ?? '';
			},
			$template
		);
	}
}
