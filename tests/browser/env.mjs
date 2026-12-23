// Runs wp-env on the local sites that sites.json pins.
//
//     node tests/browser/env.mjs <command> [oldest] [newest] [<argument>…]
//
// The command is one of wp-env's own, such as start, stop, run or destroy. With no site named it
// runs on both. wp-env keeps one site for each configuration file, so each site gets its own, which
// this writes from sites.json and git ignores: .wp-env.oldest.json and .wp-env.newest.json.

import { spawnSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { ACCOUNT, ROOT, SITES, addressOf, configOf, readArguments } from './sites.mjs';
import { VIEWS } from './views.mjs';

const [ command, ...args ] = process.argv.slice( 2 );

if ( ! command || Object.hasOwn( SITES, command ) || command.startsWith( '-' ) ) {
	console.error( 'Usage: node tests/browser/env.mjs <command> [oldest] [newest] [<argument>…]' );
	process.exit( 2 );
}

let sites;
try {
	sites = readArguments( args );
} catch ( error ) {
	console.error( error.message );
	process.exit( 2 );
}

let failed = 0;

for ( const name of sites.names ) {
	const config = join( ROOT, `.wp-env.${ name }.json` );
	writeFileSync( config, JSON.stringify( configOf( name ), null, '\t' ) + '\n' );

	const { status } = spawnSync(
		process.execPath,
		[ join( ROOT, 'node_modules', '@wordpress', 'env', 'bin', 'wp-env' ), command, '--config', config, ...sites.rest ],
		{ cwd: ROOT, stdio: 'inherit' }
	);

	if ( status !== 0 ) {
		failed = status || 1;
		break;
	}

	if ( command === 'start' ) {
		console.log(
			`\nThe ${ name } site, WordPress ${ SITES[ name ].wordpress } on PHP ${ SITES[ name ].php }: ${ addressOf( name ) }${ VIEWS[ 0 ].path }\n` +
				`Sign in as ${ ACCOUNT.name } with the password ${ ACCOUNT.password }.\n`
		);
	}
}

process.exit( failed );
