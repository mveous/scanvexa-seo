<?php
/**
 * Anthropic Claude adapter, backed by the bundled WordPress AI Client SDK's
 * Anthropic provider.
 *
 * @package Scvx\AI\Providers
 */

namespace Scvx\AI\Providers;

use WordPress\AiClient\Providers\Http\Contracts\RequestAuthenticationInterface;
use WordPress\AnthropicAiProvider\Authentication\AnthropicApiKeyRequestAuthentication;
use WordPress\AnthropicAiProvider\Provider\AnthropicProvider as AiClientAnthropicProvider;

if (!defined('ABSPATH')) {
	exit;
}

final class AnthropicProvider extends AbstractProvider
{

	public function get_id(): string
	{
		return 'anthropic';
	}

	public function get_label(): string
	{
		return __('Anthropic Claude', 'scanvexa-seo');
	}

	protected function default_model_patterns(): array
	{
		return array('/^claude-haiku-\d/');
	}

	protected function ai_client_provider_class(): string
	{
		return AiClientAnthropicProvider::class;
	}

	protected function make_authentication(string $api_key): RequestAuthenticationInterface
	{
		return new AnthropicApiKeyRequestAuthentication($api_key);
	}

	public function generate(string $system_prompt, string $user_prompt, array $options = array())
	{
		if (!class_exists(AnthropicApiKeyRequestAuthentication::class)) {
			return self::sdk_missing();
		}

		if (!empty($options['json'])) {
			$system_prompt .= "\n\n" . __('Respond with valid JSON only. Do not include markdown code fences or any commentary outside the JSON object.', 'scanvexa-seo');
		}

		return $this->complete_via_ai_client(
			$system_prompt,
			$user_prompt,
			$options,
			AiClientAnthropicProvider::class,
			new AnthropicApiKeyRequestAuthentication($this->api_key)
		);
	}
}
