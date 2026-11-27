<?php
/**
 * Redirects & 404s screen: redirect rules, the broken-URL log and options.
 *
 * @package Scvx\Admin\Views
 */

namespace Scvx\Admin\Views;

use Scvx\Admin\Menu;
use Scvx\Admin\RedirectActions;
use Scvx\Redirects\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RedirectsView implements View {

	private RedirectManager $manager;

	/** @var array<string,string> */
	private array $return = array();

	public function __construct() {
		$manager = RedirectManager::instance();

		$this->manager = $manager ? $manager : new RedirectManager();
	}

	public function render(): void {
		( new HeaderPartial( 'redirects' ) )->render();

		$tabs = array(
			'rules'   => __( 'Redirects', 'scanvexa-seo' ),
			'log'     => __( 'Broken URLs (404)', 'scanvexa-seo' ),
			'options' => __( 'Options', 'scanvexa-seo' ),
		);

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'rules'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'rules';

		$this->return = array( 'tab' => $tab );
		$stats        = $this->manager->stats();
		$flash        = RedirectActions::take_flash();
		?>
		<div class="scvx-page scvx-redirects">

			<?php if ( $flash ) : ?>
				<div class="scvx-notice scvx-notice--<?php echo 'error' === $flash[0] ? 'error' : 'success'; ?>" role="status">
					<?php echo esc_html( $flash[1] ); ?>
				</div>
			<?php endif; ?>

			<div class="scvx-grid scvx-grid--cards">
				<?php
				$this->stat( __( 'Active redirects', 'scanvexa-seo' ), number_format_i18n( $stats['active'] ), sprintf( /* translators: %s: total rules */ __( '%s rules in total', 'scanvexa-seo' ), number_format_i18n( $stats['rules'] ) ) );
				$this->stat( __( 'Redirects served', 'scanvexa-seo' ), number_format_i18n( $stats['hits'] ), __( 'Visitors sent to a new URL', 'scanvexa-seo' ) );
				$this->stat(
					__( 'Broken URLs to review', 'scanvexa-seo' ),
					number_format_i18n( $stats['open_404'] ),
					sprintf( /* translators: %s: visits */ __( '%s visits landed on them', 'scanvexa-seo' ), number_format_i18n( $stats['hits_404'] ) ),
					$stats['open_404'] > 0 ? 'poor' : 'good'
				);
				?>
			</div>

			<nav class="scvx-subtabs" aria-label="<?php esc_attr_e( 'Redirects sections', 'scanvexa-seo' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a class="scvx-subtabs__link <?php echo $tab === $key ? 'is-active' : ''; ?>"
						href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::REDIRECTS_SLUG . '&tab=' . $key ) ); ?>"
						<?php echo $tab === $key ? 'aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?>
						<?php if ( 'log' === $key && $stats['open_404'] > 0 ) : ?>
							<span class="scvx-subtabs__count"><?php echo esc_html( number_format_i18n( $stats['open_404'] ) ); ?></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			match ( $tab ) {
				'log'     => $this->render_log(),
				'options' => $this->render_options(),
				default   => $this->render_rules(),
			};
			?>
		</div>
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

	/**
	 * Hidden fields every action form needs.
	 */
	private function hidden( string $op ): void {
		?>
		<input type="hidden" name="action" value="<?php echo esc_attr( RedirectActions::ACTION ); ?>" />
		<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>" />
		<?php
		wp_nonce_field( RedirectActions::NONCE );
		foreach ( $this->return as $key => $value ) {
			printf( '<input type="hidden" name="return[%s]" value="%s" />', esc_attr( $key ), esc_attr( $value ) );
		}
	}

	private function type_label( int $type ): string {
		return match ( $type ) {
			301     => __( '301 Moved permanently', 'scanvexa-seo' ),
			302     => __( '302 Found (temporary)', 'scanvexa-seo' ),
			307     => __( '307 Temporary redirect', 'scanvexa-seo' ),
			308     => __( '308 Permanent redirect', 'scanvexa-seo' ),
			410     => __( '410 Gone (removed for good)', 'scanvexa-seo' ),
			default => (string) $type,
		};
	}

	private function type_select( string $name, int $selected, string $id ): void {
		?>
		<select name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>">
			<?php foreach ( RedirectManager::TYPES as $type ) : ?>
				<option value="<?php echo esc_attr( (string) $type ); ?>" <?php selected( $selected, $type ); ?>><?php echo esc_html( $this->type_label( $type ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	private function current_page(): int {
		return isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
	}

	private function pagination( int $total, int $per_page, string $base ): void {
		$pages = (int) ceil( $total / $per_page );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="scvx-pagination">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', $base ),
					'format'    => '',
					'current'   => $this->current_page(),
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			)
		);
		echo '</div>';
	}

	// -----------------------------------------------------------------
	// Tab: redirect rules.
	// -----------------------------------------------------------------

	private function render_rules(): void {
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_id  = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = 20;
		$list     = $this->manager->list_rules(
			array(
				'search'   => $search,
				'per_page' => $per_page,
				'page'     => $this->current_page(),
				'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'order'    => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'DESC', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);

		$editing = null;
		if ( $edit_id ) {
			foreach ( $this->manager->list_rules( array( 'per_page' => 100 ) )['items'] as $row ) {
				if ( (int) $row['id'] === $edit_id ) {
					$editing = $row;
					break;
				}
			}
		}

		$page_url = admin_url( 'admin.php?page=' . Menu::REDIRECTS_SLUG . '&tab=rules' . ( $search ? '&s=' . rawurlencode( $search ) : '' ) );
		?>
		<div class="scvx-card">
			<div class="scvx-card__header">
				<h3 class="scvx-card__title"><?php echo $editing ? esc_html__( 'Edit redirect', 'scanvexa-seo' ) : esc_html__( 'Add a redirect', 'scanvexa-seo' ); ?></h3>
			</div>
			<p class="scvx-field__help"><?php esc_html_e( 'Send visitors and search engines from an old URL to the right page. Use 301 for permanent moves.', 'scanvexa-seo' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form scvx-rule-form">
				<?php $this->hidden( 'save_rule' ); ?>
				<input type="hidden" name="rule_id" value="<?php echo esc_attr( (string) ( $editing['id'] ?? 0 ) ); ?>" />

				<div class="scvx-field">
					<label for="scvx-rule-source"><?php esc_html_e( 'Old URL', 'scanvexa-seo' ); ?></label>
					<input type="text" id="scvx-rule-source" name="source_path" required placeholder="/old-page" value="<?php echo esc_attr( (string) ( $editing['source_path'] ?? '' ) ); ?>" />
				</div>
				<div class="scvx-field">
					<label for="scvx-rule-target"><?php esc_html_e( 'New URL', 'scanvexa-seo' ); ?></label>
					<input type="text" id="scvx-rule-target" name="target_path" placeholder="/new-page or https://example.com/page" value="<?php echo esc_attr( (string) ( $editing['target_path'] ?? '' ) ); ?>" />
					<p class="scvx-field__help"><?php esc_html_e( 'Not needed for 410 Gone.', 'scanvexa-seo' ); ?></p>
				</div>
				<div class="scvx-field">
					<label for="scvx-rule-type"><?php esc_html_e( 'Type', 'scanvexa-seo' ); ?></label>
					<?php $this->type_select( 'redirect_type', (int) ( $editing['redirect_type'] ?? 301 ), 'scvx-rule-type' ); ?>
				</div>
				<div class="scvx-field">
					<label for="scvx-rule-match"><?php esc_html_e( 'Match', 'scanvexa-seo' ); ?></label>
					<select name="match_type" id="scvx-rule-match" aria-describedby="scvx-rule-match-help">
						<option value="exact" <?php selected( $editing['match_type'] ?? 'exact', 'exact' ); ?>><?php esc_html_e( 'Exact path', 'scanvexa-seo' ); ?></option>
						<option value="regex" <?php selected( $editing['match_type'] ?? '', 'regex' ); ?>><?php esc_html_e( 'Regular expression (advanced)', 'scanvexa-seo' ); ?></option>
					</select>
					<p class="scvx-field__help" id="scvx-rule-match-help"><?php esc_html_e( 'Regex example: ^/blog/(.*)$ → /news/$1', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-form__actions">
					<button type="submit" class="scvx-button scvx-button--primary"><?php echo $editing ? esc_html__( 'Update redirect', 'scanvexa-seo' ) : esc_html__( 'Add redirect', 'scanvexa-seo' ); ?></button>
					<?php if ( $editing ) : ?>
						<a class="scvx-link" href="<?php echo esc_url( $page_url ); ?>"><?php esc_html_e( 'Cancel', 'scanvexa-seo' ); ?></a>
					<?php endif; ?>
				</div>
			</form>
		</div>

		<div class="scvx-card">
			<div class="scvx-card__header">
				<h3 class="scvx-card__title">
					<?php
					/* translators: %s: number of redirect rules */
					echo esc_html( sprintf( __( 'All redirects (%s)', 'scanvexa-seo' ), number_format_i18n( $list['total'] ) ) );
					?>
				</h3>
			</div>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="scvx-toolbar">
				<input type="hidden" name="page" value="<?php echo esc_attr( Menu::REDIRECTS_SLUG ); ?>" />
				<input type="hidden" name="tab" value="rules" />
				<label class="screen-reader-text" for="scvx-rule-search"><?php esc_html_e( 'Search redirects', 'scanvexa-seo' ); ?></label>
				<input type="search" id="scvx-rule-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search old or new URL', 'scanvexa-seo' ); ?>" />
				<button type="submit" class="scvx-button"><?php esc_html_e( 'Search', 'scanvexa-seo' ); ?></button>
			</form>

			<?php if ( ! $list['items'] ) : ?>
				<div class="scvx-empty">
					<span class="dashicons dashicons-randomize" aria-hidden="true"></span>
					<p><strong><?php echo $search ? esc_html__( 'No redirects match your search.', 'scanvexa-seo' ) : esc_html__( 'No redirects yet.', 'scanvexa-seo' ); ?></strong></p>
					<p class="scvx-field__help"><?php esc_html_e( 'Add one above, or convert a broken URL from the 404 tab.', 'scanvexa-seo' ); ?></p>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-bulkbar" id="scvx-rules-bulk">
					<?php $this->hidden( 'bulk_rules' ); ?>
					<label class="screen-reader-text" for="scvx-rules-bulk-action"><?php esc_html_e( 'Bulk action', 'scanvexa-seo' ); ?></label>
					<select name="bulk" id="scvx-rules-bulk-action">
						<option value=""><?php esc_html_e( 'Bulk actions', 'scanvexa-seo' ); ?></option>
						<option value="activate"><?php esc_html_e( 'Turn on', 'scanvexa-seo' ); ?></option>
						<option value="deactivate"><?php esc_html_e( 'Turn off', 'scanvexa-seo' ); ?></option>
						<option value="delete"><?php esc_html_e( 'Delete', 'scanvexa-seo' ); ?></option>
					</select>
					<button type="submit" class="scvx-button"><?php esc_html_e( 'Apply', 'scanvexa-seo' ); ?></button>
				</form>

				<div class="scvx-table-wrap">
					<table class="widefat striped scvx-table">
						<thead>
							<tr>
								<td class="check-column"><input type="checkbox" class="scvx-check-all" aria-label="<?php esc_attr_e( 'Select all', 'scanvexa-seo' ); ?>" /></td>
								<th><?php esc_html_e( 'Old URL', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'New URL', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'Type', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'Visits', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'Last used', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'Status', 'scanvexa-seo' ); ?></th>
								<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'scanvexa-seo' ); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $list['items'] as $rule ) : ?>
								<tr>
									<th class="check-column"><input type="checkbox" form="scvx-rules-bulk" name="ids[]" value="<?php echo esc_attr( (string) $rule['id'] ); ?>" aria-label="<?php esc_attr_e( 'Select redirect', 'scanvexa-seo' ); ?>" /></th>
									<td>
										<code class="scvx-path"><?php echo esc_html( $rule['source_path'] ); ?></code>
										<?php if ( 'regex' === $rule['match_type'] ) : ?>
											<span class="scvx-badge scvx-badge--sm scvx-badge--off"><?php esc_html_e( 'Regex', 'scanvexa-seo' ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( 410 === (int) $rule['redirect_type'] ) : ?>
											<span class="scvx-field__help"><?php esc_html_e( 'Page removed', 'scanvexa-seo' ); ?></span>
										<?php else : ?>
											<code class="scvx-path"><?php echo esc_html( $rule['target_path'] ); ?></code>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( (string) (int) $rule['redirect_type'] ); ?></td>
									<td><?php echo esc_html( number_format_i18n( (int) $rule['hits'] ) ); ?></td>
									<td><?php echo $rule['last_hit_at'] ? esc_html( mysql2date( get_option( 'date_format' ), $rule['last_hit_at'] ) ) : '&mdash;'; ?></td>
									<td>
										<span class="scvx-badge scvx-badge--sm <?php echo 'active' === $rule['status'] ? 'scvx-badge--ok' : 'scvx-badge--off'; ?>">
											<?php echo 'active' === $rule['status'] ? esc_html__( 'On', 'scanvexa-seo' ) : esc_html__( 'Off', 'scanvexa-seo' ); ?>
										</span>
									</td>
									<td><a class="scvx-link" href="<?php echo esc_url( add_query_arg( 'edit', (int) $rule['id'], $page_url ) ); ?>"><?php esc_html_e( 'Edit', 'scanvexa-seo' ); ?></a></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php $this->pagination( $list['total'], $per_page, $page_url ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// -----------------------------------------------------------------
	// Tab: 404 log.
	// -----------------------------------------------------------------

	private function render_log(): void {
		$view     = isset( $_GET['view'] ) && 'ignored' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'ignored' : 'open'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = 20;
		$list     = $this->manager->list_404(
			array(
				'view'     => $view,
				'search'   => $search,
				'per_page' => $per_page,
				'page'     => $this->current_page(),
			)
		);

		$this->return['view'] = $view;
		if ( $search ) {
			$this->return['s'] = $search;
		}

		$base = admin_url( 'admin.php?page=' . Menu::REDIRECTS_SLUG . '&tab=log&view=' . $view . ( $search ? '&s=' . rawurlencode( $search ) : '' ) );
		?>
		<div class="scvx-card">
			<div class="scvx-card__header">
				<h3 class="scvx-card__title"><?php esc_html_e( 'Broken URLs visitors hit', 'scanvexa-seo' ); ?></h3>
			</div>
			<p class="scvx-field__help"><?php esc_html_e( 'Pages people tried to open that do not exist. Turn each real one into a redirect so the visit is not lost. Static files and search-engine bots are left out.', 'scanvexa-seo' ); ?></p>

			<div class="scvx-toolbar">
				<a class="scvx-pill <?php echo 'open' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::REDIRECTS_SLUG . '&tab=log&view=open' ) ); ?>"><?php esc_html_e( 'To review', 'scanvexa-seo' ); ?></a>
				<a class="scvx-pill <?php echo 'ignored' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::REDIRECTS_SLUG . '&tab=log&view=ignored' ) ); ?>"><?php esc_html_e( 'Ignored', 'scanvexa-seo' ); ?></a>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="scvx-toolbar__search">
					<input type="hidden" name="page" value="<?php echo esc_attr( Menu::REDIRECTS_SLUG ); ?>" />
					<input type="hidden" name="tab" value="log" />
					<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>" />
					<label class="screen-reader-text" for="scvx-log-search"><?php esc_html_e( 'Search broken URLs', 'scanvexa-seo' ); ?></label>
					<input type="search" id="scvx-log-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search URL', 'scanvexa-seo' ); ?>" />
					<button type="submit" class="scvx-button"><?php esc_html_e( 'Search', 'scanvexa-seo' ); ?></button>
				</form>
			</div>

			<?php if ( ! $list['items'] ) : ?>
				<div class="scvx-empty">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<p><strong><?php echo 'open' === $view ? esc_html__( 'No broken URLs to review.', 'scanvexa-seo' ) : esc_html__( 'Nothing ignored.', 'scanvexa-seo' ); ?></strong></p>
					<p class="scvx-field__help"><?php esc_html_e( 'New ones appear here as visitors hit pages that do not exist. Logging can be turned off under Options.', 'scanvexa-seo' ); ?></p>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-bulkbar" id="scvx-log-bulk">
					<?php $this->hidden( 'bulk_404' ); ?>
					<label class="screen-reader-text" for="scvx-log-bulk-action"><?php esc_html_e( 'Bulk action', 'scanvexa-seo' ); ?></label>
					<select name="bulk" id="scvx-log-bulk-action">
						<option value=""><?php esc_html_e( 'Bulk actions', 'scanvexa-seo' ); ?></option>
						<?php if ( 'open' === $view ) : ?>
							<option value="ignore"><?php esc_html_e( 'Ignore', 'scanvexa-seo' ); ?></option>
						<?php else : ?>
							<option value="restore"><?php esc_html_e( 'Move back to review', 'scanvexa-seo' ); ?></option>
						<?php endif; ?>
						<option value="delete"><?php esc_html_e( 'Delete from log', 'scanvexa-seo' ); ?></option>
					</select>
					<button type="submit" class="scvx-button"><?php esc_html_e( 'Apply', 'scanvexa-seo' ); ?></button>
				</form>

				<div class="scvx-table-wrap">
					<table class="widefat striped scvx-table">
						<thead>
							<tr>
								<td class="check-column"><input type="checkbox" class="scvx-check-all" aria-label="<?php esc_attr_e( 'Select all', 'scanvexa-seo' ); ?>" /></td>
								<th><?php esc_html_e( 'Broken URL', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'Visits', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'Last seen', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'Came from', 'scanvexa-seo' ); ?></th>
								<th><?php esc_html_e( 'Fix it', 'scanvexa-seo' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $list['items'] as $row ) : ?>
								<tr>
									<th class="check-column"><input type="checkbox" form="scvx-log-bulk" name="ids[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>" aria-label="<?php esc_attr_e( 'Select URL', 'scanvexa-seo' ); ?>" /></th>
									<td><code class="scvx-path"><?php echo esc_html( $row['path'] ); ?></code></td>
									<td><?php echo esc_html( number_format_i18n( (int) $row['hits'] ) ); ?></td>
									<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $row['last_seen'] ) ); ?></td>
									<td>
										<?php if ( ! empty( $row['referer'] ) ) : ?>
											<span class="scvx-path scvx-path--ellipsis" title="<?php echo esc_attr( $row['referer'] ); ?>"><?php echo esc_html( wp_parse_url( $row['referer'], PHP_URL_HOST ) ?: $row['referer'] ); ?></span>
										<?php else : ?>
											&mdash;
										<?php endif; ?>
									</td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-inline-fix">
											<?php $this->hidden( 'convert_404' ); ?>
											<input type="hidden" name="log_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
											<label class="screen-reader-text" for="scvx-fix-<?php echo esc_attr( (string) $row['id'] ); ?>"><?php esc_html_e( 'Redirect to', 'scanvexa-seo' ); ?></label>
											<input type="text" id="scvx-fix-<?php echo esc_attr( (string) $row['id'] ); ?>" name="target_path" placeholder="/send-visitors-here" required />
											<input type="hidden" name="redirect_type" value="301" />
											<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Redirect', 'scanvexa-seo' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php $this->pagination( $list['total'], $per_page, $base ); ?>

				<?php if ( 'open' === $view ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-card__footer">
						<?php $this->hidden( 'clear_404' ); ?>
						<button type="submit" class="scvx-link scvx-link--danger scvx-link-button" data-scvx-confirm="<?php esc_attr_e( 'Clear every entry waiting for review? Ignored entries are kept.', 'scanvexa-seo' ); ?>"><?php esc_html_e( 'Clear the review list', 'scanvexa-seo' ); ?></button>
					</form>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// -----------------------------------------------------------------
	// Tab: options.
	// -----------------------------------------------------------------

	private function render_options(): void {
		$o = RedirectManager::options();
		?>
		<div class="scvx-card">
			<div class="scvx-card__header">
				<h3 class="scvx-card__title"><?php esc_html_e( 'Redirect and 404 options', 'scanvexa-seo' ); ?></h3>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
				<?php $this->hidden( 'save_options' ); ?>

				<div class="scvx-field scvx-field--checkbox">
					<label><input type="checkbox" name="auto_slug" value="1" <?php checked( $o['auto_slug'] ); ?> /> <?php esc_html_e( 'Create a 301 automatically when a published page’s URL changes', 'scanvexa-seo' ); ?></label>
					<p class="scvx-field__help"><?php esc_html_e( 'Off by default. Only applies to posts and pages that were already published.', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-field scvx-field--checkbox">
					<label><input type="checkbox" name="log_404" value="1" <?php checked( $o['log_404'] ); ?> /> <?php esc_html_e( 'Keep a log of broken URLs', 'scanvexa-seo' ); ?></label>
					<p class="scvx-field__help"><?php esc_html_e( 'Stores the path, visit count, dates and the referring page. Visitor IP addresses are not stored.', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-field scvx-field--checkbox">
					<label><input type="checkbox" name="skip_bots" value="1" <?php checked( $o['skip_bots'] ); ?> /> <?php esc_html_e( 'Ignore search-engine bots and scripts', 'scanvexa-seo' ); ?></label>
					<p class="scvx-field__help"><?php esc_html_e( 'Keeps the log focused on real visitors.', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-field">
					<label for="scvx-retention"><?php esc_html_e( 'Delete log entries not seen for (days)', 'scanvexa-seo' ); ?></label>
					<input type="number" id="scvx-retention" name="retention_days" min="1" max="365" value="<?php echo esc_attr( (string) $o['retention_days'] ); ?>" />
					<p class="scvx-field__help"><?php esc_html_e( 'Cleaned up once a day.', 'scanvexa-seo' ); ?></p>
				</div>

				<div class="scvx-field">
					<label for="scvx-exclusions"><?php esc_html_e( 'Never log these paths', 'scanvexa-seo' ); ?></label>
					<textarea id="scvx-exclusions" name="exclusions" rows="4" class="large-text code"><?php echo esc_textarea( $o['exclusions'] ); ?></textarea>
					<p class="scvx-field__help"><?php esc_html_e( 'One per line. Use * as a wildcard, for example /feed*', 'scanvexa-seo' ); ?></p>
				</div>

				<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save options', 'scanvexa-seo' ); ?></button>
			</form>
		</div>
		<?php
	}
}
