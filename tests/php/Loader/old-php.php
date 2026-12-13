<?php
/**
 * The entry file on PHP below 8.1, run by CI's "Entry file" jobs on PHP 7.4 and 8.0, and by
 * LoaderTest on each of those it finds (Mood Ring spec, How it loads, "Old PHP". Decision 12).
 *
 * Two products share the site. One hooks its screens to the signal before it includes its copy's
 * entry file and announces, and the other after, so a signal fired at any point would reach one of
 * them. A third call passes arguments that are empty, and a fourth comes after
 * after_setup_theme, either of which is reported on 8.1 or newer. Below 8.1 none of that may fail,
 * read another file, add a hook of Mood Ring's own, fire a hook, or report anything: the signal
 * never comes, so neither product draws.
 *
 * Run it with: php tests/php/Loader/old-php.php
 * With the argument sandbox, it defines WP_SANDBOX_SCRAPING as true before product D announces, as core
 * does before it includes a plugin to activate it. Below 8.1 nothing may change for that either.
 * It must stay readable by PHP 7.4. It exits 0 when every rule holds and 1 when one does not.
 *
 * @package MoodRing
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- These stand in for WordPress's own functions.
// phpcs:disable WordPress.WP.GlobalVariablesOverride -- The globals are the stand-ins' own state.
// phpcs:disable WordPress.PHP.DevelopmentFunctions -- The stand-ins record errors for the check to report.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- A stand-in takes the arguments core takes.

/**
 * What the stand-ins saw.
 *
 * @var array{hooks: array<string, array<int, list<callable>>>, fired: list<string>, drew: list<string>, errors: list<string>, calls: list<string>} $moodring_old
 */
$moodring_old = array(
	'hooks'  => array(),
	'fired'  => array(),
	'drew'   => array(),
	'errors' => array(),
	'calls'  => array(),
);

set_error_handler(
	function ( $level, $message, $file, $line ) {
		$GLOBALS['moodring_old']['errors'][] = $message . ' in ' . $file . ':' . $line;
		return true;
	}
);

/**
 * Adds a callback to a hook.
 *
 * @param string   $hook     The hook.
 * @param callable $callback The callback.
 * @param int      $priority The priority.
 */
function add_action( $hook, $callback, $priority = 10 ): bool {
	$GLOBALS['moodring_old']['hooks'][ $hook ][ $priority ][] = $callback;
	return true;
}

/**
 * Fires a hook, and records that it fired, whether or not anything is hooked to it.
 *
 * @param string $hook The hook.
 */
function do_action( $hook ): void {
	$GLOBALS['moodring_old']['fired'][] = $hook;
	$hooks                              = isset( $GLOBALS['moodring_old']['hooks'][ $hook ] ) ? $GLOBALS['moodring_old']['hooks'][ $hook ] : array();
	ksort( $hooks );
	foreach ( $hooks as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			call_user_func( $callback );
		}
	}
}

/**
 * How many times a hook has fired. Records that it was asked.
 *
 * @param string $hook The hook.
 */
function did_action( $hook ): int {
	$GLOBALS['moodring_old']['calls'][] = 'did_action';
	return 0;
}

/**
 * Reports a call made wrongly. Records that it was asked, which below 8.1 it must not be.
 *
 * @param string $function_name The function.
 * @param string $message       The message.
 * @param string $version       The version.
 */
function _doing_it_wrong( $function_name, $message, $version ): void {
	$GLOBALS['moodring_old']['calls'][] = '_doing_it_wrong';
}

/**
 * Escapes text for HTML. Records that it was asked, which below 8.1 it must not be.
 *
 * @param string $text The text.
 */
function esc_html( $text ): string {
	$GLOBALS['moodring_old']['calls'][] = 'esc_html';
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

/**
 * Reads headers from a file. Records that it was asked, which below 8.1 it must not be.
 *
 * @param string                $file    The file.
 * @param array<string, string> $headers The headers.
 * @return array<string, string>
 */
function get_file_data( $file, $headers ): array {
	$GLOBALS['moodring_old']['calls'][] = 'get_file_data';
	return array_fill_keys( array_keys( $headers ), '' );
}

$moodring_root = dirname( __DIR__, 3 );

// Product A hooks its screens to the signal, then includes its copy and announces it.
add_action(
	'mood_ring_1_loaded',
	function () {
		$GLOBALS['moodring_old']['drew'][] = 'A';
	}
);
require_once $moodring_root . '/mood-ring.php';
mood_ring_1_announce( $moodring_root, 'https://example.test/wp-content/plugins/a/mood-ring' );

// Product B includes its copy and announces it, then hooks its screens to the signal.
require_once $moodring_root . '/mood-ring.php';
mood_ring_1_announce( $moodring_root, 'https://example.test/wp-content/plugins/b/mood-ring' );
add_action(
	'mood_ring_1_loaded',
	function () {
		$GLOBALS['moodring_old']['drew'][] = 'B';
	}
);

// Product C announces with arguments that are empty.
mood_ring_1_announce( '', '' );

// The rest of the request: the only hooks that fire are WordPress's own. Product D announces late.
$moodring_wordpress_hooks = array( 'plugins_loaded', 'after_setup_theme', 'init', 'admin_enqueue_scripts' );
foreach ( $moodring_wordpress_hooks as $moodring_hook ) {
	do_action( $moodring_hook );
	if ( 'after_setup_theme' === $moodring_hook ) {
		if ( isset( $argv ) && in_array( 'sandbox', $argv, true ) ) {
			define( 'WP_SANDBOX_SCRAPING', true );
		}
		mood_ring_1_announce( $moodring_root, 'https://example.test/wp-content/plugins/d/mood-ring' );
	}
}

$moodring_failures = array();
foreach ( $moodring_old['errors'] as $moodring_error ) {
	$moodring_failures[] = 'An error was raised: ' . $moodring_error;
}
$moodring_read = array_values(
	array_diff(
		array_map( 'realpath', get_included_files() ),
		array( realpath( __FILE__ ), realpath( $moodring_root . '/mood-ring.php' ) )
	)
);
if ( array() !== $moodring_read ) {
	$moodring_failures[] = 'Another file was read: ' . implode( ', ', $moodring_read );
}
$moodring_own_hooks = array_diff( array_keys( $moodring_old['hooks'] ), array( 'mood_ring_1_loaded' ) );
if ( array() !== $moodring_own_hooks ) {
	$moodring_failures[] = 'Mood Ring added a hook: ' . implode( ', ', $moodring_own_hooks );
}
if ( 2 !== count( $moodring_old['hooks']['mood_ring_1_loaded'][10] ) || 1 !== count( $moodring_old['hooks']['mood_ring_1_loaded'] ) ) {
	$moodring_failures[] = 'Mood Ring added a callback to its own signal.';
}
if ( $moodring_wordpress_hooks !== $moodring_old['fired'] ) {
	$moodring_failures[] = 'Mood Ring fired a hook: ' . implode( ', ', array_diff( $moodring_old['fired'], $moodring_wordpress_hooks ) )
		. ' (fired in order: ' . implode( ', ', $moodring_old['fired'] ) . ').';
}
if ( array() !== $moodring_old['calls'] ) {
	$moodring_failures[] = 'Mood Ring did work below 8.1: ' . implode( ', ', $moodring_old['calls'] );
}
if ( array() !== $moodring_old['drew'] ) {
	$moodring_failures[] = 'The signal came, so product ' . implode( ' and product ', $moodring_old['drew'] ) . ' drew its screens.';
}

if ( array() !== $moodring_failures ) {
	fwrite( STDERR, 'PHP ' . PHP_VERSION . ":\n- " . implode( "\n- ", $moodring_failures ) . "\n" );
	exit( 1 );
}
echo 'PHP ' . PHP_VERSION . ": the entry file loaded, read nothing else and did nothing.\n";
exit( 0 );
