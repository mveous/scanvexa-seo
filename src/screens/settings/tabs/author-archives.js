import { __ } from '@wordpress/i18n';
import { ArchivePage } from '../yoast/archive';

export default function AuthorArchives( { meta } ) {
	return <ArchivePage meta={ meta } kind="author" enableKey="disable_author_archives" noindexKey="noindex_author" label={ __( 'Enable author archives', 'scanvexa-seo' ) } intro={ __( 'Author archives list the posts of one author. On single-author sites they duplicate the blog page.', 'scanvexa-seo' ) } />;
}
