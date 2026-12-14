import { __ } from '@wordpress/i18n';
import { ArchivePage } from '../yoast/archive';

export default function DateArchives( { meta } ) {
	return <ArchivePage meta={ meta } kind="date" enableKey="disable_date_archives" noindexKey="noindex_date" label={ __( 'Enable date archives', 'scanvexa-seo' ) } intro={ __( 'Date archives list posts by month and year. Most sites do not need them in search results.', 'scanvexa-seo' ) } />;
}
