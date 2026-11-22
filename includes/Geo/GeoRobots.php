<?php
/**
 * Evaluates robots.txt rules for AI crawlers (RFC 9309 semantics: the most
 * specific user-agent group wins, then the longest matching path rule, with
 * Allow beating Disallow on a tie). Pure parsing, no I/O.
 *
 * This reports what robots.txt *says*. It cannot tell whether a given
 * crawler honours it, and it cannot see rules applied elsewhere (a CDN,
 * firewall or hosting-level bot blocking).
 *
 * @package Scvx\Geo
 */

namespace Scvx\Geo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeoRobots {

	/**
	 * Known AI user-agent tokens. "search" tokens fetch pages to answer or cite
	 * at query time; "training" tokens collect data for model training and are
	 * a legitimate thing to block, so they are informational and never lower
	 * the readiness score. Names follow the vendors' published documentation
	 * at the time of writing and should be reviewed periodically (filterable).
	 *
	 * @return array<int,array{token:string,label:string,type:string}>
	 */
	public static function crawlers(): array {
		$list = array(
			array(
				'token' => 'OAI-SearchBot',
				'label' => 'OpenAI search (OAI-SearchBot)',
				'type'  => 'search',
			),
			array(
				'token' => 'ChatGPT-User',
				'label' => 'ChatGPT user requests (ChatGPT-User)',
				'type'  => 'search',
			),
			array(
				'token' => 'PerplexityBot',
				'label' => 'Perplexity search (PerplexityBot)',
				'type'  => 'search',
			),
			array(
				'token' => 'Claude-SearchBot',
				'label' => 'Claude search (Claude-SearchBot)',
				'type'  => 'search',
			),
			array(
				'token' => 'Claude-User',
				'label' => 'Claude user requests (Claude-User)',
				'type'  => 'search',
			),
			array(
				'token' => 'GPTBot',
				'label' => 'OpenAI training (GPTBot)',
				'type'  => 'training',
			),
			array(
				'token' => 'ClaudeBot',
				'label' => 'Anthropic training (ClaudeBot)',
				'type'  => 'training',
			),
			array(
				'token' => 'Google-Extended',
				'label' => 'Google AI training/grounding control (Google-Extended)',
				'type'  => 'training',
			),
			array(
				'token' => 'Applebot-Extended',
				'label' => 'Apple AI training control (Applebot-Extended)',
				'type'  => 'training',
			),
			array(
				'token' => 'CCBot',
				'label' => 'Common Crawl (CCBot)',
				'type'  => 'training',
			),
		);

		/**
		 * Filters the AI crawler tokens checked against robots.txt.
		 *
		 * @param array<int,array{token:string,label:string,type:string}> $list type is 'search' or 'training'.
		 */
		return (array) apply_filters( 'scvx/geo_ai_crawlers', $list );
	}

	/**
	 * @param string|null $robots_txt Null when robots.txt could not be read.
	 * @param array<int,array{token:string,label:string,type:string}>|null $crawlers
	 *
	 * @return array<int,array{token:string,label:string,type:string,status:string,reason:string}> status: allowed|partial|blocked|unavailable
	 */
	public static function evaluate( ?string $robots_txt, ?array $crawlers = null ): array {
		$crawlers = $crawlers ?? self::crawlers();
		$groups   = null === $robots_txt ? array() : self::parse( $robots_txt );
		$results  = array();

		foreach ( $crawlers as $crawler ) {
			if ( null === $robots_txt ) {
				$results[] = $crawler + array(
					'status' => 'unavailable',
					'reason' => __( 'robots.txt could not be read, so this crawler could not be checked.', 'scanvexa-seo' ),
				);
				continue;
			}

			$results[] = $crawler + self::status_for( $crawler['token'], $groups );
		}

		return $results;
	}

	/**
	 * @return array<int,array{agents:string[],rules:array<int,array{allow:bool,path:string}>}>
	 */
	public static function parse( string $robots_txt ): array {
		$robots_txt = preg_replace( '/^\xEF\xBB\xBF/', '', $robots_txt );
		$groups     = array();
		$current    = null;
		$in_rules   = false;

		foreach ( preg_split( '/\r\n|\n|\r/', (string) $robots_txt ) as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $field, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$field                 = strtolower( $field );

			if ( 'user-agent' === $field ) {
				if ( null === $current || $in_rules ) {
					$groups[] = array(
						'agents' => array(),
						'rules'  => array(),
					);
					$current  = count( $groups ) - 1;
					$in_rules = false;
				}
				$groups[ $current ]['agents'][] = strtolower( $value );
			} elseif ( ( 'allow' === $field || 'disallow' === $field ) && null !== $current ) {
				$in_rules                      = true;
				$groups[ $current ]['rules'][] = array(
					'allow' => 'allow' === $field,
					'path'  => $value,
				);
			}
		}

		return $groups;
	}

	/**
	 * @param array<int,array{agents:string[],rules:array<int,array{allow:bool,path:string}>}> $groups
	 *
	 * @return array{status:string,reason:string}
	 */
	private static function status_for( string $token, array $groups ): array {
		$rules    = array();
		$matched  = false;
		$specific = strtolower( $token );

		foreach ( $groups as $group ) {
			if ( in_array( $specific, $group['agents'], true ) ) {
				$matched = true;
				$rules   = array_merge( $rules, $group['rules'] );
			}
		}

		$via = sprintf( /* translators: %s: crawler token */ __( 'a group naming %s', 'scanvexa-seo' ), $token );

		if ( ! $matched ) {
			foreach ( $groups as $group ) {
				if ( in_array( '*', $group['agents'], true ) ) {
					$matched = true;
					$rules   = array_merge( $rules, $group['rules'] );
				}
			}
			$via = __( 'the "*" group', 'scanvexa-seo' );
		}

		if ( ! $matched ) {
			return array(
				'status' => 'allowed',
				'reason' => __( 'No rule applies, so crawling is not restricted by robots.txt.', 'scanvexa-seo' ),
			);
		}

		$active = array_values( array_filter( $rules, static fn( $r ) => '' !== $r['path'] ) );
		$root   = self::decide( $active, '/' );

		if ( false === $root['allow'] ) {
			$allow_paths = array_filter( $active, static fn( $r ) => $r['allow'] );

			if ( ! empty( $allow_paths ) ) {
				return array(
					'status' => 'partial',
					/* translators: %s: where the rule comes from */
					'reason' => sprintf( __( 'The site root is disallowed by %s, but some paths are explicitly allowed.', 'scanvexa-seo' ), $via ),
				);
			}

			return array(
				'status' => 'blocked',
				/* translators: %s: where the rule comes from */
				'reason' => sprintf( __( 'The whole site is disallowed by %s.', 'scanvexa-seo' ), $via ),
			);
		}

		// A Disallow only restricts something if no longer/equal Allow rule overrides it.
		$restricts = array_filter(
			$active,
			static fn( $r ) => ! $r['allow'] && false === self::decide( $active, '/' . ltrim( str_replace( '*', 'x', rtrim( $r['path'], '$' ) ), '/' ) )['allow']
		);
		if ( ! empty( $restricts ) ) {
			return array(
				'status' => 'partial',
				/* translators: %s: where the rule comes from */
				'reason' => sprintf( __( 'Some paths are disallowed by %s; the rest is crawlable.', 'scanvexa-seo' ), $via ),
			);
		}

		return array(
			'status' => 'allowed',
			'reason' => __( 'Crawling is explicitly allowed.', 'scanvexa-seo' ),
		);
	}

	/**
	 * Longest matching rule wins; Allow wins a tie; no match = allowed.
	 *
	 * @param array<int,array{allow:bool,path:string}> $rules
	 *
	 * @return array{allow:bool}
	 */
	private static function decide( array $rules, string $path ): array {
		$best_len   = -1;
		$best_allow = true;

		foreach ( $rules as $rule ) {
			if ( ! self::matches( $rule['path'], $path ) ) {
				continue;
			}
			$len = strlen( $rule['path'] );
			if ( $len > $best_len || ( $len === $best_len && $rule['allow'] ) ) {
				$best_len   = $len;
				$best_allow = $rule['allow'];
			}
		}

		return array( 'allow' => $best_allow );
	}

	/**
	 * robots.txt path pattern: prefix match with "*" wildcard and "$" end anchor.
	 */
	private static function matches( string $pattern, string $path ): bool {
		$regex = '';
		foreach ( preg_split( '/(\*|\$$)/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
			if ( '*' === $part ) {
				$regex .= '.*';
			} elseif ( '$' === $part ) {
				$regex .= '$';
			} else {
				$regex .= preg_quote( $part, '#' );
			}
		}

		return 1 === preg_match( '#^' . $regex . '#', $path );
	}

	/**
	 * Roll the per-crawler results up into one site-level readiness check.
	 * Only retrieval ("search") crawlers affect the status; blocked training
	 * crawlers are reported but treated as a legitimate choice.
	 *
	 * @param array<int,array{token:string,label:string,type:string,status:string,reason:string}> $results
	 *
	 * @return array{status:string,message:string,fix:string}
	 */
	public static function summarize( array $results ): array {
		$search = array_values( array_filter( $results, static fn( $r ) => 'search' === $r['type'] ) );

		if ( empty( $search ) || count( array_filter( $search, static fn( $r ) => 'unavailable' === $r['status'] ) ) === count( $search ) ) {
			return array(
				'status'  => 'unavailable',
				'message' => __( 'robots.txt could not be read, so AI crawler rules were not checked.', 'scanvexa-seo' ),
				'fix'     => __( 'Make sure robots.txt is readable by WordPress, or review it manually.', 'scanvexa-seo' ),
			);
		}

		$blocked = array_column( array_filter( $search, static fn( $r ) => 'blocked' === $r['status'] ), 'token' );
		$partial = array_column( array_filter( $search, static fn( $r ) => 'partial' === $r['status'] ), 'token' );

		if ( ! empty( $blocked ) ) {
			return array(
				'status'  => 'fail',
				/* translators: %s: comma-separated crawler names */
				'message' => sprintf( __( 'robots.txt blocks AI search/answer crawlers from the whole site: %s.', 'scanvexa-seo' ), implode( ', ', $blocked ) ),
				'fix'     => __( 'If you want AI assistants to be able to read and cite your pages, remove the Disallow rule for these crawlers. Blocking them is a valid choice if you prefer not to be included.', 'scanvexa-seo' ),
			);
		}

		if ( ! empty( $partial ) ) {
			return array(
				'status'  => 'warn',
				/* translators: %s: comma-separated crawler names */
				'message' => sprintf( __( 'robots.txt restricts some paths for AI search/answer crawlers: %s.', 'scanvexa-seo' ), implode( ', ', $partial ) ),
				'fix'     => __( 'Check that the disallowed paths are intentional and that your important content is not among them.', 'scanvexa-seo' ),
			);
		}

		return array(
			'status'  => 'pass',
			'message' => __( 'robots.txt does not block the AI search/answer crawlers checked.', 'scanvexa-seo' ),
			'fix'     => '',
		);
	}
}
