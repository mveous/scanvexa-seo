<?php
/**
 * Registry + factory for AI provider adapters, and the single entry point
 * calling code should use to run an AI request. Handles provider
 * selection, API key retrieval, and usage recording so that no other
 * class needs to know about provider wiring.
 *
 * Keys entered in this plugin's own Settings → AI Providers screen are
 * stored in a plugin-private option and only ever used by this plugin's
 * own adapters. This never reads from or writes to WordPress core's native
 * AI Client connector storage (the `connectors_ai_*_api_key` options) —
 * doing so would reuse a credential the site owner authorized through
 * core's own connector UI for a purpose they didn't consent to here. See
 * get_api_key()/persist_api_key()/delete_api_key() below.
 *
 * @package Scvx\AI
 */

namespace Scvx\AI;

use Scvx\DataSharing;

use Scvx\AI\Providers\AnthropicProvider;
use Scvx\AI\Providers\GeminiProvider;
use Scvx\AI\Providers\OpenAIProvider;
use Scvx\Security\Encryption;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AIProviderManager {

	/** Encrypted, non-autoloaded API key store (connector id => ciphertext). */
	public const CREDENTIALS_OPTION = 'scvx_ai_credentials';

	/**
	 * Where releases up to 1.0.3 kept the keys as plain text. Other AI plugins use
	 * the same option, so it is only ever read, and only once.
	 */
	private const LEGACY_CREDENTIALS_OPTION = 'wp_ai_client_provider_credentials';

	/** @var array<string,class-string<AIProviderInterface>> */
	private array $providers = array();

	private ?UsageTracker $usage;

	/**
	 * @param UsageTracker|null $usage When given, generate() enforces the
	 *                                 configured monthly request limit for every caller.
	 */
	public function __construct( ?UsageTracker $usage = null ) {
		$this->usage = $usage;

		$this->register_provider( 'openai', OpenAIProvider::class );
		$this->register_provider( 'gemini', GeminiProvider::class );
		$this->register_provider( 'anthropic', AnthropicProvider::class );

		/**
		 * Allows third parties to register additional AI providers.
		 *
		 * @param AIProviderManager $manager
		 */
		do_action( 'scvx/register_ai_providers', $this );
	}

	/**
	 * @param class-string<AIProviderInterface> $class
	 */
	public function register_provider( string $id, string $class ): void {
		$this->providers[ $id ] = $class;
	}

	/**
	 * @return array<string,string> provider id => label
	 */
	public function get_providers(): array {
		$labels = array();

		foreach ( $this->providers as $id => $class ) {
			// Labels don't require an API key, so instantiate with an
			// empty key purely to read static metadata.
			$instance         = new $class( '' );
			$labels[ $id ]    = $instance->get_label();
		}

		return $labels;
	}

	/** Use the logo packaged with each built-in WordPress provider. */
	public function get_logo_url( string $provider_id ): string {
		if ( ! in_array( $provider_id, array( 'openai', 'gemini', 'anthropic' ), true ) ) {
			return '';
		}

		$connector = self::connector_id( $provider_id );
		$path      = 'includes/ai-providers/vendor/wordpress/ai-provider-for-' . $connector . '/assets/images/' . $connector . '.svg';

		return is_readable( SCVX_DIR . $path ) ? SCVX_URL . $path : '';
	}

	/**
	 * @return array<string,string> model id => label, for a given provider.
	 */
	public function get_models( string $provider_id ): array {
		return $this->get_models_for_key( $provider_id, (string) $this->get_api_key( $provider_id ) );
	}

	/**
	 * Models for a provider as seen by a specific key (providers that list
	 * models live use the key to query their API).
	 *
	 * @return array<string,string> model id => label.
	 */
	public function get_models_for_key( string $provider_id, string $api_key ): array {
		$provider = $this->make_provider( $provider_id, $api_key );

		return null === $provider ? array() : $provider->get_models();
	}

	public function has_provider( string $provider_id ): bool {
		return isset( $this->providers[ $provider_id ] );
	}

	/**
	 * Instantiate a provider adapter with an API key.
	 */
	private function make_provider( string $provider_id, string $api_key ): ?AIProviderInterface {
		if ( ! isset( $this->providers[ $provider_id ] ) ) {
			return null;
		}

		$class = $this->providers[ $provider_id ];

		return new $class( $api_key );
	}

	// -------------------------------------------------------------
	// API key storage.
	// -------------------------------------------------------------

	/**
	 * Validate and persist an API key for a provider. Stored via
	 * persist_api_key() — the plaintext value never appears in a REST
	 * response, only a masked preview (see get_masked_key()).
	 *
	 * @return true|\WP_Error
	 */
	public function save_api_key( string $provider_id, string $api_key ) {
		$provider = $this->make_provider( $provider_id, $api_key );

		if ( null === $provider ) {
			return new \WP_Error( 'scvx_unknown_provider', __( 'Unknown AI provider.', 'scanvexa-seo' ) );
		}

		$api_key = trim( $api_key );
		if ( '' === $api_key ) {
			return new \WP_Error( 'scvx_empty_key', __( 'API key cannot be empty.', 'scanvexa-seo' ) );
		}

		$valid = $provider->validate_api_key( $api_key );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		if ( ! $this->persist_api_key( $provider_id, $api_key ) ) {
			return new \WP_Error( 'scvx_encrypt_failed', __( 'The API key could not be stored securely (encryption is unavailable on this server).', 'scanvexa-seo' ) );
		}

		return true;
	}

	public function delete_api_key( string $provider_id ): void {
		$this->take_over_legacy_keys(); // Or the key would come back on the next read.

		$creds = (array) get_option( self::CREDENTIALS_OPTION, array() );
		unset( $creds[ self::connector_id( $provider_id ) ] );
		update_option( self::CREDENTIALS_OPTION, $creds, false );
	}

	public function has_api_key( string $provider_id ): bool {
		return null !== $this->get_api_key( $provider_id );
	}

	/**
	 * Show only the last four characters of a saved key. Very short keys stay fully masked.
	 */
	public function get_masked_key( string $provider_id ): ?string {
		$key = $this->get_api_key( $provider_id );
		if ( null === $key ) {
			return null;
		}

		return '**********' . ( mb_strlen( $key ) > 4 ? mb_substr( $key, -4 ) : '' );
	}

	/**
	 * Store a provider's API key, encrypted at rest (AES-256-GCM, see
	 * Security\Encryption), in this plugin's own non-autoloaded option keyed
	 * by the AI Client SDK's provider id. This is always a plugin-private
	 * store — it never touches WordPress core's native AI Client connector
	 * options, even when core provides that SDK natively.
	 *
	 * @return bool False if the key could not be encrypted (nothing is stored).
	 */
	private function persist_api_key( string $provider_id, string $api_key ): bool {
		$connector_id = self::connector_id( $provider_id );
		$encrypted    = Encryption::encrypt( sanitize_text_field( $api_key ) );

		if ( '' === $encrypted ) {
			return false;
		}

		$creds = get_option( self::CREDENTIALS_OPTION, array() );
		$creds = is_array( $creds ) ? $creds : array();

		$creds[ $connector_id ] = $encrypted;
		update_option( self::CREDENTIALS_OPTION, $creds, false );

		return true;
	}

	/**
	 * The decrypted key, or null if none is stored or it can no longer be
	 * decrypted (e.g. the site's auth salts were rotated — the user simply
	 * re-enters the key).
	 */
	private function get_api_key( string $provider_id ): ?string {
		$plaintext = $this->take_over_legacy_keys();

		$creds  = get_option( self::CREDENTIALS_OPTION, array() );
		$stored = is_array( $creds ) ? (string) ( $creds[ self::connector_id( $provider_id ) ] ?? '' ) : '';
		$key    = '' === $stored ? (string) ( $plaintext[ $provider_id ] ?? '' ) : (string) Encryption::decrypt( $stored );

		return '' === $key ? null : $key;
	}

	/**
	 * Copy the keys that a release up to 1.0.3 saved, the first time a key is
	 * needed. Only for providers this plugin was set up to use: any other key in
	 * that shared option was entered in another plugin, for that plugin.
	 *
	 * @return array<string,string> provider => key: keys that this server cannot
	 *                              encrypt. They keep working from the old place.
	 */
	private function take_over_legacy_keys(): array {
		if ( false !== get_option( self::CREDENTIALS_OPTION, false ) ) {
			return array();
		}

		$settings  = (array) get_option( 'scvx_settings', array() );
		$ai        = (array) ( $settings['ai'] ?? array() );
		$ours      = array_merge( array( (string) ( $ai['active_provider'] ?? '' ) ), array_keys( (array) ( $ai['models'] ?? array() ) ) );
		$legacy    = (array) get_option( self::LEGACY_CREDENTIALS_OPTION, array() );
		$plaintext = array();
		foreach ( array_unique( array_filter( $ours ) ) as $provider_id ) {
			$key = $legacy[ self::connector_id( (string) $provider_id ) ] ?? '';
			if ( is_string( $key ) && '' !== $key && ! $this->persist_api_key( (string) $provider_id, $key ) ) {
				$plaintext[ $provider_id ] = $key;
			}
		}

		if ( ! $plaintext ) {
			add_option( self::CREDENTIALS_OPTION, array(), '', false ); // Done, also when there was nothing to copy.
		}

		return $plaintext;
	}

	/**
	 * Maps this plugin's own provider identifiers to the AI Client SDK's
	 * provider IDs, which is what both core's connector options and the
	 * standalone SDK's credentials array are keyed by. Only "gemini"
	 * differs — the SDK (and WP core) know Google's provider as "google".
	 */
	private static function connector_id( string $provider_id ): string {
		return 'gemini' === $provider_id ? 'google' : $provider_id;
	}

	// -------------------------------------------------------------
	// Active provider selection.
	// -------------------------------------------------------------

	public function get_active_provider_id(): string {
		$settings = get_option( 'scvx_settings', array() );

		return (string) ( $settings['ai']['active_provider'] ?? '' );
	}

	public function is_configured(): bool {
		$id = $this->get_active_provider_id();

		return '' !== $id && $this->has_api_key( $id );
	}

	/**
	 * The model saved for a provider in Settings → AI Providers, or '' if
	 * none has been chosen yet (callers fall back to the provider's own
	 * default in that case).
	 */
	public function get_selected_model( string $provider_id ): string {
		$settings = get_option( 'scvx_settings', array() );

		return (string) ( $settings['ai']['models'][ $provider_id ] ?? '' );
	}

	// -------------------------------------------------------------
	// Generation.
	// -------------------------------------------------------------

	/**
	 * Run an AI request using the site's active provider/key.
	 *
	 * @param array{model?:string,temperature?:float,max_tokens?:int,json?:bool} $options
	 *
	 * @return AIResponse|\WP_Error
	 */
	public function generate( string $feature, string $system_prompt, string $user_prompt, array $options = array() ) {
		// Content-free summary of the prompt (from PromptManager), for the data-sharing log.
		$payload = isset( $options['payload_summary'] ) && is_array( $options['payload_summary'] ) ? $options['payload_summary'] : null;
		unset( $options['payload_summary'] );

		$provider_id = $options['provider'] ?? $this->get_active_provider_id();

		if ( '' === $provider_id ) {
			return new \WP_Error( 'scvx_no_provider', __( 'No AI provider is configured. Add an API key in Scanvexa SEO → Settings → AI Providers.', 'scanvexa-seo' ) );
		}

		// Enforced here, not only in the content generators, so any caller of this
		// single entry point (including add-ons) is subject to the monthly limit.
		if ( null !== $this->usage ) {
			$allowed = $this->usage->can_make_request();

			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}

		$api_key = $this->get_api_key( $provider_id );

		if ( null === $api_key ) {
			return new \WP_Error( 'scvx_no_key', __( 'No API key is stored for the selected AI provider.', 'scanvexa-seo' ) );
		}

		$provider = $this->make_provider( $provider_id, $api_key );

		if ( null === $provider ) {
			return new \WP_Error( 'scvx_unknown_provider', __( 'Unknown AI provider.', 'scanvexa-seo' ) );
		}

		if ( empty( $options['model'] ) ) {
			$selected_model = $this->get_selected_model( $provider_id );

			if ( '' !== $selected_model ) {
				$options['model'] = $selected_model;
			}
		}

		$response = $provider->generate( $system_prompt, $user_prompt, $options );

		// Prompts not built by PromptManager (add-ons) cannot be field-filtered or itemised:
		// record only their size, as "unclassified".
		DataSharing\Logger::record_ai(
			$provider_id,
			$feature,
			$payload ?? array(
				'fields' => array( DataSharing\Inventory::UNCLASSIFIED => strlen( $system_prompt ) + strlen( $user_prompt ) ),
			),
			$response
		);

		/**
		 * Fires after every AI request, success or failure, so usage can
		 * be tracked centrally without every caller doing it manually.
		 *
		 * @param AIResponse|\WP_Error $response
		 * @param string               $feature
		 * @param string               $provider_id
		 */
		do_action( 'scvx/ai_request_completed', $response, $feature, $provider_id );

		return $response;
	}
}
