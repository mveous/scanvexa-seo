<?php
/**
 * Builds the weekly report email (HTML + plain text) from plain data.
 *
 * Pure: it makes no WordPress calls, so it can be tested on the command line.
 * It escapes everything and only receives counts, the site's own URLs/paths
 * and page titles.
 *
 * @package Scvx\Modules\Reports
 */

namespace Scvx\Modules\Reports;

final class ReportBuilder {

	/**
	 * @param array<string,mixed> $in site_name, dashboard_url, settings_url, date, score (?int),
	 *                                counts (high/medium/low), previous (?array), new_high (title,url),
	 *                                not_found (path,hits), redirects (source,target,hits).
	 * @return array{subject:string,html:string,text:string,snapshot:array<string,mixed>}
	 */
	public static function build( array $in ): array {
		$site      = self::clean( (string) ( $in['site_name'] ?? '' ) );
		$score     = isset( $in['score'] ) ? (int) $in['score'] : null;
		$counts    = array_merge( array( 'high' => 0, 'medium' => 0, 'low' => 0 ), (array) ( $in['counts'] ?? array() ) );
		$previous  = isset( $in['previous'] ) && is_array( $in['previous'] ) ? $in['previous'] : null;
		$new_high  = array_slice( (array) ( $in['new_high'] ?? array() ), 0, 10 );
		$not_found = array_slice( (array) ( $in['not_found'] ?? array() ), 0, 5 );
		$redirects = array_slice( (array) ( $in['redirects'] ?? array() ), 0, 5 );
		$dash      = (string) ( $in['dashboard_url'] ?? '' );
		$settings  = (string) ( $in['settings_url'] ?? '' );
		$date      = self::clean( (string) ( $in['date'] ?? '' ) );

		$change = self::change_sentence( $score, $previous );

		$subject = null === $score
			? sprintf( 'SEO report for %s', $site )
			: sprintf( 'SEO report for %s: score %d/100', $site, $score );

		$issue_line = sprintf(
			'Open issues: %d high, %d medium, %d low.',
			(int) $counts['high'],
			(int) $counts['medium'],
			(int) $counts['low']
		);
		$delta      = self::issue_delta( $counts, $previous );
		$issue_line = '' !== $delta ? $issue_line . ' ' . $delta : $issue_line;

		// Plain text version.
		$t   = array();
		$t[] = sprintf( 'Weekly SEO report for %s', $site );
		if ( '' !== $date ) {
			$t[] = $date;
		}
		$t[] = '';
		$t[] = null === $score ? 'Health score: no scan has run yet.' : trim( sprintf( 'Health score: %d out of 100. %s', $score, $change ) );
		$t[] = $issue_line;
		$t[] = '';
		$t[] = 'New high-priority issues';
		if ( $new_high ) {
			foreach ( $new_high as $row ) {
				$t[] = trim( '- ' . self::clean( (string) ( $row['title'] ?? '' ) ) . ' ' . self::url( (string) ( $row['url'] ?? '' ) ) );
			}
		} else {
			$t[] = '- None.';
		}
		$t[] = '';
		$t[] = 'Missing pages (404) with the most visits';
		if ( $not_found ) {
			foreach ( $not_found as $row ) {
				$t[] = sprintf( '- %s (%d visits)', self::clean( (string) ( $row['path'] ?? '' ) ), (int) ( $row['hits'] ?? 0 ) );
			}
		} else {
			$t[] = '- None recorded.';
		}
		$t[] = '';
		$t[] = 'Redirects used most';
		if ( $redirects ) {
			foreach ( $redirects as $row ) {
				$t[] = sprintf( '- %s -> %s (%d hits)', self::clean( (string) ( $row['source'] ?? '' ) ), self::clean( (string) ( $row['target'] ?? '' ) ), (int) ( $row['hits'] ?? 0 ) );
			}
		} else {
			$t[] = '- No redirect has been used yet.';
		}
		$t[] = '';
		$t[] = 'Open your dashboard: ' . self::url( $dash );
		$t[] = '';
		$t[] = 'You get this email because the weekly report is switched on in Scanvexa SEO. To stop it, go to ' . self::url( $settings ) . ' and untick "Send a weekly email report".';
		$text = implode( "\n", $t ) . "\n";

		// HTML version.
		$h  = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . self::esc( 'SEO report for ' . $site ) . '</title></head>';
		$h .= '<body style="margin:0;padding:16px;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1d2327;line-height:1.5;">';
		$h .= '<div style="max-width:600px;margin:0 auto;background:#ffffff;padding:24px;border-radius:6px;">';
		$h .= '<h1 style="font-size:22px;margin:0 0 4px;">Weekly SEO report</h1>';
		$h .= '<p style="margin:0 0 20px;color:#50575e;">' . self::esc( $site . ( '' !== $date ? ' - ' . $date : '' ) ) . '</p>';

		$h .= '<h2 style="font-size:16px;margin:0 0 6px;">Health score</h2>';
		if ( null === $score ) {
			$h .= '<p style="margin:0 0 16px;">No scan has run yet. Run one from your dashboard to get a score.</p>';
		} else {
			$h .= '<p style="margin:0 0 16px;"><strong style="font-size:28px;">' . (int) $score . '</strong> out of 100. ' . self::esc( $change ) . '</p>';
		}
		$h .= '<p style="margin:0 0 20px;">' . self::esc( $issue_line ) . '</p>';

		$h .= '<h2 style="font-size:16px;margin:0 0 6px;">New high-priority issues</h2>';
		if ( $new_high ) {
			$h .= '<ul style="margin:0 0 20px;padding-left:20px;">';
			foreach ( $new_high as $row ) {
				$title = self::clean( (string) ( $row['title'] ?? '' ) );
				$url   = self::url( (string) ( $row['url'] ?? '' ) );
				$h    .= '<li>' . ( '' !== $url ? '<a href="' . self::esc( $url ) . '" style="color:#135e96;">' . self::esc( $title ) . '</a>' : self::esc( $title ) ) . '</li>';
			}
			$h .= '</ul>';
		} else {
			$h .= '<p style="margin:0 0 20px;">None. Nice work.</p>';
		}

		$cell = 'padding:6px 8px;border-bottom:1px solid #dcdcde;';
		$h   .= '<h2 style="font-size:16px;margin:0 0 6px;">Missing pages (404) with the most visits</h2>';
		if ( $not_found ) {
			$h .= self::table_open( array( 'Page address', 'Visits' ) );
			foreach ( $not_found as $row ) {
				$h .= '<tr><td style="' . $cell . 'word-break:break-all;">' . self::esc( self::clean( (string) ( $row['path'] ?? '' ) ) ) . '</td><td style="' . $cell . 'text-align:right;">' . (int) ( $row['hits'] ?? 0 ) . '</td></tr>';
			}
			$h .= '</tbody></table>';
		} else {
			$h .= '<p style="margin:0 0 20px;">None recorded.</p>';
		}

		$h .= '<h2 style="font-size:16px;margin:0 0 6px;">Redirects used most</h2>';
		if ( $redirects ) {
			$h .= self::table_open( array( 'From', 'To', 'Hits' ) );
			foreach ( $redirects as $row ) {
				$h .= '<tr><td style="' . $cell . 'word-break:break-all;">' . self::esc( self::clean( (string) ( $row['source'] ?? '' ) ) ) . '</td><td style="' . $cell . 'word-break:break-all;">' . self::esc( self::clean( (string) ( $row['target'] ?? '' ) ) ) . '</td><td style="' . $cell . 'text-align:right;">' . (int) ( $row['hits'] ?? 0 ) . '</td></tr>';
			}
			$h .= '</tbody></table>';
		} else {
			$h .= '<p style="margin:0 0 20px;">No redirect has been used yet.</p>';
		}

		$h .= '<p style="margin:0 0 24px;"><a href="' . self::esc( self::url( $dash ) ) . '" style="display:inline-block;background:#135e96;color:#ffffff;padding:10px 16px;border-radius:4px;text-decoration:none;">Open your dashboard</a></p>';
		$h .= '<p style="margin:0;font-size:13px;color:#50575e;">You get this email because the weekly report is switched on in Scanvexa SEO. To stop it, open <a href="' . self::esc( self::url( $settings ) ) . '" style="color:#135e96;">Scanvexa SEO settings, Reports</a> and untick &quot;Send a weekly email report&quot;.</p>';
		$h .= '</div></body></html>';

		return array(
			'subject'  => $subject,
			'html'     => $h,
			'text'     => $text,
			'snapshot' => array(
				'score'  => $score,
				'high'   => (int) $counts['high'],
				'medium' => (int) $counts['medium'],
				'low'    => (int) $counts['low'],
				'date'   => $date,
			),
		);
	}

	/**
	 * @param array<string,mixed>|null $previous Last snapshot.
	 */
	private static function change_sentence( ?int $score, ?array $previous ): string {
		if ( null === $previous ) {
			return 'This is your first report, so there is nothing to compare with yet.';
		}
		if ( null === $score || ! isset( $previous['score'] ) ) {
			return '';
		}
		$diff = $score - (int) $previous['score'];
		if ( 0 === $diff ) {
			return 'No change since the last report.';
		}

		return sprintf( '%s %d %s since the last report.', $diff > 0 ? 'Up' : 'Down', abs( $diff ), 1 === abs( $diff ) ? 'point' : 'points' );
	}

	/**
	 * @param array<string,mixed>      $counts   Current counts.
	 * @param array<string,mixed>|null $previous Last snapshot.
	 */
	private static function issue_delta( array $counts, ?array $previous ): string {
		if ( null === $previous || ! isset( $previous['high'] ) ) {
			return '';
		}
		$diff = (int) $counts['high'] - (int) $previous['high'];
		if ( 0 === $diff ) {
			return 'High-priority issues are unchanged.';
		}

		return sprintf( 'High-priority issues %s by %d.', $diff > 0 ? 'rose' : 'fell', abs( $diff ) );
	}

	/**
	 * @param string[] $heads Column headings.
	 */
	private static function table_open( array $heads ): string {
		$out = '<table role="presentation" style="width:100%;border-collapse:collapse;margin:0 0 20px;font-size:14px;"><thead><tr>';
		foreach ( $heads as $i => $head ) {
			$align = count( $heads ) - 1 === $i ? 'right' : 'left';
			$out  .= '<th scope="col" style="text-align:' . $align . ';padding:6px 8px;border-bottom:2px solid #dcdcde;">' . self::esc( $head ) . '</th>';
		}

		return $out . '</tr></thead><tbody>';
	}

	public static function esc( string $s ): string {
		return htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/** Single-line text with control characters removed. */
	private static function clean( string $s ): string {
		$s = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $s ) ?? '';

		return trim( mb_substr( $s, 0, 200 ) );
	}

	/** Only http(s) URLs pass through. */
	private static function url( string $u ): string {
		$u = trim( $u );

		return preg_match( '#^https?://#i', $u ) ? (string) preg_replace( '/[\x00-\x20\x7F"<>]+/', '', $u ) : '';
	}
}
