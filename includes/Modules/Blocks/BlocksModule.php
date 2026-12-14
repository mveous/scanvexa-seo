<?php
/**
 * FAQ and How-to blocks. Each renders readable HTML plus matching JSON-LD.
 *
 * @package Scvx\Modules\Blocks
 */

namespace Scvx\Modules\Blocks;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BlocksModule implements Registrable {

	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	public function register_blocks(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'scvx-blocks',
			SCVX_URL . 'admin/modules/blocks/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			(string) filemtime( SCVX_DIR . 'admin/modules/blocks/blocks.js' ),
			true
		);

		$items = array( 'type' => 'array', 'default' => array(), 'items' => array( 'type' => 'object' ) );

		register_block_type(
			'scanvexa-seo/faq',
			array(
				'api_version'     => 3,
				'editor_script'   => 'scvx-blocks',
				'attributes'      => array( 'items' => $items ),
				'render_callback' => array( self::class, 'render_faq' ),
			)
		);
		register_block_type(
			'scanvexa-seo/how-to',
			array(
				'api_version'     => 3,
				'editor_script'   => 'scvx-blocks',
				'attributes'      => array(
					'name'  => array( 'type' => 'string', 'default' => '' ),
					'items' => $items,
				),
				'render_callback' => array( self::class, 'render_howto' ),
			)
		);
	}

	/**
	 * Rows that have both a heading and a text.
	 *
	 * @param mixed $items
	 * @return array<int,array{title:string,text:string}>
	 */
	public static function complete_items( $items ): array {
		$out = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			$title = trim( wp_strip_all_tags( (string) ( $item['title'] ?? '' ) ) );
			$text  = trim( (string) ( $item['text'] ?? '' ) );
			if ( '' !== $title && '' !== trim( wp_strip_all_tags( $text ) ) ) {
				$out[] = array( 'title' => $title, 'text' => $text );
			}
		}

		return $out;
	}

	/**
	 * @param array<string,mixed> $attributes
	 */
	public static function render_faq( $attributes ): string {
		$items = self::complete_items( $attributes['items'] ?? array() );
		if ( ! $items ) {
			return '';
		}

		$html     = '<div class="scvx-faq">';
		$entities = array();
		foreach ( $items as $item ) {
			$html      .= '<div class="scvx-faq__item"><h3>' . esc_html( $item['title'] ) . '</h3><div>' . wpautop( wp_kses_post( $item['text'] ) ) . '</div></div>';
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $item['title'],
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_kses_post( $item['text'] ) ),
			);
		}

		return $html . '</div>' . self::json_ld( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $entities ) );
	}

	/**
	 * @param array<string,mixed> $attributes
	 */
	public static function render_howto( $attributes ): string {
		$items = self::complete_items( $attributes['items'] ?? array() );
		if ( ! $items ) {
			return '';
		}

		$name  = trim( wp_strip_all_tags( (string) ( $attributes['name'] ?? '' ) ) );
		$name  = '' !== $name ? $name : wp_strip_all_tags( (string) get_the_title() );
		$html  = '<div class="scvx-howto"><ol>';
		$steps = array();
		foreach ( $items as $item ) {
			$html   .= '<li><strong>' . esc_html( $item['title'] ) . '</strong>' . wpautop( wp_kses_post( $item['text'] ) ) . '</li>';
			$steps[] = array( '@type' => 'HowToStep', 'name' => $item['title'], 'text' => trim( wp_strip_all_tags( $item['text'] ) ) );
		}

		return $html . '</ol></div>' . self::json_ld( array( '@context' => 'https://schema.org', '@type' => 'HowTo', 'name' => $name, 'step' => $steps ) );
	}

	/**
	 * @param array<string,mixed> $data
	 */
	private static function json_ld( array $data ): string {
		// JSON_HEX_TAG keeps "</script>" in user text from closing the element.
		return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
	}
}
