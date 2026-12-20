import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { PluginDocumentSettingPanel } from '@wordpress/editor';

import config from './config';

function Stat( { label, value, hint } ) {
	return (
		<div className="scvx-ins__stat">
			<strong>{ value }</strong>
			<span>{ label }</span>
			{ hint ? <em>{ hint }</em> : null }
		</div>
	);
}

export default function InsightsPanel() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );

	const editor = useSelect( ( select ) => {
		const ed = select( 'core/editor' );
		if ( ! ed || ! ed.getEditedPostContent ) {
			return { content: '', postId: 0 };
		}
		return { content: ed.getEditedPostContent() || '', postId: ed.getCurrentPostId() };
	}, [] );

	useEffect( () => {
		if ( ! editor.postId ) {
			return undefined;
		}
		let cancelled = false;
		const timer = setTimeout( () => {
			apiFetch( {
				path: '/scvx/v1/insights',
				method: 'POST',
				data: { post_id: editor.postId, content: editor.content },
			} )
				.then( ( json ) => {
					if ( cancelled ) {
						return;
					}
					if ( json && json.success ) {
						setError( '' );
						setData( json.data );
					} else {
						setError(
							( json && json.message ) ||
								__( 'Insights are unavailable right now.', 'scanvexa-seo' )
						);
					}
				} )
				.catch(
					( err ) =>
						! cancelled &&
						setError(
							( err && err.message ) ||
								__( 'Insights are unavailable right now.', 'scanvexa-seo' )
						)
				);
		}, 1200 );
		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
	}, [ editor.content, editor.postId ] );

	const features = config.features || {};
	const links = data ? data.links : null;

	return (
		<PluginDocumentSettingPanel
			name="scvx-insights"
			title={ __( 'Insights and links', 'scanvexa-seo' ) }
			className="scvx-ins-panel"
		>
			{ error && (
				<p className="scvx-rdy__error" role="alert">
					{ error }
				</p>
			) }
			{ ! data && ! error && (
				<div className="scvx-skel-lines" role="status">
					<span className="scvx-skel scvx-skel--line" />
					<span className="scvx-skel scvx-skel--line scvx-skel--short" />
					<span className="screen-reader-text">
						{ __( 'Analysing…', 'scanvexa-seo' ) }
					</span>
				</div>
			) }
			{ data && (
				<>
					<div className="scvx-ins__grid">
						<Stat
							label={ __( 'Words', 'scanvexa-seo' ) }
							value={ data.words.toLocaleString() }
						/>
						<Stat
							label={ __( 'Reading time', 'scanvexa-seo' ) }
							value={
								data.reading_minutes < 1
									? '–'
									: sprintf(
											/* translators: %d: minutes */ _n(
												'%d min',
												'%d min',
												data.reading_minutes,
												'scanvexa-seo'
											),
											data.reading_minutes
									  )
							}
						/>
						<Stat
							label={ __( 'Internal links', 'scanvexa-seo' ) }
							value={ links.internal }
						/>
						<Stat
							label={ __( 'External links', 'scanvexa-seo' ) }
							value={ links.external }
						/>
						{ links.incoming !== null && links.incoming !== undefined && (
							<Stat
								label={ __( 'Linked from', 'scanvexa-seo' ) }
								value={ links.incoming }
								hint={ __( 'other pages (approx.)', 'scanvexa-seo' ) }
							/>
						) }
					</div>
					{ links.no_text > 0 && (
						<p className="scvx-rdy__detail">
							{ sprintf(
								/* translators: %d: number of links */ _n(
									'%d link has no text. Add anchor text so people and search engines know where it leads.',
									'%d links have no text. Add anchor text so people and search engines know where they lead.',
									links.no_text,
									'scanvexa-seo'
								),
								links.no_text
							) }
						</p>
					) }
					{ links.internal === 0 && data.words > 150 && (
						<p className="scvx-rdy__detail">
							{ __(
								'This page links to nothing else on your site. Add links to related pages.',
								'scanvexa-seo'
							) }
						</p>
					) }

					{ features.insights !== false && (
						<div className="scvx-ins__block">
							<h4>{ __( 'Prominent words', 'scanvexa-seo' ) }</h4>
							{ data.prominent.length ? (
								<ul className="scvx-ins__words">
									{ data.prominent.map( ( w ) => (
										<li key={ w.word }>
											{ w.word } <span>{ w.count }</span>
										</li>
									) ) }
								</ul>
							) : (
								<p className="scvx-rdy__detail">
									{ __(
										'Write a little more and the words you use most will show up here. They should match what the page is about.',
										'scanvexa-seo'
									) }
								</p>
							) }
						</div>
					) }

					{ Array.isArray( data.inclusive ) && (
						<div className="scvx-ins__block">
							<h4>{ __( 'Inclusive language', 'scanvexa-seo' ) }</h4>
							{ data.inclusive.length === 0 ? (
								<p className="scvx-rdy__detail">
									{ __(
										'No wording found that may exclude people.',
										'scanvexa-seo'
									) }
								</p>
							) : (
								<ul className="scvx-ins__flags">
									{ data.inclusive.map( ( item ) => (
										<li key={ item.term }>
											<strong>{ item.term }</strong>
											{ item.count > 1 ? ` ×${ item.count }` : '' }
											<span>
												{ sprintf(
													/* translators: %s: suggested alternatives */ __(
														'Consider: %s',
														'scanvexa-seo'
													),
													item.suggestion
												) }
											</span>
											<em>{ item.context }</em>
										</li>
									) ) }
								</ul>
							) }
						</div>
					) }
				</>
			) }
		</PluginDocumentSettingPanel>
	);
}
