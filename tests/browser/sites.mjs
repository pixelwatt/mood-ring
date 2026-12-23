// The two local sites: one at the oldest WordPress that Mood Ring supports, and one at the newest.
//
// sites.json pins each by number: the WordPress release, the PHP version and the port. The local
// commands and the CI job both read it, and no version is written anywhere else.

import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

/** The root of this repository. */
export const ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '..', '..' );

/**
 * Each site's pinned versions and its port, by its name: `oldest` and `newest`.
 *
 * @type {Record<string, { wordpress: string, php: string, port: number }>}
 */
export const SITES = JSON.parse( readFileSync( join( ROOT, 'tests', 'browser', 'sites.json' ), 'utf8' ) );

/** The account that wp-env makes on a site it installs. */
export const ACCOUNT = { name: 'admin', password: 'password' };

/**
 * The port a site answers on: WP_ENV_PORT where it is set, as wp-env itself reads it, or the
 * site's own port.
 *
 * @param {string} name The site's name.
 * @return {number} The port.
 */
export function portOf( name ) {
	return Number.parseInt( process.env.WP_ENV_PORT || '', 10 ) || SITES[ name ].port;
}

/**
 * A site's address, with no slash at its end.
 *
 * @param {string} name The site's name.
 * @return {string} The address.
 */
export function addressOf( name ) {
	return `http://localhost:${ portOf( name ) }`;
}

/**
 * Splits a command's arguments into the sites it names and what follows them.
 *
 * Site names come first. With none, the command takes every site, unless WP_ENV_PORT is set: that
 * is one port, and two sites cannot share it.
 *
 * @param {string[]} args The arguments.
 * @return {{ names: string[], rest: string[] }} The sites, in the order they are in sites.json, and the other arguments.
 * @throws {Error} When WP_ENV_PORT is set and the arguments do not name one site.
 */
export function readArguments( args ) {
	const count = args.findIndex( ( arg ) => ! Object.hasOwn( SITES, arg ) );
	const given = count === -1 ? args : args.slice( 0, count );
	const all = Object.keys( SITES );
	const names = given.length ? all.filter( ( name ) => given.includes( name ) ) : all;

	if ( process.env.WP_ENV_PORT && names.length !== 1 ) {
		throw new Error( `WP_ENV_PORT is one port, so name one site with it: ${ all.join( ' or ' ) }.` );
	}

	return { names, rest: args.slice( given.length ) };
}

/**
 * What wp-env is told about a site. Paths are relative to the root of this repository.
 *
 * @param {string} name The site's name.
 * @return {Object} The configuration, as a .wp-env.json file holds it.
 */
export function configOf( name ) {
	const { wordpress, php, port } = SITES[ name ];

	return {
		core: `https://downloads.wordpress.org/release/wordpress-${ wordpress }.zip`,
		phpVersion: php,
		port,
		testsEnvironment: false,
		plugins: [ './tests/mood-ring-reference' ],
		// The reference plugin's copy of Mood Ring is this repository's own: the parts of a
		// release that run or are read on a site, and nothing else of the repository.
		mappings: {
			'wp-content/mood-ring/mood-ring.php': './mood-ring.php',
			'wp-content/mood-ring/src': './src',
			'wp-content/mood-ring/dist': './dist',
			'wp-content/mood-ring/tokens': './tokens',
		},
		config: {
			WP_DEBUG: true,
			WP_DEBUG_LOG: true,
			WP_DEBUG_DISPLAY: true,
			SCRIPT_DEBUG: false,
			// The site stays at the version that is pinned, and no page waits for wordpress.org.
			AUTOMATIC_UPDATER_DISABLED: true,
			WP_HTTP_BLOCK_EXTERNAL: true,
		},
	};
}
