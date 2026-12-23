// Opens a reference screen in a test, ready to be read.

/** The widths, in pixels, that the accessibility check and the screenshots take each view at. */
export const WIDTHS = [ 1200, 320 ];

/**
 * Opens a view at a width, and waits until it is drawn: WordPress's script has added the close
 * button to each notice that can be dismissed, and the fonts and images have loaded.
 *
 * @param {import('@playwright/test').Page} page  The page.
 * @param {{ path: string }}                view  One of VIEWS.
 * @param {number}                          width The width in pixels.
 * @return {Promise<import('@playwright/test').Response>} The response to the view's address.
 */
export async function openView( page, view, width ) {
	await page.setViewportSize( { width, height: 900 } );
	const response = await page.goto( view.path );
	await page.waitForFunction( () =>
		[ ...document.querySelectorAll( '.moodring .is-dismissible' ) ].every( ( notice ) => notice.querySelector( '.notice-dismiss' ) )
	);
	await page.evaluate( () => document.fonts.ready.then( () => undefined ) );
	return response;
}
