<?php
/**
 * Settings page: tabbed, one <form> per tab, posts to admin-post.php.
 *
 * @package Scvx\Admin\Views
 */

namespace Scvx\Admin\Views;

use Scvx\Admin\Menu;
use Scvx\Admin\Settings;
use Scvx\Admin\Views\SettingsTabs\AdvancedTab;
use Scvx\Admin\Views\SettingsTabs\AiTab;
use Scvx\Admin\Views\SettingsTabs\BreadcrumbsTab;
use Scvx\Admin\Views\SettingsTabs\CompatibilityTab;
use Scvx\Admin\Views\SettingsTabs\ContentTab;
use Scvx\Admin\Views\SettingsTabs\ExtrasTab;
use Scvx\Admin\Views\SettingsTabs\GeneralTab;
use Scvx\Admin\Views\SettingsTabs\GoogleTab;
use Scvx\Admin\Views\SettingsTabs\LlmsTab;
use Scvx\Admin\Views\SettingsTabs\OutputTab;
use Scvx\Admin\Views\SettingsTabs\PrivacyTab;
use Scvx\Admin\Views\SettingsTabs\TitlesTab;
use Scvx\Admin\Views\SettingsTabs\ToolsTab;
use Scvx\Admin\Views\SettingsTabs\SchemaTab;
use Scvx\Admin\Views\SettingsTabs\SitemapTab;
use Scvx\Admin\Views\SettingsTabs\SocialTab;
use Scvx\Admin\Views\SettingsTabs\SeoTab;
use Scvx\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SettingsView implements View {

	public function __construct(
		private Settings $settings
	) {}

	public function render(): void {
		( new HeaderPartial( 'settings' ) )->render();

		$plugin = Plugin::instance();

		$tabs = array();
		foreach ( $this->tab_labels() as $key => $label ) {
			$tabs[ $key ] = array( 'label' => $label );
		}

		foreach ( $this->module_tabs() as $key => $module_tab ) {
			$tabs[ $key ] = array( 'label' => (string) $module_tab['label'] );
		}

		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $tabs[ $current ] ) ) {
			$current = 'general';
		}

		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$message = isset( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$values = $this->settings->get_all();
		?>
		<div class="scvx-page scvx-page--settings">

			<?php if ( 'saved' === $status ) : ?>
				<?php $this->render_toast( __( 'Settings saved.', 'scanvexa-seo' ), 'success' ); ?>
			<?php elseif ( 'deleted' === $status ) : ?>
				<?php $this->render_toast( __( 'API key removed.', 'scanvexa-seo' ), 'success' ); ?>
			<?php elseif ( 'error' === $status ) : ?>
				<?php $this->render_toast( $message ?: __( 'Something went wrong.', 'scanvexa-seo' ), 'error' ); ?>
			<?php endif; ?>

			<div class="scvx-settings-layout">
				<nav class="scvx-settings-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'scanvexa-seo' ); ?>"
					data-scvx-nav
					data-count-one="<?php echo esc_attr__( '1 section found', 'scanvexa-seo' ); ?>"
					data-count-many="<?php /* translators: %d: number of settings sections matching the search */ echo esc_attr__( '%d sections found', 'scanvexa-seo' ); ?>"
					data-count-none="<?php echo esc_attr__( 'No sections match your search', 'scanvexa-seo' ); ?>">
					<div class="scvx-settings-search" role="search">
						<label class="screen-reader-text" for="scvx-settings-search"><?php esc_html_e( 'Search settings sections', 'scanvexa-seo' ); ?></label>
						<span class="dashicons dashicons-search" aria-hidden="true"></span>
						<input type="search" id="scvx-settings-search" class="scvx-settings-search__input" placeholder="<?php esc_attr_e( 'Search settings', 'scanvexa-seo' ); ?>" autocomplete="off" aria-controls="scvx-settings-nav-list" />
					</div>
					<p class="screen-reader-text" role="status" aria-live="polite" data-scvx-nav-status></p>
					<div id="scvx-settings-nav-list" class="scvx-settings-nav__list">
					<?php foreach ( $this->groups() as $group_label => $keys ) : ?>
						<div class="scvx-settings-nav__section" data-scvx-nav-section>
						<span class="scvx-settings-nav__group"><?php echo esc_html( $group_label ); ?></span>
						<?php foreach ( $keys as $key ) : ?>
							<?php
							if ( ! isset( $tabs[ $key ] ) ) {
								continue;
							}
							$nav_desc = (string) ( $this->meta()[ $key ]['desc'] ?? '' );
							?>
							<a class="scvx-settings-nav__link <?php echo $current === $key ? 'is-active' : ''; ?>"
								href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '&tab=' . $key ) ); ?>"
								data-scvx-search="<?php echo esc_attr( $tabs[ $key ]['label'] . ' ' . $group_label . ' ' . $nav_desc ); ?>"
								<?php echo $current === $key ? 'aria-current="page"' : ''; ?>>
								<span class="dashicons dashicons-<?php echo esc_attr( $this->meta()[ $key ]['icon'] ?? 'admin-generic' ); ?>" aria-hidden="true"></span>
								<span class="scvx-settings-nav__label"><?php echo esc_html( $tabs[ $key ]['label'] ); ?></span>
								<?php if ( 'google' === $key ) : ?>
									<?php $google_on = \Scvx\Google\Credentials::enabled() && \Scvx\Google\Credentials::is_connected(); ?>
									<span class="scvx-badge scvx-badge--sm <?php echo $google_on ? 'scvx-badge--ok' : 'scvx-badge--off'; ?>"><?php echo $google_on ? esc_html__( 'On', 'scanvexa-seo' ) : esc_html__( 'Off', 'scanvexa-seo' ); ?><span class="screen-reader-text"> <?php echo $google_on ? esc_html__( '(connected)', 'scanvexa-seo' ) : esc_html__( '(not connected)', 'scanvexa-seo' ); ?></span></span>
								<?php endif; ?>
							</a>
						<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
					</div>
					<p class="scvx-settings-nav__empty" data-scvx-nav-empty hidden><?php esc_html_e( 'No match. Try a different word, such as "sitemap" or "AI".', 'scanvexa-seo' ); ?></p>
				</nav>

				<div class="scvx-settings-content">
					<header class="scvx-settings-head">
						<h2>
							<span class="dashicons dashicons-<?php echo esc_attr( $this->meta()[ $current ]['icon'] ?? 'admin-generic' ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $tabs[ $current ]['label'] ); ?>
						</h2>
						<?php if ( ! empty( $this->meta()[ $current ]['desc'] ) ) : ?>
							<p><?php echo esc_html( $this->meta()[ $current ]['desc'] ); ?></p>
						<?php endif; ?>
					</header>
					<div class="scvx-settings-body">
						<?php $this->render_tab( $current, $values, $plugin ); ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Icon (Dashicons name) and a one-sentence description for each tab, shown in
	 * the navigation and as the header of the tab.
	 *
	 * @return array<string,array{icon:string,desc:string}>
	 */
	/**
	 * Settings tabs contributed by feature modules through the
	 * scvx/settings_tabs filter: key => label, icon (Dashicons name), desc and
	 * render (a callable that echoes the tab body).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	/**
	 * Core tab keys and labels, in display order.
	 *
	 * @return array<string,string>
	 */
	private function tab_labels(): array {
		return array(
			'general' => __( 'General', 'scanvexa-seo' ),
			'features' => __( 'Site features', 'scanvexa-seo' ),
			'ai' => __( 'AI Providers', 'scanvexa-seo' ),
			'seo' => __( 'SEO', 'scanvexa-seo' ),
			'titles' => __( 'Search appearance', 'scanvexa-seo' ),
			'output' => __( 'Site output', 'scanvexa-seo' ),
			'tools' => __( 'Tools', 'scanvexa-seo' ),
			'extras' => __( 'Site tools', 'scanvexa-seo' ),
			'google' => __( 'Google', 'scanvexa-seo' ),
			'content' => __( 'Content', 'scanvexa-seo' ),
			'schema' => __( 'Schema', 'scanvexa-seo' ),
			'sitemap' => __( 'Sitemap', 'scanvexa-seo' ),
			'breadcrumbs' => __( 'Breadcrumbs', 'scanvexa-seo' ),
			'llms' => __( 'llms.txt', 'scanvexa-seo' ),
			'privacy' => __( 'Data sharing', 'scanvexa-seo' ),
			'social' => __( 'Social', 'scanvexa-seo' ),
			'compatibility' => __( 'Compatibility', 'scanvexa-seo' ),
			'advanced' => __( 'Advanced', 'scanvexa-seo' ),
		);
	}

	/**
	 * Sidebar structure for the React settings screen: groups of tabs, each with
	 * key, label, icon and description. Same source as the PHP sidebar, so core
	 * and module tabs always agree.
	 *
	 * @return array<int,array{label:string,tabs:array<int,array{key:string,label:string,icon:string,desc:string}>}>
	 */
	public function nav_data(): array {
		$labels = array();
		foreach ( $this->tab_labels() as $key => $label ) {
			$labels[ $key ] = $label;
		}
		foreach ( $this->module_tabs() as $key => $tab ) {
			$labels[ $key ] = (string) $tab['label'];
		}
		$meta = $this->meta();
		$out  = array();

		foreach ( $this->groups() as $group => $keys ) {
			$tabs = array();
			foreach ( $keys as $key ) {
				if ( ! isset( $labels[ $key ] ) ) {
					continue;
				}
				$tabs[] = array(
					'key'   => $key,
					'label' => $labels[ $key ],
					'icon'  => (string) ( $meta[ $key ]['icon'] ?? 'admin-generic' ),
					'desc'  => (string) ( $meta[ $key ]['desc'] ?? '' ),
				);
			}
			if ( $tabs ) {
				$out[] = array( 'label' => (string) $group, 'tabs' => $tabs );
			}
		}

		return $out;
	}

	private function module_tabs(): array {
		$tabs = array();
		foreach ( (array) apply_filters( 'scvx/settings_tabs', array() ) as $key => $tab ) {
			$key = sanitize_key( (string) $key );
			if ( '' !== $key && is_array( $tab ) && isset( $tab['label'], $tab['render'] ) && is_callable( $tab['render'] ) ) {
				$tabs[ $key ] = $tab;
			}
		}

		return $tabs;
	}

	private function meta(): array {
		$module_meta = array();
		foreach ( $this->module_tabs() as $key => $tab ) {
			$module_meta[ $key ] = array(
				'icon' => (string) ( $tab['icon'] ?? 'admin-plugins' ),
				'desc' => (string) ( $tab['desc'] ?? '' ),
			);
		}

		return $module_meta + $this->core_meta();
	}

	private function core_meta(): array {
		return array(
			'extras'        => array(
				'icon' => 'admin-tools',
				'desc' => __( 'Image ALT text, header and footer code, an HTML sitemap, the primary category and who can use what.', 'scanvexa-seo' ),
			),
			'features'      => array(
				'icon' => 'screenoptions',
				'desc' => __( 'Switch features on or off: content analysis, social sharing, admin bar, public endpoints and per-content-type controls.', 'scanvexa-seo' ),
			),
			'general'       => array(
				'icon' => 'admin-generic',
				'desc' => __( 'Tell the plugin what kind of site this is.', 'scanvexa-seo' ),
			),
			'ai'            => array(
				'icon' => 'lightbulb',
				'desc' => __( 'Add your own AI provider key to generate titles, descriptions, ALT text and more. Keys are stored encrypted.', 'scanvexa-seo' ),
			),
			'google'        => array(
				'icon' => 'chart-area',
				'desc' => __( 'Bring Search Console, Analytics 4 and PageSpeed data into the plugin. Read-only and off until you switch it on.', 'scanvexa-seo' ),
			),
			'seo'           => array(
				'icon' => 'search',
				'desc' => __( 'Title separator and how paginated and archive pages are handled.', 'scanvexa-seo' ),
			),
			'titles'        => array(
				'icon' => 'welcome-write-blog',
				'desc' => __( 'Control the title and description shown in search results for every kind of page.', 'scanvexa-seo' ),
			),
			'social'        => array(
				'icon' => 'share',
				'desc' => __( 'How your pages look when shared, and the profiles that identify your organization.', 'scanvexa-seo' ),
			),
			'breadcrumbs'   => array(
				'icon' => 'arrow-right-alt',
				'desc' => __( 'Defaults for the breadcrumb shortcode. Attributes on the shortcode override these.', 'scanvexa-seo' ),
			),
			'content'       => array(
				'icon' => 'media-text',
				'desc' => __( 'Content analysis options, including the AI-search readiness checks.', 'scanvexa-seo' ),
			),
			'schema'        => array(
				'icon' => 'code-standards',
				'desc' => __( 'Structured data that describes your organization to search engines.', 'scanvexa-seo' ),
			),
			'sitemap'       => array(
				'icon' => 'networking',
				'desc' => __( 'The XML sitemap search engines use to discover your pages.', 'scanvexa-seo' ),
			),
			'llms'          => array(
				'icon' => 'text-page',
				'desc' => __( 'Publish an llms.txt index so AI assistants can find your best content.', 'scanvexa-seo' ),
			),
			'output'        => array(
				'icon' => 'admin-appearance',
				'desc' => __( 'Verification codes, page head clean-up, RSS text, image ALT text and external links.', 'scanvexa-seo' ),
			),
			'tools'         => array(
				'icon' => 'admin-tools',
				'desc' => __( 'robots.txt, IndexNow, importing from other SEO plugins, and settings export.', 'scanvexa-seo' ),
			),
			'compatibility' => array(
				'icon' => 'plugins-checked',
				'desc' => __( 'Decide which plugin controls each SEO output when another SEO plugin is active.', 'scanvexa-seo' ),
			),
			'advanced'      => array(
				'icon' => 'admin-settings',
				'desc' => __( 'Scan schedule and limits, background work throttling, and data removal.', 'scanvexa-seo' ),
			),
			'privacy'       => array(
				'icon' => 'shield',
				'desc' => __( 'Exactly what leaves your site, where it goes, and what you can switch off.', 'scanvexa-seo' ),
			),
		);
	}

	/**
	 * Navigation sections, so sixteen tabs read as a few groups instead of one long list.
	 *
	 * @return array<string,string[]>
	 */
	private function groups(): array {
		$groups = $this->core_groups();
		$extra  = array_keys( $this->module_tabs() );
		if ( $extra ) {
			$groups[ __( 'Modules', 'scanvexa-seo' ) ] = $extra;
		}

		return $groups;
	}

	private function core_groups(): array {
		return array(
			__( 'Setup', 'scanvexa-seo' )              => array( 'general', 'features', 'ai', 'google' ),
			__( 'Search appearance', 'scanvexa-seo' )  => array( 'seo', 'titles', 'social', 'breadcrumbs' ),
			__( 'Content and markup', 'scanvexa-seo' ) => array( 'content', 'schema', 'sitemap', 'llms' ),
			__( 'Site and tools', 'scanvexa-seo' )     => array( 'output', 'tools', 'extras', 'compatibility', 'advanced' ),
			__( 'Privacy', 'scanvexa-seo' )            => array( 'privacy' ),
		);
	}

	/**
	 * @param array<string,mixed> $values
	 */
	private function render_tab( string $tab, array $values, Plugin $plugin ): void {
		$module_tabs = $this->module_tabs();
		if ( isset( $module_tabs[ $tab ] ) ) {
			call_user_func( $module_tabs[ $tab ]['render'] );
			return;
		}

		$tab_view = match ( $tab ) {
			'ai'            => new AiTab( $values, $plugin->get( 'ai.providers' ) ),
			'compatibility' => new CompatibilityTab( $values, $plugin->get( 'compat.seo_plugins' ) ),
			'seo'           => new SeoTab( $values ),
			'titles'        => new TitlesTab( $values ),
			'output'        => new OutputTab( $values ),
			'tools'         => new ToolsTab( $values ),
			'extras'        => new ExtrasTab( $values ),
			'google'        => new GoogleTab( $values, $plugin->get( 'google.connection' ), $plugin->get( 'google.data' ) ),
			'content'       => new ContentTab( $values ),
			'schema'        => new SchemaTab( $values ),
			'sitemap'       => new SitemapTab( $values ),
			'breadcrumbs'   => new BreadcrumbsTab( $values ),
			'privacy'       => new PrivacyTab( $values ),
			'llms'          => new LlmsTab( $values, $plugin->get( 'llms.generator' ) ),
			'social'        => new SocialTab( $values ),
			'advanced'      => new AdvancedTab( $values, $plugin->get( 'cron.scheduler' ) ),
			default         => new GeneralTab( $values ),
		};

		$tab_view->render();
	}

	/**
	 * A transient toast notice — auto-dismisses after 10 seconds or on
	 * manual close, and strips status/message from the URL immediately so
	 * refreshing the page never re-shows a past submission's notice. The
	 * $status/$message query args exist only to survive the redirect from
	 * the admin-post handler; they are not meant to be a permanent part of
	 * this page's URL.
	 */
	private function render_toast( string $message, string $type ): void {
		?>
		<div id="scvx-toast" class="scvx-toast scvx-toast--<?php echo esc_attr( $type ); ?>" role="status">
			<span class="scvx-toast__message"><?php echo esc_html( $message ); ?></span>
			<button type="button" class="scvx-toast__close" aria-label="<?php esc_attr_e( 'Dismiss', 'scanvexa-seo' ); ?>">&times;</button>
		</div>
		<?php
		// Styling and dismiss behavior live in admin/css/admin.css and
		// admin/js/admin.js (enqueued by Admin\Assets) — never inline here.
	}
}
