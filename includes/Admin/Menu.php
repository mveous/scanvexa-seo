<?php
/**
 * Registers the wp-admin menu pages and delegates rendering to the
 * class-based views in Scvx\Admin\Views.
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\Admin\Views\DashboardView;
use Scvx\Admin\Views\IssuesView;
use Scvx\Admin\Views\SettingsView;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Features\CapabilityManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Menu implements Registrable {

	public const DASHBOARD_SLUG = 'scanvexa-seo';
	public const SETTINGS_SLUG  = 'scanvexa-seo-settings';
	public const PRO_SLUG       = 'scanvexa-seo-free-vs-pro';
	/** Submenu link to the Site audit view (a URL, not a page of its own). */
	public const AUDIT_URL = 'admin.php?page=scanvexa-seo&view=issues';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_menu', array( $this, 'order_submenu' ), 999 );
		add_filter( 'parent_file', array( $this, 'keep_menu_active' ) );
		add_filter( 'submenu_file', array( $this, 'keep_submenu_active' ) );
		add_filter( 'plugin_action_links_' . SCVX_BASENAME, array( $this, 'add_settings_link' ) );
	}

	/**
	 * "Settings" next to "Deactivate" on the Plugins screen.
	 *
	 * @param string[] $links
	 *
	 * @return string[]
	 */
	public function add_settings_link( $links ): array {
		$links = (array) $links;
		if ( current_user_can( $this->capability( 'manage_settings' ) ) ) {
			array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ), esc_html__( 'Settings', 'scanvexa-seo' ) ) );
		}
		if ( ! defined( 'SCVX_PRO_VERSION' ) ) {
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer" style="color:#0f5132;font-weight:600;">%s</a>',
				esc_url( ReactApp::PRO_URL ),
				esc_html__( 'Get Pro', 'scanvexa-seo' )
			);
		}

		return $links;
	}

	public function add_menu(): void {
		$capability = $this->capability( 'view_dashboard' );

		add_menu_page(
			__( 'Scanvexa SEO — AI Website Analyzer', 'scanvexa-seo' ),
			__( 'Scanvexa SEO', 'scanvexa-seo' ),
			$capability,
			self::DASHBOARD_SLUG,
			array( $this, 'render_dashboard' ),
			'dashicons-superhero-alt',
			80
		);

		// Keep the core workflow in the WordPress sidebar. Tool screens are registered
		// under a hidden parent so WordPress still checks their individual capabilities.
		add_submenu_page(
			self::DASHBOARD_SLUG,
			__( 'Dashboard', 'scanvexa-seo' ),
			__( 'Dashboard', 'scanvexa-seo' ),
			$capability,
			self::DASHBOARD_SLUG,
			array( $this, 'render_dashboard' )
		);

		add_submenu_page(
			self::DASHBOARD_SLUG,
			__( 'SEO issues', 'scanvexa-seo' ),
			__( 'SEO issues', 'scanvexa-seo' ),
			$capability,
			self::AUDIT_URL
		);

		foreach ( $this->submenu_items() as $item ) {
			if ( false !== strpos( $item['slug'], '&' ) ) {
				continue; // A deep link into a screen registered below; the in-app nav handles it.
			}

			add_submenu_page(
				self::SETTINGS_SLUG === $item['slug'] ? self::DASHBOARD_SLUG : 'options.php',
				$item['label'],
				$item['label'],
				$this->capability( $item['cap'] ),
				$item['slug'],
				isset( $item['callback'] ) && is_callable( $item['callback'] ) ? $item['callback'] : array( $this, $item['render'] ?? 'render_settings' )
			);
		}

		if ( ! defined( 'SCVX_PRO_VERSION' ) ) {
			add_submenu_page(
				self::DASHBOARD_SLUG,
				__( 'Free vs Pro', 'scanvexa-seo' ),
				__( 'Free vs Pro', 'scanvexa-seo' ),
				$capability,
				self::PRO_SLUG,
				array( $this, 'render_pro' )
			);
		}
	}

	/**
	 * Keep the single "Scanvexa SEO" menu highlighted (and expanded) on every
	 * Scanvexa screen, including the hidden ones.
	 *
	 * @param string|null $parent_file Current parent menu file.
	 */
	public function keep_submenu_active( $submenu_file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, only picks the highlighted menu entry.

		if ( 0 !== strpos( $page, 'scanvexa-seo' ) ) {
			return $submenu_file;
		}

		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, only picks the highlighted menu entry.
		if ( self::DASHBOARD_SLUG === $page && 'issues' === $view ) {
			return self::AUDIT_URL;
		}

		// A screen with its own entry highlights it; the hidden screens belong to "Dashboard".
		global $submenu;
		foreach ( (array) ( $submenu[ self::DASHBOARD_SLUG ] ?? array() ) as $entry ) {
			if ( isset( $entry[2] ) && $entry[2] === $page ) {
				return $page;
			}
		}

		return self::DASHBOARD_SLUG;
	}

	/**
	 * Keep "Settings" last in the submenu, after entries modules add later
	 * (such as Bulk editor), so the order matches the in-app top bar.
	 */
	public function order_submenu(): void {
		global $submenu;
		if ( empty( $submenu[ self::DASHBOARD_SLUG ] ) ) {
			return;
		}

		$items    = $submenu[ self::DASHBOARD_SLUG ];
		$settings = array_filter( $items, static fn( $entry ) => isset( $entry[2] ) && self::SETTINGS_SLUG === $entry[2] );
		$pro      = array_filter( $items, static fn( $entry ) => isset( $entry[2] ) && self::PRO_SLUG === $entry[2] );
		$others   = array_filter( $items, static fn( $entry ) => ! isset( $entry[2] ) || ! in_array( $entry[2], array( self::SETTINGS_SLUG, self::PRO_SLUG ), true ) );

		$submenu[ self::DASHBOARD_SLUG ] = array_values( array_merge( $others, $settings, $pro ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reorders our own submenu only.
	}

	public function keep_menu_active( $parent_file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, only picks the highlighted menu.

		return 0 === strpos( $page, 'scanvexa-seo' ) ? self::DASHBOARD_SLUG : $parent_file;
	}

	/**
	 * The submenu, in order. "slug" is the real page slug, optionally followed by
	 * "&query" to deep-link into a tab or view of that page.
	 *
	 * @return array<int,array{label:string,slug:string,cap:string,render:string}>
	 */
	private function submenu_items(): array {
		$s = self::SETTINGS_SLUG;
		$d = self::DASHBOARD_SLUG;

		$items = array(
			array( 'label' => __( 'Site Audit', 'scanvexa-seo' ), 'slug' => $d . '&view=issues', 'cap' => 'view_dashboard', 'render' => 'render_dashboard' ),
			array( 'label' => __( 'Search Appearance', 'scanvexa-seo' ), 'slug' => $s . '&tab=titles', 'cap' => 'manage_settings', 'render' => 'render_settings' ),
			array( 'label' => __( 'Social', 'scanvexa-seo' ), 'slug' => $s . '&tab=social', 'cap' => 'manage_settings', 'render' => 'render_settings' ),
			array( 'label' => __( 'Schema', 'scanvexa-seo' ), 'slug' => $s . '&tab=schema', 'cap' => 'manage_settings', 'render' => 'render_settings' ),
			array( 'label' => __( 'Sitemaps', 'scanvexa-seo' ), 'slug' => $s . '&tab=sitemap', 'cap' => 'manage_settings', 'render' => 'render_settings' ),
			array( 'label' => __( 'AI Search (llms.txt)', 'scanvexa-seo' ), 'slug' => $s . '&tab=llms', 'cap' => 'manage_settings', 'render' => 'render_settings' ),
			array( 'label' => __( 'Integrations', 'scanvexa-seo' ), 'slug' => $s . '&tab=google', 'cap' => 'manage_settings', 'render' => 'render_settings' ),
			array( 'label' => __( 'AI Providers', 'scanvexa-seo' ), 'slug' => $s . '&tab=ai', 'cap' => 'manage_settings', 'render' => 'render_settings' ),
			array( 'label' => __( 'Tools', 'scanvexa-seo' ), 'slug' => $s . '&tab=tools', 'cap' => 'manage_settings', 'render' => 'render_settings' ),
			array( 'label' => __( 'Settings', 'scanvexa-seo' ), 'slug' => $s, 'cap' => 'manage_settings', 'render' => 'render_settings' ),
		);

		/**
		 * Lets feature modules add their own submenu entries. Each item needs
		 * label, slug, cap (a CapabilityManager action id) and callback (a
		 * callable that echoes the page). Modules are listed before "Settings".
		 *
		 * @param array<int,array<string,mixed>> $items
		 */
		$extra = (array) apply_filters( 'scvx/admin_submenu_items', array() );
		if ( $extra ) {
			$settings = array_pop( $items );
			$items    = array_merge( $items, array_values( $extra ), array( $settings ) );
		}

		return $items;
	}

	/**
	 * Keep the right submenu entry highlighted when several entries open the
	 * same screen with a different tab.
	 *
	 * @param string|null $submenu_file Current highlighted entry.
	 */
	public function highlight( $submenu_file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, only picks which menu entry is highlighted.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( self::DASHBOARD_SLUG === $page && 'issues' === $view ) {
			return self::DASHBOARD_SLUG . '&view=issues';
		}
		if ( self::SETTINGS_SLUG === $page ) {
			$deep = array(
				'titles'  => 'titles',
				'social'  => 'social',
				'schema'  => 'schema',
				'sitemap' => 'sitemap',
				'llms'    => 'llms',
				'google'  => 'google',
				'ai'      => 'ai',
				'tools'   => 'tools',
			);
			if ( isset( $deep[ $tab ] ) ) {
				return self::SETTINGS_SLUG . '&tab=' . $deep[ $tab ];
			}
		}

		return $submenu_file;
	}

	public function render_dashboard(): void {
		if ( ! current_user_can( $this->capability( 'view_dashboard' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'scanvexa-seo' ) );
		}

		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view switch, no state change.

		if ( ReactApp::render( 'issues' === $view ? 'issues' : 'dashboard' ) ) {
			return;
		}

		if ( 'issues' === $view ) {
			( new IssuesView() )->render();
			return;
		}

		( new DashboardView() )->render();
	}

	public function render_settings(): void {
		if ( ! current_user_can( $this->capability( 'manage_settings' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'scanvexa-seo' ) );
		}

		if ( ReactApp::render( ReactApp::SETTINGS ) ) {
			return;
		}

		/** @var Settings|null $settings */
		$settings = Plugin::instance()->get( 'admin.settings' );

		if ( ! $settings ) {
			return;
		}

		( new SettingsView( $settings ) )->render();
	}

	public function render_pro(): void {
		if ( ! current_user_can( $this->capability( 'view_dashboard' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'scanvexa-seo' ) );
		}

		ReactApp::render( 'pro' );
	}

	private function capability( string $action ): string {
		/** @var CapabilityManager|null $capabilities */
		$capabilities = Plugin::instance()->get( 'capabilities' );

		return $capabilities ? $capabilities->capability_for( $action ) : 'manage_options';
	}
}
