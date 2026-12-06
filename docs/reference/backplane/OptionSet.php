<?php
/**
 * One registered option set.
 *
 * @package Backplane
 */

declare( strict_types=1 );

namespace Backplane;

use InvalidArgumentException;

/**
 * Immutable description of an option set: its fields, its consent category,
 * and the optional context and event providers.
 */
final class OptionSet {

	public const CONSENT_CATEGORIES = array( 'functional', 'preferences', 'statistics', 'marketing' );
	public const FIELD_TYPES        = array( 'toggle', 'text', 'textarea', 'number', 'select', 'multiselect' );

	/**
	 * Owner namespaces a registrant may not claim: they are the data layer
	 * keys core writes.
	 */
	public const RESERVED_OWNERS = array( 'page', 'user', 'site', 'event', 'consent' );

	public readonly string $id;
	public readonly string $owner;
	public readonly string $name;
	public readonly string $label;
	public readonly string $description;
	public readonly string $consent;
	public readonly string $capability;
	public readonly int $priority;
	public readonly bool $network;

	/**
	 * Normalized field schema keyed by field name.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	public readonly array $fields;

	/**
	 * Context provider.
	 *
	 * @var callable|null
	 */
	private $context;

	/**
	 * Event definitions or a provider for them.
	 *
	 * @var array<int,array<string,mixed>>|callable|null
	 */
	private $events;

	/**
	 * Builds a set from registration arguments.
	 *
	 * @param string              $id   Set ID in `owner/name` form.
	 * @param array<string,mixed> $args Registration arguments.
	 * @throws InvalidArgumentException When the registration is invalid.
	 */
	public function __construct( string $id, array $args ) {
		if ( ! preg_match( '~^([a-z0-9][a-z0-9_-]*)/([a-z0-9][a-z0-9_-]*)$~', $id, $m ) ) {
			throw new InvalidArgumentException( 'The set ID must look like "owner/name", using lowercase letters, digits, hyphens and underscores.' );
		}
		if ( in_array( $m[1], self::RESERVED_OWNERS, true ) ) {
			throw new InvalidArgumentException( sprintf( '"%s" is a reserved data layer key and cannot be an owner namespace.', $m[1] ) );
		}

		$label = $args['label'] ?? '';
		if ( ! is_string( $label ) || '' === trim( $label ) ) {
			throw new InvalidArgumentException( 'A "label" is required.' );
		}

		$consent = $args['consent'] ?? null;
		if ( ! in_array( $consent, self::CONSENT_CATEGORIES, true ) ) {
			throw new InvalidArgumentException( 'A "consent" category is required: functional, preferences, statistics or marketing.' );
		}

		$context = $args['context'] ?? null;
		if ( null !== $context && ! is_callable( $context ) ) {
			throw new InvalidArgumentException( '"context" must be callable.' );
		}

		$events = $args['events'] ?? null;
		if ( null !== $events && ! is_array( $events ) && ! is_callable( $events ) ) {
			throw new InvalidArgumentException( '"events" must be an array or a callable.' );
		}

		$fields = $args['fields'] ?? array();
		if ( ! is_array( $fields ) ) {
			throw new InvalidArgumentException( '"fields" must be an array.' );
		}

		$this->id          = $id;
		$this->owner       = $m[1];
		$this->name        = $m[2];
		$this->label       = $label;
		$this->description = isset( $args['description'] ) && is_string( $args['description'] ) ? $args['description'] : '';
		$this->consent     = $consent;
		$this->capability  = isset( $args['capability'] ) && is_string( $args['capability'] ) && '' !== $args['capability'] ? $args['capability'] : 'manage_options';
		$this->priority    = isset( $args['priority'] ) ? (int) $args['priority'] : 50;
		$this->network     = ! isset( $args['network'] ) || (bool) $args['network'];
		$this->fields      = self::normalize_fields( $fields );
		$this->context     = $context;
		$this->events      = $events;
	}

	/**
	 * Whether the set provides page context.
	 */
	public function has_context(): bool {
		return null !== $this->context;
	}

	/**
	 * Runs the context provider.
	 *
	 * @param array<string,mixed> $values Resolved values for this set.
	 * @param Context             $ctx    Request facts.
	 * @return mixed Whatever the provider returned; the caller validates it.
	 */
	public function call_context( array $values, Context $ctx ) {
		return null === $this->context ? array() : call_user_func( $this->context, $values, $ctx );
	}

	/**
	 * Returns the raw event definitions for this set.
	 *
	 * @param array<string,mixed> $values Resolved values for this set.
	 * @return mixed An array of definitions when the registrant behaved.
	 */
	public function call_events( array $values ) {
		if ( null === $this->events ) {
			return array();
		}
		return is_callable( $this->events ) ? call_user_func( $this->events, $values ) : $this->events;
	}

	/**
	 * Resolves a field's options, which may be supplied lazily.
	 *
	 * @param string $field Field name.
	 * @return array<string,string> Value to label.
	 */
	public function options_for( string $field ): array {
		$options = $this->fields[ $field ]['options'] ?? array();
		if ( is_callable( $options ) ) {
			$options = call_user_func( $options );
		}
		if ( ! is_array( $options ) ) {
			return array();
		}
		$out = array();
		foreach ( $options as $value => $label ) {
			$out[ (string) $value ] = is_scalar( $label ) ? (string) $label : (string) $value;
		}
		return $out;
	}

	/**
	 * Validates and fills in a field schema.
	 *
	 * @param array<mixed,mixed> $fields Raw schema.
	 * @return array<string,array<string,mixed>>
	 * @throws InvalidArgumentException On an invalid field.
	 */
	private static function normalize_fields( array $fields ): array {
		$out = array();
		foreach ( $fields as $name => $field ) {
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9_]*$/', $name ) ) {
				throw new InvalidArgumentException( sprintf( 'Field name "%s" must be snake_case.', (string) $name ) );
			}
			if ( ! is_array( $field ) ) {
				throw new InvalidArgumentException( sprintf( 'Field "%s" must be an array.', $name ) );
			}
			$type = $field['type'] ?? 'text';
			if ( ! in_array( $type, self::FIELD_TYPES, true ) ) {
				throw new InvalidArgumentException( sprintf( 'Field "%s" has an unknown type.', $name ) );
			}
			foreach ( array( 'sanitize', 'validate' ) as $callable_key ) {
				if ( isset( $field[ $callable_key ] ) && ! is_callable( $field[ $callable_key ] ) ) {
					throw new InvalidArgumentException( sprintf( 'Field "%s": "%s" must be callable.', $name, $callable_key ) );
				}
			}

			$default = match ( $type ) {
				'toggle'      => false,
				'multiselect' => array(),
				'number'      => 0,
				default       => '',
			};

			$out[ $name ] = array(
				'type'        => $type,
				'label'       => isset( $field['label'] ) && is_string( $field['label'] ) ? $field['label'] : $name,
				'help'        => isset( $field['help'] ) && is_string( $field['help'] ) ? $field['help'] : '',
				'placeholder' => isset( $field['placeholder'] ) && is_string( $field['placeholder'] ) ? $field['placeholder'] : '',
				'default'     => array_key_exists( 'default', $field ) ? $field['default'] : $default,
				'options'     => $field['options'] ?? array(),
				'show_if'     => isset( $field['show_if'] ) && is_array( $field['show_if'] ) && isset( $field['show_if']['field'] ) ? array(
					'field' => (string) $field['show_if']['field'],
					'value' => $field['show_if']['value'] ?? true,
				) : null,
				'min'         => isset( $field['min'] ) && is_numeric( $field['min'] ) ? $field['min'] + 0 : null,
				'max'         => isset( $field['max'] ) && is_numeric( $field['max'] ) ? $field['max'] + 0 : null,
				'sanitize'    => $field['sanitize'] ?? null,
				'validate'    => $field['validate'] ?? null,
			);
		}
		return $out;
	}
}
