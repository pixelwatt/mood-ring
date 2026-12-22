// Runs once before the browser tests: it checks that the site is the one sites.json pins, and signs in.

import { request } from '@playwright/test';
import { ACCOUNT, SITES, addressOf } from './sites.mjs';

export default async function setup( config ) {
	const site = process.env.MOODRING_SITE;
	const { wordpress, php } = SITES[ site ];
	const session = await request.newContext( { baseURL: addressOf( site ) } );

	let page;
	try {
		await session.get( '/wp-login.php' );
		page = await session.post( '/wp-login.php', {
			form: { log: ACCOUNT.name, pwd: ACCOUNT.password, redirect_to: `${ addressOf( site ) }/wp-admin/`, testcookie: '1' },
		} );
	} catch ( error ) {
		throw new Error( `The ${ site } site does not answer at ${ addressOf( site ) }. Start it with: npm run env:start -- ${ site }`, { cause: error } );
	}

	// wp-admin puts its version on the body as version-6-6-12, and the image's PHP sends its own.
	const runs = ( await page.text() ).match( /<body[^>]*\bversion-(\d+(?:-\d+)*)/ )?.[ 1 ].replaceAll( '-', '.' );
	const runsPhp = page.headers()[ 'x-powered-by' ]?.match( /PHP\/(\d+\.\d+)/ )?.[ 1 ];

	if ( runs !== wordpress || runsPhp !== php ) {
		throw new Error(
			`The site at ${ addressOf( site ) } runs WordPress ${ runs ?? 'unknown' } on PHP ${ runsPhp ?? 'unknown' }, and sites.json pins ${ wordpress } on PHP ${ php }. ` +
				`Update it with: npm run env:start -- ${ site } --update`
		);
	}

	await session.storageState( { path: config.projects[ 0 ].use.storageState } );
	await session.dispose();
}
