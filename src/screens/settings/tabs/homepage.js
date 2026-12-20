/** Homepage: search appearance of the home page. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { useTemplateTools } from '../yoast/blocks';
import { Panel } from '../yoast/panel';
import { Preview, Templates } from '../yoast/appearance';
import { DEFAULT_TITLE } from './titles';

export default function Homepage( { meta } ) {
	const s = useSection( 'titles' );
	const tools = useTemplateTools( meta );
	const title = s.values?.home_title || '';
	const description = s.values?.home_description || '';
	return (
		<SettingsForm state={ s }>
			<Panel
				lead
				title={ __( 'Homepage search appearance', 'scanvexa-seo' ) }
				description={ __(
					'The title and description shown when your homepage appears in search results. Leave a field empty to keep the automatic value.',
					'scanvexa-seo'
				) }
			>
				<Preview
					url={ `${ window.location.host }/` }
					title={ title || DEFAULT_TITLE }
					description={ description }
					sep={ tools.sep }
					sample={ { title: __( 'Home', 'scanvexa-seo' ) } }
					fallback={ __(
						'No meta description set yet: an automatic summary is used when one is available, otherwise search engines pick text from the page.',
						'scanvexa-seo'
					) }
				/>
				<Templates
					tools={ tools }
					title={ title }
					description={ description }
					placeholder={ DEFAULT_TITLE }
					titleLabel={ __( 'SEO title', 'scanvexa-seo' ) }
					descLabel={ __( 'Meta description', 'scanvexa-seo' ) }
					descPlaceholder={ __(
						'A short summary of your homepage, about 140–160 characters.',
						'scanvexa-seo'
					) }
					featured={ [ 'title', 'sep', 'sitename', 'tagline', 'excerpt' ] }
					onChange={ ( f, v ) => s.setValue( `home_${ f }`, v ) }
				/>
			</Panel>
		</SettingsForm>
	);
}
