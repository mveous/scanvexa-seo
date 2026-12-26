/** One content type: search appearance, social image, schema. */
import { __, sprintf } from '@wordpress/i18n';

import { SelectField } from '../../../components/ui';
import { Advanced } from '../tabkit';
import { SettingsForm, useMulti } from '../useSection';
import { useTemplateTools } from '../yoast/blocks';
import ImageField from '../yoast/ImageField';
import { Grid } from '../yoast/panel';
import { Appearance, Indexing } from '../yoast/appearance';
import { DEFAULT_TITLE } from './titles';

const asMap = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );
const ARTICLE_TYPES = [
	{ value: 'Article', label: 'Article' },
	{ value: 'BlogPosting', label: 'BlogPosting' },
	{ value: 'NewsArticle', label: 'NewsArticle' },
	{ value: 'TechArticle', label: 'TechArticle' },
	{ value: 'None', label: __( 'None (no article schema)', 'scanvexa-seo' ) },
];

export default function PostType( { arg, meta } ) {
	const m = useMulti( [ 'titles', 'features' ] );
	const [ t, f ] = m.states;
	const tools = useTemplateTools( meta );
	const label = ( tools.postTypes.find( ( p ) => p.name === arg ) || {} ).label || arg;
	const tpl = asMap( t.values?.post_types )[ arg ] || {};
	const hidden = t.values?.noindex_post_types || [];

	return (
		<SettingsForm state={ m }>
			<Appearance
				heading={ sprintf(
					/* translators: %s: content type name, such as Posts */ __(
						'%s template',
						'scanvexa-seo'
					),
					label
				) }
				description={ __(
					'Applies to every item of this type that has no SEO title or description of its own.',
					'scanvexa-seo'
				) }
				templates={ {
					tools,
					title: tpl.title,
					description: tpl.description,
					placeholder: DEFAULT_TITLE,
					descPlaceholder: __(
						'Leave blank to use the excerpt automatically.',
						'scanvexa-seo'
					),
					featured: [ 'title', 'sitename', 'sep', 'page', 'category', 'excerpt' ],
					onChange: ( field, value ) =>
						t.setValue( 'post_types', {
							...asMap( t.values?.post_types ),
							[ arg ]: { title: '', description: '', ...tpl, [ field ]: value },
						} ),
				} }
				preview={ {
					url: `${ window.location.host }/…`,
					title: tpl.title || DEFAULT_TITLE,
					description: tpl.description,
					sep: tools.sep,
					sample: {
						title:
							{
								post: __( 'Sample post title', 'scanvexa-seo' ),
								page: __( 'Sample page title', 'scanvexa-seo' ),
							}[ arg ] || __( 'Sample title', 'scanvexa-seo' ),
					},
					fallback: __( 'Scanvexa uses the excerpt or a summary.', 'scanvexa-seo' ),
				} }
			/>

			<Indexing
				checked={ ! hidden.includes( arg ) }
				onChange={ ( on ) => {
					const rest = hidden.filter( ( x ) => x !== arg );
					t.setValue( 'noindex_post_types', on ? rest : [ ...rest, arg ] );
				} }
			/>

			<Advanced
				title={ __( 'Social image & schema', 'scanvexa-seo' ) }
				description={ __(
					'The image used when these links are shared, and the type of structured data added.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					<ImageField
						label={ __( 'Default social image', 'scanvexa-seo' ) }
						help={ __( 'Used when this content has no featured image.', 'scanvexa-seo' ) }
						value={ asMap( f.values?.type_images )[ arg ] || '' }
						onChange={ ( v ) =>
							f.setValue( 'type_images', {
								...asMap( f.values?.type_images ),
								[ arg ]: v,
							} )
						}
					/>
					<SelectField
						label={ __( 'Default schema', 'scanvexa-seo' ) }
						help={ __( 'Structured data added to this content type.', 'scanvexa-seo' ) }
						options={ [
							{
								value: '',
								label:
									arg === 'post'
										? __( 'Default (BlogPosting)', 'scanvexa-seo' )
										: __( 'Default (no article schema)', 'scanvexa-seo' ),
							},
							...ARTICLE_TYPES,
						] }
						value={ asMap( f.values?.article_types )[ arg ] || '' }
						onChange={ ( v ) =>
							f.setValue( 'article_types', {
								...asMap( f.values?.article_types ),
								[ arg ]: v,
							} )
						}
					/>
				</Grid>
			</Advanced>
		</SettingsForm>
	);
}
