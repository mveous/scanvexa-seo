/** SEO dashboard and scan controls. */
import { useCallback, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../api';
import { adminUrl } from '../../app/router';
import { useToast } from '../../components/toasts';
import { ChevronIcon, DashIcon } from '../../components/icons';
import { Button, Card, ErrorBox, Skeleton } from '../../components/ui';
import { GeoCard, HistoryCard, IntegrationsCard, NextFix } from './Cards';
import useReturnStatus from '../google/useReturnStatus';
import Trend from './Trend';
import './style.css';
import useScan from './useScan';

const band = ( score ) => {
	if ( score === null || score === undefined ) {
		return undefined;
	}
	return score >= 80 ? 'good' : score >= 50 ? 'ok' : 'poor';
};

const PAGE_FALLBACKS = { dashboard: 'scanvexa-seo', settings: 'scanvexa-seo-settings' };
const pageOf = ( config, key ) => ( config.pages || {} )[ key ] || PAGE_FALLBACKS[ key ];

function ScanControl( { data, canScan, primary, onDone } ) {
	const toast = useToast();
	const [ asking, setAsking ] = useState( false );
	const finished = useCallback(
		( error ) => {
			if ( ! error ) {
				toast.success( __( 'Scan complete.', 'scanvexa-seo' ) );
			}
			onDone();
		},
		[ toast, onDone ]
	);
	const scan = useScan( { onFinished: finished } );
	const resume = data.scan_running && ! scan.running;

	if ( scan.running ) {
		const known = scan.total > 0;
		return (
			<div className="scvx-scan-progress" role="status">
				<Button primary loading disabled>
					{ known
						? sprintf(
							/* translators: 1: pages scanned so far, 2: total pages */
							__( 'Scanning… %1$s of %2$s pages', 'scanvexa-seo' ),
							scan.done,
							scan.total
						)
						: __( 'Scanning…', 'scanvexa-seo' ) }
				</Button>
				<progress max={ scan.total || 1 } value={ known ? scan.done : undefined } aria-label={ __( 'Scan progress', 'scanvexa-seo' ) } />
			</div>
		);
	}

	if ( ! canScan ) {
		return null;
	}

	if ( asking ) {
		return (
			<div className="scvx-confirm" role="group" aria-label={ __( 'Confirm scan', 'scanvexa-seo' ) }>
				<span className="scvx-field__help">{ __( 'Scan every published page now? This only reads your own site.', 'scanvexa-seo' ) }</span>
				<Button
					primary
					autoFocus
					onClick={ () => {
						setAsking( false );
						scan.start();
					} }
				>
					{ resume ? __( 'Resume scan', 'scanvexa-seo' ) : __( 'Start scan', 'scanvexa-seo' ) }
				</Button>
				<Button onClick={ () => setAsking( false ) }>{ __( 'Cancel', 'scanvexa-seo' ) }</Button>
			</div>
		);
	}

	return (
		<>
			<Button primary={ primary || resume } id="scvx-run-scan" onClick={ () => setAsking( true ) }>
				{ resume ? __( 'Resume SEO Scan', 'scanvexa-seo' ) : __( 'Run SEO Scan', 'scanvexa-seo' ) }
			</Button>
			{ scan.error && <p className="scvx-field__help" role="alert">{ scan.error }</p> }
		</>
	);
}

/** Automatic-scan status as one badge, linking to where it is configured. */
function CronBadge( { cron, href } ) {
	if ( ! ( 'auto_scans' in cron ) ) {
		return null;
	}
	let tone = 'ok';
	let icon = 'check';
	let label = __( 'Auto-scans on', 'scanvexa-seo' );
	if ( ! cron.auto_scans ) {
		tone = 'off';
		icon = 'clock';
		label = __( 'Auto-scans off', 'scanvexa-seo' );
	} else if ( cron.window_paused ) {
		tone = 'warn';
		icon = 'clock';
		/* translators: %s: date and time the scan window opens */
		label = sprintf( __( 'Scans paused until %s', 'scanvexa-seo' ), cron.window_opens_at );
	} else if ( cron.stalled ) {
		tone = 'warn';
		icon = 'alert';
		label = __( 'WP-Cron looks stalled', 'scanvexa-seo' );
	}
	return (
		<a className={ `scvx-status-pill scvx-status-pill--${ tone }` } href={ href }>
			<DashIcon name={ icon } size={ 14 } />
			{ label }
		</a>
	);
}

function HealthScore( { overall } ) {
	const tones = { good: __( 'Good', 'scanvexa-seo' ), ok: __( 'Needs work', 'scanvexa-seo' ), poor: __( 'Poor', 'scanvexa-seo' ) };
	return (
		<div className="scvx-dash__health">
			<div
				className="scvx-score-ring"
				style={ { '--score': overall } }
				role="img"
				aria-label={ sprintf( /* translators: %d: score out of 100 */ __( 'Health score %d out of 100', 'scanvexa-seo' ), overall ) }
			>
				<span className="scvx-score-ring__value">{ overall }</span>
			</div>
			<div>
				<h2 className="scvx-dash__score-title">{ __( 'SEO health score', 'scanvexa-seo' ) }</h2>
				<p className="scvx-dash__score-label">{ tones[ band( overall ) ] }</p>
			</div>
		</div>
	);
}

function AreaScores( { categories, issuesUrl } ) {
	const areas = [
		[ 'technical', __( 'Technical', 'scanvexa-seo' ) ],
		[ 'on_page', __( 'On-page', 'scanvexa-seo' ) ],
		[ 'content', __( 'Content', 'scanvexa-seo' ) ],
		[ 'images', __( 'Images', 'scanvexa-seo' ) ],
		[ 'schema', __( 'Schema', 'scanvexa-seo' ) ],
	];
	return (
		<section className="scvx-dash__breakdown" aria-labelledby="scvx-dash-area-title">
			<h2 id="scvx-dash-area-title" className="scvx-dash__score-title">{ __( 'Score by area', 'scanvexa-seo' ) }</h2>
			<ul className="scvx-dash__areas">
				{ areas.map( ( [ key, label ] ) => {
					const score = categories[ key ];
					return (
						<li key={ key }>
							<a href={ issuesUrl( { category: key } ) }>
								<span>{ label }</span>
								<span className="scvx-dash__area-track" aria-hidden="true">
									{ score != null && <span style={ { inlineSize: `${ Math.min( 100, Math.max( 0, score ) ) }%` } } /> }
								</span>
								<strong>{ score ?? __( 'Not measured', 'scanvexa-seo' ) }</strong>
							</a>
						</li>
					);
				} ) }
			</ul>
		</section>
	);
}

export default function Dashboard( { config } ) {
	useReturnStatus();
	const fetched = useFetch( 'overview' );
	let { data } = fetched;
	const { error, reload } = fetched;
	const canScan = config.can ? config.can.run_scan !== false : true;

	const dashboardPage = pageOf( config, 'dashboard' );
	const settingsPage = pageOf( config, 'settings' );
	const settingsUrl = ( tab ) => adminUrl( settingsPage, { tab } );
	const issuesUrl = ( extra = {} ) => adminUrl( dashboardPage, { view: 'issues', ...extra } );

	if ( error && ! data ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}
	const pending = ! data;
	data = data || {};

	const summary = data.summary || {};
	const overall = summary.overall ?? null;
	const categories = summary.categories || {};
	const bySeverity = summary.issues_by_severity || {};
	const issueCount = ( bySeverity.high || 0 ) + ( bySeverity.medium || 0 ) + ( bySeverity.low || 0 );
	const lastScan = summary.last_scan_at || null;
	const geo = data.geo;
	const cron = data.cron || {};
	const history = data.history || [];
	const lastCompleted = history.find( ( scan ) => scan.status === 'completed' );

	let lastLine = __( 'No scan yet', 'scanvexa-seo' );
	if ( data.scan_running ) {
		lastLine = sprintf(
			/* translators: %s: number of pages still waiting to be scanned */
			__( 'Scan in progress: %s pages remaining', 'scanvexa-seo' ),
			data.scan_remaining
		);
	} else if ( lastScan ) {
		/* translators: %s: human-readable time since last scan */
		lastLine = sprintf( __( 'Last scanned %s ago', 'scanvexa-seo' ), data.last_scan_ago );
		if ( lastCompleted ) {
			lastLine += ' · ' + sprintf(
				/* translators: %d: number of pages checked by the last completed scan */
				_n( '%d page scanned', '%d pages scanned', lastCompleted.processed, 'scanvexa-seo' ),
				lastCompleted.processed
			);
		}
	}

	return (
		<div className="scvx-dash">
			<section className="scvx-card scvx-dash__overview" aria-labelledby="scvx-dash-title">
				<header className="scvx-dash__header">
					<div>
						<h1 id="scvx-dash-title" className="scvx-dash__title">{ __( 'Dashboard', 'scanvexa-seo' ) }</h1>
						<p className="scvx-dash__meta">{ pending ? <Skeleton width="16ch" height="1em" /> : lastLine }</p>
					</div>
					<ScanControl data={ data } canScan={ canScan } primary={ overall === null || ! issueCount } onDone={ reload } />
				</header>

				{ overall !== null ? (
					<div className="scvx-dash__summary scvx-dash__summary--scanned">
						<div className="scvx-dash__priority">
							<HealthScore overall={ overall } />
							<NextFix bySeverity={ bySeverity } total={ issueCount } issuesUrl={ issuesUrl } primary={ ! data.scan_running } />
						</div>
						<AreaScores categories={ categories } issuesUrl={ issuesUrl } />
					</div>
				) : (
					<div className="scvx-dash__summary">
						{ pending ? (
							<div role="status">
								<span className="screen-reader-text">{ __( 'Loading SEO overview…', 'scanvexa-seo' ) }</span>
								<Skeleton width="14ch" />
							</div>
						) : (
							<p className="scvx-dash__score-label">
								{ data.scan_running || ! canScan
									? __( 'Your score will appear when the first scan finishes.', 'scanvexa-seo' )
									: __( 'Run a scan to see your SEO score and what to fix first.', 'scanvexa-seo' ) }
							</p>
						) }
					</div>
				) }
			</section>

			{ ! pending && (
				<>
					<details className="scvx-dash__details" name="scvx-reports">
						<summary>
							{ __( 'AI search & integrations', 'scanvexa-seo' ) }
							<ChevronIcon size={ 18 } />
						</summary>
						<div className="scvx-dash__details-body">
							<div className="scvx-dash__row">
								{ geo ? (
									<GeoCard geo={ geo } issuesUrl={ issuesUrl } settingsUrl={ settingsUrl } />
								) : (
									<Card title={ __( 'AI search readiness', 'scanvexa-seo' ) } className="scvx-dash__span-7">
										<p className="scvx-field__help">{ __( 'After a scan, this shows how easily AI assistants can read and quote your pages.', 'scanvexa-seo' ) }</p>
									</Card>
								) }
								<IntegrationsCard data={ data } settingsUrl={ settingsUrl } />
							</div>
						</div>
					</details>
					<details className="scvx-dash__details" name="scvx-reports">
						<summary>
							{ __( 'Scan history & schedule', 'scanvexa-seo' ) }
							<ChevronIcon size={ 18 } />
						</summary>
						<div className="scvx-dash__details-body">
							<div className="scvx-dash__row">
								<Trend trend={ data.trend || [] } />
								<HistoryCard history={ history } activity={ data.activity || [] } />
							</div>
							<div>
								<CronBadge cron={ cron } href={ settingsUrl( 'advanced' ) } />
							</div>
						</div>
					</details>
				</>
			) }
		</div>
	);
}
