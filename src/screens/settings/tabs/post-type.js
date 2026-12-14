/** One content type: search appearance, schema and extra settings. */
import { __, sprintf } from '@wordpress/i18n';

import { SelectField } from '../../../components/ui';
import { SettingsForm, useMulti } from '../useSection';
import { Block, Switch, TemplateFields, useTemplateTools } from '../yoast/blocks';
import ImageField from '../yoast/ImageField';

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
	const tpl = asMap( t.values?.post_types )[ arg ] || {};
	const list = ( key, state ) => ( state.values?.[ key ] || [] );
	const setList = ( state, key, name, on ) => {
		const rest = list( key, state ).filter( ( x ) => x !== name );
		state.setValue( key, on ? [ ...rest, name ] : rest );
	};

	return (
		<SettingsForm state={ m }>
			<Block title={ __( 'Search appearance', 'scanvexa-seo' ) } description={ sprintf( /* translators: %s: content type name */ __( 'Determine how your %s should look in search results.', 'scanvexa-seo' ), label.toLowerCase() ) }>
				<Switch
					label={ sprintf( /* translators: %s: content type name */ __( 'Show %s in search results', 'scanvexa-seo' ), label.toLowerCase() ) }
					help={ __( 'Turning this off adds noindex and removes them from the sitemap.', 'scanvexa-seo' ) }
					checked={ ! list( 'noindex_post_types', t ).includes( arg ) }
					onChange={ ( on ) => setList( t, 'noindex_post_types', arg, ! on ) }
				/>
				<TemplateFields tools={ tools } title={ tpl.title } description={ tpl.description } onChange={ ( field, value ) => t.setValue( 'post_types', { ...asMap( t.values?.post_types ), [ arg ]: { title: '', description: '', ...tpl, [ field ]: value } } ) } />
			</Block>
			<Block title={ __( 'Social appearance', 'scanvexa-seo' ) } description={ __( 'Image used when a page of this type is shared and has no image of its own.', 'scanvexa-seo' ) }>
				<ImageField label={ __( 'Default social image', 'scanvexa-seo' ) } value={ asMap( f.values?.type_images )[ arg ] || '' } onChange={ ( v ) => f.setValue( 'type_images', { ...asMap( f.values?.type_images ), [ arg ]: v } ) } />
			</Block>
			<Block title={ __( 'Schema', 'scanvexa-seo' ) } description={ __( 'Structured data added to this content type.', 'scanvexa-seo' ) }>
				<SelectField label={ __( 'Article type', 'scanvexa-seo' ) } options={ ARTICLE_TYPES } value={ asMap( f.values?.article_types )[ arg ] || '' } onChange={ ( v ) => f.setValue( 'article_types', { ...asMap( f.values?.article_types ), [ arg ]: v } ) } />
			</Block>
			<Block title={ __( 'Additional settings', 'scanvexa-seo' ) }>
				<Switch
					label={ __( 'Enable SEO controls and assessments', 'scanvexa-seo' ) }
					help={ __( 'Show the SEO sidebar and metabox when editing this content type.', 'scanvexa-seo' ) }
					checked={ ! list( 'no_controls_types', f ).includes( arg ) }
					onChange={ ( on ) => setList( f, 'no_controls_types', arg, ! on ) }
				/>
			</Block>
		</SettingsForm>
	);
}
