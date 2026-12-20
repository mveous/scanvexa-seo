/**
 * AI Providers tab: API keys (verified on save, never shown again), model per
 * provider, active provider, monthly request limit and usage totals.
 * Keys are write-only: the server only returns a masked hint.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../../api';
import { CheckIcon, LockIcon } from '../../../components/icons';
import { useToast } from '../../../components/toasts';
import {
	Button,
	ConfirmButton,
	ErrorBox,
	Loading,
	SelectField,
	Stat,
	TextField,
} from '../../../components/ui';
import { FieldGrid, Hint, Meter, SettingsCard, useUid } from '../parts';
import { SettingsForm } from '../useSection';
import { useModuleSection } from '../tabkit';
import { AssistantSections } from './abilities';

function KeyInput( { value, onChange, hasKey, onCancel } ) {
	const id = useUid( 'scvx-st-key' );
	const [ shown, setShown ] = useState( false );
	return (
		<div className="scvx-st-field">
			<label className="scvx-st-field__label" htmlFor={ id }>
				{ hasKey ? __( 'New API key', 'scanvexa-seo' ) : __( 'API key', 'scanvexa-seo' ) }
			</label>
			<div className="scvx-st-input-wrap">
				<input
					id={ id }
					className="scvx-st-input"
					type={ shown ? 'text' : 'password' }
					autoComplete="off"
					spellCheck="false"
					value={ value }
					onChange={ ( event ) => onChange( event.target.value ) }
				/>
				<button
					type="button"
					className="scvx-st-input-wrap__btn"
					onClick={ () => setShown( ! shown ) }
					aria-pressed={ shown }
				>
					{ shown ? __( 'Hide', 'scanvexa-seo' ) : __( 'Show', 'scanvexa-seo' ) }
				</button>
			</div>
			<Hint>
				{ __(
					'Checked with the provider when you save, then stored encrypted.',
					'scanvexa-seo'
				) }
			</Hint>
			{ onCancel && (
				<div>
					<Button ghost onClick={ onCancel }>
						{ __( 'Keep the saved key', 'scanvexa-seo' ) }
					</Button>
				</div>
			) }
		</div>
	);
}

function ProviderCard( {
	provider,
	index,
	active,
	keyValue,
	model,
	onKey,
	onModel,
	onActive,
	onRemove,
} ) {
	const [ replacing, setReplacing ] = useState( false );
	const [ models, setModels ] = useState( null );
	const [ modelsError, setModelsError ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const loadModels = () => {
		setBusy( true );
		setModelsError( null );
		return api
			.get( `ai/providers/${ provider.id }/models` )
			.then( ( data ) => setModels( data.models ) )
			.catch( ( error ) => setModelsError( error.message ) )
			.finally( () => setBusy( false ) );
	};

	useEffect( () => {
		if ( provider.has_key ) {
			loadModels();
		} else {
			setModels( null );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ provider.id, provider.has_key ] );

	// A saved replacement arrives as a new masked hint: leave "replace" mode.
	useEffect( () => {
		setReplacing( false );
	}, [ provider.masked ] );

	const options = [
		{ value: '', label: __( 'Provider default', 'scanvexa-seo' ) },
		...( models || [] ).map( ( m ) => ( { value: m.id, label: m.label } ) ),
	];
	if ( model && models && ! models.some( ( m ) => m.id === model ) ) {
		options.push( { value: model, label: model } );
	}

	return (
		<div className={ `scvx-st-provider ${ active ? 'is-active' : '' }` }>
			<div className="scvx-st-provider__head">
				<span
					className={ `scvx-st-avatar scvx-st-avatar--${ index % 5 }` }
					aria-hidden="true"
				>
					{ ( provider.label || '?' ).charAt( 0 ).toUpperCase() }
				</span>
				<div className="scvx-st-provider__titles">
					<h4 className="scvx-st-provider__name">{ provider.label }</h4>
					<div className="scvx-st-provider__tags">
						{ provider.has_key ? (
							<span className="scvx-st-tag scvx-st-tag--ok">
								<CheckIcon size={ 12 } />
								{ __( 'Connected', 'scanvexa-seo' ) }
							</span>
						) : (
							<span className="scvx-st-tag">
								{ __( 'Not connected', 'scanvexa-seo' ) }
							</span>
						) }
						{ active && (
							<span className="scvx-st-tag scvx-st-tag--active">
								{ __( 'Active', 'scanvexa-seo' ) }
							</span>
						) }
					</div>
				</div>
			</div>

			{ provider.has_key && ! replacing ? (
				<div className="scvx-st-keysaved">
					<LockIcon size={ 16 } />
					<span>{ __( 'Key saved', 'scanvexa-seo' ) }</span>
					<code aria-label={ __( 'Saved key (hidden)', 'scanvexa-seo' ) }>
						{ provider.masked }
					</code>
					<Button ghost onClick={ () => setReplacing( true ) }>
						{ __( 'Replace', 'scanvexa-seo' ) }
					</Button>
				</div>
			) : (
				<KeyInput
					value={ keyValue }
					onChange={ onKey }
					hasKey={ provider.has_key }
					onCancel={
						provider.has_key
							? () => {
									onKey( '' );
									setReplacing( false );
							  }
							: undefined
					}
				/>
			) }

			{ provider.has_key && (
				<>
					<div className="scvx-st-field">
						<SelectField
							label={ __( 'Model', 'scanvexa-seo' ) }
							value={ model }
							options={ options }
							onChange={ onModel }
							disabled={ ! models }
							help={ modelsError || undefined }
						/>
						<div>
							<Button ghost loading={ busy } onClick={ loadModels }>
								{ __( 'Refresh model list', 'scanvexa-seo' ) }
							</Button>
						</div>
					</div>
					<div className="scvx-st-provider__foot">
						{ active ? (
							<span className="scvx-st-tag scvx-st-tag--active">
								{ __( 'Active provider', 'scanvexa-seo' ) }
							</span>
						) : (
							<Button onClick={ onActive }>
								{ __( 'Use as active provider', 'scanvexa-seo' ) }
							</Button>
						) }
						<ConfirmButton
							label={ __( 'Remove key', 'scanvexa-seo' ) }
							confirmLabel={ __( 'Yes, remove key', 'scanvexa-seo' ) }
							onConfirm={ onRemove }
						/>
					</div>
				</>
			) }
		</div>
	);
}

export default function AiTab() {
	const toast = useToast();
	const { data, error, reload } = useFetch( 'ai/providers' );
	const [ server, setServer ] = useState( null );
	const [ keys, setKeys ] = useState( {} );
	const [ models, setModels ] = useState( {} );
	const [ active, setActive ] = useState( '' );
	const [ limit, setLimit ] = useState( '0' );
	const [ saving, setSaving ] = useState( false );
	const assistants = useModuleSection( 'abilities' );

	const adopt = ( next ) => {
		setServer( next );
		setModels( Object.fromEntries( next.providers.map( ( p ) => [ p.id, p.model ] ) ) );
		setActive( next.active_provider );
		setLimit( String( next.monthly_limit ) );
	};

	useEffect( () => {
		if ( data ) {
			adopt( data );
		}
	}, [ data ] );

	const dirty = server
		? Object.values( keys ).some( ( k ) => k.trim() !== '' ) ||
		  active !== server.active_provider ||
		  String( parseInt( limit || '0', 10 ) ) !== String( server.monthly_limit ) ||
		  server.providers.some( ( p ) => p.has_key && ( models[ p.id ] || '' ) !== p.model )
		: false;

	const anyDirty = dirty || assistants.dirty;

	// Warn before leaving with unsaved edits.
	useEffect( () => {
		if ( ! dirty ) {
			return undefined;
		}
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	if ( ! server ) {
		return error ? <ErrorBox message={ error } onRetry={ reload } /> : <Loading />;
	}

	const save = async () => {
		setSaving( true );
		try {
			const result = await api.post( 'ai/providers', {
				keys,
				models,
				active_provider: active,
				monthly_limit: Math.max( 0, parseInt( limit || '0', 10 ) || 0 ),
			} );
			const failed = result.errors || {};
			const ids = Object.keys( failed );
			adopt( result );
			setKeys( Object.fromEntries( ids.map( ( id ) => [ id, keys[ id ] ] ) ) );
			if ( ids.length ) {
				ids.forEach( ( id ) =>
					toast.error(
						`${ result.providers.find( ( p ) => p.id === id )?.label || id }: ${
							failed[ id ]
						}`
					)
				);
			} else {
				toast.success( __( 'Settings saved.', 'scanvexa-seo' ) );
			}
		} catch ( err ) {
			toast.error( err.message );
		} finally {
			setSaving( false );
		}
	};

	const saveAll = async () => {
		if ( dirty ) {
			await save();
		}
		if ( assistants.dirty ) {
			await assistants.save();
		}
	};

	const discard = () => {
		setKeys( {} );
		adopt( server );
		assistants.reset();
	};

	const remove = async ( provider ) => {
		try {
			adopt( await api.del( `ai/providers/${ provider.id }/key` ) );
			toast.success( __( 'API key removed.', 'scanvexa-seo' ) );
		} catch ( err ) {
			toast.error( err.message );
		}
	};

	const usage = server.usage;
	const limitNum = Number( server.monthly_limit ) || 0;
	const used = Number( server.month_requests ) || 0;
	const pct = limitNum > 0 ? used / limitNum : 0;
	let tone = 'ok';
	if ( pct >= 0.9 ) {
		tone = 'danger';
	} else if ( pct >= 0.7 ) {
		tone = 'warn';
	}

	return (
		<SettingsForm
			onSubmit={ saveAll }
			onReset={ discard }
			dirty={ anyDirty }
			saving={ saving || assistants.saving }
		>
			<p className="scvx-st-section-label">{ __( 'Providers', 'scanvexa-seo' ) }</p>
			<Hint>
				{ __(
					'Add your own API key for one or more providers, then pick which one is active.',
					'scanvexa-seo'
				) }
			</Hint>
			<div className="scvx-st-providers">
				{ server.providers.map( ( provider, index ) => (
					<ProviderCard
						key={ provider.id }
						provider={ provider }
						index={ index }
						active={ active === provider.id }
						keyValue={ keys[ provider.id ] || '' }
						model={ models[ provider.id ] || '' }
						onKey={ ( value ) =>
							setKeys( ( prev ) => ( { ...prev, [ provider.id ]: value } ) )
						}
						onModel={ ( value ) =>
							setModels( ( prev ) => ( { ...prev, [ provider.id ]: value } ) )
						}
						onActive={ () => setActive( provider.id ) }
						onRemove={ () => remove( provider ) }
					/>
				) ) }
			</div>

			<SettingsCard
				icon="chart"
				title={ __( 'Usage and limits', 'scanvexa-seo' ) }
				description={ __(
					'Requests are counted by this plugin. Costs are a rough estimate, not a bill.',
					'scanvexa-seo'
				) }
			>
				<div className="scvx-st-usage">
					<div className="scvx-st-usage__top">
						<span>
							<span className="scvx-st-usage__big">{ used.toLocaleString() }</span>{ ' ' }
							{ limitNum > 0
								? sprintf(
										/* translators: %s: monthly limit */ __(
											'of %s requests this month',
											'scanvexa-seo'
										),
										limitNum.toLocaleString()
								  )
								: __( 'requests this month', 'scanvexa-seo' ) }
						</span>
						{ limitNum > 0 && (
							<span
								className={ `scvx-st-tag scvx-st-tag--${
									tone === 'ok' ? 'ok' : tone
								}` }
							>{ `${ Math.min( 100, Math.round( pct * 100 ) ) }%` }</span>
						) }
					</div>
					{ limitNum > 0 && (
						<Meter
							value={ used }
							max={ limitNum }
							tone={ tone }
							label={ __( 'Monthly requests used', 'scanvexa-seo' ) }
						/>
					) }
				</div>

				<div className="scvx-st-stats">
					<Stat
						icon="trend"
						label={ __( 'Requests, last 30 days', 'scanvexa-seo' ) }
						value={ usage.requests }
					/>
					<Stat
						icon="layers"
						label={ __( 'Tokens, last 30 days', 'scanvexa-seo' ) }
						value={ Number( usage.tokens ).toLocaleString() }
					/>
					<Stat
						label={ __( 'Estimated cost, last 30 days', 'scanvexa-seo' ) }
						value={ `$${ Number( usage.cost ).toFixed( 2 ) }` }
						hint={ __( 'A rough estimate, not a bill.', 'scanvexa-seo' ) }
					/>
				</div>
				{ Object.keys( usage.by_provider || {} ).length > 0 && (
					<Hint>
						{ Object.entries( usage.by_provider )
							.map( ( [ id, count ] ) => `${ id }: ${ count }` )
							.join( ' · ' ) }
					</Hint>
				) }

				<FieldGrid>
					<TextField
						type="number"
						min="0"
						step="1"
						label={ __( 'Monthly AI request limit', 'scanvexa-seo' ) }
						help={ __(
							'0 = unlimited. Since you use your own API key, this is a self-imposed guardrail, not a plugin-enforced quota.',
							'scanvexa-seo'
						) }
						value={ limit }
						onChange={ setLimit }
					/>
				</FieldGrid>
			</SettingsCard>

			<p className="scvx-st-section-label">
				{ __( 'AI assistants and MCP', 'scanvexa-seo' ) }
			</p>
			<Hint>
				{ __(
					'Let tools such as Claude Code connect to this site and fix SEO issues. Your API keys above are never shared with them.',
					'scanvexa-seo'
				) }
			</Hint>
			<AssistantSections s={ assistants } />
		</SettingsForm>
	);
}
