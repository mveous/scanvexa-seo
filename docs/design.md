# Scanvexa SEO design guide (v2, modern)

Calm, spacious, crisp: think Linear / Stripe. System fonts, CSS only, inline SVG icons. No dark mode (wp-admin chrome is light, so a partial dark theme would look broken).

## Tokens

Shared colors live in `admin/css/palette.css`. Admin layout tokens live in `admin/css/admin.css`.
- Accent: deep teal (`--scvx-primary #19594e`) for primary actions and data marks. Use `--scvx-primary-dark` for hover and `--scvx-primary-ink` on `--scvx-primary-soft` for selected states.
- Neutrals: `--scvx-ink`, `--scvx-muted` (AA on white), `--scvx-border`, `--scvx-border-strong` (inputs), `--scvx-bg` (canvas), `--scvx-surface` (soft panel / table head), `--scvx-card`.
- Tones, each with base, `-soft`, `-ink`: success, warning, danger, info. Use `-soft` backgrounds with `-ink` text; base colour only for icons/big numbers.
- Shape: `--scvx-radius` 14 (cards), `--scvx-radius-lg` 18 (hero, settings shell), `--scvx-radius-ctl` 10 (buttons, inputs), `--scvx-radius-sm` 8, `--scvx-radius-pill`.
- Elevation: `--scvx-shadow-sm` (cards), `-md` (hero, hover), `-lg` (menus, toasts), `-brand` (primary button).
- Spacing: `--scvx-sp-1..10` = 4, 8, 12, 16, 20, 24, 32, 40.
- Type: `--scvx-font` system stack; `--scvx-fs-xs/sm/base/md/lg/xl/2xl` = 12/13/14/16/20/24/30; body 14px / `--scvx-lh-body` 1.55. Headings: weight 650-750, letter-spacing -.01 to -.02em. Numbers: tabular (already set on td/th, `.scvx-metric`, stats).
- Focus: `--scvx-ring` (box-shadow ring for inputs/pills); links/buttons use a 2px primary outline. Motion: `--scvx-dur` .15s, `--scvx-ease`; all animation is disabled under `prefers-reduced-motion`.

## Components (React: src/components/ui.js, icons.js)
`Card` (`cta` for a call-to-action), `Grid`, `Masonry`, `Stat` (`icon`, `tone` good/ok/poor), `Button` (`primary`, `danger`, `ghost`, `large`, `loading`), `ConfirmButton`, `TextField/TextArea/SelectField/Toggle/Checkbox`, `Notice` (info/success/warning/error), `Loading` (skeleton cards; `inline` for a spinner), `Skeleton`, `CardSkeleton`, `ErrorBox`, `Empty` (`icon`, `title`, children, `action`), `Badge` / `Chip` (tones ok, warn, danger, info, active, off), `SubTabs` (segmented control), `Pagination`, `DataTable`.
Icons: `<Icon name="audit" />` or `AuditIcon`; `<DashIcon name="admin-links" />` maps a Dashicon name to an icon (falls back to the dashicon font). Names: dashboard audit search link refresh sparkles wand redirect settings shield globe chart trend check alert info arrow external plus x trash edit download upload key lock mail store pin clock language plug eye bolt chevron file list code share bulb cart layers help. Icons use `currentColor`; size 16 inline with text, 18-20 in nav, 28 in empty states.
Classes: `.scvx-hero`, `.scvx-score-ring` (`--score`), `.scvx-mini-stat`, `.scvx-severity`, `.scvx-steps`, `.scvx-progress > .scvx-progress__bar` (set width inline, dynamic only), `.scvx-toolbar`, `.scvx-pill`, `.scvx-table-wrap`, `.scvx-card--link` (clickable card, the only one that lifts on hover).

## Build a screen
1. Wrap content in `Card`s inside `Grid` (equal tiles) or `Masonry` (mixed heights). Page title lives in the first card or hero; do not add your own `<h1>`.
2. One primary `Button` per card/screen; secondary for the rest; destructive via `ConfirmButton`.
3. Loading: `<Loading />` (skeleton). Empty: `<Empty icon title action>` that teaches and offers one action. Error: `ErrorBox` with retry. Success: toast.
4. Lists: `DataTable` inside a card or `.scvx-table-wrap`; numbers right-feel via tabular figures; status via `Badge` (always with text).
5. Use tokens only. No raw hex, no inline `style` except dynamic values, no new fonts or libraries.

## Do / Don't
- Do use soft tinted surfaces and one accent; do keep 16-24px gaps; do pair colour with text/icon.
- Don't nest cards inside cards; don't use heavy borders, uppercase body text, or dashicons for new work; don't add shadows beyond the three tokens; don't animate loops (skeleton pulse only).

## Visual checklist
- [ ] Looks calm at 1440px and 782px; nothing overflows horizontally.
- [ ] Contrast: text >= 4.5:1 (use `-ink` on `-soft`, `--scvx-muted` for secondary).
- [ ] Primary actions >= 40px high (`large` = 44px); keyboard focus visible everywhere.
- [ ] Loading, empty, error and success states exist and use the kit.
- [ ] Icons from icons.js; consistent size; decorative ones `aria-hidden`.
- [ ] Classic view (`&classic=1`) still reads well.
