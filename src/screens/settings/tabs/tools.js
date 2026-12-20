/**
 * Tools: robots.txt editor, IndexNow, import from other SEO plugins, and
 * settings export / import.
 */
import { useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { api, useAction, useFetch } from '../../../api';
import { useToast } from '../../../components/toasts';
import {
	Button,
	Checkbox,
	Chip,
	Empty,
	ErrorBox,
	Loading,
	Notice,
	TextArea,
} from '../../../components/ui';
import { Icon } from '../../../components/icons';
import { SettingsForm, useSection } from '../useSection';
import { Rows, Section, TabPage, ToggleRow } from '../tabkit';

function ImportRow( { item, onChanged } ) {
	const toast = useToast();
	const [ overwrite, setOverwrite ] = useState( false );
	const [ running, setRunning ] = useState( false );
	const [ progress, setProgress ] = useState( null );
	const stop = useRef( false );

	const start = async () => {
		stop.current = false;
		setRunning( true );
		let after = item.cursor;
		let posts = 0;
		let fields = 0;
		try {
			// One batch (100 posts) per request until the source is exhausted.
			for (;;) {
				const batch = await api.post( 'tools/import', {
					source: item.source,
					after,
					overwrite,
				} );
				posts += batch.processed;
				fields += batch.fields;
				after = batch.cursor;
				setProgress( { posts, fields } );
				if ( batch.done ) {
					toast.success(
						sprintf(
							/* translators: 1: number of posts, 2: number of fields */
							__(
								'Import finished: %1$d posts, %2$d fields copied.',
								'scanvexa-seo'
							),
							posts,
							fields
						)
					);
					break;
				}
				if ( stop.current ) {
					toast.success(
						sprintf(
							/* translators: 1: number of posts, 2: number of fields */
							__(
								'Import paused after %1$d posts (%2$d fields). Continue whenever you are ready.',
								'scanvexa-seo'
							),
							posts,
							fields
						)
					);
					break;
				}
			}
		} catch ( error ) {
			toast.error( error.message );
		} finally {
			setRunning( false );
			onChanged();
		}
	};

	const percent =
		progress && item.count > 0
			? Math.min( 100, Math.round( ( progress.posts / item.count ) * 100 ) )
			: 0;

	return (
		<li className="scvx-tk-import">
			<div className="scvx-tk-import__head">
				<span className="scvx-tk-import__icon">
					<Icon name="plug" size={ 18 } />
				</span>
				<div className="scvx-tk-import__title">
					<strong>{ item.label }</strong>
					<span className="scvx-tk-hint">
						{ sprintf(
							/* translators: %d: number of posts with data from the other plugin */
							_n(
								'%d post has data',
								'%d posts have data',
								item.count,
								'scanvexa-seo'
							),
							item.count
						) }
					</span>
				</div>
				{ item.cursor > 0 && ! running && (
					<Chip tone="warn" icon="clock">
						{ __( 'Partly imported', 'scanvexa-seo' ) }
					</Chip>
				) }
				{ item.count === 0 && (
					<Chip tone="off">{ __( 'Nothing to import', 'scanvexa-seo' ) }</Chip>
				) }
			</div>
			{ running && (
				<div className="scvx-tk-import__progress">
					<div
						className="scvx-progress"
						role="progressbar"
						aria-label={ __( 'Import progress', 'scanvexa-seo' ) }
						aria-valuemin={ 0 }
						aria-valuemax={ 100 }
						aria-valuenow={ percent }
					>
						<div className="scvx-progress__bar" style={ { width: `${ percent }%` } } />
					</div>
					<span role="status" className="scvx-tk-hint">
						{ sprintf(
							/* translators: 1: number of posts, 2: number of fields */
							__( '%1$d posts, %2$d fields so far…', 'scanvexa-seo' ),
							progress ? progress.posts : 0,
							progress ? progress.fields : 0
						) }
					</span>
				</div>
			) }
			<div className="scvx-tk-actions">
				<Checkbox
					label={ __( 'Overwrite existing', 'scanvexa-seo' ) }
					checked={ overwrite }
					disabled={ running }
					onChange={ setOverwrite }
				/>
				{ running ? (
					<Button onClick={ () => ( stop.current = true ) }>
						{ __( 'Pause', 'scanvexa-seo' ) }
					</Button>
				) : (
					<Button primary disabled={ item.count === 0 } onClick={ start }>
						{ item.cursor > 0
							? __( 'Continue import', 'scanvexa-seo' )
							: __( 'Import', 'scanvexa-seo' ) }
					</Button>
				) }
			</div>
		</li>
	);
}

function Imports( { status } ) {
	const items = status.data.imports || [];
	return (
		<Section
			icon="upload"
			title={ __( 'Import from another SEO plugin', 'scanvexa-seo' ) }
			help={ __(
				'Copies titles, descriptions, canonical URLs, noindex/nofollow, focus keywords and social fields. The other plugin’s data is not changed or deleted. Fields you already filled in here are kept unless you tick “overwrite”.',
				'scanvexa-seo'
			) }
		>
			{ items.length === 0 ? (
				<Empty icon="plug" title={ __( 'No other SEO plugin data found', 'scanvexa-seo' ) }>
					{ __(
						'When posts carry SEO data from Yoast SEO, Rank Math or similar plugins, you can copy it over from here.',
						'scanvexa-seo'
					) }
				</Empty>
			) : (
				<ul className="scvx-tk-imports">
					{ items.map( ( item ) => (
						<ImportRow key={ item.source } item={ item } onChanged={ status.reload } />
					) ) }
				</ul>
			) }
		</Section>
	);
}

function download( filename, text ) {
	const url = URL.createObjectURL( new Blob( [ text ], { type: 'application/json' } ) );
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = filename;
	document.body.appendChild( link );
	link.click();
	link.remove();
	URL.revokeObjectURL( url );
}

function ExportImport( { onImported } ) {
	const toast = useToast();
	const [ json, setJson ] = useState( '' );
	const exporter = useAction( () => api.get( 'tools/export' ) );
	const importer = useAction( ( text ) => api.post( 'tools/import-settings', { json: text } ) );

	const doExport = async () => {
		const data = await exporter.run();
		if ( data ) {
			download( 'scanvexa-seo-settings.json', JSON.stringify( data, null, 2 ) );
		}
	};

	const doImport = async () => {
		const result = await importer.run( json );
		if ( result ) {
			toast.success(
				sprintf(
					/* translators: %d: number of settings sections */
					_n(
						'Settings imported (%d section).',
						'Settings imported (%d sections).',
						result.imported.length,
						'scanvexa-seo'
					),
					result.imported.length
				)
			);
			setJson( '' );
			onImported();
		}
	};

	const readFile = ( event ) => {
		const file = event.target.files && event.target.files[ 0 ];
		if ( file ) {
			file.text().then( setJson );
		}
	};

	return (
		<Section
			icon="download"
			title={ __( 'Export and import settings', 'scanvexa-seo' ) }
			help={ __(
				'Move your configuration to another site or keep a backup. API keys and AI provider choices are never included.',
				'scanvexa-seo'
			) }
		>
			<div className="scvx-tk-split">
				<div className="scvx-tk-tile">
					<h4 className="scvx-tk-tile__title">{ __( 'Export', 'scanvexa-seo' ) }</h4>
					<p className="scvx-tk-hint">
						{ __( 'Download all settings as a JSON file.', 'scanvexa-seo' ) }
					</p>
					{ exporter.error && <Notice status="error">{ exporter.error }</Notice> }
					<Button loading={ exporter.busy } onClick={ doExport }>
						<Icon name="download" size={ 16 } />{ ' ' }
						{ __( 'Download settings (JSON)', 'scanvexa-seo' ) }
					</Button>
				</div>
				<div className="scvx-tk-tile">
					<h4 className="scvx-tk-tile__title">{ __( 'Import', 'scanvexa-seo' ) }</h4>
					<div className="scvx-tk-mono">
						<TextArea
							rows={ 5 }
							label={ __( 'Settings JSON', 'scanvexa-seo' ) }
							placeholder={ __(
								'Paste an exported settings file here',
								'scanvexa-seo'
							) }
							value={ json }
							onChange={ setJson }
						/>
					</div>
					<label className="scvx-tk-file">
						<span className="scvx-tk-hint">
							{ __( 'Or load a file:', 'scanvexa-seo' ) }
						</span>
						<input type="file" accept="application/json,.json" onChange={ readFile } />
					</label>
					{ importer.error && <Notice status="error">{ importer.error }</Notice> }
					<Button
						loading={ importer.busy }
						disabled={ ! json.trim() || importer.busy }
						onClick={ doImport }
					>
						<Icon name="upload" size={ 16 } />{ ' ' }
						{ __( 'Import settings', 'scanvexa-seo' ) }
					</Button>
				</div>
			</div>
		</Section>
	);
}

export default function Tab() {
	const s = useSection( 'tools' );
	const status = useFetch( 'tools/status' );
	const v = s.values || {};

	const submit = async () => {
		const data = await s.save();
		if ( data ) {
			status.reload();
		}
	};

	return (
		<TabPage>
			<SettingsForm state={ s } onSubmit={ submit }>
				<Section
					icon="file"
					title={ __( 'robots.txt editor', 'scanvexa-seo' ) }
					help={ __(
						'Tell crawlers what they may visit. Leave this off to keep the WordPress default.',
						'scanvexa-seo'
					) }
				>
					{ status.data?.robots_file_exists && (
						<Notice status="warning">
							{ __(
								'A physical robots.txt file exists in your site root. The web server serves it directly, so the rules below have no effect until you delete or rename that file.',
								'scanvexa-seo'
							) }
						</Notice>
					) }
					<Rows>
						<ToggleRow
							label={ __(
								'Use the rules below instead of the WordPress default',
								'scanvexa-seo'
							) }
							{ ...s.bindToggle( 'robots_txt_enabled' ) }
						/>
					</Rows>
					{ v.robots_txt_enabled && (
						<div className="scvx-tk-mono">
							<TextArea
								rows={ 9 }
								label={ __( 'robots.txt rules', 'scanvexa-seo' ) }
								placeholder={
									'User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php'
								}
								help={ __(
									'Your sitemap line is added automatically. Blocking AI crawlers here is reflected in the AI-search readiness check.',
									'scanvexa-seo'
								) }
								spellCheck={ false }
								{ ...s.bind( 'robots_txt' ) }
							/>
						</div>
					) }
				</Section>

				{ window.scvxApp?.premium && (
					<Section
						icon="bolt"
						title={ __( 'IndexNow', 'scanvexa-seo' ) }
						help={ __(
							'Tell search engines about changes the moment they happen instead of waiting for a crawl.',
							'scanvexa-seo'
						) }
						actions={
							v.indexnow_enabled ? (
								<Chip tone="ok" icon="check">
									{ __( 'Active', 'scanvexa-seo' ) }
								</Chip>
							) : (
								<Chip tone="off">{ __( 'Off', 'scanvexa-seo' ) }</Chip>
							)
						}
					>
						<Rows>
							<ToggleRow
								label={ __(
									'Notify search engines (Bing, Yandex and others) when a public page is published, updated or removed',
									'scanvexa-seo'
								) }
								help={ __(
									'Sends only the page URL and your IndexNow key to api.indexnow.org, never page content. Noindex and password-protected pages are not submitted. Each request appears in the Data sharing log.',
									'scanvexa-seo'
								) }
								{ ...s.bindToggle( 'indexnow_enabled' ) }
							/>
						</Rows>
						{ status.data?.indexnow_key_url && v.indexnow_enabled && (
							<p className="scvx-tk-hint">
								{ __( 'Key file:', 'scanvexa-seo' ) }{ ' ' }
								<code>{ status.data.indexnow_key_url }</code>
							</p>
						) }
					</Section>
				) }
			</SettingsForm>

			{ status.loading && ! status.data && <Loading /> }
			{ status.error && <ErrorBox message={ status.error } onRetry={ status.reload } /> }
			{ status.data && <Imports status={ status } /> }

			<ExportImport
				onImported={ () => {
					s.reload();
					status.reload();
				} }
			/>
		</TabPage>
	);
}
