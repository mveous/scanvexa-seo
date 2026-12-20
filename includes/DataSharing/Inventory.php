<?php
/**
 * Inventory of everything this plugin can send to an external service:
 * the data types (what), and the destinations (where, when, and with which
 * credentials). It is the single source of truth for the Privacy tab, the
 * opt-out policy and the request log's whitelist.
 *
 * The built-in destinations were traced from the code: the only outbound
 * network traffic in Scanvexa SEO Free is to the three AI providers, through
 * AIProviderManager (content generation) and AbstractProvider (key validation
 * and model listing). Scans, sitemaps, schema, llms.txt and breadcrumbs
 * run locally. Add-ons register their own destinations with the
 * scvx/data_sharing_destinations filter.
 *
 * @package Scvx\DataSharing
 */

namespace Scvx\DataSharing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Inventory {

	/** Logged for prompts that were not assembled through PromptManager (e.g. add-ons); they cannot be field-filtered. */
	public const UNCLASSIFIED = 'unclassified';

	/**
	 * Data types an admin can opt out of. "fields" are the prompt-context
	 * keys covered by the type; "personal" marks data about a person.
	 *
	 * @return array<string,array{label:string,description:string,fields:string[],personal:bool}>
	 */
	public static function data_types(): array {
		return array(
			'page_title'      => array(
				'label'       => __( 'Page titles', 'scanvexa-seo' ),
				'description' => __( 'The title of the post or page being analyzed (up to 300 characters). Internal-link suggestions also send the titles of up to 25 other published pages on your site.', 'scanvexa-seo' ),
				'fields'      => array( 'content_title', 'link_candidates' ),
				'personal'    => false,
			),
			'content_excerpt' => array(
				'label'       => __( 'Content excerpts', 'scanvexa-seo' ),
				'description' => __( 'The excerpt, or the first ~60–80 words of the page text (excerpt up to 800 characters; surrounding text for image ALT up to 500).', 'scanvexa-seo' ),
				'fields'      => array( 'excerpt', 'surrounding_context' ),
				'personal'    => false,
			),
			'page_body'       => array(
				'label'       => __( 'Full page text', 'scanvexa-seo' ),
				'description' => __( 'Up to 4,000 characters of the page body, used by content analysis, the spelling and grammar check and internal-link suggestions.', 'scanvexa-seo' ),
				'fields'      => array( 'body' ),
				'personal'    => false,
			),
			'focus_keyword'   => array(
				'label'       => __( 'Focus keywords', 'scanvexa-seo' ),
				'description' => __( 'The focus keyword you set for the page.', 'scanvexa-seo' ),
				'fields'      => array( 'focus_keyword' ),
				'personal'    => false,
			),
			'site_identity'   => array(
				'label'       => __( 'Site name and language', 'scanvexa-seo' ),
				'description' => __( 'The site title and content language, included in every AI request.', 'scanvexa-seo' ),
				'fields'      => array( 'site_name', 'site_language' ),
				'personal'    => false,
			),
			'page_url'        => array(
				'label'       => __( 'Page URLs', 'scanvexa-seo' ),
				'description' => __( 'The permalink of the page (AI schema generation, and IndexNow if you enable it). Only the AI use can be opted out here; turn IndexNow off in Tools.', 'scanvexa-seo' ),
				'fields'      => array( 'url' ),
				'personal'    => false,
			),
			'author_name'     => array(
				'label'       => __( 'Author names', 'scanvexa-seo' ),
				'description' => __( 'The display name of the post author (schema generation only). This is personal data.', 'scanvexa-seo' ),
				'fields'      => array( 'author' ),
				'personal'    => true,
			),
			'dates'           => array(
				'label'       => __( 'Published and modified dates', 'scanvexa-seo' ),
				'description' => __( 'When the page was published and last modified (schema generation only).', 'scanvexa-seo' ),
				'fields'      => array( 'published_date', 'modified_date' ),
				'personal'    => false,
			),
			'file_name'       => array(
				'label'       => __( 'Media file names', 'scanvexa-seo' ),
				'description' => __( 'The file name of an image when generating ALT text. Image files themselves are never uploaded.', 'scanvexa-seo' ),
				'fields'      => array( 'file_name' ),
				'personal'    => false,
			),
		);
	}

	/**
	 * Prompt-context field key => data type id.
	 *
	 * @return array<string,string>
	 */
	public static function field_map(): array {
		$map = array();
		foreach ( self::data_types() as $id => $type ) {
			foreach ( $type['fields'] as $field ) {
				$map[ $field ] = $id;
			}
		}

		return $map;
	}

	/**
	 * @return string[]
	 */
	public static function data_type_ids(): array {
		return array_keys( self::data_types() );
	}

	/**
	 * Every destination content or credentials can be sent to.
	 *
	 * @return array<string,array{label:string,host:string,endpoint:string,source:string,purposes:string[],trigger:string,data_types:string[],credentials:string,opt_out:bool}>
	 */
	public static function destinations(): array {
		$ai_types = array( 'page_title', 'content_excerpt', 'page_body', 'focus_keyword', 'site_identity', 'page_url', 'author_name', 'dates', 'file_name' );
		/* translators: shown for each AI provider */
		$ai_trigger = __( 'Only when an admin or editor clicks an AI action (generate title, description, ALT text, keywords or schema), or when an add-on runs an AI task. Saving or checking an API key also contacts the provider. Never during scans.', 'scanvexa-seo' );
		$ai_cred    = __( 'Your own API key, sent to the provider to authenticate. It is stored encrypted and is never written to the log.', 'scanvexa-seo' );

		$destinations = array(
			'openai'    => array(
				'label'       => 'OpenAI',
				'host'        => 'api.openai.com',
				'endpoint'    => 'https://api.openai.com/v1/',
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'title_generation', 'meta_description_generation', 'alt_text_generation', 'keyword_suggestions', 'schema_generation', 'excerpt_generation', 'grammar_check', 'internal_link_suggestions', 'validate_api_key', 'list_models' ),
				'trigger'     => $ai_trigger,
				'data_types'  => $ai_types,
				'credentials' => $ai_cred,
				'opt_out'     => true,
			),
			'gemini'    => array(
				'label'       => 'Google Gemini',
				'host'        => 'generativelanguage.googleapis.com',
				'endpoint'    => 'https://generativelanguage.googleapis.com/',
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'title_generation', 'meta_description_generation', 'alt_text_generation', 'keyword_suggestions', 'schema_generation', 'excerpt_generation', 'grammar_check', 'internal_link_suggestions', 'validate_api_key', 'list_models' ),
				'trigger'     => $ai_trigger,
				'data_types'  => $ai_types,
				'credentials' => $ai_cred,
				'opt_out'     => true,
			),
			'anthropic' => array(
				'label'       => 'Anthropic',
				'host'        => 'api.anthropic.com',
				'endpoint'    => 'https://api.anthropic.com/v1/',
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'title_generation', 'meta_description_generation', 'alt_text_generation', 'keyword_suggestions', 'schema_generation', 'excerpt_generation', 'grammar_check', 'internal_link_suggestions', 'validate_api_key', 'list_models' ),
				'trigger'     => $ai_trigger,
				'data_types'  => $ai_types,
				'credentials' => $ai_cred,
				'opt_out'     => true,
			),
			'google_oauth'     => array(
				'label'       => 'Google sign-in (OAuth)',
				'host'        => 'oauth2.googleapis.com',
				'endpoint'    => 'https://oauth2.googleapis.com/token',
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'oauth_token' ),
				'trigger'     => __( 'Only if you turn on Google integrations in Settings → Google: when you connect, and when the access token needs refreshing.', 'scanvexa-seo' ),
				'data_types'  => array(),
				'credentials' => __( 'Your own OAuth client ID and secret and the refresh token. Stored encrypted; never logged. No site content is sent.', 'scanvexa-seo' ),
				'opt_out'     => false,
			),
			'google_sc'        => array(
				'label'       => 'Google Search Console',
				'host'        => 'www.googleapis.com',
				'endpoint'    => 'https://www.googleapis.com/webmasters/v3/sites',
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'list_properties', 'search_analytics' ),
				'trigger'     => __( 'Only with Google integrations on and connected: a daily background refresh and the buttons in Settings → Google. Read-only.', 'scanvexa-seo' ),
				'data_types'  => array(),
				'credentials' => __( 'OAuth access token. Only your Search Console property and a date range are sent; no page content. Data comes back to your site.', 'scanvexa-seo' ),
				'opt_out'     => false,
			),
			'google_ga4'       => array(
				'label'       => 'Google Analytics 4',
				'host'        => 'analyticsdata.googleapis.com',
				'endpoint'    => 'https://analyticsdata.googleapis.com/v1beta/',
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'list_properties', 'page_report' ),
				'trigger'     => __( 'Only with Google integrations on and connected, and a GA4 property chosen: a daily background refresh and the buttons in Settings → Google. Read-only.', 'scanvexa-seo' ),
				'data_types'  => array(),
				'credentials' => __( 'OAuth access token. Only your GA4 property id and a date range are sent; no page content.', 'scanvexa-seo' ),
				'opt_out'     => false,
			),
			'google_pagespeed' => array(
				'label'       => 'Google PageSpeed Insights',
				'host'        => 'www.googleapis.com',
				'endpoint'    => 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed',
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'pagespeed_test' ),
				'trigger'     => __( 'Only if you turn on PageSpeed in Settings → Google, and only when you press a test button. Google loads the page you name.', 'scanvexa-seo' ),
				'data_types'  => array( 'page_url' ),
				'credentials' => __( 'Optional API key (sent in the query string, as Google requires; never logged). Only URLs on your own site can be tested.', 'scanvexa-seo' ),
				'opt_out'     => false,
			),
			'indexnow'  => array(
				'label'       => 'IndexNow (Bing, Yandex and others)',
				'host'        => 'api.indexnow.org',
				'endpoint'    => 'https://api.indexnow.org/indexnow',
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'indexnow_ping' ),
				'trigger'     => __( 'Only if you turn on IndexNow in Settings → Tools: when a public, indexable page is published, updated or unpublished. Off by default.', 'scanvexa-seo' ),
				'data_types'  => array( 'page_url' ),
				'credentials' => __( 'Your IndexNow key. It is public by design (also served at /{key}.txt so search engines can verify ownership) and is never written to the log.', 'scanvexa-seo' ),
				'opt_out'     => false,
			),
		);

		// The sign-in service is only a destination when one is configured.
		$broker = ( new \Scvx\Google\Connection() )->broker_url();
		if ( '' !== $broker ) {
			$destinations['google_broker'] = array(
				'label'       => __( 'Google sign-in service', 'scanvexa-seo' ),
				'host'        => (string) wp_parse_url( $broker, PHP_URL_HOST ),
				'endpoint'    => $broker,
				'source'      => 'scanvexa-seo',
				'purposes'    => array( 'broker_redeem', 'broker_refresh' ),
				'trigger'     => __( 'Only when you press "Sign in with Google", and whenever the connection needs a fresh access token. This service holds the Google OAuth client; it does not receive your content.', 'scanvexa-seo' ),
				'data_types'  => array(),
				'credentials' => __( 'Your site address, a one-time sign-in code, and (to refresh access) your Google refresh token. The refresh token is stored encrypted on your site and never logged.', 'scanvexa-seo' ),
				'opt_out'     => false,
			);
		}

		/**
		 * Lets add-ons declare their own outbound destinations so they appear in
		 * the Privacy tab and are accepted by the request log. Each entry needs
		 * the same keys as the built-in ones; set 'source' to the add-on slug.
		 *
		 * @param array<string,array<string,mixed>> $destinations
		 */
		$filtered = (array) apply_filters( 'scvx/data_sharing_destinations', $destinations );

		$clean = array();
		foreach ( $filtered as $id => $d ) {
			$id = sanitize_key( (string) $id );
			if ( '' === $id || ! is_array( $d ) ) {
				continue;
			}
			$clean[ $id ] = array_merge(
				array(
					'label'       => $id,
					'host'        => '',
					'endpoint'    => '',
					'source'      => 'add-on',
					'purposes'    => array(),
					'trigger'     => '',
					'data_types'  => array(),
					'credentials' => '',
					'opt_out'     => false,
				),
				$d
			);
		}

		return $clean;
	}

	/**
	 * Human labels for the logged purposes.
	 *
	 * @return array<string,string>
	 */
	public static function purpose_labels(): array {
		$labels = array(
			'title_generation'            => __( 'Generate SEO title', 'scanvexa-seo' ),
			'meta_description_generation' => __( 'Generate meta description', 'scanvexa-seo' ),
			'alt_text_generation'         => __( 'Generate image ALT text', 'scanvexa-seo' ),
			'keyword_suggestions'         => __( 'Suggest keywords', 'scanvexa-seo' ),
			'excerpt_generation'          => __( 'Write excerpt', 'scanvexa-seo' ),
			'grammar_check'               => __( 'Check spelling and grammar', 'scanvexa-seo' ),
			'internal_link_suggestions'   => __( 'Suggest internal links', 'scanvexa-seo' ),
			'schema_generation'           => __( 'Generate schema markup', 'scanvexa-seo' ),
			'content_analysis'            => __( 'AI content analysis', 'scanvexa-seo' ),
			'validate_api_key'            => __( 'Verify API key', 'scanvexa-seo' ),
			'list_models'                 => __( 'List available models', 'scanvexa-seo' ),
			'broker_redeem'               => __( 'Finish Google sign-in', 'scanvexa-seo' ),
			'broker_refresh'              => __( 'Refresh Google access', 'scanvexa-seo' ),
			'oauth_token'                 => __( 'Google sign-in / token refresh', 'scanvexa-seo' ),
			'list_properties'             => __( 'List Google properties', 'scanvexa-seo' ),
			'search_analytics'            => __( 'Fetch Search Console performance data', 'scanvexa-seo' ),
			'page_report'                 => __( 'Fetch Google Analytics page report', 'scanvexa-seo' ),
			'pagespeed_test'              => __( 'Run PageSpeed Insights test', 'scanvexa-seo' ),
			'indexnow_ping'               => __( 'Notify search engines of changed pages (IndexNow)', 'scanvexa-seo' ),
		);

		/**
		 * Lets add-ons name the purposes they log.
		 *
		 * @param array<string,string> $labels Purpose id => label.
		 */
		return (array) apply_filters( 'scvx/data_sharing_purpose_labels', $labels );
	}
}
