<?php
/**
 * Writes a short plain-text excerpt for a post. The author reviews it before
 * it is applied; nothing is saved here.
 *
 * @package Scvx\AI\Generators
 */

namespace Scvx\AI\Generators;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExcerptGenerator extends AbstractGenerator {

	private const MAX_CHARS = 200;

	/**
	 * @return string|\WP_Error
	 */
	public function generate_for_post( int $post_id, string $editor_content = '' ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'scvx_not_found', __( 'Post not found.', 'scanvexa-seo' ) );
		}

		$context         = $this->build_post_context( $post );
		$context['body'] = $this->plain_text( $post, $editor_content );

		$result = $this->run( 'excerpt_generation', $this->prompts->for_excerpt( $context ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$excerpt = $this->clean_text( $result->content );
		if ( '' === $excerpt ) {
			return new \WP_Error( 'scvx_empty_ai_response', __( 'The AI returned an empty excerpt. Please try again.', 'scanvexa-seo' ) );
		}

		return function_exists( 'mb_substr' ) ? mb_substr( $excerpt, 0, self::MAX_CHARS ) : substr( $excerpt, 0, self::MAX_CHARS );
	}
}
