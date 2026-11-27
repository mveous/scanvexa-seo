<?php
/**
 * [scvx_business_address], [scvx_business_hours], [scvx_business_map].
 *
 * @package Scvx\Modules\LocalSeo
 */

namespace Scvx\Modules\LocalSeo;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocalSeoShortcodes implements Registrable {

	public function register(): void {
		add_shortcode( 'scvx_business_address', array( $this, 'address' ) );
		add_shortcode( 'scvx_business_hours', array( $this, 'hours' ) );
		add_shortcode( 'scvx_business_map', array( $this, 'map' ) );
	}

	/**
	 * @param array<string,string>|string $atts
	 */
	public function address( $atts = array() ): string {
		$a = shortcode_atts(
			array(
				'show_name'  => 'yes',
				'show_phone' => 'yes',
				'show_email' => 'no',
			),
			is_array( $atts ) ? $atts : array(),
			'scvx_business_address'
		);
		$o = LocalSeoOptions::get();
		if ( ! LocalSeoOptions::has_address( $o ) && '' === $o['name'] ) {
			return '';
		}

		$html = '<address class="scvx-business-address">';
		if ( 'yes' === $a['show_name'] && '' !== $o['name'] ) {
			$html .= '<strong class="scvx-business-address__name">' . esc_html( $o['name'] ) . '</strong><br />';
		}
		if ( '' !== $o['street'] ) {
			$html .= '<span class="scvx-business-address__street">' . esc_html( $o['street'] ) . '</span><br />';
		}
		$locality = trim( implode( ' ', array_filter( array( $o['city'] ? $o['city'] . ',' : '', $o['region'], $o['postal'] ) ) ) );
		$locality = rtrim( $locality, ',' );
		if ( '' !== $locality ) {
			$html .= '<span class="scvx-business-address__locality">' . esc_html( $locality ) . '</span><br />';
		}
		if ( '' !== $o['country'] ) {
			$html .= '<span class="scvx-business-address__country">' . esc_html( $o['country'] ) . '</span><br />';
		}
		if ( 'yes' === $a['show_phone'] && '' !== $o['phone'] ) {
			$tel   = preg_replace( '/[^0-9+]/', '', $o['phone'] );
			$html .= '<a class="scvx-business-address__phone" href="' . esc_url( 'tel:' . $tel ) . '">' . esc_html( $o['phone'] ) . '</a><br />';
		}
		if ( 'yes' === $a['show_email'] && '' !== $o['email'] ) {
			$html .= '<a class="scvx-business-address__email" href="' . esc_url( 'mailto:' . $o['email'] ) . '">' . esc_html( antispambot( $o['email'] ) ) . '</a><br />';
		}
		$html = preg_replace( '#<br />$#', '', $html ) ?? $html;

		return $html . '</address>';
	}

	/**
	 * @param array<string,string>|string $atts
	 */
	public function hours( $atts = array() ): string {
		$a = shortcode_atts(
			array(
				'show_open_now' => 'yes',
				'show_special'  => 'yes',
			),
			is_array( $atts ) ? $atts : array(),
			'scvx_business_hours'
		);
		$o = LocalSeoOptions::get();
		if ( ! LocalSeoOptions::has_hours( $o ) ) {
			return '';
		}

		$now   = new \DateTimeImmutable( 'now', wp_timezone() );
		$today = strtolower( substr( $now->format( 'D' ), 0, 3 ) );

		$html = '<div class="scvx-business-hours">';
		if ( 'yes' === $a['show_open_now'] ) {
			$open  = LocalSeoOptions::is_open_now( $o, $now );
			$html .= '<p class="scvx-business-hours__status scvx-business-hours__status--' . ( $open ? 'open' : 'closed' ) . '"><strong>'
				. esc_html( $open ? __( 'Open now', 'scanvexa-seo' ) : __( 'Closed now', 'scanvexa-seo' ) ) . '</strong></p>';
		}

		$html .= '<table class="scvx-business-hours__table"><tbody>';
		foreach ( LocalSeoOptions::DAYS as $key => $name ) {
			$day = $o['hours'][ $key ];
			if ( 'closed' === $day['mode'] ) {
				$text = __( 'Closed', 'scanvexa-seo' );
			} elseif ( '24h' === $day['mode'] ) {
				$text = __( 'Open 24 hours', 'scanvexa-seo' );
			} else {
				$parts = array();
				foreach ( $day['ranges'] as $r ) {
					$parts[] = LocalSeoOptions::format_time( $r[0] ) . ' – ' . LocalSeoOptions::format_time( $r[1] );
				}
				$text = implode( ', ', $parts );
			}
			$html .= '<tr' . ( $key === $today ? ' class="scvx-business-hours__today"' : '' ) . '><th scope="row">'
				. esc_html( $this->day_label( $key ) ) . '</th><td>' . esc_html( $text ) . '</td></tr>';
		}
		$html .= '</tbody></table>';

		if ( 'yes' === $a['show_special'] ) {
			$today_ymd = $now->format( 'Y-m-d' );
			$items     = '';
			foreach ( $o['special'] as $sp ) {
				if ( $sp['date'] < $today_ymd ) {
					continue;
				}
				$when  = wp_date( get_option( 'date_format' ), ( new \DateTimeImmutable( $sp['date'] . ' 12:00:00', wp_timezone() ) )->getTimestamp(), wp_timezone() );
				$state = 'open' === $sp['mode']
					? LocalSeoOptions::format_time( $sp['open'] ) . ' – ' . LocalSeoOptions::format_time( $sp['close'] )
					: __( 'Closed', 'scanvexa-seo' );
				$label = '' !== $sp['label'] ? $sp['label'] . ': ' : '';
				$items .= '<li>' . esc_html( $label . $when . ' — ' . $state ) . '</li>';
			}
			if ( '' !== $items ) {
				$html .= '<ul class="scvx-business-hours__special">' . $items . '</ul>';
			}
		}

		return $html . '</div>';
	}

	/**
	 * @param array<string,string>|string $atts
	 */
	public function map( $atts = array() ): string {
		$a = shortcode_atts(
			array( 'text' => '' ),
			is_array( $atts ) ? $atts : array(),
			'scvx_business_map'
		);
		$o   = LocalSeoOptions::get();
		$url = LocalSeoOptions::map_url( $o );
		if ( '' === $url ) {
			return '';
		}
		$text = '' !== $a['text'] ? $a['text'] : __( 'View on map', 'scanvexa-seo' );

		return '<a class="scvx-business-map" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>';
	}

	private function day_label( string $key ): string {
		$map = array(
			'mon' => __( 'Monday', 'scanvexa-seo' ),
			'tue' => __( 'Tuesday', 'scanvexa-seo' ),
			'wed' => __( 'Wednesday', 'scanvexa-seo' ),
			'thu' => __( 'Thursday', 'scanvexa-seo' ),
			'fri' => __( 'Friday', 'scanvexa-seo' ),
			'sat' => __( 'Saturday', 'scanvexa-seo' ),
			'sun' => __( 'Sunday', 'scanvexa-seo' ),
		);
		return $map[ $key ] ?? $key;
	}
}
