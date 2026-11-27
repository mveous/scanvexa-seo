<?php
/**
 * Front-end SEO hooks for a WooCommerce store: product schema, titles and
 * descriptions from templates, robots rules, Open Graph product tags,
 * sitemap exclusions and breadcrumbs. Only ever constructed when WooCommerce
 * is active.
 *
 * @package Scvx\Modules\WooCommerce
 */

namespace Scvx\Modules\WooCommerce;

use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Core\Plugin;
use Scvx\SEO\Templates\SearchAppearance;
use Scvx\SEO\Templates\Variables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreSeo {

	public const EXCLUDE_META = '_scvx_wc_exclude_sitemap';

	/** @var array<string,mixed> */
	private array $o;

	private ?SeoPluginDetector $detector = null;

	private bool $buffering = false;

	/** @var array<string,string> Pending head rewrites. */
	private array $pending = array();

	private bool $in_sitemap_query = false;

	public function __construct() {
		$this->o = Options::get();
	}

	public function register(): void {
		/** @var SeoPluginDetector|null $detector */
		$detector       = Plugin::instance()->get( 'compat.seo_plugins' );
		$this->detector = $detector instanceof SeoPluginDetector ? $detector : null;

		if ( ! empty( $this->o['schema_enabled'] ) && $this->controls( 'schema' ) ) {
			add_filter( 'scvx/schema_graph', array( $this, 'filter_schema_graph' ), 20, 2 );
			if ( ! empty( $this->o['replace_woo_schema'] ) ) {
				add_filter( 'woocommerce_structured_data_product', '__return_empty_array', 99 );
			}
		}

		add_filter( 'pre_get_document_title', array( $this, 'filter_title' ), 20 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 20 );
		add_action( 'wp_head', array( $this, 'buffer_start' ), 0 );
		add_action( 'wp_head', array( $this, 'buffer_end' ), 9 );
		add_filter( 'scvx/breadcrumbs_trail', array( $this, 'filter_trail' ), 20 );
		add_action( 'pre_get_posts', array( $this, 'filter_sitemap_query' ) );
	}

	private function controls( string $area ): bool {
		return null === $this->detector || $this->detector->controls( $area );
	}

	/* ---------------------------------------------------------------- Schema */

	/**
	 * @param mixed $graph
	 * @param mixed $post_id
	 * @return mixed
	 */
	public function filter_schema_graph( $graph, $post_id ) {
		if ( ! is_array( $graph ) || 'product' !== get_post_type( (int) $post_id ) ) {
			return $graph;
		}

		foreach ( $graph as $node ) {
			if ( is_array( $node ) && 'Product' === ( $node['@type'] ?? '' ) ) {
				return $graph; // An override already supplies a Product.
			}
		}

		$product = wc_get_product( (int) $post_id );
		if ( ! $product ) {
			return $graph;
		}

		$node = ProductSchemaBuilder::build( ProductData::schema_data( $product, ! empty( $this->o['reviews_in_schema'] ) ) );
		if ( empty( $node['name'] ) ) {
			return $graph;
		}
		$url = (string) get_permalink( (int) $post_id );

		$out = array();
		foreach ( $graph as $item ) {
			// A product is not an article.
			if ( is_array( $item ) && in_array( $item['@type'] ?? '', array( 'Article', 'BlogPosting' ), true ) && ( $url . '#article' ) === ( $item['@id'] ?? '' ) ) {
				continue;
			}
			if ( is_array( $item ) && 'WebPage' === ( $item['@type'] ?? '' ) && ( $url . '#webpage' ) === ( $item['@id'] ?? '' ) ) {
				$item['@type']      = array( 'WebPage', 'ItemPage' );
				$item['mainEntity'] = array( '@id' => $node['@id'] );
			}
			$out[] = $item;
		}
		$out[] = $node;

		return $out;
	}

	/* --------------------------------------------------------- Title / robots */

	/**
	 * @param mixed $title
	 * @return mixed
	 */
	public function filter_title( $title ) {
		if ( ! $this->controls( 'titles' ) || $this->has_custom( 'title' ) ) {
			return $title;
		}

		$resolved = $this->render_template( 'title' );

		return '' === $resolved ? $title : esc_html( wp_strip_all_tags( $resolved ) );
	}

	/**
	 * @param mixed $robots
	 * @return mixed
	 */
	public function filter_robots( $robots ) {
		if ( ! is_array( $robots ) || ! $this->controls( 'meta' ) ) {
			return $robots;
		}

		$noindex = false;

		if ( ! empty( $this->o['noindex_utility'] ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			$noindex = true;
		}
		if ( ! empty( $this->o['noindex_tags'] ) && is_product_tag() ) {
			$noindex = true;
		}
		if ( 'noindex' === $this->o['stock_policy'] && is_singular( 'product' ) ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product && 'outofstock' === $product->get_stock_status() ) {
				$noindex = true;
			}
		}

		if ( $noindex ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
		}

		return $robots;
	}

	/* ------------------------------------------- Meta description and OpenGraph */

	/**
	 * Which store template applies to the current request: product, category or shop.
	 */
	private function template_prefix(): string {
		if ( is_singular( 'product' ) ) {
			return 'product';
		}
		if ( is_product_category() ) {
			return 'category';
		}
		if ( is_shop() ) {
			return 'shop';
		}

		return '';
	}

	private function has_custom( string $field ): bool {
		if ( ! is_singular( 'product' ) ) {
			return false;
		}

		return '' !== (string) get_post_meta( get_queried_object_id(), '_scvx_' . $field, true );
	}

	/**
	 * @param string $field title|description
	 */
	private function render_template( string $field ): string {
		$prefix = $this->template_prefix();
		if ( '' === $prefix ) {
			return '';
		}

		$template = (string) ( $this->o[ $prefix . '_' . $field ] ?? '' );
		if ( '' === $template ) {
			return '';
		}

		$vars = array();
		if ( 'product' === $prefix ) {
			$product = wc_get_product( get_queried_object_id() );
			$vars    = $product ? ProductData::variables( $product ) : array();
		} elseif ( 'category' === $prefix ) {
			$vars = array( 'currency' => (string) get_woocommerce_currency() );
		}

		$template   = TemplateRenderer::replace( $template, $vars );
		$appearance = new SearchAppearance();
		$ctx        = $appearance->context();

		return null === $ctx ? '' : Variables::replace( $template, $appearance->variables( $ctx ) );
	}

	public function buffer_start(): void {
		$this->pending = array();

		if ( ! $this->controls( 'meta' ) || '' === $this->template_prefix() ) {
			return;
		}

		if ( ! $this->has_custom( 'description' ) ) {
			$desc = trim( wp_strip_all_tags( $this->render_template( 'description' ) ) );
			if ( '' !== $desc ) {
				$this->pending['description'] = $desc;
			}
		}

		if ( ! empty( $this->o['og_enabled'] ) && is_singular( 'product' ) && $this->controls( 'opengraph' ) ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				$tags  = '';
				$price = (string) $product->get_price();
				if ( '' !== $price && is_numeric( $price ) ) {
					$tags .= $this->meta_tag( 'product:price:amount', number_format( (float) wc_get_price_to_display( $product ), 2, '.', '' ) );
					$tags .= $this->meta_tag( 'product:price:currency', (string) get_woocommerce_currency() );
				}
				$stock = array(
					'instock'     => 'instock',
					'outofstock'  => 'out of stock',
					'onbackorder' => 'backorder',
				);
				$tags .= $this->meta_tag( 'og:availability', $stock[ (string) $product->get_stock_status() ] ?? 'instock' );

				$this->pending['og'] = $tags;
			}
		}

		if ( $this->pending ) {
			$this->buffering = ob_start();
		}
	}

	public function buffer_end(): void {
		if ( ! $this->buffering ) {
			return;
		}
		$this->buffering = false;

		$html = ob_get_clean();
		$html = false === $html ? '' : $html;

		if ( isset( $this->pending['description'] ) ) {
			$tag      = '<meta name="description" content="' . esc_attr( $this->pending['description'] ) . "\" />\n";
			$replaced = preg_replace( '#<meta name="description" content="[^"]*"\s*/?>\s*#i', $tag, $html, 1, $count );
			$html     = ( null !== $replaced && $count > 0 ) ? $replaced : $html . $tag;
		}

		if ( isset( $this->pending['og'] ) ) {
			$html = preg_replace( '#(<meta property="og:type" content=")website(")#i', '$1product$2', $html, 1 ) ?? $html;
			$html .= $this->pending['og'];
		}

		$this->pending = array();
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- head markup already escaped by its producers.
	}

	private function meta_tag( string $property, string $value ): string {
		return '' === $value ? '' : sprintf( "<meta property=\"%s\" content=\"%s\" />\n", esc_attr( $property ), esc_attr( $value ) );
	}

	/* ------------------------------------------------------------ Breadcrumbs */

	/**
	 * @param mixed $trail
	 * @return mixed
	 */
	public function filter_trail( $trail ) {
		if ( ! is_array( $trail ) || ! $trail ) {
			return $trail;
		}

		$current = null;
		$terms   = array();

		if ( is_singular( 'product' ) ) {
			$post = get_queried_object();
			$cats = $post instanceof \WP_Post ? get_the_terms( $post->ID, 'product_cat' ) : false;
			if ( is_array( $cats ) && $cats ) {
				$terms = $this->term_chain( $cats );
			}
			$current = end( $trail );
		} elseif ( is_product_category() || is_product_tag() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$terms = is_product_category() ? $this->term_chain( array( $term ), true ) : array();
				if ( is_product_tag() ) {
					$current = array(
						'label' => $term->name,
						'url'   => '',
					);
				} else {
					$current = array_pop( $terms );
					$current = array(
						'label' => $current['label'] ?? $term->name,
						'url'   => '',
					);
				}
			}
		} elseif ( is_shop() ) {
			$current = array(
				'label' => (string) ( $this->shop_crumb()['label'] ?? end( $trail )['label'] ),
				'url'   => '',
			);
		}

		if ( ! is_array( $current ) ) {
			return $trail;
		}

		return self::compose( $trail[0], is_shop() ? null : $this->shop_crumb(), $terms, $current );
	}

	/**
	 * Pure trail assembly: home > shop > category chain > current.
	 *
	 * @param array{label:string,url:string}                     $home
	 * @param array{label:string,url:string}|null                 $shop
	 * @param array<int,array{label:string,url:string}>           $terms
	 * @param array{label:string,url:string}                      $current
	 * @return array<int,array{label:string,url:string}>
	 */
	public static function compose( array $home, ?array $shop, array $terms, array $current ): array {
		$trail = array( $home );
		if ( $shop ) {
			$trail[] = $shop;
		}
		foreach ( $terms as $t ) {
			$trail[] = $t;
		}
		$trail[] = $current;

		return $trail;
	}

	/**
	 * @return array{label:string,url:string}|null
	 */
	private function shop_crumb(): ?array {
		$id = (int) wc_get_page_id( 'shop' );
		if ( $id < 1 || 'publish' !== get_post_status( $id ) ) {
			return null;
		}

		return array(
			'label' => wp_strip_all_tags( (string) get_the_title( $id ) ),
			'url'   => (string) get_permalink( $id ),
		);
	}

	/**
	 * Ancestors-first chain for the deepest assigned category.
	 *
	 * @param \WP_Term[] $terms
	 * @return array<int,array{label:string,url:string}>
	 */
	private function term_chain( array $terms, bool $given_is_leaf = false ): array {
		$leaf = reset( $terms );
		if ( ! $given_is_leaf ) {
			$best = -1;
			foreach ( $terms as $term ) {
				$depth = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
				if ( $depth > $best ) {
					$best = $depth;
					$leaf = $term;
				}
			}
		}

		$chain = array();
		$ids   = array_reverse( get_ancestors( $leaf->term_id, 'product_cat', 'taxonomy' ) );
		$ids[] = $leaf->term_id;
		foreach ( $ids as $term_id ) {
			$t    = get_term( (int) $term_id, 'product_cat' );
			$link = $t instanceof \WP_Term ? get_term_link( $t ) : null;
			if ( $t instanceof \WP_Term && ! is_wp_error( $link ) ) {
				$chain[] = array(
					'label' => wp_strip_all_tags( $t->name ),
					'url'   => (string) $link,
				);
			}
		}

		return $chain;
	}

	/* ---------------------------------------------------------------- Sitemap */

	/**
	 * While the product or page sitemap is being built, drop the products and
	 * store pages the site owner wants kept out of search.
	 *
	 * @param \WP_Query $query
	 */
	public function filter_sitemap_query( $query ): void {
		global $wp_query;

		if ( $this->in_sitemap_query || ! $query instanceof \WP_Query || $query->is_main_query() ) {
			return;
		}
		if ( ! $wp_query instanceof \WP_Query || '' === (string) $wp_query->get( 'scvx_sitemap' ) ) {
			return;
		}

		$post_type = $query->get( 'post_type' );
		if ( 'product' !== $post_type && 'page' !== $post_type ) {
			return;
		}

		$exclude = 'product' === $post_type ? $this->excluded_product_ids() : $this->utility_page_ids();
		if ( $exclude ) {
			$query->set( 'post__not_in', array_values( array_unique( array_merge( (array) $query->get( 'post__not_in' ), $exclude ) ) ) );
		}
	}

	/**
	 * @return int[]
	 */
	private function utility_page_ids(): array {
		if ( empty( $this->o['noindex_utility'] ) ) {
			return array();
		}

		$ids = array();
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$id = (int) wc_get_page_id( $page );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * @return int[]
	 */
	private function excluded_product_ids(): array {
		$this->in_sitemap_query = true;

		$base = array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'fields'           => 'ids',
			'posts_per_page'   => 2000,
			'no_found_rows'    => true,
			'suppress_filters' => true,
		);

		$sets = array(
			array( 'meta_key' => self::EXCLUDE_META, 'meta_value' => '1' ), // phpcs:ignore WordPress.DB.SlowDBQuery
		);

		if ( in_array( $this->o['stock_policy'], array( 'noindex', 'sitemap' ), true ) ) {
			$sets[] = array( 'meta_key' => '_stock_status', 'meta_value' => 'outofstock' ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}

		if ( ! empty( $this->o['sitemap_hide_catalog_hidden'] ) ) {
			$sets[] = array(
				'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy' => 'product_visibility',
						'field'    => 'name',
						'terms'    => array( 'exclude-from-catalog', 'exclude-from-search' ),
						'operator' => 'AND',
					),
				),
			);
		}

		$ids = array();
		foreach ( $sets as $args ) {
			$found = get_posts( $base + $args );
			$ids   = array_merge( $ids, array_map( 'intval', (array) $found ) );
		}

		$this->in_sitemap_query = false;

		return array_values( array_unique( $ids ) );
	}
}
