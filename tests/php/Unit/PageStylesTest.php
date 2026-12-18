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
	 * Each stylesheet read with its conditional rules left out, by the object's id.
	 *
	 * @var array<int, Stylesheet>
	 */
	private static array $wide = array();

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * Lets go of the stylesheets and the pages, with all the stand-in has kept on them, once the class has run.
	 */
	public static function tearDownAfterClass(): void {
		self::$sheets = array();
		self::$wide   = array();
		self::$pages  = array();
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
		$base = array( 'alone' => self::dist() );
		foreach ( self::WP_ADMIN as $version ) {
			$base[ "beside wp-admin $version" ] = self::sheet( "wp-admin/$version.css", "wp-admin-notice/$version.css" );
		}
		$out = array();
		foreach ( $base as $name => $css ) {
			foreach ( self::sides( $css ) as $side => $read ) {
				$out[ "$name, $side" ] = $read;
			}
		}
		return $out;
	}

	/**
	 * A stylesheet on each side of the one condition it may hold, `@media screen and (max-width:
	 * 782px)`: with its rules applied, as at 782px and below, and with them left out, as above
	 * 782px. The stand-in does not evaluate a condition, and StylesheetTest holds that dist/ has
	 * no other, so these two are the two screens (issue 5, "Settled after the first review", 2.
	 * Decision 23: a brief's tests read both sides of its condition).
	 *
	 * @param Stylesheet $css The stylesheet.
	 * @return array<string, Stylesheet>
	 */
	private static function sides( Stylesheet $css ): array {
		$key = spl_object_id( $css );
		if ( ! isset( self::$wide[ $key ] ) ) {
			self::$wide[ $key ] = $css->without_conditions();
		}
		return array(
			'at 782px and below' => $css,
			'above 782px'        => self::$wide[ $key ],
		);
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
	 * border-top-left-radius, max-height, height, width, max-width, min-height or min-width.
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
			'min-height' => 'min-block-size',
			'min-width'  => 'min-inline-size',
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
		foreach ( self::sides( self::dist() ) as $side => $css ) {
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
					$text = self::hexes( (string) $css->inherited_value( $path, 'color' ) )[0] ?? null;
					$what = '"' . trim( $own ) . "\" ({$element->tagName}) in $where, $side";
					$this->assertNotNull( $text, "$what: its words have a color from Mood Ring." );
					$opacity = $css->value( $path, 'opacity' );
					foreach ( self::backgrounds( $css, $path ) as $back ) {
						$ratio = self::contrast( (string) $text, $back );
						$this->assertGreaterThanOrEqual( 4.5, $ratio, sprintf( '%s: %s on %s is %.2f:1.', $what, $text, $back, $ratio ) );
						++$checked;
					}
					unset( $opacity );
				}
			}
		}
		$this->assertGreaterThan( 200, $checked );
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
		foreach ( self::sides( self::dist() ) as $side => $css ) {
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
						foreach ( self::colors( $css, self::path_to( $element, $wrapper ) ) as $color ) {
							$this->assertContains( $color, $allowed, "$what in $where, $side: {$element->tagName}." . implode( '.', self::classes( $element ) ) . " shows $color." );
							$seen[] = $color;
						}
					}
					$this->assertContains( self::statuses()[ $status ], $seen, "$what in $where, $side: its status color is shown." );
				}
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
		foreach ( self::sides( self::dist() ) as $side => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				foreach ( self::STATUSES as $status ) {
					$color = self::statuses()[ $status ];
					foreach ( self::with_class( $form, "moodring-badge--$status" ) as $badge ) {
						$path = self::path_to( $badge, $wrapper );
						$this->assertSame( array( $color ), self::hexes( (string) $css->value( $path, 'background-color' ) ), "A $status badge in $where, $side, is filled with its status color." );
						foreach ( iterator_to_array( $badge->getElementsByTagName( '*' ) ) as $inside ) {
							if ( ! $inside instanceof DOMElement ) {
								continue;
							}
							$inner = self::path_to( $inside, $wrapper );
							$text  = self::hexes( (string) $css->inherited_value( $inner, 'color' ) )[0] ?? '';
							$fill  = $css->value( $inner, 'fill' );
							$shown = null === $fill || 'currentcolor' === strtolower( $fill ) ? $text : ( self::hexes( $fill )[0] ?? '' );
							$this->assertNotSame( '', $shown, "A $status badge's {$inside->tagName} in $where, $side, has a color." );
							$least = 'svg' === $inside->tagName || 'path' === $inside->tagName ? 3.0 : 4.5;
							$this->assertGreaterThanOrEqual( $least, self::contrast( $shown, $color ), "A $status badge's {$inside->tagName} in $where, $side, passes $least:1 on its fill." );
						}
					}
					foreach ( self::with_class( $form, "moodring-notice--$status" ) as $notice ) {
						$icons = $form->all( './/*[local-name()="svg"]', $notice );
						$this->assertCount( 1, $icons );
						$path  = self::path_to( $icons[0], $wrapper );
						$fill  = $css->value( $path, 'fill' );
						$text  = (string) $css->inherited_value( $path, 'color' );
						$shown = null === $fill || 'currentcolor' === strtolower( $fill ) ? $text : $fill;
						$this->assertSame( array( $color ), self::hexes( $shown ), "A $status notice's icon in $where, $side, is its status color." );
					}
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
		foreach ( self::sides( self::dist() ) as $side => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$scheme = self::contexts()[ $where ][2];
				$fill   = null === $scheme ? ( self::grays()['70'] ?? '' ) : ( self::steps_of( self::schemes()[ $scheme ]['lead'] )['600'] ?? '' );
				foreach ( $form->all( '//h1 | //nav//a | //table' ) as $inside ) {
					$props = $css->custom_properties( self::path_to( $inside, $wrapper ) );
					$this->assertSame( array( $fill ), self::hexes( (string) ( $props['--moodring-fill'] ?? '' ) ), "{$inside->tagName} in $where, $side, takes the scheme's fill." );
				}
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

	// The second round: small screens, long words and the tabs (issue 5, "Settled after the first
	// review". The review of #30 at 6f29e4d, findings 1, 2, 3 and 6).

	/**
	 * The status words a row's badge says, and nothing else, so that a cell can be told by what
	 * it shows and not by a class.
	 */
	private const LEVEL_WORDS = array( 'Good', 'Information', 'Warning', 'Error' );

	/**
	 * The parts of the page's status table, found by their elements and their words, not their
	 * classes: the table, its row groups, its rows, each row's cells, and in each row the label's
	 * cell, the status cell with its word, and the cell with the value and the note.
	 *
	 * @param Form $form The page.
	 * @return array{table: DOMElement, groups: list<DOMElement>, rows: list<DOMElement>, cells: list<list<DOMElement>>, labels: list<DOMElement>, words: list<DOMElement>, details: list<DOMElement>}
	 */
	private function table_of( Form $form ): array {
		$tables = $form->all( '//table' );
		$this->assertCount( 1, $tables, 'The page has one status table.' );
		$rows = $form->all( '//table//tr' );
		$this->assertCount( 4, $rows, 'One row at each level.' );
		$out = array(
			'table'   => $tables[0],
			'groups'  => $form->all( '//table/thead | //table/tbody | //table/tfoot' ),
			'rows'    => $rows,
			'cells'   => array(),
			'labels'  => array(),
			'words'   => array(),
			'details' => array(),
		);
		foreach ( $rows as $index => $row ) {
			$cells = $form->all( './th | ./td', $row );
			$this->assertCount( 3, $cells, "Row $index: the label, the status, and the value with its note." );
			$out['cells'][] = $cells;
			$this->assertSame( 'th', $cells[0]->tagName, "Row $index: the label is its header." );
			$out['labels'][] = $cells[0];
			$found           = array_values( array_filter( $form->all( './/*', $cells[1] ), static fn ( DOMElement $e ): bool => in_array( trim( Form::text( $e ) ), self::LEVEL_WORDS, true ) && array() === array_filter( iterator_to_array( $e->childNodes ), static fn ( $c ): bool => $c instanceof DOMElement && '' !== trim( (string) $c->textContent ) ) ) );
			$this->assertCount( 1, $found, "Row $index: the status cell says its level in one element." );
			$out['words'][]   = $found[0];
			$out['details'][] = $cells[2];
		}
		return $out;
	}

	/**
	 * At 782px and below, the cells of a status table stack in the order they are written: the
	 * label, the status, then the value and its note. The table, its row group, its rows and its
	 * cells are blocks, as wide as what holds them, and nothing in the table is floated, taken out
	 * of the flow, given an order or a direction of its own, so the cells read down in the order
	 * of the markup. Above 782px the table keeps its columns: each is the table part it is, and
	 * nothing in it is a block. Read for every element of the table and all it holds, in every
	 * scheme and with none, alone and beside wp-admin's rules (issue 5, "Settled after the first
	 * review", 2. The review of #30 at 6f29e4d, finding 1. Decision 23).
	 */
	public function test_a_status_tables_cells_stack_at_782px_and_below_and_keep_their_columns_above(): void {
		$parts = array(
			'table' => array( 'table', array( null, 'table' ) ),
			'thead' => array( 'its row group', array( null, 'table-header-group' ) ),
			'tbody' => array( 'its row group', array( null, 'table-row-group' ) ),
			'tfoot' => array( 'its row group', array( null, 'table-footer-group' ) ),
			'tr'    => array( 'a row', array( null, 'table-row' ) ),
			'th'    => array( 'a cell', array( null, 'table-cell' ) ),
			'td'    => array( 'a cell', array( null, 'table-cell' ) ),
		);
		foreach ( self::sheets() as $sheet => $css ) {
			$small = str_contains( $sheet, 'at 782px and below' );
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$table = $this->table_of( $form );
				$this->assertCount( 1, $table['groups'], 'The rows sit in one row group.' );
				$structure = array_merge( array( $table['table'] ), $table['groups'], $table['rows'], array_merge( ...$table['cells'] ) );
				foreach ( $structure as $element ) {
					$path    = self::path_to( $element, $wrapper );
					$what    = "{$element->tagName} \"" . substr( Form::text( $element ), 0, 30 ) . "\" in $where, $sheet";
					$display = $css->value( $path, 'display' );
					if ( $small ) {
						$this->assertContains( $display, array( 'block', 'flow-root' ), "$what: a block, so the cells stack." );
						$this->assertContains( self::edge( $css, $path, 'width' ), array( null, 'auto', '100%' ), "$what: as wide as what holds it." );
						$this->assertContains( self::edge( $css, $path, 'min-width' ), array( null, 'auto', '0', '0px' ), "$what: no wider than what holds it." );
					} else {
						$this->assertContains( $display, $parts[ $element->tagName ][1], "$what: the table part it is, so the table keeps its columns." );
					}
				}
				foreach ( array_merge( array( $table['table'] ), $form->all( './/*', $table['table'] ) ) as $element ) {
					$path = self::path_to( $element, $wrapper );
					$what = "{$element->tagName}." . implode( '.', self::classes( $element ) ) . " in $where, $sheet";
					$this->assertContains( $css->value( $path, 'float' ), array( null, 'none' ), "$what: not floated." );
					$this->assertContains( $css->value( $path, 'position' ), array( null, 'static', 'relative' ), "$what: in the flow." );
					$this->assertContains( $css->value( $path, 'order' ), array( null, '0' ), "$what: in the order it is written." );
					$this->assertContains( $css->value( $path, 'direction' ), array( null, 'ltr', 'inherit' ), "$what: no direction of its own." );
					$this->assertContains( $css->value( $path, 'writing-mode' ), array( null, 'horizontal-tb', 'inherit' ), "$what: no writing mode of its own." );
					foreach ( array( 'flex-direction', 'flex-flow', 'flex-wrap', 'grid-auto-flow' ) as $property ) {
						$this->assertDoesNotMatchRegularExpression( '/reverse|dense/', (string) $css->value( $path, $property ), "$what: $property keeps the order." );
					}
					if ( $small && ! in_array( $element->tagName, array( 'svg', 'path' ), true ) ) {
						$this->assertNotContains( $css->value( $path, 'display' ), array( 'table', 'table-row-group', 'table-row', 'table-cell', 'inline-table', 'table-header-group', 'table-footer-group', 'table-column', 'table-column-group', 'table-caption' ), "$what: no table layout at 782px and below." );
					}
				}
			}
		}
	}

	/**
	 * A stylesheet with a product's rule before dist/: an element of the product's own around the
	 * page breaks every word anywhere. A label and a status word stay whole inside it too (issue
	 * 5, "Settled after the first review", 3: they keep their words whole).
	 *
	 * @return array<string, Stylesheet>
	 */
	private static function inside_a_breaking_product(): array {
		static $css = null;
		$css      ??= new Stylesheet( ".example-product { overflow-wrap: anywhere; word-break: normal; hyphens: manual; }\n" . (string) file_get_contents( self::root() . '/dist/mood-ring.css' ) );
		$out        = array();
		foreach ( self::sides( $css ) as $side => $read ) {
			$out[ "inside a product that breaks words, $side" ] = $read;
		}
		return $out;
	}

	/**
	 * A path with an element of the product's own around the page, just inside wp-admin's body.
	 *
	 * @param array $path A path from path_to().
	 * @phpstan-param list<Node> $path
	 * @return list<Node>
	 */
	private static function in_product( array $path ): array {
		array_splice( $path, 2, 0, array( Stylesheet::node( 'div', array( 'example-product' ) ) ) );
		return $path;
	}

	/**
	 * The elements in a part that hold words of their own, leaving out a notice's status word,
	 * which is hidden from sight.
	 *
	 * @param Form       $form The page.
	 * @param DOMElement $part The part.
	 * @return list<DOMElement>
	 */
	private static function holding_words( Form $form, DOMElement $part ): array {
		$out = array();
		foreach ( array_merge( array( $part ), $form->all( './/*', $part ) ) as $element ) {
			$own = '';
			foreach ( $element->childNodes as $child ) {
				if ( XML_TEXT_NODE === $child->nodeType ) {
					$own .= (string) $child->textContent;
				}
			}
			if ( '' !== trim( $own ) && ! preg_match( '/^(?:Success|Information|Warning|Error):$/', trim( $own ) ) ) {
				$out[] = $element;
			}
		}
		return $out;
	}

	/**
	 * Why the words on the last node of a path do not wrap and break a word longer than its line
	 * without breaking a shorter one, or null when they do. They wrap at spaces, break a long word
	 * with overflow-wrap (anywhere or break-word), and break no other word: word-break is normal
	 * and hyphens are not automatic.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	private static function why_long_words_do_not_break( Stylesheet $css, array $path ): ?string {
		$wrap = $css->inherited_value( $path, 'overflow-wrap' ) ?? $css->inherited_value( $path, 'word-wrap' );
		if ( ! in_array( $wrap, array( 'anywhere', 'break-word' ), true ) ) {
			return 'overflow-wrap is ' . (string) json_encode( $wrap );
		}
		$break = $css->inherited_value( $path, 'word-break' );
		if ( ! in_array( $break, array( null, 'normal' ), true ) ) {
			return "word-break is $break, which breaks shorter words too";
		}
		$hyphens = $css->inherited_value( $path, 'hyphens' );
		if ( ! in_array( $hyphens, array( null, 'manual', 'none' ), true ) ) {
			return "hyphens is $hyphens, which breaks shorter words too";
		}
		$line = $css->inherited_value( $path, 'line-break' );
		if ( 'anywhere' === $line ) {
			return 'line-break is anywhere, which breaks shorter words too';
		}
		$space = $css->inherited_value( $path, 'white-space' );
		if ( ! in_array( $space, array( null, 'normal', 'pre-wrap', 'pre-line', 'break-spaces' ), true ) ) {
			return "white-space is $space, so the words do not wrap";
		}
		$mode = $css->inherited_value( $path, 'text-wrap-mode' ) ?? $css->inherited_value( $path, 'text-wrap' );
		if ( null !== $mode && str_contains( $mode, 'nowrap' ) ) {
			return "text-wrap is $mode, so the words do not wrap";
		}
		return null;
	}

	/**
	 * Why the words on the last node of a path are not kept whole, or null when they are: no
	 * overflow-wrap that breaks a word, word-break normal or keep-all, and no automatic hyphens.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	private static function why_words_are_not_whole( Stylesheet $css, array $path ): ?string {
		$wrap = $css->inherited_value( $path, 'overflow-wrap' ) ?? $css->inherited_value( $path, 'word-wrap' );
		if ( ! in_array( $wrap, array( null, 'normal' ), true ) ) {
			return "overflow-wrap is $wrap";
		}
		$break = $css->inherited_value( $path, 'word-break' );
		if ( ! in_array( $break, array( null, 'normal', 'keep-all' ), true ) ) {
			return "word-break is $break";
		}
		$hyphens = $css->inherited_value( $path, 'hyphens' );
		if ( ! in_array( $hyphens, array( null, 'manual', 'none' ), true ) ) {
			return "hyphens is $hyphens";
		}
		if ( 'anywhere' === $css->inherited_value( $path, 'line-break' ) ) {
			return 'line-break is anywhere';
		}
		return null;
	}

	/**
	 * A notice's message, and a status table's value and note, break a word longer than their
	 * line, such as a web address or a file path, and break no shorter word. A flex or grid item
	 * that holds them may be narrower than its longest word, since such an item is otherwise no
	 * narrower than it. Above 782px, where the table is a table, a cell that holds them gives up
	 * its longest word's width too (overflow-wrap: anywhere), or the table's layout is fixed, so a
	 * long path does not push the table wider. A row's label and its status word keep their words
	 * whole, on the page and inside a product that breaks words. Each notice, dismissible and not,
	 * and each row, on both sides of 782px, in every scheme and with none, alone and beside
	 * wp-admin's rules (issue 5, "Settled after the first review", 3. The review of #30 at
	 * 6f29e4d, finding 1).
	 */
	public function test_a_notices_message_and_a_rows_value_and_note_break_long_words_and_a_label_and_a_status_word_stay_whole(): void {
		$checked = 0;
		foreach ( self::sheets() as $sheet => $css ) {
			$small = str_contains( $sheet, 'at 782px and below' );
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$table   = $this->table_of( $form );
				$notices = self::with_class( $form, 'moodring-notice' );
				$this->assertCount( 8, $notices );
				$breaking = array();
				foreach ( $notices as $notice ) {
					$message = self::holding_words( $form, $notice );
					$this->assertNotSame( array(), $message, 'The notice "' . Form::text( $notice ) . '" shows its message.' );
					foreach ( $message as $element ) {
						$breaking[] = array( $element, $notice, 'the notice "' . Form::text( $notice ) . '"' );
					}
				}
				foreach ( $table['details'] as $index => $detail ) {
					$held = self::holding_words( $form, $detail );
					$this->assertCount( 2, $held, "Row $index: its value and its note." );
					foreach ( $held as $element ) {
						$breaking[] = array( $element, $detail, "row $index, \"" . Form::text( $element ) . '"' );
					}
				}
				foreach ( $breaking as [ $element, $part, $name ] ) {
					$path = self::path_to( $element, $wrapper );
					$what = "$name in $where, $sheet";
					$this->assertNull( self::why_long_words_do_not_break( $css, $path ), "$what: a word longer than its line breaks, and no shorter one." );
					for ( $at = $element; $at instanceof DOMElement; $at = $at->parentNode ) {
						$parent = $at->parentNode;
						if ( $at->isSameNode( $part ) || ! $parent instanceof DOMElement ) {
							break;
						}
						$layout = (string) $css->value( self::path_to( $parent, $wrapper ), 'display' );
						if ( ! preg_match( '/flex|grid/', $layout ) ) {
							continue;
						}
						$at_path = self::path_to( $at, $wrapper );
						$least   = self::edge( $css, $at_path, 'min-width' );
						$shrinks = in_array( $least, array( '0', '0px' ), true ) || 'anywhere' === $css->inherited_value( $at_path, 'overflow-wrap' );
						$this->assertTrue( $shrinks, "$what: {$at->tagName}." . implode( '.', self::classes( $at ) ) . " is an item of a $layout and may be narrower than its longest word." );
					}
					if ( ! $small && 'td' === $part->tagName ) {
						$fixed = 'fixed' === $css->value( self::path_to( $table['table'], $wrapper ), 'table-layout' );
						$this->assertTrue( $fixed || 'anywhere' === $css->inherited_value( $path, 'overflow-wrap' ), "$what: in a table cell above 782px, a long word does not widen the table." );
					}
					++$checked;
				}
				foreach ( array_merge( $table['labels'], $table['words'] ) as $element ) {
					$this->assertNull( self::why_words_are_not_whole( $css, self::path_to( $element, $wrapper ) ), '"' . Form::text( $element ) . "\" in $where, $sheet: its words stay whole." );
				}
			}
		}
		foreach ( self::inside_a_breaking_product() as $sheet => $css ) {
			$table = $this->table_of( self::page( null ) );
			foreach ( array_merge( $table['labels'], $table['words'] ) as $element ) {
				$this->assertNull( self::why_words_are_not_whole( $css, self::in_product( self::path_to( $element ) ) ), '"' . Form::text( $element ) . "\", $sheet: its words stay whole." );
			}
			foreach ( $table['details'] as $detail ) {
				foreach ( self::holding_words( self::page( null ), $detail ) as $element ) {
					$this->assertNull( self::why_long_words_do_not_break( $css, self::in_product( self::path_to( $element ) ) ), '"' . Form::text( $element ) . "\", $sheet: a long word still breaks." );
				}
			}
		}
		$this->assertGreaterThan( 500, $checked );
	}

	/**
	 * The width in pixels of one edge of a border as drawn: none when its style is none or
	 * hidden, and the keyword widths as browsers draw them.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string     $side top, right, bottom or left.
	 */
	private static function border_px( Stylesheet $css, array $path, string $side ): float {
		$style = self::edge( $css, $path, "border-$side-style" );
		if ( in_array( $style, array( null, 'none', 'hidden' ), true ) ) {
			return 0.0;
		}
		$width = (string) ( self::edge( $css, $path, "border-$side-width" ) ?? 'medium' );
		$named = array(
			'thin'   => 1.0,
			'medium' => 3.0,
			'thick'  => 5.0,
		);
		return $named[ $width ] ?? ( self::px( $width ) ?? ( in_array( $width, array( '0', '0px' ), true ) ? 0.0 : -1.0 ) );
	}

	/**
	 * A length in pixels where it may be 0 with no unit, or a calc() that adds and subtracts
	 * lengths in pixels, as the tokens resolve. Null for anything else.
	 *
	 * @param string|null $value The value, resolved.
	 */
	private static function length( ?string $value ): ?float {
		if ( null === $value ) {
			return null;
		}
		$value = trim( $value );
		if ( preg_match( '/^calc\((.*)\)$/s', $value, $m ) ) {
			$inner = trim( (string) preg_replace( '/[()]/', ' ', $m[1] ) );
			if ( ! preg_match( '/^[\d.px\s+-]+$/', $inner ) ) {
				return null;
			}
			$sum  = 0.0;
			$sign = 1.0;
			foreach ( (array) preg_split( '/\s+/', $inner ) as $word ) {
				$word = (string) $word;
				if ( '+' === $word || '-' === $word ) {
					$sign = '+' === $word ? 1.0 : -1.0;
					continue;
				}
				$part = self::length( $word );
				if ( null === $part ) {
					return null;
				}
				$sum += $sign * $part;
			}
			return $sum;
		}
		return '0' === $value ? 0.0 : self::px( $value );
	}

	/**
	 * The height a link's line of words takes: its line height in pixels, from a length, a number
	 * or a percentage of its text size. "normal" counts as one text size, the least a browser
	 * gives it. With no text size set, wp-admin's 13px.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	private static function line_px( Stylesheet $css, array $path ): float {
		$size = self::px( $css->inherited_value( $path, 'font-size' ) ) ?? 13.0;
		$line = trim( (string) ( $css->inherited_value( $path, 'line-height' ) ?? 'normal' ) );
		if ( null !== self::px( $line ) ) {
			return (float) self::px( $line );
		}
		if ( preg_match( '/^(\d*\.?\d+)%$/', $line, $m ) ) {
			return (float) $m[1] / 100 * $size;
		}
		if ( is_numeric( $line ) ) {
			return (float) $line * $size;
		}
		return $size;
	}

	/**
	 * The least height and the least width a tab's link has whatever its words: its padding and
	 * its border, with its line of words for the height, or its minimum size where that is more.
	 * A minimum counts only where the link is not inline, and it counts its padding and border
	 * unless its box-sizing is border-box.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the link.
	 * @phpstan-param list<Node> $path
	 * @return array{0: float, 1: float, 2: float} The height, the width, and the padding and border
	 *         above and below the words.
	 */
	private static function tab_box( Stylesheet $css, array $path ): array {
		$edges = array();
		foreach ( array_keys( self::SIDES ) as $side ) {
			$edges[ $side ] = ( self::length( self::edge( $css, $path, "padding-$side" ) ) ?? 0.0 ) + self::border_px( $css, $path, $side );
		}
		$block   = $edges['top'] + $edges['bottom'];
		$inline  = $edges['left'] + $edges['right'];
		$height  = $block + self::line_px( $css, $path );
		$width   = $inline;
		$display = $css->value( $path, 'display' ) ?? 'inline';
		if ( 'inline' !== $display ) {
			$border_box = 'border-box' === $css->value( $path, 'box-sizing' );
			$min_height = self::length( self::edge( $css, $path, 'min-height' ) );
			$min_width  = self::length( self::edge( $css, $path, 'min-width' ) );
			if ( null !== $min_height ) {
				$height = max( $height, $min_height + ( $border_box ? 0.0 : $block ) );
			}
			if ( null !== $min_width ) {
				$width = max( $width, $min_width + ( $border_box ? 0.0 : $inline ) );
			}
		}
		return array( $height, $width, $block );
	}

	/**
	 * The states a tab is read in: at rest, hovered, and focused from the keyboard.
	 *
	 * @return array<string, list<string>>
	 */
	private static function tab_states(): array {
		return array(
			'at rest'           => array(),
			'hovered'           => array( 'hover' ),
			'from the keyboard' => array( 'focus', 'focus-visible', '-moz-focusring' ),
		);
	}

	/**
	 * Every tab, current or not, is at least 24 by 24 pixels whatever its words: the padding and
	 * border around its line of words, or its minimum size, give at least 24px each way. Nothing
	 * caps it below 24px, and nothing scales it down. At rest, hovered and focused, on both sides
	 * of 782px, alone and beside wp-admin's rules (AGENTS.md rule 10. Spec, Accessibility: targets
	 * of at least 24 by 24 pixels. The review of #30 at 6f29e4d, finding 2).
	 */
	public function test_every_tab_is_at_least_24_by_24_whatever_its_words(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			$form  = self::page( null );
			$links = $form->all( '//nav//a' );
			$this->assertCount( 3, $links );
			foreach ( $links as $link ) {
				foreach ( self::tab_states() as $state => $states ) {
					$path               = self::path_to( $link, null, $states );
					$what               = 'The tab "' . Form::text( $link ) . "\", $state, $sheet";
					[ $height, $width ] = self::tab_box( $css, $path );
					$this->assertGreaterThanOrEqual( 24.0, $height, "$what: at least 24px tall." );
					$this->assertGreaterThanOrEqual( 24.0, $width, "$what: at least 24px wide, whatever its words." );
					foreach ( array( 'height', 'max-height', 'width', 'max-width' ) as $size ) {
						$value = self::edge( $css, $path, $size );
						$this->assertTrue( in_array( $value, array( null, 'auto', 'none', '100%', 'fit-content', 'max-content' ), true ) || ( self::px( $value ) ?? 0.0 ) >= 24.0, "$what: its $size, $value, does not hold it under 24px." );
					}
					for ( $depth = count( $path ); $depth > 2; $depth-- ) {
						$around = array_slice( $path, 0, $depth );
						$this->assertContains( $css->value( $around, 'scale' ), array( null, 'none', '1' ), "$what: nothing scales it." );
						$this->assertContains( $css->value( $around, 'transform' ), array( null, 'none' ), "$what: nothing transforms it." );
						$this->assertContains( $css->value( $around, 'zoom' ), array( null, '1', 'normal', '100%' ), "$what: nothing zooms it." );
					}
				}
			}
		}
	}

	/**
	 * Only the current tab has a bar. The current tab's link has a solid border along its foot in
	 * the fill, the lead at step 600 or gray-70 with no scheme. A tab that is not current, and all
	 * it holds, has no border on any side and no outline but the focus ring, since forced-colors
	 * mode paints every border and outline, a transparent one too. Every tab is one height: the
	 * padding and border above and below each link's words add up the same, and each has the same
	 * least height, so a tab that is not current keeps its height without a border. At rest and
	 * hovered, in every scheme and with none, on both sides of 782px, alone and beside wp-admin's
	 * rules (issue 5, "Settled after the first review", 5. The review of #30 at 6f29e4d, findings
	 * 3 and 6. Spec, Schemes: the lead is the only family on selected controls).
	 */
	public function test_only_the_current_tab_has_a_bar_in_the_fill_and_every_tab_is_one_height(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$scheme  = self::contexts()[ $where ][2];
				$fill    = null === $scheme ? ( self::grays()['70'] ?? '' ) : ( self::steps_of( self::schemes()[ $scheme ]['lead'] )['600'] ?? '' );
				$current = $form->all( '//nav//a[@aria-current="page"]' );
				$this->assertCount( 1, $current );
				$others = $form->all( '//nav//li[not(.//a[@aria-current])]' );
				$this->assertCount( 2, $others, 'Two tabs are not current.' );
				foreach ( array(
					'at rest' => array(),
					'hovered' => array( 'hover' ),
				) as $state => $states ) {
					$path = self::path_to( $current[0], $wrapper, $states );
					$what = "The current tab, $state, in $where, $sheet";
					$this->assertSame( 'solid', self::edge( $css, $path, 'border-bottom-style' ), "$what: a solid bar along its foot." );
					$this->assertGreaterThan( 0.0, self::border_px( $css, $path, 'bottom' ), "$what: its bar has a width." );
					$this->assertSame( array( $fill ), self::hexes( (string) self::edge( $css, $path, 'border-bottom-color' ) ), "$what: its bar is the fill." );
					foreach ( $others as $tab ) {
						foreach ( array_merge( array( $tab ), $form->all( './/*', $tab ) ) as $element ) {
							$inner = self::path_to( $element, $wrapper, 'a' === $element->tagName ? $states : array() );
							$name  = 'The tab "' . Form::text( $tab ) . "\", its {$element->tagName}, $state, in $where, $sheet";
							foreach ( array_keys( self::SIDES ) as $side ) {
								$this->assertSame( 0.0, self::border_px( $css, $inner, $side ), "$name: no border at its $side, which forced colors would paint." );
							}
							$this->assertContains( $css->value( $inner, 'outline-style' ), array( null, 'none' ), "$name: no outline." );
						}
					}
				}
				$heights = array();
				$extents = array();
				foreach ( $form->all( '//nav//a' ) as $link ) {
					[ $height, , $block ]           = self::tab_box( $css, self::path_to( $link, $wrapper ) );
					$heights[ Form::text( $link ) ] = $height;
					$extents[ Form::text( $link ) ] = $block;
				}
				$this->assertCount( 1, array_unique( array_map( 'strval', $heights ) ), "In $where, $sheet, every tab has one least height: " . (string) json_encode( $heights ) );
				$this->assertCount( 1, array_unique( array_map( 'strval', $extents ) ), "In $where, $sheet, every tab's padding and border above and below its words add up the same: " . (string) json_encode( $extents ) );
			}
		}
	}

	/**
	 * A notice's start edge is its status color: a solid border with a width, in the status's own
	 * color. Each notice, dismissible and not, in every scheme and with none, on both sides of
	 * 782px, alone and beside wp-admin's rules, which give a dismissible notice an edge of their
	 * own (issue 5, answer 4. Brief MR-05: a notice uses one of the four status colors. The review
	 * of #30 at 6f29e4d, finding 6).
	 */
	public function test_a_notices_start_edge_is_its_status_color(): void {
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$seen = 0;
				foreach ( self::STATUSES as $status ) {
					foreach ( self::with_class( $form, "moodring-notice--$status" ) as $notice ) {
						$path = self::path_to( $notice, $wrapper );
						$what = 'The notice "' . Form::text( $notice ) . "\" in $where, $sheet";
						$this->assertSame( 'solid', self::edge( $css, $path, 'border-left-style' ), "$what: a solid start edge." );
						$this->assertGreaterThan( 0.0, self::border_px( $css, $path, 'left' ), "$what: its start edge has a width." );
						$this->assertSame( array( self::statuses()[ $status ] ), self::hexes( (string) self::edge( $css, $path, 'border-left-color' ) ), "$what: its start edge is the $status color." );
						++$seen;
					}
				}
				$this->assertSame( 8, $seen );
			}
		}
	}

	/**
	 * The readers above can fail: a border of no style is no border, a keyword width is drawn,
	 * a line height is read from a number, a percentage or a length, a minimum counts only off an
	 * inline box, and overflow-wrap is read as the words show it.
	 */
	public function test_the_readers_of_a_tab_and_of_words_can_fail(): void {
		$path = array( Stylesheet::node( 'div', array( 'p' ) ), Stylesheet::node( 'a', array( 'a' ) ) );
		$css  = static fn ( string $text ): Stylesheet => new Stylesheet( $text );
		$this->assertSame( 0.0, self::border_px( $css( '.a { border-bottom-width: 4px; }' ), $path, 'bottom' ), 'No style, no border.' );
		$this->assertSame( 4.0, self::border_px( $css( '.a { border-block-end: 4px solid transparent; }' ), $path, 'bottom' ), 'A transparent border is a border.' );
		$this->assertSame( 3.0, self::border_px( $css( '.a { border-bottom: solid; }' ), $path, 'bottom' ) );
		$this->assertSame( 0.0, self::border_px( $css( '.a { border: 0; }' ), $path, 'top' ) );
		$this->assertSame( 8.0, self::length( 'calc(4px + 4px)' ) );
		$this->assertSame( 2.0, self::length( 'calc(6px - 4px)' ) );
		$this->assertNull( self::length( 'calc(4px * 2)' ), 'A product is not read, so it cannot pass for a sum.' );
		$this->assertNull( self::length( '1em' ) );
		$this->assertSame( 26.0, self::line_px( $css( '.p { font-size: 13px; } .a { line-height: 2; }' ), $path ) );
		$this->assertSame( 13.0, self::line_px( $css( '.a { line-height: 1; }' ), $path ) );
		$this->assertSame( 20.0, self::line_px( $css( '.a { line-height: 20px; font-size: 16px; }' ), $path ) );
		$this->assertSame( 8.0, self::line_px( $css( '.a { line-height: 50%; font-size: 16px; }' ), $path ) );
		[ $height, $width, $block ] = self::tab_box( $css( '.a { display: block; min-block-size: 40px; padding: 4px 6px; line-height: 1; }' ), $path );
		$this->assertSame( array( 48.0, 12.0, 8.0 ), array( $height, $width, $block ), 'A minimum counts its padding unless the box is border-box.' );
		[ $height ] = self::tab_box( $css( '.a { min-block-size: 40px; padding: 4px 6px; line-height: 1; }' ), $path );
		$this->assertSame( 21.0, $height, 'An inline link takes no minimum.' );
		[ $height ] = self::tab_box( $css( '.a { display: block; box-sizing: border-box; min-height: 40px; padding: 4px 6px; line-height: 1; }' ), $path );
		$this->assertSame( 40.0, $height );
		$this->assertNull( self::why_long_words_do_not_break( $css( '.p { overflow-wrap: anywhere; }' ), $path ) );
		$this->assertNotNull( self::why_long_words_do_not_break( $css( '.p { overflow-wrap: normal; }' ), $path ) );
		$this->assertNotNull( self::why_long_words_do_not_break( $css( '.p { overflow-wrap: anywhere; } .a { word-break: break-all; }' ), $path ) );
		$this->assertNotNull( self::why_long_words_do_not_break( $css( '.p { overflow-wrap: anywhere; white-space: nowrap; }' ), $path ) );
		$this->assertNull( self::why_words_are_not_whole( $css( '.p { overflow-wrap: anywhere; } .a { overflow-wrap: normal; }' ), $path ) );
		$this->assertNotNull( self::why_words_are_not_whole( $css( '.p { overflow-wrap: anywhere; }' ), $path ) );
		$this->assertNotNull( self::why_words_are_not_whole( $css( '.a { hyphens: auto; }' ), $path ) );
		$this->assertNotNull( self::why_words_are_not_whole( $css( '.p { line-break: anywhere; }' ), $path ) );
		$this->assertNotNull( self::why_long_words_do_not_break( $css( '.p { overflow-wrap: anywhere; line-break: anywhere; }' ), $path ) );
		$plain = array( Stylesheet::node( 'html' ), Stylesheet::node( 'body' ), Stylesheet::node( 'span' ) );
		foreach ( self::inside_a_breaking_product() as $sheet => $product ) {
			$this->assertNull( self::why_words_are_not_whole( $product, $plain ), "$sheet: on the page alone, a word is whole." );
			$this->assertNotNull( self::why_words_are_not_whole( $product, self::in_product( $plain ) ), "$sheet: inside the product, a word that sets nothing breaks." );
		}
		$wide = $css( '.a { display: block; } @media screen and (max-width: 782px) { .a { display: flex; } }' );
		$this->assertSame( array( 'flex', 'block' ), array_map( static fn ( Stylesheet $s ): ?string => $s->value( $path, 'display' ), array_values( self::sides( $wide ) ) ), 'sides() reads the condition holding, then not.' );
	}

	/**
	 * The same stylesheets as sheets(), on both sides of 782px, made for one test and not kept: the
	 * stand-in keeps what it has read on each stylesheet, so the tests of reflow and long words, which
	 * read the most, read stylesheets that are freed when they end.
	 *
	 * @return array<string, Stylesheet>
	 */
	private static function fresh_sheets(): array {
		$dist = (string) file_get_contents( self::root() . '/dist/mood-ring.css' );
		$base = array( 'alone' => new Stylesheet( $dist ) );
		foreach ( self::WP_ADMIN as $version ) {
			$core = '';
			foreach ( array( "wp-admin/$version.css", "wp-admin-notice/$version.css" ) as $file ) {
				$core .= (string) file_get_contents( __DIR__ . '/Css/' . $file ) . "\n";
			}
			$base[ "beside wp-admin $version" ] = new Stylesheet( $core . $dist );
		}
		$out = array();
		foreach ( $base as $name => $css ) {
			$out[ "$name, at 782px and below" ] = $css;
			$out[ "$name, above 782px" ]        = $css->without_conditions();
		}
		return $out;
	}

	/**
	 * The page drawn for the tests of reflow: the whole page with no scheme. Its layout does not
	 * change with a scheme, which sets colors alone.
	 */
	private static function plain_page(): Form {
		return self::page( null );
	}

	/**
	 * The elements a flex or grid container lays out as its items: its child elements that are
	 * not taken out of the flow (display none, or position absolute or fixed).
	 *
	 * @param Stylesheet $css     The stylesheet.
	 * @param DOMElement $element The container.
	 * @return list<DOMElement>
	 */
	private static function items_of( Stylesheet $css, DOMElement $element ): array {
		$out = array();
		foreach ( $element->childNodes as $child ) {
			if ( ! $child instanceof DOMElement ) {
				continue;
			}
			$path = self::path_to( $child );
			if ( 'none' === $css->value( $path, 'display' ) || in_array( $css->value( $path, 'position' ), array( 'absolute', 'fixed' ), true ) ) {
				continue;
			}
			$out[] = $child;
		}
		return $out;
	}

	/**
	 * Whether an element lays its items out along one line that does not wrap: a flex row that
	 * does not wrap, or a grid that flows by column or has more than one column.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the element.
	 * @phpstan-param list<Node> $path
	 */
	private static function in_one_line( Stylesheet $css, array $path ): bool {
		$display = (string) $css->value( $path, 'display' );
		if ( in_array( $display, array( 'flex', 'inline-flex' ), true ) ) {
			$last   = self::last_of( $css, $path, array( 'flex-flow', 'flex-direction' ) );
			$wrap   = self::last_of( $css, $path, array( 'flex-flow', 'flex-wrap' ) );
			$column = 1 === preg_match( '/\bcolumn/', $last ?? '' );
			$wraps  = 1 === preg_match( '/(?<!no)wrap/', $wrap ?? '' );
			return ! $column && ! $wraps;
		}
		if ( in_array( $display, array( 'grid', 'inline-grid' ), true ) ) {
			if ( 1 === preg_match( '/\bcolumn\b/', (string) self::last_of( $css, $path, array( 'grid', 'grid-auto-flow' ) ) ) ) {
				return true;
			}
			$columns = trim( (string) self::last_of( $css, $path, array( 'grid', 'grid-template', 'grid-template-columns' ) ) );
			return '' !== $columns && 'none' !== $columns;
		}
		return false;
	}

	/**
	 * The value of whichever of some properties is declared last in the cascade on the last node
	 * of a path: a shorthand and its longhands, which the stand-in keeps apart.
	 *
	 * @param Stylesheet $css   The stylesheet.
	 * @param array      $path  The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param array      $names The properties.
	 * @phpstan-param list<string> $names
	 */
	private static function last_of( Stylesheet $css, array $path, array $names ): ?string {
		$found = self::last_name_of( $css, $path, $names );
		return null === $found ? null : $css->value( $path, $found );
	}

	/**
	 * Whichever of some properties is declared last in the cascade on the last node of a path, or
	 * null when none is.
	 *
	 * @param Stylesheet $css   The stylesheet.
	 * @param array      $path  The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param array      $names The properties.
	 * @phpstan-param list<string> $names
	 */
	private static function last_name_of( Stylesheet $css, array $path, array $names ): ?string {
		$found = null;
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name ] ) {
				if ( in_array( strtolower( $name ), $names, true ) ) {
					$found = strtolower( $name );
				}
			}
		}
		return $found;
	}

	/**
	 * Whether a size allows a box no wider than 320 pixels, the narrowest screen the spec names:
	 * none set, auto, none, 0, a percentage of at most 100, or a length of at most 320px.
	 *
	 * @param string|null $value The size, resolved.
	 */
	private static function fits_320( ?string $value ): bool {
		if ( in_array( $value, array( null, 'auto', 'none', '0', 'initial', 'unset', 'min-content', 'fit-content' ), true ) ) {
			return true;
		}
		if ( preg_match( '/^(\d*\.?\d+)%$/', trim( (string) $value ), $m ) ) {
			return (float) $m[1] <= 100.0;
		}
		$px = self::length( $value );
		return null !== $px && $px <= 320.0;
	}

	/**
	 * Every part of a page reflows into a 320px screen, on both sides of 782px, alone and beside
	 * wp-admin's rules. Read over every element of the page as what is allowed, so that a part no
	 * test names fails too: a flex row that does not wrap, or a grid with columns, holds at most
	 * one item besides icons hidden from assistive technology, so the tabs, and the header's logo,
	 * title and version, wrap onto lines of their own; no width or least width asks for more than
	 * 320px or 100%; and an image, the logo, is no wider than its box (max-width at most 100%)
	 * and asks for no least width (spec, Accessibility: reflow at 320 pixels. The first review of
	 * #30, finding 1, and the second review, finding 1).
	 */
	public function test_every_page_part_reflows_at_320px_the_tabs_and_header_wrap_and_the_logo_fits_its_box(): void {
		$form    = self::plain_page();
		$checked = array();
		foreach ( self::fresh_sheets() as $sheet => $css ) {
			$root = self::with_class( $form, 'moodring' );
			$this->assertCount( 1, $root );
			foreach ( array_merge( $root, $form->all( './/*', $root[0] ) ) as $element ) {
				if ( in_array( $element->tagName, array( 'path' ), true ) ) {
					continue;
				}
				$path = self::path_to( $element );
				$what = "{$element->tagName}." . implode( '.', self::classes( $element ) ) . ", $sheet";
				foreach ( array( 'width', 'min-width' ) as $size ) {
					$value = self::edge( $css, $path, $size );
					if ( 'svg' === $element->tagName && null === $value ) {
						$value = $element->getAttribute( 'width' ) . 'px';
					}
					$this->assertTrue( self::fits_320( $value ), "$what: $size " . (string) json_encode( $value ) . ' fits a 320px screen.' );
				}
				if ( self::in_one_line( $css, $path ) ) {
					$wide = array_filter( self::items_of( $css, $element ), static fn ( DOMElement $item ): bool => ! ( 'svg' === $item->tagName && 'true' === $item->getAttribute( 'aria-hidden' ) ) );
					$this->assertLessThanOrEqual( 1, count( $wide ), "$what lays out " . count( $wide ) . ' items in one line that does not wrap.' );
				}
				if ( 'img' === $element->tagName ) {
					$most = self::edge( $css, $path, 'max-width' );
					$this->assertMatchesRegularExpression( '/^(?:100|[1-9]?\d(?:\.\d+)?)%$/', (string) $most, "$what: the logo is no wider than its box." );
					$this->assertContains( self::edge( $css, $path, 'min-width' ), array( null, 'auto', '0', '0px' ), "$what: the logo asks for no least width." );
					$checked['img'] = true;
				}
				$checked[ $element->tagName ] = true;
			}
		}
		foreach ( array( 'header', 'nav', 'ul', 'li', 'a', 'img', 'h1', 'section', 'table' ) as $tag ) {
			$this->assertArrayHasKey( $tag, $checked, "The page has a $tag, and it was read." );
		}
	}

	/**
	 * The parts settled after the second review break a word longer than their whole line, and no
	 * shorter word: a header's title, a section's title and description, and a badge's words. An
	 * element of a flex or grid row around them, up to the page, may be narrower than its longest
	 * word; and a badge is no wider than what holds it, or breaks its words anywhere. A tab keeps
	 * its words whole. On both sides of 782px, alone and beside wp-admin's rules, in every scheme
	 * and with none. Inside a product that breaks words, a tab keeps its words whole and the titles
	 * still break, on both sides of 782px, read on a page with no scheme (issue 5, "Settled after
	 * the second review", 1, and "Settled after the third review", 1. The second review of #30,
	 * finding 3, and the third, finding 1).
	 */
	public function test_titles_descriptions_and_badges_break_long_words_and_a_tab_keeps_its_words_whole(): void {
		$checked = 0;
		foreach ( self::fresh_sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$parts            = array(
					'the header title'      => $form->all( '//header//h1' ),
					'a section title'       => $form->all( '//section//h2' ),
					'a section description' => $form->all( '//section/*[1]/p[normalize-space(.)="What was found."] | //section//p[normalize-space(.)="A section with no title."]' ),
				);
				$parts['a badge'] = array_values( array_filter( self::with_class( $form, 'moodring-badge' ), static fn ( DOMElement $b ): bool => array() === $form->all( 'ancestor::table', $b ) ) );
				$this->assertCount( 1, $parts['the header title'] );
				$this->assertCount( 1, $parts['a section title'] );
				$this->assertCount( 2, $parts['a section description'] );
				$this->assertCount( 4, $parts['a badge'] );
				$root = self::with_class( $form, 'moodring-page' )[0] ?? null;
				$this->assertInstanceOf( DOMElement::class, $root );
				foreach ( $parts as $name => $elements ) {
					foreach ( $elements as $part ) {
						$held = self::holding_words( $form, $part );
						$this->assertNotSame( array(), $held, "$name has words." );
						foreach ( $held as $element ) {
							$path = self::path_to( $element, $wrapper );
							$what = "$name, \"" . Form::text( $element ) . "\", in $where, $sheet";
							$this->assertNull( self::why_long_words_do_not_break( $css, $path ), "$what: a word longer than its line breaks, and no shorter one." );
							$this->assertNull( self::why_a_row_keeps_it_wide( $css, $element, $root, $wrapper ), "$what: every row around it lets it be narrower than its longest word." );
							++$checked;
						}
						if ( 'a badge' === $name ) {
							$path    = self::path_to( $part, $wrapper );
							$most    = (string) self::edge( $css, $path, 'max-width' );
							$bounded = 1 === preg_match( '/^(?:100|[1-9]?\d(?:\.\d+)?)%$/', $most );
							$any     = array_filter( $held, static fn ( DOMElement $e ): bool => 'anywhere' !== $css->inherited_value( self::path_to( $e, $wrapper ), 'overflow-wrap' ) );
							$this->assertTrue( $bounded || array() === $any, "A badge in $where, $sheet is no wider than what holds it (max-width " . (string) json_encode( $most ) . '), or breaks its words anywhere.' );
						}
					}
				}
				foreach ( $form->all( '//nav' ) as $nav ) {
					foreach ( self::holding_words( $form, $nav ) as $element ) {
						$this->assertNull( self::why_words_are_not_whole( $css, self::path_to( $element, $wrapper ) ), 'The tab "' . Form::text( $element ) . "\" in $where, $sheet: its words stay whole." );
						++$checked;
					}
				}
			}
		}
		foreach ( self::inside_a_breaking_product() as $sheet => $css ) {
			$form = self::plain_page();
			$tabs = self::holding_words( $form, $form->all( '//nav' )[0] );
			$this->assertCount( 3, $tabs );
			foreach ( $tabs as $element ) {
				$this->assertNull( self::why_words_are_not_whole( $css, self::in_product( self::path_to( $element ) ) ), 'The tab "' . Form::text( $element ) . "\", $sheet: its words stay whole." );
			}
			foreach ( array_merge( $form->all( '//header//h1' ), $form->all( '//section//h2' ) ) as $part ) {
				foreach ( self::holding_words( $form, $part ) as $element ) {
					$this->assertNull( self::why_long_words_do_not_break( $css, self::in_product( self::path_to( $element ) ) ), '"' . Form::text( $element ) . "\", $sheet: a long word breaks, and no shorter one." );
				}
			}
		}
		$this->assertGreaterThan( 50, $checked );
	}

	/**
	 * Why a flex or grid row around an element, up to the page, keeps it as wide as its longest
	 * word, or null when none does. An item of such a row is no narrower than its longest word
	 * unless its least width is 0 or its words break anywhere, and an item of a flex row that may
	 * not shrink keeps the width of all its words.
	 *
	 * @param Stylesheet  $css     The stylesheet.
	 * @param DOMElement  $element The element that holds the words.
	 * @param DOMElement  $root    The page, where the reading ends.
	 * @param string|null $wrapper The wrapper's scheme.
	 */
	private static function why_a_row_keeps_it_wide( Stylesheet $css, DOMElement $element, DOMElement $root, ?string $wrapper ): ?string {
		$parent = $element;
		while ( ! $parent->isSameNode( $root ) ) {
			$at     = $parent;
			$parent = $at->parentNode;
			if ( ! $parent instanceof DOMElement ) {
				return 'it is not in the page';
			}
			$parent_path = self::path_to( $parent, $wrapper );
			$layout      = (string) $css->value( $parent_path, 'display' );
			if ( ! preg_match( '/flex|grid/', $layout ) || 1 === preg_match( '/\bcolumn/', (string) self::last_of( $css, $parent_path, array( 'flex-flow', 'flex-direction' ) ) ) ) {
				continue;
			}
			$path = self::path_to( $at, $wrapper );
			$what = "{$at->tagName}." . implode( '.', self::classes( $at ) ) . " is an item of a $layout";
			if ( ! in_array( self::edge( $css, $path, 'min-width' ), array( '0', '0px' ), true ) && 'anywhere' !== $css->inherited_value( $path, 'overflow-wrap' ) ) {
				return "$what and no narrower than its longest word";
			}
			if ( str_contains( $layout, 'flex' ) && self::shrink( $css, $path ) <= 0.0 ) {
				return "$what and may not shrink";
			}
		}
		return null;
	}

	/**
	 * How far the last node of a path shrinks in a flex row: 1 when neither flex nor flex-shrink
	 * is declared. In flex, the second number is the shrink, 1 when it is left out, and none is 0.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the item.
	 * @phpstan-param list<Node> $path
	 */
	private static function shrink( Stylesheet $css, array $path ): float {
		$name = self::last_name_of( $css, $path, array( 'flex', 'flex-shrink' ) );
		if ( null === $name ) {
			return 1.0;
		}
		$words   = self::split( strtolower( (string) $css->value( $path, $name ) ) );
		$numbers = array_values( array_filter( $words, 'is_numeric' ) );
		if ( 'flex-shrink' === $name ) {
			return (float) ( $numbers[0] ?? 1.0 );
		}
		return array( 'none' ) === $words ? 0.0 : (float) ( $numbers[1] ?? 1.0 );
	}

	/**
	 * A header's version breaks a word longer than its whole line, as its title does, and no
	 * shorter word: a version such as 1.4.0-dev+ and a commit's hash is one long word. An item of
	 * a row around it, up to the page, may be narrower than its longest word. The version is the
	 * innermost element that holds the number. On both sides of 782px, alone and beside wp-admin's
	 * rules, in every scheme and with none, and inside a product that breaks words (issue 5,
	 * "Settled after the third review", 3. The third review of #30, finding 5).
	 */
	public function test_a_headers_version_breaks_a_word_longer_than_its_line_and_no_shorter_one(): void {
		$version = static function ( Form $form ): DOMElement {
			$found = $form->all( '//header//*[contains(normalize-space(.), "1.4.0")][not(*[contains(normalize-space(.), "1.4.0")])]' );
			self::assertCount( 1, $found, 'The header says its version once.' );
			self::assertSame( 'Version 1.4.0', Form::text( $found[0] ) );
			return $found[0];
		};
		$checked = 0;
		foreach ( self::fresh_sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$element = $version( $form );
				$root    = self::with_class( $form, 'moodring-page' )[0] ?? null;
				$this->assertInstanceOf( DOMElement::class, $root );
				$what = "The version in $where, $sheet";
				$this->assertNull( self::why_long_words_do_not_break( $css, self::path_to( $element, $wrapper ) ), "$what: a word longer than its line breaks, and no shorter one." );
				$this->assertNull( self::why_a_row_keeps_it_wide( $css, $element, $root, $wrapper ), "$what: every row around it lets it be narrower than its longest word." );
				++$checked;
			}
		}
		$this->assertSame( 6 * count( self::contexts() ), $checked, 'Three stylesheets on both sides of 782px, in every context.' );
		foreach ( self::inside_a_breaking_product() as $sheet => $css ) {
			$path = self::in_product( self::path_to( $version( self::plain_page() ) ) );
			$this->assertNull( self::why_long_words_do_not_break( $css, $path ), "The version $sheet: a long word breaks, and no shorter one." );
		}
	}

	/**
	 * At 782px and below, each check after the first in a stacked status table has a line above
	 * it, a border in one of the grays, and the first has none. No other line is drawn inside the
	 * table: no cell has a line above or below it, and no row a line below it, so the lines fall
	 * between checks alone. In every scheme and with none, alone and beside wp-admin's rules
	 * (issue 5, "Settled after the second review", 4. The second review of #30, finding 6).
	 */
	public function test_at_782px_and_below_each_check_after_the_first_has_a_line_above_it_and_no_other_line(): void {
		$grays   = array_values( self::grays() );
		$checked = 0;
		foreach ( self::fresh_sheets() as $sheet => $css ) {
			if ( ! str_contains( $sheet, 'at 782px and below' ) ) {
				continue;
			}
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				$table = $this->table_of( $form );
				foreach ( $table['rows'] as $index => $row ) {
					$path  = self::path_to( $row, $wrapper );
					$what  = "Row $index in $where, $sheet";
					$above = self::border_px( $css, $path, 'top' );
					if ( 0 === $index ) {
						$this->assertSame( 0.0, $above, "$what: the first check has no line above it." );
					} else {
						$this->assertGreaterThan( 0.0, $above, "$what: a line above the check." );
						$color = (string) self::edge( $css, $path, 'border-top-color' );
						$this->assertContains( strtolower( $color ), $grays, "$what: the line is one of the grays, not " . (string) json_encode( $color ) . '.' );
					}
					$this->assertSame( 0.0, self::border_px( $css, $path, 'bottom' ), "$what: no line below the check." );
					foreach ( $table['cells'][ $index ] as $cell ) {
						foreach ( array( 'top', 'bottom' ) as $side ) {
							$this->assertSame( 0.0, self::border_px( $css, self::path_to( $cell, $wrapper ), $side ), "$what, {$cell->tagName} \"" . Form::text( $cell ) . "\": no line $side within the check." );
						}
					}
					++$checked;
				}
			}
		}
		$this->assertGreaterThan( 50, $checked );
	}

	/**
	 * The readers the tests above add can fail: a flex row that does not wrap is one line, a
	 * wrapping one is not, a grid with columns is; and a size past 320px or 100% does not fit.
	 */
	public function test_the_readers_of_reflow_can_fail(): void {
		$path = array( Stylesheet::node( 'div', array( 'p' ) ), Stylesheet::node( 'ul', array( 'a' ) ) );
		$css  = static fn ( string $text ): Stylesheet => new Stylesheet( $text );
		$this->assertTrue( self::in_one_line( $css( '.a { display: flex; }' ), $path ) );
		$this->assertTrue( self::in_one_line( $css( '.a { display: flex; flex-wrap: nowrap; }' ), $path ) );
		$this->assertTrue( self::in_one_line( $css( '.a { display: flex; flex-wrap: wrap; flex-flow: row; }' ), $path ), 'The shorthand, last, sets wrap back to nowrap.' );
		$this->assertFalse( self::in_one_line( $css( '.a { display: flex; flex-wrap: wrap; }' ), $path ) );
		$this->assertFalse( self::in_one_line( $css( '.a { display: flex; flex-flow: row wrap; }' ), $path ) );
		$this->assertFalse( self::in_one_line( $css( '.a { display: flex; flex-direction: column; }' ), $path ) );
		$this->assertTrue( self::in_one_line( $css( '.a { display: grid; grid-template-columns: 1fr 1fr; }' ), $path ) );
		$this->assertTrue( self::in_one_line( $css( '.a { display: grid; grid-auto-flow: column; }' ), $path ) );
		$this->assertFalse( self::in_one_line( $css( '.a { display: grid; }' ), $path ) );
		$this->assertFalse( self::in_one_line( $css( '.a { display: block; }' ), $path ) );
		foreach ( array(
			'color: red'                  => 1.0,
			'flex: none'                  => 0.0,
			'flex: 0 0 auto'              => 0.0,
			'flex: 0'                     => 1.0,
			'flex: auto'                  => 1.0,
			'flex-shrink: 0'              => 0.0,
			'flex-shrink: 0; flex: 1'     => 1.0,
			'flex: 0; flex-shrink: 0'     => 0.0,
			'flex: 1 1 0; flex-shrink: 0' => 0.0,
		) as $declared => $shrink ) {
			$this->assertSame( $shrink, self::shrink( $css( ".a { $declared; }" ), $path ), $declared );
		}
		$this->assertTrue( self::fits_320( '320px' ) );
		$this->assertFalse( self::fits_320( '321px' ) );
		$this->assertTrue( self::fits_320( '100%' ) );
		$this->assertFalse( self::fits_320( '101%' ) );
		$this->assertFalse( self::fits_320( 'max-content' ) );
		$this->assertFalse( self::fits_320( '30em' ), 'A length not in pixels is not read, so it cannot pass.' );
	}

	/**
	 * A notice's hidden status word stays on one line: it is one word in a box one pixel wide, so it
	 * is whole only while it does not take the message's way of breaking long words. Broken, it ran
	 * one letter to a line and added height to the page. Each notice, dismissible and not, on both
	 * sides of 782px, in every scheme and with none, alone, beside wp-admin's rules, and inside a
	 * product that breaks words (issue 27, "To test", 10. The fourth review of #30, finding 1).
	 */
	public function test_a_notices_hidden_status_word_stays_on_one_line(): void {
		$words   = static function ( Form $form ): array {
			$out = array();
			foreach ( self::with_class( $form, 'moodring-notice' ) as $notice ) {
				foreach ( $form->all( './/*', $notice ) as $element ) {
					if ( 1 === $element->childNodes->length && preg_match( '/^(?:Success|Information|Warning|Error):$/', Form::text( $element ) ) ) {
						$out[] = $element;
					}
				}
			}
			self::assertCount( 8, $out, 'Each notice has its status word, one word with no space in it, in an element of its own.' );
			return $out;
		};
		$checked = 0;
		foreach ( self::fresh_sheets() as $sheet => $css ) {
			foreach ( self::each_context() as [ $where, $form, $wrapper ] ) {
				foreach ( $words( $form ) as $word ) {
					$this->assertNull( self::why_words_are_not_whole( $css, self::path_to( $word, $wrapper ) ), '"' . Form::text( $word ) . "\" in $where, $sheet: one line." );
					++$checked;
				}
			}
		}
		$this->assertSame( 8 * 6 * count( self::contexts() ), $checked, 'Eight notices, in three stylesheets on both sides of 782px, in every context.' );
		foreach ( self::inside_a_breaking_product() as $sheet => $css ) {
			foreach ( $words( self::plain_page() ) as $word ) {
				$this->assertNull( self::why_words_are_not_whole( $css, self::in_product( self::path_to( $word ) ) ), '"' . Form::text( $word ) . "\", $sheet: one line." );
			}
		}
	}
}
