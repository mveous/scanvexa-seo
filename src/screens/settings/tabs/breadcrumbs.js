/**
 * Breadcrumbs: global defaults for the [scvx_breadcrumbs] shortcode.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Button, ErrorBox, Loading, SelectField, TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Hint } from '../parts';
import { Advanced } from '../tabkit';
import { Grid, Panel } from '../yoast/panel';

const SHORTCODE = '[scvx_breadcrumbs]';

/** Same rule as BreadcrumbsGenerator::limit_depth(): keep Home and the last crumbs. */
function limit( trail, depth ) {
	const max = parseInt( depth, 10 ) || 0;
	if ( max < 1 || trail.length <= Math.max( 2, max ) ) {
		return trail;
	}
	return [ trail[ 0 ], ...trail.slice( -( Math.max( 2, max ) - 1 ) ) ];
}

function Trail( { prefix, sep, items } ) {
	return (
		<p className="scvx-gp-crumbs__trail">
			{ prefix && <span className="scvx-gp-crumbs__prefix">{ prefix } </span> }
			{ items.map( ( item, i ) => (
				<span key={ i }>
					{ i > 0 && (
						<span className="scvx-gp-crumbs__sep" aria-hidden="true">
							{ ' ' }
							{ sep }{ ' ' }
						</span>
					) }
					{ item }
				</span>
			) ) }
		</p>
	);
}

function Copy() {
	const [ state, setState ] = useState( '' );
	const copy = async () => {
		try {
			await window.navigator.clipboard.writeText( SHORTCODE );
			setState( 'ok' );
		} catch {
			setState( 'fail' );
		}
	};
	return (
		<div className="scvx-gp-code">
			<code>{ SHORTCODE }</code>
			<Button onClick={ copy }>
				{ state === 'ok'
					? __( 'Copied', 'scanvexa-seo' )
					: __( 'Copy shortcode', 'scanvexa-seo' ) }
			</Button>
			<span className="screen-reader-text" aria-live="polite">
				{ state === 'ok' && __( 'Shortcode copied to the clipboard.', 'scanvexa-seo' ) }
				{ state === 'fail' &&
					__(
						'Could not copy. Select the shortcode and copy it by hand.',
						'scanvexa-seo'
					) }
			</span>
			{ state === 'fail' && (
				<Hint tone="warn">
					{ __(
						'Could not copy. Select the shortcode and copy it by hand.',
						'scanvexa-seo'
					) }
				</Hint>
			) }
		</div>
	);
}

export default function Tab() {
	const s = useSection( 'breadcrumbs' );
	const types = useFetch( 'tools/content-types' );
	const v = s.values || {};
	// PHP sends an empty map as [] - treat that as "nothing chosen".
	const chosen = v.taxonomies && ! Array.isArray( v.taxonomies ) ? v.taxonomies : {};

	const setTaxonomy = ( postType, taxonomy ) => {
		const next = { ...chosen };
		if ( taxonomy ) {
			next[ postType ] = taxonomy;
		} else {
			delete next[ postType ];
		}
		s.setValue( 'taxonomies', next );
	};

	const postTypes = ( types.data?.post_types || [] ).filter(
		( type ) => type.name !== 'attachment' && type.name !== 'page' && type.taxonomies.length > 0
	);

	const sep = ( v.separator || '' ).trim() || '›';
	const home = ( v.home_label || '' ).trim() || __( 'Home', 'scanvexa-seo' );
	const prefix = ( v.prefix || '' ).trim();
	const category = __( 'Category', 'scanvexa-seo' );
	const join = ( a, b ) => ( a ? `${ a } ${ b }` : b );

	return (
		<SettingsForm state={ s }>
			<Panel
				title={ __( 'Breadcrumb text', 'scanvexa-seo' ) }
				description={ __(
					'Breadcrumbs are a trail of links, such as Home › News › Article, that shows visitors where they are.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					<TextField
						label={ __( 'Separator', 'scanvexa-seo' ) }
						help={ __( 'The character shown between links.', 'scanvexa-seo' ) }
						maxLength={ 10 }
						{ ...s.bind( 'separator' ) }
					/>
					<TextField
						label={ __( 'Home label', 'scanvexa-seo' ) }
						help={ __( 'The first link in the trail. Leave blank for Home.', 'scanvexa-seo' ) }
						placeholder={ __( 'Home', 'scanvexa-seo' ) }
						maxLength={ 60 }
						{ ...s.bind( 'home_label' ) }
					/>
				</Grid>
				<TextField
					label={ __( 'Trail prefix', 'scanvexa-seo' ) }
					help={ __( 'Text shown before the first link. Leave blank for none.', 'scanvexa-seo' ) }
					placeholder={ __( 'You are here:', 'scanvexa-seo' ) }
					maxLength={ 60 }
					{ ...s.bind( 'prefix' ) }
				/>
				<div
					className="scvx-gp-crumbs"
					role="group"
					aria-label={ __( 'Breadcrumb preview', 'scanvexa-seo' ) }
				>
					<Trail
						prefix={ prefix }
						sep={ sep }
						items={ limit(
							[ home, category, __( 'Sample post title', 'scanvexa-seo' ) ],
							v.max_depth
						) }
					/>
				</div>
				<Hint>
					{ __(
						'Add this shortcode to your theme or a Shortcode block where the trail should appear:',
						'scanvexa-seo'
					) }
				</Hint>
				<Copy />
			</Panel>

			<Advanced
				title={ __( 'Archive and error labels', 'scanvexa-seo' ) }
				description={ __(
					'Wording for archive, search and 404 pages, and how long a trail can be.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					<TextField
						label={ __( 'Archive prefix', 'scanvexa-seo' ) }
						help={ __( 'Shown before the name of a category, tag or archive.', 'scanvexa-seo' ) }
						placeholder={ __( 'Archives for', 'scanvexa-seo' ) }
						maxLength={ 60 }
						{ ...s.bind( 'archive_prefix' ) }
					/>
					<TextField
						label={ __( 'Search prefix', 'scanvexa-seo' ) }
						help={ __( 'Shown before “Search results for …” on search pages.', 'scanvexa-seo' ) }
						placeholder={ __( 'You searched for', 'scanvexa-seo' ) }
						maxLength={ 60 }
						{ ...s.bind( 'search_prefix' ) }
					/>
					<TextField
						label={ __( '404 page label', 'scanvexa-seo' ) }
						help={ __( 'Shown when a page does not exist.', 'scanvexa-seo' ) }
						placeholder={ __( 'Page not found', 'scanvexa-seo' ) }
						maxLength={ 60 }
						{ ...s.bind( 'not_found_label' ) }
					/>
					<TextField
						type="number"
						min={ 0 }
						max={ 20 }
						label={ __( 'Maximum depth', 'scanvexa-seo' ) }
						help={ __(
							'Counts Home and the current page. 0 means no limit.',
							'scanvexa-seo'
						) }
						{ ...s.bind( 'max_depth' ) }
					/>
				</Grid>
				<div
					className="scvx-gp-crumbs"
					role="group"
					aria-label={ __( 'Archive and 404 preview', 'scanvexa-seo' ) }
				>
					<Trail
						prefix={ prefix }
						sep={ sep }
						items={ limit(
							[ home, join( ( v.archive_prefix || '' ).trim(), category ) ],
							v.max_depth
						) }
					/>
					<Trail
						prefix={ prefix }
						sep={ sep }
						items={ [
							home,
							( v.not_found_label || '' ).trim() ||
								__( 'Page not found', 'scanvexa-seo' ),
						] }
					/>
				</div>
			</Advanced>

			<Advanced
				title={ __( 'Taxonomy by content type', 'scanvexa-seo' ) }
				description={ __(
					'Choose the taxonomy to show in each trail. Scanvexa uses the primary term when available.',
					'scanvexa-seo'
				) }
			>
				{ types.loading && <Loading inline /> }
				{ types.error && <ErrorBox message={ types.error } onRetry={ types.reload } /> }
				{ types.data && postTypes.length === 0 && (
					<Hint>{ __( 'No post types with public taxonomies.', 'scanvexa-seo' ) }</Hint>
				) }
				{ postTypes.length > 0 && (
					<Grid>
						{ postTypes.map( ( type ) => (
							<SelectField
								key={ type.name }
								label={ type.label }
								help={
									type.name === 'post'
										? __( 'Default uses the first category.', 'scanvexa-seo' )
										: __( 'Default links to the archive page, if there is one.', 'scanvexa-seo' )
								}
								value={ chosen[ type.name ] || '' }
								onChange={ ( value ) => setTaxonomy( type.name, value ) }
								options={ [
									{ value: '', label: __( 'Default', 'scanvexa-seo' ) },
									...type.taxonomies.map( ( tax ) => ( {
										value: tax.name,
										label: tax.label,
									} ) ),
								] }
							/>
						) ) }
					</Grid>
				) }
			</Advanced>
		</SettingsForm>
	);
}
