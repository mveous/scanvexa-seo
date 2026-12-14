/** Format archives: posts grouped by post format (gallery, video, ...). */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Block, Switch, TemplateFields, useTemplateTools } from '../yoast/blocks';

const asMap = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );

export default function FormatArchives( { meta } ) {
	const s = useSection( 'titles' );
	const tools = useTemplateTools( meta );
	const v = s.values || {};
	const tpl = asMap( v.taxonomies ).post_format || {};
	const hidden = ( v.noindex_taxonomies || [] ).includes( 'post_format' );
	const enabled = ! v.disable_format_archives;

	return (
		<SettingsForm state={ s }>
			<Block title={ __( 'Format archives', 'scanvexa-seo' ) } description={ __( 'Format archives list posts by their format, such as gallery or video. Most sites do not use them, and they duplicate content that exists elsewhere.', 'scanvexa-seo' ) }>
				<Switch
					label={ __( 'Enable format-based archives', 'scanvexa-seo' ) }
					help={ __( 'Turning this off redirects every format archive to the home page (301).', 'scanvexa-seo' ) }
					checked={ enabled }
					onChange={ ( on ) => s.setValue( 'disable_format_archives', ! on ) }
				/>
			</Block>
			{ enabled && (
				<Block title={ __( 'Search appearance', 'scanvexa-seo' ) } description={ __( 'Determine how your format archives should look in search results.', 'scanvexa-seo' ) }>
					<Switch
						label={ __( 'Show format archives in search results', 'scanvexa-seo' ) }
						help={ __( 'Turning this off adds noindex.', 'scanvexa-seo' ) }
						checked={ ! hidden }
						onChange={ ( on ) => {
							const rest = ( v.noindex_taxonomies || [] ).filter( ( x ) => x !== 'post_format' );
							s.setValue( 'noindex_taxonomies', on ? rest : [ ...rest, 'post_format' ] );
						} }
					/>
					<TemplateFields tools={ tools } title={ tpl.title } description={ tpl.description } placeholder="%term% %sep% %sitename%" onChange={ ( field, value ) => s.setValue( 'taxonomies', { ...asMap( v.taxonomies ), post_format: { title: '', description: '', ...tpl, [ field ]: value } } ) } />
				</Block>
			) }
		</SettingsForm>
	);
}
