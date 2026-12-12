// Builds dist/mood-ring.css from scss/mood-ring.scss.
//
// The decided values live in tokens/*.json. Sass cannot read JSON, so this build gives Sass an
// importer: `@use "tokens:palette"` loads tokens/palette.json as a module whose one variable,
// `$data`, holds the file as nested maps and lists. Every string stays a quoted string, and
// scss/tokens interpolates it where it becomes a custom property.

import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import * as sass from 'sass';

const root = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const source = join( root, 'scss', 'mood-ring.scss' );
const target = join( root, 'dist', 'mood-ring.css' );

/**
 * Writes a JSON value as a Sass value.
 *
 * @param {unknown} value A value read from a token file.
 * @return {string} The same value in Sass.
 */
function toSass( value ) {
	if ( Array.isArray( value ) ) {
		return '(' + value.map( toSass ).join( ', ' ) + ',)';
	}
	if ( value !== null && typeof value === 'object' ) {
		const entries = Object.entries( value ).map(
			( [ key, item ] ) => JSON.stringify( key ) + ': ' + toSass( item )
		);
		return '(' + entries.join( ', ' ) + ')';
	}
	if ( typeof value === 'number' || typeof value === 'string' ) {
		return JSON.stringify( String( value ) );
	}
	throw new Error( `A token file holds a value Sass cannot take: ${ JSON.stringify( value ) }` );
}

const tokens = {
	canonicalize( url ) {
		if ( ! url.startsWith( 'tokens:' ) ) {
			return null;
		}
		const name = url.slice( 'tokens:'.length );
		if ( ! /^[a-z]+$/.test( name ) ) {
			throw new Error( `No token file is named "${ name }".` );
		}
		return new URL( `tokens:${ name }` );
	},
	load( url ) {
		const file = join( root, 'tokens', `${ url.pathname }.json` );
		const data = JSON.parse( readFileSync( file, 'utf8' ) );
		return { contents: `$data: ${ toSass( data ) };\n`, syntax: 'scss' };
	},
};

const result = sass.compile( source, {
	style: 'expanded',
	sourceMap: false,
	importers: [ tokens ],
	loadPaths: [ join( root, 'scss' ) ],
} );

mkdirSync( dirname( target ), { recursive: true } );
writeFileSync( target, result.css + '\n' );
