<?php
/**
 * Decides whether a link works.
 *
 * Internal links are resolved against the local database and file system,
 * with no HTTP request. External links use a short HEAD request (falling back
 * to a one-byte ranged GET) through the SSRF-safe WordPress HTTP functions.
 * Only the URL being checked is sent; no site, user or post data.
 *
 * @package Scvx\Modules\LinkHealth
 */

namespace Scvx\Modules\LinkHealth;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkChecker {

	public const FAILS_BEFORE_BROKEN = 2;
	private const CACHE_TTL          = 6 * HOUR_IN_SECONDS;

	/** @var array<string,float> Last request time per host (this run only). */
	private array $host_clock = array();

	/**
	 * Check one stored link and save the outcome.
	 *
	 * @param array<string,mixed> $row Row from the links table.
	 * @param string[]            $excluded Excluded domains.
	 */
	public function check_row( array $row, array $excluded = array() ): void {
		$url = (string) $row['url'];

		if ( ! empty( $row['is_internal'] ) ) {
			$result = self::check_internal( $url );
		} elseif ( self::is_excluded( $url, $excluded ) ) {
			LinkStore::update( (int) $row['id'], array( 'status' => 'ignored', 'last_checked' => current_time( 'mysql', true ) ) );
			return;
		} else {
			$result = $this->check_external( $url );
		}

		$fail_count = (int) $row['fail_count'];
		$fields     = array(
			'status_code'  => $result['code'],
			'final_url'    => $result['final'] ? mb_substr( $result['final'], 0, 2000 ) : null,
			'last_checked' => current_time( 'mysql', true ),
		);

		if ( $result['fail'] ) {
			++$fail_count;
			$fields['fail_count'] = $fail_count;
			// A link is only reported after consecutive failures.
			if ( $fail_count >= self::FAILS_BEFORE_BROKEN ) {
				$fields['status'] = $result['status'];
			} elseif ( 'unchecked' === $row['status'] ) {
				$fields['status'] = 'unchecked';
			}
		} else {
			$fields['fail_count'] = 0;
			$fields['status']     = $result['status'];
		}

		LinkStore::update( (int) $row['id'], $fields );
	}

	/**
	 * @return array{status:string,code:int,final:string,fail:bool}
	 */
	public static function check_internal( string $url ): array {
		$bad = array( 'status' => 'broken', 'code' => 404, 'final' => '', 'fail' => true );
		$ok  = array( 'status' => 'ok', 'code' => 200, 'final' => '', 'fail' => false );

		$parts = wp_parse_url( $url );
		$path  = isset( $parts['path'] ) ? rawurldecode( (string) $parts['path'] ) : '/';
		$query = (string) ( $parts['query'] ?? '' );

		// Site root and the usual built-in endpoints.
		$home_path = trailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		$relative  = '/' . ltrim( substr( $path, strlen( rtrim( $home_path, '/' ) ) ), '/' );
		if ( '/' === $relative && '' === $query ) {
			return $ok;
		}
		if ( preg_match( '#^/(wp-login\.php|wp-admin(/.*)?|feed(/.*)?|robots\.txt|llms(-full)?\.txt|sitemap.*\.xml|wp-sitemap.*\.xml)$#i', $relative ) ) {
			return $ok;
		}

		// ?p=ID, ?page_id=ID, ?cat=ID ... style links.
		if ( '' !== $query ) {
			parse_str( $query, $q );
			foreach ( array( 'p', 'page_id', 'attachment_id' ) as $key ) {
				if ( ! empty( $q[ $key ] ) ) {
					return self::post_result( absint( $q[ $key ] ), $ok, $bad );
				}
			}
			if ( '/' === $relative ) {
				return $ok; // ?s=, ?cat=, ?paged= and similar archive requests.
			}
		}

		$id = url_to_postid( $url );
		if ( $id ) {
			return self::post_result( $id, $ok, $bad );
		}

		// Uploads and other real files.
		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['baseurl'] ) && 0 === strpos( $url, $uploads['baseurl'] ) ) {
			$file = $uploads['basedir'] . rawurldecode( substr( strtok( $url, '?' ), strlen( $uploads['baseurl'] ) ) );
			return self::inside( $file, $uploads['basedir'] ) && is_file( $file ) ? $ok : $bad;
		}
		$file = wp_normalize_path( untrailingslashit( ABSPATH ) . $relative );
		if ( '/' !== substr( $relative, -1 ) && is_file( $file ) && self::inside( $file, ABSPATH ) ) {
			return $ok;
		}
		if ( $attachment = attachment_url_to_postid( $url ) ) {
			return self::post_result( (int) $attachment, $ok, $bad );
		}

		// Taxonomy archives and authors.
		$slug = sanitize_title( basename( untrailingslashit( $relative ) ) );
		if ( '' !== $slug ) {
			foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( $term && ! is_wp_error( $term ) ) {
					$link = get_term_link( $term );
					if ( ! is_wp_error( $link ) && untrailingslashit( strtok( $link, '?' ) ) === untrailingslashit( strtok( $url, '?' ) ) ) {
						return $ok;
					}
				}
			}
			$author = get_user_by( 'slug', $slug );
			if ( $author && untrailingslashit( get_author_posts_url( $author->ID ) ) === untrailingslashit( strtok( $url, '?' ) ) ) {
				return $ok;
			}
		}

		/**
		 * Lets other code vouch for internal URLs this checker cannot resolve
		 * (custom routes, virtual pages). Return true to treat the URL as working.
		 */
		if ( apply_filters( 'scvx/link_health_internal_known', false, $url ) ) {
			return $ok;
		}

		return $bad;
	}

	/**
	 * @param array{status:string,code:int,final:string,fail:bool} $ok
	 * @param array{status:string,code:int,final:string,fail:bool} $bad
	 * @return array{status:string,code:int,final:string,fail:bool}
	 */
	private static function post_result( int $id, array $ok, array $bad ): array {
		$post = get_post( $id );
		if ( ! $post ) {
			return $bad;
		}
		if ( 'attachment' === $post->post_type || in_array( $post->post_status, array( 'publish', 'inherit', 'private' ), true ) ) {
			return $ok;
		}

		return $bad;
	}

	private static function inside( string $file, string $base ): bool {
		$real = realpath( $file );
		$root = realpath( $base );

		return false !== $real && false !== $root && 0 === strpos( wp_normalize_path( $real ), wp_normalize_path( $root ) );
	}

	/**
	 * @param string[] $excluded
	 */
	public static function is_excluded( string $url, array $excluded ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		foreach ( $excluded as $domain ) {
			$domain = strtolower( trim( $domain ) );
			if ( '' !== $domain && ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * SSRF guard in addition to wp_safe_remote_*: only http(s) on normal ports,
	 * and every resolved address must be public (the site's own host is allowed).
	 */
	public static function is_safe_target( string $url ): bool {
		$p = wp_parse_url( $url );
		if ( ! $p || empty( $p['host'] ) || ! in_array( strtolower( (string) ( $p['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( isset( $p['user'] ) || isset( $p['pass'] ) ) {
			return false;
		}

		$host = strtolower( (string) $p['host'] );
		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( $host === $home ) {
			return true; // Explicit rule: the site itself.
		}

		if ( isset( $p['port'] ) && ! in_array( (int) $p['port'], array( 80, 443, 8080, 8443 ), true ) ) {
			return false;
		}

		$ips = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : (array) gethostbynamel( $host );
		if ( ! $ips ) {
			return false;
		}
		foreach ( $ips as $ip ) {
			if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return array{status:string,code:int,final:string,fail:bool}
	 */
	public function check_external( string $url ): array {
		$key    = 'scvx_lh_' . md5( $url );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['status'] ) ) {
			return $cached;
		}

		if ( ! self::is_safe_target( $url ) ) {
			return array( 'status' => 'broken', 'code' => 0, 'final' => '', 'fail' => true );
		}

		$this->be_polite( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		$args = array(
			'timeout'     => 8,
			'redirection' => 3,
			'user-agent'  => 'ScanvexaSEO-LinkChecker/1.0 (+' . home_url( '/' ) . ')',
			'headers'     => array( 'Accept' => '*/*' ),
		);

		$response = wp_safe_remote_head( $url, $args );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		// Some servers refuse HEAD; retry with a one-byte ranged GET.
		if ( ! is_wp_error( $response ) && ( in_array( $code, array( 400, 403, 405 ), true ) || $code >= 500 ) ) {
			$args['headers']['Range'] = 'bytes=0-0';
			$response                 = wp_safe_remote_get( $url, $args );
			$code                     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		}

		if ( is_wp_error( $response ) ) {
			$timeout = false !== stripos( $response->get_error_message(), 'timed out' ) || false !== stripos( $response->get_error_message(), 'timeout' );
			// Do not cache transport errors; they are often temporary.
			return array( 'status' => $timeout ? 'timeout' : 'broken', 'code' => 0, 'final' => '', 'fail' => true );
		}

		$final = '';
		$http  = $response['http_response'] ?? null;
		if ( is_object( $http ) && method_exists( $http, 'get_response_object' ) ) {
			$final = (string) ( $http->get_response_object()->url ?? '' );
		}

		if ( $code >= 200 && $code < 300 ) {
			$moved  = '' !== $final && untrailingslashit( $final ) !== untrailingslashit( $url );
			$result = array( 'status' => $moved ? 'redirect' : 'ok', 'code' => $code, 'final' => $moved ? $final : '', 'fail' => false );
		} elseif ( in_array( $code, array( 401, 403, 429 ), true ) ) {
			// The server answered but blocks automated checks: not a dead link.
			$result = array( 'status' => 'ok', 'code' => $code, 'final' => '', 'fail' => false );
		} elseif ( $code >= 300 && $code < 400 ) {
			$result = array( 'status' => 'redirect', 'code' => $code, 'final' => (string) wp_remote_retrieve_header( $response, 'location' ), 'fail' => false );
		} else {
			$result = array( 'status' => 'broken', 'code' => $code, 'final' => '', 'fail' => true );
		}

		if ( ! $result['fail'] ) {
			set_transient( $key, $result, self::CACHE_TTL );
		}

		return $result;
	}

	/**
	 * Wait so the same host is not hit more than about once a second.
	 */
	private function be_polite( string $host ): void {
		$host = strtolower( $host );
		$now  = microtime( true );
		if ( isset( $this->host_clock[ $host ] ) ) {
			$wait = 1.0 - ( $now - $this->host_clock[ $host ] );
			if ( $wait > 0 ) {
				usleep( (int) ( $wait * 1000000 ) );
			}
		}
		$this->host_clock[ $host ] = microtime( true );
	}
}
