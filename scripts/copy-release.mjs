#!/usr/bin/env node
// Copies a tagged release of Mood Ring into a product.
//
//   node <mood-ring checkout>/scripts/copy-release.mjs <tag> <folder of the copy>
//
// The checkout is the one this script sits in. It must be a clean copy of the tag: HEAD is the
// tagged commit, and git status shows nothing, untracked files included even where git's
// configuration hides them. Files git ignores do not count. The tag is `v` and a
// version the loader accepts, such as v1.4.0 or v1.4.0-beta.2, and that version must be the one
// the Version header of mood-ring.php states at the tag.
//
// Only the files git tracks at the tag are copied, from the parts a release holds (PARTS in
// release-files.mjs). Then MANIFEST.sha256 is written beside them, and check-copy.mjs holds the
// copy to it. The copy's version is the header of its own mood-ring.php: no other file states it.
//
// The folder may be missing, hold no file, or be an earlier copy: its manifest lists every other
// file in it, and lists mood-ring.php. Files of an earlier copy that this release lacks are
// removed. Any other folder is refused, and so is one with an empty folder where the release has a
// file. Every refusal comes before anything is written.
//
// Exit codes: 0 when the copy is written, 1 when it is refused, 2 for the wrong number of arguments.

import { execFileSync } from 'node:child_process';
import { existsSync, lstatSync, mkdirSync, readdirSync, readFileSync, realpathSync, rmdirSync, statSync, unlinkSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { MANIFEST, PARTS, emptyFolders, inRelease, manifest, readManifest, versionOfHeader, versionOfTag, walk } from './release-files.mjs';

const args = process.argv.slice( 2 );

if ( args.length !== 2 ) {
	console.error( 'Usage: node scripts/copy-release.mjs <tag> <folder of the copy>' );
	process.exit( 2 );
}

const [ tag, folderArg ] = args;
const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const target = resolve( folderArg );

/**
 * Refuses: says why, writes nothing and exits with 1.
 *
 * @param {string} message Why.
 */
function refuse( message ) {
	console.error( `${ message }\nNothing was written.` );
	process.exit( 1 );
}

/**
 * Reads objects from git, all in one process.
 *
 * @param {string[]} objects The objects' names.
 * @return {Array<Buffer|null>} Each object's bytes, in the same order, or null for one git cannot read.
 */
function readBlobs( objects ) {
	const out = git( [ 'cat-file', '--batch' ], Buffer.from( objects.map( ( object ) => `${ object }\n` ).join( '' ) ) );
	let at = 0;
	return objects.map( ( object ) => {
		// Each object is "<name> blob <size>", a newline, its bytes and a newline. For one git
		// lacks there is one line that says so. When git stops early, nothing follows.
		const end = out === null ? -1 : out.indexOf( '\n', at );
		if ( end === -1 ) {
			return null;
		}
		const [ name, type, size ] = out.toString( 'utf8', at, end ).split( ' ' );
		at = end + 1;
		if ( name !== object || type !== 'blob' ) {
			return null;
		}
		const bytes = out.subarray( at, at + Number( size ) );
		at += Number( size ) + 1;
		return bytes;
	} );
}

/**
 * Runs git in the checkout.
 *
 * @param {string[]} gitArgs The arguments.
 * @param {Buffer}   [input] What git reads on its standard input. The output is then bytes.
 * @return {string|Buffer|null} The output, trimmed when it is text, or null when git fails.
 */
function git( gitArgs, input ) {
	try {
		const out = execFileSync( 'git', [ '-C', root, ...gitArgs ], {
			encoding: input === undefined ? 'utf8' : 'buffer',
			input,
			maxBuffer: Infinity,
			stdio: [ input === undefined ? 'ignore' : 'pipe', 'pipe', 'ignore' ],
		} );
		return input === undefined ? out.trim() : out;
	} catch {
		return null;
	}
}

/**
 * Writes a file of the copy as a new file, never through a link. The earlier copy's plain file at
 * the path is removed first, because it may be a hard link to a file outside the folder. The "wx"
 * flag then fails when anything is at the path, a link that points at nothing included.
 *
 * @param {string}        path  The file, relative to the copy.
 * @param {Buffer|string} bytes What it holds.
 */
function writeNew( path, bytes ) {
	const file = join( target, path );
	if ( found.get( path ) ) {
		unlinkSync( file );
	}
	writeFileSync( file, bytes, { flag: 'wx' } );
}

// 1. The tag's form, before git is asked anything.
const version = versionOfTag( tag );
if ( version === null ) {
	refuse(
		`"${ tag }" is not a tag of a release. A tag is v and a version the loader accepts: three numbers, the first 0 or 1, ` +
			'then at most -alpha, -beta or -rc and a number, with no leading zero, such as v1.4.0, v1.4.0-beta2 or v1.4.0-beta.2.'
	);
}

// 2. The checkout is a clean copy of that tag.
const top = git( [ 'rev-parse', '--show-toplevel' ] );
if ( top === null || realpathSync( top ) !== realpathSync( root ) ) {
	refuse( `${ root } is not a git checkout of Mood Ring.` );
}
const tagged = git( [ 'rev-parse', '--verify', '--quiet', `refs/tags/${ tag }^{commit}` ] );
if ( ! tagged ) {
	refuse( `The checkout in ${ root } has no tag ${ tag }.` );
}
const head = git( [ 'rev-parse', '--verify', '--quiet', 'HEAD' ] );
const status = git( [ 'status', '--porcelain', '--untracked-files=normal' ] );
if ( head !== tagged || status !== '' ) {
	const where = head === tagged ? `at ${ tag }` : `at ${ head ? head.slice( 0, 12 ) : 'no commit' }, not at ${ tag }`;
	const dirty = status === '' ? '' : ', and git status shows changes';
	refuse( `The checkout in ${ root } is not a clean copy of ${ tag }. It is ${ where }${ dirty }.` );
}

// 3. The files git tracks at the tag, in the parts a release holds. Nothing else is read.
const listing = git( [ 'ls-tree', '-r', '-z', '--full-tree', tagged ] );
if ( listing === null ) {
	refuse( `git could not list the files of ${ tag }.` );
}
const objects = new Map();
for ( const entry of listing.split( '\0' ).filter( Boolean ) ) {
	const tab = entry.indexOf( '\t' );
	const meta = entry.slice( 0, tab );
	const path = entry.slice( tab + 1 );
	const [ mode, , object ] = meta.split( ' ' );
	if ( ! inRelease( path ) ) {
		continue;
	}
	if ( mode !== '100644' && mode !== '100755' ) {
		refuse( `${ path } at ${ tag } is not a plain file, so it cannot be copied.` );
	}
	objects.set( path, object );
}
const blobs = readBlobs( [ ...objects.values() ] );
const files = new Map();
for ( const [ index, path ] of [ ...objects.keys() ].entries() ) {
	const bytes = blobs[ index ];
	if ( bytes === null ) {
		refuse( `git could not read ${ path } at ${ tag }.` );
	}
	files.set( path, bytes );
}
for ( const part of PARTS ) {
	if ( ! [ ...files.keys() ].some( ( path ) => path === part || path.startsWith( part + '/' ) ) ) {
		refuse( `${ tag } holds no ${ part }.` );
	}
}

// 4. The version the tag names is the one the release states.
const stated = versionOfHeader( files.get( 'mood-ring.php' ) );
if ( stated !== version ) {
	refuse( `The tag ${ tag } names ${ version }, but the Version header of mood-ring.php at that tag states "${ stated }".` );
}

// 5. The folder is missing, holds no file, or is an earlier copy.
let found = new Map();
// A link that points at nothing is there, though existsSync() says no of it.
if ( lstatSync( target, { throwIfNoEntry: false } ) ) {
	if ( ! existsSync( target ) || ! statSync( target ).isDirectory() ) {
		refuse( `${ target } is not a folder.` );
	}
	found = walk( target );
	const inTheWay = [];
	if ( found.size > 0 ) {
		// A manifest that does not list mood-ring.php is some other tool's, and vouches for nothing.
		let listed = new Map();
		if ( found.get( MANIFEST ) !== true ) {
			inTheWay.push( `${ MANIFEST } (missing, or not a plain file)` );
		} else {
			listed = readManifest( readFileSync( join( target, MANIFEST ), 'utf8' ) ).hashes;
			if ( ! listed.has( 'mood-ring.php' ) ) {
				inTheWay.push( `${ MANIFEST } (does not list mood-ring.php)` );
				listed = new Map();
			}
		}
		inTheWay.push( ...[ ...found.keys() ].filter( ( path ) => path !== MANIFEST && ! listed.has( path ) ) );
	}
	// An empty folder is never removed, so one at the path of a file this release writes, or
	// inside a folder at that path, would stop the write half way.
	const empty = emptyFolders( target );
	for ( const path of [ ...files.keys(), MANIFEST ] ) {
		if ( empty.some( ( folder ) => folder === path || folder.startsWith( path + '/' ) ) ) {
			inTheWay.push( `${ path } (an empty folder, or one that holds an empty folder, where the release has a file)` );
		}
	}
	if ( inTheWay.length > 0 ) {
		refuse(
			`${ target } cannot take the copy. It may be missing, hold no file, or be an earlier copy of Mood Ring: ` +
				`one whose ${ MANIFEST } lists mood-ring.php and every other file in it. In the way:\n` +
				inTheWay.map( ( path ) => `  - ${ path }` ).join( '\n' )
		);
	}
}

// 6. Write. Only what the walk found inside the folder is ever removed, whatever the earlier
// manifest says. Files of the earlier copy that this release lacks go first, with any folder
// they leave empty, and so does anything in it that is not a plain file, such as a link, so that
// no write can follow one out of the folder. Then the release's files, and the manifest last, so
// that a copy cut short fails its check.
//
// A path is removed with unlinkSync(), which takes away the name and never looks at what a link
// points at. rmSync() does look, on some versions of Node: there it leaves a link to nothing in
// place, and throws at a link to a folder.
for ( const [ path, plain ] of found ) {
	if ( path === MANIFEST || ( plain && files.has( path ) ) ) {
		continue;
	}
	unlinkSync( join( target, path ) );
	for ( let dir = dirname( join( target, path ) ); dir !== target && dir.startsWith( target ); dir = dirname( dir ) ) {
		if ( readdirSync( dir ).length > 0 ) {
			break;
		}
		rmdirSync( dir );
	}
}
for ( const [ path, bytes ] of files ) {
	mkdirSync( dirname( join( target, path ) ), { recursive: true } );
	writeNew( path, bytes );
}
writeNew( MANIFEST, manifest( files ) );

console.log( `${ target } now holds Mood Ring ${ version }: ${ files.size } files and ${ MANIFEST }.` );
