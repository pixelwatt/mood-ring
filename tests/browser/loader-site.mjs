// What the tests of the loader do to a local site: put the fixture products of tests/mood-ring-loader
// on it, say which of them are active, ask it for a page, and read what the probe there saw.
//
// It works on the site that answers on the port, and refuses one that is not this checkout's: a wrong
// WP_ENV_PORT would otherwise test the Mood Ring of another worktree.

import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { request } from '@playwright/test';
import setup from './setup.mjs';
import { ROOT, addressOf, portOf } from './sites.mjs';

const FIXTURES = '/tmp/mood-ring-loader';
const REFERENCE = 'mood-ring-reference/mood-ring-reference.php';

/** Where a folder that is wrong on purpose is, as bytes in hexadecimal. `bad` ends its name in 0xFF. */
export const folder = ( name, end = '' ) => Buffer.concat( [ Buffer.from( `${ FIXTURES }/folders/${ name }` ), Buffer.from( end, 'latin1' ) ] );

const docker = ( args, input ) => execFileSync( 'docker', args, { encoding: 'utf8', input, stdio: [ 'pipe', 'pipe', 'pipe' ], maxBuffer: 1 << 26 } ).trim();

/**
 * Opens a site for the tests: checks whose it is and what it runs, signs in, and puts the fixtures on it.
 *
 * @param {string} name The site, `oldest` or `newest`.
 */
export async function open( name ) {
	const address = addressOf( name );
	const web = docker( [ 'ps', '--quiet', '--filter', `publish=${ portOf( name ) }` ] );
	if ( ! /^\w+$/.test( web ) ) {
		throw new Error( `No one site answers at ${ address }. Start it with: npm run env:start -- ${ name }` );
	}
	const [ about ] = JSON.parse( docker( [ 'inspect', web ] ) );
	const source = about.Mounts.find( ( mount ) => mount.Destination === '/var/www/html/wp-content/mood-ring/src' )?.Source ?? 'nothing';
	// Docker on a Mac puts its own folder before the path.
	if ( ! [ join( ROOT, 'src' ), `/host_mnt${ join( ROOT, 'src' ) }` ].includes( source ) ) {
		throw new Error( `The site at ${ address } runs the Mood Ring of another checkout: ${ source }, and not ${ join( ROOT, 'src' ) }.` );
	}
	const project = about.Config.Labels[ 'com.docker.compose.project' ];
	const cli = docker( [ 'ps', '--quiet', '--filter', `label=com.docker.compose.project=${ project }`, '--filter', 'label=com.docker.compose.service=cli' ] );

	const work = mkdtempSync( join( tmpdir(), 'mood-ring-loader-' ) );
	const storageState = join( work, 'session.json' );
	process.env.MOODRING_SITE = name;
	await setup( { projects: [ { use: { storageState } } ] } );
	const headers = { 'X-Mood-Ring-Probe': '1' };
	const admin = await request.newContext( { baseURL: address, storageState, extraHTTPHeaders: headers } );
	const visitor = await request.newContext( { baseURL: address, extraHTTPHeaders: headers } );
	rmSync( work, { recursive: true } );

	const files = ( what ) => docker( [ 'exec', '--user', `${ process.getuid() }:${ process.getgid() }`, web, 'php', `${ FIXTURES }/site.php`, what ] );

	/** Runs PHP in WordPress, with no plugin and no theme loaded, and gives what it returns. */
	const php = ( code ) =>
		JSON.parse( docker( [ 'exec', '--interactive', cli, 'wp', 'eval-file', '-', '--skip-plugins', '--skip-themes' ], `<?php echo wp_json_encode( ( static function () { ${ code } } )() );` ) || 'null' );

	const debug = async ( on ) => {
		docker( [ 'exec', cli, 'wp', 'config', 'set', 'WP_DEBUG', String( on ), '--raw', '--skip-plugins', '--skip-themes' ] );
		// PHP keeps a compiled file for two seconds before it looks at it again.
		for ( let tries = 0; ( await get( '/' ) ).seen.debug !== on; tries++ ) {
			if ( tries === 40 ) {
				throw new Error( `WP_DEBUG did not become ${ on }.` );
			}
			await new Promise( ( resolve ) => setTimeout( resolve, 250 ) );
		}
	};

	/**
	 * Makes these plugins and this theme the active ones, by the options WordPress reads them from.
	 *
	 * @param {string[]} plugins Fixture plugins, in the order WordPress includes them.
	 * @param {Object}   more    `theme`: true for the fixture theme. `asked`: what example-asked announces.
	 */
	const activate = ( plugins, { theme = false, asked = [] } = {} ) => {
		const list = plugins.map( ( plugin ) => `${ plugin }/${ plugin }.php` );
		php( `
			$given = json_decode( base64_decode( '${ Buffer.from( JSON.stringify( { list, asked } ) ).toString( 'base64' ) }' ), true );
			update_option( 'active_plugins', $given['list'] );
			update_option( 'mood_ring_loader_asked', $given['asked'] );
			$theme = ${ theme } ? 'example-theme' : WP_DEFAULT_THEME;
			update_option( 'template', $theme );
			update_option( 'stylesheet', $theme );
		` );
	};

	const read = async ( response ) => {
		const body = ( await response.body() ).toString( 'latin1' );
		const probes = [ ...body.matchAll( /<!--mood-ring-probe:([\w+/=]+)-->/g ) ];
		if ( probes.length !== 1 ) {
			throw new Error( `${ response.url() } answered ${ response.status() } with ${ probes.length } probes:\n${ body.slice( 0, 2000 ) }` );
		}
		const seen = JSON.parse( Buffer.from( probes[ 0 ][ 1 ], 'base64' ).toString( 'utf8' ) );
		return {
			status: response.status(),
			location: response.headers().location ?? null,
			body: body.replace( probes[ 0 ][ 0 ], '' ),
			seen: { ...seen, ran: seen.ran.map( bytes ), reports: seen.reports.map( ( report ) => ( { ...report, message: bytes( report.message ) } ) ) },
		};
	};
	const get = async ( path, who = admin ) => read( await who.get( path, { maxRedirects: 0 } ) );
	const post = async ( path, form, who = admin ) => read( await who.post( path, { form, maxRedirects: 0 } ) );

	/** Leaves the site as the other tests expect it: the reference plugin alone, and WP_DEBUG on. */
	const restore = async () => {
		php( `
			update_option( 'active_plugins', array( '${ REFERENCE }' ) );
			update_option( 'template', WP_DEFAULT_THEME );
			update_option( 'stylesheet', WP_DEFAULT_THEME );
			delete_option( 'mood_ring_loader_asked' );
			foreach ( array( 'one', 'two', 'file' ) as $name ) {
				delete_option( 'mood_ring_loader_uninstalled_' . $name );
			}
			update_option( 'uninstall_plugins', array() );
		` );
		docker( [ 'exec', cli, 'wp', 'config', 'set', 'WP_DEBUG', 'true', '--raw', '--skip-plugins', '--skip-themes' ] );
	};
	const close = async () => {
		await restore();
		files( 'down' );
		docker( [ 'exec', web, 'rm', '-rf', FIXTURES ] );
		await admin.dispose();
		await visitor.dispose();
	};

	docker( [ 'exec', web, 'rm', '-rf', FIXTURES ] );
	docker( [ 'cp', join( ROOT, 'tests/mood-ring-loader' ), `${ web }:${ FIXTURES }` ] );
	docker( [ 'exec', web, 'chown', '-R', `${ process.getuid() }:${ process.getgid() }`, FIXTURES ] );
	files( 'up' );
	await restore();

	return { address, admin, visitor, php, files, activate, debug, get, post, close };
}

/** Bytes the probe wrote in hexadecimal, as a string of one character for each byte. */
const bytes = ( hex ) => Buffer.from( hex, 'hex' ).toString( 'latin1' );
