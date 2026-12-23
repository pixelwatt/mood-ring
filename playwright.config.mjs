// The browser tests of the reference screen. `npm run test:browser` runs them, once for each site:
// tests/browser/run.mjs starts the browsers, and says which site this is and where they are.

import { defineConfig, devices } from '@playwright/test';
import { SITES, addressOf } from './tests/browser/sites.mjs';

const site = process.env.MOODRING_SITE;
const browsers = process.env.MOODRING_BROWSERS;

if ( ! browsers || ! Object.hasOwn( SITES, site ?? '' ) ) {
	throw new Error( 'Run the browser tests with: npm run test:browser' );
}

// Everything runs in Chromium. These two open every view, and leave the five rules of brief MR-08 to it.
const others = {
	testIgnore: [ 'accessibility', 'components', 'known-failures', 'screenshots' ].map( ( name ) => `**/${ name }.spec.mjs` ),
};

export default defineConfig( {
	testDir: 'tests/browser',
	testMatch: '**/*.spec.mjs',
	outputDir: `tests/browser/results/${ site }/output`,
	globalSetup: './tests/browser/setup.mjs',
	forbidOnly: Boolean( process.env.CI ),
	fullyParallel: true,
	workers: 4,
	retries: 0,
	timeout: 60_000,
	reporter: [
		[ 'list' ],
		[ 'html', { open: 'never', outputFolder: `tests/browser/results/${ site }/report` } ],
	],
	snapshotPathTemplate: `tests/browser/screenshots/${ site }/{arg}{ext}`,
	use: {
		baseURL: addressOf( site ),
		storageState: `tests/browser/results/${ site }/session.json`,
		connectOptions: {
			wsEndpoint: browsers,
			// The browser reaches this machine's own addresses through this process.
			exposeNetwork: '<loopback>',
		},
	},
	projects: [
		{ name: 'chromium', use: { ...devices[ 'Desktop Chrome' ] } },
		{ name: 'firefox', use: { ...devices[ 'Desktop Firefox' ] }, ...others },
		{ name: 'webkit', use: { ...devices[ 'Desktop Safari' ] }, ...others },
	],
} );
