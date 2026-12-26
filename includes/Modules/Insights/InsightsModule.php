<?php
/**
 * Insights module: link counter, reading time, prominent words and the
 * optional inclusive-language check for the block editor. Local analysis only.
 *
 * @package Scvx\Modules\Insights
 */

namespace Scvx\Modules\Insights;

use Scvx\Admin\Settings;
use Scvx\Content\Text;
use Scvx\Core\Registrable;
use Scvx\Modules\Readability\ReadabilityModule;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class InsightsModule extends AbstractController implements Registrable {

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/insights',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'analyze' ),
				'permission_callback' => $this->permission( 'edit_seo_meta' ),
				'args'                => array(
					'post_id' => array( 'required' => true, 'sanitize_callback' => 'absint' ),
					'content' => array( 'required' => false, 'type' => 'string' ),
				),
			)
		);
	}

	public function analyze( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id = (int) $request->get_param( 'post_id' );
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->error( new \WP_Error( 'forbidden', __( 'You cannot edit this content.', 'scanvexa-seo' ) ), 403 );
		}

		$content = $request->get_param( 'content' );
		$content = is_string( $content ) ? $content : (string) $post->post_content;
		$html    = ReadabilityModule::render_content( mb_substr( $content, 0, InsightsAnalyzer::MAX_CHARS, 'UTF-8' ) );
		$text    = InsightsAnalyzer::plain_text( $html );
		$words   = Text::count_words( $text );

		$links             = InsightsAnalyzer::count_links( $html, (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$links['incoming'] = Settings::feature( 'link_counter' ) ? $this->incoming_links( $post ) : null;

		return $this->success(
			array(
				'words'           => $words,
				'reading_minutes' => InsightsAnalyzer::reading_minutes( $words ),
				'prominent'       => InsightsAnalyzer::prominent_words( $text ),
				'links'           => $links,
				'inclusive'       => Settings::feature( 'inclusive_language' ) ? InsightsAnalyzer::inclusive_language( $text ) : null,
			)
		);
	}

	/**
	 * Published posts whose content links to this one (approximate: a text match on the address).
	 */
	private function incoming_links( \WP_Post $post ): ?int {
		global $wpdb;

		$link = get_permalink( $post );
		$path = $link ? (string) wp_parse_url( $link, PHP_URL_PATH ) : '';
		// Plain permalinks (?p=1) have no distinguishing path: a count would be meaningless.
		if ( ! $link || false !== strpos( $link, '?' ) || strlen( trim( $path, '/' ) ) < 1 ) {
			return null;
		}

		$types = (array) get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		if ( empty( $types ) ) {
			return 0;
		}

		$in      = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$full    = '%href="' . $wpdb->esc_like( $link ) . '%';
		$partial = '%href="' . $wpdb->esc_like( $path ) . '"%';
		$sql     = "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND ID <> %d AND post_type IN ($in) AND ( post_content LIKE %s OR post_content LIKE %s )"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$args    = array_merge( array( $post->ID ), array_values( $types ), array( $full, $partial ) );

		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
