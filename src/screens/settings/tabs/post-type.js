/** One content type: search appearance, social image, schema and editor controls. */
import { __, sprintf } from '@wordpress/i18n';

import { SelectField } from '../../../components/ui';
import { Hint } from '../parts';
import { SettingsForm, useMulti } from '../useSection';
import { Switch, useTemplateTools } from '../yoast/blocks';
import ImageField from '../yoast/ImageField';
import { Grid, Panel, Switches } from '../yoast/panel';
import { HeadSwitch, Preview, Templates } from '../yoast/appearance';
import { DEFAULT_TITLE } from './titles';

const asMap = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );
const ARTICLE_TYPES = [
	{ value: '', label: __( 'Default', 'scanvexa-seo' ) },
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
	const lower = label.toLowerCase();
	const tpl = asMap( t.values?.post_types )[ arg ] || {};
	const list = ( key, state ) => state.values?.[ key ] || [];
	const setList = ( state, key, name, on ) => {
		const rest = list( key, state ).filter( ( x ) => x !== name );
		state.setValue( key, on ? [ ...rest, name ] : rest );
	};
	const shown = ! list( 'noindex_post_types', t ).includes( arg );

	return (
		<SettingsForm state={ m }>
			<Panel
				lead
				title={ label }
				description={ sprintf(
					/* translators: %s: content type name, lower case */ __(
						'Indexing, title template and snippet for all %s.',
						'scanvexa-seo'
					),
					lower
				) }
				actions={
					<HeadSwitch
						label={ sprintf(
							/* translators: %s: content type name, lower case */ __(
								'Show %s in search results',
								'scanvexa-seo'
							),
							lower
						) }
						checked={ shown }
						onChange={ ( on ) => setList( t, 'noindex_post_types', arg, ! on ) }
					/>
				}
			>
				{ ! shown && (
					<Hint tone="warn">
						{ sprintf(
							/* translators: %s: content type name, lower case */ __(
								'Hidden: %s get a noindex tag and are left out of the sitemap.',
								'scanvexa-seo'
							),
							lower
						) }
					</Hint>
				) }
				<Preview
					url={ `${ window.location.host }/…` }
					title={ tpl.title || DEFAULT_TITLE }
					description={ tpl.description }
					sep={ tools.sep }
					sample={ {
						title:
							{
								post: __( 'Sample post title', 'scanvexa-seo' ),
								page: __( 'Sample page title', 'scanvexa-seo' ),
							}[ arg ] || __( 'Sample title', 'scanvexa-seo' ),
					} }
					fallback={ __(
						'No description template: the excerpt, or an automatic summary of the content, is used.',
						'scanvexa-seo'
					) }
				/>
				<Templates
					tools={ tools }
					title={ tpl.title }
					description={ tpl.description }
					placeholder={ DEFAULT_TITLE }
					descPlaceholder={ __(
						'Leave blank to use the excerpt automatically.',
						'scanvexa-seo'
					) }
					featured={ [ 'title', 'sep', 'sitename', 'category', 'excerpt' ] }
					onChange={ ( field, value ) =>
						t.setValue( 'post_types', {
							...asMap( t.values?.post_types ),
							[ arg ]: { title: '', description: '', ...tpl, [ field ]: value },
						} )
					}
				/>
			</Panel>

			<Panel title={ __( 'Social, schema and editor', 'scanvexa-seo' ) }>
				<Grid>
					<ImageField
						label={ __( 'Default social image', 'scanvexa-seo' ) }
						help={ __(
							'Used when an item of this type is shared and has no image of its own.',
							'scanvexa-seo'
						) }
						value={ asMap( f.values?.type_images )[ arg ] || '' }
						onChange={ ( v ) =>
							f.setValue( 'type_images', {
								...asMap( f.values?.type_images ),
								[ arg ]: v,
							} )
						}
					/>
					<SelectField
						label={ __( 'Schema article type', 'scanvexa-seo' ) }
						help={ __( 'Structured data added to this content type.', 'scanvexa-seo' ) }
						options={ ARTICLE_TYPES }
						value={ asMap( f.values?.article_types )[ arg ] || '' }
						onChange={ ( v ) =>
							f.setValue( 'article_types', {
								...asMap( f.values?.article_types ),
								[ arg ]: v,
							} )
						}
					/>
				</Grid>
				<div className="scvx-gp-section">
					<Switches>
						<Switch
							label={ __( 'Enable SEO controls and assessments', 'scanvexa-seo' ) }
							help={ sprintf(
								/* translators: %s: content type name, lower case */ __(
									'Show the Scanvexa SEO sidebar and metabox when editing %s.',
									'scanvexa-seo'
								),
								lower
							) }
							checked={ ! list( 'no_controls_types', f ).includes( arg ) }
							onChange={ ( on ) => setList( f, 'no_controls_types', arg, ! on ) }
						/>
					</Switches>
				</div>
			</Panel>
		</SettingsForm>
	);
}
