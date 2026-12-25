/** Crawling & feeds: robots.txt, page markup and external links, one view each ( `arg` ). */
import { __ } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Button, ErrorBox, Notice, TextArea } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Hint } from '../parts';
import { Switch } from '../yoast/blocks';
import { Panel, Switches } from '../yoast/panel';

function Robots() {
	const s = useSection( 'tools' );
	const status = useFetch( 'tools/status' );
	const url = status.data?.robots_url;
	return (
		<SettingsForm state={ s }>
			<Panel
				title={ __( 'robots.txt', 'scanvexa-seo' ) }
				description={ __(
					'Manage crawler access. Review rules before changing a live site.',
					'scanvexa-seo'
				) }
			>
				{ status.error && <ErrorBox message={ status.error } onRetry={ status.reload } /> }
				{ status.data?.robots_file_exists && (
					<Notice status="warning">
						{ __(
							'A physical robots.txt file exists in your site root. The web server serves it directly, so the rules below have no effect until you delete or rename that file.',
							'scanvexa-seo'
						) }
					</Notice>
				) }
				<Switch
					label={ __( 'Use custom rules', 'scanvexa-seo' ) }
					help={ __( 'When off, WordPress serves its default rules.', 'scanvexa-seo' ) }
					{ ...s.bindToggle( 'robots_txt_enabled' ) }
				/>
				<div className="scvx-tk-mono">
					<TextArea
						rows={ 7 }
						label={ __( 'Custom robots.txt rules', 'scanvexa-seo' ) }
						placeholder={
							'User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php'
						}
						help={ __(
							'Your XML sitemap link is added automatically when the sitemap is enabled.',
							'scanvexa-seo'
						) }
						spellCheck={ false }
						disabled={ ! s.values?.robots_txt_enabled }
						{ ...s.bind( 'robots_txt' ) }
					/>
				</div>
				{ url && (
					<div className="scvx-tk-actions">
						<Button href={ url } target="_blank" rel="noopener noreferrer">
							{ __( 'Open robots.txt', 'scanvexa-seo' ) }
							<span className="screen-reader-text">
								{ __( '(opens in a new tab)', 'scanvexa-seo' ) }
							</span>
						</Button>
						{ s.dirty && (
							<Hint>
								{ __( 'Save your changes before opening it.', 'scanvexa-seo' ) }
							</Hint>
						) }
					</div>
				) }
			</Panel>
		</SettingsForm>
	);
}

const MARKUP = [
	[
		'clean_generator',
		__( 'WordPress generator version', 'scanvexa-seo' ),
		__( 'Hides the WordPress version from the page source.', 'scanvexa-seo' ),
	],
	[
		'clean_wlw_rsd',
		__( 'RSD and WLW links', 'scanvexa-seo' ),
		__( 'Used by old desktop blogging tools.', 'scanvexa-seo' ),
	],
	[
		'clean_shortlink',
		__( 'Shortlink tags', 'scanvexa-seo' ),
		__( 'The ?p=123 link in the head and HTTP headers.', 'scanvexa-seo' ),
	],
	[
		'clean_feed_links',
		__( 'Feed discovery links', 'scanvexa-seo' ),
		__( 'Feeds keep working; browsers just are not told about them.', 'scanvexa-seo' ),
	],
	[
		'clean_rest_link',
		__( 'REST API links', 'scanvexa-seo' ),
		__( 'The API stays available; only the links are removed.', 'scanvexa-seo' ),
	],
	[
		'clean_oembed',
		__( 'oEmbed links', 'scanvexa-seo' ),
		__( 'Discovery links other sites use to embed your posts.', 'scanvexa-seo' ),
	],
	[
		'clean_pingback',
		__( 'Pingback links', 'scanvexa-seo' ),
		__( 'The X-Pingback header on every page.', 'scanvexa-seo' ),
	],
	[
		'clean_powered_by',
		__( 'Powered-by headers', 'scanvexa-seo' ),
		__( 'The X-Powered-By header, when your server sends it.', 'scanvexa-seo' ),
	],
];

function Markup() {
	const s = useSection( 'output' );
	return (
		<SettingsForm state={ s }>
			<Panel
				title={ __( 'Remove unwanted metadata', 'scanvexa-seo' ) }
				description={ __(
					'Turn a switch on to remove that item from your pages. Visitors see no difference.',
					'scanvexa-seo'
				) }
			>
				<Switches>
					{ MARKUP.map( ( [ key, label, help ] ) => (
						<Switch key={ key } label={ label } help={ help } { ...s.bindToggle( key ) } />
					) ) }
				</Switches>
			</Panel>
		</SettingsForm>
	);
}

function ExternalLinks() {
	const s = useSection( 'output' );
	return (
		<SettingsForm state={ s }>
			<Panel
				title={ __( 'External links', 'scanvexa-seo' ) }
				description={ __(
					'These rules apply to links in your post content.',
					'scanvexa-seo'
				) }
			>
				<Switches>
					<Switch
						label={ __( 'Add nofollow to external links', 'scanvexa-seo' ) }
						help={ __( 'Asks search engines not to count your links to other sites.', 'scanvexa-seo' ) }
						{ ...s.bindToggle( 'external_nofollow' ) }
					/>
					<Switch
						label={ __( 'Open external links in a new tab', 'scanvexa-seo' ) }
						help={ __( 'Keeps your page open when visitors follow a link to another site.', 'scanvexa-seo' ) }
						{ ...s.bindToggle( 'external_new_tab' ) }
					/>
				</Switches>
			</Panel>
		</SettingsForm>
	);
}

export default function Crawling( { arg } ) {
	const View = { markup: Markup, external: ExternalLinks }[ arg ] || Robots;
	return <View />;
}
