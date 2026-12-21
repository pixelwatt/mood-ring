#!/usr/bin/env node
// Holds a product's copy of Mood Ring to its manifest.
//
//   node <mood-ring checkout>/scripts/check-copy.mjs <folder of the copy>
//
// It fails when the folder or its MANIFEST.sha256 is missing, when a line of the manifest is not
// "<sha256>  <path>" or names a path twice, and when a file in the folder differs from the
// manifest: a file whose hash differs, a file the manifest lists that is missing or is not a
// plain file, and anything in the folder the manifest does not list. Nothing is skipped, not even
// a .DS_Store. A copy changes only through copy-release.mjs.
//
// Exit codes: 0 when the copy matches its manifest, 1 when it does not, 2 for the wrong number of arguments.

import { existsSync, readFileSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { MANIFEST, readManifest, sha256, versionOfHeader, walk } from './release-files.mjs';

const args = process.argv.slice( 2 );

if ( args.length !== 1 ) {
	console.error( 'Usage: node scripts/check-copy.mjs <folder of the copy>' );
	process.exit( 2 );
}

const folder = resolve( args[ 0 ] );

/**
 * Fails: lists each problem and exits with 1.
 *
 * @param {string[]} problems What differs.
 */
function fail( problems ) {
	console.error( problems.map( ( problem ) => `  - ${ problem }` ).join( '\n' ) );
	console.error(
		`\n${ problems.length } problem${ problems.length === 1 ? '' : 's' } in the copy in ${ folder }. ` +
			'A copy changes only through scripts/copy-release.mjs.'
	);
	process.exit( 1 );
}

if ( ! existsSync( folder ) || ! statSync( folder ).isDirectory() ) {
	fail( [ `${ folder } is not a folder.` ] );
}

const found = walk( folder );

if ( found.get( MANIFEST ) !== true ) {
	fail( [ `${ MANIFEST } is missing, or is not a plain file.` ] );
}

const { hashes, problems } = readManifest( readFileSync( join( folder, MANIFEST ), 'utf8' ) );

for ( const [ path, plain ] of found ) {
	if ( path === MANIFEST ) {
		continue;
	}
	if ( ! hashes.has( path ) ) {
		problems.push( `${ path } is not in ${ MANIFEST }.` );
	} else if ( ! plain ) {
		problems.push( `${ path } is not a plain file.` );
	} else if ( sha256( readFileSync( join( folder, path ) ) ) !== hashes.get( path ) ) {
		problems.push( `${ path } differs from ${ MANIFEST }.` );
	}
}
for ( const path of hashes.keys() ) {
	if ( ! found.has( path ) ) {
		problems.push( `${ path } is in ${ MANIFEST } but missing.` );
	}
}

if ( problems.length > 0 ) {
	fail( problems );
}

const entry = join( folder, 'mood-ring.php' );
const version = found.get( 'mood-ring.php' ) ? versionOfHeader( readFileSync( entry, 'utf8' ) ) : '';
console.log( `The copy in ${ folder }${ version ? `, Mood Ring ${ version },` : '' } matches its ${ MANIFEST }: ${ hashes.size } files.` );
