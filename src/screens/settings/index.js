/**
 * Settings screen shell: searchable sidebar (core + module tabs from
 * config.settings), header, and the lazy-loaded tab component
 * src/screens/settings/tabs/<key>.js (default export `Tab( { config, tab } )`).
 * Tabs without a React file yet fall back to a link to the classic PHP tab.
 * Shared form hooks live in ./useSection.js.
 */
import { lazy, Suspense, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { api } from '../../api';
import { Link, adminUrl, navigate, useParams } from '../../app/router';
import { useToast } from '../../components/toasts';
import { ChevronIcon, CloseIcon, DashIcon, SearchIcon } from '../../components/icons';
import { Loading, Notice } from '../../components/ui';
import { useFetch } from '../../api';
import { prefetchBatch } from './useSection';
import './style.css';
import './yoast.css';

const importTab = ( key ) => import( /* webpackChunkName: "settings-tab-[request]" */ `./tabs/${ key }` );
/* Sections each multi-section page reads, so its data can load alongside its code. */
const PAGE_SECTIONS = { taxonomy: [ 'titles', 'seo' ], 'post-type': [ 'titles', 'features' ] };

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
const MOVED = { seo: 'site-basics', titles: 'homepage', social: 'site-representation', schema: 'site-representation', output: 'crawl-optimization', abilities: 'ai' };
const HIDDEN = [ 'seo', 'titles', 'social', 'schema', 'output', 'abilities' ];
/* Pages laid out as separate cards (the others keep the two-column blocks), plus every content type and taxonomy page. */
const CARD_PAGES = [
	'general', 'tasks', 'features', 'site-basics', 'site-representation', 'site-connections', 'homepage',
	'llms', 'sitemap', 'crawl-optimization', 'breadcrumbs', 'author-archives', 'date-archives', 'format-archives', 'special-pages', 'media-pages', 'rss',
];

/** Navigation in the same order and grouping as Yoast SEO's settings. */
function buildGroups( phpGroups, meta, taskCount ) {
	const page = ( key, label, desc ) => ( { key, label, desc } );
	const taskLabel = taskCount
		? sprintf( /* translators: 1: tasks done, 2: total tasks */ __( 'Task list (%1$d/%2$d)', 'scanvexa-seo' ), taskCount.done, taskCount.total )
		: __( 'Task list', 'scanvexa-seo' );
	const postTypes = ( meta?.post_types || [] ).filter( ( t ) => t.nav !== false ).map( ( t ) => page( `post-type:${ t.name }`, t.label, sprintf( /* translators: %s: content type */ __( 'Search appearance, schema and extra settings for %s.', 'scanvexa-seo' ), t.label.toLowerCase() ) ) );
	const taxonomies = ( meta?.taxonomies || [] ).filter( ( t ) => t.nav !== false ).map( ( t ) => page( `taxonomy:${ t.name }`, t.label, sprintf( /* translators: %s: taxonomy */ __( 'Search appearance for %s archives.', 'scanvexa-seo' ), t.label.toLowerCase() ) ) );

	const groups = [
		{
			key: 'general',
			label: __( 'General', 'scanvexa-seo' ),
			icon: 'desktop',
			tabs: [
				page( 'general', __( 'Overview', 'scanvexa-seo' ), __( 'Configure how Scanvexa analyzes and represents your site.', 'scanvexa-seo' ) ),
				page( 'tasks', taskLabel, __( 'Setup checklist, checked against your live site.', 'scanvexa-seo' ) ),
				page( 'features', __( 'Site features', 'scanvexa-seo' ), __( 'Choose which SEO, AI and social features are active on your site.', 'scanvexa-seo' ) ),
				page( 'site-basics', __( 'Site basics', 'scanvexa-seo' ), __( 'Your site name, tagline, title format and fallback image.', 'scanvexa-seo' ) ),
				page( 'site-representation', __( 'Site representation', 'scanvexa-seo' ), __( 'Tell search engines who runs this website, for structured data (JSON-LD).', 'scanvexa-seo' ) ),
				page( 'site-connections', __( 'Site connections', 'scanvexa-seo' ), __( 'Verify site ownership with search engines and webmaster tools.', 'scanvexa-seo' ) ),
			],
		},
		{ key: 'content', label: __( 'Content types', 'scanvexa-seo' ), icon: 'media-document', tabs: [ page( 'homepage', __( 'Homepage', 'scanvexa-seo' ), __( 'Choose how your homepage appears in search results.', 'scanvexa-seo' ) ), ...postTypes ] },
	];
	if ( taxonomies.length ) {
		groups.push( { key: 'taxonomies', label: __( 'Categories & tags', 'scanvexa-seo' ), icon: 'category', tabs: taxonomies } );
	}
	groups.push( {
		key: 'advanced',
		label: __( 'Advanced', 'scanvexa-seo' ),
		icon: 'admin-settings',
		tabs: [
			page( 'llms', __( 'llms.txt', 'scanvexa-seo' ), __( 'Publish an llms.txt index so AI assistants can find your best content.', 'scanvexa-seo' ) ),
			page( 'sitemap', __( 'XML sitemap', 'scanvexa-seo' ), __( 'The XML sitemap search engines use to discover your pages.', 'scanvexa-seo' ) ),
			page( 'crawl-optimization', __( 'Crawl optimization', 'scanvexa-seo' ), __( 'Remove unwanted items from your site to help search engines crawl it efficiently.', 'scanvexa-seo' ) ),
			page( 'breadcrumbs', __( 'Breadcrumbs', 'scanvexa-seo' ), __( 'Defaults for the breadcrumb shortcode. Attributes on the shortcode override these.', 'scanvexa-seo' ) ),
			page( 'author-archives', __( 'Author archives', 'scanvexa-seo' ), __( 'Choose how author archives appear in search results.', 'scanvexa-seo' ) ),
			page( 'date-archives', __( 'Date archives', 'scanvexa-seo' ), __( 'Choose how date archives appear in search results.', 'scanvexa-seo' ) ),
			page( 'format-archives', __( 'Format archives', 'scanvexa-seo' ), __( 'Choose how post format archives appear.', 'scanvexa-seo' ) ),
			page( 'special-pages', __( 'Special pages', 'scanvexa-seo' ), __( 'Choose how internal search, post type archive and 404 pages appear.', 'scanvexa-seo' ) ),
			page( 'media-pages', __( 'Media pages', 'scanvexa-seo' ), __( 'Choose what happens with attachment pages.', 'scanvexa-seo' ) ),
			page( 'rss', __( 'RSS', 'scanvexa-seo' ), __( 'Add content to your RSS feed.', 'scanvexa-seo' ) ),
		],
	} );

	// Everything else the plugin offers (AI, Google, tools, modules...) in one more group.
	const used = new Set( [ ...HIDDEN, ...groups.flatMap( ( g ) => g.tabs.map( ( t ) => t.key ) ) ] );
	const rest = phpGroups
		.flatMap( ( g ) => g.tabs )
		.filter( ( t ) => ! used.has( t.key ) )
		.map( ( t ) => ( t.key === 'ai' ? { ...t, label: __( 'AI & MCP', 'scanvexa-seo' ), desc: __( 'Your AI provider keys, usage limits, and the MCP connection that lets Claude Code fix SEO issues.', 'scanvexa-seo' ) } : t ) );
	if ( rest.length ) {
		groups.push( { key: 'more', label: __( 'Scanvexa tools', 'scanvexa-seo' ), icon: 'superhero', tabs: rest } );
	}
	return groups;
}

export default function SettingsScreen( { config } ) {
	const params = useParams();
	const meta = useFetch( 'settings-meta/titles' );
	const [ query, setQuery ] = useState( '' );
	// Groups opened or closed by hand; the others follow the current page (only its group is open).
	const [ toggled, setToggled ] = useState( {} );
	const [ googleOn, setGoogleOn ] = useState( null );
	const toast = useToast();
	const heading = useRef( null );
	const shown = useRef( null );
	const [ navOpen, setNavOpen ] = useState( false );

	const tasks = useFetch( 'tasks' );
	const taskCount = useMemo( () => {
		const list = tasks.data?.tasks;
		return Array.isArray( list ) ? { done: list.filter( ( t ) => t.done ).length, total: list.length } : null;
	}, [ tasks.data ] );

	const groups = useMemo( () => buildGroups( config.settings || [], meta.data, taskCount ), [ config.settings, meta.data, taskCount ] );
	const all = useMemo( () => groups.flatMap( ( group ) => group.tabs.map( ( tab ) => ( { ...tab, group: group.label, groupKey: group.key } ) ) ), [ groups ] );
	const wanted = MOVED[ params.tab ] || params.tab;
	const current = all.find( ( tab ) => tab.key === wanted ) || all.find( ( tab ) => tab.key === 'general' ) || all[ 0 ];
	const cards = CARD_PAGES.includes( current?.key ) || /^(post-type|taxonomy):/.test( current?.key || '' );
	// Scanvexa tools pages: one sheet, sections stacked with dividers (see yoast.css "sheet").
	const sheet = ! cards && current?.groupKey === 'more';
	const [ fileKey, arg ] = ( current?.key || '' ).split( ':' );
	const Tab = useMemo( () => ( current ? loadTab( fileKey ) : null ), [ fileKey ] ); // eslint-disable-line react-hooks/exhaustive-deps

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
			toast.success( text || { saved: __( 'Settings saved.', 'scanvexa-seo' ), deleted: __( 'API key removed.', 'scanvexa-seo' ), connected: __( 'Google connected.', 'scanvexa-seo' ), disconnected: __( 'Google disconnected.', 'scanvexa-seo' ) }[ status ] );
		}
		navigate( { status: null, message: null }, { replace: true } );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ params.status ] );

	useEffect( () => {
		api.get( 'status' )
			.then( ( status ) => setGoogleOn( !! status.google ) )
			.catch( () => setGoogleOn( null ) );
	}, [] );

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
	const settled = waiting ? null : current?.key;

	useEffect( () => {
		if ( ! settled ) {
			return;
		}
		const previous = shown.current;
		shown.current = settled;
		setNavOpen( false );
		// A new page opens its own group and folds the others again.
		setToggled( {} );
		if ( previous === null || previous === settled ) {
			return;
		}
		heading.current?.focus();
		window.scrollTo( { top: 0 } );
		// Settings saved on the previous page may have ticked a task off.
		tasks.reload();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ settled ] );

	const q = query.trim().toLowerCase();
	const visible = groups
		.map( ( group ) => ( { ...group, tabs: group.tabs.filter( ( tab ) => ! q || `${ tab.label } ${ group.label } ${ tab.desc }`.toLowerCase().includes( q ) ) } ) )
		.filter( ( group ) => group.tabs.length );
	const count = visible.reduce( ( n, group ) => n + group.tabs.length, 0 );

	const onKeyDown = ( event ) => {
		if ( event.key === 'Escape' ) {
			setQuery( '' );
		} else if ( event.key === 'Enter' && q && count ) {
			event.preventDefault();
			navigate( { tab: visible[ 0 ].tabs[ 0 ].key } );
			setQuery( '' );
		}
	};

	useEffect( () => {
		const shortcut = ( event ) => {
			if ( ( event.ctrlKey || event.metaKey ) && event.key.toLowerCase() === 'k' ) {
				event.preventDefault();
				setNavOpen( true );
				window.requestAnimationFrame( () => document.getElementById( 'scvx-settings-search' )?.focus() );
			}
		};
		window.addEventListener( 'keydown', shortcut );
		return () => window.removeEventListener( 'keydown', shortcut );
	}, [] );

	if ( ! current || waiting ) {
		return <Loading />;
	}

	return (
		<div className="scvx-yo">
			<nav className={ `scvx-yo-nav${ navOpen ? ' is-open' : '' }` } aria-label={ __( 'Settings sections', 'scanvexa-seo' ) }>
				<button type="button" className="scvx-yo-navtoggle" aria-expanded={ navOpen } aria-controls="scvx-yo-navlist" onClick={ () => setNavOpen( ( open ) => ! open ) }>
					<DashIcon name="settings" size={ 18 } />
					<span className="scvx-yo-navtoggle__text">
						<span className="scvx-yo-navtoggle__group">{ current.group }</span>
						<span className="scvx-yo-navtoggle__page">{ current.label }</span>
					</span>
					<span className="scvx-yo-navtoggle__hint">{ navOpen ? __( 'Close', 'scanvexa-seo' ) : __( 'All sections', 'scanvexa-seo' ) }</span>
					<ChevronIcon size={ 16 } className="scvx-yo-navtoggle__chev" />
				</button>
				<div id="scvx-yo-navlist" className="scvx-yo-nav__list">
				<div className="scvx-yo-search" role="search">
					<SearchIcon size={ 16 } />
					<label className="screen-reader-text" htmlFor="scvx-settings-search">{ __( 'Quick search', 'scanvexa-seo' ) }</label>
					<input type="search" id="scvx-settings-search" placeholder={ __( 'Quick search...', 'scanvexa-seo' ) } autoComplete="off" value={ query } onChange={ ( event ) => setQuery( event.target.value ) } onKeyDown={ onKeyDown } />
					{ q ? (
						<button type="button" className="scvx-yo-search__clear" onClick={ () => setQuery( '' ) } aria-label={ __( 'Clear search', 'scanvexa-seo' ) }><CloseIcon size={ 14 } /></button>
					) : (
						<kbd>Ctrl K</kbd>
					) }
				</div>
				<p className="screen-reader-text" role="status" aria-live="polite">
					{ q ? sprintf( /* translators: %d: number of matching settings pages */ _n( '%d page found', '%d pages found', count, 'scanvexa-seo' ), count ) : '' }
				</p>
				{ visible.map( ( group ) => {
					const expanded = toggled[ group.key ] ?? group.key === current.groupKey;
					const open = q || expanded;
					return (
						<div key={ group.key } className="scvx-yo-group">
							<button type="button" className="scvx-yo-group__head" aria-expanded={ !! open } onClick={ () => setToggled( ( t ) => ( { ...t, [ group.key ]: ! expanded } ) ) }>
								<DashIcon name={ group.icon } size={ 20 } />
								<span>{ group.label }</span>
								{ ! open && (
									<span className="scvx-yo-group__count">
										{ group.tabs.length }
										<span className="screen-reader-text">{ sprintf( /* translators: %d: number of settings pages in this group */ _n( '%d page', '%d pages', group.tabs.length, 'scanvexa-seo' ), group.tabs.length ) }</span>
									</span>
								) }
								<ChevronIcon size={ 16 } className="scvx-yo-group__chev" />
							</button>
							{ open && (
								<ul className="scvx-yo-group__list">
									{ group.tabs.map( ( tab ) => (
										<li key={ tab.key }>
											<Link params={ { tab: tab.key } } className={ `scvx-yo-link ${ current.key === tab.key ? 'is-active' : '' }` } aria-current={ current.key === tab.key ? 'page' : undefined }>
												{ tab.label }
												{ tab.key === 'google' && googleOn !== null && <span className={ `scvx-st-dot ${ googleOn ? 'is-on' : '' }` } /> }
											</Link>
										</li>
									) ) }
								</ul>
							) }
						</div>
					);
				} ) }
				{ q && ! count && <p className="scvx-yo-empty">{ __( 'No match. Try a different word.', 'scanvexa-seo' ) }</p> }
				{ ! q && config.setupRestartUrl && (
					<a className="scvx-yo-wizard" href={ config.setupRestartUrl }>
						<DashIcon name="wand" size={ 18 } />
						{ __( 'Run the setup wizard again', 'scanvexa-seo' ) }
					</a>
				) }
				</div>
			</nav>

			<main className={ `scvx-yo-card${ cards ? ' scvx-yo-card--cards' : '' }${ sheet ? ' scvx-yo-card--sheet' : '' }` }>
				{ cards ? (
					<header className="scvx-yo-card__head scvx-yo-pagehead">
						<span className="scvx-yo-pagehead__icon" aria-hidden="true"><DashIcon name={ groups.find( ( g ) => g.key === current.groupKey )?.icon || 'settings' } size={ 20 } /></span>
						<div className="scvx-yo-pagehead__text">
							<p className="scvx-yo-pagehead__crumb">{ current.group }</p>
							<h1 ref={ heading } tabIndex={ -1 }>{ current.label }</h1>
							{ current.desc && <p>{ current.desc }</p> }
						</div>
						{ current.key === 'tasks' && taskCount && (
							<span className="scvx-yo-pagehead__pill">
								{ sprintf( /* translators: 1: tasks done, 2: total tasks */ __( '%1$d of %2$d completed', 'scanvexa-seo' ), taskCount.done, taskCount.total ) }
							</span>
						) }
					</header>
				) : (
					<header className="scvx-yo-card__head">
						<h1 ref={ heading } tabIndex={ -1 }>{ current.label }</h1>
						{ current.desc && <p>{ current.desc }</p> }
					</header>
				) }
				<div className="scvx-settings-body scvx-st-body scvx-yo-card__body">
					<Suspense fallback={ <Loading /> }>
						<Tab key={ current.key } config={ config } tab={ fileKey } arg={ arg } meta={ meta.data } />
					</Suspense>
				</div>
			</main>
		</div>
	);
}
