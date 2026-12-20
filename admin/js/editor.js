/**
 * Scanvexa SEO — AI Website Analyzer — block editor sidebar panel.
 *
 * Deliberately built with wp.element.createElement (no JSX/build step)
 * so the plugin ships and runs with zero bundler dependency, using only
 * WordPress core script handles as dependencies.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var registerPlugin = wp.plugins.registerPlugin;
	// wp.editPost's copy is deprecated since WP 6.6; prefer wp.editor's, fall back for older cores.
	var PluginDocumentSettingPanel =
		( wp.editor && wp.editor.PluginDocumentSettingPanel ) ||
		wp.editPost.PluginDocumentSettingPanel;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var ToggleControl = wp.components.ToggleControl;
	var Button = wp.components.Button;
	var Spinner = wp.components.Spinner;
	var Notice = wp.components.Notice;
	var useSelect = wp.data.useSelect;
	var useEntityProp = wp.coreData ? wp.coreData.useEntityProp : wp.editor.useEntityProp;
	var __ = wp.i18n.__;
	var apiFetch = wp.apiFetch;

	var config = window.scvxEditor || {};

	var PanelBody = wp.components.PanelBody;
	var RING_RADIUS = 26;
	var RING_LENGTH = 2 * Math.PI * RING_RADIUS;

	function band( score ) {
		if ( score >= 80 ) {
			return { key: 'good', label: __( 'Good', 'scanvexa-seo' ) };
		}
		if ( score >= 50 ) {
			return { key: 'ok', label: __( 'Needs work', 'scanvexa-seo' ) };
		}
		return { key: 'poor', label: __( 'Poor', 'scanvexa-seo' ) };
	}

	/**
	 * Score header: ring + number + a text label, so colour is never the only signal.
	 * Handles empty (no analysis yet), loading and error states.
	 */
	function ScoreHeader( props ) {
		var analysis = props.analysis;

		if ( ! analysis ) {
			return el(
				'div',
				{ className: 'scvx-score-head is-empty', role: 'status' },
				props.error
					? el(
							'div',
							{ className: 'scvx-score-head__error' },
							el(
								'p',
								{},
								__(
									'The SEO analysis could not run. Your changes are not affected.',
									'scanvexa-seo'
								)
							),
							el(
								Button,
								{
									variant: 'secondary',
									size: 'small',
									isSmall: true,
									onClick: props.onRetry,
								},
								__( 'Try again', 'scanvexa-seo' )
							)
					  )
					: el(
							'p',
							{ className: 'scvx-score-head__empty' },
							props.loading
								? [
										el( Spinner, { key: 's' } ),
										__( 'Analyzing this page…', 'scanvexa-seo' ),
								  ]
								: __(
										'The score appears after the first analysis.',
										'scanvexa-seo'
								  )
					  )
			);
		}

		var score = Math.max( 0, Math.min( 100, parseInt( analysis.score, 10 ) || 0 ) );
		var b = band( score );

		return el(
			'div',
			{
				className: 'scvx-score-head scvx-score-head--' + b.key,
				'aria-busy': props.loading ? 'true' : 'false',
			},
			el(
				'svg',
				{
					className: 'scvx-ring',
					width: 64,
					height: 64,
					viewBox: '0 0 64 64',
					role: 'img',
					'aria-label': __( 'SEO score', 'scanvexa-seo' ) + ' ' + score + ' / 100',
					focusable: 'false',
				},
				el( 'circle', {
					className: 'scvx-ring__track',
					cx: 32,
					cy: 32,
					r: RING_RADIUS,
					fill: 'none',
					strokeWidth: 6,
				} ),
				el( 'circle', {
					className: 'scvx-ring__value',
					cx: 32,
					cy: 32,
					r: RING_RADIUS,
					fill: 'none',
					strokeWidth: 6,
					strokeLinecap: 'round',
					strokeDasharray: ( RING_LENGTH * score ) / 100 + ' ' + RING_LENGTH,
					transform: 'rotate(-90 32 32)',
				} ),
				el(
					'text',
					{ className: 'scvx-ring__text', x: 32, y: 37, textAnchor: 'middle' },
					score
				)
			),
			el(
				'div',
				{ className: 'scvx-score-head__text' },
				el( 'strong', { className: 'scvx-score-head__label' }, b.label ),
				el(
					'span',
					{ className: 'scvx-score-head__sub' },
					props.loading
						? __( 'Updating…', 'scanvexa-seo' )
						: __(
								'SEO score out of 100. A heuristic, not a ranking promise.',
								'scanvexa-seo'
						  )
				),
				props.error &&
					el(
						'span',
						{ className: 'scvx-score-head__warn' },
						__( 'Could not refresh. Showing the last result.', 'scanvexa-seo' )
					)
			)
		);
	}

	/**
	 * Length meter: native <meter> plus a text verdict.
	 */
	function LengthMeter( props ) {
		var len = props.value.length;
		var limit = props.limit;
		var verdict;

		if ( 0 === len ) {
			verdict = __( 'Empty', 'scanvexa-seo' );
		} else if ( len > limit ) {
			verdict = __( 'Too long, may be cut off', 'scanvexa-seo' );
		} else if ( len < props.min ) {
			verdict = __( 'Short', 'scanvexa-seo' );
		} else {
			verdict = __( 'Good length', 'scanvexa-seo' );
		}

		return el(
			'div',
			{ className: 'scvx-length' },
			el( 'meter', {
				min: 0,
				max: limit + props.extra,
				low: props.min,
				high: limit,
				optimum: Math.round( ( props.min + limit ) / 2 ),
				value: len,
				'aria-label': props.label,
			} ),
			el( 'span', { className: 'scvx-length__text' }, len + ' / ' + limit + ' · ' + verdict )
		);
	}

	function truncate( text, limit ) {
		return text.length > limit
			? text.slice( 0, Math.max( 0, limit - 1 ) ).replace( /\s+$/, '' ) + '…'
			: text;
	}

	/**
	 * Google-style search result preview built from the current (unsaved) values.
	 */
	function SnippetPreview( props ) {
		var info = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				postTitle: editor.getEditedPostAttribute( 'title' ) || '',
				excerpt: editor.getEditedPostAttribute( 'excerpt' ) || '',
				link:
					( editor.getPermalink && editor.getPermalink() ) ||
					editor.getEditedPostAttribute( 'link' ) ||
					'',
			};
		}, [] );

		var title = props.title || info.postTitle || __( '(No title yet)', 'scanvexa-seo' );
		var desc = props.description || info.excerpt;
		var host = '';
		var path = '';
		try {
			var url = new URL( info.link || window.location.origin );
			host = url.host;
			path = url.pathname.replace( /\/$/, '' ).split( '/' ).filter( Boolean ).join( ' › ' );
		} catch ( e ) {
			host = window.location.host;
		}

		return el(
			'div',
			{ className: 'scvx-snippet' },
			el(
				'span',
				{ className: 'scvx-snippet__label' },
				__( 'Search result preview', 'scanvexa-seo' )
			),
			el(
				'div',
				{
					className: 'scvx-snippet__card',
					'aria-label': __( 'Search result preview', 'scanvexa-seo' ),
					role: 'group',
				},
				el(
					'div',
					{ className: 'scvx-snippet__url' },
					host + ( path ? ' › ' + path : '' )
				),
				el(
					'div',
					{ className: 'scvx-snippet__title' },
					truncate( title, config.titleLimit || 60 )
				),
				el(
					'div',
					{ className: 'scvx-snippet__desc' + ( desc ? '' : ' is-empty' ) },
					desc
						? truncate( desc, config.descriptionLimit || 160 )
						: __(
								'No description. Search engines will pick text from the page.',
								'scanvexa-seo'
						  )
				)
			),
			! props.title &&
				el(
					'span',
					{ className: 'scvx-snippet__note' },
					__( 'Using the post title until you write an SEO title.', 'scanvexa-seo' )
				)
		);
	}

	var CHECK_ICON = { good: '✓', bad: '✕', warn: '!' };

	function ChecksList( props ) {
		var rank = { bad: 0, warn: 1, good: 2 };
		var checks = props.checks
			.map( function ( check, index ) {
				return {
					status:
						check.status === 'good' || check.status === 'bad' ? check.status : 'warn',
					message: check.message,
					order: index,
				};
			} )
			.sort( function ( a, b ) {
				return rank[ a.status ] - rank[ b.status ] || a.order - b.order;
			} );
		var names = {
			good: __( 'Passed', 'scanvexa-seo' ),
			bad: __( 'Problem', 'scanvexa-seo' ),
			warn: __( 'Improve', 'scanvexa-seo' ),
		};

		return el(
			'ul',
			{ className: 'scvx-checks' },
			checks.map( function ( check, index ) {
				return el(
					'li',
					{
						key: index,
						className: 'scvx-checks__item scvx-checks__item--' + check.status,
					},
					el(
						'span',
						{ className: 'scvx-checks__icon', 'aria-hidden': 'true' },
						CHECK_ICON[ check.status ]
					),
					el( 'span', { className: 'screen-reader-text' }, names[ check.status ] + ': ' ),
					el( 'span', { className: 'scvx-checks__text' }, check.message )
				);
			} )
		);
	}

	function GenerateButton( props ) {
		var [ loading, setLoading ] = useState( false );
		var [ error, setError ] = useState( '' );

		function handleClick() {
			setLoading( true );
			setError( '' );

			apiFetch( {
				path: '/scvx/v1/ai/generate',
				method: 'POST',
				data: props.requestData,
			} )
				.then( function ( response ) {
					setLoading( false );
					props.onResult( response.data.result );
				} )
				.catch( function ( err ) {
					setLoading( false );
					setError(
						( err && err.message ) || __( 'AI generation failed.', 'scanvexa-seo' )
					);
				} );
		}

		return el(
			'div',
			{ className: 'scvx-generate' },
			el(
				Button,
				{
					variant: 'secondary',
					onClick: handleClick,
					disabled: loading,
					isSmall: true,
					size: 'small',
					'aria-busy': loading ? 'true' : 'false',
				},
				loading
					? [ el( Spinner, { key: 's' } ), __( 'Generating…', 'scanvexa-seo' ) ]
					: props.label
			),
			error &&
				el(
					Notice,
					{ status: 'error', isDismissible: false, className: 'scvx-generate__error' },
					error
				)
		);
	}

	/**
	 * Choose the main category when a post has several.
	 */
	function PrimaryCategory( props ) {
		var all = useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'taxonomy', 'category', { per_page: 100 } );
		}, [] );
		var chosen = ( props.selected || [] ).filter( function ( id ) {
			return id > 0;
		} );

		if ( ! all || chosen.length < 2 ) {
			return null;
		}

		var options = all
			.filter( function ( term ) {
				return chosen.indexOf( term.id ) !== -1;
			} )
			.map( function ( term ) {
				return { label: term.name, value: String( term.id ) };
			} );

		return el( wp.components.SelectControl, {
			label: __( 'Primary category', 'scanvexa-seo' ),
			help: __(
				'Used in breadcrumbs and in permalinks that include the category.',
				'scanvexa-seo'
			),
			value: String( props.value || '' ),
			options: [ { label: __( 'Automatic', 'scanvexa-seo' ), value: '' } ].concat( options ),
			onChange: function ( value ) {
				props.onChange( value ? parseInt( value, 10 ) : 0 );
			},
		} );
	}

	function AiSeoPanel() {
		var postId = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostId();
		}, [] );
		var postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		var [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );
		var [ categories ] = useEntityProp( 'postType', postType, 'categories' );
		var [ analysis, setAnalysis ] = useState( null );
		var [ analyzing, setAnalyzing ] = useState( false );
		var [ analysisError, setAnalysisError ] = useState( false );

		var title = meta ? meta[ config.metaPrefix + 'title' ] || '' : '';
		var description = meta ? meta[ config.metaPrefix + 'description' ] || '' : '';
		var keyword = meta ? meta[ config.metaPrefix + 'focus_keyword' ] || '' : '';
		var canonical = meta ? meta[ config.metaPrefix + 'canonical' ] || '' : '';
		var noindex = meta ? !! meta[ config.metaPrefix + 'robots_noindex' ] : false;

		function updateMeta( key, value ) {
			var next = {};
			next[ config.metaPrefix + key ] = value;
			setMeta( Object.assign( {}, meta, next ) );
		}

		function runAnalysis() {
			if ( ! postId ) {
				return;
			}
			setAnalyzing( true );
			apiFetch( { path: '/scvx/v1/analyze', method: 'POST', data: { post_id: postId } } )
				.then( function ( response ) {
					setAnalyzing( false );
					setAnalysisError( false );
					setAnalysis( response.data );
				} )
				.catch( function () {
					setAnalyzing( false );
					setAnalysisError( true );
				} );
		}

		useEffect(
			function () {
				var timer = setTimeout( runAnalysis, 800 );
				return function () {
					clearTimeout( timer );
				};
			},
			[ postId, title, description ]
		);

		var checks = analysis && analysis.checks ? analysis.checks : [];

		return el(
			PluginDocumentSettingPanel,
			{
				name: 'scanvexa-seo-panel',
				title: __( 'Scanvexa SEO — AI Website Analyzer', 'scanvexa-seo' ),
				className: 'scvx-editor-panel',
			},
			el( ScoreHeader, {
				analysis: analysis,
				loading: analyzing,
				error: analysisError,
				onRetry: runAnalysis,
			} ),

			el(
				PanelBody,
				{
					title: __( 'Snippet and keyword', 'scanvexa-seo' ),
					initialOpen: true,
					className: 'scvx-section',
				},
				el( SnippetPreview, { title: title, description: description } ),

				el( TextControl, {
					label: __( 'SEO Title', 'scanvexa-seo' ),
					value: title,
					maxLength: config.titleLimit,
					onChange: function ( value ) {
						updateMeta( 'title', value );
					},
				} ),
				el( LengthMeter, {
					value: title,
					limit: config.titleLimit || 60,
					min: 30,
					extra: 20,
					label: __( 'SEO title length', 'scanvexa-seo' ),
				} ),
				el( GenerateButton, {
					label: __( 'Generate with AI', 'scanvexa-seo' ),
					requestData: { feature: 'title', post_id: postId },
					onResult: function ( result ) {
						updateMeta( 'title', result );
					},
				} ),

				el( TextareaControl, {
					label: __( 'Meta Description', 'scanvexa-seo' ),
					value: description,
					onChange: function ( value ) {
						updateMeta( 'description', value );
					},
				} ),
				el( LengthMeter, {
					value: description,
					limit: config.descriptionLimit || 160,
					min: 70,
					extra: 40,
					label: __( 'Meta description length', 'scanvexa-seo' ),
				} ),
				el( GenerateButton, {
					label: __( 'Generate with AI', 'scanvexa-seo' ),
					requestData: { feature: 'meta_description', post_id: postId },
					onResult: function ( result ) {
						updateMeta( 'description', result );
					},
				} ),

				el( TextControl, {
					label: __( 'Focus Keyword', 'scanvexa-seo' ),
					value: keyword,
					help: __( 'The main phrase this page should be found for.', 'scanvexa-seo' ),
					onChange: function ( value ) {
						updateMeta( 'focus_keyword', value );
					},
				} )
			),

			el(
				PanelBody,
				{
					title: __( 'Advanced', 'scanvexa-seo' ),
					initialOpen: false,
					className: 'scvx-section',
				},
				postType === 'post' &&
					el( PrimaryCategory, {
						selected: categories,
						value: meta ? meta[ config.metaPrefix + 'primary_category' ] : 0,
						onChange: function ( value ) {
							updateMeta( 'primary_category', value );
						},
					} ),

				el( TextControl, {
					label: __( 'Canonical URL', 'scanvexa-seo' ),
					value: canonical,
					placeholder: 'https://',
					help: __( "Leave empty to use this page's own address.", 'scanvexa-seo' ),
					onChange: function ( value ) {
						updateMeta( 'canonical', value );
					},
				} ),

				el( ToggleControl, {
					label: __( 'Discourage search engines (noindex)', 'scanvexa-seo' ),
					help: noindex
						? __( 'This page asks search engines not to list it.', 'scanvexa-seo' )
						: __( 'This page can appear in search results.', 'scanvexa-seo' ),
					checked: noindex,
					onChange: function ( value ) {
						updateMeta( 'robots_noindex', value );
					},
				} )
			),

			el(
				PanelBody,
				{
					title: __( 'Smart fixes', 'scanvexa-seo' ),
					initialOpen: false,
					className: 'scvx-section',
				},
				el( SmartFixes, { postId: postId } )
			),

			el(
				PanelBody,
				{
					title: checks.length
						? __( 'Checks', 'scanvexa-seo' ) + ' (' + checks.length + ')'
						: __( 'Checks', 'scanvexa-seo' ),
					initialOpen: true,
					className: 'scvx-section',
				},
				checks.length > 0
					? el( ChecksList, { checks: checks } )
					: el(
							'p',
							{ className: 'scvx-fix-section__empty' },
							analyzing
								? __( 'Analyzing…', 'scanvexa-seo' )
								: analysisError
								? __( 'Checks are unavailable right now.', 'scanvexa-seo' )
								: __( 'Checks appear after the first analysis.', 'scanvexa-seo' )
					  )
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Smart fixes: excerpt, spelling/grammar and internal links.
	 * Every suggestion is shown first; nothing changes until "Apply".
	 * ------------------------------------------------------------------ */

	function escapeRegExp( value ) {
		return value.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	function escapeHtml( value ) {
		return value
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	/**
	 * Replace the first match of `find` that sits in plain text (never inside a
	 * tag, and, when `skipLinks` is set, never inside an existing link).
	 * Returns the new HTML, or null if there was no safe match.
	 */
	function replaceInHtml( html, find, makeReplacement, skipLinks ) {
		var parts = html.split( /(<[^>]+>)/ );
		var inLink = 0;
		var pattern = new RegExp( escapeRegExp( find ), 'i' );
		var encoded = escapeHtml( find );
		var encodedPattern = encoded !== find ? new RegExp( escapeRegExp( encoded ), 'i' ) : null;

		for ( var i = 0; i < parts.length; i++ ) {
			var part = parts[ i ];

			if ( part.charAt( 0 ) === '<' ) {
				if ( /^<a[\s>]/i.test( part ) ) {
					inLink++;
				} else if ( /^<\/a>/i.test( part ) ) {
					inLink = Math.max( 0, inLink - 1 );
				}
				continue;
			}
			if ( skipLinks && inLink > 0 ) {
				continue;
			}

			// Text nodes hold entities (&amp;), so also try the encoded form.
			var match =
				part.match( pattern ) || ( encodedPattern ? part.match( encodedPattern ) : null );
			if ( match ) {
				parts[ i ] =
					part.slice( 0, match.index ) +
					makeReplacement( match[ 0 ] ) +
					part.slice( match.index + match[ 0 ].length );
				return parts.join( '' );
			}
		}

		return null;
	}

	/**
	 * Apply a replacement to the first block whose rich text contains `find`.
	 */
	function applyToBlocks( find, makeReplacement, skipLinks ) {
		var blockEditor = wp.data.select( 'core/block-editor' );
		var dispatch = wp.data.dispatch( 'core/block-editor' );
		var done = false;

		function walk( blocks ) {
			for ( var i = 0; i < blocks.length && ! done; i++ ) {
				var block = blocks[ i ];
				var content = block.attributes && block.attributes.content;

				if ( content !== undefined && content !== null && String( content ) !== '' ) {
					var updated = replaceInHtml(
						String( content ),
						find,
						makeReplacement,
						skipLinks
					);
					if ( updated !== null ) {
						dispatch.updateBlockAttributes( block.clientId, { content: updated } );
						done = true;
						return;
					}
				}
				if ( block.innerBlocks && block.innerBlocks.length ) {
					walk( block.innerBlocks );
				}
			}
		}

		walk( blockEditor.getBlocks() );

		return done;
	}

	/**
	 * Trim words that are identical at the start and end of a fix, leaving only
	 * what actually changed. Returns null when that is too short to locate safely.
	 */
	function narrowFix( find, replace ) {
		var a = find.split( /\s+/ );
		var b = replace.split( /\s+/ );

		while ( a.length && b.length && a[ 0 ] === b[ 0 ] ) {
			a.shift();
			b.shift();
		}
		while ( a.length && b.length && a[ a.length - 1 ] === b[ b.length - 1 ] ) {
			a.pop();
			b.pop();
		}

		var from = a.join( ' ' );
		return from.length >= 4 ? { find: from, replace: b.join( ' ' ) } : null;
	}

	function editedContent() {
		var editor = wp.data.select( 'core/editor' );
		return editor.getEditedPostContent ? editor.getEditedPostContent() : '';
	}

	function SuggestionRow( props ) {
		var [ state, setState ] = useState( 'idle' ); // idle | applied | failed

		function apply() {
			setState( props.onApply() ? 'applied' : 'failed' );
		}

		return el(
			'li',
			{ className: 'scvx-fix-item' },
			el( 'div', { className: 'scvx-fix-item__text' }, props.children ),
			state === 'applied' &&
				el(
					'span',
					{ className: 'scvx-fix-item__done' },
					'✓ ' + __( 'Applied', 'scanvexa-seo' )
				),
			state === 'failed' &&
				el(
					'span',
					{ className: 'scvx-fix-item__failed' },
					__(
						'Could not apply automatically. This text may sit inside a block that cannot be edited here; change it by hand.',
						'scanvexa-seo'
					)
				),
			state === 'idle' &&
				el(
					Button,
					{ variant: 'secondary', isSmall: true, onClick: apply },
					__( 'Apply', 'scanvexa-seo' )
				)
		);
	}

	function FixSection( props ) {
		var [ loading, setLoading ] = useState( false );
		var [ error, setError ] = useState( '' );
		var [ items, setItems ] = useState( null );

		function run() {
			setLoading( true );
			setError( '' );
			setItems( null );

			apiFetch( {
				path: '/scvx/v1/ai/generate',
				method: 'POST',
				data: { feature: props.feature, post_id: props.postId, content: editedContent() },
			} )
				.then( function ( response ) {
					setLoading( false );
					var result = response.data.result;
					setItems( Array.isArray( result ) ? result : [ result ] );
				} )
				.catch( function ( err ) {
					setLoading( false );
					setError(
						( err && err.message ) || __( 'AI generation failed.', 'scanvexa-seo' )
					);
				} );
		}

		return el(
			'div',
			{ className: 'scvx-fix-section' },
			el( 'strong', { className: 'scvx-fix-section__title' }, props.title ),
			el( 'p', { className: 'scvx-fix-section__help' }, props.help ),
			el(
				Button,
				{ variant: 'secondary', isSmall: true, onClick: run, disabled: loading },
				loading ? el( Spinner, {} ) : props.button
			),
			error && el( Notice, { status: 'error', isDismissible: false }, error ),
			items &&
				items.length === 0 &&
				el( 'p', { className: 'scvx-fix-section__empty' }, props.emptyText ),
			items &&
				items.length > 0 &&
				el(
					'ul',
					{ className: 'scvx-fix-list' },
					items.map( function ( item, index ) {
						return props.renderItem( item, index );
					} )
				)
		);
	}

	function SmartFixes( props ) {
		var postId = props.postId;

		return el(
			'div',
			{ className: 'scvx-fixes' },
			el(
				'p',
				{ className: 'scvx-fix-section__help' },
				__(
					'Your page text is sent to your AI provider only when you click a button below. You review every change before it is applied.',
					'scanvexa-seo'
				)
			),

			el( FixSection, {
				feature: 'excerpt',
				postId: postId,
				title: __( 'Excerpt', 'scanvexa-seo' ),
				help: __( 'Write a short summary of this page.', 'scanvexa-seo' ),
				button: __( 'Suggest excerpt', 'scanvexa-seo' ),
				emptyText: __( 'No excerpt was suggested.', 'scanvexa-seo' ),
				renderItem: function ( text, index ) {
					return el(
						SuggestionRow,
						{
							key: index,
							onApply: function () {
								wp.data.dispatch( 'core/editor' ).editPost( { excerpt: text } );
								return true;
							},
						},
						el( 'span', {}, text ),
						el(
							'small',
							{},
							' (' + text.length + ' ' + __( 'characters', 'scanvexa-seo' ) + ')'
						)
					);
				},
			} ),

			el( FixSection, {
				feature: 'grammar',
				postId: postId,
				title: __( 'Spelling and grammar', 'scanvexa-seo' ),
				help: __(
					'Finds clear typos and grammar mistakes in roughly the first 4,000 characters.',
					'scanvexa-seo'
				),
				button: __( 'Check text', 'scanvexa-seo' ),
				emptyText: __( 'No mistakes found.', 'scanvexa-seo' ),
				renderItem: function ( fix, index ) {
					return el(
						SuggestionRow,
						{
							key: index,
							onApply: function () {
								var replacer = function () {
									return escapeHtml( fix.replace );
								};
								if ( applyToBlocks( fix.find, replacer, false ) ) {
									return true;
								}
								// The phrase may span inline formatting (bold, links). Retry with only the changed words.
								var narrow = narrowFix( fix.find, fix.replace );
								return (
									!! narrow &&
									applyToBlocks(
										narrow.find,
										function () {
											return escapeHtml( narrow.replace );
										},
										false
									)
								);
							},
						},
						el( 'del', {}, fix.find ),
						' → ',
						el( 'ins', {}, fix.replace )
					);
				},
			} ),

			el( FixSection, {
				feature: 'internal_links',
				postId: postId,
				title: __( 'Internal links', 'scanvexa-seo' ),
				help: __(
					'Suggests links to related pages on your own site, using words that are already in your text.',
					'scanvexa-seo'
				),
				button: __( 'Suggest links', 'scanvexa-seo' ),
				emptyText: __( 'No good link opportunities found.', 'scanvexa-seo' ),
				renderItem: function ( link, index ) {
					return el(
						SuggestionRow,
						{
							key: index,
							onApply: function () {
								return applyToBlocks(
									link.anchor,
									function ( matched ) {
										return (
											'<a href="' +
											escapeHtml( link.url ) +
											'">' +
											matched +
											'</a>'
										);
									},
									true
								);
							},
						},
						el(
							'span',
							{},
							__( 'Link', 'scanvexa-seo' ) + ' “' + link.anchor + '” → '
						),
						el( 'strong', {}, link.title )
					);
				},
			} )
		);
	}

	registerPlugin( 'scanvexa-seo', {
		render: AiSeoPanel,
		icon: 'superhero-alt',
	} );
} )( window.wp );
