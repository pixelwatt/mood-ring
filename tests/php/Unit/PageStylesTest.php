<?php
/**
 * Tests that hold the page components' styles to brief MR-05 (issue 5), and to what was settled on
 * it: "Answers to the build session's questions", "Answers to the questions after building" and
 * "Settled after the build: the band".
 *
 * They read dist/mood-ring.css, which is what a product ships, through the CSS stand-in
 * (Css\Stylesheet), over the markup the page helpers draw, in every scheme and with none. Where
 * wp-admin's own rules meet that markup, they read those as well: the copies in
 * tests/php/Unit/Css/wp-admin/, and wp-admin's notice rules in tests/php/Unit/Css/wp-admin-notice/.
 *
 * The stand-in leaves out what a browser would add, and each part it leaves out is read here
 * another way or named for MR-08:
 *
 * - It does not map a physical property onto a logical one. So the edges of a box (its border,
 *   padding and margin), its corners and its sizes are read here by a cascade of their own,
 *   edge(), which maps the two for a left-to-right page, as a browser does.
 * - It reads a rule inside @media as applying. wp-admin's notice rules at 782px and below are
 *   read with their condition holding and with it not holding.
 * - It does not lay out, so what a notice's close button covers, and how far the logo shrinks,
 *   wait for MR-08.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names.

use DOMElement;
use MoodRing\Tests\Unit\Css\Stylesheet;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\Page;
use PHPUnit\Framework\TestCase;

/**
 * Brief MR-05: the page components' styles.
 *
 * @phpstan-import-type Node from Stylesheet
 */
final class PageStylesTest extends TestCase {

	/**
	 * The copies of wp-admin's rules the tests read beside the stylesheet (spec, Testing).
	 */
	private const WP_ADMIN = array( '6.6', '7.2.0' );

	/**
	 * The room wp-admin's own rules give a dismissible notice for its close button, at each
	 * version: at rest, and at 782 pixels and below (tests/php/Unit/Css/wp-admin-notice/).
	 */
	private const CLOSE_ROOM = array(
		'6.6'   => array( 38.0, 46.0 ),
		'7.2.0' => array( 48.0, 46.0 ),
	);

	/**
	 * The four statuses.
	 */
	private const STATUSES = array( 'success', 'info', 'warning', 'error' );

	/**
	 * The page's address.
	 */
	private const URL = 'https://example.test/wp-admin/admin.php?page=example';

	/**
	 * The edges of a box, each with its logical name on a left-to-right page.
	 */
	private const SIDES = array(
		'top'    => 'block-start',
		'right'  => 'inline-end',
		'bottom' => 'block-end',
		'left'   => 'inline-start',
	);

	/**
	 * The corners of a box, each with its logical name on a left-to-right page, in the order
	 * border-radius gives them.
	 */
	private const CORNERS = array(
		'top-left'     => 'start-start',
		'top-right'    => 'start-end',
		'bottom-right' => 'end-end',
		'bottom-left'  => 'end-start',
	);

	/**
	 * The stylesheets read, by name.
	 *
	 * @var array<string, Stylesheet>
	 */
	private static array $sheets = array();

	/**
	 * The pages drawn, by scheme.
	 *
	 * @var array<string, Form>
	 */
	private static array $pages = array();

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * The repository's root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * A stylesheet made of files, read once: dist/ and, before it, wp-admin's, which load first on
	 * a screen, so that a tie of specificity goes to Mood Ring, as it does in a browser.
	 *
	 * @param string ...$core wp-admin's files, relative to tests/php/Unit/Css/.
	 */
	private static function sheet( string ...$core ): Stylesheet {
		$key = implode( '+', $core );
		if ( ! isset( self::$sheets[ $key ] ) ) {
			$css = '';
			foreach ( $core as $file ) {
				$css .= (string) file_get_contents( __DIR__ . '/Css/' . $file ) . "\n";
			}
			self::$sheets[ $key ] = new Stylesheet( $css . (string) file_get_contents( self::root() . '/dist/mood-ring.css' ) );
		}
		return self::$sheets[ $key ];
	}

	/**
	 * The compiled stylesheet alone.
	 */
	private static function dist(): Stylesheet {
		return self::sheet();
	}

	/**
	 * The stylesheet alone, and beside each copy of wp-admin's rules, its notice rules included.
	 *
	 * @return array<string, Stylesheet>
	 */
	private static function sheets(): array {
		$out = array( 'alone' => self::dist() );
		foreach ( self::WP_ADMIN as $version ) {
			$out[ "beside wp-admin $version" ] = self::sheet( "wp-admin/$version.css", "wp-admin-notice/$version.css" );
		}
		return $out;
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
	 * Each scheme: its lead family and its support families.
	 *
	 * @return array<string, array{lead: string, support: list<string>}>
	 */
	private static function schemes(): array {
		return self::tokens( 'schemes' )['schemes'];
	}

	/**
	 * One family's steps, in lower case.
	 *
	 * @param string $family A family's key, such as teal.
	 * @return array<string, string>
	 */
	private static function steps_of( string $family ): array {
		return array_map( 'strtolower', array_map( 'strval', self::tokens( 'palette' )['families'][ $family ]['steps'] ) );
	}

	/**
	 * The grays, by step, in lower case.
	 *
	 * @return array<string, string>
	 */
	private static function grays(): array {
		return array_map( 'strtolower', array_map( 'strval', self::tokens( 'palette' )['neutral']['gray'] ) );
	}

	/**
	 * The four status colors, by name, in lower case.
	 *
	 * @return array<string, string>
	 */
	private static function statuses(): array {
		return array_map( 'strtolower', array_map( 'strval', self::tokens( 'palette' )['status'] ) );
	}

	/**
	 * White and the dark text color.
	 *
	 * @return array{white: string, dark: string}
	 */
	private static function neutrals(): array {
		$palette = self::tokens( 'palette' );
		return array(
			'white' => strtolower( (string) $palette['neutral']['white'] ),
			'dark'  => strtolower( (string) $palette['text']['dark'] ),
		);
	}

	/**
	 * Every place a page stands: with no scheme, with a name that has none, with each scheme on
	 * the page, and with one named on an element around a page that names none (decision 20).
	 * Each gives the scheme the page takes, or null for the neutral grays.
	 *
	 * @return array<string, array{0: ?string, 1: ?string, 2: ?string}> The page's scheme, the
	 *         wrapper's, and the scheme taken.
	 */
	private static function contexts(): array {
		$names = array_keys( self::schemes() );
		$out   = array(
			'no scheme'             => array( null, null, null ),
			'a name with no scheme' => array( 'acme', null, null ),
		);
		foreach ( $names as $name ) {
			$out[ $name ] = array( $name, null, $name );
		}
		$out[ "{$names[0]} on a wrapper" ] = array( null, $names[0], $names[0] );
		return $out;
	}

	/**
	 * A whole page, drawn once for each scheme: the header with a logo and a version, three tabs
	 * with the second current, a titled section that holds a notice of each status, dismissible
	 * and not, a badge of each status and a status table with a row at each level, and a section
	 * with no title.
	 *
	 * @param string|null $scheme The page's scheme, or null for none.
	 */
	private static function page( ?string $scheme ): Form {
		$key = $scheme ?? '';
		if ( ! isset( self::$pages[ $key ] ) ) {
			ob_start();
			Page::draw(
				null === $scheme ? array() : array( 'scheme' => $scheme ),
				static function (): void {
					Page::header(
						array(
							'title'   => 'Example settings',
							'logo'    => 'https://example.test/logo.svg',
							'version' => '1.4.0',
						)
					);
					Page::tabs(
						array(
							'general' => 'General',
							'social'  => 'Social',
							'status'  => 'Status',
						),
						array(
							'url'   => self::URL,
							'tab'   => 'social',
							'label' => 'Settings sections',
						)
					);
					Page::section(
						array(
							'title'       => 'Status',
							'description' => 'What was found.',
						),
						static function (): void {
							foreach ( self::STATUSES as $status ) {
								Page::notice( $status, "A $status notice." );
								Page::notice( $status, "A dismissible $status notice.", array( 'dismissible' => true ) );
								Page::badge( $status, "A $status badge" );
							}
							$rows = array();
							foreach ( self::STATUSES as $status ) {
								$rows[] = array(
									'label'  => "Check $status",
									'status' => $status,
									'value'  => "Found $status",
									'note'   => "Note $status",
								);
							}
							Page::status_table( $rows );
						}
					);
					Page::section(
						array( 'description' => 'A section with no title.' ),
						static function (): void {
							echo '<p>Content.</p>';
						}
					);
				}
			);
			self::$pages[ $key ] = new Form( (string) ob_get_clean(), 'moodring' );
		}
		return self::$pages[ $key ];
	}

	/**
	 * An element's classes.
	 *
	 * @param DOMElement $element The element.
	 * @return list<string>
	 */
	private static function classes( DOMElement $element ): array {
		return array_values( array_filter( explode( ' ', (string) preg_replace( '/\s+/', ' ', trim( $element->getAttribute( 'class' ) ) ) ) ) );
	}

	/**
	 * The elements of a page that carry a class.
	 *
	 * @param Form   $form  The page.
	 * @param string $name The class.
	 * @return list<DOMElement>
	 */
	private static function with_class( Form $form, string $name ): array {
		return $form->all( '//*[contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")]' );
	}

	/**
	 * A node for an element: its tag, classes and attributes, and the states given.
	 *
	 * @param DOMElement $element The element.
	 * @param array      $states  Its states.
	 * @phpstan-param list<string> $states
	 * @return Node
	 */
	private static function node_of( DOMElement $element, array $states = array() ): array {
		$attrs = array();
		foreach ( $element->attributes ?? array() as $attr ) {
			if ( $attr instanceof \DOMAttr ) {
				$attrs[ $attr->name ] = $attr->value;
			}
		}
		return Stylesheet::node( $element->tagName, self::classes( $element ), $attrs, $states );
	}

	/**
	 * The path to an element of a page, inside wp-admin's body and, where a context names one, a
	 * wrapper with a scheme. Each node carries the elements before it. The element given takes the
	 * states given, and every element around it takes :focus-within when it is focused, and
	 * :hover when it is hovered.
	 *
	 * @param DOMElement  $target  The element.
	 * @param string|null $wrapper The wrapper's scheme, or null for none.
	 * @param array       $states  The element's states.
	 * @phpstan-param list<string> $states
	 * @return list<Node>
	 */
	private static function path_to( DOMElement $target, ?string $wrapper = null, array $states = array() ): array {
		$around = array_values( array_intersect( $states, array( 'hover', 'active' ) ) );
		if ( in_array( 'focus', $states, true ) ) {
			$around[] = 'focus-within';
		}
		$path = array(
			Stylesheet::node( 'html', array(), array(), $around ),
			Stylesheet::node( 'body', array( 'wp-admin', 'wp-core-ui' ), array(), $around ),
		);
		if ( null !== $wrapper ) {
			$path[] = Stylesheet::node( 'div', array(), array( 'data-moodring' => $wrapper ), $around );
		}
		$chain = array();
		for ( $element = $target; $element instanceof DOMElement && 'body' !== $element->tagName; $element = $element->parentNode ) {
			array_unshift( $chain, $element );
		}
		foreach ( $chain as $element ) {
			$node   = self::node_of( $element, $element->isSameNode( $target ) ? $states : $around );
			$before = array();
			for ( $sibling = $element->previousElementSibling; null !== $sibling; $sibling = $sibling->previousElementSibling ) {
				array_unshift( $before, self::node_of( $sibling ) );
			}
			if ( array() !== $before ) {
				$node['before'] = $before;
			}
			$path[] = $node;
		}
		return $path;
	}

	/**
	 * Every element of the page in each context, with its path.
	 *
	 * @return \Generator<array{0: string, 1: Form, 2: ?string}> The context, the page, and the
	 *         wrapper's scheme.
	 */
	private static function each_context(): \Generator {
		foreach ( self::contexts() as $where => [ $own, $wrapper ] ) {
			yield array( $where, self::page( $own ), $wrapper );
		}
	}

	/**
	 * A value with every var() in it replaced from the custom properties given. Null when a var()
	 * it uses is unset and has no fallback.
	 *
	 * @param string                $value The value.
	 * @param array<string, string> $props The custom properties, resolved.
	 */
	private static function resolve( string $value, array $props ): ?string {
		for ( $i = 0; $i < 20; $i++ ) {
			if ( ! str_contains( $value, 'var(' ) ) {
				break;
			}
			$missing = false;
			$value   = (string) preg_replace_callback(
				'/var\(\s*(--[a-z0-9-]+)\s*(?:,\s*([^()]*))?\)/i',
				static function ( array $m ) use ( $props, &$missing ): string {
					if ( isset( $props[ $m[1] ] ) ) {
						return $props[ $m[1] ];
					}
					if ( isset( $m[2] ) && '' !== $m[2] ) {
						return trim( $m[2] );
					}
					$missing = true;
					return '';
				},
				$value
			);
			if ( $missing ) {
				return null;
			}
		}
		return trim( $value );
	}

	/**
	 * A value split into its words, outside parentheses.
	 *
	 * @param string $value The value.
	 * @return list<string>
	 */
	private static function split( string $value ): array {
		$out   = array();
		$depth = 0;
		$word  = '';
		foreach ( str_split( trim( $value ) ) as $char ) {
			if ( '(' === $char ) {
				++$depth;
			} elseif ( ')' === $char ) {
				--$depth;
			}
			if ( 0 === $depth && ctype_space( $char ) ) {
				if ( '' !== $word ) {
					$out[] = $word;
				}
				$word = '';
				continue;
			}
			$word .= $char;
		}
		if ( '' !== $word ) {
			$out[] = $word;
		}
		return $out;
	}

	/**
	 * The one value of a box shorthand, such as padding, for one side: one to four values, top,
	 * right, bottom and left.
	 *
	 * @param array  $words The values.
	 * @phpstan-param list<string> $words
	 * @param string $side  top, right, bottom or left.
	 */
	private static function box( array $words, string $side ): ?string {
		$at = array_search( $side, array_keys( self::SIDES ), true );
		if ( false === $at || array() === $words ) {
			return null;
		}
		$fill = array(
			1 => array( 0, 0, 0, 0 ),
			2 => array( 0, 1, 0, 1 ),
			3 => array( 0, 1, 2, 1 ),
			4 => array( 0, 1, 2, 3 ),
		);
		$map  = $fill[ count( $words ) ] ?? null;
		return null === $map ? null : $words[ $map[ $at ] ];
	}

	/**
	 * One part of a border shorthand: its width, its style or its color, each with its initial
	 * value when it is left out.
	 *
	 * @param string $value  The shorthand's value.
	 * @param string $aspect width, style or color.
	 */
	private static function border_part( string $value, string $aspect ): string {
		$styles = array( 'none', 'hidden', 'dotted', 'dashed', 'solid', 'double', 'groove', 'ridge', 'inset', 'outset' );
		$found  = array(
			'width' => 'medium',
			'style' => 'none',
			'color' => 'currentcolor',
		);
		foreach ( self::split( $value ) as $word ) {
			if ( in_array( strtolower( $word ), $styles, true ) ) {
				$found['style'] = strtolower( $word );
			} elseif ( preg_match( '/^(?:[0-9.]+[a-z%]*|thin|medium|thick|calc\(.*\))$/i', $word ) ) {
				$found['width'] = $word;
			} else {
				$found['color'] = $word;
			}
		}
		return $found[ $aspect ];
	}

	/**
	 * What one declaration sets for a target, or null when it sets nothing of it.
	 *
	 * A target is one edge of a box, one corner, or a size, named by its physical name on a
	 * left-to-right page: padding-top, margin-left, border-top-width, border-left-color,
	 * border-top-left-radius, max-height, height or width.
	 *
	 * @param string $target The target.
	 * @param string $name   The declaration's property.
	 * @param string $value  Its value, resolved.
	 * @throws \InvalidArgumentException When the target is not one it reads.
	 */
	private static function sets( string $target, string $name, string $value ): ?string {
		$words = self::split( $value );
		if ( preg_match( '/^(padding|margin)-(top|right|bottom|left)$/', $target, $t ) ) {
			[ , $kind, $side ] = $t;
			$logical           = self::SIDES[ $side ];
			[ $axis, $end ]    = explode( '-', $logical );
			if ( $kind === $name ) {
				return self::box( $words, $side );
			}
			if ( "$kind-$side" === $name || "$kind-$logical" === $name ) {
				return $value;
			}
			if ( "$kind-$axis" === $name ) {
				return 'start' === $end ? ( $words[0] ?? null ) : ( $words[1] ?? $words[0] ?? null );
			}
			return null;
		}
		if ( preg_match( '/^border-(top|right|bottom|left)-(width|style|color)$/', $target, $t ) ) {
			[ , $side, $aspect ] = $t;
			$logical             = self::SIDES[ $side ];
			[ $axis, $end ]      = explode( '-', $logical );
			if ( 'border' === $name || "border-$side" === $name || "border-$logical" === $name || "border-$axis" === $name ) {
				return self::border_part( $value, $aspect );
			}
			if ( "border-$aspect" === $name ) {
				return self::box( $words, $side );
			}
			if ( "border-$side-$aspect" === $name || "border-$logical-$aspect" === $name ) {
				return $value;
			}
			if ( "border-$axis-$aspect" === $name ) {
				return 'start' === $end ? ( $words[0] ?? null ) : ( $words[1] ?? $words[0] ?? null );
			}
			return null;
		}
		if ( preg_match( '/^border-(top-left|top-right|bottom-right|bottom-left)-radius$/', $target, $t ) ) {
			$corner = $t[1];
			if ( 'border-radius' === $name ) {
				$first = self::split( explode( '/', $value )[0] );
				$at    = array_search( $corner, array_keys( self::CORNERS ), true );
				$fill  = array(
					1 => array( 0, 0, 0, 0 ),
					2 => array( 0, 1, 0, 1 ),
					3 => array( 0, 1, 2, 1 ),
					4 => array( 0, 1, 2, 3 ),
				);
				$map   = $fill[ count( $first ) ] ?? null;
				return null === $map || false === $at ? null : $first[ $map[ $at ] ];
			}
			if ( "border-$corner-radius" === $name || 'border-' . self::CORNERS[ $corner ] . '-radius' === $name ) {
				return $value;
			}
			return null;
		}
		$sizes = array(
			'max-height' => 'max-block-size',
			'height'     => 'block-size',
			'width'      => 'inline-size',
			'max-width'  => 'max-inline-size',
		);
		if ( isset( $sizes[ $target ] ) ) {
			return $target === $name || $sizes[ $target ] === $name ? $value : null;
		}
		throw new \InvalidArgumentException( "edge() cannot read $target." );
	}

	/**
	 * The value the cascade gives a target on the last node of a path, mapping physical and
	 * logical properties onto each other as a browser does on a left-to-right page. Null when no
	 * rule sets it, or when a var() it uses is unset.
	 *
	 * @param Stylesheet $css    The stylesheet.
	 * @param array      $path   The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string     $target The target, as sets() names it.
	 */
	private static function edge( Stylesheet $css, array $path, string $target ): ?string {
		$props = $css->custom_properties( $path );
		$found = null;
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $raw ] ) {
				$name = strtolower( $name );
				if ( str_starts_with( $name, '--' ) ) {
					continue;
				}
				$value = self::resolve( $raw, $props );
				if ( null === $value ) {
					if ( null !== self::sets( $target, $name, $raw ) ) {
						$found = null;
					}
					continue;
				}
				$set = self::sets( $target, $name, $value );
				if ( null !== $set ) {
					$found = $set;
				}
			}
		}
		return $found;
	}

	/**
	 * The hex colors in a value, in lower case and six digits.
	 *
	 * @param string $value A value, with var() resolved.
	 * @return list<string>
	 */
	private static function hexes( string $value ): array {
		preg_match_all( '/#([0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b/i', $value, $found );
		$out = array();
		foreach ( $found[1] as $hex ) {
			$hex   = strtolower( $hex );
			$hex   = strlen( $hex ) <= 4 ? implode( '', array_map( static fn ( string $c ): string => $c . $c, str_split( substr( $hex, 0, 3 ) ) ) ) : substr( $hex, 0, 6 );
			$out[] = '#' . $hex;
		}
		return $out;
	}

	/**
	 * Every color the rules give the last node of a path, read over every declaration of every
	 * rule that matches it, overridden or not, with var() resolved, and its text color, which it
	 * may inherit. A color written another way than as a token's hex fails.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return list<string>
	 */
	private static function colors( Stylesheet $css, array $path ): array {
		$props = $css->custom_properties( $path );
		$out   = array();
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $raw ] ) {
				if ( str_starts_with( $name, '--' ) ) {
					continue;
				}
				$value = (string) self::resolve( $raw, $props );
				if ( preg_match( '/\b(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix)\(/i', $value ) ) {
					self::fail( "$name: a color that is not a token's hex: $value" );
				}
				$out = array_merge( $out, self::hexes( $value ) );
			}
		}
		$text = $css->inherited_value( $path, 'color' );
		if ( null !== $text ) {
			$out = array_merge( $out, self::hexes( $text ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The relative luminance of a color, as WCAG 2.2 defines it.
	 *
	 * @param string $hex A six-digit hex color.
	 */
	private static function luminance( string $hex ): float {
		$parts = array();
		foreach ( array( 1, 3, 5 ) as $at ) {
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
	 * What the last node of a path sits on: its own background color, or the nearest one around
	 * it. Where nothing sets one, the page sits on wp-admin's page gray, gray-2, or on white, and
	 * both are given.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return list<string>
	 */
	private static function backgrounds( Stylesheet $css, array $path ): array {
		for ( $depth = count( $path ); $depth > 0; $depth-- ) {
			$value = $css->value( array_slice( $path, 0, $depth ), 'background-color' );
			if ( null !== $value ) {
				$hexes = self::hexes( $value );
				if ( array() !== $hexes ) {
					return array( $hexes[0] );
				}
			}
		}
		return array( self::neutrals()['white'], self::grays()['2'] ?? '' );
	}

	/**
	 * A length in pixels. Null for anything else.
	 *
	 * @param string|null $value The value, resolved.
	 */
	private static function px( ?string $value ): ?float {
		return null !== $value && preg_match( '/^(\d+(?:\.\d+)?)px$/', trim( $value ), $m ) ? (float) $m[1] : null;
	}

	/**
	 * The four corners of the last node of a path.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return array<string, ?string>
	 */
	private static function corners( Stylesheet $css, array $path ): array {
		$out = array();
		foreach ( array_keys( self::CORNERS ) as $corner ) {
			$out[ $corner ] = self::edge( $css, $path, "border-$corner-radius" );
		}
		return $out;
	}

	/**
	 * The panels of a page: each section, titled or not, each notice, and the status table (issue
	 * 5, answer 7).
	 *
	 * @param Form $form The page.
	 * @return array<string, DOMElement>
	 */
	private static function panels( Form $form ): array {
		$out = array();
		foreach ( $form->all( '//h2' ) as $h2 ) {
			$section = $h2->parentNode?->parentNode;
			if ( $section instanceof DOMElement ) {
				$out[ 'the section titled ' . Form::text( $h2 ) ] = $section;
			}
		}
		foreach ( $form->all( '//*[normalize-space(text())="A section with no title."]' ) as $description ) {
			for ( $at = $description; $at instanceof DOMElement; $at = $at->parentNode ) {
				if ( in_array( 'moodring-section', self::classes( $at ), true ) ) {
					$out['the section with no title'] = $at;
					break;
				}
			}
		}
		foreach ( self::with_class( $form, 'moodring-notice' ) as $notice ) {
			$out[ 'the notice "' . Form::text( $notice ) . '"' ] = $notice;
		}
		foreach ( $form->all( '//table' ) as $table ) {
			$out['the status table'] = $table;
		}
		return $out;
	}

	/**
	 * Panels have a 3px corner: each section, titled and not, each notice, dismissible and not,
	 * and the status table, every corner, in every scheme, alone and beside wp-admin's rules. A
	 * corner of 2px or 4px fails (brief MR-05, seventh rule. Decision 7. Issue 5, answer 7).
	 */
	public function test_panels_have_a_3px_corner(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$panels = self::panels( $form );
				$this->assertCount( 2 + 8 + 1, $panels, 'Two sections, eight notices and the status table.' );
				foreach ( $panels as $what => $panel ) {
					foreach ( self::corners( $css, self::path_to( $panel, $wrapper ) ) as $corner => $radius ) {
						$this->assertSame( '3px', $radius, "$what, $where, $sheet: its $corner corner." );
					}
				}
			}
		}
	}

	/**
	 * The header and the tabs are not panels: each sits on wp-admin's page with no fill of its own
	 * and no panel's corner (issue 5, answer 7: "The header and the tabs sit on wp-admin's page
	 * gray with no panel").
	 */
	public function test_the_header_and_the_tabs_are_not_panels(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			$form = self::page( null );
			foreach ( array(
				'the header' => $form->all( '//header[.//h1]' ),
				'the tabs'   => $form->all( '//nav' ),
			) as $what => $found ) {
				$this->assertCount( 1, $found, $what );
				$path = self::path_to( $found[0] );
				$this->assertContains( $css->value( $path, 'background-color' ), array( null, 'transparent' ), "$what, $sheet: no fill." );
				foreach ( self::corners( $css, $path ) as $corner => $radius ) {
					$this->assertNotSame( '3px', $radius, "$what, $sheet: no panel's corner at $corner." );
				}
			}
		}
	}

	/**
	 * A titled section's band is a tint with a rule: its fill is the first support family at step
	 * 100, its words are the dark text color, and a rule 4px tall, solid, runs along its top in the
	 * same family at step 600, and along no other side. With no scheme, the same steps come from
	 * the neutral scheme's grays. In every scheme, alone and beside wp-admin's rules, which style
	 * an h2 (issue 5, "Settled after the build: the band". Decision 21. Spec, Schemes: "Support
	 * families are for header bands").
	 */
	public function test_a_titled_sections_band_is_a_support_tint_at_100_with_dark_words_and_a_4px_rule_at_600(): void {
		$dark = self::neutrals()['dark'];
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$scheme = self::contexts()[ $where ][2];
				$h2     = $form->all( '//h2' );
				$this->assertCount( 1, $h2, 'One titled section.' );
				$band = $h2[0]->parentNode;
				$this->assertInstanceOf( DOMElement::class, $band );
				$path = self::path_to( $band, $wrapper );
				if ( null === $scheme ) {
					$props = self::dist()->custom_properties( $path );
					$tint  = self::hexes( (string) ( $props['--moodring-support-1-100'] ?? '' ) )[0] ?? null;
					$rule  = self::hexes( (string) ( $props['--moodring-support-1-600'] ?? '' ) )[0] ?? null;
					$this->assertContains( $tint, array_values( self::grays() ), "$where: the neutral scheme's support step 100 is a gray." );
					$this->assertContains( $rule, array_values( self::grays() ), "$where: the neutral scheme's support step 600 is a gray." );
				} else {
					$support = self::steps_of( self::schemes()[ $scheme ]['support'][0] );
					$tint    = $support['100'] ?? '';
					$rule    = $support['600'] ?? '';
				}
				$what = "The band, $where, $sheet";
				$this->assertSame( array( $tint ), self::hexes( (string) $css->value( $path, 'background-color' ) ), "$what: its fill is the first support family at step 100." );
				$this->assertSame( '4px', self::edge( $css, $path, 'border-top-width' ), "$what: its rule is 4px tall." );
				$this->assertSame( 'solid', self::edge( $css, $path, 'border-top-style' ), "$what: its rule is solid." );
				$this->assertSame( array( $rule ), self::hexes( (string) self::edge( $css, $path, 'border-top-color' ) ), "$what: its rule is the first support family at step 600." );
				foreach ( array( 'right', 'bottom', 'left' ) as $side ) {
					$style = self::edge( $css, $path, "border-$side-style" );
					$color = self::hexes( (string) self::edge( $css, $path, "border-$side-color" ) );
					$this->assertFalse( ! in_array( $style, array( null, 'none', 'hidden' ), true ) && array( $rule ) === $color && '4px' === self::edge( $css, $path, "border-$side-width" ), "$what: the rule is along its top alone, not its $side." );
				}
				foreach ( array_merge( array( $h2[0] ), $form->all( './/*[normalize-space(text())="What was found."]', $band ) ) as $words ) {
					$text = $css->inherited_value( self::path_to( $words, $wrapper ), 'color' );
					$this->assertSame( array( $dark ), self::hexes( (string) $text ), "$what: the words \"" . Form::text( $words ) . '" are the dark text color.' );
				}
			}
		}
	}

	/**
	 * Every word a page helper draws passes 4.5:1 on what it sits on, in every scheme and with
	 * none: the header, the tabs, the bands, the notices with the status words they hide, the
	 * badges and the status table (spec, Accessibility. AGENTS.md rule 10).
	 */
	public function test_every_word_on_a_page_passes_4_5_to_1(): void {
		$checked = 0;
		foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
			foreach ( $form->elements() as $element ) {
				$own = '';
				foreach ( $element->childNodes as $child ) {
					if ( XML_TEXT_NODE === $child->nodeType ) {
						$own .= (string) $child->textContent;
					}
				}
				if ( '' === trim( $own ) ) {
					continue;
				}
				$path = self::path_to( $element, $wrapper );
				$text = self::hexes( (string) self::dist()->inherited_value( $path, 'color' ) )[0] ?? null;
				$what = '"' . trim( $own ) . "\" ({$element->tagName}) in $where";
				$this->assertNotNull( $text, "$what: its words have a color from Mood Ring." );
				$opacity = self::dist()->value( $path, 'opacity' );
				foreach ( self::backgrounds( self::dist(), $path ) as $back ) {
					$ratio = self::contrast( (string) $text, $back );
					$this->assertGreaterThanOrEqual( 4.5, $ratio, sprintf( '%s: %s on %s is %.2f:1.', $what, $text, $back, $ratio ) );
					++$checked;
				}
				unset( $opacity );
			}
		}
		$this->assertGreaterThan( 100, $checked );
	}

	/**
	 * A notice, a badge and a status table row each use their own status color, and no other
	 * color but the grays, white and the dark text: no other status's color, no support family
	 * and no other family. Read over every declaration of every rule that matches each element in
	 * them, in every scheme and with none (brief MR-05, fifth and sixth rules. Spec, Schemes:
	 * support families never mark a state).
	 */
	public function test_notices_badges_and_rows_use_their_own_status_color_and_no_other(): void {
		$neutral = array_merge( array_values( self::grays() ), array_values( self::neutrals() ) );
		foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
			$parts = array();
			foreach ( self::STATUSES as $index => $status ) {
				foreach ( self::with_class( $form, "moodring-notice--$status" ) as $n => $notice ) {
					$parts[ "notice $n, $status" ] = array( $notice, $status );
				}
				foreach ( $form->all( '//body//*[contains(concat(" ", normalize-space(@class), " "), " moodring-badge ")][not(ancestor::table)]' ) as $badge ) {
					if ( str_contains( Form::text( $badge ), "A $status badge" ) ) {
						$parts[ "badge, $status" ] = array( $badge, $status );
					}
				}
				$rows = $form->all( '//table//tr' );
				$this->assertCount( 4, $rows );
				$parts[ "row, $status" ] = array( $rows[ $index ], $status );
			}
			$this->assertCount( 16, $parts, 'Eight notices, four badges and four rows.' );
			foreach ( $parts as $what => [ $part, $status ] ) {
				$allowed = array_merge( $neutral, array( self::statuses()[ $status ] ) );
				$seen    = array();
				foreach ( array_merge( array( $part ), iterator_to_array( $part->getElementsByTagName( '*' ) ) ) as $element ) {
					if ( ! $element instanceof DOMElement ) {
						continue;
					}
					foreach ( self::colors( self::dist(), self::path_to( $element, $wrapper ) ) as $color ) {
						$this->assertContains( $color, $allowed, "$what in $where: {$element->tagName}." . implode( '.', self::classes( $element ) ) . " shows $color." );
						$seen[] = $color;
					}
				}
				$this->assertContains( self::statuses()[ $status ], $seen, "$what in $where: its status color is shown." );
			}
		}
	}

	/**
	 * A badge is filled with its status color, with words that pass 4.5:1 on it, and its icon is
	 * drawn in a color that passes 3:1 on it. A notice's icon is drawn in its status color (brief
	 * MR-05, fifth rule. Spec, Accessibility: icons at 3:1. Issue 5, the pull request's choice:
	 * badges are filled).
	 */
	public function test_a_badge_is_filled_with_its_status_color_and_a_notices_icon_takes_it(): void {
		foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
			foreach ( self::STATUSES as $status ) {
				$color = self::statuses()[ $status ];
				foreach ( self::with_class( $form, "moodring-badge--$status" ) as $badge ) {
					$path = self::path_to( $badge, $wrapper );
					$this->assertSame( array( $color ), self::hexes( (string) self::dist()->value( $path, 'background-color' ) ), "A $status badge in $where is filled with its status color." );
					foreach ( iterator_to_array( $badge->getElementsByTagName( '*' ) ) as $inside ) {
						if ( ! $inside instanceof DOMElement ) {
							continue;
						}
						$inner = self::path_to( $inside, $wrapper );
						$text  = self::hexes( (string) self::dist()->inherited_value( $inner, 'color' ) )[0] ?? '';
						$fill  = self::dist()->value( $inner, 'fill' );
						$shown = null === $fill || 'currentcolor' === strtolower( $fill ) ? $text : ( self::hexes( $fill )[0] ?? '' );
						$this->assertNotSame( '', $shown, "A $status badge's {$inside->tagName} in $where has a color." );
						$least = 'svg' === $inside->tagName || 'path' === $inside->tagName ? 3.0 : 4.5;
						$this->assertGreaterThanOrEqual( $least, self::contrast( $shown, $color ), "A $status badge's {$inside->tagName} in $where passes $least:1 on its fill." );
					}
				}
				foreach ( self::with_class( $form, "moodring-notice--$status" ) as $notice ) {
					$icons = $form->all( './/*[local-name()="svg"]', $notice );
					$this->assertCount( 1, $icons );
					$path  = self::path_to( $icons[0], $wrapper );
					$fill  = self::dist()->value( $path, 'fill' );
					$text  = (string) self::dist()->inherited_value( $path, 'color' );
					$shown = null === $fill || 'currentcolor' === strtolower( $fill ) ? $text : $fill;
					$this->assertSame( array( $color ), self::hexes( $shown ), "A $status notice's icon in $where is its status color." );
				}
			}
		}
	}

	/**
	 * The current tab looks different from the others, and what marks it is the lead family, a
	 * gray, white or the dark text, never a support family, at rest and hovered, in every scheme
	 * and with none (brief MR-05, third rule. Spec, Schemes: the lead is the only family on
	 * selected controls, and support families never mark a state).
	 */
	public function test_the_current_tab_looks_different_and_is_marked_in_the_lead(): void {
		foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
			$scheme  = self::contexts()[ $where ][2];
			$lead    = null === $scheme ? array_values( self::grays() ) : array_values( self::steps_of( self::schemes()[ $scheme ]['lead'] ) );
			$allowed = array_merge( $lead, array_values( self::grays() ), array_values( self::neutrals() ) );
			$current = $form->all( '//a[@aria-current="page"]' );
			$other   = $form->all( '//nav//a[not(@aria-current)]' );
			$this->assertCount( 1, $current );
			$this->assertCount( 2, $other );
			foreach ( array(
				'at rest' => array(),
				'hovered' => array( 'hover' ),
			) as $state => $states ) {
				$mine   = self::look( self::path_to( $current[0], $wrapper, $states ) );
				$theirs = self::look( self::path_to( $other[0], $wrapper, $states ) );
				$this->assertNotSame( $theirs, $mine, "The current tab, $state, in $where, looks different from the others." );
				foreach ( array( $current[0], $other[0], $other[1] ) as $link ) {
					foreach ( self::colors( self::dist(), self::path_to( $link, $wrapper, $states ) ) as $color ) {
						$this->assertContains( $color, $allowed, 'The tab "' . Form::text( $link ) . "\", $state, in $where, shows $color." );
					}
				}
			}
		}
	}

	/**
	 * What a link looks like: every property the rules set on it, and on its edges, resolved.
	 *
	 * @param array $path The nodes from the root to the link.
	 * @phpstan-param list<Node> $path
	 * @return array<string, ?string>
	 */
	private static function look( array $path ): array {
		$out = array();
		foreach ( self::dist()->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name ] ) {
				if ( str_starts_with( $name, '--' ) || in_array( $name, array( 'outline', 'border', 'background' ), true ) || preg_match( '/^(?:border|padding|margin)(?:-|$)/', $name ) ) {
					continue;
				}
				$out[ $name ] = self::dist()->value( $path, $name );
			}
		}
		foreach ( array_keys( self::SIDES ) as $side ) {
			foreach ( array( 'width', 'style', 'color' ) as $aspect ) {
				$out[ "border-$side-$aspect" ] = self::edge( self::dist(), $path, "border-$side-$aspect" );
			}
		}
		foreach ( array( 'outline-color', 'outline-style', 'outline-width', 'background-color' ) as $name ) {
			$out[ $name ] = self::dist()->value( $path, $name );
		}
		ksort( $out );
		return $out;
	}

	/**
	 * A tab's link shows the focus ring from the keyboard: 2px, solid, in the fill (the lead at
	 * step 600, or gray-70 with no scheme), 2px from the link. Clicked, wp-admin's focus shadow
	 * does not show. Each tab, current or not, alone and beside wp-admin's rules, which style a
	 * focused link (spec, Accessibility. Decisions 22 and 27. AGENTS.md rule 13).
	 */
	public function test_a_tabs_link_shows_the_focus_ring_from_the_keyboard(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$scheme = self::contexts()[ $where ][2];
				$fill   = null === $scheme ? ( self::grays()['70'] ?? '' ) : ( self::steps_of( self::schemes()[ $scheme ]['lead'] )['600'] ?? '' );
				foreach ( $form->all( '//nav//a' ) as $link ) {
					$what = 'The tab "' . Form::text( $link ) . "\" in $where, $sheet";
					$keys = self::path_to( $link, $wrapper, array( 'focus', 'focus-visible', '-moz-focusring' ) );
					$this->assertSame( 'solid', $css->value( $keys, 'outline-style' ), "$what: a solid ring." );
					$this->assertSame( '2px', $css->value( $keys, 'outline-width' ), "$what: 2px wide." );
					$this->assertSame( '2px', $css->value( $keys, 'outline-offset' ), "$what: 2px from the link." );
					$this->assertSame( array( $fill ), self::hexes( (string) $css->value( $keys, 'outline-color' ) ), "$what: in the fill." );
					foreach ( array(
						'clicked'           => array( 'focus' ),
						'from the keyboard' => array( 'focus', 'focus-visible', '-moz-focusring' ),
					) as $how => $states ) {
						$shadow = $css->value( self::path_to( $link, $wrapper, $states ), 'box-shadow' );
						$this->assertContains( $shadow, array( null, 'none' ), "$what, focused $how: no focus shadow." );
					}
				}
			}
		}
	}

	/**
	 * A notice's status word is hidden only from sight: it is in the page, so a screen reader reads
	 * it, and taken out of the flow so it is not shown. It is not display: none and not
	 * visibility: hidden, which would hide it from a screen reader too. Alone and beside wp-admin's
	 * rules (issue 5, answer 4(a)).
	 */
	public function test_a_notices_status_word_is_hidden_from_sight_alone(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			$form  = self::page( null );
			$words = array();
			foreach ( self::with_class( $form, 'moodring-notice' ) as $notice ) {
				foreach ( $form->all( './/*', $notice ) as $element ) {
					if ( preg_match( '/^(?:Success|Information|Warning|Error):$/', Form::text( $element ) ) && 1 === $element->childNodes->length ) {
						$words[] = $element;
					}
				}
			}
			$this->assertCount( 8, $words, 'Each notice has its status word in an element of its own.' );
			foreach ( $words as $word ) {
				for ( $at = $word; $at instanceof DOMElement && 'body' !== $at->tagName; $at = $at->parentNode ) {
					$path = self::path_to( $at );
					$this->assertNotSame( 'none', $css->value( $path, 'display' ), Form::text( $word ) . ", $sheet: nothing around it is display: none." );
					$this->assertNotContains( $css->value( $path, 'visibility' ), array( 'hidden', 'collapse' ), Form::text( $word ) . ", $sheet: nothing around it is invisible." );
					$this->assertNotSame( 'hidden', $css->value( $path, 'content-visibility' ), Form::text( $word ) . ", $sheet." );
				}
				$path = self::path_to( $word );
				$this->assertSame( 'absolute', $css->value( $path, 'position' ), Form::text( $word ) . ", $sheet: out of the flow." );
				$hidden = '0' === $css->value( $path, 'opacity' )
					|| ( 'hidden' === $css->value( $path, 'overflow' ) && ( self::px( self::edge( $css, $path, 'width' ) ) ?? 99 ) <= 1 && ( self::px( self::edge( $css, $path, 'height' ) ) ?? 99 ) <= 1 );
				$this->assertTrue( $hidden, Form::text( $word ) . ", $sheet: not shown." );
			}
		}
	}

	/**
	 * The status table's word for each level is shown: nothing hides it or takes it out of the
	 * flow (issue 5, answer 4(a): "In the status table the word is shown beside its icon").
	 */
	public function test_the_status_tables_words_are_shown(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			$form = self::page( null );
			foreach ( $form->all( '//table//td' ) as $cell ) {
				if ( ! in_array( Form::text( $cell ), array( 'Good', 'Information', 'Warning', 'Error' ), true ) ) {
					continue;
				}
				foreach ( $form->all( './/*[normalize-space(text())!=""]', $cell ) as $word ) {
					for ( $at = $word; $at instanceof DOMElement && 'tr' !== $at->tagName; $at = $at->parentNode ) {
						$path = self::path_to( $at );
						$what = Form::text( $word ) . ", {$at->tagName}, $sheet";
						$this->assertNotSame( 'none', $css->value( $path, 'display' ), $what );
						$this->assertNotContains( $css->value( $path, 'visibility' ), array( 'hidden', 'collapse' ), $what );
						$this->assertNotSame( '0', $css->value( $path, 'opacity' ), $what );
						$this->assertNotContains( $css->value( $path, 'position' ), array( 'absolute', 'fixed' ), $what );
					}
				}
			}
		}
	}

	/**
	 * The logo is no taller than 48px, the 48px spacing step, and keeps its proportions: no rule
	 * gives it a height or a width of its own (issue 5, answer 6(a)).
	 */
	public function test_the_logo_is_no_taller_than_48px_and_keeps_its_proportions(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$img = $form->all( '//img' );
				$this->assertCount( 1, $img );
				$path = self::path_to( $img[0], $wrapper );
				$this->assertSame( '48px', self::edge( $css, $path, 'max-height' ), "The logo in $where, $sheet: at most 48px tall." );
				$this->assertContains( self::edge( $css, $path, 'height' ), array( null, 'auto' ), "The logo in $where, $sheet: no height of its own." );
				$this->assertContains( self::edge( $css, $path, 'width' ), array( null, 'auto' ), "The logo in $where, $sheet: no width of its own." );
			}
		}
	}

	/**
	 * The page names its scheme, and what it holds takes it: the fill on the page's scope is the
	 * scheme's lead at step 600, and gray-70 with no scheme or a name that has none (issue 5, answer
	 * 1: Page::draw(). Decisions 4 and 21).
	 */
	public function test_a_page_takes_its_scheme(): void {
		foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
			$scheme = self::contexts()[ $where ][2];
			$fill   = null === $scheme ? ( self::grays()['70'] ?? '' ) : ( self::steps_of( self::schemes()[ $scheme ]['lead'] )['600'] ?? '' );
			foreach ( $form->all( '//h1 | //nav//a | //table' ) as $inside ) {
				$props = self::dist()->custom_properties( self::path_to( $inside, $wrapper ) );
				$this->assertSame( array( $fill ), self::hexes( (string) ( $props['--moodring-fill'] ?? '' ) ), "{$inside->tagName} in $where takes the scheme's fill." );
			}
		}
	}

	/**
	 * A dismissible notice carries WordPress's notice classes, so wp-admin's notice rules reach it.
	 * Beside them it keeps Mood Ring's look: every edge of its border, padding and margin, its
	 * fill, its shadow, and the color, size, spacing and edges of everything in it, as it has alone.
	 * Its end padding is the one exception: it leaves at least the room wp-admin gives its close
	 * button, and the notice is positioned, so the button sits inside it. Read with wp-admin's
	 * rules at 782px and below applying and not applying (issue 5, answer 3(a): "Mood Ring's rules
	 * then set again". AGENTS.md rule 13. Decision 23: a test reads both sides of a condition).
	 */
	public function test_a_dismissible_notice_keeps_its_look_beside_wp_admins_notice_rules(): void {
		$form    = self::page( 'acme' );
		$targets = array( 'background-color', 'box-shadow', 'position' );
		foreach ( array_keys( self::SIDES ) as $side ) {
			$targets[] = "padding-$side";
			$targets[] = "margin-$side";
			foreach ( array( 'width', 'style', 'color' ) as $aspect ) {
				$targets[] = "border-$side-$aspect";
			}
		}
		$inherited = array( 'color', 'font-size', 'line-height', 'font-weight' );
		$changed   = array();
		foreach ( self::WP_ADMIN as $version ) {
			$full = self::sheet( "wp-admin/$version.css", "wp-admin-notice/$version.css" );
			foreach ( array(
				'at 782px and below' => array( $full, self::CLOSE_ROOM[ $version ][1] ),
				'above 782px'        => array( $full->without_conditions(), self::CLOSE_ROOM[ $version ][0] ),
			) as $width => [ $beside, $room ] ) {
				$notices = $form->all( '//*[contains(concat(" ", normalize-space(@class), " "), " is-dismissible ")]' );
				$this->assertCount( 4, $notices );
				foreach ( $notices as $notice ) {
					$name = Form::text( $notice );
					foreach ( array_merge( array( $notice ), iterator_to_array( $notice->getElementsByTagName( '*' ) ) ) as $element ) {
						if ( ! $element instanceof DOMElement ) {
							continue;
						}
						$path = self::path_to( $element );
						$what = "wp-admin $version, $width: \"$name\", {$element->tagName}." . implode( '.', self::classes( $element ) );
						foreach ( $targets as $target ) {
							$alone = self::read( self::dist(), $path, $target );
							$there = self::read( $beside, $path, $target );
							if ( $element->isSameNode( $notice ) && 'padding-right' === $target ) {
								$this->assertGreaterThanOrEqual( $room, self::px( $there ) ?? 0.0, "$what: its end padding, $there, leaves wp-admin's close button its {$room}px." );
								continue;
							}
							if ( $element->isSameNode( $notice ) && 'position' === $target ) {
								$this->assertContains( $there, array( 'relative', 'absolute', 'fixed', 'sticky' ), "$what: positioned, so the close button sits in it." );
								continue;
							}
							if ( $alone !== $there ) {
								$changed[] = "$what: $target is " . (string) json_encode( $there ) . ', not ' . (string) json_encode( $alone ) . '.';
							}
						}
						foreach ( $inherited as $property ) {
							$alone = self::dist()->inherited_value( $path, $property );
							$there = $beside->inherited_value( $path, $property );
							if ( $alone !== $there ) {
								$changed[] = "$what: $property is " . (string) json_encode( $there ) . ', not ' . (string) json_encode( $alone ) . '.';
							}
						}
					}
				}
			}
		}
		$this->assertSame( array(), $changed, count( $changed ) . " values wp-admin's notice rules change:\n" . implode( "\n", $changed ) );
	}

	/**
	 * A target's value: an edge, read by edge(), or a property the stand-in reads.
	 *
	 * @param Stylesheet $css    The stylesheet.
	 * @param array      $path   The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string     $target The target.
	 */
	private static function read( Stylesheet $css, array $path, string $target ): ?string {
		if ( preg_match( '/^(?:padding|margin|border)-(?:top|right|bottom|left)/', $target ) ) {
			return self::edge( $css, $path, $target );
		}
		return $css->value( $path, $target );
	}

	/**
	 * The copies of wp-admin's notice rules hold what the test above reads them for, so that an
	 * emptied copy cannot pass it: a notice's own border, margin and padding, and the room a
	 * dismissible notice leaves for its close button, on each side of 782px.
	 */
	public function test_the_copies_of_wp_admins_notice_rules_hold_what_is_read(): void {
		$notice = array(
			Stylesheet::node( 'html' ),
			Stylesheet::node( 'body', array( 'wp-admin', 'wp-core-ui' ) ),
			Stylesheet::node( 'div', array( 'notice', 'is-dismissible', 'inline' ) ),
		);
		foreach ( self::WP_ADMIN as $version ) {
			$core = Stylesheet::from_file( __DIR__ . "/Css/wp-admin-notice/$version.css" );
			$this->assertSame( '4px', self::edge( $core, $notice, 'border-left-width' ), "wp-admin $version: a notice's start border." );
			$this->assertSame( '15px', self::edge( $core->without_conditions(), $notice, 'margin-left' ), "wp-admin $version: a notice's margin." );
			$this->assertSame( self::CLOSE_ROOM[ $version ][0] . 'px', self::edge( $core->without_conditions(), $notice, 'padding-right' ), "wp-admin $version: the room for the close button." );
			$this->assertSame( self::CLOSE_ROOM[ $version ][1] . 'px', self::edge( $core, $notice, 'padding-right' ), "wp-admin $version, at 782px and below: the room for the close button." );
			$this->assertSame( 'relative', $core->value( $notice, 'position' ) );
		}
	}

	/**
	 * The edge reader maps physical and logical properties onto each other as a browser does on a
	 * left-to-right page, and the later of two that set one edge wins, so that a test that reads it
	 * can fail.
	 */
	public function test_the_edge_reader_maps_physical_and_logical_properties(): void {
		$path = array( Stylesheet::node( 'div', array( 'a', 'b' ) ) );
		$read = static fn ( string $css, string $target ): ?string => self::edge( new Stylesheet( $css ), $path, $target );
		$this->assertSame( '4px', $read( '.a { border-block-start: 4px solid #fff; }', 'border-top-width' ) );
		$this->assertSame( 'solid', $read( '.a { border-block-start: 4px solid #fff; }', 'border-top-style' ) );
		$this->assertSame( '#fff', $read( '.a { border-block-start: 4px solid #fff; }', 'border-top-color' ) );
		$this->assertSame( '1px', $read( '.a { border-block-start: 4px solid #fff; border: 1px solid #000; }', 'border-top-width' ), 'A later border shorthand resets the top.' );
		$this->assertSame( '4px', $read( '.a { border: 1px solid #000; } .a.b { border-top-width: 4px; }', 'border-top-width' ), 'A heavier rule wins.' );
		$this->assertSame( 'medium', $read( '.a { border-top: solid; }', 'border-top-width' ), 'A shorthand sets what it leaves out to its initial value.' );
		$this->assertSame( '38px', $read( '.a.b { padding-right: 38px; } .a { padding-inline: 1px 2px; }', 'padding-right' ), 'Specificity, not order, between rules.' );
		$this->assertSame( '2px', $read( '.a { padding-right: 38px; padding-inline: 1px 2px; }', 'padding-right' ) );
		$this->assertSame( '1px', $read( '.a { padding-right: 38px; padding-inline: 1px 2px; }', 'padding-left' ) );
		$this->assertSame( '3px', $read( '.a { padding: 1px 3px; }', 'padding-right' ) );
		$this->assertSame( '4px', $read( '.a { margin: 1px 2px 3px 4px; }', 'margin-left' ) );
		$this->assertSame( '3px', $read( '.a { border-radius: 2px; border-start-end-radius: 3px; }', 'border-top-right-radius' ) );
		$this->assertSame( '2px', $read( '.a { border-radius: 2px; border-start-end-radius: 3px; }', 'border-top-left-radius' ) );
		$this->assertSame( '3px', $read( '.a { --r: 3px; border-radius: var(--r); }', 'border-bottom-left-radius' ) );
		$this->assertSame( '48px', $read( '.a { max-block-size: 48px; }', 'max-height' ) );
		$this->assertNull( $read( '.a { max-block-size: 48px; }', 'height' ) );
		$this->assertNull( $read( '.c { padding: 9px; }', 'padding-top' ) );
	}
}
