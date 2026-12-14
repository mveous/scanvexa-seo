/**
 * Site features: one page to switch plugin features on or off, grouped like
 * Yoast's "Site features". Every switch is read by real code in the plugin.
 */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useMulti } from '../useSection';
import { Block, Switch } from '../yoast/blocks';

export default function FeaturesTab() {
	const m = useMulti( [ 'features', 'sitemap', 'llms', 'tools' ] );
	const [ f, sitemap, llms, tools ] = m.states;

	return (
		<SettingsForm state={ m }>
			<Block title={ __( 'AI tools', 'scanvexa-seo' ) } description={ __( 'Help AI assistants understand your site.', 'scanvexa-seo' ) }>
				<Switch label="llms.txt" help={ __( 'Generate a file that points to your most relevant content, designed to help AI assistants understand your website better.', 'scanvexa-seo' ) } { ...llms.bindToggle( 'enabled' ) } />
				<Switch label={ __( 'Schema aggregation endpoint', 'scanvexa-seo' ) } help={ __( 'GET /wp-json/scvx/v1/schema-graph?url= returns the structured data of a public URL, so conversational interfaces can query your content.', 'scanvexa-seo' ) } { ...f.bindToggle( 'schema_endpoint' ) } />
			</Block>

			<Block title={ __( 'Content optimization', 'scanvexa-seo' ) } description={ __( 'What the editor sidebar shows while you write.', 'scanvexa-seo' ) }>
				<Switch label={ __( 'SEO analysis', 'scanvexa-seo' ) } help={ __( 'Suggestions to improve the findability of your text and make sure it meets best practices.', 'scanvexa-seo' ) } { ...f.bindToggle( 'seo_analysis' ) } />
				<Switch label={ __( 'Readability analysis', 'scanvexa-seo' ) } help={ __( 'Suggestions to improve the structure and style of your text.', 'scanvexa-seo' ) } { ...f.bindToggle( 'readability_analysis' ) } />
				<Switch label={ __( 'Insights', 'scanvexa-seo' ) } help={ __( 'Shows reading time and the words you use most, so you can check the text matches its topic.', 'scanvexa-seo' ) } { ...f.bindToggle( 'insights' ) } />
				<Switch label={ __( 'Link counter', 'scanvexa-seo' ) } help={ __( 'Counts the links in each text and how many other pages link to it.', 'scanvexa-seo' ) } { ...f.bindToggle( 'link_counter' ) } />
				<Switch label={ __( 'Inclusive language analysis', 'scanvexa-seo' ) } help={ __( 'Flags wording that may exclude people and suggests alternatives. English only. These are suggestions, not rules.', 'scanvexa-seo' ) } { ...f.bindToggle( 'inclusive_language' ) } />
			</Block>

			<Block title={ __( 'Site structure', 'scanvexa-seo' ) }>
				<Switch label={ __( 'Cornerstone content', 'scanvexa-seo' ) } help={ __( 'Mark your most important articles in the editor.', 'scanvexa-seo' ) } { ...f.bindToggle( 'cornerstone' ) } />
			</Block>

			<Block title={ __( 'Technical SEO', 'scanvexa-seo' ) }>
				<Switch label={ __( 'XML sitemaps', 'scanvexa-seo' ) } help={ __( 'A sitemap lists a website\'s essential pages so search engines can find and crawl them.', 'scanvexa-seo' ) } { ...sitemap.bindToggle( 'enabled' ) } />
				<Switch label={ __( 'REST API endpoint', 'scanvexa-seo' ) } help={ __( 'GET /wp-json/scvx/v1/head?url= returns the SEO metadata of a public URL, handy for headless WordPress sites.', 'scanvexa-seo' ) } { ...f.bindToggle( 'rest_endpoint' ) } />
				{ window.scvxApp?.premium && <Switch label="IndexNow" help={ __( 'Automatically ping search engines like Bing and Yandex whenever you publish, update or delete a post.', 'scanvexa-seo' ) } { ...tools.bindToggle( 'indexnow_enabled' ) } /> }
			</Block>

			<Block title={ __( 'Social sharing', 'scanvexa-seo' ) }>
				<Switch label={ __( 'Open Graph data', 'scanvexa-seo' ) } help={ __( 'Allows Facebook and other social media to display a preview with images and a text excerpt when a link to your site is shared.', 'scanvexa-seo' ) } { ...f.bindToggle( 'open_graph' ) } />
				<Switch label={ __( 'X card data', 'scanvexa-seo' ) } help={ __( 'Allows X to display a preview with images and a text excerpt when a link to your site is shared.', 'scanvexa-seo' ) } { ...f.bindToggle( 'twitter_card' ) } />
				<Switch label={ __( 'Slack sharing', 'scanvexa-seo' ) } help={ __( 'Adds an author byline and reading time estimate to the snippet shown when shared on Slack.', 'scanvexa-seo' ) } { ...f.bindToggle( 'slack_sharing' ) } />
			</Block>

			<Block title={ __( 'Tools', 'scanvexa-seo' ) }>
				<Switch label={ __( 'Admin bar menu', 'scanvexa-seo' ) } help={ __( 'The SEO score icon in the top admin bar gives quick access to your site score and page tools.', 'scanvexa-seo' ) } { ...f.bindToggle( 'admin_bar' ) } />
			</Block>
		</SettingsForm>
	);
}
