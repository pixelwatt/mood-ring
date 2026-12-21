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
use PHPUnit\Framework\ExpectationFailedException;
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
	 * The one at-rule allowed in dist/, and only as its first line (Rob Clark on issue 20,
	 * "Settled after the first review").
	 */
	private const CHARSET = '@charset "UTF-8";';

	/**
	 * The one condition the stylesheet's rules may sit under, as it is written: a small screen,
	 * 782px wide and below (Rob Clark on issue 5, "Settled after the first review", 2, and on
	 * issue 27).
	 */
	private const SMALL_SCREEN = '@media screen and (max-width: 782px)';

	/**
	 * A number followed by any unit or a percent sign, such as 8px, 0.5pc, 1cqi or 50%. It is
	 * the dimension itself that is refused, so no unit can be left off a list.
	 */
	private const NUMBER_WITH_A_UNIT = '/(?<![\w#$.-])[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?(?:[a-z_\\\\][\w-]*|%)/i';

	/**
	 * A number followed by any unit but a percent sign. A percentage is allowed in an ordinary
	 * declaration of a property that is not held to tokens (Rob Clark on issue 20, "Settled after
	 * the tests: percentages").
	 */
	private const NUMBER_WITH_A_UNIT_NOT_PERCENT = '/(?<![\w#$.-])[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?(?:[a-z_\\\\][\w-]*|%(?=[\w-]))/i';

	/**
	 * The properties held to tokens, in which a percentage stays refused: the ones Stylelint's
	 * strict-value rule names, colors, background, border-radius, margins, paddings, gap,
	 * box-shadow and font-size. A radius and a gap are held with their longhands, such as
	 * border-start-start-radius and row-gap, since AGENTS.md rule 4 refuses any raw spacing or
	 * radius value (Rob Clark on issue 20, "Settled after the tests: percentages").
	 */
	private const HELD_TO_TOKENS = '/^(?:[\w-]*color|background|[\w-]*radius|margin[\w-]*|padding[\w-]*|[\w-]*gap|box-shadow|font-size)$/i';

	/**
	 * What the source test puts in place of an interpolation such as #{$side}.
	 */
	private const INTERPOLATION = '__interpolated__';

	/**
	 * The properties that take a color, alone or in a shorthand (Rob Clark on issue 20, "Settled
	 * after the first review").
	 */
	private const TAKES_A_COLOR = '/^(?:[\w-]*-color|color|fill|stroke|caret|background|border(?:-(?:top|right|bottom|left|block|inline)(?:-(?:start|end))?)?|outline|(?:box|text)-shadow|text-decoration|text-emphasis|column-rule|-webkit-text-stroke)$/i';

	/**
	 * The keywords a property that takes a color may hold: the linter's own, from
	 * .stylelintrc.json, and the line styles, widths and inset that a border, an outline or a
	 * shadow names. No color name is among them.
	 */
	private const COLOR_PROPERTY_KEYWORDS = array( '0', 'auto', 'inherit', 'initial', 'unset', 'none', 'transparent', 'currentcolor', 'hidden', 'dotted', 'dashed', 'solid', 'double', 'groove', 'ridge', 'inset', 'outset', 'thin', 'medium', 'thick' );

	/**
	 * Every color CSS names, in lower case: its named colors, its system colors, the system
	 * colors it deprecates and the prefixed ones browsers have added, as css-tree's grammar of
	 * <color> lists them. Not transparent or currentColor, which the linter allows. A name on
	 * this list is refused in any property, since the properties that take a color are a list
	 * that can leave one off and CSS's names are not (review of pull request 24 at 4518ebc,
	 * follow-up 3). test_the_color_names_are_css_own tests it against css-tree.
	 */
	private const COLOR_NAMES = array(
		// <named-color>, 148.
		'aliceblue',
		'antiquewhite',
		'aqua',
		'aquamarine',
		'azure',
		'beige',
		'bisque',
		'black',
		'blanchedalmond',
		'blue',
		'blueviolet',
		'brown',
		'burlywood',
		'cadetblue',
		'chartreuse',
		'chocolate',
		'coral',
		'cornflowerblue',
		'cornsilk',
		'crimson',
		'cyan',
		'darkblue',
		'darkcyan',
		'darkgoldenrod',
		'darkgray',
		'darkgreen',
		'darkgrey',
		'darkkhaki',
		'darkmagenta',
		'darkolivegreen',
		'darkorange',
		'darkorchid',
		'darkred',
		'darksalmon',
		'darkseagreen',
		'darkslateblue',
		'darkslategray',
		'darkslategrey',
		'darkturquoise',
		'darkviolet',
		'deeppink',
		'deepskyblue',
		'dimgray',
		'dimgrey',
		'dodgerblue',
		'firebrick',
		'floralwhite',
		'forestgreen',
		'fuchsia',
		'gainsboro',
		'ghostwhite',
		'gold',
		'goldenrod',
		'gray',
		'green',
		'greenyellow',
		'grey',
		'honeydew',
		'hotpink',
		'indianred',
		'indigo',
		'ivory',
		'khaki',
		'lavender',
		'lavenderblush',
		'lawngreen',
		'lemonchiffon',
		'lightblue',
		'lightcoral',
		'lightcyan',
		'lightgoldenrodyellow',
		'lightgray',
		'lightgreen',
		'lightgrey',
		'lightpink',
		'lightsalmon',
		'lightseagreen',
		'lightskyblue',
		'lightslategray',
		'lightslategrey',
		'lightsteelblue',
		'lightyellow',
		'lime',
		'limegreen',
		'linen',
		'magenta',
		'maroon',
		'mediumaquamarine',
		'mediumblue',
		'mediumorchid',
		'mediumpurple',
		'mediumseagreen',
		'mediumslateblue',
		'mediumspringgreen',
		'mediumturquoise',
		'mediumvioletred',
		'midnightblue',
		'mintcream',
		'mistyrose',
		'moccasin',
		'navajowhite',
		'navy',
		'oldlace',
		'olive',
		'olivedrab',
		'orange',
		'orangered',
		'orchid',
		'palegoldenrod',
		'palegreen',
		'paleturquoise',
		'palevioletred',
		'papayawhip',
		'peachpuff',
		'peru',
		'pink',
		'plum',
		'powderblue',
		'purple',
		'rebeccapurple',
		'red',
		'rosybrown',
		'royalblue',
		'saddlebrown',
		'salmon',
		'sandybrown',
		'seagreen',
		'seashell',
		'sienna',
		'silver',
		'skyblue',
		'slateblue',
		'slategray',
		'slategrey',
		'snow',
		'springgreen',
		'steelblue',
		'tan',
		'teal',
		'thistle',
		'tomato',
		'turquoise',
		'violet',
		'wheat',
		'white',
		'whitesmoke',
		'yellow',
		'yellowgreen',
		// <system-color>, 19.
		'accentcolor',
		'accentcolortext',
		'activetext',
		'buttonborder',
		'buttonface',
		'buttontext',
		'canvas',
		'canvastext',
		'field',
		'fieldtext',
		'graytext',
		'highlight',
		'highlighttext',
		'linktext',
		'mark',
		'marktext',
		'selecteditem',
		'selecteditemtext',
		'visitedtext',
		// <deprecated-system-color>, 23.
		'activeborder',
		'activecaption',
		'appworkspace',
		'background',
		'buttonhighlight',
		'buttonshadow',
		'captiontext',
		'inactiveborder',
		'inactivecaption',
		'inactivecaptiontext',
		'infobackground',
		'infotext',
		'menu',
		'menutext',
		'scrollbar',
		'threeddarkshadow',
		'threedface',
		'threedhighlight',
		'threedlightshadow',
		'threedshadow',
		'window',
		'windowframe',
		'windowtext',
		// <-non-standard-color>, 45.
		'-moz-buttondefault',
		'-moz-buttonhoverface',
		'-moz-buttonhovertext',
		'-moz-cellhighlight',
		'-moz-cellhighlighttext',
		'-moz-combobox',
		'-moz-comboboxtext',
		'-moz-dialog',
		'-moz-dialogtext',
		'-moz-dragtargetzone',
		'-moz-eventreerow',
		'-moz-field',
		'-moz-fieldtext',
		'-moz-html-cellhighlight',
		'-moz-html-cellhighlighttext',
		'-moz-mac-accentdarkestshadow',
		'-moz-mac-accentdarkshadow',
		'-moz-mac-accentface',
		'-moz-mac-accentlightesthighlight',
		'-moz-mac-accentlightshadow',
		'-moz-mac-accentregularhighlight',
		'-moz-mac-accentregularshadow',
		'-moz-mac-chrome-active',
		'-moz-mac-chrome-inactive',
		'-moz-mac-focusring',
		'-moz-mac-menuselect',
		'-moz-mac-menushadow',
		'-moz-mac-menutextselect',
		'-moz-menuhover',
		'-moz-menuhovertext',
		'-moz-menubartext',
		'-moz-menubarhovertext',
		'-moz-nativehyperlinktext',
		'-moz-oddtreerow',
		'-moz-win-communicationstext',
		'-moz-win-mediatext',
		'-moz-activehyperlinktext',
		'-moz-default-background-color',
		'-moz-default-color',
		'-moz-hyperlinktext',
		'-moz-visitedhyperlinktext',
		'-webkit-activelink',
		'-webkit-focus-ring-color',
		'-webkit-link',
		'-webkit-text',
	);

	/**
	 * The properties whose keywords name other properties, in which background, one of the
	 * deprecated system colors, is the property and not a color.
	 */
	private const NAMES_PROPERTIES = '/^(?:transition|transition-property|will-change)$/i';

	/**
	 * The neutral lead of a scope with no scheme, settled on issue 2: wp-admin's gray-70.
	 */
	private const NEUTRAL_LEAD = '#3c434a';

	/**
	 * The gray that stands for each step on a scope with no scheme, for the lead and both
	 * supports. Rob Clark settled on issue 2 that every token a scheme sets is still set, from the
	 * grays, with gray-70 at step 600, and left the rest to the builder, who listed this mapping
	 * in pull request 16. It shows on screen once a component reads a step other than 600.
	 */
	private const NEUTRAL_STEPS = array(
		'50'  => '0',
		'100' => '2',
		'200' => '5',
		'300' => '10',
		'400' => '20',
		'500' => '30',
		'600' => '70',
		'700' => '80',
		'800' => '90',
		'900' => '100',
		'950' => '100',
	);

	/**
	 * The roles a scheme fills, each with eleven steps.
	 */
	private const ROLES = array( 'lead', 'support-1', 'support-2' );

	/**
	 * Set in CI's Styles job, where the Node tools are installed: a test that needs them fails
	 * there instead of skipping.
	 */
	private const NODE_REQUIRED = 'MOODRING_NODE_TESTS';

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
	 * The compiled stylesheet with every rule inside @media or @supports left out.
	 *
	 * @var Stylesheet|null
	 */
	private static ?Stylesheet $unconditional = null;

	/**
	 * Whether css() gives the stylesheet with its conditional rules left out. Set only by
	 * holds_with_and_without_conditions().
	 *
	 * @var bool
	 */
	private static bool $conditions_left_out = false;

	/**
	 * Lets go of the stylesheets, with all the stand-in has kept on them, once the class has run.
	 */
	public static function tearDownAfterClass(): void {
		self::$css           = null;
		self::$unconditional = null;
	}

	/**
	 * The repository's root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * The compiled stylesheet, read once, with every rule in it. A test that scans the rules
	 * reads this one, so that a rule inside a condition is scanned too.
	 */
	private static function compiled(): Stylesheet {
		self::$css ??= Stylesheet::from_file( self::root() . '/dist/mood-ring.css' );
		return self::$css;
	}

	/**
	 * The stylesheet a value is read from: every rule applied, or, inside
	 * holds_with_and_without_conditions(), the rules inside a condition left out.
	 */
	private static function css(): Stylesheet {
		if ( self::$conditions_left_out ) {
			self::$unconditional ??= self::compiled()->without_conditions();
			return self::$unconditional;
		}
		return self::compiled();
	}

	/**
	 * Runs a check twice: with every rule inside @media or @supports applied, and with them all
	 * left out. The stand-in does not evaluate a condition, so a value that must hold has to be
	 * right at both ends: a ring or a scheme that only a condition gives fails the second run,
	 * and one that a condition takes away fails the first (second review of pull request 16,
	 * finding 1).
	 *
	 * @param callable $check The assertions. It reads the stylesheet through css().
	 * @phpstan-param callable(): void $check
	 * @throws ExpectationFailedException When the check fails in either view, with the view named.
	 */
	private function holds_with_and_without_conditions( callable $check ): void {
		foreach ( array(
			'With the rules in @media and @supports applied' => false,
			'With the rules in @media and @supports left out' => true,
		) as $view => $left_out ) {
			self::$conditions_left_out = $left_out;
			try {
				$check();
			} catch ( ExpectationFailedException $failure ) {
				throw new ExpectationFailedException( "$view: " . $failure->getMessage(), $failure->getComparisonFailure(), $failure );
			} finally {
				self::$conditions_left_out = false;
			}
		}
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
		return self::nested( 'outer' === $where ? $scheme : null, 'wrapper' === $where ? $scheme : null, 'scope' === $where ? $scheme : null, $inside );
	}

	/**
	 * A path from the document to a scope, with data-moodring on any of an outer wrapper, the
	 * scope's parent and the scope itself.
	 *
	 * @param string|null $outer   The outer wrapper's data-moodring, or null for none.
	 * @param string|null $wrapper The parent's data-moodring, or null for none.
	 * @param string|null $own     The scope's own data-moodring, or null for none.
	 * @param array       $inside  Nodes inside the scope, down to the subject.
	 * @phpstan-param list<Node> $inside
	 * @param array       $states  The scope's own states, such as focus-visible.
	 * @phpstan-param list<string> $states
	 * @return list<Node>
	 */
	private static function nested( ?string $outer, ?string $wrapper, ?string $own, array $inside = array(), array $states = array() ): array {
		$attrs = static fn ( ?string $name ): array => null === $name ? array() : array( 'data-moodring' => $name );
		$path  = array(
			Stylesheet::node( 'html' ),
			Stylesheet::node( 'body', array( 'wp-admin' ) ),
			Stylesheet::node( 'div', array( 'wrap' ), $attrs( $outer ) ),
			Stylesheet::node( 'div', array(), $attrs( $wrapper ) ),
			Stylesheet::node( 'div', array( self::SCOPE ), $attrs( $own ), $states ),
		);
		return array_merge( $path, $inside );
	}

	/**
	 * What every scheme token must be in a scheme: each role's family at each step, the fill and
	 * the ring at the lead's 600, and white on the fill. Null gives the neutral grays.
	 *
	 * @param string|null $scheme A product's name, or null for the neutral.
	 * @return array<string, string>
	 */
	private static function expected_scheme_tokens( ?string $scheme ): array {
		$grays = self::tokens( 'palette' )['neutral']['gray'];
		$out   = array();
		foreach ( self::ROLES as $index => $role ) {
			if ( null === $scheme ) {
				foreach ( self::NEUTRAL_STEPS as $step => $gray ) {
					$out[ "--moodring-$role-$step" ] = strtolower( $grays[ $gray ] );
				}
				continue;
			}
			$chosen = self::schemes()[ $scheme ];
			$family = 0 === $index ? $chosen['lead'] : $chosen['support'][ $index - 1 ];
			foreach ( self::palette_families()[ $family ] as $step => $hex ) {
				$out[ "--moodring-$role-$step" ] = strtolower( $hex );
			}
		}
		$out['--moodring-fill']             = $out['--moodring-lead-600'];
		$out['--moodring-on-fill']          = '#ffffff';
		$out['--moodring-focus-ring-color'] = $out['--moodring-lead-600'];
		return $out;
	}

	/**
	 * Asserts that a node has every scheme token of one scheme, or of the neutral.
	 *
	 * @param string|null $scheme A product's name, or null for the neutral.
	 * @param array       $path   The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string      $what   What the path is, for the message.
	 */
	private function assert_scheme( ?string $scheme, array $path, string $what ): void {
		$props = self::props( $path );
		$name  = $scheme ?? 'the neutral grays';
		foreach ( self::expected_scheme_tokens( $scheme ) as $token => $hex ) {
			$this->assertSame( $hex, $props[ $token ] ?? null, "$what: $token is from $name." );
		}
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
	 * Every place a scope can stand: with no scheme, with a name that has none, and with each
	 * scheme, the name on a wrapper, on the scope itself, and on the scope inside a wrapper that
	 * names another. Each gives the lead's step 600 it must take. Since round two the scope's own
	 * attribute has rules of its own, so each name is placed on both (second review of pull
	 * request 16, finding 3).
	 *
	 * @return array<string, array{0: list<Node>, 1: string}>
	 */
	private static function contexts(): array {
		$names = array_keys( self::schemes() );
		$out   = array(
			'no scheme'                                => array( self::path( null ), self::NEUTRAL_LEAD ),
			'an unknown name on a wrapper'             => array( self::path( 'acme' ), self::NEUTRAL_LEAD ),
			'an unknown name on the scope'             => array( self::path( 'acme', 'scope' ), self::NEUTRAL_LEAD ),
			"an unknown name in a {$names[0]} wrapper" => array( self::nested( null, $names[0], 'acme' ), self::NEUTRAL_LEAD ),
		);
		foreach ( $names as $index => $name ) {
			$lead                                   = self::lead_600( $name );
			$other                                  = $names[ ( $index + 1 ) % count( $names ) ];
			$out[ "$name on a wrapper" ]            = array( self::path( $name ), $lead );
			$out[ "$name on the scope" ]            = array( self::path( $name, 'scope' ), $lead );
			$out[ "$name on the scope, in $other" ] = array( self::nested( null, $other, $name ), $lead );
		}
		return $out;
	}

	/**
	 * A scheme's lead at step 600, in lower case.
	 *
	 * @param string $scheme A product's name.
	 */
	private static function lead_600( string $scheme ): string {
		return strtolower( self::palette_families()[ self::schemes()[ $scheme ]['lead'] ]['600'] ?? '' );
	}

	/**
	 * The lead's step 600 that the README's rules for data-moodring give the nearest scope on a
	 * path: the scope's own name decides, and a name with no scheme is the neutral gray. With
	 * none of its own, the names around it decide when they are all the same, and a scope with
	 * no name anywhere is neutral. Null where the names around it differ, which the README
	 * leaves undefined, or where the path has no scope.
	 *
	 * @param array $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	private static function expected_lead( array $path ): ?string {
		$scope = null;
		foreach ( $path as $index => $node ) {
			$scope = in_array( self::SCOPE, $node['classes'], true ) ? $index : $scope;
		}
		if ( null === $scope ) {
			return null;
		}
		$known = array_keys( self::schemes() );
		$own   = $path[ $scope ]['attrs']['data-moodring'] ?? null;
		if ( null !== $own ) {
			return in_array( $own, $known, true ) ? self::lead_600( $own ) : self::NEUTRAL_LEAD;
		}
		$around = array();
		foreach ( array_slice( $path, 0, $scope ) as $node ) {
			if ( isset( $node['attrs']['data-moodring'] ) ) {
				$around[ $node['attrs']['data-moodring'] ] = true;
			}
		}
		if ( array() === $around ) {
			return self::NEUTRAL_LEAD;
		}
		if ( count( $around ) > 1 ) {
			return null;
		}
		$name = (string) array_key_first( $around );
		return in_array( $name, $known, true ) ? self::lead_600( $name ) : self::NEUTRAL_LEAD;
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
		$this->holds_with_and_without_conditions(
			function (): void {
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
		);
	}

	/**
	 * Spacing, type sizes, weights, the control height, the radii, the smallest target and the
	 * focus ring are custom properties with the values in tokens/primitives.json. The scales are
	 * numbered from the smallest, and have no step beyond the decided ones (brief MR-02. Spec,
	 * Tokens, decisions 7 and 14).
	 */
	public function test_spacing_type_weights_radius_and_control_height_are_custom_properties_with_the_decided_values(): void {
		$this->holds_with_and_without_conditions(
			function (): void {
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

				$this->assertSame( array( 400, 600 ), $primitives['type']['weights'], 'Spec, Tokens: weights 400 and 600.' );
				$this->assertSame(
					array(
						'control' => '2px',
						'panel'   => '3px',
						'round'   => '50%',
					),
					$primitives['radius'],
					'Decision 7: 2px on controls, 3px on panels. A radio alone is round (issue 4, "Settled before building").'
				);
				$this->assertSame( '24px', $primitives['target_size']['min'], 'Spec, Accessibility: targets of at least 24 by 24 pixels.' );

				foreach ( $primitives['type']['weights'] as $weight ) {
					$this->assertSame( (string) $weight, $props[ "--moodring-font-weight-$weight" ] ?? null, "Weight $weight" );
				}

				$this->assertSame( '40px', $primitives['control_height'] );
				$this->assertSame( $primitives['control_height'], $props['--moodring-control-height'] ?? null );
				$this->assertSame( '2px', $props['--moodring-radius-control'] ?? null );
				$this->assertSame( '3px', $props['--moodring-radius-panel'] ?? null );
				$this->assertSame( '24px', $props['--moodring-target-min'] ?? null );
				$this->assertSame( '400', $props['--moodring-font-weight-400'] ?? null );
				$this->assertSame( '600', $props['--moodring-font-weight-600'] ?? null );
				$this->assertSame( $primitives['focus_ring']['width'], $props['--moodring-focus-ring-width'] ?? null );
				$this->assertSame( $primitives['focus_ring']['offset'], $props['--moodring-focus-ring-offset'] ?? null );
			}
		);
	}

	/**
	 * The scope's text is set in wp-admin's own font stack, at wp-admin's body size (brief MR-02.
	 * Spec, Tokens).
	 */
	public function test_the_font_is_wp_admins_own_stack_at_the_body_size(): void {
		$this->holds_with_and_without_conditions(
			function (): void {
				$scope = self::path( null );
				$this->assertSame( self::WP_ADMIN_FONT, self::css()->value( $scope, 'font-family' ) );
				$this->assertSame( '13px', self::css()->value( $scope, 'font-size' ) );
			}
		);
	}

	/**
	 * Everything inside a scope is set in wp-admin's own stack too: no rule gives a control, a
	 * label, a heading or a link another font, in any scheme, at rest or in any state (brief
	 * MR-02. Spec, Tokens). wp-admin's forms.css sets font-family: inherit on its controls, so a
	 * browser shows the scope's font on them only when nothing here sets another (MR-08).
	 *
	 * @dataProvider elements_in_a_scope
	 *
	 * @param string $tag     The element.
	 * @param array  $classes Its classes.
	 * @phpstan-param list<string> $classes
	 */
	public function test_the_font_is_wp_admins_own_stack_on_everything_in_the_scope( string $tag, array $classes ): void {
		$this->holds_with_and_without_conditions(
			function () use ( $tag, $classes ): void {
				foreach ( self::contexts() as $name => [ $scope ] ) {
					foreach ( array( array(), array( 'hover' ), array( 'focus', 'focus-visible' ), array( 'checked' ), array( 'disabled' ) ) as $states ) {
						$path = array_merge( $scope, array( Stylesheet::node( 'div', array( 'moodring-field' ) ), Stylesheet::node( $tag, $classes, array(), $states ) ) );
						$this->assertSame( self::WP_ADMIN_FONT, self::css()->inherited_value( $path, 'font-family' ), "$name: a $tag (" . implode( ' ', $states ) . ") is in wp-admin's stack." );
					}
				}
			}
		);
	}

	/**
	 * Elements inside a scope, for a data provider.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function elements_in_a_scope(): array {
		return array(
			'a field'     => array( 'input', array() ),
			'a button'    => array( 'button', array( 'button', 'button-primary' ) ),
			'a list'      => array( 'select', array() ),
			'a text box'  => array( 'textarea', array() ),
			'a label'     => array( 'label', array() ),
			'a link'      => array( 'a', array() ),
			'a heading'   => array( 'h2', array() ),
			'a paragraph' => array( 'p', array( 'description' ) ),
			'a cell'      => array( 'td', array() ),
			'a span'      => array( 'span', array() ),
		);
	}

	/**
	 * Every font-family the stylesheet declares, on any selector, is wp-admin's stack or inherit,
	 * so a rule for an element the test above does not list cannot set another font (brief MR-02.
	 * Spec, Tokens).
	 */
	public function test_every_font_family_the_stylesheet_declares_is_wp_admins_stack(): void {
		$props = self::css()->custom_properties( self::path( null ) );
		$found = 0;
		foreach ( self::css()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( 'font-family' !== $name && '--moodring-font-family' !== $name ) {
					continue;
				}
				++$found;
				$resolved = (string) preg_replace_callback(
					'/var\(\s*(--[\w-]+)\s*\)/',
					static fn ( array $m ): string => $props[ $m[1] ] ?? $m[0],
					$value
				);
				$this->assertContains( $resolved, array( self::WP_ADMIN_FONT, 'inherit' ), "$name: $value" );
			}
		}
		$this->assertGreaterThan( 0, $found );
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
		$this->holds_with_and_without_conditions(
			function () use ( $scheme, $where ): void {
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
		);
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
		$this->holds_with_and_without_conditions(
			function () use ( $scheme ): void {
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
				$this->assertSame( self::NEUTRAL_LEAD, self::props( $sibling )['--moodring-lead-600'] ?? null, 'A scope outside the wrapper keeps the neutral lead.' );
				$this->assert_scheme( null, $sibling, "A scope outside the $scheme wrapper" );
			}
		);
	}

	/**
	 * A scope with no scheme, or with a name that has none, takes wp-admin's gray-70 as its
	 * lead's step 600, so its fill and focus ring are gray-70 with white text on the fill (issue
	 * 2, Rob Clark's first answer, 12 December 2026).
	 *
	 * @dataProvider unschemed
	 *
	 * @param array $path A path to a scope with no known scheme.
	 * @phpstan-param list<Node> $path
	 */
	public function test_a_scope_with_no_scheme_takes_the_neutral_gray_70_lead( array $path ): void {
		$this->holds_with_and_without_conditions(
			function () use ( $path ): void {
				$props = self::props( $path );
				$this->assertSame( self::NEUTRAL_LEAD, strtolower( self::tokens( 'palette' )['neutral']['gray']['70'] ) );
				$this->assertSame( self::NEUTRAL_LEAD, $props['--moodring-lead-600'] ?? null );
				$this->assertSame( self::NEUTRAL_LEAD, $props['--moodring-fill'] ?? null );
				$this->assertSame( '#ffffff', $props['--moodring-on-fill'] ?? null );
				$this->assertSame( self::NEUTRAL_LEAD, $props['--moodring-focus-ring-color'] ?? null );
			}
		);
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
			'an empty name on a scope'   => array( self::path( '', 'scope' ) ),
			'an unknown name in method'  => array( self::nested( null, 'method', 'acme' ) ),
			'an unknown name in capstan' => array( self::nested( 'capstan', null, 'acme' ) ),
			'an empty name in backplane' => array( self::nested( null, 'backplane', '' ) ),
			'capitals in method'         => array( self::nested( null, 'method', 'METHOD' ) ),
		);
	}

	/**
	 * A scope with no scheme still has every token a scheme sets: each step of the lead and of
	 * both supports, the fill, the text on it and the ring. Each comes from wp-admin's grays, in
	 * the mapping the builder listed, the same for the lead and the supports so that a support
	 * never looks like a state. Gray-70 stays the fill and the ring (issue 2, "Settled after the
	 * first review").
	 *
	 * @dataProvider unschemed
	 *
	 * @param array $path A path to a scope with no known scheme.
	 * @phpstan-param list<Node> $path
	 */
	public function test_a_scope_with_no_scheme_sets_every_scheme_token_from_the_grays( array $path ): void {
		$this->holds_with_and_without_conditions(
			function () use ( $path ): void {
				$props   = self::props( $path );
				$grays   = array_map( 'strtolower', self::tokens( 'palette' )['neutral']['gray'] );
				$schemed = self::props( self::path( 'method' ) );
				foreach ( array_keys( $schemed ) as $token ) {
					$this->assertArrayHasKey( $token, $props, "A Method scope has $token, so a scope with no scheme has it too." );
				}
				foreach ( self::ROLES as $role ) {
					foreach ( array_keys( self::NEUTRAL_STEPS ) as $step ) {
						$this->assertContains( $props[ "--moodring-$role-$step" ] ?? null, $grays, "--moodring-$role-$step is one of wp-admin's grays." );
					}
				}
				$this->assertSame( self::NEUTRAL_LEAD, $grays['70'] );
				$this->assertSame( '70', self::NEUTRAL_STEPS['600'], 'Gray-70 is the neutral step 600, as settled.' );
				$this->assert_scheme( null, $path, 'A scope with no scheme' );
			}
		);
	}

	/**
	 * The neutral grays keep the palette's rules for a step, so that a component may put dark
	 * text on 50 to 500 and white text on 600 to 950 whatever the scheme, and each step is no
	 * lighter than the one before it (Spec, Palette).
	 */
	public function test_the_neutral_steps_keep_the_palettes_text_rules_and_order(): void {
		$this->holds_with_and_without_conditions(
			function (): void {
				$props = self::props( self::path( null ) );
				$dark  = strtolower( self::tokens( 'palette' )['text']['dark'] );
				$last  = null;
				foreach ( array_keys( self::NEUTRAL_STEPS ) as $step ) {
					$hex   = $props[ "--moodring-lead-$step" ] ?? '';
					$text  = (int) $step <= 500 ? $dark : '#ffffff';
					$ratio = self::contrast( $text, $hex );
					$this->assertGreaterThanOrEqual( 4.5, $ratio, sprintf( 'Step %s, %s, with %s text: %.2f:1.', $step, $hex, $text, $ratio ) );
					if ( null !== $last ) {
						$this->assertLessThanOrEqual( $last, self::luminance( $hex ), "Step $step is no lighter than the step before it." );
					}
					$last = self::luminance( $hex );
				}
			}
		);
	}

	/**
	 * A scope's own data-moodring decides, whatever wraps it: a known name gives that scheme
	 * whether the wrapper names the same scheme, another, an unknown one or none, and wherever
	 * the wrapper sits (issue 2, "Settled after the first review").
	 *
	 * @dataProvider own_and_wrapper
	 *
	 * @param string      $own     The scope's own data-moodring.
	 * @param string|null $wrapper The wrapper's data-moodring.
	 */
	public function test_a_scopes_own_scheme_decides_whatever_wraps_it( string $own, ?string $wrapper ): void {
		$this->holds_with_and_without_conditions(
			function () use ( $own, $wrapper ): void {
				$label = 'A ' . ( $wrapper ?? 'plain' ) . " wrapper around a $own scope";
				foreach ( array(
					'parent'      => self::nested( null, $wrapper, $own ),
					'further out' => self::nested( $wrapper, null, $own ),
				) as $where => $path ) {
					$this->assert_scheme( $own, $path, "$label, wrapper as its $where" );
					$this->assert_scheme( $own, array_merge( $path, array( Stylesheet::node( 'input' ) ) ), "$label, wrapper as its $where, a control in it" );
				}
			}
		);
	}

	/**
	 * Each scheme on the scope, inside a wrapper of each scheme, an unknown one or none.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function own_and_wrapper(): array {
		$out = array();
		foreach ( array_keys( self::schemes() ) as $own ) {
			foreach ( array_merge( array_keys( self::schemes() ), array( 'acme', null ) ) as $wrapper ) {
				$out[ "$own in " . ( $wrapper ?? 'no wrapper' ) ] = array( $own, $wrapper );
			}
		}
		return $out;
	}

	/**
	 * A wrapper decides for a scope with no attribute of its own, and only for that: a scope
	 * that names no known scheme stays neutral inside any product's wrapper (issue 2, "Settled
	 * after the first review").
	 *
	 * @dataProvider scheme_names
	 *
	 * @param string $wrapper The wrapper's scheme.
	 */
	public function test_a_wrapper_decides_only_for_a_scope_with_no_attribute_of_its_own( string $wrapper ): void {
		$this->holds_with_and_without_conditions(
			function () use ( $wrapper ): void {
				$this->assert_scheme( $wrapper, self::nested( null, $wrapper, null ), "A plain scope in a $wrapper wrapper" );
				foreach ( array( 'acme', '', strtoupper( $wrapper ), "$wrapper-x" ) as $own ) {
					foreach ( array(
						'parent'      => self::nested( null, $wrapper, $own ),
						'further out' => self::nested( $wrapper, null, $own ),
					) as $where => $path ) {
						$this->assert_scheme( null, $path, "A scope named \"$own\" with a $wrapper wrapper as its $where" );
					}
				}
			}
		);
	}

	/**
	 * Nesting is supported when every data-moodring around and on a scope gives the same name: a
	 * wrapper inside a wrapper, a wrapper inside a scope that names its scheme, and a scope with
	 * no name of its own inside either. The scope, a control in it and the ring on a focused
	 * control all take that scheme, and so does every scope on the way down (issue 2, "Settled
	 * after the second review". README, data-moodring).
	 *
	 * @dataProvider scheme_names
	 *
	 * @param string $scheme The name every data-moodring gives.
	 */
	public function test_the_same_name_nested_gives_that_scheme( string $scheme ): void {
		$this->holds_with_and_without_conditions(
			function () use ( $scheme ): void {
				$lead    = self::lead_600( $scheme );
				$named   = array( 'data-moodring' => $scheme );
				$wrapper = Stylesheet::node( 'div', array( 'postbox' ), $named );
				$plain   = Stylesheet::node( 'div', array( self::SCOPE ) );
				$scope   = Stylesheet::node( 'div', array( self::SCOPE ), $named );
				$cases   = array(
					'a wrapper inside a wrapper, around a plain scope'      => array( $wrapper, $wrapper, $plain ),
					'a wrapper inside a wrapper, around a scope naming it' => array( $wrapper, $wrapper, $scope ),
					'a plain scope inside a scope that names it'           => array( $scope, $plain ),
					'a wrapper inside a scope that names it, around a plain scope' => array( $scope, $wrapper, $plain ),
					'a scope naming it inside a scope that names it'       => array( $scope, $scope ),
					'a plain scope inside a plain scope inside a wrapper'  => array( $wrapper, $plain, $plain ),
					'a plain scope inside a wrapper inside a scope inside a wrapper' => array( $wrapper, $scope, $wrapper, $plain ),
				);
				foreach ( $cases as $label => $nodes ) {
					$path = array_merge( array( Stylesheet::node( 'html' ), Stylesheet::node( 'body', array( 'wp-admin' ) ) ), $nodes );
					$this->assertSame( $lead, self::expected_lead( $path ), "The README's rules give $label the $scheme lead." );
					$length = count( $path );
					for ( $depth = 3; $depth <= $length; $depth++ ) {
						$prefix = array_slice( $path, 0, $depth );
						if ( in_array( self::SCOPE, end( $prefix )['classes'], true ) ) {
							$this->assert_scheme( $scheme, $prefix, "$scheme, $label, the scope at depth $depth" );
						}
					}
					$this->assert_scheme( $scheme, array_merge( $path, array( Stylesheet::node( 'input' ) ) ), "$scheme, $label, a control in it" );
					$focused = array_merge( $path, array( Stylesheet::node( 'div', array( 'moodring-field' ) ), Stylesheet::node( 'button', array(), array(), array( 'focus', 'focus-visible' ) ) ) );
					$this->assert_ring( $focused, $lead, "$scheme, $label, a focused button" );
					$this->assert_ring( array_merge( array_slice( $path, 0, -1 ), array( Stylesheet::node( 'div', end( $path )['classes'], end( $path )['attrs'], array( 'focus', 'focus-visible' ) ) ) ), $lead, "$scheme, $label, the focused scope" );
				}
			}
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
		$this->holds_with_and_without_conditions(
			function () use ( $scheme ): void {
				$this->assertSame( '600', self::tokens( 'schemes' )['fill_step'] );
				$lead = self::schemes()[ $scheme ]['lead'];
				foreach ( array( 'scope', 'wrapper' ) as $where ) {
					$props = self::props( self::path( $scheme, $where ) );
					$this->assertSame( strtolower( self::palette_families()[ $lead ]['600'] ?? '' ), $props['--moodring-fill'] ?? null, "$scheme on the $where: the fill is $lead 600." );
					$this->assertSame( '#ffffff', $props['--moodring-on-fill'] ?? null, "$scheme on the $where: text on the fill is white." );
				}
			}
		);
	}

	/**
	 * Every selector in the compiled stylesheet has the scope class in it, with nothing but
	 * descendant or child combinators after it, so its subject is the scope or inside it. No rule
	 * sits on :root, html or body (brief MR-02. AGENTS.md rule 3. Spec, Markup and CSS rules).
	 */
	public function test_no_selector_in_the_compiled_stylesheet_matches_outside_the_scope(): void {
		$this->assertNotSame( array(), self::css()->rules );
		$text    = (string) file_get_contents( self::root() . '/dist/mood-ring.css' );
		$charset = self::without_the_charset_line( $text ) !== $text;
		foreach ( self::css()->at_rules as $index => $at_rule ) {
			if ( 0 === $index && $charset ) {
				$this->assertSame( substr( self::CHARSET, 0, -1 ), $at_rule );
				continue;
			}
			$this->assertMatchesRegularExpression( '/^@(media|supports)\b/i', $at_rule, 'The only at-rules are @media and @supports, whose rules this test reads, and the charset on the first line.' );
		}
		$text = (string) preg_replace( '#/\*.*?\*/#s', '', self::without_the_charset_line( $text ) );
		preg_match_all( '/@(-?[a-z][\w-]*)/i', $text, $named );
		foreach ( $named[1] as $at_name ) {
			$this->assertContains( strtolower( $at_name ), array( 'media', 'supports' ), "dist/mood-ring.css has @$at_name." );
		}
		foreach ( self::css()->rules as $rule ) {
			$this->assertMatchesRegularExpression( '/^$|^@(media|supports)\b/', $rule['within'], 'A rule sits at the top level or in @media or @supports.' );
			foreach ( $rule['selectors'] as $selector ) {
				$scoped   = false;
				$previous = null;
				foreach ( Stylesheet::parse_selector( $selector ) as $step ) {
					// A sibling of the scope is outside it. A sibling of an element inside it is not.
					$this->assertFalse( null !== $previous && in_array( $step['combinator'], array( '+', '~' ), true ) && in_array( self::SCOPE, $previous['compound']['classes'], true ), "\"$selector\" matches a sibling of the scope." );
					$scoped   = $scoped || in_array( self::SCOPE, $step['compound']['classes'], true );
					$previous = $step;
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
		$this->holds_with_and_without_conditions(
			function () use ( $tag ): void {
				$ring = self::tokens( 'primitives' )['focus_ring'];
				$this->assertSame( '2px', $ring['width'] );
				$this->assertSame( '600', $ring['step'] );
				$this->assertSame( '2px', $ring['offset'] );

				foreach ( self::contexts() as $name => [ $scope, $lead ] ) {
					$path = array_merge( $scope, array( Stylesheet::node( 'div', array( 'moodring-field' ) ), Stylesheet::node( $tag, array(), array(), array( 'focus', 'focus-visible' ) ) ) );
					$this->assert_ring( $path, $lead, "$name: a focused $tag" );
				}
			}
		);
	}

	/**
	 * Asserts the ring on a focused node: its width, style, color and offset, each read as the
	 * cascade gives it, so that a longhand after the ring's rule cannot change it unseen.
	 *
	 * @param array  $path The nodes from the root to the focused one.
	 * @phpstan-param list<Node> $path
	 * @param string $lead The lead's step 600.
	 * @param string $what What is focused, for the message.
	 */
	private function assert_ring( array $path, string $lead, string $what ): void {
		$this->assertSame( '2px', self::css()->value( $path, 'outline-width' ), "$what: the ring is 2px wide." );
		$this->assertSame( 'solid', strtolower( (string) self::css()->value( $path, 'outline-style' ) ), "$what: the ring is solid." );
		$this->assertSame( strtolower( $lead ), strtolower( (string) self::css()->value( $path, 'outline-color' ) ), "$what: the ring is the lead's 600, $lead." );
		$this->assertSame( '2px', self::css()->value( $path, 'outline-offset' ), "$what: the ring sits 2px off." );
	}

	/**
	 * A focused scope element gets the ring too, in every scheme and with none, wherever its
	 * scheme is named, and only on :focus-visible (issue 2, "Settled after the first review".
	 * Spec, Accessibility: "on every focusable element").
	 */
	public function test_a_focused_scope_element_gets_the_ring(): void {
		$this->holds_with_and_without_conditions(
			function (): void {
				$cases = array(
					'no scheme'      => array( array( null, null, null ), self::NEUTRAL_LEAD ),
					'unknown scheme' => array( array( null, null, 'acme' ), self::NEUTRAL_LEAD ),
					'acme in method' => array( array( null, 'method', 'acme' ), self::NEUTRAL_LEAD ),
				);
				foreach ( self::schemes() as $name => $scheme ) {
					$lead                          = self::palette_families()[ $scheme['lead'] ]['600'] ?? '';
					$cases[ "$name on the scope" ] = array( array( null, null, $name ), $lead );
					$cases[ "$name on a wrapper" ] = array( array( null, $name, null ), $lead );
					$cases[ "$name further out" ]  = array( array( $name, null, null ), $lead );
					$cases[ "$name in acme" ]      = array( array( null, 'acme', $name ), $lead );
				}
				foreach ( $cases as $name => [ [ $outer, $wrapper, $own ], $lead ] ) {
					$this->assert_ring( self::nested( $outer, $wrapper, $own, array(), array( 'focus', 'focus-visible' ) ), $lead, "$name: the focused scope" );
					$clicked = self::nested( $outer, $wrapper, $own, array(), array( 'focus' ) );
					$this->assertNull( self::css()->value( $clicked, 'outline-style' ), "$name: a scope with :focus alone has no ring." );
					$this->assertNull( self::css()->value( $clicked, 'outline-offset' ), "$name: a scope with :focus alone has no offset." );
				}
			}
		);
	}

	/**
	 * No rule in the stylesheet takes the ring off the element it is keyed to. For every selector
	 * of every rule, including a rule inside a condition, a focused element is built that the
	 * selector matches, with each class, attribute and state the selector asks for, inside scopes
	 * with each scheme and with none. Each one gets the whole ring. A component's rule reaches
	 * 0,2,0, as the ring's does, so a rule keyed on a class can beat the ring by coming later.
	 * The tests above focus elements with no class, and would not see it (spec, Accessibility:
	 * "on every focusable element". Second review of pull request 16, finding 2).
	 */
	public function test_no_rule_takes_the_ring_off_the_element_it_is_keyed_to(): void {
		$this->holds_with_and_without_conditions(
			function (): void {
				$checked = 0;
				foreach ( self::compiled()->rules as $rule ) {
					foreach ( $rule['selectors'] as $selector ) {
						foreach ( self::focused_witnesses( $selector ) as $label => [ $path, $lead ] ) {
							$this->assertTrue( Stylesheet::matches( $selector, $path ), "The element built for \"$selector\" ($label) matches it." );
							$this->assert_ring( $path, $lead, "\"$selector\", $label" );
							++$checked;
						}
					}
				}
				$this->assertGreaterThan( 0, $checked );
			}
		);
	}

	/**
	 * Focused elements that one selector matches, each inside a scope whose scheme is named in a
	 * different place, with the lead's step 600 the ring must take there. The selector's own
	 * compounds give each element its tag, classes, attributes and states. The subject is also
	 * focused from the keyboard, and is a button where the selector names no tag. A subject that
	 * must be disabled cannot take focus, so it has no witness. Where the names around a scope
	 * differ, which the README leaves undefined, there is no witness either.
	 *
	 * @param string $selector One complex selector from the stylesheet.
	 * @return array<string, array{0: list<Node>, 1: string}>
	 */
	private static function focused_witnesses( string $selector ): array {
		$steps = Stylesheet::parse_selector( $selector );
		$last  = count( $steps ) - 1;
		$scope = null;
		foreach ( $steps as $index => $step ) {
			if ( null === $scope && in_array( self::SCOPE, $step['compound']['classes'], true ) ) {
				$scope = $index;
			}
		}
		// A rule on a pseudo-element, such as ::before, styles that and not its element's outline.
		if ( null === $scope || in_array( 'disabled', $steps[ $last ]['compound']['pseudos'], true ) || '::' === $steps[ $last ]['combinator'] ) {
			return array();
		}
		$element = static function ( array $compound, string $tag, array $states ): array {
			$attrs = array();
			foreach ( $compound['attrs'] as [ $name, $value ] ) {
				$attrs[ $name ] = $value ?? '';
			}
			$type = null === $compound['type'] || '*' === $compound['type'] ? $tag : $compound['type'];
			return Stylesheet::node( $type, $compound['classes'], $attrs, array_values( array_unique( array_merge( array_diff( $compound['pseudos'], array( 'root' ) ), $states ) ) ) );
		};

		$names  = array_keys( self::schemes() );
		$places = array(
			'no scheme'                      => array( null, null ),
			'an unknown name on it'          => array( null, 'acme' ),
			"an unknown name in {$names[0]}" => array( $names[0], 'acme' ),
		);
		foreach ( $names as $index => $name ) {
			$places[ "$name on a wrapper" ] = array( $name, null );
			$places[ "$name on the scope" ] = array( null, $name );
			$places[ "$name in another" ]   = array( $names[ ( $index + 1 ) % count( $names ) ], $name );
		}

		$out = array();
		foreach ( $places as $label => [ $wrapper, $own ] ) {
			$path = array(
				Stylesheet::node( 'html' ),
				Stylesheet::node( 'body', array( 'wp-admin', 'wp-core-ui' ) ),
				Stylesheet::node( 'div', array( 'wrap' ), null === $wrapper ? array() : array( 'data-moodring' => $wrapper ) ),
			);
			// A compound followed by + or ~ is a sibling before the next one, not an element around it.
			$siblings = array();
			foreach ( $steps as $index => $step ) {
				$states = $index === $last ? array( 'focus', 'focus-visible' ) : array();
				$node   = $element( $step['compound'], $index === $last ? 'button' : 'div', $states );
				if ( $index === $scope && null !== $own && ! array_key_exists( 'data-moodring', $node['attrs'] ) ) {
					$node['attrs']['data-moodring'] = $own;
				}
				if ( in_array( $steps[ $index + 1 ]['combinator'] ?? '', array( '+', '~' ), true ) ) {
					$siblings[] = $node;
					continue;
				}
				if ( array() !== $siblings ) {
					$node['before'] = $siblings;
					$siblings       = array();
				}
				$path[] = $node;
			}
			$lead = self::expected_lead( $path );
			if ( null !== $lead ) {
				$out[ $label ] = array( $path, $lead );
			}
		}
		return $out;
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
		$this->holds_with_and_without_conditions(
			function (): void {
				$scope = self::path( 'method' );
				foreach ( array( 'focus-visible' => array( 'focus', 'focus-visible' ) ) as $why => $states ) {
					$this->assertSame( 'solid', self::css()->value( array_merge( $scope, array( Stylesheet::node( 'button', array(), array(), $states ) ) ), 'outline-style' ), $why );
				}
				foreach ( array(
					'clicked, :focus alone' => array( 'focus' ),
					'hovered'               => array( 'hover' ),
					'at rest'               => array(),
				) as $why => $states ) {
					$path = array_merge( $scope, array( Stylesheet::node( 'button', array(), array(), $states ) ) );
					$this->assertNull( self::css()->value( $path, 'outline-style' ), "A button $why has no ring." );
					$this->assertNull( self::css()->value( $path, 'outline-color' ), "A button $why has no ring color." );
					$this->assertNull( self::css()->value( $path, 'outline-offset' ), "A button $why has no offset." );
				}
			}
		);
	}

	/**
	 * The focus ring passes 3:1 on white in every scheme and with none (Spec, Accessibility).
	 */
	public function test_the_focus_ring_passes_3_to_1_on_white(): void {
		$this->holds_with_and_without_conditions(
			function (): void {
				foreach ( self::contexts() as $name => [ $scope ] ) {
					$color = self::props( $scope )['--moodring-focus-ring-color'] ?? '';
					$this->assertGreaterThanOrEqual( 3.0, self::contrast( $color, '#ffffff' ), "$name: the ring, $color, on white." );
				}
			}
		);
	}

	/**
	 * Every text and background token pair the stylesheet defines, --moodring-on-X on
	 * --moodring-X, passes 4.5:1 in every scheme and with none, with the name on a wrapper and on
	 * the scope itself. The pairs are found in every rule of the stylesheet, so a new one is
	 * checked without a change here (brief MR-02. Spec, Testing and Accessibility. Second review
	 * of pull request 16, finding 3).
	 */
	public function test_every_text_and_background_token_pair_passes_4_5_to_1(): void {
		$this->holds_with_and_without_conditions(
			function (): void {
				// The scope's own pairs. A component's pair, such as --moodring-on-button-fill, sits on
				// the element the component draws, and is read there (decision 23. Issue 4).
				$pairs = array();
				foreach ( self::compiled()->rules as $rule ) {
					if ( ! self::is_the_scopes_rule( $rule ) ) {
						continue;
					}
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
		);
	}

	/**
	 * Every token that may hold a raw value, with its value from tokens/: the palette, the grays,
	 * white, the status and text colors, and the primitives. Names are as pull request 16 lists
	 * them. A scheme's tokens are not here: they take their values from these.
	 *
	 * @return array<string, string>
	 */
	private static function decided_tokens(): array {
		$palette    = self::tokens( 'palette' );
		$primitives = self::tokens( 'primitives' );
		$out        = array( '--moodring-white' => $palette['neutral']['white'] );
		foreach ( self::palette_families() as $family => $steps ) {
			foreach ( $steps as $step => $hex ) {
				$out[ "--moodring-$family-$step" ] = $hex;
			}
		}
		foreach ( $palette['neutral']['gray'] as $step => $hex ) {
			$out[ "--moodring-gray-$step" ] = $hex;
		}
		foreach ( $palette['status'] as $name => $hex ) {
			$out[ "--moodring-status-$name" ] = $hex;
		}
		foreach ( $palette['text'] as $name => $hex ) {
			$out[ "--moodring-text-$name" ] = $hex;
		}
		foreach ( $primitives['spacing'] as $index => $value ) {
			$out[ '--moodring-space-' . ( $index + 1 ) ] = $value;
		}
		foreach ( $primitives['type']['sizes'] as $index => $value ) {
			$out[ '--moodring-font-size-' . ( $index + 1 ) ] = $value;
		}
		$out['--moodring-font-size-body']       = $primitives['type']['body_size'];
		$out['--moodring-font-size-page-title'] = $primitives['type']['page_title_size'];
		$out['--moodring-radius-control']       = $primitives['radius']['control'];
		$out['--moodring-radius-panel']         = $primitives['radius']['panel'];
		$out['--moodring-radius-round']         = $primitives['radius']['round'];
		$out['--moodring-border-width']         = $primitives['border_width'];
		$out['--moodring-control-height']       = $primitives['control_height'];
		$out['--moodring-target-min']           = $primitives['target_size']['min'];
		$out['--moodring-focus-ring-width']     = $primitives['focus_ring']['width'];
		$out['--moodring-focus-ring-offset']    = $primitives['focus_ring']['offset'];
		return array_map( 'strtolower', $out );
	}

	/**
	 * In the compiled stylesheet, a raw color or length appears only as the value of a
	 * --moodring- token that tokens/ decides, and it is the value there. Every other declaration,
	 * and every other custom property, takes its values from tokens (brief MR-02. AGENTS.md
	 * rule 4).
	 */
	public function test_compiled_rules_take_colors_and_lengths_only_from_tokens(): void {
		$raw = '/#[0-9a-f]{3,8}\b|\b(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix|light-dark)\s*\(|(?<![\w-])-?\d*\.?\d+(?:(?:px|rem|em|ch|vw|vh|vmin|vmax|pt|cm|mm|in|q)\b|%)/i';
		// The same with no percentage: allowed outside the properties held to tokens (Rob Clark on issue 20).
		$no_pct = '/#[0-9a-f]{3,8}\b|\b(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix|light-dark)\s*\(|(?<![\w-])-?\d*\.?\d+(?:px|rem|em|ch|vw|vh|vmin|vmax|pt|cm|mm|in|q)\b/i';
		$named  = '/(?<![\w-])(white|black|red|green|blue|gray|grey|orange|purple|teal|silver|navy|transparent)(?![\w-])/i';
		// The same without transparent, one of the linter's keywords, which a color property may hold
		// (Rob Clark on issue 20, "Settled after the first review").
		$named_ordinary = '/(?<![\w-])(white|black|red|green|blue|gray|grey|orange|purple|teal|silver|navy)(?![\w-])/i';
		$decided        = self::decided_tokens();
		foreach ( self::css()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( str_starts_with( $name, '--moodring-' ) ) {
					if ( preg_match( $raw, $value ) || preg_match( $named, $value ) ) {
						$this->assertArrayHasKey( $name, $decided, "$name holds a raw value, $value, and is not a token from tokens/." );
						$this->assertSame( $decided[ $name ] ?? null, strtolower( $value ), "$name holds a raw value that is not the one in tokens/." );
					}
					continue;
				}
				$this->assertStringStartsNotWith( '--', $name, "Only --moodring- tokens: $name" );
				if ( 'font-family' === $name ) {
					// Held to wp-admin's stack by test_every_font_family_the_stylesheet_declares_is_wp_admins_stack.
					continue;
				}
				// A percentage is allowed outside the properties held to tokens (Rob Clark on issue 20).
				$this->assertDoesNotMatchRegularExpression( preg_match( self::HELD_TO_TOKENS, $name ) ? $raw : $no_pct, $value, "$name: $value" );
				$this->assertDoesNotMatchRegularExpression( $named_ordinary, $value, "$name: $value" );
			}
		}
	}

	/**
	 * In the compiled stylesheet, a --moodring- token that tokens/ does not decide holds nothing
	 * but one var() of another --moodring- token, so a raw value cannot pass in a unit or a form
	 * that a list of refused ones leaves out, such as 0.375pc. A token tokens/ decides holds its
	 * value from there, or a var(). The weights are decided in tokens/primitives.json. The font
	 * stack is not held there, so it is held here to wp-admin's own (brief MR-02. AGENTS.md rule
	 * 4. Second review of pull request 16, follow-up 6).
	 */
	public function test_a_token_that_tokens_does_not_decide_holds_only_a_var(): void {
		$decided = self::decided_tokens();
		foreach ( self::tokens( 'primitives' )['type']['weights'] as $weight ) {
			$decided[ "--moodring-font-weight-$weight" ] = (string) $weight;
		}
		$decided['--moodring-font-family'] = strtolower( self::WP_ADMIN_FONT );

		$only_var = '/^var\(\s*--moodring-[a-z0-9-]+\s*\)$/';
		$found    = 0;
		foreach ( self::compiled()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( ! str_starts_with( $name, '--' ) ) {
					continue;
				}
				++$found;
				$value = trim( $value );
				if ( preg_match( $only_var, $value ) ) {
					continue;
				}
				$this->assertArrayHasKey( $name, $decided, "$name is not decided in tokens/, so it may hold only a var(), not $value." );
				$this->assertSame( $decided[ $name ] ?? null, strtolower( $value ), "$name holds a value that is not the one tokens/ decides." );
			}
		}
		$this->assertGreaterThan( 0, $found );
	}

	/**
	 * Sass source with each interpolation, such as #{$side}, replaced by self::INTERPOLATION.
	 *
	 * @param string $text Sass source, with its comments taken out.
	 */
	private static function without_interpolations( string $text ): string {
		do {
			$before = $text;
			$text   = (string) preg_replace( '/#\{[^{}]*\}/', self::INTERPOLATION, $text );
		} while ( $text !== $before );
		return $text;
	}

	/**
	 * Every ordinary declaration in Sass source, as a property and its value: a name that is not a
	 * custom property or a Sass variable, then a colon, then a value that ends at a semicolon or
	 * a closing brace.
	 *
	 * @param string $text Sass source, with its comments and interpolations taken out.
	 * @return list<array{0: string, 1: string}>
	 */
	private static function source_declarations( string $text ): array {
		preg_match_all( '/(?:^|[;{])\s*([a-z_][\w-]*)\s*:\s*([^;{}]*)(?=[;}])/mi', $text, $found, PREG_SET_ORDER );
		return array_map( static fn ( array $one ): array => array( $one[1], trim( $one[2] ) ), $found );
	}

	/**
	 * Whether a property in the Sass source is held to tokens. A property named by an
	 * interpolation, such as #{$side}-gap or #{$property}, is held, since its name is not known
	 * until the build.
	 *
	 * @param string $name A property read by source_declarations().
	 */
	private static function is_held_in_source( string $name ): bool {
		return 1 === preg_match( self::HELD_TO_TOKENS, $name ) || str_contains( $name, self::INTERPOLATION );
	}

	/**
	 * The source reader reads a declaration that holds an interpolation, or whose property is
	 * named by one, so a raw value beside it is still seen (review of pull request 24, follow-up 6).
	 */
	public function test_the_source_reader_reads_declarations_with_interpolations(): void {
		$read = static fn ( string $sass ): array => self::source_declarations( self::without_interpolations( $sass ) );
		$this->assertSame( array( array( 'row-gap', '8px ' . self::INTERPOLATION ) ), $read( '.a { row-gap: 8px #{$more}; }' ) );
		$this->assertSame( array( array( 'row-gap', self::INTERPOLATION . ' 8px' ) ), $read( '.a { row-gap: #{map.get($m, "a")} 8px }' ) );
		$this->assertSame( array( array( 'border-' . self::INTERPOLATION . '-radius', '1pc' ) ), $read( '@mixin m($corner) { border-#{$corner}-radius: 1pc; }' ) );
		$this->assertSame( array( array( self::INTERPOLATION, '10%' ) ), $read( '.a { #{$property}: 10%; }' ) );
		$this->assertSame( array( array( 'row-gap', self::INTERPOLATION . ' 8px' ) ), $read( '.a { row-gap: #{1 + #{$n}} 8px; }' ) );
		$this->assertSame( array( array( 'gap', 'var(--moodring-space-1)' ), array( 'row-gap', '0.5pc' ) ), $read( ".a {\n  gap: var(--moodring-space-1);\n  &:hover { row-gap: 0.5pc; }\n}" ) );
		$this->assertSame( array(), $read( '.a:hover { }' ) );
		foreach ( array( 'border-' . self::INTERPOLATION . '-radius', self::INTERPOLATION, self::INTERPOLATION . '-size', 'inline-' . self::INTERPOLATION, 'row-gap' ) as $held ) {
			$this->assertTrue( self::is_held_in_source( $held ), "$held is held to tokens in the source." );
		}
		foreach ( array( 'inline-size', 'flex-basis' ) as $free ) {
			$this->assertFalse( self::is_held_in_source( $free ), "$free may hold a percentage in the source." );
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
			// An interpolation stands for something not known until the build, so a declaration that
			// holds one is still read, and a property named by one is held to tokens (review of pull
			// request 24, follow-up 6).
			$text = self::without_interpolations( $text );
			$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,8}\b|\b(rgba?|hsla?|hwb|oklch|oklab|lab|lch|color|color-mix|light-dark)\s*\(/i', $text, "$path has a raw color." );
			// An ordinary declaration, of any property, holds no number with a unit, whatever the
			// unit, so that none is left off a list (third review of pull request 16, follow-up 3).
			// A percentage is the one exception, outside the properties held to tokens.
			foreach ( self::source_declarations( $text ) as [ $name, $value ] ) {
				$refused = self::is_held_in_source( $name ) ? self::NUMBER_WITH_A_UNIT : self::NUMBER_WITH_A_UNIT_NOT_PERCENT;
				$this->assertDoesNotMatchRegularExpression( $refused, $value, "$path has a raw value in $name: $value" );
			}
			// A custom property or a Sass variable defined here is a token outside scss/tokens/.
			preg_match_all( '/(?:^|[;{])\s*((?:--|\$)[\w-]+)\s*:\s*([^;{}]*)/m', $text, $defined, PREG_SET_ORDER );
			foreach ( $defined as [ , $name, $value ] ) {
				// Any number with a unit, so that no unit is left off a list (follow-up 6).
				$this->assertDoesNotMatchRegularExpression( '/(?<![\w-])-?\d*\.?\d+([a-z]+|%)/i', $value, "$path defines $name with a raw length outside scss/tokens/." );
				$this->assertDoesNotMatchRegularExpression( '/(?<![\w-])(white|black|red|green|blue|gray|grey|orange|purple|teal|silver|navy)(?![\w-])/i', $value, "$path defines $name with a raw color outside scss/tokens/." );
			}
		}
		$this->assertGreaterThan( 0, $read, 'Some Sass sits outside scss/tokens/.' );
	}

	/**
	 * Whether a selector is made of nothing but the scope class and data-moodring attributes, with
	 * the scope class on its subject: the shape of a rule that sets tokens for a whole scope.
	 *
	 * @param string $selector One selector, with no commas.
	 */
	private static function is_scope_shaped( string $selector ): bool {
		$steps = Stylesheet::parse_selector( $selector );
		if ( ! in_array( self::SCOPE, $steps[ count( $steps ) - 1 ]['compound']['classes'], true ) ) {
			return false;
		}
		foreach ( $steps as $step ) {
			$compound = $step['compound'];
			if ( null !== $compound['type'] || array() !== $compound['ids'] || array() !== $compound['pseudos'] || array() !== array_diff( $compound['classes'], array( self::SCOPE ) ) ) {
				return false;
			}
			foreach ( $compound['attrs'] as [ $attribute ] ) {
				if ( 'data-moodring' !== $attribute ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Whether a rule is the scope's own: it has one selector, and that selector is `.moodring` and
	 * nothing else (Rob Clark on issue 20, "Settled after the first review").
	 *
	 * @param array $rule A rule of the stylesheet.
	 * @phpstan-param array{selectors: list<string>, declarations: list<array{0: string, 1: string}>, within: string, order: int} $rule
	 */
	private static function is_the_scopes_rule( array $rule ): bool {
		if ( 1 !== count( $rule['selectors'] ) ) {
			return false;
		}
		$steps = Stylesheet::parse_selector( $rule['selectors'][0] );
		if ( 1 !== count( $steps ) ) {
			return false;
		}
		$compound = $steps[0]['compound'];
		return null === $compound['type'] && array() === $compound['ids'] && array() === $compound['pseudos'] && array() === $compound['attrs'] && array( self::SCOPE ) === $compound['classes'];
	}

	/**
	 * Whether a selector is a scheme's: the scope class alone on its subject, keyed on
	 * data-moodring on the scope itself or on one wrapper around it, and on nothing else. A scope
	 * inside a scope, such as `.moodring .moodring`, is not a scheme's selector, and gets no rule
	 * of its own (Rob Clark on issue 20, "Settled after the first review").
	 *
	 * @param string $selector One selector, with no commas.
	 */
	private static function is_a_schemes_selector( string $selector ): bool {
		$steps = Stylesheet::parse_selector( $selector );
		if ( count( $steps ) > 2 || ! self::is_scope_shaped( $selector ) ) {
			return false;
		}
		$subject = $steps[ count( $steps ) - 1 ];
		if ( array( self::SCOPE ) !== $subject['compound']['classes'] ) {
			return false;
		}
		if ( 2 === count( $steps ) ) {
			// The wrapper carries data-moodring and no class, and the scope sits inside it.
			if ( array() !== $steps[0]['compound']['classes'] || array() === $steps[0]['compound']['attrs'] || ! in_array( $subject['combinator'], array( ' ', '>' ), true ) ) {
				return false;
			}
			return true;
		}
		return array() !== $subject['compound']['attrs'];
	}

	/**
	 * Whether a rule is a scheme's: each of its selectors is a scheme's.
	 *
	 * @param array $rule A rule of the stylesheet.
	 * @phpstan-param array{selectors: list<string>, declarations: list<array{0: string, 1: string}>, within: string, order: int} $rule
	 */
	private static function is_a_schemes_rule( array $rule ): bool {
		foreach ( $rule['selectors'] as $selector ) {
			if ( ! self::is_a_schemes_selector( $selector ) ) {
				return false;
			}
		}
		return array() !== $rule['selectors'];
	}

	/**
	 * The tokens a scheme sets: each role's steps, from --moodring-lead-50 to
	 * --moodring-support-2-950.
	 *
	 * @return array<string, true>
	 */
	private static function role_steps(): array {
		$families = self::palette_families();
		$steps    = array_keys( (array) reset( $families ) );
		$out      = array();
		foreach ( self::ROLES as $role ) {
			foreach ( $steps as $step ) {
				$out[ "--moodring-$role-$step" ] = true;
			}
		}
		return $out;
	}

	/**
	 * The readers of a rule tell the scope's own rule, a scheme's rule, a scope inside a scope and
	 * everything a rule may be keyed on besides them apart, so the test below cannot pass a class,
	 * an element, a state or a nested scope as the scope or as a scheme.
	 */
	public function test_only_moodring_alone_is_the_scopes_rule_and_only_data_moodring_makes_a_schemes(): void {
		$rule = static fn ( string ...$selectors ): array => array(
			'selectors'    => array_values( $selectors ),
			'declarations' => array(),
			'within'       => '',
			'order'        => 0,
		);
		$this->assertTrue( self::is_the_scopes_rule( $rule( '.moodring' ) ), '".moodring" is the scope\'s own rule.' );
		$this->assertFalse( self::is_a_schemes_rule( $rule( '.moodring' ) ), '".moodring" is not a scheme\'s rule.' );
		$this->assertTrue( self::is_scope_shaped( '.moodring' ) );

		$schemes = array( '.moodring[data-moodring]', '.moodring[data-moodring=method]', '.moodring[data-moodring="method"]', '[data-moodring="capstan"] .moodring', '[data-moodring=backplane] .moodring', '[data-moodring] > .moodring' );
		foreach ( $schemes as $selector ) {
			$this->assertTrue( self::is_a_schemes_rule( $rule( $selector ) ), "\"$selector\" is a scheme's rule." );
			$this->assertFalse( self::is_the_scopes_rule( $rule( $selector ) ), "\"$selector\" is not the scope's own rule." );
		}
		$this->assertTrue( self::is_a_schemes_rule( $rule( '[data-moodring=method] .moodring', '.moodring[data-moodring=method]' ) ), 'A list of schemes\' selectors is a scheme\'s rule.' );

		// A scope inside a scope, or a wrapper inside a wrapper, has the scope's shape and is neither.
		foreach ( array( '.moodring .moodring', '.moodring > .moodring', '.moodring .moodring[data-moodring]', '.moodring[data-moodring] .moodring', '[data-moodring] .moodring .moodring', '[data-moodring] [data-moodring] .moodring', '[data-moodring].moodring .moodring', '.moodring.moodring', '[data-moodring] .moodring .moodring[data-moodring]', '.moodring [data-moodring] .moodring[data-moodring=method]', '[data-moodring] [data-moodring] .moodring[data-moodring]', '.moodring.moodring[data-moodring]', '[data-moodring] .moodring.moodring' ) as $selector ) {
			$this->assertTrue( self::is_scope_shaped( $selector ), "\"$selector\" has the scope's shape." );
			$this->assertFalse( self::is_the_scopes_rule( $rule( $selector ) ), "\"$selector\" is not the scope's own rule." );
			$this->assertFalse( self::is_a_schemes_rule( $rule( $selector ) ), "\"$selector\" is not a scheme's rule." );
		}

		// Anything keyed on more than the scope and data-moodring has neither shape.
		foreach ( array( '.moodring .moodring-notice', '.moodring.moodring-button', '.moodring:focus-visible', '.moodring:hover', 'div.moodring', '.moodring input', '.moodring[aria-busy]', '.is-active .moodring', 'body .moodring', '.moodring-field .moodring', '.moodring > .moodring-button', '[data-moodring].wrap .moodring', 'div[data-moodring] .moodring', '[data-moodring]:hover .moodring', '[data-moodring][aria-busy] .moodring' ) as $selector ) {
			$this->assertFalse( self::is_scope_shaped( $selector ), "\"$selector\" is keyed on more than the scope." );
			$this->assertFalse( self::is_the_scopes_rule( $rule( $selector ) ), "\"$selector\" is not the scope's own rule." );
			$this->assertFalse( self::is_a_schemes_rule( $rule( $selector ) ), "\"$selector\" is not a scheme's rule." );
		}

		// A list is the scope's own only when its one selector is .moodring.
		$this->assertFalse( self::is_the_scopes_rule( $rule( '.moodring', '.moodring .moodring-button' ) ), 'A list with a class in it is not the scope\'s own rule.' );
		$this->assertFalse( self::is_the_scopes_rule( $rule( '.moodring', '.moodring[data-moodring]' ) ), 'A list of two selectors is not the scope\'s own rule.' );
		$this->assertFalse( self::is_a_schemes_rule( $rule( '.moodring[data-moodring]', '.moodring' ) ), 'A list with the scope\'s own selector in it is not a scheme\'s rule.' );
		$this->assertFalse( self::is_a_schemes_rule( $rule( '.moodring[data-moodring]', '.moodring .moodring' ) ), 'A list with a nested scope in it is not a scheme\'s rule.' );
	}

	/**
	 * Where each token is set. A scheme's rule sets the lead and support steps and nothing else.
	 * Every other token the scope sets is set only in the scope's own rule, whose one selector is
	 * `.moodring`, and a scope inside a scope gets no rule of its own. So no rule keyed on a class,
	 * an element, a state, a scheme or a nested scope sets a pair such as --moodring-on-surface,
	 * the fill, or a decided value such as --moodring-radius-control again. Every declaration in
	 * the stylesheet is read, in every rule. A component's own token, under a name the scope does
	 * not set, may sit on a class, and so may an ordinary property such as font-size (decision 23.
	 * Rob Clark on issue 20, "Settled after the first review". Review of pull request 24, findings
	 * 1 and 2).
	 */
	public function test_a_scheme_sets_only_role_steps_and_every_other_scope_token_is_set_only_in_the_scopes_own_rule(): void {
		$steps            = self::role_steps();
		$set_by_the_scope = array();
		foreach ( self::compiled()->rules as $rule ) {
			if ( self::is_the_scopes_rule( $rule ) ) {
				foreach ( $rule['declarations'] as [ $name ] ) {
					if ( str_starts_with( $name, '--' ) ) {
						$set_by_the_scope[ $name ] = true;
					}
				}
			}
		}
		foreach ( array( '--moodring-fill', '--moodring-on-fill', '--moodring-surface', '--moodring-on-surface', '--moodring-lead-600', '--moodring-focus-ring-color', '--moodring-radius-control', '--moodring-space-1', '--moodring-status-error', '--moodring-target-min', '--moodring-control-height' ) as $token ) {
			$this->assertArrayHasKey( $token, $set_by_the_scope, "The scope sets $token." );
		}
		$this->assertArrayNotHasKey( 'font-size', $set_by_the_scope, 'Only tokens are held: a component may set an ordinary property, such as font-size, from a token.' );
		$this->assertCount( 33, $steps );

		$schemes_rules = 0;
		foreach ( self::compiled()->rules as $rule ) {
			$selectors = implode( ', ', $rule['selectors'] );
			if ( self::is_the_scopes_rule( $rule ) ) {
				continue;
			}
			if ( self::is_a_schemes_rule( $rule ) ) {
				++$schemes_rules;
				foreach ( $rule['declarations'] as [ $name ] ) {
					$this->assertArrayHasKey( $name, $steps, "\"$selectors\" is a scheme's rule, which sets the lead and support steps and nothing else, and it declares $name." );
				}
				continue;
			}
			foreach ( $rule['selectors'] as $selector ) {
				$this->assertFalse( self::is_scope_shaped( $selector ), "\"$selector\" in \"$selectors\" is a rule for a scope, and it is neither the scope's own rule nor a scheme's. A scope inside a scope gets no rule of its own." );
			}
			foreach ( $rule['declarations'] as [ $name ] ) {
				$this->assertArrayNotHasKey( $name, $set_by_the_scope, "\"$selectors\" declares $name, which the scope sets." );
				$this->assertArrayNotHasKey( $name, $steps, "\"$selectors\" declares $name, which only the scope and a scheme set." );
			}
		}
		$this->assertGreaterThan( 0, $schemes_rules, 'The stylesheet has schemes\' rules, so the test reads them.' );
	}

	/**
	 * The text of a stylesheet without its first line, when that line is `@charset "UTF-8";`. Sass
	 * writes it as soon as a string holds a character outside ASCII, and it conditions nothing, so
	 * it is allowed there and nowhere else (Rob Clark on issue 20, "Settled after the first
	 * review").
	 *
	 * @param string $text A stylesheet's text.
	 */
	private static function without_the_charset_line( string $text ): string {
		return (string) preg_replace( '/\A' . preg_quote( self::CHARSET, '/' ) . '\r?\n/', '', $text, 1 );
	}

	/**
	 * The first at-rule in a stylesheet's text that is not allowed, or null if it has none. Allowed
	 * are `@charset "UTF-8";` as the first line, and a block whose prelude is the one condition,
	 * written as SMALL_SCREEN is. Every other @ is refused, inside that block too. Comments and
	 * quoted strings are the only places an @ may sit without being an at-rule.
	 *
	 * @param string $text A stylesheet's text.
	 */
	private static function first_at_rule( string $text ): ?string {
		$text = (string) preg_replace( '#/\*.*?\*/|"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'#s', '', self::without_the_charset_line( $text ) );
		for ( $at = strpos( $text, '@' ); false !== $at; $at = strpos( $text, '@', $at + 1 ) ) {
			$end = strcspn( $text, '{;', $at );
			if ( $at + $end < strlen( $text ) && '{' === $text[ $at + $end ] && self::SMALL_SCREEN === trim( substr( $text, $at, $end ) ) ) {
				continue;
			}
			return trim( substr( $text, $at, 40 ) );
		}
		return null;
	}

	/**
	 * The reader above allows `@charset "UTF-8";` as the first line and nowhere else, and the one
	 * condition as a block written as SMALL_SCREEN is, and refuses every other at-rule, so the
	 * test below cannot pass one. A condition at the edge of the one allowed, written another way
	 * or holding another at-rule is refused.
	 */
	public function test_only_a_utf_8_charset_on_the_first_line_is_allowed(): void {
		foreach ( array( '', ".moodring {\n  color: inherit;\n}\n", self::CHARSET . "\n.moodring {\n  content: \"\u{2713}\";\n}\n", self::CHARSET . "\r\n.moodring {}\n", ".moodring {\n  content: \"@media\";\n}\n", "/* @media print */\n.moodring {}\n", ".moodring {\n  content: '@';\n}\n", self::SMALL_SCREEN . " {\n  .moodring {}\n}\n", self::CHARSET . "\n.moodring {}\n" . self::SMALL_SCREEN . " {\n  .moodring {}\n}\n" . self::SMALL_SCREEN . "{\n  .moodring {}\n}\n" ) as $text ) {
			$this->assertNull( self::first_at_rule( $text ), "Allowed: $text" );
		}
		foreach ( array(
			".moodring {}\n" . self::CHARSET . "\n",
			"\n" . self::CHARSET . "\n.moodring {}\n",
			' ' . self::CHARSET . "\n.moodring {}\n",
			self::CHARSET . ' .moodring {}',
			self::CHARSET . "\n" . self::CHARSET . "\n.moodring {}\n",
			self::CHARSET . " @media print {\n  .moodring {}\n}\n",
			self::CHARSET . "\n@media print {\n  .moodring {}\n}\n",
			"@charset \"iso-8859-1\";\n.moodring {}\n",
			"@charset 'UTF-8';\n.moodring {}\n",
			"@CHARSET \"UTF-8\";\n.moodring {}\n",
			"@charset \"UTF-8\"\n.moodring {}\n",
			"@layer moodring;\n",
			"@media (min-width: 783px) {\n  .moodring {}\n}\n",
			".moodring {}\n@container (min-width: 1px) {\n  .moodring {}\n}\n",
			"@media screen and (max-width: 783px) {\n  .moodring {}\n}\n",
			"@media screen and (max-width: 781px) {\n  .moodring {}\n}\n",
			"@media screen and (max-width: 782.5px) {\n  .moodring {}\n}\n",
			"@media screen and (max-width: 48.875em) {\n  .moodring {}\n}\n",
			"@media (max-width: 782px) {\n  .moodring {}\n}\n",
			"@media screen and (min-width: 782px) {\n  .moodring {}\n}\n",
			"@media only screen and (max-width: 782px) {\n  .moodring {}\n}\n",
			"@media screen and (max-width:782px) {\n  .moodring {}\n}\n",
			"@media screen and (max-width: 782px), print {\n  .moodring {}\n}\n",
			"@media screen and (max-width: 782px) and (forced-colors: active) {\n  .moodring {}\n}\n",
			"@media print {\n  .moodring {}\n}\n",
			"@media (forced-colors: active) {\n  .moodring {}\n}\n",
			"@supports (display: grid) {\n  .moodring {}\n}\n",
			"@media screen and (max-width: 782px);\n",
			self::SMALL_SCREEN . " {\n  @supports (display: grid) {\n    .moodring {}\n  }\n}\n",
			self::SMALL_SCREEN . " {\n  .moodring {}\n}\n@media print {\n  .moodring {}\n}\n",
		) as $text ) {
			$this->assertNotNull( self::first_at_rule( $text ), "Refused: $text" );
		}
	}

	/**
	 * The compiled stylesheet holds no at-rule but the one condition, `@media screen and
	 * (max-width: 782px)`, written so, at the top level and holding only rules: no other media or
	 * supports query, no container query, no layer and no registered property, and no at-rule
	 * inside that condition. The stand-in applies every conditional rule or none, so with one
	 * condition those are its two sides, and the tests of a status table read both. The other
	 * exception is `@charset "UTF-8";` as the first line, which conditions nothing (Rob Clark on
	 * issue 5, "Settled after the first review", 2: "the stylesheet holds no other". On issue 2,
	 * "Settled after the third review", and on issue 20, "Settled after the first review". Third
	 * review of pull request 16, follow-up 2).
	 */
	public function test_the_compiled_stylesheet_holds_no_at_rule(): void {
		$text = (string) file_get_contents( self::root() . '/dist/mood-ring.css' );
		$this->assertNotSame( '', trim( $text ) );
		$this->assertNull( self::first_at_rule( $text ), 'dist/mood-ring.css holds an at-rule other than ' . self::SMALL_SCREEN . '.' );
		$charset = self::without_the_charset_line( $text ) !== $text;
		$read    = self::compiled()->at_rules;
		if ( $charset ) {
			$this->assertSame( substr( self::CHARSET, 0, -1 ), array_shift( $read ), 'The charset is the first at-rule.' );
		}
		foreach ( $read as $prelude ) {
			$this->assertSame( self::SMALL_SCREEN, $prelude, 'The stand-in reads no at-rule but the charset on the first line and the one condition.' );
		}
		foreach ( self::compiled()->rules as $rule ) {
			$this->assertContains( $rule['within'], array( '', self::SMALL_SCREEN ), implode( ', ', $rule['selectors'] ) . ' sits inside ' . $rule['within'] . '.' );
		}
	}

	/**
	 * What an ordinary declaration's value refuses, or null if it holds only what is allowed.
	 *
	 * Allowed: var() of a --moodring- token with no fallback, keywords, unitless numbers, quoted
	 * strings, commas and slashes, and a percentage where the property is not held to tokens. In a
	 * property that takes a color, a keyword is one of the linter's (0, auto, inherit, initial,
	 * unset, none, transparent, currentColor) or one of the line styles, widths and inset that a
	 * border, an outline or a shadow names. In any property, a keyword is never a color name: one
	 * of COLOR_NAMES, save background where a property names properties. calc() adds and
	 * subtracts tokens and percentages, and multiplies one token by -1, and takes no other number
	 * or factor. A product is that token and that -1 and nothing more, so a * -1 * b is refused.
	 * min(), max() and clamp() choose among the same, separated by commas. Inside a math function
	 * values and operators alternate, so two values always have an operator between them, and no
	 * function or bracket is empty or ends in an operator. A value there is a token, a percentage,
	 * a bracketed group, a nested function or a product, and never a string. Anything else is
	 * refused, such as a dimension in any unit, a hex color, any other function, a var() with a
	 * fallback, an operator outside a math function and a keyword inside one (AGENTS.md rule 4.
	 * Third review of pull request 16, follow-up 3. Rob Clark on issue 20, "Settled after the
	 * tests: percentages" and "Settled after the first review". Review of pull request 24,
	 * follow-ups 3 to 5. Second review of pull request 24, finding 1 and follow-up 3. Third review
	 * of pull request 24, follow-up 1, carried as issue 25, "To test", 3).
	 *
	 * @param string $name  The property, in any case.
	 * @param string $value Its value.
	 */
	private static function ordinary_value_refusal( string $name, string $value ): ?string {
		$held   = 1 === preg_match( self::HELD_TO_TOKENS, $name );
		$color  = 1 === preg_match( self::TAKES_A_COLOR, $name );
		$pieces = array();
		$at     = 0;
		$length = strlen( $value );
		$number = '[+-]?(?:\d+\.?\d*|\.\d+)';
		while ( $at < $length ) {
			if ( preg_match( '/\G\s+/', $value, $m, 0, $at ) ) {
				$at += strlen( $m[0] );
				continue;
			}
			if ( preg_match( '/\Gvar\(\s*--moodring-[a-z0-9-]+\s*\)/i', $value, $m, 0, $at ) ) {
				$pieces[] = array( 'var', $m[0] );
			} elseif ( preg_match( '/\G(calc|min|max|clamp)\(/i', $value, $m, 0, $at ) ) {
				$pieces[] = array( 'calc' === strtolower( $m[1] ) ? 'calc' : 'choose', $m[0] );
			} elseif ( preg_match( '/\G' . $number . '%(?![\w%.\\\\(])/', $value, $m, 0, $at ) ) {
				$pieces[] = array( 'percent', $m[0] );
			} elseif ( preg_match( '/\G' . $number . '(?![\w%.\\\\(])/', $value, $m, 0, $at ) ) {
				$pieces[] = array( 'number', $m[0] );
			} elseif ( preg_match( '/\G-?[a-z_][a-z0-9_-]*(?![\w(\\\\])/i', $value, $m, 0, $at ) ) {
				$pieces[] = array( 'keyword', $m[0] );
			} elseif ( preg_match( '/\G(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')/', $value, $m, 0, $at ) ) {
				$pieces[] = array( 'string', $m[0] );
			} elseif ( preg_match( '/\G[(),\/*+-]/', $value, $m, 0, $at ) ) {
				$pieces[] = array( $m[0], $m[0] );
			} else {
				return substr( $value, $at );
			}
			$at += strlen( $m[0] );
		}

		$minus_one = static fn ( ?array $piece ): bool => null !== $piece && 'number' === $piece[0] && -1.0 === (float) $piece[1];
		$is_var    = static fn ( ?array $piece ): bool => null !== $piece && 'var' === $piece[0];
		$open      = array();
		// For each open function or bracket, whether a value comes next, or an operator or its end.
		// Inside one, values and operators alternate, it opens with a value and it ends after one.
		$wants = array();
		foreach ( $pieces as $index => [ $kind, $text ] ) {
			$math   = array() !== $open;
			$inner  = $math ? $open[ count( $open ) - 1 ] : null;
			$before = $pieces[ $index - 1 ] ?? null;
			$after  = $pieces[ $index + 1 ] ?? null;
			if ( $math ) {
				$top  = count( $wants ) - 1;
				$step = in_array( $kind, array( '+', '-', '*', '/', ',' ), true ) ? 'operator' : ( ')' === $kind ? 'end' : 'value' );
				if ( ( 'value' === $step ) !== ( 'value' === $wants[ $top ] ) ) {
					return 'end' === $step ? 'nothing after its last operator, or an empty function' : $text;
				}
				$wants[ $top ] = 'value' === $step ? 'operator' : 'value';
			}
			if ( in_array( $kind, array( 'calc', 'choose', '(' ), true ) ) {
				$wants[] = 'value';
			} elseif ( ')' === $kind && $math ) {
				array_pop( $wants );
			}
			switch ( $kind ) {
				case 'var':
					break;
				case 'string':
					if ( $math ) {
						return $text;
					}
					break;
				case 'calc':
				case 'choose':
					$open[] = $kind;
					break;
				case '(':
					if ( ! $math ) {
						return $text;
					}
					$open[] = 'calc';
					break;
				case ')':
					if ( ! $math ) {
						return $text;
					}
					array_pop( $open );
					break;
				case ',':
					if ( $math && 'choose' !== $inner ) {
						return $text;
					}
					break;
				case '/':
					if ( $math ) {
						return $text;
					}
					break;
				case '+':
				case '-':
					if ( ! $math ) {
						return $text;
					}
					break;
				case '*':
					// A product is one token and one -1 and nothing more, so its operand after may
					// not have another * on its far side, as in a * -1 * b. The first * of a
					// longer product always has one there, so one side is enough.
					if ( ! $math
						|| ! ( ( $minus_one( $before ) && $is_var( $after ) ) || ( $is_var( $before ) && $minus_one( $after ) ) )
						|| '*' === ( $pieces[ $index + 2 ][0] ?? null ) ) {
						return $text;
					}
					break;
				case 'number':
					if ( $math && ! ( $minus_one( array( $kind, $text ) ) && ( '*' === ( $before[0] ?? null ) || '*' === ( $after[0] ?? null ) ) ) ) {
						return $text;
					}
					break;
				case 'percent':
					if ( $held ) {
						return $text;
					}
					break;
				case 'keyword':
					$lower = strtolower( $text );
					if ( $math || ( $color && ! in_array( $lower, self::COLOR_PROPERTY_KEYWORDS, true ) ) ) {
						return $text;
					}
					if ( in_array( $lower, self::COLOR_NAMES, true ) && ! ( 'background' === $lower && 1 === preg_match( self::NAMES_PROPERTIES, $name ) ) ) {
						return $text;
					}
					break;
			}
		}
		return array() === $open ? null : 'an unclosed function';
	}

	/**
	 * The reader above allows what the rule allows and refuses everything else, so the test below
	 * cannot pass a raw value it was never shown (review of pull request 24, follow-up 3).
	 */
	public function test_the_ordinary_declaration_reader_allows_only_the_settled_grammar(): void {
		$allowed = array(
			array( 'outline', 'var(--moodring-focus-ring-width) solid var(--moodring-focus-ring-color)' ),
			array( 'outline-offset', 'var(--moodring-focus-ring-offset)' ),
			array( 'font-family', 'var(--moodring-font-family)' ),
			array( 'font-family', '-apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif' ),
			array( 'font-size', 'var(--moodring-font-size-body)' ),
			array( 'margin', '0' ),
			array( 'margin-block', '0 auto' ),
			array( 'padding', 'var(--moodring-space-1) var(--moodring-space-2)' ),
			array( 'line-height', '1.5' ),
			array( 'z-index', '-1' ),
			array( 'content', '"\2713"' ),
			array( 'content', "'Required'" ),
			array( 'grid-area', '1 / 2' ),
			array( 'display', 'inline-flex' ),
			array( 'inline-size', '100%' ),
			array( 'max-inline-size', 'calc(100% - var(--moodring-space-1))' ),
			array( 'flex-basis', '-50%' ),
			array( 'padding-inline', 'calc(var(--moodring-space-1) + var(--moodring-space-2))' ),
			array( 'margin-block-start', 'calc(-1 * var(--moodring-space-2))' ),
			array( 'margin-inline-start', 'calc(var(--moodring-space-2) * -1)' ),
			array( 'margin-inline-end', 'calc(var(--moodring-space-2) * -1.0)' ),
			array( 'inset-inline-start', 'calc((var(--moodring-space-1) + var(--moodring-space-2)) - var(--moodring-space-1))' ),
			array( 'row-gap', 'min(var(--moodring-space-1), var(--moodring-space-2))' ),
			array( 'inline-size', 'clamp(var(--moodring-space-7), 50%, var(--moodring-control-height))' ),
			array( 'block-size', 'max(var(--moodring-target-min), calc(var(--moodring-space-1) + var(--moodring-space-5)))' ),
			array( 'margin-block', 'calc(var(--moodring-space-2) - -1 * var(--moodring-space-1))' ),
			array( 'row-gap', 'max(var(--moodring-space-1), (var(--moodring-space-2) + var(--moodring-space-3)))' ),
			array( 'padding-block', 'calc(var(--moodring-space-1) + (var(--moodring-space-2)) - var(--moodring-space-1))' ),
			array( 'row-gap', 'min(calc(var(--moodring-space-1)), var(--moodring-space-2))' ),
			array( 'color', 'var(--moodring-on-surface)' ),
			array( 'Color', 'CurrentColor' ),
			array( 'background-color', 'transparent' ),
			array( 'border-color', 'inherit' ),
			array( 'background', 'none' ),
			array( 'border-block-end', 'var(--moodring-focus-ring-width) dashed var(--moodring-lead-600)' ),
			array( 'box-shadow', 'inset 0 0 0 var(--moodring-focus-ring-width) var(--moodring-lead-600)' ),
			array( 'outline', '0' ),
			array( 'outline-color', 'unset' ),
			array( 'transition-property', 'opacity' ),
			array( 'transition-property', 'opacity, Background' ),
			array( 'will-change', 'background' ),
			array( 'transition', 'opacity, background' ),
			array( 'row-rule', 'var(--moodring-focus-ring-width) solid var(--moodring-lead-600)' ),
			array( 'row-rule', 'currentcolor' ),
		);
		foreach ( $allowed as [ $name, $value ] ) {
			$this->assertNull( self::ordinary_value_refusal( $name, $value ), "Allowed: $name: $value" );
		}

		$refused = array(
			// A dimension in any unit, in any case, and a number joined to anything.
			array( 'row-gap', '0.5pc' ),
			array( 'border-start-start-radius', '1pc' ),
			array( 'inline-size', '8px' ),
			array( 'inline-size', '50vw' ),
			array( 'inset-block-start', '1lh' ),
			array( 'column-gap', '1cqi' ),
			array( 'row-gap', '1PC' ),
			array( 'block-size', '1Q' ),
			array( 'transition-duration', '150ms' ),
			array( 'grid-template-columns', '1fr' ),
			array( 'transform', 'rotate(45deg)' ),
			array( 'line-height', '1e1' ),
			array( 'inline-size', '50%px' ),
			array( 'inline-size', '5\0070x' ),
			array( 'border', '1px solid var(--moodring-gray-5)' ),
			// A percentage in a property held to tokens.
			array( 'row-gap', '10%' ),
			array( 'border-start-end-radius', '50%' ),
			array( 'font-size', '120%' ),
			array( 'Column-Gap', '10%' ),
			array( 'padding-inline', 'calc(var(--moodring-space-1) + 1%)' ),
			// A var() with a fallback, of another prefix, or a function.
			array( 'row-gap', 'var(--moodring-space-2, 0.5pc)' ),
			array( 'row-gap', 'var(--wp-admin-space)' ),
			array( 'color', 'rgb(var(--moodring-lead-600))' ),
			array( 'background', 'linear-gradient(var(--moodring-lead-600), var(--moodring-lead-700))' ),
			array( 'inline-size', 'attr(data-size)' ),
			array( 'inline-size', 'env(safe-area-inset-left)' ),
			// calc() multiplies a token by -1 and by nothing else, and takes no other number.
			array( 'row-gap', 'calc(var(--moodring-space-1) * 1.75)' ),
			array( 'padding-block', 'calc(1.75 * var(--moodring-space-1))' ),
			array( 'border-start-start-radius', 'calc(var(--moodring-radius-control) * 24)' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) * 2)' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) * -2)' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) * +1)' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) * 1)' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) * var(--moodring-space-2))' ),
			// A product is one token and one -1 and nothing more (second review of pull request 24,
			// finding 1).
			array( 'border-start-start-radius', 'calc(var(--moodring-font-weight-400) * -1 * var(--moodring-radius-control) * -1)' ),
			array( 'inline-size', 'calc(var(--moodring-space-1) * -1 * var(--moodring-font-weight-600) * -1)' ),
			array( 'row-gap', 'max(var(--moodring-space-1), var(--moodring-font-weight-400) * -1 * var(--moodring-space-1) * -1)' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) * -1 * var(--moodring-space-2))' ),
			array( 'margin-block', 'calc(-1 * var(--moodring-space-1) * -1)' ),
			array( 'margin-block', 'calc(-1 * var(--moodring-space-1) * -1 * var(--moodring-space-2))' ),
			array( 'margin-block', 'calc(var(--moodring-space-2) + var(--moodring-space-1) * -1 * var(--moodring-space-1))' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) / 2)' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) / -1)' ),
			array( 'margin-block', 'calc(var(--moodring-space-7) / var(--moodring-space-1))' ),
			array( 'row-gap', 'min(var(--moodring-space-7) / var(--moodring-space-1), var(--moodring-space-2))' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) + 2)' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) - -1)' ),
			array( 'margin-block', 'calc(-1 * -1 * var(--moodring-space-1))' ),
			array( 'margin-block', 'calc(-1 * (var(--moodring-space-1) + var(--moodring-space-2)))' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) * (-1))' ),
			array( 'margin-block', 'calc(-1)' ),
			array( 'inline-size', 'calc(100% * 2)' ),
			array( 'inline-size', 'calc(var(--moodring-space-1) + pi)' ),
			array( 'inline-size', 'calc(var(--moodring-space-1), var(--moodring-space-2))' ),
			array( 'row-gap', 'min(var(--moodring-space-1), 3)' ),
			array( 'row-gap', 'max(var(--moodring-space-1) * 2, var(--moodring-space-2))' ),
			array( 'row-gap', 'clamp(var(--moodring-space-1), var(--moodring-space-2) / 3, var(--moodring-space-3))' ),
			array( 'row-gap', 'calc(var(--moodring-space-1)' ),
			array( 'row-gap', 'var(--moodring-space-1))' ),
			// Inside a math function, two values have an operator between them, and a function or a
			// bracket is not empty and does not end or start with an operator (third review of pull
			// request 24, follow-up 1).
			array( 'min-block-size', 'calc(var(--moodring-target-min) var(--moodring-space-1))' ),
			array( 'padding-block', 'calc(var(--moodring-space-2) var(--moodring-space-1))' ),
			array( 'padding-block', 'calc()' ),
			array( 'padding-block', 'calc( )' ),
			array( 'padding-block', 'calc(var(--moodring-space-2) +)' ),
			array( 'padding-block', 'calc(var(--moodring-space-2) + + var(--moodring-space-1))' ),
			array( 'padding-block', 'calc(+ var(--moodring-space-2))' ),
			array( 'padding-block', 'calc(- var(--moodring-space-2))' ),
			array( 'padding-block', 'max(var(--moodring-space-2) var(--moodring-space-1), var(--moodring-space-3))' ),
			array( 'padding-block', 'max(var(--moodring-space-2), var(--moodring-space-1) var(--moodring-space-3))' ),
			array( 'inline-size', 'calc(100% var(--moodring-space-1))' ),
			array( 'inline-size', 'calc(var(--moodring-space-1) 100%)' ),
			array( 'inline-size', 'calc(100% 100%)' ),
			array( 'row-gap', 'max()' ),
			array( 'row-gap', 'min(, var(--moodring-space-1))' ),
			array( 'row-gap', 'min(var(--moodring-space-1),)' ),
			array( 'row-gap', 'min(var(--moodring-space-1),, var(--moodring-space-2))' ),
			array( 'row-gap', 'clamp(var(--moodring-space-1), var(--moodring-space-2) var(--moodring-space-3), var(--moodring-space-4))' ),
			array( 'row-gap', 'calc(var(--moodring-space-1) (var(--moodring-space-2)))' ),
			array( 'row-gap', 'calc((var(--moodring-space-1)) var(--moodring-space-2))' ),
			array( 'row-gap', 'calc((var(--moodring-space-1)) (var(--moodring-space-2)))' ),
			array( 'row-gap', 'calc(var(--moodring-space-1) calc(var(--moodring-space-2)))' ),
			array( 'row-gap', 'calc(calc(var(--moodring-space-1)) var(--moodring-space-2))' ),
			array( 'row-gap', 'max(var(--moodring-space-1) min(var(--moodring-space-2), var(--moodring-space-3)))' ),
			array( 'row-gap', 'calc(())' ),
			array( 'row-gap', 'calc(var(--moodring-space-1) + ())' ),
			array( 'row-gap', 'calc(var(--moodring-space-1) - (var(--moodring-space-2) var(--moodring-space-3)))' ),
			array( 'row-gap', 'calc(var(--moodring-space-1) + (var(--moodring-space-2) +))' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) -1)' ),
			array( 'margin-block', 'calc(-1 var(--moodring-space-1))' ),
			array( 'margin-block', 'calc(var(--moodring-space-1) * -1 var(--moodring-space-2))' ),
			array( 'margin-block', 'calc(var(--moodring-space-2) var(--moodring-space-1) * -1)' ),
			array( 'row-gap', 'calc(var(--moodring-space-1) + "a")' ),
			array( 'row-gap', 'calc("a")' ),
			array( 'row-gap', 'max(var(--moodring-space-1), "a")' ),
			// An operator or a bracket outside a math function.
			array( 'margin', 'var(--moodring-space-1) * -1' ),
			array( 'margin', '-1 * var(--moodring-space-1)' ),
			array( 'margin', 'var(--moodring-space-1) + var(--moodring-space-2)' ),
			array( 'margin', '(var(--moodring-space-1))' ),
			// A color name, a hex color or a system color in a property that takes a color.
			array( 'color', 'tomato' ),
			array( 'color', 'Tomato' ),
			array( 'background-color', 'rebeccapurple' ),
			array( 'border-block-end-color', 'red' ),
			array( 'outline-color', 'canvastext' ),
			array( 'outline', 'var(--moodring-focus-ring-width) solid tomato' ),
			array( 'border', 'var(--moodring-focus-ring-width) solid tomato' ),
			array( 'border-inline-start', 'var(--moodring-focus-ring-width) solid red' ),
			array( 'box-shadow', 'inset 0 0 0 var(--moodring-focus-ring-width) crimson' ),
			array( 'text-decoration-color', 'red' ),
			array( 'background', 'white' ),
			array( 'fill', 'black' ),
			array( 'caret-color', 'navy' ),
			array( 'color', '#de698e' ),
			array( 'color', '#fff' ),
			// A color name in a property no list names, and background where it is a color
			// (second review of pull request 24, follow-up 3).
			array( 'row-rule', 'var(--moodring-focus-ring-width) solid tomato' ),
			array( '-webkit-box-shadow', 'inset 0 0 0 var(--moodring-focus-ring-width) tomato' ),
			array( 'mask-border-source', 'RebeccaPurple' ),
			array( 'x-not-a-property', 'canvastext' ),
			array( 'row-rule', 'WindowText' ),
			array( 'row-rule', '-webkit-link' ),
			array( 'row-rule', 'background' ),
			array( 'transition-property', 'opacity, tomato' ),
			array( 'will-change', 'red' ),
			array( 'transition-property-x', 'background' ),
		);
		foreach ( $refused as [ $name, $value ] ) {
			$this->assertNotNull( self::ordinary_value_refusal( $name, $value ), "Refused: $name: $value" );
		}
	}

	/**
	 * The properties that take a color, in which a keyword is one of the linter's or a line style,
	 * a width or inset, and never a color name (Rob Clark on issue 20, "Settled after the first
	 * review". Review of pull request 24, follow-up 5).
	 */
	public function test_a_color_name_is_refused_in_every_property_that_takes_a_color(): void {
		foreach ( array( 'color', 'Color', 'background-color', 'border-color', 'border-block-end-color', 'outline-color', 'text-decoration-color', 'caret-color', 'accent-color', 'column-rule-color', '-webkit-text-fill-color', 'background', 'border', 'border-top', 'border-block', 'border-inline-start', 'border-block-end', 'outline', 'box-shadow', 'text-shadow', 'text-decoration', 'text-emphasis', 'column-rule', 'caret', 'fill', 'stroke', '-webkit-text-stroke', 'scrollbar-color' ) as $takes ) {
			$this->assertMatchesRegularExpression( self::TAKES_A_COLOR, $takes, "$takes takes a color." );
		}
		foreach ( array( 'color-scheme', 'colors', 'border-width', 'border-style', 'border-radius', 'outline-offset', 'outline-width', 'background-size', 'background-position', 'font-size', 'display', 'opacity', 'border-collapse', 'stroke-width', 'fill-rule' ) as $other ) {
			$this->assertDoesNotMatchRegularExpression( self::TAKES_A_COLOR, $other, "$other takes no color." );
		}
		foreach ( array( '0', 'auto', 'inherit', 'initial', 'unset', 'none', 'transparent', 'currentcolor' ) as $linter ) {
			$this->assertContains( $linter, self::COLOR_PROPERTY_KEYWORDS, "$linter is the linter's own keyword." );
		}
		foreach ( self::COLOR_PROPERTY_KEYWORDS as $keyword ) {
			$this->assertNotContains( $keyword, array( 'white', 'black', 'red', 'tomato', 'canvas', 'canvastext', 'buttonface', 'highlight', 'graytext' ), "$keyword is a color name." );
		}
	}

	/**
	 * Every color CSS names is refused in any property, in any case: in one that takes a color,
	 * in one no list names, and in one that takes no color at all. Only background, where a
	 * property names properties, is let through (second review of pull request 24, follow-up 3).
	 */
	public function test_every_color_name_is_refused_in_any_property(): void {
		$this->assertCount( 148 + 19 + 23 + 45, self::COLOR_NAMES );
		$this->assertSame( self::COLOR_NAMES, array_values( array_unique( self::COLOR_NAMES ) ) );
		foreach ( array( 'color', 'row-rule', '-webkit-box-shadow', 'x-not-a-property', 'display', 'transition-property', 'will-change' ) as $name ) {
			foreach ( self::COLOR_NAMES as $color ) {
				if ( 'background' === $color && 1 === preg_match( self::NAMES_PROPERTIES, $name ) ) {
					continue;
				}
				foreach ( array( $color, strtoupper( $color ), ucfirst( $color ) ) as $written ) {
					$this->assertSame( $written, self::ordinary_value_refusal( $name, $written ), "Refused: $name: $written" );
					$this->assertSame( $written, self::ordinary_value_refusal( $name, "var(--moodring-space-1) solid $written" ), "Refused: $name: ... $written" );
				}
			}
		}
		foreach ( array( 'transition', 'transition-property', 'will-change', 'Will-Change' ) as $name ) {
			$this->assertNull( self::ordinary_value_refusal( $name, 'background' ), "Allowed: $name: background" );
		}
	}

	/**
	 * The color names above are CSS's own: css-tree's grammar of <named-color>, <system-color>,
	 * <deprecated-system-color> and <-non-standard-color>, each name once and no other.
	 * css-tree is Stylelint's parser, locked in package-lock.json. Skipped where the Node tools
	 * are not installed, such as CI's unit jobs. CI's Styles job runs it (second review of pull
	 * request 24, follow-up 3).
	 */
	public function test_the_color_names_are_css_own(): void {
		$data = self::root() . '/node_modules/css-tree/dist/data.js';
		if ( ! is_file( $data ) ) {
			self::skip_without_node( 'css-tree is not installed. Run npm ci.' );
		}
		$script = 'const t = require(process.argv[1]).default.types;'
			. 'console.log(JSON.stringify(["named-color", "system-color", "deprecated-system-color", "-non-standard-color"].map((k) => t[k])));';
		$output = array();
		$status = 1;
		exec( 'node -e ' . escapeshellarg( $script ) . ' ' . escapeshellarg( $data ), $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$grammars = json_decode( implode( "\n", $output ), true, 4, JSON_THROW_ON_ERROR );
		$this->assertIsArray( $grammars );
		$names = array();
		foreach ( $grammars as $grammar ) {
			$this->assertIsString( $grammar );
			$this->assertMatchesRegularExpression( '/^-?[a-z][a-z0-9-]*(?:\|-?[a-z][a-z0-9-]*)+$/i', $grammar, 'Each grammar is a list of keywords.' );
			foreach ( explode( '|', $grammar ) as $name ) {
				$names[] = strtolower( $name );
			}
		}
		$this->assertSame( $names, self::COLOR_NAMES );
	}

	/**
	 * In the compiled stylesheet, an ordinary declaration, one that is not a custom property,
	 * holds only what the reader above allows. Every declaration of every rule is read, so a raw
	 * spacing or radius value is refused whatever its unit, such as row-gap: 0.5pc or
	 * border-start-start-radius: 50%, and so is a color name that reached dist/ through a mixin's
	 * argument (AGENTS.md rule 4. Third review of pull request 16, follow-up 3. Rob Clark on
	 * issue 20. Review of pull request 24, follow-ups 3 to 5).
	 */
	public function test_an_ordinary_declaration_holds_only_tokens_keywords_and_unitless_numbers(): void {
		$read = 0;
		foreach ( self::compiled()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( str_starts_with( $name, '--' ) ) {
					continue;
				}
				++$read;
				$refused = self::ordinary_value_refusal( $name, $value );
				$this->assertNull( $refused, sprintf( '"%s" { %s: %s } holds "%s", which is not allowed.', implode( ', ', $rule['selectors'] ), $name, $value, $refused ) );
			}
		}
		$this->assertGreaterThan( 0, $read );
	}

	/**
	 * The pattern above refuses a raw length in every unit a list could leave out, and passes
	 * what a declaration may hold (third review of pull request 16, follow-up 3).
	 */
	public function test_a_number_with_any_unit_is_refused_and_a_unitless_one_is_not(): void {
		foreach ( array( '8px', '0.5pc', '.5pc', '-1pc', '1ex', '1lh', '2cqi', '1svh', '1Q', '50%', '1e1px', 'calc(1pc + 2px)' ) as $raw ) {
			$this->assertMatchesRegularExpression( self::NUMBER_WITH_A_UNIT, $raw, "$raw is a raw length." );
		}
		foreach ( array( '0', '1.5', 'var(--moodring-space-1)', 'var(--moodring-gray-5)', '$space-1', 'tokens.$radius-2', '#1d2327', 'moodring-h2' ) as $fine ) {
			$this->assertDoesNotMatchRegularExpression( self::NUMBER_WITH_A_UNIT, $fine, "$fine is not a raw length." );
		}
		foreach ( array( '100%', '-50%', '.5%', 'calc(100% - var(--moodring-space-1))' ) as $percent ) {
			$this->assertDoesNotMatchRegularExpression( self::NUMBER_WITH_A_UNIT_NOT_PERCENT, $percent, "$percent is a percentage, which the property may allow." );
		}
		foreach ( array( '8px', '0.5pc', '1cqi', '1Q', '1e1px', '50%px', 'calc(100% - 1pc)' ) as $raw ) {
			$this->assertMatchesRegularExpression( self::NUMBER_WITH_A_UNIT_NOT_PERCENT, $raw, "$raw is a raw length, not a percentage." );
		}
	}

	/**
	 * A percentage stays refused in the properties held to tokens, with their longhands, and is
	 * allowed in any other (Rob Clark on issue 20, "Settled after the tests: percentages").
	 */
	public function test_a_percentage_is_refused_only_in_the_properties_held_to_tokens(): void {
		foreach ( array( 'color', 'background-color', 'border-color', 'border-block-end-color', 'outline-color', 'background', 'border-radius', 'border-start-start-radius', 'border-end-end-radius', 'margin', 'margin-block-start', 'margin-inline', 'padding', 'padding-inline-end', 'gap', 'row-gap', 'column-gap', 'box-shadow', 'font-size', 'Row-Gap' ) as $held ) {
			$this->assertMatchesRegularExpression( self::HELD_TO_TOKENS, $held, "$held is held to tokens." );
		}
		foreach ( array( 'inline-size', 'block-size', 'max-inline-size', 'min-block-size', 'flex-basis', 'inset-block-start', 'line-height', 'background-position', 'background-size', 'transform', 'grid-template-columns', 'font-family', 'colors', 'gaps' ) as $free ) {
			$this->assertDoesNotMatchRegularExpression( self::HELD_TO_TOKENS, $free, "$free may hold a percentage." );
		}
	}

	/**
	 * --moodring-surface is white and --moodring-on-surface is the dark text color, in every
	 * scheme and with none, from tokens/palette.json (decision 23. Third review of pull request
	 * 16, follow-up 5).
	 */
	public function test_the_surface_is_white_and_the_text_on_it_is_the_dark_text_color(): void {
		$palette = self::tokens( 'palette' );
		$white   = strtolower( $palette['neutral']['white'] );
		$dark    = strtolower( $palette['text']['dark'] );
		$this->assertSame( '#ffffff', $white );
		$this->assertSame( '#1d2327', $dark );
		$this->holds_with_and_without_conditions(
			function () use ( $white, $dark ): void {
				foreach ( self::contexts() as $context => [ $scope ] ) {
					$props = self::props( $scope );
					$this->assertSame( $white, $props['--moodring-surface'] ?? null, "$context: --moodring-surface is white." );
					$this->assertSame( $dark, $props['--moodring-on-surface'] ?? null, "$context: --moodring-on-surface is the dark text color." );
				}
			}
		);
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
	 * `npm run check` lints the stylesheet it has built: npm runs `postcheck` after `check`, and
	 * that runs Stylelint over dist/mood-ring.css, the file the build writes, with nothing that
	 * lets a failure through and nothing that turns such scripts off (issue 27, "To test", 5. The
	 * second review of #26, follow-up 5).
	 */
	public function test_npm_run_check_lints_dist_after_the_build(): void {
		$package = json_decode( (string) file_get_contents( self::root() . '/package.json' ), true );
		$this->assertIsArray( $package );
		$this->assertSame( 'npm run lint:dist', $package['scripts']['postcheck'] ?? null );
		$this->assertSame( 'stylelint "dist/mood-ring.css"', $package['scripts']['lint:dist'] ?? null );
		$this->assertFileDoesNotExist( self::root() . '/.npmrc', 'An .npmrc could turn postcheck off with ignore-scripts.' );
		$this->assertFileDoesNotExist( self::root() . '/.stylelintignore', 'A .stylelintignore could leave dist/ out.' );
	}

	/**
	 * `npm run check` itself fails on a stylesheet the linter refuses, though the Sass is fine: it is
	 * run on a copy whose build writes a given dist/mood-ring.css. It passes on the committed one,
	 * and fails on an ID, on !important, on an element's name and on a class that is not Mood
	 * Ring's, which the Sass linter cannot see once a mixin has built the selector, each by its own rule. Skipped where
	 * the Node tools are not installed. CI's Styles job runs it (issue 27, "To test", 5).
	 */
	public function test_npm_run_check_fails_on_a_built_stylesheet_the_linter_refuses(): void {
		if ( ! is_dir( self::root() . '/node_modules/sass' ) ) {
			self::skip_without_node( 'The Node tools are not installed. Run npm ci.' );
		}
		$dist = (string) file_get_contents( self::root() . '/dist/mood-ring.css' );
		$copy = sys_get_temp_dir() . '/moodring-postcheck-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
		mkdir( $copy . '/dist', 0777, true );
		try {
			$root = escapeshellarg( self::root() );
			exec( "cp -R $root/scss $root/tokens $root/scripts $root/package.json $root/.stylelintrc.json " . escapeshellarg( $copy ) . " && ln -s $root/node_modules " . escapeshellarg( $copy . '/node_modules' ) . ' 2>&1', $out, $code );
			$this->assertSame( 0, $code, implode( "\n", $out ) );
			file_put_contents( $copy . '/scripts/build.mjs', "import { copyFileSync } from 'node:fs';\ncopyFileSync( 'built.css', 'dist/mood-ring.css' );\n" );
			foreach ( array(
				'the committed stylesheet' => array( '', null ),
				'an ID'                    => array( ".moodring #moodring-probe {\n  color: inherit;\n}\n", 'selector-max-id' ),
				'important'                => array( ".moodring .moodring-probe {\n  color: inherit !important;\n}\n", 'declaration-no-important' ),
				'an element name'          => array( ".moodring p {\n  color: inherit;\n}\n", 'selector-max-type' ),
				'a class of another form'  => array( ".moodring .probe {\n  color: inherit;\n}\n", 'selector-class-pattern' ),
			) as $case => [ $added, $rule ] ) {
				file_put_contents( $copy . '/built.css', $dist . ( '' === $added ? '' : "\n" . $added ) );
				$out = array();
				exec( 'cd ' . escapeshellarg( $copy ) . ' && npm run check 2>&1', $out, $code );
				$this->assertSame( (string) file_get_contents( $copy . '/built.css' ), (string) file_get_contents( $copy . '/dist/mood-ring.css' ), "$case: the build ran." );
				$this->assertSame( null === $rule, 0 === $code, "$case:\n" . implode( "\n", $out ) );
				if ( null !== $rule ) {
					// Stylelint colors what it prints in CI, so the color codes are taken out first.
					$said = (string) preg_replace( '/\x1b\[[0-9;]*m/', '', implode( "\n", $out ) );
					$this->assertMatchesRegularExpression( "/\\s$rule$/m", $said, "$case: refused by the rule that names it." );
				}
			}
		} finally {
			exec( 'rm -rf ' . escapeshellarg( $copy ) );
		}
	}

	/**
	 * Skips a test that needs the Node tools, except where CI's Styles job says they must be
	 * there, where it fails instead.
	 *
	 * @param string $why Why the test cannot run.
	 */
	private static function skip_without_node( string $why ): void {
		if ( 'required' === getenv( self::NODE_REQUIRED ) ) {
			self::fail( "$why " . self::NODE_REQUIRED . ' is required, so this test may not skip.' );
		}
		self::markTestSkipped( $why );
	}

	/**
	 * Stylelint rejects a raw color, a raw margin, a raw radius, an ID and !important in Sass
	 * outside scss/tokens/, and accepts the same raw values inside it. Skipped where the Node
	 * tools are not installed, such as CI's unit jobs. CI's Styles job runs it (brief MR-02.
	 * AGENTS.md rules 4 and 8).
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
			self::skip_without_node( 'Stylelint is not installed. Run npm ci.' );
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
			'a raw outline-color in base'   => array( 'base', ".moodring :focus-visible {\n\toutline-color: #3c434a;\n}\n", false ),
		);
	}

	/**
	 * `npm run build`, run on a copy of the source with no dist/, makes dist/mood-ring.css, and
	 * it is byte for byte the committed one. So the build cannot do nothing, and the stylesheet
	 * the other tests read is the one the source makes. Skipped where the Node tools are not
	 * installed, such as CI's unit jobs. CI's Styles job runs it, so a build that does nothing
	 * fails CI (brief MR-02).
	 */
	public function test_dist_matches_a_fresh_build_of_the_source(): void {
		if ( ! is_dir( self::root() . '/node_modules/sass' ) ) {
			self::skip_without_node( 'The Node tools are not installed. Run npm ci.' );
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

		// Nothing lets a failure through: no continue-on-error anywhere, and no condition on the
		// job or on any of its steps.
		$this->assertDoesNotMatchRegularExpression( '/continue-on-error/', $yaml, 'A step or job may fail without failing CI.' );
		$body = '';
		foreach ( $jobs as $each ) {
			$body = $each[1] === $job ? $each[2] : $body;
		}
		$this->assertDoesNotMatchRegularExpression( '/^\s+if:/m', $body, "The $job job, or one of its steps, runs only on a condition." );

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

	/**
	 * CI runs the tests that need the Node tools where they are installed: the job that runs
	 * `npm ci` and `npm run check` then runs `composer test` with MOODRING_NODE_TESTS required,
	 * so that neither Stylelint's test nor the fresh build's can skip there, and a build that
	 * does nothing fails CI (review of pull request 16, item 9).
	 */
	public function test_ci_runs_the_node_tests_where_node_is_installed(): void {
		$yaml = (string) file_get_contents( self::root() . '/.github/workflows/ci.yml' );
		preg_match_all( '/^  ([a-z][\w-]*):\n((?:(?:    .*)?\n)*)/m', $yaml, $jobs, PREG_SET_ORDER );
		$found = null;
		foreach ( $jobs as $job ) {
			$ci    = strpos( $job[2], "- run: npm ci\n" );
			$check = strpos( $job[2], "- run: npm run check\n" );
			if ( false === $ci || false === $check || $check < $ci ) {
				continue;
			}
			$test = preg_match( '/^      - (?:name: [^\n]*\n        )?run: composer test\n        env:\n          ' . self::NODE_REQUIRED . ": required\n/m", $job[2], $m, PREG_OFFSET_CAPTURE );
			if ( $test && $m[0][1] > $check ) {
				$found = $job[1];
			}
		}
		$this->assertNotNull( $found, 'A job runs npm ci, npm run check and then composer test with ' . self::NODE_REQUIRED . ' required.' );
		$this->assertMatchesRegularExpression( '/^    needs: \[[^\]]*\b' . preg_quote( (string) $found, '/' ) . '\b[^\]]*\]/m', $yaml, "CI passed waits for the $found job." );
	}

	/**
	 * Nothing in the stylesheet's source or its build names a product: a product's name comes
	 * only from tokens/schemes.json (AGENTS.md rule 12. Spec, "The three color schemes are the
	 * only place it names a product").
	 */
	public function test_nothing_in_the_sass_or_the_build_names_a_product(): void {
		$products = array_map( 'strval', array_merge( array_keys( self::schemes() ), array( 'helm' ) ) );
		$files    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . '/scss', \FilesystemIterator::SKIP_DOTS ) );
		$paths    = array();
		foreach ( $files as $file ) {
			$paths[] = (string) $file;
		}
		$paths = array_merge( $paths, (array) glob( self::root() . '/scripts/*' ) );
		$this->assertNotEmpty( preg_grep( '/\.scss$/', $paths ) );
		$this->assertNotEmpty( preg_grep( '#/scripts/#', $paths ) );
		foreach ( $paths as $path ) {
			$text = (string) file_get_contents( (string) $path );
			foreach ( $products as $product ) {
				// "method" in lower case is also an English word and a word in code, so in lower
				// case it counts only inside a string, a selector or a name.
				$this->assertDoesNotMatchRegularExpression( '/\b' . ucfirst( $product ) . '\b|\b' . strtoupper( $product ) . '\b/', $text, basename( (string) $path ) . " names $product." );
				$this->assertDoesNotMatchRegularExpression( '/[\'"_\-=\\\\]' . $product . '\b|\b' . $product . '[\'"_\-\]]/i', $text, basename( (string) $path ) . " names $product." );
			}
		}
	}
}
