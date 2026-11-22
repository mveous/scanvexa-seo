<?php
/**
 * Site-level side of the GEO readiness checks: reads robots.txt locally,
 * builds the per-page context (modified date, detectable schema) and rolls
 * per-page results up into the scan summary.
 *
 * @package Scvx\Geo
 */

namespace Scvx\Geo;

use Scvx\Admin\Settings;
use Scvx\Compatibility\SeoPluginDetector;
use Scvx\Core\Plugin;
use Scvx\Schema\SchemaGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeoSite {

	private const MAX_ROBOTS_BYTES = 524288;

	/** Share of the site GEO score taken by the robots.txt check; the rest is the average page score. */
	private const ROBOTS_WEIGHT = 20;

	/**
	 * @return array{enabled:bool,fresh_months:int}
	 */
	public static function settings(): array {
		$stored  = get_option( Settings::OPTION, array() );
		$content = is_array( $stored ) && isset( $stored['content'] ) && is_array( $stored['content'] ) ? $stored['content'] : array();
		$content = array_replace( Settings::defaults()['content'], $content );

		return array(
			'enabled'      => ! empty( $content['geo_enabled'] ),
			'fresh_months' => max( 1, min( 60, (int) $content['geo_fresh_months'] ) ),
		);
	}

	/**
	 * robots.txt as a crawler would be served it, read locally: the physical
	 * file when there is one, otherwise WordPress's generated default passed
	 * through the robots_txt filter (which is where plugins add their lines).
	 * A CDN, firewall or host that rewrites robots.txt is not visible here.
	 *
	 * @return array{text:?string,source:string} source: file|virtual|unreadable
	 */
	public function read_robots_txt(): array {
		$roots = array( ABSPATH );
		if ( function_exists( 'get_home_path' ) ) {
			$roots[] = get_home_path();
		}

		foreach ( array_unique( $roots ) as $root ) {
			$file = rtrim( (string) $root, '/\\' ) . '/robots.txt';
			if ( ! file_exists( $file ) ) {
				continue;
			}

			$text = is_readable( $file ) && filesize( $file ) <= self::MAX_ROBOTS_BYTES ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file read, size-capped.

			return false === $text
				? array(
					'text'   => null,
					'source' => 'unreadable',
				)
				: array(
					'text'   => $text,
					'source' => 'file',
				);
		}

		$public = (int) get_option( 'blog_public', 1 );
		$path   = (string) wp_parse_url( site_url(), PHP_URL_PATH );
		$text   = "User-agent: *\n";
		$text  .= $public
			? "Disallow: {$path}/wp-admin/\nAllow: {$path}/wp-admin/admin-ajax.php\n"
			: "Disallow: {$path}/\n";

		return array(
			'text'   => (string) apply_filters( 'robots_txt', $text, $public ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			'source' => 'virtual',
		);
	}

	/**
	 * @return array{source:string,results:array<int,array<string,string>>,summary:array{status:string,message:string,fix:string}}
	 */
	public function robots_report(): array {
		$robots  = $this->read_robots_txt();
		$results = GeoRobots::evaluate( $robots['text'] );

		return array(
			'source'  => $robots['source'],
			'results' => $results,
			'summary' => GeoRobots::summarize( $results ),
		);
	}

	/**
	 * Context for GeoAnalyzer::analyze() for one post.
	 *
	 * @return array{post_type:string,modified_ts:int|null,now:int,fresh_months:int,schema_types:string[]|null}
	 */
	public function post_context( \WP_Post $post ): array {
		$modified = ! empty( $post->post_modified_gmt ) && '0000-00-00 00:00:00' !== $post->post_modified_gmt ? strtotime( $post->post_modified_gmt . ' UTC' ) : false;

		return array(
			'post_type'    => $post->post_type,
			'modified_ts'  => $modified ? (int) $modified : null,
			'now'          => time(),
			'fresh_months' => self::settings()['fresh_months'],
			'schema_types' => $this->schema_types( $post->ID ),
		);
	}

	/**
	 * schema.org types this plugin outputs for the post, or null when that
	 * cannot be known: another SEO plugin controls schema output, or the
	 * graph could not be built.
	 *
	 * @return string[]|null
	 */
	private function schema_types( int $post_id ): ?array {
		$plugin   = Plugin::instance();
		$detector = $plugin->get( 'compat.seo_plugins' );
		if ( $detector instanceof SeoPluginDetector && ! $detector->controls( 'schema' ) ) {
			return null;
		}

		$generator = $plugin->get( 'schema.generator' );
		if ( ! $generator instanceof SchemaGenerator ) {
			return null;
		}

		try {
			$types = array();
			foreach ( $generator->preview( $post_id ) as $node ) {
				foreach ( (array) ( $node['@type'] ?? array() ) as $type ) {
					if ( is_string( $type ) ) {
						$types[] = $type;
					}
				}
			}

			return array_values( array_unique( $types ) );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Fold one page's result into the scan accumulator's GEO block.
	 *
	 * @param array<string,mixed>                  $acc    Existing block (may be empty).
	 * @param array{score:int|null,checks:array<int,array{id:string,status:string}>} $result
	 *
	 * @return array<string,mixed>
	 */
	public static function accumulate( array $acc, array $result ): array {
		$acc = array_replace(
			array(
				'pages'   => 0,
				'scored'  => 0,
				'sum'     => 0,
				'pillars' => array(),
			),
			$acc
		);

		++$acc['pages'];
		if ( null !== $result['score'] ) {
			++$acc['scored'];
			$acc['sum'] += $result['score'];
		}

		$points = array(
			'pass' => 100,
			'warn' => 50,
			'fail' => 0,
		);
		foreach ( $result['checks'] as $check ) {
			$p = $acc['pillars'][ $check['id'] ] ?? array(
				'sum'         => 0,
				'n'           => 0,
				'unavailable' => 0,
			);
			if ( isset( $points[ $check['status'] ] ) ) {
				$p['sum'] += $points[ $check['status'] ];
				++$p['n'];
			} elseif ( 'unavailable' === $check['status'] ) {
				++$p['unavailable'];
			}
			$acc['pillars'][ $check['id'] ] = $p;
		}

		return $acc;
	}

	/**
	 * Final GEO block stored in the scan summary.
	 *
	 * Site score = 80% average page score + 20% robots.txt check. When the
	 * robots check is unavailable the page average stands alone; when no page
	 * produced a score the site score is null (never a made-up number).
	 *
	 * @param array<string,mixed> $acc    Accumulated page results.
	 * @param array<string,mixed> $robots robots_report() result.
	 *
	 * @return array<string,mixed>
	 */
	public static function summarize( array $acc, array $robots ): array {
		$scored = (int) ( $acc['scored'] ?? 0 );
		$pages  = $scored > 0 ? (float) $acc['sum'] / $scored : null;

		$points = array(
			'pass' => 100,
			'warn' => 50,
			'fail' => 0,
		);
		$rs     = $robots['summary']['status'] ?? 'unavailable';
		$rp     = $points[ $rs ] ?? null;

		$score = null;
		if ( null !== $pages ) {
			$score = null === $rp
				? (int) round( $pages )
				: (int) round( ( $pages * ( 100 - self::ROBOTS_WEIGHT ) + $rp * self::ROBOTS_WEIGHT ) / 100 );
		}

		$pillars = array();
		foreach ( GeoAnalyzer::labels() as $id => $label ) {
			$p              = $acc['pillars'][ $id ] ?? array(
				'sum'         => 0,
				'n'           => 0,
				'unavailable' => 0,
			);
			$pillars[ $id ] = array(
				'label'       => $label,
				'score'       => $p['n'] > 0 ? (int) round( $p['sum'] / $p['n'] ) : null,
				'unavailable' => (int) $p['unavailable'],
			);
		}

		return array(
			'score'        => $score,
			'pages_scored' => $scored,
			'pages_total'  => (int) ( $acc['pages'] ?? 0 ),
			'pillars'      => $pillars,
			'robots'       => $robots,
			'disclaimer'   => GeoAnalyzer::disclaimer(),
		);
	}
}
