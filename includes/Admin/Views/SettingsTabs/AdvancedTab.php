<?php
/**
 * "Advanced" settings tab.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;
use Scvx\Cron\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdvancedTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values, private ?Scheduler $scheduler = null ) {}

	private function when( ?int $ts ): string {
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '—';
	}

	private function render_status(): void {
		if ( ! $this->scheduler ) {
			return;
		}

		$s       = $this->scheduler->status();
		$last    = $s['last_run'];
		$reasons = array(
			'outside_window'  => __( 'outside the allowed hours', 'scanvexa-seo' ),
			'cron_unreliable' => __( 'WP-Cron was running late', 'scanvexa-seo' ),
			'server_load'     => __( 'server load above the limit', 'scanvexa-seo' ),
		);

		if ( ! $last ) {
			$last_text = __( 'No background run yet.', 'scanvexa-seo' );
		} elseif ( 'paused' === $last['outcome'] ) {
			/* translators: 1: date/time, 2: pause reason */
			$last_text = sprintf( __( '%1$s — paused (%2$s)', 'scanvexa-seo' ), $this->when( (int) $last['at'] ), $reasons[ $last['reason'] ] ?? $last['reason'] );
		} elseif ( 'ran' === $last['outcome'] ) {
			/* translators: 1: date/time, 2: posts scanned, 3: posts remaining */
			$last_text = sprintf( __( '%1$s — scanned %2$d posts, %3$d remaining', 'scanvexa-seo' ), $this->when( (int) $last['at'] ), (int) $last['processed'], (int) $last['remaining'] );
		} elseif ( 'locked' === $last['outcome'] ) {
			/* translators: %s: date/time */
			$last_text = sprintf( __( '%s — skipped, another scan batch was already running', 'scanvexa-seo' ), $this->when( (int) $last['at'] ) );
		} else {
			/* translators: %s: date/time */
			$last_text = sprintf( __( '%s — nothing to do', 'scanvexa-seo' ), $this->when( (int) $last['at'] ) );
		}

		if ( ! $s['window_enabled'] ) {
			$window_text = __( 'No time restriction.', 'scanvexa-seo' );
		} elseif ( $s['window_open'] ) {
			/* translators: %s: date/time */
			$window_text = sprintf( __( 'Open now, closes %s.', 'scanvexa-seo' ), $this->when( $s['window_closes_at'] ) );
		} else {
			/* translators: %s: date/time */
			$window_text = sprintf( __( 'Closed. Next window opens %s.', 'scanvexa-seo' ), $this->when( $s['window_opens_at'] ) );
		}
		?>
		<div class="scvx-field">
			<span class="scvx-field__label"><?php esc_html_e( 'Background scan status', 'scanvexa-seo' ); ?></span>
			<ul class="scvx-field__help">
				<li><?php echo esc_html( __( 'Last run:', 'scanvexa-seo' ) . ' ' . $last_text ); ?></li>
				<li><?php echo esc_html( __( 'Allowed hours:', 'scanvexa-seo' ) . ' ' . $window_text ); ?></li>
				<li><?php echo esc_html( __( 'Next cron tick:', 'scanvexa-seo' ) . ' ' . $this->when( $s['next_tick'] ) ); ?></li>
				<li>
					<?php
					echo esc_html(
						__( 'Scan queue:', 'scanvexa-seo' ) . ' ' . ( $s['scan_in_progress']
							/* translators: %d: posts remaining */
							? sprintf( __( '%d posts remaining', 'scanvexa-seo' ), (int) $s['remaining'] )
							: __( 'idle', 'scanvexa-seo' ) )
					);
					?>
				</li>
				<?php if ( $s['cron_stalled'] ) : ?>
					<li><strong><?php esc_html_e( 'WP-Cron looks stalled: the scheduled scan tick is overdue. Check that your site receives visits or set up a real cron job.', 'scanvexa-seo' ); ?></strong></li>
				<?php endif; ?>
				<?php if ( $s['cron_disabled'] ) : ?>
					<li><?php esc_html_e( 'DISABLE_WP_CRON is set: make sure a server cron job calls wp-cron.php.', 'scanvexa-seo' ); ?></li>
				<?php endif; ?>
				<?php if ( $s['max_load'] > 0 ) : ?>
					<li>
						<?php
						echo esc_html(
							null === $s['load']
								? __( 'Server load: not available on this host (the load limit is ignored).', 'scanvexa-seo' )
								/* translators: 1: current load, 2: limit */
								: sprintf( __( 'Server load: %1$s (limit %2$s)', 'scanvexa-seo' ), number_format_i18n( $s['load'], 2 ), number_format_i18n( $s['max_load'], 2 ) )
						);
						?>
					</li>
				<?php endif; ?>
			</ul>
		</div>
		<?php
	}

	public function render(): void {
		$advanced = $this->values['advanced'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="advanced" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<div class="scvx-field">
				<label for="scvx-scan-frequency"><?php esc_html_e( 'Automatic scans', 'scanvexa-seo' ); ?></label>
				<select id="scvx-scan-frequency" name="settings[scan_frequency]">
					<option value="daily" <?php selected( $advanced['scan_frequency'] ?? 'daily', 'daily' ); ?>><?php esc_html_e( 'Daily', 'scanvexa-seo' ); ?></option>
					<option value="weekly" <?php selected( $advanced['scan_frequency'] ?? 'daily', 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'scanvexa-seo' ); ?></option>
					<option value="manual" <?php selected( $advanced['scan_frequency'] ?? 'daily', 'manual' ); ?>><?php esc_html_e( 'Off (manual scans only)', 'scanvexa-seo' ); ?></option>
				</select>
				<p class="scvx-field__help"><?php esc_html_e( 'How often a full content scan starts on its own. A scan in progress always finishes. Scans run in small batches through WP-Cron, so they depend on your site receiving visits (or a real cron job).', 'scanvexa-seo' ); ?></p>
			</div>

			<?php $this->render_status(); ?>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[window_enabled]" value="1" <?php checked( ! empty( $advanced['window_enabled'] ) ); ?> />
					<?php esc_html_e( 'Only run background scans during set hours', 'scanvexa-seo' ); ?>
				</label>
			</div>
			<div class="scvx-field">
				<label for="scvx-window-start"><?php esc_html_e( 'From', 'scanvexa-seo' ); ?></label>
				<input type="time" id="scvx-window-start" name="settings[window_start]" value="<?php echo esc_attr( (string) ( $advanced['window_start'] ?? '01:00' ) ); ?>" />
				<label for="scvx-window-end"><?php esc_html_e( 'To', 'scanvexa-seo' ); ?></label>
				<input type="time" id="scvx-window-end" name="settings[window_end]" value="<?php echo esc_attr( (string) ( $advanced['window_end'] ?? '06:00' ) ); ?>" />
				<p class="scvx-field__help"><?php esc_html_e( 'Uses your WordPress timezone (Settings → General). A start later than the end spans midnight, e.g. 22:00–06:00. Manual scans are never restricted.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field">
				<label for="scvx-max-posts"><?php esc_html_e( 'Maximum posts per run', 'scanvexa-seo' ); ?></label>
				<input type="number" id="scvx-max-posts" name="settings[max_posts_per_run]" min="1" max="500" value="<?php echo esc_attr( (string) (int) ( $advanced['max_posts_per_run'] ?? 100 ) ); ?>" />
				<label for="scvx-max-seconds"><?php esc_html_e( 'Maximum seconds per run (0 = no limit)', 'scanvexa-seo' ); ?></label>
				<input type="number" id="scvx-max-seconds" name="settings[max_seconds_per_run]" min="0" max="300" value="<?php echo esc_attr( (string) (int) ( $advanced['max_seconds_per_run'] ?? 0 ) ); ?>" />
				<p class="scvx-field__help"><?php esc_html_e( 'A run stops at whichever limit is hit first and the next run continues from where it stopped.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field">
				<label for="scvx-max-load"><?php esc_html_e( 'Pause when server load is above (0 = off)', 'scanvexa-seo' ); ?></label>
				<input type="number" id="scvx-max-load" name="settings[max_load]" min="0" step="0.1" value="<?php echo esc_attr( (string) ( $advanced['max_load'] ?? 0 ) ); ?>" />
				<p class="scvx-field__help"><?php esc_html_e( '1-minute load average. Ignored on hosts that do not report it.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[pause_on_stalled_cron]" value="1" <?php checked( ! empty( $advanced['pause_on_stalled_cron'] ) ); ?> />
					<?php esc_html_e( 'Pause a run when WP-Cron arrives much later than scheduled', 'scanvexa-seo' ); ?>
				</label>
				<p class="scvx-field__help"><?php esc_html_e( 'On low-traffic sites cron often fires late; enabling this may delay scans until it runs on time again.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[remove_data_on_uninstall]"value="1" <?php checked( ! empty( $advanced['remove_data_on_uninstall'] ) ); ?> />
					<?php esc_html_e( 'Remove all plugin data when the plugin is deleted', 'scanvexa-seo' ); ?>
				</label>
				<p class="scvx-field__help"><?php esc_html_e( 'Deletes all scans, issues, activity history, redirects, AI usage records and SEO metadata. This cannot be undone.', 'scanvexa-seo' ); ?></p>
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>
		<?php
	}
}
