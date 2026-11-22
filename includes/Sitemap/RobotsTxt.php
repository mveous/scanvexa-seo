<?php
/**
 * Appends the sitemap reference to WordPress's virtual robots.txt. Only
 * runs when no physical robots.txt file exists in the site root (that's
 * how the `robots_txt` filter itself works) and only when this plugin
 * is the one controlling the sitemap output.
 *
 * @package Scvx\Sitemap
 */

namespace Scvx\Sitemap;

use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RobotsTxt implements Registrable {

	private ?SeoPluginDetector $detector = null;

	public function register(): void {
		/** @var SeoPluginDetector|null $detector */
		$this->detector = Plugin::instance()->get( 'compat.seo_plugins' );

		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 10, 2 );
	}

	public function filter_robots_txt( string $output, $public ): string {
		$tools = get_option( 'scvx_settings', array() );
		$tools = is_array( $tools ) && is_array( $tools['tools'] ?? null ) ? $tools['tools'] : array();

		// A robots.txt written in Settings -> Data tools replaces WordPress's default rules.
		if ( ! empty( $tools['robots_txt_enabled'] ) && '' !== trim( (string) ( $tools['robots_txt'] ?? '' ) ) ) {
			$output = rtrim( (string) $tools['robots_txt'] ) . "\n";
		}

		if ( null !== $this->detector && ! $this->detector->controls( 'sitemap' ) ) {
			return $output;
		}

		/** @var SitemapGenerator|null $sitemap */
		$sitemap = Plugin::instance()->get( 'sitemap.generator' );

		if ( ! $sitemap || ! $sitemap->is_enabled() ) {
			return $output;
		}

		$url = home_url( '/sitemap.xml' );

		// Core already advertises wp-sitemap.xml; add ours unless it is listed.
		if ( false !== strpos( $output, $url ) ) {
			return $output;
		}

		return rtrim( $output ) . "\n\nSitemap: " . $url . "\n";
	}
}
