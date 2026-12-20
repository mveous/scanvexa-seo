/** Author archives: on/off (301 when off), indexing and search appearance. */
import { __ } from '@wordpress/i18n';
import { ArchivePage } from '../yoast/archive';

export default function AuthorArchives( { meta } ) {
	const name = __( 'Author name', 'scanvexa-seo' );
	return (
		<ArchivePage
			meta={ meta }
			kind="author"
			enableKey="disable_author_archives"
			noindexKey="noindex_author"
			heading={ __( 'Author archives', 'scanvexa-seo' ) }
			label={ __( 'Enable author archives', 'scanvexa-seo' ) }
			intro={ __(
				'Author archives list the posts of one author. On single-author sites they duplicate the blog page.',
				'scanvexa-seo'
			) }
			url={ `${ window.location.host }/author/…` }
			sample={ { title: name, author: name } }
			featured={ [ 'title', 'author', 'sep', 'sitename', 'page' ] }
		/>
	);
}
