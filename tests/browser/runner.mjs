// Tests of the browser tests: that `npm run test:browser` fails when it should, and for nothing else.
//
// A command that passes proves nothing until it has been seen to fail. This makes a copy of the
// repository in a folder of its own, breaks things there, starts a site of the copy's on a free
// port and runs the commands a person and CI run, through npm. Nothing here reads the code of the
// commands: it reads their exit codes, what they print and Playwright's own list of results.
//
// Run it with: npm run test:runner -- <site>
// The site is one of sites.json, and newest when none is named. It needs Docker, starts its own
// site and removes it, and leaves the sites of `npm run env:start` alone.

import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, realpathSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { crc32, deflateSync, inflateSync } from 'node:zlib';

const ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '..', '..' );
const SITES = JSON.parse( readFileSync( join( ROOT, 'tests/browser/sites.json' ), 'utf8' ) );
const SITE = process.argv[ 2 ] ?? 'newest';
if ( process.argv.length > 3 || ! Object.hasOwn( SITES, SITE ) ) {
	console.error( `Name one site: ${ Object.keys( SITES ).join( ' or ' ) }.` );
	process.exit( 2 );
}
const OTHER = Object.keys( SITES ).find( ( name ) => name !== SITE );

const SCHEMES = [ ...Object.keys( JSON.parse( readFileSync( join( ROOT, 'tokens/schemes.json' ), 'utf8' ) ).schemes ), 'none' ];
const WIDTHS = [ 1200, 320 ];
const COMPONENTS = SCHEMES.map( ( scheme ) => `components-${ scheme }` );

// A view in every scheme. Its words are just over a contrast of 4.5, and in one scheme, below 783
// pixels, just under it. A second view, with no scheme, has a failure that is in the list.
const TRIAL = SCHEMES.map( ( scheme ) => `trial-${ scheme }` );
const FAILING = SCHEMES[ 1 ];
const LISTED = 'listed-none';
// Views that open with an error: PHP's, a script's, and an address that is not there.
const ERRORS = {
	warned: "<?php\nreturn static function (): void {\n\techo '<p>Words</p>' . $nothing;\n};\n",
	threw: "<?php\nreturn static function (): void {\n\techo '<p>Words</p><script>throw new Error( \"Broken\" );</script>';\n};\n",
	missed: "<?php\nreturn static function (): void {\n\techo '<p>Words</p><img alt=\"\" src=\"/wp-content/not-there.png\">';\n};\n",
};
const WITH_ERRORS = Object.keys( ERRORS ).map( ( view ) => `${ view }-none` );
const EVERY = [ ...COMPONENTS, ...TRIAL, LISTED, ...WITH_ERRORS ];

const work = realpathSync( mkdtempSync( join( tmpdir(), 'mood-ring-runner-' ) ) );
const copy = join( work, 'copy' );
const at = ( path ) => join( copy, path );
const known = at( 'tests/browser/known-failures.json' );
const sites = at( 'tests/browser/sites.json' );
const images = `tests/browser/screenshots/${ SITE }`;
const CHANGED = `components-${ SCHEMES[ 0 ] }`;
let port;

const json = ( path ) => JSON.parse( readFileSync( path, 'utf8' ) );
const write = ( path, data ) => writeFileSync( path, JSON.stringify( data, null, '\t' ) + '\n' );

/** A port nothing listens on. */
const freePort = () =>
	new Promise( ( resolve, reject ) => {
		const server = createServer().once( 'error', reject );
		server.listen( 0, () => {
			const found = server.address().port;
			server.close( () => resolve( found ) );
		} );
	} );

/** Runs an npm script in the copy, as a person types it. */
function npm( script, args = [], env = {} ) {
	const all = { ...process.env, WP_ENV_PORT: String( port ), ...env };
	for ( const name of Object.keys( all ) ) {
		if ( all[ name ] === undefined ) {
			delete all[ name ];
		}
	}
	const run = spawnSync( 'npm', [ 'run', script, '--', ...args ], { cwd: copy, env: all, encoding: 'utf8', input: 'y\n', maxBuffer: 1 << 28 } );
	return { code: run.status, out: `${ run.stdout }${ run.stderr }` };
}

/** Runs the browser tests and gives each test's result, by its engine, its file and its title. */
function browserTests( args = [], env = {} ) {
	const list = join( work, 'results.json' );
	rmSync( list, { force: true } );
	const run = npm( 'test:browser', [ SITE, ...args, '--reporter=json' ], { PLAYWRIGHT_JSON_OUTPUT_NAME: list, ...env } );
	const results = {};
	const walk = ( suite, titles ) => {
		for ( const spec of suite.specs ?? [] ) {
			for ( const one of spec.tests ) {
				results[ [ one.projectName, spec.file.split( '/' ).pop(), ...titles, spec.title ].join( ' | ' ) ] = one.status;
			}
		}
		for ( const inner of suite.suites ?? [] ) {
			walk( inner, [ ...titles, inner.title ] );
		}
	};
	if ( existsSync( list ) ) {
		json( list ).suites.forEach( ( suite ) => walk( suite, [] ) );
	}
	return { ...run, results };
}

const opens = ( engine, view ) => `${ engine } | views.spec.mjs | ${ view } opens without an error`;
const accessible = ( view, width ) => `chromium | accessibility.spec.mjs | ${ view } at ${ width } pixels has no accessibility failure that is not known`;
const matches = ( view, width ) => `chromium | screenshots.spec.mjs | ${ view } at ${ width } pixels matches its reference image`;
const LIST = 'chromium | accessibility.spec.mjs | the list of known failures is one the check can read';

/** Changes the last pixel of a PNG by one step in one channel. No other pixel is read from its bytes. */
function changeOnePixel( path ) {
	const file = readFileSync( path );
	const parts = [];
	const data = [];
	let channels = 0;
	for ( let from = 8; from < file.length;  ) {
		const size = file.readUInt32BE( from );
		const type = file.toString( 'latin1', from + 4, from + 8 );
		const body = file.subarray( from + 8, from + 8 + size );
		if ( type === 'IHDR' ) {
			assert.equal( body[ 8 ], 8, 'Eight bits a channel.' );
			channels = { 2: 3, 6: 4 }[ body[ 9 ] ];
			assert.ok( channels, 'A PNG in color.' );
			assert.equal( body[ 12 ], 0, 'Not interlaced.' );
		}
		if ( type === 'IDAT' ) {
			if ( data.length === 0 ) {
				parts.push( null );
			}
			data.push( body );
		} else {
			parts.push( [ type, body ] );
		}
		from += size + 12;
	}
	const pixels = inflateSync( Buffer.concat( data ) );
	// Blue, which is before the alpha where there is one.
	const blue = pixels.length - ( channels === 4 ? 2 : 1 );
	pixels[ blue ] = ( pixels[ blue ] + 1 ) % 256;
	const chunk = ( [ type, body ] ) => {
		const named = Buffer.concat( [ Buffer.from( type, 'latin1' ), body ] );
		const size = Buffer.alloc( 4 );
		const sum = Buffer.alloc( 4 );
		size.writeUInt32BE( body.length );
		sum.writeUInt32BE( crc32( named ) );
		return Buffer.concat( [ size, named, sum ] );
	};
	writeFileSync( path, Buffer.concat( [ file.subarray( 0, 8 ), ...parts.map( ( part ) => chunk( part ?? [ 'IDAT', deflateSync( pixels ) ] ) ) ] ) );
}

before( async () => {
	port = await freePort();
	const files = spawnSync( 'git', [ 'ls-files', '-z', '--cached', '--others', '--exclude-standard' ], { cwd: ROOT, encoding: 'utf8' } );
	assert.equal( files.status, 0, files.stderr );
	for ( const file of files.stdout.split( '\0' ).filter( Boolean ) ) {
		if ( existsSync( join( ROOT, file ) ) ) {
			mkdirSync( dirname( at( file ) ), { recursive: true } );
			cpSync( join( ROOT, file ), at( file ) );
		}
	}
	symlinkSync( join( ROOT, 'node_modules' ), at( 'node_modules' ) );

	const views = at( 'tests/mood-ring-reference/views.json' );
	const more = Object.fromEntries( Object.keys( ERRORS ).map( ( id ) => [ id, { title: id, schemes: 'none' } ] ) );
	write( views, { ...json( views ), ...more, trial: { title: 'A trial', schemes: 'all' }, listed: { title: 'A listed failure', schemes: 'none' } } );
	const view = ( html ) => `<?php\ndeclare( strict_types=1 );\nreturn static function ( string $address ): void {\n\techo '${ html }';\n};\n`;
	writeFileSync(
		at( 'tests/mood-ring-reference/views/trial.php' ),
		view( `<style>.trial { background: #fff; color: #767676 } @media screen and (max-width: 782px) { [data-moodring="${ FAILING }"] .trial { color: #777 } }</style><p class="trial">Words</p>` )
	);
	writeFileSync( at( 'tests/mood-ring-reference/views/listed.php' ), view( '<img id="listed" width="9" height="9" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">' ) );

	for ( const [ id, text ] of Object.entries( ERRORS ) ) {
		writeFileSync( at( `tests/mood-ring-reference/views/${ id }.php` ), text );
	}

	const started = npm( 'env:start', [ SITE ] );
	assert.equal( started.code, 0, started.out );
} );

after( () => {
	const gone = npm( 'env:destroy', [ SITE ] );
	rmSync( work, { recursive: true, force: true } );
	assert.equal( gone.code, 0, gone.out );
} );

test( 'the site runs the WordPress and the PHP that sites.json pins', () => {
	const wordpress = npm( 'env:run', [ SITE, 'cli', 'wp', 'core', 'version' ] );
	assert.equal( wordpress.code, 0, wordpress.out );
	assert.ok( wordpress.out.split( /\r?\n/ ).includes( SITES[ SITE ].wordpress ), wordpress.out );
	const php = npm( 'env:run', [ SITE, 'wordpress', 'php', '-r', 'echo "PHP ", PHP_VERSION, PHP_EOL;' ] );
	assert.equal( php.code, 0, php.out );
	assert.ok( php.out.includes( `PHP ${ SITES[ SITE ].php }.` ), php.out );
} );

test( 'each break fails its own test and no other', () => {
	const image = at( `${ images }/${ CHANGED }-320.png` );
	changeOnePixel( image );
	const broken = readFileSync( image );
	const untouched = json( known );
	const gone = { rule: 'color-contrast', element: '.gone', view: 'components-none', issue: 1 };
	write( known, [ ...untouched, { rule: 'image-alt', element: '#listed', view: LISTED, issue: 1 }, gone ] );

	const run = browserTests();

	const expected = { [ LIST ]: 'expected' };
	for ( const view of EVERY ) {
		for ( const engine of [ 'chromium', 'firefox', 'webkit' ] ) {
			expected[ opens( engine, view ) ] = WITH_ERRORS.includes( view ) ? 'unexpected' : 'expected';
		}
		for ( const width of WIDTHS ) {
			// A line that no longer fails, and a failure that is not listed, at one width in one scheme.
			const wrong = view === 'components-none' || ( view === `trial-${ FAILING }` && width === 320 );
			expected[ accessible( view, width ) ] = wrong ? 'unexpected' : 'expected';
			// One pixel one step off, and images that are missing. A view that is added changes no other.
			const differs = ! COMPONENTS.includes( view ) || ( view === CHANGED && width === 320 );
			expected[ matches( view, width ) ] = differs ? 'unexpected' : 'expected';
		}
	}
	const held = /\| (?:views|accessibility|screenshots)\.spec\.mjs \|/;
	const byName = ( [ a ], [ b ] ) => ( a < b ? -1 : 1 );
	assert.deepEqual( Object.entries( run.results ).filter( ( [ name ] ) => held.test( name ) ).sort( byName ), Object.entries( expected ).sort( byName ) );
	assert.deepEqual( Object.entries( run.results ).filter( ( [ name, status ] ) => ! held.test( name ) && status !== 'expected' ), [], 'Every other test passes.' );
	const files = readdirSync( at( 'tests/browser' ) ).filter( ( file ) => file.endsWith( '.spec.mjs' ) );
	const ran = new Set( Object.keys( run.results ).map( ( name ) => name.split( ' | ' )[ 1 ] ) );
	assert.deepEqual( [ ...ran ].sort(), files.sort(), 'The command runs every file of tests.' );
	assert.notEqual( run.code, 0, 'The command fails.' );
	assert.ok( readFileSync( image ).equals( broken ), 'A run leaves the reference image alone.' );
	write( known, untouched );
} );

test( 'a screenshot that differs fails the run by itself, and keeps the three images and the report', () => {
	const results = at( `tests/browser/results/${ SITE }` );
	rmSync( results, { recursive: true, force: true } );
	const run = npm( 'test:browser', [ SITE, 'screenshots.spec.mjs', '-g', `${ CHANGED } at 320 pixels` ] );
	assert.notEqual( run.code, 0, run.out );
	const kept = readdirSync( join( results, 'output' ), { recursive: true } ).map( String );
	for ( const which of [ 'actual', 'expected', 'diff' ] ) {
		assert.equal( kept.filter( ( file ) => file.endsWith( `-${ which }.png` ) ).length, 1, `The ${ which } image, in ${ kept.join( ', ' ) }` );
	}
	assert.ok( existsSync( join( results, 'report/index.html' ) ), 'The report.' );
} );

test( 'a person accepts a screenshot with --update-snapshots, and the run then passes', () => {
	const update = npm( 'test:browser', [ SITE, 'screenshots.spec.mjs', '--update-snapshots' ] );
	assert.equal( update.code, 0, update.out );
	const names = ( views ) => views.flatMap( ( view ) => WIDTHS.map( ( width ) => `${ view }-${ width }.png` ) ).sort();
	assert.deepEqual( readdirSync( at( images ) ).sort(), names( EVERY ) );
	const run = browserTests( [ 'screenshots.spec.mjs' ] );
	assert.equal( run.code, 0, run.out );
	assert.equal( Object.keys( run.results ).length, EVERY.length * WIDTHS.length );
} );

test( 'a malformed line in the list of known failures fails the run', () => {
	const untouched = json( known );
	write( known, [ ...untouched, { rule: 'image-alt', element: '#listed', view: 'listed', issue: 1 } ] );
	const run = browserTests( [ 'accessibility.spec.mjs', '-g', 'the list of known failures' ] );
	write( known, untouched );
	assert.deepEqual( run.results, { [ LIST ]: 'unexpected' } );
	assert.notEqual( run.code, 0 );
} );

/** Runs the browser tests with other numbers in the copy's sites.json. */
function withSites( change, args = [ SITE ], env = {} ) {
	const untouched = json( sites );
	write( sites, change( structuredClone( untouched ) ) );
	try {
		return npm( 'test:browser', [ ...args, 'views.spec.mjs', '-g', 'components-', '--project=chromium', '--reporter=list' ], env );
	} finally {
		write( sites, untouched );
	}
}

const pins = SITES[ SITE ];
const [ major, minor ] = pins.php.split( '.' ).map( Number );
for ( const [ what, pin ] of Object.entries( {
	'another WordPress': { wordpress: '6.9.1' },
	'a later release of the same WordPress': { wordpress: `${ pins.wordpress }.1` },
	'a WordPress whose number starts the same': { wordpress: pins.wordpress.slice( 0, -1 ).replace( /\.$/, '' ) },
	'a PHP one version older': { php: `${ major }.${ minor - 1 }` },
	'a PHP one version newer': { php: `${ major }.${ minor + 1 }` },
	'a PHP whose number starts the same': { php: `${ pins.php }0` },
} ) ) {
	test( `a site is refused when sites.json pins ${ what }`, () => {
		const run = withSites( ( all ) => ( { ...all, [ SITE ]: { ...all[ SITE ], ...pin } } ) );
		assert.notEqual( run.code, 0, run.out );
		assert.ok( run.out.includes( Object.values( pin )[ 0 ] ), `It names the version that is pinned: ${ run.out }` );
		assert.doesNotMatch( run.out, /\d+ passed/, 'No test runs on it.' );
	} );
}

test( 'a site that is not running fails the run', async () => {
	const run = npm( 'test:browser', [ SITE, 'views.spec.mjs' ], { WP_ENV_PORT: String( await freePort() ) } );
	assert.notEqual( run.code, 0, run.out );
	assert.doesNotMatch( run.out, /\d+ passed/ );
} );

test( 'with no site named, the command runs on both, and fails when either does', () => {
	// Both names lead to the one site that runs, each by the port in sites.json.
	const both = ( wrong ) => () => Object.fromEntries( Object.keys( SITES ).map( ( name ) => [ name, { ...pins, port, ...( name === wrong ? { wordpress: '6.9.1' } : {} ) } ] ) );
	const env = { WP_ENV_PORT: undefined };
	const run = withSites( both(), [], env );
	assert.equal( run.code, 0, run.out );
	assert.equal( run.out.match( /\d+ passed/g )?.length, 2, run.out );
	for ( const wrong of [ SITE, OTHER ] ) {
		assert.notEqual( withSites( both( wrong ), [], env ).code, 0, `The ${ wrong } site is refused.` );
	}
} );

test( 'WP_ENV_PORT is one port, so a command then names one site', () => {
	for ( const script of [ 'env:start', 'test:browser' ] ) {
		for ( const args of [ [], Object.keys( SITES ) ] ) {
			const run = npm( script, args );
			assert.notEqual( run.code, 0, `${ script } ${ args.join( ' ' ) }` );
			assert.match( run.out, /WP_ENV_PORT/ );
			assert.doesNotMatch( run.out, /\d+ passed|site started/ );
		}
	}
} );

test( 'env:stop stops the site', async () => {
	const address = `http://localhost:${ port }/wp-login.php`;
	assert.equal( ( await fetch( address ) ).status, 200 );
	const run = npm( 'env:stop', [ SITE ] );
	assert.equal( run.code, 0, run.out );
	await assert.rejects( fetch( address ) );
} );
