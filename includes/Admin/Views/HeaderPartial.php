<?php
/**
 * Shared admin topbar/nav, rendered at the top of every top-level page.
 *
 * @package Scvx\Admin\Views
 */

namespace Scvx\Admin\Views;

use Scvx\Admin\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HeaderPartial implements View {

	/**
	 * @param string $active_tab Which nav item to highlight.
	 * @param bool   $keep_open  Leave the outer `.scvx-wrap` div open for the
	 *                           caller to close. Used by the legacy include
	 *                           shim (admin/views/partials/header.php) whose
	 *                           consumers (e.g. the Pro add-on) close the
	 *                           wrapper themselves.
	 */
	public function __construct( private string $active_tab = 'dashboard', private bool $keep_open = false ) {}

	public function render(): void {
		$active_tab = $this->active_tab;

		$nav = array(
			'dashboard' => array( 'label' => __( 'Dashboard', 'scanvexa-seo' ), 'page' => Menu::DASHBOARD_SLUG ),
			'redirects' => array( 'label' => __( 'Redirects & 404s', 'scanvexa-seo' ), 'page' => Menu::REDIRECTS_SLUG ),
			'settings'  => array( 'label' => __( 'Settings', 'scanvexa-seo' ), 'page' => Menu::SETTINGS_SLUG ),
		);
		if ( ! \Scvx\Core\Plugin::premium() ) {
			unset( $nav['redirects'] );
		}
		?>
		<div class="scvx-wrap">
			<div class="scvx-topbar">
				<div class="scvx-topbar__brand">
					<span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
					<span class="scvx-topbar__title"><?php esc_html_e( 'Scanvexa SEO — AI Website Analyzer', 'scanvexa-seo' ); ?></span>
				</div>
				<nav class="scvx-topbar__nav" aria-label="<?php esc_attr_e( 'Scanvexa SEO', 'scanvexa-seo' ); ?>">
					<?php foreach ( $nav as $key => $item ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $item['page'] ) ); ?>"
							<?php echo $active_tab === $key ? 'aria-current="page"' : ''; ?>
							class="scvx-topbar__link <?php echo $active_tab === $key ? 'is-active' : ''; ?>">
							<?php echo esc_html( $item['label'] ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			</div>
		<?php
		if ( ! $this->keep_open ) {
			echo '</div>';
		}
	}
}
