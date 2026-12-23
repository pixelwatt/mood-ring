// The three parts of the accessibility check, each on its own: what axe-core is asked and about
// which part of a page, how failures are held to the list, and what is wrong with a list (item 8 of
// "Settled before the build" on issue 8). tests/browser/runner.mjs shows that the command uses them.

import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { TAGS, check, compare, problemsIn } from './accessibility.mjs';
import { ROOT, SITES } from './sites.mjs';
import { VIEWS } from './views.mjs';

/** A page whose scope, or what is around it, holds some markup. */
const pageOf = ( inside, outside = '' ) => `<!DOCTYPE html><html lang="en"><head><title>A page</title></head>
	<body style="background:#fff;font:14px sans-serif">${ outside }<main><div class="moodring"><div class="moodring-page">
	<h1>A page</h1>${ inside }</div></div></main></body></html>`;

const rulesOf = async ( page, ...html ) => {
	await page.setContent( pageOf( ...html ) );
	return ( await check( page ) ).failures.map( ( failure ) => failure.rule );
};

const words = ( color ) => `<p class="words" style="background:#fff;color:${ color }">Words</p>`;
const targets = ( size ) => `<p>${ [ 1, 2 ].map( ( n ) => `<button style="all:unset;display:inline-block;width:${ size }px;height:${ size }px" aria-label="Target ${ n }"></button>` ).join( '' ) }</p>`;
const IMAGE = '<img id="pictured" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">';

test.describe( 'check()', () => {
	test( 'finds nothing on a page that has nothing wrong', async ( { page } ) => {
		expect( await rulesOf( page, words( '#1d2327' ) ) ).toEqual( [] );
	} );

	test( 'gives a failure by its rule and its element', async ( { page } ) => {
		await page.setContent( pageOf( IMAGE ) );
		const { failures } = await check( page );
		expect( failures ).toHaveLength( 1 );
		expect( failures[ 0 ] ).toMatchObject( { rule: 'image-alt', element: '#pictured' } );
	} );

	// One rule for each of axe-core's tags that has a rule it runs. It has none for WCAG 2.2 at level A.
	for ( const [ level, rule, html ] of [
		[ '2.0 A', 'image-alt', IMAGE ],
		[ '2.0 AA', 'color-contrast', words( '#777777' ) ],
		[ '2.1 AA', 'avoid-inline-spacing', '<p style="letter-spacing:0 !important">Words</p>' ],
		[ '2.2 AA', 'target-size', targets( 23 ) ],
	] ) {
		test( `holds a page to WCAG ${ level }`, async ( { page } ) => {
			expect( await rulesOf( page, html ) ).toContain( rule );
		} );
	}

	test( 'passes a contrast just over 4.5 and a target of 24 pixels', async ( { page } ) => {
		expect( await rulesOf( page, words( '#767676' ) + targets( 24 ) ) ).toEqual( [] );
	} );

	test( 'reads the list table inside its wrapper', async ( { page } ) => {
		expect( await rulesOf( page, `<div class="moodring-list-table">${ IMAGE }</div>` ) ).toEqual( [ 'image-alt' ] );
	} );

	test( 'reads every scope on a page', async ( { page } ) => {
		expect( await rulesOf( page, '', `<div class="moodring">${ IMAGE }</div>` ) ).toEqual( [ 'image-alt' ] );
	} );

	test( 'leaves what is outside the scope to wp-admin', async ( { page } ) => {
		expect( await rulesOf( page, '', IMAGE ) ).toEqual( [] );
	} );

	test( 'leaves no part of Mood Ring out, whatever its class', async ( { page } ) => {
		const sheet = readFileSync( join( ROOT, 'dist', 'mood-ring.css' ), 'utf8' );
		const classes = [ ...new Set( sheet.match( /(?<=\.)(?:moodring-[\w-]+|is-[\w-]+)/g ) ) ];
		expect( classes.length ).toBeGreaterThan( 50 );
		await page.setContent( pageOf( classes.map( ( name, index ) => `<div class="${ name }">${ IMAGE.replace( 'pictured', `in-${ index }` ) }</div>` ).join( '' ) ) );
		const found = ( await check( page ) ).failures.map( ( failure ) => failure.element );
		expect( found.sort() ).toEqual( classes.map( ( name, index ) => `#in-${ index }` ).sort() );
	} );

	test( 'asks axe-core for every rule of the six tags, with none switched off', async ( { page } ) => {
		expect( [ ...TAGS ].sort() ).toEqual( [ 'wcag21a', 'wcag21aa', 'wcag22a', 'wcag22aa', 'wcag2a', 'wcag2aa' ] );
		// axe-core as it is, with a note of what it is asked.
		await page.addInitScript( () => {
			let axe;
			window.asked = [];
			Object.defineProperty( window, 'axe', {
				configurable: true,
				set: ( given ) => ( axe = given ),
				get: () => {
					if ( axe?.runPartial && ! axe.runPartial.noted ) {
						const run = axe.runPartial;
						axe.runPartial = ( context, options ) => {
							window.asked.push( options );
							return run( context, options );
						};
						axe.runPartial.noted = true;
					}
					return axe;
				},
			} );
		} );
		await page.goto( 'about:blank' );
		await page.setContent( pageOf( IMAGE ) );
		expect( ( await check( page ) ).failures ).toHaveLength( 1 );
		const asked = await page.evaluate( () => window.asked );
		expect( asked.length ).toBeGreaterThan( 0 );
		for ( const { runOnly, rules = {} } of asked ) {
			expect( runOnly ).toEqual( { type: 'tag', values: TAGS } );
			expect( rules ).toEqual( {} );
		}
	} );

	test( 'gives every element that breaks a rule, and not the first alone', async ( { page } ) => {
		await page.setContent( pageOf( IMAGE + IMAGE.replace( 'pictured', 'second' ) ) );
		expect( ( await check( page ) ).failures.map( ( failure ) => failure.element ).sort() ).toEqual( [ '#pictured', '#second' ] );
	} );

	test( 'gives what axe-core cannot decide apart from what fails', async ( { page } ) => {
		await page.setContent( pageOf( '<p id="unsure" style="background-image:linear-gradient(#fff,#000);color:#777">Words</p>' ) );
		const { failures, undecided } = await check( page );
		expect( failures ).toEqual( [] );
		expect( undecided.map( ( one ) => [ one.rule, one.element ] ) ).toEqual( [ [ 'color-contrast', '#unsure' ] ] );
	} );
} );

const [ here, elsewhere ] = VIEWS.map( ( view ) => view.id );
const [ site, otherSite ] = Object.keys( SITES );
const failure = ( more = {} ) => ( { rule: 'color-contrast', element: '.a > b', why: 'Because.', ...more } );
const line = ( more = {} ) => ( { rule: 'color-contrast', element: '.a > b', view: here, issue: 50, ...more } );
const where = ( more = {} ) => ( { view: here, site, width: 1200, ...more } );

test.describe( 'compare()', () => {
	test( 'lets a failure through that a line lists', () => {
		expect( compare( [ failure() ], [ line() ], where() ) ).toEqual( { added: [], gone: [] } );
		expect( compare( [ failure() ], [ line( { site, width: 1200 } ) ], where() ) ).toEqual( { added: [], gone: [] } );
	} );

	test( 'gives a failure that no line lists', () => {
		expect( compare( [ failure() ], [], where() ).added ).toEqual( [ failure() ] );
	} );

	for ( const [ what, more ] of Object.entries( {
		rule: { rule: 'color-contrast-enhanced' },
		element: { element: '.a > b:nth-child(2)' },
		screen: { view: elsewhere },
		site: { site: otherSite },
		width: { width: 320 },
	} ) ) {
		test( `takes no line for another ${ what } as this failure's`, () => {
			expect( compare( [ failure() ], [ line( more ) ], where() ).added ).toEqual( [ failure() ] );
		} );
	}

	test( 'gives a line that no longer fails', () => {
		expect( compare( [], [ line() ], where() ) ).toEqual( { added: [], gone: [ line() ] } );
		const both = [ line(), line( { element: '.c' } ) ];
		expect( compare( [ failure() ], both, where() ) ).toEqual( { added: [], gone: [ both[ 1 ] ] } );
	} );

	test( 'holds a line with no site and no width to both sites and both widths', () => {
		for ( const more of [ {}, { width: 320 }, { site: otherSite }, { site: otherSite, width: 320 } ] ) {
			expect( compare( [], [ line() ], where( more ) ).gone ).toEqual( [ line() ] );
			expect( compare( [ failure() ], [ line() ], where( more ) ).added ).toEqual( [] );
		}
	} );

	test( 'does not call a line for another screen, site or width gone', () => {
		for ( const more of [ { view: elsewhere }, { site: otherSite }, { width: 320 } ] ) {
			expect( compare( [], [ line( more ) ], where() ).gone ).toEqual( [] );
		}
	} );
} );

test.describe( 'problemsIn()', () => {
	test( 'finds nothing wrong with an empty list or with whole lines', () => {
		expect( problemsIn( [] ) ).toEqual( [] );
		expect( problemsIn( [ line(), line( { view: elsewhere, site } ), line( { element: '.c', width: 320 } ) ] ) ).toEqual( [] );
	} );

	const without = ( key ) => Object.fromEntries( Object.entries( line() ).filter( ( [ name ] ) => name !== key ) );
	for ( const [ what, list ] of Object.entries( {
		'a list that is no list': { 0: line() },
		'nothing at all': null,
		'a line that is no object': [ 'color-contrast' ],
		'a line that is null': [ null ],
		...Object.fromEntries( [ 'rule', 'element', 'view', 'issue' ].map( ( key ) => [ `a line with no ${ key }`, [ without( key ) ] ] ) ),
		...Object.fromEntries( [ 'rule', 'element' ].map( ( key ) => [ `an empty ${ key }`, [ line( { [ key ]: '' } ) ] ] ) ),
		'a rule that is no string': [ line( { rule: 1 } ) ],
		'a screen that does not exist': [ line( { view: 'components' } ) ],
		'an issue in words': [ line( { issue: '#50' } ) ],
		'an issue of 0': [ line( { issue: 0 } ) ],
		'an issue that is no whole number': [ line( { issue: 1.5 } ) ],
		'a site that does not exist': [ line( { site: 'middle' } ) ],
		'a width that no test has': [ line( { width: 321 } ) ],
		'a width in words': [ line( { width: '320' } ) ],
		'a key that nothing reads': [ line( { widht: 320 } ) ],
		'a wrong line after a right one': [ line(), without( 'issue' ) ],
	} ) ) {
		test( `finds ${ what }`, () => {
			const problems = problemsIn( list );
			expect( problems.length ).toBeGreaterThan( 0 );
			for ( const problem of problems ) {
				expect( problem ).toMatch( /\S/ );
			}
		} );
	}
} );
