<?php
/**
 * Settings storage, defaults, and the admin-post handlers that save each
 * settings tab. Rendering lives in Scvx\Admin\Views\SettingsView
 * and Scvx\Admin\Views\SettingsTabs\*; this class only owns data
 * (read, sanitize, persist).
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\AI\AIProviderManager;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Extras\ExtrasModule;
use Scvx\Features\CapabilityManager;
use Scvx\SEO\Output\SiteOutput;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings implements Registrable {

	public const OPTION = 'scvx_settings';

	private const EDITOR_TOOLS = array(
		'seo_analysis', 'readability_analysis', 'cornerstone', 'insights',
		'link_counter', 'inclusive_language', 'admin_bar',
	);

	/**
	 * Fields the classic (&classic=1) forms have no input for. A save that does
	 * not send one keeps its stored value; without this, a missing field would
	 * look like an emptied text box or an unticked checkbox.
	 *
	 * strip_category_base and facebook_app_id are on no screen at all: nothing
	 * uses them yet. Show them again once they have an effect.
	 */
	private const NOT_ON_CLASSIC_FORMS = array(
		'seo'         => array( 'site_name', 'alt_site_name', 'site_image', 'restrict_advanced', 'noindex_archives', 'strip_category_base' ),
		'general'     => array( 'site_type' ),
		'social'      => array( 'mastodon_url', 'facebook_app_id' ),
		'breadcrumbs' => array( 'prefix', 'archive_prefix', 'search_prefix', 'not_found_label' ),
		'titles'      => array( 'noindex_author', 'noindex_date', 'disable_format_archives' ),
		'output'      => array(
			'verify_ahrefs',
			'clean_oembed',
			'clean_pingback',
			'clean_powered_by',
			'disable_feeds',
			'disable_comment_feeds',
			'disable_feed_global',
			'disable_feed_author',
			'disable_feed_post_types',
			'disable_feed_categories',
			'disable_feed_tags',
			'disable_feed_custom_tax',
			'disable_feed_search',
		),
	);

	public function register(): void {
		add_action( 'admin_post_scvx_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_scvx_save_ai_providers', array( $this, 'handle_save_ai_providers' ) );
		add_action( 'admin_post_scvx_delete_api_key', array( $this, 'handle_delete_api_key' ) );
		add_action( 'admin_post_scvx_clear_sharing_log', array( $this, 'handle_clear_sharing_log' ) );
		add_action( 'admin_post_scvx_export_settings', array( $this, 'handle_export_settings' ) );
		add_action( 'admin_post_scvx_import_settings', array( $this, 'handle_import_settings' ) );
		add_action( 'admin_post_scvx_import_from_plugin', array( $this, 'handle_import_from_plugin' ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'general' => array(
				'site_type'                  => 'business',
				'disable_seo_plugin_notices' => false,
			),
			'seo'     => array(
				'title_separator'     => '-',
				'site_name'           => '',
				'alt_site_name'       => '',
				'site_image'          => '',
				'restrict_advanced'   => true,
				// Off: Google advises against hiding page 2 and later, and may stop following their links.
				'noindex_paginated'   => false,
				'noindex_archives'    => false,
				'strip_category_base' => false,
			),
			'social'  => array(
				'default_og_image' => '',
				'facebook_app_id'  => '',
				'twitter_username' => '',
				'facebook_url'     => '',
				'instagram_url'    => '',
				'linkedin_url'     => '',
				'youtube_url'      => '',
				'pinterest_url'    => '',
				'mastodon_url'     => '',
			),
			'schema'  => array(
				'organization_name' => '', // Blank follows the site title.
				'organization_type' => 'Organization',
				'organization_logo' => '',
				'represents'        => 'organization',
				'alt_name'          => '',
				'description'       => '',
				'email'             => '',
				'phone'             => '',
				'legal_name'        => '',
				'founding_date'     => '',
				'employees'         => '',
				'vat_id'            => '',
				'tax_id'            => '',
				'iso6523'           => '',
				'duns'              => '',
				'lei_code'          => '',
				'naics'             => '',
				'person_user'       => 0,
				'person_image'      => '',
			),
			'features' => array(
				'seo_analysis'         => true,
				'readability_analysis' => true,
				'cornerstone'          => true,
				'insights'             => true,
				'link_counter'         => true,
				'inclusive_language'   => false,
				'open_graph'           => true,
				'twitter_card'         => true,
				'slack_sharing'        => false,
				'admin_bar'            => true,
				'rest_endpoint'        => false,
				'schema_endpoint'      => false,
				'no_controls_types'    => array(),
				'article_types'        => array(),
				'type_images'          => array(),
			),
			'sitemap' => array(
				'enabled'             => true,
				'exclude_post_types'  => array(),
				'include_taxonomies'  => array(),
				'include_images'      => false,
			),
			'breadcrumbs' => array(
				'separator'  => '›',
				'home_label' => '',
				'max_depth'  => 0,
				'taxonomies' => array(),
				'prefix'         => '',
				'archive_prefix' => '',
				'search_prefix'  => '',
				'not_found_label' => '',
			),
			'output'  => array(
				'verify_google'     => '',
				'verify_bing'       => '',
				'verify_yandex'     => '',
				'verify_pinterest'  => '',
				'verify_baidu'      => '',
				'verify_ahrefs'     => '',
				'clean_generator'   => false,
				'clean_wlw_rsd'     => false,
				'clean_shortlink'   => false,
				'clean_feed_links'  => false,
				'clean_rest_link'   => false,
				'clean_oembed'      => false,
				'clean_pingback'    => false,
				'clean_powered_by'  => false,
				'disable_feeds'     => false,
				'disable_comment_feeds' => false,
				'disable_feed_global' => false,
				'disable_feed_author' => false,
				'disable_feed_post_types' => false,
				'disable_feed_categories' => false,
				'disable_feed_tags' => false,
				'disable_feed_custom_tax' => false,
				'disable_feed_search' => false,
				'rss_before'        => '',
				'rss_after'         => '',
				'auto_alt'          => false,
				'alt_pattern'       => '%filename%',
				'external_nofollow' => false,
				'external_new_tab'  => false,
			),
			'google'  => array(
				'enabled'           => false,
				'sc_property'       => '',
				'ga4_property'      => '',
				'pagespeed_enabled' => false,
			),
			'tools'   => array(
				'robots_txt_enabled' => false,
				'robots_txt'         => '',
			),
			'titles'  => array(
				'home_title'              => '',
				'home_description'        => '',
				'post_types'              => array(),
				'taxonomies'              => array(),
				'author_title'            => '',
				'author_description'      => '',
				'date_title'              => '',
				'date_description'        => '',
				'search_title'            => '',
				'search_description'      => '',
				'not_found_title'         => '',
				'not_found_description'   => '',
				'pt_archive_title'        => '',
				'pt_archive_description'  => '',
				'noindex_post_types'      => array(),
				'noindex_taxonomies'      => array(),
				'disable_date_archives'   => false,
				'disable_author_archives' => false,
				'redirect_attachments'    => false,
				'noindex_author'          => false,
				'noindex_date'            => false,
				'disable_format_archives' => false,
			),
			'privacy' => array(
				'ai_exclude'  => array(),
				'log_enabled' => true,
			),
			'llms'    => array(
				'enabled'      => false,
				'post_types'   => array( 'post', 'page' ),
				'include_full' => false,
				'summary'      => '',
				'max_links'    => 200,
			),
			'ai'      => array(
				'active_provider'       => '',
				'monthly_request_limit' => 0,
				'models'                => array(),
			),
			'content' => array(
				'focus_keyword_enabled' => true,
			),
			'advanced' => array(
				'remove_data_on_uninstall' => false,
				'window_enabled'           => false,
				'window_start'             => '01:00',
				'window_end'               => '06:00',
				'max_posts_per_run'        => 100,
				'max_seconds_per_run'      => 0,
				'max_load'                 => 0,
				'pause_on_stalled_cron'    => false,
			),
			'compatibility' => array(
				'control_titles'    => true,
				'control_meta'      => true,
				'control_canonical' => true,
				'control_opengraph' => true,
				'control_schema'    => true,
				'control_sitemap'   => true,
				'reviewed'          => false, // Whether someone chose the values above.
			),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function get_all(): array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$settings = array_replace_recursive( self::defaults(), $stored );

		// Keep the old fallback until it can be saved in the current image field.
		if ( '' === $settings['social']['default_og_image'] && '' !== $settings['seo']['site_image'] ) {
			$settings['social']['default_og_image'] = $settings['seo']['site_image'];
		}
		$settings['seo']['site_image'] = '';

		// The old switch covered both archive types. Each current switch can be edited independently.
		if ( ! empty( $settings['seo']['noindex_archives'] ) ) {
			$settings['titles']['noindex_author'] = true;
			$settings['titles']['noindex_date']   = true;
			$settings['seo']['noindex_archives']  = false;
		}

		$settings['features'] = array_replace( $settings['features'], array_fill_keys( self::EDITOR_TOOLS, true ) );
		$settings['features']['no_controls_types'] = array();
		$settings['content']['focus_keyword_enabled'] = true;

		return $settings;
	}

	/**
	 * Settings as the admin screens show them: the areas currently left to
	 * another active SEO plugin show as off, because that is what visitors get.
	 *
	 * @return array<string,mixed>
	 */
	public function get_for_screens(): array {
		$all      = $this->get_all();
		$detector = Plugin::instance()->get( 'compat.seo_plugins' );

		if ( $detector instanceof SeoPluginDetector ) {
			$all['compatibility'] = array_replace( $all['compatibility'], $detector->effective() );
		}

		return $all;
	}

	public function get( string $section, string $key, $default = null ) {
		$all = $this->get_all();

		return $all[ $section ][ $key ] ?? $default;
	}

	// -------------------------------------------------------------
	// Save handlers.
	// -------------------------------------------------------------

	public function handle_save_settings(): void {
		$this->guard( 'manage_settings' );

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() above.

		$sanitizers = $this->section_sanitizers();

		if ( ! isset( $sanitizers[ $tab ] ) ) {
			$this->redirect_back( $tab, 'invalid_tab' );
		}

		$raw     = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in guard() above; $raw is sanitized two lines below via the per-tab sanitizer callback, which whitelists every field.
		// Classic tabs can host controls from different option sections.
		$part = isset( $_POST['settings_part'] ) ? sanitize_key( wp_unslash( $_POST['settings_part'] ) ) : '';
		$parts = array(
			'feature_output'  => array( 'features', 'features', array( 'open_graph', 'twitter_card', 'slack_sharing', 'schema_endpoint', 'rest_endpoint' ) ),
			'editor_access'   => array( 'seo', 'extras', array( 'restrict_advanced' ) ),
			'robots_txt'      => array( 'tools', 'output', array( 'robots_txt_enabled', 'robots_txt' ) ),
			'uninstall'       => array( 'advanced', 'tools', array( 'remove_data_on_uninstall' ) ),
			'scan_limits'     => array( 'advanced', 'advanced', array( 'max_posts_per_run', 'max_seconds_per_run' ) ),
		);
		if ( isset( $parts[ $part ] ) && $tab === $parts[ $part ][0] ) {
			list( , $return_tab, $fields ) = $parts[ $part ];
			$fields = array_fill_keys( $fields, '' );
			$values = array_replace( $this->get_all()[ $tab ], $fields, array_intersect_key( $raw, $fields ) );
			$this->save_section( $tab, $values );
			$this->redirect_back( $return_tab, 'saved' );
		}

		$invalid = $this->validate_section( $tab, $raw );
		if ( $invalid ) {
			$this->redirect_back( $tab, 'error', $invalid->get_error_message() );
		}

		$this->save_section( $tab, $raw );

		$this->redirect_back( $tab, 'saved' );
	}

	/**
	 * Single "Save Changes" handler for the whole AI Providers tab: saves
	 * and verifies every submitted API key (a blank field leaves an
	 * already-connected provider's key untouched), persists each
	 * provider's chosen model and the active provider, and the monthly
	 * request limit — all in one action, like botisst-ai-chat-assistant's
	 * combined save-and-verify flow.
	 */
	public function handle_save_ai_providers(): void {
		$this->guard( 'manage_settings' );

		/** @var AIProviderManager|null $manager */
		$manager = Plugin::instance()->get( 'ai.providers' );

		if ( ! $manager ) {
			$this->redirect_back( 'ai', 'error', __( 'AI provider manager unavailable.', 'scanvexa-seo' ) );
		}

		$keys            = isset( $_POST['keys'] ) && is_array( $_POST['keys'] ) ? wp_unslash( $_POST['keys'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in guard() above; each value is sanitized and validated individually below via save_api_key().
		$models          = isset( $_POST['models'] ) && is_array( $_POST['models'] ) ? wp_unslash( $_POST['models'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in guard() above; sanitized per provider below.
		$active_provider = isset( $_POST['active_provider'] ) ? sanitize_key( wp_unslash( $_POST['active_provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() above.
		$monthly_limit   = isset( $_POST['settings']['monthly_request_limit'] ) ? absint( wp_unslash( $_POST['settings']['monthly_request_limit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() above.

		$errors = array();

		foreach ( $keys as $provider_id => $raw_key ) {
			$provider_id = sanitize_key( $provider_id );
			$api_key     = trim( sanitize_text_field( (string) $raw_key ) );

			if ( '' === $api_key ) {
				continue; // Blank: leave the existing key, if any, untouched.
			}

			$result = $manager->save_api_key( $provider_id, $api_key );

			if ( is_wp_error( $result ) ) {
				$errors[ $provider_id ] = $result->get_error_message();
			}
		}

		$all = $this->get_all();

		foreach ( $models as $provider_id => $model_id ) {
			$provider_id = sanitize_key( $provider_id );

			if ( ! $manager->has_api_key( $provider_id ) ) {
				continue; // No key connected for this provider: nothing to pick a model for.
			}

			$all['ai']['models'][ $provider_id ] = sanitize_text_field( (string) $model_id );
		}

		if ( '' !== $active_provider && $manager->has_provider( $active_provider ) && $manager->has_api_key( $active_provider ) ) {
			$all['ai']['active_provider'] = $active_provider;
		}

		$all['ai']['monthly_request_limit'] = $monthly_limit;

		update_option( self::OPTION, $all );

		if ( ! empty( $errors ) ) {
			$this->redirect_back( 'ai', 'error', implode( ' | ', $errors ) );
		}

		$this->redirect_back( 'ai', 'saved' );
	}

	public function handle_delete_api_key(): void {
		$this->guard( 'manage_settings' );

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() above.

		/** @var AIProviderManager|null $manager */
		$manager = Plugin::instance()->get( 'ai.providers' );
		$manager?->delete_api_key( $provider );

		$this->redirect_back( 'ai', 'deleted' );
	}

	/**
	 * Settings as exported: every section except AI provider choices; API keys
	 * live in a separate encrypted option and are never part of the export.
	 *
	 * @return array<string,mixed>
	 */
	public function export_data(): array {
		$all = $this->get_all();
		unset( $all['ai'] );

		return array(
			'plugin'    => 'scanvexa-seo',
			'version'   => defined( 'SCVX_VERSION' ) ? SCVX_VERSION : '',
			'settings'  => $all,
			'image_seo' => ExtrasModule::options()['image_seo'],
		);
	}

	/**
	 * Validate and apply an exported settings document. Every section goes
	 * through the same sanitizer as the settings form, unknown sections are
	 * ignored, and the AI section is never imported.
	 *
	 * @return array{imported:string[],ignored:string[]}|\WP_Error
	 */
	public function import_data( string $json ) {
		$doc = json_decode( $json, true );

		if ( ! is_array( $doc ) || 'scanvexa-seo' !== ( $doc['plugin'] ?? '' ) || ! is_array( $doc['settings'] ?? null ) ) {
			return new \WP_Error( 'scvx_bad_import', __( 'That is not a Scanvexa SEO settings export.', 'scanvexa-seo' ) );
		}

		$sanitizers = $this->section_sanitizers();
		$all        = $this->get_all();
		$imported   = array();
		$ignored    = array();

		foreach ( $doc['settings'] as $section => $values ) {
			$section = sanitize_key( (string) $section );

			if ( ! isset( $sanitizers[ $section ] ) || ! is_array( $values ) ) {
				$ignored[] = $section;
				continue;
			}

			// A document may hold only some of a section's settings, or unusable ones: those keep their current value.
			$current         = $all[ $section ] ?? array();
			$values          = array_replace( $current, $this->usable_values( $section, $values ) );
			$all[ $section ] = array_replace( $current, call_user_func( $sanitizers[ $section ], $values ) );
			$imported[]      = $section;
		}

		update_option( self::OPTION, $all );
		if ( is_array( $doc['image_seo'] ?? null ) && is_string( $doc['image_seo']['template'] ?? null ) ) {
			$image  = $doc['image_seo'];
			$extras = get_option( ExtrasModule::OPTION, array() );
			$extras = is_array( $extras ) ? $extras : array();
			$extras['image_seo'] = ExtrasModule::image_settings_for_save(
				! empty( $image['enabled'] ),
				$image['template'],
				(array) ( $image['saved_templates'] ?? array() )
			);
			update_option( ExtrasModule::OPTION, $extras, false );
			$imported[] = 'image_seo';
		}

		return array(
			'imported' => $imported,
			'ignored'  => $ignored,
		);
	}

	public function handle_export_settings(): void {
		$this->guard( 'manage_settings' );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="scanvexa-seo-settings.json"' );
		echo wp_json_encode( $this->export_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download, no HTML context.
		exit;
	}

	/**
	 * Copy SEO data from another SEO plugin, one batch per request. The form
	 * posts back with the cursor until the batch comes back short (done).
	 */
	public function handle_import_from_plugin(): void {
		$this->guard( 'manage_settings' );

		$source    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() above.
		$after     = isset( $_POST['after'] ) ? absint( wp_unslash( $_POST['after'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$overwrite = ! empty( $_POST['overwrite'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! isset( \Scvx\Tools\Importer::labels()[ $source ] ) ) {
			$this->redirect_back( 'tools', 'error', __( 'Unknown import source.', 'scanvexa-seo' ) );
		}

		$result = \Scvx\Tools\Importer::import_batch( $source, $after, $overwrite );

		$message = $result['done']
			/* translators: 1: number of posts, 2: number of fields */
			? sprintf( __( 'Import finished. This batch: %1$d posts, %2$d fields copied.', 'scanvexa-seo' ), $result['processed'], $result['fields'] )
			/* translators: 1: number of posts, 2: number of fields */
			: sprintf( __( 'Imported %1$d posts (%2$d fields) so far. Click Import again to continue.', 'scanvexa-seo' ), $result['processed'], $result['fields'] );

		set_transient( 'scvx_import_cursor_' . $source, $result['done'] ? 0 : $result['next_after'], HOUR_IN_SECONDS );

		$this->redirect_back( 'tools', 'saved', $message );
	}

	public function handle_import_settings(): void {
		$this->guard( 'manage_settings' );

		$json   = isset( $_POST['import_json'] ) ? (string) wp_unslash( $_POST['import_json'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in guard(); decoded and every field re-sanitized per section in import_data().
		$result = $this->import_data( $json );

		if ( is_wp_error( $result ) ) {
			$this->redirect_back( 'tools', 'error', $result->get_error_message() );
		}

		$this->redirect_back( 'tools', 'saved' );
	}

	/**
	 * Section => sanitizer callback. Shared by the settings form and settings import.
	 *
	 * @return array<string,callable>
	 */
	private function section_sanitizers(): array {
		return array(
			'general' => array( $this, 'sanitize_general' ),
			'seo'     => array( $this, 'sanitize_seo' ),
			'content' => array( $this, 'sanitize_content' ),
			'schema'  => array( $this, 'sanitize_schema' ),
			'sitemap' => array( $this, 'sanitize_sitemap' ),
			'llms'    => array( $this, 'sanitize_llms' ),
			'privacy' => array( $this, 'sanitize_privacy' ),
			'titles'  => array( $this, 'sanitize_titles' ),
			'output'  => array( $this, 'sanitize_output' ),
			'tools'   => array( $this, 'sanitize_tools' ),
			'google'  => array( $this, 'sanitize_google' ),
			'breadcrumbs' => array( $this, 'sanitize_breadcrumbs' ),
			'social'  => array( $this, 'sanitize_social' ),
			'advanced' => array( $this, 'sanitize_advanced' ),
			'compatibility' => array( $this, 'sanitize_compatibility' ),
			'features' => array( $this, 'sanitize_features' ),
		);
	}

	/**
	 * Whether a Site features toggle is on (defaults apply when never saved).
	 */
	public static function feature( string $key ): bool {
		if ( in_array( $key, self::EDITOR_TOOLS, true ) ) {
			return true;
		}

		$stored   = get_option( self::OPTION, array() );
		$defaults = self::defaults()['features'];
		$value    = is_array( $stored ) && isset( $stored['features'][ $key ] ) ? $stored['features'][ $key ] : ( $defaults[ $key ] ?? false );

		return ! empty( $value );
	}

	/**
	 * Public post types, minus attachments.
	 *
	 * @return string[]
	 */
	private function public_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		return array_values( $types );
	}

	private function sanitize_features( array $raw ): array {
		$clean = array_fill_keys( self::EDITOR_TOOLS, true );
		foreach ( array( 'open_graph', 'twitter_card', 'slack_sharing', 'rest_endpoint', 'schema_endpoint' ) as $flag ) {
			$clean[ $flag ] = array_key_exists( $flag, $raw ) ? ! empty( $raw[ $flag ] ) : self::feature( $flag );
		}

		$types                     = $this->public_post_types();
		$clean['no_controls_types'] = array();

		$article_choices = array( '', 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'None' );
		$clean['article_types'] = array();
		foreach ( (array) ( $raw['article_types'] ?? array() ) as $type => $article ) {
			$type = sanitize_key( (string) $type );
			if ( in_array( $type, $types, true ) && in_array( $article, $article_choices, true ) && '' !== $article ) {
				$clean['article_types'][ $type ] = $article;
			}
		}

		$clean['type_images'] = array();
		foreach ( (array) ( $raw['type_images'] ?? array() ) as $type => $url ) {
			$type = sanitize_key( (string) $type );
			$url  = is_string( $url ) ? esc_url_raw( $url ) : '';
			if ( in_array( $type, $types, true ) && '' !== $url ) {
				$clean['type_images'][ $type ] = $url;
			}
		}

		return $clean;
	}

	/**
	 * Section ids that have a form sanitizer (used by the REST settings API).
	 *
	 * @return string[]
	 */
	public function editable_sections(): array {
		return array_keys( $this->section_sanitizers() );
	}

	/**
	 * Sanitise and store one section exactly like handle_save_settings() does
	 * (array_replace into the stored section). Returns the saved section, or
	 * null for an unknown section.
	 *
	 * @param array<string,mixed> $raw Unsanitised field values.
	 * @return array<string,mixed>|null
	 */
	public function save_section( string $section, array $raw ): ?array {
		$sanitizers = $this->section_sanitizers();

		if ( ! isset( $sanitizers[ $section ] ) ) {
			return null;
		}

		$all     = $this->get_all();
		$current = $all[ $section ] ?? array();
		// A value of the wrong kind keeps what is stored; a missing one is an emptied field.
		$raw = $this->usable_values( $section, $raw ) + array_intersect_key( $current, $raw );
		if ( 'compatibility' === $section ) {
			$raw['reviewed'] = true;
		}

		$all[ $section ] = array_replace( $current, call_user_func( $sanitizers[ $section ], $this->keep_unposted( $section, $raw ) ) );

		update_option( self::OPTION, $all );

		return $all[ $section ];
	}

	/**
	 * Reason a section cannot be saved as typed, or null. The sanitizers clean up
	 * everything else; an unusable verification code would just disappear.
	 *
	 * @param array<string,mixed> $raw Unsanitised field values.
	 */
	public function validate_section( string $section, array $raw ): ?\WP_Error {
		$bad = 'output' === $section ? array_intersect_key( SiteOutput::VERIFICATION_SERVICES, $this->bad_verification_codes( $raw ) ) : array();

		return $bad
			? new \WP_Error(
				'scvx_invalid_code',
				sprintf(
					/* translators: %s: names of services, e.g. "Google, Bing" */
					__( 'Nothing was saved. This verification code does not look right: %s. Paste the code itself, or the whole meta tag the service gave you.', 'scanvexa-seo' ),
					implode( ', ', $bad )
				),
				array( 'status' => 400 )
			)
			: null;
	}

	/**
	 * @param array<string,mixed> $raw
	 * @return array<string,mixed> Entries of $raw that hold an unusable verification code.
	 */
	private function bad_verification_codes( array $raw ): array {
		return array_filter(
			array_intersect_key( $raw, SiteOutput::VERIFICATION ),
			static fn( $code ): bool => is_string( $code ) && '' !== trim( $code ) && '' === SiteOutput::clean_verification_code( $code )
		);
	}

	/**
	 * Drop what no sanitizer can make sense of: a list where text belongs (or the
	 * other way round), and unusable verification codes.
	 *
	 * @param array<string,mixed> $raw
	 * @return array<string,mixed>
	 */
	private function usable_values( string $section, array $raw ): array {
		foreach ( self::defaults()[ $section ] ?? array() as $key => $default ) {
			if ( isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) !== is_array( $default ) ) {
				unset( $raw[ $key ] );
			}
		}

		return 'output' === $section ? array_diff_key( $raw, $this->bad_verification_codes( $raw ) ) : $raw;
	}

	/**
	 * @param array<string,mixed> $raw Unsanitised field values.
	 * @return array<string,mixed>
	 */
	private function keep_unposted( string $section, array $raw ): array {
		$keys = array_flip( self::NOT_ON_CLASSIC_FORMS[ $section ] ?? array() );

		return $raw + array_intersect_key( $this->get_all()[ $section ] ?? array(), $keys );
	}

	public function handle_clear_sharing_log(): void {
		$this->guard( 'manage_settings' );

		\Scvx\DataSharing\Logger::clear();

		$this->redirect_back( 'privacy', 'saved' );
	}

	private function guard( string $action ): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'scvx_settings' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), 403 );
		}

		/** @var CapabilityManager|null $capabilities */
		$capabilities = Plugin::instance()->get( 'capabilities' );

		if ( ! $capabilities || ! $capabilities->current_user_can( $action ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), 403 );
		}
	}

	private function redirect_back( string $tab, string $status, string $message = '' ): void {
		$url = add_query_arg(
			array_filter(
				array(
					'page'    => 'scanvexa-seo-settings',
					'tab'     => $tab,
					'status'  => $status,
					'message' => $message ? rawurlencode( $message ) : '',
				)
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	// -------------------------------------------------------------
	// Sanitizers.
	// -------------------------------------------------------------

	private function sanitize_general( array $raw ): array {
		$allowed_types = array( 'blog', 'business', 'ecommerce', 'portfolio', 'news', 'local' );
		$type          = $raw['site_type'] ?? 'business';

		return array(
			'site_type'                  => in_array( $type, $allowed_types, true ) ? $type : 'business',
			'disable_seo_plugin_notices' => ! empty( $raw['disable_seo_plugin_notices'] ),
		);
	}

	private function sanitize_seo( array $raw ): array {
		return array(
			'title_separator'     => $this->sanitize_separator( $raw['title_separator'] ?? '' ),
			'site_name'           => mb_substr( Text::sanitize_line( $raw['site_name'] ?? '' ), 0, 100 ),
			'alt_site_name'       => mb_substr( Text::sanitize_line( $raw['alt_site_name'] ?? '' ), 0, 100 ),
			'site_image'          => isset( $raw['site_image'] ) ? esc_url_raw( $raw['site_image'] ) : '',
			'restrict_advanced'   => ! empty( $raw['restrict_advanced'] ),
			'noindex_paginated'   => ! empty( $raw['noindex_paginated'] ),
			'noindex_archives'    => ! empty( $raw['noindex_archives'] ),
			'strip_category_base' => ! empty( $raw['strip_category_base'] ),
		);
	}

	/**
	 * Short text between the page title and the site name; blank means "-".
	 * "<" is only kept on its own: followed by anything else it would be read as
	 * an HTML tag and cut the page title short.
	 *
	 * @param mixed $value
	 */
	private function sanitize_separator( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '<' !== $value ) {
			$value = str_replace( '<', '', wp_strip_all_tags( $value ) );
			$value = trim( mb_substr( Text::sanitize_line( $value ), 0, 10 ) );
		}

		return '' !== $value ? $value : '-';
	}

	private function sanitize_content( array $raw ): array {
		return array(
			'focus_keyword_enabled' => true,
		);
	}

	private function sanitize_schema( array $raw ): array {
		// The classic Schema form only posts some fields: keep what is already stored for the rest.
		$stored = get_option( self::OPTION, array() );
		$raw    = array_replace( is_array( $stored ) && isset( $stored['schema'] ) && is_array( $stored['schema'] ) ? $stored['schema'] : array(), $raw );

		$allowed_org_types = array( 'Organization', 'LocalBusiness', 'Corporation', 'EducationalOrganization', 'NGO' );
		$org_type          = $raw['organization_type'] ?? 'Organization';

		return array(
			'organization_name' => Text::sanitize_line( $raw['organization_name'] ?? '' ),
			'organization_type' => in_array( $org_type, $allowed_org_types, true ) ? $org_type : 'Organization',
			'organization_logo' => isset( $raw['organization_logo'] ) ? esc_url_raw( $raw['organization_logo'] ) : '',
			'represents'        => 'person' === ( $raw['represents'] ?? '' ) ? 'person' : 'organization',
			'alt_name'          => mb_substr( Text::sanitize_line( $raw['alt_name'] ?? '' ), 0, 100 ),
			'description'       => mb_substr( Text::sanitize_lines( $raw['description'] ?? '' ), 0, 500 ),
			'email'             => sanitize_email( (string) ( $raw['email'] ?? '' ) ),
			'phone'             => mb_substr( preg_replace( '/[^0-9+()\-.\s]/', '', (string) ( $raw['phone'] ?? '' ) ), 0, 30 ),
			'legal_name'        => mb_substr( Text::sanitize_line( $raw['legal_name'] ?? '' ), 0, 120 ),
			'founding_date'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $raw['founding_date'] ?? '' ) ) ? (string) $raw['founding_date'] : '',
			'employees'         => in_array( (string) ( $raw['employees'] ?? '' ), array( '', '1-10', '11-50', '51-200', '201-500', '501-1000', '1001-5000', '5001-10000', '10001+' ), true ) ? (string) ( $raw['employees'] ?? '' ) : '',
			'vat_id'            => mb_substr( sanitize_text_field( (string) ( $raw['vat_id'] ?? '' ) ), 0, 40 ),
			'tax_id'            => mb_substr( sanitize_text_field( (string) ( $raw['tax_id'] ?? '' ) ), 0, 40 ),
			'iso6523'           => mb_substr( sanitize_text_field( (string) ( $raw['iso6523'] ?? '' ) ), 0, 40 ),
			'duns'              => mb_substr( sanitize_text_field( (string) ( $raw['duns'] ?? '' ) ), 0, 40 ),
			'lei_code'          => mb_substr( sanitize_text_field( (string) ( $raw['lei_code'] ?? '' ) ), 0, 40 ),
			'naics'             => mb_substr( sanitize_text_field( (string) ( $raw['naics'] ?? '' ) ), 0, 40 ),
			'person_user'       => absint( $raw['person_user'] ?? 0 ),
			'person_image'      => isset( $raw['person_image'] ) ? esc_url_raw( $raw['person_image'] ) : '',
		);
	}

	private function sanitize_sitemap( array $raw ): array {
		$excluded = array();
		if ( ! empty( $raw['exclude_post_types'] ) && is_array( $raw['exclude_post_types'] ) ) {
			$excluded = array_map( 'sanitize_key', $raw['exclude_post_types'] );
		}

		$taxonomies = array();
		if ( ! empty( $raw['include_taxonomies'] ) && is_array( $raw['include_taxonomies'] ) ) {
			$taxonomies = array_values( array_intersect( array_values( (array) get_taxonomies( array( 'public' => true ), 'names' ) ), array_map( 'sanitize_key', $raw['include_taxonomies'] ) ) );
		}

		return array(
			'enabled'            => ! empty( $raw['enabled'] ),
			'exclude_post_types' => $excluded,
			'include_taxonomies' => $taxonomies,
			'include_images'     => ! empty( $raw['include_images'] ),
		);
	}

	private function sanitize_llms( array $raw ): array {
		$public = (array) get_post_types( array( 'public' => true ), 'names' );
		unset( $public['attachment'] );

		$types = array();
		if ( ! empty( $raw['post_types'] ) && is_array( $raw['post_types'] ) ) {
			$types = array_values( array_intersect( array_map( 'sanitize_key', $raw['post_types'] ), array_values( $public ) ) );
		}

		return array(
			'enabled'      => ! empty( $raw['enabled'] ),
			'post_types'   => $types,
			'include_full' => ! empty( $raw['include_full'] ),
			'summary'      => Text::sanitize_line( $raw['summary'] ?? '' ),
			'max_links'    => max( 1, min( 1000, absint( $raw['max_links'] ?? 200 ) ) ),
		);
	}

	private function sanitize_breadcrumbs( array $raw ): array {
		$separator  = Text::sanitize_line( $raw['separator'] ?? '' );
		$home_label = Text::sanitize_line( $raw['home_label'] ?? '' );

		$taxonomies = array();
		if ( ! empty( $raw['taxonomies'] ) && is_array( $raw['taxonomies'] ) ) {
			foreach ( $raw['taxonomies'] as $post_type => $taxonomy ) {
				$post_type = sanitize_key( (string) $post_type );
				$taxonomy  = sanitize_key( $taxonomy );

				// Keep only real pairs; '' means "default behaviour" and is not stored.
				if ( '' !== $taxonomy && post_type_exists( $post_type ) && taxonomy_exists( $taxonomy ) && object_in_taxonomy( $post_type, $taxonomy ) ) {
					$taxonomies[ $post_type ] = $taxonomy;
				}
			}
		}

		return array(
			'separator'  => '' !== $separator ? mb_substr( $separator, 0, 10 ) : '›',
			'home_label' => mb_substr( $home_label, 0, 60 ),
			'max_depth'  => min( 20, absint( $raw['max_depth'] ?? 0 ) ),
			'taxonomies' => $taxonomies,
			'prefix'         => mb_substr( Text::sanitize_line( $raw['prefix'] ?? '' ), 0, 60 ),
			'archive_prefix' => mb_substr( Text::sanitize_line( $raw['archive_prefix'] ?? '' ), 0, 60 ),
			'search_prefix'  => mb_substr( Text::sanitize_line( $raw['search_prefix'] ?? '' ), 0, 60 ),
			'not_found_label' => mb_substr( Text::sanitize_line( $raw['not_found_label'] ?? '' ), 0, 60 ),
		);
	}


	private function sanitize_titles( array $raw ): array {
		$public_types = (array) get_post_types( array( 'public' => true ), 'names' );
		unset( $public_types['attachment'] );
		$public_taxes = (array) get_taxonomies( array( 'public' => true ), 'names' );

		$clean = array();
		foreach ( array( 'home', 'author', 'date', 'search', 'not_found', 'pt_archive' ) as $kind ) {
			$clean[ $kind . '_title' ]       = Text::sanitize_line( $raw[ $kind . '_title' ] ?? '' );
			$clean[ $kind . '_description' ] = Text::sanitize_line( $raw[ $kind . '_description' ] ?? '' );
		}

		$clean['post_types'] = array();
		foreach ( (array) ( $raw['post_types'] ?? array() ) as $type => $templates ) {
			$type = sanitize_key( (string) $type );
			if ( in_array( $type, $public_types, true ) && is_array( $templates ) ) {
				$clean['post_types'][ $type ] = array(
					'title'       => Text::sanitize_line( $templates['title'] ?? '' ),
					'description' => Text::sanitize_line( $templates['description'] ?? '' ),
				);
			}
		}

		$clean['taxonomies'] = array();
		foreach ( (array) ( $raw['taxonomies'] ?? array() ) as $tax => $templates ) {
			$tax = sanitize_key( (string) $tax );
			if ( in_array( $tax, $public_taxes, true ) && is_array( $templates ) ) {
				$clean['taxonomies'][ $tax ] = array(
					'title'       => Text::sanitize_line( $templates['title'] ?? '' ),
					'description' => Text::sanitize_line( $templates['description'] ?? '' ),
				);
			}
		}

		$clean['noindex_post_types'] = array_values( array_intersect( $public_types, array_map( 'sanitize_key', (array) ( $raw['noindex_post_types'] ?? array() ) ) ) );
		$clean['noindex_taxonomies'] = array_values( array_intersect( $public_taxes, array_map( 'sanitize_key', (array) ( $raw['noindex_taxonomies'] ?? array() ) ) ) );

		foreach ( array( 'disable_date_archives', 'disable_author_archives', 'redirect_attachments', 'noindex_author', 'noindex_date', 'disable_format_archives' ) as $flag ) {
			$clean[ $flag ] = ! empty( $raw[ $flag ] );
		}

		return $clean;
	}

	private function sanitize_output( array $raw ): array {
		$clean = array();

		foreach ( array_keys( SiteOutput::VERIFICATION ) as $key ) {
			$clean[ $key ] = SiteOutput::clean_verification_code( (string) ( $raw[ $key ] ?? '' ) );
		}
		foreach ( array( 'clean_generator', 'clean_wlw_rsd', 'clean_shortlink', 'clean_feed_links', 'clean_rest_link', 'clean_oembed', 'clean_pingback', 'clean_powered_by', 'disable_feeds', 'disable_comment_feeds', 'disable_feed_global', 'disable_feed_author', 'disable_feed_post_types', 'disable_feed_categories', 'disable_feed_tags', 'disable_feed_custom_tax', 'disable_feed_search', 'external_nofollow', 'external_new_tab' ) as $flag ) {
			$clean[ $flag ] = ! empty( $raw[ $flag ] );
		}

		$clean['rss_before']  = wp_kses_post( mb_substr( (string) ( $raw['rss_before'] ?? '' ), 0, 1000 ) );
		$clean['rss_after']   = wp_kses_post( mb_substr( (string) ( $raw['rss_after'] ?? '' ), 0, 1000 ) );
		// Keep old exports readable without letting a Crawl optimization save reset ALT settings.
		if ( array_key_exists( 'auto_alt', $raw ) ) {
			$clean['auto_alt'] = ! empty( $raw['auto_alt'] );
		}
		if ( array_key_exists( 'alt_pattern', $raw ) ) {
			$pattern              = Text::sanitize_line( $raw['alt_pattern'] );
			$clean['alt_pattern'] = '' !== $pattern ? mb_substr( $pattern, 0, 120 ) : '%filename%';
		}

		return $clean;
	}

	private function sanitize_google( array $raw ): array {
		$sc  = trim( (string) ( $raw['sc_property'] ?? '' ) );
		$ga4 = trim( (string) ( $raw['ga4_property'] ?? '' ) );

		// A Search Console property is a URL prefix ("https://example.com/") or a domain property ("sc-domain:example.com").
		if ( ! preg_match( '#^(https?://[^\s]+/|sc-domain:[a-z0-9.\-]+)$#i', $sc ) ) {
			$sc = '';
		}
		if ( ! preg_match( '#^properties/\d+$#', $ga4 ) ) {
			$ga4 = '';
		}

		return array(
			'enabled'           => ! empty( $raw['enabled'] ),
			'sc_property'       => esc_url_raw( $sc ) === $sc || 0 === strpos( $sc, 'sc-domain:' ) ? $sc : '',
			'ga4_property'      => $ga4,
			'pagespeed_enabled' => ! empty( $raw['pagespeed_enabled'] ),
		);
	}

	private function sanitize_tools( array $raw ): array {
		// Rules often hold encoded addresses ("/caf%C3%A9/").
		$text = str_replace( array( "\r\n", "\r" ), "\n", Text::sanitize_lines( $raw['robots_txt'] ?? '' ) );

		return array(
			'robots_txt_enabled' => ! empty( $raw['robots_txt_enabled'] ),
			'robots_txt'         => mb_substr( $text, 0, 20000 ),
		);
	}

	private function sanitize_privacy( array $raw ): array {
		$excluded = array();
		if ( ! empty( $raw['ai_exclude'] ) && is_array( $raw['ai_exclude'] ) ) {
			$excluded = array_values( array_intersect( \Scvx\DataSharing\Inventory::data_type_ids(), array_map( 'sanitize_key', $raw['ai_exclude'] ) ) );
		}

		return array(
			'ai_exclude'  => $excluded,
			'log_enabled' => ! empty( $raw['log_enabled'] ),
		);
	}

	private function sanitize_social( array $raw ): array {
		return array(
			'default_og_image' => isset( $raw['default_og_image'] ) ? esc_url_raw( $raw['default_og_image'] ) : '',
			'facebook_app_id'  => isset( $raw['facebook_app_id'] ) ? sanitize_text_field( $raw['facebook_app_id'] ) : '',
			'twitter_username' => isset( $raw['twitter_username'] ) ? sanitize_text_field( ltrim( $raw['twitter_username'], '@' ) ) : '',
			'facebook_url'     => isset( $raw['facebook_url'] ) ? esc_url_raw( $raw['facebook_url'] ) : '',
			'instagram_url'    => isset( $raw['instagram_url'] ) ? esc_url_raw( $raw['instagram_url'] ) : '',
			'linkedin_url'     => isset( $raw['linkedin_url'] ) ? esc_url_raw( $raw['linkedin_url'] ) : '',
			'youtube_url'      => isset( $raw['youtube_url'] ) ? esc_url_raw( $raw['youtube_url'] ) : '',
			'pinterest_url'    => isset( $raw['pinterest_url'] ) ? esc_url_raw( $raw['pinterest_url'] ) : '',
			'mastodon_url'     => isset( $raw['mastodon_url'] ) ? esc_url_raw( $raw['mastodon_url'] ) : '',
		);
	}

	private function sanitize_advanced( array $raw ): array {

		$defaults  = self::defaults()['advanced'];
		$time      = static function ( $value, string $fallback ): string {
			$minutes = \Scvx\Cron\ScanWindow::parse_time( is_string( $value ) ? $value : '' );

			return null === $minutes ? $fallback : sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
		};

		return array(
			'remove_data_on_uninstall' => ! empty( $raw['remove_data_on_uninstall'] ),
			'window_enabled'           => ! empty( $raw['window_enabled'] ),
			'window_start'             => $time( $raw['window_start'] ?? '', $defaults['window_start'] ),
			'window_end'               => $time( $raw['window_end'] ?? '', $defaults['window_end'] ),
			'max_posts_per_run'        => max( 1, min( 500, absint( $raw['max_posts_per_run'] ?? 100 ) ) ),
			'max_seconds_per_run'      => max( 0, min( 300, absint( $raw['max_seconds_per_run'] ?? 0 ) ) ),
			'max_load'                 => max( 0.0, min( 1000.0, round( (float) ( $raw['max_load'] ?? 0 ), 2 ) ) ),
			'pause_on_stalled_cron'    => ! empty( $raw['pause_on_stalled_cron'] ),
		);
	}

	private function sanitize_compatibility( array $raw ): array {
		$clean = array();
		foreach ( array( 'titles', 'meta', 'canonical', 'opengraph', 'schema', 'sitemap' ) as $area ) {
			$clean[ 'control_' . $area ] = ! empty( $raw[ 'control_' . $area ] );
		}
		$clean['reviewed'] = ! empty( $raw['reviewed'] );

		return $clean;
	}
}
