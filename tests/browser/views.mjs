// The reference screens: each view of tests/mood-ring-reference/views.json, in each of its schemes.
//
// The plugin makes the same list from the same two files, in its screens() function.

import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { ROOT } from './sites.mjs';

const read = ( ...path ) => JSON.parse( readFileSync( join( ROOT, ...path ), 'utf8' ) );

const views = read( 'tests', 'mood-ring-reference', 'views.json' );
const schemes = Object.keys( read( 'tokens', 'schemes.json' ).schemes );

/**
 * Every screen, in the order of the admin menu. Its id is the view's and the scheme's name, or
 * `none`. Its path is its address on a site, after the site's own.
 *
 * @type {{ id: string, view: string, scheme: string, path: string }[]}
 */
export const VIEWS = Object.entries( views ).flatMap( ( [ view, about ] ) =>
	( about.schemes === 'all' ? [ ...schemes, 'none' ] : [ 'none' ] ).map( ( scheme ) => ( {
		id: `${ view }-${ scheme }`,
		view,
		scheme,
		path: `/wp-admin/admin.php?page=mood-ring-reference-${ view }-${ scheme }`,
	} ) )
);
