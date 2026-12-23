<?php
/**
 * Plugin Name: Example, uninstall file
 * Description: A product that has an uninstall.php, as the README tells a plugin to prefer. For Mood Ring's own tests. Never shipped.
 * Version: 0.0.0
 *
 * @package MoodRing
 */

declare( strict_types=1 );

do_action( 'mood_ring_loader_including', 'example-uninstall-file' );

require_once __DIR__ . '/mood-ring/mood-ring.php';
mood_ring_1_announce( __DIR__ . '/mood-ring', plugins_url( 'mood-ring', __FILE__ ) );
