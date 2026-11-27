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
import { CloseIcon, DashIcon, SearchIcon } from '../../components/icons';
import { Button, Loading, Notice } from '../../components/ui';
import './style.css';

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

const matches = ( tab, group, query ) =>
	`${ tab.label } ${ tab.desc } ${ group }`.toLowerCase().includes( query );

export default function SettingsScreen( { config } ) {
	const groups = config.settings || [];
	const params = useParams();
	const [ query, setQuery ] = useState( '' );
	const [ googleOn, setGoogleOn ] = useState( null );
	const toast = useToast();
	const heading = useRef( null );
	const first = useRef( true );

	const all = useMemo( () => groups.flatMap( ( group ) => group.tabs.map( ( tab ) => ( { ...tab, group: group.label } ) ) ), [ groups ] );
	const current = all.find( ( tab ) => tab.key === params.tab ) || all.find( ( tab ) => tab.key === 'general' ) || all[ 0 ];
	const Tab = useMemo( () => ( current ? loadTab( current.key ) : null ), [ current?.key ] ); // eslint-disable-line react-hooks/exhaustive-deps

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

	// Move focus to the new tab's heading after navigating (not on first load).
	useEffect( () => {
		if ( first.current ) {
			first.current = false;
			return;
		}
		heading.current?.focus();
	}, [ current?.key ] );

	const q = query.trim().toLowerCase();
	const visible = groups
		.map( ( group ) => ( { ...group, tabs: group.tabs.filter( ( tab ) => ! q || matches( tab, group.label, q ) ) } ) )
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

	if ( ! current ) {
		return <Notice status="error">{ __( 'No settings are available.', 'scanvexa-seo' ) }</Notice>;
	}

	return (
		<div className="scvx-st-layout">
			<nav className="scvx-st-nav" aria-label={ __( 'Settings sections', 'scanvexa-seo' ) }>
				<div className="scvx-st-search" role="search">
					<label className="screen-reader-text" htmlFor="scvx-settings-search">{ __( 'Search settings sections', 'scanvexa-seo' ) }</label>
					<SearchIcon size={ 16 } />
					<input
						type="search"
						id="scvx-settings-search"
						className="scvx-st-search__input"
						placeholder={ __( 'Search settings', 'scanvexa-seo' ) }
						autoComplete="off"
						value={ query }
						onChange={ ( event ) => setQuery( event.target.value ) }
						onKeyDown={ onKeyDown }
					/>
					{ q && (
						<button type="button" className="scvx-st-search__clear" onClick={ () => setQuery( '' ) } aria-label={ __( 'Clear search', 'scanvexa-seo' ) }>
							<CloseIcon size={ 14 } />
						</button>
					) }
				</div>
				<p className="screen-reader-text" role="status" aria-live="polite">
					{ q
						? sprintf( /* translators: %d: number of matching settings sections */ _n( '%d section found', '%d sections found', count, 'scanvexa-seo' ), count )
						: '' }
				</p>
				<div className="scvx-st-nav__list">
					{ visible.map( ( group ) => (
						<div key={ group.label } className="scvx-st-nav__section">
							<p className="scvx-st-nav__group">{ group.label }</p>
							{ group.tabs.map( ( tab ) => (
								<Link
									key={ tab.key }
									params={ { tab: tab.key } }
									className={ `scvx-st-nav__link ${ current.key === tab.key ? 'is-active' : '' }` }
									aria-current={ current.key === tab.key ? 'page' : undefined }
								>
									<DashIcon name={ tab.icon || 'admin-generic' } size={ 18 } />
									<span className="scvx-st-nav__label">{ tab.label }</span>
									{ tab.key === 'google' && googleOn !== null && (
										<span className={ `scvx-st-dot ${ googleOn ? 'is-on' : '' }` }>
											<span className="screen-reader-text">{ googleOn ? __( '(connected)', 'scanvexa-seo' ) : __( '(not connected)', 'scanvexa-seo' ) }</span>
										</span>
									) }
								</Link>
							) ) }
						</div>
					) ) }
				</div>
				{ q && ! count && (
					<div className="scvx-st-nav__empty">
						<SearchIcon size={ 22 } />
						<p className="scvx-st-nav__empty-title">{ __( 'No match', 'scanvexa-seo' ) }</p>
						<p className="scvx-st-nav__empty-text">{ __( 'Try a different word, such as "sitemap" or "AI".', 'scanvexa-seo' ) }</p>
						<Button onClick={ () => setQuery( '' ) }>{ __( 'Clear search', 'scanvexa-seo' ) }</Button>
					</div>
				) }
			</nav>

			<div className="scvx-st-content">
				<header className="scvx-st-head">
					<span className="scvx-st-head__tile" aria-hidden="true">
						<DashIcon name={ current.icon || 'admin-generic' } size={ 22 } />
					</span>
					<div className="scvx-st-head__text">
						<h2 ref={ heading } tabIndex={ -1 } className="scvx-st-head__title">{ current.label }</h2>
						{ current.desc && <p className="scvx-st-head__desc">{ current.desc }</p> }
					</div>
				</header>
				<div className="scvx-settings-body scvx-st-body">
					<Suspense fallback={ <Loading /> }>
						<Tab key={ current.key } config={ config } tab={ current.key } />
					</Suspense>
				</div>
			</div>
		</div>
	);
}
