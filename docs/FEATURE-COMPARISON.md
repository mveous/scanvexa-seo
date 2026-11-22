# Feature comparison: Scanvexa SEO vs. other SEO plugins

Compared against Yoast SEO, Rank Math, All in One SEO (AIOSEO) and SEOPress. **Source of the competitor columns: the author's knowledge of their free tiers and public feature lists, not a hands-on audit of installed copies** (none are installed on this site). Treat the competitor columns as a checklist to verify, not as measured fact.

Legend: ✅ has it · ➕ added in this change · 🅿️ already in Scanvexa SEO Pro · ⛔ deliberately not built (reason given) · — not offered in the free tier

| Area | Feature | Yoast | Rank Math | AIOSEO | SEOPress | Scanvexa Free |
|---|---|---|---|---|---|---|
| Titles & meta | Per-post title / description / canonical / robots | ✅ | ✅ | ✅ | ✅ | ✅ |
| | **Title & description templates with variables per post type** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | **Templates for taxonomies, home, author, date, search, 404, post-type archives** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | Meta description / title on non-singular pages | ✅ | ✅ | ✅ | ✅ | ➕ (only when a template is set; otherwise unchanged) |
| | **Noindex per post type / taxonomy** | ✅ | ✅ | ✅ | ✅ | ➕ (also removed from the sitemap) |
| Social | Open Graph + Twitter cards, default image | ✅ | ✅ | ✅ | ✅ | ✅ |
| | **Social profile URLs → Organization `sameAs`** | ✅ | ✅ | ✅ | ✅ | ➕ |
| Schema | Organization / WebSite / WebPage / Article / BreadcrumbList | ✅ | ✅ | ✅ | ✅ | ✅ |
| | Extra types (FAQ, HowTo, Product, Local, Recipe…) | partly | ✅ | partly | partly | 🅿️ |
| Sitemaps | XML sitemap for post types, noindex excluded | ✅ | ✅ | ✅ | ✅ | ✅ |
| | **Taxonomy sitemaps** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | **Image entries in sitemap** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | News / video sitemaps | — / — | ✅ | ✅ (paid) | ✅ (paid) | ⛔ niche, needs per-post data model |
| Crawl control | **Virtual robots.txt editor** | ✅ (premium file editor) | ✅ | ✅ | ✅ | ➕ (warns when a physical file overrides it) |
| | .htaccess editor | ✅ | ✅ | ✅ | ✅ | ⛔ can take a site offline; too risky without a recovery path |
| | **Webmaster verification codes** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | **IndexNow** | ✅ | ✅ | ✅ | ✅ | ➕ (opt-in, logged in the Data sharing panel) |
| | Google Indexing API | — | ✅ | ✅ (paid) | ✅ (paid) | ⛔ needs a Google service account; Pro-tier |
| Site hygiene | **Redirect attachment pages / disable date & author archives** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | **`<head>` clean-up (generator, RSD, WLW, shortlink, feeds, REST link)** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | **RSS header/footer text** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | **Auto image ALT pattern** | — | ✅ | ✅ (paid) | ✅ | ➕ |
| | **External links nofollow / new tab** | — | ✅ | ✅ | ✅ | ➕ |
| | 301/302 redirect manager, 404 monitor | premium | ✅ | ✅ | ✅ | 🅿️ (already built in Pro) |
| Content analysis | Focus keyword, readability, SEO score | ✅ | ✅ | ✅ | ✅ | ✅ |
| | Site-wide scan with issue list | — | ✅ (Site Audit, limited) | ✅ (Site Audit, paid) | — | ✅ (stronger than most) |
| | **SEO score / noindex flags in the post list** | ✅ | ✅ | ✅ | ✅ | ➕ |
| | Internal-link suggestions | premium | ✅ | paid | ✅ | 🅿️ |
| | Multiple focus keywords | premium | ✅ | paid | paid | ⛔ single keyword by design |
| Breadcrumbs | Breadcrumb shortcode/block with settings | ✅ | ✅ | ✅ | ✅ | ✅ |
| Migration | **Import from other SEO plugins** | ✅ | ✅ | ✅ | ✅ | ➕ (Yoast, Rank Math, SEOPress; AIOSEO stores data in its own table and is not covered) |
| | **Export / import settings** | ✅ | ✅ | ✅ | ✅ | ➕ (never includes API keys) |
| AI | AI title/description/ALT generation | premium | ✅ (credits) | paid | paid | ✅ (bring your own key) |
| | AI-search readiness, llms.txt | partial (llms.txt) | — | — | — | ✅ (only Scanvexa has the GEO score) |
| | Data-sharing transparency panel | — | — | — | — | ✅ |
| Other | Local SEO, WooCommerce, Search Console, rank tracking, multilingual | premium | partly free | paid | paid | 🅿️ |
| | Setup wizard, role manager, WP-CLI | ✅ | ✅ | ✅ | ✅ | ⛔ not built this round: capability filter already exists; wizard/CLI are UX polish |
| | Primary category picker in the editor | ✅ | ✅ | ✅ | ✅ | ⛔ needs block-editor JS that could not be tested here; breadcrumbs already honor Yoast / Rank Math primary terms |
| | Cornerstone content flag | ✅ | ✅ | — | — | ⛔ needs editor UI; low value without internal-link tools |

## What changed and where

New: `SEO/Templates/{Variables,SearchAppearance}`, `SEO/Output/SiteOutput`, `SEO/Archives/ArchiveControls`, `Indexing/IndexNow`, `Tools/Importer`, `Admin/ListColumns`, and the settings tabs *Search appearance*, *Site output* and *Tools* (the *Social* and *Sitemap* tabs gained fields).
Changed: `MetaOutput` (titles/descriptions/noindex), `SitemapGenerator`, `RobotsTxt`, `SchemaGenerator` (`sameAs`), `Settings` (new sections, export/import, shared sanitizer map), `DataSharing\Inventory` (IndexNow is a declared destination).

Everything new is off or empty by default, so a site that does not touch the new settings renders the same HTML as before (tests assert the legacy title output).

## Google data (added)

| Source | Scanvexa Free | Scanvexa Pro |
|---|---|---|
| Search Console (queries, pages, clicks, impressions, CTR, position; striking-distance and low-CTR hints) | ✅ own OAuth client, property picker, daily refresh, dashboard card | ✅ existing; now reuses Free's login and chosen property when it has none of its own |
| Google Analytics 4 (page views, sessions, engagement; low-engagement hints) | ✅ | not used yet |
| PageSpeed Insights / Core Web Vitals (lab score, LCP/CLS/TBT, real-user LCP/INP/CLS) | ✅ on-demand, own-site URLs only, cached 24 h | not used yet |
| Google Business Profile / Maps / Places | ⛔ Business Profile API needs Google's approval of your project; Places needs a billing account | ⛔ same |
