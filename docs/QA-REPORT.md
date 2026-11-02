# Scanvexa SEO Free: Functional QA Report

Environment: Local by Flywheel, WordPress 7.1.3, PHP 8.4, plugin 1.0.3 + uncommitted changes. Unit tests also run on PHP 8.0.30.
Evidence key: **live** = run against the running site this or an earlier session; **unit** = `php tests/run.php` (62 passing); **code** = read from source only (does not count as a pass by itself).

| Test ID | Feature | Status | Evidence | Defect or limitation | Priority |
|---|---|---|---|---|---|
| TC-001 | Fresh installation | PARTIAL | live: activation + `Migrator::install()` re-run, no PHP errors | No brand-new empty site/DB was available | High |
| TC-002 | Activation with existing content | PARTIAL | live: 1,637 posts scanned, 0 failures; scanner has no write path to content | Content not hash-compared before/after | High |
| TC-003 | Deactivate/reactivate | PASS | live: deactivate then activate, no PHP errors, dashboard + REST OK; cron guarded by `wp_next_scheduled` | Scheduled-event count not inspected | High |
| TC-004 | Upgrade | PARTIAL | live: migrator re-run left row counts identical | No real 1.0.2 to 1.0.3 package upgrade performed | High |
| TC-005 | Missing optional dependencies | PARTIAL | live: Free works with Pro inactive | No other SEO plugin installed to test | Medium |
| TC-006 | SEO title output | PASS | live: single `<title>`; custom + fallback | Fixed in this pass: fallback title was not escaped | High |
| TC-007 | Meta description output | PASS | live: one `description` tag, escaped | None | High |
| TC-008 | Default metadata fallback | PARTIAL | live: title fallback; description fallback via unit/code | Description fallback not viewed live | Medium |
| TC-009 | Canonical URL | PASS | live: `?utm=1` request gets clean canonical | None | High |
| TC-010 | Robots directives | PASS | live: noindex toggled both ways, sitemap and robots follow | Conflicting-directive detection not implemented | High |
| TC-011 | Open Graph | PARTIAL | live: type/title/description/url/site_name | `og:image` and custom social fields not tested | Medium |
| TC-012 | X/Twitter | PARTIAL | live: card/title/description | Image tag not tested | Medium |
| TC-013 | Escaping / unusual characters | PARTIAL | live: quotes, `&`, accents, Unicode, `<script>` correct after fix | Repeated re-save corruption not tested | High |
| TC-014 | Other SEO plugin conflict | NOT TESTED | detector exists in code | No other SEO plugin installed | Medium |
| TC-015 | XML sitemap | PASS | live: `/sitemap.xml` 200 `application/xml`, valid index + urlsets | Fixed in this pass: `/sitemap.xml` was 301-ing to a trailing slash | High |
| TC-016 | Sitemap eligibility | PARTIAL | live: noindex excluded; query is `publish` only | Draft/private exclusion not shown in live XML | High |
| TC-017 | Sitemap updates | PASS | live: noindex toggle changed sitemap; purge on save/delete | None | Medium |
| TC-018 | robots.txt | PASS | live: now lists both core and plugin sitemap | Fixed in this pass: only core sitemap was advertised. Core and plugin sitemaps both exist | Medium |
| TC-019 | Basic JSON-LD | PASS | live: Organization + WebSite + page nodes, valid JSON | None | High |
| TC-020 | Duplicate schema detection | NOT TESTED | none | No other schema plugin installed | Low |
| TC-021 | Schema edge cases | PARTIAL | unit + live: special chars valid JSON | Missing image / incomplete org only unit tested | Medium |
| TC-022 | Analysis of normal post | PASS | live: fixtures with known issues, findings match | None | High |
| TC-023 | Missing SEO title | PASS | live/unit: `missing_title` | None | Medium |
| TC-024 | Missing description | PASS | live/unit: `missing_description` with recommendation | Only explicit descriptions count | Medium |
| TC-025 | Heading hierarchy | PASS | live/unit: `heading_hierarchy` | None | Medium |
| TC-026 | Image ALT | PASS | live/unit: `missing_alt`; no image analysis claimed | None | Medium |
| TC-027 | Link analysis | PASS | live/unit: internal broken (DB lookup), insecure external, empty text | No remote HTTP checks, and documented as such | Medium |
| TC-028 | Thin content | PASS | live/unit: `thin_content` | None | Low |
| TC-029 | Duplicate metadata | PASS | live/unit: duplicate title/description, published only | None | Medium |
| TC-030 | Score consistency | PARTIAL | code/unit: score derived from findings | Fix-then-rescan score change not re-run this pass | Medium |
| TC-031 | Dashboard accuracy | PASS | live: counts match issue records (97 after cleanup) | None | High |
| TC-032 | Pagination and filtering | PASS | live: category/severity/search/page, SQL-like search returns 0 | None | Medium |
| TC-033 | Issue lifecycle | PASS | live: dismiss/reopen, dismissal survives rescan | None | High |
| TC-034 | Scan history | PARTIAL | live: history card; stale `running` scans retired | Interrupted vs failed labelling not shown live | Medium |
| TC-035 | Empty dashboard | NOT TESTED | none | No empty site | Low |
| TC-036 | Admin permissions | PASS | live: subscriber gets 403 on issues, dashboard, scan, settings, status, fix, AI | None | High |
| TC-037 | Full scan | PASS | live: 1,637 posts | None | High |
| TC-038 | Batch processing | PASS | live: batches, 0 skipped, counts accurate | None | High |
| TC-039 | Interrupted scan | PARTIAL | unit + live: lock, stall guard, abandoned scans retired | Mid-batch kill and resume not exercised live | Medium |
| TC-040 | Overlapping scans | PASS | live: 4 simultaneous starts, 1 locked, 3 disjoint batches | None | High |
| TC-041 | Scheduled scan | PARTIAL | code/unit: daily/weekly/off, guarded scheduling | A WP-Cron-triggered run not observed | Medium |
| TC-042 | Large-site resources | PARTIAL | live: 1,637 posts in 140s | Memory/query counts not measured; larger sites untested | Medium |
| TC-043 | Missing API key | PARTIAL | unit: error path | UI not exercised with key removed | Medium |
| TC-044 | Valid API key | PASS | live: real Gemini, all 5 features, review before apply | Only Gemini tested | High |
| TC-045 | Invalid API key | NOT TESTED | none | Not run | Medium |
| TC-046 | Rate limit / timeout | PARTIAL | live: Google 503/timeout surfaced as clean errors | Retry bound not verified | Medium |
| TC-047 | Malformed AI response | PASS | unit: malformed + truncated rejected | None | High |
| TC-048 | Credential privacy | PARTIAL | live: key encrypted + masked, anonymous REST 401 | Logs and every network response not exhaustively inspected | High |
| TC-049 | AI usage tracking | PASS | live: 9 requests, tokens, cost; no cost for unknown models | None | Low |
| TC-050 | Settings persistence | PASS | live: scan_frequency saved, whitelisted; unauthorized 403 | None | Medium |
| TC-051 | Post-type configuration | NOT TESTED | none | Not run | Medium |
| TC-052 | REST authorization | PASS | live: anonymous 401, subscriber 403, admin 200 | None | High |
| TC-053 | Editor compatibility | PASS | live: block-editor panel save + AI fill; classic metabox unit-tested | Classic editor not live | Medium |
| TC-054 | Stored XSS | PASS | live: `<script>` in title escaped in title/og/twitter after fix | Fixed in this pass. Theme `<h1>` prints raw admin titles (core/theme, not plugin) | High |
| TC-055 | CSRF | PASS | live: no nonce 401, bad nonce 403 | None | High |
| TC-056 | SQL injection | PASS | live: SQL-like search/category/severity handled as data, tables intact | None | High |
| TC-057 | External URL safety (SSRF) | NOT IMPLEMENTED | no user-supplied URL fetching exists | Nothing to test | Low |
| TC-058 | Error handling | PARTIAL | live: provider errors handled; unit: lock/failed paths | DB-failure injection not done | Medium |
| TC-059 | Lint / static / WPCS | PARTIAL | lint clean; WPCS 0 security/DB/escaping/compat findings | ~765 docblock/alignment style findings remain | Medium |
| TC-060 | Regression | PASS | 62 unit tests + live re-checks | None | High |
| TC-061 | Clean install of final version | BLOCKED | none | No fresh staging site | High |
| TC-062 | Free without Pro | PASS | live: Pro inactive; Free + Pro together also OK | None | High |
| TC-063 | Documentation accuracy | PARTIAL | readme over-claims corrected earlier | Not re-audited line by line after final changes | Medium |
| TC-064 | Final acceptance | PARTIAL | this report | Changes uncommitted; BLOCKED/NOT TESTED items open | High |
