/** Format archives: posts grouped by post format (gallery, video, ...). */
import { __ } from '@wordpress/i18n';

import { useSection } from '../useSection';
import { ArchiveCard } from '../yoast/archive';

const asMap = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );

export default function FormatArchives( { meta } ) {
	const s = useSection( 'titles' );
	const v = s.values || {};
	const tpl = asMap( v.taxonomies ).post_format || {};
	const hidden = ( v.noindex_taxonomies || [] ).includes( 'post_format' );
	const gallery = __( 'Gallery', 'scanvexa-seo' );

	return (
		<ArchiveCard
			state={ s }
			meta={ meta }
			heading={ __( 'Post formats template', 'scanvexa-seo' ) }
			intro={ __(
				'Applies to the pages that list posts by format, such as galleries or videos.',
				'scanvexa-seo'
			) }
			enabled={ ! v.disable_format_archives }
			setEnabled={ ( on ) => s.setValue( 'disable_format_archives', ! on ) }
			shown={ ! hidden }
			setShown={ ( on ) => {
				const rest = ( v.noindex_taxonomies || [] ).filter( ( x ) => x !== 'post_format' );
				s.setValue( 'noindex_taxonomies', on ? rest : [ ...rest, 'post_format' ] );
			} }
			title={ tpl.title || '' }
			description={ tpl.description || '' }
			placeholder="%term% %sep% %sitename%"
			onTemplate={ ( field, value ) =>
				s.setValue( 'taxonomies', {
					...asMap( v.taxonomies ),
					post_format: { title: '', description: '', ...tpl, [ field ]: value },
				} )
			}
			url={ `${ window.location.host }/type/gallery/` }
			sample={ { term: gallery, title: gallery, term_description: '' } }
			featured={ [ 'term', 'sep', 'sitename', 'term_description' ] }
		/>
	);
}
