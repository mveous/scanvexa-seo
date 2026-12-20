/**
 * Serialised build. Several people/agents may run `npm run build`; wp-scripts
 * empties build/ first, so two overlapping builds would delete each other's
 * files. This takes a lock directory, builds, and releases it.
 */
const { spawnSync } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );

const lock = path.join( __dirname, '..', '.build.lock' );
const started = Date.now();

function acquire() {
	for (;;) {
		try {
			fs.mkdirSync( lock );
			return;
		} catch ( error ) {
			if ( error.code !== 'EEXIST' ) {
				throw error;
			}
			// A lock older than 5 minutes is from a crashed build.
			if ( Date.now() - fs.statSync( lock ).mtimeMs > 300000 ) {
				fs.rmdirSync( lock );
				continue;
			}
			if ( Date.now() - started > 240000 ) {
				console.error( 'Timed out waiting for another build to finish.' );
				process.exit( 2 );
			}
			Atomics.wait( new Int32Array( new SharedArrayBuffer( 4 ) ), 0, 0, 1000 );
		}
	}
}

acquire();
let status = 1;
try {
	const script = require.resolve( '@wordpress/scripts/bin/wp-scripts.js' );
	const result = spawnSync(
		process.execPath,
		[
			script,
			'build',
			'--webpack-src-dir=src',
			'--output-path=build',
			...process.argv.slice( 2 ),
		],
		{ stdio: 'inherit' }
	);
	status = result.status === null ? 1 : result.status;
} finally {
	fs.rmdirSync( lock );
}
process.exit( status );
