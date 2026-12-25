/**
 * llms.txt: settings, generator status, and a preview with the structure check.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useAction, useFetch } from '../../../api';
import {
	Button,
	Checkbox,
	Chip,
	Loading,
	Notice,
	TextArea,
	TextField,
} from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Advanced, CodePanel, StatusBanner } from '../tabkit';
import { typeHelp } from '../typeHelp';
import { Switch } from '../yoast/blocks';
import { Panel, Switches } from '../yoast/panel';
import './llms.css';

function Status( { status, enabled } ) {
	const { data, loading, error, reload } = status;

	if ( loading && ! data ) {
		return <Loading inline />;
	}
	if ( error || ! data ) {
		return <Notice status="error">{ error }</Notice>;
	}
	if ( data.conflict ) {
		return (
			<StatusBanner
				tone="warn"
				title={ __( 'Another llms.txt exists', 'scanvexa-seo' ) }
				text={ data.conflict }
			/>
		);
	}
	if ( ! data.enabled ) {
		// The switch already shows it is off; only explain the unsaved change.
		return enabled ? (
			<StatusBanner
				tone="info"
				title={ __( 'Save to turn on llms.txt', 'scanvexa-seo' ) }
				text={ __(
					'The file is generated and served at /llms.txt once you save.',
					'scanvexa-seo'
				) }
			/>
		) : null;
	}
	if ( data.errors.length > 0 ) {
		return (
			<StatusBanner
				tone="warn"
				icon="alert"
				title={ __( 'Structure check failed, file not served', 'scanvexa-seo' ) }
				text={
					<>
						{ __(
							'The generated file failed the llms.txt structure check and is not being served:',
							'scanvexa-seo'
						) }
						<ul className="scvx-llms-errors">
							{ data.errors.map( ( message ) => (
								<li key={ message }>{ message }</li>
							) ) }
						</ul>
					</>
				}
			>
				<Button onClick={ reload }>{ __( 'Check again', 'scanvexa-seo' ) }</Button>
			</StatusBanner>
		);
	}
	if ( data.empty ) {
		return (
			<StatusBanner
				tone="warn"
				icon="info"
				title={ __( 'No eligible content yet', 'scanvexa-seo' ) }
				text={ __(
					'No eligible content yet, so /llms.txt returns 404. Select at least one post type that has published, indexable content.',
					'scanvexa-seo'
				) }
			/>
		);
	}
	return (
		<StatusBanner
			tone="ok"
			title={ __( 'Serving llms.txt', 'scanvexa-seo' ) }
			text={ <code>{ data.url }</code> }
		>
			<Chip tone="ok" icon="check">
				{ __( 'Structure check passed', 'scanvexa-seo' ) }
			</Chip>
		</StatusBanner>
	);
}

function Preview( { includeFull, dirty } ) {
	const [ full, setFull ] = useState( false );
	const [ result, setResult ] = useState( null );
	const { run, busy, error } = useAction( ( wantFull ) =>
		api.post( 'llms/preview', { full: wantFull } )
	);

	const generate = async () => {
		const data = await run( full );
		if ( data ) {
			setResult( data );
		}
	};

	return (
		<>
			{ dirty && (
				<Notice status="info">
					{ __(
						'You have unsaved changes. The preview uses the saved settings.',
						'scanvexa-seo'
					) }
				</Notice>
			) }
			<div className="scvx-tk-actions">
				<Button loading={ busy } onClick={ generate }>
					{ __( 'Preview llms.txt', 'scanvexa-seo' ) }
				</Button>
				{ includeFull && (
					<Checkbox
						label={ __( 'Preview llms-full.txt instead', 'scanvexa-seo' ) }
						checked={ full }
						onChange={ setFull }
					/>
				) }
			</div>
			{ error && <Notice status="error">{ error }</Notice> }
			{ result && result.empty && (
				<p className="scvx-tk-hint">
					{ __( 'No eligible content to list yet.', 'scanvexa-seo' ) }
				</p>
			) }
			{ result && ! result.empty && (
				<>
					<div className="scvx-tk-actions" aria-live="polite">
						{ result.errors.length === 0 ? (
							<Chip tone="ok" icon="check">
								{ __( 'Structure check passed', 'scanvexa-seo' ) }
							</Chip>
						) : (
							<Chip tone="warn" icon="alert">
								{ __( 'Structure check failed', 'scanvexa-seo' ) }
							</Chip>
						) }
						<Chip tone="off" icon="file">
							{
								/* translators: %s: file size in bytes */ sprintf(
									__( '%s bytes', 'scanvexa-seo' ),
									result.bytes.toLocaleString()
								)
							}
						</Chip>
						{ result.truncated && (
							<Chip tone="warn">
								{ __( 'Showing the first part only', 'scanvexa-seo' ) }
							</Chip>
						) }
					</div>
					{ result.errors.length > 0 && (
						<Notice status="error">
							{ __( 'Structure check failed:', 'scanvexa-seo' ) }
							<ul className="scvx-llms-errors">
								{ result.errors.map( ( message ) => (
									<li key={ message }>{ message }</li>
								) ) }
							</ul>
						</Notice>
					) }
					<CodePanel
						title={ full ? 'llms-full.txt' : 'llms.txt' }
						label={ __( 'llms.txt preview', 'scanvexa-seo' ) }
					>
						{ result.body }
					</CodePanel>
				</>
			) }
		</>
	);
}

export default function Tab() {
	const s = useSection( 'llms' );
	const status = useFetch( 'llms/status' );
	const types = useFetch( 'tools/content-types' );
	const v = s.values || {};
	const selected = v.post_types || [];
	const postTypes = ( types.data?.post_types || [] ).filter(
		( type ) => type.name !== 'attachment'
	);

	const submit = async () => {
		const data = await s.save();
		if ( data ) {
			status.reload();
		}
	};

	return (
		<SettingsForm state={ s } onSubmit={ submit }>
			<Status status={ status } enabled={ !! v.enabled } />
			<Panel
				title={ __( 'Text index', 'scanvexa-seo' ) }
				description={ __(
					'Publish an llms.txt index of public, indexable content for AI assistants.',
					'scanvexa-seo'
				) }
			>
				{ types.loading && <Loading inline /> }
				<Switches>
					<Switch
						label={ __( 'Enable llms.txt', 'scanvexa-seo' ) }
						help={ __( 'Publishes the file at /llms.txt on your site.', 'scanvexa-seo' ) }
						{ ...s.bindToggle( 'enabled' ) }
					/>
					{ postTypes.map( ( type ) => (
						<Switch
							key={ type.name }
							label={ sprintf(
								/* translators: %s: content type name, such as Posts */ __(
									'Include %s',
									'scanvexa-seo'
								),
								type.label
							) }
							help={ typeHelp( type.name ) }
							checked={ selected.includes( type.name ) }
							onChange={ ( on ) => {
								const rest = selected.filter( ( name ) => name !== type.name );
								s.setValue( 'post_types', on ? [ ...rest, type.name ] : rest );
							} }
						/>
					) ) }
				</Switches>
				<TextArea
					rows={ 3 }
					label={ __( 'Site summary', 'scanvexa-seo' ) }
					help={ __( 'Leave blank to use your site tagline.', 'scanvexa-seo' ) }
					{ ...s.bind( 'summary' ) }
				/>
				<Preview includeFull={ !! v.include_full } dirty={ s.dirty } />
			</Panel>
			<Advanced
				title={ __( 'Index limits', 'scanvexa-seo' ) }
				description={ __( 'Set how much content the index holds.', 'scanvexa-seo' ) }
			>
				<TextField
					type="number"
					min={ 1 }
					max={ 1000 }
					label={ __( 'Maximum links per type', 'scanvexa-seo' ) }
					help={ __( 'The most recently updated items are listed, up to this number.', 'scanvexa-seo' ) }
					{ ...s.bind( 'max_links' ) }
				/>
				<Switch
					label={ __( 'Include llms-full.txt', 'scanvexa-seo' ) }
					help={ __( 'Also publishes the page text inline.', 'scanvexa-seo' ) }
					{ ...s.bindToggle( 'include_full' ) }
				/>
			</Advanced>
		</SettingsForm>
	);
}
