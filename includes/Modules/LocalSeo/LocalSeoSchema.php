<?php
/**
 * Adds LocalBusiness nodes to the JSON-LD graph through `scvx/schema_graph`.
 *
 * @package Scvx\Modules\LocalSeo
 */

namespace Scvx\Modules\LocalSeo;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocalSeoSchema implements Registrable {

	public function register(): void {
		add_filter( 'scvx/schema_graph', array( $this, 'filter_graph' ), 20, 2 );
		add_action( 'wp_head', array( $this, 'output_blog_home' ), 6 );
	}

	/**
	 * The core schema output only runs on single pages. When the home page is
	 * the latest-posts list, print the business node ourselves.
	 */
	public function output_blog_home(): void {
		if ( is_singular() || ! is_front_page() ) {
			return;
		}
		$detector = \Scvx\Core\Plugin::instance()->get( 'compat.seo_plugins' );
		if ( $detector && method_exists( $detector, 'controls' ) && ! $detector->controls( 'schema' ) ) {
			return;
		}
		$o = LocalSeoOptions::get();
		if ( '' === $o['name'] ) {
			return;
		}
		$graph = array( $this->build_main( $o ) );
		if ( $o['multi_enabled'] ) {
			foreach ( $o['locations'] as $i => $loc ) {
				$node = $this->build_location( $loc, $o, $i + 1 );
				if ( $node ) {
					$graph[] = $node;
				}
			}
		}
		$json = wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false !== $json ) {
			printf( "<script type=\"application/ld+json\">%s</script>
", preg_replace( '#</#i', '<\/', $json ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD.
		}
	}

	/**
	 * @param mixed $graph
	 * @return mixed
	 */
	public function filter_graph( $graph, $post_id = 0 ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		$post_id = (int) $post_id;
		$o       = LocalSeoOptions::get();

		if ( '' === $o['name'] || ! $this->is_target( $post_id, $o ) ) {
			return $graph;
		}

		$org_id = home_url( '/#organization' );
		$has_org = false;
		foreach ( $graph as $node ) {
			if ( is_array( $node ) && ( $node['@id'] ?? '' ) === $org_id ) {
				$has_org = true;
				break;
			}
		}

		$main = $this->build_main( $o );
		if ( $has_org ) {
			$main['parentOrganization'] = array( '@id' => $org_id );
		}
		$graph[] = $main;

		if ( $o['multi_enabled'] ) {
			foreach ( $o['locations'] as $i => $loc ) {
				$node = $this->build_location( $loc, $o, $i + 1 );
				if ( $node ) {
					$graph[] = $node;
				}
			}
		}

		return $graph;
	}

	/**
	 * Home page and the chosen contact/location page only.
	 *
	 * @param array<string,mixed> $o
	 */
	private function is_target( int $post_id, array $o ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post_id ) {
			return true;
		}
		return $o['location_page'] > 0 && (int) $o['location_page'] === $post_id;
	}

	/**
	 * @param array<string,mixed> $o
	 * @return array<string,mixed>
	 */
	private function build_main( array $o ): array {
		$node = array(
			'@type' => $o['type'],
			'@id'   => home_url( '/#localbusiness' ),
			'name'  => $o['name'],
			'url'   => home_url( '/' ),
		);

		$this->put( $node, 'description', $o['description'] );
		if ( '' !== $o['logo'] ) {
			$node['image'] = $o['logo'];
			$node['logo']  = $o['logo'];
		}
		$this->put( $node, 'telephone', $o['phone'] );
		$this->put( $node, 'email', $o['email'] );
		$this->put( $node, 'priceRange', $o['price_range'] );

		$address = $this->address( $o );
		if ( $address ) {
			$node['address'] = $address;
		}
		$geo = $this->geo( $o );
		if ( $geo ) {
			$node['geo'] = $geo;
		}
		$map = LocalSeoOptions::map_url( $o );
		$this->put( $node, 'hasMap', $map );

		$hours = $this->opening_hours( $o );
		if ( $hours ) {
			$node['openingHoursSpecification'] = $hours;
		}
		if ( $o['social'] ) {
			$node['sameAs'] = array_values( $o['social'] );
		}
		if ( $o['areas'] ) {
			$node['areaServed'] = array_map(
				static fn( $name ) => array(
					'@type' => 'Place',
					'name'  => $name,
				),
				array_values( $o['areas'] )
			);
		}

		return $node;
	}

	/**
	 * @param array<string,mixed> $loc
	 * @param array<string,mixed> $o
	 * @return array<string,mixed>|null
	 */
	private function build_location( array $loc, array $o, int $n ): ?array {
		$address = $this->address( $loc );
		$geo     = $this->geo( $loc );
		if ( ! $address && ! $geo ) {
			return null;
		}
		$node = array(
			'@type' => $o['type'],
			'@id'   => home_url( '/#localbusiness-' . $n ),
			'name'  => '' !== $loc['name'] ? $loc['name'] : $o['name'],
			'parentOrganization' => array( '@id' => home_url( '/#localbusiness' ) ),
		);
		$this->put( $node, 'url', $loc['url'] );
		$this->put( $node, 'telephone', $loc['phone'] );
		$this->put( $node, 'priceRange', $o['price_range'] );
		if ( '' !== $o['logo'] ) {
			$node['image'] = $o['logo'];
		}
		if ( $address ) {
			$node['address'] = $address;
		}
		if ( $geo ) {
			$node['geo'] = $geo;
		}
		$this->put( $node, 'hasMap', LocalSeoOptions::map_url( $loc ) );

		return $node;
	}

	/**
	 * @param array<string,mixed> $src
	 * @return array<string,mixed>|null
	 */
	private function address( array $src ): ?array {
		$map = array(
			'street'  => 'streetAddress',
			'city'    => 'addressLocality',
			'region'  => 'addressRegion',
			'postal'  => 'postalCode',
			'country' => 'addressCountry',
		);
		$out = array();
		foreach ( $map as $key => $prop ) {
			if ( '' !== ( $src[ $key ] ?? '' ) ) {
				$out[ $prop ] = $src[ $key ];
			}
		}
		return $out ? array_merge( array( '@type' => 'PostalAddress' ), $out ) : null;
	}

	/**
	 * @param array<string,mixed> $src
	 * @return array<string,mixed>|null
	 */
	private function geo( array $src ): ?array {
		if ( '' === ( $src['lat'] ?? '' ) || '' === ( $src['lng'] ?? '' ) ) {
			return null;
		}
		return array(
			'@type'     => 'GeoCoordinates',
			'latitude'  => (float) $src['lat'],
			'longitude' => (float) $src['lng'],
		);
	}

	/**
	 * @param array<string,mixed> $o
	 * @return array<int,array<string,mixed>>
	 */
	private function opening_hours( array $o ): array {
		$specs = array();

		// Group days that share identical hours into one specification.
		$groups = array();
		foreach ( LocalSeoOptions::DAYS as $key => $name ) {
			$day = $o['hours'][ $key ];
			if ( 'closed' === $day['mode'] ) {
				continue;
			}
			$ranges = '24h' === $day['mode'] ? array( array( '00:00', '23:59' ) ) : $day['ranges'];
			foreach ( $ranges as $r ) {
				$groups[ $r[0] . '-' . $r[1] ]['range']  = $r;
				$groups[ $r[0] . '-' . $r[1] ]['days'][] = $name;
			}
		}
		foreach ( $groups as $g ) {
			$specs[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => count( $g['days'] ) === 1 ? $g['days'][0] : $g['days'],
				'opens'     => $g['range'][0],
				'closes'    => $g['range'][1],
			);
		}

		// Upcoming special days (past dates are dropped).
		$today = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		foreach ( $o['special'] as $sp ) {
			if ( $sp['date'] < $today ) {
				continue;
			}
			$spec = array(
				'@type'        => 'OpeningHoursSpecification',
				'validFrom'    => $sp['date'],
				'validThrough' => $sp['date'],
				'opens'        => 'open' === $sp['mode'] ? $sp['open'] : '00:00',
				'closes'       => 'open' === $sp['mode'] ? $sp['close'] : '00:00',
			);
			$this->put( $spec, 'name', $sp['label'] );
			$specs[] = $spec;
		}

		return $specs;
	}

	/**
	 * @param array<string,mixed> $node
	 * @param mixed               $value
	 */
	private function put( array &$node, string $key, $value ): void {
		if ( is_string( $value ) && '' !== $value ) {
			$node[ $key ] = $value;
		}
	}
}
