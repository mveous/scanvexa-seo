/** One taxonomy (categories, tags, formats, ...): search appearance and extras. */
import { __, sprintf } from '@wordpress/i18n';

import { Hint } from '../parts';
import { SettingsForm, useMulti } from '../useSection';
import { Switch, useTemplateTools } from '../yoast/blocks';
import { Panel, Switches } from '../yoast/panel';
import { HeadSwitch, Preview, Templates } from '../yoast/appearance';

const asMap = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );
const TERM_TITLE = '%term% %sep% %sitename%';
/* WordPress's default URL base for the built-in taxonomies. */
const BASES = { category: 'category', post_tag: 'tag', post_format: 'type' };

export default function Taxonomy( { arg, meta } ) {
	const m = useMulti( [ 'titles', 'seo' ] );
	const [ t, seo ] = m.states;
	const tools = useTemplateTools( meta );
	const label = ( tools.taxonomies.find( ( x ) => x.name === arg ) || {} ).label || arg;
	const lower = label.toLowerCase();
	const tpl = asMap( t.values?.taxonomies )[ arg ] || {};
	const shown = ! ( t.values?.noindex_taxonomies || [] ).includes( arg );
	const stripBase = arg === 'category' && !! seo.values?.strip_category_base;
	const base = stripBase ? '' : `${ BASES[ arg ] || arg }/`;

	return (
		<SettingsForm state={ m }>
			<Panel
				lead
				title={ label }
				description={ sprintf(
					/* translators: %s: taxonomy name, lower case */ __(
						'How the archive pages of %s look in search results.',
						'scanvexa-seo'
					),
					lower
				) }
				actions={
					<HeadSwitch
						label={ sprintf(
							/* translators: %s: taxonomy name, lower case */ __(
								'Show %s in search results',
								'scanvexa-seo'
							),
							lower
						) }
						checked={ shown }
						onChange={ ( on ) => {
							const rest = ( t.values?.noindex_taxonomies || [] ).filter(
								( x ) => x !== arg
							);
							t.setValue( 'noindex_taxonomies', on ? rest : [ ...rest, arg ] );
						} }
					/>
				}
			>
				{ ! shown && (
					<Hint tone="warn">
						{ __(
							'Hidden: these archive pages get a noindex tag and are left out of the sitemap.',
							'scanvexa-seo'
						) }
					</Hint>
				) }
				<Preview
					url={ `${ window.location.host }/${ base }…/` }
					title={ tpl.title || TERM_TITLE }
					description={ tpl.description }
					sep={ tools.sep }
					sample={ {
						term: label,
						term_description: __(
							'The description you wrote for this term.',
							'scanvexa-seo'
						),
					} }
					fallback={ __(
						'No description template: no meta description is added and search engines choose their own snippet. Tip: insert %term_description%.',
						'scanvexa-seo'
					) }
				/>
				<Templates
					tools={ tools }
					title={ tpl.title }
					description={ tpl.description }
					placeholder={ TERM_TITLE }
					descPlaceholder={ __( 'For example: %term_description%', 'scanvexa-seo' ) }
					featured={ [ 'term', 'sep', 'sitename', 'term_description' ] }
					onChange={ ( field, value ) =>
						t.setValue( 'taxonomies', {
							...asMap( t.values?.taxonomies ),
							[ arg ]: { title: '', description: '', ...tpl, [ field ]: value },
						} )
					}
				/>
			</Panel>
			{ arg === 'category' && (
				<Panel>
					<Switches>
						<Switch
							label={ __(
								'Show the categories prefix in the URL slug',
								'scanvexa-seo'
							) }
							help={ __(
								'Turn off to remove /category/ from category URLs.',
								'scanvexa-seo'
							) }
							checked={ ! seo.values?.strip_category_base }
							onChange={ ( on ) => seo.setValue( 'strip_category_base', ! on ) }
						/>
					</Switches>
				</Panel>
			) }
		</SettingsForm>
	);
}
