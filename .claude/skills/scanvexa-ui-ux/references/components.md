# Markup recipes (copy, then adapt)

All classes exist in `admin/css/admin.css`. Output is escaped; strings use the `scanvexa-seo` text domain.

## Settings tab skeleton

```php
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
	<input type="hidden" name="action" value="scvx_save_settings" />
	<input type="hidden" name="tab" value="example" />
	<?php wp_nonce_field( 'scvx_settings' ); ?>

	<p class="scvx-field__help"><?php esc_html_e( 'One sentence: what this does and whether it is on.', 'scanvexa-seo' ); ?></p>

	<div class="scvx-field scvx-field--checkbox">
		<label>
			<input type="checkbox" name="settings[enabled]" value="1" <?php checked( ! empty( $values['enabled'] ) ); ?> />
			<?php esc_html_e( 'Turn on example feature', 'scanvexa-seo' ); ?>
		</label>
		<p class="scvx-field__help"><?php esc_html_e( 'Consequence in plain words.', 'scanvexa-seo' ); ?></p>
	</div>

	<div class="scvx-field">
		<label for="scvx-example-limit"><?php esc_html_e( 'Limit', 'scanvexa-seo' ); ?></label>
		<input type="number" id="scvx-example-limit" name="settings[limit]" min="1" max="500" value="<?php echo esc_attr( (string) (int) $values['limit'] ); ?>" aria-describedby="scvx-example-limit-help" />
		<p class="scvx-field__help" id="scvx-example-limit-help"><?php esc_html_e( 'Range and what happens at the limit.', 'scanvexa-seo' ); ?></p>
	</div>

	<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
</form>
```

## Status line with badge

```php
<p>
	<?php esc_html_e( 'Google:', 'scanvexa-seo' ); ?>
	<span class="scvx-badge <?php echo $connected ? 'scvx-badge--ok' : 'scvx-badge--off'; ?>">
		<?php echo $connected ? esc_html__( 'Connected', 'scanvexa-seo' ) : esc_html__( 'Not connected', 'scanvexa-seo' ); ?>
	</span>
	<?php /* translators: %s: date and time */ echo esc_html( sprintf( __( 'Last refreshed %s', 'scanvexa-seo' ), $when ) ); ?>
</p>
```

## Call-to-action card (feature not set up yet)

```php
<div class="scvx-card scvx-card--cta">
	<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Connect Google', 'scanvexa-seo' ); ?></h3></div>
	<p><?php esc_html_e( 'What the user gets, in one sentence. Read-only and optional.', 'scanvexa-seo' ); ?></p>
	<a class="scvx-button scvx-button--primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Set up Google connection', 'scanvexa-seo' ); ?></a>
</div>
```

## Separate action forms (never share one <form> with settings)

```php
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
	<input type="hidden" name="action" value="scvx_example_refresh" />
	<?php wp_nonce_field( 'scvx_settings' ); ?>
	<button type="submit" class="scvx-button"><?php esc_html_e( 'Refresh data now', 'scanvexa-seo' ); ?></button>
</form>
```
Handler: verify the nonce, check `CapabilityManager::current_user_can( 'manage_settings' )`, do the work, `wp_safe_redirect` back with `status=saved|error` (the page shows a toast).

## Data table with a stated range

```php
<h4><?php esc_html_e( 'Top pages (last 28 days)', 'scanvexa-seo' ); ?></h4>
<table class="widefat striped">
	<thead><tr><th><?php esc_html_e( 'Page', 'scanvexa-seo' ); ?></th><th><?php esc_html_e( 'Clicks', 'scanvexa-seo' ); ?></th></tr></thead>
	<tbody>
		<?php foreach ( $rows as $row ) : ?>
			<tr><td><?php echo esc_html( $row['page'] ); ?></td><td><?php echo esc_html( number_format_i18n( $row['clicks'] ) ); ?></td></tr>
		<?php endforeach; ?>
	</tbody>
</table>
```

## Empty state

```php
<p class="scvx-field__help">
	<?php esc_html_e( 'No data yet. Connect Google and press "Refresh data now" to load the last 28 days.', 'scanvexa-seo' ); ?>
</p>
```

## Warning / error notice inside a tab

```php
<div class="notice notice-warning inline"><p><?php echo esc_html( $message ); ?></p></div>
```
Use `notice-error` for failures, `notice-success` for confirmations that persist (transient confirmations use the toast the SettingsView already renders from `?status=`).

## New CSS rule checklist

- Selector under `.scvx-page` or an existing `.scvx-*` block; BEM-ish name `.scvx-thing__part--modifier`.
- Colours/sizes from tokens only; spacing from 4/8/12/16/24/32.
- Logical properties for direction (`margin-inline-start`).
- A `@media (max-width: 782px)` rule if it has more than one column.
- Added next to related rules, not appended at the end of the file.
