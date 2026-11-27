<?php
/**
 * Storage, defaults, sanitizing, validation and opening-hours maths for the
 * Local SEO module.
 *
 * @package Scvx\Modules\LocalSeo
 */

namespace Scvx\Modules\LocalSeo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocalSeoOptions {

	public const OPTION        = 'scvx_local_seo';
	public const MAX_LOCATIONS = 10;
	public const RANGE_SLOTS   = 3;

	/** @var array<string,string> Weekday key => schema.org day name. */
	public const DAYS = array(
		'mon' => 'Monday',
		'tue' => 'Tuesday',
		'wed' => 'Wednesday',
		'thu' => 'Thursday',
		'fri' => 'Friday',
		'sat' => 'Saturday',
		'sun' => 'Sunday',
	);

	/**
	 * @return array<string,string> schema.org type => label.
	 */
	public static function types(): array {
		return array(
			'LocalBusiness'            => __( 'General local business', 'scanvexa-seo' ),
			'Restaurant'               => __( 'Restaurant', 'scanvexa-seo' ),
			'CafeOrCoffeeShop'         => __( 'Cafe or coffee shop', 'scanvexa-seo' ),
			'BarOrPub'                 => __( 'Bar or pub', 'scanvexa-seo' ),
			'Bakery'                   => __( 'Bakery', 'scanvexa-seo' ),
			'Store'                    => __( 'Store', 'scanvexa-seo' ),
			'ClothingStore'            => __( 'Clothing store', 'scanvexa-seo' ),
			'GroceryStore'             => __( 'Grocery store', 'scanvexa-seo' ),
			'Dentist'                  => __( 'Dentist', 'scanvexa-seo' ),
			'Physician'                => __( 'Doctor or clinic', 'scanvexa-seo' ),
			'MedicalBusiness'          => __( 'Medical business', 'scanvexa-seo' ),
			'HealthAndBeautyBusiness'  => __( 'Health and beauty business', 'scanvexa-seo' ),
			'BeautySalon'              => __( 'Beauty salon', 'scanvexa-seo' ),
			'HairSalon'                => __( 'Hair salon', 'scanvexa-seo' ),
			'DaySpa'                   => __( 'Day spa', 'scanvexa-seo' ),
			'ExerciseGym'              => __( 'Gym', 'scanvexa-seo' ),
			'LegalService'             => __( 'Legal service', 'scanvexa-seo' ),
			'Attorney'                 => __( 'Attorney', 'scanvexa-seo' ),
			'AccountingService'        => __( 'Accounting service', 'scanvexa-seo' ),
			'ProfessionalService'      => __( 'Professional service', 'scanvexa-seo' ),
			'RealEstateAgent'          => __( 'Real estate agent', 'scanvexa-seo' ),
			'AutomotiveBusiness'       => __( 'Automotive business', 'scanvexa-seo' ),
			'AutoRepair'               => __( 'Auto repair', 'scanvexa-seo' ),
			'HomeAndConstructionBusiness' => __( 'Home and construction business', 'scanvexa-seo' ),
			'Plumber'                  => __( 'Plumber', 'scanvexa-seo' ),
			'Electrician'              => __( 'Electrician', 'scanvexa-seo' ),
			'LodgingBusiness'          => __( 'Hotel or lodging', 'scanvexa-seo' ),
			'FinancialService'         => __( 'Financial service', 'scanvexa-seo' ),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		$hours = array();
		foreach ( array_keys( self::DAYS ) as $day ) {
			$hours[ $day ] = array(
				'mode'   => 'closed',
				'ranges' => array(),
			);
		}

		return array(
			'name'          => '',
			'type'          => 'LocalBusiness',
			'description'   => '',
			'logo_id'       => 0,
			'logo'          => '',
			'street'        => '',
			'city'          => '',
			'region'        => '',
			'postal'        => '',
			'country'       => '',
			'lat'           => '',
			'lng'           => '',
			'phone'         => '',
			'email'         => '',
			'price_range'   => '',
			'hours'         => $hours,
			'special'       => array(),
			'social'        => array(),
			'areas'         => array(),
			'location_page' => 0,
			'multi_enabled' => false,
			'locations'     => array(),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array_merge( self::defaults(), $stored );
		// Always run through the sanitizer so a hand-edited option cannot emit junk.
		return self::sanitize( $out );
	}

	/**
	 * Sanitize a raw (already unslashed) settings array.
	 *
	 * @param array<string,mixed> $raw
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $raw ): array {
		$d   = self::defaults();
		$out = $d;

		$out['name']        = self::text( $raw['name'] ?? '' );
		$out['type']        = array_key_exists( (string) ( $raw['type'] ?? '' ), self::types() ) ? (string) $raw['type'] : 'LocalBusiness';
		$out['description'] = sanitize_textarea_field( (string) ( $raw['description'] ?? '' ) );
		$out['logo_id']     = absint( $raw['logo_id'] ?? 0 );
		$out['logo']        = self::url( $raw['logo'] ?? '' );
		$out['street']      = self::text( $raw['street'] ?? '' );
		$out['city']        = self::text( $raw['city'] ?? '' );
		$out['region']      = self::text( $raw['region'] ?? '' );
		$out['postal']      = self::text( $raw['postal'] ?? '' );
		$out['country']     = self::text( $raw['country'] ?? '' );
		$out['lat']         = self::coord( $raw['lat'] ?? '', 90 );
		$out['lng']         = self::coord( $raw['lng'] ?? '', 180 );
		// A single coordinate is useless; keep both or neither.
		if ( '' === $out['lat'] || '' === $out['lng'] ) {
			$out['lat'] = '';
			$out['lng'] = '';
		}
		$out['phone']       = self::phone( $raw['phone'] ?? '' );
		$sanitized_email    = sanitize_email( (string) ( $raw['email'] ?? '' ) );
		$out['email']       = is_email( $sanitized_email ) ? $sanitized_email : '';
		$out['price_range'] = self::text( $raw['price_range'] ?? '' );

		$out['hours']   = self::sanitize_hours( $raw['hours'] ?? array() );
		$out['special'] = self::sanitize_special( $raw['special'] ?? array() );
		$out['social']  = self::lines( $raw['social'] ?? array(), true );
		$out['areas']   = self::lines( $raw['areas'] ?? array(), false );

		$out['location_page'] = absint( $raw['location_page'] ?? 0 );
		$out['multi_enabled'] = ! empty( $raw['multi_enabled'] );

		$locations = array();
		if ( is_array( $raw['locations'] ?? null ) ) {
			foreach ( $raw['locations'] as $loc ) {
				if ( ! is_array( $loc ) || count( $locations ) >= self::MAX_LOCATIONS ) {
					continue;
				}
				$item = array(
					'name'   => self::text( $loc['name'] ?? '' ),
					'street' => self::text( $loc['street'] ?? '' ),
					'city'   => self::text( $loc['city'] ?? '' ),
					'region' => self::text( $loc['region'] ?? '' ),
					'postal' => self::text( $loc['postal'] ?? '' ),
					'country' => self::text( $loc['country'] ?? '' ),
					'lat'    => self::coord( $loc['lat'] ?? '', 90 ),
					'lng'    => self::coord( $loc['lng'] ?? '', 180 ),
					'phone'  => self::phone( $loc['phone'] ?? '' ),
					'url'    => self::url( $loc['url'] ?? '' ),
				);
				if ( '' === $item['lat'] || '' === $item['lng'] ) {
					$item['lat'] = '';
					$item['lng'] = '';
				}
				// Skip completely empty rows.
				if ( '' === implode( '', array_map( 'strval', $item ) ) ) {
					continue;
				}
				$locations[] = $item;
			}
		}
		$out['locations'] = $locations;

		return $out;
	}

	/**
	 * Sanitize and store posted settings. Shared by the classic form handler
	 * and the REST controller so they can never diverge.
	 *
	 * @param array<string,mixed> $raw Unslashed input.
	 * @return array{values:array<string,mixed>,message:string}
	 */
	public static function save( array $raw ): array {
		$clean = self::sanitize( $raw );

		// Tell the user when entered coordinates were rejected.
		$message = '';
		$lat_in  = isset( $raw['lat'] ) && is_scalar( $raw['lat'] ) ? trim( (string) $raw['lat'] ) : '';
		$lng_in  = isset( $raw['lng'] ) && is_scalar( $raw['lng'] ) ? trim( (string) $raw['lng'] ) : '';
		if ( ( '' !== $lat_in || '' !== $lng_in ) && ( '' === $clean['lat'] || '' === $clean['lng'] ) ) {
			$message = __( 'Saved, but the coordinates were not valid and were left out. Latitude must be between -90 and 90, longitude between -180 and 180, and both are required.', 'scanvexa-seo' );
		}

		update_option( self::OPTION, $clean, false );

		return array(
			'values'  => $clean,
			'message' => $message,
		);
	}

	private static function text( $value ): string {
		return trim( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ) );
	}

	private static function url( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		return $url;
	}

	private static function phone( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		return trim( preg_replace( '/[^0-9+\-\s().]/', '', $value ) ?? '' );
	}

	/**
	 * Return a normalized decimal string or '' when invalid / out of range.
	 */
	private static function coord( $value, int $limit ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value || ! preg_match( '/^-?\d{1,3}(\.\d+)?$/', $value ) ) {
			return '';
		}
		$num = (float) $value;
		if ( $num < -$limit || $num > $limit ) {
			return '';
		}
		return rtrim( rtrim( number_format( $num, 7, '.', '' ), '0' ), '.' );
	}

	private static function time( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
	}

	/**
	 * Accepts an array or a newline-separated string.
	 *
	 * @return array<int,string>
	 */
	private static function lines( $value, bool $urls ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\r\n|\r|\n/', $value ) ?: array();
		}
		$out = array();
		foreach ( (array) $value as $line ) {
			$line = $urls ? self::url( $line ) : self::text( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 30 );
	}

	/**
	 * @param mixed $raw
	 * @return array<string,array{mode:string,ranges:array<int,array{0:string,1:string}>}>
	 */
	private static function sanitize_hours( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( array_keys( self::DAYS ) as $day ) {
			$row    = is_array( $raw[ $day ] ?? null ) ? $raw[ $day ] : array();
			$mode   = in_array( $row['mode'] ?? '', array( 'open', 'closed', '24h' ), true ) ? $row['mode'] : 'closed';
			$ranges = array();
			if ( 'open' === $mode && is_array( $row['ranges'] ?? null ) ) {
				foreach ( $row['ranges'] as $range ) {
					if ( ! is_array( $range ) ) {
						continue;
					}
					$from = self::time( $range['open'] ?? ( $range[0] ?? '' ) );
					$to   = self::time( $range['close'] ?? ( $range[1] ?? '' ) );
					if ( '' !== $from && '' !== $to && $from !== $to && count( $ranges ) < self::RANGE_SLOTS ) {
						$ranges[] = array( $from, $to );
					}
				}
				if ( empty( $ranges ) ) {
					$mode = 'closed';
				}
			}
			$out[ $day ] = array(
				'mode'   => $mode,
				'ranges' => $ranges,
			);
		}
		return $out;
	}

	/**
	 * @param mixed $raw
	 * @return array<int,array{date:string,label:string,mode:string,open:string,close:string}>
	 */
	private static function sanitize_special( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			if ( ! is_array( $row ) || count( $out ) >= 40 ) {
				continue;
			}
			$date = is_scalar( $row['date'] ?? '' ) ? trim( (string) $row['date'] ) : '';
			$dt   = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $date ) {
				continue;
			}
			$mode  = 'open' === ( $row['mode'] ?? '' ) ? 'open' : 'closed';
			$open  = self::time( $row['open'] ?? '' );
			$close = self::time( $row['close'] ?? '' );
			if ( 'open' === $mode && ( '' === $open || '' === $close || $open === $close ) ) {
				$mode = 'closed';
			}
			$out[] = array(
				'date'  => $date,
				'label' => self::text( $row['label'] ?? '' ),
				'mode'  => $mode,
				'open'  => 'open' === $mode ? $open : '',
				'close' => 'open' === $mode ? $close : '',
			);
		}
		usort( $out, static fn( $a, $b ) => strcmp( $a['date'], $b['date'] ) );
		return $out;
	}

	/* ---------------------------------------------------------------- helpers */

	/**
	 * @param array<string,mixed> $o
	 */
	public static function has_address( array $o ): bool {
		return '' !== $o['street'] || '' !== $o['city'] || '' !== $o['region'] || '' !== $o['postal'] || '' !== $o['country'];
	}

	/**
	 * @param array<string,mixed> $o
	 */
	public static function has_hours( array $o ): bool {
		foreach ( $o['hours'] as $day ) {
			if ( 'closed' !== $day['mode'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One-line address.
	 *
	 * @param array<string,mixed> $o
	 */
	public static function address_line( array $o ): string {
		$city_line = trim( implode( ' ', array_filter( array( $o['region'] ?? '', $o['postal'] ?? '' ) ) ) );
		$parts     = array_filter( array( $o['street'] ?? '', $o['city'] ?? '', $city_line, $o['country'] ?? '' ), static fn( $v ) => '' !== $v );
		return implode( ', ', $parts );
	}

	/**
	 * Plain outbound link to a map: coordinates first, address as a fallback.
	 *
	 * @param array<string,mixed> $o
	 */
	public static function map_url( array $o ): string {
		if ( '' !== ( $o['lat'] ?? '' ) && '' !== ( $o['lng'] ?? '' ) ) {
			$query = $o['lat'] . ',' . $o['lng'];
		} else {
			$query = self::address_line( $o );
		}
		if ( '' === $query ) {
			return '';
		}
		return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $query );
	}

	/**
	 * What is missing for good local SEO.
	 *
	 * @param array<string,mixed> $o
	 * @return array<int,array{ok:bool,label:string,message:string}>
	 */
	public static function checks( array $o ): array {
		$addr_missing = array();
		foreach ( array(
			'street'  => __( 'street', 'scanvexa-seo' ),
			'city'    => __( 'city', 'scanvexa-seo' ),
			'postal'  => __( 'postal code', 'scanvexa-seo' ),
			'country' => __( 'country', 'scanvexa-seo' ),
		) as $key => $label ) {
			if ( '' === $o[ $key ] ) {
				$addr_missing[] = $label;
			}
		}

		return array(
			array(
				'ok'      => '' !== $o['name'],
				'label'   => __( 'Business name', 'scanvexa-seo' ),
				'message' => '' !== $o['name'] ? __( 'Set.', 'scanvexa-seo' ) : __( 'Add your business name exactly as customers know it. Nothing is added to your pages until a name is set.', 'scanvexa-seo' ),
			),
			array(
				'ok'      => empty( $addr_missing ),
				'label'   => __( 'Address', 'scanvexa-seo' ),
				'message' => empty( $addr_missing )
					? __( 'Complete.', 'scanvexa-seo' )
					/* translators: %s: list of missing address parts */
					: sprintf( __( 'Address is incomplete. Missing: %s.', 'scanvexa-seo' ), implode( ', ', $addr_missing ) ),
			),
			array(
				'ok'      => '' !== $o['phone'],
				'label'   => __( 'Phone number', 'scanvexa-seo' ),
				'message' => '' !== $o['phone'] ? __( 'Set.', 'scanvexa-seo' ) : __( 'Add a phone number so searchers can call you from the results.', 'scanvexa-seo' ),
			),
			array(
				'ok'      => self::has_hours( $o ),
				'label'   => __( 'Opening hours', 'scanvexa-seo' ),
				'message' => self::has_hours( $o ) ? __( 'Set.', 'scanvexa-seo' ) : __( 'No opening hours entered. Mark the days you are open, or leave them closed if that is true.', 'scanvexa-seo' ),
			),
			array(
				'ok'      => '' !== $o['lat'] && '' !== $o['lng'],
				'label'   => __( 'Map coordinates', 'scanvexa-seo' ),
				'message' => '' !== $o['lat'] ? __( 'Set.', 'scanvexa-seo' ) : __( 'Add latitude and longitude so search engines can place you precisely.', 'scanvexa-seo' ),
			),
			array(
				'ok'      => '' !== $o['logo'],
				'label'   => __( 'Logo or photo', 'scanvexa-seo' ),
				'message' => '' !== $o['logo'] ? __( 'Set.', 'scanvexa-seo' ) : __( 'Choose a logo or storefront photo to use in search listings.', 'scanvexa-seo' ),
			),
		);
	}

	/* ------------------------------------------------------------ open now */

	/**
	 * Today's hours as a list of [open, close] strings, or 'closed' / '24h'.
	 *
	 * @param array<string,mixed> $o
	 * @return array{mode:string,ranges:array<int,array{0:string,1:string}>,note:string}
	 */
	public static function hours_on( array $o, \DateTimeImmutable $date ): array {
		$ymd = $date->format( 'Y-m-d' );
		foreach ( $o['special'] as $sp ) {
			if ( $sp['date'] === $ymd ) {
				if ( 'open' === $sp['mode'] ) {
					return array( 'mode' => 'open', 'ranges' => array( array( $sp['open'], $sp['close'] ) ), 'note' => $sp['label'] );
				}
				return array( 'mode' => 'closed', 'ranges' => array(), 'note' => $sp['label'] );
			}
		}
		$key = strtolower( substr( $date->format( 'D' ), 0, 3 ) );
		$day = $o['hours'][ $key ] ?? array( 'mode' => 'closed', 'ranges' => array() );
		return array( 'mode' => $day['mode'], 'ranges' => $day['ranges'], 'note' => '' );
	}

	/**
	 * Whether the business is open at the given moment (site timezone).
	 *
	 * @param array<string,mixed> $o
	 */
	public static function is_open_now( array $o, ?\DateTimeImmutable $now = null ): bool {
		$now   = $now ?? new \DateTimeImmutable( 'now', wp_timezone() );
		$today = self::hours_on( $o, $now );
		$time  = $now->format( 'H:i' );

		if ( '24h' === $today['mode'] ) {
			return true;
		}
		foreach ( $today['ranges'] as $r ) {
			if ( $r[0] < $r[1] ) {
				if ( $time >= $r[0] && $time < $r[1] ) {
					return true;
				}
			} elseif ( $time >= $r[0] ) { // Overnight range, evening part.
				return true;
			}
		}

		// Overnight range that started yesterday and runs past midnight.
		$yesterday = self::hours_on( $o, $now->modify( '-1 day' ) );
		foreach ( $yesterday['ranges'] as $r ) {
			if ( $r[0] > $r[1] && $time < $r[1] ) {
				return true;
			}
		}
		return false;
	}

	public static function format_time( string $hhmm ): string {
		$dt = \DateTimeImmutable::createFromFormat( 'H:i', $hhmm );
		return $dt ? wp_date( get_option( 'time_format' ) ?: 'g:i a', $dt->getTimestamp(), new \DateTimeZone( 'UTC' ) ) : $hhmm;
	}
}
