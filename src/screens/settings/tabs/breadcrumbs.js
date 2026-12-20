/**
 * Breadcrumbs: global defaults for the [scvx_breadcrumbs] shortcode.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Button, ErrorBox, Loading, SelectField, TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Hint } from '../parts';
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

function Trail( { label, prefix, sep, items } ) {
	return (
		<div className="scvx-gp-crumbs__row">
			<span className="scvx-gp-crumbs__label">{ label }</span>
			<span className="scvx-gp-crumbs__trail">
				{ prefix && <span className="scvx-gp-crumbs__prefix">{ prefix } </span> }
				{ items.map( ( item, i ) => (
					<span key={ i }>
						{ i > 0 && (
							<span className="scvx-gp-crumbs__sep" aria-hidden="true">
								{ ' ' }
								{ sep }{ ' ' }
							</span>
						) }
						<span
							className={
								i < items.length - 1
									? 'scvx-gp-crumbs__link'
									: 'scvx-gp-crumbs__current'
							}
						>
							{ item }
						</span>
					</span>
				) ) }
			</span>
		</div>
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
				lead
				title={ __( 'Breadcrumbs', 'scanvexa-seo' ) }
				description={ __(
					'A trail of links above your content that shows where a page sits on your site. Add the shortcode to your theme or to a Shortcode block where the trail should appear. The same trail is used for the BreadcrumbList schema.',
					'scanvexa-seo'
				) }
			>
				<Copy />
				<div
					className="scvx-gp-crumbs"
					role="group"
					aria-label={ __( 'Breadcrumb preview', 'scanvexa-seo' ) }
				>
					<span className="scvx-gp-serp__kicker" aria-hidden="true">
						{ __( 'Preview', 'scanvexa-seo' ) }
					</span>
					<Trail
						label={ __( 'On a post', 'scanvexa-seo' ) }
						prefix={ prefix }
						sep={ sep }
						items={ limit(
							[ home, category, __( 'Sample post title', 'scanvexa-seo' ) ],
							v.max_depth
						) }
					/>
					<Trail
						label={ __( 'On a category archive', 'scanvexa-seo' ) }
						prefix={ prefix }
						sep={ sep }
						items={ limit(
							[ home, join( ( v.archive_prefix || '' ).trim(), category ) ],
							v.max_depth
						) }
					/>
					<Trail
						label={ __( 'On a 404 page', 'scanvexa-seo' ) }
						prefix={ prefix }
						sep={ sep }
						items={ [
							home,
							( v.not_found_label || '' ).trim() ||
								__( 'Page not found', 'scanvexa-seo' ),
						] }
					/>
				</div>
			</Panel>

			<Panel
				title={ __( 'Appearance', 'scanvexa-seo' ) }
				description={ __(
					'Defaults for every breadcrumb trail. Attributes set on the shortcode itself (separator, max_depth, home_label, taxonomy) override these.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					<TextField
						label={ __( 'Separator', 'scanvexa-seo' ) }
						help={ __(
							'Shown between crumbs only, never after the last one.',
							'scanvexa-seo'
						) }
						maxLength={ 10 }
						{ ...s.bind( 'separator' ) }
					/>
					<TextField
						label={ __( 'Home label', 'scanvexa-seo' ) }
						placeholder={ __( 'Home', 'scanvexa-seo' ) }
						maxLength={ 60 }
						{ ...s.bind( 'home_label' ) }
					/>
					<TextField
						label={ __( 'Prefix for the breadcrumb path', 'scanvexa-seo' ) }
						placeholder={ __( 'You are here:', 'scanvexa-seo' ) }
						maxLength={ 60 }
						{ ...s.bind( 'prefix' ) }
					/>
					<TextField
						label={ __( 'Prefix for archive breadcrumbs', 'scanvexa-seo' ) }
						placeholder={ __( 'Archives for', 'scanvexa-seo' ) }
						maxLength={ 60 }
						{ ...s.bind( 'archive_prefix' ) }
					/>
					<TextField
						label={ __( 'Prefix for search page breadcrumbs', 'scanvexa-seo' ) }
						placeholder={ __( 'You searched for', 'scanvexa-seo' ) }
						maxLength={ 60 }
						{ ...s.bind( 'search_prefix' ) }
					/>
					<TextField
						label={ __( 'Breadcrumb for 404 pages', 'scanvexa-seo' ) }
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
							'Maximum number of crumbs including Home and the current page (0 = no limit). The oldest middle crumbs are dropped first.',
							'scanvexa-seo'
						) }
						{ ...s.bind( 'max_depth' ) }
					/>
				</Grid>
			</Panel>

			<Panel
				title={ __( 'Taxonomy crumb per post type', 'scanvexa-seo' ) }
				description={ __(
					'Pick which taxonomy appears in the trail for each post type. Default keeps the built-in behavior: the first category for posts, the archive link for other types. A chosen taxonomy uses the post’s primary term (Yoast SEO / Rank Math) when set, otherwise its first assigned term; with no term it falls back to the default.',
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
			</Panel>
		</SettingsForm>
	);
}
