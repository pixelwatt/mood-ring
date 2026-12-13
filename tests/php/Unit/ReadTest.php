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
		$read   = self::read( $schema, $data, array( 'name' => 'example' ) );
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
	 * Reading returns an inherit flag for every field of the tab, and only those, true for each box
	 * that was ticked (issue 3, answer 3).
	 */
	public function test_reading_returns_which_fields_were_set_to_inherit(): void {
		$read = self::read(
			SchemaTest::tabbed(),
			array(
				'example' => array(
					'_tab'     => 'general',
					'_inherit' => array(
						'count'  => '1',
						'handle' => '1',
						'evil'   => '1',
					),
				),
			),
			array( 'name' => 'example' )
		);
		$this->assertSame(
			array(
				'site_name' => false,
				'enabled'   => false,
				'count'     => true,
			),
			$read['inherit']
		);
		$this->assertSame( array( 'site_name', 'enabled', 'count' ), array_keys( $read['values'] ) );
	}

	/**
	 * A toggle and a checkbox read back as true when sent and false when not (issue 3, answer 4).
	 */
	public function test_a_toggle_or_checkbox_reads_back_as_true_or_false(): void {
		foreach ( array( 'toggle', 'checkbox' ) as $type ) {
			$field = array(
				'type'  => $type,
				'label' => 'B',
			);
			$this->assertTrue( self::one( $field, '1' ), $type );
			$this->assertTrue( self::one( $field, 'on' ), $type );
			$this->assertFalse( self::one( $field, null, false ), $type );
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
		$read   = self::read( $schema, $form->submit(), array( 'name' => 'example' ) );
		$this->assertSame( 'social', $read['tab'] );
		$this->assertSame(
			array(
				'networks' => array(),
				'handle'   => 'acme',
			),
			$read['values']
		);
		$this->assertSame(
			array(
				'networks' => false,
				'handle'   => true,
			),
			$read['inherit']
		);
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
	 * The stand-in that records a store does record one, so the test above can fail.
	 */
	public function test_the_stand_in_for_storing_records_a_call(): void {
		update_option( 'x', 1 );
		$this->assertSame( array( 'update_option' ), $GLOBALS['moodring_test_stored'] );
	}
}
