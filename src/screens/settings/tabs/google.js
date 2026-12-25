/**
 * Google tab: connection status, enable switch, Search Console / GA4 property
 * pickers, PageSpeed test and the cached data. OAuth start stays a normal link
 * (it leaves the site); everything else is REST. Secrets are write-only.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../../api';
import { useToast } from '../../../components/toasts';
import {
	Badge,
	Button,
	Card,
	ConfirmButton,
	DataTable,
	ErrorBox,
	Loading,
	Notice,
	SelectField,
	TextField,
	Toggle,
} from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Hint } from '../parts';
import { Advanced, ToggleRow } from '../tabkit';
import { Grid, Panel } from '../yoast/panel';
import { Link } from '../../../app/router';
import { SignInOrSetup, useGoogleStart } from '../../google/GoogleSignInButton';

const pct = ( n, d = 1 ) => `${ Number( ( n || 0 ) * 100 ).toFixed( d ) }%`;
const num = ( n ) => Number( n || 0 ).toLocaleString();

function Rows( { title, rows, dimension } ) {
	if ( ! rows || ! rows.length ) {
		return null;
	}
	const labels = {
		query: __( 'Query', 'scanvexa-seo' ),
		page: __( 'Page', 'scanvexa-seo' ),
		device: __( 'Device', 'scanvexa-seo' ),
		country: __( 'Country', 'scanvexa-seo' ),
		date: __( 'Date', 'scanvexa-seo' ),
	};
	const label = labels[ dimension ] || dimension;
	return (
		<>
			<p>
				<strong>{ title }</strong>
			</p>
			<DataTable
				rowKey="_k"
				rows={ rows.map( ( row, i ) => ( { ...row, _k: i } ) ) }
				columns={ [
					{ key: dimension, label },
					{
						key: 'clicks',
						label: __( 'Clicks', 'scanvexa-seo' ),
						render: ( r ) => num( r.clicks ),
					},
					{
						key: 'impressions',
						label: __( 'Impressions', 'scanvexa-seo' ),
						render: ( r ) => num( r.impressions ),
					},
					{
						key: 'ctr',
						label: __( 'CTR', 'scanvexa-seo' ),
						render: ( r ) => pct( r.ctr ),
					},
					{
						key: 'position',
						label: __( 'Position', 'scanvexa-seo' ),
						render: ( r ) => Number( r.position ).toFixed( 1 ),
					},
				] }
			/>
		</>
	);
}

function GaRows( { title, rows, field = 'path', label = __( 'Page', 'scanvexa-seo' ) } ) {
	if ( ! rows || ! rows.length ) {
		return null;
	}
	return (
		<>
			<p>
				<strong>{ title }</strong>
			</p>
			<DataTable
				rowKey="_k"
				rows={ rows.map( ( row, i ) => ( { ...row, _k: i } ) ) }
				columns={ [
					{ key: field, label },
					...( rows[ 0 ] && rows[ 0 ].users !== undefined
						? [
								{
									key: 'users',
									label: __( 'Users', 'scanvexa-seo' ),
									render: ( r ) => num( r.users ),
								},
						  ]
						: [] ),
					{
						key: 'views',
						label: __( 'Views', 'scanvexa-seo' ),
						render: ( r ) => num( r.views ),
					},
					{
						key: 'sessions',
						label: __( 'Sessions', 'scanvexa-seo' ),
						render: ( r ) => num( r.sessions ),
					},
					{
						key: 'engagement_rate',
						label: __( 'Engagement rate', 'scanvexa-seo' ),
						render: ( r ) => pct( r.engagement_rate ),
					},
				] }
			/>
		</>
	);
}

function PageSpeed( { result } ) {
	const dash = ( v, f = ( x ) => x ) => ( v === null || v === undefined ? '—' : f( v ) );
	return (
		<div>
			<p>
				<strong>{ dash( result.score ) }</strong>{ ' ' }
				{ __( 'performance score (lab data, 0–100)', 'scanvexa-seo' ) }
				{ ' — ' }
				{ result.strategy }
				{ ' · ' }
				{ result.url }
			</p>
			<ul>
				<li>
					{ __( 'Lab LCP (ms):', 'scanvexa-seo' ) }{ ' ' }
					{ dash( result.lab.lcp_ms, Math.round ) }
					{ ', ' }
					{ __( 'CLS:', 'scanvexa-seo' ) }{ ' ' }
					{ dash( result.lab.cls, ( x ) => Number( x ).toFixed( 3 ) ) }
					{ ', ' }
					{ __( 'TBT (ms):', 'scanvexa-seo' ) } { dash( result.lab.tbt_ms, Math.round ) }
				</li>
				{ [
					[ 'lcp_ms', 'LCP (ms)' ],
					[ 'inp_ms', 'INP (ms)' ],
					[ 'cls', 'CLS' ],
				].map( ( [ key, label ] ) => {
					const f = result.field[ key ];
					return (
						<li key={ key }>
							{ sprintf(
								/* translators: %s: metric */ __( 'Real-user %s:', 'scanvexa-seo' ),
								label
							) }{ ' ' }
							{ f
								? `${ f.value }${ f.rating ? ` (${ f.rating })` : '' }`
								: __( 'not enough Chrome data for this URL', 'scanvexa-seo' ) }
						</li>
					);
				} ) }
			</ul>
			<p className="scvx-field__help">
				{ __(
					'Lab data is one simulated load; real-user data (Chrome UX Report) exists only for URLs with enough traffic.',
					'scanvexa-seo'
				) }
			</p>
		</div>
	);
}

function Credentials( { g, onChange } ) {
	const toast = useToast();
	const [ clientId, setClientId ] = useState( g.client_id );
	const [ secret, setSecret ] = useState( '' );
	const [ apiKey, setApiKey ] = useState( '' );
	const [ clearKey, setClearKey ] = useState( false );
	const [ busy, setBusy ] = useState( false );

	const submit = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		try {
			onChange(
				await api.post( 'google/credentials', {
					client_id: clientId,
					client_secret: secret,
					api_key: apiKey,
					clear_api_key: clearKey,
				} )
			);
			setSecret( '' );
			setApiKey( '' );
			setClearKey( false );
			toast.success( __( 'Credentials saved.', 'scanvexa-seo' ) );
		} catch ( error ) {
			toast.error( error.message );
		} finally {
			setBusy( false );
		}
	};

	return (
		<>
			<ol className="scvx-field__help">
				<li>
					{ __(
						'In Google Cloud Console create a project and enable the APIs you want (direct links):',
						'scanvexa-seo'
					) }{ ' ' }
					{ g.console_links.map( ( link ) => (
						<a
							key={ link.url }
							href={ link.url }
							target="_blank"
							rel="noopener noreferrer"
							className="scvx-chip"
						>
							{ link.label } ↗
						</a>
					) ) }
				</li>
				<li>
					{ __(
						'Create an OAuth client of type "Web application" and add this redirect URI:',
						'scanvexa-seo'
					) }{ ' ' }
					<code>{ g.redirect_uri }</code>
				</li>
				<li>
					{ __(
						'Paste the client ID and secret below, save, then press Connect. Scopes requested: Search Console read-only and Analytics read-only.',
						'scanvexa-seo'
					) }
				</li>
			</ol>
			<form className="scvx-form" onSubmit={ submit }>
				<div className="scvx-field">
					<TextField
						label={ __( 'OAuth client ID', 'scanvexa-seo' ) }
						autoComplete="off"
						value={ clientId }
						onChange={ setClientId }
					/>
				</div>
				<div className="scvx-field">
					<TextField
						type="password"
						autoComplete="new-password"
						label={ __( 'OAuth client secret', 'scanvexa-seo' ) }
						help={
							g.has_secret
								? __(
										'A secret is saved (stored encrypted). Leave blank to keep it.',
										'scanvexa-seo'
								  )
								: __( 'Stored encrypted.', 'scanvexa-seo' )
						}
						placeholder={ g.has_secret ? '••••••••' : '' }
						value={ secret }
						onChange={ setSecret }
					/>
				</div>
				<div className="scvx-field">
					<TextField
						type="password"
						autoComplete="new-password"
						label={ __( 'PageSpeed API key (optional)', 'scanvexa-seo' ) }
						placeholder={ g.has_api_key ? '••••••••' : '' }
						value={ apiKey }
						onChange={ setApiKey }
					/>
					{ g.has_api_key && (
						<Toggle
							label={ __( 'Remove the saved key', 'scanvexa-seo' ) }
							checked={ clearKey }
							onChange={ setClearKey }
						/>
					) }
				</div>
				<Button type="submit" isBusy={ busy } disabled={ busy }>
					{ __( 'Save credentials', 'scanvexa-seo' ) }
				</Button>
			</form>
		</>
	);
}

function ConnectionPanel( { g, busy, act } ) {
	const start = useGoogleStart().data;
	const refreshed =
		start && start.last_refreshed
			? new Date( start.last_refreshed * 1000 ).toLocaleString()
			: '';
	return (
		<section className="scvx-gconn" aria-label={ __( 'Google connection', 'scanvexa-seo' ) }>
			<h3 className="scvx-gconn__title">
				{ __( 'Google connection', 'scanvexa-seo' ) }
				{ g.connected ? (
					<Badge tone="ok">{ __( 'Connected', 'scanvexa-seo' ) }</Badge>
				) : (
					<Badge tone="off">{ __( 'Not connected', 'scanvexa-seo' ) }</Badge>
				) }
			</h3>
			{ g.connected ? (
				<>
					<p className="scvx-gconn__status">
						{ start ? start.status_text : __( 'Google is connected.', 'scanvexa-seo' ) }
					</p>
					{ ( refreshed || ( start && start.account_hint ) ) && (
						<p className="scvx-gconn__meta">
							{ start && start.account_hint
								? sprintf(
										/* translators: %s: Search Console property */ __(
											'Property: %s',
											'scanvexa-seo'
										),
										start.account_hint
								  )
								: '' }
							{ start && start.account_hint && refreshed ? ' · ' : '' }
							{ refreshed
								? sprintf(
										/* translators: %s: date and time */ __(
											'Last refreshed %s',
											'scanvexa-seo'
										),
										refreshed
								  )
								: '' }
						</p>
					) }
					<div className="scvx-gconn__actions">
						<Button
							isBusy={ busy === 'load-properties' }
							disabled={ !! busy }
							onClick={ () =>
								act(
									'load-properties',
									{},
									__( 'Properties loaded.', 'scanvexa-seo' )
								)
							}
						>
							{ __( 'Load my properties', 'scanvexa-seo' ) }
						</Button>
						<Button
							isBusy={ busy === 'refresh' }
							disabled={ !! busy }
							onClick={ () =>
								act( 'refresh', {}, __( 'Google data refreshed.', 'scanvexa-seo' ) )
							}
						>
							{ __( 'Refresh data now', 'scanvexa-seo' ) }
						</Button>
						<ConfirmButton
							label={ __( 'Disconnect', 'scanvexa-seo' ) }
							confirmLabel={ __( 'Yes, disconnect', 'scanvexa-seo' ) }
							busy={ busy === 'disconnect' }
							onConfirm={ () =>
								act(
									'disconnect',
									{},
									__( 'Google disconnected.', 'scanvexa-seo' )
								)
							}
						/>
					</div>
				</>
			) : (
				<SignInOrSetup start={ start } returnTo="settings-google" />
			) }
		</section>
	);
}

export default function GoogleTab() {
	const toast = useToast();
	const s = useSection( 'google' );
	const remote = useFetch( 'google' );
	const [ override, setOverride ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ psiUrl, setPsiUrl ] = useState( '' );
	const [ strategy, setStrategy ] = useState( 'mobile' );

	const g = override || remote.data;
	if ( ! g ) {
		return remote.error ? (
			<ErrorBox message={ remote.error } onRetry={ remote.reload } />
		) : (
			<Loading />
		);
	}

	const act = async ( action, body, success ) => {
		setBusy( action );
		try {
			const result = await api.post( `google/${ action }`, body );
			setOverride( result );
			if ( action === 'load-properties' && ! s.dirty ) {
				s.reload();
			}
			if ( result.notice ) {
				toast.error( result.notice );
			} else {
				toast.success( success );
			}
		} catch ( error ) {
			toast.error( error.message );
		} finally {
			setBusy( '' );
		}
	};

	const scList = g.lists.sc || [];
	const gaList = g.lists.ga4 || [];
	const sc = s.values?.sc_property || '';
	const ga = s.values?.ga4_property || '';
	const scOptions = [
		{ value: '', label: __( '— none —', 'scanvexa-seo' ) },
		...scList.map( ( p ) => ( { value: p.url, label: p.url } ) ),
	];
	if ( sc && ! scList.some( ( p ) => p.url === sc ) ) {
		scOptions.push( { value: sc, label: sc } );
	}
	const gaOptions = [
		{ value: '', label: __( '— none —', 'scanvexa-seo' ) },
		...gaList.map( ( p ) => ( { value: p.id, label: `${ p.name } (${ p.id })` } ) ),
	];
	if ( ga && ! gaList.some( ( p ) => p.id === ga ) ) {
		gaOptions.push( { value: ga, label: ga } );
	}

	const data = g.data || {};
	const hasData = data && Object.keys( data ).length > 0;
	const errors = Object.entries( data.errors || {} );
	const refreshed = data.refreshed ? new Date( data.refreshed * 1000 ).toLocaleString() : '';
	const pagespeedOn = !! s.values?.pagespeed_enabled;
	const runPageSpeed = () =>
		act(
			'pagespeed',
			{ url: psiUrl || g.home_url, strategy },
			__( 'PageSpeed test finished.', 'scanvexa-seo' )
		);

	return (
		<div className="scvx-st-stack">
			<Panel
				title={ __( 'Google connection', 'scanvexa-seo' ) }
				description={ __(
					'Read Search Console and Analytics data through the Site Kit plugin. No separate Google sign-in is needed.',
					'scanvexa-seo'
				) }
			>
				<div>
					<span className={ `scvx-st-tag ${ g.site_kit ? 'scvx-st-tag--active' : '' }` }>
						{ g.site_kit
							? __( 'Connected through Site Kit', 'scanvexa-seo' )
							: __( 'Not connected', 'scanvexa-seo' ) }
					</span>
				</div>
				{ ! g.site_kit && g.site_kit_cta?.text && <Hint>{ g.site_kit_cta.text }</Hint> }
				{ g.site_kit && (
					<div className="scvx-tk-actions">
						<Button
							isBusy={ busy === 'refresh' }
							disabled={ !! busy }
							onClick={ () =>
								act( 'refresh', {}, __( 'Google data refreshed.', 'scanvexa-seo' ) )
							}
						>
							{ __( 'Refresh data now', 'scanvexa-seo' ) }
						</Button>
					</div>
				) }
				{ ! g.site_kit && g.site_kit_cta?.url && (
					<div className="scvx-tk-actions">
						<Button primary href={ g.site_kit_cta.url }>
							{ g.site_kit_cta.label }
						</Button>
					</div>
				) }
				<p className="scvx-st-hint">
					{ __( 'Need to prove site ownership?', 'scanvexa-seo' ) }{ ' ' }
					<Link params={ { tab: 'site-connections' } }>
						{ __( 'Open Site verification', 'scanvexa-seo' ) }
					</Link>
				</p>
			</Panel>

			<SettingsForm state={ s }>
				<Panel
					title={ __( 'Properties', 'scanvexa-seo' ) }
					description={ __(
						'Choose which Search Console and Analytics data Scanvexa reads.',
						'scanvexa-seo'
					) }
				>
					<Grid>
						<SelectField
							label={ __( 'Search Console property', 'scanvexa-seo' ) }
							help={ __(
								'The site to read search data for. Leave empty to use the one in Site Kit.',
								'scanvexa-seo'
							) }
							options={ scOptions }
							{ ...s.bind( 'sc_property' ) }
						/>
						<SelectField
							label={ __( 'Analytics 4 property', 'scanvexa-seo' ) }
							help={ __(
								'Filled automatically from Site Kit. Leave empty to use its property.',
								'scanvexa-seo'
							) }
							options={ gaOptions }
							{ ...s.bind( 'ga4_property' ) }
						/>
					</Grid>
					<ToggleRow
						label={ __( 'Enable Google data reporting', 'scanvexa-seo' ) }
						help={ __(
							'Updates your Google data once a day. Always on while Site Kit is connected.',
							'scanvexa-seo'
						) }
						{ ...s.bindToggle( 'enabled' ) }
					/>
				</Panel>
				<Advanced
					title={ __( 'PageSpeed', 'scanvexa-seo' ) }
					description={ __( 'Test how fast a page loads with Google PageSpeed Insights.', 'scanvexa-seo' ) }
				>
					<ToggleRow
						label={ __( 'Allow PageSpeed tests', 'scanvexa-seo' ) }
						help={ __(
							'Google loads the page you test, which must be on this site. No Google account is needed, but Google data reporting must be on.',
							'scanvexa-seo'
						) }
						{ ...s.bindToggle( 'pagespeed_enabled' ) }
					/>
					{ pagespeedOn && (
						<>
							<Grid>
								<TextField
									label={ __( 'Page URL', 'scanvexa-seo' ) }
									help={ __( 'The page to test. It must be on this site.', 'scanvexa-seo' ) }
									type="url"
									value={ psiUrl || g.home_url }
									onChange={ setPsiUrl }
									onKeyDown={ ( event ) => {
										// Enter runs the test instead of saving the page.
										if ( event.key === 'Enter' ) {
											event.preventDefault();
											if ( ! busy ) {
												runPageSpeed();
											}
										}
									} }
								/>
								<SelectField
									label={ __( 'Device', 'scanvexa-seo' ) }
									help={ __( 'Test the page as a phone or a computer would load it.', 'scanvexa-seo' ) }
									value={ strategy }
									onChange={ setStrategy }
									options={ [
										{ value: 'mobile', label: __( 'Mobile', 'scanvexa-seo' ) },
										{ value: 'desktop', label: __( 'Desktop', 'scanvexa-seo' ) },
									] }
								/>
							</Grid>
							<div className="scvx-tk-actions">
								<Button
									isBusy={ busy === 'pagespeed' }
									disabled={ !! busy }
									onClick={ runPageSpeed }
								>
									{ __( 'Run PageSpeed check', 'scanvexa-seo' ) }
								</Button>
							</div>
							{ g.psi && <PageSpeed result={ g.psi } /> }
						</>
					) }
				</Advanced>
			</SettingsForm>

			{ hasData && (
				<>
					<h3>{ __( 'Latest data', 'scanvexa-seo' ) }</h3>
					<p className="scvx-field__help">
						{ refreshed &&
							sprintf(
								/* translators: %s: date and time */ __(
									'Last refreshed %s.',
									'scanvexa-seo'
								),
								refreshed
							) }{ ' ' }
						{ errors
							.map( ( [ source, code ] ) =>
								sprintf(
									/* translators: 1: source, 2: error code */ __(
										'%1$s failed: %2$s.',
										'scanvexa-seo'
									),
									source,
									code
								)
							)
							.join( ' ' ) }
					</p>
					{ data.search_console && (
						<Card title={ __( 'Search Console (last 28 days)', 'scanvexa-seo' ) }>
							<p>
								{ sprintf(
									/* translators: 1: clicks, 2: impressions, 3: CTR percent, 4: average position */
									__(
										'%1$s clicks · %2$s impressions · %3$s CTR · average position %4$s',
										'scanvexa-seo'
									),
									num( data.search_console.totals.clicks ),
									num( data.search_console.totals.impressions ),
									pct( data.search_console.totals.ctr ),
									Number( data.search_console.totals.position ).toFixed( 1 )
								) }
							</p>
							<Rows
								title={ __( 'By device', 'scanvexa-seo' ) }
								rows={ data.search_console.devices }
								dimension="device"
							/>
							<Rows
								title={ __( 'By country', 'scanvexa-seo' ) }
								rows={ data.search_console.countries }
								dimension="country"
							/>
							<Rows
								title={ __( 'Daily', 'scanvexa-seo' ) }
								rows={ data.search_console.daily }
								dimension="date"
							/>
							<Rows
								title={ __( 'Top queries', 'scanvexa-seo' ) }
								rows={ data.search_console.top_queries }
								dimension="query"
							/>
							<Rows
								title={ __( 'Top pages', 'scanvexa-seo' ) }
								rows={ data.search_console.top_pages }
								dimension="page"
							/>
							<Rows
								title={ __(
									'Close to page one (positions 8–20 with 100+ impressions) — rule-of-thumb opportunities',
									'scanvexa-seo'
								) }
								rows={ data.search_console.striking_queries }
								dimension="query"
							/>
							<Rows
								title={ __(
									'Page-one pages with many impressions but a low click rate — consider a better title/description',
									'scanvexa-seo'
								) }
								rows={ data.search_console.low_ctr_pages }
								dimension="page"
							/>
						</Card>
					) }
					{ data.analytics && (
						<Card title={ __( 'Google Analytics 4 (last 28 days)', 'scanvexa-seo' ) }>
							{ data.analytics.totals && (
								<p>
									{ sprintf(
										/* translators: 1: views, 2: sessions, 3: users, 4: new users, 5: engagement rate */
										__(
											'%1$s views · %2$s sessions · %3$s users (%4$s new) · %5$s engaged',
											'scanvexa-seo'
										),
										num( data.analytics.totals.screenPageViews ),
										num( data.analytics.totals.sessions ),
										num( data.analytics.totals.totalUsers ),
										num( data.analytics.totals.newUsers ),
										pct( data.analytics.totals.engagementRate )
									) }
								</p>
							) }
							<GaRows
								title={ __( 'Traffic channels', 'scanvexa-seo' ) }
								rows={ data.analytics.channels }
								field="label"
								label={ __( 'Channel', 'scanvexa-seo' ) }
							/>
							<GaRows
								title={ __( 'Devices', 'scanvexa-seo' ) }
								rows={ data.analytics.devices }
								field="label"
								label={ __( 'Device', 'scanvexa-seo' ) }
							/>
							<GaRows
								title={ __( 'Countries', 'scanvexa-seo' ) }
								rows={ data.analytics.countries }
								field="label"
								label={ __( 'Country', 'scanvexa-seo' ) }
							/>
							<GaRows
								title={ __( 'Daily', 'scanvexa-seo' ) }
								rows={ data.analytics.daily }
								field="label"
								label={ __( 'Date', 'scanvexa-seo' ) }
							/>
							<GaRows
								title={ __( 'Top pages by views', 'scanvexa-seo' ) }
								rows={ data.analytics.top_pages }
							/>
							<GaRows
								title={ __(
									'Pages with 100+ views but engagement under 30% — worth a look',
									'scanvexa-seo'
								) }
								rows={ data.analytics.low_engagement }
							/>
						</Card>
					) }
				</>
			) }
		</div>
	);
}
