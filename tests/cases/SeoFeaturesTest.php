<?php
/**
 * Features added to close gaps with other SEO plugins: title/description
 * templates, archive controls, site output options, robots.txt editor,
 * importers, settings export/import, sitemap additions, list column.
 */

use Scvx\Admin\ListColumns;
use Scvx\Admin\Settings;
use Scvx\Schema\SchemaGenerator;
use Scvx\SEO\Archives\ArchiveControls;
use Scvx\SEO\Metadata\MetaOutput;
use Scvx\SEO\Metadata\MetaRepository;
use Scvx\SEO\Output\SiteOutput;
use Scvx\SEO\Templates\SearchAppearance;
use Scvx\SEO\Templates\Variables;
use Scvx\Sitemap\RobotsTxt;
use Scvx\Sitemap\SitemapGenerator;
use Scvx\Tools\Importer;

// --- Stubs (guarded so they do not redeclare; request context comes from $GLOBALS['scvx_na']). ---
foreach ( array(
	'get_queried_object_id' => function () {
		return ( $GLOBALS['scvx_na']['object'] ?? null )->ID ?? 0;
	},
	'is_home'               => function () {
		return 'home' === ( $GLOBALS['scvx_na']['kind'] ?? '' );
	},
	'is_author'             => function () {
		return 'author' === ( $GLOBALS['scvx_na']['kind'] ?? '' );
	},
	'is_date'               => function () {
		return 'date' === ( $GLOBALS['scvx_na']['kind'] ?? '' );
	},
	'is_attachment'         => function () {
		return 'attachment' === ( $GLOBALS['scvx_na']['kind'] ?? '' );
	},
	'is_paged'              => function () {
		return ! empty( $GLOBALS['scvx_na']['paged'] );
	},
	'get_query_var'         => function ( $v ) {
		return $GLOBALS['scvx_na']['query'][ $v ] ?? '';
	},
	'get_search_query'      => function () {
		return $GLOBALS['scvx_na']['search'] ?? '';
	},
	'get_the_date'          => function ( $f = '', $p = null ) {
		return 'January 1, 2026';
	},
	'get_the_modified_date' => function ( $f = '', $p = null ) {
		return 'January 2, 2026';
	},
	'term_description'      => function ( $id = 0 ) {
		return '<p>Term description here</p>';
	},
	'get_the_archive_title' => function () {
		return 'Archives: 2026';
	},
	'get_taxonomies'        => function ( $a = array(), $o = 'names' ) {
		return $GLOBALS['scvx_na']['taxes'] ?? array( 'category' => 'category', 'post_tag' => 'post_tag' );
	},
	'get_terms'             => function ( $args = array() ) {
		return $GLOBALS['scvx_na']['terms'][ $args['taxonomy'] ?? '' ] ?? array();
	},
	'remove_action'         => function ( $h, $cb, $p = 10 ) { $GLOBALS['scvx_removed'][] = array( $h, $cb ); return true; },
	'wp_kses_post'          => function ( $t ) {
		return strip_tags( (string) $t, '<a><p><strong><em><br>' );
	},
	'wp_remote_post'        => function ( $url, $args = array() ) { $GLOBALS['scvx_http'][] = array( $url, $args ); return $GLOBALS['scvx_http_response'] ?? array( 'response' => array( 'code' => 200 ) ); },
	'wp_remote_retrieve_response_code' => function ( $r ) {
		return $r['response']['code'] ?? 0;
	},
	'wp_get_attachment_image_src' => function () {
		return false;
	},
	'get_the_post_thumbnail_url'  => function () {
		return $GLOBALS['scvx_na']['thumb'] ?? false;
	},
	'has_post_thumbnail'    => function () {
		return false;
	},
) as $name => $fn ) {
	if ( ! function_exists( $name ) ) {
		eval( 'function ' . $name . '(...$a) { return ( $GLOBALS["scvx_na_fn"]["' . $name . '"] )( ...$a ); }' );
	}
	$GLOBALS['scvx_na_fn'][ $name ] = $GLOBALS['scvx_na_fn'][ $name ] ?? $fn;
}
if ( ! function_exists( 'get_post_type_object' ) ) {
	function get_post_type_object( $t ) {
		return (object) array( 'labels' => (object) array( 'name' => ucfirst( $t ) . 's', 'singular_name' => ucfirst( $t ) ) );
	}
}
if ( ! function_exists( 'strip_shortcodes' ) ) {
	function strip_shortcodes( $c ) {
		return preg_replace( '/\[[a-z_]+[^\]]*\]/', '', (string) $c );
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) {
		return abs( (int) $v );
	}
}

/** Remember the Breadcrumbs test's conditional closures so we can restore them. */
$GLOBALS['scvx_na_saved'] = $GLOBALS['scvx_bc_fn'] ?? array();

/**
 * Describe the current request. kind: post|home|term|author|date|search|404|pt_archive|attachment.
 *
 * @param array<string,mixed> $titles Settings 'titles' overrides.
 */
function scvx_na_ctx( string $kind, $object = null, array $titles = array(), array $extra = array() ): void {
	scvx_reset_options();
	$GLOBALS['scvx_removed'] = array();
	$GLOBALS['scvx_http']    = array();
	unset( $GLOBALS['scvx_http_response'] );
	$GLOBALS['scvx_na'] = array_merge( array( 'kind' => $kind, 'object' => $object ), $extra );
	if ( $object instanceof WP_Post ) { // scvx_reset_options() wiped the post store; keep the request's post.
		$GLOBALS['scvx_posts'][ $object->ID ]         = $object;
		$GLOBALS['scvx_post_type_of'][ $object->ID ] = $object->post_type;
	}
	$GLOBALS['wp_query'] = (object) array( 'max_num_pages' => $extra['max_pages'] ?? 0 );
	$GLOBALS['scvx_post_types'] = array( 'post' => 'post', 'page' => 'page', 'book' => 'book', 'attachment' => 'attachment' );
	update_option( 'blog_public', 1 );
	update_option( Settings::OPTION, array( 'titles' => $titles ) );

	$is = static fn( string $k ): \Closure => static function () use ( $k ) { return ( $GLOBALS['scvx_na']['kind'] ?? '' ) === $k; };
	$GLOBALS['scvx_bc_fn']['is_singular']          = $is( 'post' );
	$GLOBALS['scvx_bc_fn']['is_front_page']        = static function () { return 'home' === ( $GLOBALS['scvx_na']['kind'] ?? '' ) && ! empty( $GLOBALS['scvx_na']['front'] ); };
	$GLOBALS['scvx_bc_fn']['is_category']          = static function () { return 'term' === ( $GLOBALS['scvx_na']['kind'] ?? '' ); };
	$GLOBALS['scvx_bc_fn']['is_tag']               = static function () { return false; };
	$GLOBALS['scvx_bc_fn']['is_tax']               = static function () { return false; };
	$GLOBALS['scvx_bc_fn']['is_search']            = $is( 'search' );
	$GLOBALS['scvx_bc_fn']['is_404']               = $is( '404' );
	$GLOBALS['scvx_bc_fn']['is_post_type_archive'] = $is( 'pt_archive' );
	$GLOBALS['scvx_bc_fn']['get_queried_object']   = static function () { return $GLOBALS['scvx_na']['object'] ?? null; };
}

function scvx_na_restore(): void {
	$GLOBALS['scvx_bc_fn'] = array_merge( $GLOBALS['scvx_bc_fn'] ?? array(), $GLOBALS['scvx_na_saved'] );
}

function scvx_na_term( string $taxonomy = 'category', string $name = 'News' ): WP_Term {
	$t           = new WP_Term( 3, $name );
	$t->taxonomy = $taxonomy;
	return $t;
}

// ---------------------------------------------------------------------
// Templates
// ---------------------------------------------------------------------

scvx_test(
	'Variables: known placeholders replaced (both %x% and %%x%%), unknown left alone, dangling separators removed',
	function () {
		$v = array( 'title' => 'Hello', 'sitename' => 'Site', 'sep' => '-', 'page' => '' );
		assert_same( 'Hello - Site', Variables::replace( '%title% %sep% %sitename%', $v ) );
		assert_same( 'Hello - Site', Variables::replace( '%%title%% %%sep%% %%sitename%%', $v ) );
		assert_same( '100% off %unknown% deal', Variables::replace( '100% off %unknown% deal', $v ) );
		assert_same( 'Site', Variables::replace( '%page% %sep% %sitename%', $v ), 'empty variable does not leave "- Site"' );
		assert_same( 'Hello', Variables::replace( '%title% %sep% %page%', $v ), 'or a trailing separator' );
		assert_same( 'Hello - Site', Variables::replace( '%title%  %sep%   %sitename%', $v ), 'whitespace collapsed' );
		assert_same( 'Site', Variables::replace( '%page% - %sitename%', $v ), 'a common separator typed into the template is dropped too' );
	}
);

scvx_test(
	'Variables: a free-text separator is tidied only where %sep% was, never inside a title or site name',
	function () {
		$fill = static fn( string $sep, string $title, string $site, string $template = '%title% %sep% %sitename%' ) => Variables::replace( $template, array( 'title' => $title, 'sitename' => $site, 'sep' => $sep, 'page' => '' ) );

		assert_same( 'Hello by Derby', $fill( 'by', 'Hello', 'Derby' ) );
		assert_same( 'Stand by by Site', $fill( 'by', 'Stand by', 'Site' ) );
		assert_same( 'Good food o Zoo', $fill( 'o', 'Good food', 'Zoo' ) );
		assert_same( 'Hello . Acme Inc.', $fill( '.', 'Hello', 'Acme Inc.' ) );
		assert_same( 'Derby', $fill( 'by', '', 'Derby' ), 'an empty title leaves no separator' );
		assert_same( 'Stand by', $fill( 'by', 'Stand by', 'Site', '%title% %sep% %page%' ), 'nor does an empty page number' );
		assert_same( 'A :: B', $fill( '::', 'A', 'B', '%title% %sep% %page% %sep% %sitename%' ), 'two in a row become one' );
		assert_same( 'A $1 B', $fill( '$1', 'A', 'B', '%title% %sep% %page% %sep% %sitename%' ), 'and are never read as a pattern' );
	}
);

scvx_test(
	'Settings: the title separator is free text, safe to print, and "-" when blank',
	function () {
		scvx_reset_options();
		$settings = new Settings();
		$save     = static fn( $sep ) => $settings->save_section( 'seo', array( 'title_separator' => $sep ) )['title_separator'];

		foreach ( array( '-', '–', '»', '<', '>', '/', '::', '->', '★', 'by', '0' ) as $sep ) {
			assert_same( $sep, $save( $sep ) );
		}
		assert_same( '|', $save( '  |  ' ), 'the template adds the spaces around it' );
		assert_same( str_repeat( '=', 10 ), $save( str_repeat( '=', 30 ) ), 'at most 10 characters' );
		foreach ( array( '', '   ', null, array( '|' ), '<script>', '<3' ) as $sep ) {
			assert_same( '-', $save( $sep ) );
		}
	}
);

scvx_test(
	'Templates: unconfigured pages are untouched; the singular default is still "title - site"; configured templates apply per kind',
	function () {
		$post = scvx_make_post( 1, 'post' );
		$post->post_title = 'Hello World';
		scvx_na_ctx( 'post', $post );
		$sa = new SearchAppearance();
		assert_same( 'Hello World - Example Site', $sa->title_for_current(), 'legacy singular title preserved' );

		foreach ( array( 'home', 'search', '404', 'author', 'date' ) as $kind ) {
			scvx_na_ctx( $kind );
			assert_same( '', ( new SearchAppearance() )->title_for_current(), "{$kind}: no template -> leave WordPress's title alone" );
			assert_same( '', ( new SearchAppearance() )->description_for_current() );
		}

		scvx_na_ctx( 'post', $post, array( 'post_types' => array( 'post' => array( 'title' => '%title% %category% %sep% %sitename%', 'description' => '%excerpt% (by %author%)' ) ) ) );
		assert_same( 'Hello World - Example Site', ( new SearchAppearance() )->title_for_current(), 'empty %category% leaves no gap' );
		assert_same( 'Some content. (by Author)', ( new SearchAppearance() )->description_for_current() );

		scvx_na_ctx( 'term', scvx_na_term(), array( 'taxonomies' => array( 'category' => array( 'title' => '%term% archives %sep% %sitename% %page%', 'description' => 'About %term%: %term_description%' ) ) ), array( 'query' => array( 'paged' => 2 ), 'max_pages' => 5 ) );
		assert_same( 'News archives - Example Site Page 2 of 5', ( new SearchAppearance() )->title_for_current() );
		assert_same( 'About News: Term description here', ( new SearchAppearance() )->description_for_current() );

		scvx_na_ctx( 'search', null, array( 'search_title' => 'Results for "%search%" %sep% %sitename%' ), array( 'search' => 'cats' ) );
		assert_same( 'Results for "cats" - Example Site', ( new SearchAppearance() )->title_for_current() );

		scvx_na_ctx( '404', null, array( 'not_found_title' => 'Oops %sep% %sitename%' ) );
		assert_same( 'Oops - Example Site', ( new SearchAppearance() )->title_for_current() );

		scvx_na_ctx( 'date', null, array( 'date_title' => '%title% %sep% %sitename%' ) );
		assert_same( 'Archives: 2026 - Example Site', ( new SearchAppearance() )->title_for_current() );
		scvx_na_restore();
	}
);

scvx_test(
	'Templates in MetaOutput: per-post title/description win and can use variables; description printed for templated archives only',
	function () {
		$post = scvx_make_post( 1, 'post' );
		$post->post_title = 'Hello World';
		scvx_na_ctx( 'post', $post );
		$out = new MetaOutput( new MetaRepository() );

		assert_same( 'Hello World - Example Site', $out->filter_document_title( 'orig' ) );

		update_post_meta( 1, '_scvx_title', 'Custom: %title% & more' );
		assert_same( 'Custom: Hello World &amp; more', $out->filter_document_title( 'orig' ), 'custom title keeps winning, variables resolved, output escaped' );

		// Non-singular, no template: description is not printed and title untouched.
		scvx_na_ctx( 'search' );
		ob_start();
		$out->output_meta_description();
		assert_same( '', ob_get_clean() );
		assert_same( 'orig', $out->filter_document_title( 'orig' ) );

		scvx_na_ctx( 'search', null, array( 'search_description' => 'Search results on %sitename%' ), array( 'search' => 'x' ) );
		ob_start();
		$out->output_meta_description();
		assert_same( "<meta name=\"description\" content=\"Search results on Example Site\" />\n", ob_get_clean() );

		scvx_na_ctx( 'term', scvx_na_term(), array( 'taxonomies' => array( 'category' => array( 'title' => '<script>x</script>%term%', 'description' => '' ) ) ) );
		assert_same( 'xNews', $out->filter_document_title( 'orig' ), 'tags stripped from the title' );
		scvx_na_restore();
	}
);

scvx_test(
	'Noindex per post type / taxonomy feeds the robots meta and is left out of the sitemap',
	function () {
		$post = scvx_make_post( 1, 'book' );
		scvx_na_ctx( 'post', $post, array( 'noindex_post_types' => array( 'book' ), 'noindex_taxonomies' => array( 'post_tag' ) ) );
		$out = new MetaOutput( new MetaRepository() );

		$r = $out->filter_robots( array( 'index' => true, 'follow' => true ) );
		assert_true( ! empty( $r['noindex'] ) && ! isset( $r['index'] ), 'book is noindex' );

		$GLOBALS['scvx_na']['object'] = scvx_make_post( 2, 'post' );
		assert_true( empty( $out->filter_robots( array( 'index' => true ) )['noindex'] ), 'posts unaffected' );

		$tag = scvx_na_term( 'post_tag', 'Tag' );
		scvx_na_ctx( 'term', $tag, array( 'noindex_taxonomies' => array( 'post_tag' ) ) );
		$GLOBALS['scvx_bc_fn']['is_category'] = static function () { return false; };
		$GLOBALS['scvx_bc_fn']['is_tag']      = static function () { return true; };
		assert_true( ! empty( $out->filter_robots( array() )['noindex'] ), 'tag archive noindex' );

		// Sitemap excludes noindex post types.
		scvx_na_ctx( 'post', $post, array( 'noindex_post_types' => array( 'book' ) ) );
		$m = new ReflectionMethod( SitemapGenerator::class, 'indexable_post_types' );
		$m->setAccessible( true );
		assert_same( array( 'post', 'page' ), $m->invoke( new SitemapGenerator() ) );
		scvx_na_restore();
	}
);

scvx_test(
	'Archive controls: date, author and attachment redirects are opt-in and only where they apply',
	function () {
		$att              = scvx_make_post( 20, 'attachment' );
		$att->post_parent = 5;
		scvx_make_post( 5, 'post' );

		scvx_na_ctx( 'date' );
		assert_same( null, ( new ArchiveControls() )->redirect_target(), 'off by default' );
		scvx_na_ctx( 'date', null, array( 'disable_date_archives' => true ) );
		assert_same( 'http://example.test/', ( new ArchiveControls() )->redirect_target() );
		scvx_na_ctx( 'author', null, array( 'disable_date_archives' => true ) );
		assert_same( null, ( new ArchiveControls() )->redirect_target(), 'date flag does not affect author archives' );
		scvx_na_ctx( 'author', null, array( 'disable_author_archives' => true ) );
		assert_same( 'http://example.test/', ( new ArchiveControls() )->redirect_target() );

		scvx_na_ctx( 'attachment', $att, array( 'redirect_attachments' => true ) );
		assert_same( 'http://example.test/?p=5', ( new ArchiveControls() )->redirect_target(), 'attachment -> parent' );
		$att->post_parent = 0;
		assert_same( null, ( new ArchiveControls() )->redirect_target(), 'orphan attachment left alone' );
		scvx_na_restore();
	}
);

// ---------------------------------------------------------------------
// Site output
// ---------------------------------------------------------------------

scvx_test(
	'Verification: accepts a code or a pasted meta tag, rejects junk, prints only on the home page',
	function () {
		assert_same( 'abc123_-', SiteOutput::clean_verification_code( 'abc123_-' ) );
		assert_same( 'XYZ-code', SiteOutput::clean_verification_code( '<meta name="google-site-verification" content="XYZ-code" />' ) );
		assert_same( '', SiteOutput::clean_verification_code( '"><script>alert(1)</script>' ) );
		assert_same( '', SiteOutput::clean_verification_code( str_repeat( 'a', 200 ) ) );

		scvx_na_ctx( 'home' );
		update_option( Settings::OPTION, array( 'output' => array( 'verify_google' => 'G-code', 'verify_bing' => 'B-code', 'verify_yandex' => '' ) ) );
		$GLOBALS['scvx_bc_fn']['is_front_page'] = static function () { return true; };
		ob_start();
		( new SiteOutput() )->output_verification();
		$html = ob_get_clean();
		assert_contains( '<meta name="google-site-verification" content="G-code" />', $html );
		assert_contains( '<meta name="msvalidate.01" content="B-code" />', $html );
		assert_true( false === strpos( $html, 'yandex' ), 'empty codes not printed' );

		$GLOBALS['scvx_bc_fn']['is_front_page'] = static function () { return false; };
		$GLOBALS['scvx_na']['kind']             = 'post';
		ob_start();
		( new SiteOutput() )->output_verification();
		assert_same( '', ob_get_clean(), 'not on inner pages' );
		scvx_na_restore();
	}
);

scvx_test(
	'Head clean-up removes only the hooks that were switched on',
	function () {
		scvx_na_ctx( 'home' );
		update_option( Settings::OPTION, array( 'output' => array( 'clean_generator' => true, 'clean_shortlink' => true ) ) );
		( new SiteOutput() )->apply_head_cleanup();
		$removed = array_column( $GLOBALS['scvx_removed'], 1 );
		assert_true( in_array( 'wp_generator', $removed, true ) && in_array( 'wp_shortlink_wp_head', $removed, true ) );
		assert_true( ! in_array( 'rsd_link', $removed, true ) && ! in_array( 'feed_links', $removed, true ) );
		scvx_na_restore();
	}
);

scvx_test(
	'External links and images: nofollow / new tab only for external http(s) links; alt filled only when missing',
	function () {
		scvx_na_ctx( 'home' );
		$s = array( 'external_nofollow' => true, 'external_new_tab' => true, 'auto_alt' => true, 'alt_pattern' => '%title% - %filename%' );
		$in = '<p><a href="https://other.test/x">ext</a> <a href="http://example.test/page">int</a> <a href="/rel">rel</a> <a href="mailto:a@b.c">m</a>'
			. ' <a href="https://other.test/y" rel="sponsored" target="_self">kept</a></p>'
			. '<img src="http://example.test/uploads/my-cat-photo-300x200.jpg"><img src="a.jpg" alt=""><img src="b.jpg" alt="Real">';
		$out = SiteOutput::process_content( $in, $s, 'My Post', 'example.test' );

		assert_contains( '<a rel="nofollow noopener" target="_blank" href="https://other.test/x">ext</a>', $out );
		assert_contains( '<a href="http://example.test/page">int</a>', $out, 'internal untouched' );
		assert_contains( '<a href="/rel">rel</a>', $out );
		assert_contains( '<a href="mailto:a@b.c">m</a>', $out );
		assert_true( 1 === preg_match( '/<a href="https:\/\/other.test\/y" rel="sponsored nofollow noopener" target="_self">/', $out ), 'existing rel merged, existing target kept' );
		assert_contains( 'alt="My Post - my cat photo"', $out, 'missing alt filled from the pattern, size suffix removed' );
		assert_contains( '<img src="a.jpg" alt="">', $out, 'decorative alt="" kept' );
		assert_contains( 'alt="Real"', $out );

		assert_same( $in, SiteOutput::process_content( $in, array(), 'My Post', 'example.test' ), 'nothing enabled -> unchanged' );
		scvx_na_restore();
	}
);

scvx_test(
	'RSS: text before/after posts with variables; untouched when empty; unsafe HTML stripped',
	function () {
		$post             = scvx_make_post( 1, 'post' );
		$post->post_title = 'Hello';
		$GLOBALS['post']  = $post;
		scvx_na_ctx( 'post', $post );

		assert_same( '<p>body</p>', ( new SiteOutput() )->filter_feed_content( '<p>body</p>' ) );

		update_option( Settings::OPTION, array( 'output' => array( 'rss_before' => 'From %sitename%', 'rss_after' => 'Read %postlink% <script>x()</script>' ) ) );
		$out = ( new SiteOutput() )->filter_feed_content( '<p>body</p>' );
		assert_contains( '<p>From Example Site</p><p>body</p>', $out );
		assert_contains( '<a href="http://example.test/?p=1">Hello</a>', $out );
		assert_true( false === strpos( $out, '<script' ) );
		scvx_na_restore();
	}
);

// ---------------------------------------------------------------------
// robots.txt editor
// ---------------------------------------------------------------------

scvx_test(
	'robots.txt editor: custom rules replace the default when enabled',
	function () {
		scvx_na_ctx( 'home' );
		$robots = new RobotsTxt();
		assert_same( "User-agent: *\nDisallow: /wp-admin/\n", $robots->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n", true ), 'off by default' );

		update_option( Settings::OPTION, array( 'tools' => array( 'robots_txt_enabled' => true, 'robots_txt' => "User-agent: GPTBot\nDisallow: /\n" ) ) );
		assert_same( "User-agent: GPTBot\nDisallow: /\n", $robots->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n", true ) );

		update_option( Settings::OPTION, array( 'tools' => array( 'robots_txt_enabled' => true, 'robots_txt' => '   ' ) ) );
		assert_contains( 'wp-admin', $robots->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n", true ), 'blank custom text keeps the default' );
		scvx_na_restore();
	}
);

// ---------------------------------------------------------------------
// Settings: sanitizers, export / import
// ---------------------------------------------------------------------

scvx_test(
	'Settings: titles, output and tools sanitizers whitelist and clamp',
	function () {
		scvx_na_ctx( 'home' );
		$call = function ( string $method, array $raw ) {
			$m = new ReflectionMethod( Settings::class, $method );
			$m->setAccessible( true );
			return $m->invoke( new Settings(), $raw );
		};

		$t = $call( 'sanitize_titles', array(
			'post_types' => array( 'post' => array( 'title' => " %title%\n<b>x</b> ", 'description' => 'd' ), 'secret' => array( 'title' => 'x' ), 'attachment' => array( 'title' => 'x' ) ),
			'taxonomies' => array( 'category' => array( 'title' => 'T' ), 'nope' => array( 'title' => 'x' ) ),
			'noindex_post_types' => array( 'book', 'evil' ),
			'noindex_taxonomies' => array( 'post_tag', 'evil' ),
			'home_title' => 'Home',
			'disable_date_archives' => '1',
		) );
		assert_same( array( 'post' ), array_keys( $t['post_types'] ) );
		assert_same( '%title% x', $t['post_types']['post']['title'], 'whitespace collapsed, tags stripped' );
		assert_same( array( 'category' ), array_keys( $t['taxonomies'] ) );
		assert_same( array( 'book' ), $t['noindex_post_types'] );
		assert_same( array( 'post_tag' ), $t['noindex_taxonomies'] );
		assert_true( true === $t['disable_date_archives'] && false === $t['redirect_attachments'] );

		$o = $call( 'sanitize_output', array( 'verify_google' => '<meta name="google-site-verification" content="CODE1" />', 'verify_bing' => '"><script>', 'auto_alt' => '1', 'alt_pattern' => '', 'rss_before' => '<script>x</script><b>hi</b>' ) );
		assert_same( 'CODE1', $o['verify_google'] );
		assert_same( '', $o['verify_bing'] );
		assert_same( '%filename%', $o['alt_pattern'], 'empty pattern defaults' );
		assert_true( false === strpos( $o['rss_before'], '<script' ) );

		$first = $call( 'sanitize_tools', array( 'robots_txt' => "User-agent: *\r\nDisallow: /x/<b>\r\n" ) );
		assert_same( "User-agent: *\nDisallow: /x/", $first['robots_txt'], 'CRLF normalised, tags stripped' );
		scvx_na_restore();
	}
);

scvx_test(
	'Image ALT settings: merge both saved templates and preserve them on save and export',
	static function (): void {
		scvx_reset_options();
		$extras_option = \Scvx\Extras\ExtrasModule::OPTION;
		$legacy        = 'Legacy %filename% %sitename%';
		$site_tools    = 'Media %title% %site_name%';
		update_option( Settings::OPTION, array( 'output' => array( 'auto_alt' => false, 'alt_pattern' => '%filename%' ) ) );
		$disabled = \Scvx\Extras\ExtrasModule::options()['image_seo'];
		assert_same( '%title%', $disabled['template'] );
		assert_same( array( '%filename%' ), $disabled['saved_templates'] );

		update_option( Settings::OPTION, array( 'output' => array( 'auto_alt' => true, 'alt_pattern' => $legacy ) ) );
		assert_same( $legacy, \Scvx\Extras\ExtrasModule::options()['image_seo']['template'] );
		update_option( $extras_option, array( 'image_seo' => array( 'enabled' => true, 'template' => $site_tools ) ) );
		$merged = \Scvx\Extras\ExtrasModule::options()['image_seo'];
		assert_same( $site_tools, $merged['template'] );
		assert_same( array( $site_tools, $legacy ), $merged['saved_templates'] );

		$settings = new Settings();
		$settings->save_section( 'output', array( 'clean_generator' => true ) );
		assert_same( $legacy, $settings->get( 'output', 'alt_pattern' ) );
		$image = \Scvx\Extras\ExtrasModule::image_settings_for_save( false, $legacy );
		update_option( $extras_option, array( 'image_seo' => $image ) );
		$export = $settings->export_data();
		assert_same( false, $export['image_seo']['enabled'], 'legacy enable flag must not reactivate the feature' );
		assert_same( $legacy, $export['image_seo']['template'] );
		assert_same( array( $site_tools, $legacy ), $export['image_seo']['saved_templates'] );

		scvx_reset_options();
		$result = $settings->import_data( wp_json_encode( $export ) );
		assert_true( in_array( 'image_seo', $result['imported'], true ) );
		assert_same( $export['image_seo'], \Scvx\Extras\ExtrasModule::options()['image_seo'] );
	}
);

scvx_test(
	'Settings export/import: round-trips, never exports AI settings, re-sanitizes, ignores unknown sections and rejects other documents',
	function () {
		scvx_na_ctx( 'home' );
		update_option( Settings::OPTION, array(
			'ai'      => array( 'active_provider' => 'openai', 'models' => array( 'openai' => 'gpt' ) ),
			'seo'     => array( 'title_separator' => '|' ),
			'sitemap' => array( 'enabled' => false, 'exclude_post_types' => array( 'page' ) ),
		) );
		$settings = new Settings();
		$export   = $settings->export_data();
		assert_same( 'scanvexa-seo', $export['plugin'] );
		assert_true( ! isset( $export['settings']['ai'] ), 'AI provider settings not exported' );
		assert_same( '|', $export['settings']['seo']['title_separator'] );
		assert_true( false === strpos( json_encode( $export ), 'scvx_ai_credentials' ) );

		scvx_na_ctx( 'home' );
		$r = $settings->import_data( json_encode( $export ) );
		assert_true( is_array( $r ) && in_array( 'seo', $r['imported'], true ) && ! in_array( 'ai', $r['imported'], true ) );
		$after = get_option( Settings::OPTION );
		assert_same( '|', $after['seo']['title_separator'] );
		assert_same( false, $after['sitemap']['enabled'] );
		assert_same( array( 'page' ), $after['sitemap']['exclude_post_types'] );

		$hostile = json_encode( array( 'plugin' => 'scanvexa-seo', 'settings' => array(
			'seo' => array( 'title_separator' => '<script>' ), 'ai' => array( 'active_provider' => 'evil' ), 'bogus' => array( 'a' => 1 ), 'social' => 'not-an-array',
		) ) );
		$r = $settings->import_data( $hostile );
		assert_true( in_array( 'ai', $r['ignored'], true ) && in_array( 'bogus', $r['ignored'], true ) && in_array( 'social', $r['ignored'], true ) );
		$after = get_option( Settings::OPTION );
		assert_same( '-', $after['seo']['title_separator'], 'value re-sanitized on import' );
		assert_true( ! isset( $after['ai']['active_provider'] ) || 'evil' !== $after['ai']['active_provider'] );

		assert_true( is_wp_error( $settings->import_data( 'not json' ) ) );
		assert_true( is_wp_error( $settings->import_data( json_encode( array( 'plugin' => 'other', 'settings' => array() ) ) ) ) );
		scvx_na_restore();
	}
);

// ---------------------------------------------------------------------
// Schema sameAs, sitemap, list column
// ---------------------------------------------------------------------

scvx_test(
	'Schema: Organization gets sameAs from configured social profiles (and none when unset)',
	function () {
		scvx_reset_options();
		scvx_make_post( 5 );
		$graph = ( new SchemaGenerator( new MetaRepository() ) )->preview( 5 );
		$org   = array_values( array_filter( $graph, fn( $n ) => 'Organization' === ( $n['@type'] ?? '' ) ) )[0];
		assert_true( ! isset( $org['sameAs'] ) );

		update_option( Settings::OPTION, array( 'social' => array( 'facebook_url' => 'https://facebook.com/acme', 'linkedin_url' => 'https://linkedin.com/company/acme', 'twitter_username' => '@acme', 'youtube_url' => '' ) ) );
		$graph = ( new SchemaGenerator( new MetaRepository() ) )->preview( 5 );
		$org   = array_values( array_filter( $graph, fn( $n ) => 'Organization' === ( $n['@type'] ?? '' ) ) )[0];
		assert_same( array( 'https://facebook.com/acme', 'https://linkedin.com/company/acme', 'https://x.com/acme' ), $org['sameAs'] );
	}
);

scvx_test(
	'Sitemap: taxonomy sitemaps list only chosen, non-empty, non-noindex taxonomies; images are de-duplicated, capped and http(s) only',
	function () {
		scvx_na_ctx( 'home', null, array( 'noindex_taxonomies' => array( 'post_tag' ) ), array( 'terms' => array( 'category' => array( new WP_Term( 3, 'News' ) ), 'post_tag' => array( new WP_Term( 4, 'T' ) ) ) ) );
		update_option( Settings::OPTION, array( 'sitemap' => array( 'include_taxonomies' => array( 'category', 'post_tag', 'nope' ) ), 'titles' => array( 'noindex_taxonomies' => array( 'post_tag' ) ) ) );

		$tax = new ReflectionMethod( SitemapGenerator::class, 'indexable_taxonomies' );
		$tax->setAccessible( true );
		$gen = new SitemapGenerator();
		assert_same( array( 'category' ), $tax->invoke( $gen ) );

		$build = new ReflectionMethod( SitemapGenerator::class, 'build_taxonomy_urlset' );
		$build->setAccessible( true );
		$xml = $build->invoke( $gen, 'category' );
		assert_contains( '<loc>http://example.test/term/3/</loc>', $xml );
		assert_same( null, $build->invoke( $gen, 'post_tag' ), 'noindex taxonomy has no sitemap' );

		$post               = scvx_make_post( 9 );
		$post->post_content = '<img src="https://e.test/a.jpg"><img src="https://e.test/a.jpg"><img src="data:image/png;base64,xx"><img src="/relative.jpg">' . str_repeat( '<img src="https://e.test/b.jpg">', 3 );
		$GLOBALS['scvx_na']['thumb'] = 'https://e.test/featured.jpg';
		assert_same( array( 'https://e.test/featured.jpg', 'https://e.test/a.jpg', 'https://e.test/b.jpg' ), SitemapGenerator::image_urls( $post ) );

		$post->post_content = '';
		for ( $i = 0; $i < 20; $i++ ) {
			$post->post_content .= "<img src=\"https://e.test/{$i}.jpg\">";
		}
		assert_same( 10, count( SitemapGenerator::image_urls( $post ) ), 'capped at 10' );
		scvx_na_restore();
	}
);

scvx_test(
	'List column: shows the stored score, or a not-scanned marker, plus noindex / missing title / missing description flags',
	function () {
		scvx_reset_options();
		assert_contains( 'scvx-score--good">92%</strong>', ListColumns::cell_html( 92, false, false, false ) );
		assert_contains( 'scvx-score--ok">60%</strong>', ListColumns::cell_html( 60, false, false, false ) );
		assert_contains( 'scvx-score--poor">10%</strong>', ListColumns::cell_html( 10, false, false, false ) );
		assert_contains( 'Not scanned yet', ListColumns::cell_html( null, false, false, false ) );

		$html = ListColumns::cell_html( 50, true, true, true );
		assert_contains( 'noindex', $html );
		assert_contains( 'no SEO title', $html );
		assert_contains( 'no description', $html );
		assert_true( false === strpos( ListColumns::cell_html( 50, false, false, false ), 'scvx-flag' ), 'no flags when nothing is wrong' );

		assert_same(
			array(
				'a'                             => 'b',
				ListColumns::COLUMN              => 'SEO Details',
				ListColumns::TITLE_COLUMN        => 'SEO title',
				ListColumns::DESCRIPTION_COLUMN  => 'Meta description',
			),
			( new ListColumns( new MetaRepository() ) )->add_column( array( 'a' => 'b' ) )
		);
	}
);
