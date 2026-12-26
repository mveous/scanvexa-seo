import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import config from './config';
import fillTemplate from './template';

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

function plain( html ) {
	const text = new window.DOMParser().parseFromString( html, 'text/html' ).body.textContent;
	return text.replace( /\s+/g, ' ' ).trim();
}

function firstWords( text, count ) {
	const words = text.split( ' ' );
	return words.length > count ? words.slice( 0, count ).join( ' ' ) + '…' : text;
}

/**
 * The title and description the page will print: the unsaved SEO fields or,
 * while they are empty, the templates from Settings.
 *
 * @param {string} seoTitle       SEO title field.
 * @param {string} seoDescription Meta description field.
 */
export function usePreview( seoTitle, seoDescription ) {
	const post = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		return {
			title: editor.getEditedPostAttribute( 'title' ) || '',
			excerpt: editor.getEditedPostAttribute( 'excerpt' ) || '',
		};
	}, [] );
	const { title, description, vars } = config.preview || { title: '%title%', description: '', vars: {} };
	const values = {
		...vars,
		title: plain( post.title ) || __( '(No title yet)', 'scanvexa-seo' ),
		excerpt: firstWords( plain( post.excerpt ), 30 ) || vars.excerpt || '',
	};

	return {
		title: fillTemplate( seoTitle || title, values ),
		description: fillTemplate( seoDescription || description || '%excerpt%', values ),
	};
}

/**
 * Google-style search result preview.
 *
 * @param {Object}  props
 * @param {string}  props.title       Title from usePreview().
 * @param {string}  props.description Description from usePreview().
 * @param {boolean} props.isAutomatic Whether the SEO title field is empty.
 */
export default function Snippet( { title, description: desc, isAutomatic } ) {
	const link = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		return ( editor.getPermalink && editor.getPermalink() ) || editor.getEditedPostAttribute( 'link' ) || '';
	}, [] );

	let host = '';
	let path = '';
	try {
		const url = new URL( link || window.location.origin );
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
			{ isAutomatic && (
				<span className="scvx-snippet__note">
					{ __( 'This title comes from your title template until you write an SEO title.', 'scanvexa-seo' ) }
				</span>
			) }
		</div>
	);
}
