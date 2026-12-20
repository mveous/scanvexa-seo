<?php
/**
 * Fetches and caches Google data for the dashboard and the Google tab:
 * a daily background refresh when enabled, plus manual buttons. Pages that
 * display data only ever read the cache, so no admin page load waits on Google.
 *
 * @package Scvx\Google
 */

namespace Scvx\Google;

use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GoogleData implements Registrable {

	public const DATA_OPTION  = 'scvx_google_data';
	public const LISTS_OPTION = 'scvx_google_property_lists';
	public const CRON_HOOK    = 'scvx/cron/google_refresh';

	/** Search Console data lags by about two days; the window ends three days ago. */
	private const LAG_DAYS    = 3;
	private const WINDOW_DAYS = 28;

	public function __construct( private Connection $connection ) {}

	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'refresh' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ) );
		add_action( 'admin_post_scvx_google_refresh', array( $this, 'handle_refresh' ) );
		add_action( 'admin_post_scvx_google_load_properties', array( $this, 'handle_load_properties' ) );
		add_action( 'admin_post_scvx_google_pagespeed', array( $this, 'handle_pagespeed' ) );
	}

	public function maybe_schedule(): void {
		$wanted = Credentials::enabled() && Credentials::is_connected();
		$next   = wp_next_scheduled( self::CRON_HOOK );

		if ( $wanted && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		} elseif ( ! $wanted && $next ) {
			wp_unschedule_event( $next, self::CRON_HOOK );
		}
	}

	/**
	 * @return array{start:string,end:string}
	 */
	public static function window( ?int $now = null ): array {
		$now = $now ?? time();

		return array(
			'start' => gmdate( 'Y-m-d', $now - ( self::LAG_DAYS + self::WINDOW_DAYS - 1 ) * DAY_IN_SECONDS ),
			'end'   => gmdate( 'Y-m-d', $now - self::LAG_DAYS * DAY_IN_SECONDS ),
		);
	}

	/**
	 * Cached data (never makes a request).
	 *
	 * @return array<string,mixed>
	 */
	public function cached(): array {
		$data = get_option( self::DATA_OPTION, array() );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Refresh Search Console and Analytics data. Errors are kept as codes only.
	 *
	 * @return array<string,mixed>
	 */
	public function refresh( ?int $now = null ): array {
		$data = array(
			'refreshed' => $now ?? time(),
			'errors'    => array(),
		);

		if ( ! Credentials::enabled() || ! Credentials::is_connected() ) {
			return $data;
		}

		$range = self::window( $now );
		$s     = Credentials::settings();

		if ( '' !== $s['sc_property'] ) {
			$sc      = new SearchConsole( $this->connection );
			$totals  = $sc->query( $range['start'], $range['end'], array(), 1 );
			$pages   = $sc->query( $range['start'], $range['end'], array( 'page' ), 500 );
			$queries = $sc->query( $range['start'], $range['end'], array( 'query' ), 500 );

			foreach ( array(
				'totals'  => $totals,
				'pages'   => $pages,
				'queries' => $queries,
			) as $name => $result ) {
				if ( is_wp_error( $result ) ) {
					$data['errors']['search_console'] = $result->get_error_code();
					break;
				}
			}

			if ( empty( $data['errors']['search_console'] ) ) {
				$data['search_console'] = array(
					'range'            => $range,
					'totals'           => Insights::totals( $totals ),
					'top_queries'      => Insights::top( $queries ),
					'top_pages'        => Insights::top( $pages ),
					'striking_queries' => Insights::striking_distance( $queries ),
					'striking_pages'   => Insights::striking_distance( $pages ),
					'low_ctr_pages'    => Insights::low_ctr( $pages ),
				);

				if ( SiteKit::active() ) {
					$data['search_console'] += $this->sc_extras( $range );
				}
			}
		}

		if ( '' !== $s['ga4_property'] ) {
			$ga4  = new Analytics( $this->connection );
			$rows = $ga4->top_pages( $range['start'], $range['end'], 100 );
			if ( is_wp_error( $rows ) ) {
				$data['errors']['analytics'] = $rows->get_error_code();
			} else {
				$data['analytics'] = array(
					'range'          => $range,
					'top_pages'      => array_slice( $rows, 0, 10 ),
					'low_engagement' => Insights::low_engagement( $rows ),
				);

				if ( SiteKit::active() ) {
					$data['analytics'] += $this->ga4_extras( $range );
				} else {
					$totals = $ga4->totals( $range['start'], $range['end'] );
					if ( ! is_wp_error( $totals ) && $totals ) {
						$data['analytics']['totals'] = $totals;
					}
				}
			}
		}

		update_option( self::DATA_OPTION, $data, false );

		return $data;
	}

	/**
	 * Extra Search Console breakdowns (Site Kit only): devices, countries, daily.
	 *
	 * @param array{start:string,end:string} $range
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private function sc_extras( array $range ): array {
		$out = array();
		foreach ( array( 'devices' => 'device', 'countries' => 'country', 'daily' => 'date' ) as $key => $dimension ) {
			$rows = SiteKit::search_analytics( $range['start'], $range['end'], array( $dimension ), 'date' === $dimension ? 100 : 50 );
			if ( ! is_wp_error( $rows ) ) {
				$out[ $key ] = 'date' === $dimension ? $rows : Insights::top( $rows, 15 );
			}
		}

		return $out;
	}

	/**
	 * Extra GA4 reports (Site Kit only): totals, channels, devices, countries, daily.
	 *
	 * @param array{start:string,end:string} $range
	 *
	 * @return array<string,mixed>
	 */
	private function ga4_extras( array $range ): array {
		$metrics = array( 'screenPageViews', 'sessions', 'totalUsers', 'engagementRate' );
		$out     = array();

		$totals = SiteKit::ga4_report( $range['start'], $range['end'], array(), array_merge( $metrics, array( 'newUsers' ) ), 1 );
		if ( ! is_wp_error( $totals ) && $totals ) {
			$out['totals'] = $totals[0];
		}

		$dimensions = array(
			'channels'  => 'sessionDefaultChannelGroup',
			'devices'   => 'deviceCategory',
			'countries' => 'country',
			'daily'     => 'date',
		);
		foreach ( $dimensions as $key => $dimension ) {
			$rows = SiteKit::ga4_report( $range['start'], $range['end'], array( $dimension ), $metrics, 'date' === $dimension ? 100 : 15 );
			if ( is_wp_error( $rows ) ) {
				continue;
			}
			$list = array_map(
				static fn( $r ) => array(
					'label'           => (string) $r[ $dimension ],
					'views'           => (int) $r['screenPageViews'],
					'sessions'        => (int) $r['sessions'],
					'users'           => (int) $r['totalUsers'],
					'engagement_rate' => (float) $r['engagementRate'],
				),
				$rows
			);
			usort(
				$list,
				'date' === $dimension
					? static fn( $a, $b ) => strcmp( $a['label'], $b['label'] )
					: static fn( $a, $b ) => $b['sessions'] <=> $a['sessions']
			);
			$out[ $key ] = $list;
		}

		return $out;
	}

	/**
	 * Ask Google which properties the account can read and remember the names
	 * (public identifiers only) so the Settings tab can offer a dropdown
	 * without calling Google on every page view.
	 *
	 * @return array{sc:array<int,array{url:string,permission:string}>,ga4:array<int,array{id:string,name:string}>,errors:array<string,string>}
	 */
	public function load_property_lists(): array {
		$lists = array(
			'sc'     => array(),
			'ga4'    => array(),
			'errors' => array(),
		);

		$sc = ( new SearchConsole( $this->connection ) )->properties();
		if ( is_wp_error( $sc ) ) {
			$lists['errors']['search_console'] = $sc->get_error_code();
		} else {
			$lists['sc'] = $sc;
		}

		$ga4 = ( new Analytics( $this->connection ) )->properties();
		if ( is_wp_error( $ga4 ) ) {
			$lists['errors']['analytics'] = $ga4->get_error_code();
		} else {
			$lists['ga4'] = $ga4;
		}

		update_option( self::LISTS_OPTION, $lists, false );

		return $lists;
	}

	/**
	 * @return array{sc:array<int,array{url:string,permission:string}>,ga4:array<int,array{id:string,name:string}>}
	 */
	public static function property_lists(): array {
		$lists = get_option( self::LISTS_OPTION, array() );

		return array(
			'sc'  => is_array( $lists['sc'] ?? null ) ? $lists['sc'] : array(),
			'ga4' => is_array( $lists['ga4'] ?? null ) ? $lists['ga4'] : array(),
		);
	}

	// -----------------------------------------------------------------
	// Admin-post handlers (nonce + manage_settings).
	// -----------------------------------------------------------------

	private function guard(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'scvx_settings' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), 403 );
		}

		$capabilities = Plugin::instance()->get( 'capabilities' );
		if ( ! $capabilities || ! $capabilities->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), 403 );
		}
	}

	private function back( string $status, string $message = '' ): void {
		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'page'    => 'scanvexa-seo-settings',
						'tab'     => 'google',
						'status'  => $status,
						'message' => $message ? rawurlencode( $message ) : '',
					)
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_refresh(): void {
		$this->guard();

		$data = $this->refresh();
		if ( ! empty( $data['errors'] ) ) {
			$this->back( 'error', sprintf( /* translators: %s: error codes */ __( 'Some Google data could not be loaded (%s).', 'scanvexa-seo' ), implode( ', ', $data['errors'] ) ) );
		}

		$this->back( 'saved' );
	}

	public function handle_load_properties(): void {
		$this->guard();

		$lists = $this->load_property_lists();

		// First-time convenience: pick the property that matches this site.
		$stored = get_option( 'scvx_settings', array() );
		$google = is_array( $stored['google'] ?? null ) ? $stored['google'] : array();
		if ( empty( $google['sc_property'] ) && ! empty( $lists['sc'] ) ) {
			$guess = SearchConsole::guess_property( $lists['sc'], home_url() );
			if ( '' !== $guess ) {
				$stored['google'] = array_replace( \Scvx\Admin\Settings::defaults()['google'], $google, array( 'sc_property' => $guess ) );
				update_option( 'scvx_settings', $stored );
			}
		}

		if ( ! empty( $lists['errors'] ) ) {
			$this->back( 'error', sprintf( /* translators: %s: error codes */ __( 'Could not list some properties (%s).', 'scanvexa-seo' ), implode( ', ', $lists['errors'] ) ) );
		}

		$this->back( 'saved' );
	}

	public function handle_pagespeed(): void {
		$this->guard();

		$url      = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$strategy = isset( $_POST['strategy'] ) && 'desktop' === $_POST['strategy'] ? 'desktop' : 'mobile'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$result   = ( new PageSpeed() )->run( '' !== $url ? $url : home_url( '/' ), $strategy, true );

		if ( is_wp_error( $result ) ) {
			$this->back( 'error', $result->get_error_message() );
		}

		set_transient( 'scvx_psi_last', $result, HOUR_IN_SECONDS );
		$this->back( 'saved' );
	}
}
