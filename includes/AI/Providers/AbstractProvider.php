<?php
/**
 * Shared plumbing for AI provider adapters. Every request is executed
 * through the bundled WordPress AI Client SDK (see Scvx\AI\AIClient
 * for how it's loaded and registered).
 *
 * @package Scvx\AI\Providers
 */

namespace Scvx\AI\Providers;

use Scvx\AI\AIProviderInterface;
use Scvx\AI\AIResponse;
use Scvx\AI\UsageTracker;
use Scvx\DataSharing;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Http\Contracts\RequestAuthenticationInterface;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class AbstractProvider implements AIProviderInterface {

	protected string $api_key;

	public function __construct( string $api_key ) {
		$this->api_key = $api_key;
	}

	/**
	 * The AI Client SDK provider class backing this adapter.
	 *
	 * @return class-string<\WordPress\AiClient\Providers\Contracts\ProviderInterface>
	 */
	abstract protected function ai_client_provider_class(): string;

	/**
	 * Builds the SDK authentication object for a given API key.
	 */
	abstract protected function make_authentication( string $api_key ): RequestAuthenticationInterface;

	/**
	 * Model names (regular expressions, best first) to use until someone picks a
	 * model: the provider's small, quick and cheap text models.
	 *
	 * @return string[]
	 */
	protected function default_model_patterns(): array {
		return array();
	}

	public function get_default_model(): string {
		$costs = array();
		foreach ( array_keys( $this->get_models() ) as $id ) {
			$rates = UsageTracker::model_rates( $this->get_id(), (string) $id );
			if ( null !== $rates ) {
				$costs[ $id ] = array_sum( $rates );
			}
		}
		// Compare estimated cost at equal input and output lengths. Keep the
		// provider's newest-first order for models with the same rates.
		asort( $costs, SORT_NUMERIC );
		$ids       = array_map( 'strval', array_keys( $costs ) );
		$preferred = array();
		foreach ( $this->default_model_patterns() as $pattern ) {
			$preferred += preg_grep( $pattern, $ids );
		}
		ksort( $preferred );
		return (string) ( reset( $preferred ) ?: ( $ids[0] ?? '' ) );
	}

	/**
	 * Current models refuse a request that sets a temperature, and WordPress's
	 * model list does not know all of them yet: only send it to older ones.
	 */
	private static function accepts_temperature( string $model ): bool {
		return (bool) preg_match( '/^(gpt-[34]|claude-(3|haiku-4|sonnet-4|opus-4-[0-6])|gemini-[12]\.)/', $model );
	}

	protected static function sdk_missing(): \WP_Error {
		return new \WP_Error(
			'scvx_ai_client_missing',
			__( 'Some files of this plugin are missing, so its AI features cannot run. Reinstall Scanvexa SEO to fix this; your settings are kept.', 'scanvexa-seo' )
		);
	}

	/**
	 * Live list of the text models of this provider, as seen by $this->api_key.
	 * Fetched from the provider's real API (not a static/curated list) and
	 * cached in a transient keyed by provider + key, since it only changes
	 * when the key changes or the provider adds/removes models.
	 *
	 * @return array<string,string> model id => human label
	 */
	public function get_models(): array {
		if ( '' === $this->api_key ) {
			return array();
		}

		$provider_class = $this->ai_client_provider_class();

		if ( ! class_exists( AiClient::class ) || ! class_exists( $provider_class ) ) {
			return array();
		}

		$cache_key = 'scvx_models_' . $this->get_id() . '_' . md5( $this->api_key );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		try {
			$this->register_and_authenticate( $provider_class, $this->make_authentication( $this->api_key ) );

			$models = array();

			foreach ( $provider_class::modelMetadataDirectory()->listModelMetadata() as $model ) {
				foreach ( $model->getSupportedCapabilities() as $capability ) {
					if ( $capability->isTextGeneration() ) {
						$models[ $model->getId() ] = $model->getName();
						break;
					}
				}
			}
		} catch ( \Throwable $e ) {
			DataSharing\Logger::record_ai( $this->get_id(), 'list_models', array(), new \WP_Error( 'scvx_ai_client_error' ), 'GET' );

			return array();
		}

		DataSharing\Logger::record_ai( $this->get_id(), 'list_models', array(), true, 'GET' );

		set_transient( $cache_key, $models, HOUR_IN_SECONDS );

		return $models;
	}

	/**
	 * Verify an API key by attempting to list the provider's available
	 * models — the same low-cost probe WordPress core's own AI connector
	 * settings use, rather than running an actual completion (which can
	 * fail for reasons unrelated to the key, e.g. a "thinking" model
	 * consuming its whole token budget on hidden reasoning).
	 *
	 * @return true|\WP_Error
	 */
	public function validate_api_key( string $api_key ) {
		$provider_class = $this->ai_client_provider_class();

		if ( ! class_exists( AiClient::class ) || ! class_exists( $provider_class ) ) {
			return self::sdk_missing();
		}

		try {
			$this->register_and_authenticate( $provider_class, $this->make_authentication( $api_key ) );

			$models = $provider_class::modelMetadataDirectory()->listModelMetadata();

			// The request carries only the API key (as authentication); no site content.
			DataSharing\Logger::record_ai( $this->get_id(), 'validate_api_key', array(), true, 'GET' );

			if ( empty( $models ) ) {
				return new \WP_Error(
					'scvx_ai_invalid_key',
					/* translators: %s: AI provider label, e.g. "OpenAI". */
					sprintf( __( 'Invalid or unauthorized API key for %s.', 'scanvexa-seo' ), $this->get_label() )
				);
			}
		} catch ( \Throwable $e ) {
			DataSharing\Logger::record_ai( $this->get_id(), 'validate_api_key', array(), new \WP_Error( 'scvx_ai_client_error' ), 'GET' );

			return $this->explain_error( $e );
		}

		return true;
	}

	/**
	 * Registers the provider with the shared SDK registry (if not already)
	 * and attaches this request's authentication, returning its provider id.
	 */
	private function register_and_authenticate( string $provider_class, RequestAuthenticationInterface $authentication ): string {
		$registry    = AiClient::defaultRegistry();
		$provider_id = $provider_class::metadata()->getId();

		if ( ! $registry->hasProvider( $provider_id ) ) {
			$registry->registerProvider( $provider_class );
		}

		$registry->setProviderRequestAuthentication( $provider_id, $authentication );

		return $provider_id;
	}

	/**
	 * Runs a completion through the bundled WordPress AI Client SDK.
	 *
	 * @param array{model?:string,temperature?:float,max_tokens?:int,json?:bool} $options
	 * @param class-string<\WordPress\AiClient\Providers\Contracts\ProviderInterface> $ai_client_provider_class
	 *
	 * @return AIResponse|\WP_Error
	 */
	protected function complete_via_ai_client(
		string $system_prompt,
		string $user_prompt,
		array $options,
		string $ai_client_provider_class,
		RequestAuthenticationInterface $authentication
	) {
		if ( ! class_exists( AiClient::class ) || ! class_exists( $ai_client_provider_class ) ) {
			return self::sdk_missing();
		}

		$model = (string) ( $options['model'] ?? $this->get_default_model() );
		if ( '' === $model ) {
			if ( $this->get_models() ) {
				return new \WP_Error(
					'scvx_ai_unknown_model_price',
					__( 'Choose a model in Settings → AI Providers. Scanvexa does not have pricing for the available models and needs you to select one before sending a request.', 'scanvexa-seo' )
				);
			}
			return new \WP_Error(
				'scvx_ai_no_model',
				/* translators: %s: AI provider label, e.g. "OpenAI". */
				sprintf( __( 'The list of %s models could not be loaded. Try again in a moment. If it keeps happening, check the API key in Settings → AI Providers.', 'scanvexa-seo' ), $this->get_label() )
			);
		}

		try {
			$provider_id    = $this->register_and_authenticate( $ai_client_provider_class, $authentication );
			$registry       = AiClient::defaultRegistry();
			$model_instance = $registry->getProviderModel( $provider_id, $model );

			$prompt = AiClient::prompt( $user_prompt )
				->usingModel( $model_instance )
				->usingSystemInstruction( $system_prompt )
				->usingMaxTokens( (int) ( $options['max_tokens'] ?? 4096 ) )
				->usingRequestOptions( RequestOptions::fromArray( array( RequestOptions::KEY_TIMEOUT => 60 ) ) );

			if ( self::accepts_temperature( $model ) ) {
				$prompt = $prompt->usingTemperature( (float) ( $options['temperature'] ?? 0.4 ) );
			}

			if ( ! empty( $options['json'] ) ) {
				$prompt = $prompt->asJsonResponse();
			}

			$result = $prompt->generateTextResult();
		} catch ( \Throwable $e ) {
			// Some providers return a candidate with no text at all when the model
			// used its entire output budget thinking.
			if ( false !== strpos( $e->getMessage(), 'content.parts' ) ) {
				return new \WP_Error(
					'scvx_ai_truncated',
					__( 'The AI model returned no text, usually because it used its whole output budget on internal reasoning. Try again, or choose a different model in Settings.', 'scanvexa-seo' ),
					array( 'status' => 422 )
				);
			}

			return $this->explain_error( $e );
		}

		// A reply cut off by the token limit is not a finished answer: refuse it
		// rather than let a fragment be saved as a title or description.
		$candidates = $result->getCandidates();
		if ( ! empty( $candidates ) && 'length' === (string) $candidates[0]->getFinishReason() ) {
			return new \WP_Error(
				'scvx_ai_truncated',
				__( 'The AI response was cut off before it finished (the model hit its output limit). Try again, or choose a different model in Settings.', 'scanvexa-seo' ),
				array( 'status' => 422 )
			);
		}

		$content = trim( $result->toText() );

		if ( '' === $content ) {
			return new \WP_Error(
				'scvx_ai_empty_response',
				__( 'The AI provider returned an empty response.', 'scanvexa-seo' )
			);
		}

		$usage = $result->getTokenUsage();

		return new AIResponse(
			content: $content,
			prompt_tokens: $usage->getPromptTokens(),
			completion_tokens: $usage->getCompletionTokens(),
			provider: $this->get_id(),
			model: $model,
			raw: $result->toArray()
		);
	}

	/**
	 * What went wrong and what to do about it. The provider's own text is not
	 * shown: it is written for developers and can contain part of the API key.
	 */
	private function explain_error( \Throwable $e ): \WP_Error {
		$text   = strtolower( $e->getMessage() );
		$status = (int) $e->getCode(); // The HTTP status of the answer; 0 when there was none.
		$code   = 'scvx_ai_client_error';

		if ( preg_match( '/credit|billing|quota|payment/', $text ) ) {
			$status = 429;
			/* translators: %s: AI provider label, e.g. "OpenAI". */
			$message = __( 'Your %s account has no credit left or has reached its quota. Check the plan and billing in your account there.', 'scanvexa-seo' );
		} elseif ( 429 === $status || preg_match( '/rate.?limit|too many requests|resource.exhausted/', $text ) ) {
			$status = 429;
			/* translators: %s: AI provider label, e.g. "OpenAI". */
			$message = __( '%s is getting too many requests from your account. Wait a minute, then try again.', 'scanvexa-seo' );
		} elseif ( in_array( $status, array( 401, 403 ), true ) || preg_match( '/api.?key|unauthori[sz]ed|authentication/', $text ) ) {
			$status = 401;
			$code   = 'scvx_ai_invalid_key';
			/* translators: %s: AI provider label, e.g. "OpenAI". */
			$message = __( '%s did not accept the API key. Check the key in Settings → AI Providers.', 'scanvexa-seo' );
		} elseif ( 404 === $status || preg_match( '/model.{0,80}(not found|not exist|not supported|unsupported|deprecated|retired)/', $text ) ) {
			$status = 404;
			/* translators: %s: AI provider label, e.g. "OpenAI". */
			$message = __( 'The selected %s model is not available. Choose a different model in Settings → AI Providers.', 'scanvexa-seo' );
		} elseif ( $status >= 400 && $status < 500 ) {
			/* translators: %s: AI provider label, e.g. "OpenAI". */
			$message = __( '%s could not process this request. Try again, or choose a different model in Settings → AI Providers.', 'scanvexa-seo' );
		} else {
			$status = 500;
			/* translators: %s: AI provider label, e.g. "OpenAI". */
			$message = __( '%s could not be reached or has a problem at the moment. Try again in a few minutes.', 'scanvexa-seo' );
		}

		return new \WP_Error( $code, sprintf( $message, $this->get_label() ), array( 'status' => $status ) );
	}
}
