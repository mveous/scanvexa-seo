/**
 * Fill in the %variables% of a title or description template. Same rules as
 * Variables::replace() in PHP, so the preview shows what the page will print.
 */
const COMMON_SEPARATORS = [ '-', '–', '—', ':', '·', '•', '*', '⋆', '|', '~', '«', '»', '>', '<' ];
const STAND_IN = String.fromCharCode( 31 ); // Marks a free-text separator, which could also be part of a title.

export default function fillTemplate( template, vars ) {
	const sep = vars.sep || '';
	const mark = ! sep || COMMON_SEPARATORS.includes( sep ) ? sep : STAND_IN;
	const values = { ...vars, sep: mark };
	const text = template
		.replace( /%%?([a-z_]+)%%?/gi, ( all, name ) => values[ name.toLowerCase() ] ?? all )
		.replace( /\s+/g, ' ' )
		.trim();
	if ( ! mark ) {
		return text;
	}

	// An empty variable leaves its separator behind: join doubles, drop those at the ends.
	const quoted = mark.replace( /[*|]/g, '\\$&' );
	return text
		.replace( new RegExp( `(?:\\s*${ quoted }\\s*){2,}`, 'g' ), ` ${ mark } ` )
		.replace( new RegExp( `^\\s*${ quoted }\\s*|\\s*${ quoted }\\s*$`, 'g' ), '' )
		.trim()
		.split( mark )
		.join( sep );
}
