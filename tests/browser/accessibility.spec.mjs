// Checks every view for WCAG 2.2 AA failures, with axe-core, in Chromium.
//
// known-failures.json lists each failure that is known, with its issue. The run fails on a failure
// that is not in it, and on a line of it that no longer fails.

import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { check, compare, problemsIn } from './accessibility.mjs';
import { WIDTHS, openView } from './open.mjs';
import { ROOT } from './sites.mjs';
import { VIEWS } from './views.mjs';

const known = JSON.parse( readFileSync( join( ROOT, 'tests', 'browser', 'known-failures.json' ), 'utf8' ) );
const site = process.env.MOODRING_SITE;

test( 'the list of known failures is one the check can read', () => {
	expect( problemsIn( known ) ).toEqual( [] );
} );

for ( const view of VIEWS ) {
	for ( const width of WIDTHS ) {
		test( `${ view.id } at ${ width } pixels has no accessibility failure that is not known`, async ( { page }, testInfo ) => {
			await openView( page, view, width );
			const { failures, undecided } = await check( page );
			const { added, gone } = compare( failures, known, { view: view.id, site, width } );

			// What axe-core leaves for a person to decide is in the report, and fails nothing.
			await testInfo.attach( 'undecided.json', { body: JSON.stringify( undecided, null, '\t' ), contentType: 'application/json' } );

			expect.soft( added, 'Failures that are not in known-failures.json' ).toEqual( [] );
			expect.soft( gone, 'Lines of known-failures.json that no longer fail: remove them' ).toEqual( [] );
		} );
	}
}
