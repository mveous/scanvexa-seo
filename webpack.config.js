/**
 * Two entry points:
 *  - index  (src/index.js)  the admin app; every src/screens/<id>/ becomes a lazy chunk.
 *  - editor (src/editor/index.js)  the block-editor sidebar, only if that file exists.
 * React and all @wordpress/* packages are externals (WordPress provides them).
 */
const fs = require( 'fs' );
const path = require( 'path' );
const defaults = require( '@wordpress/scripts/config/webpack.config' );

const entry = { index: path.resolve( __dirname, 'src/index.js' ) };
const editor = path.resolve( __dirname, 'src/editor/index.js' );
if ( fs.existsSync( editor ) ) {
	entry.editor = editor;
}

module.exports = { ...defaults, entry };
