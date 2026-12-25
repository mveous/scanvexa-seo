# React admin UI - developer guide

Every admin screen of Scanvexa SEO is a React screen. The goals are **lightweight** and **consistent**.

## How it fits together

- WordPress provides React (`wp.element`), `wp.components`, `wp.apiFetch`, `wp.i18n`. They are **externals**: never bundled, never add React/lodash/moment/axios/router/state libraries. Only `@wordpress/*` imports and the helpers below.
- `src/index.js` is the shell entry (~8 KB). `src/app/App.js` draws the top bar and lazy-loads the screen `config.screen`.
- **A screen = a folder** `src/screens/<id>/index.js` with a default-exported component. It becomes the lazy chunk `build/screen-<id>.js`, downloaded only when that screen opens. Nothing else needs editing to add a screen.
- PHP only prints a mount point (`includes/Admin/ReactApp.php`) and passes `window.scvxApp` (`screen`, `nonce`, `adminUrl`, `can{}`, `nav`, `settings` nav...). A screen is served by React as soon as its chunk exists in `build/`; otherwise (or with `&classic=1`) the original PHP view is used. **Do not delete the PHP views** - they are the classic fallback.
- Screen ids come from `ReactApp::current_screen()`: `dashboard`, `issues`, `settings`, `setup`. A module can map its own page slug with the `scvx/react_screens` filter, and its PHP page callback must call `\Scvx\Admin\ReactApp::render( '<id>' )` first and fall back to its PHP view if that returns false.

- **An add-on supplies its own screens** from its own script: map the page slug with `scvx/react_screens`, return the script handle from `scvx/react_screen_scripts` (the script must depend on `ReactApp::HANDLE`), and call `window.scvxAdmin.registerScreen( '<id>', Component )`. `window.scvxAdmin` also holds the helpers listed below. Scanvexa SEO Pro does this for Link Health, Bulk AI, Redirects, Rank Tracking and Content Refresh.
- **An add-on supplies a settings tab** in two parts: the PHP filter `scvx/settings_tabs` adds the tab (and its classic PHP form), and a script that depends on `ReactApp::HANDLE`, enqueued on the settings page, calls `window.scvxAdmin.registerSettingsTab( '<tab key>', Component )`. `window.scvxAdmin.settings` holds the tab building blocks (`useModuleSection`, `SettingsForm`, `TabPage`, `Section`, ...); it is filled when the settings screen loads, so read it while rendering, not at the top of the script. Without the script the tab shows a link to the PHP form.

## Building

- `npm run build` (never `npm install`, never add dependencies). It takes a lock, so concurrent builds are safe; just run it and wait. It writes `build/` (shared). Do not edit or commit `build/` by hand.
- `npm run zip` builds, then packs `scanvexa-seo.zip` in the plugin folder for uploading to a site. `.distignore` decides what stays out.
- Lint your screen: `npx wp-scripts lint-js src/screens/<id>` (fix real errors; ignore pure style nits you cannot auto-fix).
- A screen must stay small: aim for **< 20 KB minified**. Import only what you use. No big static data in JS.

## Helpers (use these, do not reinvent)

`src/api/index.js`
- `useFetch( path, query )` -> `{ data, loading, error, reload }` (GET `scvx/v1/<path>`, aborts stale requests).
- `api.get/post/put/del( path, data )` -> resolves the `data` of `{ success, data }`; throws `Error( message )` on failure.
- `useAction( fn )` -> `{ run, busy, error }` for writes.

`src/app/router.js`: `useParams()`, `navigate( { tab: 'x' } )`, `<Link page params>`, `adminUrl( page, params )`. Query params (`tab`, `view`, `paged`, `s`) are the screen state, so URLs stay shareable and back/forward works.

`src/components/toasts.js`: `useToast()` -> `{ success( msg ), error( msg ) }`. Use toasts for save/delete results.

`src/components/ui.js`: `Card, Grid, Stat, Button, ConfirmButton, TextField, TextArea, SelectField, Toggle, Checkbox, Notice, Loading, ErrorBox, Empty, Badge, Chip, SubTabs, Pagination, DataTable, selectedLabel, Link`. They wrap `@wordpress/components` and use the existing `.scvx-*` classes from `admin/css/admin.css` (design tokens, spacing, type scale). Prefer them; add a class to your screen's own CSS file only when needed (tokens only, no raw colours/sizes, no inline `style=`). A screen's CSS: `import './style.css'` inside its folder.

## REST pattern (data layer)

Create `includes/Admin/Api/<Name>Api.php` (auto-discovered, file name must end in `Api.php`):

```php
namespace Scvx\Admin\Api;
use Scvx\REST\Controllers\AbstractController;
final class RedirectsApi extends AbstractController {
	public function __construct( private \Scvx\Core\Plugin $plugin ) {}
	public function register_routes(): void {
		register_rest_route( self::NAMESPACE, '/redirects', array(
			'methods' => \WP_REST_Server::READABLE,
			'callback' => array( $this, 'list' ),
			'permission_callback' => $this->permission( 'manage_redirects' ),
			'args' => array( 'page' => array( 'sanitize_callback' => 'absint' ) ),
		) );
	}
	public function list( \WP_REST_Request $r ): \WP_REST_Response { return $this->success( array( /* ... */ ) ); }
}
```
Module code that lives in `includes/Modules/<X>/` registers its own controller by adding it to the `scvx/rest_controllers` filter from the module's `register()`.

Rules: permission via `CapabilityManager` action ids (never `__return_true`); sanitize every arg and validate enums; reuse the existing services/sanitizers (e.g. `Scvx\Admin\Settings` section sanitizers, `RedirectManager`, module option classes) instead of duplicating logic; no secrets (API keys, tokens) in any response; return `$this->error( new \WP_Error(...), 4xx )` for failures; keep responses small and paginated. Writes need no extra nonce: the REST nonce in `window.scvxApp` is attached by apiFetch.

## Settings tabs contract

The `settings` screen (`src/screens/settings/index.js`) renders the sidebar from `config.settings` (groups -> tabs with key/label/icon/desc; core and module tabs come from the same PHP source) and lazy-loads one component per tab: `src/screens/settings/tabs/<tabKey>.js` (default export `function Tab( { config, tab } )`). A tab key with no file shows a notice with a "Open the classic version" link. Generic endpoints (owned by the Settings agent): `GET scvx/v1/settings` (all sections) and `POST scvx/v1/settings/<section>` with `{ values }`, sanitized by the same per-section sanitizers as the PHP handlers. Tabs must save through REST, show a toast, and handle loading/error/dirty state; one Save button per form.

## Quality bar

- Every string: `__( '...', 'scanvexa-seo' )` / `sprintf` / `_n`. English source strings, sentence case, plain words, buttons are verbs.
- Accessibility: every control labelled, errors announced (Notice/toasts are live regions), keyboard operable, focus not lost after actions, colour never the only signal (badges/chips always carry text).
- Every screen handles: loading, empty (teach + one action), error (with retry), success (toast), permission denied (use `config.can[ action ]`), long lists (pagination, never render thousands of rows).
- No `window.confirm/alert/prompt` (use `ConfirmButton`). No `dangerouslySetInnerHTML` with unsanitised data. No `localStorage` for important state.
- Behaviour must match the existing PHP screen/handler (same options, same sanitisation, same capability). If you find a bug in the PHP version, note it in your report instead of copying it.

## Testing without a browser

Visual QA is done by the lead in Chrome. You verify with: `npm run build` (must compile), `npx wp-scripts lint-js`, `php -l` on every PHP file, and REST calls through a PHP CLI bootstrap (authenticated as user 1, no HTTP auth needed):

```php
// php -d mysqli.default_port=10092 -d display_errors=1 test.php   (keep the script in YOUR scratch dir, not the plugin)
$_SERVER['HTTP_HOST'] = 'seo-plugin.local'; $_SERVER['REQUEST_METHOD'] = 'GET';
define( 'WP_USE_THEMES', false );
require 'C:/Users/Mandeep Singh/Local Sites/seo-plugin/app/public/wp-load.php';
wp_set_current_user( 1 );
$req = new WP_REST_Request( 'GET', '/scvx/v1/redirects' );
$res = rest_do_request( $req ); var_dump( $res->get_status(), $res->get_data() );
```
Clean up any data you create. The MySQL CLI is `C:\Users\Mandeep Singh\AppData\Roaming\Local\lightning-services\mysql-8.0.35+4\bin\win64\bin\mysql.exe -h 127.0.0.1 -P 10092 -uroot -proot local` (prefix `wp_`).
