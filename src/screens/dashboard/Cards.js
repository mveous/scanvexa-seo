/**
 * Overview and history cards of the dashboard.
 */
import { __, sprintf } from '@wordpress/i18n';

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
	if ( scanned && total === 0 ) {
		return (
			<Card title={ __( 'Problems found', 'scanvexa-seo' ) }>
				<Empty icon="check" title={ __( 'No open problems', 'scanvexa-seo' ) }>
					{ __( 'Your last scan found nothing to fix. Run another scan after you change your content.', 'scanvexa-seo' ) }
				</Empty>
			</Card>
		);
	}
	return (
		<Card title={ __( 'Problems found', 'scanvexa-seo' ) }>
			<div className="scvx-severity-row">
				{ levels.map( ( [ level, label ] ) => (
					<a key={ level } className={ `scvx-severity scvx-severity--${ level }` } href={ issuesUrl( { severity: level } ) }>
						<span className="scvx-severity__count">{ n( bySeverity[ level ] || 0 ) }</span>
						<span className="scvx-severity__label">{ label }</span>
					</a>
				) ) }
			</div>
			<div className="scvx-card__footer">
				<a className="scvx-link" href={ issuesUrl() }>{ __( 'View all issues', 'scanvexa-seo' ) } →</a>
			</div>
		</Card>
	);
}

export function GoogleCard( { data, connected, settingsUrl } ) {
	const google = data.google;
	const start = useGoogleStart().data;
	const refreshed = start && start.last_refreshed ? new Date( start.last_refreshed * 1000 ).toLocaleString() : '';
	return (
		<Card title={ __( 'Google Search Console', 'scanvexa-seo' ) } cta={ ! connected }>
			{ google && (
				<>
					<p className="scvx-field__help">
						{ /* translators: 1: start date, 2: end date */ }
						{ sprintf( __( '%1$s to %2$s', 'scanvexa-seo' ), google.start, google.end ) }
					</p>
					<dl className="scvx-kv">
						<div><dt>{ __( 'Clicks', 'scanvexa-seo' ) }</dt><dd>{ n( google.clicks ) }</dd></div>
						<div><dt>{ __( 'Impressions', 'scanvexa-seo' ) }</dt><dd>{ n( google.impressions ) }</dd></div>
						<div><dt>{ __( 'CTR', 'scanvexa-seo' ) }</dt><dd>{ ( google.ctr * 100 ).toFixed( 1 ) }%</dd></div>
						<div><dt>{ __( 'Avg. position', 'scanvexa-seo' ) }</dt><dd>{ google.position.toFixed( 1 ) }</dd></div>
					</dl>
					<div className="scvx-card__footer">
						<a className="scvx-link" href={ settingsUrl( 'google' ) }>{ __( 'Queries, pages and opportunities', 'scanvexa-seo' ) } →</a>
					</div>
				</>
			) }
				{ connected && (
					<div className="scvx-gconn__meta">
						<span className="scvx-gconn__ok">{ __( 'Connected to Google', 'scanvexa-seo' ) }</span>
						{ start && start.account_hint ? ` · ${ start.account_hint }` : '' }
						{ refreshed ? ` · ${ sprintf( /* translators: %s: date and time */ __( 'Last refreshed %s', 'scanvexa-seo' ), refreshed ) }` : '' }
					</div>
				) }
				{ ! google && connected && (
					<>
						<p className="scvx-field__help">{ __( 'Connected, but no data has been loaded yet. Choose a property and refresh the data.', 'scanvexa-seo' ) }</p>
						<a className="scvx-button scvx-button--secondary" href={ settingsUrl( 'google' ) }>{ __( 'Choose property', 'scanvexa-seo' ) }</a>
					</>
				) }
				{ ! google && ! connected && (
					<>
						<p className="scvx-field__help">{ __( 'See real clicks, queries and page views from Google. Powered by the Site Kit plugin.', 'scanvexa-seo' ) }</p>
						<SignInOrSetup start={ start } />
					</>
				) }
		</Card>
	);
}

export function GeoCard( { geo, issuesUrl } ) {
	const statusLabels = {
		allowed: __( 'Not blocked', 'scanvexa-seo' ),
		partial: __( 'Some paths restricted', 'scanvexa-seo' ),
		blocked: __( 'Blocked', 'scanvexa-seo' ),
		unavailable: __( 'Not checked', 'scanvexa-seo' ),
	};
	const robots = geo.robots || { summary: {}, results: [] };
	return (
		<Card title={ __( 'AI-search readiness', 'scanvexa-seo' ) } actions={ <Badge>{ __( 'Heuristic', 'scanvexa-seo' ) }</Badge> }>
			<p className="scvx-metric">
				{ geo.score === null ? '—' : geo.score }{ ' ' }
				<small>
					{ geo.score === null
						? __( 'Not enough detectable signals to score.', 'scanvexa-seo' )
						: sprintf(
							/* translators: 1: pages scored, 2: pages scanned */
							__( 'from %1$d of %2$d scanned pages plus robots.txt', 'scanvexa-seo' ),
							geo.pages_scored,
							geo.pages_total
						) }
				</small>
			</p>
			<ul className="scvx-meter-list">
				{ Object.values( geo.pillars || {} ).map( ( pillar ) => (
					<li key={ pillar.label } className="scvx-meter-list__row">
						<span>{ pillar.label }</span>
						{ pillar.score === null ? (
							<>
								<span className="scvx-field__help">{ __( 'Not available', 'scanvexa-seo' ) }</span>
								<span />
							</>
						) : (
							<>
								<meter min="0" max="100" low="50" high="80" optimum="100" value={ pillar.score } aria-label={ pillar.label } />
								<span className="scvx-meter-list__value">{ pillar.score }</span>
							</>
						) }
					</li>
				) ) }
			</ul>
			{ geo.disclaimer && <p className="scvx-field__help">{ geo.disclaimer }</p> }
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
			<div className="scvx-card__footer">
				<a className="scvx-link" href={ issuesUrl( { category: 'geo' } ) }>{ __( 'View AI-search readiness issues', 'scanvexa-seo' ) } →</a>
			</div>
		</Card>
	);
}

export function UsageCard( { usage, configured, settingsUrl } ) {
	return (
		<Card title={ __( 'AI usage (last 30 days)', 'scanvexa-seo' ) }>
			{ ! configured ? (
				<>
					<p className="scvx-field__help">{ __( 'Connect an AI provider to start generating titles, meta descriptions, ALT text and more.', 'scanvexa-seo' ) }</p>
					<a className="scvx-button scvx-button--secondary" href={ settingsUrl( 'ai' ) }>{ __( 'Connect AI provider', 'scanvexa-seo' ) }</a>
				</>
			) : (
				<>
					<dl className="scvx-kv">
						<div><dt>{ __( 'Requests', 'scanvexa-seo' ) }</dt><dd>{ n( usage.requests ) }</dd></div>
						<div><dt>{ __( 'Tokens', 'scanvexa-seo' ) }</dt><dd>{ n( usage.tokens ) }</dd></div>
						<div><dt>{ __( 'Est. cost', 'scanvexa-seo' ) }</dt><dd>${ Number( usage.cost ).toFixed( 2 ) }</dd></div>
					</dl>
					<div className="scvx-card__footer">
						<a className="scvx-link" href={ settingsUrl( 'privacy' ) }>{ __( 'See what is sent to AI providers', 'scanvexa-seo' ) } →</a>
					</div>
				</>
			) }
		</Card>
	);
}

export function HistoryCard( { history } ) {
	const statusLabels = {
		completed: __( 'Completed', 'scanvexa-seo' ),
		running: __( 'Running', 'scanvexa-seo' ),
		abandoned: __( 'Interrupted', 'scanvexa-seo' ),
		queued: __( 'Queued', 'scanvexa-seo' ),
	};
	return (
		<Card title={ __( 'Recent scans', 'scanvexa-seo' ) }>
			{ history.length === 0 ? (
				<Empty icon="clock" title={ __( 'No scans yet', 'scanvexa-seo' ) }>{ __( 'Press "Run SEO Scan" at the top to create the first one.', 'scanvexa-seo' ) }</Empty>
			) : (
				<div className="scvx-table-wrap"><table className="widefat striped scvx-history-table">
					<thead>
						<tr>
							<th scope="col">{ __( 'Started', 'scanvexa-seo' ) }</th>
							<th scope="col">{ __( 'Status', 'scanvexa-seo' ) }</th>
							<th scope="col">{ __( 'Pages', 'scanvexa-seo' ) }</th>
							<th scope="col">{ __( 'Failed', 'scanvexa-seo' ) }</th>
							<th scope="col">{ __( 'Trigger', 'scanvexa-seo' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ history.map( ( scan ) => (
							<tr key={ scan.id }>
								<td><span title={ scan.started }>{ sprintf( /* translators: %s: human-readable time difference */ __( '%s ago', 'scanvexa-seo' ), scan.ago ) }</span></td>
								<td>{ statusLabels[ scan.status ] || scan.status }</td>
								<td>{ `${ n( scan.processed ) } / ${ n( scan.total ) }` }</td>
								<td>{ n( scan.failed ) }</td>
								<td>{ scan.trigger === 'cron' ? __( 'Scheduled', 'scanvexa-seo' ) : __( 'Manual', 'scanvexa-seo' ) }</td>
							</tr>
						) ) }
					</tbody>
				</table></div>
			) }
		</Card>
	);
}

export function ActivityCard( { activity } ) {
	return (
		<Card title={ __( 'Recent activity', 'scanvexa-seo' ) }>
			{ activity.length === 0 ? (
				<Empty icon="list-view">{ __( 'Nothing yet. Scans and fixes you approve will be listed here.', 'scanvexa-seo' ) }</Empty>
			) : (
				<ul className="scvx-activity-list">
					{ activity.map( ( entry, i ) => (
						<li key={ i }>
							{ entry.description }
							<span className="description">{ sprintf( /* translators: %s: human-readable time difference */ __( '%s ago', 'scanvexa-seo' ), entry.ago ) }</span>
						</li>
					) ) }
				</ul>
			) }
		</Card>
	);
}
