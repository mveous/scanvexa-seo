/**
 * Site tools: automatic image ALT text, header/footer code, HTML sitemap
 * shortcode, primary category, role permissions and scan limits. One save bar
 * sends each changed part to its own settings endpoint.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../../api';
import { useToast } from '../../../components/toasts';
import { Button, ErrorBox, Loading, Notice, TextArea, TextField } from '../../../components/ui';
import { SettingsForm, mergeEdits, useMulti } from '../useSection';
import { Advanced, Section, TabPage, ToggleRow } from '../tabkit';
import { ScanLimits } from './advanced';

const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

/** Local draft of one part. save() resolves to true, or false after showing the error. */
function useDraft( section, source, toPayload, onSaved ) {
	const toast = useToast();
	const [ draft, setDraft ] = useState( source );

	const sourceKey = JSON.stringify( source );
	// Reset only when this part's saved data really changed.
	useEffect( () => {
		setDraft( source );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ sourceKey ] );

	const set = ( key, value ) => setDraft( ( prev ) => ( { ...prev, [ key ]: value } ) );

	const save = async () => {
		try {
			const latest = await api.get( 'extras' ); // Another window may have saved this part in the meantime.
			const data = await api.post( `extras/${ section }`, toPayload( mergeEdits( latest[ section ], source, draft ) ) );
			setDraft( data[ section ] );
			onSaved( data );
			return true;
		} catch ( error ) {
			toast.error( error.message || __( 'Settings could not be saved.', 'scanvexa-seo' ) );
			return false;
		}
	};

	return { draft, set, save, dirty: ! same( draft, source ), reset: () => setDraft( source ) };
}

function ImageAlt( { data, form } ) {
	const previous = ( data.image_seo.saved_templates || [] ).filter(
		( template ) => template !== data.image_seo.template
	);

	return (
		<>
			<Section
				title={ __( 'Automatic image ALT text', 'scanvexa-seo' ) }
				help={ __(
					'Fill in missing alternative text on the public site. Your media library and any ALT text you wrote stay unchanged.',
					'scanvexa-seo'
				) }
			>
				<ToggleRow
					label={ __( 'Add ALT text to images that are missing it', 'scanvexa-seo' ) }
					help={ __( 'Uses the template below each time a page is shown.', 'scanvexa-seo' ) }
					checked={ !! form.draft.enabled }
					onChange={ ( on ) => form.set( 'enabled', on ) }
				/>
				<TextField
					label={ __( 'ALT template', 'scanvexa-seo' ) }
					help={ __(
						'Available variables are %title%, %filename%, %post_title%, and %site_name%. Existing templates can also use %sitename%.',
						'scanvexa-seo'
					) }
					value={ form.draft.template }
					onChange={ ( value ) => form.set( 'template', value ) }
				/>
			</Section>
			{ previous.length > 0 && (
				<Advanced
					title={ __( 'Previously saved ALT templates', 'scanvexa-seo' ) }
					description={ __( 'Choose one to put it back in the ALT template field.', 'scanvexa-seo' ) }
				>
					<div className="scvx-tk-actions">
						{ previous.map( ( template ) => (
							<Button key={ template } onClick={ () => form.set( 'template', template ) }>
								{ sprintf(
									/* translators: %s: ALT text template */ __(
										'Use %s',
										'scanvexa-seo'
									),
									template
								) }
							</Button>
						) ) }
					</div>
				</Advanced>
			) }
		</>
	);
}

function HeaderFooterCode( { data, form } ) {
	const allowed = data.can_unfiltered;
	const field = ( key, label, help ) => (
		<div className="scvx-tk-mono">
			<TextArea
				rows={ 4 }
				label={ label }
				help={ help }
				disabled={ ! allowed }
				spellCheck={ false }
				value={ form.draft[ key ] }
				onChange={ ( value ) => form.set( key, value ) }
			/>
		</div>
	);

	return (
		<Advanced
			title={ __( 'Header and footer code', 'scanvexa-seo' ) }
			description={ __( 'Add tracking pixels or other snippets without editing your theme.', 'scanvexa-seo' ) }
		>
			<p className="scvx-tk-hint">
				{ __(
					'The code is printed exactly as you write it, so only paste code you trust.',
					'scanvexa-seo'
				) }
			</p>
			{ ! allowed && (
				<Notice status="warning">
					{ __(
						'Your account is not allowed to add unfiltered HTML, so this section is read-only for you.',
						'scanvexa-seo'
					) }
				</Notice>
			) }
			{ field(
				'head',
				__( 'Before the closing head tag', 'scanvexa-seo' ),
				__( 'Best for analytics and verification tags.', 'scanvexa-seo' )
			) }
			{ field(
				'body',
				__( 'After the opening body tag', 'scanvexa-seo' ),
				__( 'Only works if your theme calls wp_body_open().', 'scanvexa-seo' )
			) }
			{ field(
				'footer',
				__( 'Before the closing body tag', 'scanvexa-seo' ),
				__( 'Best for chat widgets and other scripts that can load last.', 'scanvexa-seo' )
			) }
			<ToggleRow
				label={ __( 'Do not print this code for logged-in administrators', 'scanvexa-seo' ) }
				help={ __( 'Keeps your own visits out of analytics.', 'scanvexa-seo' ) }
				disabled={ ! allowed }
				checked={ !! form.draft.skip_admins }
				onChange={ ( on ) => form.set( 'skip_admins', on ) }
			/>
		</Advanced>
	);
}

function SitemapAndCategory() {
	return (
		<Advanced
			title={ __( 'HTML sitemap and primary category', 'scanvexa-seo' ) }
			description={ __(
				'Show visitors a list of your pages, and see how the main category of a post is used.',
				'scanvexa-seo'
			) }
		>
			<p className="scvx-tk-hint">
				{ __(
					'Add this shortcode to any page to list your pages and posts for visitors:',
					'scanvexa-seo'
				) }
			</p>
			<code className="scvx-tk-shortcode">[scvx_sitemap]</code>
			<p className="scvx-tk-hint">
				{ __(
					'Options: post_types="page,post" limit="500" dates="yes". Noindex and password-protected pages are left out.',
					'scanvexa-seo'
				) }
			</p>
			<p className="scvx-tk-hint">
				{ __(
					'The primary category can be selected in a post’s SEO panel. It is used in breadcrumbs and in permalinks that contain the category.',
					'scanvexa-seo'
				) }
			</p>
		</Advanced>
	);
}

function Roles( { data, form, seo } ) {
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
	const order = Object.keys( labels ).filter( ( action ) => data.actions.includes( action ) );
	const isBlocked = ( action, role ) =>
		role !== '' && data.sensitive_actions.includes( action ) && ! [ 'administrator', 'editor' ].includes( role );

	return (
		<Advanced
			title={ __( 'Roles and access', 'scanvexa-seo' ) }
			description={ __( 'Choose which user roles can use each part of the plugin.', 'scanvexa-seo' ) }
		>
			<ToggleRow
				label={ __( 'Restrict advanced settings for authors', 'scanvexa-seo' ) }
				help={ __(
					'Only editors and administrators can open the Advanced section of the editor sidebar (recommended). Turn off to allow every user.',
					'scanvexa-seo'
				) }
				{ ...seo.bindToggle( 'restrict_advanced' ) }
			/>
			<p className="scvx-tk-hint">
				{ __(
					'Choose the lowest role allowed for each part of the plugin. Administrators can always do everything. Actions that change your site or settings can only be given to administrators or editors.',
					'scanvexa-seo'
				) }
			</p>
			<p className="scvx-tk-hint">
				{ __(
					'AI requests cost you money. By default authors and higher roles can make them, and authors at most 60 an hour.',
					'scanvexa-seo'
				) }
			</p>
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
		</Advanced>
	);
}

function SiteTools( { data, onSaved } ) {
	const toast = useToast();
	const [ saving, setSaving ] = useState( false );
	const alt = useDraft( 'image_seo', data.image_seo, ( { enabled, template } ) => ( { enabled, template } ), onSaved );
	const code = useDraft( 'code', data.code, ( d ) => d, onSaved );
	const roles = useDraft( 'roles', data.roles, ( d ) => ( { roles: d } ), onSaved );
	const stored = useMulti( [ 'seo', 'advanced' ] );
	const [ seo, advanced ] = stored.states;
	const parts = [ alt, code, roles ];
	const dirtyParts = parts.filter( ( part ) => part.dirty );

	const save = async () => {
		setSaving( true );
		let ok = true;
		for ( const part of dirtyParts ) {
			// One at a time: each reply carries the whole page's data.
			// eslint-disable-next-line no-await-in-loop
			ok = ( await part.save() ) && ok;
		}
		if ( stored.dirty ) {
			await stored.save(); // Shows its own messages.
		} else if ( ok ) {
			toast.success( __( 'Settings saved.', 'scanvexa-seo' ) );
		}
		setSaving( false );
	};

	return (
		<SettingsForm
			state={ stored }
			dirty={ stored.dirty || dirtyParts.length > 0 }
			saving={ saving }
			onSubmit={ save }
			onReset={ () => {
				parts.forEach( ( part ) => part.reset() );
				stored.reset();
			} }
		>
			<ImageAlt data={ data } form={ alt } />
			<HeaderFooterCode data={ data } form={ code } />
			<SitemapAndCategory />
			<Roles data={ data } form={ roles } seo={ seo } />
			<Advanced
				title={ __( 'Manual scan limits', 'scanvexa-seo' ) }
				description={ __(
					'Scans run in small batches. Lower these limits if scans time out on your server.',
					'scanvexa-seo'
				) }
				defaultOpen={
					new URLSearchParams( window.location.search ).get( 'tab' ) === 'advanced'
				}
			>
				<ScanLimits s={ advanced } />
			</Advanced>
		</SettingsForm>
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
			<SiteTools data={ current } onSaved={ setFresh } />
		</TabPage>
	);
}
