/* Scanvexa SEO - Local SEO tab: media picker and extra special-day rows. */
( function ( $ ) {
	'use strict';

	var cfg = window.scvxLocalSeo || {};
	var frame = null;

	$( '#scvx-local-logo-pick' ).on( 'click', function ( e ) {
		e.preventDefault();
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		if ( ! frame ) {
			frame = wp.media( {
				title: cfg.chooseTitle || 'Choose an image',
				button: { text: cfg.chooseButton || 'Use this image' },
				library: { type: 'image' },
				multiple: false
			} );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				$( '#scvx-local-logo-id' ).val( att.id );
				$( '#scvx-local-logo' ).val( att.url );
				$( '#scvx-local-logo-preview' ).attr( 'src', att.url ).prop( 'hidden', false );
			} );
		}
		frame.open();
	} );

	$( '#scvx-local-logo-clear' ).on( 'click', function ( e ) {
		e.preventDefault();
		$( '#scvx-local-logo-id, #scvx-local-logo' ).val( '' );
		$( '#scvx-local-logo-preview' ).attr( 'src', '' ).prop( 'hidden', true );
	} );

	$( '#scvx-local-logo' ).on( 'input', function () {
		var v = $( this ).val();
		$( '#scvx-local-logo-id' ).val( '' );
		$( '#scvx-local-logo-preview' ).attr( 'src', v ).prop( 'hidden', ! v );
	} );

	$( '#scvx-local-special-add' ).on( 'click', function () {
		var tpl = document.getElementById( 'scvx-local-special-tpl' );
		var next = parseInt( $( this ).attr( 'data-next' ), 10 ) || 0;
		if ( ! tpl ) {
			return;
		}
		var html = tpl.innerHTML.replace( /__INDEX__/g, String( next ) );
		$( '#scvx-local-special tbody' ).append( html );
		$( this ).attr( 'data-next', next + 1 );
	} );
}( jQuery ) );
