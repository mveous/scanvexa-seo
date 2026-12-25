/**
 * Icon set: 24px grid, 1.75 stroke, rendered at 20px by default. Inline SVG, no
 * library. `<Icon name="audit" />` or a named export (`AuditIcon`).
 * `<DashIcon name="admin-links" />` maps a WordPress Dashicon name (as sent by PHP in
 * config.settings / config.nav) to one of these icons and falls back to the dashicon font.
 */
const P = {
	dashboard: 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',
	audit: 'M9 4h6v3H9zM7 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-1M9 14l2 2 4-4',
	home: 'M3 11l9-7 9 7M5 10v10h14V10M10 20v-6h4v6',
	grid: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
	sitemap: 'M9 3h6v5H9zM3 16h6v5H3zM15 16h6v5h-6zM12 8v4M6 16v-4h12v4',
	sliders: 'M4 7h16M4 12h16M4 17h16M9 5v4M15 10v4M10 15v4',
	search: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-4.3-4.3',
	link: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
	refresh: 'M20 11a8 8 0 0 0-14.9-3M4 4v4h4M4 13a8 8 0 0 0 14.9 3M20 20v-4h-4',
	sparkles:
		'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z',
	wand: 'M4 20L15 9M15 9l3-3 2 2-3 3zM7 4v3M5.5 5.5h3M19 14v3M17.5 15.5h3',
	redirect: 'M15 4l5 5-5 5M20 9H9a5 5 0 0 0-5 5v6',
	settings: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M16 4v4M10 10v4M18 16v4',
	shield: 'M12 3l8 3v6c0 4.5-3.3 8-8 9-4.7-1-8-4.5-8-9V6z',
	globe: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9c-2.5-2.5-3.5-5.5-3.5-9s1-6.5 3.5-9z',
	chart: 'M5 20V11M12 20V4M19 20v-6M3 20h18',
	trend: 'M3 17l6-6 4 4 8-8M15 7h6v6',
	check: 'M5 12.5l4.5 4.5L19 7.5',
	alert: 'M12 3l10 18H2zM12 10v4M12 17.5h.01',
	info: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 11v5M12 7.5h.01',
	arrow: 'M5 12h14M13 6l6 6-6 6',
	external: 'M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5',
	plus: 'M12 5v14M5 12h14',
	x: 'M6 6l12 12M18 6L6 18',
	trash: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
	edit: 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4',
	download: 'M12 4v11M7 11l5 5 5-5M5 20h14',
	upload: 'M12 16V5M7 9l5-5 5 5M5 20h14',
	key: 'M8 11a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM11 12l9-9M17 6l3 3',
	lock: 'M6 11h12v9H6zM8 11V7a4 4 0 0 1 8 0v4',
	mail: 'M3 6h18v12H3zM3 7l9 6 9-6',
	store: 'M4 9l1-5h14l1 5M4 9a2.5 2.5 0 0 0 5 0 2.5 2.5 0 0 0 5 0 2.5 2.5 0 0 0 5 0M5 12v8h14v-8M10 20v-5h4v5',
	pin: 'M12 21s7-6 7-12a7 7 0 0 0-14 0c0 6 7 12 7 12zM12 7a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
	clock: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
	language: 'M4 5h10M9 3v2M6 5c0 4 3 7 7 8M12 5c0 3-3 6-7 8M13 21l4.5-10L22 21M14.5 18h6',
	plug: 'M9 3v5M15 3v5M6 8h12v4a6 6 0 0 1-12 0zM12 18v3',
	eye: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
	bolt: 'M13 3L5 14h6l-1 7 8-11h-6z',
	chevron: 'M6 9l6 6 6-6',
	'chevron-right': 'M10 6l6 6-6 6',
	circle: 'M20 12a8 8 0 1 0-16 0 8 8 0 0 0 16 0z',
	file: 'M7 3h7l5 5v13H7zM14 3v5h5',
	list: 'M4 6h16M4 12h16M4 18h16',
	code: 'M8 8l-4 4 4 4M16 8l4 4-4 4M13.5 5l-3 14',
	share: 'M18 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM6 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM18 22a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM8.6 13.5l6.8 4M15.4 6.5l-6.8 4',
	bulb: 'M9 18h6M10 21h4M12 3a6 6 0 0 0-4 10.5c.7.7 1 1.5 1 2.5h6c0-1 .3-1.8 1-2.5A6 6 0 0 0 12 3z',
	cart: 'M3 4h2l2.5 11h10l2-8H6M9 20h.01M17 20h.01',
	layers: 'M12 3l9 5-9 5-9-5zM3 13l9 5 9-5',
	help: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.5M12 17h.01',
};

/** Dashicon name (from PHP) -> icon name. Unknown names keep the dashicon font. */
const DASH = {
	'admin-generic': 'settings',
	'admin-settings': 'settings',
	'admin-tools': 'wand',
	'admin-plugins': 'plug',
	'plugins-checked': 'plug',
	'admin-appearance': 'sparkles',
	'admin-links': 'link',
	'admin-site': 'globe',
	'admin-site-alt3': 'globe',
	networking: 'share',
	share: 'share',
	lightbulb: 'bulb',
	'chart-area': 'chart',
	'chart-bar': 'chart',
	'chart-line': 'trend',
	search: 'search',
	'welcome-write-blog': 'edit',
	edit: 'edit',
	'arrow-right-alt': 'redirect',
	randomize: 'redirect',
	'media-text': 'file',
	'text-page': 'file',
	'code-standards': 'code',
	shield: 'shield',
	'shield-alt': 'shield',
	location: 'pin',
	translation: 'language',
	cart: 'cart',
	'yes-alt': 'check',
	yes: 'check',
	warning: 'alert',
	update: 'refresh',
	'list-view': 'list',
	clock: 'clock',
	'arrow-down-alt2': 'chevron',
	superhero: 'bolt',
	'superhero-alt': 'bolt',
	email: 'mail',
	'email-alt': 'mail',
	store: 'store',
	lock: 'lock',
	visibility: 'eye',
	download: 'download',
	upload: 'upload',
	trash: 'trash',
	plus: 'plus',
	'plus-alt2': 'plus',
	info: 'info',
	'external': 'external',
	admin: 'key',
	'admin-network': 'key',
	'admin-home': 'dashboard',
	'dashboard': 'dashboard',
	'editor-help': 'help',
	'media-code': 'code',
	'format-aside': 'file',
	'admin-page': 'file',
	megaphone: 'bolt',
	'performance': 'bolt',
};

export function Icon( { name, size = 20, className, title, ...rest } ) {
	const d = P[ name ] || P.info;
	return (
		<svg
			className={ `scvx-icon${ className ? ` ${ className }` : '' }` }
			width={ size }
			height={ size }
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="1.75"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden={ title ? undefined : 'true' }
			role={ title ? 'img' : undefined }
			focusable="false"
			{ ...rest }
		>
			{ title && <title>{ title }</title> }
			<path d={ d } />
		</svg>
	);
}

export const hasIcon = ( name ) => !! P[ name ];

/** Render a Dashicon name as one of our icons, else fall back to the dashicon font. */
export function DashIcon( { name, size = 20, className } ) {
	const mapped = P[ name ] ? name : DASH[ name ];
	if ( mapped ) {
		return <Icon name={ mapped } size={ size } className={ className } />;
	}
	return (
		<span
			className={ `dashicons dashicons-${ name || 'admin-generic' } ${ className || '' }` }
			aria-hidden="true"
		/>
	);
}

/** The product mark: a solid tile with a scan-bolt. */
export function BrandMark( { size = 32 } ) {
	return (
		<svg
			className="scvx-brandmark"
			width={ size }
			height={ size }
			viewBox="0 0 32 32"
			aria-hidden="true"
			focusable="false"
		>
			<rect width="32" height="32" rx="9" fill="var(--scvx-primary)" />
			<path d="M17.5 6.5L10 17.5h5.5l-1 8L22 14.5h-5.5z" fill="#fff" />
		</svg>
	);
}

const mk = ( name ) => ( props ) => <Icon name={ name } { ...props } />;
export const DashboardIcon = /*#__PURE__*/ mk( 'dashboard' );
export const AuditIcon = /*#__PURE__*/ mk( 'audit' );
export const SearchIcon = /*#__PURE__*/ mk( 'search' );
export const LinkIcon = /*#__PURE__*/ mk( 'link' );
export const RefreshIcon = /*#__PURE__*/ mk( 'refresh' );
export const SparklesIcon = /*#__PURE__*/ mk( 'sparkles' );
export const WandIcon = /*#__PURE__*/ mk( 'wand' );
export const RedirectIcon = /*#__PURE__*/ mk( 'redirect' );
export const SettingsIcon = /*#__PURE__*/ mk( 'settings' );
export const ShieldIcon = /*#__PURE__*/ mk( 'shield' );
export const GlobeIcon = /*#__PURE__*/ mk( 'globe' );
export const ChartIcon = /*#__PURE__*/ mk( 'chart' );
export const TrendIcon = /*#__PURE__*/ mk( 'trend' );
export const CheckIcon = /*#__PURE__*/ mk( 'check' );
export const AlertIcon = /*#__PURE__*/ mk( 'alert' );
export const InfoIcon = /*#__PURE__*/ mk( 'info' );
export const ArrowIcon = /*#__PURE__*/ mk( 'arrow' );
export const ExternalIcon = /*#__PURE__*/ mk( 'external' );
export const PlusIcon = /*#__PURE__*/ mk( 'plus' );
export const CloseIcon = /*#__PURE__*/ mk( 'x' );
export const TrashIcon = /*#__PURE__*/ mk( 'trash' );
export const EditIcon = /*#__PURE__*/ mk( 'edit' );
export const DownloadIcon = /*#__PURE__*/ mk( 'download' );
export const UploadIcon = /*#__PURE__*/ mk( 'upload' );
export const KeyIcon = /*#__PURE__*/ mk( 'key' );
export const LockIcon = /*#__PURE__*/ mk( 'lock' );
export const MailIcon = /*#__PURE__*/ mk( 'mail' );
export const StoreIcon = /*#__PURE__*/ mk( 'store' );
export const PinIcon = /*#__PURE__*/ mk( 'pin' );
export const ClockIcon = /*#__PURE__*/ mk( 'clock' );
export const LanguageIcon = /*#__PURE__*/ mk( 'language' );
export const PlugIcon = /*#__PURE__*/ mk( 'plug' );
export const EyeIcon = /*#__PURE__*/ mk( 'eye' );
export const BoltIcon = /*#__PURE__*/ mk( 'bolt' );
export const ChevronIcon = /*#__PURE__*/ mk( 'chevron' );
export const FileIcon = /*#__PURE__*/ mk( 'file' );
export const ListIcon = /*#__PURE__*/ mk( 'list' );
export const CodeIcon = /*#__PURE__*/ mk( 'code' );
export const ShareIcon = /*#__PURE__*/ mk( 'share' );
export const BulbIcon = /*#__PURE__*/ mk( 'bulb' );
export const CartIcon = /*#__PURE__*/ mk( 'cart' );
export const LayersIcon = /*#__PURE__*/ mk( 'layers' );
export const HelpIcon = /*#__PURE__*/ mk( 'help' );
