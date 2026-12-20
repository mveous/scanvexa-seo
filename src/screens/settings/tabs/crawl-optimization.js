/** Crawl optimization: crawler rules, metadata cleanup, feeds, and external links. */
import { __, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Badge, ErrorBox, Notice, TextArea } from '../../../components/ui';
import { SettingsForm, useMulti } from '../useSection';
import { Switch } from '../yoast/blocks';
import { Panel } from '../yoast/panel';

/** "3 of 8 on" badge, counted from the saved/edited values. */
function Count( { values, keys } ) {
	const on = keys.filter( ( k ) => !! values[ k ] ).length;
	return (
		<Badge tone={ on ? 'ok' : 'off' }>
			{ sprintf(
				/* translators: 1: switches turned on, 2: switches in the group */ __(
					'%1$d of %2$d on',
					'scanvexa-seo'
				),
				on,
				keys.length
			) }
		</Badge>
	);
}

function Tiles( { s, items } ) {
	return (
		<div className="scvx-gp-switchgrid">
			{ items.map( ( [ key, label, help ] ) => (
				<Switch key={ key } label={ label } help={ help } { ...s.bindToggle( key ) } />
			) ) }
		</div>
	);
}

export default function CrawlOptimization() {
	const form = useMulti( [ 'output', 'tools' ] );
	const [ s, tools ] = form.states;
	const status = useFetch( 'tools/status' );
	const v = s.values || {};
	const meta = [
		[
			'clean_shortlink',
			__( 'Remove shortlinks', 'scanvexa-seo' ),
			__( 'The ?p=123 link in the head and HTTP headers.', 'scanvexa-seo' ),
		],
		[
			'clean_rest_link',
			__( 'Remove REST API links', 'scanvexa-seo' ),
			__( 'The API stays available; only the links are removed.', 'scanvexa-seo' ),
		],
		[
			'clean_wlw_rsd',
			__( 'Remove RSD / WLW links', 'scanvexa-seo' ),
			__( 'Used by old desktop blogging tools.', 'scanvexa-seo' ),
		],
		[
			'clean_oembed',
			__( 'Remove oEmbed links', 'scanvexa-seo' ),
			__( 'Discovery links other sites use to embed your posts.', 'scanvexa-seo' ),
		],
		[
			'clean_generator',
			__( 'Remove generator tag', 'scanvexa-seo' ),
			__( 'Hides the WordPress version from the page source.', 'scanvexa-seo' ),
		],
		[
			'clean_feed_links',
			__( 'Remove feed links from the head', 'scanvexa-seo' ),
			__( 'Feeds keep working; browsers just are not told about them.', 'scanvexa-seo' ),
		],
		[
			'clean_pingback',
			__( 'Remove pingback HTTP header', 'scanvexa-seo' ),
			__( 'The X-Pingback header on every page.', 'scanvexa-seo' ),
		],
		[
			'clean_powered_by',
			__( 'Remove powered by HTTP header', 'scanvexa-seo' ),
			__( 'The X-Powered-By header, when your server sends it.', 'scanvexa-seo' ),
		],
	];
	const feeds = [
		[
			'disable_feed_global',
			__( 'Global post feed', 'scanvexa-seo' ),
			__( 'The main feed of your latest posts.', 'scanvexa-seo' ),
		],
		[
			'disable_comment_feeds',
			__( 'Global comment feed', 'scanvexa-seo' ),
			__( 'Also covers the comment feed of each post.', 'scanvexa-seo' ),
		],
		[ 'disable_feed_author', __( 'Post authors feeds', 'scanvexa-seo' ) ],
		[ 'disable_feed_post_types', __( 'Post type feeds', 'scanvexa-seo' ) ],
		[ 'disable_feed_categories', __( 'Category feeds', 'scanvexa-seo' ) ],
		[ 'disable_feed_tags', __( 'Tag feeds', 'scanvexa-seo' ) ],
		[ 'disable_feed_custom_tax', __( 'Custom taxonomy feeds', 'scanvexa-seo' ) ],
		[ 'disable_feed_search', __( 'Search results feeds', 'scanvexa-seo' ) ],
	];

	return (
		<SettingsForm state={ form }>
			<Panel
				lead
				title={ __( 'Remove unwanted metadata', 'scanvexa-seo' ) }
				description={ __(
					'WordPress adds links and tags to every page that most sites never use. Removing them reduces what crawlers have to read; visitors see no difference.',
					'scanvexa-seo'
				) }
				actions={ <Count values={ v } keys={ meta.map( ( m ) => m[ 0 ] ) } /> }
			>
				<Tiles s={ s } items={ meta } />
			</Panel>

			<Panel
				title={ __( 'robots.txt editor', 'scanvexa-seo' ) }
				description={ __(
					'Tell crawlers what they may visit. Leave this off to keep the WordPress default.',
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
				<div className="scvx-gp-switches">
					<Switch
						label={ __(
							'Use the rules below instead of the WordPress default',
							'scanvexa-seo'
						) }
						{ ...tools.bindToggle( 'robots_txt_enabled' ) }
					/>
				</div>
				{ tools.values?.robots_txt_enabled && (
					<div className="scvx-tk-mono">
						<TextArea
							rows={ 9 }
							label={ __( 'robots.txt rules', 'scanvexa-seo' ) }
							placeholder={
								'User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php'
							}
							help={ __(
								'Your XML sitemap link is added automatically when the sitemap is enabled.',
								'scanvexa-seo'
							) }
							spellCheck={ false }
							{ ...tools.bind( 'robots_txt' ) }
						/>
					</div>
				) }
			</Panel>

			<Panel
				title={ __( 'Disable unwanted content formats', 'scanvexa-seo' ) }
				description={ __(
					'Feeds give crawlers more URLs to spend time on. Switched-off feeds redirect to the home page.',
					'scanvexa-seo'
				) }
				actions={
					! v.disable_feeds && (
						<Count values={ v } keys={ feeds.map( ( m ) => m[ 0 ] ) } />
					)
				}
			>
				<div className="scvx-gp-switches">
					<Switch
						label={ __( 'Remove all feeds', 'scanvexa-seo' ) }
						help={ __(
							'Turns off every RSS and Atom feed. Only do this if nobody subscribes to your feeds.',
							'scanvexa-seo'
						) }
						{ ...s.bindToggle( 'disable_feeds' ) }
					/>
				</div>
				{ ! v.disable_feeds && <Tiles s={ s } items={ feeds } /> }
			</Panel>

			<Panel
				title={ __( 'External links', 'scanvexa-seo' ) }
				description={ __(
					'How links to other sites behave in post content.',
					'scanvexa-seo'
				) }
			>
				<Tiles
					s={ s }
					items={ [
						[
							'external_nofollow',
							__( 'Add rel="nofollow" to external links', 'scanvexa-seo' ),
						],
						[
							'external_new_tab',
							__( 'Open external links in a new tab', 'scanvexa-seo' ),
						],
					] }
				/>
			</Panel>
		</SettingsForm>
	);
}
