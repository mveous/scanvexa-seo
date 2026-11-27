<?php
/**
 * Contract every multilingual-plugin adapter implements.
 *
 * @package Scvx\Modules\Multilingual
 */

namespace Scvx\Modules\Multilingual;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface LanguageAdapter {

	/** Human readable plugin name. */
	public function name(): string;

	/** Whether the plugin is active and usable. */
	public function is_active(): bool;

	/** Current front-end language code, or null. */
	public function current_language(): ?string;

	/** Default language code, or null. */
	public function default_language(): ?string;

	/**
	 * @return array<int,array{code:string,locale:string,name:string,home_url:string}>
	 */
	public function languages(): array;

	/**
	 * @return array<string,int> Language code => post ID (includes the post itself).
	 */
	public function translations_of( int $post_id ): array;

	/**
	 * @return array<string,int> Language code => term ID (includes the term itself).
	 */
	public function term_translations_of( int $term_id, string $taxonomy ): array;

	public function language_of( int $post_id ): ?string;

	/** Whether the plugin prints its own hreflang tags. */
	public function outputs_hreflang(): bool;

	/** Register a filter that removes the plugin's own hreflang output. */
	public function disable_native_hreflang(): void;
}
