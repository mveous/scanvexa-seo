/**
 * Cards of the dashboard rows. Every number shown here comes from
 * GET scvx/v1/overview; nothing is estimated in the browser.
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { DashIcon } from '../../components/icons';
import { Badge, Card, Empty } from '../../components/ui';
import { SignInOrSetup, useGoogleStart } from '../google/GoogleSignInButton';

const n = ( value ) => new Intl.NumberFormat( ( window.scvxApp && window.scvxApp.locale || 'en' ).replace( '_', '-' ) ).format( value );

export function ProblemsCard( { bySeverity, issuesUrl, scanned } ) {
	const levels = [
		[ 'high', __( 'High', 'scanvexa-seo' ) ],
		[ 'medium', __( 'Medium', 'scanvexa-seo' ) ],
		[ 'low', __( 'Low', 'scanvexa-seo' ) ],
	];
	const total = levels.reduce( ( sum, [ level ] ) => sum + ( bySeverity[ level ] || 0 ), 0 );
	const title = __( 'Problems found', 'scanvexa-seo' );

	if ( ! scanned ) {
		return (
			<Card title={ title } className="scvx-dash__span-4">
				<Empty icon="search" title={ __( 'Nothing checked yet', 'scanvexa-seo' ) }>
					{ __( 'Problems appear here after your first scan, sorted by how much they matter.', 'scanvexa-seo' ) }
				</Empty>
			</Card>
		);
	}

	if ( total === 0 ) {
		return (
			<Card title={ title } className="scvx-dash__span-4">
				<Empty icon="check" title={ __( 'No open problems', 'scanvexa-seo' ) }>
					{ __( 'Your last scan found nothing to fix. Run another scan after you change your content.', 'scanvexa-seo' ) }
				</Empty>
			</Card>
		);
	}

	// The single most useful thing to do next, based on the real counts.
	let first;
	if ( bySeverity.high > 0 ) {
		first = {
			text: sprintf(
				/* translators: %d: number of high-priority issues */
				_n(
					'Fix %d high-priority issue first. It has the biggest effect on how your pages appear in search.',
					'Fix %d high-priority issues first. They have the biggest effect on how your pages appear in search.',
					bySeverity.high,
					'scanvexa-seo'
				),
				bySeverity.high
			),
			/* translators: %d: number of high-priority issues */
			button: sprintf( _n( 'Fix %d high-priority issue', 'Fix %d high-priority issues', bySeverity.high, 'scanvexa-seo' ), bySeverity.high ),
			href: issuesUrl( { severity: 'high' } ),
			tone: 'high',
		};
	} else if ( bySeverity.medium > 0 ) {
		first = {
			text: __( 'No high-priority problems. Work through the medium ones next; most take a minute each.', 'scanvexa-seo' ),
			/* translators: %d: number of medium-priority issues */
			button: sprintf( _n( 'Review %d medium issue', 'Review %d medium issues', bySeverity.medium, 'scanvexa-seo' ), bySeverity.medium ),
			href: issuesUrl( { severity: 'medium' } ),
			tone: 'medium',
		};
	} else {
		first = {
			text: __( 'Only low-priority suggestions are left. Pick them up when you have time.', 'scanvexa-seo' ),
			/* translators: %d: number of low-priority issues */
			button: sprintf( _n( 'Review %d suggestion', 'Review %d suggestions', bySeverity.low, 'scanvexa-seo' ), bySeverity.low ),
			href: issuesUrl( { severity: 'low' } ),
			tone: 'low',
		};
	}

	return (
		<Card
			title={ title }
			className="scvx-dash__span-4 scvx-dash__problems"
			/* translators: %s: total number of open issues */
			actions={ <span className="scvx-count-pill">{ sprintf( __( '%s total', 'scanvexa-seo' ), n( total ) ) }</span> }
		>
			<div className="scvx-severity-row">
				{ levels.map( ( [ level, label ] ) => (
					<a key={ level } className={ `scvx-severity scvx-severity--${ level }` } href={ issuesUrl( { severity: level } ) }>
						<span className="scvx-severity__count">{ n( bySeverity[ level ] || 0 ) }</span>
						<span className="scvx-severity__label">{ label }</span>
					</a>
				) ) }
			</div>
			<div className={ `scvx-dash__first scvx-dash__first--${ first.tone }` }>
				<span className="scvx-dash__first-label"><DashIcon name="alert" size={ 14 } />{ __( 'Recommended first step', 'scanvexa-seo' ) }</span>
				<p>{ first.text }</p>
			</div>
			<div className="scvx-dash__problems-actions">
				<a className="scvx-button scvx-button--primary" href={ first.href }>{ first.button }</a>
				{ /* translators: %s: total number of open issues */ }
				<a className="scvx-link" href={ issuesUrl() }>{ sprintf( _n( 'View %s issue', 'View all %s issues', total, 'scanvexa-seo' ), n( total ) ) }</a>
			</div>
		</Card>
	);
}

/** One row of the integrations card: icon, name, a sentence or live numbers, one action. */
function IntegrationRow( { icon, tone, title, children, action } ) {
	return (
		<div className="scvx-integration">
			<span className={ `scvx-integration__icon scvx-integration__icon--${ tone }` }><DashIcon name={ icon } size={ 18 } /></span>
			<div className="scvx-integration__body">
				<span className="scvx-integration__title">{ title }</span>
				{ children }
			</div>
			{ action && <div className="scvx-integration__action">{ action }</div> }
		</div>
	);
}

export function IntegrationsCard( { data, settingsUrl } ) {
	const start = useGoogleStart().data;
	const google = data.google;
	const usage = data.usage || { requests: 0, tokens: 0, cost: 0 };
	const allConnected = data.ai_configured && data.google_connected;

	return (
		<Card
			title={ allConnected ? __( 'Integrations', 'scanvexa-seo' ) : __( 'Optional integrations', 'scanvexa-seo' ) }
			description={ allConnected ? undefined : __( 'Connect tools to unlock AI fixes and real search traffic data.', 'scanvexa-seo' ) }
			className="scvx-dash__span-5"
		>
			<div className="scvx-integrations">
				<IntegrationRow
					icon="sparkles"
					tone="primary"
					title={ __( 'AI Content Assistant', 'scanvexa-seo' ) }
					action={ data.ai_configured
						? <a className="scvx-link" href={ settingsUrl( 'ai' ) }>{ __( 'Manage', 'scanvexa-seo' ) }</a>
						: <a className="scvx-button scvx-button--secondary" href={ settingsUrl( 'ai' ) }>{ __( 'Connect AI', 'scanvexa-seo' ) }</a> }
				>
					{ data.ai_configured ? (
						<p className="scvx-integration__text">
							<Badge tone="ok">{ __( 'Connected', 'scanvexa-seo' ) }</Badge>{ ' ' }
							{ sprintf(
								/* translators: 1: number of AI requests, 2: estimated cost in US dollars */
								_n( '%1$s request in the last 30 days · est. $%2$s', '%1$s requests in the last 30 days · est. $%2$s', usage.requests, 'scanvexa-seo' ),
								n( usage.requests ),
								Number( usage.cost ).toFixed( 2 )
							) }
						</p>
					) : (
						<p className="scvx-integration__text">{ __( 'Generate SEO titles, meta descriptions and image ALT text with your own API key.', 'scanvexa-seo' ) }</p>
					) }
				</IntegrationRow>

				<IntegrationRow
					icon="chart"
					tone="warn"
					title={ __( 'Google Search Console', 'scanvexa-seo' ) }
					action={ data.google_connected
						? <a className="scvx-link" href={ settingsUrl( 'google' ) }>{ google ? __( 'Details', 'scanvexa-seo' ) : __( 'Choose property', 'scanvexa-seo' ) }</a>
						: null }
				>
					{ data.google_connected && google && (
						<>
							<dl className="scvx-kv scvx-kv--compact">
								<div><dt>{ __( 'Clicks', 'scanvexa-seo' ) }</dt><dd>{ n( google.clicks ) }</dd></div>
								<div><dt>{ __( 'Impressions', 'scanvexa-seo' ) }</dt><dd>{ n( google.impressions ) }</dd></div>
								<div><dt>{ __( 'CTR', 'scanvexa-seo' ) }</dt><dd>{ ( google.ctr * 100 ).toFixed( 1 ) }%</dd></div>
								<div><dt>{ __( 'Avg. position', 'scanvexa-seo' ) }</dt><dd>{ google.position.toFixed( 1 ) }</dd></div>
							</dl>
							{ /* translators: 1: start date, 2: end date */ }
							<p className="scvx-integration__text">{ sprintf( __( '%1$s to %2$s', 'scanvexa-seo' ), google.start, google.end ) }</p>
						</>
					) }
					{ data.google_connected && ! google && (
						<p className="scvx-integration__text">{ __( 'Connected, but no data has been loaded yet. Choose a property and refresh the data.', 'scanvexa-seo' ) }</p>
					) }
					{ ! data.google_connected && (
						<>
							<p className="scvx-integration__text">{ __( 'See real clicks, search queries and page views via Google Site Kit.', 'scanvexa-seo' ) }</p>
							<SignInOrSetup start={ start } />
						</>
					) }
				</IntegrationRow>
			</div>
		</Card>
	);
}

export function GeoCard( { geo, issuesUrl, settingsUrl } ) {
	const [ showUnmeasured, setShowUnmeasured ] = useState( false );
	const statusLabels = {
		allowed: __( 'Not blocked', 'scanvexa-seo' ),
		partial: __( 'Some paths restricted', 'scanvexa-seo' ),
		blocked: __( 'Blocked', 'scanvexa-seo' ),
		unavailable: __( 'Not checked', 'scanvexa-seo' ),
	};
	const robots = geo.robots || { summary: {}, results: [] };
	const pillars = Object.values( geo.pillars || {} );
	const measured = pillars.filter( ( pillar ) => pillar.score !== null && pillar.score !== undefined );
	const unmeasured = pillars.filter( ( pillar ) => pillar.score === null || pillar.score === undefined );
	const scoreTone = geo.score === null ? 'off' : geo.score >= 80 ? 'ok' : geo.score >= 50 ? 'warn' : 'danger';
	const robotsBlocked = robots.summary && robots.summary.status === 'fail';

	return (
		<section className="scvx-card scvx-dash__span-7 scvx-dash__geo">
			<div className="scvx-card__header">
				<h3 className="scvx-card__title">{ __( 'AI search readiness', 'scanvexa-seo' ) }</h3>
				{ geo.score !== null && (
					/* translators: %d: AI-search readiness score */
					<span className={ `scvx-status-pill scvx-status-pill--${ scoreTone }` }>{ sprintf( __( '%d / 100', 'scanvexa-seo' ), geo.score ) }</span>
				) }
				<Badge>{ __( 'Heuristic', 'scanvexa-seo' ) }</Badge>
			</div>
			<p className="scvx-field__help">
				{ geo.score === null
					? __( 'Not enough detectable signals to score yet.', 'scanvexa-seo' )
					: sprintf(
						/* translators: 1: pages scored, 2: pages scanned */
						__( 'How clearly AI assistants (like ChatGPT and Perplexity) can read your content, based on %1$d of %2$d scanned pages and robots.txt.', 'scanvexa-seo' ),
						geo.pages_scored,
						geo.pages_total
					) }
			</p>

			{ robotsBlocked && (
				<p className="scvx-dash__geo-warn" role="note">
					<DashIcon name="shield" size={ 16 } />
					<span>
						{ __( 'Your robots.txt blocks AI search crawlers from the whole site. Keep it if that is intended.', 'scanvexa-seo' ) }{ ' ' }
						<a className="scvx-link" href={ settingsUrl( 'tools' ) }>{ __( 'Review robots.txt', 'scanvexa-seo' ) }</a>
					</span>
				</p>
			) }

			{ measured.length > 0 && (
				<ul className="scvx-bars">
					{ measured.map( ( pillar ) => {
						const tone = pillar.score >= 80 ? 'good' : pillar.score >= 50 ? 'ok' : 'poor';
						return (
							<li key={ pillar.label } className={ `scvx-bars__row scvx-bars__row--${ tone }` }>
								<span className="scvx-bars__label">{ pillar.label }</span>
								<span className="scvx-bars__track" role="meter" aria-valuemin={ 0 } aria-valuemax={ 100 } aria-valuenow={ pillar.score } aria-label={ pillar.label }>
									<span style={ { inlineSize: `${ Math.min( 100, Math.max( 0, pillar.score ) ) }%` } } />
								</span>
								<span className="scvx-bars__value">{ pillar.score }%</span>
							</li>
						);
					} ) }
				</ul>
			) }

			{ showUnmeasured && unmeasured.length > 0 && (
				<ul id="scvx-geo-unmeasured" className="scvx-dash__unmeasured">
					{ unmeasured.map( ( pillar ) => (
						<li key={ pillar.label }>
							<span>{ pillar.label }</span>
							<span className="scvx-field__help">{ __( 'Not detected yet', 'scanvexa-seo' ) }</span>
						</li>
					) ) }
				</ul>
			) }

			<details className="scvx-details">
				<summary>{ __( 'AI crawler rules in robots.txt', 'scanvexa-seo' ) }</summary>
				<p>
					{ robots.summary && robots.summary.message }
					{ robots.summary && robots.summary.fix ? <><br /><em>{ robots.summary.fix }</em></> : null }
				</p>
				<ul>
					{ ( robots.results || [] ).map( ( crawler ) => (
						<li key={ crawler.label }>{ `${ crawler.label } — ${ statusLabels[ crawler.status ] || crawler.status }: ${ crawler.reason }` }</li>
					) ) }
				</ul>
				<p className="scvx-field__help">{ __( 'Reads robots.txt locally only. Blocking training crawlers is a valid choice and does not lower the score. Rules applied by a CDN or firewall are not visible here.', 'scanvexa-seo' ) }</p>
			</details>

			<div className="scvx-card__footer scvx-dash__geo-footer">
				{ unmeasured.length > 0 ? (
					<button
						type="button"
						className="scvx-link-button"
						aria-expanded={ showUnmeasured }
						aria-controls={ showUnmeasured ? 'scvx-geo-unmeasured' : undefined }
						onClick={ () => setShowUnmeasured( ! showUnmeasured ) }
					>
						<DashIcon name="chevron" size={ 16 } className={ showUnmeasured ? 'is-flipped' : undefined } />
						{ showUnmeasured
							? __( 'Hide unmeasured signals', 'scanvexa-seo' )
							/* translators: %d: number of signals that could not be measured */
							: sprintf( _n( 'Show %d unmeasured signal', 'Show %d unmeasured signals', unmeasured.length, 'scanvexa-seo' ), unmeasured.length ) }
					</button>
				) : <span /> }
				<a className="scvx-link" href={ issuesUrl( { category: 'geo' } ) }>{ __( 'Review AI readiness tips', 'scanvexa-seo' ) } →</a>
			</div>
		</section>
	);
}

export function HistoryCard( { history, activity } ) {
	const statusLabels = {
		completed: __( 'Completed', 'scanvexa-seo' ),
		running: __( 'Running', 'scanvexa-seo' ),
		abandoned: __( 'Interrupted', 'scanvexa-seo' ),
		queued: __( 'Queued', 'scanvexa-seo' ),
	};
	const statusTone = { completed: 'ok', running: 'info', abandoned: 'warn', queued: 'off' };

	return (
		<Card title={ __( 'Recent scans', 'scanvexa-seo' ) } className="scvx-dash__span-7">
			{ history.length === 0 ? (
				<Empty icon="clock" title={ __( 'No scans yet', 'scanvexa-seo' ) }>{ __( 'Press "Run SEO Scan" at the top to create the first one.', 'scanvexa-seo' ) }</Empty>
			) : (
				<div className="scvx-table-wrap">
					<table className="scvx-dash__table">
						<thead>
							<tr>
								<th scope="col">{ __( 'When', 'scanvexa-seo' ) }</th>
								<th scope="col">{ __( 'Trigger', 'scanvexa-seo' ) }</th>
								<th scope="col">{ __( 'Pages', 'scanvexa-seo' ) }</th>
								<th scope="col">{ __( 'Failed', 'scanvexa-seo' ) }</th>
								<th scope="col">{ __( 'Status', 'scanvexa-seo' ) }</th>
							</tr>
						</thead>
						<tbody>
							{ history.map( ( scan ) => (
								<tr key={ scan.id }>
									<td><span title={ scan.started }>{ sprintf( /* translators: %s: human-readable time difference */ __( '%s ago', 'scanvexa-seo' ), scan.ago ) }</span></td>
									<td>{ scan.trigger === 'cron' ? __( 'Scheduled', 'scanvexa-seo' ) : __( 'Manual', 'scanvexa-seo' ) }</td>
									<td>{ `${ n( scan.processed ) } / ${ n( scan.total ) }` }</td>
									<td>{ n( scan.failed ) }</td>
									<td><Badge tone={ statusTone[ scan.status ] || 'off' }>{ statusLabels[ scan.status ] || scan.status }</Badge></td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) }
			{ activity.length > 0 && (
				<details className="scvx-details scvx-dash__activity">
					{ /* translators: %d: number of activity entries */ }
					<summary>{ sprintf( __( 'Recent activity (%d)', 'scanvexa-seo' ), activity.length ) }</summary>
					<ul className="scvx-activity-list">
						{ activity.map( ( entry, i ) => (
							<li key={ i }>
								{ entry.description }
								<span className="description">{ sprintf( /* translators: %s: human-readable time difference */ __( '%s ago', 'scanvexa-seo' ), entry.ago ) }</span>
							</li>
						) ) }
					</ul>
				</details>
			) }
		</Card>
	);
}
