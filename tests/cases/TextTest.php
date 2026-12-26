<?php
/**
 * Plain text from titles, content and settings: entities, shortcodes, "%",
 * word counts and comparisons in any script.
 */

use Scvx\Content\Analyzer\ContentScanner;
use Scvx\Content\Text;

scvx_test(
	'Text: plain text has no tags or codes, and blocks do not run together',
	function () {
		assert_same( 'Jerry’s & Tom', Text::plain( 'Jerry&#8217;s <em>&amp;</em> Tom' ) );
		assert_same( 'One Two', Text::plain( '<ul><li>One</li><li>Two</li></ul>' ) );
		assert_same( 'Bold word', Text::plain( '<b>Bo</b>ld word' ), 'inline tags do not split a word' );
		assert_same( 'a b', Text::plain( "a&nbsp;\n  b" ) );
		assert_same( "First\nSecond", Text::lines( '<h2>First</h2><p>Second</p>' ) );
		assert_same( '', Text::plain( null ) );
	}
);

scvx_test(
	'Text: "%" followed by two letters survives sanitizing, everything unsafe does not',
	function () {
		foreach ( array( '%title% - %category% - %date%', '50%ab off', 'AC\\DC' ) as $text ) {
			assert_same( $text, Text::sanitize_line( $text ) );
			assert_same( $text, Text::sanitize_lines( $text ) );
		}
		assert_same( 'a b', Text::sanitize_line( " <b>a</b>\n b " ) );
		assert_same( "a\nb", Text::sanitize_lines( "<b>a</b>\nb" ) );
		assert_same( '', Text::sanitize_line( array( 'x' ) ) );
		assert_same( '', Text::sanitize_line( '<script>' ) );
	}
);

scvx_test(
	'Text: summaries hold no shortcodes, keep the text of page builders and are empty for protected posts',
	function () {
		scvx_reset_options();
		$GLOBALS['scvx_shortcodes'] = array( 'gallery' => 1, 'vc_row' => 1, 'vc_text' => 1 );
		$post                       = scvx_make_post( 1 );

		$post->post_content = 'Before [gallery ids="5,6"] after [old_form id=3] end [1] [sic].';
		assert_same( 'Before after end [1] [sic].', Text::summary( $post ) );

		$post->post_content = '[vc_row][vc_text]Only text of the builder[/vc_text][/vc_row]';
		assert_same( 'Only text of the builder', Text::summary( $post ) );

		$post->post_excerpt = 'The excerpt wins.';
		assert_same( 'The excerpt wins.', Text::summary( $post ) );

		$post->post_password = 'secret';
		assert_same( '', Text::summary( $post ) );
		scvx_reset_options();
	}
);

scvx_test(
	'Text: words are counted in every script',
	function () {
		foreach ( array(
			'Don’t stop: well-known 3 things' => 5,
			'هذا نص عربي قصير'                 => 4,
			'यह एक छोटा वाक्य है'                   => 5,
			'Über größere Straßen'            => 3,
			'これは日本語です'                   => 4,
			''                                => 0,
		) as $text => $expected ) {
			assert_same( $expected, Text::count_words( $text ), $text );
			assert_same( $expected, ( new ContentScanner() )->analyze( "<p>{$text}</p>" )['word_count'], "scanner: {$text}" );
		}
	}
);

scvx_test(
	'Text: comparisons ignore case in any script',
	function () {
		assert_true( Text::contains( 'ÜBER UNS', 'über' ) );
		assert_same( 2, Text::occurrences( 'Привет, привет!', 'ПРИВЕТ' ) );
		assert_same( 0, Text::occurrences( 'anything', ' ' ) );
	}
);
