<?php
/**
 * Main plugin orchestrator (singleton).
 *
 * @package Scvx\Core
 */

namespace Scvx\Core;

use Scvx\AI\AIClient;
use Scvx\AI\AIProviderManager;
use Scvx\AI\PromptManager;
use Scvx\AI\UsageTracker;
use Scvx\Admin\Api\ApiLoader;
use Scvx\Admin\Assets;
use Scvx\Admin\ReactApp;
use Scvx\Admin\ListColumns;
use Scvx\Admin\Menu;
use Scvx\Admin\RedirectActions;
use Scvx\Admin\Settings;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Content\Analyzer\SeoAnalyzer;
use Scvx\Cron\Scheduler;
use Scvx\Database\Migrator;
use Scvx\Extras\ExtrasModule;
use Scvx\Features\CapabilityManager;
use Scvx\Features\PublicEndpoints;
use Scvx\Admin\ExtrasActions;
use Scvx\Google\Connection as GoogleConnection;
use Scvx\Google\GoogleData;
use Scvx\Indexing\IndexNow;
use Scvx\LlmsTxt\LlmsTxtGenerator;
use Scvx\Redirects\RedirectManager;
use Scvx\Modules\ModuleLoader;
use Scvx\REST\RestBootstrap;
use Scvx\SEO\Audit\SiteAuditor;
use Scvx\SEO\Archives\ArchiveControls;
use Scvx\SEO\Breadcrumbs\BreadcrumbsGenerator;
use Scvx\SEO\Metadata\MetaboxManager;
use Scvx\SEO\Metadata\MetaOutput;
use Scvx\SEO\Metadata\MetaRepository;
use Scvx\SEO\Output\SiteOutput;
use Scvx\Schema\SchemaGenerator;
use Scvx\Sitemap\RobotsTxt;
use Scvx\Sitemap\SitemapGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	private static ?Plugin $instance = null;

	private bool $booted = false;

	/** @var array<string,object> Simple service container. */
	private array $services = array();

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Boot the plugin. Idempotent.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// No load_plugin_textdomain() call: WordPress.org auto-loads
		// translations by plugin slug since WP 4.6, and a manual call this
		// early (during plugins_loaded itself) triggers a
		// _load_textdomain_just_in_time notice on WP 6.7+.

		$this->maybe_upgrade();
		$this->register_services();

		/**
		 * Fires once Scanvexa SEO — AI Website Analyzer's core services are registered.
		 * Extensions use this to read core services via $plugin->get() and to hook
	 * into the plugin's actions/filters; the container itself is read-only.
		 *
		 * @param Plugin $plugin
		 */
		do_action( 'scvx/loaded', $this );
	}

	/**
	 * Run DB migrations if the stored DB version differs from the code version.
	 * Handles upgrades that happen without a fresh activation (e.g. plugin update).
	 */
	private function maybe_upgrade(): void {
		$installed = get_option( 'scvx_db_version', '' );

		if ( $installed !== SCVX_DB_VERSION ) {
			Migrator::install();
			Migrator::remove_readiness_data();
			update_option( 'scvx_db_version', SCVX_DB_VERSION );
		}
	}

	private function register_services(): void {
		// Cross-cutting: capabilities.
		$this->set( 'capabilities', new CapabilityManager() );

		// AI subsystem.
		AIClient::init();
		$this->set( 'ai.usage', new UsageTracker() );
		$this->set( 'ai.prompts', new PromptManager() );
		$this->set( 'ai.providers', new AIProviderManager( $this->get( 'ai.usage' ) ) );

		// SEO data layer.
		$this->set( 'seo.meta_repository', new MetaRepository() );
		$this->set( 'seo.meta_output', new MetaOutput( $this->get( 'seo.meta_repository' ) ) );
		$this->set( 'seo.metabox', new MetaboxManager( $this->get( 'seo.meta_repository' ) ) );
		$this->set( 'seo.breadcrumbs', new BreadcrumbsGenerator() );
		$this->set( 'seo.analyzer', new SeoAnalyzer() );
		$this->set( 'seo.auditor', new SiteAuditor( $this->get( 'seo.meta_repository' ) ) );

		$this->set( 'schema.generator', new SchemaGenerator( $this->get( 'seo.meta_repository' ) ) );
		$this->set( 'sitemap.generator', new SitemapGenerator() );
		$this->set( 'sitemap.robots', new RobotsTxt() );
		$this->set( 'llms.generator', new LlmsTxtGenerator() );
		$this->set( 'seo.archives', new ArchiveControls() );
		$this->set( 'seo.output', new SiteOutput() );
		$this->set( 'features.endpoints', new PublicEndpoints() );
		if ( self::premium() ) {
			$this->set( 'indexing.indexnow', new IndexNow() );
			$this->set( 'redirects.manager', new RedirectManager() );
		}
		$this->set( 'extras.module', new ExtrasModule() );

		$google = new GoogleConnection();
		$this->set( 'google.connection', $google );
		$this->set( 'google.data', new GoogleData( $google ) );

		$this->set( 'compat.seo_plugins', new SeoPluginDetector() );

		$this->set( 'cron.scheduler', new Scheduler() );

		// Settings is registered on every request: REST (is_admin() is false
		// there) and cron-time consumers read it via get('admin.settings'), and
		// its register() only attaches admin-post.php handlers.
		$this->set( 'admin.settings', new Settings() );

		if ( is_admin() ) {
			$this->set( 'admin.menu', new Menu() );
			$this->set( 'admin.assets', new Assets() );
			$this->set( 'admin.react', new ReactApp() );
			if ( self::premium() ) {
				$this->set( 'admin.redirect_actions', new RedirectActions() );
			}
			$this->set( 'admin.extras_actions', new ExtrasActions() );
			$this->set( 'admin.list_columns', new ListColumns( $this->get( 'seo.meta_repository' ) ) );
		}

		$this->set( 'admin.api', new ApiLoader() );
		$this->set( 'rest', new RestBootstrap( $this ) );

		// Last, so feature modules can read any core service from register().
		$this->set( 'modules.loader', new ModuleLoader() );

		foreach ( $this->services as $service ) {
			if ( $service instanceof Registrable ) {
				$service->register();
			}
		}
	}

	private function set( string $id, object $service ): void {
		$this->services[ $id ] = $service;
	}

	/**
	 * Whether the licensed Pro add-on is supplying the paid features.
	 */
	public static function premium(): bool {
		return (bool) apply_filters( 'scvx/premium_available', false );
	}

	/**
	 * Fetch a registered service by id. Used internally and by third-party
	 * extensions via scvx()->get( 'service.id' ).
	 */
	public function get( string $id ): ?object {
		return $this->services[ $id ] ?? null;
	}

	public function has( string $id ): bool {
		return isset( $this->services[ $id ] );
	}
}
