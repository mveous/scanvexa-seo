/** Date archives: on/off (301 when off), indexing and search appearance. */
import { __ } from '@wordpress/i18n';
import { ArchivePage } from '../yoast/archive';

export default function DateArchives( { meta } ) {
	const month = new Date().toLocaleDateString( undefined, { month: 'long', year: 'numeric' } );
	return (
		<ArchivePage
			meta={ meta }
			kind="date"
			enableKey="disable_date_archives"
			noindexKey="noindex_date"
			heading={ __( 'Date archives template', 'scanvexa-seo' ) }
			intro={ __( 'Applies to the pages that list posts by year, month or day.', 'scanvexa-seo' ) }
			url={ `${ window.location.host }/${ new Date().getFullYear() }/…` }
			sample={ { title: month } }
			featured={ [ 'title', 'sep', 'sitename', 'page' ] }
		/>
	);
}
