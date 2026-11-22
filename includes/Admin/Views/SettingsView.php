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

		$tabs = array(
			'general'       => array( 'label' => __( 'General', 'scanvexa-seo' ) ),
			'ai'            => array( 'label' => __( 'AI Providers', 'scanvexa-seo' ) ),
			'seo'           => array( 'label' => __( 'SEO', 'scanvexa-seo' ) ),
			'titles'        => array( 'label' => __( 'Search appearance', 'scanvexa-seo' ) ),
			'output'        => array( 'label' => __( 'Site output', 'scanvexa-seo' ) ),
			'tools'         => array( 'label' => __( 'Tools', 'scanvexa-seo' ) ),
			'google'        => array( 'label' => __( 'Google', 'scanvexa-seo' ) ),
			'content'       => array( 'label' => __( 'Content', 'scanvexa-seo' ) ),
			'schema'        => array( 'label' => __( 'Schema', 'scanvexa-seo' ) ),
			'sitemap'       => array( 'label' => __( 'Sitemap', 'scanvexa-seo' ) ),
			'breadcrumbs'   => array( 'label' => __( 'Breadcrumbs', 'scanvexa-seo' ) ),
			'llms'          => array( 'label' => __( 'llms.txt', 'scanvexa-seo' ) ),
			'privacy'       => array( 'label' => __( 'Data sharing', 'scanvexa-seo' ) ),
			'social'        => array( 'label' => __( 'Social', 'scanvexa-seo' ) ),
			'compatibility' => array( 'label' => __( 'Compatibility', 'scanvexa-seo' ) ),
			'advanced'      => array( 'label' => __( 'Advanced', 'scanvexa-seo' ) ),
		);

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
				<nav class="scvx-settings-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'scanvexa-seo' ); ?>">
					<?php foreach ( $this->groups() as $group_label => $keys ) : ?>
						<span class="scvx-settings-nav__group"><?php echo esc_html( $group_label ); ?></span>
						<?php foreach ( $keys as $key ) : ?>
							<?php
							if ( ! isset( $tabs[ $key ] ) ) {
								continue;
							}
							?>
							<a class="scvx-settings-nav__link <?php echo $current === $key ? 'is-active' : ''; ?>"
								href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '&tab=' . $key ) ); ?>"
								<?php echo $current === $key ? 'aria-current="page"' : ''; ?>>
								<span class="dashicons dashicons-<?php echo esc_attr( $this->meta()[ $key ]['icon'] ?? 'admin-generic' ); ?>" aria-hidden="true"></span>
								<span class="scvx-settings-nav__label"><?php echo esc_html( $tabs[ $key ]['label'] ); ?></span>
								<?php if ( 'google' === $key ) : ?>
									<?php $google_on = \Scvx\Google\Credentials::enabled() && \Scvx\Google\Credentials::is_connected(); ?>
									<span class="scvx-badge <?php echo $google_on ? 'scvx-badge--ok' : 'scvx-badge--off'; ?>"><?php echo $google_on ? esc_html__( 'Connected', 'scanvexa-seo' ) : esc_html__( 'Not connected', 'scanvexa-seo' ); ?></span>
								<?php endif; ?>
							</a>
						<?php endforeach; ?>
					<?php endforeach; ?>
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
	private function meta(): array {
		return array(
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
		return array(
			__( 'Setup', 'scanvexa-seo' )              => array( 'general', 'ai', 'google' ),
			__( 'Search appearance', 'scanvexa-seo' )  => array( 'seo', 'titles', 'social', 'breadcrumbs' ),
			__( 'Content and markup', 'scanvexa-seo' ) => array( 'content', 'schema', 'sitemap', 'llms' ),
			__( 'Site and tools', 'scanvexa-seo' )     => array( 'output', 'tools', 'compatibility', 'advanced' ),
			__( 'Privacy', 'scanvexa-seo' )            => array( 'privacy' ),
		);
	}

	/**
	 * @param array<string,mixed> $values
	 */
	private function render_tab( string $tab, array $values, Plugin $plugin ): void {
		$tab_view = match ( $tab ) {
			'ai'            => new AiTab( $values, $plugin->get( 'ai.providers' ) ),
			'compatibility' => new CompatibilityTab( $values, $plugin->get( 'compat.seo_plugins' ) ),
			'seo'           => new SeoTab( $values ),
			'titles'        => new TitlesTab( $values ),
			'output'        => new OutputTab( $values ),
			'tools'         => new ToolsTab( $values ),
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
