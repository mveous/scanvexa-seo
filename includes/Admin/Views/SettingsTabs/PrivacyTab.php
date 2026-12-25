<?php
/**
 * "Data sharing" settings tab: what the plugin can send to external
 * services, per-data-type opt-outs, and the log of what was actually sent.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;
use Scvx\DataSharing\Inventory;
use Scvx\DataSharing\Logger;
use Scvx\DataSharing\Policy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrivacyTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values ) {}

	public function render(): void {
		$excluded     = Policy::excluded_types();
		$types        = Inventory::data_types();
		$destinations = Inventory::destinations();
		$purposes     = Inventory::purpose_labels();
		$entries      = array_reverse( Logger::entries() );
		$entries      = array_slice( $entries, 0, 50 );
		$time_format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<h3><?php esc_html_e( 'Where your data can go', 'scanvexa-seo' ); ?></h3>
		<p class="scvx-field__help">
			<?php esc_html_e( 'Scans, the sitemap, schema, llms.txt and breadcrumbs run entirely on your server. Your AI provider is contacted only when you use an AI feature, save an API key or open the AI providers page. Google is contacted only if you connect it or run a PageSpeed test. Nothing is sent to Scanvexa.', 'scanvexa-seo' ); ?>
		</p>
		<div class="scvx-table-wrap"><table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Service', 'scanvexa-seo' ); ?></th>
					<th><?php esc_html_e( 'Endpoint', 'scanvexa-seo' ); ?></th>
					<th><?php esc_html_e( 'When', 'scanvexa-seo' ); ?></th>
					<th><?php esc_html_e( 'What can be sent', 'scanvexa-seo' ); ?></th>
					<th><?php esc_html_e( 'Credentials', 'scanvexa-seo' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $destinations as $destination ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $destination['label'] ); ?></td>
						<td><code><?php echo esc_html( (string) $destination['endpoint'] ); ?></code></td>
						<td><?php echo esc_html( (string) $destination['trigger'] ); ?></td>
						<td>
							<?php
							$labels = array();
							foreach ( (array) $destination['data_types'] as $type_id ) {
								$labels[] = $types[ $type_id ]['label'] ?? $type_id;
							}
							echo esc_html( implode( ', ', $labels ) );
							?>
						</td>
						<td><?php echo esc_html( (string) $destination['credentials'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table></div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="privacy" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<h3><?php esc_html_e( 'Opt out of sending', 'scanvexa-seo' ); ?></h3>
			<p class="scvx-field__help"><?php esc_html_e( 'Tick a data type to stop it being included in requests to AI providers. Nothing is ticked by default, so existing behavior is unchanged. AI results may be less accurate without the data.', 'scanvexa-seo' ); ?></p>
			<div class="scvx-field">
				<?php foreach ( $types as $id => $type ) : ?>
					<p>
						<label>
							<input type="checkbox" name="settings[ai_exclude][]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $excluded, true ) ); ?> />
							<strong><?php echo esc_html( $type['label'] ); ?></strong>
							<?php if ( $type['personal'] ) : ?>
								<em>(<?php esc_html_e( 'personal data', 'scanvexa-seo' ); ?>)</em>
							<?php endif; ?>
							<br /><span class="scvx-field__help"><?php echo esc_html( $type['description'] ); ?></span>
						</label>
					</p>
				<?php endforeach; ?>
				<p class="scvx-field__help"><?php esc_html_e( 'Prompts written by add-ons rather than by Scanvexa SEO itself cannot be filtered field by field; they are logged as "unclassified".', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field scvx-field--checkbox">
				<label>
					<input type="checkbox" name="settings[log_enabled]" value="1" <?php checked( Policy::logging_enabled() ); ?> />
					<?php esc_html_e( 'Keep a log of outbound requests', 'scanvexa-seo' ); ?>
				</label>
				<p class="scvx-field__help"><?php esc_html_e( 'The log records the time, endpoint, purpose, outcome and the size of each data type sent. It never stores page content, prompts, API keys, URLs, author names or user IDs. The latest 200 entries from the last 30 days are kept.', 'scanvexa-seo' ); ?></p>
			</div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>

		<h3><?php esc_html_e( 'Recent outbound requests', 'scanvexa-seo' ); ?></h3>
		<?php if ( empty( $entries ) ) : ?>
			<p class="scvx-field__help"><?php esc_html_e( 'Nothing has been sent yet.', 'scanvexa-seo' ); ?></p>
		<?php else : ?>
			<div class="scvx-table-wrap"><table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time', 'scanvexa-seo' ); ?></th>
						<th><?php esc_html_e( 'Service', 'scanvexa-seo' ); ?></th>
						<th><?php esc_html_e( 'Endpoint', 'scanvexa-seo' ); ?></th>
						<th><?php esc_html_e( 'Purpose', 'scanvexa-seo' ); ?></th>
						<th><?php esc_html_e( 'Data sent (characters)', 'scanvexa-seo' ); ?></th>
						<th><?php esc_html_e( 'Left out (opted out)', 'scanvexa-seo' ); ?></th>
						<th><?php esc_html_e( 'Result', 'scanvexa-seo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $entries as $entry ) : ?>
						<?php
						$sent = array();
						foreach ( (array) $entry['sent'] as $type_id => $chars ) {
							$label  = Inventory::UNCLASSIFIED === $type_id ? __( 'Unclassified prompt', 'scanvexa-seo' ) : ( $types[ $type_id ]['label'] ?? $type_id );
							$sent[] = $label . ' (' . (int) $chars . ')';
						}
						$left_out = array();
						foreach ( (array) $entry['omitted'] as $type_id ) {
							$left_out[] = $types[ $type_id ]['label'] ?? $type_id;
						}
						?>
						<tr>
							<td><?php echo esc_html( wp_date( $time_format, (int) $entry['time'] ) ); ?></td>
							<td><?php echo esc_html( (string) ( $destinations[ $entry['destination'] ]['label'] ?? $entry['destination'] ) ); ?></td>
							<td><code><?php echo esc_html( $entry['method'] . ' ' . $entry['endpoint'] ); ?></code></td>
							<td><?php echo esc_html( (string) ( $purposes[ $entry['purpose'] ] ?? $entry['purpose'] ) ); ?></td>
							<td><?php echo esc_html( empty( $sent ) ? __( 'No site data (credentials only)', 'scanvexa-seo' ) : implode( ', ', $sent ) ); ?></td>
							<td><?php echo esc_html( empty( $left_out ) ? '—' : implode( ', ', $left_out ) ); ?></td>
							<td><?php echo esc_html( 'ok' === $entry['outcome'] ? __( 'OK', 'scanvexa-seo' ) : sprintf( /* translators: %s: error code */ __( 'Error (%s)', 'scanvexa-seo' ), $entry['error_code'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table></div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="scvx_clear_sharing_log" />
				<?php wp_nonce_field( 'scvx_settings' ); ?>
				<button type="submit" class="scvx-button"><?php esc_html_e( 'Clear log', 'scanvexa-seo' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
	}
}
