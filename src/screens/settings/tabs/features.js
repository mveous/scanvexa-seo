/**
 * Feature switches, with the common controls shown first.
 */
import { __ } from '@wordpress/i18n';

import { Disclosure } from '../../../components/ui';
import { SettingsForm, useMulti } from '../useSection';
import { Switch } from '../yoast/blocks';
import { Panel, Switches } from '../yoast/panel';

export default function FeaturesTab() {
	const m = useMulti( [ 'features', 'sitemap', 'llms', 'tools' ] );
	const [ f, sitemap, llms, tools ] = m.states;

	return (
		<SettingsForm state={ m }>
			<Panel title={ __( 'Essential features', 'scanvexa-seo' ) }>
				<Switches>
					<Switch
						label={ __( 'SEO analysis', 'scanvexa-seo' ) }
						help={ __(
							'Suggestions to improve the findability of your text and make sure it meets best practices.',
							'scanvexa-seo'
						) }
						{ ...f.bindToggle( 'seo_analysis' ) }
					/>
					<Switch
						label={ __( 'Readability analysis', 'scanvexa-seo' ) }
						help={ __(
							'Checks sentence length, subheadings and paragraph clarity.',
							'scanvexa-seo'
						) }
						{ ...f.bindToggle( 'readability_analysis' ) }
					/>
					<Switch
						label={ __( 'XML sitemaps', 'scanvexa-seo' ) }
						help={ __(
							'Lists your essential pages so Google and Bing can find and crawl them.',
							'scanvexa-seo'
						) }
						{ ...sitemap.bindToggle( 'enabled' ) }
					/>
				</Switches>
			</Panel>

			<Disclosure title={ __( 'More feature controls', 'scanvexa-seo' ) }>
				<Panel title={ __( 'Writing tools', 'scanvexa-seo' ) }>
					<Switches>
						<Switch
							label={ __( 'Insights', 'scanvexa-seo' ) }
							help={ __(
								'Shows reading time and the words you use most, so you can check the text matches its topic.',
								'scanvexa-seo'
							) }
							{ ...f.bindToggle( 'insights' ) }
						/>
						<Switch
							label={ __( 'Link counter', 'scanvexa-seo' ) }
							help={ __(
								'Counts the links in each text and how many other pages link to it.',
								'scanvexa-seo'
							) }
							{ ...f.bindToggle( 'link_counter' ) }
						/>
						<Switch
							label={ __( 'Inclusive language analysis', 'scanvexa-seo' ) }
							help={ __(
								'Flags wording that may exclude people and suggests alternatives. English only. These are suggestions, not rules.',
								'scanvexa-seo'
							) }
							{ ...f.bindToggle( 'inclusive_language' ) }
						/>
					</Switches>
				</Panel>
				<Panel
					title={ __( 'AI discovery & technical SEO', 'scanvexa-seo' ) }
					description={ __(
						'Sitemaps, files for AI assistants, and endpoints for developers.',
						'scanvexa-seo'
					) }
				>
					<Switches>
						<Switch
							label={ __( 'Cornerstone content', 'scanvexa-seo' ) }
							help={ __(
								'Lets authors mark their most important articles in the editor.',
								'scanvexa-seo'
							) }
							{ ...f.bindToggle( 'cornerstone' ) }
						/>
						<Switch
							label={ __( 'llms.txt', 'scanvexa-seo' ) }
							help={ __(
								'Publishes a file that points AI assistants to your most relevant pages.',
								'scanvexa-seo'
							) }
							{ ...llms.bindToggle( 'enabled' ) }
						/>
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
						{ window.scvxApp?.premium && (
							<Switch
								label="IndexNow"
								help={ __(
									'Pings search engines like Bing and Yandex whenever you publish, update or delete a post.',
									'scanvexa-seo'
								) }
								{ ...tools.bindToggle( 'indexnow_enabled' ) }
							/>
						) }
					</Switches>
				</Panel>

				<Panel
					title={ __( 'Social sharing & admin tools', 'scanvexa-seo' ) }
					description={ __(
						'Link previews on social networks and the WordPress toolbar.',
						'scanvexa-seo'
					) }
				>
					<Switches>
						<Switch
							label={ __( 'Open Graph data', 'scanvexa-seo' ) }
							help={ __(
								'Shows a preview with an image and excerpt when a link to your site is shared on Facebook, LinkedIn and others.',
								'scanvexa-seo'
							) }
							{ ...f.bindToggle( 'open_graph' ) }
						/>
						<Switch
							label={ __( 'X card data', 'scanvexa-seo' ) }
							help={ __(
								'Shows a preview with an image and excerpt when a link to your site is shared on X.',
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
						<Switch
							label={ __( 'Admin bar menu', 'scanvexa-seo' ) }
							help={ __(
								'Shows your SEO score in the top WordPress admin bar, with quick access to page tools.',
								'scanvexa-seo'
							) }
							{ ...f.bindToggle( 'admin_bar' ) }
						/>
					</Switches>
				</Panel>
			</Disclosure>
		</SettingsForm>
	);
}
