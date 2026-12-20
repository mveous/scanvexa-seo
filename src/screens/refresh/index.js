/**
 * Content Refresh: posts that look stale or are losing search traffic, ranked
 * by refresh priority. Data comes from includes/Modules/ContentDecay/ContentDecayApi.php.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../api';
import { navigate, useParams } from '../../app/router';
import { Icon } from '../../components/icons';
import { useToast } from '../../components/toasts';
import {
	Badge,
	Button,
	Card,
	Chip,
	DataTable,
	Disclosure,
	Empty,
	ErrorBox,
	Grid,
	Loading,
	Notice,
	Pagination,
	SelectField,
	Stat,
	TextField,
} from '../../components/ui';
import './style.css';

const num = ( n ) => Number( n ).toLocaleString();
const fmtDate = ( iso ) => ( iso ? new Date( iso ).toLocaleDateString() : '—' );

/** "3 years ago" style age for a past ISO date. */
function ago( iso ) {
	const days = ( Date.now() - new Date( iso ).getTime() ) / 86400000;
	const rtf = new Intl.RelativeTimeFormat( undefined, { numeric: 'auto' } );
	if ( days >= 365 ) {
		return rtf.format( -Math.floor( days / 365 ), 'year' );
	}
	if ( days >= 30 ) {
		return rtf.format( -Math.floor( days / 30 ), 'month' );
	}
	if ( days >= 1 ) {
		return rtf.format( -Math.floor( days ), 'day' );
	}
	return rtf.format( 0, 'day' );
}

function SortHeader( { label, field, orderby, order } ) {
	const active = orderby === field;
	const next = active && order === 'desc' ? 'asc' : 'desc';
	let arrow = '';
	if ( active ) {
		arrow = order === 'asc' ? ' ↑' : ' ↓';
	}
	return (
		<Button
			variant="link"
			className="scvx-decay__sort"
			onClick={ () => navigate( { orderby: field, order: next, paged: '' } ) }
			aria-label={ sprintf(
				/* translators: %s: column name */
				__( 'Sort by %s', 'scanvexa-seo' ),
				label
			) }
		>
			{ label }
			{ arrow }
		</Button>
	);
}

function RiskBadge( { row } ) {
	const labels = {
		high: __( 'High', 'scanvexa-seo' ),
		medium: __( 'Medium', 'scanvexa-seo' ),
		low: __( 'Low', 'scanvexa-seo' ),
	};
	const icons = { high: 'alert', medium: 'bolt', low: 'check' };
	const score = Math.max( 0, Math.min( 100, Number( row.score ) || 0 ) );
	return (
		<span className={ `scvx-decay__risk scvx-decay__risk--${ row.level }` }>
			<span className="scvx-decay__risk-label">
				<Icon name={ icons[ row.level ] || 'info' } size={ 14 } />
				{ labels[ row.level ] }
				<strong>{ row.score }</strong>
			</span>
			<span className="scvx-decay__risk-bar" aria-hidden="true">
				<span style={ { inlineSize: `${ score }%` } } />
			</span>
		</span>
	);
}

export default function Refresh( { config } ) {
	const {
		view: rawView = 'active',
		level = '',
		type = '',
		s = '',
		paged = '1',
		orderby = 'score',
		order = 'desc',
	} = useParams();
	const view = rawView === 'hidden' ? 'hidden' : 'active';
	const page = Math.max( 1, parseInt( paged, 10 ) || 1 );
	const toast = useToast();
	const { data, loading, error, reload } = useFetch( 'refresh', {
		view,
		level,
		type,
		s,
		orderby,
		order,
		page,
	} );
	const [ q, setQ ] = useState( s );
	const [ progress, setProgress ] = useState( null );
	const [ rowBusy, setRowBusy ] = useState( 0 );
	const driving = useRef( false );
	const alive = useRef( true );
	useEffect( () => {
		setQ( s );
	}, [ s ] );
	useEffect(
		() => () => {
			alive.current = false;
		},
		[]
	);

	/** Drive the batched recalculation from the browser so we can show progress. */
	const drive = async ( restart ) => {
		if ( driving.current ) {
			return;
		}
		driving.current = true;
		setProgress( { seen: 0, total: ( data && data.running && data.running.total ) || 0 } );
		let first = restart;
		try {
			for ( let i = 0; i < 1000 && alive.current; i++ ) {
				const result = await api.post( 'refresh/recalc', { restart: first } );
				first = false;
				if ( ! result.more ) {
					break;
				}
				setProgress( { seen: result.seen, total: result.total } );
			}
			if ( alive.current ) {
				toast.success( __( 'Recalculated.', 'scanvexa-seo' ) );
				reload();
			}
		} catch ( err ) {
			toast.error( err.message );
		} finally {
			driving.current = false;
			if ( alive.current ) {
				setProgress( null );
			}
		}
	};

	// Pick up a run that was started elsewhere (or before a page reload).
	const resumable = !! ( data && data.running );
	useEffect( () => {
		if ( resumable ) {
			drive( false );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ resumable ] );

	if ( config.can && config.can.view_dashboard === false ) {
		return (
			<Notice status="error">
				{ __( 'You do not have permission to view this page.', 'scanvexa-seo' ) }
			</Notice>
		);
	}

	const act = async ( id, op, message ) => {
		setRowBusy( id );
		try {
			await api.post( 'refresh/post', { id, op } );
			toast.success( message );
			reload();
		} catch ( err ) {
			toast.error( err.message );
		} finally {
			setRowBusy( 0 );
		}
	};

	const running = progress !== null;
	let status = __(
		'Not calculated yet. It runs weekly, or press the button to run it now.',
		'scanvexa-seo'
	);
	if ( running ) {
		status = progress.total
			? sprintf(
					/* translators: 1: items checked so far, 2: total items */ __(
						'Checking… %1$s of %2$s items.',
						'scanvexa-seo'
					),
					num( progress.seen ),
					num( progress.total )
			  )
			: __( 'Checking…', 'scanvexa-seo' );
	} else if ( data && data.generated ) {
		status = sprintf(
			/* translators: 1: time ago, 2: number of posts checked */
			__( 'Last checked %1$s (%2$s items). Recalculated weekly.', 'scanvexa-seo' ),
			ago( data.generated ),
			num( data.scanned )
		);
	}

	const sortProps = { orderby, order };
	const columns = [
		{
			key: 'title',
			label: (
				<SortHeader
					label={ __( 'Title', 'scanvexa-seo' ) }
					field="title"
					{ ...sortProps }
				/>
			),
			render: ( row ) => (
				<>
					{ row.edit_url ? (
						<a className="row-title" href={ row.edit_url }>
							{ row.title || __( '(no title)', 'scanvexa-seo' ) }
						</a>
					) : (
						row.title
					) }
					{ row.declining && (
						<Badge tone="warn">{ __( 'Declining', 'scanvexa-seo' ) }</Badge>
					) }
				</>
			),
		},
		{ key: 'type', label: __( 'Type', 'scanvexa-seo' ), render: ( row ) => row.type_label },
		{
			key: 'modified',
			label: (
				<SortHeader
					label={ __( 'Last updated', 'scanvexa-seo' ) }
					field="updated"
					{ ...sortProps }
				/>
			),
			render: ( row ) => fmtDate( row.modified ),
		},
		{ key: 'age', label: __( 'Age', 'scanvexa-seo' ), render: ( row ) => ago( row.published ) },
		{
			key: 'score',
			label: (
				<SortHeader label={ __( 'Risk', 'scanvexa-seo' ) } field="score" { ...sortProps } />
			),
			render: ( row ) => <RiskBadge row={ row } />,
		},
		{
			key: 'reasons',
			label: __( 'Top reasons', 'scanvexa-seo' ),
			render: ( row ) => (
				<ul className="scvx-decay__reasons">
					{ row.reasons.map( ( reason ) => (
						<li key={ reason.key }>
							<Chip tone="warn">
								{ sprintf(
									/* translators: 1: reason, 2: points */ __(
										'%1$s (+%2$d)',
										'scanvexa-seo'
									),
									reason.label,
									reason.weight
								) }
							</Chip>
						</li>
					) ) }
				</ul>
			),
		},
		{
			key: 'clicks',
			label: (
				<SortHeader
					label={ __( 'Clicks change', 'scanvexa-seo' ) }
					field="clicks"
					{ ...sortProps }
				/>
			),
			render: ( row ) =>
				row.clicks_change === null ? (
					'—'
				) : (
					<span
						className={ row.clicks_change < 0 ? 'scvx-decay__down' : 'scvx-decay__up' }
					>
						{ `${ row.clicks_change > 0 ? '+' : '' }${ row.clicks_change.toLocaleString(
							undefined,
							{ maximumFractionDigits: 1 }
						) }%` }
					</span>
				),
		},
		{
			key: 'actions',
			label: <span className="screen-reader-text">{ __( 'Actions', 'scanvexa-seo' ) }</span>,
			render: ( row ) => (
				<div className="scvx-decay__actions">
					{ row.edit_url && (
						<a className="scvx-decay__edit" href={ row.edit_url }>
							<Icon name="edit" size={ 14 } />
							{ __( 'Edit post', 'scanvexa-seo' ) }
						</a>
					) }
					{ row.can_edit &&
						( row.hidden ? (
							<Button
								ghost
								disabled={ rowBusy === row.id }
								onClick={ () =>
									act(
										row.id,
										'restore',
										__( 'Restored to the list.', 'scanvexa-seo' )
									)
								}
							>
								{ __( 'Restore', 'scanvexa-seo' ) }
							</Button>
						) : (
							<>
								<Button
									ghost
									disabled={ rowBusy === row.id }
									title={ __( 'Hide for 90 days', 'scanvexa-seo' ) }
									onClick={ () =>
										act(
											row.id,
											'review',
											__(
												'Marked as reviewed. It is hidden for 90 days.',
												'scanvexa-seo'
											)
										)
									}
								>
									{ __( 'Mark reviewed', 'scanvexa-seo' ) }
								</Button>
								<Button
									ghost
									disabled={ rowBusy === row.id }
									title={ __( 'Never show again', 'scanvexa-seo' ) }
									onClick={ () =>
										act( row.id, 'dismiss', __( 'Dismissed.', 'scanvexa-seo' ) )
									}
								>
									{ __( 'Dismiss', 'scanvexa-seo' ) }
								</Button>
							</>
						) ) }
				</div>
			),
		},
	];

	const pill = ( key, label ) => (
		<a
			href="#scvx-refresh"
			className={ `scvx-decay__seg ${ view === key ? 'is-active' : '' }` }
			aria-current={ view === key ? 'true' : undefined }
			onClick={ ( event ) => {
				event.preventDefault();
				navigate( {
					view: key === 'active' ? '' : key,
					level: '',
					type: '',
					s: '',
					paged: '',
				} );
			} }
		>
			{ label }
		</a>
	);

	let emptyTitle = __( 'No content needs a refresh right now.', 'scanvexa-seo' );
	if ( data && ! data.generated ) {
		emptyTitle = __( 'Nothing calculated yet.', 'scanvexa-seo' );
	} else if ( view === 'hidden' ) {
		emptyTitle = __( 'Nothing snoozed or dismissed.', 'scanvexa-seo' );
	}

	return (
		<div className="scvx-decay">
			<Card
				title={ __( 'Content Refresh', 'scanvexa-seo' ) }
				description={ __( 'Find older content that may need an update.', 'scanvexa-seo' ) }
			>
				<div className="scvx-decay__recalc">
					<Button
						primary
						loading={ running }
						disabled={ running }
						onClick={ () => drive( true ) }
					>
						<Icon name="refresh" size={ 16 } />
						{ running
							? __( 'Recalculating…', 'scanvexa-seo' )
							: __( 'Recalculate now', 'scanvexa-seo' ) }
					</Button>
					<span className="scvx-decay__status" role="status">
						{ status }
					</span>
					{ running && progress.total > 0 && (
						<div
							className="scvx-progress scvx-decay__progress"
							role="progressbar"
							aria-valuemin={ 0 }
							aria-valuemax={ progress.total }
							aria-valuenow={ Math.min( progress.seen, progress.total ) }
							aria-label={ __( 'Recalculation progress', 'scanvexa-seo' ) }
						>
							<div
								className="scvx-progress__bar"
								style={ {
									inlineSize: `${ Math.round(
										( Math.min( progress.seen, progress.total ) /
											progress.total ) *
											100
									) }%`,
								} }
							/>
						</div>
					) }
				</div>
				{ data && <p className="scvx-field__help">{ data.gsc_note }</p> }
			</Card>

			{ error && <ErrorBox message={ error } onRetry={ reload } /> }
			{ ! data && loading && <Loading /> }

			{ data && (
				<>
					<Card>
						<div className="scvx-decay__toolbar">
							<div
								className="scvx-decay__segs"
								role="group"
								aria-label={ __( 'List view', 'scanvexa-seo' ) }
							>
								{ pill( 'active', __( 'To refresh', 'scanvexa-seo' ) ) }
								{ pill( 'hidden', __( 'Snoozed / dismissed', 'scanvexa-seo' ) ) }
							</div>
							<form
								className="scvx-decay__search"
								role="search"
								onSubmit={ ( event ) => {
									event.preventDefault();
									navigate( { s: q.trim(), paged: '' } );
								} }
							>
								<SelectField
									label={ __( 'Risk level', 'scanvexa-seo' ) }
									hideLabelFromVision
									value={ level }
									options={ [
										{
											value: '',
											label: __( 'All risk levels', 'scanvexa-seo' ),
										},
										{ value: 'high', label: __( 'High', 'scanvexa-seo' ) },
										{ value: 'medium', label: __( 'Medium', 'scanvexa-seo' ) },
										{ value: 'low', label: __( 'Low', 'scanvexa-seo' ) },
									] }
									onChange={ ( value ) =>
										navigate( { level: value, paged: '' } )
									}
								/>
								<SelectField
									label={ __( 'Content type', 'scanvexa-seo' ) }
									hideLabelFromVision
									value={ type }
									options={ [
										{ value: '', label: __( 'All types', 'scanvexa-seo' ) },
										...data.types.map( ( t ) => ( {
											value: t.value,
											label: t.label,
										} ) ),
									] }
									onChange={ ( value ) => navigate( { type: value, paged: '' } ) }
								/>
								<TextField
									label={ __( 'Search titles', 'scanvexa-seo' ) }
									hideLabelFromVision
									type="search"
									value={ q }
									placeholder={ __( 'Search title', 'scanvexa-seo' ) }
									onChange={ setQ }
								/>
								<Button type="submit">{ __( 'Filter', 'scanvexa-seo' ) }</Button>
							</form>
						</div>
						<DataTable
							columns={ columns }
							rows={ data.items }
							empty={
								<Empty
									icon={ view === 'hidden' ? 'eye' : 'check' }
									title={ emptyTitle }
									action={
										! data.generated ? (
											<Button
												primary
												disabled={ running }
												onClick={ () => drive( true ) }
											>
												{ __( 'Recalculate now', 'scanvexa-seo' ) }
											</Button>
										) : undefined
									}
								>
									{ __(
										'Pages that look stale or are losing search traffic will appear here after the next check.',
										'scanvexa-seo'
									) }
								</Empty>
							}
						/>
						<Pagination
							page={ page }
							total={ data.total }
							perPage={ data.per_page }
							onChange={ ( p ) => navigate( { paged: p } ) }
						/>
					</Card>
					<Disclosure title={ __( 'Refresh summary', 'scanvexa-seo' ) }>
						<Grid>
							<Stat
								icon="alert"
								label={ __( 'High risk', 'scanvexa-seo' ) }
								value={ num( data.counts.high ) }
								hint={ __( 'Score 60 or more', 'scanvexa-seo' ) }
								tone={ data.counts.high ? 'poor' : 'good' }
							/>
							<Stat
								icon="bolt"
								label={ __( 'Medium risk', 'scanvexa-seo' ) }
								value={ num( data.counts.medium ) }
								hint={ __( 'Score 35 to 59', 'scanvexa-seo' ) }
								tone={ data.counts.medium ? 'ok' : 'good' }
							/>
							<Stat
								icon="trend"
								label={ __( 'Declining in search', 'scanvexa-seo' ) }
								value={ num( data.declining ) }
								hint={ __( 'Clicks or impressions are down', 'scanvexa-seo' ) }
								tone={ data.declining ? 'poor' : undefined }
							/>
							<Stat
								icon="eye"
								label={ __( 'Snoozed or dismissed', 'scanvexa-seo' ) }
								value={ num( data.hidden ) }
								hint={ __( 'Hidden from the main list', 'scanvexa-seo' ) }
							/>
						</Grid>
					</Disclosure>
				</>
			) }
		</div>
	);
}
