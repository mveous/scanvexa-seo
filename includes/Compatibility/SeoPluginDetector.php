<?php
/**
 * Detects other active SEO plugins and exposes, per output area, whether
 * *this* plugin should render its own output — so we never duplicate
 * title tags, meta descriptions, sitemaps, schema, canonicals or Open
 * Graph tags alongside Yoast/Rank Math/AIOSEO/SEOPress.
 *
 * @package Scvx\Compatibility
 */

namespace Scvx\Compatibility;

use Scvx\Admin\Settings;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SeoPluginDetector implements Registrable {

	public const AREAS = array( 'titles', 'meta', 'canonical', 'opengraph', 'schema', 'sitemap' );

	/**
	 * Detection signatures: label => constants and classes the plugin defines.
	 *
	 * @var array<string,string[]>
	 */
	private const SIGNATURES = array(
		'Yoast SEO'         => array( 'WPSEO_VERSION', 'WPSEO_Options', 'Yoast\\WP\\SEO\\Main' ),
		'Rank Math'         => array( 'RANK_MATH_VERSION', 'RankMath' ),
		'All in One SEO'    => array( 'AIOSEO_VERSION', 'AIOSEO\\Plugin\\AIOSEO', 'AIOSEOP_Core' ),
		'SEOPress'          => array( 'SEOPRESS_VERSION', 'SEOPress\\Core' ),
		'The SEO Framework' => array( 'THE_SEO_FRAMEWORK_VERSION' ),
	);

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'maybe_render_notice' ) );
	}

	/**
	 * @return array<string,string> label => label (kept as a map for easy iteration/lookup)
	 */
	public function get_active_conflicts(): array {
		$found = array();

		foreach ( self::SIGNATURES as $label => $names ) {
			foreach ( $names as $name ) {
				if ( defined( $name ) || class_exists( $name ) ) {
					$found[ $label ] = $label;
					break;
				}
			}
		}

		return $found;
	}

	public function has_conflict(): bool {
		return ! empty( $this->get_active_conflicts() );
	}

	/**
	 * Whether this plugin should render output for a given area: what the site
	 * owner chose in Settings → Compatibility, on by default. While another SEO
	 * plugin is active and nobody has chosen, that plugin keeps every area.
	 */
	public function controls( string $area ): bool {
		return ! in_array( $area, self::AREAS, true ) || $this->effective()[ 'control_' . $area ];
	}

	/**
	 * @return array<string,bool> "control_<area>" => whether this plugin prints it now.
	 */
	public function effective(): array {
		$stored    = self::stored();
		$effective = array();
		$ours      = ! $this->steps_back();
		foreach ( self::AREAS as $area ) {
			$effective[ 'control_' . $area ] = $ours && ( $stored[ 'control_' . $area ] ?? true );
		}

		return $effective;
	}

	/**
	 * Two plugins printing the same title, description or sitemap is worse than
	 * either of them alone: leave everything to the other plugin until someone
	 * decides who prints what.
	 */
	public function steps_back(): bool {
		$stored = self::stored();
		if ( ! empty( $stored['reviewed'] ) ) {
			return false;
		}
		// Saved before "reviewed" existed: an area switched off is a decision too.
		foreach ( self::AREAS as $area ) {
			if ( ! ( $stored[ 'control_' . $area ] ?? true ) ) {
				return false;
			}
		}

		return $this->has_conflict();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function stored(): array {
		$settings = get_option( Settings::OPTION, array() );

		return is_array( $settings['compatibility'] ?? null ) ? $settings['compatibility'] : array();
	}

	public function maybe_render_notice(): void {
		if ( ! $this->steps_back() ) {
			return;
		}

		$settings = get_option( Settings::OPTION, array() );
		if ( ! empty( $settings['general']['disable_seo_plugin_notices'] ) ) {
			return;
		}

		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false === strpos( (string) $screen->id, 'scanvexa-seo' ) && 'plugins' !== $screen->id ) {
			return;
		}

		$others = implode( ', ', $this->get_active_conflicts() );
		$url    = admin_url( 'admin.php?page=scanvexa-seo-settings&tab=compatibility' );
		?>
		<div class="notice notice-warning is-dismissible">
			<p>
				<?php
				printf(
					/* translators: %s: comma-separated list of other active SEO plugins */
					esc_html__( 'Another SEO plugin is active (%s). To avoid duplicate titles, descriptions and sitemaps, Scanvexa SEO leaves them to that plugin until you choose which plugin handles what.', 'scanvexa-seo' ),
					esc_html( $others )
				);
				?>
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Choose now', 'scanvexa-seo' ); ?></a>
			</p>
		</div>
		<?php
	}
}
