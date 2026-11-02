<?php
/**
 * Monthly AI limit at the single entry point; audit index cleanup; sitemap
 * cache purge; robots compat gate.
 */

use Scvx\AI\AIProviderManager;
use Scvx\AI\UsageTracker;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\SEO\Audit\SiteAuditor;
use Scvx\SEO\Metadata\MetaOutput;
use Scvx\SEO\Metadata\MetaRepository;
use Scvx\Sitemap\SitemapGenerator;

scvx_test(
	'AI limit: generate() refuses once the monthly limit is reached, before any provider call',
	function () {
		scvx_reset_options();
		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'openai', 'monthly_request_limit' => 3 ) ) );
		$GLOBALS['scvx_usage_count'] = 3;

		$r = ( new AIProviderManager( new UsageTracker() ) )->generate( 'test', 'sys', 'user' );

		assert_true( is_wp_error( $r ) );
		assert_same( 'scvx_usage_limit_reached', $r->get_error_code() );
	}
);

scvx_test(
	'AI limit: under the limit the request proceeds past the check (stops at the missing key here)',
	function () {
		scvx_reset_options();
		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'openai', 'monthly_request_limit' => 3 ) ) );
		$GLOBALS['scvx_usage_count'] = 2;

		$r = ( new AIProviderManager( new UsageTracker() ) )->generate( 'test', 'sys', 'user' );
		assert_same( 'scvx_no_key', $r->get_error_code() );
	}
);

scvx_test(
	'AI limit: limit 0 means unlimited, and a manager built without a tracker keeps its old behaviour',
	function () {
		scvx_reset_options();
		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'openai', 'monthly_request_limit' => 0 ) ) );
		$GLOBALS['scvx_usage_count'] = 999;
		assert_same( 'scvx_no_key', ( new AIProviderManager( new UsageTracker() ) )->generate( 'f', 's', 'u' )->get_error_code() );
		assert_same( 'scvx_no_key', ( new AIProviderManager() )->generate( 'f', 's', 'u' )->get_error_code() );
	}
);

scvx_test(
	'Audit hygiene: leaving "publish" removes a post index/issue rows; other transitions do not',
	function () {
		scvx_reset_options();
		$post = scvx_make_post( 21 );
		$a    = new SiteAuditor( new MetaRepository() );

		$a->on_status_change( 'publish', 'publish', $post );
		$a->on_status_change( 'draft', 'draft', $post );
		assert_same( array(), $GLOBALS['scvx_wpdb_deletes'], 'no cleanup when not leaving publish' );

		$a->on_status_change( 'trash', 'publish', $post );
		assert_same( 2, count( $GLOBALS['scvx_wpdb_deletes'] ), 'index + issues rows removed' );
		assert_same( array( 'object_type' => 'post', 'object_id' => 21 ), $GLOBALS['scvx_wpdb_deletes'][0][1] );
		assert_contains( 'scvx_index', $GLOBALS['scvx_wpdb_deletes'][0][0] );
		assert_contains( 'scvx_issues', $GLOBALS['scvx_wpdb_deletes'][1][0] );
	}
);

scvx_test(
	'Audit hygiene: duplicate detection only joins published posts; auditor registers its hooks (source check)',
	function () {
		$src = (string) file_get_contents( SCVX_DIR . 'includes/SEO/Audit/SiteAuditor.php' );
		assert_contains( "p.post_status = 'publish'", $src );
		assert_true( ( new ReflectionClass( SiteAuditor::class ) )->implementsInterface( \Scvx\Core\Registrable::class ) );
	}
);

scvx_test(
	'Sitemap purge: deletes index + per-type transients via the transient API, ignores revisions',
	function () {
		scvx_reset_options();
		foreach ( array( 'scvx_sitemap_index', 'scvx_sitemap_post', 'scvx_sitemap_page', 'scvx_sitemap_attachment' ) as $k ) {
			set_transient( $k, '<xml/>' );
		}
		$GLOBALS['scvx_revision_ids'] = array( 99 );
		$g                            = new SitemapGenerator();

		$g->purge_cache( 99 );
		assert_same( 4, count( $GLOBALS['scvx_transients'] ), 'revision save does not purge' );

		$g->purge_cache( 5 );
		assert_true( ! isset( $GLOBALS['scvx_transients']['scvx_sitemap_index'] ) );
		assert_true( ! isset( $GLOBALS['scvx_transients']['scvx_sitemap_post'] ) );
		assert_true( ! isset( $GLOBALS['scvx_transients']['scvx_sitemap_page'] ) );
		assert_true( isset( $GLOBALS['scvx_transients']['scvx_sitemap_attachment'] ), 'non-indexable type untouched' );
		$GLOBALS['scvx_revision_ids'] = array();
	}
);

scvx_test(
	'Robots: no directives are added when another plugin controls meta output',
	function () {
		scvx_reset_options();
		update_option( 'scvx_settings', array( 'compatibility' => array( 'control_meta' => false ), 'seo' => array( 'noindex_paginated' => true ) ) );
		$out = new MetaOutput( new MetaRepository() );
		$ref = new ReflectionProperty( $out, 'detector' );
		$ref->setAccessible( true );
		$ref->setValue( $out, new SeoPluginDetector() );

		$in = array( 'max-image-preview' => 'large' );
		assert_same( $in, $out->filter_robots( $in ) );
	}
);
