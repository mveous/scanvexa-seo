/** SEO dashboard and scan controls. */
import { useCallback, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../api';
import { adminUrl } from '../../app/router';
import { useToast } from '../../components/toasts';
import { Button, ErrorBox, Skeleton } from '../../components/ui';
import { IntegrationsGrid, NextFix } from './Cards';
import useReturnStatus from '../google/useReturnStatus';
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

function ScanControl( { data, canScan, primary, onDone, issuesUrl } ) {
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
				<progress
					max={ scan.total || 1 }
					value={ known ? scan.done : undefined }
					aria-label={ __( 'Scan progress', 'scanvexa-seo' ) }
				/>
			</div>
		);
	}

	if ( ! canScan ) {
		return null;
	}

	if ( data.scan_category ) {
		return (
			<a
				className="scvx-button scvx-button--secondary"
				href={ issuesUrl( { category: data.scan_category } ) }
			>
				{ __( 'Resume category scan', 'scanvexa-seo' ) }
			</a>
		);
	}

	if ( asking ) {
		return (
			<div
				className="scvx-confirm"
				role="group"
				aria-label={ __( 'Confirm scan', 'scanvexa-seo' ) }
			>
				<span className="scvx-field__help">
					{ __(
						'Scan every published page now? This only reads your own site.',
						'scanvexa-seo'
					) }
				</span>
				<Button
					primary
					autoFocus
					onClick={ () => {
						setAsking( false );
						scan.start();
					} }
				>
					{ resume
						? __( 'Resume scan', 'scanvexa-seo' )
						: __( 'Start scan', 'scanvexa-seo' ) }
				</Button>
				<Button onClick={ () => setAsking( false ) }>
					{ __( 'Cancel', 'scanvexa-seo' ) }
				</Button>
			</div>
		);
	}

	return (
		<>
			<Button
				primary={ primary || resume }
				id="scvx-run-scan"
				onClick={ () => setAsking( true ) }
			>
				{ resume
					? __( 'Resume SEO Scan', 'scanvexa-seo' )
					: __( 'Run SEO Scan', 'scanvexa-seo' ) }
			</Button>
			{ scan.error && (
				<p className="scvx-field__help" role="alert">
					{ scan.error }
				</p>
			) }
		</>
	);
}

function HealthScore( { overall } ) {
	const tones = {
		good: __( 'Good', 'scanvexa-seo' ),
		ok: __( 'Needs work', 'scanvexa-seo' ),
		poor: __( 'Poor', 'scanvexa-seo' ),
	};
	return (
		<div className="scvx-dash__health">
			<div
				className="scvx-score-ring"
				style={ { '--score': overall } }
				role="img"
				aria-label={ sprintf(
					/* translators: %d: score out of 100 */ __(
						'Health score %d out of 100',
						'scanvexa-seo'
					),
					overall
				) }
			>
				<span className="scvx-score-ring__value">{ overall }</span>
			</div>
			<div>
				<h2 className="scvx-dash__score-title">
					{ __( 'SEO health score', 'scanvexa-seo' ) }
				</h2>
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
			<h2 id="scvx-dash-area-title" className="scvx-dash__score-title">
				{ __( 'Score by area', 'scanvexa-seo' ) }
			</h2>
			<ul className="scvx-dash__areas">
				{ areas.map( ( [ key, label ] ) => {
					const score = categories[ key ];
					return (
						<li key={ key }>
							<a href={ issuesUrl( { category: key } ) }>
								<span>{ label }</span>
								<span className="scvx-dash__area-track" aria-hidden="true">
									{ score != null && (
										<span
											style={ {
												inlineSize: `${ Math.min(
													100,
													Math.max( 0, score )
												) }%`,
											} }
										/>
									) }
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
	const { error, loading, reload } = fetched;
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
	const issueCount =
		( bySeverity.high || 0 ) + ( bySeverity.medium || 0 ) + ( bySeverity.low || 0 );
	const lastScan = summary.last_scan_at || null;
	const pagesScanned = summary.items_scanned;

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
		if ( Number.isInteger( pagesScanned ) ) {
			lastLine +=
				' · ' +
				sprintf(
					/* translators: %d: number of pages checked by the last completed scan */
					_n( '%d page scanned', '%d pages scanned', pagesScanned, 'scanvexa-seo' ),
					pagesScanned
				);
		}
	}

	return (
		<div className="scvx-dash">
			<section className="scvx-card scvx-dash__overview" aria-labelledby="scvx-dash-title">
				<header className="scvx-dash__header">
					<div>
						<h1 id="scvx-dash-title" className="scvx-dash__title">
							{ __( 'Dashboard', 'scanvexa-seo' ) }
						</h1>
						<p className="scvx-dash__meta">
							{ loading ? <Skeleton width="16ch" height="1em" /> : lastLine }
						</p>
					</div>
					<ScanControl
						data={ data }
						canScan={ canScan }
						primary={ overall === null || ! issueCount }
						onDone={ reload }
						issuesUrl={ issuesUrl }
					/>
				</header>

				{ overall !== null ? (
					<div className="scvx-dash__summary scvx-dash__summary--scanned">
						<div className="scvx-dash__priority">
							<HealthScore overall={ overall } />
							<NextFix
								bySeverity={ bySeverity }
								total={ issueCount }
								issuesUrl={ issuesUrl }
								primary={ ! data.scan_running }
							/>
						</div>
						<AreaScores categories={ categories } issuesUrl={ issuesUrl } />
					</div>
				) : (
					<div className="scvx-dash__summary">
						{ pending ? (
							<div role="status">
								<span className="screen-reader-text">
									{ __( 'Loading SEO overview…', 'scanvexa-seo' ) }
								</span>
								<Skeleton width="14ch" />
							</div>
						) : (
							<p className="scvx-dash__score-label">
								{ data.scan_running || ! canScan
									? __(
											'Your score will appear when the first scan finishes.',
											'scanvexa-seo'
									  )
									: __(
											'Run a scan to see your SEO score and what to fix first.',
											'scanvexa-seo'
									  ) }
							</p>
						) }
					</div>
				) }
			</section>

			{ ! pending && <IntegrationsGrid data={ data } settingsUrl={ settingsUrl } /> }
		</div>
	);
}
