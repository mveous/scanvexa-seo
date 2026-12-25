/** Media pages: attachment pages. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Switch } from '../yoast/blocks';
import { Panel } from '../yoast/panel';

export default function MediaPages() {
	const s = useSection( 'titles' );
	return (
		<SettingsForm state={ s }>
			<Panel
				title={ __( 'Attachment pages', 'scanvexa-seo' ) }
				description={ __(
					'WordPress creates a page for each file you upload. Choose what happens when a visitor opens one.',
					'scanvexa-seo'
				) }
			>
				<Switch
					label={ __( 'Redirect attachment pages', 'scanvexa-seo' ) }
					help={ __(
						'Recommended. Sends visitors to the post the file was uploaded to. Files without a parent post keep their page.',
						'scanvexa-seo'
					) }
					{ ...s.bindToggle( 'redirect_attachments' ) }
				/>
			</Panel>
		</SettingsForm>
	);
}
