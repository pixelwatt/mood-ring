<?php
/**
 * Markup that more than one helper prints.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

/**
 * The section's frame, the four status icons and a badge, built once so that the page helpers
 * and the native renderer print the same markup.
 *
 * @internal For Mood Ring's own use. A product draws through `Page` and `NativeRenderer`, and
 *           nothing here is among the calls it makes. It can change or go in any release.
 */
final class Markup {

	/**
	 * The four statuses, in the names the tokens and WordPress's notices use (settled on issue 5
	 * of the mood-ring repository).
	 */
	public const STATUSES = array( 'success', 'info', 'warning', 'error' );

	/**
	 * Each status's icon: a path drawn in a 20 by 20 box, holes cut by the even-odd rule. A check
	 * in a circle, an "i" in a circle, an exclamation mark in a triangle and a cross in a circle,
	 * after the shapes of WordPress's dashicons of the same names.
	 */
	private const ICONS = array(
		'success' => 'M10 1a9 9 0 1 0 0 18a9 9 0 1 0 0-18zM8.6 13.6 4.9 9.9l1.4-1.4 2.3 2.3 5-5 1.4 1.4z',
		'info'    => 'M10 1a9 9 0 1 0 0 18a9 9 0 1 0 0-18zM9 5h2v2H9zM9 9h2v6H9z',
		'warning' => 'M10 1.5 0.8 18h18.4zM9 7h2v5H9zM9 13.5h2v2H9z',
		'error'   => 'M10 1a9 9 0 1 0 0 18a9 9 0 1 0 0-18zM13.5 5.1l1.4 1.4-3.5 3.5 3.5 3.5-1.4 1.4-3.5-3.5-3.5 3.5-1.4-1.4 3.5-3.5-3.5-3.5 1.4-1.4 3.5 3.5z',
	);

	/**
	 * How many sections `Page::section()` has drawn on this request, so each gets its own id.
	 *
	 * @var int
	 */
	private static int $sections = 0;

	/**
	 * Builds the start of a section: the section, its header band when it has a title, and the
	 * start of its body.
	 *
	 * A section with a title is named by it, and its title and description sit in the band. A
	 * section with no title has no band, and its description starts the body.
	 *
	 * @param string $id          The title's id. Empty to make one that no form's id can match.
	 * @param string $title       The title. Empty for none.
	 * @param string $description Words under the title. Empty for none.
	 */
	public static function section_start( string $id, string $title, string $description ): string {
		if ( '' === $id ) {
			// A form's ids all hold a `.`, and this one does not, so the two never meet.
			++self::$sections;
			$id = 'moodring-section-' . self::$sections;
		}

		$description_html = '' !== $description ? '<p class="moodring-section__description">' . esc_html( $description ) . '</p>' : '';

		if ( '' === $title ) {
			return '<section class="moodring-section"><div class="moodring-section__body">' . $description_html;
		}

		return '<section class="moodring-section" aria-labelledby="' . esc_attr( $id ) . '">'
			. '<div class="moodring-section__header">'
			. '<h2 class="moodring-section__title" id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h2>'
			. $description_html
			. '</div>'
			. '<div class="moodring-section__body">';
	}

	/**
	 * Builds the end of a section.
	 */
	public static function section_end(): string {
		return '</div></section>';
	}

	/**
	 * Builds a status's icon, hidden from assistive technology: the words beside it name the
	 * status.
	 *
	 * @param string $status One of `STATUSES`.
	 * @param string $name   The icon's class.
	 * @param int    $size   Its width and height in pixels.
	 */
	public static function icon( string $status, string $name, int $size ): string {
		return '<svg class="' . esc_attr( $name ) . '" aria-hidden="true" focusable="false" viewBox="0 0 20 20" width="' . $size . '" height="' . $size . '">'
			. '<path fill-rule="evenodd" d="' . esc_attr( self::ICONS[ $status ] ?? '' ) . '"/>'
			. '</svg>';
	}

	/**
	 * Builds a badge: the status's icon and the words.
	 *
	 * @param string $status One of `STATUSES`. Checked by the caller.
	 * @param string $text   The words.
	 */
	public static function badge( string $status, string $text ): string {
		return '<span class="moodring-badge moodring-badge--' . esc_attr( $status ) . '">'
			. self::icon( $status, 'moodring-badge__icon', 16 )
			. '<span class="moodring-badge__text">' . esc_html( $text ) . '</span>'
			. '</span>';
	}
}
