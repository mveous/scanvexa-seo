/**
 * Dashboard: health score, status chips, next steps, score by area, overview
 * and history. Data comes from GET scvx/v1/overview (same services as the
 * classic view); the scan runs in batches through POST scvx/v1/scan.
 */
import { useCallback, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../api';
import { adminUrl } from '../../app/router';
import { useToast } from '../../components/toasts';
import { DashIcon } from '../../components/icons';
import { Badge, Button, Card, Chip, Empty, ErrorBox, Masonry, Skeleton } from '../../components/ui';
import { ActivityCard, GeoCard, GoogleCard, HistoryCard, ProblemsCard, UsageCard } from './Cards';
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

function ScanControl( { data, canScan, onDone } ) {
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
				<Button primary large loading disabled>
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
			<Button primary large id="scvx-run-scan" icon="search" onClick={ () => setAsking( true ) }>
				{ resume ? __( 'Resume SEO Scan', 'scanvexa-seo' ) : __( 'Run SEO Scan', 'scanvexa-seo' ) }
			</Button>
			{ scan.error && <p className="scvx-field__help" role="alert">{ scan.error }</p> }
		</>
	);
}


const AREA_ICONS = { technical: 'code', on_page: 'file', content: 'edit', schema: 'share', images: 'layers' };
const TONE_LABEL = () => ( { good: __( 'Good', 'scanvexa-seo' ), ok: __( 'Needs work', 'scanvexa-seo' ), poor: __( 'Poor', 'scanvexa-seo' ) } );

/** A card whose title is known up front; the body fills in when the data arrives. */
function PendingCard( { title } ) {
	return (
		<Card title={ title }>
			<div role="status" aria-busy="true">
				<span className="screen-reader-text">{ __( 'Loading…', 'scanvexa-seo' ) }</span>
				<Skeleton />
				<Skeleton className="scvx-skel--short" />
			</div>
		</Card>
	);
}

/** One plain sentence about the state of the site. */
function verdictFor( overall, high, running ) {
	if ( running ) {
		return __( 'A scan is running. Your score updates when it finishes.', 'scanvexa-seo' );
	}
	if ( overall === null ) {
		return __( 'Run your first scan to see how search engines read your site.', 'scanvexa-seo' );
	}
	if ( overall >= 80 ) {
		return high > 0 ? __( 'Your site is in good shape, with a few important fixes left.', 'scanvexa-seo' ) : __( 'Your site is in good shape. Keep it that way with regular scans.', 'scanvexa-seo' );
	}
	if ( overall >= 50 ) {
		return __( 'Your site is doing okay, but there is room to improve.', 'scanvexa-seo' );
	}
	return __( 'Your site needs attention. Start with the steps below.', 'scanvexa-seo' );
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
	const bySeverity = summary.issues_by_severity || { high: 0, medium: 0, low: 0 };
	const lastScan = summary.last_scan_at || null;
	const geo = data.geo;
	const cron = data.cron || {};

	const steps = [];
	if ( ! lastScan && ! data.scan_running ) {
		steps.push( { icon: 'search', priority: 'high', title: __( 'Run your first scan', 'scanvexa-seo' ), why: __( 'It checks every published page and builds your health score.', 'scanvexa-seo' ), href: '#scvx-run-scan', label: __( 'Go to scan button', 'scanvexa-seo' ) } );
	}
	if ( bySeverity.high > 0 ) {
		steps.push( {
			icon: 'alert',
			priority: 'high',
			title: sprintf(
				/* translators: %d: number of high-severity issues */
				_n( 'Fix %d high-priority issue', 'Fix %d high-priority issues', bySeverity.high, 'scanvexa-seo' ),
				bySeverity.high
			),
			why: __( 'These have the biggest effect on how your pages appear in search.', 'scanvexa-seo' ),
			href: issuesUrl( { severity: 'high' } ),
			label: __( 'View issues', 'scanvexa-seo' ),
		} );
	}
	if ( ! data.ai_configured ) {
		steps.push( { icon: 'sparkles', priority: 'medium', title: __( 'Connect an AI provider', 'scanvexa-seo' ), why: __( 'Generate titles, descriptions and ALT text with your own API key.', 'scanvexa-seo' ), href: settingsUrl( 'ai' ), label: __( 'Connect', 'scanvexa-seo' ) } );
	}
	if ( ! data.google_connected ) {
		steps.push( { icon: 'chart', priority: 'medium', title: __( 'Connect Google', 'scanvexa-seo' ), why: __( 'See real clicks, queries, page views and speed alongside your scan results.', 'scanvexa-seo' ), href: settingsUrl( 'google' ), label: __( 'Set up', 'scanvexa-seo' ) } );
	}
	if ( geo && geo.robots && geo.robots.summary && geo.robots.summary.status === 'fail' ) {
		steps.push( { icon: 'shield', priority: 'low', title: __( 'Review your robots.txt', 'scanvexa-seo' ), why: __( 'It blocks AI search crawlers from your whole site. Keep it if that is intended.', 'scanvexa-seo' ), href: settingsUrl( 'tools' ), label: __( 'Open tools', 'scanvexa-seo' ) } );
	}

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
	}
	const verdict = verdictFor( overall, bySeverity.high, data.scan_running );
	const tones = TONE_LABEL();

	const areas = [
		[ 'technical', __( 'Technical SEO', 'scanvexa-seo' ) ],
		[ 'on_page', __( 'On-Page SEO', 'scanvexa-seo' ) ],
		[ 'content', __( 'Content', 'scanvexa-seo' ) ],
		[ 'schema', __( 'Schema', 'scanvexa-seo' ) ],
		[ 'images', __( 'Images', 'scanvexa-seo' ) ],
	];

	return (
		<div className="scvx-dash">
			<div className="scvx-hero">
				<div className="scvx-hero__score">
					<div
						className="scvx-score-ring"
						style={ { '--score': overall ?? 0 } }
						role="img"
						aria-busy={ pending } aria-label={ pending ? __( 'Loading health score', 'scanvexa-seo' ) : overall === null ? __( 'No health score yet', 'scanvexa-seo' ) : sprintf( /* translators: %d: score out of 100 */ __( 'Health score %d out of 100', 'scanvexa-seo' ), overall ) }
					>
						<span className="scvx-score-ring__value">{ pending ? <Skeleton width="2ch" height="1em" /> : overall === null ? '—' : overall }</span>
					</div>
					<div className="scvx-hero__body">
						<p className="scvx-dash__eyebrow">{ __( 'SEO health score', 'scanvexa-seo' ) }</p>
						<h1 className="scvx-hero__title">{ pending ? __( 'Your site’s SEO health', 'scanvexa-seo' ) : verdict }</h1>
						<p className="scvx-hero__subtitle scvx-dash__meta"><DashIcon name="clock" size={ 14 } /> { pending ? <Skeleton width="12ch" height="1em" /> : lastLine }</p>
						<ul className="scvx-chips" aria-label={ __( 'Status', 'scanvexa-seo' ) }>
							{ pending && <li><Skeleton width="9rem" height="1.6rem" /></li> }
							{ ! pending && <li><a href={ settingsUrl( 'ai' ) } className="scvx-chip-link"><Chip tone={ data.ai_configured ? 'ok' : 'off' } icon={ data.ai_configured ? 'yes-alt' : 'minus' }>{ data.ai_configured ? __( 'AI provider connected', 'scanvexa-seo' ) : __( 'AI not connected', 'scanvexa-seo' ) }</Chip></a></li> }
							{ ! pending && <li><a href={ settingsUrl( 'google' ) } className="scvx-chip-link"><Chip tone={ data.google_connected ? 'ok' : 'off' } icon={ data.google_connected ? 'yes-alt' : 'minus' }>{ data.google_connected ? __( 'Google connected', 'scanvexa-seo' ) : __( 'Google not connected', 'scanvexa-seo' ) }</Chip></a></li> }
							{ 'auto_scans' in cron && (
								<li>
									<a href={ settingsUrl( 'advanced' ) } className="scvx-chip-link">
										{ ! cron.auto_scans && <Chip icon="minus">{ __( 'Automatic scans off', 'scanvexa-seo' ) }</Chip> }
										{ cron.auto_scans && cron.window_paused && (
											<Chip tone="warn" icon="clock">
												{ /* translators: %s: date and time the scan window opens */ sprintf( __( 'Scans paused until %s', 'scanvexa-seo' ), cron.window_opens_at ) }
											</Chip>
										) }
										{ cron.auto_scans && ! cron.window_paused && cron.stalled && <Chip tone="warn" icon="warning">{ __( 'WP-Cron looks stalled', 'scanvexa-seo' ) }</Chip> }
										{ cron.auto_scans && ! cron.window_paused && ! cron.stalled && <Chip tone="ok" icon="update">{ __( 'Automatic scans on', 'scanvexa-seo' ) }</Chip> }
									</a>
								</li>
							) }
							{ geo && geo.score !== null && (
								<li><Chip icon="chart-bar">{ /* translators: %d: AI-search readiness score */ sprintf( __( 'AI-search readiness %d', 'scanvexa-seo' ), geo.score ) }</Chip></li>
							) }
						</ul>
					</div>
				</div>
				<div className="scvx-hero__actions">
					<ScanControl data={ data } canScan={ canScan } onDone={ reload } />
					<a className="scvx-link" href={ issuesUrl() }>{ __( 'View all issues', 'scanvexa-seo' ) } →</a>
				</div>
			</div>

			{ ! pending && steps.length > 0 && (
				<>
					<h2 className="scvx-section-heading">{ __( 'Next steps', 'scanvexa-seo' ) }</h2>
					<ul className="scvx-dash__steps">
						{ steps.slice( 0, 4 ).map( ( step ) => (
							<li key={ step.title } className="scvx-dash__step">
								<span className={ `scvx-dash__step-icon scvx-dash__step-icon--${ step.priority }` }><DashIcon name={ step.icon } size={ 18 } /></span>
								<span className="scvx-dash__step-text">
									<span className="scvx-dash__step-title">
										{ step.title }{ ' ' }
										<Badge tone={ step.priority === 'high' ? 'danger' : step.priority === 'medium' ? 'warn' : 'info' }>
											{ step.priority === 'high' ? __( 'High priority', 'scanvexa-seo' ) : step.priority === 'medium' ? __( 'Recommended', 'scanvexa-seo' ) : __( 'Optional', 'scanvexa-seo' ) }
										</Badge>
									</span>
									<span className="scvx-dash__step-why">{ step.why }</span>
								</span>
								<a className="scvx-button scvx-button--secondary" href={ step.href }>{ step.label }</a>
							</li>
						) ) }
					</ul>
				</>
			) }

			<h2 className="scvx-section-heading">{ __( 'Score by area', 'scanvexa-seo' ) }</h2>
			{ pending ? (
				<div className="scvx-dash__tiles">
					{ areas.map( ( [ key, label ] ) => (
						<span key={ key } className="scvx-dash__tile">
							<span className="scvx-dash__tile-label"><DashIcon name={ AREA_ICONS[ key ] } size={ 16 } />{ label }</span>
							<Skeleton width="3ch" height="1.6em" />
						</span>
					) ) }
				</div>
			) : overall === null ? (
				<Card cta>
					<Empty
						icon="search"
						title={ __( 'Your scores will appear here', 'scanvexa-seo' ) }
						action={ canScan && ! data.scan_running ? <a className="scvx-button scvx-button--primary" href="#scvx-run-scan">{ __( 'Go to scan button', 'scanvexa-seo' ) }</a> : null }
					>
						{ data.scan_running
							? __( 'The first scan is running. Scores for technical SEO, on-page SEO, content, schema and images show up when it finishes.', 'scanvexa-seo' )
							: __( 'Run a scan to check every published page. You get a health score plus a score for technical SEO, on-page SEO, content, schema and images. Scanning only reads your own site.', 'scanvexa-seo' ) }
					</Empty>
				</Card>
			) : (
				<div className="scvx-dash__tiles">
					{ areas.map( ( [ key, label ] ) => {
						const value = categories[ key ] === undefined || categories[ key ] === null ? null : Number( categories[ key ] );
						const tone = band( value );
						return (
							<a key={ key } className={ `scvx-dash__tile${ tone ? ` scvx-dash__tile--${ tone }` : '' }` } href={ issuesUrl( { category: key } ) }>
								<span className="scvx-dash__tile-label"><DashIcon name={ AREA_ICONS[ key ] } size={ 16 } />{ label }</span>
								<span className="scvx-dash__tile-value">{ value === null ? '—' : value }</span>
								<span className="scvx-dash__tile-hint">{ value === null ? __( 'Not measured yet', 'scanvexa-seo' ) : tones[ tone ] }</span>
								{ value !== null && <span className="scvx-dash__tile-bar"><span style={ { inlineSize: `${ Math.min( 100, Math.max( 0, value ) ) }%` } } /></span> }
							</a>
						);
					} ) }
				</div>
			) }

			<h2 className="scvx-section-heading">{ __( 'Overview', 'scanvexa-seo' ) }</h2>
			<Masonry minWidth={ 480 }>
				{ /* Tallest card first: with two columns the shorter cards then stack against it and both columns end level. */ }
				{ pending ? (
					<>
						<PendingCard title={ __( 'AI-search readiness', 'scanvexa-seo' ) } />
						<PendingCard title={ __( 'Problems found', 'scanvexa-seo' ) } />
						<PendingCard title={ __( 'Google Search Console', 'scanvexa-seo' ) } />
						<PendingCard title={ __( 'AI usage (last 30 days)', 'scanvexa-seo' ) } />
					</>
				) : (
					<>
						{ geo && <GeoCard geo={ geo } issuesUrl={ issuesUrl } /> }
						<ProblemsCard bySeverity={ bySeverity } issuesUrl={ issuesUrl } scanned={ overall !== null } />
						<GoogleCard data={ data } connected={ data.google_connected } settingsUrl={ settingsUrl } />
						<UsageCard usage={ data.usage } configured={ data.ai_configured } settingsUrl={ settingsUrl } />
					</>
				) }
			</Masonry>

			<h2 className="scvx-section-heading">{ __( 'History', 'scanvexa-seo' ) }</h2>
			<Masonry minWidth={ 480 }>
				{ pending ? (
					<>
						<PendingCard title={ __( 'Score trend', 'scanvexa-seo' ) } />
						<PendingCard title={ __( 'Recent scans', 'scanvexa-seo' ) } />
						<PendingCard title={ __( 'Recent activity', 'scanvexa-seo' ) } />
					</>
				) : (
					<>
						<Trend trend={ data.trend || [] } />
						<HistoryCard history={ data.history || [] } />
						<ActivityCard activity={ data.activity || [] } />
					</>
				) }
			</Masonry>
		</div>
	);
}
