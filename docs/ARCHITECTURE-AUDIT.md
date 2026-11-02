# Scanvexa SEO Free — Architecture Audit

Audit date: 2026-10-28. Version audited: 1.0.3 (`main` @ `7fdcf5f`).
Method: source reading and call-path tracing. **No WordPress runtime, database or PHPUnit was available**, so nothing below is runtime-verified unless stated. Items are tagged **[V]** verified in source, **[R]** risk/unverified at runtime.

## 1. Baseline

| Check | Result |
|---|---|
| Working tree | Clean (only the new `.claude/agents/` and this doc are untracked) |
| `php -l` on all 62 own PHP files (PHP 8.4.13) | Pass, 0 failures |
| `node --check` on `admin/js/*.js` | Pass |
| PHPUnit / PHPCS / static analysis | **Not run**: no `tests/`, no `phpunit.xml`, no `phpcs.xml`, no `vendor/bin`, no CI. Free's unit tests were deleted in commit `1946227` |
| Tested on PHP 8.0 / 8.1 | **Not possible** (only 8.4 installed) |
| DB / WP runtime checks | Not done. Direct DB access was not authorized |
| Declared support | PHP ≥ 8.0, WP ≥ 7.0 (`scanvexa-seo.php:6-7`, `readme.txt`) |

## 2. Component map

```
scanvexa-seo.php  ── constants, PHP guard, vendor/autoload.php, Core\Autoloader (PSR-4 Scvx\ → includes/)
   │  plugins_loaded@5 → scvx()->boot()
   ▼
Core\Plugin (singleton + service array; set() is PRIVATE)
   ├─ maybe_upgrade()  → Database\Migrator::install() when scvx_db_version != SCVX_DB_VERSION
   ├─ register_services()  (then calls register() on every Registrable)
   │    capabilities        Features\CapabilityManager      (filter scvx/capability)
   │    ai.usage            AI\UsageTracker                 (hooks scvx/ai_request_completed)
   │    ai.prompts          AI\PromptManager
   │    ai.providers        AI\AIProviderManager            (action scvx/register_ai_providers fired in ctor)
   │    seo.meta_repository SEO\Metadata\MetaRepository     (postmeta _scvx_*)
   │    seo.meta_output     SEO\Metadata\MetaOutput         (title/robots/canonical/description/OG/Twitter)
   │    seo.metabox         SEO\Metadata\MetaboxManager     (register_post_meta, classic metabox, editor assets)
   │    seo.breadcrumbs     SEO\Breadcrumbs\BreadcrumbsGenerator (shortcode)
   │    seo.analyzer        Content\Analyzer\SeoAnalyzer  ◄─ uses ContentScanner
   │    seo.auditor         SEO\Audit\SiteAuditor         ◄─ uses its OWN SeoAnalyzer + ContentScanner instances
   │    schema.generator    Schema\SchemaGenerator          (wp_head@5; filter scvx/schema_graph)
   │    sitemap.generator   Sitemap\SitemapGenerator        (rewrite + template_redirect, transient cache)
   │    sitemap.robots      Sitemap\RobotsTxt
   │    compat.seo_plugins  Compatibility\SeoPluginDetector (per-area "controls()" gate)
   │    cron.scheduler      Cron\Scheduler                  (scvx_15min → SiteAuditor::run_batch(100))
   │    admin.settings / admin.menu / admin.assets          ONLY when is_admin()
   │    rest                REST\RestBootstrap → 6 controllers (filter scvx/rest_controllers)
   └─ do_action('scvx/loaded', $plugin)
AI request path:
  REST /ai/generate or /issues/{id}/fix → Generators\* (new'd per request) → UsageTracker::can_make_request
   → AIProviderManager::generate → Providers\{OpenAI,Gemini,Anthropic}Provider → AbstractProvider::complete_via_ai_client
   → WordPress AiClient SDK (core on WP ≥ 7.0; provider packages in includes/ai-providers/vendor) → do_action(scvx/ai_request_completed) → UsageTracker::record
```

## 3. Feature → file mapping

| Feature | Entry point | Implementation | Storage |
|---|---|---|---|
| SEO title / description / canonical / robots / OG / Twitter | `wp_head`, `pre_get_document_title`, `wp_robots`, `get_canonical_url` | `MetaOutput` | postmeta via `MetaRepository` |
| Editing meta | Block editor panel `editor.js` (meta via `useEntityProp`); classic metabox | `MetaboxManager`, `MetaRepository` | `_scvx_*` postmeta |
| XML sitemap | rewrite → `template_redirect` | `SitemapGenerator` (post types only) | transient `scvx_sitemap_*` |
| robots.txt line | `robots_txt` filter | `RobotsTxt` | none |
| Schema JSON-LD | `wp_head@5` | `SchemaGenerator` (+ per-post override `_scvx_schema_json`) | postmeta |
| Content analysis | REST `POST /analyze` (editor) | `SeoAnalyzer`, `ContentScanner` | none |
| Site audit | REST `POST /scan` (50/batch) and cron (100/batch) | `SiteAuditor` | tables `scans`,`issues`,`index`,`activity`; options `scvx_scan_queue`, `_accumulator`, `_current_scan_id`, `_last_scan_summary` |
| Issues list / AI fix | Dashboard `?view=issues`; REST `POST /issues/{id}/fix` | `IssuesView`, `ScanController`, Title/MetaDescription generators | `issues` |
| AI generation | REST `POST /ai/generate` | `AIController` + generators | `ai_usage` |
| Settings | `admin-post.php` actions (3) | `Admin\Settings` + `SettingsView/Tabs` | option `scvx_settings` |
| API keys | Settings → AI tab | `AIProviderManager` | option `wp_ai_client_provider_credentials` (plaintext) |
| Dashboard | menu → `DashboardView` (server-rendered) | `SiteAuditor::get_latest_summary`, `UsageTracker::get_summary` | options / `ai_usage` |

REST routes not called by any bundled JS (external-API only): `GET /dashboard`, `GET /settings`, `GET /schema/{id}`, `GET /issues`. AI features `alt_text`, `keywords`, `schema` have **no UI caller** (editor.js only sends `title`, `meta_description`).

## 4. Dependency map (own code)

- No circular class dependencies found. Coupling is via the service locator `Plugin::instance()->get()` (used in `AbstractGenerator`, `AbstractController`, `MetaOutput`, `SchemaGenerator`, `SeoAnalyzer`, `SitemapGenerator`, `RobotsTxt`, `Scheduler`, views).
- Services constructed outside the container: `SiteAuditor` → `new SeoAnalyzer`, `new ContentScanner` (`SiteAuditor.php:46-47`); `SitemapGenerator` → `new MetaRepository` (`:150`); generators `new`'d in `AIController.php:73-77`, `ScanController.php:106`.
- Frontend classes read `scvx_settings` directly with `get_option` and no defaults merge (≥9 sites) instead of `Settings::get_all()`, because `Settings` only exists when `is_admin()`.

## 5. Free ↔ Pro contract (a sibling `scanvexa-seo-pro` 1.0.0 is installed)

Pro (`Requires Plugins: scanvexa-seo`, PHP 8.1) boots at `plugins_loaded@20` and guards on `function_exists('Scvx\scvx')`. Free symbols Pro uses: `Scvx\scvx()`, `Database\Migrator` (19×), `Core\Registrable` (14×), `REST\Controllers\AbstractController` (13×), `Core\Plugin`, `Admin\Settings`, `AI\Generators\{AbstractGenerator,TitleGenerator,MetaDescriptionGenerator}`, container ids `capabilities`, `seo.auditor`, `seo.meta_repository`, `ai.providers`, `admin.settings`, hooks `scvx/schema_graph`, `scvx/rest_controllers`.

**Verified breaks (Free removed things Pro still needs):**
1. **[V] `Scvx\Security\Encryption` missing.** Removed from Free in `179bd70`. Pro calls `encrypt/decrypt/mask` unguarded at `LicenseManager.php:82,149,184,210` and `OAuthClient.php:57,65,132,211` → `Error: Class not found` when saving a license or Search Console credentials.
2. **[V] `admin/views/partials/header.php` missing.** Removed in `4b48ca3` (converted to `Admin\Views\HeaderPartial`). 13 Pro admin views do `require SCVX_DIR . 'admin/views/partials/header.php'` (e.g. `activity.php:18`) → fatal on every such Pro screen. The deleted file also expected `$active_tab` and rendered the AISEOAutopilot nav, so it is not a drop-in for the current header.
3. **[V]** `Plugin::set()` is private (`Plugin.php:135`) although the `scvx/loaded` docblock says extensions "register their own services" (`:72-77`). Pro uses its own container instead.
4. **[V]** Monthly AI limit is enforced only in `AbstractGenerator::run()` (`:40`), not in `AIProviderManager::generate()` (`:245`), which its docblock calls "the single entry point". Pro code calling `ai.providers->generate()` directly (`SEOAgent.php:47`) bypasses it. **[R]** whether Pro checks `can_make_request()` itself — not traced.
5. **[V]** `SchemaGenerator` returns the per-post override before applying `scvx/schema_graph` (`:102-106` vs `:234`), so Pro schema additions are skipped for overridden posts.
6. PHP floors differ: Free 8.0, Pro 8.1 (acceptable; Free must still run alone).

Free does not reference Pro classes, tables, constants or functions [V] (grep of `includes/`). Free is independent.

## 6. Defects and risks (by priority)

### P1 — fatal / data-exposure
| # | Finding | Evidence |
|---|---|---|
| 1 | Pro contract breaks (§5 items 1–2) | above |
| 2 | **Fatal on PHP 8.0.** Root `vendor/composer/platform_check.php` demands PHP ≥ 8.1 (generated from dev deps) and `vendor/autoload.php` is required unconditionally; the PHP guard lets 8.0 through | `scanvexa-seo.php:7,42,69-71`; `vendor/composer/platform_check.php:5` **[R]** not run on 8.0 |
| 3 | **API keys stored in plaintext**, in a non-prefixed, autoloaded option `wp_ai_client_provider_credentials`; not removed by "remove all data" uninstall; docs claim a "plugin-private option" | `AIProviderManager.php:179-195`, `uninstall.php:43-48`, `readme.txt` FAQ. **[R]** whether core/other plugins read that option name was not verified |

### P2 — incorrect behavior
| # | Finding | Evidence |
|---|---|---|
| 4 | `GET /settings` always returns `{}`: `admin.settings` is only registered under `is_admin()`, which is false for REST | `Plugin.php:120-124`, `SettingsController.php:43,48` |
| 5 | REST-started scans are logged `triggered_by='cron'` for the same reason | `SiteAuditor.php:132` |
| 6 | Classic metabox can never clear "noindex": unchecked boxes are absent from `$_POST`, and `update()` only touches submitted keys | `MetaboxManager.php:104,130`, `MetaRepository.php:98` |
| 7 | Classic metabox is also rendered in the block editor and writes the same meta as the sidebar → stale overwrite possible | `MetaboxManager.php:31,64-75` **[R]** |
| 8 | No scan lock: REST `run_batch` and cron tick both read-modify-write the queue option → duplicate processing, inflated accumulator | `SiteAuditor.php:60-85`, `Scheduler.php:58-76` **[R]** |
| 9 | "Run SEO Scan" processes one batch of 50 then reloads; confirm text says it "runs in the background". Sites >50 posts show no summary until cron (100/15 min) finishes; no progress UI | `ScanController.php:137`, `admin.js:50-60`, `Assets.php:55` |
| 10 | Index rows never removed on delete/trash/unpublish; duplicate detection then raises issues for trashed/draft posts (`get_post` doesn't check status) | no delete hooks (grep); `SiteAuditor.php:471-518` |
| 11 | "Effective title/description" defined three ways: `MetaOutput.php:61-69,204-222`, `SiteAuditor.php:170-176`, `SeoAnalyzer.php:49-51`. Auditor falls back to content text, so `missing_description` practically never fires, while the analyzer scores the same post 0 for "no meta description" | cited lines |
| 12 | Schema category score hard-coded to 100 with 15% weight → overall score not derived from findings | `SiteAuditor.php:30-36,412` |
| 13 | Schema graph references `home_url('/#website')` but emits no WebSite node (dangling `@id`); readme advertises WebSite schema | `SchemaGenerator.php:160` |
| 14 | `wp_robots` modifications not gated by any compatibility area, unlike title/meta/canonical/OG/schema/sitemap | `MetaOutput.php:41,77-107`, `SeoPluginDetector.php:22` |
| 15 | Core `wp-sitemap.xml` is not disabled → two sitemaps served | no `wp_sitemaps_*` usage (grep) |
| 16 | Sitemap cache purge is a raw `DELETE` on `options`: misses object-cache transients, leaves timeout rows, runs on every `save_post` (revisions/autosaves) | `SitemapGenerator.php:40-41,199-207` |

### P3 — efficiency, hygiene, documentation
- Per post, `the_content` is applied and `ContentScanner` run twice, and `find_broken_links` (with `url_to_postid` per link) is run twice (`SiteAuditor.php:166-168,253,382`). Full ID list is stored in one option (`:95-106`).
- Unused: tables `actions`, `keywords`, `redirects`; `activity` is written once, never read; `ai_usage.object_type/object_id` never set; capabilities `manage_redirects`, `approve_actions`; settings `site_type`, `strip_category_base`, `facebook_app_id`, `focus_keyword_enabled`. **Do not remove**: Pro uses `Migrator` and may use these. Document instead.
- Constants `SCVX_MIN_WP` ('6.0' vs header 7.0), `SCVX_FILE`, `SCVX_BASENAME`, `SCVX_TEXT_DOMAIN` unused.
- `UsageTracker::PRICING` is exact-match on model id; unlisted/dated ids silently cost 0 (`:30-77,128-139`).
- `PluginDocumentSettingPanel` from `wp.editPost` is deprecated in newer WP (`editor.js:15`) **[R]**.
- Generators have no shared interface; `AIController::ALLOWED_FEATURES` is a closed private list.
- `AIProviderManager::get_providers()` does `new $class('')` for every provider, so third-party providers must keep that constructor signature, which `AIProviderInterface` doesn't state (`:63`).
- `readme.txt` over-claims vs code: ALT text "analyze the image" (code sends file name + context only: `AltTextGenerator.php:23-39`), sitemaps for "taxonomies" (post types only), "request logs" (none), schema "FAQs", model list (Claude 3.5 / Gemini 1.5) vs live model listing. `.distignore` comment says root `vendor/` ships `wp-ai-client`; it does not exist there.

## 7. Feature inventory

| Feature | Status | Notes |
|---|---|---|
| Title/description/canonical/robots/OG/Twitter output | IMPLEMENTED BUT NEEDS IMPROVEMENT | #11, #14; output code itself is escaped |
| Classic-editor meta saving | BROKEN (noindex clear) | #6, #7 |
| Block-editor panel (title, description, keyword, canonical, noindex, score) | IMPLEMENTED, NOT VERIFIED at runtime | needs editor test |
| XML sitemap | IMPLEMENTED BUT NEEDS IMPROVEMENT | post types only; #15, #16 |
| robots.txt sitemap line | IMPLEMENTED, NOT VERIFIED | |
| Basic JSON-LD | IMPLEMENTED BUT NEEDS IMPROVEMENT | #13 |
| Content analysis (headings, ALT, links, keyword, readability) | IMPLEMENTED, heuristics only | scores are weighted heuristics, not search-engine signals |
| Site audit / issues | PARTIALLY IMPLEMENTED | #8-#12; checks are content-scan only (no HTTP crawl, no Core Web Vitals) |
| Scan history | PARTIALLY IMPLEMENTED | `scans` written, no UI reads it |
| AI title / meta description | IMPLEMENTED, NOT VERIFIED (needs a live key) | |
| AI ALT text / keywords / schema | MISSING UI (REST only) | |
| Usage tracking / monthly limit | IMPLEMENTED BUT NEEDS IMPROVEMENT | limit enforced only in generators |
| BYOK key storage | IMPLEMENTED BUT NEEDS IMPROVEMENT | #3 |
| Redirects, keyword tracking, actions/approvals | MISSING in Free (tables only) | Pro territory; leave |
| Free↔Pro extension points | PARTIALLY IMPLEMENTED | §5 |

## 8. Proposed implementation plan (small, reviewable tasks)

Each task: files, acceptance criteria, regression risk. None are applied yet.

1. **T1 PHP floor** (P1-2). *Decision needed:* raise `Requires PHP` to 8.1 (matches Pro and the vendor platform check) **or** stop loading the dev-only root `vendor/autoload.php` (not needed at runtime; `Core\Autoloader` already maps `Scvx\`). Files: `scanvexa-seo.php` (+ `readme.txt` if raising). Risk: low.
2. **T2 Pro contract restore.** *Decision needed:* (a) re-add `Scvx\Security\Encryption` to Free (original API: `encrypt/decrypt/mask`, AES-GCM keyed from WP salts, recoverable from `git show 179bd70^:includes/Security/Encryption.php`) and use it for API keys (also fixes #3), and (b) provide a compatibility `admin/views/partials/header.php` shim that renders `HeaderPartial`, **or** change Pro to call `HeaderPartial`. Free-side options keep Pro unmodified; Pro-side edit is cleaner long-term.
3. **T3 Key storage** (P1-3): encrypt on write, transparent read of existing plaintext (migrate lazily), add option to the uninstall list, mark non-autoload. Risk: salt rotation makes keys unreadable → fail soft with "re-enter key".
4. **T4 Settings accessor**: register `admin.settings` outside `is_admin()` (cheap; it only wires `admin_post_*`) or move reads to a shared accessor; fixes #4/#5; later replace raw `get_option` calls.
5. **T5 Classic metabox**: send a hidden `ai_seo[robots_noindex]=0` before the checkbox; add `__block_editor_compatible_meta_box` / `__back_compat_meta_box` flags so the box is hidden in the block editor (#6, #7). Add test.
6. **T6 Scan lock + status**: transient/option lock around `run_batch`, scan status `running/completed/failed`, stale-lock recovery, real progress in the dashboard, button text matches behavior (#8, #9).
7. **T7 Index hygiene**: remove index/issue rows on `before_delete_post`/status change; exclude non-published posts in duplicate detection (#10).
8. **T8 Single "effective meta" resolver** reused by `MetaOutput`, `SiteAuditor`, `SeoAnalyzer` — the extension point Pro should also use (#11). Decide whether "missing description" means "no explicit description" (recommended; auto-excerpt is a fallback, not a pass).
9. **T9 Score honesty**: derive schema category from a real check, or drop it from the weighted overall (#12).
10. **T10 Schema**: emit a WebSite node, apply `scvx/schema_graph` to overrides (#13, §5-5).
11. **T11 Usage limit in `AIProviderManager::generate`** (§5-4) so every caller is covered.
12. **T12 Sitemap/robots**: gate `wp_robots` by a compat area; optionally disable core sitemaps when Scanvexa controls the sitemap; use `delete_transient` set + `wp_cache` aware purge (#14–#16).
13. **T13 Perf**: compute content/structure/broken-links once per post.
14. **T14 Docs/readme accuracy** and `Plugin::set`/`register_service()` doc fix.
15. **T15 Test harness**: add PHPUnit with the same hand-rolled-stub approach Pro's `tests/bootstrap.php` uses, covering T5, T6, T8, T10, T11 first.

## 9. Regression risks and test requirements

- Fresh install + upgrade from 1.0.0 → 1.0.3 data (existing `scvx_settings`, `_scvx_*` postmeta, tables). No column renames or drops are proposed.
- Pro active/inactive/missing, activation order (Pro file loaded before Free), Pro with Free deactivated.
- Block editor *and* classic editor save round-trips; noindex set/clear.
- Concurrent scan attempts (REST + cron), interrupted scan, empty site, 5k+ posts.
- Sitemap with another SEO plugin active; robots.txt with a physical file.
- Key save/replace/delete with and without salts changed; uninstall with the opt-in flag.
- PHP 8.0, 8.1, 8.4 and WP 7.0/7.1 matrix (only 8.4 / 7.1.3 available locally).

## 10. Not examined / unverified

Live AI provider calls (no API key configured), Plugin Check results, `languages/` contents, third-party SDK internals, Pro's own correctness, behavior on PHP 8.0/8.1 and WP 7.0 (only PHP 8.4 / WP 7.1.3 available), and the block-editor sidebar UI (its REST save path was tested, the panel itself was not driven).

## 11. Implementation status (this pass)

Verification key: **unit** = `php tests/run.php` (34 tests, dependency-free harness with WordPress stubs); **live** = exercised against the Local site in a browser. Test data: 134 `[SCVX-TEST]` items in category "SCVX Test Data".

| Task | Change | Verified |
|---|---|---|
| T1 | Stopped loading the dev-only root `vendor/autoload.php` (its platform check demands PHP 8.1 while Free declares 8.0) | unit (source check). Not run on PHP 8.0 |
| T2 | Restored `Scvx\Security\Encryption` (same stored format) and `admin/views/partials/header.php` include shim (`HeaderPartial` gained opt-in `keep_open`) for the Pro add-on | unit. **Not live-tested with Pro active** (Pro is inactive on the site) |
| T3 | API keys encrypted in non-autoloaded `scvx_ai_credentials`; legacy plaintext keys migrated on first read and scrubbed; uninstall removes it and the scan-state options | unit |
| T4 | `admin.settings` registered on every request; scan `triggered_by` uses `wp_doing_cron()` | live (`GET /settings` returns all 9 sections) |
| T5 | Classic metabox: hidden `0` so noindex can be cleared; box hidden in the block editor | unit incl. negative control. Block editor not driven |
| T6 | Atomic scan lock (`INSERT IGNORE` + compare-and-swap), failed/skipped counts, stale `running` scans retired, button loops batches with progress, dashboard shows in-progress | live (3 batches 50/50/36, 0 failed). Lock race only emulated in unit tests |
| T7 | Index/issue cleanup on delete or leaving `publish`; duplicates only from published posts | live (trashing a post removed its issues immediately) |
| T8 | Missing/duplicate description use the explicit description only | live (duplicate_description 69 → 2) |
| T9 | Schema category reported as `null` (not measured), excluded from overall score | live |
| T10 | `WebSite` node added; `scvx/schema_graph` filter now applies to overrides | live (no dangling `@id`) |
| T11 | Monthly AI limit enforced in `AIProviderManager::generate()` | unit |
| T12 | `wp_robots` gated by the `meta` compat area; sitemap purge via `delete_transient`, ignoring revisions | live (purge), unit (gate) |
| T13 | Render, parse and broken-link check once per post | live (scan time dropped) |
| T14 | `readme.txt` claims aligned with the code; dev folders added to `.distignore` | n/a |
| T15 | "Fix with AI" no longer writes AI output unreviewed: `POST /issues/{id}/fix` takes `preview=1` (suggestion only, nothing saved) and `value` (apply a reviewed/edited suggestion, no AI call, sanitized and length-capped). UI shows an editable suggestion with Apply/Discard. Calls without either parameter keep the old apply-directly behaviour | live: preview-without-key returns 422 and changes nothing; apply saves, sanitizes and resolves; re-apply 404. **Not verified:** a real AI-generated preview (no API key), and the Apply/Discard UI rendering (JS only syntax-checked) |

**Found by live testing (not by the source audit), fixed:**
- **Fatal on saving noindex/nofollow/noarchive/canonical/OG-image/Twitter-image/schema-JSON via REST (block editor):** `MetaboxManager` called `private` `MetaRepository` sanitizers through `call_user_func` → `TypeError`, HTTP 500. Sanitizers made public. Verified live (500 → 200) + unit regression test.
- **Posts un-noindexed in the block editor vanished from the sitemap:** REST stores `false` as an empty meta row and the sitemap query excluded any existing row. Query now treats empty/`0` as indexable. Verified live.

**Known remaining / not done:** `GROUP_CONCAT` default length (1024) can truncate very large duplicate groups; `UsageTracker` pricing still exact-match on model id; core `wp-sitemap.xml` intentionally left enabled (Scanvexa's sitemap has no taxonomy/author maps, so disabling core's would reduce coverage); AI ALT-text/keyword/schema generation still have no UI; `PluginDocumentSettingPanel` deprecation; `SCVX_MIN_WP` / unused constants and unused tables (`actions`, `keywords`, `redirects`) left untouched because Pro may rely on them.

## 12. Second pass: findings, issue management, history, schedule, tests

| Area | Change | Verified |
|---|---|---|
| Findings | Every finding carries evidence (affected links/images/headings, pages sharing a duplicate), a recommended fix, a confidence rating and its limitations, stored in the existing `issues.meta` JSON (no schema change). Theme-dependent checks (missing/multiple H1) are rated *medium* with an explicit caveat | live + unit |
| New checks | `heading_hierarchy` (skipped levels, now computed in document order), `insecure_external_link`, `empty_link_text`. Scanner link classification fixed: host-based (was substring/`/`-prefix, which mis-handled `//host` and URLs containing the home URL); `mailto:`/`tel:`/`javascript:` ignored | live + unit |
| Issue management | `dismissed` status; dismissals survive rescans (per-object and for site-wide duplicates); `POST /issues/{id}/status`; `GET /issues` filters (status, severity, category, search incl. page title) with `total`; Issues screen has filters, evidence, Dismiss/Reopen | live (incl. UI click) + unit |
| History | Dashboard shows recent scans (pages, failed, trigger) and activity | live |
| Schedule | Advanced tab: automatic scans daily / weekly / off; scheduler honours it and still finishes an in-progress scan | live (saved via the real form) + unit |
| AI review | Preview before apply (section 11, T15) | live (API) |
| Tests | 61 tests: AI validation and failures with a fake provider, schema-stability guard (no released column removed/renamed), perf guards | `php tests/run.php` |
| WPCS | Installed in an isolated scratch folder. **0 findings** in security, database, escaping, nonce, sanitization, capability and PHP 8.0-compatibility sniffs across `includes/`, `admin/views/`, bootstrap and uninstall. Remaining ~930 are docblock completeness, PSR-4 file naming (conflicts with WPCS by design) and alignment, a ~13% increase over baseline from new code in the same style | phpcs run |
| Free + Pro | With Pro active: 45 REST routes, 27 admin screens (Free + 12 Pro) load, full scan 50/50/36 with 0 failures. Pro restored to inactive afterwards | live |

**Process note:** an editing script briefly converted 16 files from LF to CRLF; this was caught by WPCS (`Generic.Files.LineEndings`) and reverted, and the diff was checked afterwards (24 files, real changes only).

### 12a. Live verification with a temporary harness (since removed)

A throwaway must-use plugin (deleted afterwards; the folder it needed was removed too) provided a fake AI provider and bulk post creation. Results on the Local site:

| Check | Result |
|---|---|
| Upgrade path | Re-running the real `Migrator::install()` (dbDelta) over live data: all 8 tables' row counts identical before/after, no DB error |
| Fix with AI, end to end in the browser | Click → suggestion appears in an editable box → human edits it → **Apply saves the edited text, not the AI's raw output** → issue resolved, row shows "Fixed". **Discard** saves nothing, keeps the issue open, restores the button |
| Large site | 1,637 posts scanned in 140 s over 32 batches (about 4.3 s per 50), 0 failed, 0 skipped. Processed counts reconcile exactly with `items_scanned` (no double-processing, none missed) |
| Concurrency | 4 simultaneous scan requests: 1 refused as `locked`, 3 each processed a distinct batch of 50 (remaining 1587 → 1537 → 1487) |
| Issues list at 1,597 findings | Page 1, page 15 and page 80, severity and search filters all return in the same time as a trivial request (about 3.5 s each on this slow local site), so no degradation with scale |
| Cleanup at scale | Deleting 1,500 posts removed their findings immediately: open issues 1,597 → 97 with no rescan |
| Usage tracking | Fake provider recorded requests and tokens; an unpriced model got cost 0 (no invented price) |

A visual bug found during this test (the original "Fixing…" button stayed visible beside the review box because `display` overrode the `hidden` attribute) was fixed in `admin.css`.

Side effects left on the site: 3 `ai_usage` rows from the fake provider (harmless, hidden while no AI is configured). The site's AI provider setting, scan frequency and Pro activation were restored to their original values.

### 12b. PHP 8.0 (declared minimum)

The official PHP 8.0.30 build was run from an isolated scratch folder: `php -l` passes on all 75 plugin and test files, and all 61 unit tests pass under 8.0.30 (as under 8.4.13). This covers syntax and the unit-testable logic only; the plugin was not run inside WordPress on 8.0 (the site runs PHP 8.4), so WordPress-integrated behaviour on 8.0 is unverified.

### 12c. Block editor sidebar (driven in the real editor)

The panel renders inside the post editor (live SEO score, title/description with counters, Generate with AI buttons, focus keyword, canonical, noindex toggle, and the analysis checklist). Toggling noindex and clicking Save now shows "Post updated." (it was a fatal 500 before the sanitizer fix); the stored value, the `noindex` robots tag and sitemap inclusion all followed the toggle both ways. The console showed a real deprecation (`wp.editPost.PluginDocumentSettingPanel`, deprecated since WP 6.6); `editor.js` now prefers `wp.editor.PluginDocumentSettingPanel` and falls back for older cores. A remaining toolbar-controls deprecation warning comes from Elementor, not this plugin.

### 12d. Real AI provider (Google Gemini, BYOK key supplied by the site owner)

Verified live against the real Gemini API: key validation and live model listing (key stored encrypted, shown masked); title, meta description, keywords, schema, image ALT text; the issue-fix preview (suggestion returned, nothing saved); the editor panel's **Generate with AI** button (fills the field only; nothing is saved until the editor saves, undo restores the original); usage and cost tracking (9 real requests, 7,601 tokens, about $0.013 estimated for a priced model, no cost invented for unpriced ones).

**Bug found only by real calls, fixed:** the plugin's token limits (title 60, description 120, ALT 60, keywords 500, schema 700) are an upper bound that "thinking" models also spend on hidden reasoning. With `gemini-2.5-flash` this produced no text at all (title), **a two-word description, "Discover the", accepted as a success**, and cut-off JSON for keywords and schema. Fixes: budgets raised (title/description 1024, ALT 512, keywords 2048, schema/analysis 4096; the generators still cap and validate length), and a reply whose finish reason is `length`, or that has no text parts, is now refused with a clear `scvx_ai_truncated` error instead of being saved. Regression test added. After the fix all five features returned complete, valid output.

**Provider behaviour observed:** the saved model `gemini-3.8-flash` was unusable during testing. A raw call (outside the plugin) hung for 100 s with nothing received, and plugin calls got either a 60 s timeout or Google's own `503 high demand` message. This is on Google's side; the plugin reported each case as a clean 422 with the provider's message. The model setting was switched to `gemini-2.5-flash` to test; it can be changed back in Settings → AI Providers.

**Still not verified:** OpenAI and Anthropic calls (only a Gemini key was available); WordPress-integrated behaviour on PHP 8.0/8.1 and on WordPress 7.0 (site runs PHP 8.4 / WP 7.1.3); sites far beyond about 1,600 posts; docblock/alignment style debt; unused tables and constants left in place deliberately.
