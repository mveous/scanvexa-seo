<?php
/**
 * Weekly email report: cron scheduling, data gathering and sending.
 *
 * @package Scvx\Modules\Reports
 */

namespace Scvx\Modules\Reports;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;
use Scvx\Redirects\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WeeklyEmail {

	private string $alt_body = '';

	public function register(): void {
		add_action( ReportsOptions::CRON_HOOK, array( $this, 'send_scheduled' ) );
		add_action( 'init', array( $this, 'sync_schedule' ), 20 );
	}

	/**
	 * Keep the cron event in line with the toggle. Cheap: one cron-array read.
	 */
	public function sync_schedule(): void {
		$on        = ReportsOptions::get()['email'];
		$scheduled = wp_next_scheduled( ReportsOptions::CRON_HOOK );

		if ( $on && ! $scheduled ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', ReportsOptions::CRON_HOOK );
		} elseif ( ! $on && $scheduled ) {
			wp_clear_scheduled_hook( ReportsOptions::CRON_HOOK );
		}
	}

	public function send_scheduled(): void {
		$opts = ReportsOptions::get();
		if ( ! $opts['email'] ) {
			return;
		}
		$this->send( $opts['recipients'], true );
	}

	/**
	 * @param string[] $recipients Validated addresses.
	 * @param bool     $record     Store the snapshot so the next report can show changes.
	 */
	public function send( array $recipients, bool $record ): bool {
		$recipients = ReportsOptions::clean_emails( $recipients );
		if ( ! $recipients ) {
			return false;
		}

		$report = ReportBuilder::build( $this->gather() );

		$this->alt_body = $report['text'];
		add_action( 'phpmailer_init', array( $this, 'set_alt_body' ) );
		$sent = wp_mail( $recipients, $report['subject'], $report['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
		remove_action( 'phpmailer_init', array( $this, 'set_alt_body' ) );

		if ( $sent && $record ) {
			$snapshot         = $report['snapshot'];
			$snapshot['time'] = time();
			update_option( ReportsOptions::LAST_OPTION, $snapshot, false );
		}

		return (bool) $sent;
	}

	/**
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer being prepared.
	 */
	public function set_alt_body( $mailer ): void {
		if ( is_object( $mailer ) && '' !== $this->alt_body ) {
			$mailer->AltBody = $this->alt_body; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}
	}

	/**
	 * Collect the report input from the plugin's own services.
	 *
	 * @return array<string,mixed>
	 */
	public function gather(): array {
		$plugin  = Plugin::instance();
		$auditor = $plugin->get( 'seo.auditor' );
		$summary = $auditor ? $auditor->get_latest_summary() : null;

		$previous = get_option( ReportsOptions::LAST_OPTION, null );
		$previous = is_array( $previous ) && array_key_exists( 'score', $previous ) ? $previous : null;
		$since    = $previous && ! empty( $previous['time'] ) ? gmdate( 'Y-m-d H:i:s', (int) $previous['time'] ) : '';

		$new_high = array();
		if ( $auditor ) {
			$rows = $auditor->query_issues(
				array(
					'status'   => 'open',
					'severity' => 'high',
					'limit'    => 100,
				)
			);
			foreach ( $rows as $row ) {
				if ( '' !== $since && (string) ( $row['detected_at'] ?? '' ) <= $since ) {
					continue;
				}
				$id         = (int) ( $row['object_id'] ?? 0 );
				$new_high[] = array(
					'title' => (string) ( $row['title'] ?? '' ),
					'url'   => $id > 0 ? (string) get_permalink( $id ) : '',
				);
				if ( count( $new_high ) >= 10 ) {
					break;
				}
			}
		}

		$not_found = array();
		$redirects = array();
		$manager   = RedirectManager::instance();
		if ( $manager ) {
			$list = $manager->list_404(
				array(
					'orderby'  => 'hits',
					'order'    => 'DESC',
					'per_page' => 5,
				)
			);
			foreach ( $list['items'] as $row ) {
				$not_found[] = array(
					'path' => (string) ( $row['path'] ?? '' ),
					'hits' => (int) ( $row['hits'] ?? 0 ),
				);
			}

			$rules = $manager->list_rules(
				array(
					'orderby'  => 'hits',
					'order'    => 'DESC',
					'per_page' => 5,
				)
			);
			foreach ( $rules['items'] as $row ) {
				if ( (int) ( $row['hits'] ?? 0 ) < 1 ) {
					continue;
				}
				$redirects[] = array(
					'source' => (string) ( $row['source_path'] ?? '' ),
					'target' => (string) ( $row['target_path'] ?? '' ),
					'hits'   => (int) $row['hits'],
				);
			}
		}

		$by = is_array( $summary['issues_by_severity'] ?? null ) ? $summary['issues_by_severity'] : array();

		return array(
			'site_name'     => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'dashboard_url' => admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ),
			'settings_url'  => admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '&tab=reports' ),
			'date'          => wp_date( (string) get_option( 'date_format' ) ),
			'score'         => isset( $summary['overall'] ) ? (int) $summary['overall'] : null,
			'counts'        => array(
				'high'   => (int) ( $by['high'] ?? 0 ),
				'medium' => (int) ( $by['medium'] ?? 0 ),
				'low'    => (int) ( $by['low'] ?? 0 ),
			),
			'previous'      => $previous,
			'new_high'      => $new_high,
			'not_found'     => $not_found,
			'redirects'     => $redirects,
		);
	}
}
