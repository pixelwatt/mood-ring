<?php
/**
 * One section of a schema.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

/**
 * A titled group of fields. A `Schema` builds its sections: a product reads one and does not
 * build one.
 */
final class Section {

	/**
	 * Builds a section. Only `Schema` calls it.
	 *
	 * @internal A product writes its sections in a `Schema` and does not build one.
	 *
	 * @param string               $id          The section's id.
	 * @param string               $label       Its title. Empty for none.
	 * @param string               $description Words under the title. Empty for none.
	 * @param array<string, Field> $fields      Its fields, by name, in order.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $label,
		public readonly string $description,
		public readonly array $fields
	) {}
}
