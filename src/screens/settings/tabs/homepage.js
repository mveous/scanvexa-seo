/** Homepage: search appearance of the home page. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { useTemplateTools } from '../yoast/blocks';
import { Appearance } from '../yoast/appearance';
import { DEFAULT_TITLE } from './titles';

export default function Homepage( { meta } ) {
	const s = useSection( 'titles' );
	const tools = useTemplateTools( meta );
	const title = s.values?.home_title || '';
	const description = s.values?.home_description || '';
	return (
		<SettingsForm state={ s }>
			<Appearance
				heading={ __( 'Homepage template', 'scanvexa-seo' ) }
				description={ __(
					'Used for your homepage. If it is a static page, an SEO title or description written on that page is used first.',
					'scanvexa-seo'
				) }
				templates={ {
					tools,
					title,
					description,
					placeholder: DEFAULT_TITLE,
					descPlaceholder: __(
						'A short summary of your homepage, about 140–160 characters.',
						'scanvexa-seo'
					),
					featured: [ 'title', 'sitename', 'sep', 'tagline', 'page' ],
					onChange: ( f, v ) => s.setValue( `home_${ f }`, v ),
				} }
				preview={ {
					url: `${ window.location.host }/`,
					title: title || DEFAULT_TITLE,
					description,
					sep: tools.sep,
					sample: { title: __( 'Home', 'scanvexa-seo' ) },
					fallback: __(
						'Nothing entered: your tagline is used, or a summary of the page if your homepage is a static page.',
						'scanvexa-seo'
					),
				} }
			/>
		</SettingsForm>
	);
}
