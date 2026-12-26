<?php
/**
 * OpenAI adapter, backed by the bundled WordPress AI Client SDK's OpenAI
 * provider.
 *
 * @package Scvx\AI\Providers
 */

namespace Scvx\AI\Providers;

use WordPress\AiClient\Providers\Http\Contracts\RequestAuthenticationInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\OpenAiAiProvider\Provider\OpenAiProvider as AiClientOpenAiProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OpenAIProvider extends AbstractProvider {

	public function get_id(): string {
		return 'openai';
	}

	public function get_label(): string {
		return __( 'OpenAI', 'scanvexa-seo' );
	}

	protected function default_model_patterns(): array {
		return array( '/^gpt-\d+(\.\d+)?-(luna|mini)$/', '/^gpt-4o-mini$/' );
	}

	protected function ai_client_provider_class(): string {
		return AiClientOpenAiProvider::class;
	}

	protected function make_authentication( string $api_key ): RequestAuthenticationInterface {
		return new ApiKeyRequestAuthentication( $api_key );
	}

	public function generate( string $system_prompt, string $user_prompt, array $options = array() ) {
		if ( ! class_exists( ApiKeyRequestAuthentication::class ) ) {
			return self::sdk_missing();
		}

		return $this->complete_via_ai_client(
			$system_prompt,
			$user_prompt,
			$options,
			AiClientOpenAiProvider::class,
			new ApiKeyRequestAuthentication( $this->api_key )
		);
	}
}
