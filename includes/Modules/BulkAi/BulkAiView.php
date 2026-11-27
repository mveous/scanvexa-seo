<?php
/**
 * Bulk AI admin screen: filter, select, generate, review, apply.
 *
 * @package Scvx\Modules\BulkAi
 */

namespace Scvx\Modules\BulkAi;

use Scvx\Admin\Views\HeaderPartial;
use Scvx\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BulkAiView {

	private const PER_PAGE = 50;

	public function render(): void {
		( new HeaderPartial( 'dashboard' ) )->render();

		$plugin     = Plugin::instance();
		$providers  = $plugin->get( 'ai.providers' );
		$repository = $plugin->get( 'seo.meta_repository' );
		$configured = $providers ? $providers->is_configured() : false;

		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );

		// Read-only filters from the query string.
		$type    = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$missing = isset( $_GET['missing'] ) ? sanitize_key( wp_unslash( $_GET['missing'] ) ) : 'any'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! isset( $types[ $type ] ) ) {
			$type = isset( $types['post'] ) ? 'post' : (string) key( $types );
		}
		if ( ! in_array( $missing, array( 'any', 'title', 'description', 'either' ), true ) ) {
			$missing = 'any';
		}

		$args = array(
			'post_type'      => $type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $paged,
			's'              => $search,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( $repository && 'any' !== $missing ) {
			$not_set = static function ( string $key ): array {
				return array(
					'relation' => 'OR',
					array(
						'key'     => $key,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => $key,
						'value'   => '',
						'compare' => '=',
					),
				);
			};
			$title_q = $not_set( $repository->meta_key( 'title' ) );
			$desc_q  = $not_set( $repository->meta_key( 'description' ) );

			if ( 'title' === $missing ) {
				$args['meta_query'] = $title_q; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			} elseif ( 'description' === $missing ) {
				$args['meta_query'] = $desc_q; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			} else {
				$args['meta_query'] = array( 'relation' => 'OR', $title_q, $desc_q ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			}
		}

		$query = new \WP_Query( $args );
		$posts = array_filter(
			$query->posts,
			static function ( $post ) {
				return current_user_can( 'edit_post', $post->ID );
			}
		);

		$base_url = add_query_arg(
			array_filter(
				array(
					'page'      => BulkAiModule::SLUG,
					'post_type' => $type,
					'missing'   => 'any' === $missing ? '' : $missing,
					's'         => $search,
				)
			),
			admin_url( 'admin.php' )
		);
		?>
		<div class="scvx-page scvx-bulk-ai">

			<?php if ( ! $configured ) : ?>
				<div class="scvx-notice scvx-notice--error">
					<?php esc_html_e( 'No AI provider is configured yet. Add an API key under Settings, AI Providers before generating.', 'scanvexa-seo' ); ?>
				</div>
			<?php endif; ?>

			<div class="scvx-card">
				<div class="scvx-card__header">
					<h3 class="scvx-card__title"><?php esc_html_e( 'Bulk AI titles and descriptions', 'scanvexa-seo' ); ?></h3>
				</div>
				<p class="scvx-card__description">
					<?php esc_html_e( 'Pick posts, generate suggestions, edit them if needed, and apply only the ones you approve. Nothing is saved until you click Apply.', 'scanvexa-seo' ); ?>
				</p>

				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="scvx-toolbar scvx-form--inline">
					<input type="hidden" name="page" value="<?php echo esc_attr( BulkAiModule::SLUG ); ?>" />
					<select name="post_type" aria-label="<?php esc_attr_e( 'Post type', 'scanvexa-seo' ); ?>">
						<?php foreach ( $types as $slug => $obj ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $type, $slug ); ?>><?php echo esc_html( $obj->labels->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="missing" aria-label="<?php esc_attr_e( 'Show', 'scanvexa-seo' ); ?>">
						<option value="any" <?php selected( $missing, 'any' ); ?>><?php esc_html_e( 'All posts', 'scanvexa-seo' ); ?></option>
						<option value="either" <?php selected( $missing, 'either' ); ?>><?php esc_html_e( 'Missing title or description', 'scanvexa-seo' ); ?></option>
						<option value="title" <?php selected( $missing, 'title' ); ?>><?php esc_html_e( 'Missing SEO title', 'scanvexa-seo' ); ?></option>
						<option value="description" <?php selected( $missing, 'description' ); ?>><?php esc_html_e( 'Missing meta description', 'scanvexa-seo' ); ?></option>
					</select>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search posts', 'scanvexa-seo' ); ?>" />
					<button type="submit" class="scvx-button scvx-button--secondary"><?php esc_html_e( 'Filter', 'scanvexa-seo' ); ?></button>
				</form>
			</div>

			<?php if ( ! $posts ) : ?>
				<div class="scvx-card"><div class="scvx-empty"><?php esc_html_e( 'No posts match these filters.', 'scanvexa-seo' ); ?></div></div>
			<?php else : ?>
				<div class="scvx-card" id="scvx-bulk-ai-app">
					<div class="scvx-toolbar">
						<label class="scvx-checkbox-inline"><input type="checkbox" id="scvx-bulk-title" checked /> <?php esc_html_e( 'SEO titles', 'scanvexa-seo' ); ?></label>
						<label class="scvx-checkbox-inline"><input type="checkbox" id="scvx-bulk-desc" checked /> <?php esc_html_e( 'Meta descriptions', 'scanvexa-seo' ); ?></label>
						<label class="scvx-checkbox-inline"><input type="checkbox" id="scvx-bulk-overwrite" /> <?php esc_html_e( 'Replace existing values', 'scanvexa-seo' ); ?></label>
						<span class="scvx-bulk-ai__count" id="scvx-bulk-count" aria-live="polite"></span>
						<button type="button" class="scvx-button scvx-button--primary" id="scvx-bulk-generate" <?php disabled( ! $configured ); ?>><?php esc_html_e( 'Generate for selected', 'scanvexa-seo' ); ?></button>
						<button type="button" class="scvx-button scvx-button--secondary" id="scvx-bulk-stop" hidden><?php esc_html_e( 'Stop', 'scanvexa-seo' ); ?></button>
						<button type="button" class="scvx-button scvx-button--primary" id="scvx-bulk-apply" hidden><?php esc_html_e( 'Apply checked suggestions', 'scanvexa-seo' ); ?></button>
					</div>

					<div class="scvx-bulk-ai__progress" id="scvx-bulk-progress" hidden>
						<progress id="scvx-bulk-bar" value="0" max="100"></progress>
						<span id="scvx-bulk-status" role="status"></span>
					</div>
					<div id="scvx-bulk-message" class="scvx-notice" hidden></div>

					<div class="scvx-table-wrap">
						<table class="scvx-table">
							<thead>
								<tr>
									<td class="scvx-bulk-ai__check"><input type="checkbox" id="scvx-bulk-all" aria-label="<?php esc_attr_e( 'Select all', 'scanvexa-seo' ); ?>" /></td>
									<th><?php esc_html_e( 'Post', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'SEO title', 'scanvexa-seo' ); ?></th>
									<th><?php esc_html_e( 'Meta description', 'scanvexa-seo' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								foreach ( $posts as $post ) :
									$cur_title = $repository ? (string) $repository->get( $post->ID, 'title' ) : '';
									$cur_desc  = $repository ? (string) $repository->get( $post->ID, 'description' ) : '';
									?>
									<tr data-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-has-title="<?php echo '' !== $cur_title ? '1' : '0'; ?>" data-has-desc="<?php echo '' !== $cur_desc ? '1' : '0'; ?>">
										<td class="scvx-bulk-ai__check"><input type="checkbox" class="scvx-bulk-row" aria-label="<?php esc_attr_e( 'Select post', 'scanvexa-seo' ); ?>" /></td>
										<td>
											<strong><?php echo esc_html( get_the_title( $post ) ?: __( '(no title)', 'scanvexa-seo' ) ); ?></strong>
											<div class="scvx-bulk-ai__meta">
												<span class="scvx-badge scvx-badge--sm"><?php echo esc_html( $post->post_status ); ?></span>
											</div>
										</td>
										<td class="scvx-bulk-ai__cell" data-field="title">
											<div class="scvx-bulk-ai__current"><?php echo '' !== $cur_title ? esc_html( $cur_title ) : '<em>' . esc_html__( 'Not set', 'scanvexa-seo' ) . '</em>'; ?></div>
											<div class="scvx-bulk-ai__suggest"></div>
										</td>
										<td class="scvx-bulk-ai__cell" data-field="description">
											<div class="scvx-bulk-ai__current"><?php echo '' !== $cur_desc ? esc_html( $cur_desc ) : '<em>' . esc_html__( 'Not set', 'scanvexa-seo' ) . '</em>'; ?></div>
											<div class="scvx-bulk-ai__suggest"></div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>

					<?php
					$total_pages = (int) $query->max_num_pages;
					if ( $total_pages > 1 ) :
						?>
						<div class="scvx-pagination">
							<?php
							echo wp_kses_post(
								(string) paginate_links(
									array(
										'base'      => add_query_arg( 'paged', '%#%', $base_url ),
										'format'    => '',
										'current'   => $paged,
										'total'     => $total_pages,
										'prev_text' => '&laquo;',
										'next_text' => '&raquo;',
									)
								)
							);
							?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
