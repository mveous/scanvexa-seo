/**
 * Social metadata and opt-in public endpoints.
 */
import { __ } from '@wordpress/i18n';

import { Advanced } from '../tabkit';
import { SettingsForm, useSection } from '../useSection';
import { Switch } from '../yoast/blocks';
import { Panel, Switches } from '../yoast/panel';

export default function FeaturesTab() {
	const f = useSection( 'features' );

	return (
		<SettingsForm state={ f }>
			<Panel
				title={ __( 'Social sharing', 'scanvexa-seo' ) }
				description={ __(
					'Set which metadata appears in link previews.',
					'scanvexa-seo'
				) }
			>
				<Switches>
					<Switch
						label={ __( 'Open Graph data', 'scanvexa-seo' ) }
						help={ __(
							'Adds image and text previews on social platforms.',
							'scanvexa-seo'
						) }
						{ ...f.bindToggle( 'open_graph' ) }
					/>
					<Switch
						label={ __( 'X card data', 'scanvexa-seo' ) }
						help={ __(
							'Adds a preview for links shared on X.',
							'scanvexa-seo'
						) }
						{ ...f.bindToggle( 'twitter_card' ) }
					/>
					<Switch
						label={ __( 'Slack sharing', 'scanvexa-seo' ) }
						help={ __(
							'Adds an author byline and reading time estimate to Slack link previews.',
							'scanvexa-seo'
						) }
						{ ...f.bindToggle( 'slack_sharing' ) }
					/>
				</Switches>
			</Panel>
			<Advanced
				title={ __( 'Developer endpoints', 'scanvexa-seo' ) }
				description={ __(
					'Let other apps and headless sites read the SEO data of your public pages.',
					'scanvexa-seo'
				) }
			>
				<Switches>
					<Switch
						label={ __( 'Schema aggregation endpoint', 'scanvexa-seo' ) }
						help={ __(
							'GET /wp-json/scvx/v1/schema-graph?url= returns the structured data of a public URL, so conversational interfaces can query your content.',
							'scanvexa-seo'
						) }
						{ ...f.bindToggle( 'schema_endpoint' ) }
					/>
					<Switch
						label={ __( 'REST API endpoint', 'scanvexa-seo' ) }
						help={ __(
							'GET /wp-json/scvx/v1/head?url= returns the SEO metadata of a public URL, handy for headless WordPress sites.',
							'scanvexa-seo'
						) }
						{ ...f.bindToggle( 'rest_endpoint' ) }
					/>
				</Switches>
			</Advanced>
		</SettingsForm>
	);
}
