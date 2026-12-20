/**
 * Redirects & 404s: redirect rules, the broken-URL (404) log and options.
 * Data comes from includes/Admin/Api/RedirectsApi.php.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../api';
import { navigate, useParams } from '../../app/router';
import { Icon } from '../../components/icons';
import { useToast } from '../../components/toasts';
import {
	Badge,
	Button,
	Card,
	ConfirmButton,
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
	SubTabs,
	TextArea,
	TextField,
	Toggle,
	selectedLabel,
} from '../../components/ui';
import './style.css';

const TABS = [ 'rules', 'log', 'options' ];
const TYPES = [
	{ value: '301', label: __( '301 Moved permanently', 'scanvexa-seo' ) },
	{ value: '302', label: __( '302 Found (temporary)', 'scanvexa-seo' ) },
	{ value: '307', label: __( '307 Temporary redirect', 'scanvexa-seo' ) },
	{ value: '308', label: __( '308 Permanent redirect', 'scanvexa-seo' ) },
	{ value: '410', label: __( '410 Gone (removed for good)', 'scanvexa-seo' ) },
];
const EMPTY_RULE = {
	id: 0,
	source_path: '',
	target_path: '',
	redirect_type: '301',
	match_type: 'exact',
	status: 'active',
};

const num = ( n ) => Number( n ).toLocaleString();

/** Relative time for an ISO date ("3 days ago"); a dash when empty. */
function ago( iso ) {
	if ( ! iso ) {
		return '—';
	}
	const seconds = Math.round( ( new Date( iso ).getTime() - Date.now() ) / 1000 );
	const rtf = new Intl.RelativeTimeFormat( undefined, { numeric: 'auto' } );
	const steps = [
		[ 'year', 31536000 ],
		[ 'month', 2592000 ],
		[ 'day', 86400 ],
		[ 'hour', 3600 ],
		[ 'minute', 60 ],
	];
	for ( const [ unit, size ] of steps ) {
		if ( Math.abs( seconds ) >= size ) {
			return rtf.format( Math.round( seconds / size ), unit );
		}
	}
	return rtf.format( 0, 'second' );
}

/** Runs a write: busy flag, error toast, optional success toast. Resolves to the result or null. */
function useDo() {
	const toast = useToast();
	const [ busy, setBusy ] = useState( false );
	const run = async ( fn, success ) => {
		setBusy( true );
		try {
			const result = await fn();
			if ( success ) {
				toast.success( typeof success === 'function' ? success( result ) : success );
			}
			return result === undefined ? true : result;
		} catch ( error ) {
			toast.error( error.message );
			return null;
		} finally {
			setBusy( false );
		}
	};
	return { busy, run };
}

/** A path in monospace with ellipsis and a copy button. */
function PathCell( { value, extra } ) {
	const toast = useToast();
	const copy = async () => {
		try {
			await window.navigator.clipboard.writeText( value );
			toast.success( __( 'Copied.', 'scanvexa-seo' ) );
		} catch ( err ) {
			toast.error(
				__( 'Could not copy. Select the text and copy it by hand.', 'scanvexa-seo' )
			);
		}
	};
	return (
		<span className="scvx-rd-path">
			<code className="scvx-rd-path__text" title={ value }>
				{ value }
			</code>
			{ extra }
			<button
				type="button"
				className="scvx-rd-copy"
				onClick={ copy }
				aria-label={ sprintf(
					/* translators: %s: URL path */ __( 'Copy %s', 'scanvexa-seo' ),
					value
				) }
			>
				<Icon name="layers" size={ 14 } />
			</button>
		</span>
	);
}

/** Sticky bar that exists only while rows are selected. */
function BulkBar( { count, children } ) {
	return (
		<div
			className="scvx-rd-bulkbar"
			role="group"
			aria-label={ __( 'Bulk actions', 'scanvexa-seo' ) }
		>
			<span className="scvx-rd-bulkbar__count" aria-live="polite">
				{ selectedLabel( count ) }
			</span>
			<span className="scvx-rd-bulkbar__actions">{ children }</span>
		</div>
	);
}

/** Search box that writes `s` to the URL. */
function SearchBox( { label, placeholder } ) {
	const { s = '' } = useParams();
	const [ q, setQ ] = useState( s );
	useEffect( () => {
		setQ( s );
	}, [ s ] );
	return (
		<form
			className="scvx-rd-search"
			role="search"
			onSubmit={ ( event ) => {
				event.preventDefault();
				navigate( { s: q.trim(), paged: '' } );
			} }
		>
			<TextField
				label={ label }
				hideLabelFromVision
				type="search"
				value={ q }
				placeholder={ placeholder }
				onChange={ setQ }
			/>
			<Button type="submit">{ __( 'Search', 'scanvexa-seo' ) }</Button>
		</form>
	);
}

/** Column header that sorts by `key` through the URL. */
function SortHeader( { label, field, orderby, order } ) {
	const active = orderby === field;
	const next = active && order === 'ASC' ? 'DESC' : 'ASC';
	let arrow = '';
	if ( active ) {
		arrow = order === 'ASC' ? ' ↑' : ' ↓';
	}
	return (
		<Button
			variant="link"
			className="scvx-rd-sort"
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

/* ------------------------------------------------------------------ */
/* Rules tab                                                           */
/* ------------------------------------------------------------------ */

function RuleForm( { rule, onDone, onCancel } ) {
	const [ form, setForm ] = useState( rule );
	const { busy, run } = useDo();
	useEffect( () => {
		setForm( rule );
	}, [ rule ] );
	const set = ( key ) => ( value ) => setForm( ( f ) => ( { ...f, [ key ]: value } ) );
	const editing = form.id > 0;
	const gone = form.redirect_type === '410';

	const submit = async ( event ) => {
		event.preventDefault();
		const ok = await run(
			() =>
				api.post( 'redirects/rules', {
					...form,
					redirect_type: Number( form.redirect_type ),
					target_path: gone ? '' : form.target_path,
				} ),
			__( 'Redirect saved.', 'scanvexa-seo' )
		);
		if ( ok ) {
			onDone();
		}
	};

	return (
		<Card
			className="scvx-rd-composer"
			title={
				editing
					? __( 'Edit redirect', 'scanvexa-seo' )
					: __( 'Add a redirect', 'scanvexa-seo' )
			}
			description={ __(
				'Send visitors and search engines from an old URL to the right page. Use 301 for permanent moves.',
				'scanvexa-seo'
			) }
		>
			<form className="scvx-rd-composer__form" onSubmit={ submit }>
				<TextField
					label={ __( 'Old URL', 'scanvexa-seo' ) }
					value={ form.source_path }
					placeholder="/old-page"
					required
					onChange={ set( 'source_path' ) }
				/>
				<span className="scvx-rd-composer__arrow" aria-hidden="true">
					<Icon name="arrow" size={ 18 } />
				</span>
				{ gone ? (
					<p className="scvx-rd-composer__gone">
						{ __( 'No new URL: visitors get a "gone" page.', 'scanvexa-seo' ) }
					</p>
				) : (
					<TextField
						label={ __( 'New URL', 'scanvexa-seo' ) }
						value={ form.target_path }
						placeholder="/new-page or https://example.com/page"
						onChange={ set( 'target_path' ) }
					/>
				) }
				<SelectField
					label={ __( 'Type', 'scanvexa-seo' ) }
					value={ form.redirect_type }
					options={ TYPES }
					onChange={ set( 'redirect_type' ) }
				/>
				<SelectField
					label={ __( 'Match', 'scanvexa-seo' ) }
					value={ form.match_type }
					options={ [
						{ value: 'exact', label: __( 'Exact path', 'scanvexa-seo' ) },
						{
							value: 'regex',
							label: __( 'Regular expression (advanced)', 'scanvexa-seo' ),
						},
					] }
					onChange={ set( 'match_type' ) }
				/>
				<div className="scvx-rd-composer__actions">
					<Button primary type="submit" loading={ busy } disabled={ busy }>
						{ ! editing && <Icon name="plus" size={ 16 } /> }
						{ editing
							? __( 'Update redirect', 'scanvexa-seo' )
							: __( 'Add redirect', 'scanvexa-seo' ) }
					</Button>
					{ editing && (
						<Button onClick={ onCancel }>{ __( 'Cancel', 'scanvexa-seo' ) }</Button>
					) }
				</div>
			</form>
			{ form.match_type === 'regex' && (
				<p className="scvx-field__help">
					{ __( 'Regex example: ^/blog/(.*)$ → /news/$1', 'scanvexa-seo' ) }
				</p>
			) }
		</Card>
	);
}

function RulesTab( { onChange } ) {
	const { s = '', paged = '1', orderby = 'created_at', order = 'DESC' } = useParams();
	const page = Math.max( 1, parseInt( paged, 10 ) || 1 );
	const { data, loading, error, reload } = useFetch( 'redirects/rules', {
		search: s,
		page,
		orderby,
		order,
	} );
	const [ editing, setEditing ] = useState( EMPTY_RULE );
	const [ selected, setSelected ] = useState( new Set() );
	const { busy, run } = useDo();

	const refresh = () => {
		setSelected( new Set() );
		reload();
		onChange();
	};

	const bulk = async ( action, ids = [ ...selected ] ) => {
		const ok = await run(
			() => api.post( 'redirects/rules/bulk', { action, ids } ),
			( result ) =>
				sprintf(
					/* translators: %d: number of redirects */ _n(
						'%d redirect updated.',
						'%d redirects updated.',
						result.count,
						'scanvexa-seo'
					),
					result.count
				)
		);
		if ( ok ) {
			refresh();
		}
	};

	const maxHits = data
		? Math.max( 1, ...data.items.map( ( row ) => Number( row.hits ) || 0 ) )
		: 1;

	const columns = [
		{
			key: 'source_path',
			label: (
				<SortHeader
					label={ __( 'Old URL', 'scanvexa-seo' ) }
					field="source_path"
					orderby={ orderby }
					order={ order }
				/>
			),
			render: ( row ) => (
				<PathCell
					value={ row.source_path }
					extra={
						row.match_type === 'regex' ? (
							<Badge tone="info">{ __( 'Regex', 'scanvexa-seo' ) }</Badge>
						) : null
					}
				/>
			),
		},
		{
			key: 'target_path',
			label: __( 'New URL', 'scanvexa-seo' ),
			render: ( row ) =>
				row.redirect_type === 410 ? (
					<span className="scvx-field__help">
						{ __( 'Page removed', 'scanvexa-seo' ) }
					</span>
				) : (
					<PathCell value={ row.target_path } />
				),
		},
		{
			key: 'redirect_type',
			label: __( 'Type', 'scanvexa-seo' ),
			render: ( row ) => {
				let tone = 'info';
				if ( row.redirect_type === 301 || row.redirect_type === 308 ) {
					tone = 'active';
				} else if ( row.redirect_type === 410 ) {
					tone = 'danger';
				}
				return <Badge tone={ tone }>{ row.redirect_type }</Badge>;
			},
		},
		{
			key: 'hits',
			label: (
				<SortHeader
					label={ __( 'Visits', 'scanvexa-seo' ) }
					field="hits"
					orderby={ orderby }
					order={ order }
				/>
			),
			render: ( row ) => (
				<span className="scvx-rd-hits">
					<span className="scvx-rd-hits__n">{ num( row.hits ) }</span>
					<span className="scvx-rd-hits__bar" aria-hidden="true">
						<span
							style={ {
								inlineSize: `${ Math.round(
									( ( Number( row.hits ) || 0 ) / maxHits ) * 100
								) }%`,
							} }
						/>
					</span>
				</span>
			),
		},
		{
			key: 'last_hit_at',
			label: (
				<SortHeader
					label={ __( 'Last used', 'scanvexa-seo' ) }
					field="last_hit_at"
					orderby={ orderby }
					order={ order }
				/>
			),
			render: ( row ) => <span className="scvx-rd-muted">{ ago( row.last_hit_at ) }</span>,
		},
		{
			key: 'status',
			label: __( 'On', 'scanvexa-seo' ),
			render: ( row ) => {
				const on = row.status === 'active';
				return (
					<button
						type="button"
						role="switch"
						aria-checked={ on }
						className="scvx-rd-switch"
						disabled={ busy }
						aria-label={ sprintf(
							/* translators: %s: URL path */ __( 'Redirect for %s', 'scanvexa-seo' ),
							row.source_path
						) }
						onClick={ () => bulk( on ? 'deactivate' : 'activate', [ row.id ] ) }
					/>
				);
			},
		},
		{
			key: 'actions',
			label: <span className="screen-reader-text">{ __( 'Actions', 'scanvexa-seo' ) }</span>,
			render: ( row ) => (
				<Button
					ghost
					onClick={ () => {
						setEditing( { ...row, redirect_type: String( row.redirect_type ) } );
						window.scrollTo( { top: 0, behavior: 'smooth' } );
					} }
				>
					<Icon name="edit" size={ 14 } />
					{ __( 'Edit', 'scanvexa-seo' ) }
				</Button>
			),
		},
	];

	return (
		<>
			<RuleForm
				rule={ editing }
				onDone={ () => {
					setEditing( EMPTY_RULE );
					refresh();
				} }
				onCancel={ () => setEditing( EMPTY_RULE ) }
			/>
			<Card
				className="scvx-rd-listcard"
				title={
					data
						? sprintf(
								/* translators: %s: number of redirects */ __(
									'All redirects (%s)',
									'scanvexa-seo'
								),
								num( data.total )
						  )
						: __( 'All redirects', 'scanvexa-seo' )
				}
				actions={
					<SearchBox
						label={ __( 'Search redirects', 'scanvexa-seo' ) }
						placeholder={ __( 'Search old or new URL', 'scanvexa-seo' ) }
					/>
				}
			>
				{ error && <ErrorBox message={ error } onRetry={ reload } /> }
				{ ! data && loading && <Loading /> }
				{ data && (
					<>
						<DataTable
							columns={ columns }
							rows={ data.items }
							selectable
							selected={ selected }
							onSelect={ setSelected }
							empty={
								<Empty
									icon="redirect"
									title={
										s
											? __(
													'No redirects match your search.',
													'scanvexa-seo'
											  )
											: __( 'No redirects yet.', 'scanvexa-seo' )
									}
									action={
										s ? (
											<Button
												onClick={ () => navigate( { s: '', paged: '' } ) }
											>
												{ __( 'Clear search', 'scanvexa-seo' ) }
											</Button>
										) : (
											<Button onClick={ () => navigate( { tab: 'log' } ) }>
												{ __( 'Review broken URLs', 'scanvexa-seo' ) }
											</Button>
										)
									}
								>
									{ __(
										'Add one above, or convert a broken URL from the 404 tab.',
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
					</>
				) }
			</Card>
			{ selected.size > 0 && (
				<BulkBar count={ selected.size }>
					<Button disabled={ busy } onClick={ () => bulk( 'activate' ) }>
						{ __( 'Turn on', 'scanvexa-seo' ) }
					</Button>
					<Button disabled={ busy } onClick={ () => bulk( 'deactivate' ) }>
						{ __( 'Turn off', 'scanvexa-seo' ) }
					</Button>
					<ConfirmButton
						label={ __( 'Delete', 'scanvexa-seo' ) }
						confirmLabel={ __( 'Yes, delete', 'scanvexa-seo' ) }
						busy={ busy }
						onConfirm={ () => bulk( 'delete' ) }
					/>
					<Button ghost onClick={ () => setSelected( new Set() ) }>
						{ __( 'Clear', 'scanvexa-seo' ) }
					</Button>
				</BulkBar>
			) }
		</>
	);
}

/* ------------------------------------------------------------------ */
/* 404 tab                                                             */
/* ------------------------------------------------------------------ */

function FixInline( { row, onDone } ) {
	const [ target, setTarget ] = useState( '' );
	const { busy, run } = useDo();
	const submit = async ( event ) => {
		event.preventDefault();
		const ok = await run(
			() =>
				api.post( 'redirects/404/convert', {
					id: row.id,
					target_path: target,
					redirect_type: 301,
				} ),
			__( 'Redirect created and the broken URL removed from the log.', 'scanvexa-seo' )
		);
		if ( ok ) {
			onDone();
		}
	};
	return (
		<form className={ `scvx-rd-fix ${ target ? 'has-value' : '' }` } onSubmit={ submit }>
			<TextField
				label={ __( 'Redirect to', 'scanvexa-seo' ) }
				hideLabelFromVision
				value={ target }
				placeholder={ __( 'Redirect to…', 'scanvexa-seo' ) }
				required
				onChange={ setTarget }
			/>
			<Button primary type="submit" loading={ busy } disabled={ busy }>
				{ __( 'Redirect', 'scanvexa-seo' ) }
			</Button>
		</form>
	);
}

function LogTab( { onChange } ) {
	const { s = '', paged = '1', view: rawView = 'open' } = useParams();
	const view = rawView === 'ignored' ? 'ignored' : 'open';
	const page = Math.max( 1, parseInt( paged, 10 ) || 1 );
	const { data, loading, error, reload } = useFetch( 'redirects/404', { view, search: s, page } );
	const [ selected, setSelected ] = useState( new Set() );
	const { busy, run } = useDo();

	const refresh = () => {
		setSelected( new Set() );
		reload();
		onChange();
	};

	const bulk = async ( action ) => {
		const ok = await run(
			() => api.post( 'redirects/404/bulk', { action, ids: [ ...selected ] } ),
			( result ) =>
				sprintf(
					/* translators: %d: number of entries */ _n(
						'%d entry updated.',
						'%d entries updated.',
						result.count,
						'scanvexa-seo'
					),
					result.count
				)
		);
		if ( ok ) {
			refresh();
		}
	};

	const clear = async () => {
		const ok = await run(
			() => api.post( 'redirects/404/clear' ),
			__( '404 log cleared.', 'scanvexa-seo' )
		);
		if ( ok ) {
			refresh();
		}
	};

	const columns = [
		{
			key: 'path',
			label: __( 'Broken URL', 'scanvexa-seo' ),
			render: ( row ) => <PathCell value={ row.path } />,
		},
		{
			key: 'hits',
			label: __( 'Visits', 'scanvexa-seo' ),
			render: ( row ) => <strong className="scvx-rd-num">{ num( row.hits ) }</strong>,
		},
		{
			key: 'last_seen',
			label: __( 'Last seen', 'scanvexa-seo' ),
			render: ( row ) => <span className="scvx-rd-muted">{ ago( row.last_seen ) }</span>,
		},
		{
			key: 'referer',
			label: __( 'Came from', 'scanvexa-seo' ),
			render: ( row ) =>
				row.referer ? (
					<span className="scvx-rd-referer" title={ row.referer }>
						{ row.referer_host || row.referer }
					</span>
				) : (
					<span className="scvx-rd-muted">—</span>
				),
		},
		{
			key: 'fix',
			label: __( 'Fix it', 'scanvexa-seo' ),
			render: ( row ) => <FixInline row={ row } onDone={ refresh } />,
		},
	];

	const seg = ( key, label ) => (
		<a
			href="#scvx-log"
			className={ `scvx-rd-seg ${ view === key ? 'is-active' : '' }` }
			aria-current={ view === key ? 'true' : undefined }
			onClick={ ( event ) => {
				event.preventDefault();
				navigate( { view: key, paged: '', s: '' } );
			} }
		>
			{ label }
		</a>
	);

	return (
		<>
			<Card
				className="scvx-rd-listcard"
				title={ __( 'Broken URLs visitors hit', 'scanvexa-seo' ) }
				description={ __(
					'Pages people tried to open that do not exist. Turn each real one into a redirect so the visit is not lost. Static files and search-engine bots are left out.',
					'scanvexa-seo'
				) }
			>
				<div className="scvx-rd-toolbar">
					<div
						className="scvx-rd-segs"
						role="group"
						aria-label={ __( 'Filter broken URLs', 'scanvexa-seo' ) }
					>
						{ seg( 'open', __( 'To review', 'scanvexa-seo' ) ) }
						{ seg( 'ignored', __( 'Ignored', 'scanvexa-seo' ) ) }
					</div>
					<SearchBox
						label={ __( 'Search broken URLs', 'scanvexa-seo' ) }
						placeholder={ __( 'Search URL', 'scanvexa-seo' ) }
					/>
				</div>
				{ error && <ErrorBox message={ error } onRetry={ reload } /> }
				{ ! data && loading && <Loading /> }
				{ data && (
					<>
						<DataTable
							columns={ columns }
							rows={ data.items }
							selectable
							selected={ selected }
							onSelect={ setSelected }
							empty={
								<Empty
									icon={ view === 'open' ? 'check' : 'eye' }
									title={
										view === 'open'
											? __( 'No broken URLs to review.', 'scanvexa-seo' )
											: __( 'Nothing ignored.', 'scanvexa-seo' )
									}
									action={
										view === 'ignored' ? (
											<Button
												onClick={ () =>
													navigate( { view: '', paged: '', s: '' } )
												}
											>
												{ __( 'Back to the review list', 'scanvexa-seo' ) }
											</Button>
										) : (
											<Button
												onClick={ () =>
													navigate( { tab: 'options', view: '', s: '' } )
												}
											>
												{ __( 'Logging options', 'scanvexa-seo' ) }
											</Button>
										)
									}
								>
									{ __(
										'New ones appear here as visitors hit pages that do not exist. Logging can be turned off under Options.',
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
						{ view === 'open' && data.total > 0 && (
							<div className="scvx-card__footer">
								<ConfirmButton
									label={ __( 'Clear the review list', 'scanvexa-seo' ) }
									confirmLabel={ __(
										'Yes, clear it (ignored entries are kept)',
										'scanvexa-seo'
									) }
									busy={ busy }
									onConfirm={ clear }
								/>
							</div>
						) }
					</>
				) }
			</Card>
			{ selected.size > 0 && (
				<BulkBar count={ selected.size }>
					{ view === 'open' ? (
						<Button disabled={ busy } onClick={ () => bulk( 'ignore' ) }>
							{ __( 'Ignore', 'scanvexa-seo' ) }
						</Button>
					) : (
						<Button disabled={ busy } onClick={ () => bulk( 'restore' ) }>
							{ __( 'Move back to review', 'scanvexa-seo' ) }
						</Button>
					) }
					<ConfirmButton
						label={ __( 'Delete from log', 'scanvexa-seo' ) }
						confirmLabel={ __( 'Yes, delete', 'scanvexa-seo' ) }
						busy={ busy }
						onConfirm={ () => bulk( 'delete' ) }
					/>
					<Button ghost onClick={ () => setSelected( new Set() ) }>
						{ __( 'Clear', 'scanvexa-seo' ) }
					</Button>
				</BulkBar>
			) }
		</>
	);
}

/* ------------------------------------------------------------------ */
/* Options tab                                                         */
/* ------------------------------------------------------------------ */

function OptionsTab() {
	const { data, loading, error, reload } = useFetch( 'redirects/options' );
	const [ form, setForm ] = useState( null );
	const { busy, run } = useDo();
	useEffect( () => {
		if ( data ) {
			setForm( data );
		}
	}, [ data ] );

	if ( error ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}
	if ( ! form ) {
		return loading ? <Loading /> : null;
	}
	const set = ( key ) => ( value ) => setForm( ( f ) => ( { ...f, [ key ]: value } ) );

	const submit = ( event ) => {
		event.preventDefault();
		run(
			() =>
				api.post( 'redirects/options', {
					...form,
					retention_days: Number( form.retention_days ) || 30,
				} ),
			__( 'Options saved.', 'scanvexa-seo' )
		).then( ( saved ) => saved && saved !== true && setForm( saved ) );
	};

	return (
		<Card
			className="scvx-rd-options"
			title={ __( 'Redirect and 404 options', 'scanvexa-seo' ) }
		>
			<form className="scvx-rd-options__form" onSubmit={ submit }>
				<div className="scvx-rd-options__row">
					<Toggle
						label={ __(
							'Create a 301 automatically when a published page’s URL changes',
							'scanvexa-seo'
						) }
						help={ __(
							'Off by default. Only applies to posts and pages that were already published.',
							'scanvexa-seo'
						) }
						checked={ form.auto_slug }
						onChange={ set( 'auto_slug' ) }
					/>
				</div>
				<div className="scvx-rd-options__row">
					<Toggle
						label={ __( 'Keep a log of broken URLs', 'scanvexa-seo' ) }
						help={ __(
							'Stores the path, visit count, dates and the referring page. Visitor IP addresses are not stored.',
							'scanvexa-seo'
						) }
						checked={ form.log_404 }
						onChange={ set( 'log_404' ) }
					/>
				</div>
				<div className="scvx-rd-options__row">
					<Toggle
						label={ __( 'Ignore search-engine bots and scripts', 'scanvexa-seo' ) }
						help={ __( 'Keeps the log focused on real visitors.', 'scanvexa-seo' ) }
						checked={ form.skip_bots }
						onChange={ set( 'skip_bots' ) }
					/>
				</div>
				<div className="scvx-rd-options__fields">
					<TextField
						label={ __( 'Delete log entries not seen for (days)', 'scanvexa-seo' ) }
						help={ __( 'Cleaned up once a day.', 'scanvexa-seo' ) }
						type="number"
						min={ 1 }
						max={ 365 }
						value={ form.retention_days }
						onChange={ set( 'retention_days' ) }
					/>
					<TextArea
						label={ __( 'Never log these paths', 'scanvexa-seo' ) }
						help={ __(
							'One per line. Use * as a wildcard, for example /feed*',
							'scanvexa-seo'
						) }
						rows={ 4 }
						value={ form.exclusions }
						onChange={ set( 'exclusions' ) }
					/>
				</div>
				<div>
					<Button primary type="submit" loading={ busy } disabled={ busy }>
						{ __( 'Save options', 'scanvexa-seo' ) }
					</Button>
				</div>
			</form>
		</Card>
	);
}

/* ------------------------------------------------------------------ */

export default function Redirects( { config } ) {
	const params = useParams();
	const tab = TABS.includes( params.tab ) ? params.tab : 'rules';
	const overview = useFetch( 'redirects/overview' );
	const stats = overview.data && overview.data.stats;

	if ( config.can && config.can.manage_redirects === false ) {
		return (
			<Notice status="error">
				{ __( 'You do not have permission to manage redirects.', 'scanvexa-seo' ) }
			</Notice>
		);
	}

	const tabs = [
		{ key: 'rules', label: __( 'Redirects', 'scanvexa-seo' ) },
		{
			key: 'log',
			label: __( 'Broken URLs (404)', 'scanvexa-seo' ),
			count: stats ? stats.open_404 : 0,
		},
		{ key: 'options', label: __( 'Options', 'scanvexa-seo' ) },
	];

	return (
		<div className="scvx-redirects">
			{ overview.error && (
				<ErrorBox message={ overview.error } onRetry={ overview.reload } />
			) }
			<SubTabs
				label={ __( 'Redirects sections', 'scanvexa-seo' ) }
				tabs={ tabs }
				value={ tab }
				onChange={ ( key ) =>
					navigate( { tab: key, paged: '', s: '', view: '', orderby: '', order: '' } )
				}
			/>
			{ tab === 'rules' && <RulesTab onChange={ overview.reload } /> }
			{ tab === 'log' && <LogTab onChange={ overview.reload } /> }
			{ tab === 'options' && <OptionsTab /> }
			{ stats && (
				<Disclosure title={ __( 'Redirect statistics', 'scanvexa-seo' ) }>
					<Grid>
						<Stat
							icon="redirect"
							label={ __( 'Active redirects', 'scanvexa-seo' ) }
							value={ num( stats.active ) }
							hint={ sprintf(
								/* translators: %s: total rules */ __(
									'%s rules in total',
									'scanvexa-seo'
								),
								num( stats.rules )
							) }
						/>
						<Stat
							icon="bolt"
							label={ __( 'Redirects served', 'scanvexa-seo' ) }
							value={ num( stats.hits ) }
							hint={ __( 'Visitors sent to a new URL', 'scanvexa-seo' ) }
						/>
						<Stat
							icon="alert"
							label={ __( 'Broken URLs to review', 'scanvexa-seo' ) }
							value={ num( stats.open_404 ) }
							hint={ sprintf(
								/* translators: %s: visits */ __(
									'%s visits landed on them',
									'scanvexa-seo'
								),
								num( stats.hits_404 )
							) }
							tone={ stats.open_404 > 0 ? 'poor' : 'good' }
						/>
					</Grid>
				</Disclosure>
			) }
		</div>
	);
}
