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
	 * Strings a product gives, each in its own place, one per place.
	 *
	 * @param string $mark What makes a place's string its own: plain words, or markup.
	 * @return array{0: Schema, 1: array<string, mixed>, 2: array<string, string>}
	 */
	private static function every_string( string $mark ): array {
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
		foreach ( array_keys( $fields ) as $name ) {
			foreach ( array( 'label-', 'description-', 'error-', 'inherited-', 'inheritable-' ) as $what ) {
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
	 * test names.
	 */
	public function test_everything_the_renderer_prints_is_escaped(): void {
		$hostile                       = '%s <b class="x">"quoted"</b> \'single\' & <script>alert(1)</script> " onmouseover="alert(2)';
		[ $schema, $args, $texts ]     = self::every_string( $hostile );
		[ $plain_schema, $plain_args ] = self::every_string( '%s plain' );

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
		foreach ( array( 'key-a', 'key-b', 'value-text', 'placeholder' ) as $where ) {
			$this->assertContains( sprintf( $hostile, $where ), $values, $where . ' is an attribute, escaped once.' );
		}
	}

	/**
	 * Nothing the renderer prints runs script: no script, style or event attribute, whatever it is
	 * given (AGENTS.md rule 9). Read over every element and attribute printed.
	 */
	public function test_nothing_printed_runs_script(): void {
		[ $schema, $args ] = self::every_string( '%s plain' );
		$form              = Form::draw( $schema, $args );
		foreach ( $form->elements() as $element ) {
			$this->assertNotContains( $element->tagName, array( 'script', 'style', 'iframe', 'object', 'embed', 'link' ), 'No ' . $element->tagName . ' element.' );
			foreach ( $element->attributes ?? array() as $attribute ) {
				$this->assertDoesNotMatchRegularExpression( '/^(on|style$|href$|src$|formaction$)/i', $attribute->nodeName, 'No ' . $attribute->nodeName . ' attribute.' );
			}
		}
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
}
