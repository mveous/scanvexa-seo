<?php
/**
 * Shared admin top bar for the PHP-rendered screens (Bulk editor, the classic
 * fallbacks, the Pro add-on's own pages). It uses the same entries as the React
 * top bar (ReactApp::nav()) and the same markup and classes, so every Scanvexa
 * screen shows one identical bar.
 *
 * @package Scvx\Admin\Views
 */

namespace Scvx\Admin\Views;

use Scvx\Admin\Menu;
use Scvx\Admin\ReactApp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HeaderPartial implements View {

	/** Icon paths (24px grid), copied from src/components/icons.js. */
	private const ICONS = array(
		'dashboard' => 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',
		'audit'     => 'M9 4h6v3H9zM7 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-1M9 14l2 2 4-4',
		'edit'      => 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4',
		'redirect'  => 'M15 4l5 5-5 5M20 9H9a5 5 0 0 0-5 5v6',
		'settings'  => 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M16 4v4M10 10v4M18 16v4',
		'plug'      => 'M9 3v5M15 3v5M6 8h12v4a6 6 0 0 1-12 0zM12 18v3',
		'refresh'   => 'M20 11a8 8 0 0 0-14.9-3M4 4v4h4M4 13a8 8 0 0 0 14.9 3M20 20v-4h-4',
		'link'      => 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
		'sparkles'  => 'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z',
		'chevron'   => 'M6 9l6 6 6-6',
	);

	/**
	 * @param string $active_tab Kept for backward compatibility; the active entry is now read from the URL.
	 * @param bool   $keep_open  Leave the outer `.scvx-wrap` div open for the
	 *                           caller to close. Used by the legacy include
	 *                           shim (admin/views/partials/header.php) whose
	 *                           consumers (e.g. the Pro add-on) close the
	 *                           wrapper themselves.
	 */
	public function __construct( private string $active_tab = 'dashboard', private bool $keep_open = false ) {}

	public function render(): void {
		$nav = ReactApp::nav();
		?>
		<div class="scvx-wrap">
			<header class="scvx-topbar">
				<a class="scvx-topbar__brand" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ) ); ?>">
					<svg class="scvx-brandmark" width="32" height="32" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
						<defs><linearGradient id="scvx-bm-php" x1="0" y1="0" x2="32" y2="32" gradientUnits="userSpaceOnUse"><stop stop-color="#4f46e5" /><stop offset="1" stop-color="#8b5cf6" /></linearGradient></defs>
						<rect width="32" height="32" rx="9" fill="url(#scvx-bm-php)" />
						<path d="M17.5 6.5L10 17.5h5.5l-1 8L22 14.5h-5.5z" fill="#fff" />
					</svg>
					<span class="scvx-topbar__title">
						Scanvexa <strong>SEO</strong>
						<span class="scvx-topbar__tag"><?php esc_html_e( 'AI Website Analyzer', 'scanvexa-seo' ); ?></span>
					</span>
				</a>
				<nav class="scvx-topbar__nav" aria-label="<?php esc_attr_e( 'Scanvexa SEO', 'scanvexa-seo' ); ?>">
					<?php
					foreach ( $nav as $item ) {
						if ( ! empty( $item['children'] ) ) {
							$this->group( $item );
						} elseif ( ! empty( $item['page'] ) ) {
							$active = self::is_active( $item );
							printf(
								'<a href="%1$s" class="scvx-topbar__link%2$s"%3$s>%4$s%5$s</a>',
								esc_url( self::url( $item ) ),
								$active ? ' is-active' : '',
								$active ? ' aria-current="page"' : '',
								self::icon( (string) ( $item['icon'] ?? 'dashboard' ), 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup built from constants.
								esc_html( (string) ( $item['label'] ?? '' ) )
							);
						}
					}
					?>
				</nav>
			</header>
		<?php
		if ( ! $this->keep_open ) {
			echo '</div>';
		}
	}

	/** A dropdown entry ("More tools"): a native disclosure, so it needs no script. */
	private function group( array $item ): void {
		$children = array_filter( (array) $item['children'], static fn( $child ) => ! empty( $child['page'] ) );
		$active   = (bool) array_filter( $children, array( self::class, 'is_active' ) );
		?>
		<details class="scvx-nav-group">
			<summary class="scvx-topbar__link scvx-nav-group__button<?php echo $active ? ' is-active' : ''; ?>">
				<?php echo self::icon( (string) ( $item['icon'] ?? 'plug' ), 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?>
				<?php echo esc_html( (string) ( $item['label'] ?? '' ) ); ?>
				<?php echo self::icon( 'chevron', 16, 'scvx-nav-group__chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?>
			</summary>
			<ul class="scvx-nav-menu">
				<?php foreach ( $children as $child ) : ?>
					<?php $on = self::is_active( $child ); ?>
					<li>
						<a href="<?php echo esc_url( self::url( $child ) ); ?>"<?php echo $on ? ' class="is-active" aria-current="page"' : ''; ?>>
							<span><?php echo esc_html( (string) ( $child['label'] ?? '' ) ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</details>
		<?php
	}

	private static function url( array $item ): string {
		return add_query_arg( array_merge( array( 'page' => (string) $item['page'] ), (array) ( $item['params'] ?? array() ) ), admin_url( 'admin.php' ) );
	}

	/** Same rule as isActiveLink() in src/app/App.js. */
	private static function is_active( array $item ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only, only picks the highlighted entry.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		// phpcs:enable

		if ( empty( $item['page'] ) || $item['page'] !== $page ) {
			return false;
		}
		if ( 'page' === ( $item['match'] ?? '' ) ) {
			return true;
		}

		$params = (array) ( $item['params'] ?? array() );
		if ( ! $params ) {
			return ! empty( $item['exact'] ) ? '' === $view : '' === $tab && '' === $view;
		}

		$current = array( 'tab' => $tab, 'view' => $view );
		foreach ( $params as $key => $value ) {
			if ( ( $current[ $key ] ?? '' ) !== (string) $value ) {
				return false;
			}
		}

		return true;
	}

	private static function icon( string $name, int $size, string $class = '' ): string {
		$path = self::ICONS[ $name ] ?? self::ICONS['dashboard'];

		return sprintf(
			'<svg class="scvx-icon%1$s" width="%2$d" height="%2$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="%3$s" /></svg>',
			$class ? ' ' . esc_attr( $class ) : '',
			$size,
			esc_attr( $path )
		);
	}
}
