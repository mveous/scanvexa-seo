<?php
/**
 * Thin wrapper that reads a WC_Product and returns plain arrays. This is the
 * only place (besides the hook classes) that calls WooCommerce APIs.
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ProductData {

	/**
	 * Data for ProductSchemaBuilder::build().
	 *
	 * @param \WC_Product $product
	 * @param bool        $with_reviews Include real review excerpts.
	 * @return array<string,mixed>
	 */
	public static function schema_data( $product, bool $with_reviews = true ): array {
		$id   = (int) $product->get_id();
		$url  = (string) get_permalink( $id );
		$type = (string) $product->get_type();

		$description = (string) $product->get_short_description();
		if ( '' === trim( wp_strip_all_tags( $description ) ) ) {
			$description = (string) $product->get_description();
		}
		$description = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $description ) ), 60, '' );

		$images   = array();
		$main_id  = (int) $product->get_image_id();
		$all_ids  = array_merge( $main_id ? array( $main_id ) : array(), array_map( 'intval', (array) $product->get_gallery_image_ids() ) );
		foreach ( array_slice( $all_ids, 0, 8 ) as $image_id ) {
			$src = wp_get_attachment_image_url( $image_id, 'full' );
			if ( $src ) {
				$images[] = (string) $src;
			}
		}

		$data = array(
			'url'         => $url,
			'webpage_id'  => $url . '#webpage',
			'org_id'      => home_url( '/#organization' ),
			'name'        => wp_strip_all_tags( (string) $product->get_name() ),
			'description' => $description,
			'sku'         => (string) $product->get_sku(),
			'gtin'        => self::gtin( $product ),
			'mpn'         => self::first_meta( $product, array( '_mpn', '_scvx_wc_mpn', 'mpn' ) ),
			'brand'       => self::brand( $product ),
			'images'      => $images,
			'type'        => $type,
			'currency'    => function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '',
			'stock'       => (string) $product->get_stock_status(),
			'on_sale'     => (bool) $product->is_on_sale(),
			'sale_to'     => '',
		);

		$to = $product->get_date_on_sale_to();
		if ( $to && is_object( $to ) && method_exists( $to, 'date' ) ) {
			$data['sale_to'] = (string) $to->date( 'Y-m-d' );
		}

		if ( 'variable' === $type && method_exists( $product, 'get_variation_prices' ) ) {
			$prices = (array) $product->get_variation_prices( true );
			$list   = array_values( array_filter( array_map( 'floatval', (array) ( $prices['price'] ?? array() ) ), static fn( $p ) => $p >= 0 ) );
			if ( $list ) {
				$data['low']         = min( $list );
				$data['high']        = max( $list );
				$data['offer_count'] = count( $list );
			}
		} elseif ( 'grouped' === $type ) {
			$list = array();
			foreach ( (array) $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && '' !== (string) $child->get_price() ) {
					$list[] = (float) wc_get_price_to_display( $child );
				}
			}
			if ( $list ) {
				$data['low']         = min( $list );
				$data['high']        = max( $list );
				$data['offer_count'] = count( $list );
			}
		} else {
			$price = (string) $product->get_price();
			if ( '' !== $price ) {
				$data['price'] = (float) wc_get_price_to_display( $product );
			}
		}

		$data['rating_count']   = (int) $product->get_review_count();
		$data['rating_average'] = (float) $product->get_average_rating();
		$data['reviews']        = $with_reviews && $data['rating_count'] > 0 ? self::reviews( $id ) : array();

		return $data;
	}

	/**
	 * Values for the %variables% of the product templates.
	 *
	 * @param \WC_Product $product
	 * @return array<string,string>
	 */
	public static function variables( $product ): array {
		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		$short = (string) $product->get_short_description();
		if ( '' === trim( $short ) ) {
			$short = (string) $product->get_description();
		}
		$stock = array(
			'instock'     => __( 'In stock', 'scanvexa-seo' ),
			'outofstock'  => __( 'Out of stock', 'scanvexa-seo' ),
			'onbackorder' => __( 'On backorder', 'scanvexa-seo' ),
		);
		$price = (string) $product->get_price();

		return array(
			'price'       => '' === $price ? '' : (string) wc_get_price_to_display( $product ),
			'currency'    => (string) get_woocommerce_currency(),
			'sku'         => (string) $product->get_sku(),
			'brand'       => self::brand( $product ),
			'stock'       => $stock[ (string) $product->get_stock_status() ] ?? '',
			'product_cat' => is_array( $terms ) && $terms ? wp_strip_all_tags( (string) $terms[0]->name ) : '',
			'shortdesc'   => wp_trim_words( wp_strip_all_tags( strip_shortcodes( $short ) ), 30, '…' ),
		);
	}

	/**
	 * @param \WC_Product $product
	 */
	public static function gtin( $product ): string {
		$gtin = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';

		return '' !== $gtin ? $gtin : self::first_meta( $product, array( '_global_unique_id', '_gtin', '_ean', '_upc', '_isbn', 'gtin' ) );
	}

	/**
	 * @param \WC_Product $product
	 */
	public static function brand( $product ): string {
		foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand' ) as $taxonomy ) {
			if ( taxonomy_exists( $taxonomy ) ) {
				$terms = get_the_terms( $product->get_id(), $taxonomy );
				if ( is_array( $terms ) && $terms ) {
					return wp_strip_all_tags( (string) $terms[0]->name );
				}
			}
		}

		foreach ( array( 'brand', 'pa_brand' ) as $attr ) {
			$value = (string) $product->get_attribute( $attr );
			if ( '' !== $value ) {
				return wp_strip_all_tags( trim( explode( ',', $value )[0] ) );
			}
		}

		return self::first_meta( $product, array( '_brand', 'brand' ) );
	}

	/**
	 * @param \WC_Product $product
	 * @param string[]    $keys
	 */
	private static function first_meta( $product, array $keys ): string {
		foreach ( $keys as $key ) {
			$value = $product->get_meta( $key, true );
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return trim( (string) $value );
			}
		}

		return '';
	}

	/**
	 * Up to five approved customer reviews that carry a real star rating.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function reviews( int $product_id ): array {
		$comments = get_comments(
			array(
				'post_id' => $product_id,
				'status'  => 'approve',
				'type'    => 'review',
				'number'  => 5,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);

		$out = array();
		foreach ( (array) $comments as $comment ) {
			$rating = (int) get_comment_meta( (int) $comment->comment_ID, 'rating', true );
			if ( $rating < 1 || $rating > 5 ) {
				continue;
			}
			$out[] = array(
				'author' => wp_strip_all_tags( (string) $comment->comment_author ),
				'rating' => $rating,
				'date'   => mysql2date( 'Y-m-d', (string) $comment->comment_date_gmt, false ),
				'body'   => wp_trim_words( wp_strip_all_tags( (string) $comment->comment_content ), 60, '…' ),
			);
		}

		return $out;
	}
}
