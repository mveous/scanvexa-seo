/* Live hints for the product SEO box: flags a preview that is likely to be cut off. */
( function () {
	'use strict';

	function flag() {
		var title = document.getElementById( 'scvx-wc-snippet-title' );
		var desc = document.getElementById( 'scvx-wc-snippet-desc' );
		if ( title ) {
			title.classList.toggle( 'is-long', title.textContent.length > 60 );
		}
		if ( desc ) {
			desc.classList.toggle( 'is-long', desc.textContent.length > 160 );
		}
	}

	// Keep the first line of the preview in step with the product name field.
	function bindTitle() {
		var input = document.getElementById( 'title' );
		var box = document.querySelector( '.scvx-wc-box' );
		var title = document.getElementById( 'scvx-wc-snippet-title' );
		if ( ! input || ! box || ! title ) {
			return;
		}
		var template = box.getAttribute( 'data-title-template' ) || '';
		// Only a plain "%title% ..." template can be previewed without a round trip.
		if ( template.indexOf( '%title%' ) === -1 ) {
			return;
		}
		var last = input.value;
		input.addEventListener( 'input', function () {
			if ( last && title.textContent.indexOf( last ) !== -1 ) {
				title.textContent = title.textContent.replace( last, input.value );
				last = input.value;
			}
			flag();
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		flag();
		bindTitle();
	} );
}() );
