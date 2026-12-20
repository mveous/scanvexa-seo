<?php
/**
 * Basic schema.org JSON-LD output: WebPage, Article/BlogPosting,
 * Organization, and BreadcrumbList. Advanced types (Product, Event,
 * Recipe, FAQ, HowTo, LocalBusiness, …) can be added via the
 * `scvx/schema_graph` filter below.
 *
 * A per-post AI-generated override (`_scvx_schema_json`) is honored
 * verbatim when present — it was already validated as well-formed JSON
 * at write time by MetaRepository — otherwise a safe default graph is
 * built from known, trusted post data only.
 *
 * @package Scvx\Schema
 */

namespace Scvx\Schema;

use Scvx\Admin\Settings;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\SEO\Breadcrumbs\BreadcrumbsGenerator;
use Scvx\SEO\Metadata\MetaRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SchemaGenerator implements Registrable {
	public const ARTICLE_TYPES = array(
		'article'     => 'Article',
		'blogposting' => 'BlogPosting',
		'newsarticle' => 'NewsArticle',
		'techarticle' => 'TechArticle',
		'none'        => 'None',
	);


	private MetaRepository $repository;

	private ?SeoPluginDetector $detector = null;

	public function __construct( MetaRepository $repository ) {
		$this->repository = $repository;
	}

	public function register(): void {
		/** @var SeoPluginDetector|null $detector */
		$this->detector = Plugin::instance()->get( 'compat.seo_plugins' );

		add_action( 'wp_head', array( $this, 'output' ), 5 );
	}

	public function output(): void {
		if ( null !== $this->detector && ! $this->detector->controls( 'schema' ) ) {
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return;
		}

		$graph = $this->build_graph_for_post( $post_id );
		if ( empty( $graph ) ) {
			return;
		}

		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		if ( false === $json ) {
			return;
		}

		// wp_json_encode already produces safe JSON; script tag content is
		// additionally hardened against premature </script> closure,
		// case-insensitively (a JSON string value could contain "</SCRIPT>").
		printf(
			"<script type=\"application/ld+json\">%s</script>\n",
			preg_replace( '#</#i', '<\\/', $json ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode() output for a JSON-LD script tag; esc_html() would corrupt the JSON.
		);
	}

	/**
	 * Public preview of the schema graph that would be output for a post
	 * right now — used by the editor sidebar and the REST schema endpoint.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function preview( int $post_id ): array {
		return $this->build_graph_for_post( $post_id );
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function build_graph_for_post( int $post_id ): array {
		$graph    = null;
		$override = (string) $this->repository->get( $post_id, 'schema_json' );

		if ( '' !== $override ) {
			$decoded = json_decode( $override, true );
			if ( is_array( $decoded ) ) {
				$graph = $this->normalize_graph( $decoded );
			}
		}

		if ( null === $graph ) {
			$graph = $this->build_default_graph( $post_id );
		}

		/**
		 * Filters the schema @graph before output — for the default graph and
		 * for a per-post override alike. Third-party extensions use this to
		 * inject advanced schema types (Product, Event, LocalBusiness…).
		 *
		 * @param array<int,array<string,mixed>> $graph
		 * @param int                             $post_id
		 */
		return (array) apply_filters( 'scvx/schema_graph', $graph, $post_id );
	}

	/**
	 * Accept either a single node or an already-built @graph array.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function normalize_graph( array $decoded ): array {
		if ( isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
			return $decoded['@graph'];
		}

		if ( isset( $decoded['@type'] ) ) {
			return array( $decoded );
		}

		return array_values( $decoded );
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function build_default_graph( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}

		$settings = get_option( Settings::OPTION, array() );
		$schema   = $settings['schema'] ?? array();
		$url      = (string) get_permalink( $post );

		$is_person    = 'person' === ( $schema['represents'] ?? 'organization' );
		$organization = array(
			'@type' => $is_person ? 'Person' : ( $schema['organization_type'] ?? 'Organization' ),
			'@id'   => home_url( '/#organization' ),
			'name'  => $schema['organization_name'] ?? get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		);
		if ( ! empty( $schema['organization_logo'] ) ) {
			$organization['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => esc_url_raw( $schema['organization_logo'] ),
			);
		}

		if ( $is_person ) {
			$user = ! empty( $schema['person_user'] ) ? get_userdata( (int) $schema['person_user'] ) : false;
			if ( $user ) {
				$organization['name'] = $user->display_name;
			}
			if ( ! empty( $schema['person_image'] ) ) {
				$organization['image'] = array( '@type' => 'ImageObject', 'url' => esc_url_raw( $schema['person_image'] ) );
			}
			unset( $organization['logo'] );
		}
		if ( ! empty( $schema['alt_name'] ) ) {
			$organization['alternateName'] = (string) $schema['alt_name'];
		}
		if ( ! empty( $schema['description'] ) ) {
			$organization['description'] = (string) $schema['description'];
		}
		if ( ! $is_person ) {
			$map = array( 'email' => 'email', 'phone' => 'telephone', 'legal_name' => 'legalName', 'founding_date' => 'foundingDate', 'vat_id' => 'vatID', 'tax_id' => 'taxID', 'iso6523' => 'iso6523Code', 'duns' => 'duns', 'lei_code' => 'leiCode', 'naics' => 'naics' );
			foreach ( $map as $key => $property ) {
				if ( ! empty( $schema[ $key ] ) ) {
					$organization[ $property ] = (string) $schema[ $key ];
				}
			}
			if ( ! empty( $schema['employees'] ) ) {
				$organization['numberOfEmployees'] = array( '@type' => 'QuantitativeValue', 'value' => (string) $schema['employees'] );
			}
		}

		$social = is_array( $settings['social'] ?? null ) ? $settings['social'] : array();
		$same   = array();
		foreach ( array( 'facebook_url', 'instagram_url', 'linkedin_url', 'youtube_url', 'pinterest_url', 'mastodon_url' ) as $profile ) {
			if ( ! empty( $social[ $profile ] ) ) {
				$same[] = esc_url_raw( (string) $social[ $profile ] );
			}
		}
		if ( ! empty( $social['twitter_username'] ) ) {
			$same[] = 'https://x.com/' . rawurlencode( ltrim( (string) $social['twitter_username'], '@' ) );
		}
		if ( ! empty( $same ) ) {
			$organization['sameAs'] = array_values( array_unique( array_filter( $same ) ) );
		}

		$website = array(
			'@type'      => 'WebSite',
			'@id'        => home_url( '/#website' ),
			'url'        => home_url( '/' ),
			'name'       => get_bloginfo( 'name' ),
			'inLanguage' => get_bloginfo( 'language' ),
			'publisher'  => array( '@id' => home_url( '/#organization' ) ),
		);
		if ( ! empty( $settings['seo']['alt_site_name'] ) ) {
			$website['alternateName'] = (string) $settings['seo']['alt_site_name'];
		}

		$webpage = array(
			'@type'    => 'WebPage',
			'@id'      => $url . '#webpage',
			'url'      => $url,
			'name'     => get_the_title( $post ),
			'isPartOf' => array( '@id' => home_url( '/#website' ) ),
			'inLanguage' => get_bloginfo( 'language' ),
		);

		$graph = array( $organization, $website, $webpage );

		// Quick Edit saves a per-post choice. Empty or unknown values inherit the post type setting.
		$override       = (string) $this->repository->get( $post_id, 'schema_type' );
		$article_choice = self::ARTICLE_TYPES[ $override ] ?? (string) ( $settings['features']['article_types'][ $post->post_type ] ?? '' );
		if ( 'None' !== $article_choice && ( 'post' === $post->post_type || post_type_supports( $post->post_type, 'excerpt' ) || '' !== $article_choice ) ) {
			$article_type = '' !== $article_choice ? $article_choice : ( 'post' === $post->post_type ? 'BlogPosting' : 'Article' );

			$article = array(
				'@type'         => $article_type,
				'@id'           => $url . '#article',
				'headline'      => wp_strip_all_tags( get_the_title( $post ) ),
				'description'   => wp_trim_words( wp_strip_all_tags( $post->post_excerpt ?: $post->post_content ), 30 ),
				'datePublished' => get_post_time( 'c', true, $post ),
				'dateModified'  => get_post_modified_time( 'c', true, $post ),
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'author'        => array(
					'@type' => 'Person',
					'name'  => get_the_author_meta( 'display_name', $post->post_author ),
				),
				'publisher'     => array( '@id' => home_url( '/#organization' ) ),
			);

			$thumbnail_id = get_post_thumbnail_id( $post );
			if ( $thumbnail_id ) {
				$image = wp_get_attachment_image_src( $thumbnail_id, 'large' );
				if ( $image ) {
					$article['image'] = array(
						'@type'  => 'ImageObject',
						'url'    => $image[0],
						'width'  => $image[1],
						'height' => $image[2],
					);
				}
			}

			$graph[] = $article;
		}

		/** @var BreadcrumbsGenerator|null $breadcrumbs */
		$breadcrumbs = Plugin::instance()->get( 'seo.breadcrumbs' );
		if ( $breadcrumbs ) {
			$trail = $breadcrumbs->get_trail();
			if ( count( $trail ) > 1 ) {
				$items = array();
				foreach ( $trail as $index => $item ) {
					$list_item = array(
						'@type'    => 'ListItem',
						'position' => $index + 1,
						'name'     => $item['label'],
					);
					if ( '' !== $item['url'] ) {
						$list_item['item'] = $item['url'];
					}
					$items[] = $list_item;
				}

				$graph[] = array(
					'@type'           => 'BreadcrumbList',
					'@id'             => $url . '#breadcrumb',
					'itemListElement' => $items,
				);
			}
		}

		return $graph;
	}
}
