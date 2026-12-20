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
			heading={ __( 'Date archives', 'scanvexa-seo' ) }
			label={ __( 'Enable date archives', 'scanvexa-seo' ) }
			intro={ __(
				'Date archives list posts by month and year. Most sites do not need them in search results.',
				'scanvexa-seo'
			) }
			url={ `${ window.location.host }/${ new Date().getFullYear() }/…` }
			sample={ { title: month } }
			featured={ [ 'title', 'sep', 'sitename', 'page' ] }
		/>
	);
}
