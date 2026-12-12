<?php
/**
 * The one stylesheet, which comes from the same copy as the PHP.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

/**
 * Registers and enqueues the stylesheet under one handle, once, and only on a marked screen.
 *
 * The handle is not registered on any other screen, so nothing can pull the stylesheet onto a
 * screen that no product marked by depending on it.
 *
 * A product calls nothing here: it marks a screen through `Screens::mark()`. Both calls below
 * are marked `@internal`.
 */
final class Stylesheet {

	/**
	 * The handle carries the major version, so a later major can run beside this one.
	 */
	private const HANDLE = 'mood-ring-1';

	/**
	 * The stylesheet's address. Null until the chosen copy has started.
	 *
	 * @var string|null
	 */
	private static ?string $source = null;

	/**
	 * The version of the copy the stylesheet belongs to.
	 *
	 * @var string
	 */
	private static string $version = '';

	/**
	 * Whether the stylesheet has been enqueued on this request.
	 *
	 * @var bool
	 */
	private static bool $enqueued = false;

	/**
	 * Takes the chosen copy's stylesheet. `src/boot.php` calls this once, and a second call
	 * changes nothing.
	 *
	 * @internal For Mood Ring's own use. It is not among the calls a product makes, and it can
	 *           change or go in any release.
	 *
	 * @param string $source  The stylesheet's address.
	 * @param string $version The version of the copy it belongs to.
	 */
	public static function serve( string $source, string $version ): void {
		if ( null !== self::$source ) {
			return;
		}

		self::$source  = $source;
		self::$version = $version;

		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Enqueues the stylesheet when the current screen is marked.
	 *
	 * It runs as wp-admin enqueues its styles, and again when a screen is marked after that.
	 * Before then it does nothing, and it never enqueues twice.
	 *
	 * @internal For Mood Ring's own use. It is not among the calls a product makes, and it can
	 *           change or go in any release.
	 */
	public static function enqueue(): void {
		if ( self::$enqueued || null === self::$source ) {
			return;
		}

		if ( ! did_action( 'admin_enqueue_scripts' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( null === $screen || ! Screens::is_marked( $screen->id ) ) {
			return;
		}

		self::$enqueued = true;

		wp_enqueue_style( self::HANDLE, self::$source, array(), self::$version );
	}
}
