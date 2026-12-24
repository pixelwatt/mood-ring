<?php
/**
 * Puts the fixture products on a local site, and takes them off again.
 *
 * Its one argument is `up` or `down`. The tests of the loader, tests/browser/loader.mjs, run it inside the site's container, where this folder is copied to
 * /tmp/mood-ring-loader. Nothing here touches the repository: each product is a copy, because a test
 * deletes some of them.
 *
 * - Each product gets a copy of the site's Mood Ring, which is this repository's, with a version of
 *   its own in the header of its mood-ring.php. Nothing else of the copy differs.
 * - The folders that are wrong on purpose are made under /tmp/mood-ring-loader/folders, on the
 *   container's own disk. macOS shares the rest of the site and refuses a name that is not UTF-8.
 *
 * @package MoodRing
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP, WordPress.Security.EscapeOutput -- It runs without WordPress.

declare( strict_types=1 );

namespace MoodRing\Loader;

const CONTENT = '/var/www/html/wp-content';

/**
 * The version of each product's copy. The theme's is between the two plugins'. The higher of the
 * plugins' is lower when they are compared as text.
 */
const VERSIONS = array(
	'plugins/example-older'          => '1.2.0',
	'plugins/example-newer'          => '1.10.0',
	'plugins/example-late'           => '1.11.0',
	'plugins/example-marks-late'     => '1.2.0',
	'plugins/example-hook-one'       => '1.11.0',
	'plugins/example-hook-two'       => '1.12.0',
	'plugins/example-uninstall-file' => '1.11.0',
	'plugins/example-asked'          => '1.2.0',
	'themes/example-theme'           => '1.9.0',
);

/**
 * Removes a file, or a folder with what it holds.
 *
 * @param string $path The path.
 */
function remove( string $path ): void {
	if ( is_dir( $path ) && ! is_link( $path ) ) {
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $name ) {
			remove( $path . '/' . $name );
		}
		rmdir( $path );
	} elseif ( file_exists( $path ) || is_link( $path ) ) {
		unlink( $path );
	}
}

/**
 * Copies a file, or a folder with what it holds.
 *
 * @param string $from The path to copy.
 * @param string $to   The path of the copy.
 */
function copy_all( string $from, string $to ): void {
	if ( ! is_dir( $from ) ) {
		copy( $from, $to );
		return;
	}
	@mkdir( $to, 0755, true );
	foreach ( array_diff( (array) scandir( $from ), array( '.', '..' ) ) as $name ) {
		copy_all( $from . '/' . $name, $to . '/' . $name );
	}
}

/**
 * Makes a copy of the site's Mood Ring that states a version.
 *
 * @param string $folder  The folder to make it in.
 * @param string $version The version.
 *
 * @throws \RuntimeException When the header could not be changed.
 */
function bundle( string $folder, string $version ): void {
	copy_all( CONTENT . '/mood-ring', $folder );
	$entry = (string) file_get_contents( CONTENT . '/mood-ring/mood-ring.php' );
	$entry = preg_replace( '/^(\s*\*\s*Version:\s*)\S+$/m', '${1}' . $version, $entry, -1, $count );
	if ( 1 !== $count ) {
		throw new \RuntimeException( 'mood-ring.php does not state one version.' );
	}
	file_put_contents( $folder . '/mood-ring.php', $entry );
}

set_error_handler(
	static function ( int $level, string $message, string $file, int $line ): bool {
		if ( 0 === ( error_reporting() & $level ) ) {
			return false;
		}
		throw new \ErrorException( $message, 0, $level, $file, $line );
	}
);

remove( CONTENT . '/mu-plugins/mood-ring-loader-probe.php' );
foreach ( array_keys( VERSIONS ) as $mood_ring_product ) {
	remove( CONTENT . '/' . $mood_ring_product );
}
remove( __DIR__ . '/folders' );

if ( 'up' !== ( $argv[1] ?? '' ) ) {
	exit( 0 );
}

foreach ( VERSIONS as $mood_ring_product => $mood_ring_version ) {
	copy_all( __DIR__ . '/' . $mood_ring_product, CONTENT . '/' . $mood_ring_product );
	bundle( CONTENT . '/' . $mood_ring_product . '/mood-ring', $mood_ring_version );
}
@mkdir( CONTENT . '/mu-plugins' );
copy( __DIR__ . '/probe.php', CONTENT . '/mu-plugins/mood-ring-loader-probe.php' );

// Each kind of folder that a report is about, under a plain name and under one that ends in the byte
// 0xFF, which no UTF-8 text holds.
foreach ( array( '', "\xFF" ) as $mood_ring_byte ) {
	$mood_ring_at = static fn ( string $name ): string => __DIR__ . '/folders/' . $name . $mood_ring_byte;
	bundle( $mood_ring_at( 'sound' ), '1.10.0' );
	bundle( $mood_ring_at( 'no-boot' ), '1.10.0' );
	unlink( $mood_ring_at( 'no-boot' ) . '/src/boot.php' );
	bundle( $mood_ring_at( 'no-entry' ), '1.10.0' );
	unlink( $mood_ring_at( 'no-entry' ) . '/mood-ring.php' );
	bundle( $mood_ring_at( 'bad-version' ), '1.10' );
	bundle( $mood_ring_at( 'boot-returns-nothing' ), '1.10.0' );
	file_put_contents( $mood_ring_at( 'boot-returns-nothing' ) . '/src/boot.php', "<?php\nreturn 'no_such_function';\n" );
}
