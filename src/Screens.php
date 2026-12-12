<?php
/**
 * The screens that products have marked as their own.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

/**
 * Mood Ring applies only on screens a product marks. It never restyles a core screen or
 * another plugin's.
 *
 * A product calls `mark()` and nothing else here. The rest is marked `@internal`.
 */
final class Screens {

	/**
	 * Each marked screen, with the schemes named for it in the order they were named.
	 *
	 * @var array<string, list<string>>
	 */
	private static array $marked = array();

	/**
	 * Marks a screen as a product's own, and names the product's scheme.
	 *
	 * Call it once Mood Ring has signalled that it has loaded:
	 *
	 *     add_action(
	 *         'mood_ring_1_loaded',
	 *         static function (): void {
	 *             \MoodRing\V1\Screens::mark( 'toplevel_page_example', 'example' );
	 *         }
	 *     );
	 *
	 * The stylesheet is enqueued on a marked screen and on no other. Mark a screen before its
	 * head is printed. After that the stylesheet still arrives, but at the foot of the page.
	 *
	 * @param string $screen The screen's id, as `WP_Screen` has it. A screen in the network
	 *                       admin has its own id, which ends in `-network`.
	 * @param string $scheme The scheme's name, as it is set on the screen's wrapper.
	 */
	public static function mark( string $screen, string $scheme ): void {
		if ( '' === $screen || '' === $scheme ) {
			return;
		}

		if ( ! in_array( $scheme, self::$marked[ $screen ] ?? array(), true ) ) {
			self::$marked[ $screen ][] = $scheme;
		}

		Stylesheet::enqueue();
	}

	/**
	 * Whether a product has marked this screen.
	 *
	 * @internal For Mood Ring's own use. It is not among the calls a product makes, and it can
	 *           change or go in any release.
	 *
	 * @param string $screen The screen's id.
	 */
	public static function is_marked( string $screen ): bool {
		return isset( self::$marked[ $screen ] );
	}

	/**
	 * The schemes named for a screen, in the order they were named.
	 *
	 * More than one product can mark the same screen, such as an editor that holds a box from
	 * each of them.
	 *
	 * @internal For Mood Ring's own use. It is not among the calls a product makes, and it can
	 *           change or go in any release.
	 *
	 * @param string $screen The screen's id.
	 * @return list<string>
	 */
	public static function schemes( string $screen ): array {
		return self::$marked[ $screen ] ?? array();
	}
}
