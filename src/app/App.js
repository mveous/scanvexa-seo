/**
 * Main app layout: top bar plus the screen chosen by PHP (config.screen).
 * Screens are loaded only when opened, keeping this main bundle small.
 */
import {
	Component,
	lazy,
	Suspense,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { ToastProvider } from '../components/toasts';
import { BrandMark, ChevronIcon, DashIcon } from '../components/icons';
import { Loading, Notice } from '../components/ui';
import { loadRegistered } from './registry';
import { adminUrl, useParams } from './router';

/**
 * Every folder in src/screens/ with an index.js is built as its own file
 * (build/screen-<folder>.js). Add a screen by adding a folder; nothing here changes.
 * Add-on screens (config.external) come from their own script instead.
 */
const loadScreen = ( id, external ) =>
	lazy( () =>
		external ? loadRegistered( id ) : import(
			/* webpackChunkName: "screen-[request]", webpackExclude: /[\\/]tabs[\\/]|\.css$/ */ `../screens/${ id }`
		)
	);

class ErrorBoundary extends Component {
	state = { failed: false };

	static getDerivedStateFromError() {
		return { failed: true };
	}

	render() {
		if ( this.state.failed ) {
			if ( this.props.settingsFallback ) {
				return (
					<Notice status="error">
						{ __( 'The setup wizard could not load.', 'scanvexa-seo' ) }{ ' ' }
						<a href={ this.props.settingsFallback }>{ __( 'Open Settings', 'scanvexa-seo' ) }</a>
					</Notice>
				);
			}
			const classic = new URL( window.location.href );
			classic.searchParams.set( 'classic', '1' );
			return (
				<Notice status="error">
					{ __( 'This screen could not be displayed.', 'scanvexa-seo' ) }{ ' ' }
					<a href={ classic.toString() }>
						{ __( 'Open the basic version', 'scanvexa-seo' ) }
					</a>
				</Notice>
			);
		}
		return this.props.children;
	}
}

/** Does this nav link point at the page the user is on (page + its tab/view)? */
function isActiveLink( item, current ) {
	if ( ! item.page || item.page !== current.page ) {
		return false;
	}
	if ( item.match === 'page' ) {
		return true;
	}
	const params = item.params || {};
	const keys = Object.keys( params );
	if ( keys.length === 0 ) {
		// A plain link is active unless the URL selects a different tab/view of the same page.
		return item.exact ? ! current.view : ! current.tab && ! current.view;
	}
	return keys.every( ( key ) => ( current[ key ] || '' ) === params[ key ] );
}

/** Icon for a nav entry: explicit `icon` (Dashicon or our name), else guessed from the page/tab. */
function navIcon( item ) {
	if ( item.icon ) {
		return item.icon;
	}
	const page = item.page || '';
	const params = item.params || {};
	if ( page.includes( 'setup' ) ) {
		return 'wand';
	}
	if ( page.includes( 'settings' ) ) {
		return TAB_ICONS[ params.tab ] || 'settings';
	}
	return params.view === 'issues' ? 'audit' : 'dashboard';
}

const TAB_ICONS = {
	general: 'settings',
	ai: 'sparkles',
	sitemap: 'globe',
	google: 'chart',
	social: 'share',
	schema: 'code',
	breadcrumbs: 'list',
	llms: 'bolt',
	advanced: 'settings',
	content: 'edit',
	webmaster: 'shield',
	titles: 'edit',
	abilities: 'key',
	compatibility: 'plug',
	extras: 'plug',
};

function NavGroup( { group, index, current, open, onToggle, onClose } ) {
	const children = group.children.filter( ( child ) => ! child.heading );
	const active = children.some( ( child ) => isActiveLink( child, current ) );
	const id = `scvx-nav-group-${ index }`;

	return (
		<div className={ `scvx-nav-group ${ open ? 'is-open' : '' }` }>
			<button
				type="button"
				className={ `scvx-topbar__link scvx-nav-group__button ${
					active ? 'is-active' : ''
				}` }
				aria-expanded={ open }
				aria-controls={ open ? id : undefined }
				onClick={ onToggle }
			>
				<DashIcon
					name={
						group.icon ||
						( group.children.some( ( c ) => c.page && c.page.includes( 'settings' ) )
							? 'settings'
							: 'dashboard' )
					}
					size={ 18 }
				/>
				{ group.label }
				{ group.badge && (
					<span className="scvx-badge scvx-badge--pro scvx-badge--sm">
						{ group.badge }
					</span>
				) }
				<ChevronIcon size={ 16 } className="scvx-nav-group__chevron" />
			</button>
			{ open && (
				<ul
					id={ id }
					className={ `scvx-nav-menu ${ group.wide ? 'scvx-nav-menu--wide' : '' }` }
				>
					{ group.children.map( ( child, index ) =>
						child.heading ? (
							<li
								key={ `h${ index }` }
								className="scvx-nav-menu__heading"
								role="presentation"
							>
								{ child.heading }
							</li>
						) : (
							<li key={ `${ child.page || child.label }-${ index }` }>
								<a
									href={ child.url || adminUrl( child.page, child.params || {} ) }
									target={ child.url ? '_blank' : undefined }
									rel={ child.url ? 'noopener noreferrer' : undefined }
									className={
										! child.url && isActiveLink( child, current ) ? 'is-active' : undefined
									}
									aria-current={
										! child.url && isActiveLink( child, current ) ? 'page' : undefined
									}
									onClick={ onClose }
								>
									<DashIcon name={ navIcon( child ) } size={ 18 } />
									<span>{ child.label }</span>
									{ child.badge && (
										<span className="scvx-badge scvx-badge--pro scvx-badge--sm">
											{ child.badge }
										</span>
									) }
								</a>
							</li>
						)
					) }
				</ul>
			) }
		</div>
	);
}

function TopBar( { config } ) {
	const [ openKey, setOpenKey ] = useState( null );
	const ref = useRef( null );
	const params = useParams();

	// Close the open menu on Escape (and return focus to its button) or when clicking elsewhere.
	useEffect( () => {
		const onKey = ( event ) => {
			if ( event.key === 'Escape' ) {
				setOpenKey( ( key ) => {
					if ( key !== null && ref.current ) {
						const button = ref.current.querySelector( '.is-open > button' );
						if ( button ) {
							button.focus();
						}
					}
					return null;
				} );
			}
		};
		const onClick = ( event ) => {
			if ( ref.current && ! ref.current.contains( event.target ) ) {
				setOpenKey( null );
			}
		};
		document.addEventListener( 'keydown', onKey );
		document.addEventListener( 'click', onClick );
		return () => {
			document.removeEventListener( 'keydown', onKey );
			document.removeEventListener( 'click', onClick );
		};
	}, [] );

	const home = config.pages?.dashboard || 'scanvexa-seo';

	return (
		<header className="scvx-topbar">
			<a className="scvx-topbar__brand" href={ adminUrl( home ) }>
				<BrandMark size={ 32 } />
				<span className="scvx-topbar__title">
					Scanvexa <strong>SEO</strong>
				</span>
			</a>
			<nav className="scvx-topbar__nav" aria-label="Scanvexa SEO" ref={ ref }>
				{ ( config.nav || [] ).map( ( item, index ) =>
					item.children ? (
						<NavGroup
							key={ item.label }
							group={ item }
							index={ index }
							current={ params }
							open={ openKey === index }
							onToggle={ () => setOpenKey( openKey === index ? null : index ) }
							onClose={ () => setOpenKey( null ) }
						/>
					) : (
						<a
							key={ item.label }
							href={ adminUrl( item.page, item.params || {} ) }
							className={ `scvx-topbar__link ${
								isActiveLink( item, params ) ? 'is-active' : ''
							}` }
							aria-current={ isActiveLink( item, params ) ? 'page' : undefined }
						>
							<DashIcon name={ navIcon( item ) } size={ 18 } />
							{ item.label }
							{ item.badge && (
								<span className="scvx-badge scvx-badge--pro scvx-badge--sm">
									{ item.badge }
								</span>
							) }
						</a>
					)
				) }
			</nav>
		</header>
	);
}

function SetupNotice( { notice } ) {
	return (
		<aside className="scvx-setup-notice" aria-label={ notice.title }>
			<div className="scvx-setup-notice__copy">
				<strong>{ notice.title }</strong>
				<p>{ notice.description }</p>
			</div>
			<div className="scvx-setup-notice__actions">
				<a className="scvx-button scvx-button--primary" href={ notice.setupUrl }>{ notice.setupLabel }</a>
				<a className="scvx-setup-notice__dismiss" href={ notice.dismissUrl }>{ notice.dismissLabel }</a>
			</div>
		</aside>
	);
}

export default function App( { config } ) {
	const isSetup = config.screen === 'setup';
	const settingsFallback = isSetup
		? adminUrl( config.pages?.settings || 'scanvexa-seo-settings', { classic: 1 } )
		: undefined;
	const Screen = useMemo(
		() => loadScreen( config.screen, config.external ),
		[ config.screen, config.external ]
	);

	return (
		<ToastProvider>
			<div className="scvx-wrap">
				{ ! isSetup && <TopBar config={ config } /> }
				{ ! isSetup && config.setupNotice && <SetupNotice notice={ config.setupNotice } /> }
				<div className="scvx-page">
					<ErrorBoundary settingsFallback={ settingsFallback }>
						<Suspense fallback={ <Loading /> }>
							<Screen config={ config } />
						</Suspense>
					</ErrorBoundary>
				</div>
			</div>
		</ToastProvider>
	);
}
