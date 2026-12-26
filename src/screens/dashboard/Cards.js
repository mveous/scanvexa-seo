/**
 * Cards of the dashboard rows. Every number shown here comes from
 * GET scvx/v1/overview; nothing is estimated in the browser.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { DashIcon } from '../../components/icons';
import { Badge } from '../../components/ui';
import { SignInOrSetup, useGoogleStart } from '../google/GoogleSignInButton';

const n = ( value ) =>
	new Intl.NumberFormat(
		( ( window.scvxApp && window.scvxApp.locale ) || 'en' ).replace( '_', '-' )
	).format( value );

export function NextFix( { bySeverity, total, issuesUrl, primary } ) {
	if ( total === 0 ) {
		return (
			<p className="scvx-dash__no-issues">
				<DashIcon name="check" size={ 18 } />
				{ __( 'No open SEO issues', 'scanvexa-seo' ) }
			</p>
		);
	}

	// The single most useful thing to do next, based on the real counts.
	let first;
	if ( bySeverity.high > 0 ) {
		first = {
			/* translators: %d: number of high-priority issues */
			button: sprintf(
				_n(
					'Fix %d high-priority issue',
					'Fix %d high-priority issues',
					bySeverity.high,
					'scanvexa-seo'
				),
				bySeverity.high
			),
			href: issuesUrl( { severity: 'high' } ),
		};
	} else if ( bySeverity.medium > 0 ) {
		first = {
			/* translators: %d: number of medium-priority issues */
			button: sprintf(
				_n(
					'Review %d medium issue',
					'Review %d medium issues',
					bySeverity.medium,
					'scanvexa-seo'
				),
				bySeverity.medium
			),
			href: issuesUrl( { severity: 'medium' } ),
		};
	} else {
		first = {
			/* translators: %d: number of low-priority issues */
			button: sprintf(
				_n(
					'Review %d suggestion',
					'Review %d suggestions',
					bySeverity.low,
					'scanvexa-seo'
				),
				bySeverity.low
			),
			href: issuesUrl( { severity: 'low' } ),
		};
	}

	return (
		<div className="scvx-dash__next-fix">
			<div className="scvx-dash__problems-actions">
				<a
					className={ `scvx-button scvx-button--${ primary ? 'primary' : 'secondary' }` }
					href={ first.href }
				>
					{ first.button }
				</a>
				{ total > ( bySeverity.high || bySeverity.medium || bySeverity.low ) && (
					<a className="scvx-link" href={ issuesUrl() }>
						{ /* translators: %s: total number of open issues */ }
						{ sprintf( __( 'View all %s issues', 'scanvexa-seo' ), n( total ) ) }
					</a>
				) }
			</div>
		</div>
	);
}

function IntegrationCard( { icon, tone, title, children, action, hidden } ) {
	if ( hidden ) {
		return null;
	}
	return (
		<article className="scvx-card scvx-integration">
			<header className="scvx-integration__header">
				<span className={ `scvx-integration__icon scvx-integration__icon--${ tone }` }>
					<DashIcon name={ icon } size={ 18 } />
				</span>
				<h3 className="scvx-integration__title">{ title }</h3>
			</header>
			<div className="scvx-integration__body">{ children }</div>
			{ action && <div className="scvx-integration__action">{ action }</div> }
		</article>
	);
}

/** People who cannot change settings get the numbers, but no invitation to connect a service. */
export function IntegrationsGrid( { data, settingsUrl, canManage } ) {
	const start = useGoogleStart().data;
	const google = data.google;
	const usage = data.usage || { requests: 0, tokens: 0, cost: 0, unpriced: 0 };

	if ( ! canManage && ! data.ai_configured && ! data.google_connected ) {
		return null;
	}

	return (
		<div className="scvx-integrations">
			<IntegrationCard
				icon="sparkles"
				tone="primary"
				title={ __( 'AI Content Assistant', 'scanvexa-seo' ) }
				hidden={ ! canManage && ! data.ai_configured }
				action={
					canManage &&
					( data.ai_configured ? (
						<a className="scvx-link" href={ settingsUrl( 'ai' ) }>
							{ __( 'Manage', 'scanvexa-seo' ) }
						</a>
					) : (
						<a
							className="scvx-button scvx-button--secondary"
							href={ settingsUrl( 'ai' ) }
						>
							{ __( 'Connect AI', 'scanvexa-seo' ) }
						</a>
					) )
				}
			>
				{ data.ai_configured ? (
					<p className="scvx-integration__text">
						<Badge tone="ok">{ __( 'Connected', 'scanvexa-seo' ) }</Badge>{ ' ' }
						{ sprintf(
							/* translators: 1: number of AI requests, 2: estimated cost in US dollars */
							_n(
								'%1$s request in the last 30 days · est. $%2$s',
								'%1$s requests in the last 30 days · est. $%2$s',
								usage.requests,
								'scanvexa-seo'
							),
							n( usage.requests ),
							Number( usage.cost ).toFixed( 2 )
						) }
						{ usage.unpriced > 0 &&
							' ' +
								sprintf(
									/* translators: %s: number of AI requests */
									_n(
										'The cost of %s request is not included, because the price of its model is not known.',
										'The cost of %s requests is not included, because the price of their model is not known.',
										usage.unpriced,
										'scanvexa-seo'
									),
									n( usage.unpriced )
								) }
					</p>
				) : (
					<p className="scvx-integration__text">
						{ __(
							'Generate SEO titles, meta descriptions and image ALT text with your own API key.',
							'scanvexa-seo'
						) }
					</p>
				) }
			</IntegrationCard>

			<IntegrationCard
				icon="chart"
				tone="warn"
				title={ __( 'Google Search Console', 'scanvexa-seo' ) }
				hidden={ ! canManage && ! data.google_connected }
				action={
					canManage &&
					( data.google_connected ? (
						<a className="scvx-link" href={ settingsUrl( 'google' ) }>
							{ google
								? __( 'Details', 'scanvexa-seo' )
								: __( 'Choose property', 'scanvexa-seo' ) }
						</a>
					) : (
						<SignInOrSetup start={ start } />
					) )
				}
			>
				{ data.google_connected && google && (
					<>
						<dl className="scvx-kv scvx-kv--compact">
							<div>
								<dt>{ __( 'Clicks', 'scanvexa-seo' ) }</dt>
								<dd>{ n( google.clicks ) }</dd>
							</div>
							<div>
								<dt>{ __( 'Impressions', 'scanvexa-seo' ) }</dt>
								<dd>{ n( google.impressions ) }</dd>
							</div>
							<div>
								<dt>{ __( 'CTR', 'scanvexa-seo' ) }</dt>
								<dd>{ ( google.ctr * 100 ).toFixed( 1 ) }%</dd>
							</div>
							<div>
								<dt>{ __( 'Avg. position', 'scanvexa-seo' ) }</dt>
								<dd>{ google.position.toFixed( 1 ) }</dd>
							</div>
						</dl>
						{ /* translators: 1: start date, 2: end date */ }
						<p className="scvx-integration__text">
							{ sprintf(
								__( '%1$s to %2$s', 'scanvexa-seo' ),
								google.start,
								google.end
							) }
						</p>
					</>
				) }
				{ data.google_connected && ! google && (
					<p className="scvx-integration__text">
						{ __(
							'Connected, but no data has been loaded yet. Choose a property and refresh the data.',
							'scanvexa-seo'
						) }
					</p>
				) }
				{ ! data.google_connected && (
					<p className="scvx-integration__text">
						{ __(
							'See real clicks, search queries and page views via Google Site Kit.',
							'scanvexa-seo'
						) }
					</p>
				) }
			</IntegrationCard>
		</div>
	);
}
