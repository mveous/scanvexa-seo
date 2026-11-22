# Sign in with Google: broker

Scanvexa SEO's **Sign in with Google** button needs a small hosted service that owns the Google OAuth client secret (a secret cannot ship inside a distributed plugin). `scanvexa-google-broker.php` is that service, as a single-file WordPress plugin. Install it on **your** server, never on customer sites.

1. **Google Cloud (once):** create an OAuth client of type *Web application*. Authorized redirect URI: `https://YOUR-BROKER/wp-json/scvx-broker/v1/callback`. Scopes: `webmasters.readonly`, `analytics.readonly` (sensitive scopes: submit the consent screen for Google verification, or customers see an "unverified app" warning).
2. **Broker site `wp-config.php`:** `define( 'SCVX_BROKER_CLIENT_ID', '…' ); define( 'SCVX_BROKER_CLIENT_SECRET', '…' );` then activate the plugin. Serve it over HTTPS and rate-limit it.
3. **Scanvexa SEO** (the plugin, or a customer's `wp-config.php`): `define( 'SCVX_GOOGLE_BROKER_URL', 'https://YOUR-BROKER/wp-json/scvx-broker/v1' );`. The button then appears on Settings → Google and on the dashboard. Without it, the plugin falls back to "use your own Google Cloud project".

Protocol: site → `/connect` → Google → `/callback` → site (one-time `grant`) → `/redeem` (server to server) → refresh token stored encrypted on the site; later `/refresh` returns short-lived access tokens. The broker keeps nothing permanently (state and grants are single-use transients, 10 and 2 minutes). The site sends the broker its address, one-time codes and its refresh token (for `/refresh`); never page content. The tab and the Data sharing panel say so.
