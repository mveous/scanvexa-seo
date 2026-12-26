( function () {
	'use strict';

	const editor = window.inlineEditPost;
	if ( ! editor ) {
		return;
	}

	// WordPress clones the Quick Edit template before Scanvexa fills its fields.
	const edit = editor.edit;
	editor.edit = function ( item ) {
		const postId = typeof item === 'object' ? this.getId( item ) : item;
		const result = edit.apply( this, arguments );
		const rowData = document.getElementById( 'inline_' + postId )?.querySelector( '[data-scvx-quick-edit]' );
		const seo = document.getElementById( 'edit-' + postId )?.querySelector( '.scvx-quick-edit' );
		if ( ! seo || ! rowData?.dataset.scvxQuickEdit ) {
			return result;
		}

		const values = JSON.parse( rowData.dataset.scvxQuickEdit );
		for ( const field of seo.querySelectorAll( '[data-scvx-field]' ) ) {
			field.value = values[ field.dataset.scvxField ];
		}

		// Custom JSON-LD takes precedence over the article type selector.
		const schema = seo.querySelector( '[data-scvx-field="schema_type"]' );
		if ( ! schema ) {
			// Reserved for editors: the field is not on this form.
		} else if ( values.custom_schema ) {
			schema.querySelector( 'option[value="custom"]' ).hidden = false;
			schema.value = 'custom';
			schema.disabled = true;
			seo.querySelector( '[data-scvx-custom-schema]' ).hidden = false;
		} else if ( schema.selectedIndex < 0 ) {
			schema.value = '';
		}

		// Keep Enter available for newlines in the description. WordPress normally submits on Enter.
		seo.querySelector( 'textarea' ).addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Enter' ) {
				event.stopPropagation();
			}
		} );

		seo.disabled = false;
		seo.hidden = false;
		return result;
	};
} )();
