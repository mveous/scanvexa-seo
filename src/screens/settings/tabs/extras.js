/**
 * Site tools: automatic image ALT text, header/footer code, HTML sitemap
 * shortcode, primary category and role permissions. Each editable section
 * saves independently to its existing settings endpoint.
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { api, useFetch } from '../../../api';
import { useToast } from '../../../components/toasts';
import { Button, Chip, ErrorBox, Loading, Notice, TextArea, TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Advanced, Rows, SaveFoot, Section, TabPage, ToggleRow } from '../tabkit';

const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

/** Local draft of one section with its own save. */
function useDraft( section, source, toPayload, onSaved ) {
	const toast = useToast();
	const [ draft, setDraft ] = useState( source );
	const [ saving, setSaving ] = useState( false );

	const sourceKey = JSON.stringify( source );
	// Reset only when this section's saved data really changed.
	useEffect( () => {
		setDraft( source );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ sourceKey ] );

	const set = ( key, value ) => setDraft( ( prev ) => ( { ...prev, [ key ]: value } ) );
	const dirty = ! same( draft, source );

	const save = async ( event ) => {
		event.preventDefault();
		setSaving( true );
		try {
			const data = await api.post( `extras/${ section }`, toPayload( draft ) );
			toast.success( data.message || __( 'Settings saved.', 'scanvexa-seo' ) );
			onSaved( data );
		} catch ( error ) {
			toast.error( error.message || __( 'Settings could not be saved.', 'scanvexa-seo' ) );
		} finally {
			setSaving( false );
		}
	};

	return { draft, set, dirty, saving, save };
}

function ImageAlt( { data, onSaved } ) {
	const form = useDraft( 'image_seo', data.image_seo, ( { enabled, template } ) => ( { enabled, template } ), onSaved );
	const previous = ( data.image_seo.saved_templates || [] ).filter( ( template ) => template !== data.image_seo.template );

	return (
		<Section
			icon="eye"
			title={ __( 'Automatic image ALT text', 'scanvexa-seo' ) }
			help={ __(
				'Fills in ALT text on the public site for images that have none. Your media library is not changed, and ALT text you wrote yourself is never replaced.',
				'scanvexa-seo'
			) }
			actions={
				form.draft.enabled ? (
					<Chip tone="ok" icon="check">
						{ __( 'On', 'scanvexa-seo' ) }
					</Chip>
				) : (
					<Chip tone="off">{ __( 'Off', 'scanvexa-seo' ) }</Chip>
				)
			}
		>
			<form onSubmit={ form.save } className="scvx-form">
				<Rows>
					<ToggleRow
						label={ __( 'Add ALT text to images that are missing it', 'scanvexa-seo' ) }
						checked={ !! form.draft.enabled }
						onChange={ ( on ) => form.set( 'enabled', on ) }
					/>
				</Rows>
				{ form.draft.enabled && (
					<TextField
						label={ __( 'ALT text template', 'scanvexa-seo' ) }
						help={ __(
							'Available variables are %title%, %filename%, %post_title%, and %site_name%. Existing templates can also use %sitename%.',
							'scanvexa-seo'
						) }
						value={ form.draft.template }
						onChange={ ( value ) => form.set( 'template', value ) }
					/>
				) }
				{ previous.length > 0 && (
					<Advanced title={ __( 'Previously saved ALT templates', 'scanvexa-seo' ) }>
						<ul>
							{ previous.map( ( template ) => (
								<li key={ template }>
									<code>{ template }</code>{ ' ' }
									<Button type="button" onClick={ () => form.set( 'template', template ) }>
										{ __( 'Use this template', 'scanvexa-seo' ) }
									</Button>
								</li>
							) ) }
						</ul>
					</Advanced>
				) }
				<SaveFoot dirty={ form.dirty } saving={ form.saving } />
			</form>
		</Section>
	);
}

function HeaderFooterCode( { data, onSaved } ) {
	const allowed = data.can_unfiltered;
	const form = useDraft( 'code', data.code, ( d ) => d, onSaved );

	return (
		<Section
			icon="code"
			title={ __( 'Header and footer code', 'scanvexa-seo' ) }
			help={ __(
				'Add tracking pixels or other snippets without editing your theme. The code is printed exactly as you write it, so only paste code you trust.',
				'scanvexa-seo'
			) }
			actions={
				! allowed && (
					<Chip tone="warn" icon="lock">
						{ __( 'Read-only', 'scanvexa-seo' ) }
					</Chip>
				)
			}
		>
			{ ! allowed && (
				<Notice status="warning">
					{ __(
						'Your account is not allowed to add unfiltered HTML, so this section is read-only for you.',
						'scanvexa-seo'
					) }
				</Notice>
			) }
			<form onSubmit={ form.save } className="scvx-form">
				<div className="scvx-tk-grid">
					<div className="scvx-tk-mono">
						<TextArea
							rows={ 4 }
							label={ __( 'In the <head>', 'scanvexa-seo' ) }
							disabled={ ! allowed }
							spellCheck={ false }
							value={ form.draft.head }
							onChange={ ( value ) => form.set( 'head', value ) }
						/>
					</div>
					<div className="scvx-tk-mono">
						<TextArea
							rows={ 4 }
							label={ __( 'In the footer', 'scanvexa-seo' ) }
							disabled={ ! allowed }
							spellCheck={ false }
							value={ form.draft.footer }
							onChange={ ( value ) => form.set( 'footer', value ) }
						/>
					</div>
				</div>
				<Advanced
					title={ __( 'More placement options', 'scanvexa-seo' ) }
					defaultOpen={ !! form.draft.body }
				>
					<div className="scvx-tk-mono">
						<TextArea
							rows={ 3 }
							label={ __( 'After the opening <body> tag', 'scanvexa-seo' ) }
							help={ __(
								'Only works if your theme calls wp_body_open().',
								'scanvexa-seo'
							) }
							disabled={ ! allowed }
							spellCheck={ false }
							value={ form.draft.body }
							onChange={ ( value ) => form.set( 'body', value ) }
						/>
					</div>
				</Advanced>
				<Rows>
					<ToggleRow
						label={ __(
							'Do not print this code for logged-in administrators',
							'scanvexa-seo'
						) }
						help={ __(
							'Keeps your own visits out of analytics. Search-engine verification codes are in Site output.',
							'scanvexa-seo'
						) }
						disabled={ ! allowed }
						checked={ !! form.draft.skip_admins }
						onChange={ ( on ) => form.set( 'skip_admins', on ) }
					/>
				</Rows>
				{ allowed && <SaveFoot dirty={ form.dirty } saving={ form.saving } /> }
			</form>
		</Section>
	);
}

function InfoCards() {
	return (
		<div className="scvx-tk-infotiles">
			<Section
				icon="list"
				title={ __( 'HTML sitemap', 'scanvexa-seo' ) }
				help={ __(
					'A page of links for visitors, listing your pages and posts. Add this shortcode to any page:',
					'scanvexa-seo'
				) }
			>
				<p className="scvx-tk-hint">
					<code>[scvx_sitemap]</code>
				</p>
				<p className="scvx-tk-hint">
					{ __(
						'Options: post_types="page,post" limit="500" dates="yes". Pages set to noindex and password-protected pages are left out. The list refreshes whenever you publish or change content.',
						'scanvexa-seo'
					) }
				</p>
			</Section>
			<Section
				icon="pin"
				title={ __( 'Primary category', 'scanvexa-seo' ) }
				help={ __(
					'When a post is in several categories, choose the main one in the post editor (Scanvexa SEO panel). It is used in breadcrumbs and in permalinks that contain the category. Nothing to configure here.',
					'scanvexa-seo'
				) }
				actions={
					<Chip tone="ok" icon="check">
						{ __( 'Always on', 'scanvexa-seo' ) }
					</Chip>
				}
			/>
		</div>
	);
}

function Roles( { data, onSaved } ) {
	const seo = useSection( 'seo' );
	const roleNames = {
		administrator: __( 'Administrator', 'scanvexa-seo' ),
		editor: __( 'Editor', 'scanvexa-seo' ),
		author: __( 'Author', 'scanvexa-seo' ),
		contributor: __( 'Contributor', 'scanvexa-seo' ),
	};
	const labels = {
		view_dashboard: __( 'See the dashboard', 'scanvexa-seo' ),
		edit_seo_meta: __( 'Edit SEO fields on posts', 'scanvexa-seo' ),
		use_ai_generation: __( 'Use AI generation', 'scanvexa-seo' ),
		manage_redirects: __( 'Manage redirects and 404s', 'scanvexa-seo' ),
		run_scan: __( 'Run site scans', 'scanvexa-seo' ),
		approve_actions: __( 'Approve suggested changes', 'scanvexa-seo' ),
		manage_settings: __( 'Change plugin settings', 'scanvexa-seo' ),
	};
	const form = useDraft( 'roles', data.roles, ( d ) => ( { roles: d } ), onSaved );
	const order = Object.keys( labels ).filter( ( action ) => data.actions.includes( action ) );
	const isBlocked = ( action, role ) =>
		role !== '' && data.sensitive_actions.includes( action ) && ! [ 'administrator', 'editor' ].includes( role );

	return (
		<Section
			icon="key"
			title={ __( 'Who can use what', 'scanvexa-seo' ) }
			help={ __(
				'Choose the lowest role allowed for each part of the plugin. Administrators can always do everything. Actions that change your site or settings can only be given to administrators or editors.',
				'scanvexa-seo'
			) }
		>
			<SettingsForm state={ seo }>
				<Rows>
					<ToggleRow
						label={ __( 'Restrict advanced settings for authors', 'scanvexa-seo' ) }
						help={ __(
							'Only editors and administrators can open the Advanced section of the editor sidebar (recommended). Turn off to allow every user.',
							'scanvexa-seo'
						) }
						{ ...seo.bindToggle( 'restrict_advanced' ) }
					/>
				</Rows>
			</SettingsForm>
			<form onSubmit={ form.save } className="scvx-form">
				<div className="scvx-table-wrap scvx-tk-matrix-desktop">
					<table className="widefat striped scvx-table scvx-tk-matrix">
						<thead>
							<tr>
								<th scope="col">{ __( 'Action', 'scanvexa-seo' ) }</th>
								<th scope="col" className="scvx-tk-matrix__col">
									{ __( 'Default', 'scanvexa-seo' ) }
								</th>
								{ data.role_slugs.map( ( slug ) => (
									<th key={ slug } scope="col" className="scvx-tk-matrix__col">
										{ roleNames[ slug ] || slug }
									</th>
								) ) }
							</tr>
						</thead>
						<tbody>
							{ order.map( ( action ) => {
								const current = form.draft[ action ] || '';
								const cell = ( value, name ) => {
									return (
										<td
											key={ value || 'default' }
											className="scvx-tk-matrix__col"
										>
											<input
												type="radio"
												className="scvx-tk-radio"
												name={ `scvx-role-${ action }` }
												value={ value }
												checked={ current === value }
												disabled={ isBlocked( action, value ) }
												aria-label={ `${ labels[ action ] }: ${ name }` }
												onChange={ () => form.set( action, value ) }
											/>
										</td>
									);
								};
								return (
									<tr key={ action }>
										<th scope="row">{ labels[ action ] }</th>
										{ cell( '', __( 'Default', 'scanvexa-seo' ) ) }
										{ data.role_slugs.map( ( slug ) =>
											cell( slug, roleNames[ slug ] || slug )
										) }
									</tr>
								);
							} ) }
						</tbody>
					</table>
				</div>
				<div className="scvx-tk-matrix-mobile">
					{ order.map( ( action ) => (
						<label key={ action }>
							<span>{ labels[ action ] }</span>
							<select value={ form.draft[ action ] || '' } onChange={ ( event ) => form.set( action, event.target.value ) }>
								<option value="">{ __( 'Default', 'scanvexa-seo' ) }</option>
								{ data.role_slugs.map( ( slug ) => (
									<option key={ slug } value={ slug } disabled={ isBlocked( action, slug ) }>
										{ roleNames[ slug ] || slug }
									</option>
								) ) }
							</select>
						</label>
					) ) }
				</div>
				<p className="scvx-tk-hint">
					{ __(
						'Pick one role per row: that role and every role above it can use the action.',
						'scanvexa-seo'
					) }
				</p>
				<SaveFoot dirty={ form.dirty } saving={ form.saving } />
			</form>
		</Section>
	);
}

export default function Tab() {
	const { data, loading, error, reload } = useFetch( 'extras' );
	const [ fresh, setFresh ] = useState( null );
	const current = fresh || data;

	useEffect( () => {
		setFresh( null );
	}, [ data ] );

	if ( loading && ! current ) {
		return <Loading />;
	}
	if ( error || ! current ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}

	return (
		<TabPage>
			<ImageAlt data={ current } onSaved={ setFresh } />
			<HeaderFooterCode data={ current } onSaved={ setFresh } />
			<InfoCards />
			<Roles data={ current } onSaved={ setFresh } />
		</TabPage>
	);
}
