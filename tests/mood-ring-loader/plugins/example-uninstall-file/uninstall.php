<?php
/**
 * The product's uninstall code. It leaves a note, so that a test can see that it ran.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

update_option( 'mood_ring_loader_uninstalled_file', 'the file ran' );
