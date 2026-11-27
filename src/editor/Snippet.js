import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import config from './config';

function truncate( text, limit ) {
	return text.length > limit
		? text.slice( 0, Math.max( 0, limit - 1 ) ).replace( /\s+$/, '' ) + '…'
		: text;
}

/**
 * Length meter: a bar plus a text verdict ("52 / 60 - Good length").
 *
 * @param {Object} props
 * @param {string} props.value Current text.
 * @param {number} props.limit Max good length.
 * @param {number} props.min   Min good length.
 * @param {number} props.extra Headroom above the limit on the meter.
 * @param {string} props.label Accessible label.
 */
export function LengthMeter( { value, limit, min, extra, label } ) {
	const len = value.length;
	let verdict;
	let tone = 'good';

	if ( 0 === len ) {
		verdict = __( 'Empty', 'scanvexa-seo' );
		tone = 'empty';
	} else if ( len > limit ) {
		verdict = __( 'Too long, may be cut off', 'scanvexa-seo' );
		tone = 'bad';
	} else if ( len < min ) {
		verdict = __( 'Short', 'scanvexa-seo' );
		tone = 'warn';
	} else {
		verdict = __( 'Good length', 'scanvexa-seo' );
	}
	const pct = Math.min( 100, Math.round( ( len / ( limit + extra ) ) * 100 ) );

	return (
		<div className={ 'scvx-length scvx-length--' + tone }>
			<div
				className="scvx-length__bar"
				role="meter"
				aria-label={ label }
				aria-valuemin={ 0 }
				aria-valuemax={ limit + extra }
				aria-valuenow={ len }
				aria-valuetext={ len + ' / ' + limit + ', ' + verdict }
			>
				<span style={ { width: pct + '%' } } />
			</div>
			<span className="scvx-length__text">
				{ len + ' / ' + limit + ' - ' + verdict }
			</span>
		</div>
	);
}

/**
 * Google-style search result preview built from the current (unsaved) values.
 *
 * @param {Object} props
 * @param {string} props.title       SEO title.
 * @param {string} props.description Meta description.
 */
export default function Snippet( { title: seoTitle, description } ) {
	const info = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		return {
			postTitle: editor.getEditedPostAttribute( 'title' ) || '',
			excerpt: editor.getEditedPostAttribute( 'excerpt' ) || '',
			link:
				( editor.getPermalink && editor.getPermalink() ) ||
				editor.getEditedPostAttribute( 'link' ) ||
				'',
		};
	}, [] );

	const title = seoTitle || info.postTitle || __( '(No title yet)', 'scanvexa-seo' );
	const desc = description || info.excerpt;
	let host = '';
	let path = '';
	try {
		const url = new URL( info.link || window.location.origin );
		host = url.host;
		path = url.pathname
			.replace( /\/$/, '' )
			.split( '/' )
			.filter( Boolean )
			.join( ' › ' );
	} catch ( e ) {
		host = window.location.host;
	}

	return (
		<div className="scvx-snippet">
			<span className="scvx-snippet__label">
				{ __( 'Search result preview', 'scanvexa-seo' ) }
			</span>
			<div
				className="scvx-snippet__card"
				aria-label={ __( 'Search result preview', 'scanvexa-seo' ) }
				role="group"
			>
				<div className="scvx-snippet__url">
					<span className="scvx-snippet__host">{ host }</span>
					{ path && (
						<span className="scvx-snippet__path">{ ' › ' + path }</span>
					) }
				</div>
				<div className="scvx-snippet__title">
					{ truncate( title, config.titleLimit || 60 ) }
				</div>
				<div className={ 'scvx-snippet__desc' + ( desc ? '' : ' is-empty' ) }>
					{ desc
						? truncate( desc, config.descriptionLimit || 160 )
						: __(
								'No description. Search engines will pick text from the page.',
								'scanvexa-seo'
						  ) }
				</div>
			</div>
			{ ! seoTitle && (
				<span className="scvx-snippet__note">
					{ __( 'Using the post title until you write an SEO title.', 'scanvexa-seo' ) }
				</span>
			) }
		</div>
	);
}
