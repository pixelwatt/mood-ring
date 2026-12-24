<?php
/**
 * Plugin Name: Example, announces what it is asked to
 * Description: A product that announces whatever a test asks for, wrong arguments included. For Mood Ring's own tests. Never shipped.
 * Version: 0.0.0
 *
 * The option `mood_ring_loader_asked` is a list of announcements, each with a `folder`, an `address`
 * and, for one that is late, the `hook` it is made on. A folder or an address is an array: `hex`
 * holds the bytes of a string, and `is` holds any other value.
 *
 * It brings no copy of its own to the choice: its own copy only defines the announcing call. With
 * `entry`, the call is defined by the folder's own copy, as a product with one copy does it.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

add_action(
	'mood_ring_1_loaded',
	static function (): void {
		\MoodRing\V1\Screens::mark( 'toplevel_page_example-asked', 'example' );
	}
);

add_action(
	'admin_menu',
	static function (): void {
		add_menu_page( 'Example', 'Example', 'manage_options', 'example-asked', '__return_null' );
	}
);

foreach ( (array) get_option( 'mood_ring_loader_asked', array() ) as $mood_ring_loader_one ) {
	$mood_ring_loader_folder  = isset( $mood_ring_loader_one['folder']['hex'] ) ? hex2bin( $mood_ring_loader_one['folder']['hex'] ) : ( $mood_ring_loader_one['folder']['is'] ?? null );
	$mood_ring_loader_address = isset( $mood_ring_loader_one['address']['hex'] ) ? hex2bin( $mood_ring_loader_one['address']['hex'] ) : ( $mood_ring_loader_one['address']['is'] ?? null );

	$mood_ring_loader_entry = empty( $mood_ring_loader_one['entry'] ) ? __DIR__ . '/mood-ring' : $mood_ring_loader_folder;
	require_once $mood_ring_loader_entry . '/mood-ring.php';

	$mood_ring_loader_announce = static function () use ( $mood_ring_loader_folder, $mood_ring_loader_address ): void {
		mood_ring_1_announce( $mood_ring_loader_folder, $mood_ring_loader_address );
	};
	if ( isset( $mood_ring_loader_one['hook'] ) ) {
		add_action( $mood_ring_loader_one['hook'], $mood_ring_loader_announce );
	} else {
		$mood_ring_loader_announce();
	}
}
