// Each engine opens every view without an error.

import { expect, test } from '@playwright/test';
import { WIDTHS, openView } from './open.mjs';
import { VIEWS } from './views.mjs';

for ( const view of VIEWS ) {
	test( `${ view.id } opens without an error`, async ( { page } ) => {
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'console', ( message ) => message.type() === 'error' && errors.push( message.text() ) );
		page.on( 'response', ( response ) => response.status() >= 400 && errors.push( `${ response.status() } ${ response.url() }` ) );

		const response = await openView( page, view, WIDTHS[ 0 ] );

		expect( response.status() ).toBe( 200 );
		await expect( page.locator( '.moodring' ) ).toHaveCount( 1 );
		// WP_DEBUG_DISPLAY is on, so a PHP error is printed on the page.
		await expect( page.locator( 'body' ) ).not.toContainText( /(Fatal error|Warning|Notice|Deprecated): .+ on line \d+/ );
		expect( errors ).toEqual( [] );
	} );
}
