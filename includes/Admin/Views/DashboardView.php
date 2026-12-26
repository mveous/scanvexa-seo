<?php
/**
 * Main dashboard page: health score, status at a glance, the next things to
 * do, then cards for issues, Google and AI usage.
 * Every number comes from an existing service; nothing is placeholder data.
 *
 * @package Scvx\Admin\Views
 */

namespace Scvx\Admin\Views;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;
use Scvx\Google\Credentials;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DashboardView implements View {

	private function settings_url( string $tab ): string {
		return admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '&tab=' . $tab );
	}

	private function issues_url( string $query = '' ): string {
		return admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG . '&view=issues' . $query );
	}

	/**
	 * @param string $state ok|warn|off
	 */
	private function chip( string $state, string $icon, string $text, string $url = '' ): void {
		$tag   = '' !== $url ? 'a' : 'span';
		$href  = '' !== $url ? ' href="' . esc_url( $url ) . '"' : '';
		$class = 'scvx-chip scvx-chip--' . $state;

		echo '<li><' . $tag . ' class="' . esc_attr( $class ) . '"' . $href . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tag is a fixed literal; $href is escaped above.
		echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $text );
		echo '</' . $tag . '></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed literal.
	}

	private static function band( ?int $score ): string {
		if ( null === $score ) {
			return '';
		}

		return $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'poor' );
	}

	public function render(): void {
		( new HeaderPartial( 'dashboard' ) )->render();

		$plugin    = Plugin::instance();
		$auditor   = $plugin->get( 'seo.auditor' );
		$usage     = $plugin->get( 'ai.usage' );
		$providers = $plugin->get( 'ai.providers' );

		$summary      = $auditor ? $auditor->get_latest_summary() : null;
		$overall      = $summary['overall'] ?? null;
		$categories   = $summary['categories'] ?? array();
		$by_severity  = $summary['issues_by_severity'] ?? array(
			'high'   => 0,
			'medium' => 0,
			'low'    => 0,
		);
		$last_scan_at = $summary['last_scan_at'] ?? null;

		$usage_summary = $usage ? $usage->get_summary( 30 ) : array(
			'requests' => 0,
			'tokens'   => 0,
			'cost'     => 0,
			'unpriced' => 0,
		);

		$ai_configured    = $providers ? $providers->is_configured() : false;
		$google_connected = Credentials::enabled() && Credentials::is_connected();
		$scan_running     = $auditor && $auditor->is_scan_in_progress();

		$capabilities = $plugin->get( 'capabilities' );
		$can_manage   = $capabilities ? $capabilities->current_user_can( 'manage_settings' ) : current_user_can( 'manage_options' );
		$can_scan     = $capabilities ? $capabilities->current_user_can( 'run_scan' ) : current_user_can( 'manage_options' );

		// What to do next, in priority order, from real state only.
		$steps = array();
		if ( $can_scan && null === $last_scan_at && ! $scan_running ) {
			$steps[] = array( '', __( 'Run your first scan', 'scanvexa-seo' ), __( 'It checks every published page and builds your health score.', 'scanvexa-seo' ), '#scvx-run-scan', __( 'Go to scan button', 'scanvexa-seo' ) );
		}
		if ( (int) $by_severity['high'] > 0 ) {
			$steps[] = array(
				'high',
				/* translators: %d: number of high-severity issues */
				sprintf( _n( 'Fix %d high-priority issue', 'Fix %d high-priority issues', (int) $by_severity['high'], 'scanvexa-seo' ), (int) $by_severity['high'] ),
				__( 'These have the biggest effect on how your pages appear in search.', 'scanvexa-seo' ),
				$this->issues_url( '&severity=high' ),
				__( 'View issues', 'scanvexa-seo' ),
			);
		}
		if ( $can_manage && ! $ai_configured ) {
			$steps[] = array( '', __( 'Connect an AI provider', 'scanvexa-seo' ), __( 'Generate titles, descriptions and ALT text with your own API key.', 'scanvexa-seo' ), $this->settings_url( 'ai' ), __( 'Connect', 'scanvexa-seo' ) );
		}
		if ( $can_manage && ! $google_connected ) {
			$steps[] = array( '', __( 'Connect Google', 'scanvexa-seo' ), __( 'See real clicks, queries, page views and speed alongside your scan results.', 'scanvexa-seo' ), $this->settings_url( 'google' ), __( 'Set up', 'scanvexa-seo' ) );
		}
		$steps = array_slice( $steps, 0, 4 );
		?>
		<div class="scvx-page">

			<div class="scvx-hero">
				<div class="scvx-hero__score">
					<div class="scvx-score-ring" data-score="<?php echo esc_attr( $overall ?? 0 ); ?>" role="img" aria-label="<?php echo esc_attr( null === $overall ? __( 'No health score yet', 'scanvexa-seo' ) : sprintf( /* translators: %d: score out of 100 */ __( 'Health score %d out of 100', 'scanvexa-seo' ), (int) $overall ) ); ?>">
						<span class="scvx-score-ring__value"><?php echo null === $overall ? '—' : esc_html( (string) $overall ); ?></span>
					</div>
					<div class="scvx-hero__body">
						<h1 class="scvx-hero__title"><?php esc_html_e( 'SEO Health Score', 'scanvexa-seo' ); ?></h1>
						<p class="scvx-hero__subtitle">
							<?php
							if ( $scan_running ) {
								printf(
									/* translators: %s: number of pages still waiting to be scanned */
									esc_html__( 'A scan is in progress: %s pages remaining. Results update when it finishes.', 'scanvexa-seo' ),
									esc_html( number_format_i18n( $auditor->remaining_in_queue() ) )
								);
							} elseif ( $last_scan_at ) {
								printf(
									/* translators: %s: human-readable time since last scan */
									esc_html__( 'Last scanned %s ago', 'scanvexa-seo' ),
									esc_html( human_time_diff( strtotime( $last_scan_at ) ) )
								);
							} else {
								esc_html_e( 'No scan has run yet.', 'scanvexa-seo' );
							}
							?>
						</p>
						<ul class="scvx-chips" aria-label="<?php esc_attr_e( 'Status', 'scanvexa-seo' ); ?>">
							<?php
							$this->chip( $ai_configured ? 'ok' : 'off', $ai_configured ? 'yes-alt' : 'minus', $ai_configured ? __( 'AI provider connected', 'scanvexa-seo' ) : __( 'AI not connected', 'scanvexa-seo' ), $can_manage ? $this->settings_url( 'ai' ) : '' );
							$this->chip( $google_connected ? 'ok' : 'off', $google_connected ? 'yes-alt' : 'minus', $google_connected ? __( 'Google connected', 'scanvexa-seo' ) : __( 'Google not connected', 'scanvexa-seo' ), $can_manage ? $this->settings_url( 'google' ) : '' );

							?>
						</ul>
					</div>
				</div>
				<div class="scvx-hero__actions">
					<?php if ( $can_scan ) : ?>
						<button type="button" class="scvx-button scvx-button--primary" id="scvx-run-scan" data-scvx-run-scan>
							<span class="dashicons dashicons-search" aria-hidden="true"></span>
							<?php esc_html_e( 'Run SEO Scan', 'scanvexa-seo' ); ?>
						</button>
					<?php endif; ?>
					<a class="scvx-link" href="<?php echo esc_url( $this->issues_url() ); ?>"><?php esc_html_e( 'View all issues', 'scanvexa-seo' ); ?> →</a>
				</div>
			</div>

			<?php if ( ! empty( $steps ) ) : ?>
				<h2 class="scvx-section-heading"><?php esc_html_e( 'Next steps', 'scanvexa-seo' ); ?></h2>
				<ul class="scvx-steps">
					<?php foreach ( $steps as $step ) : ?>
						<li class="scvx-steps__item<?php echo '' !== $step[0] ? ' scvx-steps__item--' . esc_attr( $step[0] ) : ''; ?>">
							<span class="scvx-steps__text">
								<span class="scvx-steps__title"><?php echo esc_html( $step[1] ); ?></span>
								<span class="scvx-steps__why"><?php echo esc_html( $step[2] ); ?></span>
							</span>
							<a class="scvx-button scvx-button--secondary" href="<?php echo esc_url( $step[3] ); ?>"><?php echo esc_html( $step[4] ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<h2 class="scvx-section-heading"><?php esc_html_e( 'Score by area', 'scanvexa-seo' ); ?></h2>
			<?php if ( null === $overall ) : ?>
				<div class="scvx-card scvx-card--cta scvx-card--empty">
					<div class="scvx-card__header">
						<span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
						<h3 class="scvx-card__title"><?php esc_html_e( 'Your scores will appear here', 'scanvexa-seo' ); ?></h3>
					</div>
					<p class="scvx-card__description">
						<?php
						echo $scan_running
							? esc_html__( 'The first scan is running. Scores for technical SEO, on-page SEO, content, schema and images show up when it finishes.', 'scanvexa-seo' )
							: esc_html__( 'Run a scan to check every published page. You get a health score plus a score for technical SEO, on-page SEO, content, schema and images. Scanning only reads your own site.', 'scanvexa-seo' );
						?>
					</p>
				</div>
			<?php endif; ?>
			<div class="scvx-grid scvx-grid--categories"<?php echo null === $overall ? ' hidden' : ''; ?>>
				<?php
				$labels = array(
					'technical' => __( 'Technical SEO', 'scanvexa-seo' ),
					'on_page'   => __( 'On-Page SEO', 'scanvexa-seo' ),
					'content'   => __( 'Content', 'scanvexa-seo' ),
					'schema'    => __( 'Schema', 'scanvexa-seo' ),
					'images'    => __( 'Images', 'scanvexa-seo' ),
				);
				foreach ( $labels as $key => $label ) :
					$value = isset( $categories[ $key ] ) ? (int) $categories[ $key ] : null;
					$band  = self::band( $value );
					?>
					<div class="scvx-mini-stat">
						<span class="scvx-mini-stat__label"><?php echo esc_html( $label ); ?></span>
						<span class="scvx-mini-stat__value<?php echo '' !== $band ? ' scvx-mini-stat__value--' . esc_attr( $band ) : ''; ?>"><?php echo null === $value ? '—' : esc_html( (string) $value ); ?></span>
						<?php if ( null === $value ) : ?>
							<span class="scvx-mini-stat__hint"><?php esc_html_e( 'Not measured yet', 'scanvexa-seo' ); ?></span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>

			<h2 class="scvx-section-heading"><?php esc_html_e( 'Overview', 'scanvexa-seo' ); ?></h2>
			<div class="scvx-cards">

				<section class="scvx-card" aria-labelledby="scvx-card-problems">
					<div class="scvx-card__header">
						<span class="dashicons dashicons-warning" aria-hidden="true"></span>
						<h3 class="scvx-card__title" id="scvx-card-problems"><?php esc_html_e( 'Problems found', 'scanvexa-seo' ); ?></h3>
					</div>
					<div class="scvx-severity-row">
						<?php
						$levels = array(
							'high'   => __( 'High', 'scanvexa-seo' ),
							'medium' => __( 'Medium', 'scanvexa-seo' ),
							'low'    => __( 'Low', 'scanvexa-seo' ),
						);
						foreach ( $levels as $level => $level_label ) :
							?>
							<div class="scvx-severity scvx-severity--<?php echo esc_attr( $level ); ?>">
								<span class="scvx-severity__count"><?php echo esc_html( number_format_i18n( (int) $by_severity[ $level ] ) ); ?></span>
								<span class="scvx-severity__label"><?php echo esc_html( $level_label ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
					<div class="scvx-card__footer"><a href="<?php echo esc_url( $this->issues_url() ); ?>" class="scvx-link"><?php esc_html_e( 'View all issues', 'scanvexa-seo' ); ?> →</a></div>
				</section>

				<?php
				$google_data = $plugin->get( 'google.data' );
				$google_sc   = $google_data ? ( $google_data->cached()['search_console'] ?? null ) : null;
				?>
				<?php if ( $can_manage || is_array( $google_sc ) ) : ?>
				<section class="scvx-card<?php echo $google_connected ? '' : ' scvx-card--cta'; ?>" aria-labelledby="scvx-card-google">
					<div class="scvx-card__header">
						<span class="dashicons dashicons-chart-area" aria-hidden="true"></span>
						<h3 class="scvx-card__title" id="scvx-card-google"><?php esc_html_e( 'Google Search Console', 'scanvexa-seo' ); ?></h3>
					</div>
					<?php if ( is_array( $google_sc ) ) : ?>
						<?php $gt = $google_sc['totals']; ?>
						<p class="scvx-card__description">
							<?php
							/* translators: 1: start date, 2: end date */
							echo esc_html( sprintf( __( '%1$s to %2$s', 'scanvexa-seo' ), $google_sc['range']['start'], $google_sc['range']['end'] ) );
							?>
						</p>
						<dl class="scvx-kv">
							<div><dt><?php esc_html_e( 'Clicks', 'scanvexa-seo' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $gt['clicks'] ) ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Impressions', 'scanvexa-seo' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $gt['impressions'] ) ); ?></dd></div>
							<div><dt><?php esc_html_e( 'CTR', 'scanvexa-seo' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $gt['ctr'] * 100, 1 ) ); ?>%</dd></div>
							<div><dt><?php esc_html_e( 'Avg. position', 'scanvexa-seo' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $gt['position'], 1 ) ); ?></dd></div>
						</dl>
						<?php if ( $can_manage ) : ?>
							<div class="scvx-card__footer"><a href="<?php echo esc_url( $this->settings_url( 'google' ) ); ?>" class="scvx-link"><?php esc_html_e( 'Queries, pages and opportunities', 'scanvexa-seo' ); ?> →</a></div>
						<?php endif; ?>
					<?php elseif ( $google_connected ) : ?>
						<p class="scvx-card__description"><?php esc_html_e( 'Connected, but no data has been loaded yet. Choose a property and refresh the data.', 'scanvexa-seo' ); ?></p>
						<a class="scvx-button scvx-button--secondary" href="<?php echo esc_url( $this->settings_url( 'google' ) ); ?>"><?php esc_html_e( 'Choose property', 'scanvexa-seo' ); ?></a>
					<?php else : ?>
						<p class="scvx-card__description"><?php esc_html_e( 'See real clicks, queries and page views, plus PageSpeed. Read-only, optional, and every request is listed under Data sharing.', 'scanvexa-seo' ); ?></p>
						<?php $google_conn = $plugin->get( 'google.connection' ); ?>
						<?php if ( $google_conn && $google_conn->broker_available() ) : ?>
							<a class="scvx-button scvx-button--primary" href="<?php echo esc_url( $google_conn->broker_connect_url() ); ?>"><span class="dashicons dashicons-google" aria-hidden="true"></span><?php esc_html_e( 'Sign in with Google', 'scanvexa-seo' ); ?></a>
						<?php elseif ( $google_conn && Credentials::has_oauth_client() ) : ?>
							<a class="scvx-button scvx-button--primary" href="<?php echo esc_url( $google_conn->connect_url() ); ?>"><span class="dashicons dashicons-google" aria-hidden="true"></span><?php esc_html_e( 'Connect with Google', 'scanvexa-seo' ); ?></a>
						<?php else : ?>
							<a class="scvx-button scvx-button--primary" href="<?php echo esc_url( $this->settings_url( 'google' ) ); ?>"><?php esc_html_e( 'Set up Google connection', 'scanvexa-seo' ); ?></a>
						<?php endif; ?>
					<?php endif; ?>
				</section>
				<?php endif; ?>

				<?php if ( $can_manage || $ai_configured ) : ?>
				<section class="scvx-card" aria-labelledby="scvx-card-ai">
					<div class="scvx-card__header">
						<span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
						<h3 class="scvx-card__title" id="scvx-card-ai"><?php esc_html_e( 'AI usage (last 30 days)', 'scanvexa-seo' ); ?></h3>
					</div>
					<?php if ( ! $ai_configured ) : ?>
						<p class="scvx-card__description"><?php esc_html_e( 'Connect an AI provider to start generating titles, meta descriptions, ALT text and more.', 'scanvexa-seo' ); ?></p>
						<a class="scvx-button scvx-button--secondary" href="<?php echo esc_url( $this->settings_url( 'ai' ) ); ?>"><?php esc_html_e( 'Connect AI provider', 'scanvexa-seo' ); ?></a>
					<?php else : ?>
						<dl class="scvx-kv">
							<div><dt><?php esc_html_e( 'Requests', 'scanvexa-seo' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $usage_summary['requests'] ) ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Tokens', 'scanvexa-seo' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $usage_summary['tokens'] ) ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Est. cost', 'scanvexa-seo' ); ?></dt><dd>$<?php echo esc_html( number_format( (float) $usage_summary['cost'], 2 ) ); ?></dd></div>
						</dl>
						<?php if ( $usage_summary['unpriced'] > 0 ) : ?>
							<p class="scvx-card__description">
								<?php
								/* translators: %s: number of AI requests */
								echo esc_html( sprintf( _n( 'The cost of %s request is not included, because the price of its model is not known.', 'The cost of %s requests is not included, because the price of their model is not known.', $usage_summary['unpriced'], 'scanvexa-seo' ), number_format_i18n( $usage_summary['unpriced'] ) ) );
								?>
							</p>
						<?php endif; ?>
						<?php if ( $can_manage ) : ?>
							<div class="scvx-card__footer"><a href="<?php echo esc_url( $this->settings_url( 'privacy' ) ); ?>" class="scvx-link"><?php esc_html_e( 'See what is sent to AI providers', 'scanvexa-seo' ); ?> →</a></div>
						<?php endif; ?>
					<?php endif; ?>
				</section>
				<?php endif; ?>
			</div>

			<?php
			$activity           = $auditor ? $auditor->get_recent_activity( 5 ) : array();
			?>
			<?php
			// Real stored scan scores, oldest first, for the trend chart.
			$trend = array();
			foreach ( array_reverse( $auditor ? $auditor->get_scan_history( 10 ) : array() ) as $past_scan ) {
				$past_summary = json_decode( (string) ( $past_scan['results_summary'] ?? '' ), true );
				if ( 'completed' === ( $past_scan['status'] ?? '' ) && is_array( $past_summary ) && isset( $past_summary['overall'] ) ) {
					$trend[] = max( 0, min( 100, (int) $past_summary['overall'] ) );
				}
			}
			$trend_count = count( $trend );
			?>
			<h2 class="scvx-section-heading"><?php esc_html_e( 'History', 'scanvexa-seo' ); ?></h2>
			<div class="scvx-cards">
				<section class="scvx-card" aria-labelledby="scvx-card-trend">
					<div class="scvx-card__header">
						<span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
						<h3 class="scvx-card__title" id="scvx-card-trend"><?php esc_html_e( 'Score trend', 'scanvexa-seo' ); ?></h3>
					</div>
					<?php if ( $trend_count < 2 ) : ?>
						<p class="scvx-card__description">
							<?php
							echo 0 === $trend_count
								? esc_html__( 'No completed scans yet. After your second scan, a chart of how your health score changes over time appears here.', 'scanvexa-seo' )
								: esc_html__( 'One scan is complete. Run another scan after you fix some issues and the chart will show whether your score improved.', 'scanvexa-seo' );
							?>
						</p>
					<?php else : ?>
						<?php
						$width  = 320;
						$height = 96;
						$pad    = 8;
						$points = array();
						foreach ( $trend as $i => $point_score ) {
							$px       = $pad + ( $width - 2 * $pad ) * $i / ( $trend_count - 1 );
							$py       = $pad + ( $height - 2 * $pad ) * ( 100 - $point_score ) / 100;
							$points[] = array( round( $px, 1 ), round( $py, 1 ) );
						}
						$line   = implode( ' ', array_map( static fn( $p ) => $p[0] . ',' . $p[1], $points ) );
						$delta  = $trend[ $trend_count - 1 ] - $trend[ $trend_count - 2 ];
						$last   = $points[ $trend_count - 1 ];
						$y_good = $pad + ( $height - 2 * $pad ) * 0.2;
						$y_ok   = $pad + ( $height - 2 * $pad ) * 0.5;
						?>
						<p class="scvx-metric">
							<?php echo esc_html( (string) $trend[ $trend_count - 1 ] ); ?>
							<small>
								<?php
								if ( 0 === $delta ) {
									esc_html_e( 'no change since the previous scan', 'scanvexa-seo' );
								} else {
									echo esc_html(
										sprintf(
											/* translators: %s: signed point change, e.g. +4 or -3 */
											_n( '%s point since the previous scan', '%s points since the previous scan', abs( $delta ), 'scanvexa-seo' ),
											( $delta > 0 ? '+' : '−' ) . abs( $delta )
										)
									);
								}
								?>
							</small>
						</p>
						<svg class="scvx-trend" viewBox="0 0 <?php echo (int) $width; ?> <?php echo (int) $height; ?>" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: comma-separated scores, oldest first */ __( 'Health score over the last scans, oldest first: %s', 'scanvexa-seo' ), implode( ', ', $trend ) ) ); ?>" focusable="false">
							<line class="scvx-trend__grid" x1="<?php echo (int) $pad; ?>" x2="<?php echo (int) ( $width - $pad ); ?>" y1="<?php echo esc_attr( (string) $y_good ); ?>" y2="<?php echo esc_attr( (string) $y_good ); ?>" />
							<line class="scvx-trend__grid" x1="<?php echo (int) $pad; ?>" x2="<?php echo (int) ( $width - $pad ); ?>" y1="<?php echo esc_attr( (string) $y_ok ); ?>" y2="<?php echo esc_attr( (string) $y_ok ); ?>" />
							<polyline class="scvx-trend__line" points="<?php echo esc_attr( $line ); ?>" />
							<circle class="scvx-trend__dot" cx="<?php echo esc_attr( (string) $last[0] ); ?>" cy="<?php echo esc_attr( (string) $last[1] ); ?>" r="4" />
						</svg>
						<p class="scvx-field__help">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of scans in the chart */
									_n( 'Last %d completed scan. Dashed lines mark 80 (good) and 50 (needs work).', 'Last %d completed scans. Dashed lines mark 80 (good) and 50 (needs work).', $trend_count, 'scanvexa-seo' ),
									$trend_count
								)
							);
							?>
						</p>
					<?php endif; ?>
				</section>


				<section class="scvx-card" aria-labelledby="scvx-card-activity">
					<div class="scvx-card__header">
						<span class="dashicons dashicons-list-view" aria-hidden="true"></span>
						<h3 class="scvx-card__title" id="scvx-card-activity"><?php esc_html_e( 'Recent activity', 'scanvexa-seo' ); ?></h3>
					</div>
					<?php if ( empty( $activity ) ) : ?>
						<p class="scvx-card__description"><?php esc_html_e( 'Nothing yet. Scans and fixes you approve will be listed here.', 'scanvexa-seo' ); ?></p>
					<?php else : ?>
						<ul class="scvx-activity-list">
							<?php foreach ( $activity as $entry ) : ?>
								<?php $entry_ts = strtotime( (string) $entry['created_at'] . ' UTC' ); ?>
								<li>
									<?php echo esc_html( (string) $entry['description'] ); ?>
									<span class="description">
										<?php
										printf(
											/* translators: %s: human-readable time difference */
											esc_html__( '%s ago', 'scanvexa-seo' ),
											esc_html( human_time_diff( $entry_ts ? $entry_ts : time() ) )
										);
										?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			</div>
		</div>
		<?php
	}
}
