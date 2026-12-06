<?php
/**
 * Renders option sets as plain WordPress settings markup.
 *
 * @package Backplane
 */

declare( strict_types=1 );

namespace Backplane\Admin;

use Backplane\OptionSet;
use Backplane\Settings;

/**
 * The renderer behind Backplane's own screens. It has no dependencies and
 * needs no build step.
 */
final class NativeRenderer implements Renderer {

	public const FIELD   = 'backplane';
	public const INHERIT = 'backplane_inherit';

	/**
	 * Sets up the renderer.
	 *
	 * @param Settings $settings Settings service.
	 */
	public function __construct( private Settings $settings ) {}

	/**
	 * Prints the fields of one option set.
	 *
	 * @param OptionSet $set     The option set.
	 * @param bool      $network Whether this is the network defaults screen.
	 */
	public function render_set( OptionSet $set, bool $network = false ): void {
		printf( '<h2>%s</h2>', esc_html( $set->label ) );
		if ( '' !== $set->description ) {
			printf( '<p>%s</p>', esc_html( $set->description ) );
		}
		if ( ! $set->fields ) {
			printf( '<p class="description">%s</p>', esc_html__( 'This set has no settings.', 'backplane' ) );
			return;
		}

		echo '<table class="form-table backplane-set" role="presentation"><tbody>';
		foreach ( array_keys( $set->fields ) as $field ) {
			$this->render_field( $set, $field, $network );
		}
		echo '</tbody></table>';
	}

	/**
	 * Pulls one set's raw values out of a submission.
	 *
	 * @param OptionSet           $set  The option set.
	 * @param array<string,mixed> $data Unslashed submitted data.
	 * @return array{values:array<string,mixed>,inherit:array<string,bool>}
	 */
	public function read_submission( OptionSet $set, array $data ): array {
		$values  = isset( $data[ self::FIELD ][ $set->id ] ) && is_array( $data[ self::FIELD ][ $set->id ] ) ? $data[ self::FIELD ][ $set->id ] : array();
		$inherit = isset( $data[ self::INHERIT ][ $set->id ] ) && is_array( $data[ self::INHERIT ][ $set->id ] ) ? $data[ self::INHERIT ][ $set->id ] : array();

		return array(
			'values'  => $values,
			'inherit' => array_map( static fn( $flag ): bool => ! empty( $flag ), $inherit ),
		);
	}

	/**
	 * Prints one table row.
	 *
	 * @param OptionSet $set     The option set.
	 * @param string    $field   Field name.
	 * @param bool      $network Whether this is the network defaults screen.
	 */
	private function render_field( OptionSet $set, string $field, bool $network ): void {
		$schema   = $set->fields[ $field ];
		$id       = 'backplane-' . sanitize_html_class( str_replace( '/', '-', $set->id ) ) . '-' . $field;
		$name     = sprintf( '%s[%s][%s]', self::FIELD, $set->id, $field );
		$constant = $this->settings->locking_constant( $set->id, $field );

		if ( $network ) {
			$value = $this->settings->is_stored( $set->id, $field, true ) ? $this->settings->stored( $set->id, $field, true ) : $schema['default'];
		} else {
			$value = $this->settings->get( $set->id, $field, $schema['default'] );
		}

		// On a network, a site field with no saved value inherits the network default.
		$can_inherit = ! $network && is_multisite() && $set->network && ! $constant;
		$inheriting  = $can_inherit && ! $this->settings->is_stored( $set->id, $field );
		$disabled    = (bool) $constant;

		$row_attributes = '';
		if ( $schema['show_if'] ) {
			$row_attributes = sprintf(
				' data-bp-show-if-field="%s" data-bp-show-if-value="%s"',
				esc_attr( sprintf( '%s[%s][%s]', self::FIELD, $set->id, $schema['show_if']['field'] ) ),
				esc_attr( is_bool( $schema['show_if']['value'] ) ? ( $schema['show_if']['value'] ? '1' : '0' ) : (string) $schema['show_if']['value'] )
			);
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes are escaped above.
		echo '<tr' . $row_attributes . '>';
		printf( '<th scope="row"><label for="%s">%s</label></th><td>', esc_attr( $id ), esc_html( $schema['label'] ) );

		echo '<div class="backplane-control"' . ( $inheriting ? ' data-bp-inheriting="1"' : '' ) . '>';
		$this->render_control( $set, $field, $id, $name, $value, $disabled );
		echo '</div>';

		if ( '' !== $schema['help'] ) {
			printf( '<p class="description">%s</p>', esc_html( $schema['help'] ) );
		}
		if ( $constant ) {
			printf(
				'<p class="description"><strong>%s</strong></p>',
				/* translators: %s: constant name */
				esc_html( sprintf( __( 'Set by the %s constant in wp-config.php.', 'backplane' ), $constant ) )
			);
		}
		if ( $can_inherit ) {
			printf(
				'<p><label><input type="checkbox" class="backplane-inherit" name="%s" value="1"%s> %s</label></p>',
				esc_attr( sprintf( '%s[%s][%s]', self::INHERIT, $set->id, $field ) ),
				checked( $inheriting, true, false ),
				esc_html__( 'Use the network default', 'backplane' )
			);
		}

		echo '</td></tr>';
	}

	/**
	 * Prints the input for one field.
	 *
	 * @param OptionSet $set      The option set.
	 * @param string    $field    Field name.
	 * @param string    $id       Element ID.
	 * @param string    $name     Input name.
	 * @param mixed     $value    Current value.
	 * @param bool      $disabled Whether the field is locked.
	 */
	private function render_control( OptionSet $set, string $field, string $id, string $name, $value, bool $disabled ): void {
		$schema = $set->fields[ $field ];
		$locked = $disabled ? ' disabled' : '';

		switch ( $schema['type'] ) {
			case 'toggle':
				printf(
					'<input type="hidden" name="%1$s" value="0"><input type="checkbox" id="%2$s" name="%1$s" value="1"%3$s%4$s>',
					esc_attr( $name ),
					esc_attr( $id ),
					checked( (bool) $value, true, false ),
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string.
					$locked
				);
				break;

			case 'select':
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string.
				printf( '<select id="%s" name="%s"%s>', esc_attr( $id ), esc_attr( $name ), $locked );
				foreach ( $set->options_for( $field ) as $option => $label ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $option ), selected( (string) $value, $option, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;

			case 'multiselect':
				$current = array_map( 'strval', (array) $value );
				printf( '<fieldset id="%s"><input type="hidden" name="%s[]" value="">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $set->options_for( $field ) as $option => $label ) {
					printf(
						'<label class="backplane-check"><input type="checkbox" name="%s[]" value="%s"%s%s> %s</label>',
						esc_attr( $name ),
						esc_attr( $option ),
						checked( in_array( $option, $current, true ), true, false ),
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string.
						$locked,
						esc_html( $label )
					);
				}
				echo '</fieldset>';
				break;

			case 'textarea':
				printf(
					'<textarea id="%s" name="%s" rows="4" class="large-text code" placeholder="%s"%s>%s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $schema['placeholder'] ),
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string.
					$locked,
					esc_textarea( is_scalar( $value ) ? (string) $value : '' )
				);
				break;

			case 'number':
				printf(
					'<input type="number" id="%s" name="%s" value="%s" class="small-text"%s%s%s>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_scalar( $value ) ? (string) $value : '' ),
					null !== $schema['min'] ? ' min="' . esc_attr( (string) $schema['min'] ) . '"' : '',
					null !== $schema['max'] ? ' max="' . esc_attr( (string) $schema['max'] ) . '"' : '',
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string.
					$locked
				);
				break;

			default:
				printf(
					'<input type="text" id="%s" name="%s" value="%s" class="regular-text" placeholder="%s"%s>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_scalar( $value ) ? (string) $value : '' ),
					esc_attr( $schema['placeholder'] ),
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string.
					$locked
				);
		}
	}
}
