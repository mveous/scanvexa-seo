/**
 * AI Providers tab: API keys (verified on save, never shown again), model per
 * provider, active provider, monthly request limit and usage totals.
 * Saved keys are displayed only as a masked suffix from the server.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../../api';
import { ChevronIcon, LockIcon } from '../../../components/icons';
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
import { Hint, Meter, useUid } from '../parts';
import { SettingsForm } from '../useSection';
import { Panel } from '../yoast/panel';

function KeyInput( { value, onChange, disabled } ) {
	const id = useUid( 'scvx-st-key' );
	const input = useRef( null );
	// Update the DOM property directly so the API key is never written to an HTML attribute.
	useEffect( () => {
		if ( input.current && input.current.value !== value ) {
			input.current.value = value;
		}
	}, [ value ] );
	return (
		<div className="scvx-st-field">
			<label className="scvx-st-field__label" htmlFor={ id }>
				{ __( 'API key', 'scanvexa-seo' ) }
			</label>
			<input
				id={ id }
				ref={ input }
				className="scvx-st-input"
				type="password"
				autoComplete="new-password"
				spellCheck="false"
				disabled={ disabled }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			<Hint>
				{ __(
					'Checked with the provider when you save, then stored encrypted.',
					'scanvexa-seo'
				) }
			</Hint>
		</div>
	);
}

/** What a provider is, shown under its name. */
const about = ( id ) =>
	( {
		openai: __( 'Uses GPT models through your own OpenAI account.', 'scanvexa-seo' ),
		gemini: __( 'Uses Gemini models through your own Google account.', 'scanvexa-seo' ),
		anthropic: __( 'Uses Claude models through your own Anthropic account.', 'scanvexa-seo' ),
	} )[ id ] || __( 'Uses your own account with this provider.', 'scanvexa-seo' );

function ModelField( { providerId, value, onChange } ) {
	// Reopening a provider reads its cached model list from the server.
	const { data, error } = useFetch( `ai/providers/${ providerId }/models` );
	const models = data?.models || [];
	const options = [
		{ value: '', label: __( 'Provider default', 'scanvexa-seo' ) },
		...models.map( ( model ) => ( { value: model.id, label: model.label } ) ),
	];
	if ( value && ! models.some( ( model ) => model.id === value ) ) {
		options.push( { value, label: value } );
	}
	return (
		<SelectField
			label={ __( 'Model', 'scanvexa-seo' ) }
			value={ value }
			options={ options }
			onChange={ onChange }
			disabled={ ! data }
			help={
				error ||
				__( 'Provider default uses a model with known pricing. Choose a model if Scanvexa has no pricing for the available options.', 'scanvexa-seo' )
			}
		/>
	);
}

function ProviderAccordion( {
	provider,
	index,
	active,
	open,
	onToggle,
	saving,
	keyValue,
	model,
	onKey,
	onModel,
	onActive,
	onRemove,
} ) {
	const panelId = useUid( 'scvx-provider' );
	let status = __( 'Not connected', 'scanvexa-seo' );
	if ( provider.has_key ) {
		status = active ? __( 'Active', 'scanvexa-seo' ) : __( 'Connected', 'scanvexa-seo' );
	}

	return (
		<div className="scvx-st-provider">
			<div className="scvx-st-provider__header">
				<button
					type="button"
					className="scvx-st-provider__head"
					aria-expanded={ open }
					aria-controls={ panelId }
					onClick={ onToggle }
				>
					<span
						className={ `scvx-st-avatar scvx-st-avatar--${ provider.logo_url ? 'brand' : index % 5 }` }
						aria-hidden="true"
					>
						{ provider.logo_url ? (
							<img src={ provider.logo_url } alt="" width="24" height="24" />
						) : (
							( provider.label || '?' ).charAt( 0 ).toUpperCase()
						) }
					</span>
					<span className="scvx-st-provider__titles">
						<span className="scvx-st-provider__name">{ provider.label }</span>
						<span
							className={ `scvx-st-tag ${ provider.has_key ? 'scvx-st-tag--active' : '' }` }
						>
							{ status }
						</span>
						<span className="scvx-st-provider__desc">{ about( provider.id ) }</span>
					</span>
					<ChevronIcon size={ 18 } className="scvx-st-provider__chevron" />
				</button>
			</div>

			<div id={ panelId } className="scvx-st-provider__panel" hidden={ ! open }>
				{ provider.has_key ? (
					<>
						<div className="scvx-st-key-mask">
							<LockIcon size={ 16 } />
							<code>{ provider.masked }</code>
						</div>
						<div className="scvx-tk-actions">
							{ ! active && (
								<Button onClick={ onActive } disabled={ saving }>
									{ __( 'Use as active provider', 'scanvexa-seo' ) }
								</Button>
							) }
							<ConfirmButton
								label={ __( 'Remove key', 'scanvexa-seo' ) }
								confirmLabel={ __( 'Yes, remove key', 'scanvexa-seo' ) }
								onConfirm={ onRemove }
								busy={ saving }
								disabled={ saving }
							/>
						</div>
					</>
				) : (
					<KeyInput
						value={ keyValue }
						disabled={ saving }
						onChange={ onKey }
					/>
				) }

				{ open && provider.has_key && (
					<ModelField providerId={ provider.id } value={ model } onChange={ onModel } />
				) }
			</div>
		</div>
	);
}

export default function AiTab() {
	const toast = useToast();
	const { data, error, reload } = useFetch( 'ai/providers' );
	const [ server, setServer ] = useState( null );
	const [ keys, setKeys ] = useState( {} );
	const [ openProvider, setOpenProvider ] = useState( null );
	const [ models, setModels ] = useState( {} );
	const [ active, setActive ] = useState( '' );
	const [ limit, setLimit ] = useState( '0' );
	const [ saving, setSaving ] = useState( false );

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

	const discard = () => {
		setKeys( {} );
		adopt( server );
	};

	const remove = async ( provider ) => {
		if ( saving ) {
			return;
		}
		setSaving( true );
		try {
			adopt( await api.del( `ai/providers/${ provider.id }/key` ) );
			setKeys( ( prev ) => ( { ...prev, [ provider.id ]: '' } ) );
			toast.success( __( 'API key removed.', 'scanvexa-seo' ) );
		} catch ( err ) {
			toast.error( err.message );
		} finally {
			setSaving( false );
		}
	};

	const initialProvider = server.providers.find( ( provider ) => provider.has_key && provider.id === server.active_provider );
	const expandedProvider = openProvider ?? initialProvider?.id ?? server.providers[ 0 ]?.id;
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
			onSubmit={ save }
			onReset={ discard }
			dirty={ dirty }
			saving={ saving }
		>
			<div className="scvx-st-providers">
				{ server.providers.map( ( provider, index ) => (
					<ProviderAccordion
						key={ provider.id }
						provider={ provider }
						index={ index }
						active={ provider.has_key && active === provider.id }
						open={ expandedProvider === provider.id }
						onToggle={ () => setOpenProvider( expandedProvider === provider.id ? '' : provider.id ) }
						saving={ saving }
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

			<Panel
				title={ __( 'Usage limit', 'scanvexa-seo' ) }
				description={ __( 'Set a maximum number of requests per month.', 'scanvexa-seo' ) }
			>
				<TextField
					type="number"
					min="0"
					step="1"
					label={ __( 'Monthly AI request limit', 'scanvexa-seo' ) }
					help={ __( '0 means unlimited.', 'scanvexa-seo' ) }
					value={ limit }
					onChange={ setLimit }
				/>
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
				{ usage.unpriced > 0 && (
					<Hint>
						{ sprintf(
							/* translators: %s: number of AI requests */
							_n(
								'The cost of %s request is not included, because the price of its model is not known.',
								'The cost of %s requests is not included, because the price of their model is not known.',
								usage.unpriced,
								'scanvexa-seo'
							),
							Number( usage.unpriced ).toLocaleString()
						) }
					</Hint>
				) }
				{ Object.keys( usage.by_provider || {} ).length > 0 && (
					<Hint>
						{ Object.entries( usage.by_provider )
							.map( ( [ id, count ] ) => `${ id }: ${ count }` )
							.join( ' · ' ) }
					</Hint>
				) }
			</Panel>
		</SettingsForm>
	);
}
