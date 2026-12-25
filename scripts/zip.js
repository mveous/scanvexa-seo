/**
 * Packs the plugin into scanvexa-seo.zip in the plugin folder, ready to upload
 * in WordPress. `npm run zip` builds the admin screens first, then runs this.
 * Everything goes in except what .distignore lists.
 */
const fs = require( 'fs' );
const path = require( 'path' );
// Both come with @wordpress/scripts.
const AdmZip = require( 'adm-zip' );
const ignore = require( 'ignore' );

// Also the folder inside the zip: WordPress installs the plugin under this name.
const slug = 'scanvexa-seo';
const root = path.join( __dirname, '..' );
const target = path.join( root, `${ slug }.zip` );
const leftOut = ignore().add( fs.readFileSync( path.join( root, '.distignore' ), 'utf8' ) );

const files = [];
function collect( folder ) {
	for ( const entry of fs.readdirSync( path.join( root, folder ), { withFileTypes: true } ) ) {
		const name = folder + entry.name + ( entry.isDirectory() ? '/' : '' );
		if ( leftOut.ignores( name ) ) {
			continue;
		}
		if ( entry.isDirectory() ) {
			collect( name );
		} else {
			files.push( name );
		}
	}
}
collect( '' );

// A line in .distignore that matches too much must not lead to a broken plugin.
const missing = [
	'scanvexa-seo.php',
	'readme.txt',
	'build/index.js',
	'includes/ai-providers/vendor/wordpress/ai-provider-for-openai/src/Provider/OpenAiProvider.php',
].filter( ( file ) => ! files.includes( file ) );
if ( missing.length ) {
	console.error( `No zip made. The plugin needs these files, but they would be missing:\n${ missing.join( '\n' ) }` );
	process.exit( 1 );
}

const zip = new AdmZip();
for ( const file of files ) {
	zip.addFile( `${ slug }/${ file }`, fs.readFileSync( path.join( root, file ) ) );
}
fs.writeFileSync( target, zip.toBuffer() );
console.log( `${ slug }.zip is ready: ${ files.length } files, ${ Math.round( fs.statSync( target ).size / 1024 ) } KB.` );
