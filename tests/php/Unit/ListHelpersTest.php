<?php
/**
 * Tests that hold the helpers a list and a wizard use to brief MR-06 (issue 6), and to what was
 * settled on it: "Answers", "Answers after the build", "Answers to the two questions" and "Settled
 * after the review of #49".
 *
 * They read the markup, parsed as a browser reads it. What the stylesheet does with it is held in
 * ListTableStylesTest, and what only a browser can show waits for MR-08, as the pull request names.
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
use MoodRing\V1\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Brief MR-06: Page::list_table(), Page::get_row_actions() and Page::steps().
 */
final class ListHelpersTest extends TestCase {

	private const URL = 'https://example.test/wp-admin/post.php?post=1&action=edit';

	/**
	 * Words with markup, quotes and a format in them.
	 */
	private const HOSTILE = '%s <b class="x">"quoted"</b> \'single\' & <script>alert(1)</script> " onmouseover="alert(2)';

	/**
	 * Three steps, by id.
	 */
	private const STEPS = array(
		'details' => 'Details',
		'venue'   => 'Venue',
		'publish' => 'Publish',
	);

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * What a call prints.
	 *
	 * @param callable $draw The call.
	 */
	private static function printed( callable $draw ): string {
		ob_start();
		try {
			$draw();
		} finally {
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	/**
	 * What Page::steps() prints, parsed.
	 *
	 * @param Schema|array<int|string, mixed> $steps The steps.
	 * @param array<string, mixed>            $args  The arguments.
	 */
	private static function steps( Schema|array $steps, array $args = array() ): Form {
		return new Form(
			self::printed(
				static function () use ( $steps, $args ): void {
					Page::steps( $steps, $args );
				}
			),
			'moodring'
		);
	}

	/**
	 * What Page::get_row_actions() returns, parsed.
	 *
	 * @param array<int|string, mixed> $actions The actions.
	 */
	private static function actions( array $actions ): Form {
		return new Form( Page::get_row_actions( $actions ), 'moodring' );
	}

	/**
	 * One action, with keys laid over it.
	 *
	 * @param array<string, mixed> $extra Keys to add or replace.
	 * @return array<string, mixed>
	 */
	private static function action( array $extra = array() ): array {
		return array_merge(
			array(
				'label' => 'Edit',
				'url'   => self::URL,
			),
			$extra
		);
	}

	/**
	 * Every element of some markup, as its tag and the names of its attributes.
	 *
	 * @param Form $form The markup.
	 * @return list<string>
	 */
	private static function shape( Form $form ): array {
		return array_map(
			static function ( DOMElement $e ): string {
				$names = array();
				foreach ( $e->attributes ?? array() as $attribute ) {
					$names[] = $attribute->nodeName;
				}
				sort( $names );
				return $e->tagName . '[' . implode( ' ', $names ) . ']';
			},
			$form->elements()
		);
	}

	// The list table's wrapper.

	/**
	 * What the product's table prints is inside one element with the class the skin is keyed to,
	 * and not a byte of it is changed. So WordPress's table is still the one that draws (issue 6,
	 * "Answers", 1 and 2. Brief, second rule).
	 */
	public function test_a_list_table_is_wordpress_own_markup_unchanged_inside_the_skins_wrapper(): void {
		foreach ( ListTableScreen::VERSIONS as $version ) {
			foreach ( ListTableScreen::markup( $version ) as $name => $html ) {
				$calls = 0;
				$out   = self::printed(
					static function () use ( $html, &$calls ): void {
						Page::list_table(
							array(),
							static function () use ( $html, &$calls ): void {
								++$calls;
								echo $html;
							}
						);
					}
				);
				$this->assertSame( 1, $calls, "$version, $name: the content is drawn once." );
				$this->assertMatchesRegularExpression( '#^\s*<div class="moodring-list-table">\s*' . preg_quote( trim( $html ), '#' ) . '\s*</div>\s*$#D', $out, "$version, $name: the wrapper, what the table printed, and the wrapper's end." );
			}
		}
	}

	/**
	 * The wrapper is printed when nothing is inside it, and no argument changes it in version 1:
	 * none is defined (issue 6, "Answers", 2. Pull request 49).
	 */
	public function test_no_argument_and_no_content_changes_the_wrapper(): void {
		$expected = null;
		foreach ( array(
			'none'     => array(),
			'a scheme' => array( 'scheme' => 'method' ),
			'a class'  => array( 'class' => 'mine' ),
			'odd'      => array( 'title' => array( 1 ) ),
		) as $case => $args ) {
			$out        = self::printed(
				static function () use ( $args ): void {
					Page::list_table( $args, static function (): void {} );
				}
			);
			$expected ??= $out;
			$this->assertMatchesRegularExpression( '#^\s*<div class="moodring-list-table">\s*</div>\s*$#D', $out, $case );
			$this->assertSame( $expected, $out, $case );
		}
	}

	/**
	 * Mood Ring does not replace the list table class, and prints none of its markup: no code in
	 * src/ names WP_List_Table, extends a class with a name like it, or holds one of the classes
	 * WordPress prints for a table (brief, second rule. Spec, PHP helpers: Lists).
	 */
	public function test_mood_ring_does_not_replace_the_list_table_class(): void {
		$files = 0;
		foreach ( $this->sources() as $file => $tokens ) {
			++$files;
			foreach ( $tokens as $i => $token ) {
				if ( ! is_array( $token ) ) {
					continue;
				}
				$this->assertDoesNotMatchRegularExpression( '/WP_[A-Za-z_]*List_Table|wp-list-table|tablenav|class-wp-list-table/i', $token[1], "$file, line {$token[2]}." );
				if ( T_EXTENDS === $token[0] ) {
					$this->assertDoesNotMatchRegularExpression( '/list_?table/i', is_array( $tokens[ $i + 1 ] ?? null ) ? $tokens[ $i + 1 ][1] : '', "$file, line {$token[2]}." );
				}
			}
		}
		$this->assertGreaterThan( 5, $files );
		$html = ListTableScreen::table( '7.2.0' )->html;
		$this->assertMatchesRegularExpression( '/wp-list-table/', $html, 'The table the tests draw is WordPress\'s.' );
	}

	/**
	 * The tokens of every PHP file in src/, without white space and comments, by file.
	 *
	 * @return array<string, list<array{0: int, 1: string, 2: int}|string>>
	 */
	private function sources(): array {
		$out   = array();
		$files = glob( dirname( __DIR__, 3 ) . '/src/*.php' );
		foreach ( false === $files ? array() : $files as $file ) {
			$out[ basename( $file ) ] = array_values(
				array_filter(
					token_get_all( (string) file_get_contents( $file ) ),
					static fn ( $t ): bool => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
				)
			);
		}
		return $out;
	}

	// Row actions.

	/**
	 * Each action is a link with its label's words and its address, in the order given, in a list,
	 * and get_row_actions() returns them and prints nothing (issue 6, "Answers", 2).
	 */
	public function test_row_actions_are_returned_as_links_in_order_and_nothing_is_printed(): void {
		$returned = '';
		$printed  = self::printed(
			static function () use ( &$returned ): void {
				$returned = Page::get_row_actions(
					array(
						'z' => array(
							'label' => 'Edit',
							'url'   => self::URL,
						),
						'a' => array(
							'label' => 'View',
							'url'   => 'https://example.test/event/',
						),
						5   => array(
							'label' => 'Trash',
							'url'   => '#trash',
						),
					)
				);
			}
		);
		$this->assertSame( '', $printed );
		$form  = new Form( $returned, 'moodring' );
		$links = $form->all( '//ul/li/a' );
		$this->assertCount( 3, $form->all( '//a' ) );
		$this->assertCount( 3, $form->all( '//li' ) );
		$this->assertSame( array( 'Edit', 'View', 'Trash' ), array_map( static fn ( DOMElement $a ): string => Form::text( $a ), $links ) );
		$this->assertSame( array( self::URL, 'https://example.test/event/', '#trash' ), array_map( static fn ( DOMElement $a ): string => $a->getAttribute( 'href' ), $links ) );
		$this->assertCount( 1, $form->all( '/html/body/*' ), 'One list, for a cell.' );
	}

	/**
	 * No actions give no markup: an empty list would be announced as one (issue 6, "Answers", 2).
	 */
	public function test_no_row_actions_return_nothing(): void {
		$this->assertSame( '', Page::get_row_actions( array() ) );
	}

	/**
	 * The keys are the product's own, and are printed nowhere (issue 6, "Answers", 2).
	 */
	public function test_an_actions_key_changes_nothing(): void {
		$plain = Page::get_row_actions( array( self::action(), self::action( array( 'destructive' => true ) ) ) );
		$keyed = Page::get_row_actions(
			array(
				'duplicate"><script>' => self::action(),
				'0key'                => self::action( array( 'destructive' => true ) ),
			)
		);
		$this->assertSame( $plain, $keyed );
	}

	/**
	 * Every action can be reached and seen with the keyboard alone, as far as markup shows it: each
	 * is a link with an address, which takes focus on its own, and nothing it carries or sits in
	 * takes it out of the tab order, hides it, or gives it one of WordPress's row-actions classes,
	 * which wp-admin hides until a row is hovered. Read as what is allowed, over every element and
	 * every attribute (brief, third rule, added in drafting. Issue 6, "Answers", 3.1).
	 */
	public function test_every_row_action_is_in_the_tab_order_and_never_hidden_by_its_markup(): void {
		$allowed = array(
			'ul' => array(
				'class' => '/^moodring-row-actions$/',
				'role'  => '/^list$/',
			),
			'li' => array( 'class' => '/^moodring-row-actions__item$/' ),
			'a'  => array(
				'class'      => '/^moodring-row-actions__link(?: moodring-row-actions__link--destructive)?$/',
				'href'       => '/^.+$/',
				'aria-label' => '/^.+$/',
			),
		);
		$form    = self::actions( array( self::action(), self::action( array( 'accessible_name' => 'Edit "Gala"' ) ), self::action( array( 'destructive' => 1 ) ) ) );
		foreach ( $form->elements() as $element ) {
			$this->assertArrayHasKey( $element->tagName, $allowed, "$element->tagName is a part of the row actions." );
			foreach ( $element->attributes ?? array() as $attribute ) {
				$this->assertArrayHasKey( $attribute->nodeName, $allowed[ $element->tagName ], "{$element->tagName} may carry {$attribute->nodeName}." );
				$this->assertMatchesRegularExpression( $allowed[ $element->tagName ][ $attribute->nodeName ], (string) $attribute->nodeValue );
			}
		}
		$links = $form->all( '//a[@href]' );
		$this->assertCount( 3, $links );
		foreach ( $links as $link ) {
			$this->assertNotSame( '', Form::text( $link ), 'The link shows its words.' );
		}
	}

	/**
	 * A destructive action, and no other, carries the class that draws it in the error red. Any
	 * value PHP counts as true is destructive, and any it counts as false is not (issue 6, "Answers
	 * after the build", 2).
	 *
	 * @dataProvider truths
	 *
	 * @param mixed $value    What the product gives.
	 * @param bool  $expected Whether it is destructive.
	 */
	public function test_destructive_takes_what_php_counts_as_true( mixed $value, bool $expected ): void {
		$form  = self::actions( array( self::action(), self::action( array( 'destructive' => $value ) ) ) );
		$links = $form->all( '//a' );
		$this->assertNotContains( 'moodring-row-actions__link--destructive', ListTableScreen::classes( $links[0] ), 'An action that does not say so is not destructive.' );
		$this->assertSame( $expected, in_array( 'moodring-row-actions__link--destructive', ListTableScreen::classes( $links[1] ), true ) );
	}

	/**
	 * Values PHP counts as true, and as false.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function truths(): array {
		return array(
			'true'           => array( true, true ),
			'one'            => array( 1, true ),
			"'no'"           => array( 'no', true ),
			"'false'"        => array( 'false', true ),
			"'0.0'"          => array( '0.0', true ),
			'a space'        => array( ' ', true ),
			'a list'         => array( array( 0 ), true ),
			'false'          => array( false, false ),
			'nought'         => array( 0, false ),
			"'0'"            => array( '0', false ),
			'an empty text'  => array( '', false ),
			'null'           => array( null, false ),
			'an empty array' => array( array(), false ),
		);
	}

	/**
	 * An accessible_name is the link's accessible name, beside its words. A blank one, or one that is not a
	 * string, counts as none, since it may come from data (issue 6, "Answers", 2 and
	 * 3.5. Issue 57, "Answers", 1).
	 */
	public function test_an_accessible_name_names_the_link_and_a_blank_one_or_one_of_another_type_counts_as_none(): void {
		$link = self::actions( array( self::action( array( 'accessible_name' => 'Edit “Gala”' ) ) ) )->all( '//a' )[0];
		$this->assertSame( 'Edit “Gala”', $link->getAttribute( 'aria-label' ) );
		$this->assertSame( 'Edit', Form::text( $link ), 'The words on screen are the label\'s.' );

		$none = Page::get_row_actions( array( self::action() ) );
		$this->assertStringNotContainsString( 'aria-label', $none );
		foreach ( array( '', ' ', "\u{00A0}\u{3000}", "\0", null, false, true, 7, 1.5, array( 'Edit' ), new \stdClass() ) as $name ) {
			$this->assertSame( $none, Page::get_row_actions( array( self::action( array( 'accessible_name' => $name ) ) ) ), 'A name of ' . get_debug_type( $name ) . ' counts as none.' );
		}
		$this->assertSame( '0', self::actions( array( self::action( array( 'accessible_name' => '0' ) ) ) )->all( '//a' )[0]->getAttribute( 'aria-label' ), 'A nought is a word.' );
	}

	/**
	 * What a product writes in its code throws when it is wrong: an action that is not an array, a label
	 * that is missing, blank or not a string, and an address that is missing or is anything but a
	 * string, null or false. It throws wherever the action sits,
	 * so a mistake in the last is seen too, and beside an action whose address esc_url() empties, which
	 * is left out and hides no mistake (issue 6, "Answers", 2, and "Settled after the review of #49".
	 * Issue 57, "Answers", 3).
	 *
	 * @dataProvider wrong_actions
	 *
	 * @param mixed $action The action.
	 */
	public function test_a_wrong_action_is_refused( mixed $action ): void {
		foreach ( array(
			'alone'                       => array( $action ),
			'last'                        => array( self::action(), $action ),
			'after one that is left out'  => array( self::action( array( 'url' => 'javascript:void(0)' ) ), $action ),
			'before one that is left out' => array( $action, self::action( array( 'url' => 'javascript:void(0)' ) ) ),
		) as $where => $actions ) {
			try {
				Page::get_row_actions( $actions );
				$this->fail( "The action is refused, $where." );
			} catch ( InvalidArgumentException $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
	}

	/**
	 * Actions that are wrong.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function wrong_actions(): array {
		$out   = array(
			'a string'                     => array( 'Edit' ),
			'null'                         => array( null ),
			'markup, as WordPress takes'   => array( '<a href="#">Edit</a>' ),
			'an object'                    => array( (object) self::action() ),
			'empty'                        => array( array() ),
			'no label'                     => array( array( 'url' => self::URL ) ),
			'no url'                       => array( array( 'label' => 'Edit' ) ),
			'no label, and an emptied url' => array( array( 'url' => 'javascript:void(0)' ) ),
			'a blank label, and one'       => array(
				array(
					'label' => ' ',
					'url'   => '?page=events&from=10:30',
				),
			),
		);
		$other = array(
			'a number' => 7,
			'true'     => true,
			'a list'   => array( 'Edit' ),
		);
		$blank = array(
			'empty'              => '',
			'a space'            => ' ',
			'a no-break space'   => "\u{00A0}",
			'an ideographic one' => "\u{3000}",
			'a NUL'              => "\0",
			'null'               => null,
		);
		foreach ( array(
			'label' => $blank + $other,
			'url'   => $other,
		) as $key => $values ) {
			foreach ( $values as $case => $value ) {
				$out[ "a $key that is $case" ] = array( self::action( array( $key => $value ) ) );
			}
		}
		return $out;
	}

	/**
	 * An action whose address esc_url() empties is left out, and nothing throws: what is returned is
	 * what the other actions give without it, wherever it sits and whatever else it holds, and nothing
	 * at all when no action is left (issue 6, "Settled after the review of #49").
	 *
	 * @dataProvider emptied_addresses
	 *
	 * @param string $url The address.
	 */
	public function test_an_action_whose_address_is_emptied_is_left_out( string $url ): void {
		$edit = self::action();
		$view = self::action( array( 'label' => 'View' ) );
		$both = Page::get_row_actions( array( $edit, $view ) );
		$this->assertCount( 2, ( new Form( $both, 'moodring' ) )->all( '//li/a' ) );
		foreach ( array(
			'plain'       => array(),
			'destructive' => array( 'destructive' => true ),
			'named'       => array( 'accessible_name' => 'Edit "Gala"' ),
		) as $kind => $extra ) {
			$gone = self::action( array( 'url' => $url ) + $extra );
			$this->assertSame( '', Page::get_row_actions( array( $gone ) ), "$kind, alone." );
			$this->assertSame( '', Page::get_row_actions( array( $gone, $gone ) ), "$kind, twice, and no other." );
			$this->assertSame( $both, Page::get_row_actions( array( $gone, $edit, $view ) ), "$kind, first." );
			$this->assertSame( $both, Page::get_row_actions( array( $edit, $gone, $view ) ), "$kind, between." );
			$this->assertSame(
				$both,
				Page::get_row_actions(
					array(
						$edit,
						$view,
						'gone' => $gone,
					)
				),
				"$kind, last."
			);
		}
	}

	/**
	 * Addresses WordPress's esc_url() empties: a scheme it does not allow, nothing an address may
	 * hold, and a colon in the query of an address with no scheme and no leading slash.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function emptied_addresses(): array {
		return array(
			'javascript:'                   => array( 'javascript:void(0)' ),
			'JavaScript: after a space'     => array( ' JavaScript:alert(1)' ),
			'data:'                         => array( 'data:text/html,x' ),
			'only characters none may hold' => array( '"<>"' ),
			'a time in the query'           => array( '?page=events&from=10:30' ),
			'a colon after a PHP file'      => array( 'admin.php?page=events&type=helm:org' ),
		);
	}

	/**
	 * An action's name is a key the helper does not know, so it is ignored: it names nothing, throws
	 * nothing and is printed nowhere, alone and beside an accessible_name (issue 57, "Answers", 1).
	 */
	public function test_an_actions_name_is_ignored(): void {
		$plain = self::action();
		$named = self::action( array( 'accessible_name' => 'Edit "Gala"' ) );
		foreach ( array( 'Edit "Gala"', 'save', '', ' ', null, false, true, 7, array( 'Edit' ), new \stdClass() ) as $name ) {
			$this->assertSame( Page::get_row_actions( array( $plain ) ), Page::get_row_actions( array( $plain + array( 'name' => $name ) ) ), 'A name of ' . get_debug_type( $name ) . ' changes nothing.' );
			$this->assertSame( Page::get_row_actions( array( $named ) ), Page::get_row_actions( array( $named + array( 'name' => $name ) ) ), 'A name of ' . get_debug_type( $name ) . ' changes nothing beside an accessible_name.' );
		}
	}

	/**
	 * What a row action's markup holds when one has an accessible_name, read as what is allowed over
	 * every element and attribute: the name is on the link it belongs to, whole, with the spaces at
	 * its ends, and nowhere else (issue 57, "Answers", 1).
	 */
	public function test_an_accessible_name_is_on_its_own_link_and_nowhere_else(): void {
		$form = self::actions(
			array(
				self::action(),
				self::action( array( 'accessible_name' => ' Edit "Gala" ' ) ),
				self::action( array( 'destructive' => true ) ),
			)
		);
		$this->assertSame(
			array( 'ul[class role]', 'li[class]', 'a[class href]', 'li[class]', 'a[aria-label class href]', 'li[class]', 'a[class href]' ),
			self::shape( $form )
		);
		$this->assertSame( ' Edit "Gala" ', $form->all( '//a' )[1]->getAttribute( 'aria-label' ) );
		$this->assertSame( array( 'Edit', 'Edit', 'Edit' ), array_map( static fn ( DOMElement $a ): string => Form::text( $a ), $form->all( '//a' ) ) );
	}

	/**
	 * What WordPress's own link functions return when a person has nowhere to go: null, false and an
	 * empty string. Every other blank string is the same.
	 *
	 * @return array<string, array{0: string|false|null}>
	 */
	public static function nowhere(): array {
		return array(
			'null'            => array( null ),
			'false'           => array( false ),
			'an empty string' => array( '' ),
		) + BlankWordsTest::blanks();
	}

	/**
	 * An action whose address is null, false or a blank string is left out and nothing throws, as one
	 * whose address esc_url() empties is: the other actions are drawn as they are without it, wherever
	 * it sits and whatever else it holds, and nothing is returned when none is left (issue 57,
	 * "Answers", 3, "Added").
	 *
	 * @dataProvider nowhere
	 *
	 * @param string|false|null $url The address.
	 */
	public function test_an_action_with_nowhere_to_go_is_left_out( string|false|null $url ): void {
		$edit = self::action();
		$view = self::action( array( 'label' => 'View' ) );
		$both = Page::get_row_actions( array( $edit, $view ) );
		$this->assertCount( 2, ( new Form( $both, 'moodring' ) )->all( '//li/a' ) );
		foreach ( array(
			'plain'       => array(),
			'destructive' => array( 'destructive' => true ),
			'named'       => array( 'accessible_name' => 'Edit "Gala"' ),
		) as $kind => $extra ) {
			$gone = self::action( array( 'url' => $url ) + $extra );
			$this->assertSame( '', Page::get_row_actions( array( $gone ) ), "$kind, alone." );
			$this->assertSame( '', Page::get_row_actions( array( $gone, $gone ) ), "$kind, twice, and no other." );
			$this->assertSame( '', Page::get_row_actions( array( $gone, self::action( array( 'url' => 'javascript:void(0)' ) ) ) ), "$kind, beside an emptied one." );
			$this->assertSame( $both, Page::get_row_actions( array( $gone, $edit, $view ) ), "$kind, first." );
			$this->assertSame( $both, Page::get_row_actions( array( $edit, $gone, $view ) ), "$kind, between." );
			$this->assertSame( $both, Page::get_row_actions( array( $edit, $view, $gone ) ), "$kind, last." );
		}
	}

	/**
	 * An action with nowhere to go hides no mistake: its own label is still judged, and so is every
	 * action beside it. "label stays as it is", and a missing url still throws (issue 57, "Answers",
	 * 3, "Added").
	 *
	 * @dataProvider nowhere
	 *
	 * @param string|false|null $url The address.
	 */
	public function test_an_action_with_nowhere_to_go_hides_no_mistake( string|false|null $url ): void {
		$gone = self::action( array( 'url' => $url ) );
		foreach ( array(
			'no label of its own'        => array( array( 'url' => $url ) ),
			'a blank label of its own'   => array( array( 'label' => "\u{00A0}" ) + $gone ),
			'a missing url after it'     => array( $gone, array( 'label' => 'Edit' ) ),
			'a missing url before it'    => array( array( 'label' => 'Edit' ), $gone ),
			'a url of another kind next' => array( $gone, self::action( array( 'url' => 0 ) ) ),
		) as $case => $actions ) {
			try {
				Page::get_row_actions( $actions );
				$this->fail( "Refused: $case." );
			} catch ( InvalidArgumentException $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
	}

	/**
	 * Every kind of value that is not a string, null or false, those PHP counts as false among them:
	 * nought is not an address with nowhere to go. An object that gives a string is not a string.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function wrong_addresses(): array {
		return array(
			'nought'               => array( 0 ),
			'a number'             => array( 7 ),
			'nought as a float'    => array( 0.0 ),
			'a float'              => array( 1.5 ),
			'true'                 => array( true ),
			'an empty array'       => array( array() ),
			'a list'               => array( array( self::URL ) ),
			'an object'            => array( new \stdClass() ),
			'an object with words' => array( new \Exception( self::URL ) ),
		);
	}

	/**
	 * An address of another kind still throws, those PHP counts as false among them, and the refusal
	 * escapes the action's key. The text 0 is a string that is not blank, so it is an address (issue
	 * 57, "Answers", 3, "Added". AGENTS.md rule 11).
	 *
	 * @dataProvider wrong_addresses
	 *
	 * @param mixed $url The address.
	 */
	public function test_an_address_that_is_not_a_string_null_or_false_is_refused( mixed $url ): void {
		$message = '';
		try {
			Page::get_row_actions( array( '<b>"key"' => self::action( array( 'url' => $url ) ) ) );
		} catch ( InvalidArgumentException $e ) {
			$message = $e->getMessage();
		}
		$this->assertStringContainsString( '&lt;b&gt;&quot;key&quot;', $message );
		$this->assertStringNotContainsString( '<', $message );
		$this->assertStringContainsString( 'href="' . esc_url( '0' ) . '"', Page::get_row_actions( array( self::action( array( 'url' => '0' ) ) ) ) );
	}

	/**
	 * An address esc_url() keeps is printed, and the action is not left out for a colon in it: with a
	 * leading slash, with a scheme, with the colon encoded, and with a scheme other than a page's
	 * (issue 6, the table in "Settled after the review of #49").
	 */
	public function test_an_action_whose_address_is_kept_is_drawn(): void {
		foreach ( array(
			'/wp-admin/admin.php?page=events&from=10:30',
			'https://example.org/wp-admin/admin.php?page=events&from=10:30',
			'?page=events&from=10%3A30',
			'mailto:box@example.org',
			'#edit',
		) as $url ) {
			$html = Page::get_row_actions( array( self::action( array( 'url' => $url ) ) ) );
			$this->assertStringContainsString( 'href="' . esc_url( $url ) . '"', $html );
			$this->assertSame( $url, ( new Form( $html, 'moodring' ) )->all( '//ul/li/a' )[0]->getAttribute( 'href' ) );
		}
	}

	/**
	 * The row actions' list carries the list role, however many actions it holds and of whatever
	 * kind, as the steps' list does: Safari drops a list's meaning when the CSS draws it with no
	 * markers (issue 6, "Settled after the review of #49"). A list of one is the case that hid (issue
	 * 55, item 1).
	 */
	public function test_the_row_actions_list_carries_the_list_role(): void {
		$emptied = self::action( array( 'url' => 'javascript:void(0)' ) );
		foreach ( array(
			'one action'             => array( 1, array( self::action() ) ),
			'one destructive action' => array( 1, array( self::action( array( 'destructive' => true ) ) ) ),
			'one action with a name' => array( 1, array( self::action( array( 'accessible_name' => 'Edit Spring fair' ) ) ) ),
			'one action left of two' => array( 1, array( $emptied, self::action() ) ),
			'two actions'            => array( 2, array( self::action(), self::action( array( 'destructive' => true ) ) ) ),
			'three actions'          => array( 3, array( self::action(), self::action(), self::action() ) ),
		) as $case => [ $count, $actions ] ) {
			$form  = self::actions( $actions );
			$lists = $form->all( '//ul' );
			$this->assertCount( 1, $lists, $case );
			$this->assertCount( $count, $form->all( '//ul/li' ), $case );
			$this->assertSame( 'list', $lists[0]->getAttribute( 'role' ), $case );
		}
	}

	/**
	 * An action's key in the message of a refusal is escaped, for each of the three refusals, since
	 * WordPress may print the message (AGENTS.md rule 11).
	 */
	public function test_the_key_in_a_refusal_is_escaped(): void {
		foreach ( array(
			'words',
			array( 'url' => '#go' ),
			array( 'label' => 'Go' ),
		) as $at => $action ) {
			$message = '';
			try {
				Page::get_row_actions( array( '<b>"key"' => $action ) );
			} catch ( InvalidArgumentException $e ) {
				$message = $e->getMessage();
			}
			$this->assertStringContainsString( '&lt;b&gt;&quot;key&quot;', $message, "Refusal $at." );
		}
	}

	/**
	 * The docblock tells a product what a person would not see from the code that calls it: a name
	 * holds the words of its label, as WCAG 2.5.3 asks, which the helper does not check, and an action
	 * whose address esc_url() empties is left out (issue 6, "Answers", 2, and "Settled after the review
	 * of #49").
	 */
	public function test_the_docblock_says_what_a_name_holds_and_that_an_emptied_address_leaves_its_action_out(): void {
		$doc = (string) preg_replace( '/\s*\n\s*\*\s*/', ' ', (string) ( new \ReflectionMethod( Page::class, 'get_row_actions' ) )->getDocComment() );
		$this->assertStringContainsString( '2.5.3', $doc );
		$this->assertMatchesRegularExpression( '/\bname\b[^.]*\blabel/', $doc, 'It says what a name holds.' );
		$this->assertMatchesRegularExpression( '/\besc_url\(\)[^.]*\bleft out\b|\bleft out\b[^.]*\besc_url\(\)/', $doc, 'It says what becomes of an emptied address.' );
	}

	// The steps.

	/**
	 * The items of the steps' one ordered list.
	 *
	 * @param Form $form The markup.
	 * @return list<DOMElement>
	 */
	private function items( Form $form ): array {
		$this->assertCount( 1, $form->all( '/html/body/*' ), "One element is printed: {$form->html}" );
		$items = $form->all( '/html/body/ol/li' );
		$this->assertSame( $items, $form->all( '//li' ), 'Every item is the list\'s own.' );
		return $items;
	}

	/**
	 * What each step says and shows: whether it is marked as current, the words a screen reader
	 * reads, and what its marker shows, a number or a drawing.
	 *
	 * @param Form $form The markup.
	 * @return list<array{current: string, says: string, marker: string}>
	 */
	private function read( Form $form ): array {
		$out = array();
		foreach ( $this->items( $form ) as $item ) {
			$markers = array_values( array_filter( $form->all( './/*[@aria-hidden="true"]', $item ), static fn ( DOMElement $e ): bool => ! ( $e->parentNode instanceof DOMElement && Form::is_hidden( $e->parentNode ) ) ) );
			$this->assertCount( 1, $markers, 'Each step has one marker, which a screen reader does not read.' );
			$drawings = $form->all( './/*[local-name()="svg"]', $markers[0] );
			$number   = trim( (string) $markers[0]->textContent );
			$this->assertSame( '' === $number ? 1 : 0, count( $drawings ), 'A marker shows a number or one drawing, and not both.' );
			$out[] = array(
				'current' => $item->getAttribute( 'aria-current' ),
				'says'    => Form::text( $item ),
				'marker'  => '' === $number ? 'a drawing' : $number,
			);
		}
		return $out;
	}

	/**
	 * What the steps are when one is current: those before it say they are done, in words, and
	 * show a mark in place of their number; it alone is marked as current; and those after it show
	 * their number and say nothing more (brief, fourth rule, added in drafting. Issue 6, "Answers",
	 * 3.2).
	 *
	 * @param int $at The current step's place, from 0.
	 * @return list<array{current: string, says: string, marker: string}>
	 */
	private static function expected( int $at ): array {
		$out = array();
		foreach ( array_values( self::STEPS ) as $index => $label ) {
			$out[] = array(
				'current' => $index === $at ? 'step' : '',
				'says'    => $index < $at ? "Done: $label" : $label,
				'marker'  => $index < $at ? 'a drawing' : (string) ( $index + 1 ),
			);
		}
		return $out;
	}

	/**
	 * The current step alone is marked for assistive technology, and every step before it, and no
	 * other, says in words that it is done, with each of the steps current in turn (brief, fourth
	 * rule, added in drafting. Issue 6, "Answers", 2 and 3.2).
	 */
	public function test_the_current_step_alone_is_marked_and_each_before_it_says_it_is_done(): void {
		foreach ( array_keys( self::STEPS ) as $at => $id ) {
			$form = self::steps( self::STEPS, array( 'step' => $id ) );
			$this->assertSame( self::expected( $at ), $this->read( $form ), "$id is current." );
			$this->assertCount( 1, $form->all( '//*[@aria-current]' ), "$id: nothing else is marked." );
			foreach ( $this->items( $form ) as $index => $item ) {
				$this->assertSame( $index === $at, in_array( 'is-current', ListTableScreen::classes( $item ), true ), "$id, step $index: the look of the current step." );
				$this->assertSame( $index < $at, in_array( 'is-done', ListTableScreen::classes( $item ), true ), "$id, step $index: the look of a done step." );
			}
		}
	}

	/**
	 * A step that is empty, unknown or not a string makes the first step current, with nothing
	 * done, and never throws, since it may come from an address. An id is compared exactly (issue
	 * 6, "Answers", 3.4).
	 */
	public function test_an_empty_or_unknown_step_makes_the_first_current_with_nothing_done(): void {
		$first = self::expected( 0 );
		$this->assertSame( $first, $this->read( self::steps( self::STEPS ) ), 'Left out.' );
		foreach ( array( '', ' ', 'other', 'Venue', 'VENUE', ' venue', 'venue ', "venue\0", '1', 1, 2, 0, true, null, 1.0, array( 'venue' ), new \stdClass() ) as $step ) {
			$this->assertSame( $first, $this->read( self::steps( self::STEPS, array( 'step' => $step ) ) ), 'A step of ' . get_debug_type( $step ) . ' ' . ( is_scalar( $step ) ? var_export( $step, true ) : '' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- A test's message.
		}
	}

	/**
	 * There is no finished state in version 1: whatever is given, one step is current (issue 6,
	 * "Answers", 3.3).
	 */
	public function test_one_step_is_always_current(): void {
		foreach ( array( 'details', 'publish', 'done', 'finished', '' ) as $step ) {
			foreach ( array( self::STEPS, array( 'details' => 'Details' ) ) as $steps ) {
				$this->assertCount( 1, self::steps( $steps, array( 'step' => $step ) )->all( '//li[@aria-current="step"]' ) );
			}
		}
	}

	/**
	 * A schema's tabs are the steps, and a schema and its list draw the same (issue 6, "Answers",
	 * 2). A schema with no tabs, and an empty list, draw nothing.
	 */
	public function test_a_schemas_tabs_are_the_steps_and_no_steps_draw_nothing(): void {
		$tabs = array();
		foreach ( self::STEPS as $id => $label ) {
			$tabs[ $id ] = array(
				'label'    => $label,
				'sections' => array(
					"s_$id" => array(
						'label'  => 'A section',
						'fields' => array( "f_$id" => array( 'label' => 'A field' ) ),
					),
				),
			);
		}
		$schema = new Schema( array( 'tabs' => $tabs ) );
		$this->assertSame( self::steps( self::STEPS, array( 'step' => 'venue' ) )->html, self::steps( $schema, array( 'step' => 'venue' ) )->html );
		$this->assertStringContainsString( 'Venue', self::steps( $schema )->html );

		foreach ( array( array(), new Schema( array( 'sections' => $tabs['details']['sections'] ) ) ) as $none ) {
			$this->assertSame(
				'',
				self::printed(
					static function () use ( $none ): void {
						Page::steps(
							$none,
							array(
								'step'  => 'venue',
								'label' => 'Setup steps',
							)
						);
					}
				)
			);
		}
	}

	/**
	 * A list is held to tabs()'s rules: an id of another form and a label that is blank or not a
	 * string throw, and the message says it is a step (issue 6, "Answers", 2. Pull request 49).
	 *
	 * @dataProvider wrong_steps
	 *
	 * @param array<int|string, mixed> $steps   The steps.
	 * @param string                   $message What the message starts with.
	 */
	public function test_a_list_step_of_another_form_is_refused( array $steps, string $message ): void {
		foreach ( array( $steps, array( 'details' => 'Details' ) + $steps ) as $given ) {
			try {
				self::steps( $given );
				$this->fail( 'The list is refused.' );
			} catch ( InvalidArgumentException $e ) {
				$this->assertStringStartsWith( $message, $e->getMessage() );
			}
		}
	}

	/**
	 * An id at the edge of tabs()'s form is taken: one letter, and digits, a hyphen and an underscore
	 * after it.
	 */
	public function test_a_list_step_at_the_edge_of_its_form_is_drawn(): void {
		$read = $this->read(
			self::steps(
				array(
					'a'     => 'A',
					'z9-_a' => 'Z',
				),
				array( 'step' => 'z9-_a' )
			)
		);
		$this->assertSame( array( 'Done: A', 'Z' ), array_column( $read, 'says' ) );
	}

	/**
	 * Lists that are wrong.
	 *
	 * @return array<string, array{0: array<int|string, mixed>, 1: string}>
	 */
	public static function wrong_steps(): array {
		return array(
			'a number for an id'        => array( array( 7 => 'Venue' ), 'Step id "7" must start' ),
			'an empty id'               => array( array( '' => 'Venue' ), 'Step id "" must start' ),
			'an id with a capital'      => array( array( 'Venue' => 'Venue' ), 'Step id "Venue" must start' ),
			'an id from a hyphen'       => array( array( '-venue' => 'Venue' ), 'Step id "-venue" must start' ),
			'an id from an _'           => array( array( '_venue' => 'Venue' ), 'Step id "_venue" must start' ),
			'an id with a space'        => array( array( 'a b' => 'Venue' ), 'Step id "a b" must start' ),
			'an id with a line after'   => array( array( "venue\n" => 'Venue' ), "Step id \"venue\n\" must start" ),
			'an empty label'            => array( array( 'venue' => '' ), 'Step "venue" needs a label.' ),
			'a blank label'             => array( array( 'venue' => "\u{2003}" ), 'Step "venue" needs a label.' ),
			'a label that is no string' => array( array( 'venue' => array( 'Venue' ) ), 'Step "venue" needs a label.' ),
			'a label that is null'      => array( array( 'venue' => null ), 'Step "venue" needs a label.' ),
		);
	}

	/**
	 * The list takes the product's words as its accessible name, and none when they are blank or
	 * not a string (issue 6, "Answers", 2).
	 */
	public function test_the_steps_take_their_label_as_the_lists_name(): void {
		$list = self::steps( self::STEPS, array( 'label' => 'Setup steps' ) )->all( '/html/body/ol' )[0];
		$this->assertSame( 'Setup steps', $list->getAttribute( 'aria-label' ) );
		$none = self::steps( self::STEPS )->html;
		$this->assertStringNotContainsString( 'aria-label', $none );
		foreach ( array( '', "\t", "\u{00A0}", null, 7, true, array( 'Setup' ) ) as $label ) {
			$this->assertSame( $none, self::steps( self::STEPS, array( 'label' => $label ) )->html, 'A label of ' . get_debug_type( $label ) . ' counts as none.' );
		}
	}

	/**
	 * The steps are an ordered list with the list role, which Safari drops from a list the CSS
	 * draws with no markers, and hold no link and no control in version 1. Read as what is allowed,
	 * over every element and attribute outside a drawing (issue 6, "Answers", 2).
	 */
	public function test_the_steps_are_an_ordered_list_with_no_links_and_no_controls(): void {
		$allowed = array(
			'ol'   => array( 'class', 'role', 'aria-label' ),
			'li'   => array( 'class', 'aria-current' ),
			'span' => array( 'class', 'aria-hidden' ),
		);
		$form    = self::steps(
			self::STEPS,
			array(
				'step'  => 'venue',
				'label' => 'Setup steps',
			)
		);
		$this->assertSame( 'list', $form->all( '/html/body/ol' )[0]->getAttribute( 'role' ) );
		foreach ( $form->elements() as $element ) {
			if ( array() !== $form->all( 'ancestor-or-self::*[local-name()="svg"]', $element ) ) {
				continue;
			}
			$this->assertArrayHasKey( $element->tagName, $allowed );
			foreach ( $element->attributes ?? array() as $attribute ) {
				$this->assertContains( $attribute->nodeName, $allowed[ $element->tagName ], "{$element->tagName} may carry {$attribute->nodeName}." );
				if ( 'class' === $attribute->nodeName ) {
					$this->assertMatchesRegularExpression( '/^moodring-steps(?:__[a-z]+)?(?: is-(?:current|done))?$/', (string) $attribute->nodeValue );
				}
			}
		}
	}

	/**
	 * "Done:" is Mood Ring's own word, so it goes through the library's one function for its own
	 * strings, as every other does (issue 5, answer 5. Issue 6, "Answers", 3.2).
	 */
	public function test_the_word_done_goes_through_the_one_function_for_strings(): void {
		$seen = 0;
		foreach ( $this->sources() as $file => $tokens ) {
			foreach ( $tokens as $i => $token ) {
				if ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && 1 === preg_match( '/^.Done\b/', $token[1] ) ) {
					++$seen;
					$call = implode( '', array_map( static fn ( $t ): string => is_array( $t ) ? $t[1] : $t, array_slice( $tokens, max( 0, $i - 4 ), 4 ) ) );
					$this->assertMatchesRegularExpression( '/I18n::[a-z_]+\($/', $call, "$file, line {$token[2]}." );
				}
			}
		}
		$this->assertGreaterThan( 0, $seen );
	}

	// All three.

	/**
	 * Every string a product gives is escaped once: with markup and quotes in each, the elements
	 * and their attributes are the same as with plain words, and each reads back as given (AGENTS.md
	 * rule 11).
	 */
	public function test_everything_the_three_helpers_print_is_escaped(): void {
		$draw  = static fn ( string $words ): array => array(
			self::actions(
				array(
					self::action(
						array(
							'label'           => "label $words",
							'accessible_name' => "name $words",
						)
					),
				)
			),
			self::steps(
				array(
					'one' => "one $words",
					'two' => "two $words",
				),
				array(
					'step'  => 'two',
					'label' => "steps $words",
				)
			),
		);
		$plain = $draw( 'plain' );
		foreach ( $draw( self::HOSTILE ) as $i => $form ) {
			$this->assertSame( self::shape( $plain[ $i ] ), self::shape( $form ), 'Markup in a string adds no element and no attribute.' );
			$this->assertStringNotContainsString( '<script', $form->html );
		}
		[ $actions, $steps ] = $draw( self::HOSTILE );
		$given               = static fn ( string $text ): string => Form::text( new \DOMText( $text ) );
		$link                = $actions->all( '//a' )[0];
		$this->assertSame( $given( 'label ' . self::HOSTILE ), Form::text( $link ) );
		$this->assertSame( 'name ' . self::HOSTILE, $link->getAttribute( 'aria-label' ) );
		$this->assertSame( 'steps ' . self::HOSTILE, $steps->all( '//ol' )[0]->getAttribute( 'aria-label' ) );
		$this->assertSame( array( $given( 'Done: one ' . self::HOSTILE ), $given( 'two ' . self::HOSTILE ) ), array_map( static fn ( DOMElement $li ): string => Form::text( $li ), $steps->all( '//li' ) ) );

		// An address is escaped as an address: what one may not hold is gone, and an & is encoded.
		$html = Page::get_row_actions( array( self::action( array( 'url' => "https://example.test/?a=1&b=2'\"><b x" ) ) ) );
		$this->assertStringContainsString( 'href="' . esc_url( "https://example.test/?a=1&b=2'\"><b x" ) . '"', $html );
		$this->assertStringNotContainsString( '<b', $html );
	}

	/**
	 * No JavaScript is added: no file of it is in what a product copies, no code enqueues or prints
	 * any, and nothing the three helpers print holds a script, an event attribute or an address
	 * that runs one (brief, fifth rule. Decision 9).
	 */
	public function test_no_javascript_is_added(): void {
		$root = dirname( __DIR__, 3 );
		foreach ( array( 'src', 'dist', 'scss', 'tokens' ) as $folder ) {
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( "$root/$folder", \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				$this->assertContains( $file->getExtension(), array( 'php', 'css', 'scss', 'json' ), "{$file->getPathname()} is PHP, a stylesheet or a token file." );
			}
		}
		foreach ( $this->sources() as $file => $tokens ) {
			foreach ( $tokens as $token ) {
				if ( is_array( $token ) ) {
					$this->assertDoesNotMatchRegularExpression( '/\bwp_[a-z_]*script|<\/?script|\bon[a-z]+\s*=|javascript:|\.m?js\b/i', $token[1], "$file, line {$token[2]}." );
				}
			}
		}
		$printed = Page::get_row_actions( array( self::action( array( 'destructive' => true ) ) ) ) . self::steps( self::STEPS, array( 'step' => 'venue' ) )->html;
		$form    = new Form( $printed, 'moodring' );
		$this->assertSame( array(), $form->all( '//script | //*[@*[starts-with(name(), "on")]]' ) );
	}

	/**
	 * Each helper closes what it opens, a link with an accessible_name too, destructive or not.
	 */
	public function test_each_helper_closes_what_it_opens(): void {
		foreach ( array(
			Page::get_row_actions( array( self::action(), self::action( array( 'destructive' => true ) ) ) ),
			Page::get_row_actions( array( self::action( array( 'accessible_name' => 'Edit "Gala"' ) ), self::action() ) ),
			Page::get_row_actions(
				array(
					self::action(),
					self::action(
						array(
							'accessible_name' => 'Trash "Gala"',
							'destructive'     => true,
						)
					),
				)
			),
			self::steps( self::STEPS, array( 'step' => 'publish' ) )->html,
		) as $html ) {
			$xml = new \DOMDocument();
			$this->assertTrue( $xml->loadXML( '<x>' . $html . '</x>' ), 'Every element is closed, in order.' );
		}
	}
}
