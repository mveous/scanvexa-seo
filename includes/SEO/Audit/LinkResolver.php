<?php
/**
 * Tells whether a link to this site leads to something visitors can open,
 * without requesting it: the address is matched against the site's rewrite
 * rules, the way WordPress does for a visitor, and what it asks for is looked
 * up. When in doubt a link counts as working.
 *
 * @package Scvx\SEO\Audit
 */

namespace Scvx\SEO\Audit;

use Scvx\Database\Migrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkResolver {

	/** WordPress's own query variables that say which content an address shows. */
	private const CONTENT_VARS = array( 'p', 'page_id', 'attachment_id', 'name', 'pagename', 'attachment', 'post_type', 'cat', 'author', 'author_name', 'year', 'monthnum', 'day', 'page', 'paged', 'cpage' );

	/** @var array<string,bool> Answers so far, by address: menus and buttons repeat on every page. */
	private array $answers = array();

	/**
	 * @param string $href     Link as it is written in the page.
	 * @param string $page_url Address of the page it is on; relative links start there.
	 */
	public function is_broken( string $href, string $page_url ): bool {
		$url = explode( '#', \WP_Http::make_absolute_url( $href, $page_url ) )[0];

		if ( ! isset( $this->answers[ $url ] ) ) {
			/**
			 * Whether the site scan reports a link to this site as broken. For add-ons
			 * that answer addresses WordPress does not know, such as redirects.
			 *
			 * @param bool   $broken
			 * @param string $url
			 */
			$this->answers[ $url ] = (bool) apply_filters( 'scvx/internal_link_is_broken', $this->check( $url ), $url );
		}

		return $this->answers[ $url ];
	}

	private function check( string $url ): bool {
		$path = '/' . ltrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );

		// Another part of the domain that this WordPress does not serve.
		if ( 0 !== stripos( $path . '/', $home . '/' ) || $this->is_other_site( $url, $path ) ) {
			return false;
		}

		// Ends in a file name: an upload, or a program of its own.
		if ( preg_match( '#\.(?!html?$)[a-z][a-z0-9]{1,4}$#i', $path ) || false !== strpos( $path, '..' ) ) {
			return false;
		}

		$post_id = url_to_postid( $url );
		if ( $post_id ) {
			return ! is_post_publicly_viewable( $post_id );
		}

		$request = trim( substr( $path, strlen( $home ) ), '/' );
		if ( '' === $request || 'index.php' === $request ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $vars );

			return ! $this->exists( $vars );
		}

		// WordPress sends these three to the dashboard or the login form.
		if ( in_array( $request, array( 'admin', 'dashboard', 'login' ), true ) || $this->is_file( $request ) || $this->has_redirect( $request ) ) {
			return false;
		}

		$vars = $this->match( $request );

		return null === $vars || ! $this->exists( $vars );
	}

	/** In a multisite network in folders, "/shop/about/" can belong to the site "/shop/". */
	private function is_other_site( string $url, string $path ): bool {
		if ( ! is_multisite() || is_subdomain_install() ) {
			return false;
		}
		$site = get_site_by_path( (string) wp_parse_url( $url, PHP_URL_HOST ), $path );

		return $site && get_current_blog_id() !== (int) $site->blog_id;
	}

	/** A real file or folder, which the web server answers before WordPress is asked. */
	private function is_file( string $request ): bool {
		$root = untrailingslashit( wp_normalize_path( ABSPATH ) );
		// WordPress can live in a subfolder of the folder that the address points to.
		$subfolder = str_ireplace( set_url_scheme( home_url(), 'http' ), '', set_url_scheme( site_url(), 'http' ) );
		if ( '' !== $subfolder && str_ends_with( $root, $subfolder ) ) {
			$root = substr( $root, 0, -strlen( $subfolder ) );
		}

		return @file_exists( $root . '/' . str_replace( "\0", '', rawurldecode( $request ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir may not include the folder above WordPress.
	}

	/** Redirects are managed in the Pro add-on, which keeps them in this plugin's table. */
	private function has_redirect( string $request ): bool {
		global $wpdb;

		if ( ! apply_filters( 'scvx/pro_active', false ) ) {
			return false;
		}
		$table = Migrator::table( 'redirects' );
		$path  = '/' . rawurldecode( $request );

		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE source_path IN ( %s, %s ) AND match_type = 'exact' AND status = 'active' AND redirect_type <> 410 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from Migrator::table().
				$path,
				$path . '/'
			)
		);
	}

	/**
	 * What WordPress would look up for this address, or null when no rule fits:
	 * the same steps as in WP::parse_request().
	 *
	 * @return array<string,string>|null
	 */
	private function match( string $request ): ?array {
		global $wp_rewrite;

		$rules = $wp_rewrite->wp_rewrite_rules();
		foreach ( is_array( $rules ) ? $rules : array() as $pattern => $query ) {
			if ( ! preg_match( "#^{$pattern}#", $request, $matches ) && ! preg_match( "#^{$pattern}#", urldecode( $request ), $matches ) ) {
				continue;
			}
			// With post names at the top level, this rule only applies when there is such a page.
			if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[(\d+)\]/', $query, $page ) && ! get_page_by_path( $matches[ (int) $page[1] ] ) ) {
				continue;
			}
			parse_str( \WP_MatchesMapRegex::apply( (string) preg_replace( '!^.+\?!', '', $query ), $matches ), $vars );

			return wp_resolve_numeric_slug_conflicts( array_filter( $vars, static fn( $value ): bool => '' !== $value ) );
		}

		return null;
	}

	/**
	 * Whether there is something to show for these query variables.
	 *
	 * @param array<string,mixed> $vars
	 */
	private function exists( array $vars ): bool {
		$types      = $this->query_vars( get_post_types( array( 'publicly_queryable' => true ), 'objects' ) );
		$taxonomies = $this->query_vars( get_taxonomies( array(), 'objects' ) );

		// Feeds, searches, sitemaps and the addresses that other plugins add.
		if ( array_diff_key( $vars, array_flip( self::CONTENT_VARS ), $types, $taxonomies ) || array_filter( $vars, 'is_array' ) ) {
			return true;
		}

		if ( isset( $vars['pagename'] ) ) {
			return is_post_publicly_viewable( get_page_by_path( $vars['pagename'] ) ?? 0 );
		}
		foreach ( array_intersect_key( $vars, $types ) as $var => $slug ) {
			return $this->post_exists( $slug, array( $types[ $var ] ), $vars );
		}
		if ( isset( $vars['attachment'] ) ) {
			return $this->post_exists( $vars['attachment'], array( 'attachment' ), array() );
		}
		if ( isset( $vars['name'] ) ) {
			$searched = isset( $vars['post_type'] ) ? array( $vars['post_type'] ) : array_filter( get_post_types( array( 'exclude_from_search' => false ) ), 'is_post_type_viewable' );

			return $this->post_exists( $vars['name'], array_values( $searched ), $vars );
		}

		foreach ( array_intersect_key( $vars, $taxonomies ) as $var => $slug ) {
			// "one+two" and "one,two" ask for several terms.
			if ( ! preg_match( '/[+, ]/', $slug ) && ! get_term_by( 'slug', wp_basename( $slug ), $taxonomies[ $var ] ) ) {
				return false;
			}
		}
		if ( isset( $vars['cat'] ) && ! preg_match( '/[^\d]/', $vars['cat'] ) && ! get_term( (int) $vars['cat'], 'category' ) instanceof \WP_Term ) {
			return false;
		}
		if ( isset( $vars['author_name'] ) && ! get_user_by( 'slug', sanitize_title_for_query( $vars['author_name'] ) ) ) {
			return false;
		}
		if ( isset( $vars['author'] ) && ! get_userdata( (int) $vars['author'] ) ) {
			return false;
		}
		if ( isset( $vars['year'] ) ) {
			return $this->any_post( array( 'post_type' => 'post' ) + $this->dates( $vars ) );
		}

		return true;
	}

	/**
	 * A published post with this slug. It may have another address by now: for a
	 * changed slug or date, and for a slug that exists elsewhere, WordPress sends
	 * visitors on by itself.
	 *
	 * @param string[]            $types
	 * @param array<string,mixed> $vars
	 */
	private function post_exists( string $slug, array $types, array $vars ): bool {
		if ( false !== strpos( $slug, '/' ) ) {
			return is_post_publicly_viewable( get_page_by_path( $slug, OBJECT, $types ) ?? 0 );
		}

		$slug = sanitize_title_for_query( $slug );
		$base = array( 'post_type' => $types );
		$date = $this->dates( $vars );

		return $this->any_post( $base + $date + array( 'name' => $slug ) )
			|| $this->any_post( $base + array( 'meta_key' => '_wp_old_slug', 'meta_value' => $slug ) ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Runs once per missing address, during a scan.
			|| ( $date && $this->any_post( $base + array( 'name' => $slug, 'meta_key' => '_wp_old_date' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- As above.
	}

	/**
	 * @param array<string,mixed> $args
	 */
	private function any_post( array $args ): bool {
		return (bool) get_posts(
			$args + array(
				'post_status'            => array( 'publish', 'inherit' ), // Attachments have the status "inherit".
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'orderby'                => 'none',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
	}

	/**
	 * @param array<string,mixed> $vars
	 * @return array<string,int>
	 */
	private function dates( array $vars ): array {
		return array_map( 'intval', array_intersect_key( $vars, array_flip( array( 'year', 'monthnum', 'day' ) ) ) );
	}

	/**
	 * @param array<string,\WP_Post_Type|\WP_Taxonomy> $objects
	 * @return array<string,string> Query variable => name of the content type or taxonomy.
	 */
	private function query_vars( array $objects ): array {
		$out = array();
		foreach ( $objects as $name => $object ) {
			if ( $object->query_var ) {
				$out[ (string) $object->query_var ] = (string) $name;
			}
		}

		return $out;
	}
}
