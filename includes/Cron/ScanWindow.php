<?php
/**
 * A daily time-of-day window evaluated in a given timezone (the WordPress
 * timezone in production). Handles overnight windows (start later than end)
 * and DST by doing all arithmetic on local wall-clock time.
 *
 * @package Scvx\Cron
 */

namespace Scvx\Cron;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ScanWindow {

	public function __construct(
		private int $start_minute,
		private int $end_minute,
		private \DateTimeZone $timezone
	) {}

	/**
	 * "HH:MM" -> minutes after midnight, or null if malformed.
	 */
	public static function parse_time( string $value ): ?int {
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( $value ), $m ) ) {
			return null;
		}

		return (int) $m[1] * 60 + (int) $m[2];
	}

	/**
	 * Equal start and end means "no restriction" (open all day).
	 */
	public function is_always_open(): bool {
		return $this->start_minute === $this->end_minute;
	}

	public function is_open( int $ts ): bool {
		if ( $this->is_always_open() ) {
			return true;
		}

		$local = ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( $this->timezone );
		$m     = (int) $local->format( 'G' ) * 60 + (int) $local->format( 'i' );

		if ( $this->start_minute < $this->end_minute ) {
			return $m >= $this->start_minute && $m < $this->end_minute;
		}

		return $m >= $this->start_minute || $m < $this->end_minute; // Overnight.
	}

	/**
	 * First instant at or after $ts when the window is open.
	 */
	public function next_open( int $ts ): int {
		return $this->is_open( $ts ) ? $ts : $this->next_boundary( $ts, $this->start_minute );
	}

	/**
	 * When the currently open window closes (null if closed now or always open).
	 */
	public function next_close( int $ts ): ?int {
		if ( $this->is_always_open() || ! $this->is_open( $ts ) ) {
			return null;
		}

		return $this->next_boundary( $ts, $this->end_minute );
	}

	/**
	 * Next local occurrence of a time of day strictly after $ts.
	 */
	private function next_boundary( int $ts, int $minute ): int {
		$local     = ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( $this->timezone );
		$candidate = $local->setTime( intdiv( $minute, 60 ), $minute % 60 );

		if ( $candidate->getTimestamp() <= $ts ) {
			$candidate = $local->modify( '+1 day' )->setTime( intdiv( $minute, 60 ), $minute % 60 );
		}

		return $candidate->getTimestamp();
	}
}
