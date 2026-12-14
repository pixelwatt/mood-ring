<?php
/**
 * Tests of the stand-in for the browser's cascade, so that it cannot pass a stylesheet a
 * browser would read differently.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Css;

use PHPUnit\Framework\TestCase;

/**
 * The stand-in tells apart what StylesheetTest needs it to.
 */
final class StandInTest extends TestCase {

	/**
	 * A wrapper with a name, and a scope inside it.
	 *
	 * @param string $name The value of data-x.
	 * @return list<array{tag: string, classes: list<string>, attrs: array<string, string>, states: list<string>}>
	 */
	private static function scoped( string $name ): array {
		return array(
			Stylesheet::node( 'html' ),
			Stylesheet::node( 'div', array(), array( 'data-x' => $name ) ),
			Stylesheet::node( 'div', array( 's' ) ),
		);
	}

	/**
	 * A var() is resolved on the element that declares it, from that element's own values, so a
	 * scheme rule on the scope changes a token the base rule builds from it.
	 */
	public function test_var_resolves_on_the_declaring_element(): void {
		$css = new Stylesheet( '.s { --a: red; --b: var(--a); } [data-x=one] .s { --a: blue; }' );
		$this->assertSame( 'blue', $css->custom_properties( self::scoped( 'one' ) )['--b'] );
		$this->assertSame( 'red', $css->custom_properties( self::scoped( 'two' ) )['--b'] );
	}

	/**
	 * A child inherits the parent's resolved value. Redefining the source on the child does not
	 * change it, as in a browser.
	 */
	public function test_a_child_inherits_resolved_values(): void {
		$css  = new Stylesheet( '.s { --a: red; --b: var(--a); } .s .c { --a: blue; }' );
		$path = array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'i', array( 'c' ) ) ) );
		$this->assertSame( 'red', $css->custom_properties( $path )['--b'] );
		$this->assertSame( 'blue', $css->custom_properties( $path )['--a'] );
	}

	/**
	 * Higher specificity wins, then the later rule.
	 */
	public function test_specificity_then_order_decides(): void {
		$css = new Stylesheet( '[data-x=one] .s { --a: wrapper; } .s { --a: base; } .s { --a: later; }' );
		$this->assertSame( 'wrapper', $css->custom_properties( self::scoped( 'one' ) )['--a'] );
		$this->assertSame( 'later', $css->custom_properties( self::scoped( 'two' ) )['--a'] );
		$this->assertSame( array( 0, 2, 0 ), Stylesheet::specificity( '.a[data-x=y]' ) );
		$this->assertSame( array( 1, 1, 1 ), Stylesheet::specificity( 'p#i:focus-visible' ) );
	}

	/**
	 * A var() that is unset leaves a property unset, and a fallback is used.
	 */
	public function test_an_unset_var_leaves_the_property_unset(): void {
		$css  = new Stylesheet( '.s { --b: var(--missing); --c: var(--missing, green); outline: var(--missing) solid; }' );
		$path = self::scoped( 'x' );
		$this->assertArrayNotHasKey( '--b', $css->custom_properties( $path ) );
		$this->assertSame( 'green', $css->custom_properties( $path )['--c'] );
		$this->assertNull( $css->value( $path, 'outline-style' ) );
		$this->assertNull( $css->value( $path, 'outline-color' ) );

		$css   = new Stylesheet( '.s { --b: red; } .s .c { --b: var(--missing); }' );
		$child = array_merge( $path, array( Stylesheet::node( 'i', array( 'c' ) ) ) );
		$this->assertSame( 'red', $css->custom_properties( $path )['--b'] );
		$this->assertArrayNotHasKey( '--b', $css->custom_properties( $child ), 'An invalid value does not fall back to the inherited one.' );
	}

	/**
	 * Attribute values match exactly, and a pseudo-class matches only its own state.
	 */
	public function test_attributes_and_states_match_exactly(): void {
		$this->assertTrue( Stylesheet::matches( '[data-x=one] .s', self::scoped( 'one' ) ) );
		$this->assertTrue( Stylesheet::matches( '[data-x="one"] .s', self::scoped( 'one' ) ) );
		$this->assertFalse( Stylesheet::matches( '[data-x=one] .s', self::scoped( 'ONE' ) ) );
		$this->assertFalse( Stylesheet::matches( '[data-x=one] .s', self::scoped( 'one-two' ) ) );
		$this->assertFalse( Stylesheet::matches( '.s[data-x=one]', self::scoped( 'one' ) ) );
		$this->assertTrue( Stylesheet::matches( '.s', self::scoped( 'one' ) ) );
		$this->assertFalse( Stylesheet::matches( '.s > i', array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'b' ), Stylesheet::node( 'i' ) ) ) ) );
		$this->assertTrue( Stylesheet::matches( '.s i', array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'b' ), Stylesheet::node( 'i' ) ) ) ) );

		$focused = array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'button', array(), array(), array( 'focus' ) ) ) );
		$this->assertTrue( Stylesheet::matches( '.s :focus', $focused ) );
		$this->assertFalse( Stylesheet::matches( '.s :focus-visible', $focused ) );
		$this->assertTrue( Stylesheet::matches( ':root', array( Stylesheet::node( 'html' ) ) ) );
		$this->assertFalse( Stylesheet::matches( ':root', self::scoped( 'x' ) ) );
	}

	/**
	 * A sibling combinator matches a sibling before the subject, the nearest for + and any for ~,
	 * and a pseudo-element is a node inside its element, of type specificity (issue 4: the build
	 * session extends the stand-in to read what MR-04's selectors need).
	 */
	public function test_siblings_and_pseudo_elements_match(): void {
		$input = Stylesheet::node( 'input', array( 'i' ), array(), array( 'checked' ) );
		$other = Stylesheet::node( 'span', array( 'o' ) );

		$this->assertTrue( Stylesheet::matches( '.s .i:checked + .l', self::label_after( array( $input ) ) ) );
		$this->assertFalse( Stylesheet::matches( '.s .i:checked + .l', self::label_after( array( $input, $other ) ) ), '+ reads only the nearest sibling.' );
		$this->assertTrue( Stylesheet::matches( '.s .i:checked ~ .l', self::label_after( array( $input, $other ) ) ) );
		$this->assertFalse( Stylesheet::matches( '.s .i:hover + .l', self::label_after( array( $input ) ) ) );
		$this->assertFalse( Stylesheet::matches( '.s .i + .l', self::label_after( array() ) ) );
		$this->assertFalse( Stylesheet::matches( '.s .i .l', self::label_after( array( $input ) ) ), 'A sibling is not an ancestor.' );
		$this->assertFalse( Stylesheet::matches( '.s + .l', self::label_after( array( $input ) ) ) );

		$element = array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'input', array( 'i' ) ) ) );
		$before  = array_merge( $element, array( Stylesheet::node( '::before' ) ) );
		$this->assertTrue( Stylesheet::matches( '.s .i::before', $before ) );
		$this->assertFalse( Stylesheet::matches( '.s .i::before', $element ) );
		$this->assertFalse( Stylesheet::matches( '.s .i::after', $before ) );
		$this->assertFalse( Stylesheet::matches( '.s .i', $before ) );
		$this->assertSame( array( 0, 2, 1 ), Stylesheet::specificity( '.s .i::before' ) );
		$this->assertSame( array( 0, 4, 0 ), Stylesheet::specificity( '.s .i:checked + .l' ) );
	}

	/**
	 * Firefox's :-moz-focusring is read as a state of its own, as wp-admin 6.6 writes it on a
	 * select, so that a rule of wp-admin's that only Firefox applies is weighed and not dropped
	 * (the review of #26, finding 2).
	 */
	public function test_moz_focusring_is_a_state_of_its_own(): void {
		$select = static fn ( array $states ): array => array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'select', array(), array(), array_values( array_map( 'strval', $states ) ) ) ) );
		$this->assertTrue( Stylesheet::matches( '.s select:-moz-focusring', $select( array( 'focus', 'focus-visible', '-moz-focusring' ) ) ) );
		$this->assertFalse( Stylesheet::matches( '.s select:-moz-focusring', $select( array( 'focus', 'focus-visible' ) ) ) );
		$this->assertFalse( Stylesheet::matches( '.s select:-moz-focusring', $select( array( 'focus' ) ) ) );
		$this->assertSame( array( 0, 2, 1 ), Stylesheet::specificity( '.s select:-moz-focusring' ) );
		$css = new Stylesheet( '.s select { color: red; } .s select:-moz-focusring { color: transparent; text-shadow: 0 0 0 blue; }' );
		$this->assertSame( 'transparent', $css->value( $select( array( 'focus', '-moz-focusring' ) ), 'color' ) );
		$this->assertSame( '0 0 0 blue', $css->value( $select( array( 'focus', '-moz-focusring' ) ), 'text-shadow' ) );
		$this->assertSame( 'red', $css->value( $select( array( 'focus' ) ), 'color' ) );
	}

	/**
	 * A label inside the scope, with the siblings given before it.
	 *
	 * @param array $before The siblings before it, the nearest last.
	 * @phpstan-param list<array{tag: string, classes: list<string>, attrs: array<string, string>, states: list<string>}> $before
	 * @return list<array{tag: string, classes: list<string>, attrs: array<string, string>, states: list<string>, before?: list<array{tag: string, classes: list<string>, attrs: array<string, string>, states: list<string>}>}>
	 */
	private static function label_after( array $before ): array {
		return array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'label', array( 'l' ), array(), array(), $before ) ) );
	}

	/**
	 * A selector the stand-in cannot read throws, so it never matches nothing in silence.
	 *
	 * @dataProvider unreadable
	 *
	 * @param string $selector A selector.
	 */
	public function test_a_selector_it_cannot_read_throws( string $selector ): void {
		$this->expectException( \RuntimeException::class );
		Stylesheet::parse_selector( $selector );
	}

	/**
	 * Selectors the stand-in does not understand.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unreadable(): array {
		return array(
			'a functional pseudo'           => array( '.s :where(.t)' ),
			'a negation'                    => array( '.s:not(.t)' ),
			'another pseudo-element'        => array( '.s::first-line' ),
			'a pseudo-element mid-selector' => array( '.s::before .t' ),
			'a pseudo-element alone'        => array( '::before' ),
			'a pseudo-element twice'        => array( '.s::before::after' ),
			'a prefix match'                => array( '[data-x^=o] .s' ),
			'an unknown pseudo'             => array( '.s :focus-ring' ),
		);
	}

	/**
	 * Rules inside @media are read, and @font-face and @import are recorded.
	 */
	public function test_at_rules_are_read(): void {
		$css = new Stylesheet( '@import url(x.css); @font-face { font-family: X; } @media (min-width: 1px) { .s { --a: b; } }' );
		$this->assertCount( 1, $css->rules );
		$this->assertSame( '@media (min-width: 1px)', $css->rules[0]['within'] );
		$this->assertSame( array( '@import url(x.css)', '@font-face', '@media (min-width: 1px)' ), $css->at_rules );
	}

	/**
	 * Left out, the rules inside a condition stop applying and the others still do, in order. The
	 * stylesheet itself keeps them, so the two views can tell a ring that is always there from one
	 * that only a condition gives.
	 */
	public function test_rules_inside_a_condition_can_be_left_out(): void {
		$css  = new Stylesheet( '.s { --a: base; --b: base; } @supports not (display: grid) { .s { --a: gated; } } .s { --c: after; } @media print { @supports (x: y) { .s { --b: deep; } } }' );
		$bare = $css->without_conditions();
		$path = self::scoped( 'x' );

		$this->assertSame( 'gated', $css->custom_properties( $path )['--a'] );
		$this->assertSame( 'deep', $css->custom_properties( $path )['--b'] );
		$this->assertSame(
			array(
				'--a' => 'base',
				'--b' => 'base',
				'--c' => 'after',
			),
			$bare->custom_properties( $path )
		);
		$this->assertCount( 4, $css->rules, 'Leaving the conditions out does not change the stylesheet it came from.' );
		$this->assertCount( 2, $bare->rules );
	}

	/**
	 * A rule inside an at-rule the stand-in cannot read throws, so that it is never skipped in
	 * silence. A statement at-rule it does not know throws too, and so does a nested rule.
	 *
	 * @dataProvider unreadable_sheets
	 *
	 * @param string $css A stylesheet.
	 */
	public function test_a_stylesheet_it_cannot_read_throws( string $css ): void {
		$this->expectException( \RuntimeException::class );
		new Stylesheet( $css );
	}

	/**
	 * Stylesheets the stand-in does not understand.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unreadable_sheets(): array {
		return array(
			'@scope'               => array( '@scope (body) { a { text-decoration: underline; } }' ),
			'@starting-style'      => array( '@starting-style { body { opacity: 0; } }' ),
			'an unknown block'     => array( '@whatever { .s { --a: b; } }' ),
			'an unknown statement' => array( '@whatever x;' ),
			'a nested rule'        => array( '.s { --a: b; & body { color: red; } }' ),
			'a nested rule, no ;'  => array( '.s { body { opacity: 0 } }' ),
			'the font shorthand'   => array( '.s i { font: 12px Georgia; }' ),
			'all'                  => array( '.s i { all: revert; }' ),
		);
	}

	/**
	 * An outline's color, style and width each take whichever of the shorthand and the longhand
	 * wins the cascade, and a shorthand that leaves one out sets it to its initial value.
	 */
	public function test_outline_longhands_follow_the_cascade(): void {
		$path = array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'button', array(), array(), array( 'focus-visible' ) ) ) );

		$css = new Stylesheet( '.s { --c: red; } .s :focus-visible { outline: 2px solid var(--c); }' );
		$this->assertSame( 'red', $css->value( $path, 'outline-color' ) );
		$this->assertSame( 'solid', $css->value( $path, 'outline-style' ) );
		$this->assertSame( '2px', $css->value( $path, 'outline-width' ) );

		$css = new Stylesheet( '.s :focus-visible { outline: 2px solid red; } .s :focus-visible { outline-color: blue; }' );
		$this->assertSame( 'blue', $css->value( $path, 'outline-color' ), 'A later longhand wins.' );
		$this->assertSame( 'solid', $css->value( $path, 'outline-style' ) );

		$css = new Stylesheet( '.s :focus-visible { outline: 2px solid red; } .s :focus-visible { outline-style: none; outline-width: 0; }' );
		$this->assertSame( 'none', $css->value( $path, 'outline-style' ) );
		$this->assertSame( '0', $css->value( $path, 'outline-width' ) );
		$this->assertSame( 'red', $css->value( $path, 'outline-color' ) );

		$css = new Stylesheet( '.s :focus-visible { outline-color: blue; } .s :focus-visible { outline: 2px solid; }' );
		$this->assertSame( 'currentcolor', $css->value( $path, 'outline-color' ), 'A later shorthand resets a longhand it leaves out.' );

		$css = new Stylesheet( '.s :focus-visible { outline: none; }' );
		$this->assertSame( 'none', $css->value( $path, 'outline-style' ) );
		$this->assertSame( 'medium', $css->value( $path, 'outline-width' ) );

		$css = new Stylesheet( '.s .t:focus-visible { outline: 2px solid red; } .s :focus-visible { outline-color: blue; }' );
		$this->assertSame( 'red', $css->value( array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'i', array( 't' ), array(), array( 'focus-visible' ) ) ) ), 'outline-color' ), 'A longhand of lower specificity loses, wherever it sits.' );

		$inherit = new Stylesheet( '.s :focus-visible { outline: inherit; }' );
		try {
			$inherit->value( $path, 'outline-color' );
			$this->fail( 'outline: inherit is not read as a color.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'cannot read', $e->getMessage() );
		}

		$this->expectException( \InvalidArgumentException::class );
		$css->value( $path, 'outline' );
	}

	/**
	 * A border's and a background's longhands follow the cascade as an outline's do: a later or
	 * weightier longhand wins, and a shorthand that leaves one out resets it. A background's
	 * position, size and repeat are not read as its color. MR-04's tests read a control's border
	 * and fill beside wp-admin's, which sets both with the shorthands.
	 */
	public function test_border_and_background_longhands_follow_the_cascade(): void {
		$path = array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'input', array( 'c' ), array( 'type' => 'radio' ), array( 'checked' ) ) ) );

		$css = new Stylesheet( '.s { --b: gray; } .s .c { border: 1px solid var(--b); } input[type="radio"]:checked { border-color: blue; }' );
		$this->assertSame( 'blue', $css->value( $path, 'border-color' ), 'A longhand of more weight wins over a shorthand.' );
		$this->assertSame( 'solid', $css->value( $path, 'border-style' ) );
		$this->assertSame( '1px', $css->value( $path, 'border-width' ) );

		$css = new Stylesheet( '.s .c { border-color: red; } .s .c { border: 2px dashed; }' );
		$this->assertSame( 'currentcolor', $css->value( $path, 'border-color' ), 'A later shorthand resets the color it leaves out.' );
		$this->assertSame( 'dashed', $css->value( $path, 'border-style' ) );

		$css = new Stylesheet( '.s .c { background-color: white; } input[type="radio"]:checked { background: #fff url(data:x;y) no-repeat right 5px top 55%; }' );
		$this->assertSame( '#fff', $css->value( $path, 'background-color' ), 'The shorthand of more weight sets the color.' );
		$this->assertSame( 'url(data:x;y)', $css->value( $path, 'background-image' ) );

		$css = new Stylesheet( 'input[type="radio"]:checked { background: url(x) center / 16px 16px; } .s .c:checked { background-color: red; }' );
		$this->assertSame( 'red', $css->value( $path, 'background-color' ) );
		$css = new Stylesheet( '.s .c:checked { background-color: red; } input[type="radio"]:checked { background: url(x) center / 16px 16px; }' );
		$this->assertSame( 'red', $css->value( $path, 'background-color' ), 'A shorthand of less weight changes nothing.' );
		$css = new Stylesheet( '.s .c { background-color: red; } .s .c { background: none; }' );
		$this->assertSame( 'transparent', $css->value( $path, 'background-color' ), 'A later shorthand with no color resets it.' );

		$this->expectException( \RuntimeException::class );
		( new Stylesheet( '.s .c { background: url(a), red; }' ) )->value( $path, 'background-color' );
	}

	/**
	 * A stylesheet with its conditions left out does not answer from the whole stylesheet's
	 * cache, and the same path asked twice gets the same answer.
	 */
	public function test_leaving_the_conditions_out_does_not_read_the_cache(): void {
		$css  = new Stylesheet( '.s { --a: base; } @media print { .s { --a: print; } }' );
		$path = self::scoped( 'x' );
		$this->assertSame( 'print', $css->custom_properties( $path )['--a'] );
		$this->assertCount( 2, $css->matching_rules( $path ) );
		$bare = $css->without_conditions();
		$this->assertSame( 'base', $bare->custom_properties( $path )['--a'] );
		$this->assertCount( 1, $bare->matching_rules( $path ) );
		$this->assertSame( 'print', $css->custom_properties( $path )['--a'] );
	}

	/**
	 * An inherited property takes the nearest value set on the path, and inherit passes the
	 * parent's down.
	 */
	public function test_an_inherited_property_comes_from_the_nearest_ancestor(): void {
		$deep = array_merge( self::scoped( 'x' ), array( Stylesheet::node( 'p' ), Stylesheet::node( 'input' ) ) );
		$css  = new Stylesheet( '.s { --f: a, b; font-family: var(--f); }' );
		$this->assertSame( 'a, b', $css->inherited_value( $deep, 'font-family' ) );
		$this->assertNull( $css->inherited_value( array_slice( $deep, 0, 2 ), 'font-family' ), 'Nothing above the scope sets it.' );

		$css = new Stylesheet( '.s { font-family: a; } .s input { font-family: Georgia; }' );
		$this->assertSame( 'Georgia', $css->inherited_value( $deep, 'font-family' ) );
		$this->assertSame( 'a', $css->inherited_value( array_slice( $deep, 0, 4 ), 'font-family' ) );

		$css = new Stylesheet( '.s { font-family: a; } .s p { font-family: b; } .s input { font-family: inherit; }' );
		$this->assertSame( 'b', $css->inherited_value( $deep, 'font-family' ) );
	}
}
