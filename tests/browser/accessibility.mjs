// The accessibility check: axe-core on what is inside Mood Ring's scope, held to the list of
// failures that are known and have an issue.

import AxeBuilder from '@axe-core/playwright';
import { WIDTHS } from './open.mjs';
import { SITES } from './sites.mjs';
import { VIEWS } from './views.mjs';

/** WCAG 2.0, 2.1 and 2.2 at levels A and AA, as axe-core tags its rules. None is switched off. */
export const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22a', 'wcag22aa' ];

/**
 * One failure: a rule of axe-core's, by its id, and the element that breaks it, as the CSS
 * selector axe-core gives. `why` is what axe-core says about it.
 *
 * @typedef {{ rule: string, element: string, why: string }} Failure
 */

/**
 * One line of known-failures.json. `view` is a screen's id, such as `components-none`. `site` and
 * `width` are left out where the failure is on both sites, or at both widths.
 *
 * @typedef {{ rule: string, element: string, view: string, issue: number, site?: string, width?: number }} Known
 */

/**
 * Checks the part of a page that is Mood Ring's: its scope, which holds the list table's wrapper.
 *
 * @param {import('@playwright/test').Page} page The page, open and drawn.
 * @return {Promise<{ failures: Failure[], undecided: Failure[] }>} What fails, and what axe-core could not decide.
 */
export async function check( page ) {
	const { violations, incomplete } = await new AxeBuilder( { page } ).include( '.moodring' ).withTags( TAGS ).analyze();

	const list = ( results ) =>
		results.flatMap( ( { id, nodes } ) =>
			nodes.map( ( { target, any, all, none } ) => ( {
				rule: id,
				element: target.flat().join( ' ' ),
				why: [ ...any, ...all, ...none ].map( ( { message } ) => message ).join( ' ' ),
			} ) )
		);

	return { failures: list( violations ), undecided: list( incomplete ) };
}

/**
 * Compares what fails on one screen with the list of known failures.
 *
 * @param {Failure[]}                                     failures What fails there.
 * @param {Known[]}                                       known    The whole list.
 * @param {{ view: string, site: string, width: number }} where    The screen's id, its site and its width.
 * @return {{ added: Failure[], gone: Known[] }} Failures that are not in the list, and lines for this screen that no longer fail.
 */
export function compare( failures, known, where ) {
	const here = known.filter(
		( line ) => line.view === where.view && ( line.site ?? where.site ) === where.site && ( line.width ?? where.width ) === where.width
	);
	const same = ( failure ) => ( line ) => line.rule === failure.rule && line.element === failure.element;

	return {
		added: failures.filter( ( failure ) => ! here.some( same( failure ) ) ),
		gone: here.filter( ( line ) => ! failures.some( ( failure ) => same( failure )( line ) ) ),
	};
}

/**
 * Finds what is wrong with the list itself. A line for a screen that does not exist would never be
 * compared with anything, and so would never leave the list.
 *
 * @param {unknown} known The list, as known-failures.json holds it.
 * @return {string[]} What is wrong, in words. Empty when nothing is.
 */
export function problemsIn( known ) {
	if ( ! Array.isArray( known ) ) {
		return [ 'The list of known failures must be an array.' ];
	}

	const keys = [ 'rule', 'element', 'view', 'issue', 'site', 'width' ];
	const words = ( value ) => typeof value === 'string' && value.trim() !== '';

	return known.flatMap( ( line, index ) => {
		if ( line === null || typeof line !== 'object' || Array.isArray( line ) ) {
			return [ `Line ${ index + 1 } must be an object.` ];
		}
		const wrong = [
			...Object.keys( line ).filter( ( key ) => ! keys.includes( key ) ).map( ( key ) => `"${ key }" is not one of its keys` ),
			! words( line.rule ) && '"rule" must name a rule of axe-core',
			! words( line.element ) && '"element" must be the selector the check prints',
			! VIEWS.some( ( { id } ) => id === line.view ) && '"view" must be the id of a screen',
			! ( Number.isInteger( line.issue ) && line.issue > 0 ) && '"issue" must be the number of an issue',
			'site' in line && ! Object.hasOwn( SITES, line.site ) && '"site" must be a site of sites.json',
			'width' in line && ! WIDTHS.includes( line.width ) && `"width" must be ${ WIDTHS.join( ' or ' ) }`,
		];
		return wrong.filter( Boolean ).map( ( problem ) => `Line ${ index + 1 }: ${ problem }.` );
	} );
}
