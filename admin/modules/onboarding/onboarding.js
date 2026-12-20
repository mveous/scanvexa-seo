/**
 * Scanvexa SEO setup wizard. Plain ES2017, loaded only on the wizard page.
 */
( function () {
	'use strict';

	var cfg = window.scvxOnboarding;
	var root = document.getElementById( 'scvx-wizard' );
	if ( ! cfg || ! root ) {
		return;
	}

	var i18n = cfg.i18n;
	var steps = Array.prototype.slice.call( root.querySelectorAll( '.scvx-wizard__step' ) );
	var back = document.getElementById( 'scvx-wiz-back' );
	var next = document.getElementById( 'scvx-wiz-next' );
	var skip = document.getElementById( 'scvx-wiz-skip' );
	var count = document.getElementById( 'scvx-wizard-stepcount' );
	var bar = document.getElementById( 'scvx-wizard-bar' );
	var status = document.getElementById( 'scvx-wizard-status' );
	var current = Math.max( 1, Math.min( cfg.total, parseInt( cfg.step, 10 ) || 1 ) );
	var scanDone = false;
	var scanning = false;
	var reduceMotion =
		window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function api( path, method, body ) {
		return fetch( cfg.restUrl + path, {
			method: method || 'GET',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			credentials: 'same-origin',
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( response ) {
			return response
				.json()
				.catch( function () {
					return {};
				} )
				.then( function ( data ) {
					if ( ! response.ok ) {
						throw new Error( ( data && data.message ) || i18n.error );
					}
					return data;
				} );
		} );
	}

	function say( message ) {
		status.textContent = message || '';
	}

	function val( id ) {
		var el = document.getElementById( id );
		return el ? el.value : '';
	}

	function checked( id ) {
		var el = document.getElementById( id );
		return !! ( el && el.checked );
	}

	function show( n, focus ) {
		current = n;
		steps.forEach( function ( section ) {
			section.hidden = parseInt( section.getAttribute( 'data-step' ), 10 ) !== n;
		} );
		count.textContent = i18n.stepOf
			.replace( '%1$s', String( n ) )
			.replace( '%2$s', String( cfg.total ) );
		bar.style.width = Math.round( ( n / cfg.total ) * 100 ) + '%';
		back.hidden = n === 1;
		skip.hidden = n !== 3;
		next.hidden = n === cfg.total;
		say( '' );

		if ( focus ) {
			var section = steps[ n - 1 ];
			section.focus( { preventScroll: false } );
			if ( ! reduceMotion && section.scrollIntoView ) {
				section.scrollIntoView( { block: 'nearest' } );
			}
		}
	}

	function stepData( n ) {
		if ( 2 === n ) {
			var picked = root.querySelector( 'input[name="site_type"]:checked' );
			return {
				site_type: picked ? picked.value : 'business',
				org_name: val( 'scvx-wiz-org' ),
				logo: val( 'scvx-wiz-logo' ),
			};
		}
		if ( 4 === n ) {
			return {
				sitemap: checked( 'scvx-wiz-sitemap' ),
				schema: checked( 'scvx-wiz-schema' ),
				indexnow: checked( 'scvx-wiz-indexnow' ),
			};
		}
		return {};
	}

	function save( n, target, skipped, complete ) {
		next.disabled = true;
		skip.disabled = true;
		say( i18n.saving );
		return api( '/onboarding/step', 'POST', {
			step: n,
			next: target,
			skipped: !! skipped,
			complete: !! complete,
			data: skipped ? {} : stepData( n ),
		} )
			.then( function () {
				say( '' );
			} )
			.finally( function () {
				next.disabled = false;
				skip.disabled = false;
			} );
	}

	function go( skipped ) {
		if ( current >= cfg.total ) {
			return;
		}
		var target = current + 1;
		save( current, target, skipped, false )
			.then( function () {
				show( target, true );
			} )
			.catch( function ( error ) {
				say( error.message || i18n.error );
			} );
	}

	next.addEventListener( 'click', function () {
		go( false );
	} );
	skip.addEventListener( 'click', function () {
		go( true );
	} );
	back.addEventListener( 'click', function () {
		if ( current > 1 && ! scanning ) {
			show( current - 1, true );
		}
	} );

	// Logo picker (WordPress media library).
	var pick = document.getElementById( 'scvx-wiz-logo-pick' );
	var remove = document.getElementById( 'scvx-wiz-logo-remove' );
	var logoInput = document.getElementById( 'scvx-wiz-logo' );
	var logoImg = document.getElementById( 'scvx-wiz-logo-img' );
	var frame = null;

	function setLogo( url ) {
		logoInput.value = url || '';
		logoImg.src = url || '';
		logoImg.hidden = ! url;
		remove.hidden = ! url;
	}

	if ( pick && window.wp && window.wp.media ) {
		pick.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( {
					title: i18n.chooseLogo,
					button: { text: i18n.useLogo },
					library: { type: 'image' },
					multiple: false,
				} );
				frame.on( 'select', function () {
					var item = frame.state().get( 'selection' ).first().toJSON();
					setLogo( item.url );
					pick.focus();
				} );
			}
			frame.open();
		} );
	} else if ( pick ) {
		pick.disabled = true;
	}

	if ( remove ) {
		remove.addEventListener( 'click', function () {
			setLogo( '' );
			pick.focus();
		} );
	}

	// First scan: same batched /scan endpoint as the dashboard button.
	var scanBtn = document.getElementById( 'scvx-wiz-scan' );
	var progress = document.getElementById( 'scvx-wiz-progress' );
	var scanText = document.getElementById( 'scvx-wiz-scan-text' );
	var summary = document.getElementById( 'scvx-wiz-summary' );
	var scoreEl = document.getElementById( 'scvx-wiz-score' );
	var dashLink = document.getElementById( 'scvx-wiz-dashboard' );

	function runBatches( done ) {
		return api( '/scan', 'POST', {} ).then( function ( response ) {
			var data = response.data || {};
			if ( data.locked ) {
				throw new Error( i18n.scanLocked );
			}
			var handled = ( data.processed || 0 ) + ( data.failed || 0 ) + ( data.skipped || 0 );
			done += handled;
			var total = done + ( data.remaining || 0 );
			progress.max = Math.max( 1, total );
			progress.value = done;
			scanText.textContent = i18n.scanning
				.replace( '%1$s', String( done ) )
				.replace( '%2$s', String( total ) );
			if ( data.finished ) {
				return;
			}
			if ( 0 === handled ) {
				throw new Error( i18n.scanStalled );
			}
			return runBatches( done );
		} );
	}

	if ( scanBtn ) {
		scanBtn.addEventListener( 'click', function () {
			if ( scanning || scanDone ) {
				return;
			}
			scanning = true;
			scanBtn.disabled = true;
			back.disabled = true;
			progress.hidden = false;
			scanText.textContent = i18n.scanStart;

			runBatches( 0 )
				.then( function () {
					return api( '/onboarding/summary' );
				} )
				.then( function ( response ) {
					var score = response.data ? response.data.score : null;
					scanDone = true;
					progress.value = progress.max;
					scanText.textContent =
						null === score
							? i18n.noScore
							: i18n.scanDone + ' ' + i18n.scoreIs.replace( '%d', String( score ) );
					scoreEl.textContent = null === score ? '-' : String( score );
					summary.hidden = false;
					return save( cfg.total, cfg.total, false, true );
				} )
				.then( function () {
					dashLink.focus();
				} )
				.catch( function ( error ) {
					scanText.textContent = error.message || i18n.error;
					scanBtn.disabled = false;
				} )
				.finally( function () {
					scanning = false;
					back.disabled = false;
				} );
		} );
	}

	show( current, false );
} )();
