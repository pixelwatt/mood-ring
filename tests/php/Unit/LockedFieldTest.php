<?php
/**
 * Tests that hold a locked field to issue 22 ("Settled", "Answers" and "Settled after the review")
 * and decision 35.
 *
 * What the markup and read() can show is held here. How the words and the disabled control look is
 * held in ComponentsTest, from dist/. That the locked words are escaped, carry Mood Ring's own
 * classes and give no two elements one id is held in NativeRendererTest, beside the other strings.
 * What needs a browser or a screen reader waits for MR-08.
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
use MoodRing\V1\Schema;
use MoodRing\V1\Values;
use PHPUnit\Framework\TestCase;

/**
 * A product can lock a field on a screen by giving the words that say why (decision 35).
 */
final class LockedFieldTest extends TestCase {

	private const GROUPS = array( 'f_multiselect', 'f_radio', 'f_pills' );

	private const WHY = 'Set by the EXAMPLE_TAG_ID constant in wp-config.php.';

	/**
	 * A value for each type that is not its default.
	 */
	private const VALUES = array(
		'f_toggle'      => true,
		'f_text'        => 'GTM-1',
		'f_textarea'    => "One\nTwo",
		'f_number'      => 7,
		'f_select'      => 'b',
		'f_multiselect' => array( 'b' ),
		'f_checkbox'    => true,
		'f_radio'       => 'b',
		'f_pills'       => 'b',
	);

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * The names of the fields, one of each type.
	 *
	 * @return list<string>
	 */
	private static function names(): array {
		return array_keys( SchemaTest::every_type() );
	}

	/**
	 * One field of each type, with keys added to each.
	 *
	 * @param array<string, mixed> $extra The keys.
	 */
	private static function schema( array $extra = array() ): Schema {
		return SchemaTest::flat( array_map( static fn( array $field ): array => array_merge( $field, $extra ), SchemaTest::every_type() ) );
	}

	/**
	 * Words for each field that are its own.
	 *
	 * @param string            $what   What the words are.
	 * @param list<string>|null $fields The fields, or null for all.
	 * @return array<string, string>
	 */
	private static function each( string $what, ?array $fields = null ): array {
		$out = array();
		foreach ( $fields ?? self::names() as $field ) {
			$out[ $field ] = "$what $field";
		}
		return $out;
	}

	/**
	 * The element a field's lines are tied to: its control, or its fieldset.
	 *
	 * @param Form   $form  The form.
	 * @param string $field The field.
	 */
	private function described( Form $form, string $field ): DOMElement {
		if ( ! in_array( $field, self::GROUPS, true ) ) {
			return $form->control( $field );
		}
		$fieldset = $form->fieldset_of( $form->controls( $field )[0] );
		$this->assertNotNull( $fieldset );
		return $fieldset;
	}

	/**
	 * The values of the boxes that are checked.
	 *
	 * @param array $boxes The boxes.
	 * @phpstan-param list<DOMElement> $boxes
	 * @return list<string>
	 */
	private static function checked( array $boxes ): array {
		return array_values( array_map( static fn( DOMElement $b ): string => $b->getAttribute( 'value' ), array_filter( $boxes, static fn( DOMElement $b ): bool => $b->hasAttribute( 'checked' ) ) ) );
	}

	/**
	 * Every element of a form in order: its tag, its attributes and its own text.
	 *
	 * @param Form $form The form.
	 * @return list<array{tag: string, attributes: array<string, string>, text: string}>
	 */
	private static function parts( Form $form ): array {
		$out = array();
		foreach ( $form->elements() as $element ) {
			$attributes = array();
			foreach ( $element->attributes ?? array() as $attribute ) {
				$attributes[ $attribute->nodeName ] = (string) $attribute->nodeValue;
			}
			ksort( $attributes );
			$text = '';
			foreach ( $element->childNodes as $child ) {
				$text .= XML_TEXT_NODE === $child->nodeType ? $child->textContent : '';
			}
			$out[] = array(
				'tag'        => $element->tagName,
				'attributes' => $attributes,
				'text'       => 'textarea' === $element->tagName ? $text : trim( (string) preg_replace( '/\s+/', ' ', $text ) ),
			);
		}
		return $out;
	}

	/**
	 * The parts of a form with what a lock adds taken out: the disabled attribute, the line of locked
	 * words, its id in aria-describedby and the row's state. And how many such lines there were.
	 *
	 * @param Form $form The form.
	 * @return array{0: list<array{tag: string, attributes: array<string, string>, text: string}>, 1: int}
	 */
	private static function without_the_lock( Form $form ): array {
		$parts = array();
		$lines = 0;
		foreach ( self::parts( $form ) as $part ) {
			if ( 'moodring-field__locked' === ( $part['attributes']['class'] ?? '' ) ) {
				++$lines;
				continue;
			}
			unset( $part['attributes']['disabled'] );
			foreach ( array(
				'class'            => '/(?<!\S)is-locked(?!\S)/',
				'aria-describedby' => '/(?<!\S)\S+-locked(?!\S)/',
			) as $name => $added ) {
				if ( 1 === preg_match( $added, $part['attributes'][ $name ] ?? '' ) ) {
					$part['attributes'][ $name ] = trim( (string) preg_replace( '/\s+/', ' ', (string) preg_replace( $added, '', $part['attributes'][ $name ] ) ) );
					if ( '' === $part['attributes'][ $name ] ) {
						unset( $part['attributes'][ $name ] );
					}
				}
			}
			$parts[] = $part;
		}
		return array( $parts, $lines );
	}

	/**
	 * A locked field's control is disabled, in every type, and in a field of choices each choice is.
	 * Nothing else on the form is: each field is locked alone, and then all of them (issue 22,
	 * "Settled", 1, Drawn).
	 */
	public function test_every_control_of_a_locked_field_is_disabled_and_no_other(): void {
		foreach ( array( ...array_map( static fn( string $f ): array => array( $f ), self::names() ), self::names() ) as $locked ) {
			$form = Form::draw( self::schema(), array( 'locked' => self::each( 'Why', $locked ) ) );
			foreach ( self::names() as $field ) {
				$this->assertNotSame( array(), $form->controls( $field ), $field );
				foreach ( $form->controls( $field ) as $control ) {
					$this->assertSame( in_array( $field, $locked, true ), $control->hasAttribute( 'disabled' ), $field . ', with ' . implode( ', ', $locked ) . ' locked.' );
				}
			}
			$controls = array_sum( array_map( static fn( string $f ): int => count( $form->controls( $f ) ), $locked ) );
			$this->assertCount( $controls, $form->all( '//*[@disabled]' ), 'Nothing but the locked controls is disabled.' );
			foreach ( $locked as $field ) {
				$this->assertArrayNotHasKey( $field, $form->submit()['moodring'], "A browser sends nothing for $field." );
			}
		}
	}

	/**
	 * A locked field shows its current value from values, in every type (issue 22, "Settled", 1,
	 * Drawn). One with no value there shows its default, and one that is off or empty there shows
	 * that, and not its default.
	 */
	public function test_a_locked_field_shows_its_value(): void {
		$locked = array( 'locked' => self::each( 'Why' ) );
		$shown  = static function ( Form $form ): array {
			return array(
				'f_toggle'      => $form->control( 'f_toggle' )->hasAttribute( 'checked' ),
				'f_text'        => $form->control( 'f_text' )->getAttribute( 'value' ),
				'f_textarea'    => $form->control( 'f_textarea' )->textContent,
				'f_number'      => $form->control( 'f_number' )->getAttribute( 'value' ),
				'f_select'      => array_map( static fn( DOMElement $o ): string => $o->getAttribute( 'value' ), $form->all( './/option[@selected]', $form->control( 'f_select' ) ) ),
				'f_multiselect' => self::checked( $form->controls( 'f_multiselect' ) ),
				'f_checkbox'    => $form->control( 'f_checkbox' )->hasAttribute( 'checked' ),
				'f_radio'       => self::checked( $form->controls( 'f_radio' ) ),
				'f_pills'       => self::checked( $form->controls( 'f_pills' ) ),
			);
		};
		$want   = array_merge(
			self::VALUES,
			array(
				'f_number' => '7',
				'f_select' => array( 'b' ),
				'f_radio'  => array( 'b' ),
				'f_pills'  => array( 'b' ),
			)
		);
		$this->assertSame( $want, $shown( Form::draw( self::schema(), $locked + array( 'values' => self::VALUES ) ) ), 'From values.' );

		$fields = SchemaTest::every_type();
		foreach ( self::VALUES as $field => $value ) {
			$fields[ $field ]['default'] = $value;
		}
		$schema = SchemaTest::flat( $fields );
		$this->assertSame( $want, $shown( Form::draw( $schema, $locked ) ), 'With no value, the default.' );

		$off = array(
			'f_toggle'      => false,
			'f_text'        => '',
			'f_textarea'    => '',
			'f_number'      => null,
			'f_select'      => 'a',
			'f_multiselect' => array(),
			'f_checkbox'    => false,
			'f_radio'       => '',
			'f_pills'       => '',
		);
		$this->assertSame(
			array_merge(
				$off,
				array(
					'f_number' => '',
					'f_select' => array( 'a' ),
					'f_radio'  => array(),
					'f_pills'  => array(),
				)
			),
			$shown( Form::draw( $schema, $locked + array( 'values' => $off ) ) ),
			'An empty value is not the default.'
		);
	}

	/**
	 * The locked words sit beneath the control, after the description and before the error, and the
	 * control's aria-describedby names the three in that order. With any of the others missing, the
	 * rest keep their order (issue 22, "Settled", 1, Drawn, and "Answers", 4).
	 */
	public function test_the_locked_words_come_after_the_description_and_before_the_error(): void {
		foreach ( array( array( true, true ), array( true, false ), array( false, true ), array( false, false ) ) as [ $described, $wrong ] ) {
			$form = Form::draw(
				self::schema( $described ? array( 'description' => 'About it' ) : array() ),
				array(
					'locked' => self::each( 'Why' ),
					'errors' => $wrong ? self::each( 'Fix' ) : array(),
				)
			);
			foreach ( self::names() as $field ) {
				$want  = array_merge( $described ? array( 'About it' ) : array(), array( "Why $field" ), $wrong ? array( "Fix $field" ) : array() );
				$owner = $this->described( $form, $field );
				$this->assertSame( $want, $form->descriptions_of( $owner ), "$field is described by its lines, in order." );

				$row = $form->all( 'ancestor::*[contains(concat(" ", @class, " "), " moodring-field ")]', $owner );
				$row = array() === $row ? $owner : $row[0];
				$ids = array_filter( explode( ' ', $owner->getAttribute( 'aria-describedby' ) ) );
				$at  = array();
				foreach ( $form->all( 'descendant-or-self::*', $row ) as $place => $element ) {
					if ( in_array( $element, $form->controls( $field ), true ) ) {
						$at['control'] = $place;
					}
					if ( in_array( $element->getAttribute( 'id' ), $ids, true ) ) {
						$at[ Form::text( $element ) ] = $place;
					}
				}
				asort( $at );
				$this->assertSame( array( 'control', ...$want ), array_keys( $at ), "$field: the lines sit in its row, beneath its control, in order." );
				$this->assertSame( 1, substr_count( $form->html, "Why $field<" ), "$field: the words are drawn once." );
			}
		}
	}

	/**
	 * Locking a field changes its row in six ways and no other: its controls are disabled, the
	 * words are one more line, aria-describedby names that line, the row has a state, its placeholder
	 * goes, and so does all that says it is required. So it is drawn as a field that was given no
	 * placeholder and is not required. Its label, description, error, aria-invalid and value stay as
	 * they were, and so does every other field, its placeholder and "Required" included. Read over
	 * every element, attribute and word of the form, for each field locked alone and for all (issue
	 * 22, "Settled", 1, "Answers", 2, and "Settled after the review", 1 and 2).
	 */
	public function test_locking_a_field_changes_nothing_else(): void {
		$args = array(
			'values' => self::VALUES,
			'errors' => self::each( 'Fix' ),
		);
		foreach ( array( true, false ) as $full ) {
			$asks   = array(
				'placeholder' => 'Such as this',
				'required'    => true,
			);
			$extra  = $full ? array( 'description' => 'About it' ) + $asks : array();
			$schema = self::schema( $extra );
			$given  = $full ? $args : array( 'values' => self::VALUES );
			foreach ( array( ...array_map( static fn( string $f ): array => array( $f ), self::names() ), self::names() ) as $locked ) {
				$fields = array();
				foreach ( SchemaTest::every_type() as $name => $field ) {
					$fields[ $name ] = array_merge( $field, in_array( $name, $locked, true ) ? array_diff_key( $extra, $asks ) : $extra );
				}
				$plain             = self::parts( Form::draw( SchemaTest::flat( $fields ), $given ) );
				[ $parts, $lines ] = self::without_the_lock( Form::draw( $schema, $given + array( 'locked' => self::each( 'Why', $locked ) ) ) );
				$this->assertSame( count( $locked ), $lines, 'One line for each locked field.' );
				$this->assertSame( $plain, $parts, 'With ' . implode( ', ', $locked ) . ' locked.' );
			}
		}
	}

	/**
	 * A locked field shows no placeholder, whatever its value: none, an empty one, or one of its own.
	 * With no value or an empty one its control is drawn empty. Nothing in the form says the
	 * placeholder's words for it, in an attribute or in text. A field beside it that is not locked
	 * keeps its own (issue 22, "Settled after the review", 1).
	 */
	public function test_a_locked_field_shows_no_placeholder(): void {
		$fields = SchemaTest::every_type();
		foreach ( array_keys( $fields ) as $name ) {
			$fields[ $name ]['placeholder'] = "Such as $name.";
		}
		$schema = SchemaTest::flat( $fields );
		$typed  = array( 'f_text', 'f_textarea', 'f_number' );
		$shown  = static fn( DOMElement $c ): string => 'textarea' === $c->tagName ? $c->textContent : $c->getAttribute( 'value' );
		foreach ( array(
			'no value'  => array(),
			'empty'     => array(
				'f_text'     => '',
				'f_textarea' => '',
				'f_number'   => null,
			),
			'its value' => self::VALUES,
		) as $case => $values ) {
			foreach ( array( array(), ...array_map( static fn( string $f ): array => array( $f ), self::names() ), self::names() ) as $locked ) {
				$form = Form::draw(
					$schema,
					array(
						'values' => $values,
						'locked' => self::each( 'Why', $locked ),
					)
				);
				$what = "$case, with " . implode( ', ', $locked ) . ' locked';
				$want = array();
				foreach ( $typed as $field ) {
					if ( ! in_array( $field, $locked, true ) ) {
						$want[ "moodring[$field]" ] = "Such as $field.";
					}
					$this->assertSame( 'its value' === $case ? (string) self::VALUES[ $field ] : '', $shown( $form->control( $field ) ), "$what: $field shows its value, or is empty." );
				}
				$found = array();
				foreach ( $form->all( '//*[@placeholder]' ) as $element ) {
					$found[ $element->getAttribute( 'name' ) ] = $element->getAttribute( 'placeholder' );
				}
				$this->assertSame( $want, $found, "$what: only a field that is not locked has a placeholder." );
				foreach ( $locked as $field ) {
					$this->assertStringNotContainsString( "Such as $field.", $form->html, "$what: its words are nowhere." );
				}
			}
		}
	}

	/**
	 * A locked field does not say "Required" and carries no aria-required, in every type, with an
	 * error on it and without: its name is its label alone, and nothing in its row says the word or
	 * has the attribute, or HTML's required. A field beside it that is required and not locked says
	 * so as ever (issue 22, "Settled after the review", 2).
	 */
	public function test_a_locked_field_does_not_say_required(): void {
		$schema = self::schema( array( 'required' => true ) );
		$labels = array_map( static fn( array $field ): string => (string) $field['label'], SchemaTest::every_type() );
		foreach ( array( array(), self::each( 'Fix' ) ) as $errors ) {
			foreach ( array( ...array_map( static fn( string $f ): array => array( $f ), self::names() ), self::names() ) as $locked ) {
				$form = Form::draw(
					$schema,
					array(
						'errors' => $errors,
						'locked' => self::each( 'Why', $locked ),
					)
				);
				foreach ( self::names() as $field ) {
					$what  = "$field, with " . implode( ', ', $locked ) . ' locked';
					$owner = $this->described( $form, $field );
					$rows  = $form->all( 'ancestor-or-self::*[contains(concat(" ", @class, " "), " moodring-field ")]', $owner );
					$this->assertCount( 1, $rows, $what );
					$name = in_array( $field, self::GROUPS, true ) ? $form->legend_of( $owner ) : $form->accessible_name( $owner );
					$asks = $form->all( 'descendant-or-self::*[@aria-required or @required]', $rows[0] );
					if ( in_array( $field, $locked, true ) ) {
						$this->assertSame( $labels[ $field ], $name, "$what: its label alone." );
						$this->assertSame( array(), $asks, "$what: no element is marked as required." );
						$this->assertStringNotContainsStringIgnoringCase( 'required', (string) $form->document->saveHTML( $rows[0] ), "$what: nothing in its row says so." );
					} else {
						$this->assertMatchesRegularExpression( '/\bRequired\b/', $name, "$what: it still says Required." );
						// ARIA has no aria-required for a group, which a multiselect's fieldset is.
						$this->assertCount( 'f_multiselect' === $field ? 0 : 1, $asks, "$what: it still has aria-required." );
					}
				}
			}
		}
	}

	/**
	 * A row says it is locked, and only a locked one does.
	 */
	public function test_only_a_locked_row_has_the_locked_state(): void {
		$form = Form::draw( self::schema(), array( 'locked' => self::each( 'Why', array( 'f_number', 'f_radio' ) ) ) );
		$rows = $form->all( '//*[contains(concat(" ", @class, " "), " is-locked ")]' );
		$this->assertCount( 2, $rows );
		foreach ( array( 'f_number', 'f_radio' ) as $i => $field ) {
			$this->assertStringContainsString( ' moodring-field ', ' ' . $rows[ $i ]->getAttribute( 'class' ) . ' ' );
			$this->assertSame( array( "Why $field" ), array_map( array( Form::class, 'text' ), $form->all( './/*[contains(@class, "moodring-field__locked")]', $rows[ $i ] ) ) );
		}
	}

	/**
	 * A locked field has no box to inherit, shows no inherited words and is not shown as inherited,
	 * when inheritable, inherited or both name it: what is drawn is what is drawn without them. A
	 * field beside it that is not locked keeps its own (issue 22, "To test", 3).
	 */
	public function test_a_locked_field_has_no_box_to_inherit_and_no_inherited_words(): void {
		$boxes = self::each( 'Use the default for' );
		$from  = self::each( 'Inherited' );
		foreach ( array( ...array_map( static fn( string $f ): array => array( $f ), self::names() ), self::names() ) as $locked ) {
			$why    = self::each( 'Why', $locked );
			$others = array_flip( array_diff( self::names(), $locked ) );
			foreach ( array(
				'inheritable' => array( 'inheritable' => $boxes ),
				'inherited'   => array( 'inherited' => $from ),
				'both'        => array(
					'inheritable' => $boxes,
					'inherited'   => $from,
				),
			) as $case => $given ) {
				$form  = Form::draw( self::schema(), array( 'locked' => $why ) + $given );
				$alone = array_map( static fn( array $words ): array => array_intersect_key( $words, $others ), $given );
				$this->assertSame( Form::draw( self::schema(), array( 'locked' => $why ) + $alone )->html, $form->html, "$case: drawn as without the locked ones." );
				foreach ( $locked as $field ) {
					$this->assertSame( array(), $form->all( '//input[@name=' . Form::literal( "moodring[_inherit][$field]" ) . ']' ), "$case: $field has no box." );
					$this->assertStringNotContainsString( "Use the default for $field<", $form->html );
					$this->assertStringNotContainsString( "Inherited $field<", $form->html );
				}
				$this->assertCount( 'inheritable' === $case ? 0 : count( $others ), $form->all( '//*[contains(@class, "is-inherited")]' ), "$case: only the others are shown as inherited." );
				$this->assertCount( 'inherited' === $case ? 0 : count( $others ), $form->all( '//input[contains(@name, "[_inherit]")]' ), "$case: the others keep their boxes." );
			}
		}
	}

	/**
	 * What a lock takes away stays away wherever a locked field's other settings meet: required or
	 * not, with a placeholder or none, with an error or none, described or not, named in inheritable,
	 * in inherited, in both or in neither, and with a value or an empty one. In each of the 128
	 * crossings, for each field locked alone and for all nine, a locked row has no placeholder, no
	 * "Required", no box to inherit, no inherited words and no inherited state, and its lines are the
	 * description, the locked words and the error. The rest of the form is what is drawn when the
	 * locked fields are given none of what the lock takes away (issue 22, "To test", 3, and "Settled
	 * after the review", 1 and 2; decision 35).
	 */
	public function test_a_lock_takes_the_same_away_wherever_a_fields_states_meet(): void {
		$empty = array(
			'f_toggle'      => false,
			'f_text'        => '',
			'f_textarea'    => '',
			'f_number'      => null,
			// A locked select adds a row for an empty value ("Answers", 3), which has tests of its own.
			'f_select'      => 'a',
			'f_multiselect' => array(),
			'f_checkbox'    => false,
			'f_radio'       => '',
			'f_pills'       => '',
		);
		$lists = array(
			'neither'     => array(),
			'inheritable' => array( 'inheritable' => self::each( 'Use the default for' ) ),
			'inherited'   => array( 'inherited' => self::each( 'Inherited' ) ),
			'both'        => array(
				'inheritable' => self::each( 'Use the default for' ),
				'inherited'   => self::each( 'Inherited' ),
			),
		);
		$cases = array();
		foreach ( array( true, false ) as $required ) {
			foreach ( array( true, false ) as $hinted ) {
				foreach ( array( true, false ) as $described ) {
					foreach ( array( true, false ) as $wrong ) {
						foreach ( array_keys( $lists ) as $list ) {
							foreach ( array( true, false ) as $filled ) {
								$cases[] = array( $required, $hinted, $described, $wrong, $list, $filled );
							}
						}
					}
				}
			}
		}
		$this->assertCount( 128, $cases );

		$locks = array( ...array_map( static fn( string $f ): array => array( $f ), self::names() ), self::names() );
		foreach ( $cases as [ $required, $hinted, $described, $wrong, $list, $filled ] ) {
			$stays = $described ? array( 'description' => 'About it' ) : array();
			$goes  = ( $required ? array( 'required' => true ) : array() ) + ( $hinted ? array( 'placeholder' => 'Such as this' ) : array() );
			$args  = array(
				'values' => $filled ? self::VALUES : $empty,
				'errors' => $wrong ? self::each( 'Fix' ) : array(),
			);
			$case  = implode( ', ', array_filter( array( $required ? 'required' : '', $hinted ? 'placeholder' : '', $described ? 'description' : '', $wrong ? 'error' : '', "inherit: $list", $filled ? 'a value' : 'empty' ) ) );
			foreach ( $locks as $locked ) {
				$what = "$case, with " . implode( ', ', $locked ) . ' locked';
				$form = Form::draw( self::schema( $stays + $goes ), $args + $lists[ $list ] + array( 'locked' => self::each( 'Why', $locked ) ) );

				foreach ( $locked as $field ) {
					$owner = $this->described( $form, $field );
					$rows  = $form->all( 'ancestor-or-self::*[contains(concat(" ", @class, " "), " moodring-field ")]', $owner );
					$this->assertCount( 1, $rows, "$what: $field has one row." );
					$row = (string) $form->document->saveHTML( $rows[0] );
					foreach ( array( 'required', 'placeholder', 'Such as this', 'inherit', 'Use the default for' ) as $gone ) {
						$this->assertStringNotContainsStringIgnoringCase( $gone, $row, "$what: $field." );
					}
					$this->assertSame(
						array_merge( $described ? array( 'About it' ) : array(), array( "Why $field" ), $wrong ? array( "Fix $field" ) : array() ),
						$form->descriptions_of( $owner ),
						"$what: the lines of $field."
					);
					foreach ( $form->controls( $field ) as $control ) {
						$this->assertTrue( $control->hasAttribute( 'disabled' ), "$what: $field is disabled." );
					}
				}

				$fields = array();
				foreach ( SchemaTest::every_type() as $name => $field ) {
					$fields[ $name ] = array_merge( $field, $stays, in_array( $name, $locked, true ) ? array() : $goes );
				}
				$others = array_map( static fn( array $words ): array => array_diff_key( $words, array_flip( $locked ) ), $lists[ $list ] );
				$plain  = self::parts( Form::draw( SchemaTest::flat( $fields ), $args + $others ) );

				[ $parts, $lines ] = self::without_the_lock( $form );
				$this->assertSame( count( $locked ), $lines, "$what: one line for each locked field." );
				$this->assertSame( $plain, $parts, "$what: nothing else differs." );
			}
		}
	}

	/**
	 * The settings the test above holds at one value or leaves out, crossed with the states it
	 * crosses: a number field's min, max and step, a default for every field, the fields on a tab
	 * that is not the first with a lock on another tab, and a locked select's added option. Each of
	 * the 2,048 crossings is drawn for each field locked alone and for all nine. What a lock takes
	 * away stays away. A locked select whose value is none of its choices adds one option, first
	 * and selected, with that value as its words: a value of its own, an empty one, or none at all
	 * with no default. Taken out, with the rest of what a lock adds, the form is what is drawn when
	 * the locked fields are given none of what a lock takes away, so the limits, the default and the
	 * value shown are a locked field's as they are an open one's (issue 22, "Answers", 3, and
	 * "Settled after the review", 1 and 2; decision 35. Issue 25, "Carried from #43, third round").
	 */
	public function test_a_lock_takes_the_same_away_with_limits_a_default_tabs_and_an_added_option(): void {
		$defaults = array(
			'f_toggle'      => true,
			'f_text'        => 'Default text',
			'f_textarea'    => "Default\nlines",
			'f_number'      => 3,
			'f_select'      => 'a',
			'f_multiselect' => array( 'a' ),
			'f_checkbox'    => true,
			'f_radio'       => 'a',
			'f_pills'       => 'a',
		);
		$unknown  = array(
			'f_select'      => 'GTM-1',
			'f_radio'       => 'GTM-1',
			'f_pills'       => 'GTM-1',
			'f_multiselect' => array( 'GTM-1', 'b' ),
		) + self::VALUES;
		$values   = array(
			'a value'                     => array( 'values' => self::VALUES ),
			'a value none of its choices' => array( 'values' => $unknown ),
			'empty'                       => array(
				'values' => array(
					'f_toggle'      => false,
					'f_text'        => '',
					'f_textarea'    => '',
					'f_number'      => null,
					'f_select'      => '',
					'f_multiselect' => array(),
					'f_checkbox'    => false,
					'f_radio'       => '',
					'f_pills'       => '',
				),
			),
			'no value'                    => array(),
		);
		$lists    = array(
			'neither'     => array(),
			'inheritable' => array( 'inheritable' => self::each( 'Use the default for' ) ),
			'inherited'   => array( 'inherited' => self::each( 'Inherited' ) ),
			'both'        => array(
				'inheritable' => self::each( 'Use the default for' ),
				'inherited'   => self::each( 'Inherited' ),
			),
		);
		$flags    = array( true, false );
		$cases    = array();
		foreach ( $flags as $required ) {
			foreach ( $flags as $hinted ) {
				foreach ( $flags as $described ) {
					foreach ( $flags as $wrong ) {
						foreach ( array_keys( $lists ) as $list ) {
							foreach ( array_keys( $values ) as $value ) {
								foreach ( $flags as $limited ) {
									foreach ( $flags as $defaulted ) {
										foreach ( $flags as $tabbed ) {
											$cases[] = array( $required, $hinted, $described, $wrong, $list, $value, $limited, $defaulted, $tabbed );
										}
									}
								}
							}
						}
					}
				}
			}
		}
		$this->assertCount( 2048, $cases );

		// The fields with the settings given to each, on one section, or on the second of two tabs.
		$draw = static function ( array $fields, bool $tabbed, array $args ): Form {
			if ( ! $tabbed ) {
				return Form::draw( SchemaTest::flat( $fields ), $args );
			}
			$schema = new Schema(
				array(
					'tabs' => array(
						'first'  => array(
							'label'    => 'First',
							'sections' => array(
								'away' => array(
									'label'  => 'Away',
									'fields' => array(
										'o_text' => array(
											'label'       => 'Elsewhere',
											'required'    => true,
											'placeholder' => 'Such as this',
										),
									),
								),
							),
						),
						'second' => array(
							'label'    => 'Second',
							'sections' => array(
								'main' => array(
									'label'  => 'Main',
									'fields' => $fields,
								),
							),
						),
					),
				)
			);
			return Form::draw( $schema, array( 'tab' => 'second' ) + $args );
		};

		$locks   = array( ...array_map( static fn( string $f ): array => array( $f ), self::names() ), self::names() );
		$added   = 0;
		$on_tabs = 0;
		foreach ( $cases as [ $required, $hinted, $described, $wrong, $list, $value, $limited, $defaulted, $tabbed ] ) {
			$stays = $described ? array( 'description' => 'About it' ) : array();
			$goes  = ( $required ? array( 'required' => true ) : array() ) + ( $hinted ? array( 'placeholder' => 'Such as this' ) : array() );
			$args  = $values[ $value ] + array( 'errors' => $wrong ? self::each( 'Fix' ) : array() );
			$case  = implode( ', ', array_filter( array( $required ? 'required' : '', $hinted ? 'placeholder' : '', $described ? 'description' : '', $wrong ? 'error' : '', "inherit: $list", $value, $limited ? 'limits' : '', $defaulted ? 'a default' : '', $tabbed ? 'second tab' : '' ) ) );

			// What the select holds, and so the option a lock adds to it, or null for none.
			$select = array_key_exists( 'values', $args ) ? $args['values']['f_select'] : ( $defaulted ? $defaults['f_select'] : '' );
			$adds   = in_array( $select, array( 'a', 'b' ), true ) ? null : $select;

			$fields = array();
			foreach ( SchemaTest::every_type() as $name => $field ) {
				$fields[ $name ] = array_merge(
					$field,
					$stays,
					$defaulted ? array( 'default' => $defaults[ $name ] ) : array(),
					$limited && 'f_number' === $name ? array(
						'min'  => 1,
						'max'  => 9,
						'step' => 0.5,
					) : array()
				);
			}

			foreach ( $locks as $locked ) {
				$what = "$case, with " . implode( ', ', $locked ) . ' locked';
				$why  = self::each( 'Why', $locked ) + ( $tabbed ? array( 'o_text' => 'Why o_text' ) : array() );
				$form = $draw( array_map( static fn( array $field ): array => $field + $goes, $fields ), $tabbed, $args + $lists[ $list ] + array( 'locked' => $why ) );

				foreach ( $locked as $field ) {
					$owner = $this->described( $form, $field );
					$rows  = $form->all( 'ancestor-or-self::*[contains(concat(" ", @class, " "), " moodring-field ")]', $owner );
					$this->assertCount( 1, $rows, "$what: $field has one row." );
					$row = (string) $form->document->saveHTML( $rows[0] );
					foreach ( array( 'required', 'placeholder', 'Such as this', 'inherit', 'Use the default for' ) as $gone ) {
						$this->assertStringNotContainsStringIgnoringCase( $gone, $row, "$what: $field." );
					}
					$this->assertSame(
						array_merge( $described ? array( 'About it' ) : array(), array( "Why $field" ), $wrong ? array( "Fix $field" ) : array() ),
						$form->descriptions_of( $owner ),
						"$what: the lines of $field."
					);
					foreach ( $form->controls( $field ) as $control ) {
						$this->assertTrue( $control->hasAttribute( 'disabled' ), "$what: $field is disabled." );
					}
				}

				$open = array();
				foreach ( $fields as $name => $field ) {
					$open[ $name ] = $field + ( in_array( $name, $locked, true ) ? array() : $goes );
				}
				$others = array_map( static fn( array $words ): array => array_diff_key( $words, array_flip( $locked ) ), $lists[ $list ] );
				$plain  = self::parts( $draw( $open, $tabbed, $args + $others ) );

				[ $parts, $lines ] = self::without_the_lock( $form );
				$this->assertSame( count( $locked ), $lines, "$what: one line for each locked field." );
				$at = null;
				foreach ( $parts as $i => $part ) {
					if ( 'select' === $part['tag'] && str_ends_with( $part['attributes']['name'] ?? '', '[f_select]' ) ) {
						$at = $i + 1;
					}
				}
				$this->assertNotNull( $at, "$what: the select is drawn." );
				if ( in_array( 'f_select', $locked, true ) && null !== $adds ) {
					$this->assertSame(
						array(
							'tag'        => 'option',
							'attributes' => array(
								'selected' => $parts[ $at ]['attributes']['selected'] ?? 'missing',
								'value'    => (string) $adds,
							),
							'text'       => (string) $adds,
						),
						$parts[ $at ],
						"$what: the locked select adds its value first, selected."
					);
					$this->assertArrayHasKey( 'selected', $parts[ $at ]['attributes'], "$what: the added option is selected." );
					array_splice( $parts, $at, 1 );
					++$added;
				}
				$on_tabs += (int) $tabbed;
				$this->assertSame( $plain, $parts, "$what: nothing else differs." );
			}
		}
		// Of the four values by a default or none, five leave the select none of its choices: a value
		// none of them and an empty one, with a default or without, and no value without a default.
		// The select is locked alone and with all the others.
		$this->assertSame( 2048 / 8 * 5 * 2, $added, 'A lock on the select adds an option in each crossing where its value is none of its choices.' );
		$this->assertSame( 2048 / 2 * count( $locks ), $on_tabs );
	}

	/**
	 * A lock keeps each of a number field's limits as an open field has it, whichever of min, max
	 * and step are given: none, each alone, each two and all three, with the values 1, 9 and 0.5 and
	 * with 0, 0 and 1, where 0 is a value a careless test of emptiness drops. Each is crossed with
	 * what a lock takes away (required and a placeholder), an error, the two inherit lists, and the
	 * value: a number, a value that is not one, an empty one, and none with a default and without.
	 * A locked number carries min and max when they are given and not otherwise, and, with what a
	 * lock adds taken out, the form is the one drawn when the number is open and given none of what
	 * a lock takes away (issue 22, "Settled after the review", 2; decision 35. Review of #47,
	 * follow-up 5).
	 */
	public function test_a_lock_keeps_a_numbers_limits_whichever_of_them_are_given(): void {
		$limits = array( array() );
		foreach ( array( array( 1, 9, 0.5 ), array( 0, 0, 1 ) ) as [ $min, $max, $step ] ) {
			foreach ( array( 1, 2, 3, 4, 5, 6, 7 ) as $mask ) {
				$limits[] = ( $mask & 1 ? array( 'min' => $min ) : array() ) + ( $mask & 2 ? array( 'max' => $max ) : array() ) + ( $mask & 4 ? array( 'step' => $step ) : array() );
			}
		}
		$values = array(
			'a number'     => array( 'values' => array( 'f_number' => 7 ) ),
			'not a number' => array( 'values' => array( 'f_number' => 'abc' ) ),
			'empty'        => array( 'values' => array( 'f_number' => null ) ),
			'no value'     => array(),
			'a default'    => array(),
		);
		$flags  = array( true, false );
		$count  = 0;
		foreach ( $limits as $given ) {
			foreach ( $flags as $required ) {
				foreach ( $flags as $hinted ) {
					foreach ( $flags as $wrong ) {
						foreach ( $flags as $lists ) {
							foreach ( $values as $value => $args ) {
								$case  = ( array() === $given ? 'no limits' : implode( ' ', array_map( static fn( string $k, $v ): string => "$k $v", array_keys( $given ), $given ) ) ) . ', ' . implode( ', ', array_filter( array( $required ? 'required' : '', $hinted ? 'placeholder' : '', $wrong ? 'error' : '', $lists ? 'inherit lists' : '', $value ) ) );
								$field = array(
									'type'  => 'number',
									'label' => 'Number',
								) + $given + ( 'a default' === $value ? array( 'default' => 3 ) : array() );
								$goes  = ( $required ? array( 'required' => true ) : array() ) + ( $hinted ? array( 'placeholder' => 'Such as 4' ) : array() );
								$other = array(
									'type'  => 'text',
									'label' => 'Text',
								) + $goes;
								$args += ( $wrong ? array( 'errors' => array( 'f_number' => 'Fix f_number' ) ) : array() );
								$list  = $lists ? array(
									'inheritable' => array(
										'f_number' => 'Use the default',
										'f_text'   => 'Use the default',
									),
									'inherited'   => array(
										'f_number' => 'Inherited',
										'f_text'   => 'Inherited',
									),
								) : array();

								$form    = Form::draw(
									SchemaTest::flat(
										array(
											'f_number' => $field + $goes,
											'f_text'   => $other,
										)
									),
									$args + $list + array( 'locked' => array( 'f_number' => 'Why f_number' ) )
								);
								$control = $form->control( 'f_number' );
								$this->assertTrue( $control->hasAttribute( 'disabled' ), "$case: the number is disabled." );
								foreach ( array( 'min', 'max' ) as $limit ) {
									$this->assertSame( array_key_exists( $limit, $given ), $control->hasAttribute( $limit ), "$case: the locked number carries $limit when it is given." );
									if ( array_key_exists( $limit, $given ) ) {
										$this->assertSame( (string) $given[ $limit ], $control->getAttribute( $limit ), "$case: $limit." );
									}
								}

								$open              = Form::draw(
									SchemaTest::flat(
										array(
											'f_number' => $field,
											'f_text'   => $other,
										)
									),
									$args + array_map( static fn( array $words ): array => array_diff_key( $words, array( 'f_number' => true ) ), $list )
								);
								[ $parts, $lines ] = self::without_the_lock( $form );
								$this->assertSame( 1, $lines, "$case: one line of locked words." );
								$this->assertSame( self::parts( $open ), $parts, "$case: nothing else differs from the open number." );
								++$count;
							}
						}
					}
				}
			}
		}
		$this->assertSame( 15 * 2 * 2 * 2 * 2 * 5, $count );
	}

	/**
	 * An error on a locked field is drawn, tied to its control, which is marked as wrong and is
	 * still disabled (issue 22, "Answers", 2).
	 */
	public function test_an_error_on_a_locked_field_is_drawn_and_tied_to_its_control(): void {
		$form = Form::draw(
			self::schema(),
			array(
				'locked' => self::each( 'Why' ),
				'errors' => self::each( 'Fix', array( 'f_text', 'f_select', 'f_pills', 'f_multiselect', 'f_toggle' ) ),
			)
		);
		foreach ( self::names() as $field ) {
			$wrong = in_array( $field, array( 'f_text', 'f_select', 'f_pills', 'f_multiselect', 'f_toggle' ), true );
			$this->assertSame( $wrong ? array( "Why $field", "Fix $field" ) : array( "Why $field" ), $form->descriptions_of( $this->described( $form, $field ) ) );
			foreach ( $form->controls( $field ) as $control ) {
				$this->assertSame( $wrong ? 'true' : '', $control->getAttribute( 'aria-invalid' ), $field );
				$this->assertTrue( $control->hasAttribute( 'disabled' ), $field );
			}
		}
	}

	/**
	 * Values for a select whose choices are a, 1 and 10, and the row a locked one adds: its value,
	 * which is its words too, or null when the value is one of the choices.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function select_values(): array {
		return array(
			'a choice'                             => array( 'a', null ),
			'a choice that is a number'            => array( '1', null ),
			'a choice given as an integer'         => array( 10, null ),
			'a value that is no choice'            => array( 'GTM-1', 'GTM-1' ),
			'an integer that is no choice'         => array( 11, '11' ),
			'zero'                                 => array( '0', '0' ),
			'a choice in another case'             => array( 'A', 'A' ),
			'a number PHP takes as equal to 1'     => array( '01', '01' ),
			'a number PHP takes as equal to 10'    => array( '1e1', '1e1' ),
			'a choice\'s label, and not its value' => array( 'Apple', 'Apple' ),
			'markup'                               => array( '"><b>x</b> & \'y\'', '"><b>x</b> & \'y\'' ),
			'an empty value'                       => array( '', '' ),
			'null'                                 => array( null, '' ),
			'a list, which is not a scalar'        => array( array( 'a' ), '' ),
			'an object, which is not a scalar'     => array( new \stdClass(), '' ),
		);
	}

	/**
	 * A locked select whose value is none of its choices draws the value as one more option at the
	 * top, selected, with the value as its words, and an empty one as an empty row. Its own choices
	 * follow as ever. One whose value is a choice adds nothing. The same select, not locked, is
	 * drawn as before: its choices alone, with none selected for a value that is none of them
	 * (issue 22, "Answers", 3).
	 *
	 * @dataProvider select_values
	 *
	 * @param mixed       $value The value.
	 * @param string|null $added The row added, or null for none.
	 */
	public function test_a_locked_select_shows_a_value_that_is_none_of_its_choices( $value, ?string $added ): void {
		$schema = SchemaTest::flat(
			array(
				'pick' => array(
					'type'    => 'select',
					'label'   => 'Pick',
					'options' => array(
						'a'  => 'Apple',
						'1'  => 'One',
						'10' => 'Ten',
					),
				),
			)
		);
		$rows   = static fn( Form $form ): array => array_map(
			static fn( DOMElement $o ): array => array( $o->getAttribute( 'value' ), $o->textContent, $o->hasAttribute( 'selected' ), $o->hasAttribute( 'value' ) ),
			$form->all( '//select/*' )
		);
		$chosen = null === $added && is_scalar( $value ) ? (string) $value : null;
		$own    = array(
			array( 'a', 'Apple', 'a' === $chosen, true ),
			array( '1', 'One', '1' === $chosen, true ),
			array( '10', 'Ten', '10' === $chosen, true ),
		);
		$args   = array( 'values' => array( 'pick' => $value ) );
		$this->assertSame( $own, $rows( Form::draw( $schema, $args ) ), 'Not locked: its choices alone.' );

		$form = Form::draw( $schema, $args + array( 'locked' => array( 'pick' => self::WHY ) ) );
		$this->assertSame( null === $added ? $own : array( array( $added, $added, true, true ), ...$own ), $rows( $form ), 'Locked.' );
		$this->assertTrue( $form->control( 'pick' )->hasAttribute( 'disabled' ) );
	}

	/**
	 * A locked select with no value at all, whose choices list no empty one, shows an empty row, and
	 * so says nothing false. One whose choices list an empty value shows that choice (issue 22,
	 * "Answers", 3: an empty value that the choices do not list).
	 */
	public function test_a_locked_select_with_no_value_shows_an_empty_row_unless_a_choice_is_empty(): void {
		$rows = static fn( Form $form ): array => array_map(
			static fn( DOMElement $o ): array => array( $o->getAttribute( 'value' ), $o->textContent, $o->hasAttribute( 'selected' ) ),
			$form->all( '//select[@id and contains(@name, "[f_select]")]/option' )
		);
		$why  = array( 'locked' => array( 'f_select' => self::WHY ) );
		$this->assertSame(
			array( array( '', '', true ), array( 'a', 'Apple', false ), array( 'b', 'Banana', false ) ),
			$rows( Form::draw( self::schema(), $why ) )
		);
		$schema = SchemaTest::flat(
			array(
				'f_select' => array(
					'type'    => 'select',
					'label'   => 'S',
					'options' => array(
						'a' => 'Apple',
						''  => 'None',
					),
				),
			)
		);
		foreach ( array( array(), array( 'values' => array( 'f_select' => '' ) ) ) as $given ) {
			$this->assertSame( array( array( 'a', 'Apple', false ), array( '', 'None', true ) ), $rows( Form::draw( $schema, $why + $given ) ) );
		}
	}

	/**
	 * A locked radio, pills and multiselect add nothing for a value that is none of their choices:
	 * each draws its own choices alone, with that value unchecked. A multiselect still checks the
	 * choices it does hold (issue 22, "Answers", 3).
	 */
	public function test_a_locked_radio_pills_or_multiselect_leaves_an_unknown_value_unchecked(): void {
		foreach ( array( 'GTM-1', 'A', 'Apple', '' ) as $unknown ) {
			$form = Form::draw(
				self::schema(),
				array(
					'locked' => self::each( 'Why' ),
					'values' => array(
						'f_radio'       => $unknown,
						'f_pills'       => $unknown,
						'f_multiselect' => array( $unknown, 'b' ),
					),
				)
			);
			foreach ( self::GROUPS as $field ) {
				$this->assertSame( array( 'a', 'b' ), array_map( static fn( DOMElement $c ): string => $c->getAttribute( 'value' ), $form->controls( $field ) ), "$field adds no choice for '$unknown'." );
				$this->assertSame( 'f_multiselect' === $field ? array( 'b' ) : array(), self::checked( $form->controls( $field ) ), "$field, with '$unknown'." );
				if ( 'GTM-1' === $unknown ) {
					$this->assertStringNotContainsString( $unknown, Form::text( $this->described( $form, $field ) ), $field );
				}
			}
		}
	}

	/**
	 * What a request can send for every field: a new value for each, and each box to inherit ticked.
	 *
	 * @return array<string, mixed>
	 */
	private static function sent(): array {
		return array(
			'_tab'          => '',
			'_inherit'      => array_fill_keys( self::names(), '1' ),
			'f_toggle'      => '1',
			'f_text'        => 'Sent',
			'f_textarea'    => 'Sent',
			'f_number'      => '5',
			'f_select'      => 'a',
			'f_multiselect' => array( 'a' ),
			'f_checkbox'    => '1',
			'f_radio'       => 'a',
			'f_pills'       => 'a',
		);
	}

	/**
	 * Reading never returns a locked field: it has no key in values or in inherit, when the request
	 * sends a value and a ticked box for it, when it sends nothing for it, and when it sends
	 * something of another kind. Each field is locked alone, and then all. Every other field reads
	 * back as it does with no lock, and Values::merge() keeps what is stored for the locked ones
	 * (issue 22, "Settled", 1, Read, and "To test", 2).
	 */
	public function test_reading_never_returns_a_locked_field(): void {
		$schema   = self::schema();
		$renderer = new NativeRenderer();
		$boxes    = array( 'inheritable' => self::each( 'Use the default for' ) );
		$stored   = array_fill_keys( self::names(), 'as stored' );
		foreach ( array( ...array_map( static fn( string $f ): array => array( $f ), self::names() ), self::names() ) as $locked ) {
			$why  = self::each( 'Why', $locked );
			$keys = array_flip( $locked );
			foreach ( array(
				'sent'            => self::sent(),
				'not sent'        => array( '_tab' => '' ),
				'of another kind' => array( '_inherit' => array_fill_keys( self::names(), array( '1' ) ) ) + array_map( static fn( $v ) => is_array( $v ) ? 'a' : array( $v ), array_diff_key( self::sent(), array( '_tab' => '' ) ) ) + array( '_tab' => '' ),
			) as $case => $data ) {
				$data = array( 'moodring' => $data );
				$free = $renderer->read( $schema, $data, $boxes );
				$read = $renderer->read( $schema, $data, $boxes + array( 'locked' => $why ) );
				$what = "$case, with " . implode( ', ', $locked ) . ' locked';
				$this->assertSame( self::names(), array_keys( $free['values'] ), "$what: with no lock every field is read." );
				$this->assertSame(
					array(
						'tab'     => '',
						'values'  => array_diff_key( $free['values'], $keys ),
						'inherit' => array_diff_key( $free['inherit'], $keys ),
					),
					$read,
					$what
				);
				$merged = Values::merge( $stored, $read['values'] );
				foreach ( $locked as $field ) {
					$this->assertSame( 'as stored', $merged[ $field ], "$what: what is stored for $field is kept." );
				}
			}
		}
	}

	/**
	 * A form drawn with a locked field, sent as drawn and read with the same list, reads back every
	 * field but that one, under the form's own name.
	 */
	public function test_a_form_drawn_with_a_lock_reads_back_without_it(): void {
		$args = array(
			'name'   => 'example',
			'locked' => array( 'f_text' => self::WHY ),
		);
		$form = Form::draw( self::schema(), $args + array( 'values' => self::VALUES ) );
		$read = ( new NativeRenderer() )->read( self::schema(), $form->submit(), $args );
		$this->assertSame( array_diff_key( self::VALUES, array( 'f_text' => true ) ), $read['values'] );
		$this->assertSame( array(), $read['inherit'] );
	}

	/**
	 * A field on another tab may be locked: one list serves every tab. It changes nothing on the
	 * tab drawn or read, and locks its field on its own tab (issue 22, "Answers", 1).
	 */
	public function test_a_lock_on_a_field_of_another_tab_is_accepted(): void {
		$schema = SchemaTest::tabbed();
		$locked = array(
			'site_name' => 'Why one',
			'handle'    => 'Why two',
		);
		$sent   = array(
			'site_name' => 'Sent',
			'enabled'   => '1',
			'count'     => '3',
			'handle'    => 'Sent',
			'networks'  => array( 'fb' ),
		);
		foreach ( array(
			'general' => array( 'site_name', 'Why one', 'Why two', array( 'enabled', 'count' ) ),
			'social'  => array( 'handle', 'Why two', 'Why one', array( 'networks' ) ),
		) as $tab => [ $field, $words, $other, $rest ] ) {
			$form = Form::draw(
				$schema,
				array(
					'tab'    => $tab,
					'locked' => $locked,
				)
			);
			$this->assertSame( array( $words ), $form->descriptions_of( $form->control( $field ) ) );
			$this->assertStringNotContainsString( $other, $form->html );
			$this->assertCount( 1, $form->all( '//*[@disabled]' ) );

			$read = ( new NativeRenderer() )->read( $schema, array( 'moodring' => array( '_tab' => $tab ) + $sent ), array( 'locked' => $locked ) );
			$this->assertSame( $tab, $read['tab'] );
			$this->assertSame( $rest, array_keys( $read['values'] ) );
		}
	}

	/**
	 * An empty array is no locks: it draws and reads what leaving locked out does (issue 22,
	 * "Answers", 1).
	 */
	public function test_an_empty_list_of_locks_is_none(): void {
		$args = array( 'inheritable' => self::each( 'Use the default for' ) );
		$none = $args + array( 'locked' => array() );
		$form = Form::draw( self::schema(), $args );
		$this->assertSame( $form->html, Form::draw( self::schema(), $none )->html );
		$this->assertStringNotContainsString( 'locked', $form->html );
		$this->assertSame( array(), $form->all( '//*[@disabled]' ) );
		$data = array( 'moodring' => self::sent() );
		$this->assertSame( ( new NativeRenderer() )->read( self::schema(), $data, $args ), ( new NativeRenderer() )->read( self::schema(), $data, $none ) );
	}

	/**
	 * Asserts that a locked is refused: by render() on each tab, with nothing printed first, and by
	 * read() whatever the submission holds.
	 *
	 * @param mixed $locked What is given.
	 */
	private function assert_refused( $locked ): void {
		$schema = SchemaTest::tabbed();
		$calls  = array();
		foreach ( array( 'general', 'social', '' ) as $tab ) {
			$calls[ "render(), tab '$tab'" ] = static function () use ( $schema, $locked, $tab ): void {
				( new NativeRenderer() )->render(
					$schema,
					array(
						'tab'    => $tab,
						'locked' => $locked,
					)
				);
			};
		}
		foreach ( array(
			'one tab'        => array( 'moodring' => array( '_tab' => 'general' ) ),
			'the other tab'  => array( 'moodring' => array( '_tab' => 'social' ) ),
			'an unknown tab' => array( 'moodring' => array( '_tab' => 'nope' ) ),
			'no tab'         => array( 'moodring' => array( 'site_name' => 'Sent' ) ),
			'not a form'     => array( 'moodring' => 'x' ),
			'nothing at all' => array(),
		) as $case => $data ) {
			$calls[ "read(), $case" ] = static function () use ( $schema, $locked, $data ): void {
				( new NativeRenderer() )->read( $schema, $data, array( 'locked' => $locked ) );
			};
		}
		foreach ( $calls as $what => $call ) {
			$thrown = null;
			ob_start();
			try {
				$call();
			} catch ( \Throwable $e ) {
				$thrown = $e;
			} finally {
				$printed = (string) ob_get_clean();
			}
			$this->assertInstanceOf( InvalidArgumentException::class, $thrown, "$what refuses it." );
			$this->assertSame( '', $printed, "$what prints nothing first." );
		}
	}

	/**
	 * What locked may not be: anything but an array, an array with a key that names no field of the
	 * schema, and an entry that is not a string, alone or after a good one, on the first tab or the
	 * last.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function wrong_locks(): array {
		$words = new class() {
			/**
			 * Words, from something that is not a string.
			 */
			public function __toString(): string {
				return 'Set elsewhere.';
			}
		};
		return array(
			'null'                                  => array( null ),
			'a string'                              => array( 'site_name' ),
			'an empty string'                       => array( '' ),
			'true'                                  => array( true ),
			'false'                                 => array( false ),
			'zero'                                  => array( 0 ),
			'an object'                             => array( (object) array( 'site_name' => self::WHY ) ),
			'an iterator'                           => array( new \ArrayIterator( array( 'site_name' => self::WHY ) ) ),
			'the names alone, without words'        => array( array( 'site_name' ) ),
			'a list of words'                       => array( array( self::WHY ) ),
			'a name that is no field'               => array( array( 'site_nam' => self::WHY ) ),
			'a name in another case'                => array( array( 'Site_Name' => self::WHY ) ),
			'a name with a space after it'          => array( array( 'site_name ' => self::WHY ) ),
			'an empty name'                         => array( array( '' => self::WHY ) ),
			'a tab'                                 => array( array( 'general' => self::WHY ) ),
			'a section'                             => array( array( 'one' => self::WHY ) ),
			'no field, after one'                   => array(
				array(
					'site_name' => self::WHY,
					'nope'      => self::WHY,
				),
			),
			'an entry of null'                      => array( array( 'site_name' => null ) ),
			'an entry of true'                      => array( array( 'site_name' => true ) ),
			'an entry of false'                     => array( array( 'site_name' => false ) ),
			'an entry that is a number'             => array( array( 'site_name' => 1 ) ),
			'an entry that is a list'               => array( array( 'site_name' => array( self::WHY ) ) ),
			'an entry that is an object with words' => array( array( 'site_name' => $words ) ),
			'an entry that is no string, after one' => array(
				array(
					'site_name' => self::WHY,
					'enabled'   => true,
				),
			),
			'an entry that is no string, last tab'  => array( array( 'handle' => null ) ),
		);
	}

	/**
	 * A locked that is not an array, or names what is no field of the schema, or holds an entry that
	 * is not a string, throws in render() and in read(), so that a lock never falls away silently
	 * (issue 22, "Settled", 1, and "Answers", 1. Decision 35).
	 *
	 * @dataProvider wrong_locks
	 *
	 * @param mixed $locked What is given.
	 */
	public function test_a_wrong_lock_throws( $locked ): void {
		$this->assert_refused( $locked );
	}

	/**
	 * Blank words, as PageTest gives them, and the two it leaves out.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function blanks(): array {
		return PageTest::blanks() + array(
			'an empty string' => array( '' ),
			'a NUL'           => array( "\0" ),
		);
	}

	/**
	 * An entry that is blank throws, where a blank error or inherited line counts as none: alone,
	 * after a good one, and for a field of another tab (issue 22, "Settled", 1. Decision 35.
	 * AGENTS.md rule 14).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_a_lock_with_blank_words_throws( string $blank ): void {
		$this->assert_refused( array( 'site_name' => $blank ) );
		$this->assert_refused(
			array(
				'site_name' => self::WHY,
				'handle'    => $blank,
			)
		);
	}

	/**
	 * Words that are not blank are accepted, however little they say: 0, words with spaces around
	 * them, and a zero-width space, which is not white space as Unicode defines it (AGENTS.md
	 * rule 14). The field is locked in every way: it has no placeholder and is not marked as
	 * required either (issue 22, "Settled after the review", 1 and 2).
	 */
	public function test_words_at_the_edge_of_blank_lock_a_field(): void {
		foreach ( array( '0', " \u{00A0}Why\n", "\u{200B}" ) as $words ) {
			$args   = array( 'locked' => array( 'f_text' => $words ) );
			$schema = self::schema(
				array(
					'placeholder' => 'Such as this',
					'required'    => true,
				)
			);
			$form   = Form::draw( $schema, $args );
			$this->assertTrue( $form->control( 'f_text' )->hasAttribute( 'disabled' ) );
			$this->assertFalse( $form->control( 'f_text' )->hasAttribute( 'placeholder' ) );
			$this->assertFalse( $form->control( 'f_text' )->hasAttribute( 'aria-required' ) );
			$this->assertSame( 'Text', $form->accessible_name( $form->control( 'f_text' ) ) );
			$this->assertSame( array( Form::text( new \DOMText( $words ) ) ), $form->descriptions_of( $form->control( 'f_text' ) ) );
			$this->assertArrayNotHasKey( 'f_text', ( new NativeRenderer() )->read( self::schema(), array( 'moodring' => self::sent() ), $args )['values'] );
		}
	}
}
