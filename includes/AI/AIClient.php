<?php
/**
 * Loads the bundled WordPress AI Client SDK and registers the OpenAI,
 * Google, and Anthropic providers.
 *
 * The SDK core (wordpress/wp-ai-client) lives in the root vendor/ folder,
 * while the three provider packages live in includes/ai-providers/vendor/.
 * This split and the class_exists()/hasProvider() checks prevent fatal
 * errors if another plugin on the same site also bundles the SDK.
 *
 * @package Scvx\AI
 */

namespace Scvx\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AIClient {

	private static bool $initialized = false;

	/**
	 * Registers the startup hooks. Safe to call more than once.
	 */
	public static function init(): void {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		add_action( 'init', array( self::class, 'register' ), 5 );
		add_filter( 'http_request_timeout', array( self::class, 'increase_timeout_for_ai_hosts' ), 9999, 2 );
	}

	/**
	 * AI completions can take longer than WordPress's default HTTP timeout
	 * allows for, so raise it specifically for requests to AI provider hosts.
	 *
	 * @param int    $timeout Current timeout in seconds.
	 * @param string $url     Request URL.
	 */
	public static function increase_timeout_for_ai_hosts( int $timeout, string $url ): int {
		foreach ( array( 'api.openai.com', 'generativelanguage.googleapis.com', 'api.anthropic.com' ) as $host ) {
			if ( false !== strpos( $url, $host ) ) {
				return 60;
			}
		}

		return $timeout;
	}

	/**
	 * Loads the SDK and registers every bundled provider with its default
	 * registry. Safe to call more than once; already-registered providers
	 * are skipped.
	 */
	public static function register(): void {
		$has_native = self::has_native_ai_client();

		// WordPress 7.0+ includes the AI Client SDK built in (already set up
		// with HTTP transport, caching, and events) using the same unprefixed
		// \WordPress\AiClient\* class names as our bundled copy, but with its
		// own scoped dependencies. Loading our bundled autoloader on top causes
		// fatal incompatible-declaration errors when our WordPress\AI_Client\*
		// helper classes extend core's abstract classes. On 7.0+, skip our
		// bundled autoloader and use core's registry directly.
		if ( ! $has_native ) {
			$sdk_autoload = SCVX_DIR . 'vendor/wordpress/wp-ai-client/autoload.php';

			if ( file_exists( $sdk_autoload ) ) {
				require_once $sdk_autoload;
			}
		}

		$providers_autoload = SCVX_DIR . 'includes/ai-providers/vendor/autoload.php';

		if ( file_exists( $providers_autoload ) ) {
			require_once $providers_autoload;
		}

		if ( ! class_exists( \WordPress\AiClient\AiClient::class ) ) {
			return;
		}

		$registry = \WordPress\AiClient\AiClient::defaultRegistry();

		if ( ! $has_native ) {
			self::bootstrap_bundled_sdk( $registry );
		}

		self::register_provider( $registry, \WordPress\OpenAiAiProvider\Provider\OpenAiProvider::class );
		self::register_provider( $registry, \WordPress\GoogleAiProvider\Provider\GoogleProvider::class );
		self::register_provider( $registry, \WordPress\AnthropicAiProvider\Provider\AnthropicProvider::class );
	}

	/**
	 * Checks whether WordPress core includes the AI Client SDK natively.
	 * Uses the same version check as wp-ai-client without loading its files
	 * first (see the comment in register() for why).
	 */
	private static function has_native_ai_client(): bool {
		return function_exists( 'wp_get_wp_version' ) && version_compare( wp_get_wp_version(), '7.0-alpha', '>=' );
	}

	/**
	 * Sets up our bundled SDK's WordPress integration: event dispatcher,
	 * cache, and an HTTP transporter using wp_remote_request() instead of
	 * a raw cURL/Guzzle client. Only called when core does not include the
	 * SDK natively.
	 *
	 * @param \WordPress\AiClient\Providers\ProviderRegistry $registry
	 */
	private static function bootstrap_bundled_sdk( $registry ): void {
		if ( class_exists( \WordPress\AI_Client\AI_Client::class ) ) {
			\WordPress\AI_Client\AI_Client::init();
		}

		if ( class_exists( \WordPress\AI_Client\HTTP\WP_AI_Client_Discovery_Strategy::class ) ) {
			\WordPress\AI_Client\HTTP\WP_AI_Client_Discovery_Strategy::init();
		}

		if ( ! class_exists( \WordPress\AiClient\Providers\Http\HttpTransporterFactory::class ) ) {
			return;
		}

		try {
			$registry->setHttpTransporter( \WordPress\AiClient\Providers\Http\HttpTransporterFactory::createTransporter() );
		} catch ( \Throwable $e ) {
			// Leave the registry without a transporter; complete_via_ai_client()
			// will surface the resulting SDK exception as a WP_Error.
		}
	}

	/**
	 * @param \WordPress\AiClient\Providers\ProviderRegistry $registry
	 * @param class-string                                    $class
	 */
	private static function register_provider( $registry, string $class ): void {
		if ( class_exists( $class ) && ! $registry->hasProvider( $class ) ) {
			$registry->registerProvider( $class );
		}
	}

	/**
	 * Whether the bundled AI Client SDK loaded successfully.
	 */
	public static function is_available(): bool {
		return class_exists( \WordPress\AiClient\AiClient::class );
	}
}
