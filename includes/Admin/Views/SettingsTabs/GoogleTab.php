<?php
/**
 * "Google" settings tab: connect Search Console and Analytics 4 (OAuth),
 * choose properties, PageSpeed Insights, and view the cached data.
 *
 * @package Scvx\Admin\Views\SettingsTabs
 */

namespace Scvx\Admin\Views\SettingsTabs;

use Scvx\Admin\Views\View;
use Scvx\Google\Connection;
use Scvx\Google\Credentials;
use Scvx\Google\GoogleData;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GoogleTab implements View {

	/**
	 * @param array<string,mixed> $values
	 */
	public function __construct( private array $values, private ?Connection $connection, private ?GoogleData $data ) {}

	private function post_form( string $action, string $label, string $extra = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:.5em">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
			<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by the caller. ?>
			<button type="submit" class="scvx-button"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	public function render(): void {
		$g         = $this->values['google'];
		$enabled   = ! empty( $g['enabled'] );
		$connected = Credentials::is_connected();
		$lists     = GoogleData::property_lists();
		$data      = $this->data ? $this->data->cached() : array();
		$time      = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$psi       = get_transient( 'scvx_psi_last' );
		?>
		<p class="scvx-field__help">
			<?php esc_html_e( 'Connect your own Google account to bring Search Console, Analytics 4 and PageSpeed data into the plugin. Everything is read-only, off until you switch it on, uses an OAuth client you create in your own Google Cloud project, and every request is listed under Data sharing. Nothing goes through Scanvexa.', 'scanvexa-seo' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_save_settings" />
			<input type="hidden" name="tab" value="google" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>

			<div class="scvx-field scvx-field--checkbox"><label><input type="checkbox" name="settings[enabled]" value="1" <?php checked( $enabled ); ?> /> <strong><?php esc_html_e( 'Turn on Google integrations', 'scanvexa-seo' ); ?></strong></label></div>

			<div class="scvx-field">
				<label for="scvx-sc-property"><?php esc_html_e( 'Search Console property', 'scanvexa-seo' ); ?></label>
				<select id="scvx-sc-property" name="settings[sc_property]">
					<option value=""><?php esc_html_e( '— none —', 'scanvexa-seo' ); ?></option>
					<?php foreach ( $lists['sc'] as $property ) : ?>
						<option value="<?php echo esc_attr( $property['url'] ); ?>" <?php selected( $g['sc_property'], $property['url'] ); ?>><?php echo esc_html( $property['url'] ); ?></option>
					<?php endforeach; ?>
					<?php if ( '' !== $g['sc_property'] && ! in_array( $g['sc_property'], array_column( $lists['sc'], 'url' ), true ) ) : ?>
						<option value="<?php echo esc_attr( $g['sc_property'] ); ?>" selected="selected"><?php echo esc_html( $g['sc_property'] ); ?></option>
					<?php endif; ?>
				</select>
			</div>

			<div class="scvx-field">
				<label for="scvx-ga4-property"><?php esc_html_e( 'Google Analytics 4 property', 'scanvexa-seo' ); ?></label>
				<select id="scvx-ga4-property" name="settings[ga4_property]">
					<option value=""><?php esc_html_e( '— none —', 'scanvexa-seo' ); ?></option>
					<?php foreach ( $lists['ga4'] as $property ) : ?>
						<option value="<?php echo esc_attr( $property['id'] ); ?>" <?php selected( $g['ga4_property'], $property['id'] ); ?>><?php echo esc_html( $property['name'] . ' (' . $property['id'] . ')' ); ?></option>
					<?php endforeach; ?>
					<?php if ( '' !== $g['ga4_property'] && ! in_array( $g['ga4_property'], array_column( $lists['ga4'], 'id' ), true ) ) : ?>
						<option value="<?php echo esc_attr( $g['ga4_property'] ); ?>" selected="selected"><?php echo esc_html( $g['ga4_property'] ); ?></option>
					<?php endif; ?>
				</select>
				<p class="scvx-field__help"><?php esc_html_e( 'Use "Load my properties" below after connecting to fill these lists.', 'scanvexa-seo' ); ?></p>
			</div>

			<div class="scvx-field scvx-field--checkbox"><label><input type="checkbox" name="settings[pagespeed_enabled]" value="1" <?php checked( ! empty( $g['pagespeed_enabled'] ) ); ?> /> <?php esc_html_e( 'Allow PageSpeed Insights tests (Google loads the page URL you test; only URLs on this site are accepted)', 'scanvexa-seo' ); ?></label></div>

			<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
		</form>

		<?php $broker = $this->connection && $this->connection->broker_available(); ?>
		<h3><?php esc_html_e( 'Google connection', 'scanvexa-seo' ); ?></h3>
		<?php if ( $broker && ! $connected ) : ?>
			<p>
				<a class="scvx-button scvx-button--primary scvx-button--large" href="<?php echo esc_url( $this->connection->broker_connect_url() ); ?>">
					<span class="dashicons dashicons-google" aria-hidden="true"></span>
					<?php esc_html_e( 'Sign in with Google', 'scanvexa-seo' ); ?>
				</a>
			</p>
			<p class="scvx-field__help"><?php esc_html_e( 'You approve read-only access on Google\'s own page. Sign-in is handled by our sign-in service, which only sees your site address and the sign-in codes, never your content. Turns Google integrations on.', 'scanvexa-seo' ); ?></p>
		<?php endif; ?>
		<?php if ( $broker ) : ?>
			<details class="scvx-details">
				<summary><?php esc_html_e( 'Advanced: use your own Google Cloud project instead', 'scanvexa-seo' ); ?></summary>
		<?php endif; ?>
		<ol class="scvx-field__help">
			<li>
				<?php esc_html_e( 'In Google Cloud Console create a project and enable the APIs you want (direct links):', 'scanvexa-seo' ); ?>
				<?php foreach ( Connection::console_links() as $label => $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" class="scvx-chip"><?php echo esc_html( $label ); ?> ↗</a>
				<?php endforeach; ?>
			</li>
			<li>
				<?php esc_html_e( 'Create an OAuth client of type "Web application" and add this redirect URI:', 'scanvexa-seo' ); ?>
				<code><?php echo esc_html( $this->connection ? $this->connection->redirect_uri() : '' ); ?></code>
			</li>
			<li><?php esc_html_e( 'Paste the client ID and secret below, save, then press Connect. Scopes requested: Search Console read-only and Analytics read-only.', 'scanvexa-seo' ); ?></li>
		</ol>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
			<input type="hidden" name="action" value="scvx_google_save" />
			<?php wp_nonce_field( 'scvx_settings' ); ?>
			<div class="scvx-field">
				<label for="scvx-g-client-id"><?php esc_html_e( 'OAuth client ID', 'scanvexa-seo' ); ?></label>
				<input type="text" id="scvx-g-client-id" class="regular-text" name="client_id" value="<?php echo esc_attr( Credentials::get( 'client_id' ) ); ?>" autocomplete="off" />
			</div>
			<div class="scvx-field">
				<label for="scvx-g-secret"><?php esc_html_e( 'OAuth client secret', 'scanvexa-seo' ); ?></label>
				<input type="password" id="scvx-g-secret" class="regular-text" name="client_secret" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( Credentials::has( 'client_secret' ) ? '••••••••' : '' ); ?>" />
				<p class="scvx-field__help"><?php esc_html_e( 'Stored encrypted. Leave blank to keep the saved secret.', 'scanvexa-seo' ); ?></p>
			</div>
			<div class="scvx-field">
				<label for="scvx-g-key"><?php esc_html_e( 'PageSpeed API key (optional)', 'scanvexa-seo' ); ?></label>
				<input type="password" id="scvx-g-key" class="regular-text" name="api_key" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( Credentials::has( 'api_key' ) ? '••••••••' : '' ); ?>" />
				<?php if ( Credentials::has( 'api_key' ) ) : ?>
					<label><input type="checkbox" name="clear_api_key" value="1" /> <?php esc_html_e( 'Remove the saved key', 'scanvexa-seo' ); ?></label>
				<?php endif; ?>
			</div>
			<button type="submit" class="scvx-button"><?php esc_html_e( 'Save credentials', 'scanvexa-seo' ); ?></button>
		</form>
		<?php if ( $broker ) : ?>
			</details>
		<?php endif; ?>

		<p>
			<?php if ( $connected ) : ?>
				<strong><?php esc_html_e( 'Connected.', 'scanvexa-seo' ); ?></strong>
				<?php
				$this->post_form( 'scvx_google_load_properties', __( 'Load my properties', 'scanvexa-seo' ) );
				$this->post_form( 'scvx_google_refresh', __( 'Refresh data now', 'scanvexa-seo' ) );
				$this->post_form( 'scvx_google_disconnect', __( 'Disconnect', 'scanvexa-seo' ) );
				?>
			<?php else : ?>
				<?php if ( $broker ) : ?>
					<?php // Signed out: the Sign in with Google button above is the primary action. ?>
				<?php elseif ( $this->connection && Credentials::has_oauth_client() ) : ?>
					<a class="scvx-button scvx-button--primary scvx-button--large" href="<?php echo esc_url( $this->connection->connect_url() ); ?>">
						<span class="dashicons dashicons-google" aria-hidden="true"></span>
						<?php esc_html_e( 'Connect with Google', 'scanvexa-seo' ); ?>
					</a>
					<span class="scvx-field__help"><?php esc_html_e( 'Takes you straight to Google to approve read-only access, and turns Google integrations on.', 'scanvexa-seo' ); ?></span>
				<?php else : ?>
					<span class="scvx-field__help"><?php esc_html_e( 'Save your OAuth client ID and secret above (steps 1–3) to enable the Connect with Google button.', 'scanvexa-seo' ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</p>

		<?php if ( ! empty( $g['pagespeed_enabled'] ) ) : ?>
			<h3><?php esc_html_e( 'PageSpeed Insights', 'scanvexa-seo' ); ?></h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="scvx_google_pagespeed" />
				<?php wp_nonce_field( 'scvx_settings' ); ?>
				<input type="url" class="regular-text" name="url" value="<?php echo esc_attr( home_url( '/' ) ); ?>" />
				<select name="strategy">
					<option value="mobile"><?php esc_html_e( 'Mobile', 'scanvexa-seo' ); ?></option>
					<option value="desktop"><?php esc_html_e( 'Desktop', 'scanvexa-seo' ); ?></option>
				</select>
				<button type="submit" class="scvx-button"><?php esc_html_e( 'Run test', 'scanvexa-seo' ); ?></button>
			</form>
			<?php if ( is_array( $psi ) ) : ?>
				<?php self::render_pagespeed( $psi ); ?>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( ! empty( $data ) ) : ?>
			<h3><?php esc_html_e( 'Latest data', 'scanvexa-seo' ); ?></h3>
			<p class="scvx-field__help">
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Last refreshed %s.', 'scanvexa-seo' ), wp_date( $time, (int) ( $data['refreshed'] ?? 0 ) ) ) );
				foreach ( (array) ( $data['errors'] ?? array() ) as $source => $code ) {
					echo ' ' . esc_html( sprintf( /* translators: 1: source, 2: error code */ __( '%1$s failed: %2$s.', 'scanvexa-seo' ), $source, $code ) );
				}
				?>
			</p>
			<?php self::render_data( $data ); ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param array<string,mixed> $r PageSpeed::summarize() + url/strategy/fetched.
	 */
	public static function render_pagespeed( array $r ): void {
		?>
		<p>
			<strong><?php echo null === $r['score'] ? '—' : esc_html( (string) $r['score'] ); ?></strong> <?php esc_html_e( 'performance score (lab data, 0–100)', 'scanvexa-seo' ); ?> —
			<?php echo esc_html( $r['strategy'] . ' · ' . $r['url'] ); ?>
		</p>
		<ul>
			<li><?php esc_html_e( 'Lab LCP (ms):', 'scanvexa-seo' ); ?> <?php echo null === $r['lab']['lcp_ms'] ? '—' : esc_html( (string) round( $r['lab']['lcp_ms'] ) ); ?>,
				<?php esc_html_e( 'CLS:', 'scanvexa-seo' ); ?> <?php echo null === $r['lab']['cls'] ? '—' : esc_html( (string) round( $r['lab']['cls'], 3 ) ); ?>,
				<?php esc_html_e( 'TBT (ms):', 'scanvexa-seo' ); ?> <?php echo null === $r['lab']['tbt_ms'] ? '—' : esc_html( (string) round( $r['lab']['tbt_ms'] ) ); ?></li>
			<?php
			foreach ( array(
				'lcp_ms' => 'LCP (ms)',
				'inp_ms' => 'INP (ms)',
				'cls'    => 'CLS',
			) as $key => $label ) :
				?>
				<li>
					<?php
					$f = $r['field'][ $key ];
					echo esc_html( sprintf( /* translators: %s: metric */ __( 'Real-user %s:', 'scanvexa-seo' ), $label ) . ' ' . ( null === $f ? __( 'not enough Chrome data for this URL', 'scanvexa-seo' ) : $f['value'] . ( '' !== $f['rating'] ? ' (' . $f['rating'] . ')' : '' ) ) );
					?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="scvx-field__help"><?php esc_html_e( 'Lab data is one simulated load; real-user data (Chrome UX Report) exists only for URLs with enough traffic.', 'scanvexa-seo' ); ?></p>
		<?php
	}

	/**
	 * Cached Search Console / Analytics data, shared by this tab and the dashboard.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function render_data( array $data ): void {
		$sc = $data['search_console'] ?? null;
		$ga = $data['analytics'] ?? null;

		if ( is_array( $sc ) ) :
			$t = $sc['totals'];
			?>
			<h4><?php esc_html_e( 'Search Console (last 28 days)', 'scanvexa-seo' ); ?></h4>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: clicks, 2: impressions, 3: CTR percent, 4: average position */
						__( '%1$s clicks · %2$s impressions · %3$s%% CTR · average position %4$s', 'scanvexa-seo' ),
						number_format_i18n( $t['clicks'] ),
						number_format_i18n( $t['impressions'] ),
						number_format_i18n( $t['ctr'] * 100, 1 ),
						number_format_i18n( $t['position'], 1 )
					)
				);
				?>
			</p>
			<?php
			self::render_rows( __( 'Top queries', 'scanvexa-seo' ), $sc['top_queries'], 'query' );
			self::render_rows( __( 'Top pages', 'scanvexa-seo' ), $sc['top_pages'], 'page' );
			self::render_rows( __( 'Close to page one (positions 8–20 with 100+ impressions) — rule-of-thumb opportunities', 'scanvexa-seo' ), $sc['striking_queries'], 'query' );
			self::render_rows( __( 'Page-one pages with many impressions but a low click rate — consider a better title/description', 'scanvexa-seo' ), $sc['low_ctr_pages'], 'page' );
		endif;

		if ( is_array( $ga ) ) :
			?>
			<h4><?php esc_html_e( 'Google Analytics 4 (last 28 days)', 'scanvexa-seo' ); ?></h4>
			<?php
			self::render_ga_rows( __( 'Top pages by views', 'scanvexa-seo' ), $ga['top_pages'] );
			self::render_ga_rows( __( 'Pages with 100+ views but engagement under 30% — worth a look', 'scanvexa-seo' ), $ga['low_engagement'] );
		endif;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 */
	private static function render_rows( string $title, array $rows, string $dimension ): void {
		if ( empty( $rows ) ) {
			return;
		}
		?>
		<p><strong><?php echo esc_html( $title ); ?></strong></p>
		<table class="widefat striped">
			<thead><tr><th><?php echo esc_html( 'query' === $dimension ? __( 'Query', 'scanvexa-seo' ) : __( 'Page', 'scanvexa-seo' ) ); ?></th><th><?php esc_html_e( 'Clicks', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Impressions', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'CTR', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Position', 'scanvexa-seo' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $row[ $dimension ] ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['clicks'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['impressions'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['ctr'] * 100, 1 ) ); ?>%</td>
						<td><?php echo esc_html( number_format_i18n( $row['position'], 1 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 */
	private static function render_ga_rows( string $title, array $rows ): void {
		if ( empty( $rows ) ) {
			return;
		}
		?>
		<p><strong><?php echo esc_html( $title ); ?></strong></p>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Page', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Views', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Sessions', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Engagement rate', 'scanvexa-seo' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['path'] ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['views'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['sessions'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['engagement_rate'] * 100, 1 ) ); ?>%</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
