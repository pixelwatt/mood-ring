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
 * Five things hold for every copy of major version 1:
 *
 * - PHP 7.4 can read this file, and below PHP 8.1 it does nothing: nothing is recorded, no
 *   hook is added, no other file is read and nothing is reported.
 * - The code below never changes. Every copy carries it, and the first copy included defines
 *   it for all of them, so an old copy's code may be the one that chooses a newer copy.
 * - A copy states its version in the header above. The version is three numbers, and the
 *   first of them, the major, is 0 or 1. Nothing may follow them but `-alpha`, `-beta` or
 *   `-rc` and a number: `1.4.0`, `1.4.0-beta2` or `1.4.0-beta.2`. No number in it has a
 *   leading zero. Because the code below never changes, this form can never widen.
 * - A copy's `src/boot.php` returns anything PHP can call: a closure, the name of a function, a
 *   class and method pair, or an object with `__invoke`. It is called with the version, the
 *   folder and the address of the chosen copy. When the chosen copy's returns nothing PHP can
 *   call, that is reported and Mood Ring does not load. No other copy is tried, because one
 *   copy's boot file has already run.
 * - A copy that is ignored is reported through `_doing_it_wrong()`. A report is a WordPress
 *   notice, and WordPress decides who sees a notice. On WordPress 6.6 and 7.2 it shows a
 *   notice on the page only where `WP_DEBUG` and error display are both on, and there to
 *   everyone, a visitor included. There are four ways to be ignored: a folder or an address
 *   that is not a string, or is empty once the slashes at its end are trimmed, an announcement
 *   that comes too late, a folder that lacks this file or `src/boot.php`, and a version of any
 *   other form. A late copy is ignored without a report on a request where WordPress itself
 *   includes a plugin late: one where it has defined `WP_SANDBOX_SCRAPING`, as it does before
 *   it includes a plugin in order to activate it, and one where `pre_uninstall_plugin` has
 *   fired, as it does before WordPress uninstalls a plugin. That product did nothing wrong.
 *
 * @package MoodRing
 */

if ( ! function_exists( 'mood_ring_1_announce' ) ) {

	/**
	 * Announces one bundled copy of Mood Ring 1.
	 *
	 * Call it before `after_setup_theme` fires. A copy announced later is ignored. So is a folder
	 * that does not hold a whole copy, which is this file and `src/boot.php`, and so is a copy
	 * whose version is not one that major 1 accepts. A folder whose name holds a NUL byte holds no
	 * copy, and no file is read to find that out. Neither does a folder in which either of the two
	 * is a directory, or anything else that is not a file.
	 *
	 * Each ignored copy is reported through `_doing_it_wrong()`. A report is a WordPress notice,
	 * and WordPress decides who sees a notice. On WordPress 6.6 and 7.2 it shows a notice on the
	 * page only where `WP_DEBUG` and error display are both on, and there to everyone, a visitor
	 * included. A bad argument and a late announcement are reported as the call is made, and a
	 * folder or a version when the choice is made.
	 *
	 * A folder may end in a slash or a backslash, and an address in a slash. They are trimmed, and
	 * a folder or an address that is then empty is a bad argument, as one that was empty or not a
	 * string to begin with. Only the report of a bad argument shows the folder and the address as
	 * they were given. Every other report names the folder as trimmed, which is never empty.
	 *
	 * A late copy is not reported on a request where WordPress itself includes a plugin late. It
	 * does so in order to activate a plugin, and defines `WP_SANDBOX_SCRAPING` first. It does so
	 * again in order to uninstall a plugin that registered an uninstall hook and has no
	 * `uninstall.php`, and fires `pre_uninstall_plugin` first. That copy is late through no fault
	 * of its product. It is ignored all the same.
	 *
	 * The chosen copy is reported too when its `src/boot.php` returns nothing PHP can call. Mood
	 * Ring does not load then, and no other copy is tried.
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

		// A folder may end in a slash or a backslash, and an address in a slash. Each is trimmed
		// here, once. A value that is not a string leaves nothing, as an empty one does.
		$trimmed_folder  = is_string( $folder ) ? rtrim( $folder, '/\\' ) : '';
		$trimmed_address = is_string( $address ) ? rtrim( $address, '/' ) : '';

		// A bad argument: nothing is left of the folder or of the address. It is the one report
		// that shows the two as they were given.
		if ( '' === $trimmed_folder || '' === $trimmed_address ) {
			_doing_it_wrong(
				'mood_ring_1_announce',
				sprintf(
					'Mood Ring 1 ignored a copy, because the folder and the address it is announced with must each be a string that is not empty once the slashes at its end are removed. It was given %1$s as the folder and %2$s as the address.',
					is_string( $folder ) ? '"' . esc_html( $folder ) . '"' : 'a value of type ' . esc_html( gettype( $folder ) ),
					is_string( $address ) ? '"' . esc_html( $address ) . '"' : 'a value of type ' . esc_html( gettype( $address ) )
				),
				''
			);

			return;
		}

		// From here on the folder and the address are the trimmed pair, and neither is empty. No
		// report below has another folder to name, and no copy is recorded with another.
		$folder  = $trimmed_folder;
		$address = $trimmed_address;

		// Too late. The choice is made as this hook starts to fire.
		if ( false === $copies || did_action( 'after_setup_theme' ) ) {
			// WordPress itself includes a plugin after the hook on two kinds of request. Before it
			// includes one in order to activate it, it defines this constant. Before it uninstalls
			// one, it fires pre_uninstall_plugin. The two decide only whether the report is made:
			// the one return below is outside them, so a late copy is ignored either way.
			if ( ! did_action( 'pre_uninstall_plugin' ) && ( ! defined( 'WP_SANDBOX_SCRAPING' ) || ! constant( 'WP_SANDBOX_SCRAPING' ) ) ) {
				_doing_it_wrong(
					'mood_ring_1_announce',
					sprintf(
						'Mood Ring 1 ignored the copy in %s, because it was announced after the after_setup_theme hook began to fire. A copy is announced as its plugin\'s file or its theme\'s functions.php is included.',
						esc_html( $folder )
					),
					''
				);
			}

			return;
		}

		$first = null === $copies;

		if ( $first ) {
			$copies = array();
		}

		$copies[] = array(
			'folder'  => $folder,
			'address' => $address,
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
						$start = $copy['folder'] . '/src/boot.php';

						// A folder whose name holds a NUL byte holds no file. It is tested first, so that
						// no file is asked for under such a name: from PHP 8.6, is_file() and is_readable()
						// throw there. Each of the two is then tested as a file as well as readable,
						// because is_readable() says yes to a directory, and including one stops the request.
						if ( false !== strpos( $copy['folder'], "\0" ) || ! is_file( $entry ) || ! is_readable( $entry ) || ! is_file( $start ) || ! is_readable( $start ) ) {
							_doing_it_wrong(
								'mood_ring_1_announce',
								sprintf(
									'Mood Ring 1 ignored the copy in %s, because mood-ring.php or src/boot.php is missing from that folder or cannot be read.',
									esc_html( $copy['folder'] )
								),
								''
							);

							continue;
						}

						// Read, not run: an entry file runs only when its own product includes it.
						$stated = get_file_data( $entry, array( 'version' => 'Version' ) );

						// Three numbers, the first of them 0 or 1, then at most -alpha, -beta or -rc and
						// a number. None of the numbers has a leading zero. One pattern holds the form
						// and the major, so neither can pass alone.
						if ( 1 !== preg_match( '/^[01]\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-(?:alpha|beta|rc)\.?(?:0|[1-9]\d*))?$/D', $stated['version'] ) ) {
							_doing_it_wrong(
								'mood_ring_1_announce',
								sprintf(
									'Mood Ring 1 ignored the copy in %1$s, whose version is "%2$s". A copy\'s version is three numbers, the first of them 0 or 1, and nothing may follow them but -alpha, -beta or -rc and a number: 1.4.0, 1.4.0-beta2 or 1.4.0-beta.2. No number in it may have a leading zero.',
									esc_html( $copy['folder'] ),
									esc_html( $stated['version'] )
								),
								''
							);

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

					// No other copy is tried, because one copy's boot file has already run.
					if ( ! is_callable( $boot ) ) {
						_doing_it_wrong(
							'mood_ring_1_announce',
							sprintf(
								'Mood Ring 1 did not load. It chose the copy in %1$s, whose version is "%2$s", and that copy\'s src/boot.php did not return anything PHP can call. No other copy was tried, because one copy\'s src/boot.php had already run.',
								esc_html( $chosen['folder'] ),
								esc_html( $chosen['version'] )
							),
							''
						);

						return;
					}

					$boot( $chosen['version'], $chosen['folder'], $chosen['address'] );
				},
				0
			);
		}
	}
}
