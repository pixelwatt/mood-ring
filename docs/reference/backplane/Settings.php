<?php
/**
 * Settings storage, resolution and saving.
 *
 * @package Backplane
 */

declare( strict_types=1 );

namespace Backplane;

use WP_Error;

/**
 * Reads and writes option values for every registered set.
 *
 * Values live in one autoloaded option per site (`backplane_settings`) and
 * one site option per network (`backplane_network_settings`), each an array
 * keyed by set ID, then field name. Only explicitly saved values are stored.
 */
final class Settings {

	public const OPTION         = 'backplane_settings';
	public const NETWORK_OPTION = 'backplane_network_settings';

	/**
	 * Fields a wp-config.php constant overrides: set ID, field, constant.
	 */
	private const CONSTANTS = array(
		'core/tags' => array(
			'gtm_id' => 'BACKPLANE_GTM_ID',
			'ga4_id' => 'BACKPLANE_GA4_ID',
		),
	);

	/**
	 * Per-request memo of resolved values.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $memo = array();

	/**
	 * Sets up the service.
	 *
	 * @param Registry $registry Option set registry.
	 */
	public function __construct( private Registry $registry ) {}

	/**
	 * Returns one resolved value.
	 *
	 * @param string $set_id        Set ID.
	 * @param string $field         Field name.
	 * @param mixed  $default_value Returned when the set or field is unknown.
	 * @return mixed
	 */
	public function get( string $set_id, string $field, $default_value = null ) {
		$values = $this->all( $set_id );
		return array_key_exists( $field, $values ) ? $values[ $field ] : $default_value;
	}

	/**
	 * Returns every resolved value for a set.
	 *
	 * @param string $set_id Set ID.
	 * @return array<string,mixed>
	 */
	public function all( string $set_id ): array {
		if ( isset( $this->memo[ $set_id ] ) ) {
			return $this->memo[ $set_id ];
		}
		$set = $this->registry->get( $set_id );
		if ( ! $set ) {
			return array();
		}

		$values = array();
		foreach ( array_keys( $set->fields ) as $field ) {
			$resolved = $this->resolve( $set, $field );
			/**
			 * Filters a resolved option value.
			 *
			 * @param mixed  $value  Resolved value.
			 * @param string $set_id Set ID.
			 * @param string $field  Field name.
			 */
			$values[ $field ] = apply_filters( 'backplane_option', $resolved['value'], $set_id, $field );
		}

		$this->memo[ $set_id ] = $values;
		return $values;
	}

	/**
	 * Says where a field's value comes from.
	 *
	 * @param string $set_id Set ID.
	 * @param string $field  Field name.
	 * @return string `constant`, `site`, `network` or `default`.
	 */
	public function source( string $set_id, string $field ): string {
		$set = $this->registry->get( $set_id );
		return $set && isset( $set->fields[ $field ] ) ? $this->resolve( $set, $field )['source'] : 'default';
	}

	/**
	 * Returns the constant that locks a field, if one is defined.
	 *
	 * @param string $set_id Set ID.
	 * @param string $field  Field name.
	 */
	public function locking_constant( string $set_id, string $field ): ?string {
		$constant = self::CONSTANTS[ $set_id ][ $field ] ?? null;
		return $constant && defined( $constant ) ? $constant : null;
	}

	/**
	 * Returns the stored value for a field at one level, or null when unset.
	 *
	 * @param string $set_id  Set ID.
	 * @param string $field   Field name.
	 * @param bool   $network Read the network option instead of the site option.
	 * @return mixed
	 */
	public function stored( string $set_id, string $field, bool $network = false ) {
		$all = $this->raw( $network );
		return $all[ $set_id ][ $field ] ?? null;
	}

	/**
	 * Whether a value is stored for a field at one level.
	 *
	 * @param string $set_id  Set ID.
	 * @param string $field   Field name.
	 * @param bool   $network Check the network option instead of the site option.
	 */
	public function is_stored( string $set_id, string $field, bool $network = false ): bool {
		$all = $this->raw( $network );
		return isset( $all[ $set_id ] ) && is_array( $all[ $set_id ] ) && array_key_exists( $field, $all[ $set_id ] );
	}

	/**
	 * Saves submitted values for the given sets.
	 *
	 * Sanitizing and validating happen here so every renderer shares one
	 * code path. A field that fails validation keeps its previous value.
	 *
	 * @param array<string,array<string,mixed>> $submitted Raw values: set ID, then field.
	 * @param array<string,array<string,mixed>> $inherit   Fields to unset so they inherit: set ID, then field.
	 * @param bool                              $network   Save network defaults.
	 * @return array<string,WP_Error> Validation errors keyed by `set_id.field`.
	 */
	public function save( array $submitted, array $inherit = array(), bool $network = false ): array {
		$all    = $this->raw( $network );
		$errors = array();

		foreach ( $submitted as $set_id => $raw_values ) {
			$set = $this->registry->get( (string) $set_id );
			if ( ! $set || ! is_array( $raw_values ) ) {
				continue;
			}
			if ( $network && ! $set->network ) {
				continue;
			}

			foreach ( $set->fields as $field => $schema ) {
				if ( $this->locking_constant( $set->id, $field ) ) {
					continue;
				}
				if ( ! empty( $inherit[ $set->id ][ $field ] ) ) {
					unset( $all[ $set->id ][ $field ] );
					continue;
				}

				$value = $this->sanitize( $set, $field, $raw_values[ $field ] ?? null );
				$valid = $this->validate( $set, $field, $value );
				if ( is_wp_error( $valid ) ) {
					$errors[ $set->id . '.' . $field ] = $valid;
					continue;
				}
				$all[ $set->id ][ $field ] = $value;
			}

			if ( isset( $all[ $set->id ] ) && array() === $all[ $set->id ] ) {
				unset( $all[ $set->id ] );
			}
		}

		if ( $network ) {
			update_site_option( self::NETWORK_OPTION, $all );
		} else {
			update_option( self::OPTION, $all, true );
		}
		$this->memo = array();

		return $errors;
	}

	/**
	 * Sanitizes a raw value by field type, or with the field's own callback.
	 *
	 * @param OptionSet $set   Option set.
	 * @param string    $field Field name.
	 * @param mixed     $raw   Raw submitted value; null when absent.
	 * @return mixed
	 */
	public function sanitize( OptionSet $set, string $field, $raw ) {
		$schema = $set->fields[ $field ];

		if ( is_callable( $schema['sanitize'] ) ) {
			return call_user_func( $schema['sanitize'], $raw, $schema, $set );
		}

		switch ( $schema['type'] ) {
			case 'toggle':
				return ! empty( $raw ) && 'false' !== $raw;

			case 'number':
				if ( ! is_numeric( $raw ) ) {
					return $schema['default'];
				}
				$number = $raw + 0;
				if ( null !== $schema['min'] ) {
					$number = max( $schema['min'], $number );
				}
				if ( null !== $schema['max'] ) {
					$number = min( $schema['max'], $number );
				}
				return $number;

			case 'select':
				$value   = is_scalar( $raw ) ? (string) $raw : '';
				$options = $set->options_for( $field );
				return array_key_exists( $value, $options ) ? $value : $schema['default'];

			case 'multiselect':
				$values  = is_array( $raw ) ? array_map( 'strval', array_filter( $raw, 'is_scalar' ) ) : array();
				$options = $set->options_for( $field );
				return array_values( array_intersect( array_keys( $options ), $values ) );

			case 'textarea':
				return is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';

			default:
				return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
		}
	}

	/**
	 * Runs a field's validator.
	 *
	 * @param OptionSet $set   Option set.
	 * @param string    $field Field name.
	 * @param mixed     $value Sanitized value.
	 * @return true|WP_Error
	 */
	public function validate( OptionSet $set, string $field, $value ) {
		$schema = $set->fields[ $field ];
		if ( ! is_callable( $schema['validate'] ) ) {
			return true;
		}
		$result = call_user_func( $schema['validate'], $value, $schema, $set );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( false === $result ) {
			return new WP_Error( 'backplane_invalid', sprintf( /* translators: %s: field label */ __( '%s is not valid.', 'backplane' ), $schema['label'] ) );
		}
		return true;
	}

	/**
	 * Clears the per-request memo. Used after a blog switch or in tests.
	 */
	public function flush(): void {
		$this->memo = array();
	}

	/**
	 * Resolves a field: constant, site option, network option, schema default.
	 *
	 * @param OptionSet $set   Option set.
	 * @param string    $field Field name.
	 * @return array{value:mixed,source:string}
	 */
	private function resolve( OptionSet $set, string $field ): array {
		$constant = $this->locking_constant( $set->id, $field );
		if ( $constant ) {
			return array(
				'value'  => is_scalar( constant( $constant ) ) ? (string) constant( $constant ) : '',
				'source' => 'constant',
			);
		}
		if ( $this->is_stored( $set->id, $field ) ) {
			return array(
				'value'  => $this->stored( $set->id, $field ),
				'source' => 'site',
			);
		}
		if ( is_multisite() && $set->network && $this->is_stored( $set->id, $field, true ) ) {
			return array(
				'value'  => $this->stored( $set->id, $field, true ),
				'source' => 'network',
			);
		}
		return array(
			'value'  => $set->fields[ $field ]['default'],
			'source' => 'default',
		);
	}

	/**
	 * Returns the whole stored array for one level.
	 *
	 * @param bool $network Read the network option.
	 * @return array<string,array<string,mixed>>
	 */
	private function raw( bool $network ): array {
		if ( $network ) {
			$value = is_multisite() ? get_site_option( self::NETWORK_OPTION, array() ) : array();
		} else {
			$value = get_option( self::OPTION, array() );
		}
		return is_array( $value ) ? $value : array();
	}
}
