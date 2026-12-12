<?php
/**
 * Starts the copy that was chosen to run.
 *
 * The announcing code in `mood-ring.php` includes this file from the chosen copy and from no
 * other, then calls the function it returns. Nothing is named here, so nothing can be defined
 * twice. Every class comes from the folder this file sits in, so the PHP and the stylesheet
 * are always one copy's.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

return static function ( string $version, string $folder, string $address ): void {
	// One copy runs on a request, and it signals once.
	if ( did_action( 'mood_ring_1_loaded' ) ) {
		return;
	}

	// Ahead of any other autoloader, so that no class can come from another copy.
	spl_autoload_register(
		static function ( string $name ): void {
			$prefix = __NAMESPACE__ . '\\';

			if ( ! str_starts_with( $name, $prefix ) ) {
				return;
			}

			$file = __DIR__ . '/' . str_replace( '\\', '/', substr( $name, strlen( $prefix ) ) ) . '.php';

			if ( is_file( $file ) ) {
				require $file;
			}
		},
		true,
		true
	);

	Stylesheet::serve( $address . '/dist/mood-ring.css', $version );

	/**
	 * Fires once, when Mood Ring 1 has loaded and its calls can be made.
	 *
	 * A product draws its screens on this signal, and draws nothing when it never comes.
	 */
	do_action( 'mood_ring_1_loaded' );
};
