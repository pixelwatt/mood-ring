<?php
/**
 * One request on a stand-in WordPress site, run in its own PHP process by LoaderTest.
 *
 * It reads a scenario as JSON from its first argument, includes and announces each copy in the
 * position the scenario gives it, fires WordPress's hooks in WordPress's order, and prints what
 * happened as JSON. The stand-ins below do what core does, as far as the loader can see:
 * hooks run by priority and then in the order added, `did_action()` counts, and
 * `get_file_data()` reads a header from the top of the file as core does.
 *
 * `_doing_it_wrong()` records each report, and `esc_html()` escapes as core does, so a message that
 * was not escaped can be told from one that was.
 *
 * Scenario keys:
 *   copies   list of { folder, address, position: plugin|theme|theme-setup|late, major, entry }
 *            plugin and theme announce as WordPress includes them. theme-setup is a theme that announces
 *            inside its own after_setup_theme callback, at the copy's priority (default 10, any integer,
 *            below 0 included). late announces after
 *            after_setup_theme. entry is the folder whose mood-ring.php is included (default: folder),
 *            so that folder and address can be anything a product might pass.
 *   products list of { major, screen, scheme, late }, each hooked to its major's signal before any
 *            copy loads. With late, the product marks its screen on admin_head, after
 *            admin_enqueue_scripts has fired, instead of on the signal
 *   watch    list of { hook, priority }, each hooked before any copy loads. When it runs it records
 *            how many times mood_ring_1_loaded had fired, under "<hook>@<priority>"
 *   setup    how many times after_setup_theme fires (default 1)
 *   screen   the current admin screen's id, or null for no screen
 *   base     the current admin screen's base (default: its id)
 *   autoload a folder whose src/ an autoloader for MoodRing\V1 reads from, registered before any copy
 *            loads, as another product's Composer autoloader would be
 *   enqueue  how many times admin_enqueue_scripts fires (default 1)
 *   sandbox  a value to define WP_SANDBOX_SCRAPING as at the start of the request, before any plugin
 *            is included, as core's wp_start_scraping_edited_file_errors() does on the file editors'
 *            loopback request
 *   fire     a list of hooks fired at the start of the request, before any plugin is included. Core
 *            never fires pre_uninstall_plugin there: this shows what the hook does where it is not
 *            expected
 *
 * A copy may also carry sandbox: a value to define WP_SANDBOX_SCRAPING as just before its entry file
 * is included, unless it is defined already, as core's plugin_sandbox_scrape() does before it includes
 * a plugin in order to activate it.
 * A copy may also carry fire: a list of hooks fired, in order, just before its entry file is included.
 * pre_uninstall_plugin is fired with the arguments core's uninstall_plugin() gives it, before it
 * includes the main file of a plugin that registered an uninstall hook and has no uninstall.php.
 * What did_action() answers for each of those hooks, once they have fired, is recorded under
 * "counted", so that a test can see the count the entry file is given and not only the one kept.
 *
 * The file that defined is_file() and the one that defined is_readable() are recorded under "asks",
 * each null when the function is PHP's own. So a test that runs a request with the stand-in for
 * PHP 8.6's two (tests/php/Loader/nul-throws.php) can see that it was in force.
 *
 * @package MoodRing
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- These stand in for WordPress's own functions.
// phpcs:disable WordPress.WP.GlobalVariablesOverride -- The globals are the stand-ins' own state.
// phpcs:disable WordPress.PHP.DevelopmentFunctions -- The output is read by the test.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- A stand-in takes the arguments core takes.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO -- One script stands in for core, screen object included.

declare( strict_types=1 );

/**
 * What the stand-ins saw.
 *
 * @var array<string, mixed> $moodring_site
 */
$moodring_site = array(
	'hooks'      => array(),
	'did'        => array(),
	'registered' => array(),
	'enqueued'   => array(),
	'enqueues'   => 0,
	'drew'       => array(),
	'saw'        => array(),
	'screen'     => null,
	'doing'      => array(),
	'errors'     => array(),
	'reports'    => array(),
	'escaped'    => array(),
	'base'       => null,
	'counted'    => array(),
);

set_error_handler(
	static function ( int $level, string $message, string $file, int $line ): bool {
		$GLOBALS['moodring_site']['errors'][] = $message . ' in ' . $file . ':' . $line;
		return true;
	}
);

/**
 * Stands in for WordPress's screen object.
 */
final class WP_Screen {
	/**
	 * The screen's id.
	 *
	 * @var string
	 */
	public $id;

	/**
	 * The screen's base.
	 *
	 * @var string
	 */
	public $base;

	/**
	 * Builds a screen.
	 *
	 * @param string      $id   The screen's id.
	 * @param string|null $base The screen's base, or null for the id.
	 */
	public function __construct( string $id, ?string $base = null ) {
		$this->id   = $id;
		$this->base = $base ?? $id;
	}
}

/**
 * Adds a callback to a hook.
 *
 * @param string   $hook     The hook.
 * @param callable $callback The callback.
 * @param int      $priority The priority.
 * @param int      $args     How many arguments it takes.
 */
function add_action( string $hook, $callback, int $priority = 10, int $args = 1 ): bool {
	$GLOBALS['moodring_site']['hooks'][ $hook ][ $priority ][] = array( $callback, $args );
	return true;
}

/**
 * Adds a callback to a filter.
 *
 * @param string   $hook     The hook.
 * @param callable $callback The callback.
 * @param int      $priority The priority.
 * @param int      $args     How many arguments it takes.
 */
function add_filter( string $hook, $callback, int $priority = 10, int $args = 1 ): bool {
	return add_action( $hook, $callback, $priority, $args );
}

/**
 * Whether a hook has callbacks.
 *
 * @param string $hook The hook.
 */
function has_action( string $hook ): bool {
	return ! empty( $GLOBALS['moodring_site']['hooks'][ $hook ] );
}

/**
 * Fires a hook, as core's WP_Hook does: priorities run in ascending order, and a callback added
 * while the hook fires runs only if its priority is later than the one running. One added at an
 * earlier priority, or at the one running, waits for the next time the hook fires.
 *
 * @param string $hook    The hook.
 * @param mixed  ...$args The arguments.
 */
function do_action( string $hook, ...$args ): void {
	$site                 = &$GLOBALS['moodring_site'];
	$site['did'][ $hook ] = ( $site['did'][ $hook ] ?? 0 ) + 1;
	$site['doing'][]      = $hook;
	$last                 = null;
	while ( true ) {
		$priorities = array_keys( $site['hooks'][ $hook ] ?? array() );
		sort( $priorities );
		$next = null;
		foreach ( $priorities as $priority ) {
			if ( null === $last || $priority > $last ) {
				$next = $priority;
				break;
			}
		}
		if ( null === $next ) {
			break;
		}
		$last = $next;
		foreach ( $site['hooks'][ $hook ][ $next ] as $entry ) {
			call_user_func_array( $entry[0], array_slice( $args, 0, $entry[1] ) );
		}
	}
	array_pop( $site['doing'] );
}

/**
 * How many times a hook has fired, counting the one firing now.
 *
 * @param string $hook The hook.
 */
function did_action( string $hook ): int {
	return $GLOBALS['moodring_site']['did'][ $hook ] ?? 0;
}

/**
 * Whether a hook is firing now.
 *
 * @param string|null $hook The hook, or null for any.
 */
function doing_action( ?string $hook = null ): bool {
	$doing = $GLOBALS['moodring_site']['doing'] ?? array();
	return null === $hook ? ! empty( $doing ) : in_array( $hook, $doing, true );
}

/**
 * Reads headers from the top of a file, as core does.
 *
 * @param string                $file    The file.
 * @param array<string, string> $headers The headers, keyed by the name to return them under.
 * @param string                $context Unused.
 * @return array<string, string>
 */
function get_file_data( string $file, array $headers, string $context = '' ): array {
	$data = (string) file_get_contents( $file, false, null, 0, 8 * 1024 );
	$data = str_replace( "\r", "\n", $data );
	$out  = array();
	foreach ( $headers as $key => $name ) {
		$value = '';
		if ( preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':(.*)$/mi', $data, $match ) && $match[1] ) {
			$value = trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) );
		}
		$out[ $key ] = $value;
	}
	return $out;
}

/**
 * Registers a stylesheet.
 *
 * @param string             $handle The handle.
 * @param string|false       $src    The address.
 * @param array<int, string> $deps   The handles it needs.
 * @param string|bool|null   $ver    The version.
 * @param string             $media  The media.
 */
function wp_register_style( string $handle, $src, array $deps = array(), $ver = false, string $media = 'all' ): bool {
	$GLOBALS['moodring_site']['registered'][] = array( $handle, $src, $ver );
	return true;
}

/**
 * Enqueues a stylesheet, registering it first when given an address.
 *
 * @param string             $handle The handle.
 * @param string             $src    The address.
 * @param array<int, string> $deps   The handles it needs.
 * @param string|bool|null   $ver    The version.
 * @param string             $media  The media.
 */
function wp_enqueue_style( string $handle, string $src = '', array $deps = array(), $ver = false, string $media = 'all' ): void {
	$site = &$GLOBALS['moodring_site'];
	if ( '' !== $src ) {
		$site['registered'][] = array( $handle, $src, $ver );
	}
	++$site['enqueues'];
	$site['enqueued'][] = $handle;
}

/**
 * Whether a stylesheet is registered or enqueued.
 *
 * @param string $handle The handle.
 * @param string $status Which list to look in.
 */
function wp_style_is( string $handle, string $status = 'enqueued' ): bool {
	$site = $GLOBALS['moodring_site'];
	if ( 'registered' === $status ) {
		return in_array( $handle, array_column( $site['registered'], 0 ), true );
	}
	return in_array( $handle, $site['enqueued'], true );
}

/**
 * The current admin screen.
 */
function get_current_screen(): ?WP_Screen {
	$id = $GLOBALS['moodring_site']['screen'];
	return null === $id ? null : new WP_Screen( $id, $GLOBALS['moodring_site']['base'] );
}

/**
 * Records a report, with the hook firing when it was made.
 *
 * Core's version fires doing_it_wrong_run and, with WP_DEBUG on, raises a notice. Who sees the
 * notice takes a running WordPress to show, and the loader's checks there show it (issue 63,
 * the check "Every report"): on both local sites the page shows the notice only where WP_DEBUG
 * and error display are both on, and there to everyone, a visitor included.
 *
 * @param string $function_name The function that was called wrongly.
 * @param string $message       The message.
 * @param string $version       The version in which the message was added.
 */
function _doing_it_wrong( $function_name, $message, $version ): void {
	$site              = &$GLOBALS['moodring_site'];
	$site['reports'][] = array(
		'function' => $function_name,
		'message'  => $message,
		'version'  => $version,
		'during'   => end( $site['doing'] ) ? end( $site['doing'] ) : null,
	);
}

/**
 * Escapes text for HTML as core does: quotes included, and an entity already in the text is not
 * encoded again. Records what it was given.
 *
 * @param string $text The text.
 */
function esc_html( $text ): string {
	$GLOBALS['moodring_site']['escaped'][] = $text;
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}

/**
 * Whether this is an admin request.
 */
function is_admin(): bool {
	return true;
}

/**
 * Whether this is a network admin request.
 */
function is_network_admin(): bool {
	return false;
}

/**
 * Removes slashes from the end of a string, as core does.
 *
 * @param string $value The string.
 */
function untrailingslashit( string $value ): string {
	return rtrim( $value, '/\\' );
}

/**
 * Adds one slash to the end of a string, as core does.
 *
 * @param string $value The string.
 */
function trailingslashit( string $value ): string {
	return untrailingslashit( $value ) . '/';
}

$moodring_scenario = json_decode( (string) ( $argv[1] ?? '' ), true );
if ( ! is_array( $moodring_scenario ) ) {
	fwrite( STDERR, "No scenario.\n" );
	exit( 2 );
}

register_shutdown_function(
	static function (): void {
		$site  = $GLOBALS['moodring_site'];
		$fatal = error_get_last();
		if ( null !== $fatal && in_array( $fatal['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR ), true ) ) {
			$site['errors'][] = 'Fatal: ' . $fatal['message'];
		}
		$classes = array();
		foreach ( get_declared_classes() as $class ) {
			if ( 0 === strpos( $class, 'MoodRing\\' ) ) {
				$classes[ $class ] = ( new ReflectionClass( $class ) )->getFileName();
			}
		}
		$functions = get_defined_functions()['user'];
		$schemes   = null;
		if ( class_exists( 'MoodRing\\V1\\Screens', false ) && null !== $site['screen'] ) {
			$schemes = MoodRing\V1\Screens::schemes( (string) $site['screen'] );
		}
		$asks = array();
		foreach ( array( 'is_file', 'is_readable' ) as $name ) {
			$from          = ( new ReflectionFunction( $name ) )->getFileName();
			$asks[ $name ] = false === $from ? null : $from;
		}
		echo json_encode(
			array(
				'included'   => get_included_files(),
				'did'        => $site['did'],
				'registered' => $site['registered'],
				'enqueued'   => $site['enqueued'],
				'enqueues'   => $site['enqueues'],
				'drew'       => $site['drew'],
				'saw'        => $site['saw'],
				'hooks'      => array_keys( $site['hooks'] ),
				'functions'  => $functions,
				'classes'    => $classes,
				'errors'     => $site['errors'],
				'reports'    => $site['reports'],
				'escaped'    => $site['escaped'],
				'schemes'    => $schemes,
				'counted'    => $site['counted'],
				'asks'       => $asks,
			)
		);
	}
);

/**
 * Fires a hook from outside Mood Ring, with the arguments core gives it.
 *
 * @param string $hook The hook.
 */
function moodring_site_fire( string $hook ): void {
	if ( 'pre_uninstall_plugin' === $hook ) {
		do_action( $hook, 'product/product.php', array( 'product/product.php' => array( 'Product', 'uninstall' ) ) );
		return;
	}
	do_action( $hook, 'product/product.php' );
}

/**
 * Includes one copy's entry file and announces the copy, as a product does.
 *
 * @param array<string, mixed> $copy The copy.
 *
 * @throws RuntimeException When the entry file did not define the announcing code.
 */
function moodring_site_announce( array $copy ): void {
	$major = (int) ( $copy['major'] ?? 1 );
	$entry = ( $copy['entry'] ?? $copy['folder'] ) . '/mood-ring.php';
	foreach ( $copy['fire'] ?? array() as $hook ) {
		moodring_site_fire( (string) $hook );
	}
	foreach ( array_unique( $copy['fire'] ?? array() ) as $hook ) {
		$GLOBALS['moodring_site']['counted'][ (string) $hook ][] = did_action( (string) $hook );
	}
	if ( array_key_exists( 'sandbox', $copy ) && ! defined( 'WP_SANDBOX_SCRAPING' ) ) {
		define( 'WP_SANDBOX_SCRAPING', $copy['sandbox'] );
	}
	require_once $entry;
	$announce = 'mood_ring_' . $major . '_announce';
	if ( ! is_callable( $announce ) ) {
		throw new RuntimeException( 'The entry file did not define ' . $announce . '.' );
	}
	$announce( $copy['folder'], $copy['address'] );
}

$moodring_by_position = array(
	'plugin'      => array(),
	'theme'       => array(),
	'theme-setup' => array(),
	'late'        => array(),
);
foreach ( $moodring_scenario['copies'] as $moodring_copy ) {
	$moodring_by_position[ $moodring_copy['position'] ][] = $moodring_copy;
}

// A product hooks its screens to the signal as its own file is included.
foreach ( $moodring_scenario['products'] ?? array() as $moodring_index => $moodring_product ) {
	add_action(
		'mood_ring_' . (int) $moodring_product['major'] . '_loaded',
		static function () use ( $moodring_index, $moodring_product ): void {
			$GLOBALS['moodring_site']['drew'][] = $moodring_index;
			if ( null !== ( $moodring_product['screen'] ?? null ) ) {
				$screens = 'MoodRing\\V' . (int) $moodring_product['major'] . '\\Screens';
				$mark    = static function () use ( $screens, $moodring_product ): void {
					$screens::mark( $moodring_product['screen'], $moodring_product['scheme'] );
				};
				if ( ! empty( $moodring_product['late'] ) ) {
					add_action( 'admin_head', $mark );
				} else {
					$mark();
				}
			}
		}
	);
}

// A plugin or theme that hooks a callback before any copy is announced, to see whether Mood Ring
// has loaded by the time the callback runs, as a theme's setup code does before it draws.
foreach ( $moodring_scenario['watch'] ?? array() as $moodring_watch ) {
	add_action(
		(string) $moodring_watch['hook'],
		static function () use ( $moodring_watch ): void {
			$GLOBALS['moodring_site']['saw'][ $moodring_watch['hook'] . '@' . $moodring_watch['priority'] ] = did_action( 'mood_ring_1_loaded' );
		},
		(int) $moodring_watch['priority']
	);
}

// Another product's autoloader for the same namespace, registered first, as Composer's would be.
if ( isset( $moodring_scenario['autoload'] ) ) {
	$moodring_decoy = (string) $moodring_scenario['autoload'];
	spl_autoload_register(
		static function ( string $name ) use ( $moodring_decoy ): void {
			if ( 0 === strpos( $name, 'MoodRing\\V1\\' ) ) {
				$file = $moodring_decoy . '/src/' . substr( $name, strlen( 'MoodRing\\V1\\' ) ) . '.php';
				if ( is_file( $file ) ) {
					require $file;
				}
			}
		}
	);
}

// The file editors' loopback request defines the constant before any plugin is included.
if ( array_key_exists( 'sandbox', $moodring_scenario ) ) {
	define( 'WP_SANDBOX_SCRAPING', $moodring_scenario['sandbox'] );
}

foreach ( $moodring_scenario['fire'] ?? array() as $moodring_hook ) {
	moodring_site_fire( (string) $moodring_hook );
}

// WordPress includes the plugins, then fires plugins_loaded, then includes the theme's
// functions.php, then fires after_setup_theme.
foreach ( $moodring_by_position['plugin'] as $moodring_copy ) {
	moodring_site_announce( $moodring_copy );
}
do_action( 'plugins_loaded' );
foreach ( $moodring_by_position['theme'] as $moodring_copy ) {
	moodring_site_announce( $moodring_copy );
}
// A theme whose functions.php hooks its announcement to after_setup_theme, at each copy's priority
// (default 10). Each priority announces its copies the first time the hook fires, and never again.
$moodring_setup = array();
foreach ( $moodring_by_position['theme-setup'] as $moodring_copy ) {
	$moodring_setup[ (int) ( $moodring_copy['priority'] ?? 10 ) ][] = $moodring_copy;
}
foreach ( $moodring_setup as $moodring_priority => $moodring_copies ) {
	add_action(
		'after_setup_theme',
		static function () use ( $moodring_priority, $moodring_copies ): void {
			if ( isset( $GLOBALS['moodring_site']['announced_at'][ $moodring_priority ] ) ) {
				return;
			}
			$GLOBALS['moodring_site']['announced_at'][ $moodring_priority ] = true;
			foreach ( $moodring_copies as $moodring_copy ) {
				moodring_site_announce( $moodring_copy );
			}
		},
		$moodring_priority
	);
}
for ( $moodring_i = 0; $moodring_i < (int) ( $moodring_scenario['setup'] ?? 1 ); $moodring_i++ ) {
	do_action( 'after_setup_theme' );
}
foreach ( $moodring_by_position['late'] as $moodring_copy ) {
	moodring_site_announce( $moodring_copy );
}
do_action( 'init' );
do_action( 'admin_init' );

$moodring_site['screen'] = $moodring_scenario['screen'] ?? null;
$moodring_site['base']   = $moodring_scenario['base'] ?? null;
do_action( 'current_screen', get_current_screen() );
for ( $moodring_i = 0; $moodring_i < (int) ( $moodring_scenario['enqueue'] ?? 1 ); $moodring_i++ ) {
	do_action( 'admin_enqueue_scripts', 'hook-suffix' );
}
do_action( 'admin_head' );
