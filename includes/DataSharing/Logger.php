<?php
/**
 * Log of outbound requests: when, to which endpoint, for what, and a
 * summary of which data types were sent and how large each was.
 *
 * What it can never contain, by construction: entries are rebuilt from a
 * whitelist of scalar fields, so request/response bodies, prompts, content,
 * API keys, tokens, URLs of pages, author names or user IDs have nowhere to
 * go even if a caller passes them. Endpoints are reduced to scheme, host and
 * path (no query string, credentials or fragment).
 *
 * @package Scvx\DataSharing
 */

namespace Scvx\DataSharing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Logger {

	public const OPTION      = 'scvx_data_sharing_log';
	public const MAX_ENTRIES = 200;
	public const MAX_AGE     = 30 * DAY_IN_SECONDS;

	/**
	 * Record one outbound request. No-op when logging is switched off.
	 *
	 * @param array<string,mixed> $entry Only whitelisted keys are kept; see sanitize().
	 */
	public static function record( array $entry ): void {
		if ( ! Policy::logging_enabled() ) {
			return;
		}

		$clean = self::sanitize( $entry );
		if ( null === $clean ) {
			return;
		}

		$log   = self::entries();
		$log[] = $clean;

		update_option( self::OPTION, self::prune( $log, time() ), false );
	}

	/**
	 * Convenience for the AI provider call sites.
	 *
	 * @param array{fields?:array<string,int>,omitted?:string[]}|null $payload Summary from PromptManager (no content).
	 * @param mixed                                                   $result  AIResponse|WP_Error|bool|array.
	 */
	public static function record_ai( string $destination, string $purpose, ?array $payload, $result, string $method = 'POST' ): void {
		$destinations = Inventory::destinations();
		$endpoint     = $destinations[ $destination ]['endpoint'] ?? '';

		$entry = array(
			'destination' => $destination,
			'endpoint'    => $endpoint,
			'method'      => $method,
			'purpose'     => $purpose,
			'trigger'     => function_exists( 'wp_doing_cron' ) && wp_doing_cron() ? 'scheduled' : 'admin_request',
			'outcome'     => ( is_wp_error( $result ) || false === $result ) ? 'error' : 'ok',
			'error_code'  => is_wp_error( $result ) ? (string) $result->get_error_code() : '',
			'sent'        => (array) ( $payload['fields'] ?? array() ),
			'omitted'     => (array) ( $payload['omitted'] ?? array() ),
		);

		self::record( $entry );
	}

	/**
	 * @param array<string,mixed> $entry
	 *
	 * @return array<string,mixed>|null Null if the destination is not in the inventory.
	 */
	public static function sanitize( array $entry ): ?array {
		$destinations = Inventory::destinations();
		$destination  = sanitize_key( (string) ( $entry['destination'] ?? '' ) );

		if ( ! isset( $destinations[ $destination ] ) ) {
			return null;
		}

		$types = array_merge( Inventory::data_type_ids(), array( Inventory::UNCLASSIFIED ) );
		$sent  = array();
		foreach ( (array) ( $entry['sent'] ?? array() ) as $type => $chars ) {
			if ( in_array( (string) $type, $types, true ) && is_numeric( $chars ) ) {
				$sent[ (string) $type ] = max( 0, min( 10000000, (int) $chars ) );
			}
		}

		$status = isset( $entry['status'] ) && is_numeric( $entry['status'] ) ? (int) $entry['status'] : null;

		return array(
			'time'        => (int) ( $entry['time'] ?? time() ),
			'destination' => $destination,
			'endpoint'    => self::clean_endpoint( (string) ( $entry['endpoint'] ?? '' ) ),
			'method'      => in_array( strtoupper( (string) ( $entry['method'] ?? '' ) ), array( 'GET', 'POST', 'PUT', 'DELETE' ), true ) ? strtoupper( (string) $entry['method'] ) : 'POST',
			'purpose'     => substr( sanitize_key( (string) ( $entry['purpose'] ?? '' ) ), 0, 40 ),
			'trigger'     => 'scheduled' === ( $entry['trigger'] ?? '' ) ? 'scheduled' : 'admin_request',
			'outcome'     => 'error' === ( $entry['outcome'] ?? '' ) ? 'error' : 'ok',
			'status'      => null !== $status && $status >= 100 && $status <= 599 ? $status : null,
			'error_code'  => substr( sanitize_key( (string) ( $entry['error_code'] ?? '' ) ), 0, 40 ),
			'sent'        => $sent,
			'omitted'     => array_values( array_intersect( Inventory::data_type_ids(), array_map( 'strval', (array) ( $entry['omitted'] ?? array() ) ) ) ),
		);
	}

	/**
	 * scheme://host/path only: no userinfo, query string or fragment (APIs such
	 * as Gemini accept the key in the query string).
	 */
	private static function clean_endpoint( string $url ): string {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
			return '';
		}

		$path = isset( $parts['path'] ) ? preg_replace( '#[^A-Za-z0-9/_\-.:]#', '', (string) $parts['path'] ) : '';

		return $parts['scheme'] . '://' . strtolower( (string) $parts['host'] ) . substr( (string) $path, 0, 120 );
	}

	/**
	 * Newest last. Drops entries past MAX_AGE and keeps the latest MAX_ENTRIES.
	 *
	 * @param array<int,array<string,mixed>> $log
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function prune( array $log, int $now ): array {
		$log = array_values( array_filter( $log, static fn( $e ) => isset( $e['time'] ) && ( $now - (int) $e['time'] ) <= self::MAX_AGE ) );

		return count( $log ) > self::MAX_ENTRIES ? array_slice( $log, -self::MAX_ENTRIES ) : $log;
	}

	/**
	 * @return array<int,array<string,mixed>> Oldest first.
	 */
	public static function entries(): array {
		$log = get_option( self::OPTION, array() );

		return is_array( $log ) ? array_values( $log ) : array();
	}

	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
