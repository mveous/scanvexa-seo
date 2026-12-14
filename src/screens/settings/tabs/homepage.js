/** Homepage: search appearance of the home page. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Block, TemplateFields, useTemplateTools } from '../yoast/blocks';

export default function Homepage( { meta } ) {
	const s = useSection( 'titles' );
	const tools = useTemplateTools( meta );
	return (
		<SettingsForm state={ s }>
			<Block title={ __( 'Search appearance', 'scanvexa-seo' ) } description={ __( 'Determine how your homepage should look in search results. Leave a field empty to keep the automatic title and description.', 'scanvexa-seo' ) }>
				<TemplateFields tools={ tools } title={ s.values?.home_title } description={ s.values?.home_description } onChange={ ( f, v ) => s.setValue( `home_${ f }`, v ) } />
			</Block>
		</SettingsForm>
	);
}
