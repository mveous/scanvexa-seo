<?php
/**
 * Optional public REST endpoints (Site features): per-URL SEO metadata for
 * headless sites, and the schema graph for a URL. Both are off by default,
 * read-only, and only ever return data for published, public content.
 *
 * @package Scvx\Features
 */

namespace Scvx\Features;

use Scvx\Admin\Settings;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PublicEndpoints implements Registrable {

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		$args = array(
			'url' => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
		);

		if ( Settings::feature( 'rest_endpoint' ) ) {
			register_rest_route(
				'scvx/v1',
				'/head',
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'head' ),
					'permission_callback' => '__return_true',
					'args'                => $args,
				)
			);
		}

		if ( Settings::feature( 'schema_endpoint' ) ) {
			register_rest_route(
				'scvx/v1',
				'/schema-graph',
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'schema' ),
					'permission_callback' => '__return_true',
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * Published, public post for a URL on this site, or null.
	 */
	private function post_for( string $url ): ?\WP_Post {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host || ! hash_equals( (string) wp_parse_url( home_url(), PHP_URL_HOST ), (string) $host ) ) {
			return null;
		}
		$id   = url_to_postid( $url );
		$post = $id ? get_post( $id ) : null;

		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_type_viewable( $post->post_type ) ) {
			return null;
		}

		return $post;
	}

	public function head( \WP_REST_Request $request ) {
		$post = $this->post_for( (string) $request['url'] );
		if ( ! $post ) {
			return new \WP_Error( 'scvx_not_found', __( 'No public content found for this URL.', 'scanvexa-seo' ), array( 'status' => 404 ) );
		}

		$repo = Plugin::instance()->get( 'seo.meta_repository' );
		$data = $repo->get_all( $post->ID );

		return array(
			'url'         => get_permalink( $post ),
			'title'       => '' !== (string) $data['title'] ? (string) $data['title'] : get_the_title( $post ),
			'description' => (string) $data['description'],
			'canonical'   => '' !== (string) $data['canonical'] ? (string) $data['canonical'] : get_permalink( $post ),
			'robots'      => array(
				'noindex'   => (bool) $data['robots_noindex'],
				'nofollow'  => (bool) $data['robots_nofollow'],
				'noarchive' => (bool) $data['robots_noarchive'],
			),
			'og'          => array(
				'title'       => '' !== (string) $data['og_title'] ? (string) $data['og_title'] : get_the_title( $post ),
				'description' => (string) $data['og_description'],
				'image'       => (string) $data['og_image'],
			),
			'twitter'     => array(
				'title'       => (string) $data['twitter_title'],
				'description' => (string) $data['twitter_description'],
				'image'       => (string) $data['twitter_image'],
			),
		);
	}

	public function schema( \WP_REST_Request $request ) {
		$post = $this->post_for( (string) $request['url'] );
		if ( ! $post ) {
			return new \WP_Error( 'scvx_not_found', __( 'No public content found for this URL.', 'scanvexa-seo' ), array( 'status' => 404 ) );
		}

		$generator = Plugin::instance()->get( 'schema.generator' );

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $generator ? $generator->preview( $post->ID ) : array(),
		);
	}
}
