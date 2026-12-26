<?php
/**
 * Data-sharing transparency: inventory, per-data-type opt-outs enforced in
 * the prompts that reach the provider, and a request log that cannot hold
 * content, credentials or personal data.
 */

use Scvx\AI\AIClient;
use Scvx\AI\AIProviderManager;
use Scvx\AI\Generators\AltTextGenerator;
use Scvx\AI\Generators\KeywordSuggester;
use Scvx\AI\Generators\MetaDescriptionGenerator;
use Scvx\AI\Generators\SchemaAIGenerator;
use Scvx\AI\Generators\TitleGenerator;
use Scvx\AI\PromptManager;
use Scvx\AI\UsageTracker;
use Scvx\Admin\Settings;
use Scvx\DataSharing\Inventory;
use Scvx\DataSharing\Logger;
use Scvx\DataSharing\Policy;

if ( ! function_exists( 'wp_doing_cron' ) ) {
	function wp_doing_cron() {
		return false;
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) {
		return abs( (int) $v );
	}
}

const SCVX_DS_KEY = 'test-key-not-real';

/**
 * Fresh state with a fake provider registered as a known destination.
 *
 * @param string[] $opt_out Data type ids to opt out of.
 */
function scvx_ds_setup( array $opt_out = array() ): array {
	list( $m, $p, $u ) = scvx_ai_setup();
	$GLOBALS['scvx_filters']['scvx/data_sharing_destinations'] = array();
	add_filter(
		'scvx/data_sharing_destinations',
		function ( $d ) {
			$d['fake'] = array( 'label' => 'Fake', 'host' => 'fake.test', 'endpoint' => 'https://fake.test/v1/', 'data_types' => Inventory::data_type_ids(), 'opt_out' => true );
			return $d;
		}
	);
	$opts                       = get_option( 'scvx_settings' );
	$opts['privacy']            = array( 'ai_exclude' => $opt_out, 'log_enabled' => true );
	update_option( 'scvx_settings', $opts );

	$post               = scvx_make_post( 1 );
	$post->post_title   = 'Secret Title ZZZ';
	$post->post_excerpt = 'EXCERPT-NEEDLE sentence about cats.';
	$post->post_content = 'BODY-NEEDLE ' . str_repeat( 'lorem ipsum ', 30 );
	update_post_meta( 1, '_scvx_focus_keyword', 'kw-needle' );

	return array( $m, $p, $u );
}

/** Everything the provider received for the last call (system + user prompt + options). */
function scvx_ds_sent(): string {
	$call = end( Scvx_Fake_Provider::$calls );
	return $call[0] . "\n" . $call[1] . "\n" . json_encode( $call[2] );
}

function scvx_ds_ok(): Scvx\AI\AIResponse {
	return scvx_ai_reply( json_encode( array( 'keywords' => array(), '@type' => 'Article' ) ) );
}

/** Run every prompt-building generator once. */
function scvx_ds_run_all( $m, $p, $u ): string {
	$sent = '';
	foreach ( array(
		fn() => ( new TitleGenerator( $m, $p, $u ) )->generate_for_post( 1 ),
		fn() => ( new MetaDescriptionGenerator( $m, $p, $u ) )->generate_for_post( 1 ),
		fn() => ( new KeywordSuggester( $m, $p, $u ) )->generate_for_post( 1 ),
		fn() => ( new SchemaAIGenerator( $m, $p, $u ) )->generate_for_post( 1 ),
	) as $run ) {
		Scvx_Fake_Provider::$queue[] = scvx_ds_ok();
		$run();
		$sent .= scvx_ds_sent();
	}
	scvx_make_post( 50, 'attachment' )->post_title = 'photo';
	Scvx_Fake_Provider::$queue[] = scvx_ai_reply( 'a cat' );
	( new AltTextGenerator( $m, $p, $u ) )->generate_for_attachment( 50, 1 );

	return $sent . scvx_ds_sent();
}

scvx_test(
	'Data sharing defaults: nothing opted out, logging on, and every data type is sent as before',
	function () {
		list( $m, $p, $u ) = scvx_ds_setup();
		assert_same( array(), Policy::excluded_types() );
		assert_true( Policy::logging_enabled() );

		$all = scvx_ds_run_all( $m, $p, $u );
		foreach ( array( 'Secret Title ZZZ', 'EXCERPT-NEEDLE', 'Example Site', 'http://example.test/?p=1', 'Author: Author', '2026-01-01T00:00:00', 'photo-of-a-cat.jpg' ) as $needle ) {
			assert_contains( $needle, $all, "default prompts include {$needle}" );
		}
		$bundle = $p->for_title( array( 'content_title' => 'T', 'focus_keyword' => 'kw-needle' ) );
		assert_contains( 'kw-needle', $bundle['user'] );
		assert_true( $bundle['payload']['fields']['focus_keyword'] > 0 );
	}
);

scvx_test(
	'Opt-out: each data type is removed from the prompt the provider receives and recorded as left out',
	function () {
		$matrix = array(
			'page_title'      => array( 'Secret Title ZZZ', 'title' ),
			'content_excerpt' => array( 'EXCERPT-NEEDLE', 'title' ),
			'focus_keyword'   => array( 'kw-needle', 'prompt' ),
			'site_identity'   => array( 'Example Site', 'title' ),
			'page_url'        => array( 'http://example.test/?p=1', 'schema' ),
			'author_name'     => array( 'Author: Author', 'schema' ),
			'dates'           => array( '2026-01-01T00:00:00', 'schema' ),
			'file_name'       => array( 'photo-of-a-cat.jpg', 'alt' ),
		);

		foreach ( $matrix as $type => list( $needle, $generator ) ) {
			list( $m, $p, $u ) = scvx_ds_setup( array( $type ) );
			Scvx_Fake_Provider::$queue[] = scvx_ds_ok();

			if ( 'prompt' === $generator ) {
				// The test container has no MetaRepository service, so generators send no focus
				// keyword here; feed one straight to the prompt builder instead.
				$bundle = $p->for_title( array( 'content_title' => 'T', 'focus_keyword' => 'kw-needle' ) );
				assert_true( false === strpos( $bundle['user'], 'kw-needle' ), 'focus_keyword: not in the prompt' );
				assert_same( array( 'focus_keyword' ), $bundle['payload']['omitted'] );
				assert_true( ! isset( $bundle['payload']['fields']['focus_keyword'] ) );
				continue;
			} elseif ( 'title' === $generator ) {
				( new TitleGenerator( $m, $p, $u ) )->generate_for_post( 1 );
			} elseif ( 'schema' === $generator ) {
				( new SchemaAIGenerator( $m, $p, $u ) )->generate_for_post( 1 );
			} else {
				scvx_make_post( 50, 'attachment' )->post_title = 'photo';
				( new AltTextGenerator( $m, $p, $u ) )->generate_for_attachment( 50, 1 );
			}

			assert_true( false === strpos( scvx_ds_sent(), $needle ), "{$type}: '{$needle}' must not reach the provider" );

			$log = Logger::entries();
			$e   = end( $log );
			assert_true( in_array( $type, $e['omitted'], true ), "{$type}: recorded as omitted" );
			assert_true( ! isset( $e['sent'][ $type ] ), "{$type}: not listed as sent" );
		}
	}
);

scvx_test(
	'Opt-out: the full page text is dropped from content-analysis prompts, and everything else still goes',
	function () {
		scvx_ds_setup( array( 'page_body' ) );
		$ctx = array( 'content_title' => 'T', 'body' => 'BODY-NEEDLE text', 'focus_keyword' => 'kw' );

		$out = ( new PromptManager() )->for_content_analysis( $ctx );
		assert_true( false === strpos( $out['user'], 'BODY-NEEDLE' ) );
		assert_contains( 'Content Title: T', $out['user'] );
		assert_same( array( 'page_body' ), $out['payload']['omitted'] );

		scvx_ds_setup();
		$out = ( new PromptManager() )->for_content_analysis( $ctx );
		assert_contains( 'BODY-NEEDLE', $out['user'] );
		assert_true( isset( $out['payload']['fields']['page_body'] ) );
	}
);

scvx_test(
	'Opt-out: with everything opted out no paid request is made, and the user is told why',
	function () {
		foreach ( array( Inventory::data_type_ids(), array_values( array_diff( Inventory::data_type_ids(), array( 'site_identity' ) ) ) ) as $opt_out ) {
			list( $m, $p, $u ) = scvx_ds_setup( $opt_out );
			foreach ( array( TitleGenerator::class, MetaDescriptionGenerator::class, KeywordSuggester::class, SchemaAIGenerator::class ) as $generator ) {
				$result = ( new $generator( $m, $p, $u ) )->generate_for_post( 1 );
				assert_same( 'scvx_nothing_to_send', is_wp_error( $result ) ? $result->get_error_code() : 'sent', $generator );
			}
			scvx_make_post( 50, 'attachment' );
			$result = ( new AltTextGenerator( $m, $p, $u ) )->generate_for_attachment( 50, 1 );
			assert_same( 'scvx_nothing_to_send', is_wp_error( $result ) ? $result->get_error_code() : 'sent' );
			assert_same( array(), Scvx_Fake_Provider::$calls );
		}
	}
);

scvx_test(
	'Opt-out coverage guard: every field PromptManager can render belongs to an opt-out data type',
	function () {
		$source = file_get_contents( SCVX_DIR . 'includes/AI/PromptManager.php' );
		preg_match_all( '/render_context\(\s*\$context,\s*array\(([^)]*)\)/', $source, $calls );
		preg_match_all( '/\$context\[\s*\'([a-z_]+)\'\s*\]/', $source, $direct );

		$fields = array();
		foreach ( $calls[1] as $list ) {
			preg_match_all( "/'([a-z_]+)'/", $list, $m );
			$fields = array_merge( $fields, $m[1] );
		}
		$fields = array_unique( array_merge( $fields, $direct[1] ) );
		$fields = array_diff( $fields, array( 'schema_type' ) ); // Chosen by the admin, not site data.

		assert_true( count( $fields ) >= 8, 'found the prompt fields' );
		$map = Inventory::field_map();
		foreach ( $fields as $field ) {
			assert_true( isset( $map[ $field ] ), "prompt field '{$field}' has no data type, so it could not be opted out" );
		}

		// A field must belong to exactly one type.
		$seen = array();
		foreach ( Inventory::data_types() as $id => $type ) {
			foreach ( $type['fields'] as $field ) {
				assert_true( ! isset( $seen[ $field ] ), "field {$field} listed twice" );
				$seen[ $field ] = $id;
			}
		}
	}
);

scvx_test(
	'Log: records endpoint, purpose, outcome and per-type sizes - and nothing from the content, key or author',
	function () {
		list( $m, $p, $u ) = scvx_ds_setup();
		Scvx_Fake_Provider::$queue[] = scvx_ds_ok();
		( new SchemaAIGenerator( $m, $p, $u ) )->generate_for_post( 1 );

		$log = Logger::entries();
		assert_same( 1, count( $log ) );
		$e = $log[0];
		assert_same( 'fake', $e['destination'] );
		assert_same( 'https://fake.test/v1/', $e['endpoint'] );
		assert_same( 'schema_generation', $e['purpose'] );
		assert_same( 'ok', $e['outcome'] );
		assert_same( 'admin_request', $e['trigger'] );
		assert_true( $e['sent']['page_title'] > 0 && $e['sent']['author_name'] > 0 && $e['sent']['page_url'] > 0, 'sizes by data type' );
		assert_same( array(), $e['omitted'] );

		$dump = json_encode( get_option( Logger::OPTION ) );
		foreach ( array( 'Secret Title ZZZ', 'EXCERPT-NEEDLE', 'BODY-NEEDLE', 'lorem', 'kw-needle', SCVX_DS_KEY, 'Author', 'example.test/?p=1', 'Example Site' ) as $secret ) {
			assert_true( false === strpos( $dump, $secret ), "log must not contain '{$secret}'" );
		}
	}
);

scvx_test(
	'Log: a provider error stores only the error code, never the message (which could echo a key or prompt)',
	function () {
		list( $m, $p, $u ) = scvx_ds_setup();
		Scvx_Fake_Provider::$queue[] = new WP_Error( 'scvx_ai_client_error', 'Incorrect API key ' . SCVX_DS_KEY . ' for prompt BODY-NEEDLE' );
		( new TitleGenerator( $m, $p, $u ) )->generate_for_post( 1 );

		$e = Logger::entries()[0];
		assert_same( 'error', $e['outcome'] );
		assert_same( 'scvx_ai_client_error', $e['error_code'] );
		$dump = json_encode( $e );
		assert_true( false === strpos( $dump, SCVX_DS_KEY ) && false === strpos( $dump, 'BODY-NEEDLE' ) );
	}
);

scvx_test(
	'Log: hostile entries are reduced to the whitelist - bodies, credentials, personal data and URL secrets cannot be stored',
	function () {
		scvx_ds_setup();
		Logger::record(
			array(
				'destination' => 'fake',
				'endpoint'    => 'https://user:pass@fake.test/v1/models?key=SUPERSECRET&x=1#frag',
				'method'      => 'post',
				'purpose'     => 'Title generation: for john@example.com',
				'sent'        => array( 'page_title' => 12, 'api_key' => 99, 'bogus' => 5 ),
				'omitted'     => array( 'author_name', 'not-a-type' ),
				'body'        => 'FULL PAGE BODY',
				'prompt'      => 'You are... BODY-NEEDLE',
				'api_key'     => SCVX_DS_KEY,
				'headers'     => array( 'Authorization' => 'Bearer ' . SCVX_DS_KEY ),
				'author'      => 'Jane Doe',
				'user_id'     => 7,
				'email'       => 'jane@example.com',
				'url'         => 'https://example.test/private-page/',
				'response'    => 'model output text',
			)
		);

		$e = Logger::entries()[0];
		assert_same( array( 'time', 'destination', 'endpoint', 'method', 'purpose', 'trigger', 'outcome', 'status', 'error_code', 'sent', 'omitted' ), array_keys( $e ), 'only whitelisted keys' );
		assert_same( 'https://fake.test/v1/models', $e['endpoint'], 'no userinfo, query or fragment' );
		assert_same( 'POST', $e['method'] );
		assert_same( array( 'page_title' => 12 ), $e['sent'], 'unknown data types dropped' );
		assert_same( array( 'author_name' ), $e['omitted'] );
		assert_true( 1 === preg_match( '/^[a-z0-9_-]*$/', $e['purpose'] ), 'purpose is a slug, not free text' );

		$dump = json_encode( $e );
		foreach ( array( 'SUPERSECRET', 'user:pass', SCVX_DS_KEY, 'Jane', 'jane@', 'john@', 'FULL PAGE BODY', 'model output', 'private-page', 'BODY-NEEDLE', 'Bearer' ) as $secret ) {
			assert_true( false === strpos( $dump, $secret ), "'{$secret}' must not be stored" );
		}

		Logger::record( array( 'destination' => 'not-in-inventory', 'purpose' => 'x' ) );
		assert_same( 1, count( Logger::entries() ), 'unknown destinations are not logged' );
	}
);

scvx_test(
	'Log: add-on prompts not built by PromptManager are logged only as an unclassified size, and the internal summary never reaches the provider',
	function () {
		list( $m ) = scvx_ds_setup( array( 'author_name' ) );
		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( 'ok' );
		$m->generate( 'seo_autopilot', 'system text', 'user text with RAW-ADDON-CONTENT', array( 'json' => true ) );

		$e = Logger::entries()[0];
		assert_same( 'seo_autopilot', $e['purpose'] );
		assert_same( array( Inventory::UNCLASSIFIED => strlen( 'system text' ) + strlen( 'user text with RAW-ADDON-CONTENT' ) ), $e['sent'] );
		assert_true( false === strpos( json_encode( $e ), 'RAW-ADDON-CONTENT' ) );

		$options = end( Scvx_Fake_Provider::$calls )[2];
		assert_true( ! array_key_exists( 'payload_summary', $options ), 'log metadata is stripped before the provider call' );
	}
);

scvx_test(
	'Log: logging can be switched off; entries are capped at 200 and pruned after 30 days; clear empties it',
	function () {
		scvx_ds_setup();
		$entry = array( 'destination' => 'fake', 'purpose' => 'title_generation', 'sent' => array( 'page_title' => 1 ) );

		for ( $i = 0; $i < 230; $i++ ) {
			Logger::record( $entry );
		}
		assert_same( Logger::MAX_ENTRIES, count( Logger::entries() ) );

		Logger::record( $entry + array( 'time' => time() - 31 * DAY_IN_SECONDS ) );
		$old = array_filter( Logger::entries(), fn( $e ) => $e['time'] < time() - 30 * DAY_IN_SECONDS );
		assert_same( array(), $old, 'entries older than 30 days are pruned on write' );

		Logger::clear();
		assert_same( array(), Logger::entries() );

		$opts                         = get_option( 'scvx_settings' );
		$opts['privacy']['log_enabled'] = false;
		update_option( 'scvx_settings', $opts );
		Logger::record( $entry );
		assert_same( array(), Logger::entries(), 'nothing recorded while logging is off' );
	}
);

scvx_test(
	'Inventory: AI destinations match the hosts the AI client actually targets; add-ons can register more; types cover personal data',
	function () {
		scvx_reset_options();
		$dest = Inventory::destinations();
		assert_same( array( 'openai', 'gemini', 'anthropic', 'google_oauth', 'google_sc', 'google_ga4', 'google_pagespeed' ), array_keys( $dest ), 'Free has exactly these outbound destinations' );

		foreach ( $dest as $id => $d ) {
			if ( in_array( $id, array( 'openai', 'gemini', 'anthropic' ), true ) ) {
				assert_same( 60, AIClient::increase_timeout_for_ai_hosts( 10, 'https://' . $d['host'] . '/x' ), "{$id}: host is one the AI client treats as an AI host" );
			}
			assert_true( 0 === strpos( $d['endpoint'], 'https://' . $d['host'] ), "{$id}: endpoint on its host" );
			assert_true( '' !== $d['trigger'] && '' !== $d['credentials'], "{$id}: says when it is called and what credentials it uses" );
		}

		add_filter( 'scvx/data_sharing_destinations', function ( $d ) { $d['addon-x'] = array( 'label' => 'X', 'host' => 'x.test', 'endpoint' => 'https://x.test/', 'source' => 'scanvexa-seo-pro' ); return $d; } );
		assert_true( isset( Inventory::destinations()['addon-x'] ) );
		assert_true( Inventory::data_types()['author_name']['personal'], 'author name flagged as personal data' );
	}
);

scvx_test(
	'Settings: opt-out list is whitelisted to known data types; the log toggle is saved',
	function () {
		scvx_reset_options();
		$m = new ReflectionMethod( Settings::class, 'sanitize_privacy' );
		$m->setAccessible( true );

		$c = $m->invoke( new Settings(), array( 'ai_exclude' => array( 'author_name', 'page_url', 'evil', '<b>x</b>' ) ) );
		assert_same( array( 'page_url', 'author_name' ), $c['ai_exclude'] );
		assert_same( false, $c['log_enabled'], 'unchecked box turns logging off' );
		assert_same( true, $m->invoke( new Settings(), array( 'log_enabled' => '1' ) )['log_enabled'] );
		assert_same( array(), $m->invoke( new Settings(), array() )['ai_exclude'] );
	}
);
