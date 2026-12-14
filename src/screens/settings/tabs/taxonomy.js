/** One taxonomy (categories, tags, ...): search appearance and extras. */
import { __, sprintf } from '@wordpress/i18n';

import { SettingsForm, useMulti } from '../useSection';
import { Block, Switch, TemplateFields, useTemplateTools } from '../yoast/blocks';

const asMap = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );

export default function Taxonomy( { arg, meta } ) {
	const m = useMulti( [ 'titles', 'seo' ] );
	const [ t, seo ] = m.states;
	const tools = useTemplateTools( meta );
	const label = ( tools.taxonomies.find( ( x ) => x.name === arg ) || {} ).label || arg;
	const tpl = asMap( t.values?.taxonomies )[ arg ] || {};
	const hidden = ( t.values?.noindex_taxonomies || [] ).includes( arg );

	return (
		<SettingsForm state={ m }>
			<Block title={ __( 'Search appearance', 'scanvexa-seo' ) } description={ sprintf( /* translators: %s: taxonomy name */ __( 'Determine how your %s archives should look in search results.', 'scanvexa-seo' ), label.toLowerCase() ) }>
				<Switch
					label={ sprintf( /* translators: %s: taxonomy name */ __( 'Show %s in search results', 'scanvexa-seo' ), label.toLowerCase() ) }
					help={ __( 'Turning this off adds noindex and removes them from the sitemap.', 'scanvexa-seo' ) }
					checked={ ! hidden }
					onChange={ ( on ) => {
						const rest = ( t.values?.noindex_taxonomies || [] ).filter( ( x ) => x !== arg );
						t.setValue( 'noindex_taxonomies', on ? rest : [ ...rest, arg ] );
					} }
				/>
				<TemplateFields tools={ tools } title={ tpl.title } description={ tpl.description } placeholder="%term% %sep% %sitename%" onChange={ ( field, value ) => t.setValue( 'taxonomies', { ...asMap( t.values?.taxonomies ), [ arg ]: { title: '', description: '', ...tpl, [ field ]: value } } ) } />
			</Block>
			{ arg === 'category' && (
				<Block title={ __( 'Additional settings', 'scanvexa-seo' ) }>
					<Switch
						label={ __( 'Show the categories prefix in the slug', 'scanvexa-seo' ) }
						help={ __( 'Turn off to remove /category/ from category URLs.', 'scanvexa-seo' ) }
						checked={ ! seo.values?.strip_category_base }
						onChange={ ( on ) => seo.setValue( 'strip_category_base', ! on ) }
					/>
				</Block>
			) }
		</SettingsForm>
	);
}
