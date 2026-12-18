<?php
/**
 * Tests that hold the field schema to brief MR-03, the spec's "PHP helpers" and decision 18.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use InvalidArgumentException;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\Schema;
use PHPUnit\Framework\TestCase;

/**
 * A product describes its fields once (spec, PHP helpers: "One schema, two renderers").
 */
final class SchemaTest extends TestCase {

	/**
	 * Schema errors are escaped, so the stand-ins are needed.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * A schema with one field of each type.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function every_type(): array {
		$options = array(
			'a' => 'Apple',
			'b' => 'Banana',
		);
		return array(
			'f_toggle'      => array(
				'type'  => 'toggle',
				'label' => 'Toggle',
			),
			'f_text'        => array(
				'type'  => 'text',
				'label' => 'Text',
			),
			'f_textarea'    => array(
				'type'  => 'textarea',
				'label' => 'Textarea',
			),
			'f_number'      => array(
				'type'  => 'number',
				'label' => 'Number',
			),
			'f_select'      => array(
				'type'    => 'select',
				'label'   => 'Select',
				'options' => $options,
			),
			'f_multiselect' => array(
				'type'    => 'multiselect',
				'label'   => 'Multiselect',
				'options' => $options,
			),
			'f_checkbox'    => array(
				'type'  => 'checkbox',
				'label' => 'Checkbox',
			),
			'f_radio'       => array(
				'type'    => 'radio',
				'label'   => 'Radio',
				'options' => $options,
			),
			'f_pills'       => array(
				'type'    => 'pills',
				'label'   => 'Pills',
				'options' => $options,
			),
		);
	}

	/**
	 * A schema of sections, without tabs.
	 *
	 * @param array<string, array<string, mixed>> $fields The fields.
	 */
	public static function flat( array $fields ): Schema {
		return new Schema(
			array(
				'sections' => array(
					'main' => array(
						'label'  => 'Main',
						'fields' => $fields,
					),
				),
			)
		);
	}

	/**
	 * A schema with two tabs: general (two sections) and social.
	 */
	public static function tabbed(): Schema {
		return new Schema(
			array(
				'tabs' => array(
					'general' => array(
						'label'    => 'General',
						'sections' => array(
							'one' => array(
								'label'  => 'One',
								'fields' => array(
									'site_name' => array( 'label' => 'Site name' ),
									'enabled'   => array(
										'type'  => 'toggle',
										'label' => 'Enabled',
									),
								),
							),
							'two' => array(
								'label'  => 'Two',
								'fields' => array(
									'count' => array(
										'type'  => 'number',
										'label' => 'Count',
									),
								),
							),
						),
					),
					'social'  => array(
						'label'    => 'Social',
						'sections' => array(
							'links' => array(
								'fields' => array(
									'networks' => array(
										'type'    => 'multiselect',
										'label'   => 'Networks',
										'options' => array(
											'fb' => 'Facebook',
											'ig' => 'Instagram',
										),
									),
									'handle'   => array( 'label' => 'Handle' ),
								),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * The nine types build from one schema, and each field keeps its type (brief MR-03, first rule).
	 */
	public function test_one_schema_holds_all_nine_field_types(): void {
		$fields = self::flat( self::every_type() )->fields();
		$this->assertSame( array_keys( self::every_type() ), array_keys( $fields ) );
	}

	/**
	 * A field with no type is a text field (PR 23, "Field keys").
	 */
	public function test_a_field_without_a_type_is_text(): void {
		$schema = self::flat( array( 'plain' => array( 'label' => 'Plain' ) ) );
		$this->assertSame( '', $schema->fields()['plain']->empty_value() );
		$form = Form::draw( $schema );
		$this->assertSame( 'text', $form->control( 'plain' )->getAttribute( 'type' ) );
	}

	/**
	 * Each type's empty value, which a field the browser did not send reads back as (decision 18).
	 */
	public function test_each_type_has_its_own_empty_value(): void {
		$fields = self::flat( self::every_type() )->fields();
		$want   = array(
			'f_toggle'      => false,
			'f_text'        => '',
			'f_textarea'    => '',
			'f_number'      => null,
			'f_select'      => '',
			'f_multiselect' => array(),
			'f_checkbox'    => false,
			'f_radio'       => '',
			'f_pills'       => '',
		);
		foreach ( $want as $name => $empty ) {
			$this->assertSame( $empty, $fields[ $name ]->empty_value(), $name );
		}
	}

	/**
	 * A schema that cannot be drawn is refused when it is built, not when it is drawn.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function invalid_schemas(): array {
		$field = static fn( array $args ): array => array( 'sections' => array( 'main' => array( 'fields' => array( 'x' => $args ) ) ) );
		$named = static fn( string $name ): array => array( 'sections' => array( 'main' => array( 'fields' => array( $name => array( 'label' => 'X' ) ) ) ) );
		return array(
			'a field without a label'             => array( $field( array( 'type' => 'text' ) ) ),
			'a field with an empty label'         => array( $field( array( 'label' => '' ) ) ),
			'an unknown type'                     => array(
				$field(
					array(
						'type'  => 'color',
						'label' => 'X',
					)
				),
			),
			'options that are a string'           => array(
				$field(
					array(
						'type'    => 'select',
						'label'   => 'X',
						'options' => 'a,b',
					)
				),
			),
			'a min that is not a number'          => array(
				$field(
					array(
						'type'  => 'number',
						'label' => 'X',
						'min'   => 'one',
					)
				),
			),
			'a max that is a numeric string'      => array(
				$field(
					array(
						'type'  => 'number',
						'label' => 'X',
						'max'   => '10',
					)
				),
			),
			'a step that is not a number'         => array(
				$field(
					array(
						'type'  => 'number',
						'label' => 'X',
						'step'  => 'any',
					)
				),
			),
			'both tabs and sections'              => array(
				array(
					'tabs'     => array(
						'a' => array(
							'label'    => 'A',
							'sections' => array(),
						),
					),
					'sections' => array(),
				),
			),
			'neither tabs nor sections'           => array( array() ),
			'a tab without a label'               => array( array( 'tabs' => array( 'a' => array( 'sections' => array() ) ) ) ),
			'a field name with a capital'         => array( $named( 'Site' ) ),
			'a field name starting with a digit'  => array( $named( '1site' ) ),
			'a field name starting with _'        => array( $named( '_tab' ) ),
			'a field name with a hyphen'          => array( $named( 'site-name' ) ),
			'a field name with a space'           => array( $named( 'site name' ) ),
			'a field name with a newline last'    => array( $named( "site\n" ) ),
			'a field name with brackets'          => array( $named( 'a[b]' ) ),
			'an empty field name'                 => array( $named( '' ) ),
			'a section id with a capital'         => array( array( 'sections' => array( 'Main' => array( 'fields' => array() ) ) ) ),
			'a section id with a newline last'    => array( array( 'sections' => array( "main\n" => array( 'fields' => array() ) ) ) ),
			'a tab id with a newline last'        => array(
				array(
					'tabs' => array(
						"main\n" => array(
							'label'    => 'A',
							'sections' => array(),
						),
					),
				),
			),
			'a tab id with a space'               => array(
				array(
					'tabs' => array(
						'a b' => array(
							'label'    => 'A',
							'sections' => array(),
						),
					),
				),
			),
			'a min above the max'                 => array( $field( self::limits( 10, 1 ) ) ),
			'a min just above the max'            => array( $field( self::limits( 1.0000001, 1 ) ) ),
			'a float min above a float max'       => array( $field( self::limits( 1.5, 1.4 ) ) ),
			'an int min above a float max'        => array( $field( self::limits( 2, 1.5 ) ) ),
			'a negative min above the max'        => array( $field( self::limits( -1, -2 ) ) ),
			'a min of 0 above a max below it'     => array( $field( self::limits( 0, -0.5 ) ) ),
			'a field name used twice across tabs' => array(
				array(
					'tabs' => array(
						'a' => array(
							'label'    => 'A',
							'sections' => array( 's' => array( 'fields' => array( 'x' => array( 'label' => 'X' ) ) ) ),
						),
						'b' => array(
							'label'    => 'B',
							'sections' => array( 't' => array( 'fields' => array( 'x' => array( 'label' => 'X again' ) ) ) ),
						),
					),
				),
			),
		);
	}

	/**
	 * A number field with the limits given.
	 *
	 * @param int|float|null $min The min, or null for none.
	 * @param int|float|null $max The max, or null for none.
	 * @return array<string, mixed>
	 */
	private static function limits( $min, $max ): array {
		return array_filter(
			array(
				'type'  => 'number',
				'label' => 'N',
				'min'   => $min,
				'max'   => $max,
			),
			static fn( $v ): bool => null !== $v
		);
	}

	/**
	 * A min equal to the max, or just below it, or either alone, is accepted (issue 3, "Settled
	 * after the first review": limits).
	 */
	public function test_a_min_at_or_below_the_max_is_accepted(): void {
		$fields = array(
			'equal'       => self::limits( 3, 3 ),
			'equal_float' => self::limits( 1.0, 1 ),
			'just_below'  => self::limits( 1, 1.0000001 ),
			'zero_zero'   => self::limits( 0, 0 ),
			'min_alone'   => self::limits( 10, null ),
			'max_alone'   => self::limits( null, -10 ),
		);
		$schema = self::flat( $fields );
		$this->assertSame( array_keys( $fields ), array_keys( $schema->fields() ) );
		$this->assertSame( array( 3, 3 ), array( $schema->fields()['equal']->min, $schema->fields()['equal']->max ) );
	}

	/**
	 * Limits a schema may not hold: a step of 0 or below, at the edge and past it, and a min, max or
	 * step that is not a finite number. On a number field, and on a text field, since the check is
	 * for every type (issue 3, "Settled after the second review": limits. PR 23, round four).
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function limits_refused(): array {
		$cases = array();
		foreach ( array( 'number', 'text' ) as $type ) {
			$on = static fn( string $key, $value ): array => array(
				array(
					'type'  => $type,
					'label' => 'N',
					$key    => $value,
				),
			);
			foreach ( array(
				'0'                => 0,
				'0.0'              => 0.0,
				'-0.0'             => -0.0,
				'just below 0'     => -PHP_FLOAT_MIN,
				'-1'               => -1,
				'-0.5'             => -0.5,
				'-INF'             => -INF,
				'INF'              => INF,
				'NAN'              => NAN,
				'the largest -int' => PHP_INT_MIN,
			) as $what => $value ) {
				$cases[ $type . ': a step of ' . $what ] = $on( 'step', $value );
			}
			foreach ( array( 'min', 'max' ) as $key ) {
				foreach ( array(
					'INF'  => INF,
					'-INF' => -INF,
					'NAN'  => NAN,
				) as $what => $value ) {
					$cases[ $type . ': a ' . $key . ' of ' . $what ] = $on( $key, $value );
				}
			}
		}
		$cases['number: INF as min below a finite max'] = array(
			array(
				'type'  => 'number',
				'label' => 'N',
				'min'   => -INF,
				'max'   => 10,
			),
		);
		$cases['number: NAN as max above a finite min'] = array(
			array(
				'type'  => 'number',
				'label' => 'N',
				'min'   => 1,
				'max'   => NAN,
			),
		);
		$cases['number: a good step with a NAN min']    = array(
			array(
				'type'  => 'number',
				'label' => 'N',
				'min'   => NAN,
				'step'  => 0.5,
			),
		);
		return $cases;
	}

	/**
	 * A step that is not above 0, or a min, max or step that is not a finite number, is refused with
	 * InvalidArgumentException, from the Schema as from the Field (issue 3, "Settled after the second
	 * review": limits).
	 *
	 * @dataProvider limits_refused
	 *
	 * @param array<string, mixed> $field The field.
	 */
	public function test_a_step_not_above_0_or_a_limit_not_finite_is_refused( array $field ): void {
		$this->expectException( InvalidArgumentException::class );
		self::flat( array( 'n' => $field ) );
	}

	/**
	 * A step above 0, however small, is accepted, and so are the largest finite limits: the edge of
	 * each rule, from the side that holds (issue 3, "Settled after the second review": limits).
	 */
	public function test_a_step_just_above_0_and_finite_limits_at_the_edge_are_accepted(): void {
		$fields = array(
			'smallest_step'    => array( 'step' => 5e-324 ),
			'smallest_normal'  => array( 'step' => PHP_FLOAT_MIN ),
			'one_int'          => array( 'step' => 1 ),
			'large_step'       => array( 'step' => PHP_FLOAT_MAX ),
			'widest_limits'    => array(
				'min' => -PHP_FLOAT_MAX,
				'max' => PHP_FLOAT_MAX,
			),
			'widest_int'       => array(
				'min' => PHP_INT_MIN,
				'max' => PHP_INT_MAX,
			),
			'all_three'        => array(
				'min'  => -0.5,
				'max'  => 0.5,
				'step' => 0.25,
			),
			'text_with_a_step' => array(
				'type' => 'text',
				'step' => 0.5,
			),
		);
		$built  = array();
		foreach ( $fields as $name => $keys ) {
			$built[ $name ] = $keys + array(
				'type'  => 'number',
				'label' => 'N',
			);
		}
		$schema = self::flat( $built );
		$this->assertSame( array_keys( $fields ), array_keys( $schema->fields() ) );
		$this->assertSame( 5e-324, $schema->fields()['smallest_step']->step );
		$this->assertSame( array( -PHP_FLOAT_MAX, PHP_FLOAT_MAX ), array( $schema->fields()['widest_limits']->min, $schema->fields()['widest_limits']->max ) );
	}

	/**
	 * A product reads a Field or a Section and does not build one: their constructors are marked
	 * internal, and Field::CHOICE_TYPES is gone (issue 3, "Settled after the first review": what a
	 * product may use).
	 */
	public function test_a_product_does_not_build_a_field_or_a_section(): void {
		foreach ( array( \MoodRing\V1\Field::class, \MoodRing\V1\Section::class ) as $class ) {
			$constructor = ( new \ReflectionClass( $class ) )->getConstructor();
			$this->assertNotNull( $constructor, $class );
			$this->assertMatchesRegularExpression( '/^\s*\*\s*@internal\b/m', (string) $constructor->getDocComment(), $class . "'s constructor is marked internal." );
		}
		$this->assertFalse( defined( \MoodRing\V1\Field::class . '::CHOICE_TYPES' ), 'Field::CHOICE_TYPES is removed.' );
	}

	/**
	 * Each invalid schema throws InvalidArgumentException (PR 23, "Invalid schemas" and "Names").
	 *
	 * @dataProvider invalid_schemas
	 *
	 * @param array<string, mixed> $schema The schema.
	 */
	public function test_an_invalid_schema_is_refused( array $schema ): void {
		$this->expectException( InvalidArgumentException::class );
		new Schema( $schema );
	}

	/**
	 * The names at the edge of the patterns are accepted: one letter, digits and underscores in a
	 * field name, and hyphens in a tab or section id.
	 */
	public function test_names_at_the_edge_of_the_pattern_are_accepted(): void {
		$schema = new Schema(
			array(
				'tabs' => array(
					'a-1' => array(
						'label'    => 'A',
						'sections' => array(
							'b-2_c' => array(
								'fields' => array(
									'x'     => array( 'label' => 'X' ),
									'y_2_z' => array(
										'type'  => 'number',
										'label' => 'Y',
										'min'   => 0.5,
										'max'   => 10,
										'step'  => 0.5,
									),
								),
							),
						),
					),
				),
			)
		);
		$this->assertSame( array( 'x', 'y_2_z' ), array_keys( $schema->fields( 'a-1' ) ) );
	}

	/**
	 * Options may be a callable that returns them (PR 23, "Field keys").
	 */
	public function test_options_may_come_from_a_callable(): void {
		$schema = self::flat(
			array(
				'pick' => array(
					'type'    => 'select',
					'label'   => 'Pick',
					'options' => static fn(): array => array(
						'x' => 'Ex',
						'y' => 'Why',
					),
				),
			)
		);
		$this->assertSame(
			array(
				'x' => 'Ex',
				'y' => 'Why',
			),
			$schema->fields()['pick']->options()
		);
	}

	/**
	 * A schema groups its sections into tabs, and a tab's fields are its own and no other tab's
	 * (decision 18).
	 */
	public function test_a_tab_holds_its_own_fields_and_no_other_tabs(): void {
		$schema = self::tabbed();
		$this->assertTrue( $schema->has_tabs() );
		$this->assertSame(
			array(
				'general' => 'General',
				'social'  => 'Social',
			),
			$schema->tabs()
		);
		$this->assertSame( array( 'site_name', 'enabled', 'count' ), array_keys( $schema->fields( 'general' ) ) );
		$this->assertSame( array( 'networks', 'handle' ), array_keys( $schema->fields( 'social' ) ) );
		$this->assertSame( array( 'one', 'two' ), array_keys( $schema->sections_of( 'general' ) ) );
	}

	/**
	 * An empty or unknown tab means the first one, for drawing (decision 18, settled 13 December).
	 */
	public function test_an_empty_or_unknown_tab_means_the_first(): void {
		$schema = self::tabbed();
		$this->assertSame( 'general', $schema->tab( '' ) );
		$this->assertSame( 'general', $schema->tab( 'nope' ) );
		$this->assertSame( 'social', $schema->tab( 'social' ) );
		$this->assertSame( array_keys( $schema->fields( 'general' ) ), array_keys( $schema->fields( 'nope' ) ) );
	}

	/**
	 * A schema with no tabs works as before: every field, whatever tab is asked for (decision 18).
	 */
	public function test_a_schema_without_tabs_ignores_the_tab(): void {
		$schema = self::flat( self::every_type() );
		$this->assertFalse( $schema->has_tabs() );
		$this->assertSame( array(), $schema->tabs() );
		$this->assertSame( array_keys( $schema->fields() ), array_keys( $schema->fields( 'anything' ) ) );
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
	 * A field's description or placeholder of only spaces is none, for every renderer: the field
	 * reads it as an empty string. Other words are kept as they are given, with the spaces around
	 * them, and 0 is a word (issue 27, "Carried from the reviews of #30", 8. Decision 33. Pull
	 * request 35, "How to use what changed").
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_a_fields_blank_description_or_placeholder_is_none( string $blank ): void {
		$read = static function ( array $extra ): array {
			$fields = self::flat( array_map( static fn ( array $field ): array => $field + $extra, self::every_type() ) )->fields();
			return array_map( static fn ( $field ): array => array( $field->description, $field->placeholder ), $fields );
		};
		foreach ( array( $blank, '' ) as $none ) {
			foreach ( $read(
				array(
					'description' => $none,
					'placeholder' => $none,
				)
			) as $name => $words ) {
				$this->assertSame( array( '', '' ), $words, $name );
			}
		}
		foreach ( $read(
			array(
				'description' => $blank . 'About' . $blank,
				'placeholder' => '0',
			)
		) as $name => $words ) {
			$this->assertSame( array( $blank . 'About' . $blank, '0' ), $words, $name );
		}
	}

	/**
	 * A choice whose label is empty or only spaces has its value as its label, as one whose label is
	 * not text has, from a list and from a callable. A label with words keeps them as given, 0
	 * included, and the choices keep their order (issue 34, "Settled", 3).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The label.
	 */
	public function test_a_choice_with_a_blank_label_has_its_value_as_its_label( string $blank ): void {
		$given = array(
			'b'     => 'Banana',
			'a'     => $blank,
			'empty' => '',
			0       => $blank,
			7       => $blank,
			'list'  => array( 'not text' ),
			'zero'  => '0',
			'kept'  => ' Kept ',
		);
		$want  = array(
			'b'     => 'Banana',
			'a'     => 'a',
			'empty' => 'empty',
			0       => '0',
			7       => '7',
			'list'  => 'list',
			'zero'  => '0',
			'kept'  => ' Kept ',
		);
		foreach ( array( 'select', 'multiselect', 'radio', 'pills' ) as $type ) {
			foreach ( array(
				'a list'     => $given,
				'a callable' => static fn (): array => $given,
			) as $from => $options ) {
				$schema = self::flat(
					array(
						'pick' => array(
							'type'    => $type,
							'label'   => 'Pick',
							'options' => $options,
						),
					)
				);
				$this->assertSame( $want, $schema->fields()['pick']->options(), "$type, from $from" );
			}
		}
	}
}
