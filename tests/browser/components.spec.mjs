// The first rule of brief MR-08: every component of the spec's Components table is on the reference
// screen, in each scheme and in none, in the states that item 3 of "Settled before the build" on
// issue 8 names. Read from the page a browser drew, on a running WordPress.

import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { openView } from './open.mjs';
import { ROOT } from './sites.mjs';
import { VIEWS } from './views.mjs';

const read = ( ...path ) => readFileSync( join( ROOT, ...path ), 'utf8' );
const { schemes } = JSON.parse( read( 'tokens', 'schemes.json' ) );
const palette = JSON.parse( read( 'tokens', 'palette.json' ) );
const STATUSES = [ 'success', 'info', 'warning', 'error' ];

/** Each type of control, by its own control in a field row. A multiselect's boxes share a name that ends in []. */
const CONTROLS = {
	text: 'input[type="text"].moodring-input',
	textarea: 'textarea.moodring-textarea',
	number: 'input[type="number"].moodring-input--number',
	select: 'select.moodring-select',
	multiselect: 'input[type="checkbox"].moodring-checkbox[name$="[]"]',
	checkbox: 'input[type="checkbox"].moodring-checkbox:not([name$="[]"])',
	radio: 'input[type="radio"].moodring-radio',
	toggle: 'input[type="checkbox"].moodring-toggle',
	pills: 'input[type="radio"].moodring-pill__input',
};

/** The fifteen combinations of WordPress's button classes, as tests/php/Unit/Css/ListTableScreen.php lists them. */
const BUTTONS = [
	...read( 'tests', 'php', 'Unit', 'Css', 'ListTableScreen.php' )
		.match( /const BUTTONS = array\((.*?)\n\t\);/s )[ 1 ]
		.matchAll( /^\t\t'([^']+)'\s*=>/gm ),
].map( ( found ) => found[ 1 ] );

/** The three forms of a button of Mood Ring's own, in each of its four styles (brief of issue 57). */
const BUTTON_FORMS = [ 'button, live', 'button, disabled', 'a, live' ].flatMap( ( form ) =>
	[ 'primary', 'secondary', 'destructive', 'link' ].map( ( style ) => `${ form }: moodring-button moodring-button--${ style }` )
);

const sorted = ( words ) => words.split( /\s+/ ).filter( Boolean ).sort().join( ' ' );

/** A field row that holds something, and can be seen. */
async function seesRow( scope, what, has ) {
	await expect( scope.locator( '.moodring-field' ).filter( { has: scope.page().locator( has ) } ).first(), what ).toBeVisible();
}

/** Each row of the Components table, by its words, with the test of what must be on the screen. */
const ON_THE_SCREEN = {
	"Page header, with the product's logo and version": async ( scope ) => {
		const header = scope.locator( '.moodring-header' );
		await expect( header ).toHaveCount( 1 );
		await expect( header.getByRole( 'heading', { level: 1 } ) ).toHaveText( /\S/ );
		await expect( header.locator( '.moodring-header__version' ) ).toHaveText( /^Version \d/ );
		const logo = header.locator( 'img.moodring-header__logo' );
		await expect( logo ).toBeVisible();
		expect( await logo.evaluate( ( image ) => image.complete && image.naturalWidth > 0 ), 'The logo loads.' ).toBe( true );
	},
	Tabs: async ( scope ) => {
		const tabs = scope.locator( 'nav.moodring-tabs a' );
		expect( await tabs.count(), 'More than one tab.' ).toBeGreaterThan( 1 );
		await expect( scope.locator( 'nav.moodring-tabs a[aria-current="page"]' ) ).toHaveCount( 1 );
		await expect( tabs.first() ).toBeVisible();
	},
	'Section with a header band': async ( scope ) => {
		await expect( scope.locator( '.moodring-section__header' ).filter( { has: scope.page().locator( 'h2' ) } ).first() ).toBeVisible();
	},
	'Field row: label, control, description, error, an inherited-value state and a locked state': async ( scope ) => {
		await seesRow( scope, 'a label', '.moodring-field__label' );
		await seesRow( scope, 'a control', '.moodring-field__control' );
		await seesRow( scope, 'a description', '.moodring-field__description' );
		await seesRow( scope, 'an error', '.moodring-field__error' );
		await seesRow( scope, 'a required field', '.moodring-field__required' );
		await seesRow( scope, 'an inherited value', '.moodring-field__inherited' );
		await seesRow( scope, 'the box to inherit, checked', '.moodring-field__inherit input:checked' );
		await seesRow( scope, 'a locked field', '.moodring-field__locked' );
	},
	'Controls: text, textarea, number, select, multiselect, checkbox, radio, toggle, choice pills': async ( scope ) => {
		const inherit = ':not(.moodring-field__inherit *)';
		for ( const [ type, control ] of Object.entries( CONTROLS ) ) {
			await seesRow( scope, `${ type }, live`, `.moodring-field__control ${ control }:enabled${ inherit }` );
			const locked = scope
				.locator( '.moodring-field' )
				.filter( { has: scope.page().locator( '.moodring-field__locked' ) } )
				.filter( { has: scope.page().locator( `${ control }:disabled${ inherit }` ) } );
			await expect( locked.first(), `${ type }, locked` ).toBeVisible();
		}
	},
	'Buttons: primary, secondary, destructive, link': async ( scope ) => {
		// Whatever carries the class, outside the list table, whose cells hold buttons of their own.
		const drawn = await scope.locator( '.moodring-button:not(.moodring-list-table *)' ).evaluateAll( ( all ) => all.map( ( at ) => {
			// An element that only says it is disabled still sends its form, so it is a form of its own here.
			const says = at.hasAttribute( 'disabled' ) || at.hasAttribute( 'aria-disabled' );
			const state = at.matches( ':disabled' ) ? 'disabled' : says ? 'said to be disabled' : 'live';
			const box = at.getBoundingClientRect();
			return {
				form: `${ at.localName }, ${ state }: ${ [ ...at.classList ].sort().join( ' ' ) }`,
				seen: at.checkVisibility( { opacityProperty: true, visibilityProperty: true } ) && box.width > 0 && box.height > 0,
				words: at.innerText.trim() !== '',
				leads: at.localName !== 'a' || at.hasAttribute( 'href' ),
			};
		} ) );
		expect( [ ...new Set( drawn.map( ( at ) => at.form ) ) ].sort(), 'Each style in each form, and no other form.' ).toEqual( [ ...BUTTON_FORMS ].sort() );
		expect( drawn.filter( ( at ) => ! at.seen || ! at.words || ! at.leads ), 'Each can be seen, has words, and leads somewhere when it is a link.' ).toEqual( [] );
	},
	'Notices and status badges, in the four status colors': async ( scope ) => {
		for ( const status of STATUSES ) {
			await expect( scope.locator( `.moodring-notice--${ status }:not(.is-dismissible)` ).first(), `a ${ status } notice` ).toBeVisible();
			await expect( scope.locator( `.moodring-badge--${ status }:not(.moodring-status-table *):not(.moodring-list-table *)` ).first(), `a ${ status } badge` ).toBeVisible();
		}
		// The button is WordPress's own, which its script adds.
		await expect( scope.locator( '.moodring-notice.is-dismissible button.notice-dismiss' ).first(), 'a notice that can be dismissed' ).toBeVisible();
	},
	'Status table': async ( scope ) => {
		for ( const status of STATUSES ) {
			await expect( scope.locator( `.moodring-status-table tr .moodring-badge--${ status }` ).first(), `a ${ status } row` ).toBeVisible();
		}
	},
	'List table skin': async ( scope ) => {
		await expect( scope.locator( '.moodring-list-table table.wp-list-table' ) ).toBeVisible();
	},
	'Wizard steps': async ( scope ) => {
		const steps = scope.locator( 'ol.moodring-steps > li' );
		await expect( steps.filter( { hasText: 'Done:' } ).first(), 'a done step' ).toBeVisible();
		await expect( scope.locator( 'ol.moodring-steps > li[aria-current="step"]' ), 'the current step' ).toBeVisible();
		await expect( steps.last(), 'a coming step' ).toBeVisible();
		await expect( steps.last() ).not.toHaveText( /Done:/ );
		await expect( steps.last() ).not.toHaveAttribute( 'aria-current' );
	},
};

/**
 * The rows that are not on the screen yet, each with its issue and what it would look like there.
 * When one arrives, its test fails here: move the row to ON_THE_SCREEN.
 */
const NOT_THERE_YET = {
	'Repeatable group': { issue: 7, element: '[class*="moodring-repeat"], [class*="moodring-group"], .cmb-repeatable-group' },
};

test( 'every row of the Components table is on the screen or named here with its issue', () => {
	const section = read( 'docs', 'spec.md' ).match( /^## Components\n(.*?)^## /ms )[ 1 ];
	const rows = [ ...section.matchAll( /^\| (.+?) \| .+ \|$/gm ) ].map( ( row ) => row[ 1 ] ).filter( ( row ) => row !== 'Component' && ! /^-+$/.test( row ) );
	expect( [ ...Object.keys( ON_THE_SCREEN ), ...Object.keys( NOT_THERE_YET ) ].sort() ).toEqual( rows.sort() );
} );

test( 'the repeatable group is the one component that is named as missing', () => {
	expect( Object.keys( NOT_THERE_YET ) ).toEqual( [ 'Repeatable group' ] );
} );

test( 'the components have one view for each scheme and one with no scheme', () => {
	const ids = VIEWS.filter( ( view ) => view.view === 'components' ).map( ( view ) => view.id );
	expect( ids.sort() ).toEqual( [ ...Object.keys( schemes ), 'none' ].map( ( name ) => `components-${ name }` ).sort() );
} );

for ( const scheme of [ ...Object.keys( schemes ), 'none' ] ) {
	const view = VIEWS.find( ( one ) => one.id === `components-${ scheme }` );

	test.describe( `components-${ scheme }`, () => {
		let scope;

		test.beforeEach( async ( { page } ) => {
			await openView( page, view, 1200 );
			scope = page.locator( '.moodring' );
		} );

		test( 'is drawn in its own scheme, with the stylesheet of this repository', async ( { page } ) => {
			await expect( scope ).toHaveCount( 1 );
			const lead = scheme === 'none' ? '#3c434a' : palette.families[ schemes[ scheme ].lead ].steps[ 600 ];
			expect( await scope.evaluate( ( at ) => getComputedStyle( at ).getPropertyValue( '--moodring-lead-600' ).trim() ) ).toBe( lead );
			const sheets = await page.locator( 'link[rel="stylesheet"]' ).evaluateAll( ( links ) => links.map( ( link ) => link.href ) );
			const own = sheets.filter( ( href ) => new URL( href ).pathname.endsWith( '/dist/mood-ring.css' ) );
			expect( own ).toHaveLength( 1 );
			expect( await ( await page.request.get( own[ 0 ] ) ).text() ).toBe( read( 'dist', 'mood-ring.css' ) );
		} );

		for ( const [ component, isThere ] of Object.entries( ON_THE_SCREEN ) ) {
			test( `shows: ${ component }`, () => isThere( scope ) );
		}

		for ( const [ component, { issue, element } ] of Object.entries( NOT_THERE_YET ) ) {
			test( `does not show yet, until #${ issue }: ${ component }`, async () => {
				await expect( scope.locator( element ) ).toHaveCount( 0 );
			} );
		}

		test( 'the list table has views, a search box, bulk actions, a filter and row actions', async () => {
			const list = scope.locator( '.moodring-list-table' );
			expect( await list.locator( '.subsubsub a' ).count(), 'views' ).toBeGreaterThan( 1 );
			await expect( list.locator( '.search-box input[type="search"]' ) ).toBeVisible();
			await expect( list.locator( '.tablenav.top .bulkactions select' ) ).toBeVisible();
			await expect( list.locator( '.tablenav.top .actions:not(.bulkactions) select' ).first(), 'a filter' ).toBeVisible();
			await expect( list.locator( 'tbody .moodring-row-actions__link' ).first() ).toBeVisible();
			await expect( list.locator( 'tbody .check-column input[type="checkbox"]' ).first() ).toBeVisible();
		} );

		test( 'each row action\'s accessible name is its words and the row it acts on, on every page of the list table', async ( { page } ) => {
			const rows = scope.locator( '.moodring-list-table tbody tr' );
			const next = scope.locator( '.moodring-list-table .tablenav.top .pagination-links a.next-page' );
			let pages = 0;
			for ( let more = true; more; pages++ ) {
				expect( await rows.count() ).toBeGreaterThan( 0 );
				for ( const row of await rows.all() ) {
					const title = ( await row.locator( '.column-primary strong' ).innerText() ).trim();
					expect( title ).not.toBe( '' );
					const links = row.locator( '.moodring-row-actions a' );
					await expect( links, `The two actions of ${ title }.` ).toHaveCount( 2 );
					for ( const link of await links.all() ) {
						// The words on screen come first in the name, so a person who speaks them reaches the link.
						const words = ( await link.innerText() ).trim();
						expect( words ).not.toBe( '' );
						await expect( link ).toHaveAccessibleName( `${ words } "${ title }"` );
					}
				}
				more = await next.count() > 0;
				if ( more ) {
					await next.click();
					await page.waitForLoadState();
				}
			}
			expect( pages, 'A first, a middle and a last page.' ).toBeGreaterThan( 2 );
		} );

		test( 'the list table holds each of the fifteen button class combinations, on a link and on a button, live and disabled', async () => {
			expect( BUTTONS ).toHaveLength( 15 );
			const drawn = await scope
				.locator( '.moodring-list-table tbody :is(a, button)[class*="button"]' )
				.evaluateAll( ( all ) => all.map( ( at ) => ( {
					classes: at.className,
					tag: at.localName,
					disabled: at.localName === 'button' ? at.disabled : at.getAttribute( 'aria-disabled' ) === 'true',
					seen: at.getClientRects().length > 0,
				} ) ) );
			const found = new Set( drawn.filter( ( at ) => at.seen ).map( ( at ) => `${ at.tag } ${ at.disabled ? 'disabled' : 'live' }: ${ at.classes.split( /\s+/ ).filter( Boolean ).sort().join( ' ' ) }` ) );
			const wanted = BUTTONS.flatMap( ( classes ) => [ 'a', 'button' ].flatMap( ( tag ) => [ 'live', 'disabled' ].map( ( state ) => `${ tag } ${ state }: ${ sorted( classes ) }` ) ) );
			expect( wanted.filter( ( one ) => ! found.has( one ) ), 'What is missing.' ).toEqual( [] );
		} );

		test( 'links lead to a first, a middle and a last page of the list table', async ( { page } ) => {
			const links = scope.locator( '.moodring-list-table .tablenav.top .pagination-links' );
			await expect( links.locator( 'a.prev-page' ), 'The first page has nothing before it.' ).toHaveCount( 0 );
			await links.locator( 'a.next-page' ).click();
			await page.waitForLoadState();
			await expect( links.locator( 'a.prev-page' ), 'A middle page has one before it' ).toHaveCount( 1 );
			await expect( links.locator( 'a.next-page' ), 'and one after it.' ).toHaveCount( 1 );
			await expect( scope.locator( '.moodring-list-table tbody tr' ).first() ).toBeVisible();
			await links.locator( 'a.last-page, a.next-page' ).last().click();
			await page.waitForLoadState();
			await expect( links.locator( 'a.next-page' ), 'The last page has nothing after it.' ).toHaveCount( 0 );
			await expect( links.locator( 'a.prev-page' ) ).toHaveCount( 1 );
		} );

		test( 'links sort the list table each way, beside a column that is not sorted', async ( { page } ) => {
			const table = scope.locator( '.moodring-list-table table.wp-list-table' );
			const name = await table.locator( 'thead th.sortable a, thead th.sorted a' ).first().locator( 'xpath=..' ).getAttribute( 'id' );
			const seen = {};
			for ( let click = 0; click < 2; click++ ) {
				await table.locator( `thead th#${ name } a` ).click();
				await page.waitForLoadState();
				const header = table.locator( `thead th#${ name }` );
				await expect( header ).toHaveClass( /\bsorted\b/ );
				seen[ await header.getAttribute( 'aria-sort' ) ] = await table.locator( `tbody .column-${ name } strong` ).allTextContents();
				expect( await table.locator( 'thead th:not(.sorted):not(.check-column), thead td:not(.check-column)' ).count(), 'A column that is not sorted.' ).toBeGreaterThan( 0 );
			}
			expect( Object.keys( seen ).sort() ).toEqual( [ 'ascending', 'descending' ] );
			for ( const rows of Object.values( seen ) ) {
				expect( rows.length ).toBeGreaterThan( 1 );
			}
			expect( seen.ascending, 'The rows are in the order the header says.' ).toEqual( [ ...seen.ascending ].sort() );
			expect( seen.descending ).toEqual( [ ...seen.descending ].sort().reverse() );
		} );

		test( 'a link leads to an empty list table', async ( { page } ) => {
			const addresses = await scope.locator( '.moodring-list-table .subsubsub a' ).evaluateAll( ( links ) => links.map( ( link ) => link.href ) );
			let empty = 0;
			for ( const address of addresses ) {
				await page.goto( address );
				empty += await scope.locator( '.moodring-list-table tbody tr.no-items' ).count();
			}
			expect( empty, 'One of the views is empty.' ).toBeGreaterThan( 0 );
		} );

		test( 'a row of the list table is expanded at 320 pixels', async ( { page } ) => {
			await openView( page, view, 320 );
			const cells = scope.locator( '.moodring-list-table tbody tr.is-expanded td:not(.column-primary):not(.check-column)' );
			await expect( cells.first(), 'Its hidden columns show.' ).toBeVisible();
			const others = scope.locator( '.moodring-list-table tbody tr:not(.is-expanded) td:not(.column-primary):not(.check-column)' );
			expect( await others.count(), 'Another row is not expanded.' ).toBeGreaterThan( 0 );
			await expect( others.first(), 'It keeps them hidden.' ).toBeHidden();
		} );

		test( 'every script on the page is WordPress\'s own, and none is in the scope', async ( { page } ) => {
			const addresses = await page.locator( 'script[src]' ).evaluateAll( ( all ) => all.map( ( at ) => new URL( at.src ).pathname ) );
			expect( addresses.length ).toBeGreaterThan( 0 );
			expect( addresses.filter( ( path ) => ! /^\/wp-(?:admin|includes)\//.test( path ) ) ).toEqual( [] );
			await expect( scope.locator( 'script' ) ).toHaveCount( 0 );
			const handlers = await scope.locator( '*' ).evaluateAll( ( all ) => all.flatMap( ( at ) => at.getAttributeNames().filter( ( name ) => name.startsWith( 'on' ) ) ) );
			expect( handlers ).toEqual( [] );
		} );
	} );
}
