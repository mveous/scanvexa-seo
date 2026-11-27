<?php
/**
 * Pure product SEO checklist: facts in, pass/fail rows out.
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Checklist {

	/**
	 * @param array{focus_keyword:string,description:string,has_image:bool,image_alt:bool,has_sku:bool,has_gtin:bool,review_count:int} $f
	 * @return array<int,array{ok:bool,label:string}>
	 */
	public static function evaluate( array $f ): array {
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $f['description'] ) : strlen( $f['description'] );

		return array(
			array(
				'ok'    => '' !== trim( $f['focus_keyword'] ),
				'label' => __( 'A focus keyword is set', 'scanvexa-seo' ),
			),
			array(
				'ok'    => $len >= 70 && $len <= 160,
				/* translators: %d: number of characters */
				'label' => sprintf( __( 'Description is 70 to 160 characters (now %d)', 'scanvexa-seo' ), $len ),
			),
			array(
				'ok'    => $f['has_image'],
				'label' => __( 'Product has a main image', 'scanvexa-seo' ),
			),
			array(
				'ok'    => $f['has_image'] && $f['image_alt'],
				'label' => __( 'Main image has ALT text', 'scanvexa-seo' ),
			),
			array(
				'ok'    => $f['has_sku'] || $f['has_gtin'],
				'label' => __( 'Has a SKU or GTIN', 'scanvexa-seo' ),
			),
			array(
				'ok'    => $f['review_count'] > 0,
				'label' => __( 'Has customer reviews', 'scanvexa-seo' ),
			),
		);
	}
}
