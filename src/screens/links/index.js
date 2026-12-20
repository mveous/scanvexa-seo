/**
 * Link Health: broken-link report for published content, with per-link fixes
 * and the module settings. Data comes from includes/Modules/LinkHealth/LinkHealthApi.php.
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
	TextArea,
	TextField,
	Toggle,
	selectedLabel,
} from '../../components/ui';
import './style.css';

const STATUSES = [ 'all', 'broken', 'timeout', 'redirect', 'unchecked', 'ok', 'ignored' ];

const num = ( n ) => Number( n ).toLocaleString();

function ago( iso ) {
	if ( ! iso ) {
		return '—';
	}
	const seconds = Math.round( ( new Date( iso ).getTime() - Date.now() ) / 1000 );
	const rtf = new Intl.RelativeTimeFormat( undefined, { numeric: 'auto' } );
	const steps = [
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

function StatusBadge( { row } ) {
	const labels = {
		unchecked: __( 'Unchecked', 'scanvexa-seo' ),
		ok: __( 'Working', 'scanvexa-seo' ),
		broken: __( 'Broken', 'scanvexa-seo' ),
		redirect: __( 'Redirect', 'scanvexa-seo' ),
		timeout: __( 'Timed out', 'scanvexa-seo' ),
		ignored: __( 'Ignored', 'scanvexa-seo' ),
	};
	let tone = 'off';
	let icon = 'clock';
	if ( row.status === 'ok' ) {
		tone = 'ok';
		icon = 'check';
	} else if ( row.status === 'broken' || row.status === 'timeout' ) {
		tone = 'danger';
		icon = 'alert';
	} else if ( row.status === 'redirect' ) {
		tone = 'warn';
		icon = 'redirect';
	} else if ( row.status === 'ignored' ) {
		icon = 'eye';
	}
	return (
		<span className="scvx-lh-status">
			<span className={ `scvx-lh-chip scvx-lh-chip--${ tone }` }>
				<Icon name={ icon } size={ 14 } />
				{ labels[ row.status ] || row.status }
			</span>
			{ row.status_code > 0 && <span className="scvx-lh-code">{ row.status_code }</span> }
		</span>
	);
}

function RowActions( { row, onDone } ) {
	const [ mode, setMode ] = useState( '' );
	const [ value, setValue ] = useState( '' );
	const { busy, run } = useDo();
	const problem = row.status === 'broken' || row.status === 'timeout';

	const act = async ( op, text, success ) => {
		const ok = await run(
			() => api.post( 'links/action', { op, id: row.id, value: text } ),
			( r ) => success || r.message
		);
		if ( ok ) {
			setMode( '' );
			setValue( '' );
			onDone();
		}
		return ok;
	};

	const toggle = ( next ) => {
		setMode( mode === next ? '' : next );
		setValue( '' );
	};

	return (
		<div className="scvx-lh-actions">
			<div className="scvx-lh-actions__group">
				<Button ghost disabled={ busy } onClick={ () => act( 'recheck' ) }>
					<Icon name="refresh" size={ 14 } />
					{ __( 'Recheck', 'scanvexa-seo' ) }
				</Button>
				{ row.status === 'ignored' ? (
					<Button ghost disabled={ busy } onClick={ () => act( 'unignore' ) }>
						{ __( 'Stop ignoring', 'scanvexa-seo' ) }
					</Button>
				) : (
					<Button ghost disabled={ busy } onClick={ () => act( 'ignore' ) }>
						{ __( 'Ignore', 'scanvexa-seo' ) }
					</Button>
				) }
				{ row.can_edit && (
					<>
						<Button
							ghost
							aria-expanded={ mode === 'fix' }
							title={ __( 'Replace this link in the post', 'scanvexa-seo' ) }
							onClick={ () => toggle( 'fix' ) }
						>
							<Icon name="edit" size={ 14 } />
							{ __( 'Fix', 'scanvexa-seo' ) }
						</Button>
						<ConfirmButton
							label={ __( 'Unlink', 'scanvexa-seo' ) }
							confirmLabel={ __( 'Remove the link, keep its text', 'scanvexa-seo' ) }
							busy={ busy }
							ghost
							onConfirm={ () => act( 'unlink' ) }
						/>
					</>
				) }
				{ problem && row.is_internal && (
					<Button
						ghost
						aria-expanded={ mode === 'redirect' }
						onClick={ () => toggle( 'redirect' ) }
					>
						<Icon name="redirect" size={ 14 } />
						{ __( 'Create redirect', 'scanvexa-seo' ) }
					</Button>
				) }
			</div>
			{ mode !== '' && (
				<form
					className="scvx-lh-fix"
					onSubmit={ ( event ) => {
						event.preventDefault();
						act( mode === 'fix' ? 'fix' : 'redirect', value );
					} }
				>
					<TextField
						label={
							mode === 'fix'
								? __( 'New URL', 'scanvexa-seo' )
								: __( 'Redirect to', 'scanvexa-seo' )
						}
						hideLabelFromVision
						value={ value }
						required
						placeholder={
							mode === 'fix' ? 'https://example.com/new-page' : '/send-visitors-here'
						}
						onChange={ setValue }
					/>
					<Button primary type="submit" isBusy={ busy } disabled={ busy }>
						{ mode === 'fix'
							? __( 'Replace', 'scanvexa-seo' )
							: __( '301 redirect', 'scanvexa-seo' ) }
					</Button>
				</form>
			) }
		</div>
	);
}

function Settings( { onSaved } ) {
	const { data, loading, error, reload } = useFetch( 'links/options' );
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

	const submit = async ( event ) => {
		event.preventDefault();
		const saved = await run(
			() =>
				api.post( 'links/options', {
					...form,
					max_per_run: Number( form.max_per_run ) || 20,
					recheck_days: Number( form.recheck_days ) || 7,
				} ),
			__( 'Link Health settings saved.', 'scanvexa-seo' )
		);
		if ( saved && saved !== true ) {
			setForm( saved );
			onSaved();
		}
	};

	const rescan = async () => {
		if (
			await run(
				() => api.post( 'links/rescan' ).then( ( r ) => r.message ),
				( msg ) => msg
			)
		) {
			onSaved();
		}
	};

	return (
		<Card className="scvx-lh-settings">
			<div className="scvx-lh-callout" role="note">
				<Icon name="shield" size={ 20 } />
				<p>
					<strong>{ __( 'Privacy.', 'scanvexa-seo' ) }</strong>{ ' ' }
					{ __(
						'Internal links are checked inside WordPress with no network request. External links are requested from this server with a short HEAD request (or a one-byte GET). Each request sends only the URL being checked, plus a plain "ScanvexaSEO-LinkChecker" user agent. No post content, visitor data or site data is sent.',
						'scanvexa-seo'
					) }
				</p>
			</div>
			<form className="scvx-lh-settings__form" onSubmit={ submit }>
				<div className="scvx-lh-settings__row">
					<Toggle
						label={ __( 'Turn on Link Health', 'scanvexa-seo' ) }
						help={ __(
							'Off by default. When on, published content is scanned in the background and checks run every 15 minutes while links are waiting.',
							'scanvexa-seo'
						) }
						checked={ form.enabled }
						onChange={ set( 'enabled' ) }
					/>
				</div>
				<div className="scvx-lh-settings__row">
					<Toggle
						label={ __(
							'Check external links (requests are made from your server)',
							'scanvexa-seo'
						) }
						help={ __(
							'Turn this off to check only links to your own site.',
							'scanvexa-seo'
						) }
						checked={ form.check_external }
						onChange={ set( 'check_external' ) }
					/>
				</div>
				<div className="scvx-lh-settings__fields">
					<TextField
						label={ __( 'External links checked per run', 'scanvexa-seo' ) }
						help={ __(
							'Keeps the load on your server and on other sites low. Requests to the same site are spaced about a second apart.',
							'scanvexa-seo'
						) }
						type="number"
						min={ 1 }
						max={ 100 }
						value={ form.max_per_run }
						onChange={ set( 'max_per_run' ) }
					/>
					<TextField
						label={ __( 'Recheck every (days)', 'scanvexa-seo' ) }
						help={ __(
							'A link is only reported as broken after it fails two checks in a row.',
							'scanvexa-seo'
						) }
						type="number"
						min={ 1 }
						max={ 90 }
						value={ form.recheck_days }
						onChange={ set( 'recheck_days' ) }
					/>
					<TextArea
						label={ __( 'Never check these domains', 'scanvexa-seo' ) }
						help={ __(
							'One per line, for example example.com. Subdomains are included.',
							'scanvexa-seo'
						) }
						rows={ 4 }
						value={ form.excluded }
						onChange={ set( 'excluded' ) }
					/>
				</div>
				<div>
					<Button primary type="submit" loading={ busy } disabled={ busy }>
						{ __( 'Save settings', 'scanvexa-seo' ) }
					</Button>
				</div>
			</form>
			{ data && data.enabled && (
				<div className="scvx-card__footer">
					<Button ghost disabled={ busy } onClick={ rescan }>
						<Icon name="refresh" size={ 14 } />
						{ __( 'Rescan all content for links', 'scanvexa-seo' ) }
					</Button>
				</div>
			) }
		</Card>
	);
}

export default function Links( { config } ) {
	const { status: rawStatus = 'all', type: rawType = 'all', s = '', paged = '1' } = useParams();
	const status = STATUSES.includes( rawStatus ) ? rawStatus : 'all';
	const type = rawType === 'internal' || rawType === 'external' ? rawType : 'all';
	const page = Math.max( 1, parseInt( paged, 10 ) || 1 );
	const { data, loading, error, reload } = useFetch( 'links', { status, type, search: s, page } );
	const [ q, setQ ] = useState( s );
	const [ selected, setSelected ] = useState( new Set() );
	const { busy, run } = useDo();
	useEffect( () => {
		setQ( s );
	}, [ s ] );

	if ( config.can && config.can.manage_redirects === false ) {
		return (
			<Notice status="error">
				{ __( 'You do not have permission to manage links.', 'scanvexa-seo' ) }
			</Notice>
		);
	}

	const refresh = () => {
		setSelected( new Set() );
		reload();
	};

	const bulk = async ( action ) => {
		const ok = await run(
			() => api.post( 'links/bulk', { action, ids: [ ...selected ] } ),
			( r ) =>
				sprintf(
					/* translators: %s: number of links */ _n(
						'%s link updated.',
						'%s links updated.',
						r.count,
						'scanvexa-seo'
					),
					num( r.count )
				)
		);
		if ( ok ) {
			refresh();
		}
	};

	const stats = data && data.stats;
	const by = stats ? stats.by_status : {};
	const problems = stats ? by.broken + by.timeout : 0;
	const pills = {
		all: __( 'All', 'scanvexa-seo' ),
		broken: __( 'Broken', 'scanvexa-seo' ),
		timeout: __( 'Timed out', 'scanvexa-seo' ),
		redirect: __( 'Redirected', 'scanvexa-seo' ),
		unchecked: __( 'Unchecked', 'scanvexa-seo' ),
		ok: __( 'Working', 'scanvexa-seo' ),
		ignored: __( 'Ignored', 'scanvexa-seo' ),
	};
	const filtered = s || status !== 'all' || type !== 'all';

	const columns = [
		{
			key: 'url',
			label: __( 'Link', 'scanvexa-seo' ),
			render: ( row ) => (
				<>
					<span className="scvx-lh-link">
						<code className="scvx-lh-url" title={ row.url }>
							{ row.url }
						</code>
						<Badge tone={ row.is_internal ? 'active' : 'info' }>
							{ row.is_internal
								? __( 'Internal', 'scanvexa-seo' )
								: __( 'External', 'scanvexa-seo' ) }
						</Badge>
					</span>
					{ row.anchor && <div className="scvx-lh-sub">{ row.anchor }</div> }
					{ row.status === 'redirect' && row.final_url && (
						<div className="scvx-lh-sub">
							{ sprintf(
								/* translators: %s: URL */ __( 'Now goes to %s', 'scanvexa-seo' ),
								row.final_url
							) }
						</div>
					) }
				</>
			),
		},
		{
			key: 'post',
			label: __( 'Found in', 'scanvexa-seo' ),
			render: ( row ) => {
				if ( ! row.post_id ) {
					return '—';
				}
				const title = row.post_title || __( '(no title)', 'scanvexa-seo' );
				return row.edit_url ? (
					<a className="scvx-link" href={ row.edit_url }>
						{ title }
					</a>
				) : (
					title
				);
			},
		},
		{
			key: 'status',
			label: __( 'Status', 'scanvexa-seo' ),
			render: ( row ) => <StatusBadge row={ row } />,
		},
		{
			key: 'last_checked',
			label: __( 'Checked', 'scanvexa-seo' ),
			render: ( row ) => <span className="scvx-lh-sub">{ ago( row.last_checked ) }</span>,
		},
		{
			key: 'actions',
			label: <span className="screen-reader-text">{ __( 'Actions', 'scanvexa-seo' ) }</span>,
			render: ( row ) => <RowActions row={ row } onDone={ refresh } />,
		},
	];

	const focusSettings = () => {
		const root = document.getElementById( 'scvx-lh-settings' );
		if ( root ) {
			root.open = true;
			root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			const input = root.querySelector( 'input' );
			if ( input ) {
				input.focus( { preventScroll: true } );
			}
		}
	};

	return (
		<div className="scvx-linkhealth">
			{ data && ! data.enabled && (
				<Card cta className="scvx-lh-turnon">
					<div className="scvx-lh-turnon__body">
						<span className="scvx-lh-turnon__icon" aria-hidden="true">
							<Icon name="link" size={ 28 } />
						</span>
						<div>
							<h3 className="scvx-lh-turnon__title">
								{ __( 'Turn on Link Health', 'scanvexa-seo' ) }
							</h3>
							<p className="scvx-field__help">
								{ __(
									'Find broken and redirected links in your published content, then fix them in a click. Nothing runs until you turn it on.',
									'scanvexa-seo'
								) }
							</p>
						</div>
					</div>
					<Button primary onClick={ focusSettings }>
						{ __( 'Go to the settings', 'scanvexa-seo' ) }
					</Button>
				</Card>
			) }
			{ error && <ErrorBox message={ error } onRetry={ reload } /> }

			<Card
				title={ __( 'Links in your content', 'scanvexa-seo' ) }
				className="scvx-lh-listcard"
			>
				<div className="scvx-lh-toolbar">
					<div
						className="scvx-lh-segs"
						role="group"
						aria-label={ __( 'Filter by status', 'scanvexa-seo' ) }
					>
						{ STATUSES.map( ( key ) => (
							<a
								key={ key }
								href="#scvx-links"
								className={ `scvx-lh-seg ${ status === key ? 'is-active' : '' }` }
								aria-current={ status === key ? 'true' : undefined }
								onClick={ ( event ) => {
									event.preventDefault();
									navigate( { status: key === 'all' ? '' : key, paged: '' } );
								} }
							>
								{ pills[ key ] }
								{ stats && (
									<span className="scvx-lh-seg__count">
										{ num( key === 'all' ? stats.total : by[ key ] ) }
									</span>
								) }
							</a>
						) ) }
					</div>
					<form
						className="scvx-lh-search"
						role="search"
						onSubmit={ ( event ) => {
							event.preventDefault();
							navigate( { s: q.trim(), paged: '' } );
						} }
					>
						<SelectField
							label={ __( 'Link type', 'scanvexa-seo' ) }
							hideLabelFromVision
							value={ type }
							options={ [
								{
									value: 'all',
									label: __( 'Internal and external', 'scanvexa-seo' ),
								},
								{ value: 'internal', label: __( 'Internal only', 'scanvexa-seo' ) },
								{ value: 'external', label: __( 'External only', 'scanvexa-seo' ) },
							] }
							onChange={ ( value ) =>
								navigate( { type: value === 'all' ? '' : value, paged: '' } )
							}
						/>
						<TextField
							label={ __( 'Search links', 'scanvexa-seo' ) }
							hideLabelFromVision
							type="search"
							value={ q }
							placeholder={ __( 'Search URL or link text', 'scanvexa-seo' ) }
							onChange={ setQ }
						/>
						<Button type="submit">{ __( 'Filter', 'scanvexa-seo' ) }</Button>
					</form>
				</div>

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
									icon="link"
									title={
										filtered
											? __( 'No links match this filter.', 'scanvexa-seo' )
											: __( 'No links collected yet.', 'scanvexa-seo' )
									}
									action={
										filtered ? (
											<Button
												onClick={ () =>
													navigate( {
														status: '',
														type: '',
														s: '',
														paged: '',
													} )
												}
											>
												{ __( 'Clear filters', 'scanvexa-seo' ) }
											</Button>
										) : (
											! data.enabled && (
												<Button primary onClick={ focusSettings }>
													{ __( 'Turn on Link Health', 'scanvexa-seo' ) }
												</Button>
											)
										)
									}
								>
									{ data.enabled
										? __(
												'Links appear here as your published content is scanned in the background.',
												'scanvexa-seo'
										  )
										: __(
												'Turn Link Health on below to scan your content.',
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
				<div
					className="scvx-lh-bulkbar"
					role="group"
					aria-label={ __( 'Bulk actions', 'scanvexa-seo' ) }
				>
					<span className="scvx-lh-bulkbar__count" aria-live="polite">
						{ selectedLabel( selected.size ) }
					</span>
					<span className="scvx-lh-bulkbar__actions">
						<Button disabled={ busy } onClick={ () => bulk( 'recheck' ) }>
							{ __( 'Recheck', 'scanvexa-seo' ) }
						</Button>
						<Button disabled={ busy } onClick={ () => bulk( 'ignore' ) }>
							{ __( 'Ignore', 'scanvexa-seo' ) }
						</Button>
						<ConfirmButton
							label={ __( 'Delete from list', 'scanvexa-seo' ) }
							confirmLabel={ __( 'Yes, delete', 'scanvexa-seo' ) }
							busy={ busy }
							onConfirm={ () => bulk( 'delete' ) }
						/>
						<Button ghost onClick={ () => setSelected( new Set() ) }>
							{ __( 'Clear', 'scanvexa-seo' ) }
						</Button>
					</span>
				</div>
			) }

			<Disclosure
				id="scvx-lh-settings"
				title={ __( 'Link Health settings', 'scanvexa-seo' ) }
			>
				<Settings onSaved={ reload } />
			</Disclosure>
			{ stats && (
				<Disclosure title={ __( 'Link check summary', 'scanvexa-seo' ) }>
					<Grid>
						<Stat
							icon="link"
							label={ __( 'Links tracked', 'scanvexa-seo' ) }
							value={ num( stats.total ) }
							hint={ __( 'In published content', 'scanvexa-seo' ) }
						/>
						<Stat
							icon="alert"
							label={ __( 'Broken', 'scanvexa-seo' ) }
							value={ num( problems ) }
							hint={ __( 'Failed at least twice in a row', 'scanvexa-seo' ) }
							tone={ problems > 0 ? 'poor' : 'good' }
						/>
						<Stat
							icon="redirect"
							label={ __( 'Redirected', 'scanvexa-seo' ) }
							value={ num( by.redirect ) }
							hint={ __( 'Point to a different final URL', 'scanvexa-seo' ) }
							tone={ by.redirect > 0 ? 'ok' : undefined }
						/>
						<Stat
							icon="clock"
							label={ __( 'Last check', 'scanvexa-seo' ) }
							value={ ago( stats.last_checked ) }
							hint={
								by.unchecked > 0
									? sprintf(
											/* translators: %s: number of links */ __(
												'%s waiting to be checked',
												'scanvexa-seo'
											),
											num( by.unchecked )
									  )
									: __( 'Nothing waiting', 'scanvexa-seo' )
							}
						/>
					</Grid>
				</Disclosure>
			) }
		</div>
	);
}
