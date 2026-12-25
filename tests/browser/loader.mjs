// The loader on a running WordPress: the checks that MR-01 and the reviews of the loader carried to
// brief MR-08 (issue 63). The unit tests run the loader against stand-ins. Here WordPress itself
// includes the plugins and the theme, activates and uninstalls them, and shows what is reported.
//
//     npm run test:loader -- [oldest] [newest]
//
// The sites must be running. The fixture products of tests/mood-ring-loader are put on each site, and
// taken off again at the end. A run changes which plugins and which theme are active, so nothing else
// may use the site meanwhile. A run that was cut short leaves them there: the next run puts all back.

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { after, before, beforeEach, describe, test } from 'node:test';
import { folder, open } from './loader-site.mjs';
import { ROOT, readArguments } from './sites.mjs';

let names;
try {
	const read = readArguments( process.argv.slice( 2 ) );
	if ( read.rest.length ) {
		throw new Error( `Not a site: ${ read.rest.join( ' ' ) }` );
	}
	names = read.names;
} catch ( error ) {
	console.error( error.message );
	process.exit( 2 );
}

const HEADERS = JSON.parse( readFileSync( join( ROOT, 'tests/mood-ring-loader/headers.json' ), 'utf8' ) );

const PLUGINS = '/var/www/html/wp-content/plugins';
const copyOf = ( plugin ) => `${ PLUGINS }/${ plugin }/mood-ring`;
const OLDER = copyOf( 'example-older' );
const NEWER = copyOf( 'example-newer' );
const THEME = '/var/www/html/wp-content/themes/example-theme/mood-ring';

/** A string as example-asked reads it, byte for byte. */
const string = ( value ) => ( { hex: Buffer.from( value, 'latin1' ).toString( 'hex' ) } );
/** A folder's path as a string of one character for each byte. */
const path = ( ...args ) => folder( ...args ).toString( 'latin1' );
/** The notices WordPress printed about Mood Ring, each to the sentence it adds itself. */
const notices = ( body ) =>
	[ ...body.matchAll( /Function mood_ring_1_announce was called <strong>incorrectly<\/strong>\. ([^]*?) Please see <a /g ) ].map( ( [ , words ] ) => words );
/** The addresses of Mood Ring's stylesheet, in the order a page prints them. */
const styles = ( body ) => [ ...body.matchAll( /<link\b[^>]*\bid='mood-ring-1-css'[^>]*\bhref='([^']*)'/g ) ].map( ( [ , href ] ) => href );
const screen = ( plugin, more = '' ) => `/wp-admin/admin.php?page=${ plugin }${ more }`;

/** Nothing about Mood Ring was reported, to WordPress or on the page. */
const silent = ( page ) => {
	assert.deepEqual( page.seen.reports, [] );
	assert.doesNotMatch( page.body, /mood_ring_1_announce|Mood Ring 1/ );
};

for ( const name of names ) {
	describe( `The loader on the ${ name } WordPress`, () => {
		let site;
		before( async () => {
			site = await open( name );
		} );
		after( () => site?.close() );

		/** Announces copies through example-asked, beside an older sound copy unless it is `alone`. */
		const ask = ( asked, alone = false ) =>
			site.activate( [ ...( alone ? [] : [ 'example-older' ] ), 'example-asked' ], {
				asked: asked.map( ( one ) => ( { address: string( `${ site.address }/wp-content/mood-ring` ), ...one } ) ),
			} );

		describe( 'the hook the copy is chosen on', () => {
			const watched = { 'plugins_loaded@last': 0, 'after_setup_theme@0': 0, 'after_setup_theme@1': 1, 'after_setup_theme@10': 1 };

			for ( const [ what, plugin, runs, version ] of [
				[ 'a theme with a newer copy than a plugin runs its own', 'example-older', THEME, '1.9.0' ],
				[ 'a plugin with a newer copy than the theme runs its own', 'example-newer', NEWER, '1.10.0' ],
			] ) {
				test( `${ what }, for a visitor and in wp-admin, and both had announced before after_setup_theme`, async () => {
					site.activate( [ plugin ], { theme: true } );
					for ( const page of [ await site.get( '/', site.visitor ), await site.get( screen( plugin ) ) ] ) {
						assert.equal( page.status, 200 );
						assert.equal( page.seen.theme, 'example-theme' );
						assert.deepEqual( Object.keys( page.seen.included ), [ plugin, 'example-theme' ], 'WordPress includes the plugin, then the theme.' );
						for ( const included of Object.values( page.seen.included ) ) {
							assert.deepEqual( included, { sandbox: null, uninstalls: 0, setup: 0 } );
						}
						assert.deepEqual( page.seen.ran, [ runs ], 'One copy\'s PHP ran.' );
						assert.equal( page.seen.fired, 1 );
						silent( page );
					}
					const [ href, ...more ] = styles( ( await site.get( screen( plugin ) ) ).body );
					assert.deepEqual( more, [] );
					assert.equal( href, `${ site.address }${ runs.replace( '/var/www/html', '' ) }/dist/mood-ring.css?ver=${ version }` );
					assert.equal( ( await site.visitor.get( href ) ).status(), 200 );
					assert.deepEqual( styles( ( await site.get( '/wp-admin/index.php' ) ).body ), [], 'No other screen gets it.' );
				} );
			}

			test( 'the copy is chosen at priority 0: a callback hooked before finds nothing loaded there, and Mood Ring loaded at 1 and at 10', async () => {
				site.activate( [], { theme: true } );
				const page = await site.get( '/' );
				assert.deepEqual( page.seen.ran, [ THEME ] );
				assert.deepEqual( page.seen.loaded, watched );
				site.activate( [ 'example-older' ], { theme: true } );
				assert.deepEqual( ( await site.get( '/' ) ).seen.loaded, watched );
			} );
		} );

		test( 'WordPress\'s own get_file_data() reads a Version header as the unit tests\' stand-in does', () => {
			const given = Buffer.from( JSON.stringify( HEADERS ) ).toString( 'base64' );
			const read = site.php( `
				$file = tempnam( sys_get_temp_dir(), 'header' );
				$read = array();
				foreach ( json_decode( base64_decode( '${ given }' ), true ) as $header ) {
					file_put_contents( $file, str_repeat( ' ', $header['pad'] ?? 0 ) . $header['file'] );
					$read[ $header['what'] ] = get_file_data( $file, array( 'v' => 'Version' ) )['v'];
				}
				foreach ( array( 'mood-ring', 'plugins/example-newer/mood-ring', 'themes/example-theme/mood-ring' ) as $copy ) {
					$read[ $copy ] = get_file_data( WP_CONTENT_DIR . '/' . $copy . '/mood-ring.php', array( 'v' => 'Version' ) )['v'];
				}
				unlink( $file );
				return $read;
			` );
			assert.deepEqual( read, {
				...Object.fromEntries( HEADERS.map( ( header ) => [ header.what, header.version ] ) ),
				'mood-ring': readFileSync( join( ROOT, 'mood-ring.php' ), 'utf8' ).match( /^ \* Version:\s*(\S+)$/m )[ 1 ],
				'plugins/example-newer/mood-ring': '1.10.0',
				'themes/example-theme/mood-ring': '1.9.0',
			} );
		} );

		describe( 'the request that activates a plugin', () => {
			/** Clicks "Activate" on the Plugins screen. */
			const click = async ( plugin ) => {
				const { body } = await site.get( '/wp-admin/plugins.php' );
				const link = body.match( new RegExp( `href="(plugins\\.php\\?action=activate&amp;plugin=${ plugin }[^"]*)"` ) );
				assert.ok( link, `The Plugins screen offers to activate ${ plugin }.` );
				const page = await site.get( `/wp-admin/${ link[ 1 ].replaceAll( '&amp;', '&' ) }` );
				assert.equal( page.status, 302 );
				return page;
			};
			const landing = async ( page ) => ( await site.get( new URL( page.location, `${ site.address }/wp-admin/` ).href ) ).body;

			test( 'WP_SANDBOX_SCRAPING is defined before the plugin is included, its copy is ignored without a report, and it runs on the next request', async () => {
				site.activate( [ 'example-older' ] );
				const page = await click( 'example-newer' );
				assert.deepEqual( page.seen.included[ 'example-older' ], { sandbox: null, uninstalls: 0, setup: 0 } );
				assert.deepEqual( page.seen.included[ 'example-newer' ], { sandbox: true, uninstalls: 0, setup: 1 }, 'It is included after the choice.' );
				assert.deepEqual( page.seen.ran, [ OLDER ] );
				silent( page );
				assert.match( page.location, /[?&]activate=true/ );
				assert.doesNotMatch( page.location, /error/ );
				assert.doesNotMatch( await landing( page ), /unexpected output/ );

				const next = await site.get( '/' );
				assert.deepEqual( next.seen.ran, [ NEWER ] );
				assert.equal( next.seen.included[ 'example-newer' ].sandbox, null );
				silent( next );
			} );

			test( 'a product that gives a bad argument still ends in "unexpected output", so the test above can fail', async () => {
				ask( [ { folder: string( '/' ) } ] );
				site.php( "update_option( 'active_plugins', array( 'example-older/example-older.php' ) );" );
				const page = await click( 'example-asked' );
				assert.equal( page.seen.reports.length, 1 );
				assert.match( page.location, /[?&]error=true/ );
				assert.match( await landing( page ), /unexpected output/ );
			} );

			test( 'a copy announced on init is reported on an ordinary request, and not on the file editors\' request, where the constant is defined throughout', async () => {
				site.activate( [ 'example-older', 'example-late' ] );
				const ordinary = await site.get( '/' );
				assert.equal( ordinary.seen.sandbox, null );
				assert.deepEqual( ordinary.seen.ran, [ OLDER ] );
				assert.equal( ordinary.seen.reports.length, 1 );
				assert.equal( notices( ordinary.body ).length, 1 );
				assert.match( notices( ordinary.body )[ 0 ], new RegExp( `the copy in ${ copyOf( 'example-late' ) }, because .*after_setup_theme` ) );

				// WordPress knows its own request by these two, which the editor makes before it sends it.
				site.php( "set_transient( 'scrape_key_loader', 'nonce', 60 );" );
				const editors = await site.get( '/?wp_scrape_key=loader&wp_scrape_nonce=nonce' );
				assert.equal( editors.seen.sandbox, true );
				assert.deepEqual( editors.seen.ran, [ OLDER ] );
				silent( editors );
			} );
		} );

		describe( 'the request that uninstalls a plugin', () => {
			beforeEach( async () => {
				site.files( 'up' );
				site.php( "foreach ( array( 'one', 'two', 'file' ) as $name ) { delete_option( 'mood_ring_loader_uninstalled_' . $name ); } update_option( 'uninstall_plugins', array() );" );
				// Each product was active once, which is when WordPress notes its uninstall hook.
				site.activate( [ 'example-hook-one', 'example-hook-two', 'example-uninstall-file' ] );
				await site.get( '/' );
				assert.deepEqual( site.php( "return array_keys( get_option( 'uninstall_plugins' ) );" ), [ 'example-hook-one/example-hook-one.php', 'example-hook-two/example-hook-two.php' ] );
				site.activate( [ 'example-older' ] );
			} );
			after( () => site.files( 'up' ) );

			/** Deletes plugins with the bulk action of the Plugins screen. */
			const remove = async ( ...plugins ) => {
				const { body } = await site.get( '/wp-admin/plugins.php' );
				const nonce = body.match( /id="_wpnonce" name="_wpnonce" value="(\w+)"/ )?.[ 1 ];
				assert.ok( nonce, 'The form of the Plugins screen has a nonce.' );
				const form = new URLSearchParams( { action: 'delete-selected', 'verify-delete': '1', _wpnonce: nonce } );
				plugins.forEach( ( plugin ) => form.append( 'checked[]', `${ plugin }/${ plugin }.php` ) );
				const page = await site.post( '/wp-admin/plugins.php', form );
				const left = site.php( `return array_values( array_filter( json_decode( '${ JSON.stringify( plugins ) }' ), static fn( $plugin ) => file_exists( WP_PLUGIN_DIR . '/' . $plugin ) ) );` );
				assert.deepEqual( left, [], 'WordPress deleted them.' );
				return page;
			};
			const uninstalled = ( which ) => site.php( `return get_option( 'mood_ring_loader_uninstalled_${ which }' );` );

			test( 'pre_uninstall_plugin has fired when a plugin with an uninstall hook is included, and its copy is ignored without a report', async () => {
				const page = await remove( 'example-hook-one' );
				assert.deepEqual( page.seen.included[ 'example-hook-one' ], { sandbox: null, uninstalls: 1, setup: 1 } );
				assert.equal( uninstalled( 'one' ), 'the hook ran' );
				assert.deepEqual( page.seen.ran, [ OLDER ] );
				assert.equal( page.seen.fired, 1 );
				silent( page );
			} );

			test( 'two such products deleted in one bulk action are both ignored without a report', async () => {
				const page = await remove( 'example-hook-one', 'example-hook-two' );
				assert.deepEqual( page.seen.included[ 'example-hook-one' ], { sandbox: null, uninstalls: 1, setup: 1 } );
				assert.deepEqual( page.seen.included[ 'example-hook-two' ], { sandbox: null, uninstalls: 2, setup: 1 } );
				assert.equal( uninstalled( 'one' ), 'the hook ran' );
				assert.equal( uninstalled( 'two' ), 'the hook ran' );
				assert.deepEqual( page.seen.ran, [ OLDER ] );
				silent( page );
			} );

			test( 'a plugin with an uninstall.php is uninstalled without its main file, so nothing is announced', async () => {
				const page = await remove( 'example-uninstall-file' );
				assert.equal( uninstalled( 'file' ), 'the file ran' );
				assert.deepEqual( Object.keys( page.seen.included ), [ 'example-older' ] );
				assert.deepEqual( page.seen.ran, [ OLDER ] );
				silent( page );
			} );

			test( 'a product that announces too late is not reported once pre_uninstall_plugin has fired, and is on a request that uninstalls nothing', async () => {
				// It announces as WordPress says that a plugin's files are gone.
				ask( [ { folder: string( path( 'sound' ) ), hook: 'deleted_plugin' } ] );
				const nothing = await remove( 'example-late' );
				assert.equal( nothing.seen.reports.length, 1, 'example-late has no uninstall code, so the hook does not fire.' );
				assert.equal( notices( nothing.body ).length, 1 );

				const page = await remove( 'example-hook-one' );
				assert.equal( page.seen.included[ 'example-hook-one' ].uninstalls, 1 );
				assert.deepEqual( page.seen.ran, [ OLDER ] );
				silent( page );
			} );
		} );

		for ( const [ when, what ] of [ [ 'head', 'on admin_head' ], [ 'draw', 'as it is drawn' ] ] ) {
			test( `a screen marked late, ${ what }, gets the stylesheet once, at the foot of the page`, async () => {
				site.activate( [ 'example-marks-late' ] );
				assert.deepEqual( styles( ( await site.get( screen( 'example-marks-late' ) ) ).body ), [], 'Not marked, it gets none.' );
				const { body } = await site.get( screen( 'example-marks-late', `&when=${ when }` ) );
				assert.deepEqual( styles( body ), [ `${ site.address }/wp-content/plugins/example-marks-late/mood-ring/dist/mood-ring.css?ver=1.2.0` ] );
				const drawn = body.indexOf( 'id="example-drawn"' );
				const footer = body.indexOf( 'id="wpfooter"' );
				assert.ok( drawn > 0 && footer > drawn );
				assert.ok( body.indexOf( 'mood-ring-1-css' ) > footer );
			} );
		}

		// Each way a copy is reported. The folder ends in a slash, and no report but the first shows it.
		const reports = ( end = '' ) => {
			const at = ( kind ) => `${ path( kind, end ) }`;
			const slashed = ( kind ) => string( `${ at( kind ) }/` );
			const missing = 'because mood-ring.php or src/boot.php is missing';
			return {
				'a folder that is only a slash': { asked: { folder: string( '/' ) }, says: [ 'given "/" as the folder', `"SITE/wp-content/mood-ring" as the address` ] },
				'a folder that is empty': { asked: { folder: string( '' ) }, says: [ 'given "" as the folder' ] },
				'a folder that is not a string': { asked: { folder: { is: 7 } }, says: [ `"SITE/wp-content/mood-ring" as the address` ] },
				'an address that is only slashes': { asked: { folder: slashed( 'sound' ), address: string( '//' ) }, says: [ `given "${ at( 'sound' ) }/" as the folder`, '"//" as the address' ] },
				'an address that is empty': { asked: { folder: slashed( 'sound' ), address: string( '' ) }, says: [ `given "${ at( 'sound' ) }/" as the folder and "" as the address` ] },
				'an address that is not a string': { asked: { folder: slashed( 'sound' ), address: { is: null } }, says: [ `given "${ at( 'sound' ) }/" as the folder` ] },
				'a copy that is late': { asked: { folder: slashed( 'sound' ), hook: 'init' }, says: [ `the copy in ${ at( 'sound' ) }, because it was announced after` ] },
				'a folder with no src/boot.php': { asked: { folder: slashed( 'no-boot' ) }, says: [ `the copy in ${ at( 'no-boot' ) }, ${ missing }` ] },
				'a folder with no mood-ring.php': { asked: { folder: slashed( 'no-entry' ) }, says: [ `the copy in ${ at( 'no-entry' ) }, ${ missing }` ] },
				'a version of another form': { asked: { folder: slashed( 'bad-version' ) }, says: [ `the copy in ${ at( 'bad-version' ) }, whose version is "1.10".` ] },
				'a boot file that returns nothing PHP can call': {
					asked: { folder: slashed( 'boot-returns-nothing' ) },
					says: [ `the copy in ${ at( 'boot-returns-nothing' ) }, whose version is "1.10.0", and that copy's src/boot.php did not return anything PHP can call` ],
					ran: [ at( 'boot-returns-nothing' ) ],
				},
			};
		};

		describe( 'every report', () => {
			before( () => site.debug( true, true ) );
			after( () => site.debug( true, true ) );

			/** What each person's page holds. The older copy runs, or none does after a boot file. */
			const look = async ( report ) => {
				ask( [ report.asked ] );
				const pages = [];
				for ( const [ who, user ] of [ [ site.admin, 1 ], [ site.visitor, 0 ] ] ) {
					const page = await site.get( '/', who );
					assert.equal( page.status, 200 );
					assert.equal( page.seen.user, user );
					assert.equal( page.seen.reports.length, 1 );
					assert.deepEqual( page.seen.ran, report.ran ?? [ OLDER ] );
					assert.equal( page.seen.fired, report.ran ? 0 : 1 );
					pages.push( page );
				}
				return pages;
			};

			for ( const [ what, report ] of Object.entries( reports() ) ) {
				test( `with WP_DEBUG and error display on, everyone sees ${ what }`, async () => {
					for ( const page of await look( report ) ) {
						const shown = notices( page.body );
						assert.equal( shown.length, 1 );
						for ( const words of report.says ) {
							assert.ok( shown[ 0 ].includes( words.replace( 'SITE', site.address ) ), `${ shown[ 0 ] } says: ${ words }` );
						}
					}
				} );
			}

			for ( const [ debug, display ] of [ [ true, false ], [ false, true ], [ false, false ] ] ) {
				test( `with WP_DEBUG ${ debug ? 'on' : 'off' } and error display ${ display ? 'on' : 'off' }, nobody sees any`, async () => {
					await site.debug( debug, display );
					for ( const report of Object.values( reports() ) ) {
						for ( const page of await look( report ) ) {
							assert.equal( page.seen.debug, debug );
							assert.equal( page.seen.display, display );
							assert.doesNotMatch( page.body, /mood_ring_1_announce|Mood Ring 1|mood-ring-loader\/folders/ );
							assert.match( page.body, /^\s*<!doctype html>/i, 'Nothing is printed before the page, where a report would be.' );
						}
					}
				} );
			}
		} );

		describe( 'a folder whose name is not valid UTF-8', () => {
			const plain = reports();
			for ( const [ what, report ] of Object.entries( reports( '\xFF' ) ) ) {
				if ( ! JSON.stringify( report.says ).includes( '\xFF' ) ) {
					continue;
				}
				test( `nothing stands in its place in the report of ${ what }`, async () => {
					ask( [ report.asked ] );
					const page = await site.get( '/' );
					assert.equal( page.status, 200 );
					assert.deepEqual( page.seen.ran, report.ran ?? [ OLDER ] );
					const [ shown, ...more ] = notices( page.body );
					assert.deepEqual( more, [] );
					for ( const words of plain[ what ].says ) {
						const empty = words.replace( /\/tmp\/[^" ,]*/, '' );
						assert.ok( shown.includes( empty ), `${ shown } says: ${ empty }` );
					}
					for ( const words of [ page.body, page.seen.reports[ 0 ].message ] ) {
						assert.doesNotMatch( words, /mood-ring-loader|\xFF|\xEF\xBF\xBD/, 'No part of the path, and no mark for the byte.' );
					}
				} );
			}

			test( 'a sound copy in it, alone and in time, runs, and its stylesheet is on the marked screen', async () => {
				ask( [ { folder: string( path( 'sound', '\xFF' ) ), entry: true } ], true );
				const page = await site.get( screen( 'example-asked' ) );
				assert.equal( page.status, 200 );
				assert.deepEqual( page.seen.ran, [ path( 'sound', '\xFF' ) ] );
				assert.equal( page.seen.fired, 1 );
				assert.deepEqual( styles( page.body ), [ `${ site.address }/wp-content/mood-ring/dist/mood-ring.css?ver=1.10.0` ] );
				silent( page );
			} );
		} );

		describe( 'a folder that holds a control byte', () => {
			const codes = [ ...Array( 32 ).keys(), 127 ];
			// What WordPress shows in the byte's place. It drops all but these.
			const kept = { 9: '\t', 10: '\n', 13: name === 'oldest' ? '\r' : '\n', 127: '\x7F' };

			test( 'the notice drops it, but for a tab, a line feed, a carriage return and a delete, a callback on doing_it_wrong_run gets it, and the older copy runs', async () => {
				// The NUL is after a folder that is sound without it, and the others after one that is not there.
				// Each name is another, because PHP prints a notice that repeats the last one once.
				const at = ( code ) => path( code === 0 ? 'sound' : `not-there-${ code }` );
				ask( codes.map( ( code ) => ( { folder: string( at( code ) + String.fromCharCode( code ) ) } ) ) );
				const page = await site.get( '/' );
				assert.equal( page.status, 200 );
				assert.doesNotMatch( page.body, /Fatal error|Uncaught/ );
				assert.deepEqual( page.seen.ran, [ OLDER ] );
				assert.equal( page.seen.fired, 1 );
				const says = ( of ) => ( words ) => words.match( /the copy in ([^]*), because mood-ring\.php or src\/boot\.php is missing/ )?.[ 1 ] ?? `${ of }: ${ words }`;
				assert.deepEqual( page.seen.reports.map( ( report ) => says( 'the message' )( report.message ) ), codes.map( ( code ) => at( code ) + String.fromCharCode( code ) ) );
				assert.deepEqual( notices( page.body ).map( says( 'the notice' ) ), codes.map( ( code ) => at( code ) + ( kept[ code ] ?? '' ) ) );
			} );
		} );
	} );
}
