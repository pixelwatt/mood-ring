<?php
/**
 * Mood Ring 1: the entry file that every bundled copy carries.
 *
 * Version: 0.0.0
 *
 * A product bundles a copy of Mood Ring. As its plugin file or its theme's functions.php is
 * included, it includes this file and announces the copy:
 *
 *     require_once __DIR__ . '/mood-ring/mood-ring.php';
 *     mood_ring_1_announce( __DIR__ . '/mood-ring', plugins_url( 'mood-ring', __FILE__ ) );
 *
 * WordPress includes the plugins, then the theme, then fires `after_setup_theme`. At priority 0
 * of that hook the announced copy with the highest version is chosen. Its PHP is loaded and it
 * fires `mood_ring_1_loaded`, once. No other copy's PHP runs. A product draws its screens on
 * that signal, and so draws nothing when the signal never comes.
 *
 * Three things hold for every copy of major version 1:
 *
 * - PHP 7.4 can read this file, and below PHP 8.1 it does nothing: nothing is recorded, no
 *   hook is added and no other file is read.
 * - The code below never changes. Every copy carries it, and the first copy included defines
 *   it for all of them, so an old copy's code may be the one that chooses a newer copy.
 * - A copy states its version in the header above, and its `src/boot.php` returns a function
 *   that takes the version, the folder and the address of the chosen copy.
 *
 * @package MoodRing
 */

if ( ! function_exists( 'mood_ring_1_announce' ) ) {

	/**
	 * Announces one bundled copy of Mood Ring 1.
	 *
	 * Call it before `after_setup_theme` fires. A copy announced later is ignored. So is a folder
	 * that does not hold a whole copy: this file with its version, and `src/boot.php`.
	 *
	 * The version is read from the copy, never passed in, so that what a product says and what
	 * it bundles cannot disagree. Of two copies with the same version, the first announced runs.
	 *
	 * @param string $folder  The folder that holds the copy, and so this file. An absolute path.
	 * @param string $address The address of that folder, as a browser reaches it.
	 * @return void
	 */
	function mood_ring_1_announce( $folder, $address ) {
		/**
		 * The copies announced so far. Null before the first, and false once the choice is made.
		 *
		 * @var array<int, array{folder: string, address: string}>|false|null $copies
		 */
		static $copies = null;

		// Old PHP. Nothing is recorded, so nothing is chosen and no other file is read.
		if ( PHP_VERSION_ID < 80100 ) {
			return;
		}

		if ( ! is_string( $folder ) || ! is_string( $address ) || '' === $folder || '' === $address ) {
			return;
		}

		// Too late. The choice is made as this hook starts to fire.
		if ( false === $copies || did_action( 'after_setup_theme' ) ) {
			return;
		}

		$first = null === $copies;

		if ( $first ) {
			$copies = array();
		}

		$copies[] = array(
			'folder'  => rtrim( $folder, '/\\' ),
			'address' => rtrim( $address, '/' ),
		);

		// The first announcement on a request sets up the choice.
		if ( $first ) {
			add_action(
				'after_setup_theme',
				static function () use ( &$copies ) {
					static $done = false;

					// The choice is made once, even when the hook fires again.
					if ( $done ) {
						return;
					}

					$done      = true;
					$announced = $copies;
					$copies    = false;
					$chosen    = null;

					foreach ( $announced as $copy ) {
						$entry = $copy['folder'] . '/mood-ring.php';

						if ( ! is_readable( $entry ) || ! is_readable( $copy['folder'] . '/src/boot.php' ) ) {
							continue;
						}

						// Read, not run: an entry file runs only when its own product includes it.
						$stated = get_file_data( $entry, array( 'version' => 'Version' ) );

						if ( 1 !== preg_match( '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?$/D', $stated['version'] ) ) {
							continue;
						}

						if ( null === $chosen || version_compare( $stated['version'], $chosen['version'], '>' ) ) {
							$chosen = array(
								'version' => $stated['version'],
								'folder'  => $copy['folder'],
								'address' => $copy['address'],
							);
						}
					}

					if ( null === $chosen ) {
						return;
					}

					$boot = require $chosen['folder'] . '/src/boot.php';

					if ( is_callable( $boot ) ) {
						$boot( $chosen['version'], $chosen['folder'], $chosen['address'] );
					}
				},
				0
			);
		}
	}
}
