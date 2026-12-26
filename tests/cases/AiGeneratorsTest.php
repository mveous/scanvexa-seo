<?php
/**
 * AI output validation and provider failure handling, using a fake provider
 * (no network, no real API key).
 */

use Scvx\AI\AIProviderInterface;
use Scvx\AI\AIProviderManager;
use Scvx\AI\AIResponse;
use Scvx\AI\Generators\AltTextGenerator;
use Scvx\AI\Generators\KeywordSuggester;
use Scvx\AI\Generators\MetaDescriptionGenerator;
use Scvx\AI\Generators\SchemaAIGenerator;
use Scvx\AI\Generators\TitleGenerator;
use Scvx\AI\PromptManager;
use Scvx\AI\Providers\AbstractProvider;
use Scvx\AI\UsageTracker;

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return 1;
	}
	function get_attached_file( $id ) {
		return '/uploads/2026/photo-of-a-cat.jpg';
	}
	function wp_basename( $p ) {
		return basename( $p );
	}
}

/** Scripted provider: returns whatever the test queued, records what it was asked. */
final class Scvx_Fake_Provider implements AIProviderInterface {
	/** @var array<int,AIResponse|WP_Error> */
	public static array $queue = array();
	public static array $calls = array();

	public function __construct( private string $api_key ) {}
	public function get_id(): string { return 'fake'; }
	public function get_label(): string { return 'Fake'; }
	public function get_models(): array { return array( 'fake-1' => 'Fake 1' ); }
	public function get_default_model(): string { return 'fake-1'; }
	public function validate_api_key( string $api_key ) {
		return true;
	}
	public function generate( string $system_prompt, string $user_prompt, array $options = array() ) {
		self::$calls[] = array( $system_prompt, $user_prompt, $options, $this->api_key );
		return array_shift( self::$queue ) ?? new WP_Error( 'scvx_ai_empty_response', 'queue empty' );
	}
}

function scvx_ai_setup(): array {
	scvx_reset_options();
	Scvx_Fake_Provider::$queue = array();
	Scvx_Fake_Provider::$calls = array();
	update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'fake', 'monthly_request_limit' => 0 ) ) );

	$usage   = new UsageTracker();
	$manager = new AIProviderManager( $usage );
	$manager->register_provider( 'fake', Scvx_Fake_Provider::class );
	$ref = new ReflectionMethod( $manager, 'persist_api_key' );
	$ref->setAccessible( true );
	$ref->invoke( $manager, 'fake', 'test-key-not-real' );

	return array( $manager, new PromptManager(), $usage );
}

function scvx_ai_reply( string $text, string $model = 'fake-1' ): AIResponse {
	return new AIResponse( content: $text, prompt_tokens: 10, completion_tokens: 5, provider: 'fake', model: $model );
}

scvx_test(
	'AI default selects a cheaper priced fallback and requires a choice when every price is unknown',
	function () {
		$provider = new class( 'test-key' ) extends AbstractProvider {
			public array $models = array();
			public function get_id(): string { return 'openai'; }
			public function get_label(): string { return 'OpenAI'; }
			public function get_models(): array { return $this->models; }
			protected function default_model_patterns(): array { return array( '/-mini$/' ); }
			protected function ai_client_provider_class(): string { throw new LogicException( 'SDK must not be called' ); }
			protected function make_authentication( string $api_key ): \WordPress\AiClient\Providers\Http\Contracts\RequestAuthenticationInterface {
				throw new LogicException( 'SDK must not be called' );
			}
			public function generate( string $system_prompt, string $user_prompt, array $options = array() ) {
				throw new LogicException( 'No paid request expected' );
			}
		};
		$provider->models = array_fill_keys( array( 'unpriced-model', 'gpt-5.5-pro', 'gpt-5.4', 'gpt-5.1-2026-01-01' ), '' );
		assert_same( 'gpt-5.1-2026-01-01', $provider->get_default_model() );

		$provider->models['gpt-5.4-mini'] = '';
		assert_same( 'gpt-5.4-mini', $provider->get_default_model() );

		$provider->models = array( 'unpriced-model' => 'New model' );
		assert_same( '', $provider->get_default_model() );
	}
);

scvx_test(
	'AI title: quotes and whitespace stripped, length capped at 70',
	function () {
		list( $m, $p, $u ) = scvx_ai_setup();
		scvx_make_post( 1 );
		$g = new TitleGenerator( $m, $p, $u );

		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( "\n  \"A Good Title\"  \n" );
		assert_same( 'A Good Title', $g->generate_for_post( 1 ) );

		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( str_repeat( 'long ', 40 ) );
		assert_true( mb_strlen( $g->generate_for_post( 1 ) ) <= 70 );
	}
);

scvx_test(
	'AI title: markup in the reply is stripped before it can be saved',
	function () {
		list( $m, $p, $u ) = scvx_ai_setup();
		scvx_make_post( 1 );
		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( '<script>alert(1)</script>Safe Title' );
		$t = ( new TitleGenerator( $m, $p, $u ) )->generate_for_post( 1 );
		assert_true( false === strpos( $t, '<' ), 'no tags' );
		assert_contains( 'Safe Title', $t );
	}
);

scvx_test(
	'AI meta description: capped at 165 characters',
	function () {
		list( $m, $p, $u ) = scvx_ai_setup();
		scvx_make_post( 1 );
		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( str_repeat( 'word ', 100 ) );
		assert_true( mb_strlen( ( new MetaDescriptionGenerator( $m, $p, $u ) )->generate_for_post( 1 ) ) <= 165 );
	}
);

scvx_test(
	'AI keywords: invalid JSON is rejected; bad enum values defaulted; tags stripped; max 10; empty entries skipped',
	function () {
		list( $m, $p, $u ) = scvx_ai_setup();
		scvx_make_post( 1 );
		$g = new KeywordSuggester( $m, $p, $u );

		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( 'not json at all' );
		$r = $g->generate_for_post( 1 );
		assert_true( is_wp_error( $r ) );
		assert_same( 'scvx_invalid_ai_response', $r->get_error_code() );

		$items = array( array( 'keyword' => '<b>seo audit</b>', 'intent' => 'EVIL', 'priority' => 'urgent' ), array( 'intent' => 'commercial' ), 'junk' );
		for ( $i = 0; $i < 14; $i++ ) {
			$items[] = array( 'keyword' => "kw {$i}", 'intent' => 'informational', 'priority' => 'high' );
		}
		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( json_encode( array( 'keywords' => $items ) ) );
		$out = $g->generate_for_post( 1 );

		assert_same( 'seo audit', $out[0]['keyword'] );
		assert_same( 'informational', $out[0]['intent'], 'unknown intent defaulted' );
		assert_same( 'medium', $out[0]['priority'], 'unknown priority defaulted' );
		assert_true( count( $out ) <= 10, 'capped at 10 (slice happens before filtering)' );
		foreach ( $out as $k ) {
			assert_true( '' !== $k['keyword'] );
		}
	}
);

scvx_test(
	'AI schema: invalid JSON rejected; script content stripped; @type forced; type name sanitised; url defaulted',
	function () {
		list( $m, $p, $u ) = scvx_ai_setup();
		scvx_make_post( 1 );
		$g = new SchemaAIGenerator( $m, $p, $u );

		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( '{broken' );
		assert_same( 'scvx_invalid_ai_response', $g->generate_for_post( 1 )->get_error_code() );

		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( json_encode( array( '@type' => 'Hacked', 'headline' => '<script>x</script>Hello', 'author' => array( 'name' => '<img src=x onerror=1>Bob' ) ) ) );
		$out = $g->generate_for_post( 1, 'Article<script>' );

		assert_same( 'Articlescript', $out['@type'], 'letters only; AI cannot override the requested type' );
		assert_true( false === strpos( json_encode( $out ), '<' ), 'no markup anywhere in the structure' );
		assert_same( 'http://example.test/?p=1', $out['url'] );
	}
);

scvx_test(
	'AI alt text: uses file name + context, capped at 125; missing attachment is an error',
	function () {
		list( $m, $p, $u ) = scvx_ai_setup();
		$att = scvx_make_post( 50, 'attachment' );
		scvx_make_post( 51 );
		$g = new AltTextGenerator( $m, $p, $u );

		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( str_repeat( 'cat ', 60 ) );
		$alt = $g->generate_for_attachment( 50, 51 );
		assert_true( mb_strlen( $alt ) <= 125 );
		assert_contains( 'photo-of-a-cat.jpg', Scvx_Fake_Provider::$calls[0][1], 'file name sent to the provider' );

		$err = $g->generate_for_attachment( 51 );
		assert_same( 'scvx_not_found', $err->get_error_code(), 'a post is not an attachment' );
		assert_same( 'scvx_not_found', $g->generate_for_attachment( 9999 )->get_error_code() );
	}
);

scvx_test(
	'AI failures: provider errors propagate unchanged and are never saved as content',
	function () {
		list( $m, $p, $u ) = scvx_ai_setup();
		scvx_make_post( 1 );

		Scvx_Fake_Provider::$queue[] = new WP_Error( 'scvx_ai_client_error', 'HTTP 429 rate limit' );
		$r = ( new TitleGenerator( $m, $p, $u ) )->generate_for_post( 1 );
		assert_true( is_wp_error( $r ) );
		assert_same( 'scvx_ai_client_error', $r->get_error_code() );

		Scvx_Fake_Provider::$queue[] = new WP_Error( 'scvx_ai_empty_response', 'empty' );
		assert_same( 'scvx_ai_empty_response', ( new MetaDescriptionGenerator( $m, $p, $u ) )->generate_for_post( 1 )->get_error_code() );

		assert_same( 'scvx_not_found', ( new TitleGenerator( $m, $p, $u ) )->generate_for_post( 424242 )->get_error_code() );
	}
);

scvx_test(
	'AI config: no provider / no key / unknown provider each return a clear error without calling anything',
	function () {
		scvx_reset_options();
		Scvx_Fake_Provider::$calls = array();
		$m = new AIProviderManager( new UsageTracker() );
		$m->register_provider( 'fake', Scvx_Fake_Provider::class );

		assert_same( 'scvx_no_provider', $m->generate( 'f', 's', 'u' )->get_error_code() );

		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'fake' ) ) );
		assert_same( 'scvx_no_key', $m->generate( 'f', 's', 'u' )->get_error_code() );

		update_option( AIProviderManager::CREDENTIALS_OPTION, array( 'nope' => \Scvx\Security\Encryption::encrypt( 'k' ) ) );
		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'nope' ) ) );
		assert_same( 'scvx_unknown_provider', $m->generate( 'f', 's', 'u' )->get_error_code() );

		assert_same( array(), Scvx_Fake_Provider::$calls, 'provider never invoked' );
	}
);

scvx_test(
	'AI config: the saved model is used unless the caller overrides it; the key reaches only the provider',
	function () {
		list( $m ) = scvx_ai_setup();
		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'fake', 'models' => array( 'fake' => 'fake-saved' ) ) ) );

		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( 'x' );
		$m->generate( 'f', 's', 'u' );
		assert_same( 'fake-saved', Scvx_Fake_Provider::$calls[0][2]['model'] );
		assert_same( 'test-key-not-real', Scvx_Fake_Provider::$calls[0][3] );

		Scvx_Fake_Provider::$queue[] = scvx_ai_reply( 'x' );
		$m->generate( 'f', 's', 'u', array( 'model' => 'explicit' ) );
		assert_same( 'explicit', Scvx_Fake_Provider::$calls[1][2]['model'] );
	}
);

scvx_test(
	'AI errors: the user gets a status and an instruction, never the text of the provider (it can hold part of the key)',
	function () {
		$ref = new ReflectionMethod( AbstractProvider::class, 'explain_error' );
		$ref->setAccessible( true );
		$provider = new Scvx\AI\Providers\OpenAIProvider( 'sk-not-real' );

		foreach ( array(
			array( 'Too Many Requests', 429, 429, 'Wait a minute' ),
			array( 'You exceeded your current quota', 0, 429, 'billing' ),
			array( 'RESOURCE_EXHAUSTED', 0, 429, 'Wait a minute' ),
			array( 'Incorrect API key provided: sk-abcd****wxyz', 401, 401, 'did not accept the API key' ),
			array( 'Forbidden', 403, 401, 'did not accept the API key' ),
			array( 'The model `gpt-9` does not exist', 404, 404, 'Choose a different model' ),
			array( 'Unsupported parameter: temperature', 400, 400, 'could not process' ),
			array( 'connection reset by peer', 0, 500, 'could not be reached' ),
			array( '<html>Bad gateway</html>', 502, 500, 'could not be reached' ),
		) as list( $text, $http, $status, $expected ) ) {
			$error = $ref->invoke( $provider, new RuntimeException( $text, $http ) );
			assert_same( $status, $error->get_error_data()['status'], $text );
			assert_contains( $expected, $error->get_error_message() );
			assert_contains( 'OpenAI', $error->get_error_message() );
			assert_true( false === strpos( $error->get_error_message(), 'sk-' ) && false === strpos( $error->get_error_message(), '<' ), 'raw text left out' );
		}
		assert_same( 'scvx_ai_invalid_key', $ref->invoke( $provider, new RuntimeException( 'Invalid key', 401 ) )->get_error_code() );
	}
);

scvx_test(
	'AI limits: people who cannot edit the pages of others get 60 requests an hour; the filter changes or removes that',
	function () {
		scvx_reset_options();
		$usage                       = new UsageTracker();
		$GLOBALS['scvx_usage_count'] = 60;

		$GLOBALS['scvx_caps'] = array( 'edit_posts', 'publish_posts' );
		assert_same( 'scvx_hourly_limit_reached', $usage->can_make_request()->get_error_code() );

		$GLOBALS['scvx_usage_count'] = 59;
		assert_same( true, $usage->can_make_request() );

		$GLOBALS['scvx_usage_count'] = 500;
		add_filter( 'scvx/ai_hourly_limit', static fn() => 0 );
		assert_same( true, $usage->can_make_request(), '0 = no limit' );

		$GLOBALS['scvx_filters'] = array();
		$GLOBALS['scvx_caps']    = array( 'edit_posts', 'publish_posts', 'edit_others_posts' );
		assert_same( true, $usage->can_make_request(), 'editors are not limited per hour' );
		scvx_reset_options();
	}
);

scvx_test(
	'AI access: contributors need to be allowed first',
	function () {
		scvx_reset_options();
		$capabilities         = new Scvx\Features\CapabilityManager();
		$GLOBALS['scvx_caps'] = array( 'edit_posts' );
		assert_same( false, $capabilities->current_user_can( 'use_ai_generation' ) );
		assert_same( true, $capabilities->current_user_can( 'edit_seo_meta' ) );

		$GLOBALS['scvx_caps'][] = 'publish_posts';
		assert_same( true, $capabilities->current_user_can( 'use_ai_generation' ) );
		scvx_reset_options();
	}
);

scvx_test(
	'Usage tracking: success rows carry tokens and a cost only for priced models; failures are logged without cost',
	function () {
		scvx_reset_options();
		$t = new UsageTracker();

		$t->record( scvx_ai_reply( 'x', 'gpt-4o-mini' ) instanceof AIResponse ? new AIResponse( content: 'x', prompt_tokens: 1000, completion_tokens: 1000, provider: 'openai', model: 'gpt-4o-mini' ) : null, 'title_generation', 'openai' );
		$t->record( new AIResponse( content: 'x', prompt_tokens: 1000, completion_tokens: 1000, provider: 'openai', model: 'some-unpriced-model' ), 'title_generation', 'openai' );
		$t->record( new WP_Error( 'scvx_ai_client_error', 'boom' ), 'title_generation', 'openai' );

		$rows = array_column( $GLOBALS['scvx_wpdb_inserts'], 1 );
		assert_same( 3, count( $rows ) );
		assert_same( 'success', $rows[0]['status'] );
		assert_true( $rows[0]['estimated_cost'] > 0, 'known model priced' );
		assert_same( 0.0, $rows[1]['estimated_cost'], 'unknown model: no invented cost' );
		assert_same( 'error', $rows[2]['status'] );
		assert_true( ! isset( $rows[2]['estimated_cost'] ) );

		$t->record( new AIResponse( content: 'x', prompt_tokens: 1000, completion_tokens: 1000, provider: 'openai', model: 'gpt-4o-mini-2024-07-18' ), 'title_generation', 'openai' );
		assert_same( $rows[0]['estimated_cost'], array_column( $GLOBALS['scvx_wpdb_inserts'], 1 )[3]['estimated_cost'], 'a dated name costs the same as the model it belongs to' );
	}
);

scvx_test(
	'Prompts: token budgets leave room for thinking models (a tiny limit yielded "Discover the" from a real Gemini call)',
	function () {
		$p      = new PromptManager();
		$bundle = array(
			'title'       => $p->for_title( array( 'content_title' => 'T' ) ),
			'description' => $p->for_meta_description( array( 'content_title' => 'T' ) ),
			'alt'         => $p->for_alt_text( array( 'file_name' => 'a.jpg' ) ),
			'keywords'    => $p->for_keyword_suggestions( array( 'content_title' => 'T' ) ),
			'schema'      => $p->for_basic_schema( array( 'content_title' => 'T' ) ),
			'analysis'    => $p->for_content_analysis( array( 'content_title' => 'T' ) ),
		);

		foreach ( array( 'title' => 1024, 'description' => 1024, 'alt' => 512, 'keywords' => 2048, 'schema' => 4096, 'analysis' => 4096 ) as $feature => $minimum ) {
			assert_true( $bundle[ $feature ]['options']['max_tokens'] >= $minimum, "{$feature}: max_tokens >= {$minimum}" );
		}
	}
);
