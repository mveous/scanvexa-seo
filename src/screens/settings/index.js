/**
 * Settings screen with grouped sections (core + module tabs from
 * config.settings), header, and the lazy-loaded tab component
 * src/screens/settings/tabs/<key>.js (default export `Tab( { config, tab } )`).
 * Tabs without a React file yet fall back to a link to the classic PHP tab.
 * Shared form hooks live in ./useSection.js.
 */
import { lazy, Suspense, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { Link, adminUrl, navigate, useParams } from '../../app/router';
import { useToast } from '../../components/toasts';
import { ErrorBox, Loading, Notice } from '../../components/ui';
import { useFetch } from '../../api';
import { DashIcon } from '../../components/icons';
import { hasSettingsTab, loadSettingsTab } from '../../app/registry';
import * as tabkit from './tabkit';
import { SettingsForm, prefetchBatch, useDraftTabs } from './useSection';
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
	taxonomy: [ 'titles' ],
	'post-type': [ 'titles', 'features' ],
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

const MOVED = {
	'taxonomy:post_format': 'format-archives',
	general: 'site-basics',
	advanced: 'extras',
	content: 'features',
	seo: 'site-basics',
	titles: 'homepage',
	social: 'site-representation',
	schema: 'site-representation',
	output: 'crawl-optimization',
};

const HIDDEN = [ ...Object.keys( MOVED ), 'tasks' ];

const shortcuts = () => [
	[ 'homepage', __( 'Edit homepage title', 'scanvexa-seo' ), __( 'Edit the title and description people see in search.', 'scanvexa-seo' ), 'search' ],
	[ 'sitemap', __( 'Manage the sitemap', 'scanvexa-seo' ), __( 'Choose which content search engines can discover.', 'scanvexa-seo' ), 'sitemap' ],
	[ 'site-representation', __( 'Set site identity', 'scanvexa-seo' ), __( 'Tell search engines who runs your site.', 'scanvexa-seo' ), 'home' ],
];

function buildGroups( phpGroups, meta ) {
	const registered = phpGroups.flatMap( ( group ) => group.tabs );
	const page = ( key, label, desc = '' ) => ( { key, label, desc } );
	const existing = ( key, label, desc ) => registered.some( ( tab ) => tab.key === key ) ? page( key, label, desc ) : null;
	const family = ( key, label, desc, tabs ) => tabs.map( ( tab ) => ( { ...tab, desc, family: key, familyLabel: label } ) );

	const groups = [
		{
			key: 'general', label: __( 'Site setup', 'scanvexa-seo' ), icon: 'home',
			tabs: [
				page( 'site-basics', __( 'Site basics', 'scanvexa-seo' ), __( 'Set the name, separator and image Scanvexa uses when pages have no custom defaults.', 'scanvexa-seo' ) ),
				page( 'site-representation', __( 'Site identity', 'scanvexa-seo' ), __( 'Describe the organization or person behind this site for structured data.', 'scanvexa-seo' ) ),
				page( 'features', __( 'Social & API output', 'scanvexa-seo' ), __( 'Choose the link preview data and public endpoints your site provides.', 'scanvexa-seo' ) ),
				{ ...page( 'tasks', __( 'Setup checklist', 'scanvexa-seo' ), __( 'See which setup steps are done and which are left.', 'scanvexa-seo' ) ), direct: true },
			],
		},
		{
			key: 'content', label: __( 'Search appearance', 'scanvexa-seo' ), icon: 'search',
			tabs: [
				page( 'homepage', __( 'Homepage', 'scanvexa-seo' ), __( 'Set the default title and description shown for your front page.', 'scanvexa-seo' ) ),
				...family( 'types', __( 'Content types', 'scanvexa-seo' ), __( 'Set defaults for each kind of content. Individual posts and pages can have their own SEO fields.', 'scanvexa-seo' ), ( meta?.post_types || [] ).filter( ( type ) => type.nav !== false ).map(
					( type ) => page( 'post-type:' + type.name, type.label )
				) ),
				...family( 'taxonomies', __( 'Categories & tags', 'scanvexa-seo' ), __( 'Manage the pages that list content under a category, tag or custom taxonomy.', 'scanvexa-seo' ), ( meta?.taxonomies || [] ).filter( ( tax ) => tax.nav !== false && tax.name !== 'post_format' ).map(
					( tax ) => page( 'taxonomy:' + tax.name, tax.label )
				) ),
				...family( 'archives', __( 'Archives & special pages', 'scanvexa-seo' ), __( 'Set search defaults for archive pages, internal search and missing pages.', 'scanvexa-seo' ), [
					page( 'author-archives', __( 'Authors', 'scanvexa-seo' ) ),
					page( 'date-archives', __( 'Dates', 'scanvexa-seo' ) ),
					page( 'format-archives', __( 'Post formats', 'scanvexa-seo' ) ),
					page( 'special-pages', __( 'Special pages', 'scanvexa-seo' ) ),
					page( 'media-pages', __( 'Media pages', 'scanvexa-seo' ) ),
				] ),
				page( 'breadcrumbs', __( 'Breadcrumbs', 'scanvexa-seo' ), __( 'Choose the text and order visitors see in breadcrumb trails.', 'scanvexa-seo' ) ),
			],
		},
		{
			key: 'discovery', label: __( 'Sitemaps & indexing', 'scanvexa-seo' ), icon: 'sitemap',
			tabs: [
				page( 'sitemap', __( 'XML sitemap', 'scanvexa-seo' ), __( 'Choose which content appears in your sitemap so search engines can find it.', 'scanvexa-seo' ) ),
				page( 'site-connections', __( 'Site verification', 'scanvexa-seo' ), __( 'Add ownership codes from webmaster tools. Codes are placed on your homepage.', 'scanvexa-seo' ) ),
				...family( 'crawl', __( 'Crawling & feeds', 'scanvexa-seo' ), __( 'Manage robots.txt, feed content and the markup added by WordPress.', 'scanvexa-seo' ), [
					page( 'crawl-optimization', __( 'robots.txt', 'scanvexa-seo' ) ),
					page( 'crawl-optimization:markup', __( 'Page markup', 'scanvexa-seo' ) ),
					page( 'rss', __( 'RSS feeds', 'scanvexa-seo' ) ),
					page( 'crawl-optimization:external', __( 'External links', 'scanvexa-seo' ) ),
				] ),
			],
		},
		{
			key: 'connections', label: __( 'Connections', 'scanvexa-seo' ), icon: 'plug',
			tabs: [
				existing( 'google', __( 'Google Search Console', 'scanvexa-seo' ), __( 'Connect Google data, choose properties and view search performance.', 'scanvexa-seo' ) ),
				existing( 'ai', __( 'AI providers', 'scanvexa-seo' ), __( 'Connect a provider for writing suggestions and manage its model and request limit.', 'scanvexa-seo' ) ),
				existing( 'abilities', __( 'MCP', 'scanvexa-seo' ), __( 'Give an external client scoped access to Scanvexa SEO tools.', 'scanvexa-seo' ) ),
				page( 'llms', __( 'llms.txt', 'scanvexa-seo' ), __( 'Choose which public content to include in a plain-text index.', 'scanvexa-seo' ) ),
			].filter( Boolean ),
		},
		{
			key: 'maintenance', label: __( 'Tools & privacy', 'scanvexa-seo' ), icon: 'sliders',
			tabs: [
				existing( 'extras', __( 'Site tools', 'scanvexa-seo' ), __( 'Manage automatic ALT text, site code, access rules and scan limits.', 'scanvexa-seo' ) ),
				existing( 'tools', __( 'Import & export', 'scanvexa-seo' ), __( 'Move settings between sites or bring in metadata from another SEO plugin.', 'scanvexa-seo' ) ),
				existing( 'privacy', __( 'Privacy', 'scanvexa-seo' ), __( 'Choose what your AI provider can receive and review the request log.', 'scanvexa-seo' ) ),
				existing( 'compatibility', __( 'Compatibility', 'scanvexa-seo' ), __( 'Choose which plugin handles titles, metadata and other output if you use more than one.', 'scanvexa-seo' ) ),
			].filter( Boolean ),
		},
	];
	const known = new Set( [ ...HIDDEN, ...groups.flatMap( ( group ) => group.tabs.map( ( tab ) => tab.key ) ) ] );
	groups[ groups.length - 1 ].tabs.push( ...registered.filter( ( tab ) => ! known.has( tab.key ) ) );

	return groups;
}

function Unsaved() {
	return (
		<span className="scvx-st-unsaved" role="img" aria-label={ __( 'Unsaved edits', 'scanvexa-seo' ) }>
			•
		</span>
	);
}

function groupLinks( tabs, current, drafts ) {
	const seen = new Set();
	return tabs.filter( ( tab ) => {
		const key = tab.family || tab.key;
		if ( tab.direct || seen.has( key ) ) {
			return false;
		}
		seen.add( key );
		return true;
	} ).map( ( tab ) => ( {
		...tab,
		key: tab.family && current.family === tab.family ? current.key : tab.key,
		label: tab.familyLabel || tab.label,
		unsaved: tabs.some(
			( item ) => drafts.includes( item.key ) && ( item.family || item.key ) === ( tab.family || tab.key )
		),
	} ) );
}

function SetupChecklist() {
	const { data, error, reload } = useFetch( 'tasks' );
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}
	if ( ! data ) {
		return <Loading inline />;
	}
	const tasks = data.tasks.filter( ( task ) => [ 'representation', 'home_description', 'sitemap', 'verify' ].includes( task.id ) );
	const completed = tasks.filter( ( task ) => task.done ).length;
	const progress = sprintf(
		/* translators: 1: completed setup tasks, 2: total setup tasks. */
		__( '%1$d of %2$d complete', 'scanvexa-seo' ),
		completed,
		tasks.length
	);
	return (
		<>
			<p className="scvx-settings-checklist__progress">{ progress }</p>
			<progress
				className="scvx-settings-checklist__meter"
				aria-label={ progress }
				value={ completed }
				max={ Math.max( 1, tasks.length ) }
			/>
			<ul className="scvx-settings-steps">
				{ tasks.map( ( task ) => (
					<li key={ task.id }>
						<Link params={ { tab: task.tab } }>
							<DashIcon name={ task.done ? 'check' : 'circle' } size={ 18 } className={ task.done ? 'is-done' : undefined } />
							<span>{ task.title }</span>
							<small>{ task.done ? __( 'Done', 'scanvexa-seo' ) : __( 'Set up', 'scanvexa-seo' ) }</small>
						</Link>
					</li>
				) ) }
			</ul>
		</>
	);
}

function SettingsOverview( { config } ) {
	return (
		<div className="scvx-st-overview">
			<section className="scvx-st-overview__panel">
				<h2>{ __( 'Common tasks', 'scanvexa-seo' ) }</h2>
				<p className="scvx-settings-shortcuts__intro">{ __( 'Start with the settings most sites need.', 'scanvexa-seo' ) }</p>
				<div className="scvx-settings-shortcuts">
					{ shortcuts().map( ( [ key, label, description, icon ] ) => (
						<Link key={ key } params={ { tab: key } } className="scvx-settings-shortcut">
							<span className="scvx-settings-topic-icon"><DashIcon name={ icon } size={ 18 } /></span>
							<strong>{ label }</strong>
							<span>{ description }</span>
						</Link>
					) ) }
				</div>
			</section>
			<section className="scvx-st-overview__panel">
				<h2>{ __( 'Setup checklist', 'scanvexa-seo' ) }</h2>
				<p className="scvx-settings-shortcuts__intro">{ __( 'Finish these steps to cover the basics.', 'scanvexa-seo' ) }</p>
				<SetupChecklist />
				{ config.setupRestartUrl && (
					<a className="scvx-link" href={ config.setupRestartUrl }>{ __( 'Run the setup wizard again', 'scanvexa-seo' ) }</a>
				) }
			</section>
		</div>
	);
}

function ContextTabs( { tabs, current, drafts } ) {
	return (
		<nav className="scvx-settings-context" aria-label={ current.familyLabel }>
			{ tabs.map( ( tab ) => (
				<Link key={ tab.key } params={ { tab: tab.key } } aria-current={ current.key === tab.key ? 'page' : undefined }>
					{ tab.label }
					{ drafts.includes( tab.key ) && <Unsaved /> }
				</Link>
			) ) }
		</nav>
	);
}

function SettingsSidebar( { groups, current, drafts } ) {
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
					? __( 'Close settings menu', 'scanvexa-seo' )
					: __( 'All settings', 'scanvexa-seo' ) }
			</button>
			<div id="scvx-settings-tabs" className="scvx-st-nav__list">
				<Link params={ { tab: null } } className={ current.key === 'settings' ? 'scvx-st-nav__link is-active' : 'scvx-st-nav__link' } aria-current={ current.key === 'settings' ? 'page' : undefined }>
					<DashIcon name="grid" size={ 18 } /> { __( 'Overview', 'scanvexa-seo' ) }
				</Link>
				{ groups.map( ( group ) => {
					if ( group.direct && group.tabs.length === 1 ) {
						const tab = group.tabs[ 0 ];
						const active = tab.key === current.key;
						return (
							<div key={ group.key } className="scvx-st-nav__section">
								<Link
									params={ { tab: tab.key } }
									className={ active ? 'scvx-st-nav__link is-active' : 'scvx-st-nav__link' }
									aria-current={ active ? 'page' : undefined }
									onClick={ () => {
										if ( active && expanded ) {
											mobileToggle.current.focus();
											setExpanded( false );
										}
									} }
								>
									<DashIcon name={ group.icon } size={ 18 } />
									<span className="scvx-st-nav__label">{ tab.label }</span>
									{ group.badge && (
										<span className="scvx-badge scvx-badge--pro scvx-badge--sm">
											{ group.badge }
										</span>
									) }
								</Link>
							</div>
						);
					}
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
									<span className="scvx-st-nav__group-label">
										<DashIcon name={ group.icon } size={ 18 } />
										{ group.label }
										{ group.badge && (
											<span className="scvx-badge scvx-badge--pro scvx-badge--sm">
												{ group.badge }
											</span>
										) }
									</span>
								</button>
							</h2>
							<div id={ panelId } className="scvx-st-nav__links" hidden={ ! open }>
								{ groupLinks( group.tabs, current, drafts ).map( ( tab ) =>
									tab.url ? (
										<a
											key={ tab.key }
											href={ tab.url }
											target="_blank"
											rel="noopener noreferrer"
											className="scvx-st-nav__link"
										>
											<span className="scvx-st-nav__label">{ tab.label }</span>
											{ tab.badge && (
												<span className="scvx-badge scvx-badge--pro scvx-badge--sm">
													{ tab.badge }
												</span>
											) }
										</a>
									) : (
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
											{ tab.unsaved && <Unsaved /> }
										</Link>
									)
								) }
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
	const [ separator, setSeparator ] = useState( '' ); // Set by Site basics; newer than the one in meta.
	const tabMeta = useMemo(
		() => ( meta.data && separator ? { ...meta.data, separator } : meta.data ),
		[ meta.data, separator ]
	);
	const toast = useToast();
	const heading = useRef( null );
	const drafts = useDraftTabs().map( ( key ) => MOVED[ key ] || key );
	const shown = useRef( null );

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
	const currentGroup = groups.find( ( group ) => group.key === current?.groupKey );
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
	const waiting = meta.loading && /^(post-type|taxonomy):/.test( params.tab || '' );
	const settled = waiting ? null : current?.key || 'settings';
	const title = current?.familyLabel || current?.label || __( 'Settings', 'scanvexa-seo' );
	const description =
		current
			? current.desc
			: __( 'Manage how your site appears in search and which tools Scanvexa uses.', 'scanvexa-seo' );

	useEffect( () => {
		if ( ! settled ) {
			return;
		}
		const previous = shown.current;
		shown.current = settled;
		if ( previous === null || previous === settled ) {
			return;
		}
		heading.current?.focus();
		window.scrollTo( { top: 0 } );
	}, [ settled ] );

	if ( waiting ) {
		return <Loading />;
	}

	return (
		<main className="scvx-yo scvx-st-layout">
			<aside className="scvx-st-sidebar">
				<SettingsSidebar groups={ groups } current={ current || { key: 'settings', groupKey: null } } drafts={ drafts } />
			</aside>
			<div className="scvx-yo-card">
				<header className="scvx-yo-card__head">
					{ currentGroup && (
						<nav className="scvx-settings-crumb" aria-label={ __( 'Breadcrumb', 'scanvexa-seo' ) }>
							<Link params={ { tab: null } }>{ __( 'Settings', 'scanvexa-seo' ) }</Link>
							<DashIcon name="chevron-right" size={ 14 } />
							<span>{ currentGroup.label }</span>
						</nav>
					) }
					<h1 ref={ heading } tabIndex={ -1 }>
						{ title }
					</h1>
					{ description && <p>{ description }</p> }
				</header>
				{ current?.family && (
					<ContextTabs
						tabs={ all.filter( ( tab ) => tab.family === current.family ) }
						current={ current }
						drafts={ drafts }
					/>
				) }

				{ Tab ? (
					<div className="scvx-settings-body scvx-st-body scvx-yo-card__body">
						<Suspense fallback={ <Loading /> }>
							<Tab
								key={ current.key }
								config={ config }
								tab={ fileKey }
								arg={ arg }
								meta={ tabMeta }
								onSeparator={ setSeparator }
							/>
						</Suspense>
					</div>
				) : (
					<SettingsOverview config={ config } />
				) }
			</div>
		</main>
	);
}
