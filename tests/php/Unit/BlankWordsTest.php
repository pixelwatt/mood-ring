<?php
/**
 * Tests for what counts as blank words: white space as Unicode defines it, and NUL, tested in one
 * place and used by every helper and the native renderer (issue 36. Decision 34).
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use InvalidArgumentException;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\Markup;
use MoodRing\V1\NativeRenderer;
use MoodRing\V1\Page;
use MoodRing\V1\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Blank words, in the one test and in every place a helper takes words.
 */
final class BlankWordsTest extends TestCase {

	/**
	 * Unicode's White_Space property, from PropList.txt, written out: U+0009 to U+000D, U+0020,
	 * U+0085, U+00A0, U+1680, U+2000 to U+200A, U+2028, U+2029, U+202F, U+205F and U+3000.
	 */
	private const WHITE_SPACE = array(
		0x0009,
		0x000A,
		0x000B,
		0x000C,
		0x000D,
		0x0020,
		0x0085,
		0x00A0,
		0x1680,
		0x2000,
		0x2001,
		0x2002,
		0x2003,
		0x2004,
		0x2005,
		0x2006,
		0x2007,
		0x2008,
		0x2009,
		0x200A,
		0x2028,
		0x2029,
		0x202F,
		0x205F,
		0x3000,
	);

	/**
	 * Characters that are invisible, or nearly, but are not white space: the three the issue
	 * names, U+180E, which PCRE's \s counts and Unicode does not, and the joiners and word joiner.
	 */
	private const INVISIBLE = array(
		'a zero-width space'          => "\u{200B}",
		'a byte order mark'           => "\u{FEFF}",
		'a soft hyphen'               => "\u{00AD}",
		'a Mongolian vowel separator' => "\u{180E}",
		'a zero-width joiner'         => "\u{200D}",
		'a word joiner'               => "\u{2060}",
	);

	/**
	 * The six characters trim() strips.
	 */
	private const TRIMMED = array( ' ', "\t", "\n", "\r", "\0", "\x0B" );

	private const URL = 'https://example.test/wp-admin/admin.php?page=example';

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * Every white space character, in order, as one string.
	 */
	public static function every_white_space(): string {
		return implode( '', array_map( static fn ( int $cp ): string => (string) mb_chr( $cp, 'UTF-8' ), self::WHITE_SPACE ) );
	}

	/**
	 * The test's own reading of the rule, apart from the code's: empty, or nothing but white space
	 * as Unicode defines it and NUL. Words that are not valid UTF-8 are judged with trim().
	 *
	 * @param string $words The words.
	 */
	public static function is_blank( string $words ): bool {
		if ( ! mb_check_encoding( $words, 'UTF-8' ) ) {
			return '' === trim( $words );
		}
		$allowed = array_merge( array( 0 ), self::WHITE_SPACE );
		foreach ( mb_str_split( $words, 1, 'UTF-8' ) as $char ) {
			if ( ! in_array( mb_ord( $char, 'UTF-8' ), $allowed, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * What a callable prints.
	 *
	 * @param callable $draw What draws.
	 */
	private static function printed( callable $draw ): string {
		ob_start();
		try {
			$draw();
		} finally {
			$html = (string) ob_get_clean();
		}
		return (string) preg_replace( '/moodring-section-\d+/', 'moodring-section-N', $html );
	}

	/**
	 * A schema of one section and one field, with the field's and the section's keys given.
	 *
	 * @param array<string, mixed> $field   Keys for the field.
	 * @param array<string, mixed> $section Keys for the section.
	 */
	private static function one_field( array $field = array(), array $section = array() ): Schema {
		return new Schema(
			array(
				'sections' => array(
					'main' => array_merge(
						array(
							'label'  => 'Main',
							'fields' => array( 'f_text' => array_merge( array( 'label' => 'Text' ), $field ) ),
						),
						$section
					),
				),
			)
		);
	}

	/**
	 * Draws a schema with the native renderer.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $args   The render() arguments.
	 */
	private static function rendered( Schema $schema, array $args = array() ): string {
		return self::printed(
			static function () use ( $schema, $args ): void {
				( new NativeRenderer() )->render( $schema, $args );
			}
		);
	}

	/**
	 * Every place a helper or the native renderer takes words. Each draws the words it is given and
	 * returns what was printed. A place that requires words throws when they are blank; any other
	 * draws blank words as it draws none, which is what it draws for ''. An address is passed
	 * through esc_url(), so the words are not printed as they were given.
	 *
	 * A button's value is not among them: an empty or blank one is sent, and is not none (issue 57,
	 * "Answers", 5). ButtonTest holds it.
	 *
	 * @return array<string, array{draw: callable(string): string, required: bool, address: bool}>
	 */
	private static function places(): array {
		$fields  = array_keys( SchemaTest::every_type() );
		$every   = static function ( array $extra ): Schema {
			return SchemaTest::flat( array_map( static fn ( array $field ): array => $field + $extra, SchemaTest::every_type() ) );
		};
		$header  = static fn ( array $args ): string => self::printed(
			static function () use ( $args ): void {
				Page::header( $args + array( 'title' => 'Example settings' ) );
			}
		);
		$row     = static fn ( array $args ): string => self::printed(
			static function () use ( $args ): void {
				Page::status_table(
					array(
						$args + array(
							'label'  => 'Cron',
							'status' => 'warning',
							'value'  => 'Late',
							'note'   => 'Every hour',
						),
					)
				);
			}
		);
		$section = static fn ( array $args ): string => self::printed(
			static function () use ( $args ): void {
				Page::section(
					$args + array(
						'title'       => 'Main',
						'description' => 'About it',
					),
					static function (): void {
						echo '<p class="probe">Body</p>';
					}
				);
			}
		);
		$tabs    = static fn ( $given, array $args ): string => self::printed(
			static function () use ( $given, $args ): void {
				Page::tabs( $given, $args + array( 'url' => self::URL ) );
			}
		);
		$actions = static fn ( array $action ): string => Page::get_row_actions(
			array(
				'edit' => $action + array(
					'label' => 'Edit',
					'url'   => self::URL,
				),
			)
		);
		$button  = static fn ( array $args ): string => Page::get_button( $args + array( 'label' => 'Approve' ) );
		$link    = static fn ( array $args ): string => $button( $args + array( 'url' => self::URL ) );
		$steps   = static fn ( array $given, array $args ): string => self::printed(
			static function () use ( $given, $args ): void {
				Page::steps( $given, $args );
			}
		);
		$place   = static fn ( callable $draw, bool $required = false, bool $address = false ): array => array(
			'draw'     => $draw,
			'required' => $required,
			'address'  => $address,
		);

		$out = array(
			"a notice's message"             => $place(
				static fn ( string $w ): string => self::printed(
					static function () use ( $w ): void {
						Page::notice( 'info', $w );
					}
				)
			),
			"a dismissible notice's message" => $place(
				static fn ( string $w ): string => self::printed(
					static function () use ( $w ): void {
						Page::notice( 'error', $w, array( 'dismissible' => true ) );
					}
				)
			),
			"a badge's words"                => $place(
				static fn ( string $w ): string => self::printed(
					static function () use ( $w ): void {
						Page::badge( 'success', $w );
					}
				)
			),
			'get_badge()'                    => $place( static fn ( string $w ): string => Page::get_badge( 'warning', $w ) ),
			"a section's title"              => $place( static fn ( string $w ): string => $section( array( 'title' => $w ) ) ),
			"a section's description"        => $place( static fn ( string $w ): string => $section( array( 'description' => $w ) ) ),
			"a header's title"               => $place( static fn ( string $w ): string => $header( array( 'title' => $w ) ), true ),
			"a header's version"             => $place( static fn ( string $w ): string => $header( array( 'version' => $w ) ) ),
			"a header's logo_alt"            => $place(
				static fn ( string $w ): string => $header(
					array(
						'logo'     => 'https://example.test/logo.svg',
						'logo_alt' => $w,
					)
				)
			),
			"a header's logo"                => $place( static fn ( string $w ): string => $header( array( 'logo' => $w ) ), false, true ),
			"the tabs' label"                => $place( static fn ( string $w ): string => $tabs( SchemaTest::tabbed(), array( 'label' => $w ) ) ),
			"the tabs' url"                  => $place( static fn ( string $w ): string => $tabs( SchemaTest::tabbed(), array( 'url' => $w ) ), true, true ),
			"a tab's label in a list"        => $place(
				static fn ( string $w ): string => $tabs(
					array(
						'general' => 'General',
						'other'   => $w,
					),
					array()
				),
				true
			),
			"a tab's label in a schema"      => $place(
				static fn ( string $w ): string => $tabs(
					new Schema(
						array(
							'tabs' => array(
								'general' => array(
									'label'    => 'General',
									'sections' => array(),
								),
								'other'   => array(
									'label'    => $w,
									'sections' => array(),
								),
							),
						)
					),
					array()
				),
				true
			),
			"a row action's label"           => $place( static fn ( string $w ): string => $actions( array( 'label' => $w ) ), true ),
			"a row action's url"             => $place( static fn ( string $w ): string => $actions( array( 'url' => $w ) ), false, true ),
			"a row action's accessible_name" => $place( static fn ( string $w ): string => $actions( array( 'accessible_name' => $w ) ) ),
			"a button's label"               => $place( static fn ( string $w ): string => Page::get_button( array( 'label' => $w ) ), true ),
			"a linked button's label"        => $place( static fn ( string $w ): string => $link( array( 'label' => $w ) ), true ),
			"a linked button's url"          => $place( static fn ( string $w ): string => $link( array( 'url' => $w ) ), false, true ),
			"a button's accessible_name"     => $place( static fn ( string $w ): string => $button( array( 'accessible_name' => $w ) ) ),
			'its accessible_name on a link'  => $place( static fn ( string $w ): string => $link( array( 'accessible_name' => $w ) ) ),
			"a button's name"                => $place( static fn ( string $w ): string => $button( array( 'name' => $w ) ), true ),
			"the steps' label"               => $place( static fn ( string $w ): string => $steps( array( 'details' => 'Details' ), array( 'label' => $w ) ) ),
			"a step's label in a list"       => $place(
				static fn ( string $w ): string => $steps(
					array(
						'details' => 'Details',
						'other'   => $w,
					),
					array()
				),
				true
			),
			"a status row's label"           => $place( static fn ( string $w ): string => $row( array( 'label' => $w ) ) ),
			"a status row's value"           => $place( static fn ( string $w ): string => $row( array( 'value' => $w ) ) ),
			"a status row's note"            => $place( static fn ( string $w ): string => $row( array( 'note' => $w ) ) ),
			"a schema section's label"       => $place( static fn ( string $w ): string => self::rendered( self::one_field( array(), array( 'label' => $w ) ) ) ),
			"a schema section's description" => $place( static fn ( string $w ): string => self::rendered( self::one_field( array(), array( 'description' => $w ) ) ) ),
			"a field's label"                => $place( static fn ( string $w ): string => self::rendered( self::one_field( array( 'label' => $w ) ) ), true ),
			"a field's description"          => $place( static fn ( string $w ): string => self::rendered( $every( array( 'description' => $w ) ) ) ),
			"a field's placeholder"          => $place(
				static fn ( string $w ): string => self::rendered( $every( array( 'placeholder' => $w ) ) )
			),
			'an error'                       => $place( static fn ( string $w ): string => self::rendered( $every( array() ), array( 'errors' => array_fill_keys( $fields, $w ) ) ) ),
			'inherited words'                => $place( static fn ( string $w ): string => self::rendered( $every( array() ), array( 'inherited' => array_fill_keys( $fields, $w ) ) ) ),
			"an inheritable box's label"     => $place( static fn ( string $w ): string => self::rendered( $every( array() ), array( 'inheritable' => array_fill_keys( $fields, $w ) ) ) ),
		);
		foreach ( array( 'select', 'multiselect', 'radio', 'pills' ) as $type ) {
			$out[ "a choice's label in a $type" ] = $place(
				static fn ( string $w ): string => self::rendered(
					SchemaTest::flat(
						array(
							'pick' => array(
								'type'    => $type,
								'label'   => 'Pick',
								'options' => array(
									'a' => $w,
									'b' => 'Banana',
								),
							),
						)
					)
				)
			);
		}
		return $out;
	}

	/**
	 * Draws words in a place, and says what it threw, if anything.
	 *
	 * @param array{draw: callable(string): string, required: bool, address: bool} $place The place.
	 * @param string                                                               $words The words.
	 * @return array{0: string, 1: ?\Throwable}
	 */
	private static function attempt( array $place, string $words ): array {
		try {
			return array( ( $place['draw'] )( $words ), null );
		} catch ( \Throwable $e ) {
			return array( '', $e );
		}
	}

	// The one test.

	/**
	 * Words are blank when they hold nothing but white space as Unicode defines it, and NUL, and
	 * every other character is words, alone and among spaces. Read over every code point, so a
	 * character added to the set or taken from it, at the edge of a range or anywhere else, fails
	 * (issue 36, "Settled", 1 and 2, and "Settled after the build", 1 and 2. Decision 34).
	 */
	public function test_only_white_space_as_unicode_defines_it_and_nul_are_blank(): void {
		$blank   = array_flip( array_merge( array( 0 ), self::WHITE_SPACE ) );
		$wrong   = array();
		$between = array();
		for ( $cp = 0; $cp <= 0x10FFFF; $cp++ ) {
			if ( $cp >= 0xD800 && $cp <= 0xDFFF ) {
				continue;
			}
			$char = (string) mb_chr( $cp, 'UTF-8' );
			$want = isset( $blank[ $cp ] );
			if ( Markup::blank( $char ) !== $want ) {
				$wrong[] = sprintf( 'U+%04X', $cp );
			}
			if ( Markup::blank( " \u{00A0}" . $char . "\u{3000}\t" ) !== $want ) {
				$between[] = sprintf( 'U+%04X', $cp );
			}
		}
		$this->assertSame( array(), $wrong, 'Each character alone is blank exactly when it is white space or NUL.' );
		$this->assertSame( array(), $between, 'Each character among spaces is blank exactly when it is white space or NUL.' );
		$this->assertTrue( Markup::blank( '' ), 'Empty words are blank.' );
		$this->assertTrue( Markup::blank( self::every_white_space() . "\0" ), 'All of them at once are blank.' );
	}

	/**
	 * The test's own list of white space is Unicode's: ICU's White_Space property names the same
	 * characters, so the test above holds the code to the standard and not to a typing slip.
	 */
	public function test_the_list_of_white_space_is_unicodes(): void {
		if ( ! class_exists( \IntlChar::class ) ) {
			$this->markTestSkipped( 'The intl extension is not loaded.' );
		}
		$icu = array();
		for ( $cp = 0; $cp <= 0x10FFFF; $cp++ ) {
			if ( \IntlChar::isUWhiteSpace( $cp ) ) {
				$icu[] = $cp;
			}
		}
		$this->assertSame( self::WHITE_SPACE, $icu );
	}

	/**
	 * The rule only adds to what trim() counted as blank: every string of one, two or three of the
	 * six characters trim() strips is still blank, NUL among them (issue 36, "Settled after the
	 * build", 1).
	 */
	public function test_everything_trim_counted_as_blank_is_still_blank(): void {
		$strings = array( '' );
		$all     = array();
		for ( $length = 1; $length <= 3; $length++ ) {
			$longer = array();
			foreach ( $strings as $start ) {
				foreach ( self::TRIMMED as $char ) {
					$longer[] = $start . $char;
				}
			}
			$strings = $longer;
			$all     = array_merge( $all, $longer );
		}
		$this->assertCount( 6 + 36 + 216, $all );
		$not = array_values( array_filter( $all, static fn ( string $s ): bool => ! Markup::blank( $s ) ) );
		$this->assertSame( array(), array_map( 'bin2hex', $not ) );
	}

	/**
	 * Words that are not valid UTF-8.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function not_utf8(): array {
		return array(
			'a lone byte A0, a no-break space in Latin-1' => array( "\xA0" ),
			'byte A0 among spaces'                        => array( " \xA0\t" ),
			'a lone byte 85, a next line in Latin-1'      => array( "\x85" ),
			'a byte FF'                                   => array( "\xFF" ),
			'a continuation byte alone'                   => array( "\x80" ),
			'a no-break space cut short'                  => array( "\xC2" ),
			'an ideographic space cut short'              => array( "\xE3\x80" ),
			'an overlong space'                           => array( "\xC0\xA0" ),
			'a surrogate'                                 => array( "\xED\xA0\x80" ),
			'a no-break space and a bad byte'             => array( "\u{00A0}\xFF\u{3000}" ),
			'ASCII spaces and a NUL around a bad byte'    => array( " \0\xFE\n" ),
		);
	}

	/**
	 * Words that are not valid UTF-8 are judged with trim(), as before: a byte that is not valid
	 * UTF-8 is never one trim() strips, so such words are never blank, even where the bytes would
	 * be white space in another encoding or once repaired (issue 36, "Settled", 3).
	 *
	 * @dataProvider not_utf8
	 *
	 * @param string $words The words.
	 */
	public function test_words_that_are_not_valid_utf8_are_judged_with_trim( string $words ): void {
		$this->assertFalse( mb_check_encoding( $words, 'UTF-8' ), 'The case is not valid UTF-8.' );
		$this->assertSame( '' === trim( $words ), Markup::blank( $words ) );
		$this->assertFalse( Markup::blank( $words ) );
	}

	/**
	 * One test of blankness, in one place: across every file under src/, a function that trims or
	 * asks whether words are spaces is called only in Markup::blank() and where the native
	 * renderer reads a submitted number, which judges no words. Read over every call, so a helper
	 * that judges words another way fails (issue 36, "Settled", 4, and "To build", 1).
	 */
	public function test_no_helper_judges_words_but_through_the_one_test(): void {
		$judges  = array( 'trim', 'ltrim', 'rtrim', 'mb_trim', 'mb_ltrim', 'mb_rtrim', 'ctype_space', 'chop' );
		$allowed = array( 'Markup::blank', 'NativeRenderer::number' );
		$found   = array();
		$files   = (array) glob( dirname( __DIR__, 3 ) . '/src/*.php' );
		$this->assertNotSame( array(), $files );
		foreach ( $files as $file ) {
			$class  = basename( (string) $file, '.php' );
			$tokens = array_values(
				array_filter(
					token_get_all( (string) file_get_contents( (string) $file ) ),
					static fn ( $t ): bool => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
				)
			);
			$in     = '';
			foreach ( $tokens as $i => $token ) {
				if ( ! is_array( $token ) ) {
					continue;
				}
				if ( T_FUNCTION === $token[0] && is_array( $tokens[ $i + 1 ] ?? null ) && T_STRING === $tokens[ $i + 1 ][0] ) {
					$in = $tokens[ $i + 1 ][1];
				}
				$name = strtolower( ltrim( $token[1], '\\' ) );
				if ( in_array( $token[0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) && in_array( $name, $judges, true ) && '(' === ( $tokens[ $i + 1 ] ?? null ) ) {
					$where = $class . '::' . $in;
					if ( ! in_array( $where, $allowed, true ) ) {
						$found[] = "$name() in $where, line {$token[2]}";
					}
				}
			}
		}
		$this->assertSame( array(), $found );
	}

	// Every place a helper takes words.

	/**
	 * The stand-in for every place can fail: each one draws words apart from none, so a place
	 * that ignored its words could not pass the tests below.
	 */
	public function test_each_place_draws_words_apart_from_none(): void {
		foreach ( self::places() as $name => $place ) {
			[ $words, $threw ] = self::attempt( $place, 'Fourteen' );
			$this->assertNull( $threw, "$name takes words." );
			if ( ! $place['required'] ) {
				$this->assertNotSame( ( $place['draw'] )( '' ), $words, "$name draws words apart from none." );
			}
			if ( ! $place['address'] ) {
				$this->assertStringContainsString( 'Fourteen', $words, "$name prints its words." );
			}
		}
	}

	/**
	 * In every place a helper takes words, blank words are none: where words are required they are
	 * refused, as empty words are, and anywhere else they draw what empty words draw (issue 36,
	 * "To test", 2, and "Settled after the build", 2. Decision 34).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_blank_words_are_none_in_every_place( string $blank ): void {
		$this->assertTrue( self::is_blank( $blank ), 'The case is blank by the rule.' );
		foreach ( self::places() as $name => $place ) {
			if ( $place['required'] ) {
				foreach ( array( '', $blank ) as $words ) {
					[ , $threw ] = self::attempt( $place, $words );
					$this->assertInstanceOf( InvalidArgumentException::class, $threw, "$name refuses " . (string) json_encode( $words ) . '.' );
				}
				continue;
			}
			$this->assertSame( ( $place['draw'] )( '' ), ( $place['draw'] )( $blank ), "$name draws blank words as none." );
		}
	}

	/**
	 * Blank words, as the other tests of a helper's blank words take them, and a NUL, which those
	 * tests cannot read because DOM's parser stops at one (issue 36, "Settled after the build", 1).
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function blanks(): array {
		return PageTest::blanks() + array(
			'a NUL'                         => array( "\0" ),
			'NULs among Unicode spaces'     => array( "\u{3000}\0\u{00A0}\0" ),
			'a NUL among every white space' => array( self::every_white_space() . "\0" ),
		);
	}

	/**
	 * Words that hold an invisible character that is not white space, alone or among spaces.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function invisibles(): array {
		$out = array();
		foreach ( self::INVISIBLE as $name => $char ) {
			$out[ "$name alone" ]                   = array( $char );
			$out[ "$name among Unicode spaces" ]    = array( " \u{00A0}" . $char . "\u{3000}\n" );
			$out[ "$name among every white space" ] = array( self::every_white_space() . $char . "\0" );
		}
		return $out;
	}

	/**
	 * Words that hold a zero-width space, a byte order mark, a soft hyphen or another invisible
	 * character that is not white space are words in every place: they are drawn, printed as they
	 * were given, and never refused (issue 36, "Settled", 2, and "To test", 3).
	 *
	 * @dataProvider invisibles
	 *
	 * @param string $words The words.
	 */
	public function test_an_invisible_character_that_is_not_white_space_is_drawn_in_every_place( string $words ): void {
		$this->assertFalse( self::is_blank( $words ), 'The case is words by the rule.' );
		$this->assert_words_in_every_place( $words, true );
	}

	/**
	 * Words that are not valid UTF-8 are words in every place: drawn, and never refused (issue 36,
	 * "Settled", 3, and "To test", 4). What they are printed as is the escaping function's choice,
	 * so only that something is drawn is read here.
	 *
	 * @dataProvider not_utf8
	 *
	 * @param string $words The words.
	 */
	public function test_words_that_are_not_valid_utf8_are_drawn_in_every_place( string $words ): void {
		$this->assert_words_in_every_place( $words, false );
	}

	/**
	 * Words with white space at their ends.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function padded(): array {
		return array(
			'Unicode spaces at each end'      => array( "\u{00A0}\u{3000}Late\u{2003}\u{00A0}" ),
			'a mix with ASCII spaces'         => array( " \u{00A0}\tLate now \u{3000}\n" ),
			'every white space at each end'   => array( self::every_white_space() . 'Late' . self::every_white_space() ),
			'a NUL and a form feed at an end' => array( "Late\f\0" ),
		);
	}

	/**
	 * Words that are not blank are printed whole, with the white space at their ends, in every
	 * place that prints words (issue 36, "Settled", 4, and "To test", 5).
	 *
	 * @dataProvider padded
	 *
	 * @param string $words The words.
	 */
	public function test_words_with_white_space_at_their_ends_are_printed_whole_in_every_place( string $words ): void {
		$this->assert_words_in_every_place( $words, true );
	}

	/**
	 * Words are drawn in every place: not refused, drawn apart from none, and, where they are not
	 * an address and are asked to be, printed as given once escaped.
	 *
	 * @param string $words The words.
	 * @param bool   $whole Whether the escaped words must be in what is printed.
	 */
	private function assert_words_in_every_place( string $words, bool $whole ): void {
		foreach ( self::places() as $name => $place ) {
			[ $html, $threw ] = self::attempt( $place, $words );
			$this->assertNull( $threw, "$name does not refuse " . (string) json_encode( bin2hex( $words ) ) . '.' );
			if ( ! $place['required'] ) {
				$this->assertNotSame( ( $place['draw'] )( '' ), $html, "$name draws the words apart from none." );
			}
			if ( $whole && ! $place['address'] ) {
				$this->assertStringContainsString( esc_html( $words ), $html, "$name prints the words whole." );
			}
		}
	}

	/**
	 * Reading a form judges an inheritable label by the same test as drawing it: a blank label
	 * gives no flag, and a label of an invisible character that is not white space, or of bytes
	 * that are not valid UTF-8, gives one, so the flags read are the boxes drawn (issue 36, "To
	 * build", 1. Decision 34).
	 */
	public function test_reading_judges_an_inheritable_label_as_drawing_does(): void {
		$schema = SchemaTest::flat( SchemaTest::every_type() );
		$fields = array_keys( SchemaTest::every_type() );
		$sent   = array(
			'moodring' => array(
				'_tab'     => '',
				'_inherit' => array_fill_keys( $fields, '1' ),
			),
		);
		$cases  = array_merge(
			array_fill_keys( array_keys( self::blanks() ), false ),
			array_fill_keys( array_keys( self::invisibles() ), true ),
			array_fill_keys( array_keys( self::not_utf8() ), true )
		);
		$words  = array_merge( self::blanks(), self::invisibles(), self::not_utf8() );
		foreach ( $cases as $case => $flag ) {
			$label = $words[ $case ][0];
			$args  = array( 'inheritable' => array( 'f_text' => $label ) );
			$read  = ( new NativeRenderer() )->read( $schema, $sent, $args );
			$this->assertSame( $flag ? array( 'f_text' ) : array(), array_keys( $read['inherit'] ), "$case: the flags read." );
			$boxes = substr_count( self::rendered( $schema, $args ), '[_inherit]' );
			$this->assertSame( $flag ? 1 : 0, $boxes, "$case: the boxes drawn." );
		}
	}
}
