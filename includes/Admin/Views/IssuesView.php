<?php
/**
 * SEO findings: filterable, searchable, paginated, with evidence, a
 * recommendation, a confidence rating, and dismiss/reopen controls.
 *
 * @package Scvx\Admin\Views
 */

namespace Scvx\Admin\Views;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;
use Scvx\SEO\Audit\SiteAuditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class IssuesView implements View {

	public function render(): void {
		( new HeaderPartial( 'dashboard' ) )->render();

		$plugin       = Plugin::instance();
		$auditor      = $plugin->get( 'seo.auditor' );
		$providers    = $plugin->get( 'ai.providers' );
		$capabilities = $plugin->get( 'capabilities' );

		$ai_configured = $providers ? $providers->is_configured() : false;
		$can_use_ai    = $capabilities ? $capabilities->current_user_can( 'use_ai_generation' ) : current_user_can( 'edit_posts' );

		$severity_labels = array(
			'high'   => __( 'High', 'scanvexa-seo' ),
			'medium' => __( 'Medium', 'scanvexa-seo' ),
			'low'    => __( 'Low', 'scanvexa-seo' ),
		);
		$category_labels = array(
			'technical' => __( 'Technical SEO', 'scanvexa-seo' ),
			'on_page'   => __( 'On-Page SEO', 'scanvexa-seo' ),
			'content'   => __( 'Content', 'scanvexa-seo' ),
			'schema'    => __( 'Schema', 'scanvexa-seo' ),
			'images'    => __( 'Images', 'scanvexa-seo' ),
			'geo'       => __( 'AI-search readiness', 'scanvexa-seo' ),
		);
		$status_labels   = array(
			'open'      => __( 'Open', 'scanvexa-seo' ),
			'dismissed' => __( 'Dismissed', 'scanvexa-seo' ),
			'resolved'  => __( 'Resolved', 'scanvexa-seo' ),
			'all'       => __( 'All', 'scanvexa-seo' ),
		);
		$confidence_labels = array(
			'high'   => __( 'High confidence', 'scanvexa-seo' ),
			'medium' => __( 'Medium confidence', 'scanvexa-seo' ),
			'low'    => __( 'Low confidence', 'scanvexa-seo' ),
		);

		// Filters come from the query string (read-only, no state change).
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$severity = isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$category = isset( $_GET['category'] ) ? sanitize_key( wp_unslash( $_GET['category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$status   = isset( $status_labels[ $status ] ) ? $status : 'open';
		$severity = isset( $severity_labels[ $severity ] ) ? $severity : '';
		$category = isset( $category_labels[ $category ] ) ? $category : '';

		$filters = array(
			'status'   => $status,
			'severity' => $severity,
			'category' => $category,
			'search'   => $search,
		);

		$per_page     = 20;
		$current_page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$total        = $auditor ? $auditor->count_issues( $filters ) : 0;
		$total_pages  = max( 1, (int) ceil( $total / $per_page ) );
		$current_page = min( $current_page, $total_pages );
		$issues       = $auditor ? $auditor->query_issues( $filters + array( 'limit' => $per_page, 'offset' => ( $current_page - 1 ) * $per_page ) ) : array();

		$base_url = add_query_arg(
			array_filter(
				array(
					'page'     => Menu::DASHBOARD_SLUG,
					'view'     => 'issues',
					'status'   => 'open' === $status ? '' : $status,
					'severity' => $severity,
					'category' => $category,
					's'        => $search,
				)
			),
			admin_url( 'admin.php' )
		);
		$is_filtered = '' !== $severity || '' !== $category || '' !== $search || 'open' !== $status;
		?>
		<div class="scvx-page">

			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ) ); ?>" class="scvx-link">
					← <?php esc_html_e( 'Back to dashboard', 'scanvexa-seo' ); ?>
				</a>
			</p>

			<div class="scvx-card">
				<div class="scvx-card__header">
					<h3 class="scvx-card__title">
						<?php
						printf(
							/* translators: 1: status label, 2: number of matching issues */
							esc_html__( '%1$s issues (%2$s)', 'scanvexa-seo' ),
							esc_html( $status_labels[ $status ] ),
							esc_html( number_format_i18n( $total ) )
						);
						?>
					</h3>
				</div>

				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="scvx-issues-filters">
					<input type="hidden" name="page" value="<?php echo esc_attr( Menu::DASHBOARD_SLUG ); ?>" />
					<input type="hidden" name="view" value="issues" />

					<label for="scvx-filter-status"><?php esc_html_e( 'Status', 'scanvexa-seo' ); ?></label>
					<select id="scvx-filter-status" name="status">
						<?php foreach ( $status_labels as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>

					<label for="scvx-filter-severity"><?php esc_html_e( 'Severity', 'scanvexa-seo' ); ?></label>
					<select id="scvx-filter-severity" name="severity">
						<option value=""><?php esc_html_e( 'Any', 'scanvexa-seo' ); ?></option>
						<?php foreach ( $severity_labels as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $severity, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>

					<label for="scvx-filter-category"><?php esc_html_e( 'Category', 'scanvexa-seo' ); ?></label>
					<select id="scvx-filter-category" name="category">
						<option value=""><?php esc_html_e( 'Any', 'scanvexa-seo' ); ?></option>
						<?php foreach ( $category_labels as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $category, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>

					<label for="scvx-filter-search"><?php esc_html_e( 'Search', 'scanvexa-seo' ); ?></label>
					<input type="search" id="scvx-filter-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Issue or page title', 'scanvexa-seo' ); ?>" />

					<button type="submit" class="scvx-button scvx-button--secondary"><?php esc_html_e( 'Filter', 'scanvexa-seo' ); ?></button>
					<?php if ( $is_filtered ) : ?>
						<a class="scvx-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG . '&view=issues' ) ); ?>"><?php esc_html_e( 'Reset', 'scanvexa-seo' ); ?></a>
					<?php endif; ?>
				</form>

				<?php if ( empty( $issues ) ) : ?>
					<p class="scvx-card__description">
						<?php
						if ( $is_filtered ) {
							esc_html_e( 'No issues match these filters.', 'scanvexa-seo' );
						} else {
							esc_html_e( 'No open issues. Run an SEO scan from the dashboard to check your site.', 'scanvexa-seo' );
						}
						?>
					</p>
				<?php else : ?>
					<table class="widefat striped scvx-issues-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Severity', 'scanvexa-seo' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Issue', 'scanvexa-seo' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Page', 'scanvexa-seo' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Category', 'scanvexa-seo' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Detected', 'scanvexa-seo' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Action', 'scanvexa-seo' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $issues as $issue ) : ?>
								<?php
								$row_severity = (string) $issue['severity'];
								$object_id    = (int) $issue['object_id'];
								$edit_link    = $object_id ? get_edit_post_link( $object_id ) : '';
								$obj_title    = $object_id ? get_the_title( $object_id ) : '';
								$ai_field     = SiteAuditor::ai_fix_field( (string) $issue['issue_type'] );
								$row_status   = (string) $issue['status'];
								$details      = json_decode( (string) ( $issue['meta'] ?? '' ), true );
								$details      = is_array( $details ) ? $details : array();
								$can_edit     = $object_id ? current_user_can( 'edit_post', $object_id ) : current_user_can( 'edit_posts' );
								$detected_ts  = strtotime( (string) $issue['detected_at'] . ' UTC' );
								?>
								<tr>
									<td>
										<span class="scvx-issue-severity scvx-issue-severity--<?php echo esc_attr( $row_severity ); ?>">
											<?php echo esc_html( $severity_labels[ $row_severity ] ?? $row_severity ); ?>
										</span>
									</td>
									<td>
										<strong><?php echo esc_html( (string) $issue['title'] ); ?></strong>
										<?php if ( 'open' !== $row_status ) : ?>
											<span class="scvx-issue-status-badge"><?php echo esc_html( $status_labels[ $row_status ] ?? $row_status ); ?></span>
										<?php endif; ?>
										<?php if ( ! empty( $issue['description'] ) ) : ?>
											<br><span class="description"><?php echo esc_html( (string) $issue['description'] ); ?></span>
										<?php endif; ?>
										<?php $this->render_details( $details, $confidence_labels ); ?>
									</td>
									<td>
										<?php if ( $edit_link ) : ?>
											<a href="<?php echo esc_url( $edit_link ); ?>"><?php echo esc_html( '' !== $obj_title ? $obj_title : '#' . $object_id ); ?></a>
										<?php elseif ( $object_id ) : ?>
											<?php echo esc_html( '' !== $obj_title ? $obj_title : '#' . $object_id ); ?>
										<?php else : ?>
											—
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $category_labels[ $issue['category'] ] ?? (string) $issue['category'] ); ?></td>
									<td>
										<span title="<?php echo esc_attr( (string) $issue['detected_at'] . ' UTC' ); ?>">
											<?php
											printf(
												/* translators: %s: human-readable time difference */
												esc_html__( '%s ago', 'scanvexa-seo' ),
												esc_html( human_time_diff( $detected_ts ? $detected_ts : time() ) )
											);
											?>
										</span>
									</td>
									<td class="scvx-issue-action">
										<?php if ( 'open' === $row_status && $ai_field && $object_id && $can_use_ai && $can_edit ) : ?>
											<?php if ( $ai_configured ) : ?>
												<button type="button" class="scvx-button scvx-button--secondary scvx-fix-issue" data-issue-id="<?php echo esc_attr( (string) $issue['id'] ); ?>">
													<span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
													<?php esc_html_e( 'Fix with AI', 'scanvexa-seo' ); ?>
												</button>
											<?php else : ?>
												<a class="scvx-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '&tab=ai' ) ); ?>">
													<?php esc_html_e( 'Connect AI to fix', 'scanvexa-seo' ); ?>
												</a>
											<?php endif; ?>
										<?php elseif ( $edit_link && 'open' === $row_status ) : ?>
											<a class="scvx-link" href="<?php echo esc_url( $edit_link ); ?>"><?php esc_html_e( 'Edit page', 'scanvexa-seo' ); ?></a>
										<?php endif; ?>

										<?php if ( 'open' === $row_status && $can_edit ) : ?>
											<button type="button" class="scvx-link-button scvx-issue-status" data-issue-id="<?php echo esc_attr( (string) $issue['id'] ); ?>" data-status="dismissed">
												<?php esc_html_e( 'Dismiss', 'scanvexa-seo' ); ?>
											</button>
										<?php elseif ( 'dismissed' === $row_status && $can_edit ) : ?>
											<button type="button" class="scvx-link-button scvx-issue-status" data-issue-id="<?php echo esc_attr( (string) $issue['id'] ); ?>" data-status="open">
												<?php esc_html_e( 'Reopen', 'scanvexa-seo' ); ?>
											</button>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<?php if ( $total_pages > 1 ) : ?>
						<div class="tablenav"><div class="tablenav-pages">
							<?php
							echo wp_kses_post(
								paginate_links(
									array(
										'base'    => add_query_arg( 'paged', '%#%', $base_url ),
										'format'  => '',
										'current' => $current_page,
										'total'   => $total_pages,
									)
								)
							);
							?>
						</div></div>
					<?php endif; ?>
				<?php endif; ?>
			</div>

		</div>
		<?php
	}

	/**
	 * Evidence, recommendation and confidence for one finding.
	 *
	 * @param array<string,mixed>  $details
	 * @param array<string,string> $confidence_labels
	 */
	private function render_details( array $details, array $confidence_labels ): void {
		$lists = array(
			'images'      => __( 'Images', 'scanvexa-seo' ),
			'links'       => __( 'Links', 'scanvexa-seo' ),
			'headings'    => __( 'Headings', 'scanvexa-seo' ),
			'shared_with' => __( 'Also used by', 'scanvexa-seo' ),
		);

		$recommendation = (string) ( $details['recommendation'] ?? '' );
		$confidence     = (string) ( $details['confidence'] ?? '' );
		$limitations    = (string) ( $details['limitations'] ?? '' );

		$has_lists = false;
		foreach ( array_keys( $lists ) as $key ) {
			if ( ! empty( $details[ $key ] ) && is_array( $details[ $key ] ) ) {
				$has_lists = true;
			}
		}

		if ( '' === $recommendation && ! $has_lists ) {
			return;
		}
		?>
		<details class="scvx-issue-details">
			<summary><?php esc_html_e( 'Evidence and recommendation', 'scanvexa-seo' ); ?></summary>

			<?php foreach ( $lists as $key => $label ) : ?>
				<?php if ( ! empty( $details[ $key ] ) && is_array( $details[ $key ] ) ) : ?>
					<p class="scvx-issue-details__label"><strong><?php echo esc_html( $label ); ?></strong></p>
					<ul class="scvx-issue-details__list">
						<?php foreach ( $details[ $key ] as $item ) : ?>
							<li>
								<?php
								if ( is_array( $item ) ) {
									$text = (string) ( $item['title'] ?? '' );
									echo esc_html( '' !== $text ? $text : '#' . (string) ( $item['id'] ?? '' ) );
								} else {
									echo esc_html( (string) $item );
								}
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endforeach; ?>

			<?php if ( '' !== $recommendation ) : ?>
				<p><strong><?php esc_html_e( 'Recommended fix:', 'scanvexa-seo' ); ?></strong> <?php echo esc_html( $recommendation ); ?></p>
			<?php endif; ?>

			<?php if ( '' !== $confidence ) : ?>
				<p class="description">
					<strong><?php echo esc_html( $confidence_labels[ $confidence ] ?? $confidence ); ?>.</strong>
					<?php echo esc_html( $limitations ); ?>
				</p>
			<?php endif; ?>
		</details>
		<?php
	}
}
