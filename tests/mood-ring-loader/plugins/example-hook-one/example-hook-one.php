<?php
/**
 * Plugin Name: Example, uninstall hook one
 * Description: A product that registers its uninstall code with register_uninstall_hook() and has no uninstall.php. For Mood Ring's own tests. Never shipped.
 * Version: 0.0.0
 *
 * @package MoodRing
 */

declare( strict_types=1 );

do_action( 'mood_ring_loader_including', 'example-hook-one' );

require_once __DIR__ . '/mood-ring/mood-ring.php';
mood_ring_1_announce( __DIR__ . '/mood-ring', plugins_url( 'mood-ring', __FILE__ ) );

/**
 * The product's uninstall code. It leaves a note, so that a test can see that it ran.
 */
function mood_ring_loader_uninstall_one(): void {
	update_option( 'mood_ring_loader_uninstalled_one', 'the hook ran' );
}
register_uninstall_hook( __FILE__, 'mood_ring_loader_uninstall_one' );
