/**
 * Bulk AI: pick posts, generate SEO titles and descriptions in batches,
 * review/edit the suggestions, then apply only what is accepted.
 * Nothing is saved until Apply.
 */
import { useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../api';
import { adminUrl, navigate, useParams } from '../../app/router';
import { Icon } from '../../components/icons';
import { useToast } from '../../components/toasts';
import {
	Badge,
	Button,
	Card,
	Checkbox,
	Empty,
	ErrorBox,
	Loading,
	Notice,
	Pagination,
	SelectField,
	TextField,
	selectedLabel,
} from '../../components/ui';
import './style.css';

const LIMITS = { title: 60, description: 160 };
const FIELDS = [ 'title', 'description' ];
const APPLY_CHUNK = 25;

export default function BulkAi( { config } ) {
	const params = useParams();
	const toast = useToast();
	const query = {
		post_type: params.post_type || 'post',
		missing: params.missing || 'any',
		s: params.s || '',
		paged: Math.max( 1, parseInt( params.paged, 10 ) || 1 ),
	};
	const { data, loading, error, reload } = useFetch( 'bulk-ai/posts', query );

	const [ search, setSearch ] = useState( query.s );
	const [ selected, setSelected ] = useState( new Set() );
	const [ opts, setOpts ] = useState( { title: true, description: true, overwrite: false } );
	const [ sugg, setSugg ] = useState( {} ); // id -> { title|description: { value, accept, error, saved } }
	const [ saved, setSaved ] = useState( {} ); // id -> values applied this session
	const [ run, setRun ] = useState( { busy: false, done: 0, total: 0, text: '' } );
	const [ message, setMessage ] = useState( null );
	const [ applying, setApplying ] = useState( false );
	const stop = useRef( false );

	if ( config.can && config.can.use_ai_generation === false ) {
		return (
			<Notice status="error">
				{ __( 'You do not have permission to use Bulk AI.', 'scanvexa-seo' ) }
			</Notice>
		);
	}

	const items = data ? data.items : [];
	const current = ( row, field ) => {
		const override = saved[ row.id ] && saved[ row.id ][ field ];
		if ( override !== undefined ) {
			return override;
		}
		return field === 'title' ? row.seoTitle : row.description;
	};

	const setField = ( id, field, patch ) =>
		setSugg( ( all ) => ( {
			...all,
			[ id ]: {
				...all[ id ],
				[ field ]: { ...( all[ id ] && all[ id ][ field ] ), ...patch },
			},
		} ) );

	const setFilter = ( patch ) => {
		setSelected( new Set() );
		navigate( { ...patch, paged: null } );
	};

	const generate = async () => {
		const rows = items.filter( ( row ) => selected.has( row.id ) );
		if ( ! rows.length ) {
			setMessage( {
				status: 'error',
				text: __( 'Select at least one post.', 'scanvexa-seo' ),
			} );
			return;
		}
		const queue = [];
		FIELDS.forEach( ( field ) => {
			if ( ! opts[ field ] ) {
				return;
			}
			const todo = rows.filter( ( row ) => opts.overwrite || ! current( row, field ) );
			for ( let i = 0; i < todo.length; i += data.batchSize ) {
				queue.push( { field, rows: todo.slice( i, i + data.batchSize ) } );
			}
		} );
		const total = queue.reduce( ( sum, job ) => sum + job.rows.length, 0 );
		if ( ! total ) {
			setMessage( {
				status: 'error',
				text: __(
					'Nothing to generate. Tick a field, or choose to replace existing values.',
					'scanvexa-seo'
				),
			} );
			return;
		}

		stop.current = false;
		setMessage( null );
		let done = 0;
		let outcome = __( 'Finished. Review the suggestions, then click Apply.', 'scanvexa-seo' );
		let status = 'success';

		while ( queue.length ) {
			if ( stop.current ) {
				outcome = __(
					'Stopped. Suggestions generated so far are ready to review.',
					'scanvexa-seo'
				);
				status = 'info';
				break;
			}
			const job = queue.shift();
			setRun( {
				busy: true,
				done,
				total,
				/* translators: 1: current item, 2: total items */
				text: sprintf(
					__( 'Generating %1$d of %2$d…', 'scanvexa-seo' ),
					Math.min( done + 1, total ),
					total
				),
			} );
			try {
				const res = await api.post( 'bulk-ai/generate', {
					post_ids: job.rows.map( ( row ) => row.id ),
					fields: [ job.field ],
				} );
				( res.results || [] ).forEach( ( result ) => {
					if ( result.error ) {
						setField( result.post_id, job.field, {
							error: result.error,
							value: undefined,
							accept: false,
						} );
					} else if ( result[ job.field ] ) {
						setField( result.post_id, job.field, {
							value: result[ job.field ],
							accept: true,
							error: '',
						} );
					}
				} );
				done += job.rows.length;
				if ( res.halted ) {
					const failed = ( res.results || [] ).find( ( result ) => result.error );
					/* translators: %s: reason, e.g. the usage limit message */
					outcome = sprintf(
						__( 'Stopped because the AI usage limit was reached. %s', 'scanvexa-seo' ),
						failed ? failed.error : ''
					);
					status = 'error';
					break;
				}
			} catch ( err ) {
				job.rows.forEach( ( row ) =>
					setField( row.id, job.field, {
						error: err.message,
						value: undefined,
						accept: false,
					} )
				);
				outcome = err.message;
				status = 'error';
				break;
			}
		}
		setRun( { busy: false, done, total, text: outcome } );
		setMessage( { status, text: outcome } );
	};

	const accepted = [];
	Object.keys( sugg ).forEach( ( id ) => {
		const item = { post_id: parseInt( id, 10 ) };
		FIELDS.forEach( ( field ) => {
			const s = sugg[ id ][ field ];
			if ( s && s.accept && s.value && s.value.trim() ) {
				item[ field ] = s.value;
			}
		} );
		if ( item.title || item.description ) {
			accepted.push( item );
		}
	} );

	const markSaved = ( chunk, ids ) => {
		const done = chunk.filter( ( item ) => ids.has( item.post_id ) );
		setSaved( ( all ) => {
			const next = { ...all };
			done.forEach( ( item ) => {
				next[ item.post_id ] = { ...next[ item.post_id ] };
				FIELDS.forEach( ( field ) => {
					if ( item[ field ] ) {
						next[ item.post_id ][ field ] = item[ field ];
					}
				} );
			} );
			return next;
		} );
		setSugg( ( all ) => {
			const next = { ...all };
			done.forEach( ( item ) => {
				next[ item.post_id ] = { ...next[ item.post_id ] };
				FIELDS.forEach( ( field ) => {
					if ( item[ field ] ) {
						next[ item.post_id ][ field ] = { saved: true };
					}
				} );
			} );
			return next;
		} );
	};

	const apply = async () => {
		if ( ! accepted.length ) {
			setMessage( {
				status: 'error',
				text: __( 'Nothing to apply. Tick at least one reviewed row.', 'scanvexa-seo' ),
			} );
			return;
		}
		setApplying( true );
		let count = 0;
		try {
			for ( let i = 0; i < accepted.length; i += APPLY_CHUNK ) {
				const chunk = accepted.slice( i, i + APPLY_CHUNK );
				const res = await api.post( 'bulk-ai/apply', { items: chunk } );
				const ids = new Set( ( res.saved || [] ).map( Number ) );
				count += ids.size;
				markSaved( chunk, ids );
			}
			/* translators: %d: number of posts */
			const text = sprintf( __( 'Applied to %d posts.', 'scanvexa-seo' ), count );
			toast.success( text );
			setMessage( { status: 'success', text } );
		} catch ( err ) {
			toast.error( err.message );
			setMessage( { status: 'error', text: err.message } );
		}
		setApplying( false );
	};

	const allOn = items.length > 0 && items.every( ( row ) => selected.has( row.id ) );
	const toggleAll = () =>
		setSelected( allOn ? new Set() : new Set( items.map( ( row ) => row.id ) ) );
	const toggleOne = ( id ) => {
		const next = new Set( selected );
		if ( next.has( id ) ) {
			next.delete( id );
		} else {
			next.add( id );
		}
		setSelected( next );
	};

	/** One field of one post: current value, then the suggestion (before / after). */
	const renderField = ( row, field ) => {
		const s = sugg[ row.id ] && sugg[ row.id ][ field ];
		const value = current( row, field );
		const fieldName =
			field === 'title' ? __( 'title', 'scanvexa-seo' ) : __( 'description', 'scanvexa-seo' );
		const heading =
			field === 'title'
				? __( 'SEO title', 'scanvexa-seo' )
				: __( 'Meta description', 'scanvexa-seo' );
		const hasSuggestion = s && ! s.saved && ! s.error && s.value !== undefined;
		const len = hasSuggestion ? s.value.length : 0;
		return (
			<div
				className={ `scvx-bulkai__field ${
					hasSuggestion && s.accept ? 'is-accepted' : ''
				}` }
				key={ field }
			>
				<div className="scvx-bulkai__field-head">
					<span className="scvx-bulkai__field-name">{ heading }</span>
					{ s && s.saved && (
						<span className="scvx-bulkai__saved">
							<Icon name="check" size={ 14 } />
							{ __( 'Saved', 'scanvexa-seo' ) }
						</span>
					) }
				</div>
				<div className="scvx-bulkai__before">
					<span className="scvx-bulkai__tag">{ __( 'Now', 'scanvexa-seo' ) }</span>
					<span className="scvx-bulkai__current">
						{ value || <em>{ __( 'Not set', 'scanvexa-seo' ) }</em> }
					</span>
				</div>
				{ s && s.error && (
					<p className="scvx-bulkai__err">
						<Icon name="alert" size={ 14 } />
						{
							/* translators: %s: error message */ sprintf(
								__( 'Failed: %s', 'scanvexa-seo' ),
								s.error
							)
						}
					</p>
				) }
				{ hasSuggestion && (
					<div className="scvx-bulkai__after">
						<div className="scvx-bulkai__after-head">
							<span className="scvx-bulkai__tag scvx-bulkai__tag--new">
								{ __( 'Suggestion', 'scanvexa-seo' ) }
							</span>
							<label className="scvx-bulkai__accept">
								<input
									type="checkbox"
									checked={ !! s.accept }
									onChange={ ( event ) =>
										setField( row.id, field, { accept: event.target.checked } )
									}
									/* translators: %s: field name (title or description) */
									aria-label={ sprintf(
										__( 'Accept suggested %s', 'scanvexa-seo' ),
										fieldName
									) }
								/>
								{ __( 'Accept', 'scanvexa-seo' ) }
							</label>
						</div>
						<textarea
							className="scvx-bulkai__textarea"
							value={ s.value }
							rows={ field === 'title' ? 2 : 3 }
							onChange={ ( event ) =>
								setField( row.id, field, { value: event.target.value } )
							}
							/* translators: 1: field name, 2: post title */
							aria-label={ sprintf(
								__( 'Suggested %1$s for %2$s', 'scanvexa-seo' ),
								fieldName,
								row.title
							) }
						/>
						<span
							className={ `scvx-bulkai__len ${
								len > LIMITS[ field ] ? 'is-over' : ''
							}` }
						>{ `${ len } / ${ LIMITS[ field ] }` }</span>
					</div>
				) }
			</div>
		);
	};

	const showBar = selected.size > 0 || accepted.length > 0 || run.busy;
	const pct =
		run.total > 0 ? Math.round( ( Math.min( run.done, run.total ) / run.total ) * 100 ) : 0;

	return (
		<div className="scvx-bulkai">
			{ data && ! data.configured && (
				<Notice status="info">
					{ __( 'Connect an AI provider to generate suggestions.', 'scanvexa-seo' ) }{ ' ' }
					<a
						className="scvx-link"
						href={ adminUrl( config.pages?.settings || 'scanvexa-seo-settings', {
							tab: 'ai',
						} ) }
					>
						{ __( 'Open AI settings', 'scanvexa-seo' ) }
					</a>
				</Notice>
			) }

			<Card
				title={ __( 'Bulk AI titles and descriptions', 'scanvexa-seo' ) }
				description={ __(
					'Select posts, generate suggestions, then review and apply the ones you want.',
					'scanvexa-seo'
				) }
			>
				<form
					className="scvx-bulkai__filters"
					onSubmit={ ( event ) => {
						event.preventDefault();
						setFilter( { s: search } );
					} }
				>
					<SelectField
						label={ __( 'Post type', 'scanvexa-seo' ) }
						value={ query.post_type }
						options={
							data
								? data.types
								: [ { value: query.post_type, label: query.post_type } ]
						}
						onChange={ ( value ) => setFilter( { post_type: value } ) }
					/>
					<SelectField
						label={ __( 'Show', 'scanvexa-seo' ) }
						value={ query.missing }
						options={ [
							{ value: 'any', label: __( 'All posts', 'scanvexa-seo' ) },
							{
								value: 'either',
								label: __( 'Missing title or description', 'scanvexa-seo' ),
							},
							{ value: 'title', label: __( 'Missing SEO title', 'scanvexa-seo' ) },
							{
								value: 'description',
								label: __( 'Missing meta description', 'scanvexa-seo' ),
							},
						] }
						onChange={ ( value ) => setFilter( { missing: value } ) }
					/>
					<TextField
						type="search"
						label={ __( 'Search posts', 'scanvexa-seo' ) }
						value={ search }
						onChange={ setSearch }
					/>
					<Button type="submit">{ __( 'Filter', 'scanvexa-seo' ) }</Button>
				</form>
			</Card>

			{ loading && ! data && <Loading /> }
			{ error && <ErrorBox message={ error } onRetry={ reload } /> }

			{ data && items.length === 0 && (
				<Card>
					<Empty
						icon="search"
						title={ __( 'No posts match these filters.', 'scanvexa-seo' ) }
						action={
							<Button
								onClick={ () => {
									setSearch( '' );
									setFilter( { s: '', missing: 'any' } );
								} }
							>
								{ __( 'Show all posts', 'scanvexa-seo' ) }
							</Button>
						}
					>
						{ __( 'Try a different post type or show all posts.', 'scanvexa-seo' ) }
					</Empty>
				</Card>
			) }

			{ data && items.length > 0 && (
				<Card className="scvx-bulkai__workspace">
					<div className="scvx-bulkai__options">
						<span className="scvx-bulkai__options-label">
							{ __( 'Generate', 'scanvexa-seo' ) }
						</span>
						<Checkbox
							label={ __( 'SEO titles', 'scanvexa-seo' ) }
							checked={ opts.title }
							onChange={ ( v ) => setOpts( { ...opts, title: v } ) }
						/>
						<Checkbox
							label={ __( 'Meta descriptions', 'scanvexa-seo' ) }
							checked={ opts.description }
							onChange={ ( v ) => setOpts( { ...opts, description: v } ) }
						/>
						<Checkbox
							label={ __( 'Replace existing values', 'scanvexa-seo' ) }
							checked={ opts.overwrite }
							onChange={ ( v ) => setOpts( { ...opts, overwrite: v } ) }
						/>
					</div>

					{ ( run.busy || run.total > 0 ) && (
						<div className="scvx-bulkai__progress">
							<div
								className="scvx-progress scvx-bulkai__bar"
								role="progressbar"
								aria-valuemin={ 0 }
								aria-valuemax={ run.total || 1 }
								aria-valuenow={ run.done }
								aria-label={ __( 'Generation progress', 'scanvexa-seo' ) }
							>
								<div
									className="scvx-progress__bar"
									style={ { inlineSize: `${ pct }%` } }
								/>
							</div>
							<span role="status">{ run.text }</span>
							{ run.busy && (
								<Button
									onClick={ () => {
										stop.current = true;
									} }
								>
									{ __( 'Stop', 'scanvexa-seo' ) }
								</Button>
							) }
						</div>
					) }
					{ message && (
						<div
							className={ `scvx-bulkai__message scvx-bulkai__message--${ message.status }` }
							role="status"
						>
							<Icon
								name={ message.status === 'success' ? 'check' : 'alert' }
								size={ 18 }
							/>
							<span>{ message.text }</span>
						</div>
					) }

					<div className="scvx-bulkai__list" role="list">
						<div className="scvx-bulkai__listhead">
							<label className="scvx-bulkai__selectall">
								<input
									type="checkbox"
									checked={ allOn }
									onChange={ toggleAll }
									aria-label={ __( 'Select all', 'scanvexa-seo' ) }
								/>
								{ __( 'Select all on this page', 'scanvexa-seo' ) }
							</label>
							<span className="scvx-bulkai__count" aria-live="polite">
								{ selectedLabel( selected.size ) }
							</span>
						</div>
						{ items.map( ( row ) => (
							<div
								key={ row.id }
								role="listitem"
								className={ `scvx-bulkai__row ${
									selected.has( row.id ) ? 'is-selected' : ''
								}` }
							>
								<div className="scvx-bulkai__post">
									<input
										type="checkbox"
										checked={ selected.has( row.id ) }
										onChange={ () => toggleOne( row.id ) }
										aria-label={ sprintf(
											/* translators: %s: post title */ __(
												'Select %s',
												'scanvexa-seo'
											),
											row.title || __( '(no title)', 'scanvexa-seo' )
										) }
									/>
									<div>
										<strong className="scvx-bulkai__post-title">
											{ row.title || __( '(no title)', 'scanvexa-seo' ) }
										</strong>
										<div>
											<Badge>{ row.status }</Badge>
										</div>
									</div>
								</div>
								<div className="scvx-bulkai__fields">
									{ renderField( row, 'title' ) }
									{ renderField( row, 'description' ) }
								</div>
							</div>
						) ) }
					</div>
					<Pagination
						page={ query.paged }
						total={ data.total }
						perPage={ data.perPage }
						onChange={ ( page ) => navigate( { paged: page > 1 ? page : null } ) }
					/>
				</Card>
			) }

			{ showBar && (
				<div
					className="scvx-bulkai__bar-sticky"
					role="group"
					aria-label={ __( 'Bulk actions', 'scanvexa-seo' ) }
				>
					<span className="scvx-bulkai__bar-count" aria-live="polite">
						{ selectedLabel( selected.size ) }
						{ accepted.length > 0 && (
							<span className="scvx-bulkai__bar-sub">
								{ sprintf(
									/* translators: %d: number of posts with accepted suggestions */ _n(
										'%d post ready to apply',
										'%d posts ready to apply',
										accepted.length,
										'scanvexa-seo'
									),
									accepted.length
								) }
							</span>
						) }
					</span>
					<span className="scvx-bulkai__actions">
						<Button
							primary
							onClick={ generate }
							disabled={
								run.busy ||
								selected.size === 0 ||
								! data.configured ||
								! ( opts.title || opts.description )
							}
						>
							<Icon name="sparkles" size={ 16 } />
							{ selected.size > 0
								? sprintf(
										/* translators: %d: number of selected posts */ __(
											'Generate for %d selected',
											'scanvexa-seo'
										),
										selected.size
								  )
								: __( 'Generate for selected', 'scanvexa-seo' ) }
						</Button>
						{ accepted.length > 0 && (
							<Button
								primary
								loading={ applying }
								disabled={ applying || run.busy }
								onClick={ apply }
							>
								<Icon name="check" size={ 16 } />
								{ sprintf(
									/* translators: %d: number of posts */ __(
										'Apply to %d posts',
										'scanvexa-seo'
									),
									accepted.length
								) }
							</Button>
						) }
					</span>
				</div>
			) }
		</div>
	);
}
