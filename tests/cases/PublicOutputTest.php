<?php
/**
 * What visitors, search engines and the public API get: protected posts,
 * homepage settings, titles with codes, structured data, other SEO plugins.
 */

use Scvx\Admin\Settings;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\LlmsTxt\LlmsTxtGenerator;
use Scvx\Schema\SchemaGenerator;
use Scvx\SEO\Metadata\MetaOutput;
use Scvx\SEO\Metadata\MetaRepository;
use Scvx\SEO\Templates\SearchAppearance;

/** The head tags of the current request. */
function scvx_head(): string {
	$meta = new MetaOutput( new MetaRepository() );
	ob_start();
	$meta->output_meta_description();
	$meta->output_social_meta();
	( new SchemaGenerator( new MetaRepository() ) )->output();
	return $meta->filter_document_title( '' ) . "\n" . ob_get_clean();
}

scvx_test(
	'Head: nothing of a password-protected post is shown, unless the author typed it for search engines',
	function () {
		$post                = scvx_make_post( 1 );
		$post->post_content  = 'SECRET body';
		$post->post_excerpt  = 'SECRET excerpt';
		$post->post_password = 'x';
		foreach ( array( array(), array( 'post_types' => array( 'post' => array( 'title' => '%title% %excerpt%', 'description' => '%excerpt%' ) ) ) ) as $titles ) {
			scvx_na_ctx( 'post', $post, $titles );
			$head = scvx_head();
			assert_true( false === strpos( $head, 'SECRET' ), $head );
			assert_contains( 'BlogPosting', $head );
		}
		assert_true( false === strpos( wp_json_encode( ( new MetaOutput( new MetaRepository() ) )->describe( $post ) ), 'SECRET' ) );

		update_post_meta( 1, '_scvx_description', 'Members only' );
		assert_contains( '<meta name="description" content="Members only" />', scvx_head() );
		scvx_na_restore();
	}
);

scvx_test(
	'Homepage settings belong to the static homepage; the posts page is an ordinary page',
	function () {
		$home             = scvx_make_post( 10, 'page' );
		$home->post_title = 'Welcome';
		$blog             = scvx_make_post( 11, 'page' );
		$blog->post_title = 'Blog';
		$titles           = array( 'home_title' => 'Home of %sitename%', 'home_description' => 'All about us' );

		scvx_na_ctx( 'post', $home, $titles, array( 'front' => true ) );
		$GLOBALS['scvx_posts'][11] = $blog;
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', 10 );
		update_option( 'page_for_posts', 11 );
		$GLOBALS['scvx_bc_fn']['is_front_page'] = static fn() => true;
		assert_same( 'Home of Example Site', ( new SearchAppearance() )->title_for_current() );
		assert_same( 'All about us', ( new SearchAppearance() )->description_for_current() );
		assert_same( 'Home of Example Site', ( new SearchAppearance() )->automatic_for_post( $home, 'title' ), 'the same outside the page itself' );

		$GLOBALS['scvx_bc_fn']['is_front_page'] = static fn() => false;
		$GLOBALS['scvx_na']                     = array( 'kind' => 'home', 'object' => $blog );
		$appearance                             = new SearchAppearance();
		assert_true( false === strpos( $appearance->title_for_current(), 'Home of' ), $appearance->title_for_current() );
		assert_same( '', $appearance->description_for_current() );
		assert_same( 'Blog - Example Site', $appearance->automatic_for_post( $blog, 'title' ) );
		scvx_na_restore();
	}
);

scvx_test(
	'Templates and SEO titles: %category% and %date% survive saving, export and import; backslashes too',
	function () {
		scvx_reset_options();
		$settings = new Settings();
		$template = '%title% - %category% - %date%';
		$saved    = $settings->save_section( 'titles', array( 'post_types' => array( 'post' => array( 'title' => $template, 'description' => $template ) ) ) );
		assert_same( $template, $saved['post_types']['post']['title'] );
		assert_same( $template, $saved['post_types']['post']['description'] );

		$repository = new MetaRepository();
		$repository->update( 1, array( 'title' => $template . ' AC\\DC', 'description' => "50%ab off\\ now" ) );
		assert_same( $template . ' AC\\DC', $repository->get( 1, 'title' ) );
		assert_same( "50%ab off\\ now", $repository->get( 1, 'description' ) );
	}
);

scvx_test(
	'Structured data: plain names, Article only for posts, the organization follows the site title, no HTML can break out',
	function () {
		$post             = scvx_make_post( 1 );
		$post->post_title = 'Jerry&#8217;s <em>Best</em>';
		scvx_na_ctx( 'post', $post );
		$graph = array_column( ( new SchemaGenerator( new MetaRepository() ) )->preview( 1 ), null, '@type' );
		assert_same( 'Jerry’s Best', $graph['WebPage']['name'] );
		assert_same( 'Jerry’s Best', $graph['BlogPosting']['headline'] );
		assert_same( 'Example Site', $graph['Organization']['name'], 'no name entered' );

		$book = scvx_make_post( 2, 'book' );
		assert_same( array( 'Organization', 'WebSite', 'WebPage' ), array_column( ( new SchemaGenerator( new MetaRepository() ) )->preview( 2 ), '@type' ), 'other content types get an article only when chosen' );
		update_option( Settings::OPTION, array( 'features' => array( 'article_types' => array( 'book' => 'Article' ) ), 'schema' => array( 'organization_name' => 'My Company' ) ) );
		$graph = array_column( ( new SchemaGenerator( new MetaRepository() ) )->preview( 2 ), null, '@type' );
		assert_same( 'My Company', $graph['Organization']['name'] );
		assert_true( isset( $graph['Article'] ) );

		update_post_meta( 1, '_scvx_schema_json', wp_slash( wp_json_encode( array( '@type' => 'Thing', 'name' => '<!--<script></script>' ) ) ) );
		$head = scvx_head();
		$json = substr( $head, strpos( $head, '<script type="application/ld+json">' ) + 35 );
		$json = substr( $json, 0, strpos( $json, '</script>' ) );
		assert_true( false === strpos( $json, '<' ), $json );
		assert_same( '<!--<script></script>', json_decode( $json, true )['@graph'][0]['name'], 'the text itself is unchanged' );
		scvx_na_restore();
	}
);

scvx_test(
	'Breadcrumbs: the primary category is used, with its parents',
	function () {
		$child  = new WP_Term( 7, 'Shoes' );
		$parent = new WP_Term( 5, 'Clothing' );
		scvx_bc_reset( 'post', 'Boots', array( 'category' => array( new WP_Term( 3, 'News' ), $child ) ), array( 'category' => array( 'post' ) ) );
		$GLOBALS['scvx_bc']['ancestors'] = array( 7 => array( 5 ) );
		$GLOBALS['scvx_bc']['parents']   = array( 5 => $parent );
		assert_same( array( 'Home', 'News', 'Boots' ), scvx_bc_labels( scvx_bc_html() ) );

		add_filter( 'scvx/breadcrumbs_primary_term_id', static fn() => 7 );
		assert_same( array( 'Home', 'Clothing', 'Shoes', 'Boots' ), scvx_bc_labels( scvx_bc_html() ) );
		scvx_bc_reset(); // Leaves no terms behind for the next test.
	}
);

scvx_test(
	'Public API: a content type set to noindex is described as noindex',
	function () {
		$book = scvx_make_post( 1, 'book' );
		scvx_na_ctx( 'post', $book, array( 'noindex_post_types' => array( 'book' ) ) );
		assert_same( true, ( new MetaOutput( new MetaRepository() ) )->describe( $book )['robots']['noindex'] );

		$post = scvx_make_post( 2 );
		assert_same( false, (bool) ( new MetaOutput( new MetaRepository() ) )->describe( $post )['robots']['noindex'] );
		scvx_na_restore();
	}
);

scvx_test(
	'llms.txt: variables in a description are filled in',
	function () {
		$gen = scvx_llms_reset();
		scvx_llms_post( 1, 'post', 'publish', array( 'post_title' => 'Hello' ) );
		update_post_meta( 1, '_scvx_description', 'About %title% on %sitename%' );
		assert_contains( ': About Hello on Example Site', $gen->get_output() );
	}
);

scvx_test(
	'Settings: an unusable verification code is refused instead of disappearing',
	function () {
		scvx_reset_options();
		$settings = new Settings();
		$error    = $settings->validate_section( 'output', array( 'verify_google' => 'http://not a code' ) );
		assert_same( 400, $error->get_error_data()['status'] );
		assert_contains( 'Google', $error->get_error_message() );
		assert_same( null, $settings->validate_section( 'output', array( 'verify_google' => '<meta name="google-site-verification" content="abc_123-X" />', 'verify_bing' => '' ) ) );
	}
);

scvx_test(
	'Another SEO plugin: this one prints nothing twice until the owner decides who prints what',
	function () {
		$detector = new SeoPluginDetector();
		scvx_reset_options();
		assert_same( false, $detector->steps_back(), 'no other plugin' );
		assert_true( $detector->controls( 'titles' ) );

		if ( ! defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			define( 'THE_SEO_FRAMEWORK_VERSION', '5' ); // Stays defined: this must be the last test that needs a site without one.
		}
		assert_same( true, $detector->steps_back() );
		foreach ( SeoPluginDetector::AREAS as $area ) {
			assert_same( false, $detector->controls( $area ), $area );
		}

		update_option( Settings::OPTION, array( 'compatibility' => array( 'control_schema' => false ) ) );
		assert_same( false, $detector->steps_back(), 'an earlier choice counts' );
		assert_true( $detector->controls( 'titles' ) && ! $detector->controls( 'schema' ) );

		update_option( Settings::OPTION, array( 'compatibility' => array( 'reviewed' => true ) ) );
		assert_true( $detector->controls( 'schema' ) );
		scvx_reset_options();
	}
);
