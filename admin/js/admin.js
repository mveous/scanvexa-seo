/**
 * Scanvexa SEO — AI Website Analyzer — admin dashboard/settings behavior.
 * No build step: plain ES2017, loaded only on the plugin's own screens.
 */
( function () {
	'use strict';

	var config = window.scvx || {};

	function setScoreRings() {
		document.querySelectorAll( '.scvx-score-ring[data-score]' ).forEach( function ( el ) {
			var score = parseInt( el.getAttribute( 'data-score' ), 10 ) || 0;
			el.style.setProperty( '--score', Math.max( 0, Math.min( 100, score ) ) );
		} );
	}

	function restRequest( path, method, body ) {
		return fetch( config.restUrl + path, {
			method: method || 'GET',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce,
			},
			credentials: 'same-origin',
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				return response.json().then( function ( data ) {
					throw new Error( ( data && data.message ) || config.i18n.genericError );
				} );
			}
			return response.json();
		} );
	}

	function initRunScan() {
		// The React dashboard owns its scan button and confirmation flow.
		var button = document.querySelector( '[data-scvx-run-scan]' );
		if ( ! button ) {
			return;
		}

		button.addEventListener( 'click', function () {
			if ( ! window.confirm( config.i18n.confirmRunScan ) ) {
				return;
			}

			button.disabled = true;
			var originalText = button.innerHTML;
			button.innerHTML =
				'<span class="dashicons dashicons-update scvx-spin" aria-hidden="true"></span> …';

			var done = 0;

			// Run batches until the backend reports the scan finished, showing
			// real progress. Stops if another scan holds the lock or a batch
			// makes no progress (so the loop can never spin forever).
			function runNextBatch() {
				return restRequest( '/scan', 'POST', {} ).then( function ( response ) {
					var data = response.data || {};

					if ( data.locked ) {
						throw new Error( config.i18n.scanLocked );
					}

					var handled =
						( data.processed || 0 ) + ( data.failed || 0 ) + ( data.skipped || 0 );
					done += handled;

					if ( data.finished ) {
						return;
					}

					if ( 0 === handled ) {
						throw new Error( config.i18n.scanStalled );
					}

					button.textContent = config.i18n.scanProgress
						.replace( '%1$s', String( done ) )
						.replace( '%2$s', String( done + ( data.remaining || 0 ) ) );

					return runNextBatch();
				} );
			}

			runNextBatch()
				.then( function () {
					window.location.reload();
				} )
				.catch( function ( error ) {
					window.alert( error.message || config.i18n.genericError );
					button.disabled = false;
					button.innerHTML = originalText;
				} );
		} );
	}

	function spinnerHtml() {
		return '<span class="dashicons dashicons-update scvx-spin" aria-hidden="true"></span> ';
	}

	function showFixed( cell, field, value ) {
		var status = document.createElement( 'span' );
		status.className = 'scvx-issue-fixed';
		status.textContent = '✓ ' + config.i18n.fixed;

		var text = document.createElement( 'span' );
		text.className = 'description';
		text.textContent =
			( 'title' === field ? config.i18n.newTitle : config.i18n.newDescription ) +
			' ' +
			( value || '' );

		cell.textContent = '';
		cell.appendChild( status );
		cell.appendChild( document.createElement( 'br' ) );
		cell.appendChild( text );
		cell.closest( 'tr' ).classList.add( 'is-fixed' );
	}

	// Shows the AI suggestion in an editable box. Nothing is saved until the
	// user clicks Apply; Discard restores the original button untouched.
	function showReview( cell, button, issueId, data ) {
		var wrap = document.createElement( 'div' );
		wrap.className = 'scvx-fix-review';

		var label = document.createElement( 'label' );
		var inputId = 'scvx-fix-' + issueId;
		label.setAttribute( 'for', inputId );
		label.textContent =
			'title' === data.field ? config.i18n.reviewTitle : config.i18n.reviewDescription;

		var input = document.createElement( 'textarea' );
		input.id = inputId;
		input.className = 'widefat';
		input.rows = 'title' === data.field ? 2 : 4;
		input.maxLength = 'title' === data.field ? 70 : 320;
		input.value = data.value || '';

		var apply = document.createElement( 'button' );
		apply.type = 'button';
		apply.className = 'scvx-button scvx-button--primary';
		apply.textContent = config.i18n.apply;

		var discard = document.createElement( 'button' );
		discard.type = 'button';
		discard.className = 'scvx-button scvx-button--secondary';
		discard.textContent = config.i18n.discard;

		discard.addEventListener( 'click', function () {
			wrap.remove();
			button.hidden = false;
			button.disabled = false;
			button.innerHTML = button.getAttribute( 'data-original-html' );
		} );

		apply.addEventListener( 'click', function () {
			if ( ! input.value.trim() ) {
				input.focus();
				return;
			}

			apply.disabled = true;
			discard.disabled = true;
			apply.innerHTML = spinnerHtml() + config.i18n.applying;

			restRequest( '/issues/' + issueId + '/fix', 'POST', { value: input.value } )
				.then( function ( response ) {
					var applied = response.data || {};
					showFixed( cell, applied.field || data.field, applied.value );
				} )
				.catch( function ( error ) {
					window.alert( error.message || config.i18n.genericError );
					apply.disabled = false;
					discard.disabled = false;
					apply.textContent = config.i18n.apply;
				} );
		} );

		wrap.appendChild( label );
		wrap.appendChild( input );
		wrap.appendChild( apply );
		wrap.appendChild( discard );

		button.hidden = true;
		cell.appendChild( wrap );
		input.focus();
	}

	function initFixIssue() {
		document.querySelectorAll( '.scvx-fix-issue' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var cell = button.parentNode;
				var issueId = button.getAttribute( 'data-issue-id' );

				button.setAttribute( 'data-original-html', button.innerHTML );
				button.disabled = true;
				button.innerHTML = spinnerHtml() + config.i18n.fixing;

				// preview: ask the AI for a suggestion but do not save anything yet.
				restRequest( '/issues/' + issueId + '/fix', 'POST', { preview: true } )
					.then( function ( response ) {
						showReview( cell, button, issueId, response.data || {} );
					} )
					.catch( function ( error ) {
						window.alert( error.message || config.i18n.genericError );
						button.disabled = false;
						button.innerHTML = button.getAttribute( 'data-original-html' );
					} );
			} );
		} );
	}

	function initIssueStatus() {
		document.querySelectorAll( '.scvx-issue-status' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				button.disabled = true;

				restRequest(
					'/issues/' + button.getAttribute( 'data-issue-id' ) + '/status',
					'POST',
					{ status: button.getAttribute( 'data-status' ) }
				)
					.then( function () {
						// The list is filtered by status and shows a total, so reload to keep both accurate.
						window.location.reload();
					} )
					.catch( function ( error ) {
						window.alert( error.message || config.i18n.genericError );
						button.disabled = false;
					} );
			} );
		} );
	}

	function initSettingsToast() {
		var toast = document.getElementById( 'scvx-toast' );
		if ( ! toast ) {
			return;
		}

		var url = new URL( window.location.href );
		url.searchParams.delete( 'status' );
		url.searchParams.delete( 'message' );
		window.history.replaceState( {}, '', url );

		function dismiss() {
			toast.classList.add( 'is-hidden' );
			setTimeout( function () {
				toast.remove();
			}, 300 );
		}

		toast.querySelector( '.scvx-toast__close' ).addEventListener( 'click', dismiss );
		setTimeout( dismiss, 10000 );
	}

	function initRemoveApiKey() {
		document.querySelectorAll( '.scvx-remove-key' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				if ( ! window.confirm( config.i18n.confirmRemoveKey ) ) {
					return;
				}

				var body = new URLSearchParams( {
					action: 'scvx_delete_api_key',
					_wpnonce: config.settingsNonce,
					provider: button.dataset.provider,
				} );

				button.disabled = true;

				fetch( config.adminPostUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: body,
				} )
					.then( function () {
						var url = new URL( window.location.href );
						url.searchParams.set( 'status', 'deleted' );
						window.location.href = url.toString();
					} )
					.catch( function () {
						button.disabled = false;
					} );
			} );
		} );
	}

	/**
	 * Tables (also used by add-ons): "select all" checkbox and confirm-before-submit buttons.
	 */
	function initRedirectsTables() {
		document.querySelectorAll( '.scvx-check-all' ).forEach( function ( master ) {
			master.addEventListener( 'change', function () {
				var table = master.closest( 'table' );
				if ( ! table ) {
					return;
				}
				table.querySelectorAll( 'tbody input[type="checkbox"]' ).forEach( function ( box ) {
					box.checked = master.checked;
				} );
			} );
		} );

		document.querySelectorAll( '[data-scvx-confirm]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function ( event ) {
				if ( ! window.confirm( button.getAttribute( 'data-scvx-confirm' ) ) ) {
					event.preventDefault();
				}
			} );
		} );
	}

	/**
	 * Settings sidebar: live filter over the section list (label, group and
	 * description). Escape clears it; Enter jumps to the first match; the result
	 * count is announced through an aria-live region.
	 */
	function initSettingsSearch() {
		var nav = document.querySelector( '[data-scvx-nav]' );
		var input = nav ? nav.querySelector( '.scvx-settings-search__input' ) : null;
		if ( ! nav || ! input ) {
			return;
		}

		var links = Array.prototype.slice.call(
			nav.querySelectorAll( '.scvx-settings-nav__link' )
		);
		var sections = Array.prototype.slice.call(
			nav.querySelectorAll( '[data-scvx-nav-section]' )
		);
		var status = nav.querySelector( '[data-scvx-nav-status]' );
		var empty = nav.querySelector( '[data-scvx-nav-empty]' );

		function announce( count, active ) {
			var text = '';
			if ( active ) {
				text =
					0 === count
						? nav.dataset.countNone
						: 1 === count
						? nav.dataset.countOne
						: nav.dataset.countMany.replace( '%d', String( count ) );
			}
			if ( status ) {
				status.textContent = text;
			}
		}

		function filter() {
			var terms = input.value.toLowerCase().split( /\s+/ ).filter( Boolean );
			var shown = 0;

			links.forEach( function ( link ) {
				var haystack = (
					link.getAttribute( 'data-scvx-search' ) || link.textContent
				).toLowerCase();
				var match = terms.every( function ( term ) {
					return haystack.indexOf( term ) !== -1;
				} );
				link.hidden = ! match;
				if ( match ) {
					shown++;
				}
			} );

			sections.forEach( function ( section ) {
				section.hidden = ! section.querySelector(
					'.scvx-settings-nav__link:not([hidden])'
				);
			} );

			if ( empty ) {
				empty.hidden = ! ( terms.length && 0 === shown );
			}
			announce( shown, terms.length > 0 );
		}

		input.addEventListener( 'input', filter );
		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && input.value ) {
				event.preventDefault();
				input.value = '';
				filter();
			} else if ( 'Enter' === event.key ) {
				var first = nav.querySelector( '.scvx-settings-nav__link:not([hidden])' );
				if ( first && input.value ) {
					event.preventDefault();
					first.click();
				}
			} else if ( 'ArrowDown' === event.key ) {
				var next = nav.querySelector( '.scvx-settings-nav__link:not([hidden])' );
				if ( next ) {
					event.preventDefault();
					next.focus();
				}
			}
		} );
	}

	/**
	 * Bulk editor: live character count under each SEO title and description.
	 * Rules and labels come from the form (data-scvx-lengths), set by PHP.
	 */
	function initLengthHints() {
		var form = document.querySelector( '[data-scvx-lengths]' );
		if ( ! form ) {
			return;
		}
		var rules;
		try {
			rules = JSON.parse( form.getAttribute( 'data-scvx-lengths' ) );
		} catch ( e ) {
			return;
		}

		// "Use automatic text": shown only while its field is empty.
		function fieldFor( button ) {
			return form.querySelector(
				'[aria-describedby="' + button.getAttribute( 'data-scvx-use' ) + '"]'
			);
		}
		function syncButton( field ) {
			var button = form.querySelector(
				'[data-scvx-use="' + field.getAttribute( 'aria-describedby' ) + '"]'
			);
			if ( button ) {
				button.hidden = '' !== field.value || ! field.placeholder;
			}
		}
		form.querySelectorAll( '[data-scvx-length]' ).forEach( syncButton );
		form.addEventListener( 'click', function ( event ) {
			var button = event.target.closest && event.target.closest( '[data-scvx-use]' );
			var field = button && fieldFor( button );
			if ( ! field ) {
				return;
			}
			field.value = field.placeholder;
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			field.focus();
			field.setSelectionRange( field.value.length, field.value.length );
		} );

		form.addEventListener( 'input', function ( event ) {
			var field = event.target;
			if ( field.hasAttribute && field.hasAttribute( 'data-scvx-length' ) ) {
				syncButton( field );
			}
			var key = field.getAttribute && field.getAttribute( 'data-scvx-length' );
			var rule = key && rules[ key ];
			var hint = rule && document.getElementById( field.getAttribute( 'aria-describedby' ) );
			if ( ! hint ) {
				return;
			}
			var length = Array.from( field.value ).length;
			var state =
				0 === length
					? 'empty'
					: length > rule.max
					? 'long'
					: length < rule.min
					? 'short'
					: 'good';
			hint.className = 'scvx-len is-' + state;
			hint.querySelector( '.scvx-len__count' ).textContent = length + ' / ' + rule.max;
			hint.querySelector( '.scvx-len__verdict' ).textContent = rules.labels[ state ];
		} );
	}

	/**
	 * Bulk editor: say when fields differ from what was loaded, and ask before
	 * leaving the page (a filter, another page of results, any link) with them unsaved.
	 */
	function initUnsavedWarning() {
		var form = document.querySelector( '.scvx-bulk__form' );
		if ( ! form ) {
			return;
		}
		var status = form.querySelector( '[data-scvx-dirty]' );
		function check() {
			var fields = form.querySelectorAll( 'input[type="text"], textarea' );
			var dirty = Array.prototype.some.call( fields, function ( field ) {
				return field.value !== field.defaultValue;
			} );
			form.classList.toggle( 'is-dirty', dirty );
			if ( status ) {
				status.textContent = dirty ? status.getAttribute( 'data-scvx-dirty' ) : '';
			}
		}

		form.addEventListener( 'input', check );
		form.addEventListener( 'submit', function () {
			form.classList.remove( 'is-dirty' );
		} );
	}

	function initBulkTabs() {
		var page = document.querySelector( '.scvx-bulk-page' );
		if ( ! page ) {
			return;
		}

		var currentUrl = window.location.href;
		var request;
		function dirtyForm() {
			return page.querySelector( '.scvx-bulk__form.is-dirty' );
		}

		window.addEventListener( 'beforeunload', function ( event ) {
			if ( dirtyForm() ) {
				event.preventDefault();
				event.returnValue = '';
			}
		} );

		async function loadTab( url, fromHistory ) {
			if ( request ) {
				request.abort();
			}
			var controller = new AbortController();
			request = controller;
			var status = page.querySelector( '.scvx-bulk__load-status' );
			var loader = page.querySelector( '.scvx-bulk__loader' );
			var content = page.querySelector( '.scvx-bulk__result-content' );
			status.textContent = '';
			loader.hidden = false;
			content.inert = true;
			try {
				var response = await fetch( url, {
					signal: controller.signal,
					credentials: 'same-origin',
				} );
				if ( ! response.ok ) {
					throw new Error( 'Bulk editor request failed' );
				}
				var markup = new DOMParser().parseFromString( await response.text(), 'text/html' );
				var next = markup.querySelector( '.scvx-bulk-page' );
				if ( ! next || response.redirected ) {
					throw new Error( 'Bulk editor response is unavailable' );
				}
				if ( controller.signal.aborted ) {
					return;
				}
				var restoreFocus = page.contains( document.activeElement );
				page.replaceChildren( ...next.children );
				initUnsavedWarning();
				initLengthHints();
				if ( ! fromHistory ) {
					window.history.pushState( null, '', url );
				}
				currentUrl = url;
				if ( restoreFocus ) {
					page.querySelector( '[data-scvx-content-tab][aria-current="page"]' )?.focus();
				}
			} catch ( error ) {
				if ( ! controller.signal.aborted ) {
					status.textContent = page.dataset.scvxLoadError;
					if ( fromHistory ) {
						window.history.replaceState( null, '', currentUrl );
					}
				}
			} finally {
				if ( request === controller ) {
					request = null;
					loader.hidden = true;
					content.inert = false;
				}
			}
		}

		function canSwitch() {
			return ! dirtyForm() || window.confirm( page.dataset.scvxDiscard );
		}

		page.addEventListener( 'click', function ( event ) {
			var tab = event.target.closest( '[data-scvx-content-tab]' );
			if (
				! tab ||
				event.defaultPrevented ||
				event.button !== 0 ||
				event.ctrlKey ||
				event.metaKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			event.preventDefault();
			if ( tab.getAttribute( 'aria-current' ) !== 'page' && canSwitch() ) {
				loadTab( tab.href, false );
			}
		} );

		window.addEventListener( 'popstate', function () {
			if ( window.location.href === currentUrl ) {
				return;
			}
			if ( canSwitch() ) {
				loadTab( window.location.href, true );
			} else {
				window.history.pushState( null, '', currentUrl );
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initUnsavedWarning();
		initLengthHints();
		initBulkTabs();
		initSettingsSearch();
		initRedirectsTables();
		setScoreRings();
		initRunScan();
		initFixIssue();
		initIssueStatus();
		initSettingsToast();
		initRemoveApiKey();
	} );
} )();
