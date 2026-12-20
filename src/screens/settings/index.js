/**
 * Settings screen with searchable sections (core + module tabs from
 * config.settings), header, and the lazy-loaded tab component
 * src/screens/settings/tabs/<key>.js (default export `Tab( { config, tab } )`).
 * Tabs without a React file yet fall back to a link to the classic PHP tab.
 * Shared form hooks live in ./useSection.js.
 */
import { lazy, Suspense, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { Link, adminUrl, navigate, useParams } from '../../app/router';
import { useToast } from '../../components/toasts';
import { CloseIcon, SearchIcon } from '../../components/icons';
import { Loading, Notice } from '../../components/ui';
import { useFetch } from '../../api';
import { hasSettingsTab, loadSettingsTab } from '../../app/registry';
import * as tabkit from './tabkit';
import { SettingsForm, prefetchBatch } from './useSection';
import './style.css';
import './yoast.css';

/* Building blocks for add-on tabs, there by the time such a tab renders. */
window.scvxAdmin.settings = { ...tabkit, SettingsForm };

/* Our own tabs are lazy chunks; add-on tabs are registered by the add-on's script. */
const importTab = ( key ) =>
	hasSettingsTab( key )
		? loadSettingsTab( key )
		: import( /* webpackChunkName: "settings-tab-[request]" */ `./tabs/${ key }` ).catch( () =>
				loadSettingsTab( key )
		  );
/* Sections each multi-section page reads, so its data can load alongside its code. */
const PAGE_SECTIONS = {
	taxonomy: [ 'titles', 'seo' ],
	'post-type': [ 'titles', 'features' ],
	features: [ 'features', 'content' ],
	'crawl-optimization': [ 'output', 'tools' ],
};

const loadTab = ( key ) =>
	lazy( () =>
		importTab( key ).catch( () => ( {
			default: function MissingTab() {
				return (
					<Notice status="info">
						{ __( 'This section has not been updated yet.', 'scanvexa-seo' ) }{ ' ' }
						<a href={ adminUrl( 'scanvexa-seo-settings', { tab: key, classic: 1 } ) }>
							{ __( 'Open the classic version of this tab', 'scanvexa-seo' ) }
						</a>
					</Notice>
				);
			},
		} ) )
	);

/* Pages that replace the older tabs (their settings live in the new pages). */
/* Old tab keys (bookmarks, links from other screens) and where they live now. */
const MOVED = {
	'taxonomy:post_format': 'format-archives',
	content: 'features',
	seo: 'site-basics',
	titles: 'homepage',
	social: 'site-representation',
	schema: 'site-representation',
	output: 'crawl-optimization',
	abilities: 'ai',
};
const HIDDEN = [ 'content', 'seo', 'titles', 'social', 'schema', 'output', 'abilities' ];
/* Pages laid out as separate cards (the others keep the two-column blocks), plus every content type and taxonomy page. */
const CARD_PAGES = [
	'general',
	'tasks',
	'features',
	'site-basics',
	'site-representation',
	'site-connections',
	'homepage',
	'llms',
	'sitemap',
	'crawl-optimization',
	'breadcrumbs',
	'author-archives',
	'date-archives',
	'format-archives',
	'special-pages',
	'media-pages',
	'rss',
];

const shortcuts = () => [
	[ 'tasks', __( 'Finish setting up SEO', 'scanvexa-seo' ) ],
	[ 'homepage', __( 'Edit your homepage title and description', 'scanvexa-seo' ) ],
	[ 'sitemap', __( 'Manage your XML sitemap', 'scanvexa-seo' ) ],
	[ 'features', __( 'Turn SEO features on or off', 'scanvexa-seo' ) ],
	[ 'google', __( 'Connect Google Search Console', 'scanvexa-seo' ) ],
];

function buildGroups( phpGroups, meta ) {
	const page = ( key, label, desc ) => ( { key, label, desc } );
	const phpTabs = phpGroups.flatMap( ( group ) => group.tabs );
	const selected = ( ...keys ) =>
		keys.map( ( key ) => phpTabs.find( ( tab ) => tab.key === key ) ).filter( Boolean );
	const postTypes = ( meta?.post_types || [] )
		.filter( ( t ) => t.nav !== false )
		.map( ( t ) =>
			page(
				`post-type:${ t.name }`,
				t.label,
				sprintf(
					/* translators: %s: content type */ __(
						'Search appearance, schema and extra settings for %s.',
						'scanvexa-seo'
					),
					t.label.toLowerCase()
				)
			)
		);
	const taxonomies = ( meta?.taxonomies || [] )
		.filter( ( t ) => t.nav !== false && t.name !== 'post_format' )
		.map( ( t ) =>
			page(
				`taxonomy:${ t.name }`,
				t.label,
				sprintf(
					/* translators: %s: taxonomy */ __(
						'Search appearance for %s archives.',
						'scanvexa-seo'
					),
					t.label.toLowerCase()
				)
			)
		);

	const groups = [
		{
			key: 'general',
			label: __( 'Site setup', 'scanvexa-seo' ),
			icon: 'desktop',
			tabs: [
				page(
					'general',
					__( 'General', 'scanvexa-seo' ),
					__(
						'Set your site type and choose which dashboard notices to show.',
						'scanvexa-seo'
					)
				),
				page(
					'tasks',
					__( 'Setup checklist', 'scanvexa-seo' ),
					__( 'See which SEO setup steps still need attention.', 'scanvexa-seo' )
				),
				page(
					'features',
					__( 'Site features', 'scanvexa-seo' ),
					__(
						'Set up editor analysis, focus keywords, writing tools and social sharing.',
						'scanvexa-seo'
					)
				),
				page(
					'site-basics',
					__( 'Site basics', 'scanvexa-seo' ),
					__(
						'Your site name, tagline, title format and fallback image.',
						'scanvexa-seo'
					)
				),
				page(
					'site-representation',
					__( 'Site representation', 'scanvexa-seo' ),
					__(
						'Tell search engines who runs this website, for structured data (JSON-LD).',
						'scanvexa-seo'
					)
				),
			],
		},
		{
			key: 'content',
			label: __( 'Search appearance', 'scanvexa-seo' ),
			icon: 'media-document',
			tabs: [
				page(
					'homepage',
					__( 'Homepage', 'scanvexa-seo' ),
					__( 'Choose how your homepage appears in search results.', 'scanvexa-seo' )
				),
				...postTypes,
				page(
					'breadcrumbs',
					__( 'Breadcrumbs', 'scanvexa-seo' ),
					__( 'Set the defaults for the breadcrumb shortcode.', 'scanvexa-seo' )
				),
			],
		},
	];
	if ( taxonomies.length ) {
		groups.push( {
			key: 'taxonomies',
			label: __( 'Categories & tags', 'scanvexa-seo' ),
			icon: 'category',
			tabs: taxonomies,
		} );
	}
	groups.push(
		{
			key: 'discovery',
			label: __( 'Sitemaps & indexing', 'scanvexa-seo' ),
			icon: 'globe',
			tabs: [
				page(
					'sitemap',
					__( 'XML sitemap', 'scanvexa-seo' ),
					__( 'Help search engines discover your pages.', 'scanvexa-seo' )
				),
				page(
					'crawl-optimization',
					__( 'Crawl optimization', 'scanvexa-seo' ),
					__(
						'Edit robots.txt and reduce unnecessary metadata and feeds.',
						'scanvexa-seo'
					)
				),
				page(
					'site-connections',
					__( 'Site verification', 'scanvexa-seo' ),
					__(
						'Verify site ownership with search engines and webmaster tools.',
						'scanvexa-seo'
					)
				),
			],
		},
		{
			key: 'connections',
			label: __( 'Google & AI', 'scanvexa-seo' ),
			icon: 'plug',
			tabs: [
				...selected( 'google' ).map( ( tab ) => ( {
					...tab,
					label: __( 'Google Search Console', 'scanvexa-seo' ),
					desc: __(
						'Connect Google to see how your site performs in search.',
						'scanvexa-seo'
					),
				} ) ),
				...selected( 'ai' ).map( ( tab ) => ( {
					...tab,
					label: __( 'AI providers', 'scanvexa-seo' ),
					desc: __(
						'Connect an AI provider and manage usage limits and MCP access.',
						'scanvexa-seo'
					),
				} ) ),
				page(
					'llms',
					__( 'llms.txt', 'scanvexa-seo' ),
					__(
						'Publish an llms.txt index so AI assistants can find your best content.',
						'scanvexa-seo'
					)
				),
				...selected( 'privacy' ),
			],
		},
		{
			key: 'archives',
			label: __( 'Archives & special pages', 'scanvexa-seo' ),
			icon: 'archive',
			tabs: [
				page(
					'author-archives',
					__( 'Author archives', 'scanvexa-seo' ),
					__( 'Choose how author archives appear in search results.', 'scanvexa-seo' )
				),
				page(
					'date-archives',
					__( 'Date archives', 'scanvexa-seo' ),
					__( 'Choose how date archives appear in search results.', 'scanvexa-seo' )
				),
				page(
					'format-archives',
					__( 'Format archives', 'scanvexa-seo' ),
					__( 'Choose how post format archives appear.', 'scanvexa-seo' )
				),
				page(
					'special-pages',
					__( 'Special pages', 'scanvexa-seo' ),
					__(
						'Choose how internal search, post type archive and 404 pages appear.',
						'scanvexa-seo'
					)
				),
				page(
					'media-pages',
					__( 'Media pages', 'scanvexa-seo' ),
					__( 'Choose what happens with attachment pages.', 'scanvexa-seo' )
				),
			],
		}
	);
	const maintenance = selected( 'advanced', 'tools', 'compatibility' ).map( ( tab ) =>
		tab.key === 'advanced' ? { ...tab, label: __( 'Manual scan limits', 'scanvexa-seo' ) } : tab
	);
	maintenance.push(
		page(
			'rss',
			__( 'RSS', 'scanvexa-seo' ),
			__( 'Add content to your RSS feed.', 'scanvexa-seo' )
		)
	);
	groups.push( {
		key: 'maintenance',
		label: __( 'Maintenance', 'scanvexa-seo' ),
		icon: 'admin-tools',
		tabs: maintenance,
	} );

	const used = new Set( [
		...HIDDEN,
		...groups.flatMap( ( g ) => g.tabs.map( ( t ) => t.key ) ),
	] );
	const modules = phpTabs.filter( ( tab ) => ! used.has( tab.key ) );
	if ( modules.length ) {
		groups.push( {
			key: 'more',
			label: __( 'More settings', 'scanvexa-seo' ),
			icon: 'admin-settings',
			tabs: modules,
		} );
	}
	return groups;
}

function SettingsSidebar( { groups, current } ) {
	const [ expanded, setExpanded ] = useState( false );
	const [ openGroup, setOpenGroup ] = useState( current.groupKey );
	const navigation = useRef( null );
	const mobileToggle = useRef( null );

	useEffect( () => {
		setOpenGroup( current.groupKey );
		setExpanded( false );
	}, [ current.key, current.groupKey ] );

	useEffect( () => {
		const nav = navigation.current;
		const active = nav.querySelector( '[aria-current="page"]' );
		if ( active?.offsetHeight && nav.scrollHeight > nav.clientHeight ) {
			const top = active.offsetTop;
			const toggleHeight = mobileToggle.current.offsetHeight;
			if (
				top < nav.scrollTop + toggleHeight ||
				top + active.offsetHeight > nav.scrollTop + nav.clientHeight
			) {
				nav.scrollTop = top - nav.clientHeight / 2;
			}
		}
	}, [ current.key, expanded, openGroup ] );

	return (
		<nav
			className="scvx-st-nav"
			ref={ navigation }
			aria-label={ __( 'Settings sections', 'scanvexa-seo' ) }
		>
			<button
				ref={ mobileToggle }
				type="button"
				className="scvx-st-nav__toggle"
				aria-expanded={ expanded }
				aria-controls="scvx-settings-tabs"
				onClick={ () => {
					if ( ! expanded ) {
						setOpenGroup( current.groupKey );
					}
					setExpanded( ! expanded );
				} }
			>
				{ expanded
					? __( 'Hide settings menu', 'scanvexa-seo' )
					: __( 'All settings', 'scanvexa-seo' ) }
			</button>
			<div id="scvx-settings-tabs" className="scvx-st-nav__list">
				{ groups.map( ( group ) => {
					const panelId = `scvx-settings-group-${ group.key }`;
					const open = openGroup === group.key;
					return (
						<div key={ group.key } className="scvx-st-nav__section">
							<h2 className="scvx-st-nav__group">
								<button
									type="button"
									className={
										group.key === current.groupKey
											? 'scvx-st-nav__group-button is-current'
											: 'scvx-st-nav__group-button'
									}
									aria-expanded={ open }
									aria-controls={ panelId }
									onClick={ () => setOpenGroup( open ? null : group.key ) }
								>
									{ group.label }
								</button>
							</h2>
							<div id={ panelId } className="scvx-st-nav__links" hidden={ ! open }>
								{ group.tabs.map( ( tab ) => (
									<Link
										key={ tab.key }
										params={ { tab: tab.key } }
										className={
											tab.key === current.key
												? 'scvx-st-nav__link is-active'
												: 'scvx-st-nav__link'
										}
										aria-current={
											tab.key === current.key ? 'page' : undefined
										}
										onClick={ () => {
											if ( tab.key === current.key && expanded ) {
												mobileToggle.current.focus();
												setExpanded( false );
											}
										} }
									>
										{ tab.label }
									</Link>
								) ) }
							</div>
						</div>
					);
				} ) }
			</div>
		</nav>
	);
}

export default function SettingsScreen( { config } ) {
	const params = useParams();
	const meta = useFetch( 'settings-meta/titles' );
	const [ query, setQuery ] = useState( '' );
	const toast = useToast();
	const heading = useRef( null );
	const shown = useRef( null );
	const searchInput = useRef( null );

	const groups = useMemo(
		() => buildGroups( config.settings || [], meta.data ),
		[ config.settings, meta.data ]
	);
	const all = useMemo(
		() =>
			groups.flatMap( ( group ) =>
				group.tabs.map( ( tab ) => ( { ...tab, groupKey: group.key } ) )
			),
		[ groups ]
	);
	const wanted = MOVED[ params.tab ] || params.tab;
	const current = all.find( ( tab ) => tab.key === wanted );
	const cards =
		CARD_PAGES.includes( current?.key ) || /^(post-type|taxonomy):/.test( current?.key || '' );
	const sheet = ! cards && [ 'connections', 'maintenance', 'more' ].includes( current?.groupKey );
	const [ fileKey, arg ] = ( current?.key || '' ).split( ':' );
	const Tab = useMemo( () => ( fileKey ? loadTab( fileKey ) : null ), [ fileKey ] );

	// Result of a classic admin-post action (e.g. coming back from Google sign-in).
	useEffect( () => {
		const { status, message } = params;
		if ( ! status ) {
			return;
		}
		const text = message ? decodeURIComponent( message ) : '';
		if ( status === 'error' ) {
			toast.error( text || __( 'Something went wrong.', 'scanvexa-seo' ) );
		} else if ( [ 'saved', 'deleted', 'connected', 'disconnected' ].includes( status ) ) {
			toast.success(
				text ||
					{
						saved: __( 'Settings saved.', 'scanvexa-seo' ),
						deleted: __( 'API key removed.', 'scanvexa-seo' ),
						connected: __( 'Google connected.', 'scanvexa-seo' ),
						disconnected: __( 'Google disconnected.', 'scanvexa-seo' ),
					}[ status ]
			);
		}
		navigate( { status: null, message: null }, { replace: true } );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ params.status ] );

	// Content type and taxonomy pages wait for the list of types: start their code and data now.
	useEffect( () => {
		const [ file ] = String( wanted || '' ).split( ':' );
		if ( PAGE_SECTIONS[ file ] ) {
			prefetchBatch( PAGE_SECTIONS[ file ] );
			importTab( file ).catch( () => {} );
		}
	}, [ wanted ] );

	// The page actually on screen (not the fallback shown while the type list loads).
	const waiting = meta.loading && ( params.tab || '' ).includes( ':' );
	const settled = waiting ? null : current?.key || 'settings';

	useEffect( () => {
		if ( ! settled ) {
			return;
		}
		const previous = shown.current;
		shown.current = settled;
		setQuery( '' );
		if ( previous === null || previous === settled ) {
			return;
		}
		heading.current?.focus();
		window.scrollTo( { top: 0 } );
	}, [ settled ] );

	const q = query.trim().toLowerCase();
	const matches = q
		? groups
				.flatMap( ( group ) =>
					group.tabs
						.filter( ( tab ) =>
							q
								.split( /\s+/ )
								.every( ( word ) =>
									`${ tab.label } ${ group.label } ${ tab.desc }`
										.toLowerCase()
										.includes( word )
								)
						)
						.map( ( tab ) => ( { ...tab, group: group.label } ) )
				)
				.sort(
					( a, b ) =>
						Number( b.label.toLowerCase().includes( q ) ) -
						Number( a.label.toLowerCase().includes( q ) )
				)
		: [];

	const onKeyDown = ( event ) => {
		if ( event.key === 'Escape' ) {
			setQuery( '' );
		} else if ( event.key === 'Enter' && matches.length ) {
			event.preventDefault();
			navigate( { tab: matches[ 0 ].key } );
			setQuery( '' );
		}
	};

	useEffect( () => {
		const shortcut = ( event ) => {
			if ( ( event.ctrlKey || event.metaKey ) && event.key.toLowerCase() === 'k' ) {
				event.preventDefault();
				searchInput.current?.focus();
			}
		};
		window.addEventListener( 'keydown', shortcut );
		return () => window.removeEventListener( 'keydown', shortcut );
	}, [] );

	if ( waiting ) {
		return <Loading />;
	}

	return (
		<main className={ current ? 'scvx-yo scvx-st-layout' : 'scvx-yo' }>
			{ current && <SettingsSidebar groups={ groups } current={ current } /> }
			<div
				className={ `scvx-yo-card${ cards ? ' scvx-yo-card--cards' : '' }${
					sheet ? ' scvx-yo-card--sheet' : ''
				}` }
			>
				<header className={ `scvx-yo-card__head${ cards ? ' scvx-yo-pagehead' : '' }` }>
					{ current && (
						<Link params={ { tab: null } } className="scvx-yo-back">
							{ __( 'Settings home', 'scanvexa-seo' ) }
						</Link>
					) }
					<h1 ref={ heading } tabIndex={ -1 }>
						{ current?.label || __( 'Settings', 'scanvexa-seo' ) }
					</h1>
					{ current?.desc && <p>{ current.desc }</p> }
					<div className="scvx-yo-search" role="search">
						<SearchIcon size={ 16 } />
						<label className="screen-reader-text" htmlFor="scvx-settings-search">
							{ __( 'Search settings', 'scanvexa-seo' ) }
						</label>
						<input
							ref={ searchInput }
							type="search"
							id="scvx-settings-search"
							placeholder={ __( 'Search settings…', 'scanvexa-seo' ) }
							autoComplete="off"
							value={ query }
							onChange={ ( event ) => setQuery( event.target.value ) }
							onKeyDown={ onKeyDown }
						/>
						{ q && (
							<button
								type="button"
								className="scvx-yo-search__clear"
								onClick={ () => {
									setQuery( '' );
									searchInput.current?.focus();
								} }
								aria-label={ __( 'Clear search', 'scanvexa-seo' ) }
							>
								<CloseIcon size={ 14 } />
							</button>
						) }
					</div>
					{ q && (
						<div className="scvx-yo-results">
							<p
								className={ matches.length ? 'screen-reader-text' : undefined }
								role="status"
							>
								{ matches.length
									? sprintf(
											/* translators: %d: number of matching settings pages */ _n(
												'%d setting found',
												'%d settings found',
												matches.length,
												'scanvexa-seo'
											),
											matches.length
									  )
									: __( 'No settings match. Try another word.', 'scanvexa-seo' ) }
							</p>
							<ul className="scvx-yo-links">
								{ matches.map( ( tab ) => (
									<li key={ tab.key }>
										<Link
											params={ { tab: tab.key } }
											onClick={ () => setQuery( '' ) }
										>
											{ tab.label } <small>{ tab.group }</small>
										</Link>
									</li>
								) ) }
							</ul>
						</div>
					) }
				</header>

				{ Tab ? (
					<div className="scvx-settings-body scvx-st-body scvx-yo-card__body">
						<Suspense fallback={ <Loading /> }>
							<Tab
								key={ current.key }
								config={ config }
								tab={ fileKey }
								arg={ arg }
								meta={ meta.data }
							/>
						</Suspense>
					</div>
				) : (
					! q && (
						<nav
							className="scvx-yo-home"
							aria-label={ __( 'Settings sections', 'scanvexa-seo' ) }
						>
							<section>
								<h2>{ __( 'Common tasks', 'scanvexa-seo' ) }</h2>
								<ul className="scvx-yo-links">
									{ shortcuts()
										.filter( ( [ key ] ) =>
											all.some( ( tab ) => tab.key === key )
										)
										.map( ( [ key, label ] ) => (
											<li key={ key }>
												<Link params={ { tab: key } }>{ label }</Link>
											</li>
										) ) }
								</ul>
							</section>
							<section>
								<h2>{ __( 'Browse by topic', 'scanvexa-seo' ) }</h2>
								<div className="scvx-yo-directory">
									{ groups.map( ( group ) => (
										<details key={ group.key } name="scvx-topics">
											<summary>{ group.label }</summary>
											<ul className="scvx-yo-links">
												{ group.tabs.map( ( tab ) => (
													<li key={ tab.key }>
														<Link params={ { tab: tab.key } }>
															{ tab.label }
														</Link>
													</li>
												) ) }
											</ul>
										</details>
									) ) }
								</div>
								{ config.setupRestartUrl && (
									<a className="scvx-link" href={ config.setupRestartUrl }>
										{ __( 'Run the setup wizard again', 'scanvexa-seo' ) }
									</a>
								) }
							</section>
						</nav>
					)
				) }
			</div>
		</main>
	);
}
