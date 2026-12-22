// Compares what each view draws with its reference image in tests/browser/screenshots.
//
// The images are the last release's until a pull request replaces one, and merging it accepts the
// difference. They are taken of Mood Ring's scope alone, in Chromium.

import { expect, test } from '@playwright/test';
import { WIDTHS, openView } from './open.mjs';
import { VIEWS } from './views.mjs';

for ( const view of VIEWS ) {
	for ( const width of WIDTHS ) {
		test( `${ view.id } at ${ width } pixels matches its reference image`, async ( { page } ) => {
			await openView( page, view, width );
			await expect( page.locator( '.moodring' ) ).toHaveScreenshot( `${ view.id }-${ width }.png`, {
				stylePath: 'tests/browser/screenshots.css',
				threshold: 0,
				maxDiffPixels: 0,
			} );
		} );
	}
}
