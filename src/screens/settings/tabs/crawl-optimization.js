/** Crawl optimization: remove unwanted metadata, feeds, plus image and link handling. */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Block, Switch } from '../yoast/blocks';

export default function CrawlOptimization() {
	const s = useSection( 'output' );
	const meta = {
		clean_shortlink: __( 'Remove shortlinks', 'scanvexa-seo' ),
		clean_rest_link: __( 'Remove REST API links', 'scanvexa-seo' ),
		clean_wlw_rsd: __( 'Remove RSD / WLW links', 'scanvexa-seo' ),
		clean_oembed: __( 'Remove oEmbed links', 'scanvexa-seo' ),
		clean_generator: __( 'Remove generator tag', 'scanvexa-seo' ),
		clean_feed_links: __( 'Remove feed links from the head', 'scanvexa-seo' ),
		clean_pingback: __( 'Pingback HTTP header', 'scanvexa-seo' ),
		clean_powered_by: __( 'Remove powered by HTTP header', 'scanvexa-seo' ),
	};
	return (
		<SettingsForm state={ s }>
			<Block title={ __( 'Remove unwanted metadata', 'scanvexa-seo' ) } description={ __( 'WordPress adds a lot of links and tags to your site that most sites never use. Removing them reduces what crawlers have to read.', 'scanvexa-seo' ) }>
				{ Object.entries( meta ).map( ( [ key, label ] ) => <Switch key={ key } label={ label } { ...s.bindToggle( key ) } /> ) }
			</Block>
			<Block title={ __( 'Disable unwanted content formats', 'scanvexa-seo' ) } description={ __( 'Feeds give crawlers more URLs to spend time on. Requests are redirected to the home page.', 'scanvexa-seo' ) }>
				<Switch label={ __( 'Remove all feeds', 'scanvexa-seo' ) } help={ __( 'Turns off every RSS and Atom feed. Only do this if nobody subscribes to your feeds.', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_feeds' ) } />
				{ ! s.values?.disable_feeds && (
					<>
						<Switch label={ __( 'Global post feed', 'scanvexa-seo' ) } help={ __( 'The main feed of your latest posts.', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_feed_global' ) } />
						<Switch label={ __( 'Global comment feed', 'scanvexa-seo' ) } help={ __( 'Also covers the comment feed of each post.', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_comment_feeds' ) } />
						<Switch label={ __( 'Post authors feeds', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_feed_author' ) } />
						<Switch label={ __( 'Post type feeds', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_feed_post_types' ) } />
						<Switch label={ __( 'Category feeds', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_feed_categories' ) } />
						<Switch label={ __( 'Tag feeds', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_feed_tags' ) } />
						<Switch label={ __( 'Custom taxonomy feeds', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_feed_custom_tax' ) } />
						<Switch label={ __( 'Search results feeds', 'scanvexa-seo' ) } { ...s.bindToggle( 'disable_feed_search' ) } />
					</>
				) }
			</Block>
			<Block title={ __( 'Images', 'scanvexa-seo' ) } description={ __( 'Accessibility and image SEO.', 'scanvexa-seo' ) }>
				<Switch label={ __( 'Add ALT text automatically to images that have none', 'scanvexa-seo' ) } { ...s.bindToggle( 'auto_alt' ) } />
				{ s.values?.auto_alt && <TextField label={ __( 'ALT text pattern', 'scanvexa-seo' ) } help={ __( 'Variables: %filename%, %title%, %sitename%.', 'scanvexa-seo' ) } { ...s.bind( 'alt_pattern' ) } /> }
			</Block>
			<Block title={ __( 'External links', 'scanvexa-seo' ) } description={ __( 'How links to other sites behave in post content.', 'scanvexa-seo' ) }>
				<Switch label={ __( 'Add rel="nofollow" to external links', 'scanvexa-seo' ) } { ...s.bindToggle( 'external_nofollow' ) } />
				<Switch label={ __( 'Open external links in a new tab', 'scanvexa-seo' ) } { ...s.bindToggle( 'external_new_tab' ) } />
			</Block>
		</SettingsForm>
	);
}
