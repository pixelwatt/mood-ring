<?php
/**
 * Plugin Name: Example, newer copy
 * Description: A product that bundles a copy of Mood Ring and announces it as the README says. For Mood Ring's own tests. Never shipped.
 * Version: 0.0.0
 *
 * @package MoodRing
 */

declare( strict_types=1 );

do_action( 'mood_ring_loader_including', 'example-newer' );

require_once __DIR__ . '/mood-ring/mood-ring.php';
mood_ring_1_announce( __DIR__ . '/mood-ring', plugins_url( 'mood-ring', __FILE__ ) );

add_action(
	'mood_ring_1_loaded',
	static function (): void {
		\MoodRing\V1\Screens::mark( 'toplevel_page_example-newer', 'example' );
	}
);

add_action(
	'admin_menu',
	static function (): void {
		add_menu_page( 'Example', 'Example', 'manage_options', 'example-newer', '__return_null' );
	}
);
