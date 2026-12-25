/** One taxonomy (categories, tags, ...): search appearance and indexing. */
import { __, sprintf } from '@wordpress/i18n';

import { SettingsForm, useMulti } from '../useSection';
import { useTemplateTools } from '../yoast/blocks';
import { Appearance, Indexing } from '../yoast/appearance';

const asMap = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );
const TERM_TITLE = '%term% %sep% %sitename%';
/* WordPress's default URL base for the built-in taxonomies. */
const BASES = { category: 'category', post_tag: 'tag' };

export default function Taxonomy( { arg, meta } ) {
	const m = useMulti( [ 'titles' ] );
	const [ t ] = m.states;
	const tools = useTemplateTools( meta );
	const label = ( tools.taxonomies.find( ( x ) => x.name === arg ) || {} ).label || arg;
	const tpl = asMap( t.values?.taxonomies )[ arg ] || {};
	const hidden = t.values?.noindex_taxonomies || [];

	return (
		<SettingsForm state={ m }>
			<Appearance
				heading={ sprintf(
					/* translators: %s: taxonomy name, such as Categories */ __(
						'%s template',
						'scanvexa-seo'
					),
					label
				) }
				description={ __(
					'These defaults apply to archive pages that list matching content.',
					'scanvexa-seo'
				) }
				templates={ {
					tools,
					title: tpl.title,
					description: tpl.description,
					placeholder: TERM_TITLE,
					descPlaceholder: __( 'For example: %term_description%', 'scanvexa-seo' ),
					featured: [ 'term', 'sitename', 'sep', 'page', 'term_description' ],
					onChange: ( field, value ) =>
						t.setValue( 'taxonomies', {
							...asMap( t.values?.taxonomies ),
							[ arg ]: { title: '', description: '', ...tpl, [ field ]: value },
						} ),
				} }
				preview={ {
					url: `${ window.location.host }/${ BASES[ arg ] || arg }/…/`,
					title: tpl.title || TERM_TITLE,
					description: tpl.description,
					sep: tools.sep,
					sample: {
						term: label,
						title: label,
						term_description: __(
							'The description you wrote for this term.',
							'scanvexa-seo'
						),
					},
					fallback: __(
						'Without a description, search engines choose an excerpt.',
						'scanvexa-seo'
					),
				} }
			/>

			<Indexing
				checked={ ! hidden.includes( arg ) }
				onChange={ ( on ) => {
					const rest = hidden.filter( ( x ) => x !== arg );
					t.setValue( 'noindex_taxonomies', on ? rest : [ ...rest, arg ] );
				} }
			/>
		</SettingsForm>
	);
}
