<?php
/**
 * [scvx_breadcrumbs]: defaults preserved, attribute > global > default
 * precedence, depth limit, primary/first term selection, escaping, and no
 * trailing separator.
 */

use Scvx\Admin\Settings;
use Scvx\SEO\Breadcrumbs\BreadcrumbsGenerator;

if ( ! class_exists( 'WP_Term' ) ) {
	class WP_Term {
		public $term_id = 0;
		public $name = '';
		public function __construct( int $id = 0, string $name = '' ) { $this->term_id = $id; $this->name = $name; }
	}
}
foreach ( array(
	'esc_attr__'             => function ( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES );
	},
	'is_front_page'          => function () {
		return ! empty( $GLOBALS['scvx_bc']['front'] );
	},
	'is_singular'            => function () {
		return isset( $GLOBALS['scvx_bc']['post'] );
	},
	'is_category'            => function () {
		return false;
	},
	'is_tag'                 => function () {
		return false;
	},
	'is_tax'                 => function () {
		return false;
	},
	'is_post_type_archive'   => function () {
		return false;
	},
	'is_search'              => function () {
		return false;
	},
	'is_404'                 => function () {
		return false;
	},
	'get_queried_object'     => function () {
		return $GLOBALS['scvx_bc']['post'] ?? null;
	},
	'get_the_category'       => function ( $id ) {
		return $GLOBALS['scvx_bc']['terms']['category'] ?? array();
	},
	'get_category_link'      => function ( $t ) {
		return 'http://example.test/category/' . $t->term_id . '/';
	},
	'get_the_terms'          => function ( $id, $tax ) {
		return $GLOBALS['scvx_bc']['terms'][ $tax ] ?? false;
	},
	'get_term_link'          => function ( $t ) {
		return 'http://example.test/term/' . $t->term_id . '/';
	},
	'get_post_type_archive_link' => function ( $pt ) {
		return in_array( $pt, $GLOBALS['scvx_bc']['archives'] ?? array(), true ) ? 'http://example.test/' . $pt . '/' : false;
	},
	'taxonomy_exists'        => function ( $t ) {
		return isset( $GLOBALS['scvx_bc']['taxonomies'][ $t ] );
	},
	'object_in_taxonomy'     => function ( $pt, $t ) {
		return in_array( $pt, $GLOBALS['scvx_bc']['taxonomies'][ $t ] ?? array(), true );
	},
	'post_type_exists'       => function ( $pt ) {
		return in_array( $pt, array( 'post', 'page', 'book' ), true );
	},
	'get_post_ancestors'     => function () {
		return array();
	},
	'get_ancestors'          => function ( $id ) {
		return $GLOBALS['scvx_bc']['ancestors'][ $id ] ?? array();
	},
	'get_term'               => function ( $id, $taxonomy = '' ) {
		return $GLOBALS['scvx_bc']['parents'][ $id ] ?? null;
	},
	'absint'                 => function ( $v ) {
		return abs( (int) $v );
	},
	'shortcode_atts'         => function ( $pairs, $atts, $tag = '' ) {
		return array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) );
	},
) as $name => $fn ) {
	if ( ! function_exists( $name ) ) {
		eval( 'function ' . $name . '(...$a) { return ( $GLOBALS["scvx_bc_fn"]["' . $name . '"] )( ...$a ); }' );
	}
	$GLOBALS['scvx_bc_fn'][ $name ] = $GLOBALS['scvx_bc_fn'][ $name ] ?? $fn;
}

/**
 * Reset state and set the current request to a single post.
 *
 * @param array<string,array> $terms      taxonomy => WP_Term[]
 * @param array<string,array> $taxonomies taxonomy => post types it is attached to
 */
function scvx_bc_reset( string $type = 'post', string $title = 'Current', array $terms = array(), array $taxonomies = array(), array $archives = array() ): void {
	scvx_reset_options();
	$post = scvx_make_post( 900, $type );
	$post->post_title = $title;
	$GLOBALS['scvx_bc'] = array( 'post' => $post, 'terms' => $terms, 'taxonomies' => $taxonomies, 'archives' => $archives );
}

function scvx_bc_settings( array $bc ): void {
	update_option( Settings::OPTION, array( 'breadcrumbs' => $bc ) );
}

function scvx_bc_html( array $atts = array() ): string {
	return ( new BreadcrumbsGenerator() )->shortcode( $atts );
}

function scvx_bc_labels( string $html ): array {
	preg_match_all( '/<(?:a href="[^"]*"|span aria-current="page")>(.*?)<\/(?:a|span)>/', $html, $m );
	return $m[1];
}

scvx_test(
	'Breadcrumbs: with no settings or attributes the markup is exactly the pre-existing output',
	function () {
		scvx_bc_reset( 'post', 'My Post', array( 'category' => array( new WP_Term( 3, 'News' ) ) ) );

		assert_same(
			'<nav class="scvx-breadcrumbs" aria-label="Breadcrumb">'
			. '<a href="http://example.test/">Home</a>'
			. '<span class="scvx-breadcrumbs__sep"> › </span><a href="http://example.test/category/3/">News</a>'
			. '<span class="scvx-breadcrumbs__sep"> › </span><span aria-current="page">My Post</span></nav>',
			scvx_bc_html()
		);
	}
);

scvx_test(
	'Breadcrumbs: custom post type without a taxonomy setting still uses its archive link',
	function () {
		scvx_bc_reset( 'book', 'Dune', array( 'genre' => array( new WP_Term( 7, 'SciFi' ) ) ), array( 'genre' => array( 'book' ) ), array( 'book' ) );
		assert_same( array( 'Home', 'Books', 'Dune' ), scvx_bc_labels( scvx_bc_html() ) );
	}
);

scvx_test(
	'Breadcrumbs: shortcode attributes override global settings, which override defaults',
	function () {
		scvx_bc_reset( 'post', 'P', array( 'category' => array( new WP_Term( 3, 'News' ) ) ) );
		scvx_bc_settings( array( 'separator' => '/', 'home_label' => 'Start', 'max_depth' => 2 ) );

		$g = scvx_bc_html();
		assert_contains( ' / ', $g, 'global separator' );
		assert_same( array( 'Start', 'P' ), scvx_bc_labels( $g ), 'global home label + depth' );

		$a = scvx_bc_html( array( 'separator' => '>>', 'home_label' => 'Top', 'max_depth' => '3' ) );
		assert_contains( ' &gt;&gt; ', $a, 'attribute separator (escaped) beats global' );
		assert_same( array( 'Top', 'News', 'P' ), scvx_bc_labels( $a ), 'attribute home label and depth beat global' );
	}
);

scvx_test(
	'Breadcrumbs: override precedence per attribute (attribute > global > default), empty attribute falls through',
	function () {
		scvx_bc_reset( 'post', 'P', array( 'category' => array( new WP_Term( 3, 'News' ) ) ) );
		$gen = new BreadcrumbsGenerator();

		// Defaults.
		$o = $gen->resolve_options();
		assert_same( array( '›', 0, 'Home' ), array( $o['separator'], $o['max_depth'], $o['home_label'] ) );

		// Global only.
		scvx_bc_settings( array( 'separator' => '|', 'home_label' => 'Start', 'max_depth' => 4 ) );
		$o = $gen->resolve_options();
		assert_same( array( '|', 4, 'Start' ), array( $o['separator'], $o['max_depth'], $o['home_label'] ) );

		// Attribute wins over global, independently per option.
		$o = $gen->resolve_options( array( 'separator' => '»' ) );
		assert_same( array( '»', 4, 'Start' ), array( $o['separator'], $o['max_depth'], $o['home_label'] ) );
		$o = $gen->resolve_options( array( 'max_depth' => '2', 'home_label' => 'Top' ) );
		assert_same( array( '|', 2, 'Top' ), array( $o['separator'], $o['max_depth'], $o['home_label'] ) );

		// Empty attribute = not provided; explicit max_depth="0" = unlimited and DOES override a global limit.
		$o = $gen->resolve_options( array( 'separator' => '', 'home_label' => '  ', 'max_depth' => '' ) );
		assert_same( array( '|', 4, 'Start' ), array( $o['separator'], $o['max_depth'], $o['home_label'] ) );
		assert_same( 0, $gen->resolve_options( array( 'max_depth' => '0' ) )['max_depth'] );
	}
);

scvx_test(
	'Breadcrumbs: no separator before the first or after the last crumb; count is crumbs - 1',
	function () {
		scvx_bc_reset( 'post', 'P', array( 'category' => array( new WP_Term( 3, 'News' ) ) ) );
		foreach ( array( array(), array( 'separator' => '/' ), array( 'separator' => '—', 'max_depth' => '2' ) ) as $atts ) {
			$html   = scvx_bc_html( $atts );
			$crumbs = count( scvx_bc_labels( $html ) );

			assert_same( $crumbs - 1, substr_count( $html, 'scvx-breadcrumbs__sep' ), 'separators = crumbs - 1' );
			assert_true( 1 === preg_match( '#<span aria-current="page">[^<]*</span></nav>$#', $html ), 'last crumb is the final element, no separator after it' );
			assert_true( 0 === preg_match( '#<nav[^>]*><span class="scvx-breadcrumbs__sep"#', $html ), 'no leading separator' );
		}
	}
);

scvx_test(
	'Breadcrumbs: depth limit keeps Home and the current page, drops oldest middle crumbs; 0/over-limit keep everything',
	function () {
		scvx_bc_reset( 'post', 'Current' );
		add_filter(
			'scvx/breadcrumbs_trail',
			function ( $trail ) {
				array_splice( $trail, 1, 0, array(
					array( 'label' => 'A', 'url' => 'http://example.test/a/' ),
					array( 'label' => 'B', 'url' => 'http://example.test/b/' ),
					array( 'label' => 'C', 'url' => 'http://example.test/c/' ),
				) );
				return $trail;
			}
		);

		$cases = array(
			0  => array( 'Home', 'A', 'B', 'C', 'Current' ),
			9  => array( 'Home', 'A', 'B', 'C', 'Current' ),
			5  => array( 'Home', 'A', 'B', 'C', 'Current' ),
			4  => array( 'Home', 'B', 'C', 'Current' ),
			3  => array( 'Home', 'C', 'Current' ),
			2  => array( 'Home', 'Current' ),
			1  => array( 'Home', 'Current' ),
		);
		foreach ( $cases as $depth => $expected ) {
			assert_same( $expected, scvx_bc_labels( scvx_bc_html( array( 'max_depth' => (string) $depth ) ) ), "max_depth={$depth}" );
		}

		scvx_bc_settings( array( 'max_depth' => 3 ) );
		assert_same( array( 'Home', 'C', 'Current' ), scvx_bc_labels( scvx_bc_html() ), 'global depth applies' );
		assert_same( 5, count( scvx_bc_labels( scvx_bc_html( array( 'max_depth' => '0' ) ) ) ), 'attribute 0 lifts the global limit' );
	}
);

scvx_test(
	'Breadcrumbs: configured taxonomy uses the primary term, else the first assigned term',
	function () {
		$terms = array( 'genre' => array( new WP_Term( 7, 'SciFi' ), new WP_Term( 9, 'Classic' ) ) );
		scvx_bc_reset( 'book', 'Dune', $terms, array( 'genre' => array( 'book' ) ), array( 'book' ) );
		scvx_bc_settings( array( 'taxonomies' => array( 'book' => 'genre' ) ) );

		assert_same( array( 'Home', 'SciFi', 'Dune' ), scvx_bc_labels( scvx_bc_html() ), 'no primary -> first assigned term' );

		update_post_meta( 900, '_yoast_wpseo_primary_genre', '9' );
		assert_same( array( 'Home', 'Classic', 'Dune' ), scvx_bc_labels( scvx_bc_html() ), 'Yoast primary term wins' );

		delete_post_meta( 900, '_yoast_wpseo_primary_genre' );
		update_post_meta( 900, 'rank_math_primary_genre', '7' );
		update_post_meta( 900, 'rank_math_primary_genre', '9' );
		assert_same( array( 'Home', 'Classic', 'Dune' ), scvx_bc_labels( scvx_bc_html() ), 'Rank Math primary term wins' );

		// Stale primary (term no longer assigned) must not break or invent a crumb.
		update_post_meta( 900, 'rank_math_primary_genre', '999' );
		assert_same( array( 'Home', 'SciFi', 'Dune' ), scvx_bc_labels( scvx_bc_html() ), 'stale primary -> first assigned' );

		// Filter can choose too.
		add_filter( 'scvx/breadcrumbs_primary_term_id', fn() => 9 );
		assert_same( array( 'Home', 'Classic', 'Dune' ), scvx_bc_labels( scvx_bc_html() ) );
	}
);

scvx_test(
	'Breadcrumbs: missing primary/terms fall back safely (post: no middle crumb; CPT: archive crumb)',
	function () {
		// CPT, taxonomy configured, no terms assigned -> archive link crumb (default), no error.
		scvx_bc_reset( 'book', 'Dune', array(), array( 'genre' => array( 'book' ) ), array( 'book' ) );
		scvx_bc_settings( array( 'taxonomies' => array( 'book' => 'genre' ) ) );
		assert_same( array( 'Home', 'Books', 'Dune' ), scvx_bc_labels( scvx_bc_html() ) );

		// Post with category selected but no category assigned -> just Home > Post (as before).
		scvx_bc_reset( 'post', 'P', array(), array( 'category' => array( 'post' ) ) );
		scvx_bc_settings( array( 'taxonomies' => array( 'post' => 'category' ) ) );
		assert_same( array( 'Home', 'P' ), scvx_bc_labels( scvx_bc_html() ) );

		// Taxonomy returning WP_Error-like false from get_the_terms is handled.
		$GLOBALS['scvx_bc']['terms']['category'] = false;
		assert_same( array( 'Home', 'P' ), scvx_bc_labels( scvx_bc_html() ) );
	}
);

scvx_test(
	'Breadcrumbs: invalid taxonomy (setting or attribute) is ignored and a valid attribute overrides the setting',
	function () {
		$terms = array( 'genre' => array( new WP_Term( 7, 'SciFi' ) ), 'topic' => array( new WP_Term( 5, 'Space' ) ) );
		scvx_bc_reset( 'book', 'Dune', $terms, array( 'genre' => array( 'book' ), 'topic' => array( 'book' ), 'category' => array( 'post' ) ), array( 'book' ) );

		scvx_bc_settings( array( 'taxonomies' => array( 'book' => 'category' ) ) ); // Not attached to books.
		assert_same( array( 'Home', 'Books', 'Dune' ), scvx_bc_labels( scvx_bc_html() ), 'unattached taxonomy ignored' );

		scvx_bc_settings( array( 'taxonomies' => array( 'book' => 'genre' ) ) );
		assert_same( array( 'Home', 'Space', 'Dune' ), scvx_bc_labels( scvx_bc_html( array( 'taxonomy' => 'topic' ) ) ), 'attribute beats setting' );
		assert_same( array( 'Home', 'SciFi', 'Dune' ), scvx_bc_labels( scvx_bc_html( array( 'taxonomy' => 'nope' ) ) ), 'bad attribute falls back to setting' );
	}
);

scvx_test(
	'Breadcrumbs: labels, home label and separator are escaped; tags in attributes are stripped',
	function () {
		scvx_bc_reset( 'post', '<script>alert(1)</script> & "Q"', array( 'category' => array( new WP_Term( 3, '<b>Bold</b> & Co' ) ) ) );
		$html = scvx_bc_html( array( 'home_label' => '<img src=x onerror=1>Home', 'separator' => '<i>/</i>' ) );

		assert_true( false === strpos( $html, '<script' ) && false === strpos( $html, '<b>' ) && false === strpos( $html, '<img' ) && false === strpos( $html, '<i>' ), 'no raw markup' );
		assert_contains( '&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;Q&quot;', $html );
		assert_contains( '&lt;b&gt;Bold&lt;/b&gt; &amp; Co', $html );
		assert_contains( ' / ', $html, 'separator stripped to its text' );

		// Direct (non-sanitized) global setting values are escaped on output too.
		scvx_bc_settings( array( 'separator' => '<u>"</u>', 'home_label' => '<s>H</s>' ) );
		$html = scvx_bc_html();
		assert_true( false === strpos( $html, '<u>' ) && false === strpos( $html, '<s>' ) );

		assert_contains( '&gt;&gt;', scvx_bc_html( array( 'separator' => '>>' ) ), '> escaped in the separator' );
	}
);

scvx_test(
	'Breadcrumbs: long separator/home label are capped; front page renders nothing',
	function () {
		scvx_bc_reset( 'post', 'P' );
		$o = ( new BreadcrumbsGenerator() )->resolve_options( array( 'separator' => str_repeat( 'x', 50 ), 'home_label' => str_repeat( 'h', 200 ) ) );
		assert_same( 10, strlen( $o['separator'] ) );
		assert_same( 60, strlen( $o['home_label'] ) );

		$GLOBALS['scvx_bc'] = array( 'front' => true );
		assert_same( '', scvx_bc_html() );
	}
);

scvx_test(
	'Breadcrumbs settings: sanitizer trims, caps, defaults the separator and validates post-type/taxonomy pairs',
	function () {
		scvx_bc_reset( 'post', 'P', array(), array( 'genre' => array( 'book' ), 'category' => array( 'post' ) ) );
		$m = new ReflectionMethod( Settings::class, 'sanitize_breadcrumbs' );
		$m->setAccessible( true );

		$c = $m->invoke( new Settings(), array(
			'separator'  => '  <b>/</b>  ',
			'home_label' => str_repeat( 'a', 100 ),
			'max_depth'  => '99',
			'taxonomies' => array( 'book' => 'genre', 'post' => 'genre', 'nope' => 'category', 'page' => '', 'post ' => 'category' ),
		) );
		assert_same( '/', $c['separator'] );
		assert_same( 60, strlen( $c['home_label'] ) );
		assert_same( 20, $c['max_depth'] );
		assert_same( array( 'book' => 'genre', 'post' => 'category' ), $c['taxonomies'], 'invalid / unattached / empty pairs dropped' );

		$d = $m->invoke( new Settings(), array( 'separator' => '   ' ) );
		assert_same( '›', $d['separator'], 'blank separator falls back to the default' );
		assert_same( array(), $d['taxonomies'] );
	}
);
