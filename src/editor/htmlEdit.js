/**
 * Pure helpers for safely editing block HTML. No WordPress dependencies.
 */

export function escapeRegExp( value ) {
	return value.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
}

export function escapeHtml( value ) {
	return value
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' );
}

/**
 * Replace the first match of `find` that sits in plain text (never inside a
 * tag, and, when `skipLinks` is set, never inside an existing link).
 * Returns the new HTML, or null if there was no safe match.
 *
 * @param {string}   html            Block HTML.
 * @param {string}   find            Text to find.
 * @param {Function} makeReplacement Receives the matched text, returns HTML.
 * @param {boolean}  skipLinks       Skip text inside <a>.
 */
export function replaceInHtml( html, find, makeReplacement, skipLinks ) {
	const parts = html.split( /(<[^>]+>)/ );
	let inLink = 0;
	const pattern = new RegExp( escapeRegExp( find ), 'i' );
	const encoded = escapeHtml( find );
	const encodedPattern =
		encoded !== find ? new RegExp( escapeRegExp( encoded ), 'i' ) : null;

	for ( let i = 0; i < parts.length; i++ ) {
		const part = parts[ i ];

		if ( part.charAt( 0 ) === '<' ) {
			if ( /^<a[\s>]/i.test( part ) ) {
				inLink++;
			} else if ( /^<\/a>/i.test( part ) ) {
				inLink = Math.max( 0, inLink - 1 );
			}
			continue;
		}
		if ( skipLinks && inLink > 0 ) {
			continue;
		}

		// Text nodes hold entities (&amp;), so also try the encoded form.
		const match =
			part.match( pattern ) ||
			( encodedPattern ? part.match( encodedPattern ) : null );
		if ( match ) {
			parts[ i ] =
				part.slice( 0, match.index ) +
				makeReplacement( match[ 0 ] ) +
				part.slice( match.index + match[ 0 ].length );
			return parts.join( '' );
		}
	}

	return null;
}

/**
 * Trim words that are identical at the start and end of a fix, leaving only
 * what actually changed. Returns null when that is too short to locate safely.
 *
 * @param {string} find    Original phrase.
 * @param {string} replace Corrected phrase.
 */
export function narrowFix( find, replace ) {
	const a = find.split( /\s+/ );
	const b = replace.split( /\s+/ );

	while ( a.length && b.length && a[ 0 ] === b[ 0 ] ) {
		a.shift();
		b.shift();
	}
	while ( a.length && b.length && a[ a.length - 1 ] === b[ b.length - 1 ] ) {
		a.pop();
		b.pop();
	}

	const from = a.join( ' ' );
	return from.length >= 4 ? { find: from, replace: b.join( ' ' ) } : null;
}
