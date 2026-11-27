<?php
/**
 * "Content Refresh" admin screen.
 *
 * @package Scvx\Modules\ContentDecay
 */

namespace Scvx\Modules\ContentDecay;

use Scvx\Admin\Views\HeaderPartial;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DecayView {

	private const PER_PAGE = 20;

	/** @var array<string,string> */
	private array $return = array();

	/**
	 * @return array<string,string>
	 */
	public static function reasons(): array {
		return array(
			'not_updated_2y'        => __( 'Not updated in over 2 years', 'scanvexa-seo' ),
			'not_updated_1y'        => __( 'Not updated in over a year', 'scanvexa-seo' ),
			'not_updated_6m'        => __( 'Not updated in over 6 months', 'scanvexa-seo' ),
			'old_post'              => __( 'Published over 3 years ago', 'scanvexa-seo' ),
			'old_year_title'        => __( 'Title mentions a past year', 'scanvexa-seo' ),
			'old_year_content_many' => __( 'Mentions past years several times', 'scanvexa-seo' ),
			'old_year_content'      => __( 'Mentions a past year', 'scanvexa-seo' ),
			'thin'                  => __( 'Very short (under 300 words)', 'scanvexa-seo' ),
			'short'                 => __( 'Short (under 600 words)', 'scanvexa-seo' ),
			'no_internal_links'     => __( 'Links to no other page on your site', 'scanvexa-seo' ),
			'broken_patterns'       => __( 'Looks like it has broken or placeholder links', 'scanvexa-seo' ),
			'clicks_down_big'       => __( 'Search clicks dropped sharply', 'scanvexa-seo' ),
			'clicks_down'           => __( 'Search clicks are falling', 'scanvexa-seo' ),
			'impressions_down'      => __( 'Search impressions dropped', 'scanvexa-seo' ),
		);
	}

	public function render(): void {
		( new HeaderPartial( 'dashboard' ) )->render();

		$view  = isset( $_GET['view'] ) && 'hidden' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'hidden' : 'active'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$level = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$level = in_array( $level, array( 'high', 'medium', 'low' ), true ) ? $level : '';
		$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$this->return = array_filter( array( 'view' => $view, 'level' => $level, 'type' => $type ) );

		$data    = get_option( DecayCollector::RESULTS, array() );
		$rows    = is_array( $data ) && is_array( $data['rows'] ?? null ) ? $data['rows'] : array();
		$running = is_array( get_option( DecayCollector::STATE ) );
		$hidden  = $this->hidden_state( array_keys( $rows ) );
		$now     = time();

		$visible = array();
		$hid     = 0;
		foreach ( $rows as $id => $row ) {
			$is_hidden = isset( $hidden[ $id ] );
			if ( $is_hidden ) {
				++$hid;
			}
			if ( ( 'hidden' === $view ) !== $is_hidden ) {
				continue;
			}
			$visible[ $id ] = $row;
		}

		$counts = array( 'high' => 0, 'medium' => 0, 'low' => 0 );
		foreach ( $visible as $row ) {
			++$counts[ FreshnessScorer::level( (int) $row['s'] ) ];
		}
		$declining = count( array_filter( $visible, static fn( $r ) => ! empty( $r['dc'] ) ) );

		$types = array_unique( wp_list_pluck( $visible, 'pt' ) );
		sort( $types );

		$list = array_filter(
			$visible,
			static function ( $row ) use ( $level, $type, $search ) {
				if ( $level && FreshnessScorer::level( (int) $row['s'] ) !== $level ) {
					return false;
				}
				if ( $type && $row['pt'] !== $type ) {
					return false;
				}
				return '' === $search || false !== stripos( (string) $row['t'], $search );
			}
		);
		uasort( $list, static fn( $a, $b ) => array( $b['s'], $a['md'] ) <=> array( $a['s'], $b['md'] ) );

		$total = count( $list );
		$slice = array_slice( $list, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE, true );
		$notice = isset( $_GET['scvx_notice'] ) ? sanitize_key( wp_unslash( $_GET['scvx_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base   = add_query_arg(
			array_filter( array( 'page' => ContentDecayModule::SLUG, 'view' => $view, 'level' => $level, 'type' => $type, 's' => $search ) ),
			admin_url( 'admin.php' )
		);
		$gsc    = is_array( $data ) ? (string) ( $data['gsc'] ?? 'off' ) : 'off';
		?>
		<div class="scvx-page scvx-decay">

			<?php $this->notice( $notice ); ?>

			<div class="scvx-card">
				<div class="scvx-card__header">
					<h3 class="scvx-card__title"><?php esc_html_e( 'Content Refresh', 'scanvexa-seo' ); ?></h3>
				</div>
				<p class="scvx-field__help"><?php esc_html_e( 'Finds posts and pages that are going stale or losing search traffic, ranked by how urgently they need a refresh. Each score comes with the reasons behind it.', 'scanvexa-seo' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-decay__recalc">
					<input type="hidden" name="action" value="scvx_decay_recalc" />
					<?php wp_nonce_field( ContentDecayModule::NONCE ); ?>
					<button type="submit" class="scvx-button scvx-button--primary" <?php disabled( $running ); ?>><?php esc_html_e( 'Recalculate now', 'scanvexa-seo' ); ?></button>
					<span class="scvx-field__help">
						<?php
						if ( $running ) {
							esc_html_e( 'A recalculation is running in the background. Refresh this page in a minute.', 'scanvexa-seo' );
						} elseif ( ! empty( $data['generated'] ) ) {
							/* translators: 1: time ago, 2: number of posts checked */
							echo esc_html( sprintf( __( 'Last checked %1$s ago (%2$s items). Recalculated weekly.', 'scanvexa-seo' ), human_time_diff( (int) $data['generated'], $now ), number_format_i18n( (int) ( $data['scanned'] ?? 0 ) ) ) );
						} else {
							esc_html_e( 'Not calculated yet. It runs weekly, or press the button to run it now.', 'scanvexa-seo' );
						}
						?>
					</span>
				</form>
				<p class="scvx-field__help"><?php echo esc_html( $this->gsc_note( $gsc ) ); ?></p>
			</div>

			<div class="scvx-grid scvx-grid--cards">
				<?php
				$this->stat( __( 'High risk', 'scanvexa-seo' ), number_format_i18n( $counts['high'] ), __( 'Score 60 or more', 'scanvexa-seo' ), $counts['high'] ? 'poor' : 'good' );
				$this->stat( __( 'Medium risk', 'scanvexa-seo' ), number_format_i18n( $counts['medium'] ), __( 'Score 35 to 59', 'scanvexa-seo' ), $counts['medium'] ? 'ok' : 'good' );
				$this->stat( __( 'Declining in search', 'scanvexa-seo' ), number_format_i18n( $declining ), __( 'Clicks or impressions are down', 'scanvexa-seo' ), $declining ? 'poor' : '' );
				$this->stat( __( 'Snoozed or dismissed', 'scanvexa-seo' ), number_format_i18n( $hid ), __( 'Hidden from the main list', 'scanvexa-seo' ) );
				?>
			</div>

			<div class="scvx-card">
				<div class="scvx-toolbar">
					<a class="scvx-pill <?php echo 'active' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . ContentDecayModule::SLUG ) ); ?>"><?php esc_html_e( 'To refresh', 'scanvexa-seo' ); ?></a>
					<a class="scvx-pill <?php echo 'hidden' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . ContentDecayModule::SLUG . '&view=hidden' ) ); ?>"><?php esc_html_e( 'Snoozed / dismissed', 'scanvexa-seo' ); ?></a>
					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="scvx-toolbar__search">
						<input type="hidden" name="page" value="<?php echo esc_attr( ContentDecayModule::SLUG ); ?>" />
						<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>" />
						<label class="screen-reader-text" for="scvx-decay-level"><?php esc_html_e( 'Risk level', 'scanvexa-seo' ); ?></label>
						<select name="level" id="scvx-decay-level">
							<option value=""><?php esc_html_e( 'All risk levels', 'scanvexa-seo' ); ?></option>
							<option value="high" <?php selected( $level, 'high' ); ?>><?php esc_html_e( 'High', 'scanvexa-seo' ); ?></option>
							<option value="medium" <?php selected( $level, 'medium' ); ?>><?php esc_html_e( 'Medium', 'scanvexa-seo' ); ?></option>
							<option value="low" <?php selected( $level, 'low' ); ?>><?php esc_html_e( 'Low', 'scanvexa-seo' ); ?></option>
						</select>
						<label class="screen-reader-text" for="scvx-decay-type"><?php esc_html_e( 'Content type', 'scanvexa-seo' ); ?></label>
						<select name="type" id="scvx-decay-type">
							<option value=""><?php esc_html_e( 'All types', 'scanvexa-seo' ); ?></option>
							<?php foreach ( $types as $t ) : ?>
								<option value="<?php echo esc_attr( $t ); ?>" <?php selected( $type, $t ); ?>><?php echo esc_html( $this->type_label( $t ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<label class="screen-reader-text" for="scvx-decay-search"><?php esc_html_e( 'Search titles', 'scanvexa-seo' ); ?></label>
						<input type="search" id="scvx-decay-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search title', 'scanvexa-seo' ); ?>" />
						<button type="submit" class="scvx-button"><?php esc_html_e( 'Filter', 'scanvexa-seo' ); ?></button>
					</form>
				</div>

				<?php if ( ! $slice ) : ?>
					<div class="scvx-empty">
						<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						<p><strong>
							<?php
							if ( empty( $data['generated'] ) ) {
								esc_html_e( 'Nothing calculated yet.', 'scanvexa-seo' );
							} elseif ( 'hidden' === $view ) {
								esc_html_e( 'Nothing snoozed or dismissed.', 'scanvexa-seo' );
							} else {
								esc_html_e( 'No content needs a refresh right now.', 'scanvexa-seo' );
							}
							?>
						</strong></p>
						<p class="scvx-field__help"><?php esc_html_e( 'Pages that look stale or are losing search traffic will appear here after the next check.', 'scanvexa-seo' ); ?></p>
					</div>
				<?php else : ?>
					<div class="scvx-table-wrap">
						<table class="widefat striped scvx-table scvx-decay__table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Title', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Type', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Last updated', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Age', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Risk', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Top reasons', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Clicks change', 'scanvexa-seo' ); ?></th>
									<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'scanvexa-seo' ); ?></span></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $slice as $id => $row ) : ?>
									<?php $this->row( (int) $id, $row, $hidden[ $id ] ?? '', $now ); ?>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php $this->pagination( $total, $paged, $base ); ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function row( int $id, array $row, string $hidden_kind, int $now ): void {
		$level   = FreshnessScorer::level( (int) $row['s'] );
		$labels  = self::reasons();
		$reasons = array();
		foreach ( array_slice( (array) $row['f'], 0, 3 ) as $flag ) {
			if ( isset( $labels[ $flag['key'] ] ) ) {
				/* translators: 1: reason, 2: points */
				$reasons[] = sprintf( __( '%1$s (+%2$d)', 'scanvexa-seo' ), $labels[ $flag['key'] ], (int) $flag['weight'] );
			}
		}
		$edit  = get_edit_post_link( $id, 'raw' );
		$badge = array(
			'high'   => array( 'scvx-badge--warn scvx-decay__high', __( 'High', 'scanvexa-seo' ) ),
			'medium' => array( 'scvx-badge--warn', __( 'Medium', 'scanvexa-seo' ) ),
			'low'    => array( 'scvx-badge--ok', __( 'Low', 'scanvexa-seo' ) ),
		)[ $level ];
		$cc    = $row['cc'] ?? null;
		?>
		<tr>
			<td>
				<?php if ( $edit ) : ?>
					<a class="row-title" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( '' !== $row['t'] ? $row['t'] : __( '(no title)', 'scanvexa-seo' ) ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $row['t'] ); ?>
				<?php endif; ?>
				<?php if ( ! empty( $row['dc'] ) ) : ?>
					<span class="scvx-badge scvx-badge--sm scvx-badge--warn"><?php esc_html_e( 'Declining', 'scanvexa-seo' ); ?></span>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( $this->type_label( (string) $row['pt'] ) ); ?></td>
			<td><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $row['md'] ) ); ?></td>
			<td><?php echo esc_html( human_time_diff( (int) $row['pd'], $now ) ); ?></td>
			<td>
				<span class="scvx-badge <?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] . ' ' . (int) $row['s'] ); ?></span>
			</td>
			<td>
				<?php if ( $reasons ) : ?>
					<ul class="scvx-decay__reasons">
						<?php foreach ( $reasons as $reason ) : ?>
							<li><?php echo esc_html( $reason ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</td>
			<td>
				<?php
				if ( null === $cc ) {
					echo '&mdash;';
				} else {
					echo '<span class="' . ( $cc < 0 ? 'scvx-decay__down' : 'scvx-decay__up' ) . '">' . esc_html( ( $cc > 0 ? '+' : '' ) . number_format_i18n( (float) $cc, 1 ) . '%' ) . '</span>';
				}
				?>
			</td>
			<td class="scvx-decay__actions">
				<?php if ( $edit ) : ?>
					<a class="scvx-link" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit post', 'scanvexa-seo' ); ?></a>
				<?php endif; ?>
				<?php if ( $hidden_kind ) : ?>
					<?php $this->action_button( $id, 'restore', __( 'Restore', 'scanvexa-seo' ) ); ?>
				<?php else : ?>
					<?php $this->action_button( $id, 'review', __( 'Mark as reviewed', 'scanvexa-seo' ), __( 'Hide for 90 days', 'scanvexa-seo' ) ); ?>
					<?php $this->action_button( $id, 'dismiss', __( 'Dismiss', 'scanvexa-seo' ), __( 'Never show again', 'scanvexa-seo' ) ); ?>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private function action_button( int $id, string $op, string $label, string $title = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-decay__inline">
			<input type="hidden" name="action" value="scvx_decay_post" />
			<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>" />
			<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $id ); ?>" />
			<?php
			wp_nonce_field( ContentDecayModule::NONCE );
			foreach ( $this->return as $key => $value ) {
				printf( '<input type="hidden" name="return[%s]" value="%s" />', esc_attr( $key ), esc_attr( $value ) );
			}
			?>
			<button type="submit" class="scvx-link scvx-link-button" <?php echo $title ? 'title="' . esc_attr( $title ) . '"' : ''; ?>><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	private function stat( string $label, string $value, string $hint, string $tone = '' ): void {
		?>
		<div class="scvx-mini-stat">
			<span class="scvx-mini-stat__label"><?php echo esc_html( $label ); ?></span>
			<span class="scvx-mini-stat__value <?php echo $tone ? 'scvx-mini-stat__value--' . esc_attr( $tone ) : ''; ?>"><?php echo esc_html( $value ); ?></span>
			<span class="scvx-mini-stat__hint"><?php echo esc_html( $hint ); ?></span>
		</div>
		<?php
	}

	private function notice( string $code ): void {
		$map = array(
			'done'      => array( 'success', __( 'Recalculated.', 'scanvexa-seo' ) ),
			'running'   => array( 'success', __( 'Started. Large sites finish in the background; refresh in a minute.', 'scanvexa-seo' ) ),
			'reviewed'  => array( 'success', __( 'Marked as reviewed. It is hidden for 90 days.', 'scanvexa-seo' ) ),
			'dismissed' => array( 'success', __( 'Dismissed.', 'scanvexa-seo' ) ),
			'restored'  => array( 'success', __( 'Restored to the list.', 'scanvexa-seo' ) ),
			'error'     => array( 'error', __( 'That did not work. Please try again.', 'scanvexa-seo' ) ),
		);
		if ( ! isset( $map[ $code ] ) ) {
			return;
		}
		printf( '<div class="scvx-notice scvx-notice--%s" role="status">%s</div>', esc_attr( $map[ $code ][0] ), esc_html( $map[ $code ][1] ) );
	}

	public static function gsc_note( string $status ): string {
		return match ( $status ) {
			'ok'          => __( 'Search Console data is included for your top pages by clicks. Other pages are scored on age and content signals only.', 'scanvexa-seo' ),
			'no_previous' => __( 'Search Console is connected, but there is no earlier period to compare against yet. Click and impression changes appear after about a month of weekly checks.', 'scanvexa-seo' ),
			'empty'       => __( 'Search Console is connected but has no page data saved yet. Scores use age and content signals only.', 'scanvexa-seo' ),
			default       => __( 'Google Search Console is not connected, so scores use age and content signals only. Connect it under Integrations to add search traffic trends.', 'scanvexa-seo' ),
		};
	}

	public static function type_label( string $type ): string {
		$obj = get_post_type_object( $type );

		return $obj ? (string) $obj->labels->singular_name : $type;
	}

	/**
	 * Posts currently snoozed or dismissed: id => 'snoozed' | 'dismissed'.
	 *
	 * @param int[] $ids
	 *
	 * @return array<int,string>
	 */
	public static function hidden_state( array $ids ): array {
		global $wpdb;

		if ( ! $ids ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read over postmeta for the listed posts.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN (%s,%s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ContentDecayModule::META_UNTIL,
				ContentDecayModule::META_HIDDEN
			)
		);
		$now = time();
		$out = array();
		foreach ( (array) $rows as $r ) {
			$pid = (int) $r->post_id;
			if ( ContentDecayModule::META_HIDDEN === $r->meta_key && $r->meta_value ) {
				$out[ $pid ] = 'dismissed';
			} elseif ( ContentDecayModule::META_UNTIL === $r->meta_key && (int) $r->meta_value > $now && ! isset( $out[ $pid ] ) ) {
				$out[ $pid ] = 'snoozed';
			}
		}

		return $out;
	}

	private function pagination( int $total, int $paged, string $base ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="scvx-pagination">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', $base ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			)
		);
		echo '</div>';
	}
}
