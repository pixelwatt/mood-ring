<?php
/**
 * Stands in for is_file() and is_readable() as PHP 8.6 has them: each throws for a name that holds a
 * NUL byte, where PHP 8.1 to 8.5 answer false. So a test on any PHP version can show whether a folder
 * that holds a NUL is caught before a file is asked for (#31, "Settled after the tests").
 *
 * LoaderTest has PHP run this file before tests/php/Loader/site.php, with the two functions disabled,
 * which lets a script define them. LoaderTest::NUL_THROWS holds the settings, and a test of its own
 * shows that with them the two do throw. Each request says under "asks" which file defined the two, so
 * a test can see that this one was in force. For any other name each answers as PHP's own does, through
 * SplFileInfo. It leaves out every other function that reads a file: PHP's own run for those, and on
 * PHP 8.1 to 8.5 some of them still answer false for a NUL, as file_exists() does. Only a run on
 * PHP 8.6, which CI makes, shows what those do there.
 *
 * @package MoodRing
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- These stand in for PHP's own functions.

declare( strict_types=1 );

/**
 * Throws for a name that holds a NUL byte, with the words PHP 8.6 uses.
 *
 * @param string $name  The function that was called.
 * @param string $asked The name it was given.
 *
 * @throws ValueError When the name holds a NUL byte.
 */
function moodring_refuse_nul( string $name, string $asked ): void {
	if ( str_contains( $asked, "\0" ) ) {
		throw new ValueError( $name . '(): Argument #1 ($filename) must not contain any null bytes' );
	}
}

if ( ! function_exists( 'is_file' ) ) {
	/**
	 * Whether a name is a file's.
	 *
	 * @param string $filename The name.
	 */
	function is_file( string $filename ): bool {
		moodring_refuse_nul( 'is_file', $filename );
		return ( new SplFileInfo( $filename ) )->isFile();
	}
}

if ( ! function_exists( 'is_readable' ) ) {
	/**
	 * Whether a name is that of something that can be read.
	 *
	 * @param string $filename The name.
	 */
	function is_readable( string $filename ): bool {
		moodring_refuse_nul( 'is_readable', $filename );
		return ( new SplFileInfo( $filename ) )->isReadable();
	}
}
