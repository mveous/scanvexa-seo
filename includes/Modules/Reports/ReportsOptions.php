<?php
/**
 * Option storage for the Reports module.
 *
 * @package Scvx\Modules\Reports
 */

namespace Scvx\Modules\Reports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReportsOptions {

	public const OPTION      = 'scvx_reports';
	public const LAST_OPTION = 'scvx_report_last';
	public const CRON_HOOK   = 'scvx_weekly_report';
	public const MAX_EMAILS  = 5;

	/**
	 * @return array{admin_bar:bool,widget:bool,email:bool,recipients:string[]}
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$recipients = isset( $saved['recipients'] ) && is_array( $saved['recipients'] )
			? self::clean_emails( $saved['recipients'] )
			: array();

		if ( ! $recipients ) {
			$admin = sanitize_email( (string) get_option( 'admin_email' ) );
			if ( is_email( $admin ) ) {
				$recipients = array( $admin );
			}
		}

		return array(
			'admin_bar'  => ! array_key_exists( 'admin_bar', $saved ) || ! empty( $saved['admin_bar'] ),
			'widget'     => ! array_key_exists( 'widget', $saved ) || ! empty( $saved['widget'] ),
			'email'      => ! empty( $saved['email'] ),
			'recipients' => $recipients,
		);
	}

	/**
	 * Sanitize and store posted settings (shared by the classic form and REST).
	 * Recipients may be free text or a list.
	 *
	 * @param array<string,mixed> $raw Unslashed input.
	 * @return array{values:array,invalid:int}
	 */
	public static function save( array $raw ): array {
		$list   = $raw['recipients'] ?? '';
		$text   = is_array( $list ) ? implode( "\n", array_map( 'strval', array_filter( $list, 'is_scalar' ) ) ) : ( is_string( $list ) ? $list : '' );
		$parsed = self::parse_emails( $text );

		update_option(
			self::OPTION,
			array(
				'admin_bar'  => ! empty( $raw['admin_bar'] ),
				'widget'     => ! empty( $raw['widget'] ),
				'email'      => ! empty( $raw['email'] ),
				'recipients' => $parsed['valid'],
			),
			false
		);

		return array(
			'values'  => self::get(),
			'invalid' => $parsed['invalid'],
		);
	}

	/**
	 * Validate and de-duplicate a list of addresses.
	 *
	 * @param array<int,mixed> $list Raw addresses.
	 * @return string[]
	 */
	public static function clean_emails( array $list ): array {
		$out = array();
		foreach ( $list as $item ) {
			$email = sanitize_email( trim( (string) $item ) );
			if ( '' !== $email && is_email( $email ) ) {
				$out[ strtolower( $email ) ] = $email;
			}
		}

		return array_slice( array_values( $out ), 0, self::MAX_EMAILS );
	}

	/**
	 * Split free text (commas, semicolons, spaces, new lines) into addresses.
	 *
	 * @return array{valid:string[],invalid:int}
	 */
	public static function parse_emails( string $text ): array {
		$parts = preg_split( '/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		$valid = self::clean_emails( $parts );

		return array(
			'valid'   => $valid,
			'invalid' => max( 0, count( array_unique( array_map( 'strtolower', $parts ) ) ) - count( $valid ) ),
		);
	}
}
