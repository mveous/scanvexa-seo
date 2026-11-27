<?php
/**
 * Renders the "Local SEO" settings tab.
 *
 * @package Scvx\Modules\LocalSeo
 */

namespace Scvx\Modules\LocalSeo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocalSeoTab {

	private const NAME = 'scvx_local';

	public function render(): void {
		$o = LocalSeoOptions::get();
		?>
		<div class="scvx-local">
			<?php $this->render_checks( $o ); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
				<input type="hidden" name="action" value="scvx_save_local_seo" />
				<?php wp_nonce_field( 'scvx_settings' ); ?>

				<?php $this->render_business( $o ); ?>
				<?php $this->render_address( $o ); ?>
				<?php $this->render_hours( $o ); ?>
				<?php $this->render_social( $o ); ?>
				<?php $this->render_locations( $o ); ?>
				<?php $this->render_shortcodes(); ?>

				<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function render_checks( array $o ): void {
		$checks  = LocalSeoOptions::checks( $o );
		$missing = count( array_filter( $checks, static fn( $c ) => ! $c['ok'] ) );
		?>
		<section class="scvx-card" aria-labelledby="scvx-local-checks">
			<div class="scvx-card__header"><h3 class="scvx-card__title" id="scvx-local-checks"><?php esc_html_e( 'Local SEO checklist', 'scanvexa-seo' ); ?></h3></div>
			<p class="scvx-field__help">
				<?php
				echo esc_html(
					0 === $missing
						? __( 'Everything search engines look for is filled in. Your business details are added to your home page (and the page you choose below).', 'scanvexa-seo' )
						/* translators: %d: number of items still missing */
						: sprintf( _n( '%d item still needs attention.', '%d items still need attention.', $missing, 'scanvexa-seo' ), $missing )
				);
				?>
			</p>
			<ul class="scvx-local__checks">
				<?php foreach ( $checks as $c ) : ?>
					<li class="scvx-chip <?php echo $c['ok'] ? 'scvx-chip--ok' : 'scvx-chip--warn'; ?>">
						<span class="dashicons <?php echo $c['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
						<span><strong><?php echo esc_html( $c['label'] ); ?>:</strong> <?php echo esc_html( $c['message'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function render_business( array $o ): void {
		?>
		<section class="scvx-card">
			<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Business details', 'scanvexa-seo' ); ?></h3></div>
			<?php
			$this->text( 'name', __( 'Business name', 'scanvexa-seo' ), $o['name'] );
			?>
			<div class="scvx-field">
				<label for="scvx-local-type"><?php esc_html_e( 'Business type', 'scanvexa-seo' ); ?></label>
				<select id="scvx-local-type" name="<?php echo esc_attr( self::NAME ); ?>[type]">
					<?php foreach ( LocalSeoOptions::types() as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $o['type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="scvx-field">
				<label for="scvx-local-description"><?php esc_html_e( 'Short description (optional)', 'scanvexa-seo' ); ?></label>
				<textarea id="scvx-local-description" class="large-text" rows="2" name="<?php echo esc_attr( self::NAME ); ?>[description]"><?php echo esc_textarea( $o['description'] ); ?></textarea>
			</div>
			<div class="scvx-field">
				<label for="scvx-local-logo"><?php esc_html_e( 'Logo or storefront photo', 'scanvexa-seo' ); ?></label>
				<div class="scvx-local__media">
					<input type="hidden" id="scvx-local-logo-id" name="<?php echo esc_attr( self::NAME ); ?>[logo_id]" value="<?php echo esc_attr( (string) $o['logo_id'] ); ?>" />
					<input type="url" id="scvx-local-logo" name="<?php echo esc_attr( self::NAME ); ?>[logo]" value="<?php echo esc_attr( $o['logo'] ); ?>" placeholder="https://" />
					<button type="button" class="scvx-button scvx-button--secondary" id="scvx-local-logo-pick"><?php esc_html_e( 'Choose image', 'scanvexa-seo' ); ?></button>
					<button type="button" class="scvx-button scvx-button--secondary" id="scvx-local-logo-clear"><?php esc_html_e( 'Remove', 'scanvexa-seo' ); ?></button>
				</div>
				<img id="scvx-local-logo-preview" class="scvx-local__preview" src="<?php echo esc_url( $o['logo'] ); ?>" alt="" <?php echo '' === $o['logo'] ? 'hidden' : ''; ?> />
			</div>
			<?php
			$this->text( 'phone', __( 'Phone', 'scanvexa-seo' ), $o['phone'], 'tel', __( 'Include the country code, for example +1 555 010 2030.', 'scanvexa-seo' ) );
			$this->text( 'email', __( 'Email', 'scanvexa-seo' ), $o['email'], 'email' );
			$this->text( 'price_range', __( 'Price range', 'scanvexa-seo' ), $o['price_range'], 'text', __( 'For example $$ or $10-$40.', 'scanvexa-seo' ) );
			?>
			<div class="scvx-field">
				<label for="scvx-local-page"><?php esc_html_e( 'Contact or location page', 'scanvexa-seo' ); ?></label>
				<?php
				wp_dropdown_pages(
					array(
						'name'              => self::NAME . '[location_page]',
						'id'                => 'scvx-local-page',
						'selected'          => (int) $o['location_page'],
						'show_option_none'  => __( 'None (home page only)', 'scanvexa-seo' ),
						'option_none_value' => '0',
					)
				);
				?>
				<p class="scvx-field__help"><?php esc_html_e( 'Business details are always added to your home page when it is a static page. Pick a page here to add them there as well.', 'scanvexa-seo' ); ?></p>
			</div>
		</section>
		<?php
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function render_address( array $o ): void {
		?>
		<section class="scvx-card">
			<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Address and map', 'scanvexa-seo' ); ?></h3></div>
			<?php
			$this->text( 'street', __( 'Street address', 'scanvexa-seo' ), $o['street'] );
			$this->text( 'city', __( 'City', 'scanvexa-seo' ), $o['city'] );
			$this->text( 'region', __( 'State or region', 'scanvexa-seo' ), $o['region'] );
			$this->text( 'postal', __( 'Postal code', 'scanvexa-seo' ), $o['postal'] );
			$this->text( 'country', __( 'Country', 'scanvexa-seo' ), $o['country'], 'text', __( 'A two-letter code such as US or GB works best.', 'scanvexa-seo' ) );
			$this->text( 'lat', __( 'Latitude', 'scanvexa-seo' ), $o['lat'], 'text', __( 'A number between -90 and 90, for example 40.7128. Both coordinates are needed.', 'scanvexa-seo' ) );
			$this->text( 'lng', __( 'Longitude', 'scanvexa-seo' ), $o['lng'], 'text', __( 'A number between -180 and 180, for example -74.0060.', 'scanvexa-seo' ) );
			?>
		</section>
		<?php
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function render_hours( array $o ): void {
		$n     = esc_attr( self::NAME );
		$modes = array(
			'closed' => __( 'Closed', 'scanvexa-seo' ),
			'open'   => __( 'Open (set times)', 'scanvexa-seo' ),
			'24h'    => __( 'Open 24 hours', 'scanvexa-seo' ),
		);
		?>
		<section class="scvx-card">
			<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Opening hours', 'scanvexa-seo' ); ?></h3></div>
			<p class="scvx-field__help"><?php esc_html_e( 'Choose Open and fill in up to three time ranges per day, for example a lunch and an evening shift. Leave unused ranges empty.', 'scanvexa-seo' ); ?></p>
			<div class="scvx-table-wrap">
				<table class="widefat striped scvx-table">
					<thead><tr><th><?php esc_html_e( 'Day', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Status', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Time ranges', 'scanvexa-seo' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( LocalSeoOptions::DAYS as $key => $english ) : ?>
						<?php $day = $o['hours'][ $key ]; ?>
						<tr>
							<td><label for="scvx-local-mode-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $this->day_label( $key ) ); ?></label></td>
							<td>
								<select id="scvx-local-mode-<?php echo esc_attr( $key ); ?>" name="<?php echo $n; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[hours][<?php echo esc_attr( $key ); ?>][mode]">
									<?php foreach ( $modes as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $day['mode'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td>
								<?php for ( $i = 0; $i < LocalSeoOptions::RANGE_SLOTS; $i++ ) : ?>
									<?php $r = $day['ranges'][ $i ] ?? array( '', '' ); ?>
									<span class="scvx-local__range">
										<input type="time" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: day, 2: range number */ __( '%1$s range %2$d opens', 'scanvexa-seo' ), $this->day_label( $key ), $i + 1 ) ); ?>" name="<?php echo $n; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[hours][<?php echo esc_attr( $key ); ?>][ranges][<?php echo (int) $i; ?>][open]" value="<?php echo esc_attr( $r[0] ); ?>" />
										<span aria-hidden="true">–</span>
										<input type="time" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: day, 2: range number */ __( '%1$s range %2$d closes', 'scanvexa-seo' ), $this->day_label( $key ), $i + 1 ) ); ?>" name="<?php echo $n; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[hours][<?php echo esc_attr( $key ); ?>][ranges][<?php echo (int) $i; ?>][close]" value="<?php echo esc_attr( $r[1] ); ?>" />
									</span>
								<?php endfor; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<h4><?php esc_html_e( 'Holidays and special days', 'scanvexa-seo' ); ?></h4>
			<p class="scvx-field__help"><?php esc_html_e( 'Dates that differ from the weekly hours. Past dates are ignored automatically.', 'scanvexa-seo' ); ?></p>
			<div class="scvx-table-wrap">
				<table class="widefat striped scvx-table" id="scvx-local-special">
					<thead><tr><th><?php esc_html_e( 'Date', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Label', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Status', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Hours (if open)', 'scanvexa-seo' ); ?></th></tr></thead>
					<tbody>
					<?php
					$rows = array_values( $o['special'] );
					for ( $i = 0; $i < 2; $i++ ) { // Always offer blank rows; JS can add more.
						$rows[] = array( 'date' => '', 'label' => '', 'mode' => 'closed', 'open' => '', 'close' => '' );
					}
					foreach ( $rows as $i => $sp ) {
						$this->special_row( (string) $i, $sp );
					}
					?>
					</tbody>
				</table>
			</div>
			<template id="scvx-local-special-tpl">
				<?php $this->special_row( '__INDEX__', array( 'date' => '', 'label' => '', 'mode' => 'closed', 'open' => '', 'close' => '' ) ); ?>
			</template>
			<p><button type="button" class="scvx-button scvx-button--secondary" id="scvx-local-special-add" data-next="<?php echo esc_attr( (string) count( $rows ) ); ?>"><?php esc_html_e( 'Add another date', 'scanvexa-seo' ); ?></button></p>
		</section>
		<?php
	}

	/**
	 * @param array<string,string> $sp
	 */
	private function special_row( string $i, array $sp ): void {
		$base = esc_attr( self::NAME ) . '[special][' . esc_attr( $i ) . ']';
		?>
		<tr>
			<td><input type="date" aria-label="<?php esc_attr_e( 'Date', 'scanvexa-seo' ); ?>" name="<?php echo $base; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[date]" value="<?php echo esc_attr( $sp['date'] ); ?>" /></td>
			<td><input type="text" aria-label="<?php esc_attr_e( 'Label', 'scanvexa-seo' ); ?>" name="<?php echo $base; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[label]" value="<?php echo esc_attr( $sp['label'] ); ?>" placeholder="<?php esc_attr_e( 'Public holiday', 'scanvexa-seo' ); ?>" /></td>
			<td>
				<select aria-label="<?php esc_attr_e( 'Status', 'scanvexa-seo' ); ?>" name="<?php echo $base; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[mode]">
					<option value="closed" <?php selected( $sp['mode'], 'closed' ); ?>><?php esc_html_e( 'Closed', 'scanvexa-seo' ); ?></option>
					<option value="open" <?php selected( $sp['mode'], 'open' ); ?>><?php esc_html_e( 'Open', 'scanvexa-seo' ); ?></option>
				</select>
			</td>
			<td>
				<input type="time" aria-label="<?php esc_attr_e( 'Opens', 'scanvexa-seo' ); ?>" name="<?php echo $base; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[open]" value="<?php echo esc_attr( $sp['open'] ); ?>" />
				<span aria-hidden="true">–</span>
				<input type="time" aria-label="<?php esc_attr_e( 'Closes', 'scanvexa-seo' ); ?>" name="<?php echo $base; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[close]" value="<?php echo esc_attr( $sp['close'] ); ?>" />
			</td>
		</tr>
		<?php
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function render_social( array $o ): void {
		?>
		<section class="scvx-card">
			<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Profiles and service areas', 'scanvexa-seo' ); ?></h3></div>
			<div class="scvx-field">
				<label for="scvx-local-social"><?php esc_html_e( 'Social profile and listing URLs', 'scanvexa-seo' ); ?></label>
				<textarea id="scvx-local-social" class="large-text code" rows="4" name="<?php echo esc_attr( self::NAME ); ?>[social]"><?php echo esc_textarea( implode( "\n", $o['social'] ) ); ?></textarea>
				<p class="scvx-field__help"><?php esc_html_e( 'One full web address per line (Facebook, Instagram, your directory listing and so on).', 'scanvexa-seo' ); ?></p>
			</div>
			<div class="scvx-field">
				<label for="scvx-local-areas"><?php esc_html_e( 'Service areas', 'scanvexa-seo' ); ?></label>
				<textarea id="scvx-local-areas" class="large-text" rows="3" name="<?php echo esc_attr( self::NAME ); ?>[areas]"><?php echo esc_textarea( implode( "\n", $o['areas'] ) ); ?></textarea>
				<p class="scvx-field__help"><?php esc_html_e( 'One city, region or neighbourhood per line. Leave empty if you only serve customers at your address.', 'scanvexa-seo' ); ?></p>
			</div>
		</section>
		<?php
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function render_locations( array $o ): void {
		$rows = array_values( $o['locations'] );
		while ( count( $rows ) < LocalSeoOptions::MAX_LOCATIONS && count( $rows ) < max( 2, count( $o['locations'] ) + 1 ) ) {
			$rows[] = array();
		}
		$fields = array(
			'name'    => __( 'Location name', 'scanvexa-seo' ),
			'url'     => __( 'Page URL', 'scanvexa-seo' ),
			'street'  => __( 'Street', 'scanvexa-seo' ),
			'city'    => __( 'City', 'scanvexa-seo' ),
			'region'  => __( 'State or region', 'scanvexa-seo' ),
			'postal'  => __( 'Postal code', 'scanvexa-seo' ),
			'country' => __( 'Country', 'scanvexa-seo' ),
			'phone'   => __( 'Phone', 'scanvexa-seo' ),
			'lat'     => __( 'Latitude', 'scanvexa-seo' ),
			'lng'     => __( 'Longitude', 'scanvexa-seo' ),
		);
		?>
		<section class="scvx-card">
			<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Multiple locations', 'scanvexa-seo' ); ?></h3></div>
			<div class="scvx-field scvx-field--checkbox">
				<label><input type="checkbox" name="<?php echo esc_attr( self::NAME ); ?>[multi_enabled]" value="1" <?php checked( $o['multi_enabled'] ); ?> /> <?php esc_html_e( 'This business has more than one location', 'scanvexa-seo' ); ?></label>
				<p class="scvx-field__help">
					<?php
					/* translators: %d: maximum number of locations */
					echo esc_html( sprintf( __( 'Add up to %d extra locations. Empty rows are ignored.', 'scanvexa-seo' ), LocalSeoOptions::MAX_LOCATIONS ) );
					?>
				</p>
			</div>
			<?php foreach ( $rows as $i => $loc ) : ?>
				<details class="scvx-details" <?php echo ! empty( $loc ) ? 'open' : ''; ?>>
					<summary><?php echo esc_html( ! empty( $loc['name'] ) ? $loc['name'] : sprintf( /* translators: %d: location number */ __( 'Location %d', 'scanvexa-seo' ), $i + 1 ) ); ?></summary>
					<div class="scvx-local__grid">
						<?php foreach ( $fields as $f => $label ) : ?>
							<div class="scvx-field">
								<label for="scvx-local-loc-<?php echo (int) $i; ?>-<?php echo esc_attr( $f ); ?>"><?php echo esc_html( $label ); ?></label>
								<input type="<?php echo 'url' === $f ? 'url' : 'text'; ?>" id="scvx-local-loc-<?php echo (int) $i; ?>-<?php echo esc_attr( $f ); ?>" name="<?php echo esc_attr( self::NAME ); ?>[locations][<?php echo (int) $i; ?>][<?php echo esc_attr( $f ); ?>]" value="<?php echo esc_attr( (string) ( $loc[ $f ] ?? '' ) ); ?>" />
							</div>
						<?php endforeach; ?>
					</div>
				</details>
			<?php endforeach; ?>
		</section>
		<?php
	}

	private function render_shortcodes(): void {
		?>
		<section class="scvx-card">
			<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Shortcodes', 'scanvexa-seo' ); ?></h3></div>
			<p class="scvx-field__help"><?php esc_html_e( 'Show your details on any page:', 'scanvexa-seo' ); ?></p>
			<ul>
				<li><code>[scvx_business_address]</code> <?php esc_html_e( 'Address and phone. Options: show_name, show_phone, show_email ("yes" or "no").', 'scanvexa-seo' ); ?></li>
				<li><code>[scvx_business_hours]</code> <?php esc_html_e( 'Weekly hours with an "Open now" note in your site timezone. Options: show_open_now, show_special.', 'scanvexa-seo' ); ?></li>
				<li><code>[scvx_business_map]</code> <?php esc_html_e( 'A plain link to the map. Nothing is loaded from other sites. Option: text.', 'scanvexa-seo' ); ?></li>
			</ul>
		</section>
		<?php
	}

	private function text( string $key, string $label, string $value, string $type = 'text', string $help = '' ): void {
		$id = 'scvx-local-' . $key;
		?>
		<div class="scvx-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" <?php echo '' !== $help ? 'aria-describedby="' . esc_attr( $id ) . '-help"' : ''; ?> />
			<?php if ( '' !== $help ) : ?>
				<p class="scvx-field__help" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function day_label( string $key ): string {
		global $wp_locale;
		$index = array( 'sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6 );
		return $wp_locale->get_weekday( $index[ $key ] );
	}
}
