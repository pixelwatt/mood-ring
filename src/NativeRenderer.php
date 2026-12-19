<?php
/**
 * Draws a schema as Mood Ring's own markup.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

use InvalidArgumentException;

/**
 * The renderer for hand-built screens. It has no dependencies, stores nothing and prints no
 * script.
 *
 * Inside the product's own form, on a screen the product has marked:
 *
 *     $renderer = new \MoodRing\V1\NativeRenderer();
 *     $renderer->render(
 *         $schema,
 *         array(
 *             'name'        => 'example',
 *             'tab'         => $tab,
 *             'values'      => get_option( 'example', array() ),
 *             'errors'      => array( 'site_name' => 'Enter a site name.' ),
 *             'inheritable' => array( 'site_name' => 'Use the network default' ),
 *             'locked'      => array( 'tag_id' => 'Set by the EXAMPLE_TAG_ID constant in wp-config.php.' ),
 *         )
 *     );
 *
 * When the form comes back, with the same `inheritable` and the same `locked`:
 *
 *     $read = $renderer->read(
 *         $schema,
 *         wp_unslash( $_POST ),
 *         array(
 *             'name'        => 'example',
 *             'inheritable' => array( 'site_name' => 'Use the network default' ),
 *             'locked'      => array( 'tag_id' => 'Set by the EXAMPLE_TAG_ID constant in wp-config.php.' ),
 *         )
 *     );
 */
final class NativeRenderer implements Renderer {

	/**
	 * The key, under the submission's name, that holds the boxes that set a field to inherit.
	 *
	 * A field's name starts with a letter, so no field can take it.
	 */
	private const INHERIT = '_inherit';

	/**
	 * The key, under the submission's name, of the hidden field that names the tab a form holds.
	 *
	 * A field's name starts with a letter, so no field can take it.
	 */
	private const TAB = '_tab';

	/**
	 * Prints one tab's sections and their fields, or every section of a schema without tabs.
	 *
	 * With them it prints one hidden field, sent as `name[_tab]`, that names the tab it drew, so
	 * that `read()` knows which form came back. For a schema without tabs the field is empty.
	 *
	 * Arguments, each optional:
	 *
	 * - `name` (string): the key the fields are submitted under, so a field is sent as
	 *   `name[field]`. Letters, digits, hyphens and underscores. `moodring` when left out.
	 * - `tab` (string): the tab to draw. The first tab when empty or unknown.
	 * - `values` (array): the current value of each field, by name. A field with none shows its
	 *   default.
	 * - `errors` (array): a message in words for each field that has one, by name.
	 * - `inherited` (array): for each field whose value is inherited now, the words that say where
	 *   it comes from, such as "Inherited from the network".
	 * - `inheritable` (array): for each field that can inherit, the label of the box that sets it
	 *   to inherit, such as "Use the network default". The box is ticked when the field is in
	 *   `inherited`. Its accessible name is these words followed by the field's label, without
	 *   "Required", so that two boxes with the same words are told apart. On screen it shows these
	 *   words alone.
	 * - `locked` (array): for each field that cannot be changed here, the words that say why, such
	 *   as "Set by the EXAMPLE_TAG_ID constant in wp-config.php." Its control is disabled and shows
	 *   its value, with the words beneath it and tied to it. It has no box to inherit and shows no
	 *   inherited words, whatever `inheritable` and `inherited` hold. A select whose choices do not
	 *   hold the value shows it as one more option. It shows no placeholder, and a required field
	 *   does not say "Required" while it is locked. Pass the same array to `read()`.
	 *
	 * An entry of `errors`, `inherited` or `inheritable` that is blank counts as none.
	 *
	 * @param Schema              $schema The fields.
	 * @param array<string,mixed> $args   As above.
	 * @throws InvalidArgumentException When `name` has another form, or `locked` is not an array of
	 *                                  words by the name of a field of the schema, on any tab.
	 */
	public function render( Schema $schema, array $args = array() ): void {
		$name        = self::name( $args );
		$values      = self::map( $args, 'values' );
		$errors      = self::strings( $args, 'errors' );
		$inherited   = self::strings( $args, 'inherited' );
		$inheritable = self::strings( $args, 'inheritable' );
		$locked      = self::locked( $schema, $args );
		$tab         = isset( $args['tab'] ) && is_string( $args['tab'] ) ? $args['tab'] : '';

		$tab  = $schema->tab( $tab );
		$html = '<input' . self::attributes(
			array(
				'type'  => 'hidden',
				'name'  => $name . '[' . self::TAB . ']',
				'value' => $tab,
			)
		) . '>';

		foreach ( $schema->sections_of( $tab ) as $section ) {
			$html .= Markup::section_start( self::id_prefix( $name ) . 'section.' . $section->id, $section->label, $section->description );

			foreach ( $section->fields as $field ) {
				$html .= $this->row(
					$field,
					$name,
					array_key_exists( $field->name, $values ) ? $values[ $field->name ] : $field->default,
					$errors[ $field->name ] ?? '',
					$inherited[ $field->name ] ?? '',
					$inheritable[ $field->name ] ?? '',
					$locked[ $field->name ] ?? ''
				);
			}

			$html .= Markup::section_end();
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped as it is built.
		echo $html;
	}

	/**
	 * Reads one tab's submission into clean values.
	 *
	 * The tab is the one the form's hidden field names, as `render()` printed it. When that field
	 * is missing, or names no tab of the schema, nothing is read: `values` and `inherit` are empty
	 * and `tab` is null, so `Values::merge()` leaves what is stored as it was. For a schema without
	 * tabs the field must be there and empty.
	 *
	 * The values hold every field of the tab that is not locked, and nothing else: a key the schema does not name is
	 * dropped, and a field the browser did not send, such as an unticked box, reads back as its
	 * type's empty value. Each value is cleaned for its type:
	 *
	 * - toggle and checkbox: true only when sent as the string `1`, the value the renderer prints,
	 *   as the box to inherit is. Anything else, `on`, `yes`, `0` and '' included, is false.
	 * - text: one line, through `sanitize_text_field()`.
	 * - textarea: through `sanitize_textarea_field()`.
	 * - number: an int or a float, brought to the nearest of `min` and `max` when outside them.
	 *   Null when empty or not a number. The control carries `min` and `max`, so a browser refuses
	 *   such an entry itself, and only a hand-made request reaches this.
	 * - select, radio and pills: one of the field's choices, as a string. '' when it is none of them.
	 * - multiselect: a list of the field's choices, in the order the schema gives them.
	 *
	 * `inherit` holds, for every field of the tab that `inheritable` lists and `locked` does not, whether its box to
	 * inherit was ticked. A box counts as ticked only when it is sent as the string `1`, the value
	 * the renderer prints; anything else, `0` and '' included, is not ticked. A field it does not
	 * list has no key there, whatever the submission holds.
	 *
	 * A locked field has no key in `values` or in `inherit`, whatever the submission holds, so
	 * `Values::merge()` leaves what is stored for it as it was.
	 *
	 * `tab` is the id of the tab that was read, '' for a schema without tabs, and null when nothing
	 * was read.
	 *
	 * Arguments, each optional, as `render()` takes them:
	 *
	 * - `name` (string): the key the fields were submitted under.
	 * - `inheritable` (array): the fields that can inherit, by name, with the box's label as
	 *   `render()` takes it. Pass the same array to both. Only the keys are read here, and a key
	 *   whose label is blank or not a string is left out, as `render()` leaves out its box.
	 * - `locked` (array): the fields that cannot be changed, by name, with the words `render()`
	 *   takes. Pass the same array to both.
	 *
	 * The tab is never an argument here.
	 *
	 * @param Schema              $schema The fields.
	 * @param array<mixed,mixed>  $data   The whole submission, unslashed, such as `wp_unslash( $_POST )`.
	 * @param array<string,mixed> $args   As above.
	 * @return array{tab: string|null, values: array<string,mixed>, inherit: array<string,bool>}
	 * @throws InvalidArgumentException When `name` has another form, or `locked` is one `render()`
	 *                                  refuses, whatever the submission holds.
	 */
	public function read( Schema $schema, array $data, array $args = array() ): array {
		$name        = self::name( $args );
		$inheritable = self::strings( $args, 'inheritable' );
		$locked      = self::locked( $schema, $args );
		$submitted   = isset( $data[ $name ] ) && is_array( $data[ $name ] ) ? $data[ $name ] : array();
		$tab         = isset( $submitted[ self::TAB ] ) && is_string( $submitted[ self::TAB ] ) ? $submitted[ self::TAB ] : null;

		if ( null === $tab || $tab !== $schema->tab( $tab ) ) {
			return array(
				'tab'     => null,
				'values'  => array(),
				'inherit' => array(),
			);
		}

		$boxes = isset( $submitted[ self::INHERIT ] ) && is_array( $submitted[ self::INHERIT ] ) ? $submitted[ self::INHERIT ] : array();

		$values  = array();
		$inherit = array();

		foreach ( $schema->fields( $tab ) as $field ) {
			if ( array_key_exists( $field->name, $locked ) ) {
				continue;
			}

			$values[ $field->name ] = array_key_exists( $field->name, $submitted ) ? self::clean( $field, $submitted[ $field->name ] ) : $field->empty_value();

			if ( array_key_exists( $field->name, $inheritable ) ) {
				$inherit[ $field->name ] = '1' === ( $boxes[ $field->name ] ?? null );
			}
		}

		return array(
			'tab'     => $tab,
			'values'  => $values,
			'inherit' => $inherit,
		);
	}

	/**
	 * Cleans one submitted value for its field's type.
	 *
	 * @param Field $field The field.
	 * @param mixed $raw   What the browser sent.
	 */
	private static function clean( Field $field, mixed $raw ): mixed {
		switch ( $field->type ) {
			case 'toggle':
			case 'checkbox':
				return '1' === $raw;

			case 'text':
				return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';

			case 'textarea':
				return is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';

			case 'number':
				return self::number( $field, $raw );

			case 'multiselect':
				if ( ! is_array( $raw ) ) {
					return array();
				}

				$chosen = array();
				foreach ( $raw as $item ) {
					if ( is_scalar( $item ) ) {
						$chosen[ (string) $item ] = true;
					}
				}

				return array_values(
					array_filter(
						array_map( 'strval', array_keys( $field->options() ) ),
						static fn( string $option ): bool => isset( $chosen[ $option ] )
					)
				);

			default:
				// Select, radio and pills.
				return is_scalar( $raw ) && array_key_exists( (string) $raw, $field->options() ) ? (string) $raw : '';
		}
	}

	/**
	 * Cleans a submitted number.
	 *
	 * @param Field $field The field.
	 * @param mixed $raw   What the browser sent.
	 */
	private static function number( Field $field, mixed $raw ): int|float|null {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			$number = $raw;
		} elseif ( is_string( $raw ) && is_numeric( trim( $raw ) ) ) {
			$number = trim( $raw ) + 0;
		} else {
			return null;
		}

		if ( is_float( $number ) && ! is_finite( $number ) ) {
			return null;
		}

		if ( null !== $field->min && $number < $field->min ) {
			$number = $field->min;
		}

		if ( null !== $field->max && $number > $field->max ) {
			$number = $field->max;
		}

		return $number;
	}

	/**
	 * Builds one field row.
	 *
	 * @param Field  $field         The field.
	 * @param string $name          The key the fields are submitted under.
	 * @param mixed  $value         The value to show.
	 * @param string $error         The field's error in words, or ''.
	 * @param string $inherited     Where an inherited value comes from, in words, or '' when it is not inherited.
	 * @param string $inherit_label The label of the box that sets the field to inherit, or '' for no box.
	 * @param string $locked        Why the field cannot be changed, in words, or '' when it can.
	 */
	private function row( Field $field, string $name, mixed $value, string $error, string $inherited, string $inherit_label, string $locked ): string {
		// A locked field inherits nothing a person could change here (decision 35 of the spec).
		if ( '' !== $locked ) {
			$inherited     = '';
			$inherit_label = '';
		}

		// Nor does it ask a person to fill it in (settled on issue 22 of the mood-ring repository).
		$is_required = $field->required && '' === $locked;

		$id          = self::id_prefix( $name ) . $field->name;
		$input_name  = $name . '[' . $field->name . ']';
		$group       = in_array( $field->type, array( 'multiselect', 'radio', 'pills' ), true );
		$describedby = array();

		if ( '' !== $field->description ) {
			$describedby[] = $id . '-description';
		}
		if ( '' !== $inherited ) {
			$describedby[] = $id . '-inherited';
		}
		if ( '' !== $locked ) {
			$describedby[] = $id . '-locked';
		}
		if ( '' !== $error ) {
			$describedby[] = $id . '-error';
		}

		$aria = array();
		if ( array() !== $describedby ) {
			$aria['aria-describedby'] = implode( ' ', $describedby );
		}

		$classes = array( 'moodring-field', 'moodring-field--' . $field->type );
		if ( $is_required ) {
			$classes[] = 'is-required';
		}
		if ( '' !== $inherited ) {
			$classes[] = 'is-inherited';
		}
		if ( '' !== $locked ) {
			$classes[] = 'is-locked';
		}
		if ( '' !== $error ) {
			$classes[] = 'has-error';
		}

		$invalid  = '' !== $error ? array( 'aria-invalid' => 'true' ) : array();
		$disabled = self::flag( 'disabled', '' !== $locked );
		$required = $is_required ? array( 'aria-required' => 'true' ) : array();

		if ( $group ) {
			$attributes = array( 'class' => implode( ' ', $classes ) ) + $aria;
			if ( 'multiselect' !== $field->type ) {
				$attributes += array( 'role' => 'radiogroup' ) + $required;
			}

			$html  = '<fieldset' . self::attributes( $attributes ) . '>';
			$html .= '<legend class="moodring-field__label">' . self::label_text( $field, $id, $is_required ) . '</legend>';
			$html .= '<div class="moodring-field__control">' . $this->choices( $field, $id, $input_name, $value, $disabled + $invalid ) . '</div>';
		} elseif ( 'checkbox' === $field->type ) {
			$html  = '<div' . self::attributes( array( 'class' => implode( ' ', $classes ) ) ) . '>';
			$html .= '<div class="moodring-field__control">';
			$html .= '<input' . self::attributes(
				array(
					'type'  => 'checkbox',
					'class' => 'moodring-checkbox',
					'id'    => $id,
					'name'  => $input_name,
					'value' => '1',
				) + self::flag( 'checked', ! empty( $value ) ) + $disabled + $aria + $invalid + $required
			) . '>';
			$html .= '<label class="moodring-field__label" for="' . esc_attr( $id ) . '">' . self::label_text( $field, $id, $is_required ) . '</label>';
			$html .= '</div>';
		} else {
			$html  = '<div' . self::attributes( array( 'class' => implode( ' ', $classes ) ) ) . '>';
			$html .= '<label class="moodring-field__label" for="' . esc_attr( $id ) . '">' . self::label_text( $field, $id, $is_required ) . '</label>';
			$html .= '<div class="moodring-field__control">' . $this->control( $field, $id, $input_name, $value, $disabled + $aria + $invalid + $required ) . '</div>';
		}

		if ( '' !== $field->description ) {
			$html .= '<p class="moodring-field__description" id="' . esc_attr( $id . '-description' ) . '">' . esc_html( $field->description ) . '</p>';
		}

		if ( '' !== $inherited ) {
			$html .= '<p class="moodring-field__inherited" id="' . esc_attr( $id . '-inherited' ) . '">' . esc_html( $inherited ) . '</p>';
		}

		if ( '' !== $locked ) {
			$html .= '<p class="moodring-field__locked" id="' . esc_attr( $id . '-locked' ) . '">' . esc_html( $locked ) . '</p>';
		}

		if ( '' !== $error ) {
			$html .= '<p class="moodring-field__error" id="' . esc_attr( $id . '-error' ) . '">' . esc_html( $error ) . '</p>';
		}

		if ( '' !== $inherit_label ) {
			$box   = $id . '-inherit';
			$html .= '<div class="moodring-field__inherit">';
			$html .= '<input' . self::attributes(
				array(
					'type'  => 'checkbox',
					'class' => 'moodring-checkbox',
					'id'    => $box,
					'name'  => $name . '[' . self::INHERIT . '][' . $field->name . ']',
					'value' => '1',
				) + self::flag( 'checked', '' !== $inherited )
				+ array( 'aria-labelledby' => $box . '-label ' . $id . '-label' )
			) . '>';
			$html .= '<label class="moodring-field__inherit-label" id="' . esc_attr( $box . '-label' ) . '" for="' . esc_attr( $box ) . '">' . esc_html( $inherit_label ) . '</label>';
			$html .= '</div>';
		}

		return $html . ( $group ? '</fieldset>' : '</div>' );
	}

	/**
	 * Builds the label's words, with "Required" in words when the row asks for a value.
	 *
	 * The words alone carry the id `{field id}-label`, so that the box to inherit can name them
	 * without "Required".
	 *
	 * @param Field  $field       The field.
	 * @param string $id          The field's id.
	 * @param bool   $is_required Whether to say "Required": the field is required and not locked.
	 */
	private static function label_text( Field $field, string $id, bool $is_required ): string {
		$html = '<span class="moodring-field__label-text" id="' . esc_attr( $id . '-label' ) . '">' . esc_html( $field->label ) . '</span>';

		if ( $is_required ) {
			$html .= ' <span class="moodring-field__required">' . esc_html( I18n::text( 'Required' ) ) . '</span>';
		}

		return $html;
	}

	/**
	 * Builds a control that takes one label: toggle, text, textarea, number and select.
	 *
	 * @param Field                     $field      The field.
	 * @param string                    $id         The control's id.
	 * @param string                    $input_name The name it is submitted under.
	 * @param mixed                     $value      The value to show.
	 * @param array<string,string|true> $state      Its ARIA attributes, and `disabled` when it is locked.
	 */
	private function control( Field $field, string $id, string $input_name, mixed $value, array $state ): string {
		$base = array(
			'id'   => $id,
			'name' => $input_name,
		);
		$text = is_scalar( $value ) ? (string) $value : '';

		// In a control nobody can type in, a placeholder reads as the value in force (settled on
		// issue 22 of the mood-ring repository).
		$placeholder = self::optional( 'placeholder', isset( $state['disabled'] ) ? '' : $field->placeholder );

		switch ( $field->type ) {
			case 'toggle':
				return '<input' . self::attributes(
					array(
						'type'  => 'checkbox',
						'role'  => 'switch',
						'class' => 'moodring-toggle',
					) + $base + array( 'value' => '1' ) + self::flag( 'checked', ! empty( $value ) ) + $state
				) . '>';

			case 'textarea':
				return '<textarea' . self::attributes(
					array( 'class' => 'moodring-textarea' ) + $base + array( 'rows' => '4' ) + $placeholder + $state
				) . '>' . esc_textarea( $text ) . '</textarea>';

			case 'number':
				return '<input' . self::attributes(
					array(
						'type'  => 'number',
						'class' => 'moodring-input moodring-input--number',
					) + $base
					+ array( 'value' => $text )
					+ self::optional( 'min', null === $field->min ? '' : (string) $field->min )
					+ self::optional( 'max', null === $field->max ? '' : (string) $field->max )
					+ array( 'step' => null === $field->step ? 'any' : (string) $field->step )
					+ $placeholder
					+ $state
				) . '>';

			case 'select':
				$html = '<select' . self::attributes( array( 'class' => 'moodring-select' ) + $base + $state ) . '>';

				// A locked select must not show its first choice in place of a value it does not offer.
				$options = $field->options();
				if ( isset( $state['disabled'] ) && ! array_key_exists( $text, $options ) ) {
					$options = array( $text => $text ) + $options;
				}

				foreach ( $options as $option => $label ) {
					$html .= '<option' . self::attributes( array( 'value' => (string) $option ) + self::flag( 'selected', (string) $option === $text ) ) . '>' . esc_html( (string) $label ) . '</option>';
				}
				return $html . '</select>';

			default:
				return '<input' . self::attributes(
					array(
						'type'  => 'text',
						'class' => 'moodring-input',
					) + $base + array( 'value' => $text ) + $placeholder + $state
				) . '>';
		}
	}

	/**
	 * Builds the choices of a multiselect, a radio group or choice pills, each with its own label.
	 * A choice with no words to show, whose label and value are both blank, is left out (settled on
	 * issue 34 of the mood-ring repository).
	 *
	 * @param Field                     $field      The field.
	 * @param string                    $id         The field's id. Each choice adds its place to it.
	 * @param string                    $input_name The name the field is submitted under.
	 * @param mixed                     $value      The value to show.
	 * @param array<string,string|true> $state      `aria-invalid` when the field has an error, and `disabled` when it is locked.
	 */
	private function choices( Field $field, string $id, string $input_name, mixed $value, array $state ): string {
		$multiple = 'multiselect' === $field->type;
		$pills    = 'pills' === $field->type;
		$current  = $multiple
			? array_map( static fn( $item ): string => is_scalar( $item ) ? (string) $item : '', is_array( $value ) ? $value : array() )
			: array( is_scalar( $value ) ? (string) $value : '' );

		$html  = $pills ? '<div class="moodring-pills">' : '';
		$index = 0;

		foreach ( $field->options() as $option => $label ) {
			if ( Markup::blank( $label ) ) {
				continue;
			}

			$option    = (string) $option;
			$choice_id = $id . '-' . $index;
			++$index;

			$input = '<input' . self::attributes(
				array(
					'type'  => $multiple ? 'checkbox' : 'radio',
					'class' => $pills ? 'moodring-pill__input' : ( $multiple ? 'moodring-checkbox' : 'moodring-radio' ),
					'id'    => $choice_id,
					'name'  => $multiple ? $input_name . '[]' : $input_name,
					'value' => $option,
				) + self::flag( 'checked', in_array( $option, $current, true ) ) + $state
			) . '>';

			if ( $pills ) {
				$html .= '<span class="moodring-pill">' . $input
					. '<label class="moodring-pill__label" for="' . esc_attr( $choice_id ) . '">'
					. '<svg class="moodring-pill__check" aria-hidden="true" focusable="false" viewBox="0 0 16 16" width="16" height="16"><path d="M6.5 11.2 3.3 8l-1 1 4.2 4.2 7.2-7.2-1-1z" fill="currentColor"/></svg>'
					. '<span class="moodring-pill__text">' . esc_html( $label ) . '</span>'
					. '</label></span>';
				continue;
			}

			$html .= '<span class="moodring-choice">' . $input
				. '<label class="moodring-choice__label" for="' . esc_attr( $choice_id ) . '">' . esc_html( $label ) . '</label>'
				. '</span>';
		}

		return $html . ( $pills ? '</div>' : '' );
	}

	/**
	 * Builds a tag's attributes, each value escaped.
	 *
	 * @param array<string,string|true> $attributes Name to value. True prints the name alone.
	 */
	private static function attributes( array $attributes ): string {
		$html = '';

		foreach ( $attributes as $attribute => $value ) {
			$html .= true === $value ? ' ' . $attribute : ' ' . $attribute . '="' . esc_attr( $value ) . '"';
		}

		return $html;
	}

	/**
	 * An attribute that is there or not, such as `checked`.
	 *
	 * @param string $attribute The attribute.
	 * @param bool   $on        Whether it is there.
	 * @return array<string,true>
	 */
	private static function flag( string $attribute, bool $on ): array {
		return $on ? array( $attribute => true ) : array();
	}

	/**
	 * An attribute that is left out when its value is empty.
	 *
	 * @param string $attribute The attribute.
	 * @param string $value     Its value.
	 * @return array<string,string>
	 */
	private static function optional( string $attribute, string $value ): array {
		return '' === $value ? array() : array( $attribute => $value );
	}

	/**
	 * Reads and checks the `name` argument.
	 *
	 * @param array<string,mixed> $args The arguments.
	 * @throws InvalidArgumentException When it has another form.
	 */
	private static function name( array $args ): string {
		$name = $args['name'] ?? 'moodring';

		if ( ! is_string( $name ) || ! preg_match( '/^[A-Za-z0-9_-]+$/D', $name ) ) {
			throw new InvalidArgumentException( '"name" must hold only letters, digits, hyphens and underscores.' );
		}

		return $name;
	}

	/**
	 * Reads an argument that maps field names to anything.
	 *
	 * @param array<string,mixed> $args The arguments.
	 * @param string              $key  The argument.
	 * @return array<array-key,mixed>
	 */
	private static function map( array $args, string $key ): array {
		return isset( $args[ $key ] ) && is_array( $args[ $key ] ) ? $args[ $key ] : array();
	}

	/**
	 * Reads an argument that maps field names to words, keeping only strings that hold words.
	 * Blank words are none (settled on issue 34 of the mood-ring repository).
	 *
	 * @param array<string,mixed> $args The arguments.
	 * @param string              $key  The argument.
	 * @return array<array-key,string>
	 */
	private static function strings( array $args, string $key ): array {
		return array_filter( self::map( $args, $key ), static fn( $value ): bool => is_string( $value ) && ! Markup::blank( $value ) );
	}

	/**
	 * Reads and checks the `locked` argument. The product writes it in its code, so what is wrong
	 * throws, and a lock never falls away silently (decision 35 of the spec).
	 *
	 * @param Schema              $schema The fields.
	 * @param array<string,mixed> $args   The arguments.
	 * @return array<array-key,string>
	 * @throws InvalidArgumentException When it is not words by the name of a field of the schema.
	 */
	private static function locked( Schema $schema, array $args ): array {
		if ( ! array_key_exists( 'locked', $args ) ) {
			return array();
		}

		if ( ! is_array( $args['locked'] ) ) {
			throw new InvalidArgumentException( '"locked" must be an array of field names and the words that say why each is locked.' );
		}

		$fields = array();
		foreach ( $schema->has_tabs() ? array_keys( $schema->tabs() ) : array( '' ) as $tab ) {
			foreach ( $schema->fields( (string) $tab ) as $field ) {
				$fields[ $field->name ] = true;
			}
		}

		$locked = array();
		foreach ( $args['locked'] as $name => $words ) {
			if ( ! isset( $fields[ $name ] ) ) {
				throw new InvalidArgumentException( sprintf( '"locked" names "%s", which is not a field of the schema.', esc_html( (string) $name ) ) );
			}

			if ( ! is_string( $words ) || Markup::blank( $words ) ) {
				throw new InvalidArgumentException( sprintf( '"locked" needs words that say why field "%s" is locked.', esc_html( (string) $name ) ) );
			}

			$locked[ $name ] = $words;
		}

		return $locked;
	}

	/**
	 * Builds the start of every id in one form: `moodring-{name}.`, the name's case kept.
	 *
	 * A form's name holds only letters, digits, hyphens and underscores, so the `.` marks where it
	 * ends, and two forms with different names share no id. After it comes a field's name, which
	 * holds no `.` or `-`, and then `-` and the part of the row, such as `-label`; or `section.` and
	 * a section's id. A field named `section` gives `section` or `section-…`, never `section.…`.
	 *
	 * @param string $name The key the fields are submitted under.
	 */
	private static function id_prefix( string $name ): string {
		return 'moodring-' . $name . '.';
	}
}
