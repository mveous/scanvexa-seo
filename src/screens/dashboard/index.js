/**
 * Dashboard: a page header with the scan control, then three rows —
 * health score + score by area | problems found and the first step,
 * AI-search readiness | optional integrations, score trend | recent scans.
 * Data comes from GET scvx/v1/overview; the scan runs in batches through
 * POST scvx/v1/scan.
 */
import { useCallback, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../api';
import { adminUrl } from '../../app/router';
import { useToast } from '../../components/toasts';
import { DashIcon } from '../../components/icons';
import { Button, Card, Empty, ErrorBox, Skeleton } from '../../components/ui';
import { GeoCard, HistoryCard, IntegrationsCard, ProblemsCard } from './Cards';
import useReturnStatus from '../google/useReturnStatus';
import Trend from './Trend';
import './style.css';
import useScan from './useScan';

export const band = ( score ) => {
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
			<Button primary id="scvx-run-scan" onClick={ () => setAsking( true ) }>
				<DashIcon name="search" size={ 16 } />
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

const AREA_ICONS = { technical: 'code', on_page: 'file', content: 'edit', schema: 'share', images: 'layers' };
const TONE_LABEL = () => ( { good: __( 'Good', 'scanvexa-seo' ), ok: __( 'Needs work', 'scanvexa-seo' ), poor: __( 'Poor', 'scanvexa-seo' ) } );
const BAND_BADGE = () => ( {
	good: __( 'Good', 'scanvexa-seo' ),
	ok: __( 'Fair · Room to grow', 'scanvexa-seo' ),
	poor: __( 'Poor · Needs attention', 'scanvexa-seo' ),
} );

/** A card whose title is known up front; the body fills in when the data arrives. */
function PendingCard( { title, className } ) {
	return (
		<Card title={ title } className={ className }>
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
		return __( 'Your site is doing okay, with clear room to improve.', 'scanvexa-seo' );
	}
	return __( 'Your site needs attention. Start with the high-priority fixes.', 'scanvexa-seo' );
}

/** Which area to point at: the lowest measured one, if it is below "good". */
function weakestArea( categories, areas ) {
	let weakest = null;
	areas.forEach( ( [ key, label ] ) => {
		const value = categories[ key ];
		if ( value === undefined || value === null ) {
			return;
		}
		if ( ! weakest || Number( value ) < weakest.value ) {
			weakest = { key, label, value: Number( value ) };
		}
	} );
	return weakest && weakest.value < 80 ? weakest : null;
}

function HealthCard( { pending, data, overall, categories, bySeverity, areas, issuesUrl, canScan } ) {
	const tones = TONE_LABEL();
	const tone = band( overall );
	const verdict = verdictFor( overall, bySeverity.high, data.scan_running );
	const weakest = overall === null ? null : weakestArea( categories, areas );

	let hint = '';
	if ( weakest && bySeverity.high > 0 ) {
		hint = sprintf(
			/* translators: 1: area name, 2: area score, 3: number of high-priority issues */
			_n(
				'Fixing your %1$s (%2$d) and %3$d high-priority issue will give you the fastest improvement.',
				'Fixing your %1$s (%2$d) and %3$d high-priority issues will give you the fastest improvement.',
				bySeverity.high,
				'scanvexa-seo'
			),
			weakest.label,
			weakest.value,
			bySeverity.high
		);
	} else if ( weakest ) {
		/* translators: 1: area name, 2: area score */
		hint = sprintf( __( 'Your %1$s score (%2$d) is the best place to start.', 'scanvexa-seo' ), weakest.label, weakest.value );
	} else if ( bySeverity.high > 0 ) {
		/* translators: %d: number of high-priority issues */
		hint = sprintf( _n( 'Fix %d high-priority issue for the biggest improvement.', 'Fix %d high-priority issues for the biggest improvement.', bySeverity.high, 'scanvexa-seo' ), bySeverity.high );
	}

	return (
		<section className="scvx-card scvx-dash__health scvx-dash__span-8">
			<div className="scvx-dash__health-top">
				<div
					className={ `scvx-score-ring${ tone ? ` scvx-score-ring--${ tone }` : '' }` }
					style={ { '--score': overall ?? 0 } }
					role="img"
					aria-busy={ pending }
					aria-label={ pending ? __( 'Loading health score', 'scanvexa-seo' ) : overall === null ? __( 'No health score yet', 'scanvexa-seo' ) : sprintf( /* translators: %d: score out of 100 */ __( 'Health score %d out of 100', 'scanvexa-seo' ), overall ) }
				>
					<span className="scvx-score-ring__value">{ pending ? <Skeleton width="2ch" height="1em" /> : overall === null ? '—' : overall }</span>
				</div>
				<div className="scvx-dash__health-text">
					<div className="scvx-dash__health-eyebrow">
						<span className="scvx-dash__eyebrow">{ __( 'SEO health score', 'scanvexa-seo' ) }</span>
						{ tone && (
							<span className={ `scvx-status-pill scvx-status-pill--${ tone === 'good' ? 'ok' : tone === 'ok' ? 'warn' : 'danger' }` }>
								<DashIcon name={ tone === 'good' ? 'check' : 'alert' } size={ 14 } />
								{ BAND_BADGE()[ tone ] }
							</span>
						) }
					</div>
					<h2 className="scvx-dash__verdict">{ pending ? __( 'Your site’s SEO health', 'scanvexa-seo' ) : verdict }</h2>
					{ ! pending && hint && <p className="scvx-dash__hint">{ hint }</p> }
				</div>
			</div>

			<div className="scvx-dash__areas">
				<div className="scvx-dash__areas-head">
					<h3 className="scvx-card__title">{ __( 'Score by area', 'scanvexa-seo' ) }</h3>
					{ ! pending && overall !== null && <span className="scvx-field__help">{ __( 'Select an area to see its issues', 'scanvexa-seo' ) }</span> }
				</div>
				{ ! pending && overall === null ? (
					<Empty
						icon="search"
						title={ __( 'Your scores will appear here', 'scanvexa-seo' ) }
						action={ canScan && ! data.scan_running ? <a className="scvx-button scvx-button--primary" href="#scvx-run-scan">{ __( 'Go to scan button', 'scanvexa-seo' ) }</a> : null }
					>
						{ data.scan_running
							? __( 'The first scan is running. Scores for technical SEO, on-page SEO, content, schema and images show up when it finishes.', 'scanvexa-seo' )
							: __( 'Run a scan to check every published page. You get a health score plus a score for technical SEO, on-page SEO, content, schema and images. Scanning only reads your own site.', 'scanvexa-seo' ) }
					</Empty>
				) : (
					<div className="scvx-dash__tiles">
						{ areas.map( ( [ key, label ] ) => {
							if ( pending ) {
								return (
									<span key={ key } className="scvx-dash__tile">
										<span className="scvx-dash__tile-label">{ label }<DashIcon name={ AREA_ICONS[ key ] } size={ 15 } /></span>
										<Skeleton width="3ch" height="1.6em" />
									</span>
								);
							}
							const value = categories[ key ] === undefined || categories[ key ] === null ? null : Number( categories[ key ] );
							const areaTone = band( value );
							return (
								<a key={ key } className={ `scvx-dash__tile${ areaTone ? ` scvx-dash__tile--${ areaTone }` : '' }` } href={ issuesUrl( { category: key } ) }>
									<span className="scvx-dash__tile-label">{ label }<DashIcon name={ AREA_ICONS[ key ] } size={ 15 } /></span>
									<span className="scvx-dash__tile-value">{ value === null ? '—' : value }</span>
									<span className="scvx-dash__tile-bar">{ value !== null && <span style={ { inlineSize: `${ Math.min( 100, Math.max( 0, value ) ) }%` } } /> }</span>
									<span className="scvx-dash__tile-hint">{ value === null ? __( 'Not measured yet', 'scanvexa-seo' ) : tones[ areaTone ] }</span>
								</a>
							);
						} ) }
					</div>
				) }
			</div>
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
	const bySeverity = summary.issues_by_severity || { high: 0, medium: 0, low: 0 };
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

	const areas = [
		[ 'technical', __( 'Technical', 'scanvexa-seo' ) ],
		[ 'on_page', __( 'On-Page', 'scanvexa-seo' ) ],
		[ 'content', __( 'Content', 'scanvexa-seo' ) ],
		[ 'images', __( 'Images', 'scanvexa-seo' ) ],
		[ 'schema', __( 'Schema', 'scanvexa-seo' ) ],
	];

	return (
		<div className="scvx-dash">
			<header className="scvx-card scvx-dash__header">
				<div className="scvx-dash__header-text">
					<h1 className="scvx-dash__title">{ __( 'Dashboard', 'scanvexa-seo' ) }</h1>
					<p className="scvx-dash__meta">
						<DashIcon name="clock" size={ 14 } />
						{ pending ? <Skeleton width="16ch" height="1em" /> : lastLine }
					</p>
				</div>
				<div className="scvx-dash__header-actions">
					{ ! pending && <CronBadge cron={ cron } href={ settingsUrl( 'advanced' ) } /> }
					<ScanControl data={ data } canScan={ canScan } onDone={ reload } />
					<a className="scvx-icon-button" href={ settingsUrl( 'general' ) } aria-label={ __( 'Plugin settings', 'scanvexa-seo' ) }>
						<DashIcon name="settings" size={ 18 } />
					</a>
				</div>
			</header>

			<div className="scvx-dash__row">
				<HealthCard
					pending={ pending }
					data={ data }
					overall={ overall }
					categories={ categories }
					bySeverity={ bySeverity }
					areas={ areas }
					issuesUrl={ issuesUrl }
					canScan={ canScan }
				/>
				{ pending ? (
					<PendingCard title={ __( 'Problems found', 'scanvexa-seo' ) } className="scvx-dash__span-4" />
				) : (
					<ProblemsCard bySeverity={ bySeverity } issuesUrl={ issuesUrl } scanned={ overall !== null } />
				) }
			</div>

			<div className="scvx-dash__row">
				{ pending ? (
					<>
						<PendingCard title={ __( 'AI search readiness', 'scanvexa-seo' ) } className="scvx-dash__span-7" />
						<PendingCard title={ __( 'Optional integrations', 'scanvexa-seo' ) } className="scvx-dash__span-5" />
					</>
				) : (
					<>
						{ geo ? (
							<GeoCard geo={ geo } issuesUrl={ issuesUrl } settingsUrl={ settingsUrl } />
						) : (
							<Card title={ __( 'AI search readiness', 'scanvexa-seo' ) } className="scvx-dash__span-7">
								<p className="scvx-field__help">{ __( 'After a scan, this shows how easily AI assistants can read and quote your pages.', 'scanvexa-seo' ) }</p>
							</Card>
						) }
						<IntegrationsCard data={ data } settingsUrl={ settingsUrl } />
					</>
				) }
			</div>

			<div className="scvx-dash__row">
				{ pending ? (
					<>
						<PendingCard title={ __( 'Score trend', 'scanvexa-seo' ) } className="scvx-dash__span-5" />
						<PendingCard title={ __( 'Recent scans', 'scanvexa-seo' ) } className="scvx-dash__span-7" />
					</>
				) : (
					<>
						<Trend trend={ data.trend || [] } />
						<HistoryCard history={ history } activity={ data.activity || [] } />
					</>
				) }
			</div>
		</div>
	);
}
