<?php
/**
 * Reads Search Console and Analytics 4 data through the Google Site Kit plugin
 * instead of our own Google sign-in. Site Kit owns the Google login; we only ask
 * its REST API (in-process, as the current admin) for data. No tokens are read or
 * stored here and no request leaves the site from this class.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SiteKit {

	private const REST_BASE = '/google-site-kit/v1/modules/';

	/** @var array<string,mixed> Cached values for the current request. */
	private static array $memo = array();

	public static function installed(): bool {
		return defined( 'GOOGLESITEKIT_VERSION' ) || class_exists( '\Google\Site_Kit\Plugin', false );
	}

	/**
	 * @return array{search_console:string,ga4:string}
	 */
	public static function properties(): array {
		if ( ! isset( self::$memo['properties'] ) ) {
			$sc  = get_option( 'googlesitekit_search-console_settings', array() );
			$ga4 = get_option( 'googlesitekit_analytics-4_settings', array() );
			$id  = is_array( $ga4 ) ? preg_replace( '/\D/', '', (string) ( $ga4['propertyID'] ?? '' ) ) : '';

			self::$memo['properties'] = array(
				'search_console' => is_array( $sc ) ? (string) ( $sc['propertyID'] ?? '' ) : '',
				'ga4'            => '' !== $id ? 'properties/' . $id : '',
			);
		}

		return self::$memo['properties'];
	}

	private const PLUGIN_FILE = 'google-site-kit/google-site-kit.php';
	private const PLUGIN_SLUG = 'google-site-kit';

	/**
	 * The one call to action the UI shows when Site Kit is not providing data.
	 *
	 * @return array{state:string,label:string,url:string,text:string}
	 */
	public static function cta(): array {
		if ( self::active() ) {
			return array(
				'state' => 'ready',
				'label' => '',
				'url'   => '',
				'text'  => __( 'Using Google data from Site Kit.', 'scanvexa-seo' ),
			);
		}

		if ( self::installed() ) {
			return array(
				'state' => 'setup',
				'label' => __( 'Finish Site Kit setup', 'scanvexa-seo' ),
				'url'   => admin_url( 'admin.php?page=googlesitekit-splash' ),
				'text'  => __( 'Site Kit is active but not connected to Search Console or Analytics yet.', 'scanvexa-seo' ),
			);
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( array_key_exists( self::PLUGIN_FILE, get_plugins() ) ) {
			return array(
				'state' => 'activate',
				'label' => __( 'Activate Site Kit', 'scanvexa-seo' ),
				'url'   => current_user_can( 'activate_plugins' ) ? self::nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . self::PLUGIN_FILE ), 'activate-plugin_' . self::PLUGIN_FILE ) : '',
				'text'  => __( 'Site Kit by Google is installed but not active.', 'scanvexa-seo' ),
			);
		}

		return array(
			'state' => 'install',
			'label' => __( 'Get Site Kit by Google', 'scanvexa-seo' ),
			'url'   => current_user_can( 'install_plugins' ) ? self::nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . self::PLUGIN_SLUG ), 'install-plugin_' . self::PLUGIN_SLUG ) : 'https://wordpress.org/plugins/google-site-kit/',
			'text'  => __( 'Install the free Site Kit plugin from Google. It handles the Google sign-in; Scanvexa then shows your Search Console and Analytics data.', 'scanvexa-seo' ),
		);
	}

	/**
	 * Site Kit is installed and has a Search Console or Analytics property set up.
	 */
	public static function available(): bool {
		if ( ! self::installed() ) {
			return false;
		}

		$p = self::properties();

		return '' !== $p['search_console'] || '' !== $p['ga4'];
	}

	/**
	 * Site Kit supplies the data unless the admin signed in with our own Google
	 * connection (which then takes priority).
	 */
	public static function active(): bool {
		return self::available() && ! Credentials::has( 'refresh_token' );
	}

	/**
	 * Search Console rows: dimension keys plus clicks/impressions/ctr/position.
	 *
	 * @param string[] $dimensions
	 *
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function search_analytics( string $start, string $end, array $dimensions, int $limit ) {
		$result = self::get(
			'search-console/data/searchanalytics',
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => $dimensions,
				'limit'      => $limit,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$list = isset( $result['rows'] ) && is_array( $result['rows'] ) ? $result['rows'] : $result;
		$rows = array();
		foreach ( $list as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out = array();
			foreach ( $dimensions as $i => $dimension ) {
				$out[ $dimension ] = (string) ( $row['keys'][ $i ] ?? '' );
			}
			$rows[] = $out + array(
				'clicks'      => (int) ( $row['clicks'] ?? 0 ),
				'impressions' => (int) ( $row['impressions'] ?? 0 ),
				'ctr'         => (float) ( $row['ctr'] ?? 0 ),
				'position'    => (float) ( $row['position'] ?? 0 ),
			);
		}

		return $rows;
	}

	/**
	 * GA4 page report, same shape as Analytics::top_pages().
	 *
	 * @return array<int,array{path:string,views:int,sessions:int,engagement_rate:float}>|\WP_Error
	 */
	public static function page_report( string $start, string $end, int $limit ) {
		$result = self::get(
			'analytics-4/data/report',
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'pagePath' ),
				'metrics'    => array( 'screenPageViews', 'sessions', 'engagementRate' ),
				'limit'      => $limit,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$rows = array();
		foreach ( (array) ( $result['rows'] ?? array() ) as $row ) {
			$rows[] = array(
				'path'            => (string) ( $row['dimensionValues'][0]['value'] ?? '' ),
				'views'           => (int) ( $row['metricValues'][0]['value'] ?? 0 ),
				'sessions'        => (int) ( $row['metricValues'][1]['value'] ?? 0 ),
				'engagement_rate' => (float) ( $row['metricValues'][2]['value'] ?? 0 ),
			);
		}
		usort( $rows, static fn( $a, $b ) => $b['views'] <=> $a['views'] );

		return array_slice( $rows, 0, $limit );
	}

	/**
	 * Generic GA4 report. Rows: dimension values and metric values keyed by name.
	 *
	 * @param string[] $dimensions GA4 dimension names (may be empty for totals).
	 * @param string[] $metrics    GA4 metric names.
	 *
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function ga4_report( string $start, string $end, array $dimensions, array $metrics, int $limit = 25 ) {
		$params = array(
			'startDate' => $start,
			'endDate'   => $end,
			'metrics'   => $metrics,
			'limit'     => $limit,
		);
		if ( $dimensions ) {
			$params['dimensions'] = $dimensions;
		}

		$result = self::get( 'analytics-4/data/report', $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$rows = array();
		foreach ( (array) ( $result['rows'] ?? array() ) as $row ) {
			$out = array();
			foreach ( $dimensions as $i => $name ) {
				$out[ $name ] = (string) ( $row['dimensionValues'][ $i ]['value'] ?? '' );
			}
			foreach ( $metrics as $i => $name ) {
				$out[ $name ] = (float) ( $row['metricValues'][ $i ]['value'] ?? 0 );
			}
			$rows[] = $out;
		}

		return $rows;
	}

	/**
	 * Call a Site Kit REST endpoint internally. Cron has no logged-in user,
	 * so it runs as an administrator who has connected Site Kit.
	 *
	 * @param array<string,mixed> $params
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function get( string $route, array $params ) {
		if ( ! self::installed() ) {
			return new \WP_Error( 'scvx_sitekit_missing', __( 'Site Kit by Google is not active.', 'scanvexa-seo' ) );
		}

		$previous = get_current_user_id();
		$switched = false;
		if ( ! $previous ) {
			$user = self::connected_user();
			if ( ! $user ) {
				return new \WP_Error( 'scvx_sitekit_no_user', __( 'No administrator has connected Site Kit yet.', 'scanvexa-seo' ) );
			}
			wp_set_current_user( $user );
			$switched = true;
		}

		$request = new \WP_REST_Request( 'GET', self::REST_BASE . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$response = rest_do_request( $request );

		if ( $switched ) {
			wp_set_current_user( $previous );
		}

		if ( $response->is_error() ) {
			$error = $response->as_error();

			return new \WP_Error( 'scvx_sitekit_' . $error->get_error_code(), wp_strip_all_tags( $error->get_error_message() ) );
		}

		// Site Kit may return Google model objects; flatten to plain arrays like the REST output.
		$data = json_decode( (string) wp_json_encode( $response->get_data() ), true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * wp_nonce_url() returns an HTML-escaped URL (&amp;); this goes into JSON for a
	 * link, so use plain ampersands.
	 */
	private static function nonce_url( string $url, string $action ): string {
		return str_replace( '&amp;', '&', wp_nonce_url( $url, $action ) );
	}

	private static function connected_user(): int {
		global $wpdb;

		foreach ( array( $wpdb->get_blog_prefix(), $wpdb->base_prefix, '' ) as $prefix ) {
			$ids = get_users(
				array(
					'meta_key'     => $prefix . 'googlesitekit_access_token', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_compare' => 'EXISTS',
					'capability'   => 'manage_options',
					'number'       => 1,
					'fields'       => 'ID',
				)
			);
			if ( $ids ) {
				return (int) $ids[0];
			}
		}

		return 0;
	}
}
