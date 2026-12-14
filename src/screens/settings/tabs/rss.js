/** RSS: text added before and after each post in the feeds. */
import { __ } from '@wordpress/i18n';

import { TextArea } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Block } from '../yoast/blocks';

export default function Rss() {
	const s = useSection( 'output' );
	return (
		<SettingsForm state={ s }>
			<Block title={ __( 'RSS feed', 'scanvexa-seo' ) } description={ __( 'Add content before or after each post in your feeds. Variables: %title%, %sitename%, %author%, %postlink%, %bloglink%.', 'scanvexa-seo' ) }>
				<TextArea label={ __( 'Content to put before each post in the feed', 'scanvexa-seo' ) } rows={ 3 } { ...s.bind( 'rss_before' ) } />
				<TextArea label={ __( 'Content to put after each post in the feed', 'scanvexa-seo' ) } rows={ 3 } { ...s.bind( 'rss_after' ) } />
			</Block>
		</SettingsForm>
	);
}
