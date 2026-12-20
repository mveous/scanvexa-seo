/**
 * Site output tab: webmaster verification, head clean-up, feed text, images, external links.
 */
import { __ } from '@wordpress/i18n';

import { TextArea, TextField } from '../../../components/ui';
import { FieldGrid, SettingsCard, ToggleRow } from '../parts';
import { SettingsForm, useSection } from '../useSection';

const VERIFICATION = {
	verify_google: 'Google Search Console',
	verify_bing: 'Bing Webmaster Tools',
	verify_yandex: 'Yandex Webmaster',
	verify_pinterest: 'Pinterest',
	verify_baidu: 'Baidu',
};

export default function OutputTab() {
	const s = useSection( 'output' );

	const clean = {
		clean_generator: __( 'Remove the WordPress version (generator) tag', 'scanvexa-seo' ),
		clean_wlw_rsd: __( 'Remove Windows Live Writer and RSD links', 'scanvexa-seo' ),
		clean_shortlink: __( 'Remove the shortlink tag and header', 'scanvexa-seo' ),
		clean_feed_links: __( 'Remove RSS feed links from the head', 'scanvexa-seo' ),
		clean_rest_link: __( 'Remove the REST API link tag and header', 'scanvexa-seo' ),
		clean_oembed: __( 'Remove oEmbed discovery links', 'scanvexa-seo' ),
		clean_pingback: __( 'Remove the pingback HTTP header', 'scanvexa-seo' ),
		clean_powered_by: __( 'Remove the "powered by" HTTP header', 'scanvexa-seo' ),
	};

	return (
		<SettingsForm state={ s }>
			<SettingsCard
				icon="check"
				title={ __( 'Webmaster verification', 'scanvexa-seo' ) }
				description={ __(
					'Paste the verification code, or the whole meta tag the service gives you. It is output on the home page only.',
					'scanvexa-seo'
				) }
			>
				<FieldGrid>
					{ Object.entries( VERIFICATION ).map( ( [ key, label ] ) => (
						<TextField key={ key } label={ label } { ...s.bind( key ) } />
					) ) }
				</FieldGrid>
			</SettingsCard>

			<SettingsCard
				icon="code"
				title={ __( 'Clean up the page head', 'scanvexa-seo' ) }
				description={ __( 'Remove tags most sites never need.', 'scanvexa-seo' ) }
			>
				{ Object.entries( clean ).map( ( [ key, label ] ) => (
					<ToggleRow key={ key } label={ label } { ...s.bindToggle( key ) } />
				) ) }
			</SettingsCard>

			<SettingsCard
				icon="share"
				title={ __( 'Unwanted feeds', 'scanvexa-seo' ) }
				description={ __(
					'Feeds that most sites do not need only give crawlers more URLs to waste time on. Requests are redirected to the home page.',
					'scanvexa-seo'
				) }
			>
				<ToggleRow
					label={ __( 'Disable all feeds', 'scanvexa-seo' ) }
					help={ __(
						'Turns off every RSS and Atom feed. Only do this if nobody subscribes to your feeds.',
						'scanvexa-seo'
					) }
					{ ...s.bindToggle( 'disable_feeds' ) }
				/>
				{ ! s.values?.disable_feeds && (
					<ToggleRow
						label={ __( 'Disable comment feeds only', 'scanvexa-seo' ) }
						{ ...s.bindToggle( 'disable_comment_feeds' ) }
					/>
				) }
			</SettingsCard>

			<SettingsCard
				icon="file"
				title={ __( 'Images', 'scanvexa-seo' ) }
				description={ __( 'Accessibility and image SEO.', 'scanvexa-seo' ) }
			>
				<ToggleRow
					label={ __(
						'Add ALT text automatically to images that have none',
						'scanvexa-seo'
					) }
					{ ...s.bindToggle( 'auto_alt' ) }
				/>
				{ s.values?.auto_alt && (
					<TextField
						label={ __( 'ALT text pattern', 'scanvexa-seo' ) }
						help={ __(
							'Variables: %filename%, %title% (page title), %sitename%. Images with an empty alt="" in post content are left alone (they mark decorative images).',
							'scanvexa-seo'
						) }
						{ ...s.bind( 'alt_pattern' ) }
					/>
				) }
			</SettingsCard>

			<SettingsCard
				icon="external"
				title={ __( 'External links', 'scanvexa-seo' ) }
				description={ __(
					'How links to other sites behave in post content.',
					'scanvexa-seo'
				) }
			>
				<ToggleRow
					label={ __( 'Add rel="nofollow" to external links', 'scanvexa-seo' ) }
					{ ...s.bindToggle( 'external_nofollow' ) }
				/>
				<ToggleRow
					label={ __( 'Open external links in a new tab', 'scanvexa-seo' ) }
					help={ __( 'Adds rel="noopener" too.', 'scanvexa-seo' ) }
					{ ...s.bindToggle( 'external_new_tab' ) }
				/>
			</SettingsCard>

			<SettingsCard
				collapsible
				defaultOpen={ false }
				icon="share"
				title={ __( 'RSS feed text (advanced)', 'scanvexa-seo' ) }
				description={ __(
					'Text added before and after each post in your feeds. Variables: %title%, %sitename%, %author%, %postlink%, %bloglink%.',
					'scanvexa-seo'
				) }
			>
				<FieldGrid>
					<TextArea
						label={ __( 'Before each post', 'scanvexa-seo' ) }
						rows={ 3 }
						{ ...s.bind( 'rss_before' ) }
					/>
					<TextArea
						label={ __( 'After each post', 'scanvexa-seo' ) }
						rows={ 3 }
						{ ...s.bind( 'rss_after' ) }
					/>
				</FieldGrid>
			</SettingsCard>
		</SettingsForm>
	);
}
