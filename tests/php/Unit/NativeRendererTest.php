<?php
/**
 * Tests that hold what the native renderer draws to brief MR-03 and the spec's "Accessibility".
 *
 * What the markup can show is held here. What needs a browser (the check mark shown only on the
 * chosen pill, the lead color, the 24 by 24 target, the focus ring) waits for MR-04 and MR-08.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names.

use DOMElement;
use InvalidArgumentException;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\NativeRenderer;
use MoodRing\V1\Renderer;
use MoodRing\V1\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Accessibility is built into the helpers (spec, PHP helpers and Accessibility. AGENTS.md rule 10).
 */
final class NativeRendererTest extends TestCase {

	private const GROUPS = array( 'f_multiselect', 'f_radio', 'f_pills' );

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * Every type, each with a description, and each field's label given.
	 *
	 * @param array<string, mixed> $extra Keys added to every field.
	 */
	private static function every_type( array $extra = array() ): Schema {
		$fields = array();
		foreach ( SchemaTest::every_type() as $name => $args ) {
			$fields[ $name ] = array_merge( $args, $extra );
		}
		return SchemaTest::flat( $fields );
	}

	/**
	 * The text after the field name in a field's label, so that each field's words are its own.
	 *
	 * @param string $field The field.
	 * @param string $what  What the words are.
	 */
	private static function words( string $field, string $what ): string {
		return $what . ' for ' . $field;
	}

	/**
	 * The element a field's descriptions hang on: the control, or the group's fieldset.
	 *
	 * @param Form   $form  The form.
	 * @param string $field The field.
	 */
	private function described( Form $form, string $field ): DOMElement {
		if ( in_array( $field, self::GROUPS, true ) ) {
			$fieldset = $form->fieldset_of( $form->controls( $field )[0] );
			$this->assertNotNull( $fieldset, $field . ' is a fieldset.' );
			return $fieldset;
		}
		return $form->control( $field );
	}

	/**
	 * The NativeRenderer is a Renderer (spec: one schema, two renderers).
	 */
	public function test_the_native_renderer_implements_the_renderer_interface(): void {
		$this->assertInstanceOf( Renderer::class, new NativeRenderer() );
	}

	/**
	 * Each of the nine types draws a control from the one schema, of the kind the issue settled
	 * (brief MR-03, first rule. Issue 3, answer 4 and 5).
	 */
	public function test_each_of_the_nine_types_draws_its_control(): void {
		$form = Form::draw( self::every_type() );

		$this->assertSame( 'checkbox', $form->control( 'f_toggle' )->getAttribute( 'type' ) );
		$this->assertSame( 'switch', $form->control( 'f_toggle' )->getAttribute( 'role' ) );
		$this->assertSame( 'text', $form->control( 'f_text' )->getAttribute( 'type' ) );
		$this->assertSame( 'textarea', $form->control( 'f_textarea' )->tagName );
		$this->assertSame( 'number', $form->control( 'f_number' )->getAttribute( 'type' ) );
		$this->assertSame( 'select', $form->control( 'f_select' )->tagName );
		$this->assertFalse( $form->control( 'f_select' )->hasAttribute( 'multiple' ) );
		$this->assertSame( 'checkbox', $form->control( 'f_checkbox' )->getAttribute( 'type' ) );
		$this->assertNotSame( 'switch', $form->control( 'f_checkbox' )->getAttribute( 'role' ) );

		foreach ( array(
			'f_multiselect' => 'checkbox',
			'f_radio'       => 'radio',
			'f_pills'       => 'radio',
		) as $field => $type ) {
			$controls = $form->controls( $field );
			$this->assertCount( 2, $controls, $field . ' draws one box per choice.' );
			$values = array();
			foreach ( $controls as $control ) {
				$this->assertSame( 'input', $control->tagName );
				$this->assertSame( $type, $control->getAttribute( 'type' ), $field );
				$values[] = $control->getAttribute( 'value' );
			}
			$this->assertSame( array( 'a', 'b' ), $values, $field );
		}
		$this->assertSame( array( 'a', 'b' ), array_map( static fn( DOMElement $o ): string => $o->getAttribute( 'value' ), $form->all( './/option', $form->control( 'f_select' ) ) ) );
	}

	/**
	 * Every control has a label tied to it, which holds the field's label (brief MR-03, second rule).
	 * A group is a fieldset whose legend holds the label, and each choice has its own label.
	 */
	public function test_every_control_has_a_label_tied_to_it(): void {
		$form = Form::draw( self::every_type() );
		$ids  = array();
		foreach ( SchemaTest::every_type() as $field => $args ) {
			$controls = $form->controls( $field );
			$this->assertNotSame( array(), $controls, $field );
			if ( in_array( $field, self::GROUPS, true ) ) {
				$fieldset = $form->fieldset_of( $controls[0] );
				$this->assertNotNull( $fieldset, $field . ' sits in a fieldset.' );
				$this->assertStringContainsString( (string) $args['label'], $form->legend_of( $fieldset ), $field . "'s legend holds its label." );
				foreach ( $controls as $i => $control ) {
					$this->assertSame( $fieldset, $form->fieldset_of( $control ) );
					$this->assertStringContainsString( array( 'Apple', 'Banana' )[ $i ], $form->name_of( $control ), $field . "'s choice has its own label." );
				}
			} else {
				$this->assertStringContainsString( (string) $args['label'], $form->name_of( $controls[0] ), $field . ' has a label tied to it.' );
			}
			foreach ( $controls as $control ) {
				$this->assertNotSame( '', $control->getAttribute( 'id' ), $field . "'s control has an id." );
				$ids[] = $control->getAttribute( 'id' );
			}
		}
		$all = array_map( static fn( DOMElement $e ): string => $e->getAttribute( 'id' ), $form->all( '//*[@id]' ) );
		$this->assertSame( array_unique( $all ), $all, 'No two elements share an id.' );
	}

	/**
	 * A description is tied to its control by aria-describedby (brief MR-03, third rule).
	 */
	public function test_a_description_is_tied_to_its_control(): void {
		$fields = array();
		foreach ( SchemaTest::every_type() as $name => $args ) {
			$fields[ $name ] = $args + array( 'description' => self::words( $name, 'Description' ) );
		}
		$form = Form::draw( SchemaTest::flat( $fields ) );
		foreach ( array_keys( $fields ) as $field ) {
			$this->assertContains( self::words( $field, 'Description' ), $form->descriptions_of( $this->described( $form, $field ) ), $field );
		}
	}

	/**
	 * An error is shown in the product's words, tied to its control, and its control is marked
	 * invalid. A field with no error is not (brief MR-03, third rule. Spec, Accessibility).
	 */
	public function test_an_error_is_in_words_and_tied_to_its_control(): void {
		$errors = array();
		foreach ( array_keys( SchemaTest::every_type() ) as $field ) {
			$errors[ $field ] = self::words( $field, 'Error' );
		}
		$form = Form::draw( self::every_type(), array( 'errors' => $errors ) );
		foreach ( $errors as $field => $words ) {
			$this->assertContains( $words, $form->descriptions_of( $this->described( $form, $field ) ), $field . "'s error is tied to it." );
			foreach ( $form->controls( $field ) as $control ) {
				$this->assertSame( 'true', $control->getAttribute( 'aria-invalid' ), $field . "'s control is marked invalid." );
			}
		}

		$clean = Form::draw( self::every_type(), array( 'errors' => array( 'f_text' => 'Wrong.' ) ) );
		foreach ( array_keys( $errors ) as $field ) {
			if ( 'f_text' === $field ) {
				continue;
			}
			foreach ( $clean->controls( $field ) as $control ) {
				$this->assertNotSame( 'true', $control->getAttribute( 'aria-invalid' ), $field . ' has no error.' );
			}
			$this->assertNotContains( 'Wrong.', $clean->descriptions_of( $this->described( $clean, $field ) ), $field );
		}
	}

	/**
	 * A required field says "Required" in its label, has aria-required where ARIA has it, and the
	 * browser is never asked to refuse the form (brief MR-03, fourth rule. Issue 3, answer 2).
	 */
	public function test_a_required_field_says_so_in_words(): void {
		$form = Form::draw( self::every_type( array( 'required' => true ) ) );
		foreach ( array_keys( SchemaTest::every_type() ) as $field ) {
			$controls = $form->controls( $field );
			if ( in_array( $field, self::GROUPS, true ) ) {
				$fieldset = $form->fieldset_of( $controls[0] );
				$this->assertNotNull( $fieldset );
				$this->assertMatchesRegularExpression( '/\bRequired\b/', $form->legend_of( $fieldset ), $field . "'s legend says Required." );
				if ( 'f_multiselect' !== $field ) {
					$this->assertSame( 'radiogroup', $fieldset->getAttribute( 'role' ), $field );
					$this->assertSame( 'true', $fieldset->getAttribute( 'aria-required' ), $field );
				}
			} else {
				$this->assertMatchesRegularExpression( '/\bRequired\b/', $form->name_of( $controls[0] ), $field . "'s label says Required." );
				$this->assertSame( 'true', $controls[0]->getAttribute( 'aria-required' ), $field );
			}
		}
		foreach ( $form->elements() as $element ) {
			$this->assertFalse( $element->hasAttribute( 'required' ), 'No element has the HTML required attribute: ' . $element->tagName );
		}
	}

	/**
	 * A field that is not required says nothing of the kind.
	 */
	public function test_a_field_that_is_not_required_does_not_say_required(): void {
		$form = Form::draw( self::every_type() );
		$this->assertStringNotContainsString( 'Required', $form->html );
		$this->assertStringNotContainsString( 'aria-required', $form->html );
	}

	/**
	 * The word goes through the library's one function for its own strings (brief MR-03, "Settle
	 * before building"). Every literal "Required" in the renderer is that function's argument.
	 */
	public function test_the_word_required_goes_through_the_one_function_for_strings(): void {
		$this->assertSame( 'Required', \MoodRing\V1\I18n::text( 'Required' ) );
		$tokens = array_values(
			array_filter(
				token_get_all( (string) file_get_contents( dirname( __DIR__, 3 ) . '/src/NativeRenderer.php' ) ),
				static fn( $t ): bool => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
			)
		);
		$found  = 0;
		foreach ( $tokens as $i => $token ) {
			if ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && str_contains( $token[1], 'Required' ) ) {
				++$found;
				$call = array_map( static fn( $t ): string => is_array( $t ) ? $t[1] : $t, array_slice( $tokens, max( 0, $i - 4 ), 4 ) );
				$this->assertSame( array( 'I18n', '::', 'text', '(' ), $call, 'The literal ' . $token[1] . ' is passed to I18n::text().' );
			}
		}
		$this->assertGreaterThan( 0, $found, 'The renderer names the word Required.' );
	}

	/**
	 * An inherited value is shown as inherited, in the product's words, tied to its control (brief
	 * MR-03, fifth rule. Issue 3, answer 3).
	 */
	public function test_an_inherited_value_is_shown_in_words_tied_to_its_control(): void {
		$inherited = array();
		foreach ( array_keys( SchemaTest::every_type() ) as $field ) {
			$inherited[ $field ] = self::words( $field, 'Inherited from the network' );
		}
		$form = Form::draw( self::every_type(), array( 'inherited' => $inherited ) );
		foreach ( $inherited as $field => $words ) {
			$this->assertContains( $words, $form->descriptions_of( $this->described( $form, $field ) ), $field );
		}
		$plain = Form::draw( self::every_type() );
		$this->assertStringNotContainsString( 'Inherited', $plain->html );
	}

	/**
	 * A field that can inherit has a box, labelled with the product's words, sent under
	 * name[_inherit][field], and ticked only while the value is inherited (issue 3, answer 3).
	 */
	public function test_a_field_that_can_inherit_has_a_labelled_box_ticked_while_inherited(): void {
		$schema = SchemaTest::flat(
			array(
				'color' => array( 'label' => 'Color' ),
				'size'  => array( 'label' => 'Size' ),
				'other' => array( 'label' => 'Other' ),
			)
		);
		$form   = Form::draw(
			$schema,
			array(
				'name'        => 'example',
				'inherited'   => array( 'color' => 'Inherited from the network' ),
				'inheritable' => array(
					'color' => 'Use the network default for color',
					'size'  => 'Use the network default for size',
				),
			)
		);
		$boxes  = $form->all( '//input[starts-with(@name, "example[_inherit]")]' );
		$this->assertSame( array( 'example[_inherit][color]', 'example[_inherit][size]' ), array_map( static fn( DOMElement $b ): string => $b->getAttribute( 'name' ), $boxes ), 'Only a field that can inherit has a box.' );
		foreach ( $boxes as $box ) {
			$this->assertSame( 'checkbox', $box->getAttribute( 'type' ) );
		}
		$this->assertStringContainsString( 'Use the network default for color', $form->name_of( $boxes[0] ) );
		$this->assertStringContainsString( 'Use the network default for size', $form->name_of( $boxes[1] ) );
		$this->assertTrue( $boxes[0]->hasAttribute( 'checked' ), 'Inherited now: ticked.' );
		$this->assertFalse( $boxes[1]->hasAttribute( 'checked' ), 'Can inherit, not inherited now: not ticked.' );
	}

	/**
	 * Choice pills are radios, one choice, and each pill holds a check mark that assistive
	 * technology does not read. The chosen one is checked (brief MR-03, sixth rule. Issue 3, answer 5).
	 * That the mark shows only on the chosen pill, in the lead color, needs MR-04's styles and a
	 * browser (MR-08).
	 */
	public function test_every_pill_holds_a_hidden_check_mark_and_one_is_chosen(): void {
		$schema = SchemaTest::flat(
			array(
				'network' => array(
					'type'    => 'pills',
					'label'   => 'Network',
					'options' => array(
						'fb' => 'Facebook',
						'ig' => 'Instagram',
						'tt' => 'TikTok',
					),
				),
			)
		);
		$form   = Form::draw( $schema, array( 'values' => array( 'network' => 'ig' ) ) );
		$pills  = $form->controls( 'network' );
		$this->assertCount( 3, $pills );
		$checked = array();
		foreach ( $pills as $pill ) {
			$this->assertSame( 'radio', $pill->getAttribute( 'type' ) );
			$labels = $form->labels_of( $pill );
			$this->assertCount( 1, $labels, 'Each pill has one label.' );
			$marks = $form->all( './/*[local-name()="svg"]', $labels[0] );
			$this->assertCount( 1, $marks, 'Each pill holds one check mark.' );
			$this->assertSame( 'true', $marks[0]->getAttribute( 'aria-hidden' ), 'The mark is hidden from assistive technology.' );
			$this->assertNotSame( '', Form::text( $labels[0] ), 'The pill names its choice in words.' );
			if ( $pill->hasAttribute( 'checked' ) ) {
				$checked[] = $pill->getAttribute( 'value' );
			}
		}
		$this->assertSame( array( 'ig' ), $checked, 'The chosen pill, and only it, is checked.' );
	}

	/**
	 * The value given is the one shown, for each type, and a missing value shows the default.
	 */
	public function test_each_control_shows_its_value_or_its_default(): void {
		$schema = SchemaTest::flat(
			array(
				'f_toggle'      => array(
					'type'  => 'toggle',
					'label' => 'T',
				),
				'f_checkbox'    => array(
					'type'    => 'checkbox',
					'label'   => 'C',
					'default' => true,
				),
				'f_text'        => array(
					'label'   => 'X',
					'default' => 'Default text',
				),
				'f_textarea'    => array(
					'type'  => 'textarea',
					'label' => 'A',
				),
				'f_number'      => array(
					'type'  => 'number',
					'label' => 'N',
					'min'   => 1,
					'max'   => 9,
					'step'  => 0.5,
				),
				'f_select'      => array(
					'type'    => 'select',
					'label'   => 'S',
					'options' => array(
						'a' => 'A',
						'b' => 'B',
					),
				),
				'f_multiselect' => array(
					'type'    => 'multiselect',
					'label'   => 'M',
					'options' => array(
						'a' => 'A',
						'b' => 'B',
						'c' => 'C',
					),
				),
				'f_radio'       => array(
					'type'    => 'radio',
					'label'   => 'R',
					'options' => array(
						'a' => 'A',
						'b' => 'B',
					),
				),
			)
		);
		$form   = Form::draw(
			$schema,
			array(
				'values' => array(
					'f_toggle'      => true,
					'f_textarea'    => "Line one\nLine two",
					'f_number'      => 2.5,
					'f_select'      => 'b',
					'f_multiselect' => array( 'a', 'c' ),
					'f_radio'       => 'b',
				),
			)
		);
		$this->assertTrue( $form->control( 'f_toggle' )->hasAttribute( 'checked' ) );
		$this->assertTrue( $form->control( 'f_checkbox' )->hasAttribute( 'checked' ), 'A missing value shows the default.' );
		$this->assertSame( 'Default text', $form->control( 'f_text' )->getAttribute( 'value' ), 'A missing value shows the default.' );
		$this->assertSame( "Line one\nLine two", $form->control( 'f_textarea' )->textContent );
		$number = $form->control( 'f_number' );
		$this->assertSame( '2.5', $number->getAttribute( 'value' ) );
		$this->assertSame( array( '1', '9', '0.5' ), array( $number->getAttribute( 'min' ), $number->getAttribute( 'max' ), $number->getAttribute( 'step' ) ) );
		$selected = $form->all( './/option[@selected]', $form->control( 'f_select' ) );
		$this->assertSame( array( 'b' ), array_map( static fn( DOMElement $o ): string => $o->getAttribute( 'value' ), $selected ) );
		$ticked = static fn( array $boxes ): array => array_values( array_map( static fn( DOMElement $b ): string => $b->getAttribute( 'value' ), array_filter( $boxes, static fn( DOMElement $b ): bool => $b->hasAttribute( 'checked' ) ) ) );
		$this->assertSame( array( 'a', 'c' ), $ticked( $form->controls( 'f_multiselect' ) ) );
		$this->assertSame( array( 'b' ), $ticked( $form->controls( 'f_radio' ) ) );

		$off = Form::draw( $schema, array( 'values' => array( 'f_checkbox' => false ) ) );
		$this->assertFalse( $off->control( 'f_checkbox' )->hasAttribute( 'checked' ), 'A value of false is not the default.' );
		$this->assertFalse( $off->control( 'f_toggle' )->hasAttribute( 'checked' ) );
	}

	/**
	 * Stored values for a toggle or a checkbox, each with whether PHP counts it as true: the seven
	 * the brief names, and others at the edge of that line, such as the string '0', which PHP counts
	 * as false, and 'on', which reads back as off but PHP counts as true (issue 25, "To test", 1).
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function stored_box_values(): array {
		$values = array(
			'true'               => true,
			'the integer 1'      => 1,
			"the string '1'"     => '1',
			'false'              => false,
			'the integer 0'      => 0,
			'an empty string'    => '',
			'null'               => null,
			"the string '0'"     => '0',
			'the float 0.0'      => 0.0,
			'the float -0.0'     => -0.0,
			"the string '0.0'"   => '0.0',
			'a space'            => ' ',
			"the string 'on'"    => 'on',
			"the string 'off'"   => 'off',
			"the string 'false'" => 'false',
			'the integer 2'      => 2,
			'the integer -1'     => -1,
			'the float 1.0'      => 1.0,
			'the float 0.5'      => 0.5,
			'an empty list'      => array(),
			'a list holding 0'   => array( 0 ),
			'an object'          => new \stdClass(),
		);
		$cases  = array();
		foreach ( $values as $name => $value ) {
			$cases[ $name ] = array( $value, (bool) $value );
		}
		return $cases;
	}

	/**
	 * A toggle or a checkbox is drawn on for any stored value PHP counts as true, and off for any
	 * other: a stored 1 or '1' from older data is drawn on, so the next save does not flip it. This
	 * holds with a default of either kind, since a stored value is not a missing one, and when the
	 * field is locked (issue 25, "Settled" and "To test", 1. Decision 25).
	 *
	 * @dataProvider stored_box_values
	 *
	 * @param mixed $value The stored value.
	 * @param bool  $on    Whether it is drawn on.
	 */
	public function test_a_toggle_or_checkbox_is_drawn_on_for_any_stored_value_php_counts_as_true( $value, bool $on ): void {
		foreach ( array( 'toggle', 'checkbox' ) as $type ) {
			foreach ( array( array(), array( 'default' => true ), array( 'default' => false ) ) as $default ) {
				$schema = SchemaTest::flat(
					array(
						'box'   => array(
							'type'  => $type,
							'label' => 'Box',
						) + $default,
						'other' => array(
							'type'  => $type,
							'label' => 'Other',
						),
					)
				);
				foreach ( array( array(), array( 'locked' => array( 'box' => 'Set in code.' ) ) ) as $locked ) {
					$what = $type . ( array() === $default ? '' : ', default ' . ( $default['default'] ? 'true' : 'false' ) ) . ( array() === $locked ? '' : ', locked' );
					$form = Form::draw( $schema, array( 'values' => array( 'box' => $value ) ) + $locked );
					$box  = $form->control( 'box' );
					$this->assertSame( $on, $box->hasAttribute( 'checked' ), "$what: drawn " . ( $on ? 'on' : 'off' ) . '.' );
					$this->assertSame( '1', $box->getAttribute( 'value' ), "$what: sent as 1 when on." );
					$this->assertFalse( $form->control( 'other' )->hasAttribute( 'checked' ), "$what: the box beside it is off." );
				}
			}
		}
	}

	/**
	 * Strings a product gives, each in its own place, one per place.
	 *
	 * @param string $mark     What makes a place's string its own: plain words, or markup.
	 * @param bool   $required Whether every field is required, so that the word "Required" is drawn.
	 * @param bool   $locked   Whether every field is locked. The words of the box to inherit and the
	 *                         inherited words are still given and are not among those drawn, and the
	 *                         select's value is none of its choices, so it is drawn too (issue 22).
	 * @return array{0: Schema, 1: array<string, mixed>, 2: array<string, string>}
	 */
	private static function every_string( string $mark, bool $required = false, bool $locked = false ): array {
		$s       = static fn( string $where ): string => sprintf( $mark, $where );
		$options = array(
			$s( 'key-a' ) => $s( 'option-a' ),
			$s( 'key-b' ) => $s( 'option-b' ),
		);
		$fields  = array();
		foreach ( SchemaTest::every_type() as $name => $args ) {
			$fields[ $name ] = array_merge(
				$args,
				array(
					'label'       => $s( 'label-' . $name ),
					'description' => $s( 'description-' . $name ),
					'required'    => $required,
				),
				isset( $args['options'] ) ? array( 'options' => $options ) : array()
			);
		}
		$fields['f_text']['placeholder']     = $s( 'placeholder' );
		$fields['f_textarea']['placeholder'] = $s( 'placeholder-textarea' );
		$schema                              = new Schema(
			array(
				'tabs' => array(
					'main' => array(
						'label'    => $s( 'tab' ),
						'sections' => array(
							'one' => array(
								'label'       => $s( 'section-label' ),
								'description' => $s( 'section-description' ),
								'fields'      => $fields,
							),
						),
					),
				),
			)
		);
		$args                                = array(
			'name'        => 'example',
			'values'      => array(
				'f_text'        => $s( 'value-text' ),
				'f_textarea'    => $s( 'value-textarea' ),
				'f_number'      => $s( 'value-number' ),
				'f_select'      => $s( 'key-b' ),
				'f_multiselect' => array( $s( 'key-b' ) ),
				'f_radio'       => $s( 'key-b' ),
				'f_pills'       => $s( 'key-b' ),
			),
			'errors'      => array(),
			'inherited'   => array(),
			'inheritable' => array(),
		);
		foreach ( array_keys( $fields ) as $name ) {
			$args['errors'][ $name ]      = $s( 'error-' . $name );
			$args['inherited'][ $name ]   = $s( 'inherited-' . $name );
			$args['inheritable'][ $name ] = $s( 'inheritable-' . $name );
		}
		$texts = array();
		if ( $locked ) {
			$args['values']['f_select'] = $s( 'value-select' );
			$texts['value-select']      = $s( 'value-select' );
			foreach ( array_keys( $fields ) as $name ) {
				$args['locked'][ $name ] = $s( 'locked-' . $name );
			}
		}
		foreach ( array_keys( $fields ) as $name ) {
			foreach ( array( 'label-', 'description-', 'error-', ...( $locked ? array( 'locked-' ) : array( 'inherited-', 'inheritable-' ) ) ) as $what ) {
				$texts[ $what . $name ] = $s( $what . $name );
			}
		}
		foreach ( array( 'option-a', 'option-b', 'section-label', 'section-description', 'value-textarea' ) as $what ) {
			$texts[ $what ] = $s( $what );
		}
		return array( $schema, $args, $texts );
	}

	/**
	 * Everything the renderer prints is escaped (brief MR-03, seventh rule. AGENTS.md rule 11).
	 *
	 * The same screen is drawn twice: with plain words, and with markup and quotes in every string a
	 * product can give. Escaped, the two parse to the same elements with the same attributes, in the
	 * same order, and every string reads back exactly as given, neither run as markup nor escaped
	 * twice. This reads over every element printed, so it fails on an unescaped string in a place no
	 * test names. It is drawn with every field required and with none, so that the word "Required"
	 * is read too (second review of PR 23, follow-up 1), and with every field locked and with none
	 * (issue 22). A locked field draws no placeholder, so there the string is nowhere (issue 22,
	 * "Settled after the review", 1).
	 */
	public function test_everything_the_renderer_prints_is_escaped(): void {
		foreach ( array( array( false, false ), array( true, false ), array( true, true ) ) as [ $required, $locked ] ) {
			$hostile                       = '%s <b class="x">"quoted"</b> \'single\' & <script>alert(1)</script> " onmouseover="alert(2)';
			[ $schema, $args, $texts ]     = self::every_string( $hostile, $required, $locked );
			[ $plain_schema, $plain_args ] = self::every_string( '%s plain', $required, $locked );

			$form  = Form::draw( $schema, $args );
			$plain = Form::draw( $plain_schema, $plain_args );

			$shape = static fn( Form $f ): array => array_map(
				static function ( DOMElement $e ): string {
					$names = array();
					foreach ( $e->attributes ?? array() as $attribute ) {
						$names[] = $attribute->nodeName;
					}
					sort( $names );
					return $e->tagName . '[' . implode( ' ', $names ) . ']';
				},
				$f->elements()
			);
			$this->assertSame( $shape( $plain ), $shape( $form ), 'Markup in a string changes no element and no attribute.' );
			$this->assertStringNotContainsString( '<script>', $form->html );
			$this->assertStringNotContainsString( '<b class', $form->html );

			$body = Form::text( $form->document->getElementsByTagName( 'body' )->item( 0 ) ?? $form->document );
			foreach ( $texts as $where => $text ) {
				$this->assertStringContainsString( Form::text( new \DOMText( $text ) ), $body, $where . ' reads back as given, escaped once.' );
			}

			$values = array();
			foreach ( $form->elements() as $element ) {
				foreach ( $element->attributes ?? array() as $attribute ) {
					$values[] = $attribute->nodeValue;
				}
			}
			foreach ( array( 'key-a', 'key-b', 'value-text', $locked ? 'value-select' : 'placeholder' ) as $where ) {
				$this->assertContains( sprintf( $hostile, $where ), $values, $where . ' is an attribute, escaped once.' );
			}
			if ( $locked ) {
				$this->assertStringNotContainsString( 'placeholder', $form->html, 'A locked field draws no placeholder.' );
			}
		}
	}

	/**
	 * Nothing the renderer prints runs script: no script, style or event attribute, whatever it is
	 * given (AGENTS.md rule 9). Read over every element and attribute printed, in every state the
	 * class test draws: "Required" included (second review of PR 23, follow-up 1).
	 */
	public function test_nothing_printed_runs_script(): void {
		$seen = 0;
		foreach ( self::every_state() as $case => $form ) {
			foreach ( $form->elements() as $element ) {
				++$seen;
				$this->assertNotContains( $element->tagName, array( 'script', 'style', 'iframe', 'object', 'embed', 'link' ), $case . ': no ' . $element->tagName . ' element.' );
				foreach ( $element->attributes ?? array() as $attribute ) {
					$this->assertDoesNotMatchRegularExpression( '/^(on|style$|href$|src$|formaction$)/i', $attribute->nodeName, $case . ': no ' . $attribute->nodeName . ' attribute.' );
				}
			}
		}
		$this->assertGreaterThan( 0, $seen );
	}

	/**
	 * The same screen in every state a row can be in: every string given and every field required,
	 * every string and none required, every string and every field locked, no state, required alone,
	 * and inherited with its box ticked.
	 *
	 * @return array<string, Form>
	 */
	private static function every_state(): array {
		[ $schema, $args ]                   = self::every_string( '%s plain' );
		[ $required_schema, $required_args ] = self::every_string( '%s plain', true );
		[ $locked_schema, $locked_args ]     = self::every_string( '%s plain', true, true );
		$required                            = SchemaTest::flat( array_map( static fn( array $f ): array => $f + array( 'required' => true ), SchemaTest::every_type() ) );
		return array(
			'every state, required'     => Form::draw( $required_schema, $required_args ),
			'every state, not required' => Form::draw( $schema, $args ),
			'every state, locked'       => Form::draw( $locked_schema, $locked_args ),
			'no state'                  => Form::draw( self::every_type() ),
			'required'                  => Form::draw( $required ),
			'inherited, ticked'         => Form::draw(
				self::every_type(),
				array(
					'inherited'   => array( 'f_text' => 'From the network' ),
					'inheritable' => array( 'f_text' => 'Use the network default' ),
				)
			),
		);
	}

	/**
	 * The form sends its fields under the name given, moodring by default, and refuses a name that
	 * would break out of the field's name (PR 23, "Drawing").
	 */
	public function test_fields_are_sent_under_the_form_name(): void {
		$schema = SchemaTest::flat( array( 'site' => array( 'label' => 'Site' ) ) );
		$this->assertSame( 'moodring[site]', Form::draw( $schema )->control( 'site' )->getAttribute( 'name' ) );
		$this->assertSame( 'my-form_2[site]', Form::draw( $schema, array( 'name' => 'my-form_2' ) )->control( 'site' )->getAttribute( 'name' ) );
		foreach ( array( '', 'a b', 'a[b]', 'a"b', "ok\n" ) as $bad ) {
			try {
				ob_start();
				( new NativeRenderer() )->render( $schema, array( 'name' => $bad ) );
				$this->fail( var_export( $bad, true ) . ' is refused.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			} catch ( InvalidArgumentException $e ) {
				$this->assertSame( '', (string) ob_get_contents(), 'Nothing is printed before the refusal.' );
			} finally {
				ob_end_clean();
			}
		}
	}

	/**
	 * The form says which tab it drew, in one hidden field: the tab's id, the first tab for an empty
	 * or unknown one, and empty for a schema without tabs. Only that tab's fields are drawn (issue 3,
	 * "Settled after the build").
	 */
	public function test_the_form_names_the_tab_it_drew(): void {
		$schema = SchemaTest::tabbed();
		foreach ( array(
			'social'  => 'social',
			'general' => 'general',
			''        => 'general',
			'nope'    => 'general',
		) as $asked => $drawn ) {
			$form   = Form::draw(
				$schema,
				array(
					'name' => 'example',
					'tab'  => $asked,
				)
			);
			$hidden = $form->all( '//input[@name="example[_tab]"]' );
			$this->assertCount( 1, $hidden, 'One hidden tab field.' );
			$this->assertSame( 'hidden', $hidden[0]->getAttribute( 'type' ) );
			$this->assertSame( $drawn, $hidden[0]->getAttribute( 'value' ), 'Asked for ' . var_export( $asked, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			foreach ( array( 'general', 'social' ) as $tab ) {
				foreach ( array_keys( $schema->fields( $tab ) ) as $field ) {
					$drawn_here = count( $form->all( '//*[starts-with(@name, "example[' . $field . ']")]' ) );
					if ( $tab === $drawn ) {
						$this->assertGreaterThan( 0, $drawn_here, $field . ' is drawn on its own tab.' );
					} else {
						$this->assertSame( 0, $drawn_here, $field . ' is not drawn on another tab.' );
					}
				}
			}
		}

		$flat   = Form::draw( SchemaTest::flat( SchemaTest::every_type() ), array( 'tab' => 'anything' ) );
		$hidden = $flat->all( '//input[@name="moodring[_tab]"]' );
		$this->assertCount( 1, $hidden );
		$this->assertTrue( $hidden[0]->hasAttribute( 'value' ) );
		$this->assertSame( '', $hidden[0]->getAttribute( 'value' ) );
	}

	/**
	 * Backplane's words on every row, one row of each type, each field required so that its label
	 * holds the word.
	 *
	 * @return array{0: Schema, 1: array<string, string>}
	 */
	private static function same_words_on_every_row(): array {
		$labels = array();
		$fields = array();
		foreach ( SchemaTest::every_type() as $name => $args ) {
			$labels[ $name ] = (string) $args['label'];
			$fields[ $name ] = array_merge(
				$args,
				array(
					'label'    => $labels[ $name ],
					'required' => true,
				)
			);
		}
		return array( SchemaTest::flat( $fields ), $labels );
	}

	/**
	 * The inherit box's accessible name is its own words followed by the field's label, without
	 * "Required", so two boxes with the same words are told apart. On screen its label shows its own
	 * words alone, and clicking them still ticks it (review of PR 23, finding 1. Issue 3, "Settled
	 * after the first review").
	 */
	public function test_two_inherit_boxes_with_the_same_words_are_named_by_their_fields(): void {
		[ $schema, $labels ] = self::same_words_on_every_row();
		$words               = 'Use the network default';
		$form                = Form::draw(
			$schema,
			array(
				'name'        => 'example',
				'inheritable' => array_fill_keys( array_keys( $labels ), $words ),
			)
		);
		$names               = array();
		foreach ( $labels as $field => $label ) {
			$boxes = $form->all( '//input[@name=' . Form::literal( 'example[_inherit][' . $field . ']' ) . ']' );
			$this->assertCount( 1, $boxes, $field . ' has one inherit box.' );
			$box = $boxes[0];
			$this->assertSame( $words . ' ' . $label, $form->accessible_name( $box ), $field . "'s box is named by its words and the field's label, without Required." );
			$this->assertSame( $words, $form->name_of( $box ), $field . "'s box shows its own words alone, in a label tied to it." );
			$names[] = $form->accessible_name( $box );
		}
		$this->assertSame( array_unique( $names ), $names, 'No two boxes share a name.' );
		$this->assertStringContainsString( 'Required', $form->html, 'The fields are required, so the word is there to be left out.' );
	}

	/**
	 * Every element drawn carries Mood Ring's own classes only: moodring- names in block, element and
	 * modifier, and is- and has- states. None of wp-admin's, such as button or regular-text. Read
	 * over every class of every element, in every state a row can be in (issue 3, "Settled before
	 * building: classes". Spec, Markup and CSS rules).
	 */
	public function test_every_element_carries_mood_rings_own_classes_only(): void {
		$own  = '/^(moodring(-[a-z0-9]+)*(__[a-z0-9]+(-[a-z0-9]+)*)?(--[a-z0-9]+(-[a-z0-9]+)*)?|(is|has)-[a-z0-9]+(-[a-z0-9]+)*)$/D';
		$seen = 0;
		foreach ( self::every_state() as $case => $form ) {
			foreach ( $form->elements() as $element ) {
				if ( ! $element->hasAttribute( 'class' ) ) {
					continue;
				}
				$classes = preg_split( '/[ \t\n\f\r]+/', trim( $element->getAttribute( 'class' ) ) );
				foreach ( false === $classes ? array() : $classes as $class ) {
					++$seen;
					$this->assertMatchesRegularExpression( $own, $class, $case . ': <' . $element->tagName . '> carries ' . $class . '.' );
				}
			}
		}
		$this->assertGreaterThan( 0, $seen, 'The markup carries classes, so the test reads some.' );
	}

	/**
	 * A field with a description, inherited words and an error ties all three to its control, and
	 * nothing else (brief MR-03, third rule. Review of PR 23, finding 3).
	 */
	public function test_a_description_inherited_words_and_an_error_are_all_tied_to_one_control(): void {
		$fields = array();
		$args   = array(
			'errors'    => array(),
			'inherited' => array(),
		);
		foreach ( SchemaTest::every_type() as $name => $field ) {
			$fields[ $name ]            = $field + array( 'description' => self::words( $name, 'Description' ) );
			$args['errors'][ $name ]    = self::words( $name, 'Error' );
			$args['inherited'][ $name ] = self::words( $name, 'Inherited from the network' );
		}
		$form = Form::draw( SchemaTest::flat( $fields ), $args );
		foreach ( array_keys( $fields ) as $field ) {
			$this->assertEqualsCanonicalizing(
				array( self::words( $field, 'Description' ), self::words( $field, 'Inherited from the network' ), self::words( $field, 'Error' ) ),
				$form->descriptions_of( $this->described( $form, $field ) ),
				$field . ': the description, the inherited words and the error, each once.'
			);
		}
	}

	/**
	 * A number stored as null draws an empty box, not its default, so the box shows empty again and
	 * the next save keeps it empty. A number not stored at all draws its default (issue 3, answer 6.
	 * Review of PR 23, finding 4).
	 */
	public function test_a_number_stored_as_null_draws_empty_and_not_its_default(): void {
		$schema = SchemaTest::flat(
			array(
				'count' => array(
					'type'    => 'number',
					'label'   => 'Count',
					'default' => 5,
				),
			)
		);
		$this->assertSame( '5', Form::draw( $schema )->control( 'count' )->getAttribute( 'value' ), 'Not stored: the default.' );

		$form = Form::draw( $schema, array( 'values' => array( 'count' => null ) ) );
		$this->assertSame( '', $form->control( 'count' )->getAttribute( 'value' ), 'Stored as null: empty.' );
		$read = ( new NativeRenderer() )->read( $schema, $form->submit() );
		$this->assertNull( $read['values']['count'], 'Saved again as drawn, it stays empty.' );

		$zero = Form::draw( $schema, array( 'values' => array( 'count' => 0 ) ) );
		$this->assertSame( '0', $zero->control( 'count' )->getAttribute( 'value' ), 'Stored as 0: 0, which is not empty.' );
	}

	/**
	 * Cases for a number's attributes: the field's keys, and the min, max and step printed, with
	 * null for one that is not printed.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array{0: ?string, 1: ?string, 2: string}}>
	 */
	public static function number_attributes(): array {
		return array(
			'no limits, no step'        => array( array(), array( null, null, 'any' ) ),
			'limits, no step'           => array(
				array(
					'min' => 1,
					'max' => 10,
				),
				array( '1', '10', 'any' ),
			),
			'float limits, no step'     => array(
				array(
					'min' => 0.5,
					'max' => 2.5,
				),
				array( '0.5', '2.5', 'any' ),
			),
			'a step of 0.5'             => array( array( 'step' => 0.5 ), array( null, null, '0.5' ) ),
			'a step of 0.1'             => array( array( 'step' => 0.1 ), array( null, null, '0.1' ) ),
			'a step of 1'               => array( array( 'step' => 1 ), array( null, null, '1' ) ),
			'a min of 0'                => array( array( 'min' => 0 ), array( '0', null, 'any' ) ),
			'a max of 0'                => array(
				array(
					'min' => -5,
					'max' => 0,
				),
				array( '-5', '0', 'any' ),
			),
			'a max alone'               => array( array( 'max' => 9 ), array( null, '9', 'any' ) ),
			'min equal to max, stepped' => array(
				array(
					'min'  => 3,
					'max'  => 3,
					'step' => 2,
				),
				array( '3', '3', '2' ),
			),
		);
	}

	/**
	 * A number carries min and max when the schema gives them, 0 included, and always a step: the
	 * schema's, or any (issue 3, "Settled after the first review": number fields).
	 *
	 * @dataProvider number_attributes
	 *
	 * @param array<string, mixed>                     $keys The field's limits and step.
	 * @param array{0: ?string, 1: ?string, 2: string} $want The min, max and step printed.
	 */
	public function test_a_number_carries_its_limits_and_always_a_step( array $keys, array $want ): void {
		$schema  = SchemaTest::flat(
			array(
				'n' => array(
					'type'  => 'number',
					'label' => 'N',
				) + $keys,
			)
		);
		$control = Form::draw( $schema )->control( 'n' );
		$got     = array();
		foreach ( array( 'min', 'max', 'step' ) as $attribute ) {
			$got[] = $control->hasAttribute( $attribute ) ? $control->getAttribute( $attribute ) : null;
		}
		$this->assertSame( $want, $got );
	}

	/**
	 * Pairs of different form names, each with a schema drawn under both: two plain names, two that
	 * differ only in case (a submission's keys do), and two where one name and a field name run
	 * together into the other name and a field name.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function two_names(): array {
		return array(
			'one and two'              => array( 'one', 'two', 'every type' ),
			'differ only in case'      => array( 'example', 'Example', 'every type' ),
			'a name runs into a field' => array( 'site', 'site-network', 'network and label' ),
		);
	}

	/**
	 * Two forms on one screen, with the same schema and different names, share no id, and every id
	 * a form refers to is in that form: each label's for, aria-describedby and aria-labelledby
	 * (review of PR 23, follow-up 3).
	 *
	 * @dataProvider two_names
	 *
	 * @param string $first  One form's name.
	 * @param string $second The other's.
	 * @param string $fields Which schema.
	 */
	public function test_two_forms_on_one_screen_share_no_id( string $first, string $second, string $fields ): void {
		if ( 'every type' === $fields ) {
			[ $schema, $args ]               = self::every_string( '%s plain' );
			[ $locked_schema, $locked_args ] = self::every_string( '%s plain', true, true );
			$this->assert_one_screen( $locked_schema, $locked_args, array( $first, $second ) );
		} else {
			$schema = SchemaTest::flat(
				array(
					'network' => array(
						'label'       => 'Network',
						'description' => 'Where it comes from.',
					),
					'label'   => array( 'label' => 'Label' ),
				)
			);
			$args   = array(
				'errors'      => array( 'label' => 'Enter a label.' ),
				'inheritable' => array(
					'network' => 'Use the network default',
					'label'   => 'Use the network default',
				),
			);
		}
		$this->assert_one_screen( $schema, $args, array( $first, $second ) );
	}

	/**
	 * Draws each form name with the same schema on one screen, and fails when two elements share an
	 * id, or when a form's for, aria-describedby or aria-labelledby names an id that is not in that
	 * form once. Reads every id on the screen, of every element, so it fails on an id no test names.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $args   The render() arguments, without the name.
	 * @param array<int, string>   $names  The forms' names.
	 */
	private function assert_one_screen( Schema $schema, array $args, array $names ): void {
		$this->assert_forms_share_no_id( array_map( static fn( string $name ): array => array( $name, $schema, $args ), $names ) );
	}

	/**
	 * Draws each form on one screen, each with its own schema and arguments, and fails as
	 * assert_one_screen() does.
	 *
	 * @param array<int, array{0: string, 1: Schema, 2: array<string, mixed>}> $forms Each form's name, schema and render() arguments without the name.
	 * @param string                                                           $what  What the screen is, for a failure.
	 */
	private function assert_forms_share_no_id( array $forms, string $what = '' ): void {
		$html  = array();
		$names = array();
		foreach ( $forms as [ $name, $schema, $args ] ) {
			$names[] = $name;
			$html[]  = '<div data-form="' . $name . '">' . Form::draw( $schema, array( 'name' => $name ) + $args )->html . '</div>';
		}
		$screen   = new Form( implode( '', $html ), $names[0] );
		$ids      = array_map( static fn( DOMElement $e ): string => $e->getAttribute( 'id' ), $screen->all( '//*[@id]' ) );
		$repeated = array_keys( array_filter( array_count_values( $ids ), static fn( int $n ): bool => $n > 1 ) );
		$this->assertSame( array(), $repeated, $what . 'No two elements on the screen share an id.' );
		$this->assertGreaterThan( count( $names ), count( $ids ), 'The forms print ids, so the test reads some.' );

		$refs = 0;
		foreach ( $names as $name ) {
			$own     = $screen->all( '//div[@data-form=' . Form::literal( $name ) . ']' )[0];
			$own_ids = array_count_values( array_map( static fn( DOMElement $e ): string => $e->getAttribute( 'id' ), $screen->all( './/*[@id]', $own ) ) );
			foreach ( $screen->all( './/*[@for or @aria-describedby or @aria-labelledby]', $own ) as $element ) {
				$named = preg_split( '/[ \t\n\f\r]+/', $element->getAttribute( 'for' ) . ' ' . $element->getAttribute( 'aria-describedby' ) . ' ' . $element->getAttribute( 'aria-labelledby' ) );
				foreach ( array_filter( false === $named ? array() : $named, static fn( string $id ): bool => '' !== $id ) as $id ) {
					++$refs;
					$this->assertSame( 1, $own_ids[ $id ] ?? 0, $what . 'Form ' . $name . ' refers to ' . $id . ', which is in that form once.' );
				}
			}
		}
		$this->assertGreaterThan( 0, $refs );
	}

	/**
	 * What could join a form's name to a field's in an id: nothing, each character a form name and a
	 * field name can both hold (a letter, a digit, _), the hyphen a form name and a row's suffix
	 * hold, and two of them, a hyphen after another character included.
	 *
	 * @return list<string>
	 */
	private static function joins(): array {
		return array_merge( array( '' ), str_split( 'abcdefghijklmnopqrstuvwxyz0123456789_-' ), array( '__', '--', '_-', '-_', 'x-', '0-', 'x_', '_0' ) );
	}

	/**
	 * No form's name and field run together into the id of another form's row, whatever joins
	 * them: for each join, a form site with a field a{join}b beside a form site{join}a with a field
	 * b; site with a field a beside site{join}a with fields named after the parts of a row, so a
	 * row's suffix can meet a field; and, for a join with a hyphen inside it, site with a field a and
	 * what comes before the hyphen, whose row's suffix brings the hyphen. All of them on one screen, each with every part of a row drawn (issue 3, "Settled after the second
	 * round of tests": ids. Second review of PR 23, finding 1).
	 */
	public function test_no_join_lets_a_form_name_and_a_field_run_into_another_forms_id(): void {
		$parts  = array( 'label', 'description', 'inherited', 'locked', 'error', 'inherit', 'inherit_label', 'section' );
		$fields = array();
		$names  = array( 'site' );
		foreach ( array_merge( array( 'a', 'b' ), $parts ) as $field ) {
			$fields[ $field ] = $field;
		}
		foreach ( self::joins() as $join ) {
			$names[] = 'site' . $join . 'a';
			if ( 1 === preg_match( '/^[a-z][a-z0-9_]*$/D', 'a' . $join . 'b' ) ) {
				$fields[ 'a' . $join . 'b' ] = 'a' . $join . 'b';
			}
			$before = strstr( $join, '-', true );
			if ( false !== $before && '' !== $before ) {
				$fields[ 'a' . $before ] = 'a' . $before;
			}
		}
		$names = array_values( array_unique( $names ) );
		$this->assertContains( 'a_b', $fields );
		$this->assertContains( 'ab', $fields );
		$this->assertContains( 'a_', $fields );
		$this->assertContains( 'site-a', $names );

		$schema = array();
		$args   = array(
			'errors'      => array(),
			'inherited'   => array(),
			'inheritable' => array(),
		);
		$i      = 0;
		foreach ( $fields as $field ) {
			$type = array( 'text', 'radio', 'number', 'checkbox' )[ $i % 4 ];
			++$i;
			$schema[ $field ]              = array(
				'type'        => $type,
				'label'       => 'Label of ' . $field,
				'description' => 'Description of ' . $field,
				'required'    => true,
			) + ( 'radio' === $type ? array(
				'options' => array(
					'x' => 'X',
					'y' => 'Y',
				),
			) : array() );
			$args['errors'][ $field ]      = 'Error of ' . $field;
			$args['inherited'][ $field ]   = 'Inherited ' . $field;
			$args['inheritable'][ $field ] = 'Use the default for ' . $field;
		}
		$this->assert_one_screen( SchemaTest::flat( $schema ), $args, $names );
		$this->assert_one_screen( SchemaTest::flat( $schema ), $args + array( 'locked' => $args['errors'] ), $names );
	}

	/**
	 * No word a form prints in an id can be taken by a field, and no join a form puts between its
	 * name and a field's lets two forms run together, whatever the scheme of the ids. The test reads
	 * the ids as drawn and assumes no separator, order or prefix (issue 25, "To test", 2):
	 *
	 * - Every word an id holds, a letter and then letters, digits or _, is given to a field of its
	 *   own, and the form drawn again repeats no id. So a new id named by a word, such as one on
	 *   the hidden tab field, meets a field of its name.
	 * - Each join between the form's name and a field's name in an id, in either order, is read. Where
	 *   a field's name can hold the join, two forms whose name and field would run together into
	 *   the same id are drawn on one screen, and share none: for a name before a field, a form
	 *   example with a field a{join}b beside a form example{join}a with a field b. A join no field
	 *   name can hold, such as . or :, cannot run together this way.
	 *
	 * Each is drawn with every part of a row, and again with every field locked (issue 3, "Settled
	 * after the second round of tests": ids. Third review of PR 23, follow-up 3).
	 */
	public function test_no_word_or_join_in_a_forms_ids_can_be_taken_by_a_field_or_another_form(): void {
		$build      = static function ( array $words ): array {
			$fields = array();
			$args   = array(
				'errors'      => array(),
				'inherited'   => array(),
				'inheritable' => array(),
			);
			foreach ( SchemaTest::every_type() + array_fill_keys( $words, array() ) as $name => $field ) {
				$fields[ $name ]              = array(
					'label'       => 'Label of ' . $name,
					'description' => 'Description of ' . $name,
					'required'    => true,
				) + $field;
				$args['errors'][ $name ]      = 'Error of ' . $name;
				$args['inherited'][ $name ]   = 'Inherited ' . $name;
				$args['inheritable'][ $name ] = 'Use the default for ' . $name;
			}
			$schema = new Schema(
				array(
					'tabs' => array(
						'main' => array(
							'label'    => 'Main',
							'sections' => array(
								'one' => array(
									'label'       => 'One',
									'description' => 'About one',
									'fields'      => $fields,
								),
							),
						),
					),
				)
			);
			return array( $schema, $args );
		};
		$field_name = static fn( string $name ): bool => 1 === preg_match( '/^[a-z][a-z0-9_]*$/D', $name );

		[ $schema, $args ] = $build( array() );
		$ids               = array();
		foreach ( array( array(), array( 'locked' => $args['errors'] ) ) as $locked ) {
			foreach ( Form::draw( $schema, array( 'name' => 'example' ) + $args + $locked )->all( '//*[@id]' ) as $element ) {
				$ids[] = $element->getAttribute( 'id' );
			}
		}
		$this->assertGreaterThan( count( SchemaTest::every_type() ), count( $ids ), 'The form prints ids, so the test reads some.' );

		$words = array();
		$joins = array(
			'after'  => array(),
			'before' => array(),
		);
		foreach ( $ids as $id ) {
			preg_match_all( '/[a-z][a-z0-9_]*/', $id, $found );
			foreach ( $found[0] as $word ) {
				$words[ $word ] = $word;
			}
			foreach ( array_keys( SchemaTest::every_type() ) as $field ) {
				// A field's name ends where no letter or digit follows, so f_text is not read in f_textarea.
				$whole = preg_quote( $field, '/' ) . '(?![a-z0-9])';
				preg_match_all( '/example(.*?)' . $whole . '/', $id, $after );
				preg_match_all( '/' . $whole . '(.*?)example/', $id, $before );
				foreach ( $after[1] as $join ) {
					$joins['after'][ $join ] = $join;
				}
				foreach ( $before[1] as $join ) {
					$joins['before'][ $join ] = $join;
				}
			}
		}

		$taken             = array_values( array_diff( $words, array_keys( SchemaTest::every_type() ) ) );
		[ $schema, $args ] = $build( array_filter( $taken, $field_name ) );
		$this->assert_one_screen( $schema, $args, array( 'example' ) );
		$this->assert_one_screen( $schema, $args + array( 'locked' => $args['errors'] ), array( 'example' ) );

		foreach ( $joins as $order => $read ) {
			foreach ( $read as $join ) {
				if ( 1 !== preg_match( '/^[a-z0-9_]*$/D', $join ) ) {
					continue;
				}
				if ( 'after' === $order ) {
					$names  = array( 'example', 'example' . $join . 'a' );
					$fields = array( 'a' . $join . 'b', 'b' );
				} else {
					$names  = array( 'example', 'a' . $join . 'example' );
					$fields = array( 'b' . $join . 'a', 'b' );
				}
				$this->assertSame( $fields, array_filter( $fields, $field_name ), "The fields for the join '$join' are field names." );
				[ $schema, $args ] = $build( $fields );
				$this->assert_one_screen( $schema, $args, $names );
				$this->assert_one_screen( $schema, $args + array( 'locked' => $args['errors'] ), $names );
			}
		}
	}

	/**
	 * A schema of one tab and one section whose fields each have every part of a row: a label, a
	 * description, the word Required, an error, inherited words and a box to inherit. Locked, each
	 * field also has its locked words, and the lock takes the rest away as it does.
	 *
	 * @param array<string, array<string, mixed>> $fields The fields, by name.
	 * @param bool                                $locked Whether every field is locked.
	 * @return array{0: Schema, 1: array<string, mixed>}
	 */
	private static function with_every_part( array $fields, bool $locked ): array {
		$args = array(
			'errors'      => array(),
			'inherited'   => array(),
			'inheritable' => array(),
		);
		$full = array();
		foreach ( $fields as $name => $field ) {
			$full[ $name ]                = array(
				'label'       => 'Label of ' . $name,
				'description' => 'Description of ' . $name,
				'required'    => true,
			) + $field;
			$args['errors'][ $name ]      = 'Error of ' . $name;
			$args['inherited'][ $name ]   = 'Inherited ' . $name;
			$args['inheritable'][ $name ] = 'Use the default for ' . $name;
		}
		if ( $locked ) {
			$args['locked'] = $args['errors'];
		}
		$schema = new Schema(
			array(
				'tabs' => array(
					'main' => array(
						'label'    => 'Main',
						'sections' => array(
							'one' => array(
								'label'       => 'One',
								'description' => 'About one',
								'fields'      => $full,
							),
						),
					),
				),
			)
		);
		return array( $schema, $args );
	}

	/**
	 * An id as a template: what is known, and where the form's name (N) and a field's name (F)
	 * stand. Every place a name stands is read, in any order, so no join, order or suffix is
	 * assumed. Null when the id holds neither name, or the names of two fields.
	 *
	 * @param string $id     The id, as drawn.
	 * @param string $form   The form's name.
	 * @param array  $fields The fields' names.
	 * @phpstan-param list<string> $fields
	 * @return array{0: list<array{0: string, 1: string}>, 1: string|null}|null The template's parts, each [kind, known text], where kind is k, N or F; and the field whose name it holds.
	 */
	private static function id_template( string $id, string $form, array $fields ): ?array {
		usort( $fields, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
		$names = array_merge( array( $form ), $fields );
		$found = preg_split( '/(' . implode( '|', array_map( static fn( string $n ): string => preg_quote( $n, '/' ), $names ) ) . ')/', $id, -1, PREG_SPLIT_DELIM_CAPTURE );
		$parts = array();
		$field = null;
		foreach ( false === $found ? array() : $found as $i => $piece ) {
			if ( 0 === $i % 2 ) {
				if ( '' !== $piece ) {
					$parts[] = array( 'k', $piece );
				}
			} elseif ( $piece === $form ) {
				$parts[] = array( 'N', '' );
			} else {
				if ( null !== $field && $field !== $piece ) {
					return null;
				}
				$field   = $piece;
				$parts[] = array( 'F', '' );
			}
		}
		if ( ! in_array( array( 'N', '' ), $parts, true ) && null === $field ) {
			return null;
		}
		return array( $parts, $field );
	}

	/**
	 * The names under which one form's id and another's are the same string, whatever the scheme.
	 * The first form is named $form and its field f1, so its id is $left with those names in place.
	 * The second form's name n2 differs from $form, its field is f2, and its id is $right. A form's
	 * name holds letters, digits, hyphens and underscores, and a field's starts with a lowercase
	 * letter and goes on in lowercase letters, digits and underscores (render()'s `name`, and the
	 * schema's field names). Each length of f1 and of n2 up to the length of both templates' known
	 * text is tried. Where a place is free on both sides, the letter a stands, which each name may
	 * hold.
	 *
	 * @param list<array{0: string, 1: string}> $left  The first form's id, as id_template() reads it.
	 * @param list<array{0: string, 1: string}> $right The second form's id.
	 * @param string                            $form  The first form's name.
	 * @return list<array{f1: string, n2: string, f2: string}> Each set of names that solves it.
	 */
	private static function meeting_names( array $left, array $right, string $form ): array {
		$known = static function ( array $parts, string $n ): int {
			$length = 0;
			foreach ( $parts as [ $kind, $text ] ) {
				$length += 'k' === $kind ? strlen( $text ) : ( 'N' === $kind ? strlen( $n ) : 0 );
			}
			return $length;
		};
		$count = static fn( array $parts, string $kind ): int => count( array_filter( $parts, static fn( array $p ): bool => $p[0] === $kind ) );
		// Each place in an id: a known character, or the i-th character of a name still to be found.
		$cells = static function ( array $parts, array $lengths, ?string $n ): array {
			$out = array();
			foreach ( $parts as [ $kind, $text ] ) {
				if ( 'k' === $kind || ( 'N' === $kind && null !== $n ) ) {
					// Below PHP 8.2, str_split() gives one empty string for an empty one, which is no character.
					foreach ( array_filter( str_split( 'k' === $kind ? $text : (string) $n ), static fn( string $c ): bool => '' !== $c ) as $c ) {
						$out[] = array( null, $c );
					}
					continue;
				}
				for ( $i = 0; $i < $lengths[ $kind ]; $i++ ) {
					$out[] = array( $kind . ':' . $i, null );
				}
			}
			return $out;
		};

		$c1f   = $count( $left, 'F' );
		$c2n   = $count( $right, 'N' );
		$c2f   = $count( $right, 'F' );
		$k1    = $known( $left, $form );
		$k2    = $known( $right, '' );
		$bound = $k1 + $k2 + 1;
		$found = array();
		if ( 0 === $c2n ) {
			return array();
		}
		foreach ( $c1f > 0 ? range( 1, $bound ) : array( 0 ) as $lf1 ) {
			$total = $k1 + $c1f * $lf1;
			for ( $ln2 = 1; $ln2 <= $bound; $ln2++ ) {
				$rest = $total - $k2 - $c2n * $ln2;
				if ( 0 === $c2f ? 0 !== $rest : ( $rest < $c2f || 0 !== $rest % $c2f ) ) {
					continue;
				}
				$lf2 = 0 === $c2f ? 0 : intdiv( $rest, $c2f );
				$a   = $cells( $left, array( 'F' => $lf1 ), $form );
				$b   = $cells(
					$right,
					array(
						'N' => $ln2,
						'F' => $lf2,
					),
					null
				);
				// Name the first form's field f1, and the second's n2 and f2.
				$a = array_map( static fn( array $c ): array => null === $c[0] ? $c : array( 'f1' . substr( $c[0], 1 ), null ), $a );
				$b = array_map( static fn( array $c ): array => null === $c[0] ? $c : array( ( 'N' === $c[0][0] ? 'n2' : 'f2' ) . substr( $c[0], 1 ), null ), $b );

				$joined = array();
				$value  = array();
				$ok     = true;
				foreach ( $a as $p => [ $va, $ca ] ) {
					[ $vb, $cb ] = $b[ $p ];
					if ( null === $va && null === $vb ) {
						$ok = $ca === $cb;
					} elseif ( null === $va || null === $vb ) {
						$r           = self::root_of( $joined, null === $va ? (string) $vb : $va );
						$c           = null === $va ? (string) $ca : (string) $cb;
						$ok          = ! isset( $value[ $r ] ) || $value[ $r ] === $c;
						$value[ $r ] = $c;
					} else {
						$ra = self::root_of( $joined, $va );
						$rb = self::root_of( $joined, $vb );
						if ( $ra !== $rb ) {
							$ok            = ! isset( $value[ $ra ], $value[ $rb ] ) || $value[ $ra ] === $value[ $rb ];
							$value[ $rb ]  = $value[ $rb ] ?? $value[ $ra ] ?? null;
							$joined[ $ra ] = $rb;
						}
					}
					if ( ! $ok ) {
						break;
					}
				}
				if ( ! $ok ) {
					continue;
				}
				$names = array(
					'f1' => array_fill( 0, $lf1, '' ),
					'n2' => array_fill( 0, $ln2, '' ),
					'f2' => array_fill( 0, $lf2, '' ),
				);
				foreach ( $names as $var => $chars ) {
					foreach ( array_keys( $chars ) as $i ) {
						$c       = $value[ self::root_of( $joined, $var . ':' . $i ) ] ?? 'a';
						$allowed = 'n2' === $var ? '/^[A-Za-z0-9_-]$/' : ( 0 === $i ? '/^[a-z]$/' : '/^[a-z0-9_]$/' );
						if ( 1 !== preg_match( $allowed, $c ) ) {
							continue 3;
						}
						$names[ $var ][ $i ] = $c;
					}
				}
				$solution = array_map( static fn( array $chars ): string => implode( '', $chars ), $names );
				if ( $solution['n2'] !== $form ) {
					$found[ implode( ' ', $solution ) ] = $solution;
				}
			}
		}
		return array_values( $found );
	}

	/**
	 * The place that stands for a set of places that must hold one character, in meeting_names().
	 *
	 * @param array<string, string> $joined Each place joined to another, and the one it is joined to.
	 * @param string                $x      The place.
	 */
	private static function root_of( array $joined, string $x ): string {
		while ( isset( $joined[ $x ] ) && $joined[ $x ] !== $x ) {
			$x = $joined[ $x ];
		}
		return $x;
	}

	/**
	 * Fills a template's places with names.
	 *
	 * @param list<array{0: string, 1: string}> $parts The template.
	 * @param string                            $n     The form's name.
	 * @param string                            $f     The field's name.
	 */
	private static function fill( array $parts, string $n, string $f ): string {
		return implode( '', array_map( static fn( array $p ): string => 'k' === $p[0] ? $p[1] : ( 'N' === $p[0] ? $n : $f ), $parts ) );
	}

	/**
	 * The solver the next test leans on finds two forms whose ids meet, in schemes where they can,
	 * and finds none in schemes where they cannot: so that test cannot pass by finding nothing. Each
	 * scheme is written as a form's id and its label's, `moodring-{name}{join}{field}` and the same
	 * with -label, or the field first. The solutions it gives are checked by filling them in.
	 */
	public function test_the_id_solver_finds_forms_that_meet_and_none_where_none_can(): void {
		$scheme = static function ( string $join, bool $field_first ): array {
			$base = $field_first ? array( array( 'k', 'moodring-' ), array( 'F', '' ), array( 'k', $join ), array( 'N', '' ) ) : array( array( 'k', 'moodring-' ), array( 'N', '' ), array( 'k', $join ), array( 'F', '' ) );
			return array( $base, array_merge( $base, array( array( 'k', '-label' ) ) ) );
		};
		$meets  = static function ( array $ids ): array {
			$all = array();
			foreach ( $ids as $left ) {
				foreach ( $ids as $right ) {
					foreach ( self::meeting_names( $left, $right, 'example' ) as $s ) {
						$all[] = array( $left, $right, $s );
					}
				}
			}
			return $all;
		};
		foreach ( array( array( 'xy-', false ), array( '-l', false ), array( '-x-', false ), array( '_', false ), array( '', false ), array( '.', true ), array( '_', true ) ) as [ $join, $field_first ] ) {
			$found = $meets( $scheme( $join, $field_first ) );
			$this->assertNotSame( array(), $found, "Two forms meet under the join '$join'" . ( $field_first ? ', field first.' : '.' ) );
			foreach ( $found as [ $left, $right, $s ] ) {
				$this->assertSame( self::fill( $left, 'example', $s['f1'] ), self::fill( $right, $s['n2'], $s['f2'] ) );
				$this->assertNotSame( 'example', $s['n2'] );
				$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]+$/D', $s['n2'] );
				foreach ( array(
					'f1' => $left,
					'f2' => $right,
				) as $f => $parts ) {
					if ( in_array( array( 'F', '' ), $parts, true ) ) {
						$this->assertMatchesRegularExpression( '/^[a-z][a-z0-9_]*$/D', $s[ $f ] );
					}
				}
			}
		}
		$found = $meets( $scheme( 'xy-', false ) );
		$this->assertContains( 'moodring-examplexy-axy-label', array_map( static fn( array $x ): string => self::fill( $x[0], 'example', $x[2]['f1'] ), $found ), 'The review\'s first pair: example with a field axy, which meets examplexy-a with a field label.' );
		foreach ( array( array( '.', false ), array( ':', false ), array( '.field.', false ) ) as [ $join, $field_first ] ) {
			$this->assertSame( array(), $meets( $scheme( $join, $field_first ) ), "No two forms meet under the join '$join'." );
		}
	}

	/**
	 * No two forms on one screen share an id, whatever names they take, whatever the scheme of the
	 * ids. The form example is drawn with a field of each type and every part of a row, open and
	 * locked. Each id it prints is read as a template, with its form's name and its field's name as
	 * places to fill, and no join, order or suffix assumed. For each pair of templates, every name
	 * for another form and for the two fields under which the two ids would be one string is found,
	 * and the two forms are drawn on one screen with those fields, each open or locked as its id
	 * was drawn. They share no id (spec, Classes and ids; decision 25. Review of #47, follow-up 1:
	 * a join with a hyphen in it, such as xy- or -l, where what follows the hyphen starts a row's
	 * suffix).
	 */
	public function test_no_names_a_form_and_its_fields_may_take_give_two_forms_one_id(): void {
		$types     = SchemaTest::every_type();
		$templates = array();
		foreach ( array( false, true ) as $locked ) {
			[ $schema, $args ] = self::with_every_part( $types, $locked );
			foreach ( Form::draw( $schema, array( 'name' => 'example' ) + $args )->all( '//*[@id]' ) as $element ) {
				$read = self::id_template( $element->getAttribute( 'id' ), 'example', array_keys( $types ) );
				if ( null !== $read ) {
					$templates[ implode( "\0", array_map( static fn( array $p ): string => $p[0] . $p[1], $read[0] ) ) ] ??= array( $read[0], $read[1], $locked );
				}
			}
		}
		$with_field = array_filter( $templates, static fn( array $t ): bool => null !== $t[1] );
		$this->assertGreaterThanOrEqual( count( $types ), count( $with_field ), 'Each field\'s ids are read as templates.' );

		foreach ( $templates as [ $left, $left_field, $left_locked ] ) {
			foreach ( $templates as [ $right, $right_field, $right_locked ] ) {
				foreach ( self::meeting_names( $left, $right, 'example' ) as $s ) {
					$forms = array();
					foreach ( array( array( 'example', $s['f1'], $left_field, $left_locked ), array( $s['n2'], $s['f2'], $right_field, $right_locked ) ) as [ $name, $field, $like, $locked ] ) {
						[ $schema, $args ] = self::with_every_part( null === $like ? $types : array( $field => $types[ $like ] ), $locked );
						$forms[]           = array( $name, $schema, $args );
					}
					$this->assert_forms_share_no_id( $forms, 'Form example with ' . $s['f1'] . ' beside form ' . $s['n2'] . ' with ' . $s['f2'] . ', which could meet at ' . self::fill( $left, 'example', $s['f1'] ) . '. ' );
				}
			}
		}
	}

	/**
	 * In one form, no two parts of the form share an id: fields named section, and section with each
	 * join and a section's id after it, beside sections named after the parts of a row and after
	 * those fields; fields named as the sections are; and a group a with fields named a, a join and a
	 * part of its row, a choice's number included (issue 3, "Settled after the second round of tests": ids. Second
	 * review of PR 23, finding 1).
	 */
	public function test_a_sections_id_and_a_fields_share_no_id(): void {
		$ids    = array( 'label', 'description', 'inherited', 'locked', 'error', 'inherit', 'inherit-label', 'a', 'section', 'section-label', 'b' );
		$parts  = array( 'label', 'description', 'inherited', 'locked', 'error', 'inherit', 'inherit_label', '0', '1' );
		$fields = array(
			'section' => 'section',
			'a'       => 'a',
		);
		$valid  = static fn( string $name ): bool => 1 === preg_match( '/^[a-z][a-z0-9_]*$/D', $name );
		foreach ( $ids as $id ) {
			if ( $valid( $id ) ) {
				$fields[ $id ] = $id;
			}
		}
		foreach ( self::joins() as $join ) {
			foreach ( $ids as $id ) {
				if ( $valid( 'section' . $join . $id ) ) {
					$fields[ 'section' . $join . $id ] = 'section' . $join . $id;
				}
			}
			foreach ( $parts as $part ) {
				if ( $valid( 'a' . $join . $part ) ) {
					$fields[ 'a' . $join . $part ] = 'a' . $join . $part;
				}
			}
		}
		$this->assertContains( 'section_label', $fields );
		$this->assertContains( 'sectionlabel', $fields );
		$this->assertContains( 'label', $fields );
		$this->assertContains( 'a_0', $fields );

		$sections = array();
		$args     = array(
			'errors'      => array(),
			'inherited'   => array(),
			'inheritable' => array(),
		);
		$chunks   = array_chunk( array_values( $fields ), max( 1, (int) ceil( count( $fields ) / count( $ids ) ) ) );
		foreach ( $ids as $n => $id ) {
			$sections[ $id ] = array(
				'label'       => 'Section ' . $id,
				'description' => 'About ' . $id,
				'fields'      => array(),
			);
			foreach ( $chunks[ $n ] ?? array() as $field ) {
				$sections[ $id ]['fields'][ $field ] = array(
					'label'       => 'Label of ' . $field,
					'description' => 'Description of ' . $field,
					'required'    => true,
				) + ( 'a' === $field ? array(
					'type'    => 'radio',
					'options' => array(
						'x' => 'X',
						'y' => 'Y',
					),
				) : array() );
				$args['errors'][ $field ]            = 'Error of ' . $field;
				$args['inherited'][ $field ]         = 'Inherited ' . $field;
				$args['inheritable'][ $field ]       = 'Use the default for ' . $field;
			}
		}
		$this->assertArrayHasKey( 'section', $sections['label']['fields'], 'The field named section is in the section named label, as in the review.' );
		$this->assert_one_screen( new Schema( array( 'sections' => $sections ) ), $args, array( 'example', 'example-section', 'example_section' ) );
		$this->assert_one_screen( new Schema( array( 'sections' => $sections ) ), $args + array( 'locked' => $args['errors'] ), array( 'example', 'example-section', 'example_section' ) );
	}

	/**
	 * Blank words, as PageTest gives them.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function blanks(): array {
		return PageTest::blanks();
	}

	/**
	 * A schema section whose label or description is empty once trimmed is drawn as one that
	 * has none: a blank label draws no band, no heading and no aria-labelledby, and a blank
	 * description no paragraph, each alone and both together, so the renderer draws what
	 * Page::section() draws (issue 5, "Settled after the second review", 3. The second review of
	 * #30, finding 2).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_a_schema_sections_blank_label_or_description_is_not_drawn( string $blank ): void {
		$draw  = static function ( array $section ): Form {
			return Form::draw( new Schema( array( 'sections' => array( 'main' => $section + array( 'fields' => array( 'name' => array( 'label' => 'Name' ) ) ) ) ) ) );
		};
		$cases = array(
			'a blank label, with a description'     => array(
				array(
					'label'       => $blank,
					'description' => 'About main',
				),
				array( 'description' => 'About main' ),
			),
			'a blank description, with a label'     => array(
				array(
					'label'       => 'Main',
					'description' => $blank,
				),
				array( 'label' => 'Main' ),
			),
			'a blank label and a blank description' => array(
				array(
					'label'       => $blank,
					'description' => $blank,
				),
				array(),
			),
		);
		foreach ( $cases as $case => [ $given, $without ] ) {
			$drawn = $draw( $given );
			$this->assertSame( $draw( $without )->html, $drawn->html, "A section with $case is drawn as one without them." );
			if ( $blank === $given['label'] ) {
				$this->assertSame( array(), $drawn->all( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6 | //header | //section[@aria-labelledby] | //section[@aria-label]' ), "$case: no band, no heading and no name." );
			}
			$words = array_map( static fn ( DOMElement $p ): string => trim( Form::text( $p ) ), $drawn->all( '//section//p' ) );
			$this->assertNotContains( '', $words, "$case: no empty paragraph." );
		}
		$this->assertCount(
			1,
			$draw(
				array(
					'label'       => " Main\t",
					'description' => ' About main ',
				)
			)->all( '//h2[normalize-space(.)="Main"]' ),
			'A label with spaces around it is still a heading.'
		);
		$this->assertCount( 1, $draw( array( 'description' => ' About main ' ) )->all( '//section//p[normalize-space(.)="About main"]' ), 'A description with spaces around it is still drawn.' );
	}

	// Issues 27 and 34, built in pull request 35.

	/**
	 * The elements drawn that should hold words and hold none: a paragraph, a label, a legend or a
	 * heading with nothing in it to read.
	 *
	 * @param Form $form The form.
	 * @return list<string>
	 */
	private static function wordless( Form $form ): array {
		$out = array();
		foreach ( $form->all( '//p | //label | //legend | //h1 | //h2 | //h3 | //*[contains(@class, "__description") or contains(@class, "__error") or contains(@class, "__inherited") or contains(@class, "__text")]' ) as $element ) {
			if ( '' === Form::text( $element ) ) {
				$out[] = $element->tagName . '.' . $element->getAttribute( 'class' );
			}
		}
		return $out;
	}

	/**
	 * A field's description of only spaces is drawn as no description: no paragraph, and no
	 * aria-describedby. A placeholder of only spaces is not printed. For every field type, each
	 * alone and both together. Beside inherited words and an error, the control is described by
	 * those two alone (issue 27, "To test", 9, and "Carried from the reviews of #30", 8. Issue 32.
	 * Decision 33).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_a_fields_blank_description_or_placeholder_is_not_drawn( string $blank ): void {
		$without = Form::draw( self::every_type() );
		$this->assertStringNotContainsString( 'aria-describedby', $without->html );
		$this->assertStringNotContainsString( 'placeholder', $without->html );
		foreach ( array(
			'a blank description' => array( 'description' => $blank ),
			'a blank placeholder' => array( 'placeholder' => $blank ),
			'both blank'          => array(
				'description' => $blank,
				'placeholder' => $blank,
			),
		) as $case => $extra ) {
			$form = Form::draw( self::every_type( $extra ) );
			$this->assertSame( $without->html, $form->html, "$case is drawn as none." );
			$this->assertSame( array(), self::wordless( $form ), "$case: no empty element." );
		}

		$args = array();
		foreach ( array_keys( SchemaTest::every_type() ) as $field ) {
			$args['errors'][ $field ]    = self::words( $field, 'Error' );
			$args['inherited'][ $field ] = self::words( $field, 'Inherited from the network' );
		}
		$form = Form::draw( self::every_type( array( 'description' => $blank ) ), $args );
		foreach ( array_keys( SchemaTest::every_type() ) as $field ) {
			$this->assertEqualsCanonicalizing( array( $args['errors'][ $field ], $args['inherited'][ $field ] ), $form->descriptions_of( $this->described( $form, $field ) ), "$field is described by its error and its inherited words alone." );
		}

		$kept = Form::draw(
			self::every_type(
				array(
					'description' => $blank . '0' . $blank,
					'placeholder' => '0',
				)
			)
		);
		foreach ( array_keys( SchemaTest::every_type() ) as $field ) {
			$this->assertSame( array( '0' ), $kept->descriptions_of( $this->described( $kept, $field ) ), "$field: a description with spaces around it is drawn, and 0 is one." );
		}
		$this->assertSame( '0', $kept->control( 'f_text' )->getAttribute( 'placeholder' ), 'A placeholder of 0 is printed.' );
	}

	/**
	 * An entry of only spaces in errors, inherited or inheritable counts as none, as an empty one
	 * does: what is drawn is what is drawn without it. So a field with a blank error is not marked as
	 * wrong, one with blank inherited words is not shown as inherited and its box to inherit is not
	 * ticked, and one with a blank inheritable label has no box. For every field type, and one
	 * field's blank words change nothing for the others (issue 34, "Settled", 2).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_a_blank_error_inherited_or_inheritable_entry_is_drawn_as_none( string $blank ): void {
		$fields = array_keys( SchemaTest::every_type() );
		$blanks = array_fill_keys( $fields, $blank );
		$errors = array_fill_keys( $fields, 'Fix this' );
		$from   = array_fill_keys( $fields, 'Inherited from the network' );
		$boxes  = array_fill_keys( $fields, 'Use the network default' );
		foreach ( array(
			'a blank error'                     => array( array( 'errors' => $blanks ), array() ),
			'blank inherited words'             => array( array( 'inherited' => $blanks ), array() ),
			'a blank inheritable label'         => array( array( 'inheritable' => $blanks ), array() ),
			'all three blank'                   => array(
				array(
					'errors'      => $blanks,
					'inherited'   => $blanks,
					'inheritable' => $blanks,
				),
				array(),
			),
			'blank inherited words, with a box' => array(
				array(
					'inherited'   => $blanks,
					'inheritable' => $boxes,
				),
				array( 'inheritable' => $boxes ),
			),
			'a blank inheritable label, with inherited words' => array(
				array(
					'inherited'   => $from,
					'inheritable' => $blanks,
				),
				array( 'inherited' => $from ),
			),
			'a blank error, with the others'    => array(
				array(
					'errors'      => $blanks,
					'inherited'   => $from,
					'inheritable' => $boxes,
				),
				array(
					'inherited'   => $from,
					'inheritable' => $boxes,
				),
			),
			'one blank error among others'      => array(
				array( 'errors' => array( 'f_text' => $blank ) + $errors ),
				array( 'errors' => array_diff_key( $errors, array( 'f_text' => true ) ) ),
			),
		) as $case => [ $given, $without ] ) {
			$form = Form::draw( self::every_type(), $given );
			$this->assertSame( Form::draw( self::every_type(), $without )->html, $form->html, "$case is drawn as none." );
			$this->assertSame( array(), self::wordless( $form ), "$case: no empty element." );
		}

		// What none is, said apart from what is drawn without one.
		$form = Form::draw(
			self::every_type(),
			array(
				'errors'      => $blanks,
				'inherited'   => $blanks,
				'inheritable' => $boxes,
			)
		);
		$this->assertStringNotContainsString( 'aria-invalid', $form->html, 'No control is marked as wrong.' );
		$this->assertStringNotContainsString( 'aria-describedby', $form->html, 'Nothing describes a control.' );
		$this->assertSame( array(), $form->all( '//*[contains(@class, "has-error") or contains(@class, "is-inherited")]' ), 'No field is shown as wrong or as inherited.' );
		$inherit = $form->all( '//input[contains(@name, "[_inherit]")]' );
		$this->assertCount( count( $fields ), $inherit );
		foreach ( $inherit as $box ) {
			$this->assertFalse( $box->hasAttribute( 'checked' ), $box->getAttribute( 'name' ) . ' is not ticked.' );
		}

		// Spaces around words take nothing away, and 0 is a word.
		$kept = Form::draw(
			self::every_type(),
			array(
				'errors'      => array_fill_keys( $fields, $blank . '0' . $blank ),
				'inherited'   => array_fill_keys( $fields, '0' ),
				'inheritable' => array_fill_keys( $fields, '0' ),
			)
		);
		foreach ( $fields as $field ) {
			$this->assertSame( array( '0', '0' ), $kept->descriptions_of( $this->described( $kept, $field ) ), $field );
			$this->assertSame( 'true', $kept->controls( $field )[0]->getAttribute( 'aria-invalid' ), $field );
		}
		$this->assertCount( count( $fields ), $kept->all( '//input[contains(@name, "[_inherit]")][@checked]' ) );
	}

	/**
	 * The choices a field draws, in order: each one's value, and the words a person reads for it.
	 *
	 * @param Form   $form The form.
	 * @param string $type The field's type.
	 * @return list<array{0: string, 1: string}>
	 */
	private static function choices( Form $form, string $type ): array {
		if ( 'select' === $type ) {
			return array_map( static fn ( DOMElement $o ): array => array( $o->getAttribute( 'value' ), Form::text( $o ) ), $form->all( './/option', $form->control( 'pick' ) ) );
		}
		return array_map( static fn ( DOMElement $c ): array => array( $c->getAttribute( 'value' ), $form->name_of( $c ) ), $form->controls( 'pick' ) );
	}

	/**
	 * A form with one field of choices, named pick.
	 *
	 * @param string                  $type    The field's type.
	 * @param array<array-key, mixed> $options Its choices.
	 * @param array<string, mixed>    $args    The render() arguments.
	 */
	private static function of_choices( string $type, array $options, array $args = array() ): Form {
		return Form::draw(
			SchemaTest::flat(
				array(
					'pick' => array(
						'type'    => $type,
						'label'   => 'Pick',
						'options' => $options,
					),
				)
			),
			$args
		);
	}

	/**
	 * A choice whose label is empty or only spaces shows its value as its label, escaped, in a
	 * select, a multiselect, a radio and pills, and is drawn as one whose label is its value. So no
	 * box, radio or pill is drawn with no words (issue 34, "Settled", 3. AGENTS.md rule 11).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The label.
	 */
	public function test_a_choice_with_a_blank_label_shows_its_value( string $blank ): void {
		$hostile = '<b class="x">"q"</b> & \'s\'';
		foreach ( array( 'select', 'multiselect', 'radio', 'pills' ) as $type ) {
			$form = self::of_choices(
				$type,
				array(
					'b'      => 'Banana',
					'a'      => $blank,
					'empty'  => '',
					0        => $blank,
					$hostile => $blank,
				)
			);
			$this->assertSame(
				array( array( 'b', 'Banana' ), array( 'a', 'a' ), array( 'empty', 'empty' ), array( '0', '0' ), array( $hostile, $hostile ) ),
				self::choices( $form, $type ),
				$type
			);
			$this->assertSame( array(), $form->all( '//b' ), "$type: a value shown as a label is escaped." );
			$said = self::of_choices(
				$type,
				array(
					'b'      => 'Banana',
					'a'      => 'a',
					'empty'  => 'empty',
					0        => '0',
					$hostile => $hostile,
				)
			);
			$this->assertSame( $said->html, $form->html, "$type: drawn as a label that says the value." );
		}
	}

	/**
	 * Only a choice with neither words nor a value is left out: one whose value is empty or only
	 * spaces and whose label has words, such as None, is drawn in every field of choices, with its
	 * own value and its words (issue 34, "Settled", 3).
	 */
	public function test_a_choice_with_words_and_no_value_is_drawn(): void {
		foreach ( array( 'select', 'multiselect', 'radio', 'pills' ) as $type ) {
			$form = self::of_choices(
				$type,
				array(
					''  => 'None',
					' ' => '0',
					'a' => 'Apple',
				)
			);
			$this->assertSame( array( array( '', 'None' ), array( ' ', '0' ), array( 'a', 'Apple' ) ), self::choices( $form, $type ), $type );
		}
	}

	/**
	 * A choice with a blank label and a blank value has nothing to show. A select draws it as its
	 * empty row, which still sends its own value and is chosen while it is stored. A radio, pills and
	 * a multiselect leave it out: no control, no label and no check mark of its own, and the choices
	 * beside it are drawn as ever, each with its words and an id of its own (issue 34, "Settled", 3).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The label, and one of the values.
	 */
	public function test_a_choice_with_no_words_and_no_value_is_an_empty_row_or_left_out( string $blank ): void {
		$options = array(
			'a'    => 'Apple',
			''     => $blank,
			' '    => '',
			$blank => $blank,
			'b'    => 'Banana',
		);
		$blanks  = array_values( array_filter( array_map( 'strval', array_keys( $options ) ), static fn ( string $value ): bool => BlankWordsTest::is_blank( $value ) ) );
		$this->assertContains( $blank, $blanks );

		$select = self::choices( self::of_choices( 'select', $options ), 'select' );
		$this->assertSame( array_merge( array( 'Apple' ), array_fill( 0, count( $blanks ), '' ), array( 'Banana' ) ), array_column( $select, 1 ), 'A select draws each as an empty row, in its place.' );
		$this->assertSame( array( 'a', '', ' ' ), array_slice( array_column( $select, 0 ), 0, 3 ), 'Each row sends its own value.' );
		$chosen = self::of_choices( 'select', $options, array( 'values' => array( 'pick' => '' ) ) );
		$this->assertSame( array( '' ), array_map( static fn ( DOMElement $o ): string => $o->getAttribute( 'value' ), $chosen->all( '//option[@selected]' ) ), 'The empty row is chosen while its value is stored.' );

		foreach ( array( 'multiselect', 'radio', 'pills' ) as $type ) {
			foreach ( array( 'a', ...$blanks ) as $stored ) {
				$form = self::of_choices( $type, $options, array( 'values' => array( 'pick' => 'multiselect' === $type ? array( $stored ) : $stored ) ) );
				$what = "$type, with " . (string) json_encode( $stored ) . ' stored';
				$this->assertSame( array( array( 'a', 'Apple' ), array( 'b', 'Banana' ) ), self::choices( $form, $type ), "$what: it is left out." );
				$this->assertSame( array(), self::wordless( $form ), "$what: nothing is drawn with no words." );
				$this->assertCount( 2, $form->all( '//fieldset//input' ), "$what: no other input." );
				$this->assertCount( 2, $form->all( '//fieldset//label' ), "$what: no label without its control." );
				$this->assertCount( 'pills' === $type ? 2 : 0, $form->all( '//*[local-name()="svg"]' ), "$what: no check mark of its own." );
				$this->assertSame( 'a' === $stored ? array( 'a' ) : array(), array_map( static fn ( DOMElement $c ): string => $c->getAttribute( 'value' ), $form->all( '//input[@checked]' ) ), "$what: no other choice is ticked in its place." );
				$ids = array_map( static fn ( DOMElement $e ): string => $e->getAttribute( 'id' ), $form->all( '//*[@id]' ) );
				$this->assertSame( array_unique( $ids ), $ids, "$what: no two elements share an id." );
			}
			$alone = self::of_choices( $type, array( '' => $blank ) );
			$this->assertSame( array(), $alone->controls( 'pick' ), "$type: with no other choice, no control is drawn." );
			$this->assertSame( array(), self::wordless( $alone ), "$type: and nothing with no words." );
		}
	}
}
