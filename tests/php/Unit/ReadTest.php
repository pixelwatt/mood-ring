<?php
/**
 * Tests that hold reading a submission to brief MR-03, decision 18 and issue 3's settled answers.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use InvalidArgumentException;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\NativeRenderer;
use MoodRing\V1\Schema;
use MoodRing\V1\Values;
use PHPUnit\Framework\TestCase;

/**
 * A renderer reads a submission and returns clean values. Storing them is the product's job (spec,
 * PHP helpers).
 */
final class ReadTest extends TestCase {

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * Starts each test with nothing stored.
	 */
	protected function setUp(): void {
		$GLOBALS['moodring_test_stored'] = array();
	}

	/**
	 * Reads a submission.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $data   The whole submission.
	 * @param array<string, mixed> $args   The read() arguments.
	 * @return array<string, mixed>
	 */
	private static function read( Schema $schema, array $data, array $args = array() ): array {
		return ( new NativeRenderer() )->read( $schema, $data, $args );
	}

	/**
	 * Reads one field of a flat schema, sent as the given value.
	 *
	 * @param array<string, mixed> $field The field's schema.
	 * @param mixed                $sent  What the browser sent, or the absence of it.
	 * @param bool                 $send  Whether it was sent at all.
	 * @return mixed
	 */
	private static function one( array $field, $sent, bool $send = true ) {
		$data = array( '_tab' => '' );
		if ( $send ) {
			$data['f'] = $sent;
		}
		$read = self::read( SchemaTest::flat( array( 'f' => $field ) ), array( 'moodring' => $data ) );
		return $read['values']['f'];
	}

	/**
	 * A number field from 1 to 10.
	 *
	 * @param array<string, mixed> $extra More keys.
	 * @return array<string, mixed>
	 */
	private static function number( array $extra = array() ): array {
		return array_merge(
			array(
				'type'  => 'number',
				'label' => 'N',
				'min'   => 1,
				'max'   => 10,
			),
			$extra
		);
	}

	/**
	 * Reading returns every field of the tab named in the form, and nothing else: no key the schema
	 * does not name, no field of another tab, and not the form's own keys (brief MR-03, eighth rule.
	 * Decision 18).
	 */
	public function test_reading_returns_only_the_fields_of_the_tab_read(): void {
		$schema = SchemaTest::tabbed();
		$read   = self::read(
			$schema,
			array(
				'example' => array(
					'_tab'      => 'social',
					'_inherit'  => array( 'handle' => '1' ),
					'handle'    => 'acme',
					'site_name' => 'Belongs to general',
					'evil'      => 'Not in the schema',
					'networks'  => array( 'fb' ),
				),
				'other'   => array( 'handle' => 'Another form' ),
			),
			array( 'name' => 'example' )
		);
		$this->assertSame( 'social', $read['tab'] );
		$this->assertSame(
			array(
				'networks' => array( 'fb' ),
				'handle'   => 'acme',
			),
			$read['values']
		);
	}

	/**
	 * A field the browser did not send reads back as its type's empty value, so every field of the
	 * tab is there (decision 18).
	 */
	public function test_a_field_not_sent_reads_back_as_its_empty_value(): void {
		$read = self::read( SchemaTest::flat( SchemaTest::every_type() ), array( 'moodring' => array( '_tab' => '' ) ) );
		$this->assertSame( '', $read['tab'] );
		$this->assertSame(
			array(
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
			$read['values']
		);
	}

	/**
	 * A field's default is for drawing: a field not sent reads back as empty, not as its default.
	 */
	public function test_a_field_not_sent_does_not_read_back_as_its_default(): void {
		$this->assertFalse(
			self::one(
				array(
					'type'    => 'toggle',
					'label'   => 'T',
					'default' => true,
				),
				null,
				false
			)
		);
		$this->assertSame(
			'',
			self::one(
				array(
					'label'   => 'X',
					'default' => 'Hello',
				),
				null,
				false
			)
		);
	}

	/**
	 * The tab is read from the form's hidden field, not from an argument. When the field is missing,
	 * not a string, or names no tab of the schema, nothing is read (issue 3, "Settled after the
	 * build").
	 *
	 * @return array<string, array{0: bool, 1: array<string, mixed>}>
	 */
	public static function submissions_that_read_nothing(): array {
		return array(
			'tabs: the field is missing'          => array( true, array( 'example' => array( 'site_name' => 'x' ) ) ),
			'tabs: an unknown tab'                => array(
				true,
				array(
					'example' => array(
						'_tab'      => 'nope',
						'site_name' => 'x',
					),
				),
			),
			'tabs: an empty tab'                  => array(
				true,
				array(
					'example' => array(
						'_tab'      => '',
						'site_name' => 'x',
					),
				),
			),
			'tabs: a tab id that differs in case' => array(
				true,
				array(
					'example' => array(
						'_tab'      => 'General',
						'site_name' => 'x',
					),
				),
			),
			'tabs: a tab id with a newline'       => array(
				true,
				array(
					'example' => array(
						'_tab'      => "general\n",
						'site_name' => 'x',
					),
				),
			),
			'tabs: the field is a list'           => array(
				true,
				array(
					'example' => array(
						'_tab'      => array( 'general' ),
						'site_name' => 'x',
					),
				),
			),
			'tabs: nothing under the form name'   => array( true, array( 'other' => array( '_tab' => 'general' ) ) ),
			'tabs: the form name is not an array' => array( true, array( 'example' => 'general' ) ),
			'tabs: an empty submission'           => array( true, array() ),
			'flat: the field is missing'          => array( false, array( 'example' => array( 'site_name' => 'x' ) ) ),
			'flat: a tab is named'                => array(
				false,
				array(
					'example' => array(
						'_tab'      => 'main',
						'site_name' => 'x',
					),
				),
			),
			'flat: an empty submission'           => array( false, array() ),
		);
	}

	/**
	 * Nothing is read: no tab, no values and no inherit flags, so merging leaves what is stored.
	 *
	 * @dataProvider submissions_that_read_nothing
	 *
	 * @param bool                 $tabs Whether the schema has tabs.
	 * @param array<string, mixed> $data The submission.
	 */
	public function test_a_submission_that_names_no_tab_reads_nothing( bool $tabs, array $data ): void {
		$schema = $tabs ? SchemaTest::tabbed() : SchemaTest::flat( array( 'site_name' => array( 'label' => 'Site' ) ) );
		$read   = self::read(
			$schema,
			$data,
			array(
				'name'        => 'example',
				'inheritable' => array(
					'site_name' => 'Use the network default',
					'handle'    => 'Use the network default',
				),
			)
		);
		$this->assertNull( $read['tab'] );
		$this->assertSame( array(), $read['values'] );
		$this->assertSame( array(), $read['inherit'] );
		$stored = array(
			'site_name' => 'Kept',
			'enabled'   => true,
		);
		$this->assertSame( $stored, Values::merge( $stored, $read['values'] ) );
	}

	/**
	 * A tab passed to read() is ignored: the form decides (PR 23, "Choices the spec did not make").
	 */
	public function test_a_tab_argument_does_not_override_the_form(): void {
		$schema = SchemaTest::tabbed();
		$data   = array(
			'example' => array(
				'_tab'   => 'social',
				'handle' => 'acme',
			),
		);
		$read   = self::read(
			$schema,
			$data,
			array(
				'name' => 'example',
				'tab'  => 'general',
			)
		);
		$this->assertSame( 'social', $read['tab'] );
		$this->assertSame( array( 'networks', 'handle' ), array_keys( $read['values'] ) );

		$none = self::read(
			$schema,
			array( 'example' => array( 'handle' => 'acme' ) ),
			array(
				'name' => 'example',
				'tab'  => 'social',
			)
		);
		$this->assertNull( $none['tab'], 'An argument does not stand in for a missing field.' );
	}

	/**
	 * The submission is read under the form's name, moodring by default, and a name that is not
	 * letters, digits, - and _ is refused.
	 */
	public function test_reading_looks_under_the_form_name(): void {
		$schema = SchemaTest::flat( array( 'site' => array( 'label' => 'Site' ) ) );
		$data   = array(
			'moodring' => array(
				'_tab' => '',
				'site' => 'Default name',
			),
			'mine'     => array(
				'_tab' => '',
				'site' => 'My name',
			),
		);
		$this->assertSame( 'Default name', self::read( $schema, $data )['values']['site'] );
		$this->assertSame( 'My name', self::read( $schema, $data, array( 'name' => 'mine' ) )['values']['site'] );
		$this->expectException( InvalidArgumentException::class );
		self::read( $schema, $data, array( 'name' => 'a[b]' ) );
	}

	/**
	 * Reading returns an inherit flag for each field of the tab read that inheritable lists, true for
	 * a box that was ticked and false for one that was not, and no other key: not for a field it
	 * does not list, a field of another tab, or a key the schema does not name (issue 3, answer 3,
	 * and "Settled after the first review": inherit flags).
	 */
	public function test_reading_returns_which_fields_were_set_to_inherit(): void {
		$read = self::read(
			SchemaTest::tabbed(),
			array(
				'example' => array(
					'_tab'     => 'general',
					'_inherit' => array(
						'count'     => '1',
						'enabled'   => '1',
						'handle'    => '1',
						'evil'      => '1',
						'site_name' => '1',
					),
				),
			),
			array(
				'name'        => 'example',
				'inheritable' => array(
					'site_name' => 'Use the network default',
					'count'     => 'Use the network default',
					'enabled'   => '',
					'handle'    => 'Use the network default',
					'evil'      => 'Use the network default',
				),
			)
		);
		$this->assertSame(
			array(
				'count'     => true,
				'site_name' => true,
			),
			self::sorted( $read['inherit'] ),
			'enabled is listed with an empty label, handle is on another tab, evil is no field.'
		);
		$this->assertSame( array( 'site_name', 'enabled', 'count' ), array_keys( $read['values'] ) );
	}

	/**
	 * An array's keys in a fixed order, so a test does not hold an order nobody promised.
	 *
	 * @param array<string, mixed> $keyed The array.
	 * @return array<string, mixed>
	 */
	private static function sorted( array $keyed ): array {
		ksort( $keyed );
		return $keyed;
	}

	/**
	 * What inheritable lists decides which flags are read, whatever the request sends: a field it
	 * does not list, or lists with an empty label or one that is not a string, has no flag, as it has
	 * no box when drawn. A listed field whose box was not sent reads false (issue 3, "Settled after
	 * the first review": inherit flags).
	 *
	 * @return array<string, array{0: mixed, 1: mixed, 2: array<string, bool>}>
	 */
	public static function inherit_flags(): array {
		$all = array(
			'site_name' => '1',
			'enabled'   => '1',
			'count'     => '1',
		);
		return array(
			'no inheritable'                   => array( null, $all, array() ),
			'an empty inheritable'             => array( array(), $all, array() ),
			'one listed, ticked'               => array( array( 'count' => 'Use it' ), $all, array( 'count' => true ) ),
			'one listed, not sent'             => array( array( 'count' => 'Use it' ), array( 'site_name' => '1' ), array( 'count' => false ) ),
			'one listed, nothing sent'         => array( array( 'count' => 'Use it' ), null, array( 'count' => false ) ),
			'one listed, _inherit is a string' => array( array( 'count' => 'Use it' ), 'count', array( 'count' => false ) ),
			'a label that is empty'            => array(
				array(
					'count'   => '',
					'enabled' => 'Use it',
				),
				$all,
				array( 'enabled' => true ),
			),
			'a label that is not a string'     => array(
				array(
					'count'     => true,
					'site_name' => array( 'Use it' ),
					'enabled'   => 1,
				),
				$all,
				array(),
			),
			'a listed field of another tab'    => array( array( 'handle' => 'Use it' ), array( 'handle' => '1' ), array() ),
		);
	}

	/**
	 * Each case reads the flags it lists.
	 *
	 * @dataProvider inherit_flags
	 *
	 * @param mixed               $inheritable The inheritable argument, or null for none.
	 * @param mixed               $sent        What was sent under _inherit, or null for nothing.
	 * @param array<string, bool> $want        The flags read.
	 */
	public function test_only_the_fields_inheritable_lists_have_a_flag( $inheritable, $sent, array $want ): void {
		$data = array( '_tab' => 'general' );
		if ( null !== $sent ) {
			$data['_inherit'] = $sent;
		}
		$args = array( 'name' => 'example' );
		if ( null !== $inheritable ) {
			$args['inheritable'] = $inheritable;
		}
		$read = self::read( SchemaTest::tabbed(), array( 'example' => $data ), $args );
		$this->assertSame( $want, self::sorted( $read['inherit'] ) );
	}

	/**
	 * Reading takes inheritable as render() does: the fields that have a box drawn are the fields that
	 * have a flag read, and each flag is the box as it was sent.
	 */
	public function test_the_flags_read_are_the_boxes_drawn(): void {
		$schema      = SchemaTest::tabbed();
		$inheritable = array(
			'site_name' => 'Use the network default',
			'enabled'   => '',
			'count'     => 'Use the network default',
			'handle'    => 'Use the network default',
		);
		$form        = Form::draw(
			$schema,
			array(
				'name'        => 'example',
				'tab'         => 'general',
				'inherited'   => array( 'count' => 'Inherited from the network' ),
				'inheritable' => $inheritable,
			)
		);
		$boxes       = array();
		foreach ( $form->all( '//input[starts-with(@name, "example[_inherit][")]' ) as $box ) {
			$boxes[ substr( $box->getAttribute( 'name' ), strlen( 'example[_inherit][' ), -1 ) ] = $box->hasAttribute( 'checked' );
		}
		$read = self::read(
			$schema,
			$form->submit(),
			array(
				'name'        => 'example',
				'inheritable' => $inheritable,
			)
		);
		$this->assertSame(
			array(
				'count'     => true,
				'site_name' => false,
			),
			self::sorted( $boxes )
		);
		$this->assertSame( self::sorted( $boxes ), self::sorted( $read['inherit'] ) );
	}

	/**
	 * What a box may be sent as. Only the string 1, the value the renderer prints, is ticked; anything
	 * else, 0, an empty value, and the integer 1 or true included, is not (issue 3, "Settled after
	 * the second round of tests" for the inherit box, and "Settled after the second review" for a
	 * toggle and a checkbox. Second review of PR 23, follow-up 3, for a value that is not a string).
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function box_values(): array {
		return array(
			'one'              => array( '1', true ),
			'zero'             => array( '0', false ),
			'empty'            => array( '', false ),
			'00'               => array( '00', false ),
			'01'               => array( '01', false ),
			'1.0'              => array( '1.0', false ),
			'+1'               => array( '+1', false ),
			'minus one'        => array( '-1', false ),
			'two'              => array( '2', false ),
			'a space before 1' => array( ' 1', false ),
			'a space after 1'  => array( '1 ', false ),
			'1 and a newline'  => array( "1\n", false ),
			'on'               => array( 'on', false ),
			'the word true'    => array( 'true', false ),
			'yes'              => array( 'yes', false ),
			'a space'          => array( ' ', false ),
			'an array of 1'    => array( array( '1' ), false ),
			'an empty array'   => array( array(), false ),
			'the integer 1'    => array( 1, false ),
			'the float 1.0'    => array( 1.0, false ),
			'true'             => array( true, false ),
			'the integer 0'    => array( 0, false ),
			'false'            => array( false, false ),
			'null'             => array( null, false ),
		);
	}

	/**
	 * An inherit box is ticked only when it is sent as 1, and the box the renderer draws sends 1.
	 *
	 * @dataProvider box_values
	 *
	 * @param mixed $sent   What the box was sent as.
	 * @param bool  $ticked Whether it reads as ticked.
	 */
	public function test_an_inherit_box_is_ticked_only_when_sent_as_1( $sent, bool $ticked ): void {
		$inheritable = array(
			'count'     => 'Use the network default',
			'site_name' => 'Use the network default',
		);
		$box         = Form::draw(
			SchemaTest::tabbed(),
			array(
				'name'        => 'example',
				'tab'         => 'general',
				'inheritable' => $inheritable,
			)
		)->all( '//input[@name="example[_inherit][count]"]' );
		$this->assertCount( 1, $box );
		$this->assertSame( '1', $box[0]->getAttribute( 'value' ), 'The box the renderer draws sends 1.' );

		$read = self::read(
			SchemaTest::tabbed(),
			array(
				'example' => array(
					'_tab'     => 'general',
					'_inherit' => array(
						'count'     => $sent,
						'site_name' => '1',
					),
				),
			),
			array(
				'name'        => 'example',
				'inheritable' => $inheritable,
			)
		);
		$this->assertSame(
			array(
				'count'     => $ticked,
				'site_name' => true,
			),
			self::sorted( $read['inherit'] )
		);
	}

	/**
	 * A toggle or a checkbox is on only when it is sent as 1, the value the drawn control sends, and
	 * off for anything else, and when it is not sent at all (issue 3, answer 4, and "Settled after
	 * the second review").
	 *
	 * @dataProvider box_values
	 *
	 * @param mixed $sent What the control was sent as.
	 * @param bool  $on   Whether it reads as on.
	 */
	public function test_a_toggle_or_checkbox_is_on_only_when_sent_as_1( $sent, bool $on ): void {
		foreach ( array( 'toggle', 'checkbox' ) as $type ) {
			$field   = array(
				'type'  => $type,
				'label' => 'B',
			);
			$control = Form::draw( SchemaTest::flat( array( 'f' => $field ) ) )->control( 'f' );
			$this->assertSame( '1', $control->getAttribute( 'value' ), $type . ': the control drawn sends 1.' );
			$this->assertSame( $on, self::one( $field, $sent ), $type . ' sent as ' . var_export( $sent, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			$this->assertFalse( self::one( $field, null, false ), $type . ' not sent.' );
		}
	}

	/**
	 * Text is cleaned as a single line, and a textarea keeps its line breaks: each is cleaned for its
	 * own type (brief MR-03, eighth rule).
	 */
	public function test_text_and_textarea_are_each_cleaned_for_their_type(): void {
		$sent = "  First <b>bold</b>\nSecond\tline  ";
		$this->assertSame( sanitize_text_field( $sent ), self::one( array( 'label' => 'X' ), $sent ) );
		$this->assertSame(
			sanitize_textarea_field( $sent ),
			self::one(
				array(
					'type'  => 'textarea',
					'label' => 'X',
				),
				$sent
			)
		);
		$this->assertNotSame( sanitize_text_field( $sent ), sanitize_textarea_field( $sent ), 'The stand-ins differ, so the test can tell them apart.' );
		$this->assertSame( '', self::one( array( 'label' => 'X' ), array( 'a', 'b' ) ), 'A list sent for text reads back as empty text.' );
	}

	/**
	 * A number reads back as int or float, clamped to min and max at the edge and just past it, and
	 * as null when empty or not a finite number (issue 3, answer 6).
	 *
	 * @return array<string, array{0: mixed, 1: int|float|null, 2?: array<string, mixed>}>
	 */
	public static function numbers(): array {
		return array(
			'inside the limits'       => array( '5', 5 ),
			'a decimal'               => array( '5.5', 5.5 ),
			'exactly at min'          => array( '1', 1 ),
			'just under min'          => array( '0.99', 1 ),
			'far under min'           => array( '-40', 1 ),
			'exactly at max'          => array( '10', 10 ),
			'just over max'           => array( '10.01', 10 ),
			'far over max'            => array( '1e6', 10 ),
			'empty'                   => array( '', null ),
			'not a number'            => array( 'twelve', null ),
			'a number then words'     => array( '5 apples', null ),
			'infinite'                => array( '1e999', null ),
			'a list'                  => array( array( '5' ), null ),
			'no limits, negative'     => array( '-3', -3, array( 'min' => null ) ),
			'a float min, just under' => array(
				'0.4',
				0.5,
				array(
					'min' => 0.5,
					'max' => 2.5,
				),
			),
			'a float max, just over'  => array(
				'2.6',
				2.5,
				array(
					'min' => 0.5,
					'max' => 2.5,
				),
			),
		);
	}

	/**
	 * Each number reads back as expected.
	 *
	 * @dataProvider numbers
	 *
	 * @param mixed                $sent  What was sent.
	 * @param int|float|null       $want  What reads back.
	 * @param array<string, mixed> $extra Changes to the field.
	 */
	public function test_a_number_is_a_number_within_its_limits_or_null( $sent, $want, array $extra = array() ): void {
		$field = self::number( $extra );
		if ( array_key_exists( 'min', $extra ) && null === $extra['min'] ) {
			$field = array(
				'type'  => 'number',
				'label' => 'N',
			);
		}
		$got = self::one( $field, $sent );
		$this->assertSame( $want, $got, var_export( $sent, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	}

	/**
	 * A select, radio or pills field reads back as one of its choices, as a string, and anything
	 * else as empty (brief MR-03, eighth rule. Issue 3, answer 5).
	 */
	public function test_a_single_choice_reads_back_as_one_of_its_choices(): void {
		foreach ( array( 'select', 'radio', 'pills' ) as $type ) {
			$field = array(
				'type'    => $type,
				'label'   => 'C',
				'options' => array(
					'a' => 'A',
					2   => 'Two',
				),
			);
			$this->assertSame( 'a', self::one( $field, 'a' ), $type );
			$this->assertSame( '2', self::one( $field, '2' ), $type . ': a numeric choice reads back as a string.' );
			$this->assertSame( '', self::one( $field, 'z' ), $type . ': not a choice.' );
			$this->assertSame( '', self::one( $field, 'A' ), $type . ': a label is not a choice.' );
			$this->assertSame( '', self::one( $field, array( 'a' ) ), $type . ': a list is not one choice.' );
			$field['options'] = static fn(): array => array( 'x' => 'X' );
			$this->assertSame( 'x', self::one( $field, 'x' ), $type . ': choices from a callable.' );
			$this->assertSame( '', self::one( $field, 'a' ), $type . ': choices from a callable.' );
		}
	}

	/**
	 * A choice is read back only when it is exactly one of the choices: a string that PHP would call
	 * equal to a numeric choice, such as 02 or 2.0, or one with a space, is not a choice. For select,
	 * radio, pills and multiselect (brief MR-03, eighth rule. Review of PR 23, finding 6).
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function near_choices(): array {
		$near = array();
		// phpcs:ignore PHPCompatibility.Miscellaneous.ValidIntegers.HexNumericStringFound -- Sent as a string, to show it is not the choice 2.
		foreach ( array( '02', '2.0', ' 2', '2 ', '+2', '2e0', '0x2', "2\n", 'a ', ' a', "a\n", 'A', '0a' ) as $sent ) {
			$near[ var_export( $sent, true ) ] = array( $sent ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
		return $near;
	}

	/**
	 * Each near choice reads back as no choice.
	 *
	 * @dataProvider near_choices
	 *
	 * @param string $sent What was sent.
	 */
	public function test_a_choice_must_be_exactly_one_of_the_choices( string $sent ): void {
		$options = array(
			'a' => 'A',
			2   => 'Two',
			0   => 'Zero',
		);
		foreach ( array( 'select', 'radio', 'pills' ) as $type ) {
			$field = array(
				'type'    => $type,
				'label'   => 'C',
				'options' => $options,
			);
			$this->assertSame( '', self::one( $field, $sent ), $type );
			$this->assertSame( '2', self::one( $field, '2' ), $type . ': the choice itself is read.' );
		}
		$field = array(
			'type'    => 'multiselect',
			'label'   => 'M',
			'options' => $options,
		);
		$this->assertSame( array(), self::one( $field, array( $sent ) ), 'multiselect' );
		$this->assertSame( array( 'a', '2' ), self::one( $field, array( $sent, '2', 'a' ) ), 'multiselect: the choices themselves are read.' );
	}

	/**
	 * A multiselect reads back as a list of its choices, in the schema's order, without repeats or
	 * anything that is not a choice (issue 3, answer 4).
	 */
	public function test_a_multiselect_reads_back_as_a_list_of_its_choices(): void {
		$field = array(
			'type'    => 'multiselect',
			'label'   => 'M',
			'options' => array(
				'a' => 'A',
				'b' => 'B',
				3   => 'Three',
			),
		);
		$this->assertSame( array( 'a', '3' ), self::one( $field, array( '3', 'a', 'z', 'a', array( 'b' ) ) ) );
		$this->assertSame(
			array( 'a', 'b', '3' ),
			self::one(
				$field,
				array(
					'b' => 'b',
					'x' => 'a',
					'y' => '3',
				)
			)
		);
		$this->assertSame( array(), self::one( $field, array() ) );
		$this->assertSame( array(), self::one( $field, 'a' ), 'One string is not a list.' );
	}

	/**
	 * What a browser sends from the form as drawn reads back as the values it was drawn with, for
	 * every type, so the names render() prints are the names read() reads.
	 */
	public function test_a_form_as_drawn_reads_back_as_its_values(): void {
		$fields              = SchemaTest::every_type();
		$fields['f_number'] += array(
			'min' => 0,
			'max' => 100,
		);
		$schema              = SchemaTest::flat( $fields );
		$values              = array(
			'f_toggle'      => true,
			'f_text'        => 'Acme & Sons <Ltd>',
			'f_textarea'    => "One\nTwo",
			'f_number'      => 42,
			'f_select'      => 'b',
			'f_multiselect' => array( 'a', 'b' ),
			'f_checkbox'    => true,
			'f_radio'       => 'b',
			'f_pills'       => 'a',
		);
		$form                = Form::draw(
			$schema,
			array(
				'name'   => 'example',
				'values' => $values,
			)
		);
		$read                = self::read( $schema, $form->submit(), array( 'name' => 'example' ) );
		$this->assertSame( '', $read['tab'] );
		$values['f_text'] = sanitize_text_field( $values['f_text'] );
		$this->assertSame( $values, $read['values'] );

		$changed = $form->submit(
			array(
				'f_toggle'      => false,
				'f_checkbox'    => false,
				'f_multiselect' => array(),
				'f_number'      => '',
			)
		);
		$read    = self::read( $schema, $changed, array( 'name' => 'example' ) );
		$this->assertFalse( $read['values']['f_toggle'], 'An unticked box is not sent, and reads back as false.' );
		$this->assertFalse( $read['values']['f_checkbox'] );
		$this->assertSame( array(), $read['values']['f_multiselect'] );
		$this->assertNull( $read['values']['f_number'] );
	}

	/**
	 * A tabbed form as drawn reads back as the tab it drew, with the inherit box it drew.
	 */
	public function test_a_tabbed_form_as_drawn_reads_back_as_its_tab(): void {
		$schema = SchemaTest::tabbed();
		$form   = Form::draw(
			$schema,
			array(
				'name'        => 'example',
				'tab'         => 'social',
				'values'      => array( 'handle' => 'acme' ),
				'inherited'   => array( 'handle' => 'Inherited from the network' ),
				'inheritable' => array( 'handle' => 'Use the network default' ),
			)
		);
		$read   = self::read(
			$schema,
			$form->submit(),
			array(
				'name'        => 'example',
				'inheritable' => array( 'handle' => 'Use the network default' ),
			)
		);
		$this->assertSame( 'social', $read['tab'] );
		$this->assertSame(
			array(
				'networks' => array(),
				'handle'   => 'acme',
			),
			$read['values']
		);
		$this->assertSame( array( 'handle' => true ), $read['inherit'], 'A flag only for the field that has a box.' );
	}

	/**
	 * Merging lays one tab's values over what is stored: a key read wins, even when it is false or
	 * null, and every other stored key is kept (decision 18).
	 */
	public function test_merging_lays_one_tabs_values_over_what_is_stored(): void {
		$stored = array(
			'site_name' => 'Old',
			'enabled'   => true,
			'count'     => 5,
			'handle'    => 'other tab',
		);
		$merged = Values::merge(
			$stored,
			array(
				'site_name' => 'New',
				'enabled'   => false,
				'count'     => null,
			)
		);
		$this->assertSame(
			array(
				'site_name' => 'New',
				'enabled'   => false,
				'count'     => null,
				'handle'    => 'other tab',
			),
			$merged
		);
		$this->assertSame( array( 'a' => 1 ), Values::merge( array(), array( 'a' => 1 ) ) );
		$this->assertSame(
			array( 'list' => array( 'b' ) ),
			Values::merge( array( 'list' => array( 'a', 'c' ) ), array( 'list' => array( 'b' ) ) ),
			'A list read replaces the stored list, and is not merged into it.'
		);
	}

	/**
	 * The renderer stores nothing: drawing, reading and merging call none of WordPress's functions
	 * that store (brief MR-03, ninth rule).
	 */
	public function test_the_renderer_stores_nothing(): void {
		$schema = SchemaTest::tabbed();
		$form   = Form::draw(
			$schema,
			array(
				'name'        => 'example',
				'inheritable' => array( 'site_name' => 'Use the network default' ),
			)
		);
		$read   = self::read( $schema, $form->submit( array( 'site_name' => 'New' ) ), array( 'name' => 'example' ) );
		$this->assertSame( 'New', Values::merge( array( 'site_name' => 'Old' ), $read['values'] )['site_name'] );
		$this->assertSame( 'New', $read['values']['site_name'] );
		$this->assertSame( array(), $GLOBALS['moodring_test_stored'] );
	}

	/**
	 * The files that draw, read and merge: the renderer and everything it builds on.
	 */
	private const RENDERER_FILES = array( 'NativeRenderer.php', 'Renderer.php', 'Schema.php', 'Field.php', 'Section.php', 'Values.php', 'I18n.php', 'Markup.php' );

	/**
	 * Mood Ring's own classes, which the renderer's code may build and call.
	 */
	private const OWN_CLASSES = array( 'NativeRenderer', 'Renderer', 'Schema', 'Field', 'Section', 'Values', 'I18n', 'Markup', 'self', 'static' );

	/**
	 * The functions the renderer's code may call: PHP's own that work on values and nothing else,
	 * and WordPress's escaping and sanitizing. None of them stores, writes or reaches a database.
	 */
	private const CALLS_THAT_STORE_NOTHING = array(
		// Arrays.
		'array_fill_keys',
		'array_filter',
		'array_flip',
		'array_intersect',
		'array_intersect_key',
		'array_is_list',
		'array_key_exists',
		'array_key_first',
		'array_keys',
		'array_map',
		'array_merge',
		'array_replace',
		'array_search',
		'array_slice',
		'array_unique',
		'array_values',
		'count',
		'in_array',
		'iterator_to_array',
		// Types and numbers.
		'abs',
		'floatval',
		'intval',
		'is_array',
		'is_bool',
		'is_callable',
		'is_finite',
		'is_float',
		'is_int',
		'is_iterable',
		'is_nan',
		'is_numeric',
		'is_object',
		'is_scalar',
		'is_string',
		'max',
		'min',
		'round',
		'strval',
		'gettype',
		'get_debug_type',
		// Strings.
		'explode',
		'implode',
		'ltrim',
		'number_format',
		'preg_match',
		'preg_quote',
		'preg_replace',
		'preg_split',
		'rtrim',
		'sprintf',
		'str_contains',
		'str_ends_with',
		'str_repeat',
		'str_replace',
		'str_starts_with',
		'strlen',
		'strtolower',
		'substr',
		'trim',
		'ucfirst',
		'var_export',
		// Printing and calling a product's callable.
		'call_user_func',
		'printf',
		// WordPress: escaping and sanitizing only.
		'esc_attr',
		'esc_html',
		'esc_textarea',
		'sanitize_text_field',
		'sanitize_textarea_field',
	);

	/**
	 * The renderer's code stores nothing that the stand-ins cannot see: no global, no $wpdb, no file,
	 * no class but Mood Ring's own, and no function call outside a short list that works on values
	 * and nothing else. Read over every token of every file the renderer is built from, so a store by
	 * a means no test names fails here (brief MR-03, ninth rule. Review of PR 23, finding 5).
	 *
	 * What it leaves out: a callable the product gives for options is the product's code, and is
	 * called. A variable function such as $f() is refused, so the only way to call one is
	 * call_user_func(), whose argument this cannot read. The stand-ins that record a store, above,
	 * see a call made that way to any of WordPress's storing functions.
	 */
	public function test_the_renderers_code_calls_nothing_that_stores(): void {
		$methods = array();
		foreach ( array( 'NativeRenderer', 'Schema', 'Field', 'Section', 'Values', 'I18n', 'Renderer', 'Markup' ) as $class ) {
			foreach ( ( new \ReflectionClass( 'MoodRing\\V1\\' . $class ) )->getMethods() as $method ) {
				$methods[] = strtolower( $method->getName() );
			}
		}
		$skip = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$read = 0;
		foreach ( self::RENDERER_FILES as $file ) {
			$path   = dirname( __DIR__, 3 ) . '/src/' . $file;
			$tokens = array_values( array_filter( token_get_all( (string) file_get_contents( $path ) ), static fn( $t ): bool => ! is_array( $t ) || ! in_array( $t[0], $skip, true ) ) );
			foreach ( $tokens as $i => $token ) {
				++$read;
				$text     = is_array( $token ) ? $token[1] : $token;
				$previous = $tokens[ $i - 1 ] ?? null;
				$next     = $tokens[ $i + 1 ] ?? null;
				$before   = is_array( $previous ) ? $previous[0] : $previous;
				$opens    = '(' === $next;
				$where    = $file . ' line ' . ( is_array( $token ) ? $token[2] : '?' ) . ': ' . $text;

				$this->assertNotSame( '`', $text, $where . ' runs a shell command.' );
				$this->assertFalse( $opens && in_array( $text, array( ')', '}', ']' ), true ), $where . ' calls what an expression returns.' );
				if ( ! is_array( $token ) ) {
					continue;
				}
				$this->assertNotContains( $token[0], array( T_GLOBAL, T_EVAL, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE ), $where . ' reaches outside the renderer.' );
				if ( T_VARIABLE === $token[0] ) {
					$this->assertNotContains( strtolower( $token[1] ), array( '$wpdb', '$globals', '$_post', '$_get', '$_request', '$_cookie', '$_server', '$_files', '$_session', '$_env' ), $where . ' reads a global.' );
					$this->assertFalse( $opens, $where . ' is called by a name held in a variable.' );
					$this->assertNotSame( T_NEW, $before, $where . ' builds a class named at run time.' );
					$this->assertNotSame( T_DOUBLE_COLON, is_array( $next ) ? $next[0] : $next, $where . ' calls a class named at run time.' );
					continue;
				}
				if ( ! in_array( $token[0], array( T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED ), true ) ) {
					continue;
				}
				$name = strtolower( ltrim( $token[1], '\\' ) );
				if ( T_NEW === $before || T_DOUBLE_COLON === ( is_array( $next ) ? $next[0] : $next ) ) {
					$this->assertContains( $token[1], array_merge( self::OWN_CLASSES, array( 'InvalidArgumentException', '\\InvalidArgumentException' ) ), $where . ' is not one of Mood Ring\'s classes.' );
					continue;
				}
				if ( ! $opens || T_FUNCTION === $before || T_CONST === $before ) {
					continue;
				}
				if ( in_array( $before, array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON ), true ) ) {
					$this->assertContains( $name, $methods, $where . ' is not a method of Mood Ring\'s classes.' );
					continue;
				}
				$this->assertContains( $name, self::CALLS_THAT_STORE_NOTHING, $where . ' is not a call known to store nothing.' );
			}
		}
		$this->assertGreaterThan( 1000, $read, 'The files were read.' );
	}

	/**
	 * The stand-in that records a store does record one, so the test above can fail.
	 */
	public function test_the_stand_in_for_storing_records_a_call(): void {
		update_option( 'x', 1 );
		$this->assertSame( array( 'update_option' ), $GLOBALS['moodring_test_stored'] );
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
	 * An inheritable label of only spaces counts as none when reading, as it does when drawing: the
	 * field has no inherit flag, whatever the request sends, and the fields that have one are the
	 * fields that have a box. A label of 0 is one (issue 34, "Settled", 2).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The label.
	 */
	public function test_a_blank_inheritable_label_has_no_flag( string $blank ): void {
		$schema = SchemaTest::flat( SchemaTest::every_type() );
		$fields = array_keys( SchemaTest::every_type() );
		$sent   = array(
			'moodring' => array(
				'_tab'     => '',
				'_inherit' => array_fill_keys( $fields, '1' ),
			),
		);
		$read   = self::read( $schema, $sent, array( 'inheritable' => array_fill_keys( $fields, $blank ) ) );
		$this->assertSame( array(), $read['inherit'], 'No field has a flag.' );
		$this->assertSame( $fields, array_keys( $read['values'] ), 'Every field is still read.' );

		$inheritable = array(
			'f_text'   => $blank,
			'f_number' => $blank . 'Use it' . $blank,
			'f_toggle' => '0',
			'f_radio'  => '',
		);
		$this->assertSame(
			array(
				'f_number' => true,
				'f_toggle' => true,
			),
			self::sorted( self::read( $schema, $sent, array( 'inheritable' => $inheritable ) )['inherit'] )
		);
		$form  = Form::draw( $schema, array( 'inheritable' => $inheritable ) );
		$boxes = array_map( static fn ( \DOMElement $box ): string => $box->getAttribute( 'name' ), $form->all( '//input[contains(@name, "[_inherit]")]' ) );
		sort( $boxes );
		$this->assertSame( array( 'moodring[_inherit][f_number]', 'moodring[_inherit][f_toggle]' ), $boxes, 'The boxes drawn are the flags read.' );
	}

	/**
	 * Reading accepts every choice the schema lists, drawn or not: a choice left out for having no
	 * words and no value is still read, and one that shows its value for want of a label is read as
	 * any other. A value the schema does not list is not, though it is blank too (issue 34, "Settled
	 * after the build", 2. Decision 25).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The label.
	 */
	public function test_every_choice_the_schema_lists_is_read_whether_or_not_it_is_drawn( string $blank ): void {
		$options = array(
			'a' => $blank,
			''  => $blank,
			' ' => $blank,
			'b' => 'Banana',
		);
		foreach ( array( 'select', 'radio', 'pills' ) as $type ) {
			$field = array(
				'type'    => $type,
				'label'   => 'C',
				'options' => $options,
			);
			foreach ( array( 'a', '', ' ', 'b' ) as $value ) {
				$this->assertSame( $value, self::one( $field, $value ), $type . ' reads ' . (string) json_encode( $value ) );
			}
			$this->assertSame( '', self::one( $field, '  ' ), $type . ': two spaces are not a choice.' );
		}
		$field = array(
			'type'    => 'multiselect',
			'label'   => 'M',
			'options' => $options,
		);
		$this->assertSame( array( 'a', '', ' ', 'b' ), self::one( $field, array( 'b', ' ', '', 'a', '  ' ) ), 'multiselect' );
		unset( $field['options'][''] );
		$this->assertSame( array( ' ' ), self::one( $field, array( '', ' ' ) ), 'multiselect: an empty value the schema does not list is not read.' );
	}
}
