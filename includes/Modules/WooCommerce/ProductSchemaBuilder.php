<?php
/**
 * Pure builder for a schema.org Product node from plain data (no WooCommerce
 * calls, so it can be unit-tested with arrays).
 *
 * Expected keys of $d: url, webpage_id, org_id, name, description, sku, gtin,
 * mpn, brand, images (string[]), type (simple|variable|grouped|external),
 * currency, price, low, high, offer_count, on_sale (bool), sale_to (Y-m-d|''),
 * stock (instock|outofstock|onbackorder), rating_count, rating_average,
 * reviews (list of author, rating, date, body).
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ProductSchemaBuilder {

	/**
	 * @param array<string,mixed> $d
	 * @return array<string,mixed>
	 */
	public static function build( array $d ): array {
		$url  = (string) ( $d['url'] ?? '' );
		$node = array(
			'@type' => 'Product',
			'@id'   => $url . '#product',
			'name'  => (string) ( $d['name'] ?? '' ),
			'url'   => $url,
		);

		if ( ! empty( $d['webpage_id'] ) ) {
			$node['mainEntityOfPage'] = array( '@id' => (string) $d['webpage_id'] );
		}
		if ( ! empty( $d['description'] ) ) {
			$node['description'] = (string) $d['description'];
		}
		if ( ! empty( $d['sku'] ) ) {
			$node['sku'] = (string) $d['sku'];
		}

		$gtin = preg_replace( '/\D+/', '', (string) ( $d['gtin'] ?? '' ) );
		if ( '' !== $gtin ) {
			$len           = strlen( $gtin );
			$prop          = in_array( $len, array( 8, 12, 13, 14 ), true ) ? 'gtin' . $len : 'gtin';
			$node[ $prop ] = $gtin;
		}
		if ( ! empty( $d['mpn'] ) ) {
			$node['mpn'] = (string) $d['mpn'];
		}
		if ( ! empty( $d['brand'] ) ) {
			$node['brand'] = array(
				'@type' => 'Brand',
				'name'  => (string) $d['brand'],
			);
		}

		$images = array_values( array_unique( array_filter( (array) ( $d['images'] ?? array() ), 'is_string' ) ) );
		if ( $images ) {
			$node['image'] = $images;
		}

		$offers = self::offers( $d );
		if ( $offers ) {
			$node['offers'] = $offers;
		}

		// Ratings only ever come from real, approved customer reviews.
		$count   = (int) ( $d['rating_count'] ?? 0 );
		$average = (float) ( $d['rating_average'] ?? 0 );
		if ( $count > 0 && $average > 0 ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => self::num( $average, 2 ),
				'reviewCount' => $count,
				'bestRating'  => '5',
				'worstRating' => '1',
			);

			$reviews = array();
			foreach ( (array) ( $d['reviews'] ?? array() ) as $r ) {
				$rating = (float) ( $r['rating'] ?? 0 );
				if ( $rating < 1 || $rating > 5 || empty( $r['author'] ) ) {
					continue;
				}
				$review = array(
					'@type'        => 'Review',
					'author'       => array(
						'@type' => 'Person',
						'name'  => (string) $r['author'],
					),
					'reviewRating' => array(
						'@type'       => 'Rating',
						'ratingValue' => self::num( $rating, 0 ),
						'bestRating'  => '5',
						'worstRating' => '1',
					),
				);
				if ( ! empty( $r['date'] ) ) {
					$review['datePublished'] = (string) $r['date'];
				}
				if ( ! empty( $r['body'] ) ) {
					$review['reviewBody'] = (string) $r['body'];
				}
				$reviews[] = $review;
			}
			if ( $reviews ) {
				$node['review'] = $reviews;
			}
		}

		return $node;
	}

	/**
	 * @param array<string,mixed> $d
	 * @return array<string,mixed>
	 */
	private static function offers( array $d ): array {
		$currency = (string) ( $d['currency'] ?? '' );
		$type     = (string) ( $d['type'] ?? 'simple' );
		$url      = (string) ( $d['url'] ?? '' );

		if ( '' === $currency ) {
			return array();
		}

		$map          = array(
			'instock'     => 'https://schema.org/InStock',
			'outofstock'  => 'https://schema.org/OutOfStock',
			'onbackorder' => 'https://schema.org/BackOrder',
		);
		$availability = $map[ (string) ( $d['stock'] ?? 'instock' ) ] ?? 'https://schema.org/InStock';

		$ranged = in_array( $type, array( 'variable', 'grouped' ), true )
			&& isset( $d['low'], $d['high'] ) && is_numeric( $d['low'] ) && is_numeric( $d['high'] );

		if ( $ranged ) {
			$offer = array(
				'@type'         => 'AggregateOffer',
				'lowPrice'      => self::num( (float) $d['low'], 2 ),
				'highPrice'     => self::num( (float) $d['high'], 2 ),
				'priceCurrency' => $currency,
				'offerCount'    => max( 1, (int) ( $d['offer_count'] ?? 1 ) ),
				'availability'  => $availability,
				'url'           => $url,
			);
		} else {
			if ( ! isset( $d['price'] ) || ! is_numeric( $d['price'] ) ) {
				return array();
			}
			$offer = array(
				'@type'         => 'Offer',
				'price'         => self::num( (float) $d['price'], 2 ),
				'priceCurrency' => $currency,
				'availability'  => $availability,
				'url'           => $url,
				'itemCondition' => 'https://schema.org/NewCondition',
			);
			if ( ! empty( $d['on_sale'] ) && ! empty( $d['sale_to'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d['sale_to'] ) ) {
				$offer['priceValidUntil'] = (string) $d['sale_to'];
			}
		}

		if ( ! empty( $d['org_id'] ) ) {
			$offer['seller'] = array( '@id' => (string) $d['org_id'] );
		}

		return $offer;
	}

	private static function num( float $v, int $dec ): string {
		return number_format( $v, $dec, '.', '' );
	}
}
