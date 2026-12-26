<?php
/**
 * Content scanner accuracy, finding metadata, filters, dismissal across
 * rescans, and the scan schedule.
 */

use Scvx\Admin\Settings;
use Scvx\Content\Analyzer\ContentScanner;
use Scvx\SEO\Audit\SiteAuditor;
use Scvx\SEO\Metadata\MetaRepository;

function scvx_call_private( object $obj, string $method, ...$args ) {
	$ref = new ReflectionMethod( $obj, $method );
	$ref->setAccessible( true );
	return $ref->invoke( $obj, ...$args );
}

scvx_test(
	'Scanner: headings come back in document order with the right levels',
	function () {
		$r = ( new ContentScanner() )->analyze( '<h2>A</h2><h4>B</h4><h1>C</h1><h3>D</h3>' );
		assert_same( array( 2, 4, 1, 3 ), array_column( $r['headings'], 'level' ) );
		assert_same( array( 'A', 'B', 'C', 'D' ), array_column( $r['headings'], 'text' ) );
	}
);

scvx_test(
	'Scanner: internal vs external links are decided by host, not substring',
	function () {
		$html = '<a href="/about">rel</a>'
			. '<a href="page/">rel2</a>'
			. '<a href="http://example.test/x">home abs</a>'
			. '<a href="//other.example/x">proto-relative</a>'
			. '<a href="https://evil.example/?u=http://example.test">tricky</a>'
			. '<a href="https://good.example/">ext</a>';
		$r    = ( new ContentScanner() )->analyze( $html );
		$by   = array_column( $r['links'], 'internal', 'href' );

		assert_same( true, $by['/about'] );
		assert_same( true, $by['page/'] );
		assert_same( true, $by['http://example.test/x'] );
		assert_same( false, $by['//other.example/x'], 'protocol-relative link to another host is external' );
		assert_same( false, $by['https://evil.example/?u=http://example.test'], 'home URL inside a query string does not make it internal' );
		assert_same( false, $by['https://good.example/'] );
	}
);

scvx_test(
	'Scanner: mailto/tel/javascript/anchors are not links; schemes and image links are recorded',
	function () {
		$html = '<a href="mailto:a@b.test">m</a><a href="tel:123">t</a><a href="javascript:void(0)">j</a><a href="#top">anchor</a>'
			. '<a href="http://insecure.example/">plain</a><a href="https://secure.example/"><img src="x.jpg" alt="logo"></a><a href="/empty"></a>';
		$r    = ( new ContentScanner() )->analyze( $html );
		$by   = array();
		foreach ( $r['links'] as $l ) {
			$by[ $l['href'] ] = $l;
		}

		assert_same( 3, count( $r['links'] ), 'only the 3 real links remain' );
		assert_same( 'http', $by['http://insecure.example/']['scheme'] );
		assert_same( 'https', $by['https://secure.example/']['scheme'] );
		assert_same( true, $by['https://secure.example/']['has_image'] );
		assert_same( '', $by['/empty']['text'] );
		assert_same( false, $by['/empty']['has_image'] );
	}
);

scvx_test(
	'Findings: heading_jumps reports skipped levels only',
	function () {
		$a  = new SiteAuditor( new MetaRepository() );
		$ok = array( array( 'level' => 2, 'text' => 'a' ), array( 'level' => 3, 'text' => 'b' ), array( 'level' => 2, 'text' => 'c' ), array( 'level' => 4, 'text' => 'd' ) );
		$j  = scvx_call_private( $a, 'heading_jumps', $ok );
		assert_same( 1, count( $j ) );
		assert_contains( 'H2', $j[0] );
		assert_contains( 'H4', $j[0] );
		assert_same( array(), scvx_call_private( $a, 'heading_jumps', array( array( 'level' => 1, 'text' => 'x' ), array( 'level' => 2, 'text' => 'y' ) ) ) );
		assert_same( array(), scvx_call_private( $a, 'heading_jumps', array() ) );
	}
);

scvx_test(
	'Findings: every issue type carries a recommendation, a confidence and its limitations',
	function () {
		$a     = new SiteAuditor( new MetaRepository() );
		$post  = scvx_make_post( 1 );
		$guide = scvx_call_private( $a, 'issue_guide' );

		foreach ( array_keys( $guide ) as $type ) {
			$row  = scvx_call_private( $a, 'issue', $post, $type, 'on_page', 'low', 't', 'd' );
			$meta = json_decode( $row['meta'], true );
			assert_true( '' !== $meta['recommendation'], "{$type}: recommendation" );
			assert_true( in_array( $meta['confidence'], array( 'high', 'medium', 'low' ), true ), "{$type}: confidence" );
			assert_true( '' !== $meta['limitations'], "{$type}: limitations" );
			assert_same( 'open', $row['status'] );
		}
		assert_true( count( $guide ) >= 13 );
		assert_same( 'medium', $guide['missing_h1']['confidence'], 'theme-dependent check is not presented as certain' );
	}
);

scvx_test(
	'Findings: unknown issue types still work (no guide)',
	function () {
		$a   = new SiteAuditor( new MetaRepository() );
		$row = scvx_call_private( $a, 'issue', scvx_make_post( 1 ), 'custom_pro_type', 'on_page', 'low', 't', 'd', array( 'x' => 1 ) );
		assert_same( array( 'x' => 1 ), json_decode( $row['meta'], true ) );
	}
);

scvx_test(
	'Filters: whitelisted values only; status=all drops the status clause; search binds LIKE params',
	function () {
		$a = new SiteAuditor( new MetaRepository() );

		list( $where, $params ) = scvx_call_private( $a, 'issue_filter', array() );
		assert_same( 'i.status = %s', $where );
		assert_same( array( 'open' ), $params );

		list( $where, $params ) = scvx_call_private( $a, 'issue_filter', array( 'status' => 'all', 'severity' => 'high; DROP TABLE x', 'category' => 'nope' ) );
		assert_same( '1=1', $where, 'invalid severity/category are ignored, not interpolated' );
		assert_same( array(), $params );

		list( $where, $params ) = scvx_call_private( $a, 'issue_filter', array( 'status' => 'dismissed', 'severity' => 'low', 'category' => 'images', 'search' => '50% off_' ) );
		assert_same( array( 'dismissed', 'low', 'images', '%50\\% off\\_%', '%50\\% off\\_%', '%50\\% off\\_%' ), $params );
		assert_contains( 'i.status = %s AND i.severity = %s AND i.category = %s', $where );
		assert_contains( 'p.post_title LIKE %s', $where );
		assert_true( false === strpos( $where, 'DROP' ) );
	}
);

scvx_test(
	'Status: only open/dismissed can be set manually (resolved is reserved for applied fixes)',
	function () {
		$a = new SiteAuditor( new MetaRepository() );
		assert_same( false, $a->set_issue_status( 5, 'resolved' ) );
		assert_same( false, $a->set_issue_status( 5, 'anything' ) );
	}
);

scvx_test(
	'Dismissal survives a rescan: a re-detected dismissed type stays dismissed, others stay open',
	function () {
		scvx_reset_options();
		$post                           = scvx_make_post( 9 );
		$GLOBALS['scvx_dismissed_types'] = array( 'missing_h1' );
		add_filter( 'scvx/theme_prints_title', static fn() => false );
		$a                              = new SiteAuditor( new MetaRepository() );

		$structure = array( 'headings' => array(), 'images' => array( array( 'src' => 'a.jpg', 'alt' => '', 'has_alt' => false ) ), 'links' => array(), 'word_count' => 500 );
		scvx_call_private( $a, 'write_issues', $post, 'Title', 'Description', $structure, array() );

		$status = array();
		foreach ( $GLOBALS['scvx_wpdb_inserts'] as $ins ) {
			$status[ $ins[1]['issue_type'] ] = $ins[1]['status'];
		}
		assert_same( 'dismissed', $status['missing_h1'] );
		assert_same( 'open', $status['missing_alt'] );
		assert_true( ! isset( $status['missing_description'] ), 'description present so not flagged' );
	}
);

scvx_test(
	'Category scan refreshes only findings from the selected category',
	function () {
		scvx_reset_options();
		$post = scvx_make_post( 9 );
		$auditor = new SiteAuditor( new MetaRepository() );
		$structure = array( 'headings' => array(), 'images' => array( array( 'src' => 'image.jpg', 'has_alt' => false ) ), 'links' => array(), 'word_count' => 15 );

		scvx_call_private( $auditor, 'write_issues', $post, '', '', $structure, array( '/missing/' ), 'images' );

		$scope = array( 'object_type' => $post->post_type, 'object_id' => $post->ID, 'category' => 'images' );
		assert_same( array( $scope + array( 'status' => 'open' ), $scope + array( 'status' => 'dismissed' ) ), array_column( $GLOBALS['scvx_wpdb_deletes'], 1 ), 'resolved findings are kept' );
		assert_same( array( 'missing_alt' ), array_map( static fn( $insert ) => $insert[1]['issue_type'], $GLOBALS['scvx_wpdb_inserts'] ) );
	}
);

/** Issue types reported for one page. */
function scvx_issue_types( WP_Post $post, array $structure, string $title = 'Title', string $description = 'Description', array $broken = array() ): array {
	$GLOBALS['scvx_wpdb_inserts'] = array();
	$structure                   += array( 'headings' => array( array( 'level' => 2, 'text' => 'x' ) ), 'images' => array(), 'links' => array(), 'word_count' => 500 );
	scvx_call_private( new SiteAuditor( new MetaRepository() ), 'write_issues', $post, $title, $description, $structure, $broken );
	return array_map( static fn( $insert ) => $insert[1]['issue_type'], $GLOBALS['scvx_wpdb_inserts'] );
}

scvx_test(
	'Scan: no "Missing H1" when the theme prints the page title as H1',
	function () {
		scvx_reset_options();
		$post = scvx_make_post( 9 );
		assert_true( ! in_array( 'missing_h1', scvx_issue_types( $post, array() ), true ) );

		add_filter( 'scvx/theme_prints_title', static fn() => false );
		assert_true( in_array( 'missing_h1', scvx_issue_types( $post, array() ), true ) );
		assert_true( ! in_array( 'missing_h1', scvx_issue_types( $post, array( 'headings' => array( array( 'level' => 1, 'text' => 'x' ) ) ) ), true ) );
	}
);

scvx_test(
	'Scan: a page kept out of search gets no advice about its search result; an empty page is reported',
	function () {
		scvx_reset_options();
		$post = scvx_make_post( 9 );
		$types = scvx_issue_types( $post, array( 'word_count' => 0 ), '', '' );
		assert_true( in_array( 'thin_content', $types, true ), '0 words is thin' );
		assert_true( in_array( 'missing_description', $types, true ) );

		update_post_meta( 9, '_scvx_robots_noindex', '1' );
		$types = scvx_issue_types( $post, array( 'word_count' => 0 ), '', '' );
		foreach ( array( 'thin_content', 'missing_description', 'missing_title', 'missing_h1' ) as $type ) {
			assert_true( ! in_array( $type, $types, true ), "{$type} on a noindex page" );
		}
		assert_true( in_array( 'noindex_page', $types, true ), 'the setting itself is still mentioned' );
	}
);

scvx_test(
	'On-page scan uses the published automatic description and still reports an empty one',
	function () {
		scvx_reset_options();
		$post = scvx_make_post( 9 );
		$post->post_content = 'A real description taken from the content.';
		$auditor = new SiteAuditor( new MetaRepository() );

		assert_true( scvx_call_private( $auditor, 'process_post', 9, 'on_page' ) );
		$types = array_map( static fn( $insert ) => $insert[1]['issue_type'], $GLOBALS['scvx_wpdb_inserts'] );
		assert_true( ! in_array( 'missing_description', $types, true ) );

		$post->post_content = '';
		$GLOBALS['scvx_wpdb_inserts'] = array();
		assert_true( scvx_call_private( $auditor, 'process_post', 9, 'on_page' ) );
		$types = array_map( static fn( $insert ) => $insert[1]['issue_type'], $GLOBALS['scvx_wpdb_inserts'] );
		assert_true( in_array( 'missing_description', $types, true ) );
	}
);

scvx_test(
	'An active category scan cannot be continued as a full or different category scan',
	function () {
		scvx_reset_options();
		update_option( 'scvx_scan_state', array( 'cursor' => 0, 'boundary' => 9, 'post_types' => array( 'post' ), 'category' => 'images' ) );
		update_option( 'scvx_current_scan_id', 4 );
		$auditor = new SiteAuditor( new MetaRepository() );

		assert_same( 'images', $auditor->active_scan_category() );
		assert_same( array( 'scope_conflict' => true ), scvx_call_private( $auditor, 'run_locked_batch', 25, 8, true, '', 0 ) );
		assert_same( array( 'scope_conflict' => true ), scvx_call_private( $auditor, 'run_locked_batch', 25, 8, false, 'images', 3 ) );
		assert_same( 'images', get_option( 'scvx_scan_state' )['category'] );
	}
);

scvx_test(
	'Upgrade removes stored AI-search readiness data and keeps everything else',
	function () {
		scvx_reset_options();
		$GLOBALS['scvx_wpdb_deletes'] = array();
		$GLOBALS['scvx_usage_count']  = 2;
		update_option( 'scvx_last_scan_summary', array( 'overall' => 71, 'geo' => array( 'score' => 40 ), 'issues_by_severity' => array( 'high' => 2, 'medium' => 2, 'low' => 50 ) ) );
		update_option( Settings::OPTION, array( 'seo' => array( 'site_name' => 'Keep' ), 'content' => array( 'focus_keyword_enabled' => false, 'geo_enabled' => true, 'geo_fresh_months' => 7 ) ) );

		\Scvx\Database\Migrator::remove_readiness_data();

		assert_same( array( array( 'wp_scvx_issues', array( 'category' => 'geo' ) ) ), $GLOBALS['scvx_wpdb_deletes'] );
		assert_same( array( 'overall' => 71, 'issues_by_severity' => array( 'high' => 2, 'medium' => 2, 'low' => 2 ) ), get_option( 'scvx_last_scan_summary' ) );
		assert_same( array( 'seo' => array( 'site_name' => 'Keep' ), 'content' => array( 'focus_keyword_enabled' => false ) ), get_option( Settings::OPTION ) );
		unset( $GLOBALS['scvx_usage_count'] );
	}
);

scvx_test(
	'Settings: the classic SEO form keeps site details it has no inputs for',
	function () {
		scvx_reset_options();
		$details = array( 'site_name' => 'Keep', 'alt_site_name' => 'Alt', 'site_image' => 'http://example.test/i.png', 'restrict_advanced' => false );
		update_option( Settings::OPTION, array( 'seo' => $details ) );
		$settings = new Settings();

		$saved = $settings->save_section( 'seo', array( 'title_separator' => '|' ) );
		assert_same( array_replace( $details, array( 'site_image' => '' ) ), array_intersect_key( $saved, $details ) );
		assert_same( $details['site_image'], $settings->get( 'social', 'default_og_image' ) );
		assert_same( '|', $saved['title_separator'] );
		assert_same( false, $saved['noindex_paginated'], 'an unchecked box on the form still saves as off' );

		assert_same( '', $settings->save_section( 'seo', array( 'site_name' => '' ) )['site_name'], 'can still be cleared on purpose' );
	}
);

scvx_test(
	'Settings: a removed default social image stays removed',
	function () {
		scvx_reset_options();
		update_option( Settings::OPTION, array( 'seo' => array( 'site_image' => 'http://example.test/old.png' ) ) );
		$settings = new Settings();
		assert_same( 'http://example.test/old.png', $settings->get( 'social', 'default_og_image' ), 'the image from the older setting is shown' );

		$settings->save_section( 'social', array( 'default_og_image' => '' ) );
		assert_same( '', ( new Settings() )->get( 'social', 'default_og_image' ), 'and does not come back after Remove' );
	}
);

scvx_test(
	'Settings: legacy archive indexing and editor switches migrate without disabling core tools',
	function () {
		scvx_reset_options();
		update_option( Settings::OPTION, array(
			'seo'      => array( 'noindex_archives' => true ),
			'features' => array( 'seo_analysis' => false, 'no_controls_types' => array( 'page' ), 'rest_endpoint' => false ),
			'content'  => array( 'focus_keyword_enabled' => false ),
		) );
		$settings = new Settings();
		assert_same( true, Settings::feature( 'seo_analysis' ) );
		assert_same( false, Settings::feature( 'rest_endpoint' ) );
		assert_same( array(), $settings->get( 'features', 'no_controls_types' ) );
		assert_same( true, $settings->get( 'content', 'focus_keyword_enabled' ) );
		assert_same( true, $settings->get( 'titles', 'noindex_author' ) );
		assert_same( true, $settings->get( 'titles', 'noindex_date' ) );
		$settings->save_section( 'titles', array( 'noindex_author' => false ) );
		assert_same( false, $settings->get( 'titles', 'noindex_author' ) );
		assert_same( true, $settings->get( 'titles', 'noindex_date' ) );
	}
);

scvx_test(
	'Settings: every stored field is on its classic form or kept when that form is saved',
	function () {
		$kept = ( new ReflectionClass( Settings::class ) )->getConstant( 'NOT_ON_CLASSIC_FORMS' );
		$tabs = array( 'general' => 'General', 'seo' => 'Seo', 'social' => 'Social', 'breadcrumbs' => 'Breadcrumbs', 'titles' => 'Titles', 'output' => 'Output', 'sitemap' => 'Sitemap', 'llms' => 'Llms', 'privacy' => 'Privacy', 'google' => 'Google' );
		foreach ( $tabs as $section => $file ) {
			$form = file_get_contents( dirname( __DIR__, 2 ) . "/includes/Admin/Views/SettingsTabs/{$file}Tab.php" );
			foreach ( array_keys( Settings::defaults()[ $section ] ) as $key ) {
				if ( 'auto_alt' === $key || 'alt_pattern' === $key ) {
					continue; // Legacy ALT settings: the sanitizer only touches them when sent.
				}
				// Inputs are either named literally or built from a quoted key in a loop or helper.
				$on_form = false !== strpos( $form, "settings[{$key}]" ) || ( 'output' === $section || 'social' === $section ) && false !== strpos( $form, "'{$key}'" );
				assert_true( $on_form || in_array( $key, $kept[ $section ] ?? array(), true ), "{$section}.{$key} would be reset by a classic save" );
			}
		}
	}
);

scvx_test(
	'Settings: classic saves keep fields they do not send, and a sent blank still clears',
	function () {
		scvx_reset_options();
		$stored = array(
			'seo'         => array( 'strip_category_base' => true ),
			'social'      => array( 'mastodon_url' => 'https://example.test/@me', 'facebook_app_id' => '12345' ),
			'breadcrumbs' => array( 'prefix' => 'You are here', 'not_found_label' => 'Lost' ),
			'output'      => array( 'verify_ahrefs' => 'abc123', 'disable_feed_author' => true, 'clean_generator' => true ),
		);
		update_option( Settings::OPTION, $stored );
		$settings = new Settings();

		assert_same( 'https://example.test/@me', $settings->save_section( 'social', array() )['mastodon_url'] );
		assert_same( '', $settings->save_section( 'social', array( 'mastodon_url' => '' ) )['mastodon_url'] );
		// Hidden on every screen until something uses them: saving a page must not lose the stored value.
		assert_same( '12345', $settings->save_section( 'social', array( 'twitter_username' => 'me' ) )['facebook_app_id'] );
		assert_same( true, $settings->save_section( 'seo', array( 'title_separator' => '|' ) )['strip_category_base'] );
		$bc = $settings->save_section( 'breadcrumbs', array( 'separator' => '>' ) );
		assert_same( array( '>', 'You are here', 'Lost' ), array( $bc['separator'], $bc['prefix'], $bc['not_found_label'] ) );
		$out = $settings->save_section( 'output', array() );
		assert_same( array( 'abc123', true, false ), array( $out['verify_ahrefs'], $out['disable_feed_author'], $out['clean_generator'] ) );
		assert_same( false, $settings->save_section( 'output', array( 'disable_feed_author' => false ) )['disable_feed_author'] );
	}
);

scvx_test(
	'Existing findings get current fix guidance without rescanning',
	function () {
		$auditor = new SiteAuditor( new MetaRepository() );
		$old_schema = $auditor->finding_details( array( 'issue_type' => 'invalid_schema_node', 'meta' => '{}' ) );
		assert_contains( 'JSON-LD', $old_schema['recommendation'] );
		$old_find = $auditor->finding_details( array( 'issue_type' => 'missing_description', 'meta' => '{"links":["/example"]}' ) );
		assert_contains( 'Scanvexa SEO panel', $old_find['recommendation'] );
		assert_same( array( '/example' ), $old_find['links'] );
		$custom = $auditor->finding_details( array( 'issue_type' => 'custom_addon', 'meta' => '{"recommendation":"An add-on suggestion"}' ) );
		assert_same( 'An add-on suggestion', $custom['recommendation'] );
	}
);

scvx_test(
	'Settings: obsolete scan schedules are ignored',
	function () {
		$settings = new Settings();
		assert_true( ! array_key_exists( 'scan_frequency', Settings::defaults()['advanced'] ) );
		assert_true( ! array_key_exists( 'scan_frequency', scvx_call_private( $settings, 'sanitize_advanced', array( 'scan_frequency' => 'weekly' ) ) ) );
		assert_same( false, scvx_call_private( $settings, 'sanitize_advanced', array() )['remove_data_on_uninstall'] );
	}
);
