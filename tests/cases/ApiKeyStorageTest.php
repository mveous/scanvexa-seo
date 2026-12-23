<?php
/**
 * API key storage: encrypted at rest, legacy plaintext migrated, deletion.
 */

use Scvx\AI\AIProviderManager;
use Scvx\Security\Encryption;

const SCVX_LEGACY_OPT = 'wp_ai_client_provider_credentials';

/** Reads the private get_api_key() without widening production visibility. */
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
	'API keys: legacy plaintext key still works, is migrated and the plaintext copy is scrubbed',
	function () {
		scvx_reset_options();
		update_option( SCVX_LEGACY_OPT, array( 'openai' => 'sk-legacy-111111', 'anthropic' => 'sk-ant-keep' ) );
		$m = new AIProviderManager();

		assert_same( 'sk-legacy-111111', scvx_read_key( $m, 'openai' ), 'existing users keep working' );
		assert_true( Encryption::is_encrypted( get_option( AIProviderManager::CREDENTIALS_OPTION )['openai'] ) );
		assert_same( array( 'anthropic' => 'sk-ant-keep' ), get_option( SCVX_LEGACY_OPT ), 'only the migrated entry is removed' );
		assert_same( 'sk-legacy-111111', scvx_read_key( $m, 'openai' ), 'second read uses encrypted store' );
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
	'API keys: delete removes the key from both stores',
	function () {
		scvx_reset_options();
		update_option( SCVX_LEGACY_OPT, array( 'openai' => 'sk-legacy-111111' ) );
		$m = new AIProviderManager();
		scvx_write_key( $m, 'openai', 'sk-new-222222' );
		$m->delete_api_key( 'openai' );
		assert_true( ! $m->has_api_key( 'openai' ) );
		assert_same( null, $m->get_masked_key( 'openai' ) );
		assert_same( array(), get_option( SCVX_LEGACY_OPT ) );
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
