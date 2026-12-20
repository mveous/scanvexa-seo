/**
 * FAQ and How-to blocks. Plain WordPress globals; the front end is rendered by PHP.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { RichText, useBlockProps } = wp.blockEditor;
	const { TextControl, Button } = wp.components;
	const { __, sprintf } = wp.i18n;
	const D = 'scanvexa-seo';

	function Rows( { items, onChange, titleLabel, textLabel, addLabel } ) {
		const rows = items.length ? items : [ { title: '', text: '' } ];
		const set = ( i, key, value ) =>
			onChange( rows.map( ( r, n ) => ( n === i ? { ...r, [ key ]: value } : r ) ) );
		const move = ( i, by ) => {
			const next = [ ...rows ];
			[ next[ i ], next[ i + by ] ] = [ next[ i + by ], next[ i ] ];
			onChange( next );
		};
		return el(
			'div',
			null,
			rows.map( ( row, i ) =>
				el(
					'div',
					{
						key: i,
						style: {
							borderBottom: '1px solid #dcdcde',
							paddingBottom: 12,
							marginBottom: 12,
						},
					},
					el( TextControl, {
						label: sprintf( titleLabel, i + 1 ),
						value: row.title || '',
						onChange: ( v ) => set( i, 'title', v ),
					} ),
					el( RichText, {
						tagName: 'div',
						multiline: false,
						value: row.text || '',
						placeholder: textLabel,
						'aria-label': textLabel,
						onChange: ( v ) => set( i, 'text', v ),
					} ),
					el(
						Button,
						{ variant: 'tertiary', disabled: i === 0, onClick: () => move( i, -1 ) },
						__( 'Move up', D )
					),
					el(
						Button,
						{
							variant: 'tertiary',
							disabled: i === rows.length - 1,
							onClick: () => move( i, 1 ),
						},
						__( 'Move down', D )
					),
					el(
						Button,
						{
							variant: 'tertiary',
							isDestructive: true,
							onClick: () => onChange( rows.filter( ( r, n ) => n !== i ) ),
						},
						__( 'Remove', D )
					)
				)
			),
			el(
				Button,
				{
					variant: 'secondary',
					onClick: () => onChange( [ ...rows, { title: '', text: '' } ] ),
				},
				addLabel
			)
		);
	}

	wp.blocks.registerBlockType( 'scanvexa-seo/faq', {
		apiVersion: 3,
		title: __( 'Scanvexa FAQ', D ),
		description: __( 'Questions and answers with FAQ structured data.', D ),
		category: 'widgets',
		icon: 'editor-help',
		attributes: { items: { type: 'array', default: [] } },
		edit: ( { attributes, setAttributes } ) =>
			el(
				'div',
				useBlockProps(),
				el( 'strong', null, __( 'FAQ', D ) ),
				el( Rows, {
					items: attributes.items,
					onChange: ( items ) => setAttributes( { items } ),
					titleLabel: /* translators: %d: number */ __( 'Question %d', D ),
					textLabel: __( 'Answer', D ),
					addLabel: __( 'Add question', D ),
				} )
			),
		save: () => null,
	} );

	wp.blocks.registerBlockType( 'scanvexa-seo/how-to', {
		apiVersion: 3,
		title: __( 'Scanvexa How-to', D ),
		description: __( 'Numbered steps with How-to structured data.', D ),
		category: 'widgets',
		icon: 'editor-ol',
		attributes: {
			name: { type: 'string', default: '' },
			items: { type: 'array', default: [] },
		},
		edit: ( { attributes, setAttributes } ) =>
			el(
				'div',
				useBlockProps(),
				el( 'strong', null, __( 'How-to', D ) ),
				el( TextControl, {
					label: __( 'Title of the how-to', D ),
					help: __( 'Empty uses the post title.', D ),
					value: attributes.name,
					onChange: ( name ) => setAttributes( { name } ),
				} ),
				el( Rows, {
					items: attributes.items,
					onChange: ( items ) => setAttributes( { items } ),
					titleLabel: /* translators: %d: number */ __( 'Step %d', D ),
					textLabel: __( 'What to do in this step', D ),
					addLabel: __( 'Add step', D ),
				} )
			),
		save: () => null,
	} );
} )( window.wp );
