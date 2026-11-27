<?php
/**
 * "SEO at a glance" widget on the WordPress Dashboard.
 *
 * @package Scvx\Modules\Reports
 */

namespace Scvx\Modules\Reports;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DashboardWidget {

	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	private function allowed(): bool {
		$caps = Plugin::instance()->get( 'capabilities' );

		return $caps && $caps->current_user_can( 'view_dashboard' ) && ReportsOptions::get()['widget'];
	}

	public function add_widget(): void {
		if ( ! $this->allowed() ) {
			return;
		}
		wp_add_dashboard_widget( 'scvx_seo_glance', __( 'SEO at a glance', 'scanvexa-seo' ), array( $this, 'render' ) );
	}

	public function enqueue( string $hook ): void {
		if ( 'index.php' !== $hook || ! $this->allowed() ) {
			return;
		}
		$rel  = 'admin/modules/reports/reports.css';
		$file = SCVX_DIR . $rel;
		wp_enqueue_style( 'scvx-reports', SCVX_URL . $rel, array(), is_readable( $file ) ? (string) filemtime( $file ) : '1' );
	}

	public function render(): void {
		$auditor = Plugin::instance()->get( 'seo.auditor' );
		$summary = $auditor ? $auditor->get_latest_summary() : null;
		$dash    = admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG );
		$issues  = $dash . '&view=issues';
		$last    = $summary['last_scan_at'] ?? null;

		if ( ! $summary || null === ( $summary['overall'] ?? null ) || ! $last ) {
			echo '<div class="scvx-glance scvx-glance--empty"><p>' . esc_html__( 'No scan has run yet, so there is no score to show.', 'scanvexa-seo' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( $dash . '#scvx-run-scan' ) . '">' . esc_html__( 'Run a scan', 'scanvexa-seo' ) . '</a></p></div>';
			return;
		}

		$score = (int) $summary['overall'];
		$band  = AdminBarMenu::band( $score );
		$by    = is_array( $summary['issues_by_severity'] ?? null ) ? $summary['issues_by_severity'] : array();
		$high  = (int) ( $by['high'] ?? 0 );
		$med   = (int) ( $by['medium'] ?? 0 );
		$low   = (int) ( $by['low'] ?? 0 );

		$labels = array(
			'good' => __( 'Good', 'scanvexa-seo' ),
			'ok'   => __( 'Fair', 'scanvexa-seo' ),
			'poor' => __( 'Needs work', 'scanvexa-seo' ),
		);
		?>
		<div class="scvx-glance">
			<div class="scvx-glance__score scvx-glance__score--<?php echo esc_attr( $band ); ?>">
				<span class="scvx-glance__num"><?php echo esc_html( (string) $score ); ?></span>
				<span class="scvx-glance__of">/100</span>
				<span class="scvx-glance__word"><?php echo esc_html( $labels[ $band ] ?? '' ); ?></span>
			</div>
			<ul class="scvx-glance__counts">
				<li><a href="<?php echo esc_url( $issues . '&severity=high' ); ?>"><strong><?php echo esc_html( number_format_i18n( $high ) ); ?></strong> <?php esc_html_e( 'high', 'scanvexa-seo' ); ?></a></li>
				<li><a href="<?php echo esc_url( $issues . '&severity=medium' ); ?>"><strong><?php echo esc_html( number_format_i18n( $med ) ); ?></strong> <?php esc_html_e( 'medium', 'scanvexa-seo' ); ?></a></li>
				<li><a href="<?php echo esc_url( $issues . '&severity=low' ); ?>"><strong><?php echo esc_html( number_format_i18n( $low ) ); ?></strong> <?php esc_html_e( 'low', 'scanvexa-seo' ); ?></a></li>
			</ul>
		</div>
		<p class="scvx-glance__time">
			<?php
			printf(
				/* translators: %s: human-readable time since last scan */
				esc_html__( 'Last scanned %s ago.', 'scanvexa-seo' ),
				esc_html( human_time_diff( (int) strtotime( (string) $last ) ) )
			);
			?>
		</p>
		<?php
		$steps = $this->next_steps( $high, $med, $issues );
		if ( $steps ) :
			?>
			<h3 class="scvx-glance__heading"><?php esc_html_e( 'Next steps', 'scanvexa-seo' ); ?></h3>
			<ol class="scvx-glance__steps">
				<?php foreach ( $steps as $step ) : ?>
					<li><a href="<?php echo esc_url( $step[1] ); ?>"><?php echo esc_html( $step[0] ); ?></a></li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
		<p class="scvx-glance__footer"><a href="<?php echo esc_url( $dash ); ?>"><?php esc_html_e( 'Open the full dashboard', 'scanvexa-seo' ); ?></a></p>
		<?php
	}

	/**
	 * The dashboard's "Next steps" are built inline in DashboardView and are not
	 * callable, so this derives the SEO-related ones from the same scan summary.
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	private function next_steps( int $high, int $med, string $issues_url ): array {
		$steps = array();
		if ( $high > 0 ) {
			/* translators: %d: number of high-severity issues */
			$steps[] = array( sprintf( _n( 'Fix %d high-priority issue', 'Fix %d high-priority issues', $high, 'scanvexa-seo' ), $high ), $issues_url . '&severity=high' );
		}
		if ( $med > 0 ) {
			/* translators: %d: number of medium-severity issues */
			$steps[] = array( sprintf( _n( 'Review %d medium-priority issue', 'Review %d medium-priority issues', $med, 'scanvexa-seo' ), $med ), $issues_url . '&severity=medium' );
		}
		if ( 0 === $high && 0 === $med ) {
			$steps[] = array( __( 'No urgent issues. Run a fresh scan after your next edits.', 'scanvexa-seo' ), admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ) );
		}

		return array_slice( $steps, 0, 3 );
	}
}
