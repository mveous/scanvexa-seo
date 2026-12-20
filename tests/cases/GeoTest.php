<?php
/**
 * AI-search (GEO) readiness: robots.txt rules, page signals present/absent,
 * unavailable checks, scoring, and wording that makes no citation claims.
 */

use Scvx\Admin\Settings;
use Scvx\Content\Analyzer\ContentScanner;
use Scvx\Geo\GeoAnalyzer;
use Scvx\Geo\GeoRobots;
use Scvx\Geo\GeoSite;

if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = '' ) {
		return 1 === (int) $number ? $single : $plural;
	}
}
if ( ! function_exists( 'site_url' ) ) {
	function site_url( $path = '' ) {
		return 'http://example.test' . $path;
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) {
		return abs( (int) $v );
	}
}

function scvx_geo_status( array $results, string $token ): string {
	foreach ( $results as $r ) {
		if ( $r['token'] === $token ) {
			return $r['status'];
		}
	}
	throw new RuntimeException( "no result for {$token}" );
}

function scvx_geo_robots( string $txt ): array {
	return GeoRobots::evaluate( $txt );
}

/** @return array<string,string> check id => status */
function scvx_geo_statuses( array $result ): array {
	return array_column( $result['checks'], 'status', 'id' );
}

function scvx_words( int $n ): string {
	return implode( ' ', array_fill( 0, $n, 'word' ) );
}

$GLOBALS['scvx_geo_now'] = strtotime( '2026-06-01 00:00:00 UTC' );

// ---------------------------------------------------------------------
// robots.txt
// ---------------------------------------------------------------------

scvx_test(
	'GEO robots: blocking only a training crawler is reported but does not fail the check',
	function () {
		$r = scvx_geo_robots( "User-agent: GPTBot\nDisallow: /\n\nUser-agent: *\nDisallow: /wp-admin/\n" );
		assert_same( 'blocked', scvx_geo_status( $r, 'GPTBot' ) );
		assert_same( 'partial', scvx_geo_status( $r, 'OAI-SearchBot' ), 'falls under * group with a path restriction' );
		assert_same( 'warn', GeoRobots::summarize( $r )['status'], 'partial restriction on search bots -> warn, GPTBot block ignored' );

		$clean = scvx_geo_robots( "User-agent: GPTBot\nDisallow: /\n" );
		assert_same( 'pass', GeoRobots::summarize( $clean )['status'], 'training block alone never lowers readiness' );
	}
);

scvx_test(
	'GEO robots: "User-agent: * / Disallow: /" blocks every AI crawler and fails the check naming search crawlers',
	function () {
		$r = scvx_geo_robots( "User-agent: *\nDisallow: /\n" );
		foreach ( $r as $row ) {
			assert_same( 'blocked', $row['status'], $row['token'] );
		}
		$s = GeoRobots::summarize( $r );
		assert_same( 'fail', $s['status'] );
		assert_contains( 'OAI-SearchBot', $s['message'] );
		assert_true( '' !== $s['fix'] );
	}
);

scvx_test(
	'GEO robots: a named group overrides "*" and the longest/Allow-wins rules apply',
	function () {
		$r = scvx_geo_robots( "User-agent: *\nDisallow: /\n\nUser-agent: OAI-SearchBot\nAllow: /\n" );
		assert_same( 'allowed', scvx_geo_status( $r, 'OAI-SearchBot' ) );
		assert_same( 'blocked', scvx_geo_status( $r, 'PerplexityBot' ) );
		assert_same( 'fail', GeoRobots::summarize( $r )['status'], 'other search bots still blocked' );

		$r = scvx_geo_robots( "User-agent: *\nDisallow: /\nAllow: /public/\n" );
		assert_same( 'partial', scvx_geo_status( $r, 'PerplexityBot' ), 'root blocked but a path allowed' );

		$r = scvx_geo_robots( "User-agent: PerplexityBot\nDisallow: /docs/\nAllow: /docs/\n" );
		assert_same( 'allowed', scvx_geo_status( $r, 'PerplexityBot' ), 'equal-length tie: Allow wins' );
	}
);

scvx_test(
	'GEO robots: wildcards, empty Disallow, comments, case, multi-agent groups and BOM',
	function () {
		assert_same( 'blocked', scvx_geo_status( scvx_geo_robots( "User-agent: PerplexityBot\nDisallow: /*\n" ), 'PerplexityBot' ) );
		assert_same( 'partial', scvx_geo_status( scvx_geo_robots( "User-agent: PerplexityBot\nDisallow: /*.pdf$\n" ), 'PerplexityBot' ) );
		assert_same( 'allowed', scvx_geo_status( scvx_geo_robots( "User-agent: PerplexityBot\nDisallow:\n" ), 'PerplexityBot' ), 'empty Disallow allows everything' );
		assert_same( 'allowed', scvx_geo_status( scvx_geo_robots( '' ), 'PerplexityBot' ), 'no rules' );
		assert_same( 'allowed', scvx_geo_status( scvx_geo_robots( "# nothing here\n" ), 'GPTBot' ) );

		$txt = "\xEF\xBB\xBFUSER-AGENT: gptbot # training\nuser-agent: CCBot\nDISALLOW: / # all\n";
		$r   = scvx_geo_robots( $txt );
		assert_same( 'blocked', scvx_geo_status( $r, 'GPTBot' ), 'case-insensitive token + BOM' );
		assert_same( 'blocked', scvx_geo_status( $r, 'CCBot' ), 'two agents share one group' );
		assert_same( 'allowed', scvx_geo_status( $r, 'ClaudeBot' ) );
	}
);

scvx_test(
	'GEO robots: unreadable robots.txt is marked unavailable, not guessed',
	function () {
		$r = GeoRobots::evaluate( null );
		foreach ( $r as $row ) {
			assert_same( 'unavailable', $row['status'] );
		}
		$s = GeoRobots::summarize( $r );
		assert_same( 'unavailable', $s['status'] );
		assert_contains( 'could not be read', $s['message'] );
	}
);

scvx_test(
	'GEO robots: reads the physical file, else the filtered virtual default; discouraging search engines reads as blocked',
	function () {
		scvx_reset_options();
		update_option( 'blog_public', 1 );
		$site = new GeoSite();

		$v = $site->read_robots_txt();
		assert_same( 'virtual', $v['source'] );
		assert_contains( 'Disallow: /wp-admin/', $v['text'] );

		add_filter( 'robots_txt', fn( $out ) => $out . "\nUser-agent: GPTBot\nDisallow: /\n" );
		assert_same( 'blocked', scvx_geo_status( $site->robots_report()['results'], 'GPTBot' ), 'plugin-added virtual rules are seen' );
		$GLOBALS['scvx_filters']['robots_txt'] = array();

		update_option( 'blog_public', 0 );
		assert_same( 'fail', $site->robots_report()['summary']['status'], 'Settings > Reading "discourage" blocks everything' );
		update_option( 'blog_public', 1 );

		$file = ABSPATH . 'robots.txt';
		file_put_contents( $file, "User-agent: PerplexityBot\nDisallow: /\n" );
		try {
			$f = $site->read_robots_txt();
			assert_same( 'file', $f['source'] );
			assert_same( 'fail', $site->robots_report()['summary']['status'] );
		} finally {
			unlink( $file );
		}
	}
);

// ---------------------------------------------------------------------
// Page signals
// ---------------------------------------------------------------------

scvx_test(
	'GEO scanner: reports paragraph length/position, lists, tables and JSON-LD types',
	function () {
		$html = '<p>' . scvx_words( 30 ) . '</p><h2>What is it?</h2><p>' . scvx_words( 20 ) . '</p><p>' . scvx_words( 90 ) . '</p>'
			. '<ul><li>a</li><li>b</li></ul><ul><li>only one</li></ul><ol><li>1</li><li>2</li><li>3</li></ol>'
			. '<table><tr><td>x</td></tr><tr><td>y</td></tr></table><table><tr><td>one row</td></tr></table>'
			. '<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"FAQPage"},{"@type":["Article","NewsArticle"]}]}</script>'
			. '<script type="application/ld+json">not json</script>';
		$r = ( new ContentScanner() )->analyze( $html );

		assert_same( 2, $r['list_count'], 'one-item list ignored' );
		assert_same( 1, $r['table_count'], 'single-row table ignored' );
		assert_same( array( 'FAQPage', 'Article', 'NewsArticle' ), $r['jsonld_types'] );
		assert_same( 30, $r['paragraphs'][0]['words'] );
		assert_true( true === $r['paragraphs'][0]['is_lead'] && false === $r['paragraphs'][0]['after_heading'] );
		assert_true( true === $r['paragraphs'][1]['after_heading'] && false === $r['paragraphs'][2]['after_heading'] );

		$empty = ( new ContentScanner() )->analyze( '' );
		assert_same( array(), $empty['paragraphs'] );
		assert_same( array( 0, 0, array() ), array( $empty['list_count'], $empty['table_count'], $empty['jsonld_types'] ) );
	}
);

scvx_test(
	'GEO analyzer: a page with every detectable signal passes all checks and scores 100',
	function () {
		$html = '<p>' . scvx_words( 30 ) . '</p><h2>How does it work?</h2><p>' . scvx_words( 25 ) . '</p><h2>Why use it?</h2><p>' . scvx_words( 25 ) . '</p>'
			. '<ul><li>a</li><li>b</li></ul><p>' . scvx_words( 300 ) . '</p>';
		$s   = ( new ContentScanner() )->analyze( $html );
		$r   = GeoAnalyzer::analyze( $s, array( 'post_type' => 'post', 'modified_ts' => $GLOBALS['scvx_geo_now'] - 30 * DAY_IN_SECONDS, 'now' => $GLOBALS['scvx_geo_now'], 'fresh_months' => 12, 'schema_types' => array( 'BlogPosting', 'FAQPage' ) ) );

		assert_same(
			array( 'direct_answer' => 'pass', 'question_headings' => 'pass', 'lists_tables' => 'pass', 'freshness' => 'pass', 'article_schema' => 'pass', 'faq_howto_schema' => 'pass' ),
			scvx_geo_statuses( $r )
		);
		assert_same( 100, $r['score'] );
	}
);

scvx_test(
	'GEO analyzer: a long, unstructured, stale post with no schema scores low and every miss has fix guidance',
	function () {
		$s = ( new ContentScanner() )->analyze( '<p>' . scvx_words( 400 ) . '</p>' );
		$r = GeoAnalyzer::analyze( $s, array( 'post_type' => 'post', 'modified_ts' => $GLOBALS['scvx_geo_now'] - 5 * 365 * DAY_IN_SECONDS, 'now' => $GLOBALS['scvx_geo_now'], 'fresh_months' => 12, 'schema_types' => array( 'WebPage' ) ) );

		assert_same(
			array( 'direct_answer' => 'warn', 'question_headings' => 'warn', 'lists_tables' => 'warn', 'freshness' => 'fail', 'article_schema' => 'warn', 'faq_howto_schema' => 'info' ),
			scvx_geo_statuses( $r ),
			'lead paragraph is 400 words (too long); FAQ markup is not applicable'
		);
		// (50*25 + 50*15 + 50*15 + 0*20 + 50*15) / 90 = 3500/90.
		assert_same( 39, $r['score'] );

		foreach ( $r['checks'] as $c ) {
			assert_true( '' !== $c['message'], "{$c['id']} explains its result" );
			if ( in_array( $c['status'], array( 'warn', 'fail' ), true ) ) {
				assert_true( '' !== $c['fix'], "{$c['id']} has fix guidance" );
			}
		}
	}
);

scvx_test(
	'GEO analyzer: checks that cannot run are marked unavailable and excluded from the score',
	function () {
		$s = ( new ContentScanner() )->analyze( '<p>' . scvx_words( 30 ) . '</p><h2>What is it?</h2><p>' . scvx_words( 25 ) . '</p>' );
		$r = GeoAnalyzer::analyze( $s, array( 'post_type' => 'post', 'now' => $GLOBALS['scvx_geo_now'], 'schema_types' => null ) );
		$st = scvx_geo_statuses( $r );

		assert_same( 'unavailable', $st['freshness'], 'no modified date' );
		assert_same( 'unavailable', $st['article_schema'], 'schema not inspectable' );
		assert_same( 'unavailable', $st['faq_howto_schema'] );
		assert_same( 'info', $st['lists_tables'], 'short page' );
		foreach ( $r['checks'] as $c ) {
			if ( 'unavailable' === $c['status'] ) {
				assert_true( strlen( $c['message'] ) > 20, 'says why it is unavailable' );
			}
		}
		// Only direct_answer + question_headings scored -> below the minimum, so no score is invented.
		assert_same( null, $r['score'] );

		$none = GeoAnalyzer::analyze( ( new ContentScanner() )->analyze( '' ), array( 'schema_types' => null ) );
		assert_same( 'unavailable', scvx_geo_statuses( $none )['direct_answer'] );
		assert_same( null, $none['score'] );
	}
);

scvx_test(
	'GEO analyzer: JSON-LD inside the content counts even when the plugin schema is unavailable',
	function () {
		$html = '<p>' . scvx_words( 30 ) . '</p><script type="application/ld+json">{"@type":"FAQPage"}</script>';
		$r    = GeoAnalyzer::analyze( ( new ContentScanner() )->analyze( $html ), array( 'post_type' => 'page', 'schema_types' => null ) );
		assert_same( 'pass', scvx_geo_statuses( $r )['faq_howto_schema'] );
	}
);

scvx_test(
	'GEO analyzer: freshness thresholds follow the configured window',
	function () {
		$now  = $GLOBALS['scvx_geo_now'];
		$s    = ( new ContentScanner() )->analyze( '<p>' . scvx_words( 30 ) . '</p>' );
		$stat = function ( int $days, int $fresh ) use ( $s, $now ) {
			return scvx_geo_statuses( GeoAnalyzer::analyze( $s, array( 'modified_ts' => $now - $days * DAY_IN_SECONDS, 'now' => $now, 'fresh_months' => $fresh ) ) )['freshness'];
		};
		assert_same( 'pass', $stat( 180, 12 ) );
		assert_same( 'warn', $stat( 540, 12 ) );
		assert_same( 'fail', $stat( 900, 12 ) );
		assert_same( 'pass', $stat( 540, 24 ), 'larger window' );
	}
);

scvx_test(
	'GEO analyzer: question headings are recognised by "?" or a question word, ignoring H1 and look-alikes',
	function () {
		$s = ( new ContentScanner() )->analyze( '<h1>What is the title?</h1><h2>How does X work?</h2><h2>What is Y</h2><h3>Is it worth it</h3><h2>Pricing</h2><h2>Island hopping</h2><h2>Do</h2>' );
		assert_same( 4, GeoAnalyzer::question_heading_count( $s ), 'How..?, What is Y, Is it.., Do' );
	}
);

scvx_test(
	'GEO analyzer: FAQ markup is suggested only when several headings are questions',
	function () {
		$two = ( new ContentScanner() )->analyze( '<p>' . scvx_words( 30 ) . '</p><h2>What is A?</h2><p>x</p><h2>Why B?</h2><p>y</p>' );
		$one = ( new ContentScanner() )->analyze( '<p>' . scvx_words( 30 ) . '</p><h2>What is A?</h2><p>x</p>' );
		$ctx = array( 'post_type' => 'post', 'schema_types' => array( 'BlogPosting' ) );
		assert_same( 'warn', scvx_geo_statuses( GeoAnalyzer::analyze( $two, $ctx ) )['faq_howto_schema'] );
		assert_same( 'info', scvx_geo_statuses( GeoAnalyzer::analyze( $one, $ctx ) )['faq_howto_schema'] );
	}
);

scvx_test(
	'GEO wording: described as a heuristic; no result or guidance text promises or predicts citations',
	function () {
		assert_contains( 'heuristic', GeoAnalyzer::disclaimer() );
		assert_contains( 'does not measure or predict', GeoAnalyzer::disclaimer() );

		$texts = array( GeoAnalyzer::disclaimer() );
		foreach ( array(
			'<p>' . scvx_words( 400 ) . '</p>',
			'<p>' . scvx_words( 30 ) . '</p><h2>What is A?</h2><p>' . scvx_words( 20 ) . '</p><ul><li>a</li><li>b</li></ul>',
		) as $html ) {
			foreach ( array( null, array( 'WebPage' ), array( 'FAQPage', 'Article' ) ) as $types ) {
				foreach ( GeoAnalyzer::analyze( ( new ContentScanner() )->analyze( $html ), array( 'post_type' => 'post', 'modified_ts' => 1, 'now' => $GLOBALS['scvx_geo_now'], 'schema_types' => $types ) )['checks'] as $c ) {
					$texts[] = $c['message'] . ' ' . $c['fix'];
				}
			}
		}
		foreach ( GeoRobots::evaluate( "User-agent: *\nDisallow: /\n" ) as $row ) {
			$texts[] = $row['reason'];
		}
		$texts[] = GeoRobots::summarize( GeoRobots::evaluate( "User-agent: *\nDisallow: /\n" ) )['message'];

		foreach ( $texts as $t ) {
			assert_true( 0 === preg_match( '/guarantee|will (be )?cited|get cited|ensure (you|your)|boost (your )?(rank|citation)|more citations/i', $t ), 'no citation promise in: ' . $t );
		}
	}
);

// ---------------------------------------------------------------------
// Roll-up + settings
// ---------------------------------------------------------------------

scvx_test(
	'GEO summary: site score is 80% page average + 20% robots; unavailable robots leaves the page average; no scored pages -> null',
	function () {
		$page = static fn( int $score, array $statuses ) => array(
			'score'  => $score,
			'checks' => array_map( static fn( $id, $st ) => array( 'id' => $id, 'status' => $st ), array_keys( $statuses ), $statuses ),
		);
		$acc = array();
		$acc = GeoSite::accumulate( $acc, $page( 80, array( 'freshness' => 'pass', 'article_schema' => 'unavailable' ) ) );
		$acc = GeoSite::accumulate( $acc, $page( 40, array( 'freshness' => 'fail', 'article_schema' => 'unavailable' ) ) );
		$acc = GeoSite::accumulate( $acc, array( 'score' => null, 'checks' => array( array( 'id' => 'freshness', 'status' => 'unavailable' ) ) ) );

		$pass = array( 'summary' => array( 'status' => 'pass', 'message' => 'm', 'fix' => '' ), 'results' => array(), 'source' => 'virtual' );
		$fail = array( 'summary' => array( 'status' => 'fail', 'message' => 'm', 'fix' => 'f' ), 'results' => array(), 'source' => 'file' );
		$na   = array( 'summary' => array( 'status' => 'unavailable', 'message' => 'm', 'fix' => '' ), 'results' => array(), 'source' => 'unreadable' );

		$s = GeoSite::summarize( $acc, $pass );
		assert_same( 2, $s['pages_scored'] );
		assert_same( 3, $s['pages_total'] );
		assert_same( 68, $s['score'], '(60*80 + 100*20)/100' );
		assert_same( 48, GeoSite::summarize( $acc, $fail )['score'], '(60*80 + 0*20)/100' );
		assert_same( 60, GeoSite::summarize( $acc, $na )['score'], 'robots unavailable: not guessed' );
		assert_same( 50, $s['pillars']['freshness']['score'] );
		assert_same( 1, $s['pillars']['freshness']['unavailable'] );
		assert_same( null, $s['pillars']['article_schema']['score'], 'pillar with no evaluable pages has no score' );
		assert_same( 2, $s['pillars']['article_schema']['unavailable'] );
		assert_contains( 'heuristic', $s['disclaimer'] );

		assert_same( null, GeoSite::summarize( array(), $pass )['score'], 'no pages scored -> no score' );
	}
);

scvx_test(
	'GEO settings: enabled by default; freshness window validated and clamped on save',
	function () {
		scvx_reset_options();
		assert_same( array( 'enabled' => true, 'fresh_months' => 12 ), GeoSite::settings() );

		$m = new ReflectionMethod( Settings::class, 'sanitize_content' );
		$m->setAccessible( true );
		$c = $m->invoke( new Settings(), array( 'focus_keyword_enabled' => '1', 'geo_fresh_months' => '999' ) );
		assert_same( 60, $c['geo_fresh_months'] );
		assert_same( false, $c['geo_enabled'], 'unchecked box disables' );
		assert_same( 1, $m->invoke( new Settings(), array( 'geo_fresh_months' => '0' ) )['geo_fresh_months'] );

		update_option( Settings::OPTION, array( 'content' => array( 'geo_enabled' => false ) ) );
		assert_same( false, GeoSite::settings()['enabled'] );
	}
);
