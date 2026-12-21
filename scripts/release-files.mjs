// Shared by copy-release.mjs and check-copy.mjs: what a release holds, the versions it may
// carry, and the manifest that a copy carries.

import { createHash } from 'node:crypto';
import { lstatSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

/**
 * The parts of this repository that a release holds, and nothing else: the PHP, the compiled
 * stylesheet, the Sass source, the token files and the licence. A product's copy holds the same
 * files, and its manifest.
 */
export const PARTS = [ 'mood-ring.php', 'src', 'dist', 'scss', 'tokens', 'LICENSE' ];

/** The file in a copy that lists every other file of it with its hash. */
export const MANIFEST = 'MANIFEST.sha256';

/**
 * The versions the loader accepts, as `mood-ring.php` states them: three numbers, the first 0 or
 * 1, then at most -alpha, -beta or -rc and a number, and no number with a leading zero. It is
 * the loader's own pattern, which can never widen within major 1.
 */
export const VERSION = /^[01]\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-(?:alpha|beta|rc)\.?(?:0|[1-9]\d*))?$/;

/**
 * The version a tag names, or null when the tag is not `v` and a version the loader accepts.
 *
 * @param {string} tag A tag, such as v1.4.0.
 * @return {string|null} The version, such as 1.4.0.
 */
export function versionOfTag( tag ) {
	if ( ! tag.startsWith( 'v' ) ) {
		return null;
	}
	const version = tag.slice( 1 );
	return VERSION.test( version ) ? version : null;
}

/**
 * The Version header of an entry file, read as WordPress's get_file_data() reads it: from the
 * first 8 KB, the first line that names it, trimmed, and cut at the end of a comment.
 *
 * @param {string} source The entry file.
 * @return {string} The version, or an empty string when the file states none.
 */
export function versionOfHeader( source ) {
	const head = source.slice( 0, 8192 ).replace( /\r/g, '\n' );
	const match = head.match( /^(?:[ \t]*<\?php)?[ \t/*#@]*Version:(.*)$/im );
	return match ? match[ 1 ].replace( /\s*(?:\*\/|\?>).*/, '' ).trim() : '';
}

/**
 * Whether a path, relative to the root of this repository, belongs to a release.
 *
 * @param {string} path A path with forward slashes.
 * @return {boolean} True when it is one of the parts or inside one.
 */
export function inRelease( path ) {
	return PARTS.some( ( part ) => path === part || path.startsWith( part + '/' ) );
}

/**
 * A manifest: one "<sha256>  <path>" line for each file, sorted by path.
 *
 * @param {Map<string, Buffer>} files Each file's path, relative to the copy, and its bytes.
 * @return {string} The manifest.
 */
export function manifest( files ) {
	return [ ...files.keys() ]
		.sort( ( a, b ) => ( a < b ? -1 : a > b ? 1 : 0 ) )
		.map( ( path ) => `${ sha256( files.get( path ) ) }  ${ path }\n` )
		.join( '' );
}

/**
 * Reads a manifest back.
 *
 * @param {string} text A manifest.
 * @return {{ hashes: Map<string, string>, problems: string[] }} Each path's hash, and each line that is not one.
 */
export function readManifest( text ) {
	const hashes = new Map();
	const problems = [];
	const lines = text.split( '\n' );
	if ( lines[ lines.length - 1 ] === '' ) {
		lines.pop();
	}
	lines.forEach( ( line, index ) => {
		const match = line.match( /^([0-9a-f]{64}) {2}(.+)$/ );
		if ( ! match ) {
			problems.push( `Line ${ index + 1 } of ${ MANIFEST } is not "<sha256>  <path>": ${ JSON.stringify( line ) }` );
		} else if ( hashes.has( match[ 2 ] ) ) {
			problems.push( `${ match[ 2 ] } is listed twice in ${ MANIFEST }.` );
		} else {
			hashes.set( match[ 2 ], match[ 1 ] );
		}
	} );
	return { hashes, problems };
}

/**
 * The SHA-256 of some bytes, in hex.
 *
 * @param {Buffer} bytes The bytes.
 * @return {string} The hash.
 */
export function sha256( bytes ) {
	return createHash( 'sha256' ).update( bytes ).digest( 'hex' );
}

/**
 * Everything in a folder that is not a folder, as paths relative to it with forward slashes,
 * each marked as a plain file or not. A link is listed and never followed. Nothing is skipped.
 *
 * @param {string} dir  The folder.
 * @param {string} base The path of dir relative to the folder walked first.
 * @return {Map<string, boolean>} Each path, and whether it is a plain file.
 */
export function walk( dir, base = '' ) {
	const found = new Map();
	for ( const name of readdirSync( dir ).sort() ) {
		const path = base ? `${ base }/${ name }` : name;
		const stat = lstatSync( join( dir, name ) );
		if ( stat.isDirectory() ) {
			for ( const [ inner, plain ] of walk( join( dir, name ), path ) ) {
				found.set( inner, plain );
			}
		} else {
			found.set( path, stat.isFile() );
		}
	}
	return found;
}
