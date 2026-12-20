/**
 * Scanvexa SEO - Readability sidebar panel (no build step).
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useSelect = wp.data.useSelect;
	var __ = wp.i18n.__;
	var Panel =
		( wp.editor && wp.editor.PluginDocumentSettingPanel ) ||
		( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	var config = window.scvxReadability || {};

	if ( ! Panel ) {
		return;
	}

	var ICONS = { good: '✓', ok: '!', poor: '✕', skipped: '–' };
	var LABELS = {
		good: __( 'Good', 'scanvexa-seo' ),
		ok: __( 'Needs improvement', 'scanvexa-seo' ),
		poor: __( 'Problem', 'scanvexa-seo' ),
		skipped: __( 'Not applicable', 'scanvexa-seo' ),
	};

	function Check( props ) {
		var c = props.check;
		return el(
			'li',
			{ className: 'scvx-rd-item scvx-rd-' + c.status },
			el(
				'span',
				{ className: 'scvx-rd-icon', 'aria-hidden': 'true' },
				ICONS[ c.status ] || '?'
			),
			el(
				'div',
				{},
				el(
					'span',
					{ className: 'scvx-rd-state' },
					c.label + ' — ' + ( LABELS[ c.status ] || c.status )
				),
				el( 'div', {}, c.message ),
				c.detail ? el( 'div', { className: 'scvx-rd-detail' }, c.detail ) : null
			)
		);
	}

	function ReadabilityPanel() {
		var s1 = useState( null );
		var data = s1[ 0 ],
			setData = s1[ 1 ];
		var s2 = useState( '' );
		var error = s2[ 0 ],
			setError = s2[ 1 ];
		var s3 = useState( false );
		var busy = s3[ 0 ],
			setBusy = s3[ 1 ];

		var editor = useSelect( function ( select ) {
			var ed = select( 'core/editor' );
			if ( ! ed || ! ed.getEditedPostContent ) {
				return { content: '', postId: 0, keyword: '' };
			}
			var meta = ed.getEditedPostAttribute( 'meta' ) || {};
			return {
				content: ed.getEditedPostContent() || '',
				postId: ed.getCurrentPostId(),
				keyword:
					typeof meta._scvx_focus_keyword === 'string' ? meta._scvx_focus_keyword : '',
			};
		}, [] );

		useEffect(
			function () {
				if ( ! editor.postId || ! config.restUrl ) {
					return undefined;
				}
				var cancelled = false;
				var timer = setTimeout( function () {
					setBusy( true );
					var body = { post_id: editor.postId, content: editor.content };
					if ( editor.keyword ) {
						body.keyword = editor.keyword;
					}
					fetch( config.restUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
						body: JSON.stringify( body ),
					} )
						.then( function ( r ) {
							return r.json().then( function ( j ) {
								return { ok: r.ok, json: j };
							} );
						} )
						.then( function ( res ) {
							if ( cancelled ) {
								return;
							}
							setBusy( false );
							if ( res.ok && res.json && res.json.success ) {
								setError( '' );
								setData( res.json.data );
							} else {
								setError(
									( res.json && res.json.message ) ||
										__( 'Readability analysis failed.', 'scanvexa-seo' )
								);
							}
						} )
						.catch( function () {
							if ( ! cancelled ) {
								setBusy( false );
								setError( __( 'Readability analysis failed.', 'scanvexa-seo' ) );
							}
						} );
				}, 1000 );
				return function () {
					cancelled = true;
					clearTimeout( timer );
				};
			},
			[ editor.content, editor.postId, editor.keyword ]
		);

		var kids = [];
		if ( error ) {
			kids.push( el( 'p', { key: 'e', className: 'scvx-rd-error', role: 'alert' }, error ) );
		}
		if ( data ) {
			kids.push(
				el(
					'div',
					{ key: 'h', className: 'scvx-rd-head' },
					el( 'span', {}, __( 'Readability score', 'scanvexa-seo' ) ),
					el( 'span', {}, data.score + '/100' )
				),
				el(
					'div',
					{
						key: 'b',
						className: 'scvx-rd-bar',
						role: 'progressbar',
						'aria-valuemin': 0,
						'aria-valuemax': 100,
						'aria-valuenow': data.score,
					},
					el( 'span', { style: { width: data.score + '%' } } )
				),
				el(
					'p',
					{ key: 's', className: 'scvx-rd-summary', 'aria-live': 'polite' },
					data.summary
				),
				el(
					'ul',
					{ key: 'l', className: 'scvx-rd-list' },
					( data.checks || [] ).map( function ( c ) {
						return el( Check, { key: c.id, check: c } );
					} )
				)
			);
		} else if ( ! error ) {
			kids.push(
				el(
					'p',
					{ key: 'w', className: 'scvx-rd-summary' },
					__( 'Analysing…', 'scanvexa-seo' )
				)
			);
		}
		if ( busy && data ) {
			kids.push(
				el(
					'p',
					{ key: 'u', className: 'scvx-rd-detail' },
					__( 'Updating…', 'scanvexa-seo' )
				)
			);
		}

		return el(
			Panel,
			{
				name: 'scvx-readability',
				title: __( 'Readability', 'scanvexa-seo' ),
				className: 'scvx-rd-panel',
			},
			kids
		);
	}

	wp.plugins.registerPlugin( 'scanvexa-seo-readability', { render: ReadabilityPanel } );
} )( window.wp );
