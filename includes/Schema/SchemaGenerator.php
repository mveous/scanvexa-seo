<?php
/**
 * Basic schema.org JSON-LD output: WebPage, Article/BlogPosting,
 * Organization, WebSite and BreadcrumbList for posts and pages, and the
 * same site nodes with a CollectionPage for the homepage and archives.
 * Advanced types (Product, Event, Recipe, FAQ, HowTo, LocalBusiness, …)
 * can be added via the `scvx/schema_graph` filter below.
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
use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\SEO\Breadcrumbs\BreadcrumbsGenerator;
use Scvx\SEO\Metadata\MetaRepository;
use Scvx\SEO\Templates\SearchAppearance;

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

		$post_id = is_singular() ? (int) get_queried_object_id() : 0;
		if ( is_singular() && ! $post_id ) {
			return;
		}

		$graph = $post_id ? $this->build_graph_for_post( $post_id ) : $this->build_archive_graph();
		if ( empty( $graph ) ) {
			return;
		}

		// JSON_HEX_TAG writes "<" and ">" as \u003C and \u003E: no text can close
		// the script element or open an HTML comment inside it.
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
		);

		if ( false === $json ) {
			return;
		}

		printf(
			"<script type=\"application/ld+json\">%s</script>\n",
			$json // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with every "<" and ">" escaped above; esc_html() would corrupt it.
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
		$post = $post_id ? get_post( $post_id ) : null; // get_post( 0 ) would return whatever post is current.
		if ( ! $post ) {
			return array();
		}

		$settings = get_option( Settings::OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();
		$url      = (string) get_permalink( $post );

		$graph = array(
			$this->organization_node( $settings ),
			$this->website_node( $settings ),
			array(
				'@type'      => 'WebPage',
				'@id'        => $url . '#webpage',
				'url'        => $url,
				'name'       => Text::plain( get_the_title( $post ) ),
				'isPartOf'   => array( '@id' => home_url( '/#website' ) ),
				'inLanguage' => get_bloginfo( 'language' ),
			),
		);

		$article = $this->article_node( $post, $settings, $url );
		if ( null !== $article ) {
			$graph[] = $article;
		}

		/** @var BreadcrumbsGenerator|null $breadcrumbs */
		$breadcrumbs = Plugin::instance()->get( 'seo.breadcrumbs' );
		if ( $breadcrumbs ) {
			$is_current = is_singular() && (int) get_queried_object_id() === $post_id;
			$list       = BreadcrumbsGenerator::schema( $is_current ? $breadcrumbs->get_trail() : $breadcrumbs->trail_for_post( $post ), $url );
			if ( null !== $list ) {
				$graph[] = $list;
			}
		}

		return $graph;
	}

	/**
	 * Homepage with the latest posts, the posts page, and every kind of archive.
	 * Search results and missing pages have no structured data.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function build_archive_graph(): array {
		$appearance = new SearchAppearance();
		$ctx        = $appearance->context();
		$url        = $appearance->url_for_current();
		if ( null === $ctx || '' === $url ) {
			return array();
		}

		$settings  = get_option( Settings::OPTION, array() );
		$settings  = is_array( $settings ) ? $settings : array();
		$name      = $appearance->variables( $ctx )['title'];
		$is_author = 'author' === $ctx['kind'];
		$page      = array(
			'@type'      => $is_author ? 'ProfilePage' : 'CollectionPage',
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => $name,
			'isPartOf'   => array( '@id' => home_url( '/#website' ) ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( $is_author ) {
			$page['mainEntity'] = array(
				'@type' => 'Person',
				'name'  => $name,
			);
		}

		$graph = array( $this->organization_node( $settings ), $this->website_node( $settings ), $page );

		/** @var BreadcrumbsGenerator|null $breadcrumbs */
		$breadcrumbs = Plugin::instance()->get( 'seo.breadcrumbs' );
		$list        = $breadcrumbs ? BreadcrumbsGenerator::schema( $breadcrumbs->get_trail(), $url ) : null;
		if ( null !== $list ) {
			$graph[] = $list;
		}

		/**
		 * Filters the schema @graph of the homepage and archives (pages without a post of their own).
		 *
		 * @param array<int,array<string,mixed>> $graph
		 * @param array{kind:string,key:string}  $ctx   What kind of page it is.
		 */
		return (array) apply_filters( 'scvx/archive_schema_graph', $graph, $ctx );
	}

	/**
	 * Who is behind the site.
	 *
	 * @param array<string,mixed> $settings
	 *
	 * @return array<string,mixed>
	 */
	private function organization_node( array $settings ): array {
		$schema       = is_array( $settings['schema'] ?? null ) ? $settings['schema'] : array();
		$name         = trim( (string) ( $schema['organization_name'] ?? '' ) );
		$is_person    = 'person' === ( $schema['represents'] ?? 'organization' );
		$organization = array(
			'@type' => $is_person ? 'Person' : ( $schema['organization_type'] ?? 'Organization' ),
			'@id'   => home_url( '/#organization' ),
			'name'  => Text::plain( '' !== $name ? $name : get_bloginfo( 'name' ) ),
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
				$organization['name'] = Text::plain( $user->display_name );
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

		return $organization;
	}

	/**
	 * @param array<string,mixed> $settings
	 *
	 * @return array<string,mixed>
	 */
	private function website_node( array $settings ): array {
		$website = array(
			'@type'      => 'WebSite',
			'@id'        => home_url( '/#website' ),
			'url'        => home_url( '/' ),
			'name'       => Text::plain( get_bloginfo( 'name' ) ),
			'inLanguage' => get_bloginfo( 'language' ),
			'publisher'  => array( '@id' => home_url( '/#organization' ) ),
		);
		if ( ! empty( $settings['seo']['alt_site_name'] ) ) {
			$website['alternateName'] = (string) $settings['seo']['alt_site_name'];
		}

		return $website;
	}

	/**
	 * Article details: for blog posts by default, for any other content only when
	 * its owner chose an article type in Settings or Quick Edit.
	 *
	 * @param array<string,mixed> $settings
	 *
	 * @return array<string,mixed>|null
	 */
	private function article_node( \WP_Post $post, array $settings, string $url ): ?array {
		// Quick Edit saves a per-post choice. Empty or unknown values inherit the post type setting.
		$override = (string) $this->repository->get( $post->ID, 'schema_type' );
		$type     = self::ARTICLE_TYPES[ $override ] ?? (string) ( $settings['features']['article_types'][ $post->post_type ] ?? '' );
		if ( '' === $type && 'post' === $post->post_type ) {
			$type = 'BlogPosting';
		}
		if ( '' === $type || 'None' === $type ) {
			return null;
		}

		$article = array(
			'@type'            => $type,
			'@id'              => $url . '#article',
			'headline'         => Text::plain( get_the_title( $post ) ),
			'description'      => Text::summary( $post ),
			'datePublished'    => get_post_time( 'c', true, $post ),
			'dateModified'     => get_post_modified_time( 'c', true, $post ),
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'author'           => array(
				'@type' => 'Person',
				'name'  => Text::plain( get_the_author_meta( 'display_name', $post->post_author ) ),
			),
			'publisher'        => array( '@id' => home_url( '/#organization' ) ),
		);
		if ( '' === $article['description'] ) {
			unset( $article['description'] );
		}

		$thumbnail_id = get_post_thumbnail_id( $post );
		$image        = $thumbnail_id ? wp_get_attachment_image_src( $thumbnail_id, 'large' ) : false;
		if ( $image ) {
			$article['image'] = array(
				'@type'  => 'ImageObject',
				'url'    => $image[0],
				'width'  => $image[1],
				'height' => $image[2],
			);
		}

		return $article;
	}
}
