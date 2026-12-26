<?php
/**
 * REST API behind the React settings screen.
 *
 *   GET  scvx/v1/settings/<section>          one settings section (defaults merged)
 *   POST scvx/v1/settings/<section>          { values } -> sanitised with the same
 *                                            per-section sanitiser as the PHP form handler
 *   GET  scvx/v1/settings-meta/titles        post types, taxonomies, template variables
 *   GET  scvx/v1/status                      status overview (AI, Google, sitemap, schema, sharing)
 *   GET  scvx/v1/ai/providers                providers, key flags and masks, models saved, usage
 *   POST scvx/v1/ai/providers                save keys / models / active provider / monthly limit
 *   GET  scvx/v1/ai/providers/<id>/models    live model list for a connected provider
 *   DELETE scvx/v1/ai/providers/<id>/key     remove a stored key
 *   GET  scvx/v1/google                      connection state, property lists, cached data (no secrets)
 *   POST scvx/v1/google/credentials          save OAuth client / PageSpeed key (blank secret = keep)
 *   POST scvx/v1/google/(load-properties|refresh|disconnect|pagespeed)
 *
 * API keys, client secrets and tokens are never returned: only "has key" flags
 * and a masked suffix. GET scvx/v1/settings (all sections) lives in
 * REST\Controllers\SettingsController and is untouched.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Admin\Settings;
use Scvx\AI\AIProviderManager;
use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\DataSharing\Inventory;
use Scvx\DataSharing\Policy;
use Scvx\Google\Credentials;
use Scvx\Google\GoogleData;
use Scvx\Google\PageSpeed;
use Scvx\Google\SearchConsole;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SettingsApi extends AbstractController {

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		$perm = $this->permission( 'manage_settings' );

		register_rest_route(
			self::NAMESPACE,
			'/settings/(?P<section>[a-z_]+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_section' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_section' ),
					'permission_callback' => $perm,
				),
			)
		);

		register_rest_route( self::NAMESPACE, '/settings-batch', array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( $this, 'get_batch' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NAMESPACE, '/settings-meta/titles', array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( $this, 'titles_meta' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NAMESPACE, '/status', array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( $this, 'status' ), 'permission_callback' => $perm ) );

		register_rest_route(
			self::NAMESPACE,
			'/ai/providers',
			array(
				array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( $this, 'ai_state' ), 'permission_callback' => $perm ),
				array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( $this, 'ai_save' ), 'permission_callback' => $perm ),
			)
		);
		register_rest_route( self::NAMESPACE, '/ai/providers/(?P<id>[a-z0-9_-]+)/models', array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( $this, 'ai_models' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NAMESPACE, '/ai/providers/(?P<id>[a-z0-9_-]+)/key', array( 'methods' => \WP_REST_Server::DELETABLE, 'callback' => array( $this, 'ai_delete_key' ), 'permission_callback' => $perm ) );

		register_rest_route( self::NAMESPACE, '/google', array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( $this, 'google_state' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NAMESPACE, '/google/credentials', array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( $this, 'google_credentials' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NAMESPACE, '/google/(?P<action>load-properties|refresh|disconnect|pagespeed)', array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( $this, 'google_action' ), 'permission_callback' => $perm ) );
	}

	// -----------------------------------------------------------------
	// Generic sections.
	// -----------------------------------------------------------------

	private function settings(): Settings {
		return $this->plugin->get( 'admin.settings' );
	}

	public function get_section( \WP_REST_Request $request ): \WP_REST_Response {
		$section = sanitize_key( (string) $request['section'] );
		$data    = $this->section_values( $section );
		if ( null === $data ) {
			return $this->error( new \WP_Error( 'scvx_unknown_section', __( 'Unknown settings section.', 'scanvexa-seo' ) ), 404 );
		}

		return $this->success( $request['for_save'] ? array( 'values' => $data, 'revision' => self::section_revision( $data ) ) : $data );
	}

	private function section_values( string $section ): ?array {
		$data = $this->settings()->get_for_screens()[ $section ] ?? null;
		if ( null !== $data && 'seo' === $section ) {
			$data['tagline'] = (string) get_option( 'blogdescription', '' );
		}
		return $data;
	}

	/** The version of the section and any WordPress fields shown alongside it. */
	private static function section_revision( array $values ): string {
		return hash( 'sha256', (string) wp_json_encode( $values ) );
	}

	/**
	 * Several sections in one request (pages that edit more than one section).
	 */
	public function get_batch( \WP_REST_Request $request ): \WP_REST_Response {
		$all  = $this->settings()->get_for_screens();
		$out  = array();
		$list = array_filter( array_map( 'sanitize_key', explode( ',', (string) $request->get_param( 'sections' ) ) ) );

		foreach ( $list as $section ) {
			if ( isset( $all[ $section ] ) ) {
				$out[ $section ] = $all[ $section ];
				if ( 'seo' === $section ) {
					$out[ $section ]['tagline'] = (string) get_option( 'blogdescription', '' );
				}
			}
		}

		return $this->success( $out );
	}

	public function save_section( \WP_REST_Request $request ): \WP_REST_Response {
		$section = sanitize_key( (string) $request['section'] );
		$body    = $request->get_json_params();
		$values  = is_array( $body ) && isset( $body['values'] ) && is_array( $body['values'] ) ? $body['values'] : array();

		$invalid = $this->settings()->validate_section( $section, $values );
		if ( $invalid ) {
			return $this->error( $invalid, 400 );
		}

		global $wpdb;
		// All sections share one option row. Serialize the revision check and write on this site.
		$lock = 'scvx_settings_' . md5( DB_NAME . ':' . $wpdb->options );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-scoped database lock, never cache it.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 5 )', $lock ) ) ) {
			return $this->error( new \WP_Error( 'scvx_settings_busy', __( 'Another settings save is in progress. Try saving again.', 'scanvexa-seo' ) ), 409 );
		}
		try {
			// This request may have loaded the option before the preceding writer committed.
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( Settings::OPTION, 'options' );
			wp_cache_delete( 'blogdescription', 'options' );

			if ( isset( $body['revision'] ) ) {
				$current = $this->section_values( $section );
				if ( null !== $current && self::section_revision( $current ) !== $body['revision'] ) {
					return $this->error( new \WP_Error( 'scvx_settings_stale', __( 'Settings changed while you were saving. Try saving again.', 'scanvexa-seo' ) ), 409 );
				}
			}

			return $this->write_section( $section, $values );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/** Save a validated settings section while holding the settings lock. */
	private function write_section( string $section, array $values ): \WP_REST_Response {
		$saved = $this->settings()->save_section( $section, $values );
		if ( null === $saved ) {
			return $this->error( new \WP_Error( 'scvx_unknown_section', __( 'Unknown settings section.', 'scanvexa-seo' ) ), 404 );
		}

		// The tagline is the WordPress one (Settings > General), like Yoast's Site basics.
		if ( 'seo' === $section ) {
			if ( isset( $values['tagline'] ) && is_string( $values['tagline'] ) ) {
				update_option( 'blogdescription', Text::sanitize_line( $values['tagline'] ) );
			}
			$saved['tagline'] = (string) get_option( 'blogdescription', '' );
		}

		return $this->success( $saved );
	}

	/**
	 * Public post types, taxonomies and template variables for the Search appearance tab.
	 */
	public function titles_meta(): \WP_REST_Response {
		$types = (array) get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		$taxes = (array) get_taxonomies( array( 'public' => true ), 'objects' );
		$vars  = array();

		foreach ( \Scvx\SEO\Templates\Variables::documented() as $name => $description ) {
			$vars[] = array( 'name' => (string) $name, 'description' => (string) $description );
		}

		return $this->success(
			array(
				'post_types' => array_values( array_map( static fn( $t ) => array( 'name' => $t->name, 'label' => $t->labels->name, 'nav' => (bool) $t->show_in_nav_menus ), $types ) ),
				'taxonomies' => array_values( array_map( static fn( $t ) => array( 'name' => $t->name, 'label' => $t->labels->name, 'nav' => (bool) $t->show_in_nav_menus ), $taxes ) ),
				'variables'  => $vars,
				'site_name'  => get_bloginfo( 'name' ),
				'separator'  => (string) $this->settings()->get( 'seo', 'title_separator', '-' ),
			)
		);
	}

	/**
	 * One-glance status of the main features, from real stored state.
	 */
	public function status( \WP_REST_Request $request ): \WP_REST_Response {
		$providers = $this->plugin->get( 'ai.providers' );
		$compat    = $this->plugin->get( 'compat.seo_plugins' );
		$all       = $this->settings()->get_all();

		return $this->success(
			array(
				'ai'            => $providers ? $providers->is_configured() : false,
				'google'        => Credentials::enabled() && Credentials::is_connected(),
				'sitemap'       => ! empty( $all['sitemap']['enabled'] ) && ( ! $compat || $compat->controls( 'sitemap' ) ),
				'schema'        => $compat ? $compat->controls( 'schema' ) : true,
				'sharing_off'   => count( Policy::excluded_types() ),
				'sharing_total' => count( Inventory::data_type_ids() ),
			)
		);
	}

	// -----------------------------------------------------------------
	// AI providers.
	// -----------------------------------------------------------------

	private function manager(): ?AIProviderManager {
		$manager = $this->plugin->get( 'ai.providers' );

		return $manager instanceof AIProviderManager ? $manager : null;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function ai_payload( AIProviderManager $manager ): array {
		$ai      = $this->settings()->get_all()['ai'];
		$usage   = $this->plugin->get( 'ai.usage' );
		$rows    = array();
		$summary = $usage ? $usage->get_summary( 30 ) : array( 'requests' => 0, 'tokens' => 0, 'cost' => 0, 'unpriced' => 0, 'by_provider' => array() );

		foreach ( $manager->get_providers() as $id => $label ) {
			$masked = $manager->get_masked_key( $id );
			$rows[] = array(
				'id'       => $id,
				'label'    => $label,
				'logo_url' => $manager->get_logo_url( $id ),
				'has_key'  => null !== $masked,
				'masked'   => $masked ?? '',
				'model'    => (string) ( $ai['models'][ $id ] ?? '' ),
			);
		}

		return array(
			'providers'       => $rows,
			'active_provider' => (string) ( $ai['active_provider'] ?? '' ),
			'monthly_limit'   => (int) ( $ai['monthly_request_limit'] ?? 0 ),
			'month_requests'  => $usage ? $usage->requests_this_month() : 0,
			'usage'           => $summary,
		);
	}

	public function ai_state(): \WP_REST_Response {
		$manager = $this->manager();
		if ( ! $manager ) {
			return $this->error( new \WP_Error( 'scvx_no_ai', __( 'AI provider manager unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		return $this->success( $this->ai_payload( $manager ) );
	}

	public function ai_models( \WP_REST_Request $request ): \WP_REST_Response {
		$manager = $this->manager();
		$id      = sanitize_key( (string) $request['id'] );

		if ( ! $manager || ! $manager->has_provider( $id ) ) {
			return $this->error( new \WP_Error( 'scvx_unknown_provider', __( 'Unknown AI provider.', 'scanvexa-seo' ) ), 404 );
		}

		$models = $manager->has_api_key( $id ) ? $manager->get_models( $id ) : array();
		$out    = array();
		foreach ( $models as $model_id => $label ) {
			$out[] = array( 'id' => (string) $model_id, 'label' => (string) $label );
		}

		return $this->success( array( 'models' => $out ) );
	}

	/**
	 * Same behaviour as Settings::handle_save_ai_providers(): verify and store
	 * each submitted key (blank keeps the existing one), per-provider model,
	 * active provider and monthly limit.
	 */
	public function ai_save( \WP_REST_Request $request ): \WP_REST_Response {
		$manager = $this->manager();
		if ( ! $manager ) {
			return $this->error( new \WP_Error( 'scvx_no_ai', __( 'AI provider manager unavailable.', 'scanvexa-seo' ) ), 500 );
		}

		$body   = (array) $request->get_json_params();
		$keys   = isset( $body['keys'] ) && is_array( $body['keys'] ) ? $body['keys'] : array();
		$models = isset( $body['models'] ) && is_array( $body['models'] ) ? $body['models'] : array();
		$active = isset( $body['active_provider'] ) ? sanitize_key( (string) $body['active_provider'] ) : '';
		$limit  = isset( $body['monthly_limit'] ) ? absint( $body['monthly_limit'] ) : 0;

		$errors = array();
		foreach ( $keys as $provider_id => $raw_key ) {
			$provider_id = sanitize_key( (string) $provider_id );
			$api_key     = trim( sanitize_text_field( (string) $raw_key ) );

			if ( '' === $api_key ) {
				continue;
			}

			$result = $manager->save_api_key( $provider_id, $api_key );
			if ( is_wp_error( $result ) ) {
				$errors[ $provider_id ] = $result->get_error_message();
			}
		}

		$all = $this->settings()->get_all();
		foreach ( $models as $provider_id => $model_id ) {
			$provider_id = sanitize_key( (string) $provider_id );
			if ( ! $manager->has_api_key( $provider_id ) ) {
				continue;
			}
			$all['ai']['models'][ $provider_id ] = sanitize_text_field( (string) $model_id );
		}

		if ( '' !== $active && $manager->has_provider( $active ) && $manager->has_api_key( $active ) ) {
			$all['ai']['active_provider'] = $active;
		}
		$all['ai']['monthly_request_limit'] = $limit;

		update_option( Settings::OPTION, $all );

		$payload           = $this->ai_payload( $manager );
		$payload['errors'] = (object) $errors;

		return $this->success( $payload );
	}

	public function ai_delete_key( \WP_REST_Request $request ): \WP_REST_Response {
		$manager = $this->manager();
		$id      = sanitize_key( (string) $request['id'] );

		if ( ! $manager || ! $manager->has_provider( $id ) ) {
			return $this->error( new \WP_Error( 'scvx_unknown_provider', __( 'Unknown AI provider.', 'scanvexa-seo' ) ), 404 );
		}

		$manager->delete_api_key( $id );

		return $this->success( $this->ai_payload( $manager ) );
	}

	// -----------------------------------------------------------------
	// Google.
	// -----------------------------------------------------------------

	/**
	 * @return array<string,mixed>
	 */
	private function google_payload(): array {
		$connection = $this->plugin->get( 'google.connection' );
		$data       = $this->plugin->get( 'google.data' );
		$broker     = $connection && $connection->broker_available();
		$connected  = Credentials::is_connected();
		$psi        = get_transient( 'scvx_psi_last' );
		$links      = array();

		foreach ( \Scvx\Google\Connection::console_links() as $label => $url ) {
			$links[] = array( 'label' => (string) $label, 'url' => (string) $url );
		}

		return array(
			'connected'       => $connected,
			'site_kit'        => \Scvx\Google\SiteKit::active(),
			'site_kit_cta'    => \Scvx\Google\SiteKit::cta(),
			'site_kit_found'  => \Scvx\Google\SiteKit::installed(),
			'enabled'         => Credentials::enabled(),
			'broker'          => $broker,
			'connect_url'     => $connection && ! $connected ? ( $broker ? $connection->broker_connect_url() : ( Credentials::has_oauth_client() ? $connection->connect_url() : '' ) ) : '',
			'own_connect_url' => $connection && ! $connected && Credentials::has_oauth_client() ? $connection->connect_url() : '',
			'home_url'        => home_url( '/' ),
			'redirect_uri'    => $connection ? $connection->redirect_uri() : '',
			'console_links'   => $links,
			'client_id'       => Credentials::get( 'client_id' ),
			'has_secret'      => Credentials::has( 'client_secret' ),
			'has_api_key'     => Credentials::has( 'api_key' ),
			'lists'           => GoogleData::property_lists(),
			'data'            => $data ? (object) $data->cached() : (object) array(),
			'psi'             => is_array( $psi ) ? $psi : null,
		);
	}

	public function google_state(): \WP_REST_Response {
		return $this->success( $this->google_payload() );
	}

	public function google_credentials( \WP_REST_Request $request ): \WP_REST_Response {
		$body = (array) $request->get_json_params();

		Credentials::set( 'client_id', sanitize_text_field( (string) ( $body['client_id'] ?? '' ) ) );

		foreach ( array( 'client_secret', 'api_key' ) as $field ) {
			$value = trim( sanitize_text_field( (string) ( $body[ $field ] ?? '' ) ) );
			if ( '' !== $value ) {
				Credentials::set( $field, $value );
			}
		}
		if ( ! empty( $body['clear_api_key'] ) ) {
			Credentials::set( 'api_key', '' );
		}

		return $this->success( $this->google_payload() );
	}

	public function google_action( \WP_REST_Request $request ): \WP_REST_Response {
		$action = (string) $request['action'];
		$data   = $this->plugin->get( 'google.data' );
		$notice = '';

		if ( 'disconnect' === $action ) {
			Credentials::clear_tokens();
		} elseif ( ! $data ) {
			return $this->error( new \WP_Error( 'scvx_no_google', __( 'Google integration unavailable.', 'scanvexa-seo' ) ), 500 );
		} elseif ( 'refresh' === $action ) {
			$result = $data->refresh();
			if ( ! empty( $result['errors'] ) ) {
				/* translators: %s: error codes */
				$notice = sprintf( __( 'Some Google data could not be loaded (%s).', 'scanvexa-seo' ), implode( ', ', $result['errors'] ) );
			}
		} elseif ( 'load-properties' === $action ) {
			$lists  = $data->load_property_lists();
			$stored = get_option( Settings::OPTION, array() );
			$google = is_array( $stored['google'] ?? null ) ? $stored['google'] : array();

			// First-time convenience: pick the property that matches this site.
			if ( empty( $google['sc_property'] ) && ! empty( $lists['sc'] ) ) {
				$guess = SearchConsole::guess_property( $lists['sc'], home_url() );
				if ( '' !== $guess ) {
					$stored['google'] = array_replace( Settings::defaults()['google'], $google, array( 'sc_property' => $guess ) );
					update_option( Settings::OPTION, $stored );
				}
			}
			if ( ! empty( $lists['errors'] ) ) {
				/* translators: %s: error codes */
				$notice = sprintf( __( 'Could not list some properties (%s).', 'scanvexa-seo' ), implode( ', ', $lists['errors'] ) );
			}
		} else { // pagespeed.
			$body     = (array) $request->get_json_params();
			$url      = isset( $body['url'] ) ? esc_url_raw( (string) $body['url'] ) : '';
			$strategy = isset( $body['strategy'] ) && 'desktop' === $body['strategy'] ? 'desktop' : 'mobile';
			$result   = ( new PageSpeed() )->run( '' !== $url ? $url : home_url( '/' ), $strategy, true );

			if ( is_wp_error( $result ) ) {
				return $this->error( $result, 400 );
			}
			set_transient( 'scvx_psi_last', $result, HOUR_IN_SECONDS );
		}

		$payload           = $this->google_payload();
		$payload['notice'] = $notice;
		$payload['saved_settings'] = $this->settings()->get_all()['google'];

		return $this->success( $payload );
	}
}
