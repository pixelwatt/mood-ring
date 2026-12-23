<?php
/**
 * A theme that bundles a copy of Mood Ring and announces it as the README says, from its
 * functions.php as WordPress includes it.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

do_action( 'mood_ring_loader_including', 'example-theme' );

require_once __DIR__ . '/mood-ring/mood-ring.php';
mood_ring_1_announce( __DIR__ . '/mood-ring', get_theme_file_uri( 'mood-ring' ) );
