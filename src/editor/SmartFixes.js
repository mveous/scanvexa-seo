import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { select, dispatch } from '@wordpress/data';
import { Button, Spinner, Notice } from '@wordpress/components';
import { SparkleIcon, CheckIcon, AlertIcon, ChevronIcon, RetryIcon } from './icons';
import { escapeHtml, replaceInHtml, narrowFix } from './htmlEdit';

/**
 * Apply a replacement to the first block whose rich text contains `find`.
 *
 * @param {string}   find            Text to find.
 * @param {Function} makeReplacement Receives matched text, returns HTML.
 * @param {boolean}  skipLinks       Skip existing links.
 */
function applyToBlocks( find, makeReplacement, skipLinks ) {
	const blockDispatch = dispatch( 'core/block-editor' );
	let done = false;

	function walk( blocks ) {
		for ( let i = 0; i < blocks.length && ! done; i++ ) {
			const block = blocks[ i ];
			const content = block.attributes && block.attributes.content;

			if (
				content !== undefined &&
				content !== null &&
				String( content ) !== ''
			) {
				const updated = replaceInHtml(
					String( content ),
					find,
					makeReplacement,
					skipLinks
				);
				if ( updated !== null ) {
					blockDispatch.updateBlockAttributes( block.clientId, {
						content: updated,
					} );
					done = true;
					return;
				}
			}
			if ( block.innerBlocks && block.innerBlocks.length ) {
				walk( block.innerBlocks );
			}
		}
	}

	walk( select( 'core/block-editor' ).getBlocks() );

	return done;
}

function editedContent() {
	const editor = select( 'core/editor' );
	return editor.getEditedPostContent ? editor.getEditedPostContent() : '';
}

function SuggestionRow( { onApply, children } ) {
	const [ state, setState ] = useState( 'idle' ); // idle | applied | failed

	return (
		<li className={ 'scvx-fix-item is-' + state }>
			<div className="scvx-fix-item__text">{ children }</div>
			{ state === 'applied' && (
				<span className="scvx-fix-item__done" role="status">
					<CheckIcon size={ 14 } />
					{ __( 'Applied', 'scanvexa-seo' ) }
				</span>
			) }
			{ state === 'failed' && (
				<span className="scvx-fix-item__failed" role="alert">
					<AlertIcon size={ 14 } />
					<span>
						{ __(
							'Could not apply automatically. This text may sit inside a block that cannot be edited here; change it by hand.',
							'scanvexa-seo'
						) }
					</span>
				</span>
			) }
			{ state === 'idle' && (
				<Button
					variant="primary"
					size="small"
					className="scvx-fix-item__apply"
					onClick={ () => setState( onApply() ? 'applied' : 'failed' ) }
				>
					{ __( 'Apply', 'scanvexa-seo' ) }
				</Button>
			) }
		</li>
	);
}

function FixSection( {
	feature,
	postId,
	title,
	help,
	button,
	emptyText,
	renderItem,
} ) {
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ items, setItems ] = useState( null );

	function run() {
		setLoading( true );
		setError( '' );
		setItems( null );

		apiFetch( {
			path: '/scvx/v1/ai/generate',
			method: 'POST',
			data: { feature, post_id: postId, content: editedContent() },
		} )
			.then( ( response ) => {
				setLoading( false );
				const result = response.data.result;
				setItems( Array.isArray( result ) ? result : [ result ] );
			} )
			.catch( ( err ) => {
				setLoading( false );
				setError(
					( err && err.message ) ||
						__( 'AI generation failed.', 'scanvexa-seo' )
				);
			} );
	}

	const [ open, setOpen ] = useState( true );
	const bodyId = 'scvx-fix-' + feature;

	return (
		<section className="scvx-fix-section">
			<button
				type="button"
				className="scvx-fix-section__head"
				aria-expanded={ open }
				aria-controls={ bodyId }
				onClick={ () => setOpen( ! open ) }
			>
				<span className="scvx-fix-section__title">{ title }</span>
				{ items && items.length > 0 && (
					<span className="scvx-fix-section__count">{ items.length }</span>
				) }
				<ChevronIcon size={ 16 } />
			</button>
			{ open && (
				<div className="scvx-fix-section__body" id={ bodyId }>
					<p className="scvx-fix-section__help">{ help }</p>
					<Button
						variant="secondary"
						size="small"
						className="scvx-fix-section__run"
						onClick={ run }
						disabled={ loading }
						aria-busy={ loading ? 'true' : 'false' }
					>
						{ loading ? (
							<>
								<Spinner />
								{ __( 'Working…', 'scanvexa-seo' ) }
							</>
						) : (
							<>
								{ items ? <RetryIcon size={ 14 } /> : <SparkleIcon size={ 14 } /> }
								{ button }
							</>
						) }
					</Button>
					{ loading && (
						<div className="scvx-skel-lines" aria-hidden="true">
							<span className="scvx-skel scvx-skel--line" />
							<span className="scvx-skel scvx-skel--line scvx-skel--short" />
						</div>
					) }
					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ error }
						</Notice>
					) }
					{ items && items.length === 0 && (
						<p className="scvx-fix-section__empty">
							<CheckIcon size={ 14 } />
							{ emptyText }
						</p>
					) }
					{ items && items.length > 0 && (
						<ul className="scvx-fix-list">
							{ items.map( ( item, index ) => renderItem( item, index ) ) }
						</ul>
					) }
				</div>
			) }
		</section>
	);
}

/**
 * Smart fixes: excerpt, spelling/grammar and internal links. Every suggestion
 * is shown first; nothing changes until "Apply".
 *
 * @param {Object} props
 * @param {number} props.postId Current post id.
 */
export default function SmartFixes( { postId } ) {
	return (
		<div className="scvx-fixes">
			<p className="scvx-fixes__intro">
				{ __(
					'Your page text is sent to your AI provider only when you click a button below. You review every change before it is applied.',
					'scanvexa-seo'
				) }
			</p>

			<FixSection
				feature="excerpt"
				postId={ postId }
				title={ __( 'Excerpt', 'scanvexa-seo' ) }
				help={ __( 'Write a short summary of this page.', 'scanvexa-seo' ) }
				button={ __( 'Suggest excerpt', 'scanvexa-seo' ) }
				emptyText={ __( 'No excerpt was suggested.', 'scanvexa-seo' ) }
				renderItem={ ( text, index ) => (
					<SuggestionRow
						key={ index }
						onApply={ () => {
							dispatch( 'core/editor' ).editPost( { excerpt: text } );
							return true;
						} }
					>
						<span className="scvx-fix-item__quote">{ text }</span>
						<small className="scvx-fix-item__meta">
							{ text.length + ' ' + __( 'characters', 'scanvexa-seo' ) }
						</small>
					</SuggestionRow>
				) }
			/>

			<FixSection
				feature="grammar"
				postId={ postId }
				title={ __( 'Spelling and grammar', 'scanvexa-seo' ) }
				help={ __(
					'Finds clear typos and grammar mistakes in roughly the first 4,000 characters.',
					'scanvexa-seo'
				) }
				button={ __( 'Check text', 'scanvexa-seo' ) }
				emptyText={ __( 'No mistakes found.', 'scanvexa-seo' ) }
				renderItem={ ( fix, index ) => (
					<SuggestionRow
						key={ index }
						onApply={ () => {
							if (
								applyToBlocks(
									fix.find,
									() => escapeHtml( fix.replace ),
									false
								)
							) {
								return true;
							}
							// The phrase may span inline formatting (bold, links). Retry with only the changed words.
							const narrow = narrowFix( fix.find, fix.replace );
							return (
								!! narrow &&
								applyToBlocks(
									narrow.find,
									() => escapeHtml( narrow.replace ),
									false
								)
							);
						} }
					>
						<span className="scvx-diff">
							<span className="scvx-diff__row">
								<span className="scvx-diff__tag">
									{ __( 'Before', 'scanvexa-seo' ) }
								</span>
								<del>{ fix.find }</del>
							</span>
							<span className="scvx-diff__row">
								<span className="scvx-diff__tag">
									{ __( 'After', 'scanvexa-seo' ) }
								</span>
								<ins>{ fix.replace }</ins>
							</span>
						</span>
					</SuggestionRow>
				) }
			/>

			<FixSection
				feature="internal_links"
				postId={ postId }
				title={ __( 'Internal links', 'scanvexa-seo' ) }
				help={ __(
					'Suggests links to related pages on your own site, using words that are already in your text.',
					'scanvexa-seo'
				) }
				button={ __( 'Suggest links', 'scanvexa-seo' ) }
				emptyText={ __(
					'No good link opportunities found.',
					'scanvexa-seo'
				) }
				renderItem={ ( link, index ) => (
					<SuggestionRow
						key={ index }
						onApply={ () =>
							applyToBlocks(
								link.anchor,
								( matched ) =>
									'<a href="' +
									escapeHtml( link.url ) +
									'">' +
									matched +
									'</a>',
								true
							)
						}
					>
						<span className="scvx-diff">
							<span className="scvx-diff__row">
								<span className="scvx-diff__tag">
									{ __( 'Text', 'scanvexa-seo' ) }
								</span>
								<span>{ '“' + link.anchor + '”' }</span>
							</span>
							<span className="scvx-diff__row">
								<span className="scvx-diff__tag">
									{ __( 'Link to', 'scanvexa-seo' ) }
								</span>
								<strong>{ link.title }</strong>
							</span>
						</span>
					</SuggestionRow>
				) }
			/>
		</div>
	);
}
