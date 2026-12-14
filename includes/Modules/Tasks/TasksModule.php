<?php
/**
 * Task list: the setup and cleanup steps still open on this site, each
 * worked out from real settings and data (nothing is marked done by hand).
 *
 * @package Scvx\Modules\Tasks
 */

namespace Scvx\Modules\Tasks;

use Scvx\Admin\Settings;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TasksModule extends AbstractController implements Registrable {

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/tasks',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => fn() => $this->success( array( 'tasks' => $this->tasks() ) ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
	}

	/**
	 * @return array<int,array{id:string,title:string,why:string,done:bool,tab:string,minutes:int,detail?:string}>
	 */
	public function tasks(): array {
		$stored = get_option( Settings::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$get    = static fn( string $section, string $key ) => $stored[ $section ][ $key ] ?? ( Settings::defaults()[ $section ][ $key ] ?? '' );

		$tagline = trim( (string) get_option( 'blogdescription', '' ) );
		$verify  = false;
		foreach ( array( 'verify_google', 'verify_bing', 'verify_yandex', 'verify_pinterest', 'verify_baidu', 'verify_ahrefs' ) as $key ) {
			$verify = $verify || '' !== trim( (string) $get( 'output', $key ) );
		}

		$ai       = Plugin::instance()->get( 'ai.providers' );
		$auditor  = Plugin::instance()->get( 'seo.auditor' );
		$summary  = $auditor ? $auditor->get_latest_summary() : null;
		$missing  = $this->count_missing_descriptions();
		$tasks    = array(
			array(
				'id'      => 'representation',
				'title'   => __( 'Tell search engines who is behind this site', 'scanvexa-seo' ),
				'why'     => __( 'Set whether the site represents an organization or a person, with a name. This feeds your structured data.', 'scanvexa-seo' ),
				'done'    => '' !== trim( (string) $get( 'schema', 'organization_name' ) ) || (int) $get( 'schema', 'person_user' ) > 0,
				'tab'     => 'site-representation',
				'minutes' => 2,
			),
			array(
				'id'      => 'tagline',
				'title'   => __( 'Write a tagline', 'scanvexa-seo' ),
				'why'     => __( 'A short sentence about the site. The WordPress default ("Just another WordPress site") tells visitors nothing.', 'scanvexa-seo' ),
				'done'    => '' !== $tagline && 0 !== strcasecmp( $tagline, 'Just another WordPress site' ),
				'tab'     => 'site-basics',
				'minutes' => 1,
			),
			array(
				'id'      => 'home_description',
				'title'   => __( 'Write a homepage meta description', 'scanvexa-seo' ),
				'why'     => __( 'It is often the text under your link in search results.', 'scanvexa-seo' ),
				'done'    => '' !== trim( (string) $get( 'titles', 'home_description' ) ),
				'tab'     => 'homepage',
				'minutes' => 2,
			),
			array(
				'id'      => 'social_image',
				'title'   => __( 'Choose a default social image', 'scanvexa-seo' ),
				'why'     => __( 'Shown when a page without its own image is shared on social networks.', 'scanvexa-seo' ),
				'done'    => '' !== trim( (string) $get( 'social', 'default_og_image' ) ) || '' !== trim( (string) $get( 'seo', 'site_image' ) ),
				'tab'     => 'site-basics',
				'minutes' => 2,
			),
			array(
				'id'      => 'sitemap',
				'title'   => __( 'Turn on the XML sitemap', 'scanvexa-seo' ),
				'why'     => __( 'Helps search engines find all your pages.', 'scanvexa-seo' ),
				'done'    => ! empty( $get( 'sitemap', 'enabled' ) ),
				'tab'     => 'sitemap',
				'minutes' => 1,
			),
			array(
				'id'      => 'verify',
				'title'   => __( 'Verify the site with a search engine', 'scanvexa-seo' ),
				'why'     => __( 'Lets you use Google Search Console or Bing Webmaster Tools.', 'scanvexa-seo' ),
				'done'    => $verify,
				'tab'     => 'site-connections',
				'minutes' => 5,
			),
			array(
				'id'      => 'ai',
				'title'   => __( 'Connect an AI provider', 'scanvexa-seo' ),
				'why'     => __( 'Add your own API key to generate titles and descriptions and to let Claude Code fix issues.', 'scanvexa-seo' ),
				'done'    => $ai && method_exists( $ai, 'is_configured' ) ? (bool) $ai->is_configured() : false,
				'tab'     => 'ai',
				'minutes' => 3,
			),
			array(
				'id'      => 'scan',
				'title'   => __( 'Run your first site scan', 'scanvexa-seo' ),
				'why'     => __( 'Finds SEO problems across your content and gives a health score.', 'scanvexa-seo' ),
				'done'    => is_array( $summary ) && isset( $summary['last_scan_at'] ),
				'tab'     => '',
				'minutes' => 2,
			),
			array(
				'id'      => 'descriptions',
				'title'   => __( 'Write meta descriptions for pages that have none', 'scanvexa-seo' ),
				'why'     => __( 'Without one, search engines pick a snippet themselves.', 'scanvexa-seo' ),
				'done'    => 0 === $missing,
				'tab'     => '',
				'minutes' => 10,
				'detail'  => $missing > 0
					? sprintf( /* translators: %d: number of published pages */ _n( '%d published page has none.', '%d published pages have none.', $missing, 'scanvexa-seo' ), $missing )
					: '',
			),
		);

		return (array) apply_filters( 'scvx/tasks', $tasks );
	}

	/**
	 * Published posts and pages with no meta description of their own.
	 */
	private function count_missing_descriptions(): int {
		$types = (array) get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		$query = new \WP_Query(
			array(
				'post_type'              => array_values( $types ),
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array( 'key' => '_scvx_description', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_scvx_description', 'value' => '', 'compare' => '=' ),
				),
			)
		);

		return (int) $query->found_posts;
	}
}
