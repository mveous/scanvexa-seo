/**
 * Search appearance tab: title / description templates per content type,
 * taxonomy and special page, noindex switches and archive clean-up.
 * Variable chips insert into the template field you last edited; each pair
 * shows a live SERP-style preview built from sample values.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { ErrorBox, Loading } from '../../../components/ui';
import { FieldGrid, Hint, SettingsCard, ToggleRow, useUid } from '../parts';
import { SettingsForm, useSection } from '../useSection';

const asMap = ( value ) => ( value && ! Array.isArray( value ) ? value : {} );
export const DEFAULT_TITLE = '%title% %sep% %sitename%';
export const DESC_MAX = 160;

/** Replace %variables% with readable sample values for the preview. */
export function fill( template, sep, overrides = {} ) {
	const sample = {
		title: __( 'Sample page title', 'scanvexa-seo' ),
		sitename: window.location.hostname,
		sep,
		tagline: __( 'Just another website', 'scanvexa-seo' ),
		excerpt: __( 'A short summary of the page appears here.', 'scanvexa-seo' ),
		author: __( 'Author name', 'scanvexa-seo' ),
		category: __( 'Category', 'scanvexa-seo' ),
		term: __( 'Category', 'scanvexa-seo' ),
		date: new Date().toLocaleDateString(),
		searchphrase: __( 'search words', 'scanvexa-seo' ),
		page: '',
		...overrides,
	};
	return template
		.replace( /%([a-z_]+)%/gi, ( all, name ) =>
			name.toLowerCase() in sample ? sample[ name.toLowerCase() ] : name.replace( /_/g, ' ' )
		)
		.replace( /\s+/g, ' ' )
		.trim();
}

export function TemplateInput( { label, help, value, onChange, placeholder, multiline, max, active, preselect = false } ) {
	const id = useUid( 'scvx-st-tpl' );
	const ref = useRef( null );
	// Variables go into the last focused field, or the preselected one before any focus.
	useEffect( () => {
		if ( active.current?.el === ref.current ) {
			active.current.onChange = onChange;
		} else if ( preselect && ! active.current?.el?.isConnected ) {
			active.current = { el: ref.current, onChange, untouched: true };
		}
	} );
	const Tag = multiline ? 'textarea' : 'input';
	const over = max > 0 && value.length > max;
	return (
		<div className="scvx-st-field scvx-st-field--wide">
			<div className="scvx-st-field__top">
				<label className="scvx-st-field__label" htmlFor={ id }>
					{ label }
				</label>
				{ max > 0 && value.length > 0 && (
					<span className={ `scvx-st-tag ${ over ? 'scvx-st-tag--warn' : '' }` }>
						{ sprintf(
							/* translators: 1: characters in the template, 2: recommended maximum */ __(
								'%1$d / %2$d',
								'scanvexa-seo'
							),
							value.length,
							max
						) }
					</span>
				) }
			</div>
			<Tag
				ref={ ref }
				id={ id }
				className="scvx-st-input"
				type={ multiline ? undefined : 'text' }
				rows={ multiline ? 2 : undefined }
				value={ value }
				placeholder={ placeholder }
				aria-describedby={ help ? `${ id }-h` : undefined }
				onFocus={ () => {
					active.current = { el: ref.current, onChange };
				} }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			{ help && (
				<p className="scvx-st-hint" id={ `${ id }-h` }>
					{ help }
				</p>
			) }
		</div>
	);
}

export function Serp( { title, description, sep } ) {
	return (
		<div className="scvx-st-serp" aria-label={ __( 'Search result preview', 'scanvexa-seo' ) }>
			<p className="scvx-st-serp__url">{ `${ window.location.hostname } › …` }</p>
			<p className="scvx-st-serp__title">{ fill( title || DEFAULT_TITLE, sep ) }</p>
			<p className="scvx-st-serp__desc">
				{ description
					? fill( description, sep )
					: __(
							'No description template: the post excerpt or an automatic summary is used.',
							'scanvexa-seo'
					  ) }
			</p>
		</div>
	);
}

function TemplatePair( {
	label,
	icon,
	title,
	description,
	placeholder,
	onChange,
	active,
	sep,
	defaultOpen = false,
	children,
} ) {
	return (
		<SettingsCard collapsible defaultOpen={ defaultOpen } icon={ icon } title={ label }>
			<Serp title={ title || placeholder || '' } description={ description } sep={ sep } />
			<FieldGrid cols={ 1 }>
				<TemplateInput
					label={ __( 'Title template', 'scanvexa-seo' ) }
					value={ title }
					placeholder={ placeholder }
					max={ 0 }
					onChange={ ( value ) => onChange( 'title', value ) }
					active={ active }
				/>
				<TemplateInput
					label={ __( 'Description template', 'scanvexa-seo' ) }
					value={ description }
					multiline
					max={ DESC_MAX }
					onChange={ ( value ) => onChange( 'description', value ) }
					active={ active }
				/>
			</FieldGrid>
			{ children }
		</SettingsCard>
	);
}

export default function TitlesTab() {
	const s = useSection( 'titles' );
	const meta = useFetch( 'settings-meta/titles' );
	const seo = useFetch( 'settings/seo' );
	const active = useRef( null );
	const [ noTarget, setNoTarget ] = useState( false );
	const v = s.values;
	const sep = seo.data?.title_separator || '-';

	if ( meta.loading ) {
		return <Loading />;
	}
	if ( meta.error || ! meta.data ) {
		return <ErrorBox message={ meta.error } onRetry={ meta.reload } />;
	}

	const { post_types: postTypes, taxonomies, variables } = meta.data;

	const setNested = ( group, name, field, value ) => {
		const map = asMap( v[ group ] );
		s.setValue( group, {
			...map,
			[ name ]: { title: '', description: '', ...map[ name ], [ field ]: value },
		} );
	};
	const toggleIn = ( key, name, on ) => {
		const list = ( v[ key ] || [] ).filter( ( item ) => item !== name );
		s.setValue( key, on ? [ ...list, name ] : list );
	};
	const flat = ( kind ) => ( {
		title: v[ `${ kind }_title` ] || '',
		description: v[ `${ kind }_description` ] || '',
		onChange: ( field, value ) => s.setValue( `${ kind }_${ field }`, value ),
	} );

	const insert = ( name ) => {
		const target = active.current;
		if ( ! target || ! target.el || ! target.el.isConnected ) {
			setNoTarget( true );
			return;
		}
		setNoTarget( false );
		const { el } = target;
		const token = `%${ name }%`;
		const start = el.selectionStart ?? el.value.length;
		const end = el.selectionEnd ?? start;
		target.onChange( el.value.slice( 0, start ) + token + el.value.slice( end ) );
		window.requestAnimationFrame( () => {
			el.focus();
			el.setSelectionRange( start + token.length, start + token.length );
		} );
	};

	const others = [
		[ 'home', __( 'Blog home / front page (posts)', 'scanvexa-seo' ), 'dashboard' ],
		[ 'author', __( 'Author archives', 'scanvexa-seo' ), 'edit' ],
		[ 'date', __( 'Date archives', 'scanvexa-seo' ), 'clock' ],
		[ 'search', __( 'Search results', 'scanvexa-seo' ), 'search' ],
		[ 'not_found', __( '404 page', 'scanvexa-seo' ), 'alert' ],
		[ 'pt_archive', __( 'Post type archives', 'scanvexa-seo' ), 'layers' ],
	];

	return (
		<SettingsForm state={ s }>
			{ v && (
				<>
					<SettingsCard
						className="scvx-st-vars"
						icon="code"
						title={ __( 'Template variables', 'scanvexa-seo' ) }
						description={ __(
							'Select a field below, then click a variable to insert it. Leave a template empty to keep the current behavior. A title or description set on an individual post always wins.',
							'scanvexa-seo'
						) }
					>
						<ul
							className="scvx-st-varlist"
							aria-label={ __( 'Template variables', 'scanvexa-seo' ) }
						>
							{ variables.map( ( variable ) => (
								<li key={ variable.name }>
									<button
										type="button"
										className="scvx-st-var"
										title={ variable.description }
										onMouseDown={ ( event ) => event.preventDefault() }
										onClick={ () => insert( variable.name ) }
									>
										{ `%${ variable.name }%` }
										<span className="screen-reader-text">
											{ ' ' }
											{ variable.description }
										</span>
									</button>
								</li>
							) ) }
						</ul>
						{ noTarget && (
							<Hint tone="warn">
								{ __(
									'Click into a title or description field first, then choose a variable.',
									'scanvexa-seo'
								) }
							</Hint>
						) }
					</SettingsCard>

					<p className="scvx-st-section-label">
						{ __( 'Content types', 'scanvexa-seo' ) }
					</p>
					{ postTypes.map( ( type, index ) => {
						const t = asMap( v.post_types )[ type.name ] || {};
						return (
							<TemplatePair
								key={ type.name }
								icon="file"
								label={ type.label }
								defaultOpen={ index === 0 }
								title={ t.title || '' }
								description={ t.description || '' }
								placeholder={ DEFAULT_TITLE }
								sep={ sep }
								active={ active }
								onChange={ ( field, value ) =>
									setNested( 'post_types', type.name, field, value )
								}
							>
								<ToggleRow
									label={ sprintf(
										/* translators: %s: post type name */ __(
											'Noindex all %s',
											'scanvexa-seo'
										),
										type.label
									) }
									help={ __( 'Also left out of the sitemap.', 'scanvexa-seo' ) }
									checked={ ( v.noindex_post_types || [] ).includes( type.name ) }
									onChange={ ( on ) =>
										toggleIn( 'noindex_post_types', type.name, on )
									}
								/>
							</TemplatePair>
						);
					} ) }

					{ taxonomies.length > 0 && (
						<p className="scvx-st-section-label">
							{ __( 'Taxonomies', 'scanvexa-seo' ) }
						</p>
					) }
					{ taxonomies.map( ( tax ) => {
						const t = asMap( v.taxonomies )[ tax.name ] || {};
						return (
							<TemplatePair
								key={ tax.name }
								icon="list"
								label={ tax.label }
								title={ t.title || '' }
								description={ t.description || '' }
								sep={ sep }
								active={ active }
								onChange={ ( field, value ) =>
									setNested( 'taxonomies', tax.name, field, value )
								}
							>
								<ToggleRow
									label={ sprintf(
										/* translators: %s: taxonomy name */ __(
											'Noindex %s archives',
											'scanvexa-seo'
										),
										tax.label
									) }
									checked={ ( v.noindex_taxonomies || [] ).includes( tax.name ) }
									onChange={ ( on ) =>
										toggleIn( 'noindex_taxonomies', tax.name, on )
									}
								/>
							</TemplatePair>
						);
					} ) }

					<p className="scvx-st-section-label">{ __( 'Other pages', 'scanvexa-seo' ) }</p>
					{ others.map( ( [ kind, label, icon ] ) => (
						<TemplatePair
							key={ kind }
							icon={ icon }
							label={ label }
							sep={ sep }
							active={ active }
							{ ...flat( kind ) }
						/>
					) ) }

					<p className="scvx-st-section-label">
						{ __( 'Archive clean-up', 'scanvexa-seo' ) }
					</p>
					<SettingsCard
						icon="redirect"
						title={ __( 'Redirect thin archives', 'scanvexa-seo' ) }
						description={ __(
							'Permanent (301) redirects for pages most sites do not need.',
							'scanvexa-seo'
						) }
					>
						<ToggleRow
							label={ __(
								'Redirect date archives to the home page',
								'scanvexa-seo'
							) }
							{ ...s.bindToggle( 'disable_date_archives' ) }
						/>
						<ToggleRow
							label={ __(
								'Redirect author archives to the home page',
								'scanvexa-seo'
							) }
							help={ __( 'Useful on single-author sites.', 'scanvexa-seo' ) }
							{ ...s.bindToggle( 'disable_author_archives' ) }
						/>
						<ToggleRow
							label={ __(
								'Redirect attachment pages to their parent post',
								'scanvexa-seo'
							) }
							{ ...s.bindToggle( 'redirect_attachments' ) }
						/>
					</SettingsCard>
				</>
			) }
		</SettingsForm>
	);
}
