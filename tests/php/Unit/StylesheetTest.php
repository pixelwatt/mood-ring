<?php
/**
 * Tests that hold the compiled stylesheet to brief MR-02 and the spec's Tokens, Palette,
 * Schemes, Markup and CSS rules, and Accessibility sections.
 *
 * They read dist/mood-ring.css, which is what a product ships, and give its rules to a small
 * stand-in for the browser's cascade (Css\Stylesheet). What only a browser can show, such as
 * the ring beside wp-admin's own focus styles, waits for MR-08.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use MoodRing\Tests\Unit\Css\Stylesheet;
use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Stylelint, git and the CI step run in their own processes.

/**
 * Brief MR-02: tokens, schemes and the base stylesheet.
 *
 * @phpstan-import-type Node from Stylesheet
 */
final class StylesheetTest extends TestCase {

	private const SCOPE = 'moodring';

	/**
	 * The neutral lead of a scope with no scheme, settled on issue 2: wp-admin's gray-70.
	 */
	private const NEUTRAL_LEAD = '#3c434a';

	/**
	 * The font stack wp-admin sets on the admin body, in wp-admin/css/common.css. It is written out
	 * here, not read from the Sass, so that the test does not take its answer from the code.
	 */
	private const WP_ADMIN_FONT = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif';

	/**
	 * The compiled stylesheet.
	 *
	 * @var Stylesheet|null
	 */
	private static ?Stylesheet $css = null;

	/**
	 * The repository's root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * The compiled stylesheet, read once.
	 */
	private static function css(): Stylesheet {
		self::$css ??= Stylesheet::from_file( self::root() . '/dist/mood-ring.css' );
		return self::$css;
	}

	/**
	 * Reads one of the token files.
	 *
	 * @param string $name The file's name, without its extension.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When the file is not JSON.
	 */
	private static function tokens( string $name ): array {
		$data = json_decode( (string) file_get_contents( self::root() . '/tokens/' . $name . '.json' ), true );
		if ( ! is_array( $data ) ) {
			throw new \RuntimeException( "tokens/$name.json is not JSON." );
		}
		return $data;
	}

	/**
	 * Each family's steps, from the palette.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function palette_families(): array {
		$out = array();
		foreach ( self::tokens( 'palette' )['families'] as $key => $family ) {
			$out[ (string) $key ] = array_map( 'strval', $family['steps'] );
		}
		return $out;
	}

	/**
	 * Each scheme: its lead family and its support families, in order.
	 *
	 * @return array<string, array{lead: string, support: list<string>}>
	 */
	private static function schemes(): array {
		return self::tokens( 'schemes' )['schemes'];
	}

	/**
	 * One scheme for each product, for a data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function scheme_names(): array {
		$out = array();
		foreach ( array_keys( self::schemes() ) as $name ) {
			$out[ $name ] = array( $name );
		}
		return $out;
	}

	/**
	 * A path from the document to a scope, with a scheme named in one of three places.
	 *
	 * @param string|null $scheme The value of data-moodring, or null for none.
	 * @param string      $where  "scope" on the scope itself, "wrapper" on its parent, or "outer" two levels up.
	 * @param array       $inside Nodes inside the scope, down to the subject.
	 * @phpstan-param list<Node> $inside
	 * @return list<Node>
	 */
	private static function path( ?string $scheme, string $where = 'wrapper', array $inside = array() ): array {
		$attrs = null === $scheme ? array() : array( 'data-moodring' => $scheme );
		$path  = array(
			Stylesheet::node( 'html' ),
			Stylesheet::node( 'body', array( 'wp-admin' ) ),
			Stylesheet::node( 'div', array( 'wrap' ), 'outer' === $where ? $attrs : array() ),
			Stylesheet::node( 'div', array(), 'wrapper' === $where ? $attrs : array() ),
			Stylesheet::node( 'div', array( self::SCOPE ), 'scope' === $where ? $attrs : array() ),
		);
		return array_merge( $path, $inside );
	}

	/**
	 * The custom properties a node has, as lower-case values.
	 *
	 * @param array $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return array<string, string>
	 */
	private static function props( array $path ): array {
		return array_map( 'strtolower', self::css()->custom_properties( $path ) );
	}

	/**
	 * The relative luminance of a color, as WCAG 2.2 defines it.
	 *
	 * @param string $hex A color, such as #1d2327 or #fff.
	 * @throws \InvalidArgumentException When the value is not a hex color.
	 */
	private static function luminance( string $hex ): float {
		if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $hex ) ) {
			throw new \InvalidArgumentException( "Not a hex color: $hex" );
		}
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$parts = array();
		foreach ( array( 0, 2, 4 ) as $at ) {
			$channel = hexdec( substr( $hex, $at, 2 ) ) / 255;
			$parts[] = $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
		}
		return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
	}

	/**
	 * The contrast ratio of two colors.
	 *
	 * @param string $one   A color.
	 * @param string $other Another color.
	 */
	private static function contrast( string $one, string $other ): float {
		$a = self::luminance( $one );
		$b = self::luminance( $other );
		return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
	}

	/**
	 * Every place a scope can stand: with each scheme, with no scheme, and with a name that has
	 * no scheme. Each gives the lead's step 600 it must take.
	 *
	 * @return array<string, array{0: list<Node>, 1: string}>
	 */
	private static function contexts(): array {
		$out = array(
			'no scheme'      => array( self::path( null ), self::NEUTRAL_LEAD ),
			'unknown scheme' => array( self::path( 'acme' ), self::NEUTRAL_LEAD ),
		);
		foreach ( self::schemes() as $name => $scheme ) {
			$out[ $name ] = array( self::path( $name ), self::palette_families()[ $scheme['lead'] ]['600'] ?? '' );
		}
		return $out;
	}

	/**
	 * The ratio of the WCAG formula sits where it should at the 4.5:1 line, so the contrast test
	 * below cannot pass a pair it should fail: #767676 on white is 4.54:1 and #777777 is 4.48:1.
	 */
	public function test_the_contrast_check_holds_the_line_at_4_5_to_1(): void {
		$this->assertGreaterThanOrEqual( 4.5, self::contrast( '#767676', '#ffffff' ) );
		$this->assertLessThan( 4.5, self::contrast( '#777777', '#ffffff' ) );
		$this->assertEqualsWithDelta( 21.0, self::contrast( '#000', '#fff' ), 0.001 );
		$this->assertEqualsWithDelta( 1.0, self::contrast( '#3c434a', '#3c434a' ), 0.001 );
	}

	/**
	 * Every palette step, every gray, white and every status color is a custom property named
	 * --moodring-…, on the scope, with the value in tokens/palette.json (brief MR-02. Spec, Tokens
	 * and Palette).
	 */
	public function test_every_palette_step_gray_and_status_color_is_a_moodring_custom_property(): void {
		$palette = self::tokens( 'palette' );
		$props   = self::props( self::path( null ) );
		$checked = 0;

		foreach ( self::palette_families() as $family => $steps ) {
			$this->assertCount( 11, $steps, "The palette gives $family eleven steps." );
			foreach ( $steps as $step => $hex ) {
				$this->assertSame( strtolower( $hex ), $props[ "--moodring-$family-$step" ] ?? null, "--moodring-$family-$step" );
				++$checked;
			}
		}
		foreach ( $palette['neutral']['gray'] as $step => $hex ) {
			$this->assertSame( strtolower( $hex ), $props[ "--moodring-gray-$step" ] ?? null, "--moodring-gray-$step" );
			++$checked;
		}
		$this->assertSame( strtolower( $palette['neutral']['white'] ), $props['--moodring-white'] ?? null, '--moodring-white' );
		foreach ( $palette['status'] as $name => $hex ) {
			$this->assertSame( strtolower( $hex ), $props[ "--moodring-status-$name" ] ?? null, "--moodring-status-$name" );
			++$checked;
		}
		foreach ( $palette['text'] as $name => $hex ) {
			$this->assertSame( strtolower( $hex ), $props[ "--moodring-text-$name" ] ?? null, "--moodring-text-$name" );
		}
		$this->assertSame( 9 * 11 + 13 + 4, $checked, 'Nine families of eleven steps, thirteen grays and four status colors.' );
	}

	/**
	 * Spacing, type sizes, weights, the control height, the radii, the smallest target and the
	 * focus ring are custom properties with the values in tokens/primitives.json. The scales are
	 * numbered from the smallest, and have no step beyond the decided ones (brief MR-02. Spec,
	 * Tokens, decisions 7 and 14).
	 */
	public function test_spacing_type_weights_radius_and_control_height_are_custom_properties_with_the_decided_values(): void {
		$primitives = self::tokens( 'primitives' );
		$props      = self::props( self::path( null ) );

		$this->assertSame( array( '4px', '8px', '12px', '16px', '24px', '32px', '48px' ), $primitives['spacing'], 'Decision 14 spacing.' );
		$this->assertSame( array( '12px', '13px', '14px', '16px', '23px' ), $primitives['type']['sizes'], 'Decision 14 type sizes.' );

		foreach ( $primitives['spacing'] as $index => $value ) {
			$this->assertSame( $value, $props[ '--moodring-space-' . ( $index + 1 ) ] ?? null, 'Spacing step ' . ( $index + 1 ) );
		}
		$this->assertArrayNotHasKey( '--moodring-space-' . ( count( $primitives['spacing'] ) + 1 ), $props, 'No spacing step beyond the decided ones.' );

		foreach ( $primitives['type']['sizes'] as $index => $value ) {
			$this->assertSame( $value, $props[ '--moodring-font-size-' . ( $index + 1 ) ] ?? null, 'Type size ' . ( $index + 1 ) );
		}
		$this->assertArrayNotHasKey( '--moodring-font-size-' . ( count( $primitives['type']['sizes'] ) + 1 ), $props, 'No type size beyond the decided ones.' );
		$this->assertSame( $primitives['type']['body_size'], $props['--moodring-font-size-body'] ?? null );
		$this->assertSame( $primitives['type']['page_title_size'], $props['--moodring-font-size-page-title'] ?? null );

		foreach ( $primitives['type']['weights'] as $weight ) {
			$this->assertSame( (string) $weight, $props[ "--moodring-font-weight-$weight" ] ?? null, "Weight $weight" );
		}

		$this->assertSame( '40px', $primitives['control_height'] );
		$this->assertSame( $primitives['control_height'], $props['--moodring-control-height'] ?? null );
		$this->assertSame( $primitives['radius']['control'], $props['--moodring-radius-control'] ?? null );
		$this->assertSame( $primitives['radius']['panel'], $props['--moodring-radius-panel'] ?? null );
		$this->assertSame( $primitives['target_size']['min'], $props['--moodring-target-min'] ?? null );
		$this->assertSame( $primitives['focus_ring']['width'], $props['--moodring-focus-ring-width'] ?? null );
		$this->assertSame( $primitives['focus_ring']['offset'], $props['--moodring-focus-ring-offset'] ?? null );
	}

	/**
	 * The scope's text is set in wp-admin's own font stack, at wp-admin's body size (brief MR-02.
	 * Spec, Tokens).
	 */
	public function test_the_font_is_wp_admins_own_stack_at_the_body_size(): void {
		$scope = self::path( null );
		$this->assertSame( self::WP_ADMIN_FONT, self::css()->value( $scope, 'font-family' ) );
		$this->assertSame( '13px', self::css()->value( $scope, 'font-size' ) );
	}

	/**
	 * No web font is loaded: the stylesheet has no @font-face, no @import and no url() (brief
	 * MR-02. Spec, Tokens).
	 */
	public function test_no_web_font_is_loaded(): void {
		$text = (string) file_get_contents( self::root() . '/dist/mood-ring.css' );
		foreach ( self::css()->at_rules as $at_rule ) {
			$this->assertDoesNotMatchRegularExpression( '/^@(font-face|import)\b/i', $at_rule );
		}
		$this->assertDoesNotMatchRegularExpression( '/@font-face|@import|url\s*\(/i', $text );
	}

	/**
	 * A product's name in data-moodring, on the scope or on any element around it, sets every
	 * step of the lead and of both supports to that scheme's families, the supports in the order
	 * the scheme gives them (brief MR-02. Spec, Schemes. Decision 3).
	 *
	 * @dataProvider scheme_placements
	 *
	 * @param string $scheme The product's name.
	 * @param string $where  Where data-moodring sits.
	 */
	public function test_a_scheme_sets_the_lead_and_support_tokens_inside_its_wrapper( string $scheme, string $where ): void {
		$families = self::palette_families();
		$chosen   = self::schemes()[ $scheme ];
		$this->assertCount( 2, $chosen['support'] );

		$named = array(
			'lead'      => $chosen['lead'],
			'support-1' => $chosen['support'][0],
			'support-2' => $chosen['support'][1],
		);
		foreach ( array(
			'the scope'       => array(),
			'a control in it' => array( Stylesheet::node( 'input' ) ),
		) as $what => $inside ) {
			$props = self::props( self::path( $scheme, $where, $inside ) );
			foreach ( $named as $role => $family ) {
				foreach ( $families[ $family ] as $step => $hex ) {
					$this->assertSame( strtolower( $hex ), $props[ "--moodring-$role-$step" ] ?? null, "$scheme, $what: --moodring-$role-$step is $family $step" );
				}
			}
		}
	}

	/**
	 * Each scheme, with data-moodring on the scope, on its parent and further out.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function scheme_placements(): array {
		$out = array();
		foreach ( array_keys( self::schemes() ) as $name ) {
			foreach ( array( 'scope', 'wrapper', 'outer' ) as $where ) {
				$out[ "$name on the $where" ] = array( $name, $where );
			}
		}
		return $out;
	}

	/**
	 * A scheme sets its tokens inside its wrapper and nowhere else: not on the wrapper when it
	 * is not a scope, not on anything around the scope, and not on a scope beside the wrapper
	 * (brief MR-02. Spec, Schemes and Markup and CSS rules).
	 *
	 * @dataProvider scheme_names
	 *
	 * @param string $scheme The product's name.
	 */
	public function test_a_scheme_sets_nothing_outside_its_wrapper( string $scheme ): void {
		$wrapper = array(
			Stylesheet::node( 'html' ),
			Stylesheet::node( 'body', array( 'wp-admin' ) ),
			Stylesheet::node( 'div', array( 'wrap' ), array( 'data-moodring' => $scheme ) ),
		);
		$this->assertSame( array(), self::props( $wrapper ), 'The wrapper itself, with no scope, takes no --moodring- token.' );

		$beside = array_merge( $wrapper, array( Stylesheet::node( 'div', array( 'postbox' ) ), Stylesheet::node( 'input' ) ) );
		$this->assertSame( array(), self::props( $beside ), 'A control in the wrapper but outside a scope takes no --moodring- token.' );

		$sibling = array(
			Stylesheet::node( 'html' ),
			Stylesheet::node( 'body', array( 'wp-admin' ) ),
			Stylesheet::node( 'div', array( self::SCOPE ) ),
		);
		$props   = self::props( $sibling );
		$this->assertSame( self::NEUTRAL_LEAD, $props['--moodring-lead-600'] ?? null, 'A scope outside the wrapper keeps the neutral lead.' );
		$this->assertSame( array(), preg_grep( '/^--moodring-support-/', array_keys( $props ) ), 'A scope outside the wrapper takes no support token.' );
	}

	/**
	 * A scope with no scheme, or with a name that has none, takes wp-admin's gray-70 as its
	 * lead's step 600, so its fill and focus ring are gray-70 with white text on the fill, and
	 * no support token is set (issue 2, Rob Clark's first answer, 12 December 2026).
	 *
	 * @dataProvider unschemed
	 *
	 * @param array $path A path to a scope with no known scheme.
	 * @phpstan-param list<Node> $path
	 */
	public function test_a_scope_with_no_scheme_takes_the_neutral_gray_lead_and_no_support( array $path ): void {
		$props = self::props( $path );
		$this->assertSame( self::NEUTRAL_LEAD, strtolower( self::tokens( 'palette' )['neutral']['gray']['70'] ) );
		$this->assertSame( self::NEUTRAL_LEAD, $props['--moodring-lead-600'] ?? null );
		$this->assertSame( self::NEUTRAL_LEAD, $props['--moodring-fill'] ?? null );
		$this->assertSame( '#ffffff', $props['--moodring-on-fill'] ?? null );
		$this->assertSame( self::NEUTRAL_LEAD, $props['--moodring-focus-ring-color'] ?? null );
		$this->assertSame( array(), preg_grep( '/^--moodring-support-/', array_keys( $props ) ) );
	}

	/**
	 * Scopes with no scheme, an unknown one, an empty one and a product's name in another case.
	 *
	 * @return array<string, array{0: list<Node>}>
	 */
	public static function unschemed(): array {
		return array(
			'no data-moodring'           => array( self::path( null ) ),
			'an unknown name'            => array( self::path( 'acme' ) ),
			'an unknown name on a scope' => array( self::path( 'acme', 'scope' ) ),
			'an empty name'              => array( self::path( '' ) ),
			'a name in capitals'         => array( self::path( 'METHOD' ) ),
		);
	}

	/**
	 * The fill token is the lead family's step 600, and the token for text on a fill is white,
	 * in every scheme (brief MR-02. Spec, Palette. Decision 4).
	 *
	 * @dataProvider scheme_names
	 *
	 * @param string $scheme The product's name.
	 */
	public function test_the_fill_is_the_lead_step_600_with_white_text( string $scheme ): void {
		$this->assertSame( '600', self::tokens( 'schemes' )['fill_step'] );
		$lead = self::schemes()[ $scheme ]['lead'];
		foreach ( array( 'scope', 'wrapper' ) as $where ) {
			$props = self::props( self::path( $scheme, $where ) );
			$this->assertSame( strtolower( self::palette_families()[ $lead ]['600'] ?? '' ), $props['--moodring-fill'] ?? null, "$scheme on the $where: the fill is $lead 600." );
			$this->assertSame( '#ffffff', $props['--moodring-on-fill'] ?? null, "$scheme on the $where: text on the fill is white." );
		}
	}

	/**
	 * Every selector in the compiled stylesheet has the scope class in it, with nothing but
	 * descendant or child combinators after it, so its subject is the scope or inside it. No rule
	 * sits on :root, html or body (brief MR-02. AGENTS.md rule 3. Spec, Markup and CSS rules).
	 */
	public function test_no_selector_in_the_compiled_stylesheet_matches_outside_the_scope(): void {
		$this->assertNotSame( array(), self::css()->rules );
		foreach ( self::css()->rules as $rule ) {
			$this->assertMatchesRegularExpression( '/^$|^@(media|supports)\b/', $rule['within'], 'A rule sits at the top level or in @media or @supports.' );
			foreach ( $rule['selectors'] as $selector ) {
				$scoped = false;
				foreach ( Stylesheet::parse_selector( $selector ) as $step ) {
					$scoped = $scoped || in_array( self::SCOPE, $step['compound']['classes'], true );
				}
				$this->assertTrue( $scoped, "\"$selector\" has the scope class in it." );
			}
		}
	}

	/**
	 * Outside a scope, nothing in the stylesheet matches anything: not the document, not a
	 * focused control, and not an element that carries a product's name (brief MR-02. AGENTS.md
	 * rule 3).
	 */
	public function test_no_rule_matches_an_element_outside_the_scope(): void {
		$html   = Stylesheet::node( 'html' );
		$body   = Stylesheet::node( 'body', array( 'wp-admin', 'wp-core-ui' ) );
		$wrap   = Stylesheet::node( 'div', array( 'wrap', 'moodring-field' ), array( 'data-moodring' => 'method' ) );
		$button = Stylesheet::node( 'button', array( 'button', 'moodring-button' ), array(), array( 'focus', 'focus-visible' ) );
		foreach ( array( array( $html ), array( $html, $body ), array( $html, $body, $wrap ), array( $html, $body, $wrap, $button ) ) as $path ) {
			$this->assertSame( array(), self::css()->matching_rules( $path ), 'Nothing matches ' . end( $path )['tag'] . ' outside the scope.' );
		}
	}

	/**
	 * No ID in a selector and no !important (Spec, Markup and CSS rules).
	 */
	public function test_no_selector_uses_an_id_and_nothing_is_important(): void {
		foreach ( self::css()->rules as $rule ) {
			foreach ( $rule['selectors'] as $selector ) {
				$this->assertSame( 0, Stylesheet::specificity( $selector )[0], "\"$selector\" uses an ID." );
			}
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				$this->assertStringNotContainsStringIgnoringCase( '!important', $value, $name );
			}
		}
	}

	/**
	 * The focus ring is a solid outline as wide as tokens/primitives.json says, 2px, in the lead
	 * family's step 600, set off from the control by 2px, in every scheme and with none (brief
	 * MR-02. Spec, Accessibility. Issue 2, Rob Clark's second answer).
	 *
	 * @dataProvider focusable
	 *
	 * @param string $tag The focused element.
	 */
	public function test_the_focus_ring_is_2px_in_the_lead_step_600_and_set_off_from_the_control( string $tag ): void {
		$ring = self::tokens( 'primitives' )['focus_ring'];
		$this->assertSame( '2px', $ring['width'] );
		$this->assertSame( '600', $ring['step'] );
		$this->assertSame( '2px', $ring['offset'] );

		foreach ( self::contexts() as $name => [ $scope, $lead ] ) {
			$path    = array_merge( $scope, array( Stylesheet::node( 'div', array( 'moodring-field' ) ), Stylesheet::node( $tag, array(), array(), array( 'focus', 'focus-visible' ) ) ) );
			$outline = self::css()->value( $path, 'outline' );
			$this->assertNotNull( $outline, "$name: a focused $tag has an outline." );
			$parts = preg_split( '/\s+/', strtolower( $outline ) );
			$this->assertIsArray( $parts );
			sort( $parts );
			$expected = array( strtolower( $lead ), '2px', 'solid' );
			sort( $expected );
			$this->assertSame( $expected, $parts, "$name: the ring on a focused $tag is 2px solid $lead." );
			$this->assertSame( '2px', self::css()->value( $path, 'outline-offset' ), "$name: the ring sits 2px from the $tag." );
		}
	}

	/**
	 * Elements that take focus, for a data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function focusable(): array {
		return array(
			'a button'   => array( 'button' ),
			'a field'    => array( 'input' ),
			'a link'     => array( 'a' ),
			'a list'     => array( 'select' ),
			'a text box' => array( 'textarea' ),
		);
	}

	/**
	 * The ring shows on :focus-visible: when the browser shows focus, and not after a mouse
	 * click that leaves only :focus (issue 2, Rob Clark's third answer). Nothing unfocused gets it.
	 */
	public function test_the_focus_ring_shows_on_focus_visible_and_not_on_focus_alone(): void {
		$scope = self::path( 'method' );
		foreach ( array( 'focus-visible' => array( 'focus', 'focus-visible' ) ) as $why => $states ) {
			$this->assertNotNull( self::css()->value( array_merge( $scope, array( Stylesheet::node( 'button', array(), array(), $states ) ) ), 'outline' ), $why );
		}
		foreach ( array(
			'clicked, :focus alone' => array( 'focus' ),
			'hovered'               => array( 'hover' ),
			'at rest'               => array(),
		) as $why => $states ) {
			$path = array_merge( $scope, array( Stylesheet::node( 'button', array(), array(), $states ) ) );
			$this->assertNull( self::css()->value( $path, 'outline' ), "A button $why has no ring." );
			$this->assertNull( self::css()->value( $path, 'outline-offset' ), "A button $why has no offset." );
		}
	}

	/**
	 * The focus ring passes 3:1 on white in every scheme and with none (Spec, Accessibility).
	 */
	public function test_the_focus_ring_passes_3_to_1_on_white(): void {
		foreach ( self::contexts() as $name => [ $scope ] ) {
			$color = self::props( $scope )['--moodring-focus-ring-color'] ?? '';
			$this->assertGreaterThanOrEqual( 3.0, self::contrast( $color, '#ffffff' ), "$name: the ring, $color, on white." );
		}
	}

	/**
	 * Every text and background token pair the stylesheet defines, --moodring-on-X on
	 * --moodring-X, passes 4.5:1 in every scheme and with none. The pairs are found in the
	 * stylesheet, so a new one is checked without a change here (brief MR-02. Spec, Testing and
	 * Accessibility).
	 */
	public function test_every_text_and_background_token_pair_passes_4_5_to_1(): void {
		$pairs = array();
		foreach ( self::css()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name ] ) {
				if ( preg_match( '/^--moodring-on-(.+)$/', $name, $m ) ) {
					$pairs[ $m[1] ] = true;
				}
			}
		}
		$this->assertArrayHasKey( 'fill', $pairs, 'The stylesheet defines text on a fill.' );
		$this->assertArrayHasKey( 'surface', $pairs, 'The stylesheet defines text on a surface.' );

		foreach ( self::contexts() as $context => [ $scope ] ) {
			$props = self::props( $scope );
			foreach ( array_keys( $pairs ) as $background ) {
				$text = $props[ "--moodring-on-$background" ] ?? null;
				$back = $props[ "--moodring-$background" ] ?? null;
				$this->assertNotNull( $text, "$context: --moodring-on-$background is set." );
				$this->assertNotNull( $back, "$context: --moodring-on-$background has a --moodring-$background to sit on." );
				$ratio = self::contrast( $text, $back );
				$this->assertGreaterThanOrEqual( 4.5, $ratio, sprintf( '%s: %s on %s is %.2f:1.', $context, $text, $back, $ratio ) );
			}
		}
	}

	/**
	 * In the compiled stylesheet, a raw color or length appears only as the value of a
	 * --moodring- token. Every other declaration takes its values from tokens (brief MR-02.
	 * AGENTS.md rule 4).
	 */
	public function test_compiled_rules_take_colors_and_lengths_only_from_tokens(): void {
		$raw   = '/#[0-9a-f]{3,8}\b|\b(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\s*\(|(?<![\w-])-?\d*\.?\d+(px|rem|em|ch|vw|vh|%)\b/i';
		$named = '/\b(white|black|red|green|blue|gray|grey|orange|purple|teal)\b/i';
		foreach ( self::css()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( str_starts_with( $name, '--moodring-' ) ) {
					continue;
				}
				$this->assertStringStartsNotWith( '--', $name, "Only --moodring- tokens: $name" );
				if ( 'font-family' === $name ) {
					continue;
				}
				$this->assertDoesNotMatchRegularExpression( $raw, $value, "$name: $value" );
				$this->assertDoesNotMatchRegularExpression( $named, $value, "$name: $value" );
			}
		}
	}

	/**
	 * In the Sass source, no raw color, spacing or radius value appears outside scss/tokens/
	 * (brief MR-02. AGENTS.md rule 4. Spec, Markup and CSS rules).
	 */
	public function test_no_raw_color_spacing_or_radius_appears_outside_scss_tokens(): void {
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . '/scss', \FilesystemIterator::SKIP_DOTS ) );
		$read  = 0;
		foreach ( $files as $file ) {
			$path = str_replace( '\\', '/', (string) $file );
			if ( ! str_ends_with( $path, '.scss' ) || str_contains( $path, '/scss/tokens/' ) ) {
				continue;
			}
			++$read;
			$text = (string) file_get_contents( $path );
			$text = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $text );
			$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,8}\b|\b(rgba?|hsla?|hwb|oklch|oklab)\s*\(/i', $text, "$path has a raw color." );
			$this->assertDoesNotMatchRegularExpression(
				'/^\s*(margin|padding|gap|row-gap|column-gap|inset|top|bottom|left|right|outline-offset|[\w-]*radius)[\w-]*\s*:[^;{]*(?<![\w-])-?\d*\.?\d+(px|rem|em)\b/mi',
				$text,
				"$path has a raw spacing or radius value."
			);
		}
		$this->assertGreaterThan( 0, $read, 'Some Sass sits outside scss/tokens/.' );
	}

	/**
	 * `npm run check` runs Stylelint over every Sass file and then the build, and the build
	 * writes dist/ (brief MR-02. AGENTS.md, Commands).
	 */
	public function test_npm_run_check_runs_stylelint_then_the_build(): void {
		$package = json_decode( (string) file_get_contents( self::root() . '/package.json' ), true );
		$this->assertIsArray( $package );
		$scripts = $package['scripts'];

		$this->assertMatchesRegularExpression( '/^npm run lint:css && npm run build$/', $scripts['check'] );
		$this->assertMatchesRegularExpression( '/^stylelint "scss\/\*\*\/\*\.scss"( |$)/', $scripts['lint:css'] );
		$this->assertDoesNotMatchRegularExpression( '/--(fix|quiet|ignore-path|config)\b|\|\||;\s*true/', $scripts['lint:css'] );
		$this->assertDoesNotMatchRegularExpression( '/\|\||;\s*true|\bexit 0\b/', $scripts['build'] );
	}

	/**
	 * Stylelint rejects a raw color, a raw margin, a raw radius, an ID and !important in Sass
	 * outside scss/tokens/, and accepts the same raw values inside it. Skipped where the Node
	 * tools are not installed, such as CI's PHP jobs (brief MR-02. AGENTS.md rules 4 and 8).
	 *
	 * @dataProvider lint_cases
	 *
	 * @param string $folder Where the scratch file sits, under scss/.
	 * @param string $sass   Its text.
	 * @param bool   $passes Whether Stylelint must accept it.
	 */
	public function test_stylelint_holds_raw_values_to_scss_tokens( string $folder, string $sass, bool $passes ): void {
		$stylelint = self::root() . '/node_modules/.bin/stylelint';
		if ( ! is_executable( $stylelint ) ) {
			$this->markTestSkipped( 'Stylelint is not installed. Run npm ci.' );
		}
		$dir  = self::root() . '/scss/' . $folder;
		$made = ! is_dir( $dir ) && mkdir( $dir, 0777, true );
		$file = $dir . '/_zz-lint-probe-' . getmypid() . '.scss';
		file_put_contents( $file, $sass );
		try {
			exec( 'cd ' . escapeshellarg( self::root() ) . ' && ' . escapeshellarg( $stylelint ) . ' ' . escapeshellarg( substr( $file, strlen( self::root() ) + 1 ) ) . ' 2>&1', $output, $code );
		} finally {
			unlink( $file );
			if ( $made ) {
				rmdir( $dir );
			}
		}
		$this->assertSame( $passes, 0 === $code, implode( "\n", $output ) );
	}

	/**
	 * Sass that Stylelint must reject or accept.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function lint_cases(): array {
		return array(
			'a token is fine in base'       => array( 'base', ".moodring {\n\tcolor: var(--moodring-text-dark);\n}\n", true ),
			'a raw hex color in base'       => array( 'base', ".moodring {\n\tcolor: #3c434a;\n}\n", false ),
			'a raw hex color in an outline' => array( 'base', ".moodring :focus-visible {\n\toutline: 2px solid #3c434a;\n}\n", false ),
			'a raw named color in base'     => array( 'base', ".moodring {\n\tbackground: white;\n}\n", false ),
			'a raw margin in base'          => array( 'base', ".moodring {\n\tmargin-block-start: 8px;\n}\n", false ),
			'a raw radius in base'          => array( 'base', ".moodring {\n\tborder-radius: 2px;\n}\n", false ),
			'a raw color in a component'    => array( 'components', ".moodring-field {\n\tborder-color: #dcdcde;\n}\n", false ),
			'an ID'                         => array( 'base', "#moodring {\n\tcolor: var(--moodring-text-dark);\n}\n", false ),
			'important'                     => array( 'base', ".moodring {\n\tcolor: var(--moodring-text-dark) !important;\n}\n", false ),
			'margin-left, not logical'      => array( 'base', ".moodring {\n\tmargin-left: var(--moodring-space-1);\n}\n", false ),
			'a raw color in scss/tokens/'   => array( 'tokens', ".moodring {\n\t--moodring-probe: #3c434a;\n}\n", true ),
			'a raw radius in scss/tokens/'  => array( 'tokens', ".moodring {\n\t--moodring-probe-radius: 2px;\n}\n", true ),
		);
	}

	/**
	 * `npm run build`, run on a copy of the source with no dist/, makes dist/mood-ring.css, and
	 * it is byte for byte the committed one. So the build cannot do nothing, and the stylesheet
	 * the other tests read is the one the source makes. Skipped where the Node tools are not
	 * installed, such as CI's PHP jobs, where the Styles job checks the same (brief MR-02).
	 */
	public function test_dist_matches_a_fresh_build_of_the_source(): void {
		if ( ! is_dir( self::root() . '/node_modules/sass' ) ) {
			$this->markTestSkipped( 'The Node tools are not installed. Run npm ci.' );
		}
		$copy = sys_get_temp_dir() . '/moodring-fresh-build-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
		mkdir( $copy );
		try {
			$root = escapeshellarg( self::root() );
			exec( "cp -R $root/scss $root/tokens $root/scripts $root/package.json " . escapeshellarg( $copy ) . " && ln -s $root/node_modules " . escapeshellarg( $copy . '/node_modules' ) . ' 2>&1', $out, $code );
			$this->assertSame( 0, $code, implode( "\n", $out ) );
			$this->assertFileDoesNotExist( $copy . '/dist/mood-ring.css' );

			exec( 'cd ' . escapeshellarg( $copy ) . ' && npm run build --silent 2>&1', $out, $code );
			$this->assertSame( 0, $code, implode( "\n", $out ) );
			$this->assertFileExists( $copy . '/dist/mood-ring.css', 'npm run build makes dist/mood-ring.css.' );
			$this->assertSame(
				(string) file_get_contents( self::root() . '/dist/mood-ring.css' ),
				(string) file_get_contents( $copy . '/dist/mood-ring.css' ),
				'The committed dist/mood-ring.css is the one a fresh build makes. Run npm run build.'
			);
		} finally {
			exec( 'rm -rf ' . escapeshellarg( $copy ) );
		}
	}

	/**
	 * CI fails when dist/ does not match a fresh build: in the Styles job, after `npm run check`,
	 * a step fails on any change under dist/, and the required "CI passed" check waits for that
	 * job. The step's own script is run here on a scratch repository, clean and then changed
	 * (brief MR-02. AGENTS.md, How work is done).
	 */
	public function test_ci_fails_when_dist_does_not_match_a_fresh_build(): void {
		$yaml = (string) file_get_contents( self::root() . '/.github/workflows/ci.yml' );
		preg_match_all( '/^  ([a-z][\w-]*):\n((?:(?:    .*)?\n)*)/m', $yaml, $jobs, PREG_SET_ORDER );

		$found = null;
		foreach ( $jobs as $job ) {
			$check = strpos( $job[2], "- run: npm run check\n" );
			if ( false === $check ) {
				continue;
			}
			if ( preg_match( '/^      - (?:name: [^\n]*\n        )?run: \|\n((?:(?:          [^\n]*)?\n)*)/m', substr( $job[2], $check ), $step ) && str_contains( $step[1], 'dist' ) ) {
				$found = array( $job[1], (string) preg_replace( '/^ {10}/m', '', $step[1] ) );
			}
		}
		$this->assertNotNull( $found, 'A job runs npm run check and then a script that looks at dist/.' );
		[ $job, $script ] = $found;
		$this->assertMatchesRegularExpression( '/^    needs: \[[^\]]*\b' . preg_quote( $job, '/' ) . '\b[^\]]*\]/m', $yaml, 'CI passed waits for the ' . $job . ' job.' );
		$this->assertMatchesRegularExpression( '/^  ' . preg_quote( $job, '/' ) . ':\n(?:    .*\n|\n)*?    runs-on: ubuntu-latest$/m', $yaml );

		$repo = sys_get_temp_dir() . '/moodring-dist-check-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
		mkdir( $repo . '/dist', 0777, true );
		mkdir( $repo . '/scss', 0777, true );
		file_put_contents( $repo . '/dist/mood-ring.css', ".moodring {\n}\n" );
		file_put_contents( $repo . '/scss/mood-ring.scss', "// Source.\n" );
		file_put_contents( $repo . '/step.sh', $script );
		$git = 'cd ' . escapeshellarg( $repo ) . ' && git -c init.defaultBranch=main init -q && git add -A && git -c user.name=t -c user.email=t@example.invalid commit -qm start';
		exec( $git . ' 2>&1', $out, $code );
		$this->assertSame( 0, $code, implode( "\n", $out ) );
		$run = static function () use ( $repo ): int {
			exec( 'cd ' . escapeshellarg( $repo ) . ' && bash -e step.sh >/dev/null 2>&1', $ignored, $status );
			return $status;
		};

		try {
			$this->assertSame( 0, $run(), 'The step passes when dist/ matches what is committed.' );

			file_put_contents( $repo . '/scss/mood-ring.scss', "// Changed source, not under dist/.\n" );
			$this->assertSame( 0, $run(), 'A change outside dist/ is not this step\'s business.' );

			file_put_contents( $repo . '/dist/mood-ring.css', ".moodring {\n  --moodring-space-1: 4px;\n}\n" );
			$this->assertNotSame( 0, $run(), 'The step fails when the build changed the committed stylesheet.' );

			exec( 'cd ' . escapeshellarg( $repo ) . ' && git checkout -q -- dist && printf x > dist/new.css' );
			$this->assertNotSame( 0, $run(), 'The step fails when the build made a file that is not committed.' );

			exec( 'cd ' . escapeshellarg( $repo ) . ' && rm dist/new.css dist/mood-ring.css' );
			$this->assertNotSame( 0, $run(), 'The step fails when the build removed the committed stylesheet.' );
		} finally {
			exec( 'rm -rf ' . escapeshellarg( $repo ) );
		}
	}
}
