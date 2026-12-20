/** RSS: text added before and after each post in the feeds. */
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Hint, useUid } from '../parts';
import { Panel } from '../yoast/panel';

// The variables SiteOutput::filter_feed_content() fills in.
const VARS = () => [
	[ 'title', __( 'Title of the post', 'scanvexa-seo' ) ],
	[ 'sitename', __( 'Site title', 'scanvexa-seo' ) ],
	[ 'author', __( 'Author display name', 'scanvexa-seo' ) ],
	[ 'postlink', __( 'Link to the post, with its title as the text', 'scanvexa-seo' ) ],
	[ 'bloglink', __( 'Link to your site, with the site title as the text', 'scanvexa-seo' ) ],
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
				lead
				title={ __( 'RSS feed', 'scanvexa-seo' ) }
				description={ __(
					'Add a line of text before or after each post in your feeds, for example a link back to the original post so copies on other sites point to you. Leave both empty to change nothing.',
					'scanvexa-seo'
				) }
			>
				<div className="scvx-gp-tpl">
					<Field
						label={ __(
							'Content to put before each post in the feed',
							'scanvexa-seo'
						) }
						help={ __(
							'Shown above the post content. Basic HTML is allowed.',
							'scanvexa-seo'
						) }
						value={ s.values?.rss_before || '' }
						onChange={ ( x ) => s.setValue( 'rss_before', x ) }
						active={ active }
					/>
					<Field
						label={ __( 'Content to put after each post in the feed', 'scanvexa-seo' ) }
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
										<span aria-hidden="true">+ </span>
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
		</SettingsForm>
	);
}
