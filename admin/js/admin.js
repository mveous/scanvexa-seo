/**
 * Scanvexa SEO — AI Website Analyzer — admin dashboard/settings behavior.
 * No build step: plain ES2017, loaded only on the plugin's own screens.
 */
( function () {
	'use strict';

	var config = window.scvx || {};

	function setScoreRings() {
		document.querySelectorAll( '.scvx-score-ring' ).forEach( function ( el ) {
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
		var button = document.getElementById( 'scvx-run-scan' );
		if ( ! button ) {
			return;
		}

		button.addEventListener( 'click', function () {
			if ( ! window.confirm( config.i18n.confirmRunScan ) ) {
				return;
			}

			button.disabled = true;
			var originalText = button.innerHTML;
			button.innerHTML = '<span class="dashicons dashicons-update" style="animation:spin 1s linear infinite;"></span> …';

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

					var handled = ( data.processed || 0 ) + ( data.failed || 0 ) + ( data.skipped || 0 );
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
		return '<span class="dashicons dashicons-update" style="animation:spin 1s linear infinite;"></span> ';
	}

	function showFixed( cell, field, value ) {
		var status = document.createElement( 'span' );
		status.className = 'scvx-issue-fixed';
		status.textContent = '✓ ' + config.i18n.fixed;

		var text = document.createElement( 'span' );
		text.className = 'description';
		text.textContent = ( 'title' === field ? config.i18n.newTitle : config.i18n.newDescription ) + ' ' + ( value || '' );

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
		label.textContent = 'title' === data.field ? config.i18n.reviewTitle : config.i18n.reviewDescription;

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

				restRequest( '/issues/' + button.getAttribute( 'data-issue-id' ) + '/status', 'POST', { status: button.getAttribute( 'data-status' ) } )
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
			setTimeout( function () { toast.remove(); }, 300 );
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

				fetch( config.adminPostUrl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function () {
						var url = new URL( window.location.href );
						url.searchParams.set( 'status', 'deleted' );
						window.location.href = url.toString();
					} )
					.catch( function () { button.disabled = false; } );
			} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		setScoreRings();
		initRunScan();
		initFixIssue();
		initIssueStatus();
		initSettingsToast();
		initRemoveApiKey();
	} );
} )();
