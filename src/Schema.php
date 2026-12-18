<?php
/**
 * The fields a product describes once.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

use InvalidArgumentException;

/**
 * A product's fields, in sections, and optionally with the sections grouped into tabs.
 *
 * Without tabs:
 *
 *     $schema = new \MoodRing\V1\Schema(
 *         array(
 *             'sections' => array(
 *                 'general' => array(
 *                     'label'  => 'General',
 *                     'fields' => array(
 *                         'site_name' => array( 'type' => 'text', 'label' => 'Site name', 'required' => true ),
 *                         'enabled'   => array( 'type' => 'toggle', 'label' => 'Enabled' ),
 *                     ),
 *                 ),
 *             ),
 *         )
 *     );
 *
 * With tabs, each tab holds its own sections:
 *
 *     array(
 *         'tabs' => array(
 *             'general' => array( 'label' => 'General', 'sections' => array( ... ) ),
 *             'social'  => array( 'label' => 'Social', 'sections' => array( ... ) ),
 *         ),
 *     )
 *
 * Each field takes:
 *
 * - `type`: toggle, text, textarea, number, select, multiselect, checkbox, radio or pills.
 *   Text when left out.
 * - `label`: required.
 * - `description`, `required`, `default`. A description of only spaces is none.
 * - `options`: for select, multiselect, radio and pills. Value to label, or a callable that
 *   returns them. A choice with a blank label shows its value. When that is blank too, a select
 *   draws an empty row, and the others leave the choice out.
 * - `placeholder`: for text, textarea and number. One of only spaces is none.
 * - `min`, `max` and `step`: for number. Each must be a finite int or float, a `step` must be
 *   above 0, and a `min` above `max` is refused. The control always carries a step: `step`, or
 *   `any` when it is left out, so a decimal is not refused.
 *
 * A field's name is unique in the whole schema, across tabs, so every tab can be kept under one
 * stored value.
 */
final class Schema {

	/**
	 * Each tab's label, by id. Empty when the schema has no tabs.
	 *
	 * @var array<string, string>
	 */
	private array $tabs = array();

	/**
	 * Each tab's sections, by tab id. A schema with no tabs keeps its sections under ''.
	 *
	 * @var array<string, array<string, Section>>
	 */
	private array $sections = array();

	/**
	 * Builds a schema.
	 *
	 * @param array<mixed,mixed> $schema The schema, as above.
	 * @throws InvalidArgumentException When the schema is not one a renderer can draw.
	 */
	public function __construct( array $schema ) {
		$has_tabs     = array_key_exists( 'tabs', $schema );
		$has_sections = array_key_exists( 'sections', $schema );

		if ( $has_tabs === $has_sections ) {
			throw new InvalidArgumentException( 'A schema holds either "tabs" or "sections", and not both.' );
		}

		$names = array();

		if ( ! $has_tabs ) {
			$this->sections[''] = self::sections( $schema['sections'], $names );
			return;
		}

		if ( ! is_array( $schema['tabs'] ) || array() === $schema['tabs'] ) {
			throw new InvalidArgumentException( '"tabs" must be an array that holds at least one tab.' );
		}

		foreach ( $schema['tabs'] as $id => $tab ) {
			$id = self::id( $id, 'Tab' );

			if ( ! is_array( $tab ) ) {
				throw new InvalidArgumentException( sprintf( 'Tab "%s" must be an array.', esc_html( $id ) ) );
			}

			$label = $tab['label'] ?? null;
			if ( ! is_string( $label ) || Markup::blank( $label ) ) {
				throw new InvalidArgumentException( sprintf( 'Tab "%s" needs a "label".', esc_html( $id ) ) );
			}

			$this->tabs[ $id ]     = $label;
			$this->sections[ $id ] = self::sections( $tab['sections'] ?? null, $names );
		}
	}

	/**
	 * Whether the schema groups its sections into tabs.
	 */
	public function has_tabs(): bool {
		return array() !== $this->tabs;
	}

	/**
	 * Each tab's label, by id, in order. Empty when the schema has no tabs.
	 *
	 * @return array<string, string>
	 */
	public function tabs(): array {
		return $this->tabs;
	}

	/**
	 * The tab a request names, made safe: the id itself when the schema has it, the first tab
	 * when the id is empty or unknown, and '' when the schema has no tabs.
	 *
	 * @param string $tab A tab's id, as a request names it.
	 */
	public function tab( string $tab ): string {
		if ( ! $this->has_tabs() ) {
			return '';
		}

		return isset( $this->tabs[ $tab ] ) ? $tab : (string) array_key_first( $this->tabs );
	}

	/**
	 * One tab's sections, by id, in order. Without tabs, every section.
	 *
	 * @param string $tab A tab's id. Empty or unknown means the first tab.
	 * @return array<string, Section>
	 */
	public function sections_of( string $tab = '' ): array {
		return $this->sections[ $this->tab( $tab ) ];
	}

	/**
	 * One tab's fields, by name, in order. Without tabs, every field.
	 *
	 * @param string $tab A tab's id. Empty or unknown means the first tab.
	 * @return array<string, Field>
	 */
	public function fields( string $tab = '' ): array {
		$fields = array();

		foreach ( $this->sections_of( $tab ) as $section ) {
			$fields += $section->fields;
		}

		return $fields;
	}

	/**
	 * Builds the sections of one tab, or of a schema without tabs.
	 *
	 * @param mixed             $sections What the schema says.
	 * @param array<string,int> $names    Every field name met so far, to refuse a second.
	 * @return array<string, Section>
	 * @throws InvalidArgumentException When a section or a field is not one a renderer can draw.
	 */
	private static function sections( mixed $sections, array &$names ): array {
		if ( ! is_array( $sections ) ) {
			throw new InvalidArgumentException( '"sections" must be an array.' );
		}

		$out = array();

		foreach ( $sections as $id => $section ) {
			$id = self::id( $id, 'Section' );

			if ( isset( $out[ $id ] ) ) {
				throw new InvalidArgumentException( sprintf( 'Section "%s" appears twice in one tab.', esc_html( $id ) ) );
			}

			if ( ! is_array( $section ) ) {
				throw new InvalidArgumentException( sprintf( 'Section "%s" must be an array.', esc_html( $id ) ) );
			}

			$fields = $section['fields'] ?? array();
			if ( ! is_array( $fields ) ) {
				throw new InvalidArgumentException( sprintf( 'Section "%s": "fields" must be an array.', esc_html( $id ) ) );
			}

			$built = array();
			foreach ( $fields as $name => $field ) {
				$name = (string) $name;

				if ( isset( $names[ $name ] ) ) {
					throw new InvalidArgumentException( sprintf( 'Field "%s" appears twice in the schema.', esc_html( $name ) ) );
				}

				if ( ! is_array( $field ) ) {
					throw new InvalidArgumentException( sprintf( 'Field "%s" must be an array.', esc_html( $name ) ) );
				}

				$built[ $name ] = new Field( $name, $field );
				$names[ $name ] = 1;
			}

			$out[ $id ] = new Section(
				$id,
				isset( $section['label'] ) && is_string( $section['label'] ) ? $section['label'] : '',
				isset( $section['description'] ) && is_string( $section['description'] ) ? $section['description'] : '',
				$built
			);
		}

		return $out;
	}

	/**
	 * Checks a tab's or a section's id.
	 *
	 * @param int|string $id   The id.
	 * @param string     $kind "Tab" or "Section", for the message.
	 * @throws InvalidArgumentException When the id has another form.
	 */
	private static function id( int|string $id, string $kind ): string {
		$id = (string) $id;

		if ( ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $id ) ) {
			throw new InvalidArgumentException( sprintf( '%s id "%s" must start with a lowercase letter and hold only lowercase letters, digits, hyphens and underscores.', esc_html( $kind ), esc_html( $id ) ) );
		}

		return $id;
	}
}
