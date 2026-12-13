<?php
/**
 * Keeping every tab under one stored value.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

/**
 * A form holds one tab's fields, so a product that keeps every tab under one stored value lays
 * the tab's values over what is stored. Storing the result stays the product's job.
 */
final class Values {

	/**
	 * Lays one tab's clean values over a stored array and returns the result.
	 *
	 * A key in `$values` replaces the stored one, and every other stored key is kept as it was.
	 * Nothing is stored here.
	 *
	 *     $read   = $renderer->read( $schema, wp_unslash( $_POST ), array( 'name' => 'example', 'tab' => $tab ) );
	 *     $stored = get_option( 'example', array() );
	 *     update_option( 'example', \MoodRing\V1\Values::merge( is_array( $stored ) ? $stored : array(), $read['values'] ) );
	 *
	 * @param array<array-key,mixed> $stored What is stored now.
	 * @param array<array-key,mixed> $values One tab's values, as a renderer read them.
	 * @return array<array-key,mixed>
	 */
	public static function merge( array $stored, array $values ): array {
		return array_replace( $stored, $values );
	}
}
