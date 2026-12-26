<?php
/**
 * API key storage: encrypted saving, old plaintext migration, and deletion.
 */

use Scvx\AI\AIProviderManager;
use Scvx\Security\Encryption;

const SCVX_LEGACY_OPT = 'wp_ai_client_provider_credentials';

/** Reads the private get_api_key() without changing its visibility in production code. */
function scvx_read_key( AIProviderManager $m, string $provider ): ?string {
	$ref = new ReflectionMethod( $m, 'get_api_key' );
	$ref->setAccessible( true );
	return $ref->invoke( $m, $provider );
}

function scvx_write_key( AIProviderManager $m, string $provider, string $key ): bool {
	$ref = new ReflectionMethod( $m, 'persist_api_key' );
	$ref->setAccessible( true );
	return $ref->invoke( $m, $provider, $key );
}

scvx_test(
	'API keys: stored encrypted in the non-autoloaded scvx option, never plaintext',
	function () {
		scvx_reset_options();
		$m = new AIProviderManager();
		assert_true( scvx_write_key( $m, 'openai', 'sk-live-abcdef123456' ) );

		$stored = get_option( AIProviderManager::CREDENTIALS_OPTION );
		assert_true( Encryption::is_encrypted( $stored['openai'] ) );
		assert_true( false === strpos( serialize( $GLOBALS['scvx_options'] ), 'sk-live-abcdef123456' ), 'no plaintext anywhere' );
		assert_same( 'sk-live-abcdef123456', scvx_read_key( $m, 'openai' ) );
		assert_true( $m->has_api_key( 'openai' ) );
		assert_same( '**********3456', $m->get_masked_key( 'openai' ) );
		assert_true( scvx_write_key( $m, 'openai', '1234' ) );
		assert_same( '**********', $m->get_masked_key( 'openai' ) );
	}
);

scvx_test(
	'API keys: gemini maps to the google connector id',
	function () {
		scvx_reset_options();
		$m = new AIProviderManager();
		scvx_write_key( $m, 'gemini', 'AIza-test-key-000000' );
		assert_true( isset( get_option( AIProviderManager::CREDENTIALS_OPTION )['google'] ) );
		assert_same( 'AIza-test-key-000000', scvx_read_key( $m, 'gemini' ) );
	}
);

scvx_test(
	'API keys: a key of an old release is copied for the provider in use; the shared option is never changed',
	function () {
		scvx_reset_options();
		$shared = array( 'openai' => 'sk-legacy-111111', 'anthropic' => 'sk-ant-of-another-plugin' );
		update_option( SCVX_LEGACY_OPT, $shared );
		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'openai' ) ) );
		$m = new AIProviderManager();

		assert_same( 'sk-legacy-111111', scvx_read_key( $m, 'openai' ), 'existing users keep working' );
		assert_true( Encryption::is_encrypted( get_option( AIProviderManager::CREDENTIALS_OPTION )['openai'] ) );
		assert_same( null, scvx_read_key( $m, 'anthropic' ), 'a key that was entered elsewhere is not taken' );
		assert_same( $shared, get_option( SCVX_LEGACY_OPT ), 'other plugins keep their keys' );
	}
);

scvx_test(
	'API keys: looking at the providers takes nothing when this plugin was never set up for AI',
	function () {
		scvx_reset_options();
		update_option( SCVX_LEGACY_OPT, array( 'openai' => 'sk-of-another-plugin' ) );
		$m = new AIProviderManager();
		assert_same( null, $m->get_masked_key( 'openai' ) );

		// Choosing the provider later does not pick up another plugin's key either.
		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'openai' ) ) );
		assert_same( null, $m->get_masked_key( 'openai' ) );
		assert_same( array( 'openai' => 'sk-of-another-plugin' ), get_option( SCVX_LEGACY_OPT ) );
	}
);

scvx_test(
	'API keys: undecryptable (salts rotated) key reads as not configured instead of erroring',
	function () {
		scvx_reset_options();
		update_option( AIProviderManager::CREDENTIALS_OPTION, array( 'openai' => 'aiseo:v1:' . base64_encode( str_repeat( 'x', 40 ) ) ) );
		$m = new AIProviderManager();
		assert_same( null, scvx_read_key( $m, 'openai' ) );
		assert_true( ! $m->has_api_key( 'openai' ) );
	}
);

scvx_test(
	'API keys: a deleted key stays deleted, also when an old release left a copy in the shared option',
	function () {
		scvx_reset_options();
		update_option( SCVX_LEGACY_OPT, array( 'openai' => 'sk-legacy-111111' ) );
		update_option( 'scvx_settings', array( 'ai' => array( 'active_provider' => 'openai' ) ) );
		$m = new AIProviderManager();
		$m->delete_api_key( 'openai' );
		assert_true( ! $m->has_api_key( 'openai' ) );
		assert_same( null, $m->get_masked_key( 'openai' ) );
		assert_same( array( 'openai' => 'sk-legacy-111111' ), get_option( SCVX_LEGACY_OPT ) );
	}
);

scvx_test(
	'Uninstall removes the new credential store and scan state options',
	function () {
		$src = (string) file_get_contents( SCVX_DIR . 'uninstall.php' );
		foreach ( array( 'scvx_ai_credentials', 'scvx_scan_queue', 'scvx_scan_accumulator', 'scvx_current_scan_id', 'scvx_last_scan_summary' ) as $opt ) {
			assert_contains( "'{$opt}'", $src );
		}
	}
);
