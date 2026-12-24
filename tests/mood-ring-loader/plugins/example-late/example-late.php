<?php
/**
 * Plugin Name: Example, announces too late
 * Description: A product that makes the mistake of announcing its copy of Mood Ring on init. For Mood Ring's own tests. Never shipped.
 * Version: 0.0.0
 *
 * @package MoodRing
 */

declare( strict_types=1 );

add_action(
	'init',
	static function (): void {
		require_once __DIR__ . '/mood-ring/mood-ring.php';
		mood_ring_1_announce( __DIR__ . '/mood-ring', plugins_url( 'mood-ring', __FILE__ ) );
	}
);
