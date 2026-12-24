<?php
/**
 * Tests that hold Page::button() and Page::get_button() to issue 57: "To settle, Rob", as changed by
 * "Answers", 1 to 7, and by what was settled on pull request 61 about a name and a value.
 *
 * They read the markup, parsed as a browser reads it. A button's look is held in ComponentsTest, and
 * what only a browser can show waits for MR-08, as the pull request names.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names.

use DOMElement;
use InvalidArgumentException;
use MoodRing\Tests\Unit\Css\ListTableScreen;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\Page;
use PHPUnit\Framework\TestCase;

/**
 * Issue 57: a helper that draws a button.
 */
final class ButtonTest extends TestCase {

	private const URL = 'https://example.test/wp-admin/post.php?post=1&action=edit';

	/**
	 * Words with markup, quotes and a format in them.
	 */
	private const HOSTILE = '%s <b class="x">"quoted"</b> \'single\' & <script>alert(1)</script> " onmouseover="alert(2)';

	private const STYLES = array( 'primary', 'secondary', 'destructive', 'link' );

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * What Page::button() prints.
	 *
	 * @param array<int|string, mixed> $args The arguments.
	 */
	private static function printed( array $args ): string {
		ob_start();
		try {
			Page::button( $args );
		} finally {
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	/**
	 * The one element a button is, and nothing beside it: no other element, and no words.
	 *
	 * @param array<int|string, mixed> $args The arguments.
	 * @param string                   $tag  The element it must be.
	 */
	private function drawn( array $args, string $tag ): DOMElement {
		$html = Page::get_button( $args + array( 'label' => 'Save changes' ) );
		$form = new Form( $html, 'moodring' );
		$top  = $form->all( '/html/body/*' );
		$this->assertCount( 1, $top, "One element is drawn: $html" );
		$this->assertSame( $tag, $top[0]->tagName, $html );
		$this->assertCount( 1, $form->all( '//a | //button' ), 'One control is drawn.' );
		$this->assertSame( (string) $top[0]->parentNode?->textContent, (string) $top[0]->textContent, 'No words are outside it.' );
		return $top[0];
	}

	/**
	 * An element's attributes, by name, without its class.
	 *
	 * @param DOMElement $element The element.
	 * @return array<string, string>
	 */
	private static function attributes( DOMElement $element ): array {
		$out = array();
		foreach ( $element->attributes ?? array() as $attribute ) {
			$out[ $attribute->nodeName ] = (string) $attribute->nodeValue;
		}
		unset( $out['class'] );
		ksort( $out );
		return $out;
	}

	/**
	 * Asserts that both helpers refuse some arguments, and print nothing.
	 *
	 * @param array<int|string, mixed> $args The arguments.
	 * @param string                   $why  What is wrong with them.
	 */
	private function assert_refused( array $args, string $why ): void {
		foreach ( array(
			'button'     => static function () use ( $args ): void {
				Page::button( $args );
			},
			'get_button' => static function () use ( $args ): void {
				Page::get_button( $args );
			},
		) as $helper => $call ) {
			$threw = null;
			ob_start();
			try {
				$call();
			} catch ( InvalidArgumentException $e ) {
				$threw = $e;
			} finally {
				$html = (string) ob_get_clean();
			}
			$this->assertInstanceOf( InvalidArgumentException::class, $threw, "$helper() refuses $why." );
			$this->assertNotSame( '', $threw->getMessage(), "$helper() says why it refuses $why." );
			$this->assertStringNotContainsString( '<', $threw->getMessage(), 'WordPress may print the message, so it holds no markup.' );
			$this->assertSame( '', $html, "$helper() prints nothing when it refuses $why." );
		}
	}

	/**
	 * Values that are not a string.
	 *
	 * @return array<string, mixed>
	 */
	private static function not_strings(): array {
		return array(
			'null'                 => null,
			'false'                => false,
			'true'                 => true,
			'nought'               => 0,
			'a number'             => 7,
			'a float'              => 1.5,
			'an empty array'       => array(),
			'a list'               => array( 'primary' ),
			'an object'            => new \stdClass(),
			'an object with words' => new \Exception( 'primary' ),
		);
	}

	/**
	 * Words that are none: an empty string, and every blank one.
	 *
	 * @return array<string, string>
	 */
	private static function blank_words(): array {
		return array( 'empty' => '' ) + array_map( static fn ( array $blank ): string => $blank[0], BlankWordsTest::blanks() );
	}

	/**
	 * Every address with nowhere to go: null, false, a blank string, and one esc_url() empties.
	 *
	 * @return array<string, array{0: string|false|null}>
	 */
	public static function nowhere(): array {
		return ListHelpersTest::nowhere() + ListHelpersTest::emptied_addresses();
	}

	// The pair.

	/**
	 * Both take one array, which is required, and are static: button() returns nothing and
	 * get_button() a string (issue 57, "To settle", 1. Decision 30).
	 */
	public function test_the_pair_take_the_same_one_argument(): void {
		foreach ( array(
			'button'     => 'void',
			'get_button' => 'string',
		) as $helper => $returns ) {
			$method = new \ReflectionMethod( Page::class, $helper );
			$this->assertTrue( $method->isStatic() && $method->isPublic(), $helper );
			$this->assertSame( $returns, (string) $method->getReturnType(), $helper );
			$this->assertCount( 1, $method->getParameters(), $helper );
			$this->assertSame( 'args', $method->getParameters()[0]->getName(), $helper );
			$this->assertSame( 'array', (string) $method->getParameters()[0]->getType(), $helper );
			$this->assertFalse( $method->getParameters()[0]->isOptional(), $helper );
		}
	}

	/**
	 * Whatever is given, button() prints what get_button() returns, and get_button() prints nothing
	 * (issue 57, "To settle", 1).
	 */
	public function test_button_prints_what_get_button_returns_and_get_button_prints_nothing(): void {
		$seen = array();
		foreach ( self::STYLES as $style ) {
			foreach ( array(
				'a button'            => array(),
				'a button, all of it' => array(
					'accessible_name' => 'Approve "Summer fair"',
					'type'            => 'button',
					'name'            => 'approve',
					'value'           => '12',
					'disabled'        => true,
				),
				'a link'              => array( 'url' => self::URL ),
				'a named link'        => array(
					'url'             => self::URL,
					'accessible_name' => 'View "Summer fair"',
				),
				'nowhere to go'       => array( 'url' => null ),
				'an emptied address'  => array( 'url' => 'javascript:void(0)' ),
			) as $case => $extra ) {
				$args = $extra + array(
					'label' => 'Approve',
					'style' => $style,
				);
				ob_start();
				$returned = Page::get_button( $args );
				$this->assertSame( '', (string) ob_get_clean(), "$style, $case: get_button() prints nothing." );
				$this->assertSame( $returned, self::printed( $args ), "$style, $case." );
				$seen[] = $returned;
			}
		}
		$this->assertCount( 4 * 4 + 1, array_unique( $seen ), 'Each case is drawn apart, and the two that draw nothing are alike.' );
	}

	// What is drawn.

	/**
	 * Each of the four styles, on a button element and on a link, carries Mood Ring's class for a
	 * button and the one for its style, and no other: none of wp-admin's (issue 57, "To test".
	 * Decision 25). The stylesheet has a rule for each of the two.
	 */
	public function test_each_style_carries_mood_rings_two_classes_and_no_other(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 3 ) . '/dist/mood-ring.css' );
		foreach ( self::STYLES as $style ) {
			foreach ( array(
				'button' => array(),
				'a'      => array( 'url' => self::URL ),
			) as $tag => $extra ) {
				$classes = ListTableScreen::classes( $this->drawn( array( 'style' => $style ) + $extra, $tag ) );
				$this->assertSame( array( 'moodring-button', "moodring-button--$style" ), $classes, "$style, on $tag." );
				foreach ( $classes as $class ) {
					$this->assertMatchesRegularExpression( '/\.moodring \.' . $class . '\s*\{/', $css, "The stylesheet draws $class." );
				}
			}
		}
	}

	/**
	 * Nothing is drawn but the button and its label, read as what is allowed over every element and
	 * every attribute, with every argument given. So no class of wp-admin's, no script, no tabindex
	 * and nothing that hides a part is in it (AGENTS.md rules 8, 9, 10 and 13).
	 */
	public function test_nothing_is_drawn_but_what_a_button_may_hold(): void {
		$control = '/^moodring-button moodring-button--(?:primary|secondary|destructive|link)$/D';
		$allowed = array(
			'button' => array(
				'class'      => $control,
				'type'       => '/^(?:submit|button)$/D',
				'name'       => '/^approve$/D',
				'value'      => '/^12$/D',
				'disabled'   => '/^(?:disabled)?$/D',
				'aria-label' => '/^Approve "Gala"$/D',
			),
			'a'      => array(
				'class'      => $control,
				'href'       => '/^' . preg_quote( self::URL, '/' ) . '$/D',
				'aria-label' => '/^Approve "Gala"$/D',
			),
			'span'   => array( 'class' => '/^moodring-button__[a-z]+(?:-[a-z]+)*$/D' ),
		);
		$pair    = array(
			'type'     => 'button',
			'name'     => 'approve',
			'value'    => '12',
			'disabled' => true,
		);
		foreach ( self::STYLES as $style ) {
			foreach ( array( array(), $pair, array( 'url' => self::URL ) ) as $extra ) {
				foreach ( array( array(), array( 'accessible_name' => 'Approve "Gala"' ) ) as $name ) {
					$html = Page::get_button(
						$extra + $name + array(
							'label' => 'Approve',
							'style' => $style,
						)
					);
					$form = new Form( $html, 'moodring' );
					$this->assertCount( 2, $form->elements(), "The button, and its label in an element of its own: $html" );
					foreach ( $form->elements() as $element ) {
						$this->assertArrayHasKey( $element->tagName, $allowed, $html );
						foreach ( $element->attributes ?? array() as $attribute ) {
							$this->assertArrayHasKey( $attribute->nodeName, $allowed[ $element->tagName ], "$element->tagName may carry {$attribute->nodeName}." );
							$this->assertMatchesRegularExpression( $allowed[ $element->tagName ][ $attribute->nodeName ], (string) $attribute->nodeValue );
						}
					}
					$xml = new \DOMDocument();
					$this->assertTrue( $xml->loadXML( '<x>' . preg_replace( '/ disabled(?=[ >])/', ' disabled="disabled"', $html ) . '</x>' ), "Every element is closed, in order: $html" );
				}
			}
		}
	}

	/**
	 * The label is the button's words, on a button element and on a link, in an element of its own
	 * inside it, so that a later rule for long words needs no change of markup (issue 57, "Answers",
	 * "The two things the stylesheet does not do").
	 */
	public function test_the_label_is_the_buttons_words_in_an_element_of_its_own(): void {
		foreach ( array(
			'button' => array(),
			'a'      => array( 'url' => self::URL ),
		) as $tag => $extra ) {
			foreach ( array( 'Save changes', '0', ' Save  now ' ) as $label ) {
				$button = $this->drawn( array( 'label' => $label ) + $extra, $tag );
				$this->assertSame( trim( (string) preg_replace( '/\s+/', ' ', $label ) ), Form::text( $button ), 'A person sees and hears the label.' );
				$this->assertCount( 1, $button->childNodes );
				$own = $button->firstChild;
				$this->assertInstanceOf( DOMElement::class, $own );
				$this->assertSame( $label, $own->textContent, 'The label is printed whole.' );
			}
		}
	}

	/**
	 * A label alone gives a button that submits its form, drawn as secondary, and nothing more
	 * (issue 57, "To settle", 3 and 5).
	 */
	public function test_a_label_alone_gives_a_secondary_submit_button(): void {
		$button = $this->drawn( array(), 'button' );
		$this->assertSame( array( 'moodring-button', 'moodring-button--secondary' ), ListTableScreen::classes( $button ) );
		$this->assertSame( array( 'type' => 'submit' ), self::attributes( $button ) );
		$link = $this->drawn( array( 'url' => self::URL ), 'a' );
		$this->assertSame( array( 'moodring-button', 'moodring-button--secondary' ), ListTableScreen::classes( $link ) );
		$this->assertSame( array( 'href' => self::URL ), self::attributes( $link ) );
	}

	// The label and the style.

	/**
	 * A label that is missing, blank or not a string throws, with an address and without (issue 57,
	 * "To settle", 2).
	 */
	public function test_a_label_that_is_missing_blank_or_not_a_string_is_refused(): void {
		foreach ( array(
			'a button' => array(),
			'a link'   => array( 'url' => self::URL ),
		) as $kind => $extra ) {
			$this->assert_refused( $extra, "$kind with no label" );
			foreach ( self::blank_words() + self::not_strings() as $case => $label ) {
				$this->assert_refused( array( 'label' => $label ) + $extra, "$kind whose label is $case" );
			}
		}
	}

	/**
	 * A style that is not one of the four, written exactly, throws. A key that is in the arguments is
	 * given, so null throws too (issue 57, "To settle", 3, and "Answers", 6).
	 */
	public function test_a_style_that_is_not_one_of_the_four_is_refused(): void {
		$styles = array(
			'empty'                => '',
			'a space'              => ' ',
			'a capital'            => 'Primary',
			'upper case'           => 'LINK',
			'a space before'       => ' primary',
			'a space after'        => 'primary ',
			'a line after'         => "primary\n",
			'a NUL after'          => "primary\0",
			'two at once'          => 'primary link',
			"wp-admin's class"     => 'button-primary',
			"wp-admin's delete"    => 'delete',
			'another word'         => 'danger',
			'the default, by name' => 'default',
			'markup'               => '<b>"x"</b>',
		) + self::not_strings();
		foreach ( $styles as $case => $style ) {
			foreach ( array( array(), array( 'url' => self::URL ) ) as $extra ) {
				$this->assert_refused(
					$extra + array(
						'label' => 'Save',
						'style' => $style,
					),
					"a style that is $case"
				);
			}
		}
	}

	// The address.

	/**
	 * With an address the helper draws a link to it, escaped as an address, and never a button
	 * element (issue 57, "To settle", 4). The text 0 is a string that is not blank.
	 */
	public function test_an_address_gives_a_link_to_it(): void {
		foreach ( array(
			self::URL,
			'/wp-admin/admin.php?page=events&from=10:30',
			'?page=events&from=10%3A30',
			'mailto:box@example.org',
			'#edit',
		) as $url ) {
			$this->assertSame( array( 'href' => $url ), self::attributes( $this->drawn( array( 'url' => $url ), 'a' ) ) );
		}
		foreach ( array( '0', " https://example.test/a\u{00A0} ", "https://example.test/?a=1&b=2'\"><b x" ) as $url ) {
			$args = array(
				'label' => 'Go',
				'url'   => $url,
			);
			$this->drawn( $args, 'a' );
			$this->assertStringContainsString( ' href="' . esc_url( $url ) . '"', Page::get_button( $args ) );
		}
	}

	/**
	 * An address with nowhere to go draws nothing and throws nothing, whatever else is given: null,
	 * false, a blank string, and one esc_url() empties. It never gives a button element, which inside
	 * a form would submit it (issue 57, "Answers", 3).
	 *
	 * @dataProvider nowhere
	 *
	 * @param string|false|null $url The address.
	 */
	public function test_an_address_with_nowhere_to_go_draws_nothing( string|false|null $url ): void {
		foreach ( self::STYLES as $style ) {
			foreach ( array( array(), array( 'accessible_name' => 'Edit "Gala"' ), array( 'accessible_name' => 7 ) ) as $extra ) {
				$args = $extra + array(
					'label' => 'Edit',
					'style' => $style,
					'url'   => $url,
				);
				$this->assertSame( '', Page::get_button( $args ) );
				$this->assertSame( '', self::printed( $args ) );
			}
		}
	}

	/**
	 * An address with nowhere to go hides no mistake in the other arguments, so a product meets it on
	 * its own screen and not on the screen of a person who may edit (issue 57, "Answers", 3 and 4).
	 *
	 * @dataProvider nowhere
	 *
	 * @param string|false|null $url The address.
	 */
	public function test_an_address_with_nowhere_to_go_hides_no_mistake( string|false|null $url ): void {
		$good = array(
			'label' => 'Edit',
			'url'   => $url,
		);
		$this->assert_refused( array( 'url' => $url ), 'no label' );
		$this->assert_refused( array( 'label' => "\u{00A0}" ) + $good, 'a blank label' );
		$this->assert_refused( array( 'style' => 'Primary' ) + $good, 'a wrong style' );
		$this->assert_refused( array( 'style' => null ) + $good, 'a style of null' );
		foreach ( array( 'type', 'name', 'value', 'disabled' ) as $key ) {
			$this->assert_refused( array( $key => null ) + $good, "$key" );
		}
	}

	/**
	 * An address of any other kind throws, those PHP counts as false among them (issue 57, "Answers",
	 * 3).
	 */
	public function test_an_address_that_is_not_a_string_null_or_false_is_refused(): void {
		foreach ( ListHelpersTest::wrong_addresses() as $case => [ $url ] ) {
			$this->assert_refused(
				array(
					'label' => 'Edit',
					'url'   => $url,
				),
				"a url that is $case"
			);
		}
	}

	/**
	 * Each argument of a button element throws beside an address for being there, whatever its value:
	 * a right one, the default, and one that is off (issue 57, "Answers", 4).
	 */
	public function test_an_argument_of_a_button_element_is_refused_beside_an_address(): void {
		$values = array(
			'type'     => array( 'submit', 'button', 'reset', '', null, false ),
			'name'     => array( 'approve', '', null, false ),
			'value'    => array( '12', '', null, false ),
			'disabled' => array( true, false, null, 0, '', array() ),
		);
		$link   = array(
			'label' => 'Approve',
			'url'   => self::URL,
		);
		foreach ( $values as $key => $each ) {
			foreach ( $each as $value ) {
				$this->assert_refused( $link + array( $key => $value ), "$key of " . (string) json_encode( $value ) . ' beside a url' );
			}
		}
		$this->assert_refused(
			$link + array(
				'name'  => 'approve',
				'value' => '12',
			),
			'the pair beside a url'
		);
	}

	// The accessible name.

	/**
	 * An accessible_name names a button element and a link, whole, and the words on screen stay the
	 * label's (issue 57, "Answers", 1).
	 */
	public function test_an_accessible_name_names_a_button_and_a_link(): void {
		foreach ( array(
			'button' => array(),
			'a'      => array( 'url' => self::URL ),
		) as $tag => $extra ) {
			foreach ( array( 'Approve “Summer fair”', '0', ' Approve ', 'Another word' ) as $name ) {
				$button = $this->drawn(
					$extra + array(
						'label'           => 'Approve',
						'accessible_name' => $name,
					),
					$tag
				);
				$this->assertSame( $name, $button->getAttribute( 'aria-label' ) );
				$this->assertSame( 'Approve', Form::text( $button ) );
			}
		}
	}

	/**
	 * An accessible_name that is blank or not a string is none, and never throws: what is drawn is
	 * what is drawn with it left out (issue 57, "Answers", 1 and 6).
	 */
	public function test_an_accessible_name_that_is_blank_or_not_a_string_is_none(): void {
		foreach ( array( array( 'label' => 'Approve' ), array( 'label' => 'Approve' ) + array( 'url' => self::URL ) ) as $args ) {
			$none = Page::get_button( $args );
			$this->assertStringNotContainsString( 'aria-', $none );
			foreach ( self::blank_words() + self::not_strings() as $case => $name ) {
				$this->assertSame( $none, Page::get_button( $args + array( 'accessible_name' => $name ) ), "Case $case counts as none." );
			}
		}
	}

	// What a form sends.

	/**
	 * The type is submit or button, written exactly, and any other throws: reset, and null, which is
	 * given and not left out (issue 57, "Answers", 2 and 6).
	 */
	public function test_the_type_is_submit_or_button_and_any_other_is_refused(): void {
		foreach ( array( 'submit', 'button' ) as $type ) {
			$this->assertSame( array( 'type' => $type ), self::attributes( $this->drawn( array( 'type' => $type ), 'button' ) ) );
		}
		$types = array(
			'reset'          => 'reset',
			'empty'          => '',
			'a capital'      => 'Submit',
			'a space before' => ' button',
			'a line after'   => "submit\n",
			'menu'           => 'menu',
			'markup'         => '<b>"x"</b>',
		) + self::not_strings();
		foreach ( $types as $case => $type ) {
			$this->assert_refused(
				array(
					'label' => 'Save',
					'type'  => $type,
				),
				"a type that is $case"
			);
		}
	}

	/**
	 * The name is the one the form sends for the button, and never its accessible name. Alone it gives
	 * no value, and it is not trimmed (issue 57, "Answers", 1 and 5).
	 */
	public function test_a_name_is_what_the_form_sends_and_names_nothing(): void {
		foreach ( array( 'save', 'example[action]', '0', ' save ' ) as $name ) {
			$button = $this->drawn( array( 'name' => $name ), 'button' );
			$this->assertSame(
				array(
					'name' => $name,
					'type' => 'submit',
				),
				self::attributes( $button )
			);
			$this->assertSame( 'Save changes', Form::text( $button ) );
		}
	}

	/**
	 * A name that is blank or not a string throws, with a value beside it and without (issue 57,
	 * "Answers", 5 and 6).
	 */
	public function test_a_name_that_is_blank_or_not_a_string_is_refused(): void {
		foreach ( self::blank_words() + self::not_strings() as $case => $name ) {
			foreach ( array( array(), array( 'value' => '12' ) ) as $extra ) {
				$this->assert_refused(
					$extra + array(
						'label' => 'Save',
						'name'  => $name,
					),
					"a name that is $case"
				);
			}
		}
	}

	/**
	 * A value is sent with its name and is not trimmed. An empty one and a blank one are values, and
	 * are printed: they may come from data (issue 57, "Answers", 5).
	 */
	public function test_a_value_is_printed_beside_its_name_an_empty_one_too(): void {
		foreach ( array( '12', '', '0', ' ', ' 12 ', "\u{00A0}", "one\ntwo" ) as $value ) {
			$button = $this->drawn(
				array(
					'name'  => 'approve',
					'value' => $value,
				),
				'button'
			);
			$this->assertSame(
				array(
					'name'  => 'approve',
					'type'  => 'submit',
					'value' => $value,
				),
				self::attributes( $button ),
				(string) json_encode( $value )
			);
		}
	}

	/**
	 * A value that is not a string throws, a row's id as an integer included. One without a name
	 * throws, since it would never be sent, an empty one included (issue 57, "Answers", 5 and 6).
	 */
	public function test_a_value_that_is_not_a_string_or_has_no_name_is_refused(): void {
		foreach ( self::not_strings() as $case => $value ) {
			$this->assert_refused(
				array(
					'label' => 'Save',
					'name'  => 'approve',
					'value' => $value,
				),
				"a value that is $case"
			);
		}
		foreach ( array( '12', '', null ) as $value ) {
			$this->assert_refused(
				array(
					'label' => 'Save',
					'value' => $value,
				),
				'a value of ' . (string) json_encode( $value ) . ' without a name'
			);
		}
	}

	/**
	 * A name and a value go through esc_attr(), as every attribute does, so entity text in one is
	 * printed as it is and a browser reads the character it stands for. That is settled as built: the
	 * pair is not trimmed, and is not promised to be sent as given (pull request 61, "Settled", 23
	 * December 2026).
	 */
	public function test_a_name_and_a_value_go_through_esc_attr(): void {
		foreach ( array( 'Fish &amp; chips', '&lt;b&gt;', '&nbsp;', self::HOSTILE ) as $words ) {
			$html = Page::get_button(
				array(
					'label' => 'Save',
					'name'  => $words,
					'value' => $words,
				)
			);
			$this->assertStringContainsString( ' name="' . esc_attr( $words ) . '"', $html );
			$this->assertStringContainsString( ' value="' . esc_attr( $words ) . '"', $html );
		}
		$button = $this->drawn(
			array(
				'name'  => 'a &amp; b',
				'value' => 'Fish &amp; chips',
			),
			'button'
		);
		$this->assertSame( 'a & b', $button->getAttribute( 'name' ) );
		$this->assertSame( 'Fish & chips', $button->getAttribute( 'value' ) );
	}

	// Disabled.

	/**
	 * A button is disabled for any value PHP counts as true, and for no other, and without an address
	 * no value throws (issue 57, "Answers", 6 and 7).
	 */
	public function test_disabled_takes_what_php_counts_as_true(): void {
		$plain = Page::get_button( array( 'label' => 'Save' ) );
		$this->assertStringNotContainsString( 'disabled', $plain );
		foreach ( ListHelpersTest::truths() + array( 'an object' => array( new \stdClass(), true ) ) as $case => [ $value, $expected ] ) {
			$button = $this->drawn( array( 'disabled' => $value ), 'button' );
			$this->assertSame( $expected, $button->hasAttribute( 'disabled' ), $case );
			if ( ! $expected ) {
				$this->assertSame(
					$plain,
					Page::get_button(
						array(
							'label'    => 'Save',
							'disabled' => $value,
						)
					),
					$case
				);
			}
		}
	}

	/**
	 * The pair is taken, and printed, on a disabled button and on one that does not submit, though a
	 * browser sends neither (issue 57, "Answers", 5).
	 */
	public function test_the_pair_is_taken_where_a_browser_does_not_send_it(): void {
		$pair = array(
			'name'  => 'approve',
			'value' => '12',
		);
		$this->assertSame(
			array(
				'name'  => 'approve',
				'type'  => 'button',
				'value' => '12',
			),
			self::attributes( $this->drawn( $pair + array( 'type' => 'button' ), 'button' ) )
		);
		$disabled = $this->drawn( $pair + array( 'disabled' => true ), 'button' );
		$this->assertTrue( $disabled->hasAttribute( 'disabled' ) );
		$this->assertSame( 'approve', $disabled->getAttribute( 'name' ) );
		$this->assertSame( '12', $disabled->getAttribute( 'value' ) );
	}

	// Everything.

	/**
	 * A key the helper does not know changes nothing and throws nothing, on a button element and on a
	 * link: a misspelt one, the ones the issue first named, and one that is an attribute (issue 57,
	 * "Answers", 7).
	 */
	public function test_a_key_the_helper_does_not_know_is_ignored(): void {
		foreach ( array( array( 'label' => 'Save' ), array( 'label' => 'Save' ) + array( 'url' => self::URL ) ) as $args ) {
			$plain = Page::get_button( $args );
			foreach ( array( 'styel', 'Style', 'field', 'href', 'class', 'id', 'title', 'target', 'destructive', 'primary', 'aria-label', 'onclick', 'attributes', 0 ) as $key ) {
				foreach ( array( 'primary', true, null, array( 'x' ) ) as $value ) {
					$this->assertSame( $plain, Page::get_button( $args + array( $key => $value ) ), "$key is ignored." );
				}
			}
		}
	}

	/**
	 * The helper reads the eight arguments that were settled and no other, since an argument can be
	 * added later and never taken away: read over every word in quotes in its code, so one that no
	 * test names fails (issue 57, "Answers", 1 to 7. AGENTS.md rule 1).
	 */
	public function test_the_helper_reads_the_eight_arguments_and_no_other(): void {
		$method = new \ReflectionMethod( Page::class, 'get_button' );
		$start  = (int) $method->getStartLine();
		$lines  = array_slice( (array) file( (string) $method->getFileName() ), $start - 1, (int) $method->getEndLine() - $start + 1 );
		$read   = array();
		foreach ( token_get_all( '<?php ' . implode( '', $lines ) ) as $token ) {
			if ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && 1 === preg_match( '/^[\'"]([A-Za-z][\w-]*)[\'"]$/D', $token[1], $word ) ) {
				$read[ $word[1] ] = true;
			}
		}
		$arguments = array( 'label', 'style', 'url', 'accessible_name', 'type', 'name', 'value', 'disabled' );
		$values    = array( 'secondary', 'submit', 'button' );
		$this->assertEqualsCanonicalizing( array_merge( $arguments, $values ), array_keys( $read ) );
	}

	/**
	 * Every string a product gives is escaped: with markup and quotes in each, the elements and their
	 * attributes are the same as with plain words, and each reads back as given (issue 57, "To test".
	 * AGENTS.md rule 11).
	 */
	public function test_everything_a_button_prints_is_escaped(): void {
		$shape = static fn ( Form $form ): array => array_map( static fn ( DOMElement $e ): array => array( $e->tagName, array_keys( self::attributes( $e ) ) ), $form->elements() );
		$both  = static fn ( string $words ): array => array(
			new Form(
				Page::get_button(
					array(
						'label'           => "label $words",
						'accessible_name' => "called $words",
						'name'            => "name $words",
						'value'           => "value $words",
					)
				),
				'moodring'
			),
			new Form(
				Page::get_button(
					array(
						'label'           => "label $words",
						'accessible_name' => "called $words",
						'url'             => self::URL,
					)
				),
				'moodring'
			),
		);
		$plain = $both( 'plain' );
		foreach ( $both( self::HOSTILE ) as $i => $form ) {
			$this->assertSame( $shape( $plain[ $i ] ), $shape( $form ), 'Markup in a string adds no element and no attribute.' );
			$this->assertStringNotContainsString( '<script', $form->html );
			$control = $form->all( '/html/body/*' )[0];
			$this->assertSame( 'label ' . self::HOSTILE, $control->textContent );
			$this->assertSame( 'called ' . self::HOSTILE, $control->getAttribute( 'aria-label' ) );
			if ( 0 === $i ) {
				$this->assertSame( 'name ' . self::HOSTILE, $control->getAttribute( 'name' ) );
				$this->assertSame( 'value ' . self::HOSTILE, $control->getAttribute( 'value' ) );
			}
		}
	}
}
