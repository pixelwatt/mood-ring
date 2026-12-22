<?php
/**
 * Plugin Name: Mood Ring reference
 * Description: Shows every component of Mood Ring, in every scheme. For Mood Ring's own browser tests. Never shipped.
 * Version: 0.0.0
 * Requires at least: 6.6
 * Requires PHP: 8.1
 *
 * It announces this repository's own copy of Mood Ring as the README tells a product to, and
 * draws every part of its screens through Mood Ring's helpers. The local sites put that copy in
 * wp-content/mood-ring (see tests/browser/sites.mjs).
 *
 * Each view is a screen of its own under the plugin's entry in the admin menu, so that adding one
 * changes nothing on another. `views.json` lists them: a view's id, its title, and its schemes.
 *
 * - `all` draws the view once for each scheme in tokens/schemes.json, and once with no scheme.
 * - `none` draws it once, with no scheme.
 *
 * What a view shows is in `views/<id>.php`, which returns a function that prints it. The function
 * is given the screen's address.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Reference;

use MoodRing\V1\Page;
use MoodRing\V1\Screens;

require_once WP_CONTENT_DIR . '/mood-ring/mood-ring.php';
mood_ring_1_announce( WP_CONTENT_DIR . '/mood-ring', content_url( 'mood-ring' ) );

/**
 * Every screen to draw: each view in each of its schemes. `tests/browser/views.mjs` reads the
 * same list from the same two files.
 *
 * @return array<string, array{view: string, title: string, scheme: string}> By the screen's id,
 *         which is the view's id and the scheme's name, or `none`. The scheme is empty for none.
 */
function screens(): array {
	$views   = (array) wp_json_file_decode( __DIR__ . '/views.json', array( 'associative' => true ) );
	$tokens  = (array) wp_json_file_decode( WP_CONTENT_DIR . '/mood-ring/tokens/schemes.json', array( 'associative' => true ) );
	$schemes = array_map( 'strval', array_keys( (array) ( $tokens['schemes'] ?? array() ) ) );
	$screens = array();

	foreach ( $views as $view => $about ) {
		foreach ( 'all' === $about['schemes'] ? array( ...$schemes, '' ) : array( '' ) as $scheme ) {
			$screens[ $view . '-' . ( '' !== $scheme ? $scheme : 'none' ) ] = array(
				'view'   => (string) $view,
				'title'  => $about['title'] . ', ' . ( '' !== $scheme ? $scheme : 'no scheme' ),
				'scheme' => $scheme,
			);
		}
	}

	return $screens;
}

// The admin bar's picture of the person signed in would come from another site, which a test cannot wait on.
add_filter( 'pre_option_show_avatars', '__return_zero' );

add_action(
	'mood_ring_1_loaded',
	static function (): void {
		add_action(
			'admin_menu',
			static function (): void {
				$parent = '';

				foreach ( screens() as $id => $screen ) {
					$slug = 'mood-ring-reference-' . $id;

					if ( '' === $parent ) {
						$parent = $slug;
						add_menu_page( $screen['title'], 'Mood Ring reference', 'manage_options', $parent );
					}

					$hook = add_submenu_page(
						$parent,
						$screen['title'],
						$screen['title'],
						'manage_options',
						$slug,
						static function () use ( $slug, $screen ): void {
							$content = require __DIR__ . '/views/' . $screen['view'] . '.php';

							Page::draw(
								array( 'scheme' => $screen['scheme'] ),
								static fn() => $content( admin_url( 'admin.php?page=' . $slug ) )
							);
						}
					);

					// A screen is marked with a name even when it is drawn with none: an empty name marks nothing.
					Screens::mark( (string) $hook, '' !== $screen['scheme'] ? $screen['scheme'] : 'none' );
				}
			}
		);
	}
);
