<?php
/**
 * Mounts option sets on a CMB2 box.
 *
 * @package Backplane
 */

declare( strict_types=1 );

namespace Backplane\Admin;

use Backplane\OptionSet;
use Backplane\Registry;
use Backplane\Settings;

/**
 * Maps Backplane's field schema onto CMB2 fields, so a theme or plugin can
 * show Backplane's settings on its own CMB2 options page.
 *
 * The mounted fields read from and save to `backplane_settings`, not to
 * the host box's own option. CMB2's per-field override filters do the
 * redirecting, so there is one source of truth whichever screen is used.
 *
 * Usage, inside a `cmb2_admin_init` callback:
 *
 *     if ( function_exists( 'backplane' ) ) {
 *         backplane()->cmb2()->mount( $cmb, array( 'core/tags', 'core/consent' ) );
 *     }
 */
final class Cmb2Renderer implements Renderer {

	private const PREFIX = 'backplane__';

	/**
	 * Mounted CMB2 field ID to set ID and field name.
	 *
	 * @var array<string,array{0:string,1:string}>
	 */
	private array $mounted = array();

	/**
	 * Sets up the renderer.
	 *
	 * @param Registry $registry Option set registry.
	 * @param Settings $settings Settings service.
	 */
	public function __construct( private Registry $registry, private Settings $settings ) {}

	/**
	 * Adds the fields of the given sets to a CMB2 box.
	 *
	 * Call on `cmb2_admin_init`, which runs after option sets are registered.
	 *
	 * @param object            $cmb     A CMB2 box (`CMB2` instance).
	 * @param array<int,string> $set_ids Set IDs to mount, in order.
	 * @return int The number of fields added.
	 */
	public function mount( $cmb, array $set_ids ): int {
		if ( ! is_object( $cmb ) || ! method_exists( $cmb, 'add_field' ) ) {
			return 0;
		}

		$added = 0;
		foreach ( $set_ids as $set_id ) {
			$set = $this->registry->get( (string) $set_id );
			if ( ! $set || ! current_user_can( $set->capability ) ) {
				continue;
			}

			$cmb->add_field(
				array(
					'id'         => self::PREFIX . self::slug( $set->id ) . '__title',
					'type'       => 'title',
					'name'       => $set->label,
					'desc'       => $set->description,
					'save_field' => false,
				)
			);

			foreach ( array_keys( $set->fields ) as $field ) {
				$args = $this->field_args( $set, $field );
				$cmb->add_field( $args );
				$this->mounted[ $args['id'] ] = array( $set->id, $field );

				add_filter( 'cmb2_override_' . $args['id'] . '_meta_value', array( $this, 'override_value' ), 10, 3 );
				add_filter( 'cmb2_override_' . $args['id'] . '_meta_save', array( $this, 'override_save' ), 10, 2 );
				add_filter( 'cmb2_override_' . $args['id'] . '_meta_remove', array( $this, 'override_remove' ), 10, 2 );
				++$added;
			}
		}
		return $added;
	}

	/**
	 * Mounts the set on a box supplied through the `backplane_cmb2_box`
	 * filter. Most integrations call `mount()` directly instead.
	 *
	 * @param OptionSet $set     The option set.
	 * @param bool      $network Unused: CMB2 mounts always edit site values.
	 */
	public function render_set( OptionSet $set, bool $network = false ): void {
		/**
		 * Filters the CMB2 box a set is rendered onto.
		 *
		 * @param object|null $cmb A CMB2 box, or null.
		 * @param OptionSet   $set The option set.
		 */
		$cmb = apply_filters( 'backplane_cmb2_box', null, $set );
		if ( is_object( $cmb ) ) {
			$this->mount( $cmb, array( $set->id ) );
		}
	}

	/**
	 * Pulls one set's raw values out of a submission.
	 *
	 * @param OptionSet           $set  The option set.
	 * @param array<string,mixed> $data Unslashed submitted data.
	 * @return array{values:array<string,mixed>,inherit:array<string,bool>}
	 */
	public function read_submission( OptionSet $set, array $data ): array {
		$values = array();
		foreach ( array_keys( $set->fields ) as $field ) {
			$id = self::field_id( $set->id, $field );
			if ( array_key_exists( $id, $data ) ) {
				$values[ $field ] = $this->from_cmb2( $set, $field, $data[ $id ] );
			}
		}
		return array(
			'values'  => $values,
			'inherit' => array(),
		);
	}

	/**
	 * Supplies a mounted field's value from Backplane's settings.
	 *
	 * @param mixed               $value     CMB2's "no override" marker.
	 * @param mixed               $object_id Object ID, unused.
	 * @param array<string,mixed> $args      Field arguments, including `field_id`.
	 * @return mixed
	 */
	public function override_value( $value, $object_id = 0, $args = array() ) {
		$target = $this->target( $args );
		if ( ! $target ) {
			return $value;
		}
		list( $set, $field ) = $target;
		$current             = $this->settings->get( $set->id, $field );

		return match ( $set->fields[ $field ]['type'] ) {
			'toggle'      => $current ? 'on' : '',
			'multiselect' => array_values( (array) $current ),
			default       => is_scalar( $current ) ? (string) $current : '',
		};
	}

	/**
	 * Saves a mounted field into Backplane's settings.
	 *
	 * @param mixed               $override Null unless another filter already saved.
	 * @param array<string,mixed> $args     Save arguments: `field_id` and `value`.
	 * @return mixed True once saved here, so CMB2 skips its own save.
	 */
	public function override_save( $override, $args = array() ) {
		$target = $this->target( $args );
		if ( ! $target ) {
			return $override;
		}
		list( $set, $field ) = $target;
		if ( ! current_user_can( $set->capability ) ) {
			return true;
		}
		$this->save_one( $set, $field, $this->from_cmb2( $set, $field, $args['value'] ?? null ) );
		return true;
	}

	/**
	 * Handles CMB2 removing a mounted field's value, which is how it
	 * reports an unchecked checkbox or an emptied field.
	 *
	 * @param mixed               $override Null unless another filter already handled it.
	 * @param array<string,mixed> $args     Remove arguments, including `field_id`.
	 * @return mixed
	 */
	public function override_remove( $override, $args = array() ) {
		$target = $this->target( $args );
		if ( ! $target ) {
			return $override;
		}
		list( $set, $field ) = $target;
		if ( current_user_can( $set->capability ) ) {
			$this->save_one( $set, $field, $this->from_cmb2( $set, $field, null ) );
		}
		return true;
	}

	/**
	 * The CMB2 field ID for a set field.
	 *
	 * @param string $set_id Set ID.
	 * @param string $field  Field name.
	 */
	public static function field_id( string $set_id, string $field ): string {
		return self::PREFIX . self::slug( $set_id ) . '__' . $field;
	}

	/**
	 * Builds CMB2 field arguments from a schema field.
	 *
	 * @param OptionSet $set   The option set.
	 * @param string    $field Field name.
	 * @return array<string,mixed>
	 */
	private function field_args( OptionSet $set, string $field ): array {
		$schema = $set->fields[ $field ];
		$locked = (bool) $this->settings->locking_constant( $set->id, $field );

		$args = array(
			'id'   => self::field_id( $set->id, $field ),
			'name' => $schema['label'],
			'desc' => $schema['help'],
		);

		$attributes = array();
		if ( '' !== $schema['placeholder'] ) {
			$attributes['placeholder'] = $schema['placeholder'];
		}
		if ( $locked ) {
			$attributes['disabled'] = 'disabled';
			$args['save_field']     = false;
		}

		switch ( $schema['type'] ) {
			case 'toggle':
				$args['type'] = 'checkbox';
				break;
			case 'select':
				$args['type']    = 'select';
				$args['options'] = $set->options_for( $field );
				break;
			case 'multiselect':
				$args['type']              = 'multicheck';
				$args['options']           = $set->options_for( $field );
				$args['select_all_button'] = false;
				break;
			case 'textarea':
				$args['type'] = 'textarea_small';
				break;
			case 'number':
				$args['type']       = 'text_small';
				$attributes['type'] = 'number';
				if ( null !== $schema['min'] ) {
					$attributes['min'] = (string) $schema['min'];
				}
				if ( null !== $schema['max'] ) {
					$attributes['max'] = (string) $schema['max'];
				}
				break;
			default:
				$args['type'] = 'text';
		}

		if ( $attributes ) {
			$args['attributes'] = $attributes;
		}
		// Backplane sanitizes by schema in Settings; CMB2 must not alter the value first.
		$args['sanitization_cb'] = false;

		return $args;
	}

	/**
	 * Converts a CMB2 value into what `Settings::sanitize()` expects.
	 *
	 * @param OptionSet $set   The option set.
	 * @param string    $field Field name.
	 * @param mixed     $value CMB2 value; null when removed.
	 * @return mixed
	 */
	private function from_cmb2( OptionSet $set, string $field, $value ) {
		return match ( $set->fields[ $field ]['type'] ) {
			'toggle'      => 'on' === $value || true === $value || '1' === $value,
			'multiselect' => is_array( $value ) ? $value : array(),
			default       => is_scalar( $value ) ? $value : '',
		};
	}

	/**
	 * Saves one field through the shared sanitize and validate path.
	 *
	 * @param OptionSet $set   The option set.
	 * @param string    $field Field name.
	 * @param mixed     $value Raw value.
	 */
	private function save_one( OptionSet $set, string $field, $value ): void {
		// Start from the set's current values so the other fields are kept.
		$values = array();
		foreach ( array_keys( $set->fields ) as $name ) {
			$values[ $name ] = $this->settings->get( $set->id, $name );
		}
		$values[ $field ] = $value;

		// Fields not stored at site level stay unset, so they keep inheriting.
		$inherit = array();
		foreach ( array_keys( $set->fields ) as $name ) {
			if ( $name !== $field && ! $this->settings->is_stored( $set->id, $name ) ) {
				$inherit[ $name ] = true;
			}
		}

		$this->settings->save( array( $set->id => $values ), array( $set->id => $inherit ) );
	}

	/**
	 * Resolves filter arguments to a mounted set and field.
	 *
	 * @param mixed $args Filter arguments.
	 * @return array{0:OptionSet,1:string}|null
	 */
	private function target( $args ): ?array {
		$id = is_array( $args ) && isset( $args['field_id'] ) ? (string) $args['field_id'] : '';
		if ( ! isset( $this->mounted[ $id ] ) ) {
			return null;
		}
		$set = $this->registry->get( $this->mounted[ $id ][0] );
		return $set ? array( $set, $this->mounted[ $id ][1] ) : null;
	}

	/**
	 * Makes a set ID safe for a field ID.
	 *
	 * @param string $set_id Set ID.
	 */
	private static function slug( string $set_id ): string {
		return str_replace( array( '/', '-' ), array( '__', '_' ), $set_id );
	}
}
