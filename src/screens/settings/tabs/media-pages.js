/** Media pages: attachment pages. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Block, Switch } from '../yoast/blocks';

export default function MediaPages() {
	const s = useSection( 'titles' );
	return (
		<SettingsForm state={ s }>
			<Block title={ __( 'Media pages', 'scanvexa-seo' ) } description={ __( 'When you upload media, WordPress creates a page for each file. Most sites do not need these pages.', 'scanvexa-seo' ) }>
				<Switch
					label={ __( 'Enable media pages', 'scanvexa-seo' ) }
					help={ __( 'When off, attachment pages redirect (301) to their parent post.', 'scanvexa-seo' ) }
					checked={ ! s.values?.redirect_attachments }
					onChange={ ( on ) => s.setValue( 'redirect_attachments', ! on ) }
				/>
			</Block>
		</SettingsForm>
	);
}
