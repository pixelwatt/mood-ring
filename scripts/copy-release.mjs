#!/usr/bin/env node
// Copies a tagged release of Mood Ring into a product.
//
//   node <mood-ring checkout>/scripts/copy-release.mjs <tag> <folder of the copy>
//
// The checkout is the one this script sits in. It must be a clean copy of the tag: HEAD is the
// tagged commit, and git status shows nothing, untracked files included. The tag is `v` and a
// version the loader accepts, such as v1.4.0 or v1.4.0-beta.2, and that version must be the one
// the Version header of mood-ring.php states at the tag.
//
// Only the files git tracks at the tag are copied, from the parts a release holds (PARTS in
// release-files.mjs). Then MANIFEST.sha256 is written beside them, and check-copy.mjs holds the
// copy to it. The copy's version is the header of its own mood-ring.php: no other file states it.
//
// The folder may be missing, empty, or an earlier copy: every file in it listed in its manifest.
// Files of an earlier copy that this release lacks are removed. Any other folder is refused, and
// every refusal comes before anything is written.
//
// Exit codes: 0 when the copy is written, 1 when it is refused, 2 for the wrong number of arguments.

import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readdirSync, readFileSync, realpathSync, rmdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { MANIFEST, PARTS, inRelease, manifest, readManifest, versionOfHeader, versionOfTag, walk } from './release-files.mjs';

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
 * Runs git in the checkout.
 *
 * @param {string[]} gitArgs  The arguments.
 * @param {boolean}  asBuffer Whether to return the output as bytes.
 * @return {string|Buffer|null} The output, trimmed when it is text, or null when git fails.
 */
function git( gitArgs, asBuffer = false ) {
	try {
		const out = execFileSync( 'git', [ '-C', root, ...gitArgs ], {
			encoding: asBuffer ? 'buffer' : 'utf8',
			maxBuffer: 64 * 1024 * 1024,
			stdio: [ 'ignore', 'pipe', 'ignore' ],
		} );
		return asBuffer ? out : out.trim();
	} catch {
		return null;
	}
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
const status = git( [ 'status', '--porcelain' ] );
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
const files = new Map();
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
	const bytes = git( [ 'cat-file', 'blob', object ], true );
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
const stated = versionOfHeader( files.get( 'mood-ring.php' ).toString( 'utf8' ) );
if ( stated !== version ) {
	refuse( `The tag ${ tag } names ${ version }, but the Version header of mood-ring.php at that tag states "${ stated }".` );
}

// 5. The folder is missing, empty, or an earlier copy.
let earlier = new Map();
let found = new Map();
if ( existsSync( target ) ) {
	if ( ! statSync( target ).isDirectory() ) {
		refuse( `${ target } is not a folder.` );
	}
	found = walk( target );
	if ( found.size > 0 ) {
		if ( found.get( MANIFEST ) === true ) {
			earlier = readManifest( readFileSync( join( target, MANIFEST ), 'utf8' ) ).hashes;
		}
		const inTheWay = [ ...found.keys() ].filter( ( path ) => path !== MANIFEST && ! earlier.has( path ) );
		if ( found.get( MANIFEST ) !== true ) {
			inTheWay.unshift( `${ MANIFEST } (missing, or not a plain file)` );
		}
		if ( inTheWay.length > 0 ) {
			refuse(
				`${ target } holds something other than an earlier copy of Mood Ring. ` +
					`An earlier copy holds ${ MANIFEST }, and every other file in it is listed there. In the way:\n` +
					inTheWay.map( ( path ) => `  - ${ path }` ).join( '\n' )
			);
		}
	}
}

// 6. Write. Only what the walk found inside the folder is ever removed, whatever the earlier
// manifest says. Files of the earlier copy that this release lacks go first, with any folder
// they leave empty, and so does anything in it that is not a plain file, such as a link, so that
// no write can follow one out of the folder. Then the release's files, and the manifest last, so
// that a copy cut short fails its check.
for ( const [ path, plain ] of found ) {
	if ( path === MANIFEST || ( plain && files.has( path ) ) ) {
		continue;
	}
	rmSync( join( target, path ) );
	for ( let dir = dirname( join( target, path ) ); dir !== target && dir.startsWith( target ); dir = dirname( dir ) ) {
		if ( readdirSync( dir ).length > 0 ) {
			break;
		}
		rmdirSync( dir );
	}
}
for ( const [ path, bytes ] of files ) {
	mkdirSync( dirname( join( target, path ) ), { recursive: true } );
	writeFileSync( join( target, path ), bytes );
}
writeFileSync( join( target, MANIFEST ), manifest( files ) );

console.log( `${ target } now holds Mood Ring ${ version }: ${ files.size } files and ${ MANIFEST }.` );
