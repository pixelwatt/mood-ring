<?php
/**
 * One field of a schema.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

use InvalidArgumentException;

/**
 * A field as a product describes it once, filled in and checked.
 *
 * A product reads one and does not build one: it writes an array in a `Schema`, which builds its
 * fields.
 */
final class Field {

	/**
	 * The field types the native renderer draws.
	 */
	public const TYPES = array( 'toggle', 'text', 'textarea', 'number', 'select', 'multiselect', 'checkbox', 'radio', 'pills' );

	/**
	 * The field's name: its key in a submission and in the values a renderer reads back.
	 *
	 * @var string
	 */
	public readonly string $name;

	/**
	 * One of `TYPES`.
	 *
	 * @var string
	 */
	public readonly string $type;

	/**
	 * The label, which is tied to the control.
	 *
	 * @var string
	 */
	public readonly string $label;

	/**
	 * Words under the control, tied to it. Empty for none, which words of only spaces count as.
	 *
	 * @var string
	 */
	public readonly string $description;

	/**
	 * Whether the field says, in words, that it is required.
	 *
	 * @var bool
	 */
	public readonly bool $required;

	/**
	 * The value shown when the product passes none.
	 *
	 * @var mixed
	 */
	public readonly mixed $default;

	/**
	 * A placeholder, for text, textarea and number. Empty for none, which words of only spaces
	 * count as.
	 *
	 * @var string
	 */
	public readonly string $placeholder;

	/**
	 * The lowest number allowed, or null.
	 *
	 * @var int|float|null
	 */
	public readonly int|float|null $min;

	/**
	 * The highest number allowed, or null.
	 *
	 * @var int|float|null
	 */
	public readonly int|float|null $max;

	/**
	 * The step between numbers, or null for any step at all.
	 *
	 * @var int|float|null
	 */
	public readonly int|float|null $step;

	/**
	 * The choices, value to label, or a callable that returns them.
	 *
	 * @var array<array-key,mixed>|callable
	 */
	private $options;

	/**
	 * Builds a field from what a schema says about it. Only `Schema` calls it.
	 *
	 * @internal A product writes its fields in a `Schema` and does not build one.
	 *
	 * @param string             $name The field's name.
	 * @param array<mixed,mixed> $args What the schema says about it.
	 * @throws InvalidArgumentException When the description is not one a renderer can draw.
	 */
	public function __construct( string $name, array $args ) {
		if ( ! preg_match( '/^[a-z][a-z0-9_]*$/D', $name ) ) {
			throw new InvalidArgumentException( sprintf( 'Field name "%s" must start with a lowercase letter and hold only lowercase letters, digits and underscores.', esc_html( $name ) ) );
		}

		$type = $args['type'] ?? 'text';
		if ( ! is_string( $type ) || ! in_array( $type, self::TYPES, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Field "%s" has an unknown type. The types are: %s.', esc_html( $name ), esc_html( implode( ', ', self::TYPES ) ) ) );
		}

		$label = $args['label'] ?? null;
		if ( ! is_string( $label ) || '' === trim( $label ) ) {
			throw new InvalidArgumentException( sprintf( 'Field "%s" needs a "label".', esc_html( $name ) ) );
		}

		$options = $args['options'] ?? array();
		if ( ! is_array( $options ) && ! is_callable( $options ) ) {
			throw new InvalidArgumentException( sprintf( 'Field "%s": "options" must be an array or a callable.', esc_html( $name ) ) );
		}

		foreach ( array( 'min', 'max', 'step' ) as $key ) {
			if ( isset( $args[ $key ] ) && ( ! ( is_int( $args[ $key ] ) || is_float( $args[ $key ] ) ) || ! is_finite( (float) $args[ $key ] ) ) ) {
				throw new InvalidArgumentException( sprintf( 'Field "%s": "%s" must be a finite number.', esc_html( $name ), esc_html( $key ) ) );
			}
		}

		if ( isset( $args['step'] ) && $args['step'] <= 0 ) {
			throw new InvalidArgumentException( sprintf( 'Field "%s": "step" must be above 0.', esc_html( $name ) ) );
		}

		if ( isset( $args['min'], $args['max'] ) && $args['min'] > $args['max'] ) {
			throw new InvalidArgumentException( sprintf( 'Field "%s": "min" must not be above "max".', esc_html( $name ) ) );
		}

		$this->name        = $name;
		$this->type        = $type;
		$this->label       = $label;
		$this->description = self::words( $args, 'description' );
		$this->required    = ! empty( $args['required'] );
		$this->placeholder = self::words( $args, 'placeholder' );
		$this->min         = self::number( $args, 'min' );
		$this->max         = self::number( $args, 'max' );
		$this->step        = self::number( $args, 'step' );
		$this->options     = $options;
		$this->default     = array_key_exists( 'default', $args ) ? $args['default'] : $this->empty_value();
	}

	/**
	 * The value this type reads back when nothing was entered.
	 *
	 * Toggle and checkbox read back false, a multiselect an empty list, a number null, and every
	 * other type an empty string.
	 */
	public function empty_value(): mixed {
		return match ( $this->type ) {
			'toggle', 'checkbox' => false,
			'multiselect'        => array(),
			'number'             => null,
			default              => '',
		};
	}

	/**
	 * The choices, value to label, with a callable resolved. A choice whose label is blank, or is
	 * not text, has its value as its label (settled on issue 34 of the mood-ring repository).
	 *
	 * @return array<string,string>
	 */
	public function options(): array {
		$options = is_callable( $this->options ) ? call_user_func( $this->options ) : $this->options;

		if ( ! is_array( $options ) ) {
			return array();
		}

		$out = array();
		foreach ( $options as $value => $label ) {
			$out[ (string) $value ] = is_scalar( $label ) && '' !== trim( (string) $label ) ? (string) $label : (string) $value;
		}

		return $out;
	}

	/**
	 * Reads an argument that holds words. Words that are empty once trimmed are none, so that no
	 * renderer draws them (settled on issue 27 of the mood-ring repository). Other words are kept
	 * as they were given.
	 *
	 * @param array<mixed,mixed> $args The arguments.
	 * @param string             $key  The key to read.
	 */
	private static function words( array $args, string $key ): string {
		return isset( $args[ $key ] ) && is_string( $args[ $key ] ) && '' !== trim( $args[ $key ] ) ? $args[ $key ] : '';
	}

	/**
	 * Reads a number argument.
	 *
	 * @param array<mixed,mixed> $args The arguments.
	 * @param string             $key  The key to read.
	 */
	private static function number( array $args, string $key ): int|float|null {
		return isset( $args[ $key ] ) && ( is_int( $args[ $key ] ) || is_float( $args[ $key ] ) ) ? $args[ $key ] : null;
	}
}
