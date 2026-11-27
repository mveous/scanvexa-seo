<?php
/**
 * Finds spelling and grammar fixes as exact find/replace pairs. Each pair is
 * verified against the real text before it is returned, so the editor can
 * only ever offer a change that really matches. Nothing is written here.
 *
 * @package Scvx\AI\Generators
 */

namespace Scvx\AI\Generators;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GrammarChecker extends AbstractGenerator {

	private const MAX_FIXES = 8;
	private const MAX_LEN   = 240;

	/**
	 * @return array<int,array{find:string,replace:string}>|\WP_Error
	 */
	public function check_post( int $post_id, string $editor_content = '' ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'scvx_not_found', __( 'Post not found.', 'scanvexa-seo' ) );
		}

		$text = $this->plain_text( $post, $editor_content );
		if ( '' === $text ) {
			return new \WP_Error( 'scvx_no_content', __( 'There is no text to check yet.', 'scanvexa-seo' ) );
		}

		$context = array( 'body' => $text );
		$result  = $this->run( 'grammar_check', $this->prompts->for_grammar( $context ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$json = $result->json();
		if ( null === $json || ! isset( $json['fixes'] ) || ! is_array( $json['fixes'] ) ) {
			return new \WP_Error( 'scvx_invalid_ai_response', __( 'The AI response could not be read as a list of fixes.', 'scanvexa-seo' ) );
		}

		$fixes = array();
		$seen  = array();

		foreach ( $json['fixes'] as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['find'], $entry['replace'] ) || ! is_string( $entry['find'] ) || ! is_string( $entry['replace'] ) ) {
				continue;
			}

			$find    = trim( wp_strip_all_tags( $entry['find'] ) );
			$replace = trim( wp_strip_all_tags( $entry['replace'] ) );

			// Reject empty, unchanged, oversized, duplicate or invented ("find" not in the text) pairs.
			if ( '' === $find || $find === $replace || strlen( $find ) > self::MAX_LEN || strlen( $replace ) > self::MAX_LEN || isset( $seen[ $find ] ) ) {
				continue;
			}
			if ( false === strpos( $text, $find ) ) {
				continue;
			}

			$seen[ $find ] = true;
			$fixes[]       = array(
				'find'    => $find,
				'replace' => $replace,
			);

			if ( count( $fixes ) >= self::MAX_FIXES ) {
				break;
			}
		}

		return $fixes;
	}
}
