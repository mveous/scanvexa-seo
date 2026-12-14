/**
 * Breadcrumbs: global defaults for the [scvx_breadcrumbs] shortcode.
 */
import { __ } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { ErrorBox, Loading, SelectField, TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Advanced, FieldGrid, Section, TabPage } from '../tabkit';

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

	return (
		<TabPage>
			<SettingsForm state={ s }>
				<Section
					icon="link"
					title={ __( 'Appearance', 'scanvexa-seo' ) }
					help={ __( 'Defaults for the [scvx_breadcrumbs] shortcode. Attributes set on the shortcode itself (separator, max_depth, home_label, taxonomy) override these.', 'scanvexa-seo' ) }
				>
					<FieldGrid>
						<TextField
							label={ __( 'Separator', 'scanvexa-seo' ) }
							help={ __( 'Shown between crumbs only, never after the last one.', 'scanvexa-seo' ) }
							maxLength={ 10 }
							{ ...s.bind( 'separator' ) }
						/>
						<TextField
							label={ __( 'Home label', 'scanvexa-seo' ) }
							placeholder={ __( 'Home', 'scanvexa-seo' ) }
							maxLength={ 60 }
							{ ...s.bind( 'home_label' ) }
						/>
						<TextField label={ __( 'Prefix for the breadcrumb path', 'scanvexa-seo' ) } placeholder={ __( 'You are here:', 'scanvexa-seo' ) } maxLength={ 60 } { ...s.bind( 'prefix' ) } />
						<TextField label={ __( 'Prefix for archive breadcrumbs', 'scanvexa-seo' ) } placeholder={ __( 'Archives for', 'scanvexa-seo' ) } maxLength={ 60 } { ...s.bind( 'archive_prefix' ) } />
						<TextField label={ __( 'Prefix for search page breadcrumbs', 'scanvexa-seo' ) } placeholder={ __( 'You searched for', 'scanvexa-seo' ) } maxLength={ 60 } { ...s.bind( 'search_prefix' ) } />
						<TextField label={ __( 'Breadcrumb for 404 pages', 'scanvexa-seo' ) } placeholder={ __( 'Page not found', 'scanvexa-seo' ) } maxLength={ 60 } { ...s.bind( 'not_found_label' ) } />
						<TextField
							type="number"
							min={ 0 }
							max={ 20 }
							label={ __( 'Maximum depth', 'scanvexa-seo' ) }
							help={ __( 'Maximum number of crumbs including Home and the current page (0 = no limit). The oldest middle crumbs are dropped first.', 'scanvexa-seo' ) }
							{ ...s.bind( 'max_depth' ) }
						/>
					</FieldGrid>
				</Section>

				<Section
					icon="layers"
					title={ __( 'Taxonomy crumb per post type', 'scanvexa-seo' ) }
					help={ __( 'Pick which taxonomy appears in the trail for each post type.', 'scanvexa-seo' ) }
				>
					{ types.loading && <Loading inline /> }
					{ types.error && <ErrorBox message={ types.error } onRetry={ types.reload } /> }
					{ types.data && postTypes.length === 0 && (
						<p className="scvx-tk-hint">{ __( 'No post types with public taxonomies.', 'scanvexa-seo' ) }</p>
					) }
					{ postTypes.length > 0 && (
						<FieldGrid>
							{ postTypes.map( ( type ) => (
								<SelectField
									key={ type.name }
									label={ type.label }
									value={ chosen[ type.name ] || '' }
									onChange={ ( value ) => setTaxonomy( type.name, value ) }
									options={ [
										{ value: '', label: __( 'Default', 'scanvexa-seo' ) },
										...type.taxonomies.map( ( tax ) => ( { value: tax.name, label: tax.label } ) ),
									] }
								/>
							) ) }
						</FieldGrid>
					) }
					<Advanced title={ __( 'How the crumb is chosen', 'scanvexa-seo' ) }>
						<p className="scvx-tk-hint">
							{ __( 'Default keeps the built-in behavior (first category for posts, the archive link for other types). A chosen taxonomy uses the post’s primary term (Yoast SEO / Rank Math) when set, otherwise its first assigned term; with no term it falls back to the default.', 'scanvexa-seo' ) }
						</p>
					</Advanced>
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
