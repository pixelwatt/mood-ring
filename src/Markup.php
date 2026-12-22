<?php
/**
 * Markup that more than one helper prints, and the test of whether there are words to print.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

/**
 * The section's frame, the four status icons and a badge, built once so that the page helpers
 * and the native renderer print the same markup. It also holds the one test of whether words are
 * blank, since blank words are not drawn.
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
	 * A check mark on its own, drawn in a 20 by 20 box: the mark of the success icon without its
	 * circle.
	 */
	private const CHECK = 'M7.6 15.4 2.5 10.3l1.6-1.6 3.5 3.5 8.3-8.3 1.6 1.6z';

	/**
	 * Any character that is not white space. The list is Unicode's White_Space property, written
	 * out because `\s` is another set: PCRE counts U+180E, which Unicode does not. NUL is added,
	 * because `trim()` counted it, and nothing that counted as blank before stops counting
	 * (settled on issue 36 of the mood-ring repository).
	 */
	private const NOT_SPACE = '/[^\x{0000}\x{0009}-\x{000D}\x{0020}\x{0085}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]/u';

	/**
	 * How many sections `Page::section()` has drawn on this request, so each gets its own id.
	 *
	 * @var int
	 */
	private static int $sections = 0;

	/**
	 * Whether words count as none: they are empty, or hold nothing but white space as Unicode
	 * defines it and NUL, which `trim()` counted (decision 34 of the spec). Every helper and every
	 * renderer asks here, so that all of them treat the same words as none.
	 *
	 * A character that is invisible but is not white space, such as a zero-width space, a byte
	 * order mark or a soft hyphen, counts as words. Words that are not valid UTF-8 are judged with
	 * `trim()`.
	 *
	 * @param string $words The words.
	 */
	public static function blank( string $words ): bool {
		$found = preg_match( self::NOT_SPACE, $words );

		// False when the words are not valid UTF-8.
		return false === $found ? '' === trim( $words ) : 0 === $found;
	}

	/**
	 * Builds the start of a section: the section, its header band when it has a title, and the
	 * start of its body.
	 *
	 * A section with a title is named by it, and its title and description sit in the band. A
	 * section with no title has no band, and its description starts the body. A title or a
	 * description that is blank is none (settled on issue 5 of the mood-ring repository), so the
	 * page helper and the native renderer both leave it out.
	 *
	 * @param string $id          The title's id. Empty to make one that no form's id can match.
	 * @param string $title       The title. Blank for none.
	 * @param string $description Words under the title. Blank for none.
	 */
	public static function section_start( string $id, string $title, string $description ): string {
		if ( '' === $id ) {
			// A form's ids all hold a `.`, and this one does not, so the two never meet.
			++self::$sections;
			$id = 'moodring-section-' . self::$sections;
		}

		$description_html = ! self::blank( $description ) ? '<p class="moodring-section__description">' . esc_html( $description ) . '</p>' : '';

		if ( self::blank( $title ) ) {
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
	 * Builds a check mark, hidden from assistive technology: words beside it say what it marks.
	 * Drawn in the color of the words around it.
	 *
	 * @param string $name Its class.
	 * @param int    $size Its width and height in pixels.
	 */
	public static function check( string $name, int $size ): string {
		return '<svg class="' . esc_attr( $name ) . '" aria-hidden="true" focusable="false" viewBox="0 0 20 20" width="' . $size . '" height="' . $size . '">'
			. '<path d="' . self::CHECK . '"/>'
			. '</svg>';
	}

	/**
	 * Builds a badge: the status's icon and the words.
	 *
	 * A badge's words break a word longer than their line. The status table's words are Mood
	 * Ring's own and stay whole (settled on issue 5 of the mood-ring repository), so the table
	 * gives its own class, which nothing styles, and the words take the cell's wrapping.
	 *
	 * @param string $status     One of `STATUSES`. Checked by the caller.
	 * @param string $text       The words.
	 * @param string $text_class The words' class.
	 */
	public static function badge( string $status, string $text, string $text_class = 'moodring-badge__text' ): string {
		return '<span class="moodring-badge moodring-badge--' . esc_attr( $status ) . '">'
			. self::icon( $status, 'moodring-badge__icon', 16 )
			. '<span class="' . esc_attr( $text_class ) . '">' . esc_html( $text ) . '</span>'
			. '</span>';
	}
}
