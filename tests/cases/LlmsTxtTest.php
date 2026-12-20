<?php
/**
 * llms.txt generator: structure, post-type selection, exclusion of
 * unpublished / protected / noindex content, cache invalidation, conflicts.
 */

use Scvx\Admin\Settings;
use Scvx\LlmsTxt\LlmsTxtGenerator;
use Scvx\LlmsTxt\LlmsTxtValidator;

// --- Stubs specific to these tests (adversarial: the query ignores its filters). ---
if ( ! class_exists( 'WP_Query' ) ) {
	class WP_Query {
		public $posts = array();
		public function __construct( $args = array() ) {
			++$GLOBALS['scvx_wpq_count'];
			foreach ( $GLOBALS['scvx_posts'] as $post ) {
				if ( $post->post_type === ( $args['post_type'] ?? '' ) ) {
					$this->posts[] = $post; // Deliberately returns drafts, protected posts etc.
				}
			}
		}
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) {
		return abs( (int) $v );
	}
}
if ( ! function_exists( 'get_post_type_object' ) ) {
	function get_post_type_object( $t ) {
		return (object) array( 'labels' => (object) array( 'name' => ucfirst( $t ) . 's' ) );
	}
}
if ( ! function_exists( 'strip_shortcodes' ) ) {
	function strip_shortcodes( $c ) {
		return preg_replace( '/\[[a-z_]+[^\]]*\]/', '', (string) $c );
	}
}
if ( ! function_exists( 'add_rewrite_rule' ) ) {
	function add_rewrite_rule( $regex, $query, $after = 'bottom' ) {
		$GLOBALS['scvx_rewrites'][ $regex ] = $query;
	}
}

function scvx_llms_reset( array $llms = array(), array $post_types = array( 'post', 'page', 'book', 'attachment' ) ): LlmsTxtGenerator {
	scvx_reset_options();
	$GLOBALS['scvx_wpq_count'] = 0;
	$GLOBALS['scvx_rewrites']  = array();
	$GLOBALS['scvx_post_types'] = array_combine( $post_types, $post_types );
	update_option( 'blog_public', 1 );
	update_option( Settings::OPTION, array( 'llms' => array_replace( array( 'enabled' => true, 'post_types' => array( 'post', 'page' ) ), $llms ) ) );
	return new LlmsTxtGenerator();
}

function scvx_llms_post( int $id, string $type = 'post', string $status = 'publish', array $extra = array() ): WP_Post {
	$p = scvx_make_post( $id, $type, $status );
	foreach ( $extra as $k => $v ) {
		$p->$k = $v;
	}
	return $p;
}

scvx_test(
	'llms.txt: H1 first, summary blockquote, H2 sections of link lists, and passes the validator',
	function () {
		$gen = scvx_llms_reset();
		scvx_llms_post( 1, 'post', 'publish', array( 'post_title' => 'Hello [World]', 'post_excerpt' => 'An <b>excerpt</b>.' ) );
		scvx_llms_post( 2, 'page' );

		$out   = $gen->get_output();
		$lines = explode( "\n", $out );

		assert_same( '# Example Site', $lines[0] );
		assert_same( '', $lines[1] );
		assert_same( '> Example Site', $lines[2], 'blockquote summary (stub tagline)' );
		assert_contains( "\n## Posts\n\n- [Hello World](http://example.test/?p=1): An excerpt.\n", $out );
		assert_contains( "\n## Pages\n\n- [Post 2](http://example.test/?p=2)\n", $out );
		assert_same( array(), LlmsTxtValidator::validate( $out ) );
		assert_true( 1 === substr_count( $out, "\n# " ) + 1, 'single H1' );
	}
);

scvx_test(
	'llms.txt: only selected, public post types are listed (attachments and unselected CPTs never)',
	function () {
		$gen = scvx_llms_reset( array( 'post_types' => array( 'post', 'book', 'attachment', 'secret_cpt' ) ), array( 'post', 'page', 'book', 'attachment' ) );
		scvx_llms_post( 1, 'post' );
		scvx_llms_post( 2, 'page' );
		scvx_llms_post( 3, 'book' );
		scvx_llms_post( 4, 'attachment' );
		scvx_llms_post( 5, 'secret_cpt' );

		$out = $gen->get_output();
		assert_contains( '## Posts', $out );
		assert_contains( '## Books', $out );
		assert_true( false === strpos( $out, '## Pages' ), 'page not selected' );
		assert_true( false === strpos( $out, '?p=4' ), 'attachment excluded' );
		assert_true( false === strpos( $out, '?p=5' ), 'non-public type excluded' );
		assert_same( array( 'post', 'book' ), $gen->selected_post_types() );
	}
);

scvx_test(
	'llms.txt: unpublished, protected and noindex content never appears (even if the query returns it)',
	function () {
		$gen = scvx_llms_reset();
		scvx_llms_post( 10 );                                                              // Visible.
		scvx_llms_post( 11, 'post', 'publish' );                                           // Visible: noindex toggled off ('0').
		update_post_meta( 11, '_scvx_robots_noindex', '0' );
		scvx_llms_post( 12, 'post', 'draft' );
		scvx_llms_post( 13, 'post', 'private' );
		scvx_llms_post( 14, 'post', 'future' );
		scvx_llms_post( 15, 'post', 'pending' );
		scvx_llms_post( 16, 'post', 'trash' );
		scvx_llms_post( 17, 'post', 'inherit' );
		scvx_llms_post( 18, 'post', 'publish', array( 'post_password' => 'secret' ) );
		scvx_llms_post( 19 );
		update_post_meta( 19, '_scvx_robots_noindex', '1' );
		scvx_llms_post( 20 );
		update_post_meta( 20, '_yoast_wpseo_meta-robots-noindex', '1' );
		scvx_llms_post( 21 );
		update_post_meta( 21, 'rank_math_robots', array( 'noindex', 'nofollow' ) );

		$out = $gen->get_output();
		assert_contains( '?p=10)', $out );
		assert_contains( '?p=11)', $out );
		foreach ( range( 12, 21 ) as $id ) {
			assert_true( false === strpos( $out, "?p={$id})" ), "post {$id} must not appear" );
		}
	}
);

scvx_test(
	'llms.txt: scvx/llms_txt_include_post can remove a post but never add an ineligible one',
	function () {
		$gen = scvx_llms_reset();
		scvx_llms_post( 30 );
		scvx_llms_post( 31 );
		scvx_llms_post( 32, 'post', 'draft' );
		add_filter( 'scvx/llms_txt_include_post', function ( $include, $post ) { return 30 === $post->ID ? false : true; }, 10, 2 );

		$out = $gen->get_output();
		assert_true( false === strpos( $out, '?p=30)' ), 'filter removed 30' );
		assert_contains( '?p=31)', $out );
		assert_true( false === strpos( $out, '?p=32)' ), 'filter cannot resurrect a draft' );
	}
);

scvx_test(
	'llms.txt: validator rejects malformed structure',
	function () {
		$ok = "# Site\n\n> Summary\n\n## Posts\n\n- [A](https://e.test/a): note\n";
		assert_same( array(), LlmsTxtValidator::validate( $ok ) );

		$bad = array(
			'empty'            => '',
			'no h1'            => "## Posts\n\n- [A](https://e.test/a)\n",
			'bom'              => "\xEF\xBB\xBF" . $ok,
			'leading blank'    => "\n" . $ok,
			'no blockquote'    => "# Site\n\nSummary\n\n## Posts\n\n- [A](https://e.test/a)\n",
			'two h1'           => $ok . "\n# Another\n",
			'bad list entry'   => "# Site\n\n> S\n\n## Posts\n\n- A (https://e.test/a)\n",
			'relative url'     => "# Site\n\n> S\n\n## Posts\n\n- [A](/a)\n",
			'javascript url'   => "# Site\n\n> S\n\n## Posts\n\n- [A](javascript:alert(1))\n",
			'empty section'    => "# Site\n\n> S\n\n## Posts\n\n## Pages\n\n- [A](https://e.test/a)\n",
			'no sections'      => "# Site\n\n> S\n",
			'h3 in index file' => "# Site\n\n> S\n\n## Posts\n\n### Sub\n\n- [A](https://e.test/a)\n",
			'invalid utf8'     => "# Site\n\n> S\n\n## P\n\n- [A](https://e.test/\xff)\n",
		);
		foreach ( $bad as $label => $content ) {
			assert_true( array() !== LlmsTxtValidator::validate( $content ), "should reject: {$label}" );
		}
	}
);

scvx_test(
	'llms.txt: output that fails validation (via filter) is neither returned nor cached',
	function () {
		$gen = scvx_llms_reset();
		scvx_llms_post( 40 );
		add_filter( 'scvx/llms_txt_content', fn( $body ) => "Not a heading\n" . $body );

		assert_same( null, $gen->get_output() );
		assert_true( array() !== $gen->last_errors(), 'errors reported' );
		assert_same( false, get_transient( 'scvx_llms_index' ), 'invalid output not cached' );
	}
);

scvx_test(
	'llms.txt: empty site returns null with no errors (served as 404, not 503)',
	function () {
		$gen = scvx_llms_reset();
		scvx_llms_post( 41, 'post', 'draft' );

		assert_same( null, $gen->get_output() );
		assert_same( array(), $gen->last_errors() );
	}
);

scvx_test(
	'llms.txt cache: reused until content changes, then rebuilt',
	function () {
		$gen = scvx_llms_reset( array( 'post_types' => array( 'post' ) ) );
		scvx_llms_post( 50 );

		$first = $gen->get_output();
		$gen->get_output();
		assert_same( 1, $GLOBALS['scvx_wpq_count'], 'second call served from cache' );

		// Publishing a new post invalidates.
		$new = scvx_llms_post( 51 );
		$gen->purge_for_post( 51 );
		$second = $gen->get_output();
		assert_same( 2, $GLOBALS['scvx_wpq_count'], 'rebuilt after save_post' );
		assert_contains( '?p=51)', $second );
		assert_true( $first !== $second );

		// Toggling noindex via post meta invalidates and removes the post.
		update_post_meta( 51, '_scvx_robots_noindex', '1' );
		$gen->purge_on_meta( 1, 51, '_scvx_robots_noindex' );
		assert_true( false === strpos( (string) $gen->get_output(), '?p=51)' ), 'noindex removes it immediately' );

		// Unrelated meta does not churn the cache.
		$count = $GLOBALS['scvx_wpq_count'];
		$gen->purge_on_meta( 1, 51, '_edit_lock' );
		$gen->get_output();
		assert_same( $count, $GLOBALS['scvx_wpq_count'], 'unrelated meta ignored' );

		// Unpublishing invalidates.
		$gen->purge_on_transition( 'draft', 'publish', $GLOBALS['scvx_posts'][50] );
		$GLOBALS['scvx_posts'][50]->post_status = 'draft';
		assert_true( false === strpos( (string) $gen->get_output(), '?p=50)' ) );
	}
);

scvx_test(
	'llms.txt cache: revisions and unlisted post types do not purge; settings changes do',
	function () {
		$gen = scvx_llms_reset( array( 'post_types' => array( 'post' ) ) );
		scvx_llms_post( 60 );
		scvx_llms_post( 61, 'page' );
		$gen->get_output();

		$GLOBALS['scvx_revision_ids'] = array( 99 );
		$gen->purge_for_post( 99 );
		$gen->purge_for_post( 61 ); // Page is not listed.
		$gen->get_output();
		assert_same( 1, $GLOBALS['scvx_wpq_count'], 'no rebuild' );

		$old = get_option( Settings::OPTION );
		$new = $old;
		$new['llms']['summary'] = 'New summary';
		update_option( Settings::OPTION, $new );
		$gen->on_settings_updated( $old, $new );
		assert_contains( '> New summary', $gen->get_output() );
		assert_same( 2, $GLOBALS['scvx_wpq_count'] );
		$GLOBALS['scvx_revision_ids'] = array();
	}
);

scvx_test(
	'llms.txt cache: a purge that lands mid-build does not leave stale output cached',
	function () {
		$gen = scvx_llms_reset( array( 'post_types' => array( 'post' ) ) );
		scvx_llms_post( 70 );
		add_filter( 'scvx/llms_txt_content', function ( $body ) use ( $gen ) { $gen->purge(); return $body; } );

		$gen->get_output();
		$GLOBALS['scvx_filters']['scvx/llms_txt_content'] = array();
		$gen->get_output();
		assert_same( 2, $GLOBALS['scvx_wpq_count'], 'stale entry was rebuilt' );
	}
);

scvx_test(
	'llms.txt conflicts: a physical file disables serving and registers no rewrite rule; the file is untouched',
	function () {
		$gen  = scvx_llms_reset();
		$file = ABSPATH . 'llms.txt';
		file_put_contents( $file, "# Hand written\n" );
		try {
			$conflict = $gen->detect_conflict();
			assert_true( null !== $conflict && 'file' === $conflict['type'] );
			assert_true( false === $gen->is_active() );
			$gen->add_rewrite_rules();
			assert_same( array(), $GLOBALS['scvx_rewrites'], 'no rewrite rule while a file owns the URL' );
			assert_same( "# Hand written\n", file_get_contents( $file ), 'existing file never modified' );
			assert_true( null !== $gen->status()['conflict'] );
		} finally {
			unlink( $file );
		}

		assert_same( null, $gen->detect_conflict(), 'conflict clears when the file is removed' );
		$gen->add_rewrite_rules();
		assert_true( isset( $GLOBALS['scvx_rewrites']['^llms\.txt$'] ) );
		assert_true( ! isset( $GLOBALS['scvx_rewrites']['^llms-full\.txt$'] ), 'full file only when enabled' );
	}
);

scvx_test(
	'llms.txt conflicts: another plugin claiming the URL (filter) disables serving; disabled setting registers nothing',
	function () {
		$gen = scvx_llms_reset();
		add_filter( 'scvx/llms_txt_external_provider', fn() => 'Other SEO Plugin' );
		$conflict = $gen->detect_conflict();
		assert_true( null !== $conflict && 'plugin' === $conflict['type'] );
		assert_contains( 'Other SEO Plugin', $conflict['message'] );
		assert_true( false === $gen->is_active() );

		$gen = scvx_llms_reset( array( 'enabled' => false ) );
		$gen->add_rewrite_rules();
		assert_same( array(), $GLOBALS['scvx_rewrites'] );
	}
);

scvx_test(
	'llms-full.txt: structurally valid, page text cannot inject headings, shortcodes are not executed, protected content absent',
	function () {
		$gen = scvx_llms_reset( array( 'include_full' => true, 'post_types' => array( 'post' ) ) );
		scvx_llms_post( 80, 'post', 'publish', array( 'post_content' => "<!-- wp:paragraph -->\n<p>Intro [secret_shortcode id=1]</p>\n# Fake H1\n## Fake H2\nBody &amp; more", 'post_title' => 'Full' ) );
		scvx_llms_post( 81, 'post', 'publish', array( 'post_content' => 'TOP-SECRET-BODY', 'post_password' => 'x' ) );
		scvx_llms_post( 82, 'post', 'draft', array( 'post_content' => 'DRAFT-BODY' ) );

		$out = $gen->get_output( true );
		assert_same( array(), LlmsTxtValidator::validate( $out, true ) );
		assert_contains( "### Full\n\nURL: http://example.test/?p=80", $out );
		assert_contains( 'Body & more', $out );
		assert_contains( "\\# Fake H1", $out );
		assert_true( 1 === preg_match_all( '/^# /m', $out ), 'still a single H1' );
		assert_true( false === strpos( $out, 'secret_shortcode' ), 'shortcode stripped' );
		assert_true( false === strpos( $out, 'TOP-SECRET-BODY' ) && false === strpos( $out, 'DRAFT-BODY' ), 'protected/draft bodies absent' );
		assert_true( false === strpos( $out, '<p>' ) && false === strpos( $out, '<!--' ), 'markup stripped' );
	}
);

scvx_test(
	'llms settings: sanitizer whitelists post types and clamps values',
	function () {
		scvx_llms_reset();
		$m = new ReflectionMethod( Settings::class, 'sanitize_llms' );
		$m->setAccessible( true );
		$clean = $m->invoke( new Settings(), array( 'enabled' => '1', 'post_types' => array( 'post', 'attachment', 'nope', 'book' ), 'summary' => "Line one\n  line two", 'max_links' => '99999' ) );

		assert_same( array( 'post', 'book' ), $clean['post_types'] );
		assert_same( 'Line one line two', $clean['summary'] );
		assert_same( 1000, $clean['max_links'] );
		assert_true( true === $clean['enabled'] && false === $clean['include_full'] );
	}
);
