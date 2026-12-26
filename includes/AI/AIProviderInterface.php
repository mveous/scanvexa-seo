<?php
/**
 * Shared interface for all AI provider adapters. New providers can be
 * added without changing calling code by registering with
 * AIProviderManager.
 *
 * @package Scvx\AI
 */

namespace Scvx\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface AIProviderInterface {

	/**
	 * Stable machine identifier, e.g. 'openai'.
	 */
	public function get_id(): string;

	/**
	 * Human-readable label, e.g. 'OpenAI'.
	 */
	public function get_label(): string;

	/**
	 * Models supported by this provider, fetched live from the provider API
	 * using this instance's key. Returns an empty array if no key is set or
	 * the lookup fails.
	 *
	 * @return array<string,string> model id => human label
	 */
	public function get_models(): array;

	public function get_default_model(): string;

	/**
	 * Run a completion request.
	 *
	 * @param string               $system_prompt System / instruction prompt.
	 * @param string               $user_prompt   User / task prompt.
	 * @param array{model?:string,temperature?:float,max_tokens?:int,json?:bool} $options
	 *
	 * @return AIResponse|\WP_Error
	 */
	public function generate( string $system_prompt, string $user_prompt, array $options = array() );

	/**
	 * Verify an API key by making a minimal, low-cost request.
	 *
	 * @return true|\WP_Error
	 */
	public function validate_api_key( string $api_key );
}
