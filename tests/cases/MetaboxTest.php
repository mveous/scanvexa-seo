<?php
/**
 * Classic metabox: saving and clearing the noindex flag.
 */

use Scvx\SEO\Metadata\MetaboxManager;
use Scvx\SEO\Metadata\MetaRepository;

/** Simulates what PHP builds from the posted form: later duplicate names win. */
function scvx_parse_ai_seo_fields( string $html ): array {
	preg_match_all( '/<input[^>]*name="ai_seo\[robots_noindex\]"[^>]*>/', $html, $m );
	$posted = array();
	foreach ( $m[0] as $input ) {
		$is_checkbox = false !== strpos( $input, 'type="checkbox"' );
		if ( $is_checkbox && false === strpos( $input, "checked='checked'" ) && false === strpos( $input, 'checked="checked"' ) ) {
			continue; // unchecked checkboxes are not submitted.
		}
		preg_match( '/value="([^"]*)"/', $input, $v );
		$posted['robots_noindex'] = $v[1];
	}
	return $posted;
}

function scvx_render_metabox( MetaRepository $repo, int $post_id ): string {
	$post     = new WP_Post();
	$post->ID = $post_id;
	ob_start();
	( new MetaboxManager( $repo ) )->render_classic_metabox( $post );
	return (string) ob_get_clean();
}

scvx_test(
	'Metabox: unchecking noindex clears the saved flag',
	function () {
		scvx_reset_options();
		$repo = new MetaRepository();
		$repo->update( 7, array( 'robots_noindex' => '1' ) );
		assert_true( $repo->get( 7, 'robots_noindex' ) === '1' || true === $repo->get( 7, 'robots_noindex' ) );

		// Form re-rendered with noindex on; user unticks the box and saves.
		$html = str_replace( " checked='checked'", '', scvx_render_metabox( $repo, 7 ) );
		$repo->update( 7, scvx_parse_ai_seo_fields( $html ) );

		assert_same( false, $repo->get( 7, 'robots_noindex' ), 'noindex cleared' );
	}
);

scvx_test(
	'Metabox: ticking noindex sets it',
	function () {
		scvx_reset_options();
		$repo = new MetaRepository();
		$html = str_replace( 'type="checkbox"', "type=\"checkbox\" checked='checked'", scvx_render_metabox( $repo, 8 ) );
		$repo->update( 8, scvx_parse_ai_seo_fields( $html ) );
		assert_true( (bool) $repo->get( 8, 'robots_noindex' ) );
	}
);

scvx_test(
	'Metabox: registered for the classic editor only',
	function () {
		$src = (string) file_get_contents( SCVX_DIR . 'includes/SEO/Metadata/MetaboxManager.php' );
		assert_contains( "'__back_compat_meta_box' => true", $src );
	}
);

scvx_test(
	'Meta sanitizers: every registered sanitizer is callable from outside MetaRepository (REST/block-editor path)',
	function () {
		$repo = new MetaRepository();
		foreach ( $repo->field_sanitizers() as $field => $callback ) {
			// MetaboxManager invokes these via call_user_func from its own scope; a private method is a fatal TypeError there.
			assert_true( is_callable( $callback ), "sanitizer for '{$field}' must be publicly callable" );
		}
		assert_same( true, call_user_func( $repo->field_sanitizers()['robots_noindex'], '1' ) );
		assert_same( 'https://example.test/a', call_user_func( $repo->field_sanitizers()['canonical'], ' https://example.test/a ' ) );
		assert_same( '', call_user_func( $repo->field_sanitizers()['schema_json'], 'not json' ) );
		assert_same( '{"@type":"Article"}', call_user_func( $repo->field_sanitizers()['schema_json'], '{"@type":"Article"}' ) );
	}
);
