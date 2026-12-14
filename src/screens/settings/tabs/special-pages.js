/** Special pages: internal search results and the 404 page. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Block, TemplateFields, useTemplateTools } from '../yoast/blocks';

export default function SpecialPages( { meta } ) {
	const s = useSection( 'titles' );
	const tools = useTemplateTools( meta );
	const v = s.values || {};
	return (
		<SettingsForm state={ s }>
			<Block title={ __( 'Internal search pages', 'scanvexa-seo' ) } description={ __( 'Determine how your internal search results pages should look.', 'scanvexa-seo' ) }>
				<TemplateFields tools={ tools } title={ v.search_title } description={ v.search_description } onChange={ ( f, x ) => s.setValue( `search_${ f }`, x ) } />
			</Block>
			<Block title={ __( 'Post type archives', 'scanvexa-seo' ) } description={ __( 'Determine how the archive pages of your custom content types should look. Variables: %title%, %sitename%, %sep%.', 'scanvexa-seo' ) }>
				<TemplateFields tools={ tools } title={ v.pt_archive_title } description={ v.pt_archive_description } onChange={ ( f, x ) => s.setValue( `pt_archive_${ f }`, x ) } />
			</Block>
			<Block title={ __( '404 error pages', 'scanvexa-seo' ) } description={ __( 'Determine how your 404 error pages should look.', 'scanvexa-seo' ) }>
				<TemplateFields tools={ tools } title={ v.not_found_title } description={ v.not_found_description } onChange={ ( f, x ) => s.setValue( `not_found_${ f }`, x ) } />
			</Block>
		</SettingsForm>
	);
}
