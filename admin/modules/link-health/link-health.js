( function () {
	'use strict';

	// Keep only one inline form (fix / redirect) open at a time.
	document.addEventListener( 'DOMContentLoaded', function () {
		var all = document.querySelectorAll( '.scvx-lh-details' );
		all.forEach( function ( item ) {
			item.addEventListener( 'toggle', function () {
				if ( ! item.open ) {
					return;
				}
				all.forEach( function ( other ) {
					if ( other !== item ) {
						other.open = false;
					}
				} );
				var input = item.querySelector( 'input[type="text"]' );
				if ( input ) {
					input.focus();
				}
			} );
		} );
	} );
}() );
