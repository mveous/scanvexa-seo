<?php
/**
 * Link Health admin screen.
 *
 * @package Scvx\Modules\LinkHealth
 */

namespace Scvx\Modules\LinkHealth;

use Scvx\Admin\Views\HeaderPartial;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkHealthView {

	/** @var array<string,string> */
	private array $return = array();

	public function render(): void {
		( new HeaderPartial( 'dashboard' ) )->render();

		$o      = LinkHealthModule::options();
		$stats  = LinkStore::stats();
		$flash  = LinkActions::take_flash();
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status = 'all' === $status || in_array( $status, LinkStore::STATUSES, true ) ? $status : 'all';
		$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type   = in_array( $type, array( 'internal', 'external' ), true ) ? $type : 'all';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per    = 20;

		$this->return = array(
			'status' => $status,
			'type'   => $type,
			's'      => $search,
			'paged'  => (string) $paged,
		);

		$list = LinkStore::list(
			array(
				'status'   => $status,
				'type'     => $type,
				'search'   => $search,
				'per_page' => $per,
				'page'     => $paged,
			)
		);
		$base = add_query_arg(
			array_filter(
				array(
					'page'   => LinkHealthModule::PAGE_SLUG,
					'status' => 'all' === $status ? '' : $status,
					'type'   => 'all' === $type ? '' : $type,
					's'      => $search,
				)
			),
			admin_url( 'admin.php' )
		);
		$by = $stats['by_status'];
		?>
		<div class="scvx-page scvx-linkhealth">

			<?php if ( $flash ) : ?>
				<div class="scvx-notice scvx-notice--<?php echo 'error' === $flash[0] ? 'error' : 'success'; ?>" role="status"><?php echo esc_html( $flash[1] ); ?></div>
			<?php endif; ?>

			<?php if ( ! $o['enabled'] ) : ?>
				<div class="scvx-notice scvx-notice--error" role="status">
					<?php esc_html_e( 'Link Health is turned off. Turn it on in the settings at the bottom of this page to start collecting and checking links.', 'scanvexa-seo' ); ?>
				</div>
			<?php endif; ?>

			<div class="scvx-grid scvx-grid--cards">
				<?php
				$this->stat( __( 'Links tracked', 'scanvexa-seo' ), number_format_i18n( $stats['total'] ), __( 'In published content', 'scanvexa-seo' ) );
				$this->stat( __( 'Broken', 'scanvexa-seo' ), number_format_i18n( $by['broken'] + $by['timeout'] ), __( 'Failed at least twice in a row', 'scanvexa-seo' ), ( $by['broken'] + $by['timeout'] ) > 0 ? 'poor' : 'good' );
				$this->stat( __( 'Redirected', 'scanvexa-seo' ), number_format_i18n( $by['redirect'] ), __( 'Point to a different final URL', 'scanvexa-seo' ), $by['redirect'] > 0 ? 'ok' : '' );
				$this->stat(
					__( 'Last check', 'scanvexa-seo' ),
					$stats['last_checked'] ? esc_html( human_time_diff( strtotime( $stats['last_checked'] . ' UTC' ) ) . ' ' . __( 'ago', 'scanvexa-seo' ) ) : '—',
					$by['unchecked'] > 0 ? sprintf( /* translators: %s: number of links */ __( '%s waiting to be checked', 'scanvexa-seo' ), number_format_i18n( $by['unchecked'] ) ) : __( 'Nothing waiting', 'scanvexa-seo' )
				);
				?>
			</div>

			<div class="scvx-card">
				<div class="scvx-card__header">
					<h3 class="scvx-card__title"><?php esc_html_e( 'Links in your content', 'scanvexa-seo' ); ?></h3>
				</div>

				<div class="scvx-toolbar">
					<?php
					$pills = array(
						'all'       => __( 'All', 'scanvexa-seo' ),
						'broken'    => __( 'Broken', 'scanvexa-seo' ),
						'timeout'   => __( 'Timed out', 'scanvexa-seo' ),
						'redirect'  => __( 'Redirected', 'scanvexa-seo' ),
						'unchecked' => __( 'Unchecked', 'scanvexa-seo' ),
						'ok'        => __( 'Working', 'scanvexa-seo' ),
						'ignored'   => __( 'Ignored', 'scanvexa-seo' ),
					);
					foreach ( $pills as $key => $label ) :
						$n = 'all' === $key ? $stats['total'] : $by[ $key ];
						?>
						<a class="scvx-pill <?php echo $status === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_filter( array( 'page' => LinkHealthModule::PAGE_SLUG, 'status' => 'all' === $key ? '' : $key, 'type' => 'all' === $type ? '' : $type, 's' => $search ) ), admin_url( 'admin.php' ) ) ); ?>">
							<?php echo esc_html( $label . ' (' . number_format_i18n( $n ) . ')' ); ?>
						</a>
					<?php endforeach; ?>

					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="scvx-toolbar__search">
						<input type="hidden" name="page" value="<?php echo esc_attr( LinkHealthModule::PAGE_SLUG ); ?>" />
						<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>" />
						<label class="screen-reader-text" for="scvx-lh-type"><?php esc_html_e( 'Link type', 'scanvexa-seo' ); ?></label>
						<select name="type" id="scvx-lh-type">
							<option value="all" <?php selected( $type, 'all' ); ?>><?php esc_html_e( 'Internal and external', 'scanvexa-seo' ); ?></option>
							<option value="internal" <?php selected( $type, 'internal' ); ?>><?php esc_html_e( 'Internal only', 'scanvexa-seo' ); ?></option>
							<option value="external" <?php selected( $type, 'external' ); ?>><?php esc_html_e( 'External only', 'scanvexa-seo' ); ?></option>
						</select>
						<label class="screen-reader-text" for="scvx-lh-search"><?php esc_html_e( 'Search links', 'scanvexa-seo' ); ?></label>
						<input type="search" id="scvx-lh-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search URL or link text', 'scanvexa-seo' ); ?>" />
						<button type="submit" class="scvx-button"><?php esc_html_e( 'Filter', 'scanvexa-seo' ); ?></button>
					</form>
				</div>

				<?php if ( ! $list['items'] ) : ?>
					<div class="scvx-empty">
						<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
						<p><strong><?php echo ( $search || 'all' !== $status || 'all' !== $type ) ? esc_html__( 'No links match this filter.', 'scanvexa-seo' ) : esc_html__( 'No links collected yet.', 'scanvexa-seo' ); ?></strong></p>
						<p class="scvx-field__help"><?php echo $o['enabled'] ? esc_html__( 'Links appear here as your published content is scanned in the background.', 'scanvexa-seo' ) : esc_html__( 'Turn Link Health on below to scan your content.', 'scanvexa-seo' ); ?></p>
					</div>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-bulkbar" id="scvx-lh-bulk">
						<?php $this->hidden( 'bulk' ); ?>
						<label class="screen-reader-text" for="scvx-lh-bulk-action"><?php esc_html_e( 'Bulk action', 'scanvexa-seo' ); ?></label>
						<select name="bulk" id="scvx-lh-bulk-action">
							<option value=""><?php esc_html_e( 'Bulk actions', 'scanvexa-seo' ); ?></option>
							<option value="recheck"><?php esc_html_e( 'Recheck', 'scanvexa-seo' ); ?></option>
							<option value="ignore"><?php esc_html_e( 'Ignore', 'scanvexa-seo' ); ?></option>
							<option value="delete"><?php esc_html_e( 'Delete from list', 'scanvexa-seo' ); ?></option>
						</select>
						<button type="submit" class="scvx-button"><?php esc_html_e( 'Apply', 'scanvexa-seo' ); ?></button>
					</form>

					<div class="scvx-table-wrap">
						<table class="widefat striped scvx-table">
							<thead>
								<tr>
									<td class="check-column"><input type="checkbox" class="scvx-check-all" aria-label="<?php esc_attr_e( 'Select all', 'scanvexa-seo' ); ?>" /></td>
									<th><?php esc_html_e( 'Link', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Found in', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Status', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Checked', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'scanvexa-seo' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $list['items'] as $row ) : ?>
									<?php $this->row( $row ); ?>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php $this->pagination( $list['total'], $per, $paged, $base ); ?>
				<?php endif; ?>
			</div>

			<?php $this->render_options( $o ); ?>
		</div>
		<?php
	}

	private function stat( string $label, string $value, string $hint, string $tone = '' ): void {
		?>
		<div class="scvx-mini-stat">
			<span class="scvx-mini-stat__label"><?php echo esc_html( $label ); ?></span>
			<span class="scvx-mini-stat__value <?php echo $tone ? 'scvx-mini-stat__value--' . esc_attr( $tone ) : ''; ?>"><?php echo esc_html( html_entity_decode( $value ) ); ?></span>
			<span class="scvx-mini-stat__hint"><?php echo esc_html( $hint ); ?></span>
		</div>
		<?php
	}

	private function hidden( string $op ): void {
		?>
		<input type="hidden" name="action" value="<?php echo esc_attr( LinkActions::ACTION ); ?>" />
		<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>" />
		<?php
		wp_nonce_field( LinkActions::NONCE );
		foreach ( $this->return as $key => $value ) {
			printf( '<input type="hidden" name="return[%s]" value="%s" />', esc_attr( $key ), esc_attr( $value ) );
		}
	}

	/**
	 * A small one-button form for a row action.
	 */
	private function action_button( string $op, int $id, string $label, string $class = 'scvx-link-button', string $confirm = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-lh-inline">
			<?php $this->hidden( $op ); ?>
			<input type="hidden" name="link_id" value="<?php echo esc_attr( (string) $id ); ?>" />
			<button type="submit" class="<?php echo esc_attr( $class ); ?>" <?php echo $confirm ? 'data-scvx-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function row( array $row ): void {
		$id       = (int) $row['id'];
		$status   = (string) $row['status'];
		$post_id  = (int) $row['source_post_id'];
		$labels   = array(
			'unchecked' => __( 'Unchecked', 'scanvexa-seo' ),
			'ok'        => __( 'Working', 'scanvexa-seo' ),
			'broken'    => __( 'Broken', 'scanvexa-seo' ),
			'redirect'  => __( 'Redirect', 'scanvexa-seo' ),
			'timeout'   => __( 'Timed out', 'scanvexa-seo' ),
			'ignored'   => __( 'Ignored', 'scanvexa-seo' ),
		);
		$problem  = in_array( $status, array( 'broken', 'timeout' ), true );
		$can_edit = $post_id && current_user_can( 'edit_post', $post_id );
		?>
		<tr>
			<th class="check-column"><input type="checkbox" form="scvx-lh-bulk" name="ids[]" value="<?php echo esc_attr( (string) $id ); ?>" aria-label="<?php esc_attr_e( 'Select link', 'scanvexa-seo' ); ?>" /></th>
			<td>
				<code class="scvx-path scvx-lh-url"><?php echo esc_html( (string) $row['url'] ); ?></code>
				<span class="scvx-badge scvx-badge--sm scvx-badge--off"><?php echo ! empty( $row['is_internal'] ) ? esc_html__( 'Internal', 'scanvexa-seo' ) : esc_html__( 'External', 'scanvexa-seo' ); ?></span>
				<?php if ( '' !== (string) $row['anchor'] ) : ?>
					<div class="scvx-field__help"><?php echo esc_html( (string) $row['anchor'] ); ?></div>
				<?php endif; ?>
				<?php if ( 'redirect' === $status && ! empty( $row['final_url'] ) ) : ?>
					<div class="scvx-field__help"><?php echo esc_html( sprintf( /* translators: %s: URL */ __( 'Now goes to %s', 'scanvexa-seo' ), (string) $row['final_url'] ) ); ?></div>
				<?php endif; ?>
			</td>
			<td>
				<?php if ( $post_id && get_post( $post_id ) ) : ?>
					<?php if ( $can_edit ) : ?>
						<a class="scvx-link" href="<?php echo esc_url( (string) get_edit_post_link( $post_id ) ); ?>"><?php echo esc_html( '' !== (string) $row['post_title'] ? (string) $row['post_title'] : __( '(no title)', 'scanvexa-seo' ) ); ?></a>
					<?php else : ?>
						<?php echo esc_html( (string) $row['post_title'] ); ?>
					<?php endif; ?>
				<?php else : ?>
					&mdash;
				<?php endif; ?>
			</td>
			<td>
				<span class="scvx-badge scvx-badge--sm <?php echo 'ok' === $status ? 'scvx-badge--ok' : ( $problem ? 'scvx-lh-badge--broken' : ( 'redirect' === $status ? 'scvx-badge--warn' : 'scvx-badge--off' ) ); ?>">
					<?php echo esc_html( $labels[ $status ] ?? $status ); ?>
				</span>
				<?php if ( (int) $row['status_code'] > 0 ) : ?>
					<span class="scvx-field__help"><?php echo esc_html( (string) (int) $row['status_code'] ); ?></span>
				<?php endif; ?>
			</td>
			<td><?php echo $row['last_checked'] ? esc_html( human_time_diff( strtotime( $row['last_checked'] . ' UTC' ) ) . ' ' . __( 'ago', 'scanvexa-seo' ) ) : '&mdash;'; ?></td>
			<td class="scvx-lh-actions">
				<?php
				$this->action_button( 'recheck', $id, __( 'Recheck', 'scanvexa-seo' ) );
				if ( 'ignored' === $status ) {
					$this->action_button( 'unignore', $id, __( 'Stop ignoring', 'scanvexa-seo' ) );
				} else {
					$this->action_button( 'ignore', $id, __( 'Ignore', 'scanvexa-seo' ) );
				}

				if ( $can_edit ) :
					?>
					<details class="scvx-lh-details">
						<summary><?php esc_html_e( 'Fix: replace this link in the post', 'scanvexa-seo' ); ?></summary>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-inline-fix">
							<?php $this->hidden( 'fix' ); ?>
							<input type="hidden" name="link_id" value="<?php echo esc_attr( (string) $id ); ?>" />
							<label class="screen-reader-text" for="scvx-lh-new-<?php echo esc_attr( (string) $id ); ?>"><?php esc_html_e( 'New URL', 'scanvexa-seo' ); ?></label>
							<input type="text" id="scvx-lh-new-<?php echo esc_attr( (string) $id ); ?>" name="new_url" placeholder="https://example.com/new-page" required />
							<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Replace', 'scanvexa-seo' ); ?></button>
						</form>
					</details>
					<?php
					$this->action_button( 'unlink', $id, __( 'Unlink', 'scanvexa-seo' ), 'scvx-link-button', __( 'Remove this link from the page but keep its text?', 'scanvexa-seo' ) );
				endif;

				if ( $problem && ! empty( $row['is_internal'] ) ) :
					?>
					<details class="scvx-lh-details">
						<summary><?php esc_html_e( 'Create redirect', 'scanvexa-seo' ); ?></summary>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-inline-fix">
							<?php $this->hidden( 'create_redirect' ); ?>
							<input type="hidden" name="link_id" value="<?php echo esc_attr( (string) $id ); ?>" />
							<label class="screen-reader-text" for="scvx-lh-red-<?php echo esc_attr( (string) $id ); ?>"><?php esc_html_e( 'Redirect to', 'scanvexa-seo' ); ?></label>
							<input type="text" id="scvx-lh-red-<?php echo esc_attr( (string) $id ); ?>" name="target" placeholder="/send-visitors-here" required />
							<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( '301 redirect', 'scanvexa-seo' ); ?></button>
						</form>
					</details>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private function pagination( int $total, int $per_page, int $current, string $base ): void {
		$pages = (int) ceil( $total / $per_page );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="scvx-pagination">';
		echo wp_kses_post(
			(string) paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', $base ),
					'format'    => '',
					'current'   => $current,
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			)
		);
		echo '</div>';
	}

	/**
	 * @param array{enabled:bool,check_external:bool,excluded:string,max_per_run:int,recheck_days:int} $o
	 */
	private function render_options( array $o ): void {
		$this->return = array();
		?>
		<div class="scvx-card" id="scvx-lh-settings">
			<div class="scvx-card__header">
				<h3 class="scvx-card__title"><?php esc_html_e( 'Link Health settings', 'scanvexa-seo' ); ?></h3>
			</div>
			<p class="scvx-field__help">
				<?php esc_html_e( 'Privacy: internal links are checked inside WordPress with no network request. External links are requested from this server with a short HEAD request (or a one-byte GET). Each request sends only the URL being checked, plus a plain "ScanvexaSEO-LinkChecker" user agent. No post content, visitor data or site data is sent.', 'scanvexa-seo' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
				<?php $this->hidden( 'save_options' ); ?>

				<div class="scvx-field scvx-field--checkbox">
					<label><input type="checkbox" name="enabled" value="1" <?php checked( $o['enabled'] ); ?> /> <?php esc_html_e( 'Turn on Link Health', 'scanvexa-seo' ); ?></label>
					<p class="scvx-field__help"><?php esc_html_e( 'Off by default. When on, published content is scanned in the background and checks run every 15 minutes while links are waiting.', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-field scvx-field--checkbox">
					<label><input type="checkbox" name="check_external" value="1" <?php checked( $o['check_external'] ); ?> /> <?php esc_html_e( 'Check external links (requests are made from your server)', 'scanvexa-seo' ); ?></label>
					<p class="scvx-field__help"><?php esc_html_e( 'Turn this off to check only links to your own site.', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-field">
					<label for="scvx-lh-max"><?php esc_html_e( 'External links checked per run', 'scanvexa-seo' ); ?></label>
					<input type="number" id="scvx-lh-max" name="max_per_run" min="1" max="100" value="<?php echo esc_attr( (string) $o['max_per_run'] ); ?>" />
					<p class="scvx-field__help"><?php esc_html_e( 'Keeps the load on your server and on other sites low. Requests to the same site are spaced about a second apart.', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-field">
					<label for="scvx-lh-days"><?php esc_html_e( 'Recheck every (days)', 'scanvexa-seo' ); ?></label>
					<input type="number" id="scvx-lh-days" name="recheck_days" min="1" max="90" value="<?php echo esc_attr( (string) $o['recheck_days'] ); ?>" />
					<p class="scvx-field__help"><?php esc_html_e( 'A link is only reported as broken after it fails two checks in a row.', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-field">
					<label for="scvx-lh-excluded"><?php esc_html_e( 'Never check these domains', 'scanvexa-seo' ); ?></label>
					<textarea id="scvx-lh-excluded" name="excluded" rows="4" class="large-text code"><?php echo esc_textarea( $o['excluded'] ); ?></textarea>
					<p class="scvx-field__help"><?php esc_html_e( 'One per line, for example example.com. Subdomains are included.', 'scanvexa-seo' ); ?></p>
				</div>

				<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save settings', 'scanvexa-seo' ); ?></button>
			</form>

			<?php if ( $o['enabled'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-card__footer">
					<?php $this->hidden( 'rescan' ); ?>
					<button type="submit" class="scvx-link scvx-link-button"><?php esc_html_e( 'Rescan all content for links', 'scanvexa-seo' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
