/** RSS: text added before and after each post in the feeds, and feed switches. */
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Hint, useUid } from '../parts';
import { Advanced } from '../tabkit';
import { Switch } from '../yoast/blocks';
import { Panel, Switches } from '../yoast/panel';

// The variables SiteOutput::filter_feed_content() fills in.
const VARS = () => [
	[ 'title', __( 'Title of the post', 'scanvexa-seo' ) ],
	[ 'sitename', __( 'Site title', 'scanvexa-seo' ) ],
	[ 'author', __( 'Author display name', 'scanvexa-seo' ) ],
	[ 'postlink', __( 'Link to the post, with its title as the text', 'scanvexa-seo' ) ],
	[ 'bloglink', __( 'Link to your site, with the site title as the text', 'scanvexa-seo' ) ],
];

const FEEDS = [
	[
		'disable_comment_feeds',
		__( 'Disable comment feeds', 'scanvexa-seo' ),
		__( 'Feeds of new comments, for the whole site and for each post.', 'scanvexa-seo' ),
	],
	[
		'disable_feed_global',
		__( 'Disable the site-wide post feed', 'scanvexa-seo' ),
		__( 'The main feed of your latest posts, usually at /feed/.', 'scanvexa-seo' ),
	],
	[
		'disable_feed_author',
		__( 'Disable author feeds', 'scanvexa-seo' ),
		__( 'A feed of the latest posts by each author.', 'scanvexa-seo' ),
	],
	[
		'disable_feed_post_types',
		__( 'Disable post type feeds', 'scanvexa-seo' ),
		__( 'A feed of the latest items in each custom content type, such as products.', 'scanvexa-seo' ),
	],
	[
		'disable_feed_categories',
		__( 'Disable category feeds', 'scanvexa-seo' ),
		__( 'A feed of the latest posts in each category.', 'scanvexa-seo' ),
	],
	[
		'disable_feed_tags',
		__( 'Disable tag feeds', 'scanvexa-seo' ),
		__( 'A feed of the latest posts with each tag.', 'scanvexa-seo' ),
	],
	[
		'disable_feed_custom_tax',
		__( 'Disable custom taxonomy feeds', 'scanvexa-seo' ),
		__( 'Feeds for other groups, such as product categories.', 'scanvexa-seo' ),
	],
	[
		'disable_feed_search',
		__( 'Disable search feeds', 'scanvexa-seo' ),
		__( 'A feed of the results for each search on your site.', 'scanvexa-seo' ),
	],
];

function Field( { label, help, value, onChange, active } ) {
	const id = useUid( 'scvx-gp-rss' );
	const ref = useRef( null );
	return (
		<div className="scvx-st-field scvx-st-field--wide">
			<label className="scvx-st-field__label" htmlFor={ id }>
				{ label }
			</label>
			<textarea
				ref={ ref }
				id={ id }
				className="scvx-st-input"
				rows={ 3 }
				value={ value }
				aria-describedby={ `${ id }-h` }
				onFocus={ () => {
					active.current = { el: ref.current, onChange };
				} }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			<span className="scvx-gp__desc" id={ `${ id }-h` }>
				{ help }
			</span>
		</div>
	);
}

export default function Rss() {
	const s = useSection( 'output' );
	const active = useRef( null );
	const [ noTarget, setNoTarget ] = useState( false );

	const insert = ( name ) => {
		const target = active.current;
		if ( ! target?.el?.isConnected ) {
			setNoTarget( true );
			return;
		}
		setNoTarget( false );
		const { el } = target;
		const token = `%${ name }%`;
		const start = el.selectionStart ?? el.value.length;
		const end = el.selectionEnd ?? start;
		target.onChange( el.value.slice( 0, start ) + token + el.value.slice( end ) );
		window.requestAnimationFrame( () => {
			el.focus();
			el.setSelectionRange( start + token.length, start + token.length );
		} );
	};

	return (
		<SettingsForm state={ s }>
			<Panel
				title={ __( 'Feed content', 'scanvexa-seo' ) }
				description={ __(
					'Add text before or after each post in an RSS feed, such as a link back to the original.',
					'scanvexa-seo'
				) }
			>
				<div className="scvx-gp-tpl">
					<Field
						label={ __( 'Before each post', 'scanvexa-seo' ) }
						help={ __(
							'Shown above the post content. Basic HTML is allowed.',
							'scanvexa-seo'
						) }
						value={ s.values?.rss_before || '' }
						onChange={ ( x ) => s.setValue( 'rss_before', x ) }
						active={ active }
					/>
					<Field
						label={ __( 'After each post', 'scanvexa-seo' ) }
						help={ __(
							'Shown below the post content. Basic HTML is allowed.',
							'scanvexa-seo'
						) }
						value={ s.values?.rss_after || '' }
						onChange={ ( x ) => s.setValue( 'rss_after', x ) }
						active={ active }
					/>
					<div className="scvx-gp-vars">
						<span className="scvx-gp-vars__label">
							{ __( 'Insert a variable', 'scanvexa-seo' ) }
						</span>
						<ul
							className="scvx-gp-vars__list"
							aria-label={ __( 'Feed variables', 'scanvexa-seo' ) }
						>
							{ VARS().map( ( [ name, description ] ) => (
								<li key={ name }>
									<button
										type="button"
										className="scvx-gp-chip"
										title={ description }
										aria-label={ sprintf(
											/* translators: 1: variable such as %title%, 2: what it inserts */ __(
												'Insert %1$s: %2$s',
												'scanvexa-seo'
											),
											`%${ name }%`,
											description
										) }
										onMouseDown={ ( event ) => event.preventDefault() }
										onClick={ () => insert( name ) }
									>
										{ `%${ name }%` }
									</button>
								</li>
							) ) }
						</ul>
						{ noTarget && (
							<Hint tone="warn">
								{ __( 'Click into one of the two fields first.', 'scanvexa-seo' ) }
							</Hint>
						) }
					</div>
				</div>
			</Panel>
			<Advanced
				title={ __( 'Disable feeds', 'scanvexa-seo' ) }
				description={ __( 'Turn off the feeds your site does not need.', 'scanvexa-seo' ) }
			>
				<Switches>
					<Switch
						label={ __( 'Disable all RSS and Atom feeds', 'scanvexa-seo' ) }
						help={ __(
							'Turn this on only if you do not use feeds. Disabled feeds redirect to the home page.',
							'scanvexa-seo'
						) }
						{ ...s.bindToggle( 'disable_feeds' ) }
					/>
					{ ! s.values?.disable_feeds &&
						FEEDS.map( ( [ key, label, help ] ) => (
							<Switch key={ key } label={ label } help={ help } { ...s.bindToggle( key ) } />
						) ) }
				</Switches>
			</Advanced>
		</SettingsForm>
	);
}
