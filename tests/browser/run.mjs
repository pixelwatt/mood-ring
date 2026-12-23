// Runs the browser tests on the local sites, one after the other.
//
//     node tests/browser/run.mjs [oldest] [newest] [<argument for playwright test>…]
//
// With no site named it runs on both, and fails when either does. The sites must be running.
//
// The tests run here, and the browsers run in Playwright's own Linux image, on this machine and in
// CI alike, so that both draw with the same fonts. The image is the one for the version of
// Playwright in package-lock.json. Its container lasts as long as this command.

import { execFileSync, spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { setTimeout } from 'node:timers/promises';
import { ROOT, readArguments } from './sites.mjs';

const { version } = createRequire( import.meta.url )( '@playwright/test/package.json' );
const IMAGE = `mcr.microsoft.com/playwright:v${ version }-noble`;

const docker = ( ...args ) => execFileSync( 'docker', args, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'inherit' ] } ).trim();

let sites;
try {
	sites = readArguments( process.argv.slice( 2 ) );
} catch ( error ) {
	console.error( error.message );
	process.exit( 2 );
}

// Ctrl+C reaches the tests, and this command goes on to remove the container.
process.on( 'SIGINT', () => {} );

let failed = 0;
let container;

try {
	// Docker picks a free port, so two worktrees can each run the tests.
	container = docker(
		...[ 'run', '--detach', '--rm', '--init', '--ipc=host', '--publish', '127.0.0.1::3000' ],
		...[ '--volume', `${ join( ROOT, 'node_modules' ) }:/tools/node_modules:ro`, IMAGE ],
		...[ 'node', '/tools/node_modules/playwright/cli.js', 'run-server', '--host', '0.0.0.0', '--port', '3000' ]
	);
	const address = docker( 'port', container, '3000/tcp' );

	for ( let tries = 0; ! ( await fetch( `http://${ address }/` ).catch( () => null ) )?.ok; tries++ ) {
		if ( tries === 60 ) {
			throw new Error( 'The browsers did not start within 30 seconds.' );
		}
		await setTimeout( 500 );
	}

	for ( const name of sites.names ) {
		console.log( `\nThe ${ name } site:` );
		const { status } = spawnSync(
			process.execPath,
			[ join( ROOT, 'node_modules', '@playwright', 'test', 'cli.js' ), 'test', ...sites.rest ],
			{ cwd: ROOT, stdio: 'inherit', env: { ...process.env, MOODRING_SITE: name, MOODRING_BROWSERS: `ws://${ address }/` } }
		);
		failed ||= status === 0 ? 0 : status || 1;
	}
} catch ( error ) {
	console.error( error.message );
	failed = 1;
} finally {
	if ( container ) {
		docker( 'rm', '--force', container );
	}
}

process.exit( failed );
