import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { SelectControl } from '@wordpress/components';

/**
 * Choose the main category when a post has several.
 *
 * @param {Object}   props
 * @param {number[]} props.selected Selected category ids.
 * @param {number}   props.value    Current primary category id.
 * @param {Function} props.onChange Receives the new id (0 = automatic).
 */
export default function PrimaryCategory( { selected, value, onChange } ) {
	const all = useSelect(
		( select ) =>
			select( 'core' ).getEntityRecords( 'taxonomy', 'category', {
				per_page: 100,
			} ),
		[]
	);
	const chosen = ( selected || [] ).filter( ( id ) => id > 0 );

	if ( ! all || chosen.length < 2 ) {
		return null;
	}

	const options = all
		.filter( ( term ) => chosen.indexOf( term.id ) !== -1 )
		.map( ( term ) => ( { label: term.name, value: String( term.id ) } ) );

	return (
		<SelectControl
			label={ __( 'Primary category', 'scanvexa-seo' ) }
			help={ __(
				'Used in breadcrumbs and in permalinks that include the category.',
				'scanvexa-seo'
			) }
			value={ String( value || '' ) }
			options={ [
				{ label: __( 'Automatic', 'scanvexa-seo' ), value: '' },
				...options,
			] }
			onChange={ ( v ) => onChange( v ? parseInt( v, 10 ) : 0 ) }
		/>
	);
}
