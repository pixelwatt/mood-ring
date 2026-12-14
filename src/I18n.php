<?php
/**
 * The one way the library's own words reach a screen.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

/**
 * Every string the library prints of its own, such as "Required", goes through `text()`.
 *
 * How those strings are translated is an open question in the spec: a bundled library has no
 * text domain that WordPress loads for it. Until it is decided, `text()` returns the English
 * text unchanged, and deciding it changes this one place. Rob Clark settled the interim on
 * issue 3, on 13 December 2026.
 *
 * Words a product passes in, such as a label, are the product's own and never come through here.
 */
final class I18n {

	/**
	 * Returns one of the library's own strings, ready to be escaped and printed.
	 *
	 * @internal For Mood Ring's own use. It is not among the calls a product makes, and it can
	 *           change or go in any release.
	 *
	 * @param string $text The English text.
	 */
	public static function text( string $text ): string {
		return $text;
	}
}
