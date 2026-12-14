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
import './style.css';
import './yoast.css';

const loadTab = ( key ) =>
	lazy( () =>
		import( /* webpackChunkName: "settings-tab-[request]" */ `./tabs/${ key }` ).catch( () => ( {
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

/** Navigation in the same order and grouping as Yoast SEO's settings. */
function buildGroups( phpGroups, meta ) {
	const page = ( key, label, desc ) => ( { key, label, desc } );
	const postTypes = ( meta?.post_types || [] ).filter( ( t ) => t.nav !== false ).map( ( t ) => page( `post-type:${ t.name }`, t.label, sprintf( /* translators: %s: content type */ __( 'Search appearance, schema and extra settings for %s.', 'scanvexa-seo' ), t.label.toLowerCase() ) ) );
	const taxonomies = ( meta?.taxonomies || [] ).filter( ( t ) => t.nav !== false ).map( ( t ) => page( `taxonomy:${ t.name }`, t.label, sprintf( /* translators: %s: taxonomy */ __( 'Search appearance for %s archives.', 'scanvexa-seo' ), t.label.toLowerCase() ) ) );

	const groups = [
		{
			key: 'general',
			label: __( 'General', 'scanvexa-seo' ),
			icon: 'desktop',
			tabs: [
				page( 'tasks', __( 'Task list', 'scanvexa-seo' ), __( 'Setup steps that are still open on your site.', 'scanvexa-seo' ) ),
				page( 'features', __( 'Site features', 'scanvexa-seo' ), __( 'Tell us which features you want to use.', 'scanvexa-seo' ) ),
				page( 'site-basics', __( 'Site basics', 'scanvexa-seo' ), __( 'Configure the basics for your website.', 'scanvexa-seo' ) ),
				page( 'site-representation', __( 'Site representation', 'scanvexa-seo' ), __( 'Tell search engines what your site represents and where else you are on the web.', 'scanvexa-seo' ) ),
				page( 'site-connections', __( 'Site connections', 'scanvexa-seo' ), __( 'Verify your site with webmaster tools.', 'scanvexa-seo' ) ),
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
	const [ closed, setClosed ] = useState( {} );
	const [ googleOn, setGoogleOn ] = useState( null );
	const toast = useToast();
	const heading = useRef( null );
	const first = useRef( true );

	const groups = useMemo( () => buildGroups( config.settings || [], meta.data ), [ config.settings, meta.data ] );
	const all = useMemo( () => groups.flatMap( ( group ) => group.tabs.map( ( tab ) => ( { ...tab, group: group.label } ) ) ), [ groups ] );
	const wanted = MOVED[ params.tab ] || params.tab;
	const current = all.find( ( tab ) => tab.key === wanted ) || all.find( ( tab ) => tab.key === 'features' ) || all[ 0 ];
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

	useEffect( () => {
		if ( first.current ) {
			first.current = false;
			return;
		}
		heading.current?.focus();
		window.scrollTo( { top: 0 } );
	}, [ current?.key ] );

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
				document.getElementById( 'scvx-settings-search' )?.focus();
			}
		};
		window.addEventListener( 'keydown', shortcut );
		return () => window.removeEventListener( 'keydown', shortcut );
	}, [] );

	if ( ! current || ( meta.loading && ( params.tab || '' ).includes( ':' ) ) ) {
		return <Loading />;
	}

	return (
		<div className="scvx-yo">
			<nav className="scvx-yo-nav" aria-label={ __( 'Settings sections', 'scanvexa-seo' ) }>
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
					const open = q || ! closed[ group.key ];
					return (
						<div key={ group.key } className="scvx-yo-group">
							<button type="button" className="scvx-yo-group__head" aria-expanded={ !! open } onClick={ () => setClosed( ( c ) => ( { ...c, [ group.key ]: ! c[ group.key ] } ) ) }>
								<DashIcon name={ group.icon } size={ 20 } />
								<span>{ group.label }</span>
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
			</nav>

			<main className="scvx-yo-card">
				<header className="scvx-yo-card__head">
					<h1 ref={ heading } tabIndex={ -1 }>{ current.label }</h1>
					{ current.desc && <p>{ current.desc }</p> }
				</header>
				<div className="scvx-settings-body scvx-st-body scvx-yo-card__body">
					<Suspense fallback={ <Loading /> }>
						<Tab key={ current.key } config={ config } tab={ fileKey } arg={ arg } meta={ meta.data } />
					</Suspense>
				</div>
			</main>
		</div>
	);
}
