/**
 * llms.txt: settings, generator status, and a preview with the structure check.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useAction, useFetch } from '../../../api';
import {
	Badge,
	Button,
	Checkbox,
	Chip,
	Loading,
	Notice,
	TextArea,
	TextField,
} from '../../../components/ui';
import { Icon } from '../../../components/icons';
import { SettingsForm, useSection } from '../useSection';
import { Advanced, CodePanel, StatusBanner } from '../tabkit';
import { Switch } from '../yoast/blocks';
import { HeadSwitch } from '../yoast/appearance';
import { Grid, Panel } from '../yoast/panel';
import { Toggles } from '../yoast/toggles';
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
		// The heading badge already says "Disabled"; only explain the unsaved switch.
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
		<Panel
			title={ __( 'Preview and check', 'scanvexa-seo' ) }
			description={ __(
				'Builds the file from your saved settings and runs the structure check, without publishing anything.',
				'scanvexa-seo'
			) }
		>
			{ dirty && (
				<Notice status="info">
					{ __(
						'You have unsaved changes. The preview uses the saved settings.',
						'scanvexa-seo'
					) }
				</Notice>
			) }
			<div className="scvx-tk-actions">
				<Button primary loading={ busy } onClick={ generate }>
					<Icon name="refresh" size={ 16 } /> { __( 'Generate preview', 'scanvexa-seo' ) }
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
		</Panel>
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

	const on = !! v.enabled;
	return (
		<div className="scvx-gp-page">
			<SettingsForm state={ s } onSubmit={ submit }>
				<Panel
					lead
					title={ __( 'llms.txt', 'scanvexa-seo' ) }
					description={ __(
						'A Markdown index of your site for AI assistants (llmstxt.org), served at /llms.txt. AI tools that support the format can read it to find your main pages.',
						'scanvexa-seo'
					) }
					actions={
						<div className="scvx-gp-headrow">
							<Badge tone={ on ? 'ok' : 'off' }>
								{ on
									? __( 'Enabled', 'scanvexa-seo' )
									: __( 'Disabled', 'scanvexa-seo' ) }
							</Badge>
							<HeadSwitch
								label={ __( 'Enable llms.txt', 'scanvexa-seo' ) }
								checked={ on }
								onChange={ ( x ) => s.setValue( 'enabled', x ) }
							/>
						</div>
					}
				>
					<Status status={ status } enabled={ on } />
				</Panel>

				{ on && (
					<Panel
						title={ __( 'Content', 'scanvexa-seo' ) }
						description={ __(
							'Choose what is listed. Only published, public, non-password-protected, indexable content is included.',
							'scanvexa-seo'
						) }
					>
						{ types.loading && <Loading inline /> }
						{ postTypes.length > 0 && (
							<Toggles
								legend={ __( 'Post types to include', 'scanvexa-seo' ) }
								items={ postTypes.map( ( type ) => ( {
									value: type.name,
									label: type.label,
								} ) ) }
								value={ selected }
								onChange={ ( list ) => s.setValue( 'post_types', list ) }
							/>
						) }
						<TextArea
							rows={ 2 }
							label={ __( 'Summary (optional)', 'scanvexa-seo' ) }
							help={ __(
								'Shown as the blockquote under the title. Leave blank to use your site tagline.',
								'scanvexa-seo'
							) }
							{ ...s.bind( 'summary' ) }
						/>
						<Advanced
							title={ __( 'Advanced options', 'scanvexa-seo' ) }
							defaultOpen={ !! v.include_full }
						>
							<Grid>
								<TextField
									type="number"
									min={ 1 }
									max={ 1000 }
									label={ __( 'Maximum links per post type', 'scanvexa-seo' ) }
									{ ...s.bind( 'max_links' ) }
								/>
							</Grid>
							<div className="scvx-gp-switches">
								<Switch
									label={ __(
										'Also generate llms-full.txt (page text inline)',
										'scanvexa-seo'
									) }
									{ ...s.bindToggle( 'include_full' ) }
								/>
							</div>
						</Advanced>
					</Panel>
				) }
			</SettingsForm>

			<Preview includeFull={ !! v.include_full } dirty={ s.dirty } />
		</div>
	);
}
