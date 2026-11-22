<?php
/**
 * The admin's opt-outs: data types that must never be included in requests
 * to AI providers. Read straight from the existing scvx_settings option.
 *
 * @package Scvx\DataSharing
 */

namespace Scvx\DataSharing;

use Scvx\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Policy {

	/**
	 * @return string[] Data type ids the admin has opted out of.
	 */
	public static function excluded_types(): array {
		$stored  = get_option( Settings::OPTION, array() );
		$privacy = is_array( $stored ) && isset( $stored['privacy'] ) && is_array( $stored['privacy'] ) ? $stored['privacy'] : array();
		$list    = isset( $privacy['ai_exclude'] ) ? (array) $privacy['ai_exclude'] : array();

		return array_values( array_intersect( Inventory::data_type_ids(), array_map( 'strval', $list ) ) );
	}

	public static function is_excluded( string $type_id ): bool {
		return in_array( $type_id, self::excluded_types(), true );
	}

	/**
	 * Is the prompt-context field (e.g. "author") allowed to be sent?
	 * Fields that belong to no data type are not sent through the field-based
	 * prompt builders at all, so they are treated as allowed here.
	 */
	public static function field_allowed( string $field ): bool {
		$type = Inventory::field_map()[ $field ] ?? null;

		return null === $type || ! self::is_excluded( $type );
	}

	public static function logging_enabled(): bool {
		$stored  = get_option( Settings::OPTION, array() );
		$privacy = is_array( $stored ) && isset( $stored['privacy'] ) && is_array( $stored['privacy'] ) ? $stored['privacy'] : array();

		return ! array_key_exists( 'log_enabled', $privacy ) || ! empty( $privacy['log_enabled'] );
	}
}
