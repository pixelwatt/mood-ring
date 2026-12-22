<?php
/**
 * Tests that hold the list table's skin, the row actions and the wizard's steps to brief MR-06
 * (issue 6), and to what was settled on it: "Answers", "Answers after the build", "Answers to the
 * two questions", "Found in the preview", "Answer: button-link and button-link-delete in a cell", and
 * "Settled after the review of #49".
 *
 * They read dist/mood-ring.css, which is what a product ships, through the CSS stand-in, over the
 * markup WordPress's own list table prints at the oldest supported version and at the newest
 * (Css\ListTableScreen), alone and beside wp-admin's own rules, and on both sides of 782px. What
 * only a browser can show waits for MR-08, and the pull request names it.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names.

use DOMElement;
use MoodRing\Tests\Unit\Css\ListTableScreen as Screen;
use MoodRing\Tests\Unit\Css\Stylesheet;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\Page;
use PHPUnit\Framework\TestCase;

/**
 * Brief MR-06: the skin, the row actions and the steps, as styled.
 *
 * @phpstan-import-type Node from Stylesheet
 */
final class ListTableStylesTest extends TestCase {

	/**
	 * The shorthands the stand-in splits, and the longhands a test reads in their place.
	 */
	private const LONGHANDS = array(
		'outline'    => array( 'outline-color', 'outline-style', 'outline-width' ),
		'border'     => array( 'border-color', 'border-style', 'border-width' ),
		'background' => array( 'background-color', 'background-image' ),
	);

	/**
	 * Lets go of the stylesheets a test read, with all each has kept.
	 */
	protected function tearDown(): void {
		Screen::forget_sheets();
	}

	/**
	 * Lets go of the tables.
	 */
	public static function tearDownAfterClass(): void {
		Screen::forget_tables();
	}

	// What the tests read with.

	/**
	 * Each version of WordPress on each side of 782px.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function screens(): array {
		$out = array();
		foreach ( Screen::VERSIONS as $version ) {
			foreach ( array( Screen::SMALL, Screen::WIDE ) as $side ) {
				$out[ "WordPress $version, $side" ] = array( $version, $side );
			}
		}
		return $out;
	}

	/**
	 * Reads one of the token files.
	 *
	 * @param string $name The file's name, without its extension.
	 * @return array<string, mixed>
	 */
	private static function tokens( string $name ): array {
		return (array) json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . "/tokens/$name.json" ), true );
	}

	/**
	 * A gray, by its step.
	 *
	 * @param string $step The step.
	 */
	private static function gray( string $step ): string {
		return strtolower( (string) self::tokens( 'palette' )['neutral']['gray'][ $step ] );
	}

	/**
	 * The error red.
	 */
	private static function red(): string {
		return strtolower( (string) self::tokens( 'palette' )['status']['error'] );
	}

	/**
	 * Every scheme's name, and null for none.
	 *
	 * @return list<string|null>
	 */
	private static function schemes(): array {
		return array_merge( array( null ), array_map( 'strval', array_keys( self::tokens( 'schemes' )['schemes'] ) ) );
	}

	/**
	 * A step of the lead in a scheme. With no scheme, 600 is gray-70 and 700 is gray-80 (decision 21,
	 * and issue 8's list of the neutral steps).
	 *
	 * @param string|null $scheme The scheme.
	 * @param string      $step   600 or 700.
	 */
	private static function lead( ?string $scheme, string $step ): string {
		if ( null === $scheme ) {
			return self::gray( '600' === $step ? '70' : '80' );
		}
		$family = self::tokens( 'schemes' )['schemes'][ $scheme ]['lead'];
		return strtolower( (string) self::tokens( 'palette' )['families'][ $family ]['steps'][ $step ] );
	}

	/**
	 * A color as red, green, blue and alpha.
	 *
	 * @param string $value A value, with var() resolved.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private static function rgba( string $value ): array {
		$value = strtolower( trim( $value ) );
		if ( 'transparent' === $value || 'none' === $value ) {
			return array( 0.0, 0.0, 0.0, 0.0 );
		}
		if ( 1 === preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value, $m ) ) {
			$hex = 3 === strlen( $m[1] ) ? $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2] : $m[1];
			return array( (float) hexdec( substr( $hex, 0, 2 ) ), (float) hexdec( substr( $hex, 2, 2 ) ), (float) hexdec( substr( $hex, 4, 2 ) ), 1.0 );
		}
		if ( 1 === preg_match( '/^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+)\s*)?\)$/', $value, $m ) ) {
			return array( (float) $m[1], (float) $m[2], (float) $m[3], (float) ( $m[4] ?? 1 ) );
		}
		self::fail( "A color the test cannot read: $value" );
	}

	/**
	 * A color laid over an opaque one.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $top    The color on top.
	 * @param array{0: float, 1: float, 2: float, 3: float} $bottom The color under it.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private static function over( array $top, array $bottom ): array {
		$mix = static fn ( int $i ): float => $top[ $i ] * $top[3] + $bottom[ $i ] * ( 1 - $top[3] );
		return array( $mix( 0 ), $mix( 1 ), $mix( 2 ), 1.0 );
	}

	/**
	 * The contrast ratio of two opaque colors, as WCAG 2.2 defines it.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $one   A color.
	 * @param array{0: float, 1: float, 2: float, 3: float} $other Another.
	 */
	private static function contrast( array $one, array $other ): float {
		$light = static function ( array $color ): float {
			$sum = 0.0;
			foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
				$channel = $color[ $i ] / 255;
				$sum    += $weight * ( $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4 );
			}
			return $sum;
		};
		$a     = $light( $one );
		$b     = $light( $other );
		return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
	}

	/**
	 * What the last node of a path sits on: every background from the page, wp-admin's gray-2, up to
	 * and with its own, laid over one another.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes.
	 * @phpstan-param list<Node> $path
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private static function behind( Stylesheet $css, array $path ): array {
		$seen = self::rgba( self::gray( '2' ) );
		for ( $depth = 1, $n = count( $path ); $depth <= $n; $depth++ ) {
			$at    = array_slice( $path, 0, $depth );
			$value = $css->value( $at, 'background-color' );
			if ( null !== $value ) {
				$seen = self::over( self::rgba( $value ), $seen );
			}
			self::assertContains( $css->value( $at, 'background-image' ), array( null, 'none' ), 'A background the test can read.' );
		}
		return $seen;
	}

	/**
	 * The value of whichever of some properties is declared last in the cascade: a shorthand and its
	 * longhands, or a physical property and its logical twin. The stand-in keeps each name apart.
	 *
	 * @param Stylesheet $css      The stylesheet.
	 * @param array      $path     The nodes.
	 * @phpstan-param list<Node> $path
	 * @param string     ...$names The properties.
	 */
	private static function last( Stylesheet $css, array $path, string ...$names ): ?string {
		$found = null;
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name ] ) {
				if ( in_array( $name, $names, true ) ) {
					$found = $name;
				}
			}
		}
		return null === $found ? null : $css->value( $path, $found );
	}

	/**
	 * The four sides of a box property, such as padding, in a left-to-right page: whichever of the
	 * shorthand, the logical and the physical names is declared last decides each.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes.
	 * @phpstan-param list<Node> $path
	 * @param string     $box  padding or margin.
	 * @return array{top: string, right: string, bottom: string, left: string}
	 */
	private static function sides_of( Stylesheet $css, array $path, string $box ): array {
		$out   = array(
			'top'    => '0',
			'right'  => '0',
			'bottom' => '0',
			'left'   => '0',
		);
		$names = array(
			''              => array( 'top', 'right', 'bottom', 'left' ),
			'-block'        => array( 'top', 'bottom' ),
			'-inline'       => array( 'left', 'right' ),
			'-block-start'  => array( 'top' ),
			'-block-end'    => array( 'bottom' ),
			'-inline-start' => array( 'left' ),
			'-inline-end'   => array( 'right' ),
			'-top'          => array( 'top' ),
			'-right'        => array( 'right' ),
			'-bottom'       => array( 'bottom' ),
			'-left'         => array( 'left' ),
		);
		$props = $css->custom_properties( $path );
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( ! str_starts_with( $name, $box ) || ! isset( $names[ substr( $name, strlen( $box ) ) ] ) ) {
					continue;
				}
				$value = (string) preg_replace_callback( '/var\(\s*(--[a-z0-9-]+)\s*\)/', static fn ( array $m ): string => $props[ $m[1] ] ?? 'unset', $value );
				$words = preg_split( '/\s+(?![^(]*\))/', trim( $value ) );
				$words = false === $words ? array() : $words;
				$on    = $names[ substr( $name, strlen( $box ) ) ];
				$four  = 4 === count( $on );
				foreach ( $on as $i => $side ) {
					$out[ $side ] = $four ? ( $words[ $i ] ?? $words[ $i - 2 ] ?? $words[0] ) : ( $words[ $i ] ?? $words[0] );
				}
			}
		}
		return array_map( static fn ( string $v ): string => 1 === preg_match( '/^0(?:px|em|rem|%)?$/', $v ) ? '0' : $v, $out );
	}

	/**
	 * Whether the words on the last node of a path are underlined: as the rules say, or, where none
	 * does, as a browser draws a link and nothing else.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes.
	 * @phpstan-param list<Node> $path
	 */
	private static function underlined( Stylesheet $css, array $path ): bool {
		$value = self::last( $css, $path, 'text-decoration', 'text-decoration-line' );
		if ( null === $value ) {
			return 'a' === $path[ count( $path ) - 1 ]['tag'];
		}
		self::assertMatchesRegularExpression( '/^(?:none|underline)$/', $value, 'A line the test can read.' );
		return 'underline' === $value;
	}

	/**
	 * Whether the last node of a path draws a border: its style and its width.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes.
	 * @phpstan-param list<Node> $path
	 */
	private static function has_border( Stylesheet $css, array $path ): bool {
		return ! in_array( $css->value( $path, 'border-style' ), array( null, 'none', 'hidden' ), true )
			&& ! in_array( $css->value( $path, 'border-width' ), array( '0', '0px' ), true );
	}

	/**
	 * A length in pixels, or null for anything else.
	 *
	 * @param string|null $value The value.
	 */
	private static function px( ?string $value ): ?float {
		return null !== $value && 1 === preg_match( '/^(\d*\.?\d+)px$/', $value, $m ) ? (float) $m[1] : null;
	}

	/**
	 * Every link and button with WordPress's button classes in the first row of the table, each with
	 * its classes as WordPress writes them and what it is drawn as.
	 *
	 * @param string $version The version.
	 * @return list<array{0: DOMElement, 1: string, 2: string}>
	 */
	private static function buttons( string $version ): array {
		$out = array();
		foreach ( Screen::table( $version )->all( '//tbody/tr[1]/td[contains(@class, "column-actions")]/*' ) as $element ) {
			$classes = $element->getAttribute( 'class' );
			$out[]   = array( $element, $classes, Screen::BUTTONS[ $classes ] ?? '' );
		}
		self::assertCount( 2 * count( Screen::BUTTONS ), $out );
		return $out;
	}

	/**
	 * The stylesheet alone, and beside a version of wp-admin's rules.
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 * @return array<string, Stylesheet>
	 */
	private static function sheets( string $version, string $side ): array {
		return array(
			'alone'                      => Screen::sheet( 'alone', $side ),
			"beside wp-admin $version's" => Screen::sheet( $version, $side ),
		);
	}

	// Where the skin applies.

	/**
	 * The skin applies only inside its wrapper, inside the scope. No rule in dist/ matches any
	 * element of a list table WordPress prints, or a mark on one, with every state on: not on a core
	 * screen, not in the scope with no wrapper, not in a wrapper outside the scope, and not beside
	 * the wrapper. In the scope, the ring the scope gives every focused element is the one thing that
	 * reaches it, as MR-02 has it (brief, first rule. Issue 6, "Answers", 1).
	 */
	public function test_the_skin_reaches_no_list_table_outside_its_wrapper(): void {
		$css     = Screen::sheet( 'alone', Screen::SMALL );
		$scope   = Screen::scope( 'capstan' );
		$wrapper = Stylesheet::node( 'div', array( 'moodring-list-table' ) );
		$beside  = Stylesheet::node( 'div', array(), array(), array(), array( $wrapper ) );
		$places  = array(
			'a core screen'                 => array_slice( $scope, 0, 2 ),
			'a wrapper outside the scope'   => array_merge( array_slice( $scope, 0, 2 ), array( $wrapper ) ),
			'the scope with no wrapper'     => $scope,
			'beside the wrapper'            => array_merge( $scope, array( $beside ) ),
			'in a wrapper around the scope' => array_merge( array_slice( $scope, 0, 2 ), array( $wrapper, $scope[2] ) ),
		);
		$seen    = 0;
		$inside  = 0;
		foreach ( Screen::VERSIONS as $version ) {
			foreach ( Screen::markup( $version ) as $name => $html ) {
				$form = new Form( $html, 'moodring' );
				foreach ( $form->elements() as $element ) {
					// A helper's part keeps its own look wherever it is, and is not WordPress's.
					if ( array() !== $form->all( 'ancestor-or-self::*[contains(@class, "moodring-")]', $element ) ) {
						continue;
					}
					foreach ( $places as $place => $under ) {
						$path = Screen::with_every_state( Screen::path( $element, $under ) );
						foreach ( array( $path, array_merge( $path, array( Stylesheet::node( '::before' ) ) ), array_merge( $path, array( Stylesheet::node( '::after' ) ) ) ) as $at ) {
							foreach ( $css->matching_rules( $at ) as $rule ) {
								$this->assertSame( array( '.moodring :focus-visible' ), array_values( array_filter( $rule['selectors'], static fn ( string $s ): bool => Stylesheet::matches( $s, $at ) ) ), "$version, $name, $place: {$element->tagName}.{$element->getAttribute( 'class' )} is untouched." );
								$this->assertContains( $place, array( 'the scope with no wrapper', 'beside the wrapper', 'in a wrapper around the scope' ), 'Outside the scope there is not even a ring.' );
							}
							++$seen;
						}
					}
					$inside += count( $css->matching_rules( Screen::with_every_state( Screen::path( $element, array_merge( $scope, array( $wrapper ) ) ) ) ) );
				}
			}
		}
		$this->assertGreaterThan( 1000, $seen );
		$this->assertGreaterThan( 1000, $inside, 'Inside the wrapper the same elements are skinned, so the paths above can match.' );
	}

	/**
	 * Every rule that names something of WordPress's is the adapter's, and nothing in the adapter is
	 * past the limit measured for it: 0,5,2, and 0,6,1 for the arrows that swap, and those alone. The
	 * adapter holds no ID and no !important (issue 6, "Answers", 1, and "Answers after the build", 5).
	 */
	public function test_the_adapter_keeps_to_its_limits_and_only_the_arrows_pass_0_5_2(): void {
		$heavy = array();
		$count = 0;
		foreach ( Screen::sheet( 'alone', Screen::SMALL )->rules as $rule ) {
			foreach ( $rule['selectors'] as $selector ) {
				$named   = str_contains( $selector, '.moodring-list-table' ) && ! in_array( $selector, array( '.moodring .moodring-list-table' ), true );
				$refusal = Screen::adapter_refusal( $selector );
				$this->assertSame( $named, null === $refusal, "\"$selector\": $refusal" );
				if ( ! $named ) {
					continue;
				}
				++$count;
				$weight = Stylesheet::specificity( $selector );
				if ( $weight > array( 0, 5, 2 ) ) {
					$this->assertTrue( Screen::is_a_sorting_arrow( $selector ), "\"$selector\" is past 0,5,2 and is no arrow." );
					$this->assertLessThanOrEqual( array( 0, 6, 1 ), $weight, $selector );
					$heavy[] = $selector;
				}
				foreach ( $rule['declarations'] as [ $name, $value ] ) {
					$this->assertDoesNotMatchRegularExpression( '/!\s*important/i', $value, "$selector: $name" );
				}
			}
		}
		$this->assertCount( 8, array_unique( $heavy ), 'The eight rules that swap the arrows.' );
		$this->assertGreaterThan( 100, $count );
	}

	/**
	 * The skin never shows what WordPress hides, and never hides what it shows: every element of
	 * every table is drawn beside Mood Ring exactly where it is drawn without it. Hidden columns and
	 * bulk actions, a row's folded cells, the paging of one page and the words for screen readers stay
	 * hidden (pull request 49, "What stays WordPress's").
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_the_skin_shows_nothing_wordpress_hides_and_hides_nothing_it_shows( string $version, string $side ): void {
		$core   = Stylesheet::from_file( __DIR__ . "/Css/wp-admin-list-table/$version.css" );
		$core   = Screen::WIDE === $side ? $core->without_conditions() : $core;
		$both   = Screen::sheet( $version, $side );
		$scope  = Screen::scope( null );
		$hidden = 0;
		foreach ( Screen::tables( $version ) as $name => $form ) {
			foreach ( $form->elements() as $element ) {
				$classes = Screen::classes( $element );
				if ( array() !== preg_grep( '/^moodring-/', $classes ) || array() !== $form->all( 'ancestor::*[contains(@class, "moodring-row-actions") or contains(@class, "moodring-badge")]', $element ) ) {
					continue;
				}
				$path   = Screen::path( $element, $scope );
				$what   = "$name: {$element->tagName}." . implode( '.', $classes );
				$before = 'none' === $core->value( $path, 'display' );
				$this->assertSame( $before, 'none' === $both->value( $path, 'display' ), "$what is drawn as WordPress has it." );
				$hidden += $before ? 1 : 0;
				foreach ( array( 'visibility', 'position', 'clip', 'clip-path', 'opacity', 'content-visibility' ) as $property ) {
					$this->assertSame( $core->value( $path, $property ), $both->value( $path, $property ), "$what: $property is WordPress's." );
				}
			}
		}
		$this->assertGreaterThan( 5, $hidden, 'WordPress hides some, so there is something to show.' );
	}

	// The table.

	/**
	 * The table is a panel, as the spec has a panel: on the white surface, with a 1px gray-40 border
	 * and a 3px corner. Its rows sit on that surface with no stripes, in the head, the body and the
	 * foot, whichever row it is (spec, Components. Pull request 49, "The table").
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_the_table_is_a_panel_with_no_stripes( string $version, string $side ): void {
		$scope = Screen::scope( 'capstan' );
		foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
			foreach ( Screen::tables( $version ) as $name => $form ) {
				$table = Screen::path( $form->all( '//table' )[0], $scope );
				$this->assertSame( '1px', $css->value( $table, 'border-width' ), "$name, $sheet" );
				$this->assertSame( 'solid', $css->value( $table, 'border-style' ), "$name, $sheet" );
				$this->assertSame( self::gray( '40' ), $css->value( $table, 'border-color' ), "$name, $sheet" );
				$this->assertSame( '3px', self::last( $css, $table, 'border-radius' ), "$name, $sheet" );
				$cells = $form->all( '//tr | //tr/td | //tr/th' );
				$this->assertGreaterThan( 3, count( $cells ) );
				foreach ( $cells as $cell ) {
					$this->assertSame( self::rgba( '#ffffff' ), self::behind( $css, Screen::path( $cell, $scope ) ), "$name, $sheet: {$cell->tagName}.{$cell->getAttribute( 'class' )} is on the surface." );
				}
			}
		}
	}

	/**
	 * A line parts each body row from what is above it, the first included. Above 782px every cell
	 * draws it, and at 782px and below the cells that open a row do: the check column and the first
	 * column, or the message of an empty table (pull request 49, "The table").
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_line_parts_each_body_row_from_the_one_above( string $version, string $side ): void {
		$css   = Screen::sheet( 'alone', $side );
		$scope = Screen::scope( 'capstan' );
		foreach ( Screen::tables( $version ) as $name => $form ) {
			foreach ( $form->all( '//tbody/tr' ) as $row ) {
				$cells = $form->all( './td | ./th', $row );
				foreach ( Screen::SMALL === $side ? array_slice( $cells, 0, 2 ) : $cells as $cell ) {
					$path = Screen::path( $cell, $scope );
					$what = "$name, {$cell->tagName}.{$cell->getAttribute( 'class' )}";
					$this->assertSame( '1px solid var(--moodring-panel-border)', $this->line_above( $css, $path ), $what );
				}
			}
		}
	}

	/**
	 * The line above a cell, from the last rule that sets it and the last that sets its width.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes.
	 * @phpstan-param list<Node> $path
	 */
	private function line_above( Stylesheet $css, array $path ): string {
		$line  = '';
		$width = null;
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( 'border-block-start' === $name ) {
					$line  = $value;
					$width = null;
				} elseif ( 'border-block-start-width' === $name ) {
					$width = $value;
				}
			}
		}
		$line = str_replace( 'var(--moodring-border-width)', '1px', $line );
		return null === $width ? $line : (string) preg_replace( '/^\S+/', str_replace( 'var(--moodring-border-width)', '1px', $width ), $line );
	}

	/**
	 * The bars above and below the table have no fixed height, where wp-admin gives them one, so
	 * controls that wrap push the table down and do not cover it (spec, Accessibility: nothing has a
	 * fixed height).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_the_bars_have_no_fixed_height( string $version, string $side ): void {
		$bars = Screen::table( $version )->all( '//div[contains(@class, "tablenav ")]' );
		$this->assertCount( 2, $bars );
		foreach ( $bars as $bar ) {
			$this->assertContains( self::last( Screen::sheet( $version, $side ), Screen::path( $bar, Screen::scope( null ) ), 'block-size', 'height' ), array( null, 'auto' ) );
		}
	}

	/**
	 * A checkbox takes no shadow of wp-admin's while the label that covers its cell is hovered. The
	 * rule is wp-admin's own at 6.6 and 7.2.0 (list-tables.css), with [type] for :not(:disabled),
	 * which the stand-in does not read and which weighs the same.
	 */
	public function test_a_hovered_label_gives_its_checkbox_no_shadow(): void {
		$wp_admins = '.check-column .label-covers-full-cell:hover + input[type] { box-shadow: 0 0 0 1px #2271b1; }';
		$path      = array_merge(
			Screen::scope( null ),
			array(
				Stylesheet::node( 'div', array( 'moodring-list-table' ) ),
				Stylesheet::node( 'table', array( 'wp-list-table', 'widefat' ) ),
				Stylesheet::node( 'tbody' ),
				Stylesheet::node( 'tr' ),
				Stylesheet::node( 'th', array( 'check-column' ), array(), array( 'hover' ) ),
				Stylesheet::node( 'input', array(), array( 'type' => 'checkbox' ), array(), array( Stylesheet::node( 'label', array( 'label-covers-full-cell' ), array(), array( 'hover' ) ) ) ),
			)
		);
		$this->assertSame( '0 0 0 1px #2271b1', ( new Stylesheet( $wp_admins ) )->value( $path, 'box-shadow' ), 'The rule is read.' );
		$dist = (string) file_get_contents( dirname( __DIR__, 3 ) . '/dist/mood-ring.css' );
		$this->assertSame( 'none', ( new Stylesheet( $wp_admins . $dist ) )->value( $path, 'box-shadow' ) );
	}

	/**
	 * A number column is centred above 782px, and starts where the other columns start at 782px and
	 * below, in its header and in its cells, as WordPress has it (issue 6, "Answers after the build":
	 * "a number column on a small screen").
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_number_column_is_centred_above_782px_and_starts_with_the_others_below( string $version, string $side ): void {
		$css    = Screen::sheet( $version, $side );
		$scope  = Screen::scope( 'capstan' );
		$form   = Screen::table( $version );
		$number = $form->all( '//tr/*[contains(concat(" ", @class, " "), " num ")]' );
		$other  = $form->all( '//tr/*[contains(concat(" ", @class, " "), " column-date ") or contains(concat(" ", @class, " "), " column-status ")]' );
		$this->assertGreaterThan( 3, count( $number ) );
		$this->assertGreaterThan( 3, count( $other ) );
		$start = static fn ( ?string $align ): string => in_array( $align, array( null, 'start', 'left' ), true ) ? 'start' : (string) $align;
		foreach ( $number as $cell ) {
			$this->assertSame( Screen::WIDE === $side ? 'center' : 'start', $start( $css->inherited_value( Screen::path( $cell, $scope ), 'text-align' ) ), "{$cell->tagName}.{$cell->getAttribute( 'class' )}" );
		}
		foreach ( $other as $cell ) {
			$this->assertSame( 'start', $start( $css->inherited_value( Screen::path( $cell, $scope ), 'text-align' ) ), "{$cell->tagName}.{$cell->getAttribute( 'class' )}" );
		}
	}

	/**
	 * At 782px and below, every body row's check column is 48px wide, whether the row is expanded or
	 * not, however the version lays the row out: its width says so where a row is a table's, and its
	 * flex says so, with no leave to grow or shrink, where a row is a flex line. So an expanded row
	 * lines up with its neighbours (issue 6, "One more thing to fix before you push").
	 *
	 * @dataProvider versions
	 *
	 * @param string $version The version.
	 */
	public function test_every_check_column_is_48px_wide_on_a_small_screen_expanded_or_not( string $version ): void {
		$form  = Screen::table( $version );
		$cells = $form->all( '//tbody/tr/*[contains(@class, "check-column")]' );
		$rows  = array();
		foreach ( self::sheets( $version, Screen::SMALL ) as $sheet => $css ) {
			foreach ( $cells as $cell ) {
				$path = Screen::path( $cell, Screen::scope( null ) );
				$this->assertSame( '0 0 48px', self::last( $css, $path, 'flex' ), $sheet );
				$this->assertNull( self::last( $css, $path, 'flex-basis', 'flex-grow', 'flex-shrink' ), $sheet );
				$this->assertSame( '48px', self::last( $css, $path, 'width', 'inline-size' ), $sheet );
				$this->assertSame( 'border-box', $css->value( $path, 'box-sizing' ), "$sheet: its padding is inside the 48px." );
				$rows[ $cell->parentNode instanceof DOMElement ? $cell->parentNode->getAttribute( 'class' ) : '' ] = true;
			}
		}
		$this->assertSame( array( '', 'is-expanded' ), array_keys( $rows ), 'A row that is expanded and one that is not were read.' );
	}

	/**
	 * Each version, for a test that reads one side of 782px.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function versions(): array {
		return array_combine( Screen::VERSIONS, array_map( static fn ( string $v ): array => array( $v ), Screen::VERSIONS ) );
	}

	/**
	 * At 782px and below a row's first column may be narrower than its longest word, so it stays
	 * beside its checkbox, and WordPress's own break-word then breaks that word (issue 6, "Answers
	 * after the build", 4).
	 *
	 * @dataProvider versions
	 *
	 * @param string $version The version.
	 */
	public function test_the_first_column_may_shrink_beside_its_checkbox_and_breaks_a_long_word( string $version ): void {
		$css   = Screen::sheet( $version, Screen::SMALL );
		$cells = Screen::table( $version )->all( '//tbody/tr/*[contains(@class, "column-primary")]' );
		$this->assertCount( 3, $cells );
		foreach ( $cells as $cell ) {
			$path = Screen::path( $cell, Screen::scope( null ) );
			$this->assertSame( '0', self::last( $css, $path, 'min-inline-size', 'min-width' ) );
			$wrap = null;
			for ( $depth = count( $path ); $depth > 0 && null === $wrap; $depth-- ) {
				$wrap = self::last( $css, array_slice( $path, 0, $depth ), 'overflow-wrap', 'word-wrap' );
			}
			$this->assertSame( 'break-word', $wrap );
		}
	}

	/**
	 * The arrow in force in a sorted header is dark, and the one that is not in force is gray-40, as
	 * is each arrow of a column that is not sorted. While a sorted header is hovered, or its link has
	 * the focus, the two swap. In the head and in the foot, sorted either way (issue 6, "Answers after
	 * the build", 5, and "Answers to the two questions", 2).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_the_arrow_in_force_is_dark_the_other_is_gray_40_and_they_swap_on_hover_and_focus( string $version, string $side ): void {
		$dark   = strtolower( (string) self::tokens( 'palette' )['text']['dark'] );
		$gray   = self::gray( '40' );
		$tables = array_slice( Screen::tables( $version ), 0, 2 );
		$orders = array();
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
				$color = static fn ( DOMElement $arrow, ?DOMElement $on, string ...$states ): ?string => $css->value( array_merge( Screen::path( $arrow, $scope, $on, array_values( $states ) ), array( Stylesheet::node( '::before' ) ) ), 'color' );
				foreach ( $tables as $form ) {
					foreach ( $form->all( '//th[.//span[contains(@class, "sorting-indicators")]]' ) as $header ) {
						$classes = Screen::classes( $header );
						$link    = $form->all( './a', $header )[0];
						foreach ( array( 'asc', 'desc' ) as $order ) {
							$arrow    = $form->all( ".//span[contains(concat(' ', @class, ' '), ' $order ')]", $header )[0];
							$sorted   = in_array( 'sorted', $classes, true );
							$in_force = $sorted && in_array( $order, $classes, true );
							$what     = "$sheet, " . implode( '.', $classes ) . ", $order";
							$this->assertSame( $in_force ? $dark : $gray, $color( $arrow, null ), "$what, at rest." );
							if ( ! $sorted ) {
								continue;
							}
							$orders[ implode( ' ', array_intersect( $classes, array( 'asc', 'desc' ) ) ) ] = true;
							$swapped = $in_force ? $gray : $dark;
							$this->assertSame( $swapped, $color( $arrow, $header, 'hover' ), "$what, with the header hovered." );
							$this->assertSame( $swapped, $color( $arrow, $link, 'hover' ), "$what, with the link hovered." );
							$this->assertSame( $swapped, $color( $arrow, $link, 'focus' ), "$what, with the link clicked." );
							$this->assertSame( $swapped, $color( $arrow, $link, 'focus', 'focus-visible' ), "$what, with the link focused." );
							$this->assertSame( $swapped, $color( $arrow, $link, 'hover', 'focus', 'focus-visible' ), "$what, with both." );
						}
					}
				}
			}
		}
		$this->assertSame( array( 'asc', 'desc' ), array_keys( $orders ), 'Headers sorted both ways were read.' );
	}

	// Links and buttons in a cell.

	/**
	 * The color of the words on a link or a button with WordPress's button classes in a cell comes
	 * from those classes in every state: at rest, hovered, focused and pressed, on a link and on a
	 * button element, in every scheme, alone and beside wp-admin's rules. The words take the color
	 * the class declares, the declaration that wins is keyed to one of the element's own button
	 * classes, and no rule for a link's color is the one that decides (issue 6, "Found in the
	 * preview", and "Answer: button-link and button-link-delete in a cell").
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_the_words_on_a_button_in_a_cell_take_the_color_its_own_class_declares( string $version, string $side ): void {
		$light = strtolower( (string) self::tokens( 'palette' )['text']['light'] );
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
				foreach ( self::buttons( $version ) as [ $element, $classes, $drawn ] ) {
					foreach ( Screen::STATES as $state => $states ) {
						$path     = Screen::path( $element, $scope, null, $states );
						$what     = "{$element->tagName}.$classes, $state, $sheet, " . ( $scheme ?? 'no scheme' );
						$dark     = in_array( 'hover', $states, true );
						$expected = match ( $drawn ) {
							'primary', 'destructive' => $light,
							'red text'               => self::red(),
							default                  => self::lead( $scheme, $dark ? '700' : '600' ),
						};
						$this->assertSame( $expected, $css->value( $path, 'color' ), "$what: its words." );

						$winner = array();
						foreach ( $css->matching_rules( $path ) as $rule ) {
							foreach ( $rule['declarations'] as [ $name ] ) {
								if ( 'color' === $name ) {
									$winner = array_filter( $rule['selectors'], static fn ( string $s ): bool => Stylesheet::matches( $s, $path ) );
								}
							}
						}
						foreach ( $winner as $selector ) {
							$steps = Stylesheet::parse_selector( $selector );
							$this->assertNotSame( array(), array_intersect( $steps[ count( $steps ) - 1 ]['compound']['classes'], explode( ' ', $classes ) ), "$what: \"$selector\" decides, and is keyed to a button class." );
						}

						// Read against what it sits on, too, as a person sees it.
						$ratio = self::contrast( self::rgba( (string) $css->value( $path, 'color' ) ), self::behind( $css, $path ) );
						$this->assertGreaterThanOrEqual( 4.5, $ratio, sprintf( '%s: %.2f:1.', $what, $ratio ) );
					}
				}
			}
		}
	}

	/**
	 * A link or a button element with no classes, outside any table, to draw one of Mood Ring's
	 * buttons with.
	 *
	 * @param string $tag a or button.
	 */
	private static function own_button( string $tag ): DOMElement {
		return ( new Form( 'a' === $tag ? '<a href="#go">Go</a>' : '<button type="button">Go</button>', 'moodring' ) )->elements()[0];
	}

	/**
	 * One of Mood Ring's own buttons in a cell takes the color of its words from the button's rules
	 * too, on a link and on a button element, in every state, in every scheme: no rule for a link's
	 * color reaches a button in the table's body (issue 6, "Found in the preview": the rule. No helper
	 * draws a button yet, so a product prints these classes, as ComponentsTest's buttons do).
	 *
	 * @dataProvider mood_rings_buttons
	 *
	 * @param string $kind The button's modifier.
	 */
	public function test_mood_rings_own_button_in_a_cell_keeps_the_color_of_its_words( string $kind ): void {
		$classes = array( 'moodring-button', "moodring-button--$kind" );
		$wrong   = array();
		foreach ( Screen::VERSIONS as $version ) {
			foreach ( array( self::buttons( $version )[0][0], self::buttons( $version )[1][0] ) as $element ) {
				foreach ( self::schemes() as $scheme ) {
					$scope = Screen::scope( $scheme );
					foreach ( self::sheets( $version, Screen::WIDE ) as $sheet => $css ) {
						foreach ( Screen::STATES as $state => $states ) {
							$path     = Screen::path( $element, $scope, null, $states, $classes );
							$expected = $css->value( Screen::path( self::own_button( $element->tagName ), $scope, null, $states, $classes ), 'color' );
							$color    = (string) $css->value( $path, 'color' );
							if ( $expected !== $color ) {
								$what           = "{$element->tagName}, $state";
								$wrong[ $what ] = min( $wrong[ $what ] ?? 21.0, round( self::contrast( self::rgba( $color ), self::behind( $css, $path ) ), 2 ) );
							}
						}
					}
				}
			}
		}
		$this->assertSame( array(), $wrong, "The words of a $kind button take a link's color, each at this contrast at the lowest." );
	}

	/**
	 * Mood Ring's four buttons.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function mood_rings_buttons(): array {
		return array(
			'primary'     => array( 'primary' ),
			'secondary'   => array( 'secondary' ),
			'destructive' => array( 'destructive' ),
			'link'        => array( 'link' ),
		);
	}

	/**
	 * With button beside them, or as button-primary or button-secondary alone, WordPress's classes
	 * draw Mood Ring's whole button: every property Mood Ring's own button has in that state, at the
	 * value it has there, on a link and on a button element, alone and beside wp-admin's rules. How a
	 * long word breaks, and a width of at most 100%, are left out: WordPress's cell breaks one already. A
	 * disabled button element is read alone, with its colors: wp-admin sets them with !important, which
	 * the copies leave out, and the skin gives Mood Ring's own under it (issue 6, "Answers to the two
	 * questions", 1, "Answer: button-link and button-link-delete in a cell", and "Settled after the
	 * review of #49", follow-up 4).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_button_in_a_cell_is_drawn_as_mood_rings_own( string $version, string $side ): void {
		$alone = Screen::sheet( 'alone', $side );
		$read  = 0;
		foreach ( array( null, 'capstan' ) as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( self::buttons( $version ) as [ $element, $classes, $drawn ] ) {
				if ( str_ends_with( $drawn, 'text' ) ) {
					continue;
				}
				$states = Screen::STATES;
				if ( 'button' === $element->tagName ) {
					$states['disabled']             = array( 'disabled' );
					$states['disabled and hovered'] = array( 'disabled', 'hover' );
				}
				foreach ( $states as $state => $on ) {
					$ours = Screen::path( self::own_button( $element->tagName ), $scope, null, $on, array( 'moodring-button', "moodring-button--$drawn" ) );
					$its  = Screen::path( $element, $scope, null, $on );

					$disabled = in_array( 'disabled', $on, true );
					$this->assert_drawn_the_same( $alone, $ours, $its, $disabled ? null : Screen::sheet( $version, $side ), "{$element->tagName}.$classes, $state, as $drawn", array( 'overflow-wrap', 'max-inline-size' ) );
					++$read;
				}
			}
		}
		$this->assertGreaterThan( 100, $read );
	}

	/**
	 * The value of each of some properties on the last node of a path, by name. A property's physical
	 * twin counts as the property, and padding and margin are read by their four sides.
	 *
	 * @param Stylesheet $css   The stylesheet.
	 * @param array      $path  The nodes.
	 * @phpstan-param list<Node> $path
	 * @param array      $names The properties.
	 * @phpstan-param list<string> $names
	 * @return array<string, ?string>
	 */
	private static function look( Stylesheet $css, array $path, array $names ): array {
		$twins = array(
			'min-block-size'  => array( 'min-block-size', 'min-height' ),
			'min-inline-size' => array( 'min-inline-size', 'min-width' ),
			'max-inline-size' => array( 'max-inline-size', 'max-width' ),
			'block-size'      => array( 'block-size', 'height' ),
			'inline-size'     => array( 'inline-size', 'width' ),
			'overflow-wrap'   => array( 'overflow-wrap', 'word-wrap' ),
			'appearance'      => array( 'appearance', '-webkit-appearance' ),
		);
		$out   = array();
		foreach ( $names as $name ) {
			if ( 1 === preg_match( '/^(padding|margin)/', $name, $m ) ) {
				$out[ $m[1] ] = implode( ' ', self::sides_of( $css, $path, $m[1] ) );
			} elseif ( str_starts_with( $name, 'text-decoration' ) ) {
				$out['underline'] = self::underlined( $css, $path ) ? 'yes' : 'no';
			} elseif ( 1 === preg_match( '/^(?:border|outline|background)-(?:color|style|width|image)$/', $name ) ) {
				// The stand-in splits these shorthands, and weighs each with its longhands itself.
				$out[ $name ] = $css->value( $path, $name );
			} else {
				$out[ $name ] = self::last( $css, $path, ...( $twins[ $name ] ?? array( $name ) ) );
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Asserts that an element of WordPress's has every property one of Mood Ring's has, at the same
	 * value, and no other from Mood Ring, and that wp-admin's rules change none of them. A property's
	 * physical twin counts as the property, and a width a place sets for itself may be left out.
	 *
	 * @param Stylesheet      $alone  Mood Ring's stylesheet.
	 * @param array           $ours   The path to Mood Ring's element.
	 * @phpstan-param list<Node> $ours
	 * @param array           $its    The path to WordPress's.
	 * @phpstan-param list<Node> $its
	 * @param Stylesheet|null $beside Mood Ring's with wp-admin's rules, or null to leave them out.
	 * @param string          $what   What it is, for the message.
	 * @param array           $but    Properties the place sets for itself.
	 * @phpstan-param list<string> $but
	 */
	private function assert_drawn_the_same( Stylesheet $alone, array $ours, array $its, ?Stylesheet $beside, string $what, array $but = array() ): void {
		$names = array();
		foreach ( array( $ours, $its ) as $path ) {
			foreach ( $alone->matching_rules( $path ) as $rule ) {
				foreach ( $rule['declarations'] as [ $name ] ) {
					if ( str_starts_with( $name, '--' ) ) {
						continue;
					}
					foreach ( self::LONGHANDS[ $name ] ?? array( $name ) as $longhand ) {
						$names[ $longhand ] = true;
					}
				}
			}
		}
		$names = array_values( array_filter( array_keys( $names ), static fn ( string $name ): bool => ! in_array( 1 === preg_match( '/^(padding|margin)/', $name, $m ) ? $m[1] : $name, $but, true ) ) );
		$this->assertNotSame( array(), $names );
		$look = self::look( $alone, $ours, $names );
		$this->assertSame( $look, self::look( $alone, $its, $names ), "$what: drawn as Mood Ring's." );
		if ( null !== $beside ) {
			$this->assertSame( $look, self::look( $beside, $its, $names ), "$what: wp-admin's rules change nothing of it." );
			$this->assertContains( $beside->value( $its, 'box-shadow' ), array( null, 'none' ), "$what: no shadow of wp-admin's." );
		}
	}

	/**
	 * Without button beside them, button-link and button-link-delete are text, drawn as a row action
	 * is: underlined in every state, at least 24 by 24 pixels, with no fill of their own but the
	 * surface, no border and no padding, at the cell's size and weight, on a link and on a button
	 * element. A button-primary or button-secondary beside them does not change that (issue 6,
	 * "Answer: button-link and button-link-delete in a cell").
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_link_button_without_button_is_text_as_a_row_action_is( string $version, string $side ): void {
		$form  = Screen::table( $version );
		$plain = $form->all( '//tbody/tr[1]//a[@class="moodring-row-actions__link"]' )[0];
		$red   = $form->all( '//tbody/tr[1]//a[contains(@class, "moodring-row-actions__link--destructive")]' )[0];
		$white = self::rgba( '#ffffff' );
		$read  = 0;
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
				foreach ( self::buttons( $version ) as [ $element, $classes, $drawn ] ) {
					if ( ! str_ends_with( $drawn, 'text' ) ) {
						continue;
					}
					foreach ( Screen::STATES as $state => $states ) {
						$path   = Screen::path( $element, $scope, null, $states );
						$action = Screen::path( 'red text' === $drawn ? $red : $plain, $scope, null, $states );
						$what   = "{$element->tagName}.$classes, $state, $sheet, " . ( $scheme ?? 'no scheme' );
						$this->assertSame( $css->value( $action, 'color' ), $css->value( $path, 'color' ), "$what: the color of a row action." );
						$this->assertTrue( self::underlined( $css, $path ), "$what: underlined." );
						$this->assertSame( $white, self::behind( $css, $path ), "$what: no fill, on the surface." );
						$this->assertFalse( self::has_border( $css, $path ), "$what: no border." );
						$this->assertSame( array( '0' ), array_values( array_unique( self::sides_of( $css, $path, 'padding' ) ) ), "$what: no padding." );
						$this->assertContains( $css->value( $path, 'box-shadow' ), array( null, 'none' ), "$what: no shadow." );
						foreach ( array( array( 'min-block-size', 'min-height' ), array( 'min-inline-size', 'min-width' ) ) as $size ) {
							$this->assertSame( 24.0, self::px( self::last( $css, $path, ...$size ) ), "$what: {$size[0]}." );
						}
						$this->assertContains( $css->value( $path, 'display' ), array( 'inline-flex', 'inline-block' ), "$what: a box that takes a size." );
						foreach ( array( array( 'block-size', 'height' ), array( 'max-block-size', 'max-height' ) ) as $size ) {
							$this->assertContains( self::last( $css, $path, ...$size ), array( null, 'auto', 'none' ), "$what: {$size[0]}." );
						}
						$this->assertSame( $css->inherited_value( $action, 'font-size' ), $css->inherited_value( $path, 'font-size' ), "$what: a row action's size." );
						$this->assertSame( '400', $css->inherited_value( $path, 'font-weight' ), "$what: a row action's weight." );
						++$read;
					}
				}
			}
		}
		$this->assertGreaterThan( 400, $read );
	}

	/**
	 * A disabled text button has gray words, gray-50, on no fill, and hovering it changes nothing.
	 * Read alone where wp-admin sets its own gray with !important, which the copies leave out, and
	 * beside it too where the element carries neither button-primary nor button-secondary (pull
	 * request 49, "Disabled". Issue 6, "Found in the preview").
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_disabled_text_button_is_gray_and_hovering_it_changes_nothing( string $version, string $side ): void {
		$read = 0;
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( self::buttons( $version ) as [ $element, $classes, $drawn ] ) {
				if ( 'button' !== $element->tagName || ! str_ends_with( $drawn, 'text' ) ) {
					continue;
				}
				foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
					if ( 'alone' !== $sheet && 1 === preg_match( '/button-(?:primary|secondary)/', $classes ) ) {
						continue;
					}
					foreach ( array( array( 'disabled' ), array( 'disabled', 'hover' ), array( 'disabled', 'hover', 'active' ) ) as $states ) {
						$path = Screen::path( $element, $scope, null, $states );
						$what = "$classes, " . implode( ' and ', $states ) . ", $sheet";
						$this->assertSame( self::gray( '50' ), $css->value( $path, 'color' ), $what );
						$this->assertSame( self::rgba( '#ffffff' ), self::behind( $css, $path ), "$what: no fill." );
						$this->assertTrue( self::underlined( $css, $path ), "$what: it keeps its underline." );
						$this->assertContains( $css->value( $path, 'cursor' ), array( null, 'auto', 'default', 'not-allowed' ), "$what: no pointer." );
						++$read;
					}
				}
			}
		}
		$this->assertGreaterThan( 50, $read );
	}

	/**
	 * A disabled button in a cell looks the same hovered and pressed as at rest, with each of
	 * WordPress's button classes, whole button and text alike. Every property a rule sets on it in any
	 * of those states is read, the colors with them, from the skin alone, and again beside wp-admin's
	 * rules, whose copies leave out the !important that would hide a hover color of the skin's. So it
	 * is the skin that holds it, whatever wp-admin does (issue 6, "Settled after the review of #49",
	 * follow-up 4. Decision 28).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_disabled_button_in_a_cell_takes_no_hover_look( string $version, string $side ): void {
		$read = 0;
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( self::buttons( $version ) as [ $element, $classes ] ) {
				if ( 'button' !== $element->tagName ) {
					continue;
				}
				foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
					$rest = Screen::path( $element, $scope, null, array( 'disabled' ) );
					foreach ( array( array( 'disabled', 'hover' ), array( 'disabled', 'active' ), array( 'disabled', 'hover', 'active' ) ) as $states ) {
						$path  = Screen::path( $element, $scope, null, $states );
						$names = self::names_set( $css, $rest, $path );
						$this->assertContains( 'background-color', $names );
						$this->assertContains( 'color', $names );
						$looks = array();
						foreach ( array( $rest, $path ) as $at ) {
							$look = self::look( $css, $at, $names );
							foreach ( array( 'background-image', 'box-shadow' ) as $drawn ) {
								if ( array_key_exists( $drawn, $look ) ) {
									$look[ $drawn ] ??= 'none'; // What each is when no rule sets it.
								}
							}
							$looks[] = $look;
						}
						$this->assertSame( $looks[0], $looks[1], "$classes, " . implode( ' and ', $states ) . ", $sheet, " . ( $scheme ?? 'no scheme' ) );
						++$read;
					}
				}
			}
		}
		$this->assertSame( count( self::schemes() ) * count( Screen::BUTTONS ) * 2 * 3, $read );
	}

	/**
	 * Every property the rules set on any of some elements, but custom ones, with a shorthand the
	 * stand-in splits as its longhands.
	 *
	 * @param Stylesheet $css      The stylesheet.
	 * @param array      ...$paths The nodes of each.
	 * @phpstan-param list<Node> ...$paths
	 * @return list<string>
	 */
	private static function names_set( Stylesheet $css, array ...$paths ): array {
		$names = array();
		foreach ( $paths as $path ) {
			foreach ( $css->matching_rules( $path ) as $rule ) {
				foreach ( $rule['declarations'] as [ $name ] ) {
					foreach ( str_starts_with( $name, '--' ) ? array() : ( self::LONGHANDS[ $name ] ?? array( $name ) ) as $longhand ) {
						$names[ $longhand ] = true;
					}
				}
			}
		}
		return array_keys( $names );
	}

	/**
	 * A page link with nowhere to go, which WordPress prints as a span with the class disabled, has
	 * wp-admin's default cursor and not the button's pointer, at rest and under the mouse, in every
	 * table that prints one. A page link that goes somewhere, and every button in the bars, keeps the
	 * pointer (issue 6, "Settled after the review of #49", follow-up 1).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_page_link_with_nowhere_to_go_has_the_default_cursor( string $version, string $side ): void {
		$scope = Screen::scope( null );
		$dead  = 0;
		$live  = 0;
		foreach ( Screen::tables( $version ) as $table => $form ) {
			foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
				foreach ( array( array(), array( 'hover' ), array( 'hover', 'active' ) ) as $states ) {
					$what = "$table, " . ( implode( ' and ', $states ) ?: 'at rest' ) . ", $sheet"; // phpcs:ignore Universal.Operators.DisallowShortTernary -- A test's message.
					foreach ( $form->all( '//span[contains(@class, "tablenav-pages-navspan")]' ) as $span ) {
						$this->assertContains( 'disabled', Screen::classes( $span ) );
						$this->assertSame( 'default', $css->value( Screen::path( $span, $scope, null, $states ), 'cursor' ), "$what: a page link with nowhere to go." );
						++$dead;
					}
					foreach ( $form->all( '//*[contains(@class, "tablenav")]//a[contains(@class, "button")] | //*[contains(@class, "tablenav")]//input[@type="submit"]' ) as $button ) {
						$this->assertSame( 'pointer', $css->value( Screen::path( $button, $scope, null, $states ), 'cursor' ), "$what: {$button->tagName}.{$button->getAttribute( 'class' )}." );
						++$live;
					}
				}
			}
		}
		$this->assertGreaterThan( 20, $dead );
		$this->assertGreaterThan( 20, $live );
	}

	/**
	 * A filled button has no underline in any state, disabled included: WordPress's in a cell, in the
	 * bars and beside the search field, and Mood Ring's own anywhere in the scope, on a link and on a
	 * button element. A link button keeps its underline (issue 6, "Answer: button-link and
	 * button-link-delete in a cell").
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_filled_button_has_no_underline_in_any_state( string $version, string $side ): void {
		$scope  = Screen::scope( 'capstan' );
		$form   = Screen::table( $version );
		$states = Screen::STATES + array(
			'disabled'             => array( 'disabled' ),
			'disabled and hovered' => array( 'disabled', 'hover' ),
		);
		$ours   = new Form( '<div><a href="#x">x</a><button type="button">x</button></div>', 'moodring' );
		$places = array();
		foreach ( self::buttons( $version ) as [ $element, $classes, $drawn ] ) {
			if ( ! str_ends_with( $drawn, 'text' ) ) {
				$places[] = array( $element, null, 'link' === $drawn, "a cell's $classes" );
			}
		}
		foreach ( array( 'primary', 'secondary', 'destructive', 'link' ) as $kind ) {
			foreach ( $ours->all( '//a | //button' ) as $element ) {
				$places[] = array( $element, array( 'moodring-button', "moodring-button--$kind" ), 'link' === $kind, "Mood Ring's $kind" );
			}
		}
		foreach ( $form->all( '//*[contains(@class, "tablenav-pages")]//a | //p//input[@type="submit"] | //*[contains(@class, "bulkactions")]//input' ) as $element ) {
			foreach ( array( 'button', 'button button-primary', 'button button-secondary', 'button button-link-delete' ) as $classes ) {
				$places[] = array( $element, explode( ' ', $classes ), false, "a bar's $classes" );
			}
		}
		$this->assertGreaterThan( 40, count( $places ) );
		foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
			foreach ( $places as [ $element, $classes, $underlined, $what ] ) {
				foreach ( $states as $state => $on ) {
					if ( 'a' === $element->tagName && in_array( 'disabled', $on, true ) ) {
						continue;
					}
					$this->assertSame( $underlined, self::underlined( $css, Screen::path( $element, $scope, null, $on, $classes ) ), "$what, {$element->tagName}, $state, $sheet." );
				}
			}
		}
	}

	/**
	 * A product's link in the table's body, such as a row's title, is in the lead at step 600, and at
	 * step 700 while it is hovered, with no shadow in any state, in every scheme, beside wp-admin's
	 * rules. The skin leaves its underline as WordPress has it: no rule of Mood Ring's sets it
	 * (issue 6, "Answers after the build", 3).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_link_in_the_body_takes_the_lead( string $version, string $side ): void {
		$form  = Screen::table( $version );
		$links = $form->all( '//tbody/tr[1]//a[@class="row-title" or @href="#date"]' );
		$this->assertCount( 2, $links );
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( $links as $link ) {
				foreach ( Screen::STATES as $state => $states ) {
					$path = Screen::path( $link, $scope, null, $states );
					foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
						$what = "{$link->getAttribute( 'href' )}, $state, $sheet, " . ( $scheme ?? 'no scheme' );
						$this->assertSame( self::lead( $scheme, in_array( 'hover', $states, true ) ? '700' : '600' ), $css->value( $path, 'color' ), $what );
						$this->assertContains( $css->value( $path, 'box-shadow' ), array_merge( array( 'none' ), in_array( 'focus', $states, true ) ? array() : array( null ) ), "$what: no shadow." );
					}
					foreach ( Screen::sheet( 'alone', $side )->matching_rules( $path ) as $rule ) {
						foreach ( $rule['declarations'] as [ $name ] ) {
							$this->assertStringStartsNotWith( 'text-decoration', $name, 'The underline is WordPress\'s.' );
						}
					}
				}
			}
		}
	}

	/**
	 * What a helper draws in a cell keeps its own look there: a row action, a destructive one, and a
	 * badge have the same value for every property Mood Ring gives them in the table as outside it, in
	 * every state, and wp-admin's rules change none (issue 6, "Answers after the build", 3).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_what_a_helper_draws_in_a_cell_keeps_its_own_look( string $version, string $side ): void {
		$form  = Screen::table( $version );
		$alone = Screen::sheet( 'alone', $side );
		$parts = $form->all( '//tbody/tr[1]//*[contains(@class, "moodring-")]' );
		$this->assertGreaterThan( 8, count( $parts ) );
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( $parts as $part ) {
				// The same part, with its own block around it and the scope around that.
				$block = $part;
				while ( $block->parentNode instanceof DOMElement && 1 === preg_match( '/moodring-/', $block->parentNode->getAttribute( 'class' ) ) ) {
					$block = $block->parentNode;
				}
				$copy    = new Form( (string) $block->ownerDocument?->saveHTML( $block ), 'moodring' );
				$outside = $copy->all( '//*[@class="' . $part->getAttribute( 'class' ) . '"]' )[0];
				foreach ( 'a' === $part->tagName ? Screen::STATES : array( 'at rest' => array() ) as $state => $states ) {
					$this->assert_drawn_the_same( $alone, Screen::path( $outside, $scope, null, $states ), Screen::path( $part, $scope, null, $states ), Screen::sheet( $version, $side ), "{$part->getAttribute( 'class' )}, $state, " . ( $scheme ?? 'no scheme' ) );
				}
			}
		}
	}

	/**
	 * What every helper prints: a page with its header, tabs, a section, each notice and badge, a
	 * status table, row actions, steps, the wrapper of a list table, and every field type, plain, with
	 * an error, with a value to inherit, and locked.
	 */
	private static function drawn_by_helpers(): Form {
		Form::load();
		$fields = array();
		foreach ( SchemaTest::every_type() as $name => $args ) {
			$fields[ $name ] = array_merge(
				$args,
				array(
					'description' => "About $name",
					'required'    => true,
				)
			);
		}
		$names  = array_keys( $fields );
		$schema = SchemaTest::flat( $fields );
		$html   = '';
		foreach ( array(
			array(),
			array( 'errors' => array_fill_keys( $names, 'Fix this' ) ),
			array(
				'inherited'   => array_fill_keys( $names, 'Inherited' ),
				'inheritable' => array_fill_keys( $names, 'Use the default' ),
			),
			array( 'locked' => array_fill_keys( $names, 'Set by a constant' ) ),
		) as $args ) {
			$html .= Form::draw( $schema, $args )->html;
		}
		$items = array(
			'one'   => 'One',
			'two'   => 'Two',
			'three' => 'Three',
		);
		ob_start();
		Page::draw(
			array(),
			static function () use ( $items, $html ): void {
				Page::header(
					array(
						'title'   => 'A page',
						'version' => '1.2.3',
						'logo'    => 'http://example.test/logo.svg',
					)
				);
				Page::tabs(
					$items,
					array(
						'tab' => 'two',
						'url' => 'http://example.test/',
					)
				);
				Page::steps( $items, array( 'step' => 'two' ) );
				Page::list_table( array(), static function (): void {} );
				Page::section(
					array(
						'title'       => 'A section',
						'description' => 'About it',
					),
					static function () use ( $html ): void {
						echo $html;
					}
				);
				foreach ( array( 'success', 'info', 'warning', 'error' ) as $status ) {
					Page::notice( $status, 'Words' );
					Page::notice( $status, 'Words', array( 'dismissible' => true ) );
					Page::badge( $status, 'Words' );
				}
				Page::status_table(
					array(
						array(
							'status' => 'success',
							'label'  => 'A row',
							'value'  => 'A value',
							'note'   => 'A note',
						),
						array(
							'status' => 'error',
							'label'  => 'Another',
							'value'  => 'A value',
						),
					)
				);
				echo Page::get_row_actions(
					array(
						array(
							'label' => 'Edit',
							'url'   => '#edit',
						),
						array(
							'label'       => 'Trash',
							'url'         => '#trash',
							'destructive' => true,
						),
					)
				);
			}
		);
		return new Form( (string) ob_get_clean(), 'moodring' );
	}

	/**
	 * A class without its modifier: the block or the element it belongs to.
	 *
	 * @param string $name The class.
	 */
	private static function unmodified( string $name ): string {
		return explode( '--', $name )[0];
	}

	/**
	 * A link for every way the compiled stylesheet draws one of Mood Ring's classes on a link: the
	 * markup a component's selector matches, with a link as its subject. Found in dist/, so a class a
	 * later component adds is here with no change to a test.
	 *
	 * A stylesheet does not say which element a class is on. So a class is a link's when its rules set
	 * a line under words, which every link needs and no other part takes; or when a helper prints it on
	 * a link; or when no helper prints it at all, since nothing then shows that it is not one. What is
	 * left is a class the helpers print, and only on other elements. A new class is so read as a link's
	 * until a helper's markup shows otherwise.
	 *
	 * @return array<string, string> The markup, by the selector with no state or pseudo-element.
	 */
	private static function links_the_stylesheet_draws(): array {
		$printed = array();
		foreach ( self::drawn_by_helpers()->elements() as $element ) {
			foreach ( Screen::classes( $element ) as $class ) {
				$printed[ self::unmodified( $class ) ][ $element->tagName ] = true;
			}
		}
		$chains = array();
		$lined  = array();
		foreach ( Screen::sheet( 'alone', Screen::SMALL )->rules as $rule ) {
			$sets = array_filter( $rule['declarations'], static fn ( array $d ): bool => str_starts_with( $d[0], 'text-decoration' ) );
			foreach ( $rule['selectors'] as $selector ) {
				if ( str_starts_with( $selector, '.moodring .moodring-list-table ' ) ) {
					continue;
				}
				$steps = Stylesheet::parse_selector( $selector );
				if ( '::' === $steps[ count( $steps ) - 1 ]['combinator'] ) {
					array_pop( $steps );
				}
				$steps   = array_slice( $steps, 1 );
				$subject = array() === $steps ? array() : array_values( array_filter( $steps[ count( $steps ) - 1 ]['compound']['classes'], static fn ( string $name ): bool => str_starts_with( $name, 'moodring-' ) ) );
				if ( array() === $subject ) {
					continue;
				}
				$key = '';
				foreach ( $steps as $step ) {
					$key .= ( '' === $key ? '' : $step['combinator'] ) . '.' . implode( '.', $step['compound']['classes'] );
					foreach ( $step['compound']['attrs'] as [ $name, $value ] ) {
						$key .= "[$name=$value]";
					}
				}
				$chains[ $key ] = array( $steps, $subject );
				foreach ( array() === $sets ? array() : $subject as $class ) {
					$lined[ self::unmodified( $class ) ] = true;
				}
			}
		}
		$out = array();
		foreach ( $chains as $key => [ $steps, $subject ] ) {
			$on_a_link = array_filter(
				$subject,
				static function ( string $name ) use ( $printed, $lined ): bool {
					$name = self::unmodified( $name );
					return isset( $lined[ $name ] ) || ! isset( $printed[ $name ] ) || isset( $printed[ $name ]['a'] );
				}
			);
			if ( array() === $on_a_link ) {
				continue;
			}
			$html = '';
			$open = '';
			foreach ( $steps as $index => $step ) {
				$classes = $step['compound']['classes'];
				foreach ( $classes as $class ) {
					$classes[] = self::unmodified( $class );
				}
				$attrs = ' class="' . implode( ' ', array_unique( $classes ) ) . '"';
				foreach ( $step['compound']['attrs'] as [ $name, $value ] ) {
					$attrs .= " $name=\"$value\"";
				}
				if ( count( $steps ) - 1 === $index ) {
					$html .= "<a href=\"#go\" data-read$attrs>Go</a>";
				} elseif ( in_array( $steps[ $index + 1 ]['combinator'], array( '+', '~' ), true ) ) {
					$html .= "<span$attrs></span>";
				} else {
					$html .= "<div$attrs>";
					$open .= '</div>';
				}
			}
			$out[ $key ] = $html . $open;
		}
		return $out;
	}

	/**
	 * The first row of the table, with some markup added at the end of every cell but the check column.
	 *
	 * @param string $version The version.
	 * @param string $html    The markup.
	 */
	private static function with_in_cells( string $version, string $html ): Form {
		$table  = array_values( Screen::markup( $version ) )[0];
		$filled = (string) preg_replace_callback(
			'#<tbody id="the-list".*?</tbody>#s',
			static fn ( array $m ): string => (string) preg_replace(
				'#(</t[dh]>)#',
				strtr(
					$html,
					array(
						'\\' => '\\\\',
						'$'  => '\\$',
					)
				) . '$1',
				$m[0]
			),
			$table
		);
		return new Form( '<div class="moodring-list-table">' . $filled . '</div>', 'moodring' );
	}

	/**
	 * The skin recolors nothing a Mood Ring component draws on a link in a cell: every link the compiled
	 * stylesheet draws has the same value for every property Mood Ring gives it in a cell as outside it,
	 * in every state, in every scheme and with none, and wp-admin's rules change none. The classes are
	 * found in dist/, so one that a later component puts on a link is held with no change here (issue
	 * 6, "Settled after the tests", 2, and "Answers after the build", 3).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_every_link_mood_ring_draws_keeps_its_own_look_in_a_cell( string $version, string $side ): void {
		$links = self::links_the_stylesheet_draws();
		$found = implode( ' ', array_keys( $links ) );
		foreach ( array( 'moodring-button', 'moodring-button--destructive', 'moodring-tabs__link.is-current', 'moodring-row-actions__link--destructive' ) as $known ) {
			$this->assertStringContainsString( ".$known", $found, 'The reader finds what is on a link today.' );
		}
		$this->assertStringNotContainsString( 'moodring-badge', $found, 'And leaves what a helper prints on other elements.' );
		$alone = Screen::sheet( 'alone', $side );
		$body  = Screen::sheet( $version, $side );
		foreach ( $links as $name => $html ) {
			$outside = ( new Form( $html, 'moodring' ) )->all( '//a[@data-read]' )[0];
			$cells   = self::with_in_cells( $version, $html )->all( '//tbody/tr[1]//a[@data-read]' );
			$this->assertGreaterThan( 3, count( $cells ) );
			foreach ( self::schemes() as $scheme ) {
				$scope = Screen::scope( $scheme );
				foreach ( null === $scheme ? $cells : array( $cells[1] ) as $link ) {
					foreach ( Screen::STATES as $state => $states ) {
						$this->assert_drawn_the_same( $alone, Screen::path( $outside, $scope, null, $states ), Screen::path( $link, $scope, null, $states ), $body, "$name, $state, " . ( $scheme ?? 'no scheme' ) );
					}
				}
			}
		}
	}

	/**
	 * A tab in a cell, as Page::tabs() prints it, keeps its own colors: its words are the dark text and
	 * not the lead a product's link takes there, in every state, on the current tab and on another, in
	 * every scheme, alone and beside wp-admin's rules. The line under the current tab stays the lead's
	 * fill (issue 6, "Settled after the tests", 2, and the fourth kind it accepts).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_a_tab_in_a_cell_keeps_its_own_colors( string $version, string $side ): void {
		$html = '';
		foreach ( self::drawn_by_helpers()->all( '//nav' ) as $nav ) {
			$html .= (string) $nav->ownerDocument?->saveHTML( $nav );
		}
		$out   = new Form( $html, 'moodring' );
		$in    = self::with_in_cells( $version, $html );
		$dark  = strtolower( (string) self::tokens( 'palette' )['text']['dark'] );
		$title = $in->all( '//tbody/tr[1]//a[@class="row-title"]' )[0];
		foreach ( array(
			'the current tab' => array( '//a[@aria-current="page"]', 1 ),
			'another tab'     => array( '//a[not(@aria-current)]', 2 ),
		) as $which => [ $query, $count ] ) {
			$outside = $out->all( $query );
			$this->assertCount( $count, $outside );
			$link = $in->all( '//tbody/tr[1]//nav' . $query )[0];
			foreach ( self::schemes() as $scheme ) {
				$scope = Screen::scope( $scheme );
				foreach ( Screen::STATES as $state => $states ) {
					$ours = Screen::path( $outside[0], $scope, null, $states );
					$its  = Screen::path( $link, $scope, null, $states );
					$what = "$which, $state, " . ( $scheme ?? 'no scheme' );
					$this->assert_drawn_the_same( Screen::sheet( 'alone', $side ), $ours, $its, Screen::sheet( $version, $side ), $what );
					foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
						$this->assertSame( $dark, $css->value( $its, 'color' ), "$what, $sheet: its words." );
						$this->assertNotSame( $dark, $css->value( Screen::path( $title, $scope, null, $states ), 'color' ), 'A product\'s link beside it takes the lead.' );
						$ratio = self::contrast( self::rgba( $dark ), self::behind( $css, $its ) );
						$this->assertGreaterThanOrEqual( 4.5, $ratio, sprintf( '%s, %s: %.2f:1.', $what, $sheet, $ratio ) );
					}
				}
			}
		}
	}

	/**
	 * The skin changes nothing any helper draws in a cell: every element of every helper has the same
	 * value for every property Mood Ring gives it in a cell as outside it, and those a person can press
	 * in every state. Read alone, because what wp-admin's own rules do to a paragraph or a control in a
	 * cell is not the skin's (issue 6, "Settled after the tests", 2).
	 *
	 * Inside a status table only the colors are held: the words, and what they sit on. It is a table in
	 * a table's cell, so the skin's rules for WordPress's rows and cells reach its own too, and give them
	 * another padding and weight. The rule says "recolors", and no issue asks for a table in a cell.
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_the_skin_changes_nothing_a_helper_draws_in_a_cell( string $version, string $side ): void {
		$alone   = Screen::sheet( 'alone', $side );
		$drawn   = self::drawn_by_helpers();
		$outside = $drawn->elements();
		$cell    = self::with_in_cells( $version, '<div class="test-here">' . $drawn->html . '</div>' );
		$inside  = $cell->all( '(//tbody/tr[1]//div[@class="test-here"])[2]//*' );
		$this->assertSame( count( $outside ), count( $inside ) );
		$scope = Screen::scope( 'method' );
		$read  = 0;
		foreach ( $outside as $at => $element ) {
			$this->assertSame( $element->getAttribute( 'class' ), $inside[ $at ]->getAttribute( 'class' ) );
			foreach ( in_array( $element->tagName, array( 'a', 'button', 'input', 'select', 'textarea' ), true ) ? Screen::STATES : array( 'at rest' => array() ) as $state => $states ) {
				$ours = Screen::path( $element, $scope, null, $states );
				if ( 1 === preg_match( '/moodring-status-table__/', $element->getAttribute( 'class' ) ) || 'tr' === $element->tagName ) {
					$its = Screen::path( $inside[ $at ], $scope, null, $states );
					$this->assertSame( $alone->inherited_value( $ours, 'color' ), $alone->inherited_value( $its, 'color' ), "{$element->tagName}.{$element->getAttribute( 'class' )}: its words." );
					$this->assertSame( self::behind( $alone, $ours ), self::behind( $alone, $its ), "{$element->tagName}.{$element->getAttribute( 'class' )}: what they sit on." );
					continue;
				}
				if ( array() === $alone->matching_rules( $ours ) ) {
					$this->assertSame( array(), $alone->matching_rules( Screen::path( $inside[ $at ], $scope, null, $states ) ), "{$element->tagName}, $state: a plain element the skin does not reach." );
					continue;
				}
				$this->assert_drawn_the_same( $alone, $ours, Screen::path( $inside[ $at ], $scope, null, $states ), null, "{$element->tagName}.{$element->getAttribute( 'class' )}, $state" );
				++$read;
			}
		}
		$this->assertGreaterThan( 200, $read );
	}

	// Row actions.

	/**
	 * Row actions are always shown, and each can be pressed and seen: nothing hides one or anything of
	 * the helper's around it, at rest, with no row hovered, in a cell and outside a table, on both
	 * sides of 782px, alone and beside wp-admin's rules. Each link is at least 24 by 24 pixels, in the
	 * lead or, when it is destructive, in the error red, underlined, on the white surface it draws
	 * itself. Read as what each property may be (brief, third rule, added in drafting. Issue 6,
	 * "Answers", 3.1, and "Answers after the build", 6).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_row_actions_are_always_shown_and_can_be_pressed( string $version, string $side ): void {
		$form  = Screen::table( $version );
		$links = $form->all( '//tbody/tr[1]//a[contains(@class, "moodring-row-actions__link")]' );
		$this->assertCount( 2, $links );
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			$free  = new Form( (string) $links[0]->ownerDocument?->saveHTML( $form->all( '//tbody/tr[1]//ul' )[0] ), 'moodring' );
			foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
				foreach ( array_merge( $links, $free->all( '//a' ) ) as $i => $link ) {
					$where = ( $i < 2 ? 'in a cell' : 'outside a table' ) . ", $sheet, " . ( $scheme ?? 'no scheme' );
					foreach ( Screen::STATES as $state => $states ) {
						$path = Screen::path( $link, $scope, null, $states );
						for ( $depth = 0; $depth < 3; $depth++ ) {
							$this->assertNull( self::why_it_is_hidden( $css, array_slice( $path, 0, count( $path ) - $depth ) ), "{$path[ count( $path ) - 1 - $depth ]['tag']}, $state, $where" );
						}
						$red      = str_contains( $link->getAttribute( 'class' ), 'destructive' );
						$expected = $red ? self::red() : self::lead( $scheme, in_array( 'hover', $states, true ) ? '700' : '600' );
						$this->assertSame( $expected, $css->value( $path, 'color' ), "$state, $where" );
						$this->assertTrue( self::underlined( $css, $path ), "$state, $where: underlined." );
						$this->assertSame( self::tokens( 'palette' )['neutral']['white'], $css->value( $path, 'background-color' ), "$state, $where: its own surface." );
						$this->assertGreaterThanOrEqual( 24.0, self::px( self::last( $css, $path, 'min-block-size', 'min-height' ) ) ?? 0.0, "$state, $where" );
						$this->assertGreaterThanOrEqual( 24.0, self::px( self::last( $css, $path, 'min-inline-size', 'min-width' ) ) ?? 0.0, "$state, $where" );
						$this->assertContains( $css->value( $path, 'display' ), array( 'inline-flex', 'inline-block', 'flex', 'block' ), "$state, $where: a box that takes a size." );
					}
				}
			}
		}
	}

	/**
	 * Why the last node of a path may not be seen, or null when nothing hides it. Each property that
	 * can hide an element is read as the values that do not.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes.
	 * @phpstan-param list<Node> $path
	 */
	private static function why_it_is_hidden( Stylesheet $css, array $path ): ?string {
		foreach ( array(
			'display'            => array( null, 'block', 'flex', 'inline', 'inline-block', 'inline-flex', 'list-item' ),
			'visibility'         => array( null, 'visible' ),
			'opacity'            => array( null, '1' ),
			'position'           => array( null, 'static', 'relative' ),
			'inset'              => array( null, 'auto' ),
			'left'               => array( null, 'auto', '0' ),
			'top'                => array( null, 'auto', '0' ),
			'inset-inline-start' => array( null, 'auto' ),
			'inset-block-start'  => array( null, 'auto' ),
			'clip'               => array( null, 'auto' ),
			'clip-path'          => array( null, 'none' ),
			'transform'          => array( null, 'none' ),
			'translate'          => array( null, 'none' ),
			'scale'              => array( null, 'none', '1' ),
			'filter'             => array( null, 'none' ),
			'text-indent'        => array( null, '0' ),
			'overflow'           => array( null, 'visible' ),
			'content-visibility' => array( null, 'visible' ),
			'pointer-events'     => array( null, 'auto' ),
			'width'              => array( null, 'auto' ),
			'inline-size'        => array( null, 'auto' ),
			'height'             => array( null, 'auto' ),
			'block-size'         => array( null, 'auto' ),
			'max-height'         => array( null, 'none' ),
			'max-block-size'     => array( null, 'none' ),
			'max-width'          => array( null, 'none', '100%' ),
			'max-inline-size'    => array( null, 'none', '100%' ),
		) as $property => $allowed ) {
			$value = $css->value( $path, $property );
			if ( ! in_array( $value, $allowed, true ) ) {
				return "$property is $value";
			}
		}
		$size = self::px( $css->inherited_value( $path, 'font-size' ) );
		if ( null === $size || $size < 12.0 ) {
			return 'its words have no size, or one under 12px';
		}
		foreach ( self::sides_of( $css, $path, 'margin' ) as $side => $margin ) {
			if ( str_contains( $margin, '-' ) ) {
				return "its $side margin is $margin";
			}
		}
		return null;
	}

	// Controls, words and focus over the whole table.

	/**
	 * The controls WordPress prints around the table are drawn with Mood Ring's own mixins: the check
	 * column's box as its checkbox, the bulk action and filter as its select, the page number and the
	 * search as its text control, and every button in the bars and beside the search field as its
	 * button. Each has every value Mood Ring's own has in that state, and wp-admin's rules change none
	 * (issue 6, "Answers", 1. AGENTS.md rule 7: the two cannot drift).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_the_tables_controls_are_drawn_as_mood_rings_own( string $version, string $side ): void {
		$alone = Screen::sheet( 'alone', $side );
		$both  = Screen::sheet( $version, $side );
		$scope = Screen::scope( 'capstan' );
		$form  = Screen::table( $version );
		$kinds = array();
		foreach ( $form->all( '//select | //input[not(@type="hidden")] | //*[contains(@class, "tablenav-pages")]//a' ) as $element ) {
			$type = $element->getAttribute( 'type' );
			$ours = match ( true ) {
				'select' === $element->tagName => 'moodring-select',
				'checkbox' === $type           => 'moodring-checkbox',
				'submit' === $type, 'a' === $element->tagName => 'moodring-button',
				default                        => 'moodring-input',
			};
			$where = $form->all( 'ancestor::thead | ancestor::tbody | ancestor::tfoot | ancestor::p | ancestor::div[contains(@class, "tablenav ")]', $element )[0];
			$kind  = "$ours in {$where->tagName} {$where->getAttribute( 'class' )} {$element->getAttribute( 'class' )}";
			if ( isset( $kinds[ $kind ] ) ) {
				continue;
			}
			$kinds[ $kind ] = true;
			$states         = Screen::STATES;
			if ( 'moodring-checkbox' === $ours ) {
				$states['checked']             = array( 'checked' );
				$states['checked and hovered'] = array( 'checked', 'hover' );
				$states['checked and focused'] = array( 'checked', 'focus', 'focus-visible' );
			}
			if ( 'moodring-select' === $ours ) {
				$states['focused in Firefox'] = array( 'focus', 'focus-visible', '-moz-focusring' );
			}
			foreach ( $states as $state => $on ) {
				// A page link holds an arrow, whose size is the place's own, and a field sits in a line of
				// words, so its width and where it stands on the line are too.
				$its = Screen::path( $element, $scope, null, $on );
				$own = Screen::path( $element, $scope, null, $on, 'moodring-button' === $ours ? array( $ours, "$ours--secondary" ) : array( $ours ) );
				$but = 'a' === $element->tagName ? array( 'font-size' ) : ( 'moodring-input' === $ours ? array( 'inline-size', 'vertical-align' ) : array() );
				// wp-admin gives a select in the bottom bar a 5px margin at the weight of the skin's own
				// rule, so on a screen, where wp-admin's rules load first, the skin's wins. Here they are last.
				$but = 'moodring-select' === $ours && str_contains( $kind, 'tablenav bottom' ) ? array( 'margin' ) : $but;
				$this->assert_drawn_the_same( $alone, $own, $its, $both, "$kind, $state", $but );
				if ( 'a' === $element->tagName ) {
					$this->assertSame( '16px', $both->value( $its, 'font-size' ), "$kind, $state: an arrow is 16px." );
				}
				if ( 'moodring-checkbox' === $ours ) {
					$mark = array( Stylesheet::node( '::before' ) );
					if ( in_array( 'checked', $on, true ) ) {
						$this->assert_drawn_the_same( $alone, array_merge( $own, $mark ), array_merge( $its, $mark ), $both, "$kind, $state, its mark" );
					}
				}
			}
		}
		$this->assertGreaterThanOrEqual( 9, count( $kinds ), implode( "\n", array_keys( $kinds ) ) );
	}

	/**
	 * In the list table the text fields and the selects alone change the size of their words at
	 * 782px: everything else, every mark on it and every word a cell holds, has one size on both
	 * sides, however a rule sets it, a token included. Read from the skin alone, since wp-admin
	 * changes sizes of its own there (decision 32, and review of pull request 49, follow-up 2).
	 */
	public function test_only_the_tables_fields_and_selects_change_size_at_782px(): void {
		$scope = Screen::scope( null );
		$small = Screen::sheet( 'alone', Screen::SMALL );
		$wide  = Screen::sheet( 'alone', Screen::WIDE );
		$read  = 0;
		foreach ( Screen::VERSIONS as $version ) {
			$changed = array();
			foreach ( Screen::tables( $version ) as $table => $form ) {
				foreach ( $form->elements() as $element ) {
					$path = Screen::path( $element, $scope );
					foreach ( array(
						''               => $path,
						', its ::before' => array_merge( $path, array( Stylesheet::node( '::before' ) ) ),
						', its ::after'  => array_merge( $path, array( Stylesheet::node( '::after' ) ) ),
					) as $mark => $at ) {
						if ( $small->inherited_value( $at, 'font-size' ) !== $wide->inherited_value( $at, 'font-size' ) ) {
							$type             = $element->getAttribute( 'type' );
							$kind             = 'option' === $element->tagName ? 'select' : $element->tagName . ( '' === $type ? '' : " $type" );
							$changed[ $kind ] = true;
							$this->assertContains( $kind, array( 'select', 'input search', 'input text' ), "$version, $table: {$element->tagName}.{$element->getAttribute( 'class' )}$mark has one size on both sides." );
						}
						++$read;
					}
				}
			}
			$this->assertCount( 3, $changed, 'The search field, the page field and the selects each change.' );
		}
		$this->assertGreaterThan( 1000, $read );
	}

	/**
	 * What the adapter may name of WordPress's is what WordPress prints for any list table. Every
	 * class in the copied markup is sorted: WordPress's own, a button's, or a name of the sample
	 * table's own, which the adapter may not name. So a class new to the markup has to be put on one
	 * side by hand (issue 6, "Answers", 1. Review of pull request 49, follow-up 6).
	 */
	public function test_every_class_in_the_copied_markup_is_wordpress_own_or_the_samples(): void {
		$this->assertSame( array(), array_values( array_intersect( Screen::SAMPLES_CLASSES, array_keys( Screen::wordpress_classes() ) ) ), 'No class is both.' );
		$sorted = array_values( array_unique( array_merge( Screen::WORDPRESS_CLASSES, Screen::SAMPLES_CLASSES, array( 'button' ) ) ) );
		sort( $sorted );
		$this->assertSame( $sorted, Screen::classes_in_the_markup() );
	}

	/**
	 * Every word WordPress and a product show in the skinned table passes 4.5:1 on what it sits on, in
	 * every scheme and with none, beside wp-admin's rules: the views, the bars, the headers, every
	 * cell and the message of an empty table. Each link's words are read in every state too, and each
	 * drawn icon passes 3:1 (spec, Accessibility. Issue 6, "Carried from MR-02's review").
	 *
	 * Left out: a word for screen readers, which is not shown; a paging button WordPress draws as
	 * disabled, whose gray it sets with !important; and an option, which the browser draws.
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_every_word_in_the_table_passes_4_5_to_1( string $version, string $side ): void {
		$css  = Screen::sheet( $version, $side );
		$read = 0;
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( Screen::tables( $version ) as $name => $form ) {
				foreach ( $form->elements() as $element ) {
					$own = false;
					foreach ( $element->childNodes as $child ) {
						$own = $own || ( XML_TEXT_NODE === $child->nodeType && '' !== trim( (string) $child->textContent ) );
					}
					$own = $own || 'current-page' === $element->getAttribute( 'class' ) || in_array( $element->getAttribute( 'type' ), array( 'search', 'submit' ), true );
					if ( ! $own || 'option' === $element->tagName || array() !== $form->all( 'ancestor-or-self::*[contains(@class, "screen-reader-text") or contains(@class, "disabled") or contains(@class, "column-actions")]', $element ) ) {
						continue;
					}
					$link = $form->all( 'ancestor-or-self::a | ancestor-or-self::button', $element )[0] ?? null;
					foreach ( null === $link ? array( 'at rest' => array() ) : Screen::STATES as $state => $states ) {
						$path  = Screen::path( $element, $scope, $link, $states );
						$color = $css->inherited_value( $path, 'color' );
						$what  = "$name: {$element->tagName}.{$element->getAttribute( 'class' )} \"" . Form::text( $element ) . "\", $state, " . ( $scheme ?? 'no scheme' );
						$this->assertNotNull( $color, "$what has a color." );
						$ratio = self::contrast( self::rgba( $color ), self::behind( $css, $path ) );
						$this->assertGreaterThanOrEqual( 4.5, $ratio, sprintf( '%s: %s is %.2f:1.', $what, $color, $ratio ) );
						++$read;
					}
				}
			}
		}
		$this->assertGreaterThan( 500, $read );
	}

	/**
	 * Everything in the skinned table that takes the focus shows Mood Ring's ring from the keyboard,
	 * 2px in the lead at step 600 and 2px off, beside wp-admin's rules, with none of wp-admin's focus
	 * shadow: the views, the search, the bars, each checkbox, the sortable headers, a row's title and
	 * actions, every button in a cell, and the button that shows a row's hidden columns (decisions 22
	 * and 27. Spec, Accessibility).
	 *
	 * @dataProvider screens
	 *
	 * @param string $version The version.
	 * @param string $side    The side of 782px.
	 */
	public function test_everything_that_takes_the_focus_shows_the_ring( string $version, string $side ): void {
		$form = Screen::table( $version );
		$seen = array();
		foreach ( array( null, 'method' ) as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( self::sheets( $version, $side ) as $sheet => $css ) {
				foreach ( $form->all( '//a[@href] | //button | //select | //input[not(@type="hidden")]' ) as $element ) {
					$path = Screen::path( $element, $scope, null, array( 'focus', 'focus-visible', '-moz-focusring' ) );
					$what = "{$element->tagName}.{$element->getAttribute( 'class' )} {$element->getAttribute( 'type' )}, $sheet";
					$ring = array();
					foreach ( array( 'outline-color', 'outline-style', 'outline-width', 'outline-offset' ) as $property ) {
						$ring[] = $css->value( $path, $property );
					}
					$this->assertSame( array( self::lead( $scheme, '600' ), 'solid', '2px', '2px' ), $ring, "$what: the ring." );
					$this->assertContains( $css->value( $path, 'box-shadow' ), array( null, 'none' ), "$what: no shadow of wp-admin's." );
					$mark = array_merge( $path, array( Stylesheet::node( '::before' ) ) );
					$this->assertContains( $css->value( $mark, 'box-shadow' ), array( null, 'none' ), "$what: none on its mark." );
					$seen[ $element->tagName ] = true;
				}
			}
		}
		$this->assertCount( 4, $seen );
	}

	/**
	 * The copies of wp-admin's rules hold what the tests above read them for, so an emptied or
	 * shortened one cannot pass them: alone, they stripe the rows, color a link's words on focus and
	 * hover, give the arrows their colors and swap them, hide a folded cell at 782px and below, and
	 * give a focused button a shadow.
	 *
	 * @dataProvider versions
	 *
	 * @param string $version The version.
	 */
	public function test_the_copies_of_wp_admins_list_table_rules_hold_what_is_read( string $version ): void {
		$small = Stylesheet::from_file( __DIR__ . "/Css/wp-admin-list-table/$version.css" );
		$wide  = $small->without_conditions();
		$scope = Screen::scope( null );
		$form  = Screen::table( $version );
		$at    = static fn ( string $query, string ...$states ): array => Screen::path( $form->all( $query )[0], $scope, null, array_values( $states ) );
		$this->assertNotNull( $wide->value( $at( '//tbody/tr[1]' ), 'background-color' ), 'It stripes an odd row.' );
		$this->assertNull( $wide->value( $at( '//tbody/tr[2]' ), 'background-color' ), 'It does not stripe an even one.' );
		$link = '//tbody/tr[1]//a[@class="row-title"]';
		$this->assertCount( 3, array_unique( array( $wide->value( $at( $link ), 'color' ), $wide->value( $at( $link, 'hover' ), 'color' ), $wide->value( $at( $link, 'focus' ), 'color' ) ) ) );
		$this->assertNotContains( $wide->value( $at( $link, 'focus' ), 'box-shadow' ), array( null, 'none' ) );
		$arrow = static fn ( string $order, string ...$states ): ?string => $wide->value( array_merge( Screen::path( $form->all( "//th[contains(@class, 'sorted')]//span[contains(concat(' ', @class, ' '), ' $order ')]" )[0], $scope, $form->all( '//th[contains(@class, "sorted")]' )[0], array_values( $states ) ), array( Stylesheet::node( '::before' ) ) ), 'color' );
		$this->assertNotSame( $arrow( 'asc' ), $arrow( 'desc' ) );
		$this->assertNotSame( $arrow( 'asc' ), $arrow( 'asc', 'hover' ) );
		$cell = '//tbody/tr[1]/td[contains(@class, "column-date")]';
		$this->assertSame( 'none', $small->value( $at( $cell ), 'display' ) );
		$this->assertNotSame( 'none', $wide->value( $at( $cell ), 'display' ) );
		$this->assertNotContains( $wide->value( $at( '//tbody/tr[1]//a[@class="button button-primary"]', 'focus' ), 'box-shadow' ), array( null, 'none' ) );
	}

	// The wizard's steps.

	/**
	 * What Page::steps() draws with the second of three steps current, parsed.
	 */
	private static function wizard(): Form {
		Form::load();
		ob_start();
		Page::steps(
			array(
				'details' => 'Details',
				'venue'   => 'Venue',
				'publish' => 'Publish',
			),
			array( 'step' => 'venue' )
		);
		return new Form( (string) ob_get_clean(), 'moodring' );
	}

	/**
	 * The words that say a step is done are in the page for a screen reader and are not shown: out
	 * of the flow, in a box 1px wide that is clipped and see-through, and nothing around them is display: none,
	 * visibility: hidden or skipped, which would hide them from a screen reader too. They stay whole, so
	 * a screen reader reads a word and
	 * not its letters (brief, fourth rule, added in drafting. Issue 6, "Answers",
	 * 3.2: as a notice names its status).
	 */
	public function test_the_word_done_is_hidden_from_sight_alone(): void {
		$form  = self::wizard();
		$words = $form->all( '//li//*[normalize-space(text())="Done:"]' );
		$this->assertCount( 1, $words );
		foreach ( array( Screen::SMALL, Screen::WIDE ) as $side ) {
			foreach ( array( 'alone', '6.6', '7.2.0' ) as $sheet ) {
				$css  = Screen::sheet( $sheet, $side );
				$path = Screen::path( $words[0], Screen::scope( null ) );
				for ( $depth = count( $path ); $depth > 0; $depth-- ) {
					$at = array_slice( $path, 0, $depth );
					$this->assertNotSame( 'none', $css->value( $at, 'display' ) );
					$this->assertContains( $css->value( $at, 'visibility' ), array( null, 'visible' ) );
					$this->assertContains( $css->value( $at, 'content-visibility' ), array( null, 'visible' ) );
				}
				$this->assertSame( 'absolute', $css->value( $path, 'position' ) );
				$this->assertSame( 'hidden', $css->value( $path, 'overflow' ) );
				$this->assertSame( '0', $css->value( $path, 'opacity' ) );
				$this->assertSame( '1px', self::last( $css, $path, 'inline-size', 'width' ), 'It takes no room.' );
				foreach ( array( $path, array_merge( array_slice( $path, 0, 2 ), array( Stylesheet::node( 'div', array( 'acme' ) ) ), array_slice( $path, 2 ) ) ) as $at ) {
					$this->assertSame( 'normal', self::last( $css, $at, 'overflow-wrap', 'word-wrap' ), 'It says so itself, so it is one word whatever is around it.' );
					$this->assertContains( $css->inherited_value( $at, 'word-break' ), array( null, 'normal' ) );
				}

				// It is hidden as a notice's status word is, property for property.
				ob_start();
				Page::notice( 'info', 'Saved' );
				$notice = new Form( (string) ob_get_clean(), 'moodring' );
				$theirs = Screen::path( $notice->all( '//*[normalize-space(text())="Information:"]' )[0], Screen::scope( null ) );
				$this->assert_drawn_the_same( Screen::sheet( 'alone', $side ), $theirs, $path, null, 'The word' );
			}
		}
	}

	/**
	 * The current step has the lead fill on its number, with white on it, and a bold label. A done
	 * step's mark is in the lead, and a step still to come has its number in gray-50 and a label that
	 * is not bold, as a done one's is not. So the three differ by more than a color: by a fill and
	 * weight, by a mark, and by neither. In every scheme and with none, beside wp-admin's rules
	 * (issue 6, "Answers", 3.2, and "Questions after the build").
	 */
	public function test_each_step_looks_like_its_state(): void {
		$form   = self::wizard();
		$items  = $form->all( '//li' );
		$marker = static fn ( DOMElement $item ): DOMElement => $form->all( './/*[@aria-hidden="true"]', $item )[0];
		$label  = static fn ( DOMElement $item, string $words ): DOMElement => $form->all( ".//*[normalize-space(text())='$words']", $item )[0];
		foreach ( self::schemes() as $scheme ) {
			$scope = Screen::scope( $scheme );
			foreach ( array( Screen::SMALL, Screen::WIDE ) as $side ) {
				foreach ( array( 'alone', '6.6', '7.2.0' ) as $sheet ) {
					$css  = Screen::sheet( $sheet, $side );
					$what = "$sheet, $side, " . ( $scheme ?? 'no scheme' );
					$at   = static fn ( DOMElement $e ): array => Screen::path( $e, $scope );

					$current = $at( $marker( $items[1] ) );
					$this->assertSame( self::lead( $scheme, '600' ), $css->value( $current, 'background-color' ), "$what: the current step's fill." );
					$this->assertSame( '#ffffff', $css->inherited_value( $current, 'color' ), "$what: the current step's number." );

					$drawing = $form->all( './/*[local-name()="svg"]', $items[0] )[0];
					$this->assertSame( self::lead( $scheme, '600' ), $css->inherited_value( $at( $drawing ), 'color' ), "$what: the done step's mark." );
					$this->assertNotSame( self::lead( $scheme, '600' ), $css->value( $at( $marker( $items[0] ) ), 'background-color' ), "$what: a done step has no fill." );

					$this->assertSame( self::gray( '50' ), $css->inherited_value( $at( $marker( $items[2] ) ), 'color' ), "$what: a number still to come." );
					$this->assertNotSame( self::lead( $scheme, '600' ), $css->value( $at( $marker( $items[2] ) ), 'background-color' ), "$what: no fill." );

					foreach ( $items as $item ) {
						$edge = $at( $marker( $item ) );
						$this->assertSame( array( '1px', 'solid' ), array( $css->value( $edge, 'border-width' ), $css->value( $edge, 'border-style' ) ), "$what: a marker has a real border, which forced colors keep." );
					}

					$weights = array();
					foreach ( array( 'Details', 'Venue', 'Publish' ) as $i => $words ) {
						$path      = $at( $label( $items[ $i ], $words ) );
						$weights[] = $css->inherited_value( $path, 'font-weight' ) ?? '400';
						$this->assertNull( self::why_it_is_hidden( $css, $path ), "$what: $words is shown." );
						foreach ( array( '#ffffff', self::gray( '2' ) ) as $page ) {
							$ratio = self::contrast( self::rgba( (string) $css->inherited_value( $path, 'color' ) ), self::rgba( $page ) );
							$this->assertGreaterThanOrEqual( 4.5, $ratio, "$what: $words on $page." );
						}
					}
					$this->assertSame( array( '400', '600', '400' ), $weights, $what );
				}
			}
		}
	}

	/**
	 * A step's marker is a 24 pixel square, done, current or still to come: at least 24 along and
	 * across, its border within them, in a box that takes a size, with nothing that makes it another
	 * size (review of pull request 49, follow-up 5; the size is the one Rob judged from the preview).
	 * Whether what it holds fits inside them is for a browser to show.
	 */
	public function test_a_steps_marker_is_24_pixels_square(): void {
		$form  = self::wizard();
		$items = $form->all( '//li' );
		$this->assertCount( 3, $items );
		foreach ( array( Screen::SMALL, Screen::WIDE ) as $side ) {
			foreach ( array( 'alone', '6.6', '7.2.0' ) as $sheet ) {
				$css = Screen::sheet( $sheet, $side );
				foreach ( $items as $at => $item ) {
					$path = Screen::path( $form->all( './/*[@aria-hidden="true"]', $item )[0], Screen::scope( null ) );
					$what = "step $at, $sheet, $side";
					$this->assertSame( 24.0, self::px( self::last( $css, $path, 'min-inline-size', 'min-width' ) ), "$what: at least 24 pixels wide." );
					$this->assertSame( 24.0, self::px( self::last( $css, $path, 'min-block-size', 'min-height' ) ), "$what: at least 24 pixels tall." );
					$this->assertSame( 'border-box', $css->value( $path, 'box-sizing' ), "$what: its border is within them." );
					$this->assertContains( $css->value( $path, 'display' ), array( 'flex', 'inline-flex', 'grid', 'inline-grid', 'block', 'inline-block' ), "$what: a box that takes a size." );
					foreach ( array( array( 'inline-size', 'width' ), array( 'block-size', 'height' ), array( 'max-inline-size', 'max-width' ), array( 'max-block-size', 'max-height' ) ) as $size ) {
						$this->assertContains( self::last( $css, $path, ...$size ), array( null, 'auto', 'none', '24px' ), "$what: {$size[0]}." );
					}
					$this->assertContains( self::last( $css, $path, 'flex', 'flex-grow' ), array( null, 'none', '0', '0 0 auto' ), "$what: it does not grow along its step." );
					foreach ( array( 'transform', 'scale', 'zoom' ) as $other ) {
						$this->assertContains( $css->value( $path, $other ), array( null, 'none', '1' ), "$what: $other." );
					}
				}
			}
		}
	}

	/**
	 * The steps wrap onto more lines, so they fit a page 320 pixels wide, with no width condition: no
	 * part of them is wider than its line, and nothing keeps their row on one line (spec,
	 * Accessibility: reflow. AGENTS.md rule 15).
	 */
	public function test_the_steps_and_the_row_actions_wrap(): void {
		$css  = Screen::sheet( 'alone', Screen::WIDE );
		$rows = array(
			array( self::wizard(), '//ol' ),
			array( new Form( Page::get_row_actions( array( array( 'label' => 'Edit', 'url' => '#x' ) ) ), 'moodring' ), '//ul' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing -- One action.
		);
		foreach ( $rows as [ $form, $query ] ) {
			$list = Screen::path( $form->all( $query )[0], Screen::scope( null ) );
			$this->assertSame( 'flex', $css->value( $list, 'display' ) );
			$this->assertMatchesRegularExpression( '/(?<!no)wrap/', (string) self::last( $css, $list, 'flex-wrap', 'flex-flow' ) );
			$this->assertSame( array( '0' ), array_values( array_unique( self::sides_of( $css, $list, 'padding' ) ) ), 'No room is kept for a list\'s markers.' );
			$this->assertStringContainsString( 'none', (string) self::last( $css, $list, 'list-style', 'list-style-type' ) );
			foreach ( $form->elements() as $element ) {
				$path = Screen::path( $element, Screen::scope( null ) );
				foreach ( array( 'min-inline-size', 'min-width', 'inline-size', 'width' ) as $property ) {
					$value = $css->value( $path, $property );
					$this->assertTrue( in_array( $value, array( null, 'auto', '0', '100%' ), true ) || ( self::px( $value ) ?? 999.0 ) <= 48.0, "{$element->tagName}: $property is $value." );
				}
			}
		}
	}
}
