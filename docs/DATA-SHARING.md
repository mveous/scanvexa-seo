# Outbound data inventory

Traced from the code (search for `wp_remote_*`, `curl_*` and the bundled AI Client SDK in `scanvexa-seo` and `scanvexa-seo-pro`). The Privacy tab ("Data sharing") in Settings shows the Free destinations live from `Scvx\DataSharing\Inventory`.

## Scanvexa SEO Free — 3 destinations, all optional

| Destination | Endpoint host | Called from | When | Credentials |
|---|---|---|---|---|
| OpenAI | `api.openai.com` | `AIProviderManager::generate()`, `AbstractProvider::validate_api_key()/get_models()` | Only when a user triggers an AI action, or an API key is saved/checked | Your API key (stored encrypted, never logged) |
| Google Gemini | `generativelanguage.googleapis.com` | same | same | same |
| Anthropic | `api.anthropic.com` | same | same | same |

Nothing else leaves the site: scans, broken-link detection (path matching, no requests), sitemap, schema, llms.txt, breadcrumbs, cron throttling and the dashboard are local. Nothing is sent to Scanvexa.

### Data categories sent to AI providers (opt-out per category)

| Data type id | Prompt fields | Sent by |
|---|---|---|
| `page_title` | `content_title` | title, meta description, keywords, schema, ALT text |
| `content_excerpt` | `excerpt`, `surrounding_context` | title, meta description, keywords, schema (excerpt); ALT text (page text snippet) |
| `page_body` | `body` | content-analysis prompt only (not used by any Free feature today) |
| `focus_keyword` | `focus_keyword` | title, meta description |
| `site_identity` | `site_name`, site language (system prompt) | every request |
| `page_url` | `url` | schema generation |
| `author_name` (personal data) | `author` | schema generation |
| `dates` | `published_date`, `modified_date` | schema generation |
| `file_name` | `file_name` | ALT text (the image itself is never uploaded) |

Opt-outs are enforced in `PromptManager` (`render_context()`, the ALT-text builder and the base system prompt). A test fails if a prompt field is added without a data type.

### The request log

Option `scvx_data_sharing_log` (latest 200 entries, 30 days). Each entry holds only: time, destination, endpoint (scheme + host + path), HTTP method, purpose slug, trigger (`admin_request`/`scheduled`), outcome, error code, characters sent per data type, and the data types left out by an opt-out. It never holds prompts, page content, responses, API keys, URLs of pages, author names, user IDs or error messages. `Logger::sanitize()` rebuilds every entry from that whitelist.

## Scanvexa SEO Pro (not covered by the Free panel — see "Remaining work")

| Destination | Endpoint | Code | Data |
|---|---|---|---|
| AI providers (autopilot) | same three hosts | `Agent/SEOAgent.php` → Free `AIProviderManager::generate()` | Issue list text built by Pro. Logged by Free as `unclassified` (size only); cannot be field-filtered. |
| Competitor pages | URL entered by the admin | `Competitor/CompetitorAnalyzer.php` (`wp_remote_get`) | Request carries the site URL in the User-Agent; page is fetched, not sent. |
| IndexNow | `api.indexnow.org` | `Indexing/IndexNow.php` | Page URLs and the IndexNow key (public by design). Only if turned on under Technical SEO. Listed and logged in Free's Data sharing screen. |
| Link Health | the external links in your content | `LinkHealth/LinkChecker.php` | The link's URL only. Only if Link Health and external checks are on. |
| Licensing server | `account.mveous.com`, `/wp-json/sml/v1/` (validate, deactivate, update-check, download) | `License/LicenseClient.php` | License key, site domain, product slug. |
| Google OAuth | `oauth2.googleapis.com/token` | `SearchConsole/OAuthClient.php` | OAuth client ID/secret, authorization/refresh token. |
| Google Search Console | `www.googleapis.com/webmasters/v3/sites/` | `SearchConsole/SearchConsoleClient.php` | Access token, site property, date range. |

Add-ons register destinations with the `scvx/data_sharing_destinations` filter and log through `Scvx\DataSharing\Logger::record()`.

## Google integrations (off until enabled in Settings → Google)

| Destination | Host | Sends | Notes |
|---|---|---|---|
| Google sign-in (OAuth) | `oauth2.googleapis.com` | Your OAuth client ID/secret and refresh token | No site content. Secrets stored encrypted, never logged. |
| Search Console | `www.googleapis.com/webmasters/v3` | Property address + date range | Read-only. Property is replaced by `_` in the log. |
| Analytics 4 | `analyticsdata.googleapis.com`, `analyticsadmin.googleapis.com` | GA4 property id + date range | Read-only. Property id replaced by `_` in the log. |
| PageSpeed Insights | `www.googleapis.com/pagespeedonline/v5` | The page URL (own-site URLs only) and optional API key | The only Google call that sends site data; logged as a URL size only. |

Pro reuses this single Google login through the `scvx/google_connected`, `scvx/google_access_token` and `scvx/google_sc_property` filters.
