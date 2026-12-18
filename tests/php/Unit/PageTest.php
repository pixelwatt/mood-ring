<?php
/**
 * Tests that hold what the page helpers draw to brief MR-05 (issue 5) and to what was settled on
 * it: "Answers to the build session's questions", "Answers to the questions after building" and
 * "Settled after the build: the band".
 *
 * They read the markup, parsed as a browser reads it. What the stylesheet does with it is held in
 * PageStylesTest, and what only a browser can show waits for MR-08, as the pull request names.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names.

use DOMElement;
use InvalidArgumentException;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\Page;
use MoodRing\V1\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Brief MR-05: the page helpers.
 */
final class PageTest extends TestCase {

	/**
	 * The four statuses, each with the word a notice says before its message and the word the
	 * status table shows (issue 5, answer 5).
	 */
	private const STATUSES = array(
		'success' => array( 'Success', 'Good' ),
		'info'    => array( 'Information', 'Information' ),
		'warning' => array( 'Warning', 'Warning' ),
		'error'   => array( 'Error', 'Error' ),
	);

	/**
	 * A page's address, with an argument of its own and a fragment.
	 */
	private const URL = 'https://example.test/wp-admin/admin.php?page=example';

	/**
	 * Words with markup, quotes and a format in them.
	 */
	private const HOSTILE = '%s <b class="x">"quoted"</b> \'single\' & <script>alert(1)</script> " onmouseover="alert(2)';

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
	 * What a call prints, parsed.
	 *
	 * @param callable $draw The call.
	 */
	private static function drawn( callable $draw ): Form {
		return new Form( self::printed( $draw ), 'moodring' );
	}

	/**
	 * The one element a query finds.
	 *
	 * @param Form   $form  The markup.
	 * @param string $query An XPath query.
	 */
	private function one( Form $form, string $query ): DOMElement {
		$found = $form->all( $query );
		$this->assertCount( 1, $found, "One element matches $query in: {$form->html}" );
		return $found[0];
	}

	/**
	 * The elements printed at the top level.
	 *
	 * @param Form $form The markup.
	 * @return list<DOMElement>
	 */
	private static function top( Form $form ): array {
		return $form->all( '/html/body/*' );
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
	 * The elements inside one that are hidden from assistive technology and hold no words: its
	 * icons.
	 *
	 * @param Form       $form    The markup.
	 * @param DOMElement $element Where to look.
	 * @return list<DOMElement>
	 */
	private static function icons( Form $form, DOMElement $element ): array {
		return array_values(
			array_filter(
				$form->all( './/*[@aria-hidden="true"]', $element ),
				static fn ( DOMElement $e ): bool => '' === trim( (string) $e->textContent ) && ! ( $e->parentNode instanceof DOMElement && 'true' === $e->parentNode->getAttribute( 'aria-hidden' ) )
			)
		);
	}

	/**
	 * An icon's drawing, with its classes and ids left out, so that two icons are told apart by
	 * what they show and not by a class.
	 *
	 * @param DOMElement $icon The icon.
	 */
	private static function drawing( DOMElement $icon ): string {
		$copy = $icon->cloneNode( true );
		if ( ! $copy instanceof DOMElement ) {
			return '';
		}
		foreach ( array_merge( array( $copy ), iterator_to_array( $copy->getElementsByTagName( '*' ) ) ) as $element ) {
			if ( $element instanceof DOMElement ) {
				$element->removeAttribute( 'class' );
				$element->removeAttribute( 'id' );
			}
		}
		return (string) $copy->ownerDocument?->saveHTML( $copy );
	}

	/**
	 * The words an element shows, each run of words that sits in one element given once, in
	 * order, leaving out what is hidden from assistive technology. Block elements are read apart,
	 * as a browser shows them.
	 *
	 * @param DOMElement $element The element.
	 * @return list<string>
	 */
	private static function words( DOMElement $element ): array {
		$out = array();
		foreach ( array_merge( array( $element ), iterator_to_array( $element->getElementsByTagName( '*' ) ) ) as $inside ) {
			if ( ! $inside instanceof DOMElement || Form::is_hidden( $inside ) ) {
				continue;
			}
			$own = '';
			foreach ( $inside->childNodes as $child ) {
				if ( XML_TEXT_NODE === $child->nodeType ) {
					$own .= (string) $child->textContent;
				}
			}
			$own = trim( (string) preg_replace( '/\s+/u', ' ', $own ) );
			if ( '' !== $own ) {
				$out[] = $own;
			}
		}
		return $out;
	}

	/**
	 * Every way a status is written that is not one of the four.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function bad_statuses(): array {
		return array(
			'empty'                  => array( '' ),
			"Backplane's good"       => array( 'good' ),
			'a capital'              => array( 'Success' ),
			'upper case'             => array( 'ERROR' ),
			'a space before'         => array( ' error' ),
			'a space after'          => array( 'error ' ),
			'another word'           => array( 'danger' ),
			"wp-admin's class"       => array( 'notice-error' ),
			"wp-admin's old updated" => array( 'updated' ),
			'the word'               => array( 'Information' ),
		);
	}

	// The page.

	/**
	 * The page is Mood Ring's scope, with the scheme's name on it, around what the product prints
	 * (issue 5, answer 1: Page::draw()).
	 */
	public function test_the_page_is_a_scope_that_names_its_scheme_around_its_content(): void {
		$form  = self::drawn(
			static function (): void {
				Page::draw(
					array( 'scheme' => 'example' ),
					static function (): void {
						echo '<p id="inside">Inside</p>';
					}
				);
			}
		);
		$top   = self::top( $form );
		$scope = $top[0] ?? null;
		$this->assertCount( 1, $top, 'The page is one element.' );
		$this->assertInstanceOf( DOMElement::class, $scope );
		$this->assertContains( 'moodring', self::classes( $scope ), 'The page carries the scope class.' );
		$this->assertSame( 'example', $scope->getAttribute( 'data-moodring' ), 'The scope names the scheme.' );
		$inside = $this->one( $form, '//*[@id="inside"]' );
		$this->assertTrue( $this->holds( $scope, $inside ), 'What the product prints is inside the scope.' );
	}

	/**
	 * A page with no scheme, or one that is not a string, names none, and so takes the neutral gray
	 * scheme (issue 5, answer 1. Decision 21).
	 */
	public function test_a_page_with_no_scheme_names_none(): void {
		foreach ( array(
			'left out'     => array(),
			'empty'        => array( 'scheme' => '' ),
			'not a string' => array( 'scheme' => array( 'method' ) ),
		) as $case => $args ) {
			$form  = self::drawn(
				static function () use ( $args ): void {
					Page::draw( $args, static function (): void {} );
				}
			);
			$scope = self::top( $form )[0] ?? null;
			$this->assertInstanceOf( DOMElement::class, $scope, $case );
			$this->assertContains( 'moodring', self::classes( $scope ), $case );
			foreach ( $form->all( '//*[@data-moodring]' ) as $named ) {
				$this->assertSame( '', $named->getAttribute( 'data-moodring' ), "$case: no element names a scheme." );
			}
		}
	}

	/**
	 * Whether one element holds another.
	 *
	 * @param DOMElement $outer The outer element.
	 * @param DOMElement $inner The inner element.
	 */
	private function holds( DOMElement $outer, DOMElement $inner ): bool {
		for ( $node = $inner->parentNode; null !== $node; $node = $node->parentNode ) {
			if ( $node->isSameNode( $outer ) ) {
				return true;
			}
		}
		return false;
	}

	// The header.

	/**
	 * The header's title is the page's one h1 (issue 5, answer 1: Page::header()).
	 */
	public function test_the_headers_title_is_the_pages_one_h1(): void {
		$form = self::drawn(
			static function (): void {
				Page::header( array( 'title' => 'Example settings' ) );
			}
		);
		$h1   = $this->one( $form, '//h1' );
		$this->assertSame( 'Example settings', Form::text( $h1 ) );
	}

	/**
	 * A header with no title, or one that is empty or only spaces, is refused (issue 5, answer
	 * 1(b)).
	 *
	 * @dataProvider no_titles
	 *
	 * @param array<string, mixed> $args The arguments.
	 */
	public function test_a_header_without_a_title_is_refused( array $args ): void {
		$this->expectException( InvalidArgumentException::class );
		self::printed(
			static function () use ( $args ): void {
				Page::header( $args );
			}
		);
	}

	/**
	 * Headers without a title.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function no_titles(): array {
		return array(
			'left out'    => array( array( 'version' => '1.0.0' ) ),
			'empty'       => array( array( 'title' => '' ) ),
			'only spaces' => array( array( 'title' => " \t " ) ),
		);
	}

	/**
	 * The header takes its logo and its version from the product that calls it, and draws nothing
	 * of a product's but what it is given: its words are the title and "Version" with the version,
	 * and the one image is the logo given, with the alternative text given, or none, so that it is
	 * decorative beside the title (brief MR-05, first rule. Issue 5, answers 1 and 6).
	 */
	public function test_the_header_takes_its_logo_and_version_from_the_product(): void {
		$logo = 'https://example.test/wp-content/plugins/example/logo.svg';
		$form = self::drawn(
			static function () use ( $logo ): void {
				Page::header(
					array(
						'title'   => 'Example settings',
						'logo'    => $logo,
						'version' => '1.4.0',
					)
				);
			}
		);
		$img  = $this->one( $form, '//img' );
		$this->assertSame( $logo, $img->getAttribute( 'src' ), 'The logo is the address the product gave.' );
		$this->assertTrue( $img->hasAttribute( 'alt' ), 'The logo has an alt, so a screen reader does not read its address.' );
		$this->assertSame( '', $img->getAttribute( 'alt' ), 'With no alternative text given, the logo is decorative.' );
		$header = self::top( $form )[0] ?? null;
		$this->assertInstanceOf( DOMElement::class, $header );
		$this->assertCount( 1, self::top( $form ), 'The header is one element.' );
		$this->assertSame( array( 'Example settings', 'Version 1.4.0' ), self::words( $header ), 'The header says the title and the version, each in words of its own, and nothing else.' );

		$with = self::drawn(
			static function () use ( $logo ): void {
				Page::header(
					array(
						'title'    => 'Example settings',
						'logo'     => $logo,
						'logo_alt' => 'Example',
					)
				);
			}
		);
		$this->assertSame( 'Example', $this->one( $with, '//img' )->getAttribute( 'alt' ), 'The alternative text is the product\'s.' );
	}

	/**
	 * A header given no logo draws no image, and one given no version says no version (issue 5,
	 * answer 1).
	 */
	public function test_a_header_without_a_logo_or_a_version_draws_neither(): void {
		foreach ( array(
			'left out' => array(),
			'empty'    => array(
				'logo'    => '',
				'version' => '',
			),
		) as $case => $extra ) {
			$form = self::drawn(
				static function () use ( $extra ): void {
					Page::header( array_merge( array( 'title' => 'Example settings' ), $extra ) );
				}
			);
			$this->assertSame( array(), $form->all( '//img' ), "$case: no image." );
			$header = self::top( $form )[0] ?? null;
			$this->assertInstanceOf( DOMElement::class, $header );
			$this->assertSame( array( 'Example settings' ), self::words( $header ), "$case: no version." );
			$this->assertStringNotContainsString( 'Version', $form->html, "$case: the word Version is not printed." );
		}
	}

	/**
	 * A logo address that esc_url() refuses, such as javascript:, draws no image: the address is
	 * escaped as an address, not as an attribute (brief MR-05, last rule).
	 */
	public function test_a_logo_esc_url_refuses_draws_no_image(): void {
		foreach ( array( 'javascript:alert(1)', 'data:image/svg+xml,<svg onload=alert(1)>' ) as $logo ) {
			$form = self::drawn(
				static function () use ( $logo ): void {
					Page::header(
						array(
							'title' => 'Example settings',
							'logo'  => $logo,
						)
					);
				}
			);
			foreach ( $form->all( '//img' ) as $img ) {
				$this->assertDoesNotMatchRegularExpression( '/^\s*(?:javascript|data):/i', $img->getAttribute( 'src' ), "$logo is not drawn as an image's address." );
			}
			$this->assertStringNotContainsString( 'javascript:', $form->html );
			$this->assertStringNotContainsString( 'data:', $form->html );
		}
	}

	/**
	 * Mood Ring's own words on a page go through the library's one function for its own strings:
	 * "Version", the status table's "Good", "Information", "Warning" and "Error", and the words a
	 * notice says before its message (issue 5, answer 5. Brief MR-03, "Settle before building").
	 * Every literal in the page helpers' files that starts with one of them is that function's
	 * argument.
	 */
	public function test_the_page_helpers_own_words_go_through_the_one_function_for_strings(): void {
		$words = array( 'Version', 'Good', 'Information', 'Warning', 'Error', 'Success' );
		$found = array();
		foreach ( array( 'Page.php', 'Markup.php' ) as $file ) {
			$tokens = array_values(
				array_filter(
					token_get_all( (string) file_get_contents( dirname( __DIR__, 3 ) . '/src/' . $file ) ),
					static fn ( $t ): bool => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
				)
			);
			foreach ( $tokens as $i => $token ) {
				if ( ! is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
					continue;
				}
				$text = substr( $token[1], 1, -1 );
				if ( 1 !== preg_match( '/^(' . implode( '|', $words ) . ')\b/', $text, $m ) ) {
					continue;
				}
				$found[ $m[1] ] = true;
				$call           = array_map( static fn ( $t ): string => is_array( $t ) ? $t[1] : $t, array_slice( $tokens, max( 0, $i - 4 ), 4 ) );
				$this->assertSame( array( 'I18n', '::', 'text', '(' ), $call, "$file: the literal {$token[1]} is passed to I18n::text()." );
			}
		}
		foreach ( $words as $word ) {
			$this->assertArrayHasKey( $word, $found, "The page helpers name the word $word." );
		}
	}

	// The tabs.

	/**
	 * The tabs of a schema with two tabs, the general and the social.
	 */
	private static function tabbed(): Schema {
		return SchemaTest::tabbed();
	}

	/**
	 * Tabs are links: each tab is a link to the page with its tab in the address, in the schema's
	 * order, inside the tabs' navigation, and nothing in them is a button, a form or a script
	 * (brief MR-05, second rule. Decision 18. Spec, PHP helpers: "Tabs are links").
	 */
	public function test_tabs_are_links_to_each_tabs_own_form(): void {
		$form  = self::drawn(
			static function (): void {
				Page::tabs( self::tabbed(), array( 'url' => self::URL ) );
			}
		);
		$nav   = $this->one( $form, '//nav' );
		$links = $form->all( '//a' );
		$this->assertSame( array( 'General', 'Social' ), array_map( array( Form::class, 'text' ), $links ), 'One link for each tab, in order, named by its label.' );
		foreach ( $links as $link ) {
			$this->assertTrue( $this->holds( $nav, $link ), 'Each link is inside the navigation.' );
		}
		$this->assertSame( array( self::URL . '&tab=general', self::URL . '&tab=social' ), array_map( static fn ( DOMElement $a ): string => $a->getAttribute( 'href' ), $links ), 'Each link is the page with its tab.' );
		$this->assertSame( array(), $form->all( '//button | //form | //input | //select | //script | //*[@role="tab"] | //*[@role="tablist"]' ), 'Tabs are links, and nothing else.' );
		$this->assertSame( array( 'General', 'Social' ), self::words( $nav ), 'The navigation says the tabs and nothing more.' );
	}

	/**
	 * The current tab is marked for assistive technology, with aria-current="page", as well as by
	 * its look, a class the others do not carry, and no other tab is marked (brief MR-05, third
	 * rule).
	 */
	public function test_the_current_tab_alone_is_marked_for_assistive_technology_and_by_its_look(): void {
		$tabs = array(
			'general' => 'General',
			'social'  => 'Social',
			'status'  => 'Status',
		);
		foreach ( array_keys( $tabs ) as $current ) {
			$form         = self::drawn(
				static function () use ( $tabs, $current ): void {
					Page::tabs(
						$tabs,
						array(
							'url' => self::URL,
							'tab' => $current,
						)
					);
				}
			);
			$links        = $form->all( '//a' );
			$marked       = $form->all( '//*[@aria-current]' );
			$current_link = $this->one( $form, '//a[contains(@href, "tab=' . $current . '")]' );
			$this->assertCount( 1, $marked, "$current: one element carries aria-current." );
			$this->assertTrue( $marked[0]->isSameNode( $current_link ), "$current: the current tab's link carries it." );
			$this->assertSame( 'page', $current_link->getAttribute( 'aria-current' ), "$current: aria-current says page." );
			$others = array_values( array_filter( $links, static fn ( DOMElement $a ): bool => ! $a->isSameNode( $current_link ) ) );
			$this->assertCount( 2, $others );
			foreach ( $others as $other ) {
				$this->assertNotSame( array(), array_diff( self::classes( $current_link ), self::classes( $other ) ), "$current: the current link carries a class for its look that " . $other->getAttribute( 'href' ) . ' does not.' );
				$this->assertSame( self::classes( $others[0] ), self::classes( $other ), "$current: the tabs that are not current look alike." );
			}
		}
	}

	/**
	 * With no current tab, or one the tabs do not have, the first is current, as the native
	 * renderer draws it (issue 5, answer 1: Page::tabs(). Decision 24).
	 */
	public function test_an_empty_or_unknown_tab_marks_the_first(): void {
		foreach ( array(
			'left out'     => null,
			'empty'        => '',
			'unknown'      => 'nope',
			'a capital'    => 'Social',
			'not a string' => array( 'social' ),
		) as $case => $tab ) {
			$args = array( 'url' => self::URL );
			if ( null !== $tab ) {
				$args['tab'] = $tab;
			}
			$form   = self::drawn(
				static function () use ( $args ): void {
					Page::tabs( self::tabbed(), $args );
				}
			);
			$marked = $this->one( $form, '//*[@aria-current="page"]' );
			$this->assertSame( self::URL . '&tab=general', $marked->getAttribute( 'href' ), "$case: the first tab is current." );
		}
	}

	/**
	 * The tabs take a schema, or a list of id to label, and draw the same from a schema and from
	 * its list (issue 5, answer 1(c)).
	 */
	public function test_tabs_from_a_schema_and_from_its_list_are_the_same(): void {
		foreach ( array( '', 'social' ) as $tab ) {
			$args = array(
				'url'   => self::URL,
				'tab'   => $tab,
				'label' => 'Settings sections',
			);
			$this->assertSame(
				array(
					'general' => 'General',
					'social'  => 'Social',
				),
				self::tabbed()->tabs()
			);
			$this->assertSame(
				self::printed(
					static function () use ( $args ): void {
						Page::tabs( self::tabbed(), $args );
					}
				),
				self::printed(
					static function () use ( $args ): void {
						Page::tabs( self::tabbed()->tabs(), $args );
					}
				),
				"Current tab \"$tab\"."
			);
		}
	}

	/**
	 * The query argument that names the tab is "tab", or the key given. The page's own arguments
	 * stay in each link, and a tab already in the address is replaced, not repeated (issue 5,
	 * answer 1: Page::tabs()).
	 */
	public function test_the_key_names_the_query_argument_each_link_sets(): void {
		$cases = array(
			'tab by default'           => array( array(), self::URL, self::URL . '&tab=status' ),
			'the key given'            => array( array( 'key' => 'section' ), self::URL, self::URL . '&section=status' ),
			'letters, digits, - and _' => array( array( 'key' => 'A_b-9' ), self::URL, self::URL . '&A_b-9=status' ),
			'a tab already there'      => array( array(), self::URL . '&tab=old', self::URL . '&tab=status' ),
		);
		foreach ( $cases as $case => [ $extra, $url, $expected ] ) {
			$GLOBALS['moodring_test_query_args'] = array();
			$form                                = self::drawn(
				static function () use ( $extra, $url ): void {
					Page::tabs( array( 'status' => 'Status' ), array_merge( array( 'url' => $url ), $extra ) );
				}
			);
			$this->assertSame( $expected, $this->one( $form, '//a' )->getAttribute( 'href' ), $case );
		}
	}

	/**
	 * A key that is not letters, digits, hyphens and underscores is refused (issue 5, "Answers to
	 * the questions after building", 1).
	 *
	 * @dataProvider bad_keys
	 *
	 * @param mixed $key The key.
	 */
	public function test_a_key_of_another_form_is_refused( $key ): void {
		$this->expectException( InvalidArgumentException::class );
		self::printed(
			static function () use ( $key ): void {
				Page::tabs(
					array( 'status' => 'Status' ),
					array(
						'url' => self::URL,
						'key' => $key,
					)
				);
			}
		);
	}

	/**
	 * Keys of another form.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function bad_keys(): array {
		return array(
			'empty'                => array( '' ),
			'a space'              => array( 'my tab' ),
			'an ampersand'         => array( 'a&b' ),
			'an equals sign'       => array( 'a=b' ),
			'brackets'             => array( 'tab[]' ),
			'a dot'                => array( 'a.b' ),
			'a letter with accent' => array( 'onglet_é' ),
			'a line break at end'  => array( "tab\n" ),
			'markup'               => array( '"><b>' ),
		);
	}

	/**
	 * A missing or empty page address is refused (issue 5, answer 1(b)).
	 *
	 * @dataProvider no_urls
	 *
	 * @param array<string, mixed> $args The arguments.
	 */
	public function test_tabs_without_an_address_are_refused( array $args ): void {
		$this->expectException( InvalidArgumentException::class );
		self::printed(
			static function () use ( $args ): void {
				Page::tabs( self::tabbed(), $args );
			}
		);
	}

	/**
	 * Tabs without an address.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function no_urls(): array {
		return array(
			'left out' => array( array( 'tab' => 'general' ) ),
			'empty'    => array( array( 'url' => '' ) ),
		);
	}

	/**
	 * A plain list is held to a schema's rules for its tabs: an id starts with a lowercase letter
	 * and holds only lowercase letters, digits, hyphens and underscores, and a label is words. Any
	 * other is refused (issue 5, "Answers to the questions after building", 2).
	 *
	 * @dataProvider bad_lists
	 *
	 * @param array<array-key, mixed> $tabs The list.
	 */
	public function test_a_list_tab_of_another_form_is_refused( array $tabs ): void {
		$this->expectException( InvalidArgumentException::class );
		self::printed(
			static function () use ( $tabs ): void {
				Page::tabs( $tabs, array( 'url' => self::URL ) );
			}
		);
	}

	/**
	 * Lists with a tab of another form, each after a good one.
	 *
	 * @return array<string, array{0: array<array-key, mixed>}>
	 */
	public static function bad_lists(): array {
		$out = array();
		foreach (
			array(
				'an id with a capital' => array( 'General', 'General' ),
				'an id from a digit'   => array( '1st', 'First' ),
				'an id from a hyphen'  => array( '-a', 'A' ),
				'an id from an _'      => array( '_a', 'A' ),
				'an id with a space'   => array( 'a b', 'A' ),
				'an id with a dot'     => array( 'a.b', 'A' ),
				'an id with markup'    => array( 'a"><b>', 'A' ),
				'an empty id'          => array( '', 'A' ),
				'a number for an id'   => array( 0, 'A' ),
				'an empty label'       => array( 'b', '' ),
				'a label of spaces'    => array( 'b', '   ' ),
				'a number for a label' => array( 'b', 5 ),
				'no label'             => array( 'b', null ),
				'an array for a label' => array( 'b', array( 'label' => 'B' ) ),
			) as $case => [ $id, $label ]
		) {
			$out[ $case ] = array(
				array(
					'good' => 'Good',
					$id    => $label,
				),
			);
		}
		return $out;
	}

	/**
	 * The edge of a list tab's id: one lowercase letter, and every character it may hold, are taken
	 * (issue 5, "Answers to the questions after building", 2).
	 */
	public function test_a_list_tab_at_the_edge_of_its_form_is_drawn(): void {
		$form = self::drawn(
			static function (): void {
				Page::tabs(
					array(
						'a'       => 'A',
						'z9-_a'   => 'Z',
						'general' => 'General',
					),
					array( 'url' => self::URL )
				);
			}
		);
		$this->assertSame( array( 'A', 'Z', 'General' ), array_map( array( Form::class, 'text' ), $form->all( '//a' ) ) );
	}

	/**
	 * A schema without tabs, or an empty list, draws nothing (issue 5, answer 1 and "Answers to the
	 * questions after building", 2).
	 */
	public function test_no_tabs_draw_nothing(): void {
		$flat = SchemaTest::flat( array( 'name' => array( 'label' => 'Name' ) ) );
		foreach ( array(
			'a schema without tabs' => $flat,
			'an empty list'         => array(),
		) as $case => $tabs ) {
			$this->assertSame(
				'',
				trim(
					self::printed(
						static function () use ( $tabs ): void {
							Page::tabs( $tabs, array( 'url' => self::URL ) );
						}
					)
				),
				$case
			);
		}
	}

	/**
	 * The tabs' navigation is named by the label given, and has no empty name when none is given
	 * (issue 5, answer 1: Page::tabs()).
	 */
	public function test_the_tabs_navigation_takes_its_label(): void {
		$named = self::drawn(
			static function (): void {
				Page::tabs(
					self::tabbed(),
					array(
						'url'   => self::URL,
						'label' => 'Settings sections',
					)
				);
			}
		);
		$this->assertSame( 'Settings sections', $this->one( $named, '//nav' )->getAttribute( 'aria-label' ) );
		$plain = self::drawn(
			static function (): void {
				Page::tabs( self::tabbed(), array( 'url' => self::URL ) );
			}
		);
		$this->assertSame( array(), $plain->all( '//*[@aria-label=""] | //*[@aria-labelledby=""]' ), 'No element has an empty name.' );
	}

	// Sections.

	/**
	 * A section with a title has a band that holds an h2 with the title and the description, and
	 * the section is named by that h2. Two sections on one page have different ids (issue 5, answer
	 * 1: Page::section(). Decision 25: no two ids alike).
	 */
	public function test_a_titled_section_has_a_band_with_an_h2_that_names_it(): void {
		$form     = self::drawn(
			static function (): void {
				foreach ( array( 'One', 'Two' ) as $title ) {
					Page::section(
						array(
							'title'       => $title,
							'description' => "About $title",
						),
						static function () use ( $title ): void {
							echo '<p class="probe">Body of ' . esc_html( $title ) . '</p>';
						}
					);
				}
			}
		);
		$sections = self::top( $form );
		$this->assertCount( 2, $sections );
		$ids = array();
		foreach ( $sections as $index => $section ) {
			$title = 0 === $index ? 'One' : 'Two';
			$h2s   = $form->all( './/h2', $section );
			$this->assertCount( 1, $h2s, "$title: one h2." );
			$this->assertSame( $title, Form::text( $h2s[0] ) );
			$id = $h2s[0]->getAttribute( 'id' );
			$this->assertNotSame( '', $id, "$title: the h2 has an id." );
			$this->assertSame( $id, $section->getAttribute( 'aria-labelledby' ), "$title: the section is named by its h2." );
			$ids[] = $id;
			$band  = $h2s[0]->parentNode;
			$this->assertInstanceOf( DOMElement::class, $band );
			$this->assertFalse( $band->isSameNode( $section ), "$title: the h2 sits in a band of its own." );
			$this->assertStringContainsString( "About $title", Form::text( $band ), "$title: the description is in the band." );
			$body = $form->all( './/*[@class="probe"]', $section );
			$this->assertCount( 1, $body, "$title: the content is inside its section." );
			$this->assertFalse( $this->holds( $band, $body[0] ), "$title: the content is not in the band." );
		}
		$this->assertCount( 2, array_unique( $ids ), 'No two sections share an id.' );
		$this->assertCount( count( $form->all( '//*[@id]' ) ), array_unique( array_map( static fn ( DOMElement $e ): string => $e->getAttribute( 'id' ), $form->all( '//*[@id]' ) ) ), 'No two elements share an id.' );
	}

	/**
	 * A section with no title has no band and no heading, and still shows its description (issue
	 * 5, answer 2 and "Settled after the build: the band": a section with no title has no band).
	 */
	public function test_a_section_without_a_title_has_no_band(): void {
		$form    = self::drawn(
			static function (): void {
				Page::section(
					array( 'description' => 'About nothing' ),
					static function (): void {
						echo '<p class="probe">Body</p>';
					}
				);
			}
		);
		$section = self::top( $form )[0] ?? null;
		$this->assertInstanceOf( DOMElement::class, $section );
		$this->assertCount( 1, self::top( $form ) );
		$this->assertSame( array(), $form->all( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6 | //header' ), 'No heading and no band.' );
		$this->assertStringContainsString( 'About nothing', Form::text( $section ) );
		$this->assertCount( 1, $form->all( '//*[@class="probe"]' ) );
		$titled = self::drawn(
			static function (): void {
				Page::section(
					array( 'title' => 'Titled' ),
					static function (): void {
						echo '<p class="probe">Body</p>';
					}
				);
			}
		);
		$band   = $titled->all( '//h2' )[0]->parentNode ?? null;
		$this->assertInstanceOf( DOMElement::class, $band );
		$band_classes = self::classes( $band );
		foreach ( $form->all( '//*' ) as $element ) {
			$this->assertSame( array(), array_intersect( $band_classes, self::classes( $element ) ), 'Nothing in an untitled section carries the band\'s classes.' );
		}
	}

	/**
	 * A page's section and a schema's section drawn by the native renderer are one markup, so that
	 * both get the band: the section, its band, its title and its description carry the same
	 * classes (issue 5, answer 2: "on every titled section, the ones the native renderer already
	 * prints included").
	 */
	public function test_a_pages_section_and_the_renderers_share_one_markup(): void {
		$page     = self::drawn(
			static function (): void {
				Page::section(
					array(
						'title'       => 'Main',
						'description' => 'About main',
					),
					static function (): void {}
				);
			}
		);
		$schema   = new Schema(
			array(
				'sections' => array(
					'main' => array(
						'label'       => 'Main',
						'description' => 'About main',
						'fields'      => array( 'name' => array( 'label' => 'Name' ) ),
					),
				),
			)
		);
		$rendered = Form::draw( $schema );
		$shape    = function ( Form $form ): array {
			$h2      = $this->one( $form, '//h2[normalize-space(.)="Main"]' );
			$band    = $h2->parentNode;
			$section = $band?->parentNode;
			$this->assertInstanceOf( DOMElement::class, $band );
			$this->assertInstanceOf( DOMElement::class, $section );
			$description = $form->all( './/*[normalize-space(text())="About main"]', $band );
			$this->assertCount( 1, $description, 'The description is in the band.' );
			return array(
				'section'     => $section->tagName . ' ' . implode( ' ', self::classes( $section ) ),
				'band'        => $band->tagName . ' ' . implode( ' ', self::classes( $band ) ),
				'title'       => $h2->tagName . ' ' . implode( ' ', self::classes( $h2 ) ),
				'description' => $description[0]->tagName . ' ' . implode( ' ', self::classes( $description[0] ) ),
			);
		};
		$this->assertSame( $shape( $page ), $shape( $rendered ) );
	}

	// Notices.

	/**
	 * A notice takes one of the four statuses, and any other is refused, with a message or without
	 * (brief MR-05, fifth rule. Issue 5, answers 1(b) and 5. "Answers to the questions after
	 * building", 4: the status is still checked).
	 *
	 * @dataProvider bad_statuses
	 *
	 * @param string $status The status.
	 */
	public function test_a_notice_refuses_a_status_that_is_not_one_of_the_four( string $status ): void {
		foreach ( array( 'Saved.', '' ) as $message ) {
			try {
				self::printed(
					static function () use ( $status, $message ): void {
						Page::notice( $status, $message );
					}
				);
				$this->fail( "\"$status\" is refused with the message \"$message\"." );
			} catch ( InvalidArgumentException $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
	}

	/**
	 * A notice has its status's icon, and says its status in words before its message: "Success:",
	 * "Information:", "Warning:" or "Error:". The icon is hidden from assistive technology, and the
	 * four icons differ, so the status is never told by color alone (brief MR-05, fifth rule. Issue
	 * 5, answer 4(a). Spec, Accessibility).
	 */
	public function test_a_notice_has_its_icon_and_says_its_status_in_words_before_its_message(): void {
		$drawings = array();
		foreach ( self::STATUSES as $status => [ $word ] ) {
			$form   = self::drawn(
				static function () use ( $status ): void {
					Page::notice( $status, 'Settings saved.' );
				}
			);
			$notice = self::top( $form )[0] ?? null;
			$this->assertInstanceOf( DOMElement::class, $notice );
			$this->assertCount( 1, self::top( $form ), "$status: the notice is one element." );
			$this->assertSame( "$word: Settings saved.", Form::text( $notice ), "$status: the status in words, then the message." );
			$icons = self::icons( $form, $notice );
			$this->assertCount( 1, $icons, "$status: one icon, hidden from assistive technology." );
			$drawings[ $status ] = self::drawing( $icons[0] );
			$this->assertNotSame( '', $drawings[ $status ] );
		}
		$this->assertCount( 4, array_unique( $drawings ), 'Each status has an icon of its own.' );
	}

	/**
	 * A notice's words are not drawn when its message is empty, since a message may come from
	 * data: nothing is printed (issue 5, "Answers to the questions after building", 4).
	 */
	public function test_a_notice_with_an_empty_message_draws_nothing(): void {
		foreach ( array_keys( self::STATUSES ) as $status ) {
			foreach ( array( array(), array( 'dismissible' => true ) ) as $args ) {
				$this->assertSame(
					'',
					self::printed(
						static function () use ( $status, $args ): void {
							Page::notice( $status, '', $args );
						}
					),
					"$status: an empty message prints nothing."
				);
			}
		}
	}

	/**
	 * A dismissible notice carries WordPress's notice, is-dismissible and inline classes, so that
	 * wp-admin's own script adds its close button and leaves the notice where it is drawn. One
	 * that is not dismissible carries none of them, so WordPress neither moves it nor styles it
	 * (issue 5, answer 3(a). Decision 9: no JavaScript of Mood Ring's own).
	 */
	public function test_a_dismissible_notice_carries_wordpress_dismissal_classes_and_no_other_does(): void {
		$wordpress = array( 'notice', 'is-dismissible', 'inline' );
		foreach ( array_keys( self::STATUSES ) as $status ) {
			foreach ( array(
				'dismissible'     => array( 'dismissible' => true ),
				'not dismissible' => array( 'dismissible' => false ),
				'left out'        => array(),
			) as $case => $args ) {
				$form   = self::drawn(
					static function () use ( $status, $args ): void {
						Page::notice( $status, 'Saved.', $args );
					}
				);
				$notice = self::top( $form )[0] ?? null;
				$this->assertInstanceOf( DOMElement::class, $notice );
				$classes = self::classes( $notice );
				if ( 'dismissible' === $case ) {
					$this->assertSame( array(), array_diff( $wordpress, $classes ), "$status, $case: the notice carries notice, is-dismissible and inline." );
				} else {
					$this->assertSame( array(), array_intersect( $wordpress, $classes ), "$status, $case: the notice carries none of WordPress's dismissal classes." );
				}
				foreach ( $form->all( '//*' ) as $element ) {
					$own = $element->isSameNode( $notice ) && 'dismissible' === $case ? $wordpress : array();
					foreach ( self::classes( $element ) as $class ) {
						$this->assertTrue( str_starts_with( $class, 'moodring-' ) || str_starts_with( $class, 'is-' ) || str_starts_with( $class, 'has-' ) || in_array( $class, $own, true ), "$status, $case: \"$class\" on {$element->tagName} is Mood Ring's own, or one of WordPress's dismissal classes on a dismissible notice." );
					}
					foreach ( $element->attributes ?? array() as $attribute ) {
						$this->assertDoesNotMatchRegularExpression( '/^on/i', (string) $attribute->nodeName, "$status, $case: no script." );
					}
				}
				$this->assertSame( array(), $form->all( '//script | //button' ), "$status, $case: no script and no button of Mood Ring's own." );
			}
		}
	}

	// Badges.

	/**
	 * A badge refuses a status that is not one of the four, through both helpers, with words or
	 * without (brief MR-05, fifth rule. Issue 5, answer 1(b) and "Answers to the questions after
	 * building", 4).
	 *
	 * @dataProvider bad_statuses
	 *
	 * @param string $status The status.
	 */
	public function test_a_badge_refuses_a_status_that_is_not_one_of_the_four( string $status ): void {
		foreach ( array( 'Published', '' ) as $text ) {
			foreach ( array( 'badge', 'get_badge' ) as $helper ) {
				try {
					self::printed(
						static function () use ( $helper, $status, $text ): void {
							'badge' === $helper ? Page::badge( $status, $text ) : Page::get_badge( $status, $text );
						}
					);
					$this->fail( "$helper(): \"$status\" is refused with the words \"$text\"." );
				} catch ( InvalidArgumentException $e ) {
					$this->assertNotSame( '', $e->getMessage() );
				}
			}
		}
	}

	/**
	 * A badge shows its status's icon and the product's words, and the four icons differ.
	 * get_badge() returns what badge() prints, and prints nothing itself (brief MR-05, fifth rule.
	 * Issue 5, answers 1(a) and 4(a)).
	 */
	public function test_a_badge_shows_its_icon_and_the_products_words_and_get_badge_returns_it(): void {
		$drawings = array();
		foreach ( array_keys( self::STATUSES ) as $status ) {
			$printed  = self::printed(
				static function () use ( $status ): void {
					Page::badge( $status, 'Published' );
				}
			);
			$returned = null;
			$echoed   = self::printed(
				static function () use ( $status, &$returned ): void {
					$returned = Page::get_badge( $status, 'Published' );
				}
			);
			$this->assertSame( '', $echoed, "$status: get_badge() prints nothing." );
			$this->assertSame( $printed, $returned, "$status: get_badge() returns what badge() prints." );
			$form  = new Form( $printed, 'moodring' );
			$badge = self::top( $form )[0] ?? null;
			$this->assertInstanceOf( DOMElement::class, $badge );
			$this->assertCount( 1, self::top( $form ), "$status: the badge is one element." );
			$this->assertSame( 'Published', Form::text( $badge ), "$status: the product's words, shown." );
			$icons = self::icons( $form, $badge );
			$this->assertCount( 1, $icons, "$status: one icon, hidden from assistive technology." );
			$drawings[ $status ] = self::drawing( $icons[0] );
		}
		$this->assertCount( 4, array_unique( $drawings ), 'Each status has an icon of its own.' );
	}

	/**
	 * A badge with empty words draws nothing, and get_badge() returns an empty string (issue 5,
	 * "Answers to the questions after building", 4).
	 */
	public function test_a_badge_with_empty_words_draws_nothing(): void {
		foreach ( array_keys( self::STATUSES ) as $status ) {
			$this->assertSame(
				'',
				self::printed(
					static function () use ( $status ): void {
						Page::badge( $status, '' );
					}
				),
				"$status: badge() prints nothing."
			);
			$this->assertSame( '', Page::get_badge( $status, '' ), "$status: get_badge() returns ''." );
		}
	}

	// The status table.

	/**
	 * Every row of the status table: one at each level.
	 *
	 * @return list<array<string, string>>
	 */
	private static function rows(): array {
		$out = array();
		foreach ( array_keys( self::STATUSES ) as $status ) {
			$out[] = array(
				'label'  => "Label $status",
				'status' => $status,
				'value'  => "Value $status",
				'note'   => "Note $status",
			);
		}
		return $out;
	}

	/**
	 * The status table marks each row with its level, which has an icon and is named in words that
	 * are shown: "Good", "Information", "Warning" or "Error". Each row's label is its header, and
	 * its value and its note are in it (brief MR-05, sixth rule. Issue 5, answers 4(a) and 5).
	 */
	public function test_the_status_table_names_each_rows_level_in_words_beside_an_icon(): void {
		$form = self::drawn(
			static function (): void {
				Page::status_table( self::rows() );
			}
		);
		$this->assertCount( 1, self::top( $form ), 'The table is one element.' );
		$table = $this->one( $form, '//table' );
		$rows  = $form->all( './/tr[.//th[@scope="row"]]', $table );
		$this->assertCount( 4, $rows, 'One row for each check, each with a row header.' );
		$drawings = array();
		foreach ( array_values( self::STATUSES ) as $index => [ , $word ] ) {
			$status = array_keys( self::STATUSES )[ $index ];
			$row    = $rows[ $index ];
			$this->assertSame( "Label $status", Form::text( $form->all( './/th[@scope="row"]', $row )[0] ), "$status: the label is the row's header." );
			$cells = array_map( array( Form::class, 'text' ), $form->all( './td', $row ) );
			$this->assertContains( $word, $cells, "$status: the level is shown in a cell of its own, \"$word\"." );
			$this->assertSame( array( "Label $status", $word, "Value $status", "Note $status" ), self::words( $row ), "$status: the label, the level, the value and the note, each in words of its own." );
			$cell = array_values( array_filter( $form->all( './td', $row ), static fn ( DOMElement $td ): bool => Form::text( $td ) === $word ) )[0];
			$this->assertFalse( Form::is_hidden( $cell ), "$status: the word is shown." );
			$icons = self::icons( $form, $cell );
			$this->assertCount( 1, $icons, "$status: the level has one icon beside its word." );
			$drawings[ $status ] = self::drawing( $icons[0] );
		}
		$this->assertCount( 4, array_unique( $drawings ), 'Each level has an icon of its own.' );
	}

	/**
	 * The rows are drawn in the order given, whatever their keys, as Backplane's checks() keys them
	 * (issue 5, answer 1: "as Backplane's Diagnostics::checks() gives them").
	 */
	public function test_the_status_tables_rows_keep_their_order(): void {
		$rows = array(
			'zeta'  => array(
				'label'  => 'Zeta',
				'status' => 'error',
				'value'  => 'Z',
			),
			'alpha' => array(
				'label'  => 'Alpha',
				'status' => 'success',
				'value'  => 'A',
			),
			7       => array(
				'label'  => 'Seven',
				'status' => 'info',
				'value'  => '7',
			),
		);
		$form = self::drawn(
			static function () use ( $rows ): void {
				Page::status_table( $rows );
			}
		);
		$this->assertSame( array( 'Zeta', 'Alpha', 'Seven' ), array_map( array( Form::class, 'text' ), $form->all( '//th[@scope="row"]' ) ) );
	}

	/**
	 * Words in a row that are missing, empty or not a string are drawn as none, and the row is
	 * still drawn with its level. A row with no note draws no note (issue 5, "Answers to the
	 * questions after building", 3(a)).
	 */
	public function test_a_rows_missing_words_are_drawn_empty(): void {
		$rows = array(
			array( 'status' => 'warning' ),
			array(
				'status' => 'error',
				'label'  => 5,
				'value'  => array( 'x' ),
				'note'   => null,
			),
			array(
				'status' => 'info',
				'label'  => 'Only a label',
				'note'   => '',
			),
		);
		$form = self::drawn(
			static function () use ( $rows ): void {
				Page::status_table( $rows );
			}
		);
		$trs  = $form->all( '//tr[.//th[@scope="row"]]' );
		$this->assertCount( 3, $trs );
		$this->assertSame( array( 'Warning' ), self::words( $trs[0] ), 'A row with only a status says its level.' );
		$this->assertSame( array( 'Error' ), self::words( $trs[1] ), 'Words that are not a string are drawn as none.' );
		$this->assertSame( array( 'Only a label', 'Information' ), self::words( $trs[2] ), 'An empty note is drawn as none.' );

		// A note is drawn as an element of its own, and a row with none draws no element for it.
		$elements = static function ( string $note ): int {
			$form = self::drawn(
				static function () use ( $note ): void {
					Page::status_table(
						array(
							array(
								'label'  => 'L',
								'status' => 'info',
								'value'  => 'V',
								'note'   => $note,
							),
						)
					);
				}
			);
			return count( $form->all( '//tr//*' ) );
		};
		$this->assertSame( $elements( 'A note' ) - 1, $elements( '' ), 'An empty note draws no element.' );
		$left_out = self::drawn(
			static function (): void {
				Page::status_table(
					array(
						array(
							'label'  => 'L',
							'status' => 'info',
							'value'  => 'V',
						),
					)
				);
			}
		);
		$this->assertSame( $elements( '' ), count( $left_out->all( '//tr//*' ) ), 'A note left out draws what an empty one draws.' );
		$this->assertStringNotContainsString( 'Array', $form->html );
	}

	/**
	 * A row that is not an array, or whose status is missing or not one of the four, is refused
	 * (issue 5, "Answers to the questions after building", 3(a)).
	 *
	 * @dataProvider bad_rows
	 *
	 * @param mixed $row The row.
	 */
	public function test_a_row_that_is_not_an_array_or_has_no_good_status_is_refused( $row ): void {
		$this->expectException( InvalidArgumentException::class );
		self::printed(
			static function () use ( $row ): void {
				Page::status_table(
					array(
						array(
							'label'  => 'Fine',
							'status' => 'success',
						),
						$row,
					)
				);
			}
		);
	}

	/**
	 * Rows that are refused.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function bad_rows(): array {
		$out = array(
			'a string'           => array( 'PHP 8.3' ),
			'null'               => array( null ),
			'a number'           => array( 1 ),
			'no status'          => array( array( 'label' => 'PHP' ) ),
			'a status of null'   => array( array( 'status' => null ) ),
			'a status of a list' => array( array( 'status' => array( 'error' ) ) ),
		);
		foreach ( self::bad_statuses() as $case => [ $status ] ) {
			$out[ "a status that is $case" ] = array(
				array(
					'label'  => 'PHP',
					'status' => $status,
				),
			);
		}
		return $out;
	}

	/**
	 * A status table with no rows draws nothing (issue 5, "Answers to the questions after
	 * building", 5(a)).
	 */
	public function test_a_status_table_with_no_rows_draws_nothing(): void {
		$this->assertSame(
			'',
			self::printed(
				static function (): void {
					Page::status_table( array() );
				}
			)
		);
	}

	// Escaping.

	/**
	 * Draws a whole page, with every string a product can give set to one mark.
	 *
	 * @param string $mark The words, with %s where the place's name goes.
	 * @return array{0: Form, 1: array<string, string>, 2: array<string, string>}
	 */
	private static function whole_page( string $mark ): array {
		$say   = static fn ( string $where ): string => sprintf( $mark, $where );
		$texts = array();
		foreach ( array( 'title', 'version', 'tab-a', 'tab-b', 'section-title', 'section-description', 'untitled-description', 'notice', 'dismissible', 'badge', 'row-label', 'row-value', 'row-note' ) as $where ) {
			$texts[ $where ] = $say( $where );
		}
		$attrs = array(
			'scheme'   => $say( 'scheme' ),
			'logo_alt' => $say( 'logo_alt' ),
			'nav'      => $say( 'nav' ),
		);
		$html  = self::printed(
			static function () use ( $texts, $attrs ): void {
				Page::draw(
					array( 'scheme' => $attrs['scheme'] ),
					static function () use ( $texts, $attrs ): void {
						Page::header(
							array(
								'title'    => $texts['title'],
								'logo'     => 'https://example.test/logo.svg?a=1&b="><script>alert(3)</script>',
								'logo_alt' => $attrs['logo_alt'],
								'version'  => $texts['version'],
							)
						);
						Page::tabs(
							array(
								'a' => $texts['tab-a'],
								'b' => $texts['tab-b'],
							),
							array(
								'url'   => self::URL . '&x="><script>alert(4)</script>',
								'tab'   => 'b',
								'label' => $attrs['nav'],
							)
						);
						Page::section(
							array(
								'title'       => $texts['section-title'],
								'description' => $texts['section-description'],
							),
							static function () use ( $texts ): void {
								foreach ( array_keys( self::STATUSES ) as $status ) {
									Page::notice( $status, $texts['notice'] );
									Page::notice( $status, $texts['dismissible'], array( 'dismissible' => true ) );
									Page::badge( $status, $texts['badge'] );
								}
								Page::status_table(
									array(
										array(
											'label'  => $texts['row-label'],
											'status' => 'warning',
											'value'  => $texts['row-value'],
											'note'   => $texts['row-note'],
										),
									)
								);
							}
						);
						Page::section(
							array( 'description' => $texts['untitled-description'] ),
							static function (): void {}
						);
					}
				);
			}
		);
		return array( new Form( $html, 'moodring' ), $texts, $attrs );
	}

	/**
	 * Everything a page helper prints is escaped. The same page is drawn with plain words and with
	 * markup and quotes in every string a product can give. Escaped, the two parse to the same
	 * elements with the same attributes, in the same order, and every string reads back exactly as
	 * given, neither run as markup nor escaped twice. This reads over every element printed, so it
	 * fails on a string printed bare in a place no test names (brief MR-05, last rule. AGENTS.md
	 * rule 11).
	 */
	public function test_everything_the_page_helpers_print_is_escaped(): void {
		[ $form, $texts, $attrs ] = self::whole_page( self::HOSTILE );
		[ $plain ]                = self::whole_page( '%s plain' );

		$shape = static fn ( Form $f ): array => array_map(
			static function ( DOMElement $e ): string {
				$names = array();
				foreach ( $e->attributes ?? array() as $attribute ) {
					$names[] = $attribute->nodeName;
				}
				sort( $names );
				return $e->tagName . '[' . implode( ' ', $names ) . ']';
			},
			$f->elements()
		);
		$this->assertSame( $shape( $plain ), $shape( $form ), 'Markup in a string changes no element and no attribute.' );
		$this->assertStringNotContainsString( '<script>', $form->html );
		$this->assertStringNotContainsString( '<b class', $form->html );

		$body = Form::text( $form->document->getElementsByTagName( 'body' )->item( 0 ) ?? $form->document );
		foreach ( $texts as $where => $text ) {
			$this->assertStringContainsString( Form::text( new \DOMText( $text ) ), $body, "$where reads back as given, escaped once." );
		}
		$values = array();
		foreach ( $form->elements() as $element ) {
			foreach ( $element->attributes ?? array() as $attribute ) {
				$values[] = $attribute->nodeValue;
			}
		}
		foreach ( $attrs as $where => $value ) {
			$this->assertContains( $value, $values, "$where is an attribute, escaped once." );
		}
		$this->assertStringContainsString( $texts['badge'], Form::text( ( new Form( Page::get_badge( 'info', $texts['badge'] ), 'moodring' ) )->document ), 'get_badge() returns its words escaped once.' );
		$this->assertStringNotContainsString( '<b class', Page::get_badge( 'info', $texts['badge'] ) );
	}

	/**
	 * Nothing a page helper prints runs script, whatever it is given: no script or style element, no
	 * event attribute, and no address that runs script (AGENTS.md rule 9. Decision 9).
	 */
	public function test_nothing_the_page_helpers_print_runs_script(): void {
		[ $form ] = self::whole_page( self::HOSTILE );
		$this->assertSame( array(), $form->all( '//script | //style | //iframe | //object | //embed' ) );
		$seen = 0;
		foreach ( $form->elements() as $element ) {
			foreach ( $element->attributes ?? array() as $attribute ) {
				++$seen;
				$this->assertDoesNotMatchRegularExpression( '/^on/i', (string) $attribute->nodeName, "{$element->tagName} has no event attribute." );
				if ( in_array( $attribute->nodeName, array( 'href', 'src', 'action', 'formaction' ), true ) ) {
					$this->assertDoesNotMatchRegularExpression( '/^\s*(?:javascript|data|vbscript):/i', (string) $attribute->nodeValue, "{$element->tagName}'s {$attribute->nodeName} runs no script." );
					$this->assertStringNotContainsString( '"', (string) $attribute->nodeValue, "{$element->tagName}'s {$attribute->nodeName} is escaped as an address." );
				}
			}
		}
		$this->assertGreaterThan( 0, $seen );
		$links = self::drawn(
			static function (): void {
				Page::tabs( array( 'a' => 'A' ), array( 'url' => 'javascript:alert(1)//' ) );
			}
		);
		foreach ( $links->all( '//a' ) as $link ) {
			$this->assertDoesNotMatchRegularExpression( '/^\s*javascript:/i', $link->getAttribute( 'href' ), 'A tab\'s address is escaped as an address.' );
		}
	}

	/**
	 * The page helpers draw no product's name of their own: a page drawn with a scheme that is not
	 * a product's, and with the product's words set to marks, names none of the products, in its
	 * words or in its markup (brief MR-05, first rule. AGENTS.md rule 12).
	 */
	public function test_a_page_names_no_product_but_what_it_is_given(): void {
		[ $form ] = self::whole_page( '%s plain' );
		$schemes  = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/tokens/schemes.json' ), true );
		$this->assertIsArray( $schemes );
		foreach ( array_merge( array_keys( $schemes['schemes'] ), array( 'helm' ) ) as $product ) {
			$this->assertStringNotContainsStringIgnoringCase( (string) $product, $form->html, "The page names $product." );
		}
	}

	/**
	 * Each helper's output parses as it was printed: every element it opens, it closes, so that
	 * what follows it on the screen is not swallowed (issue 5, answer 1: draw() and section() take
	 * a callable "so the scope is always closed").
	 */
	public function test_every_helper_closes_what_it_opens(): void {
		$calls = array(
			'draw'         => static function (): void {
				Page::draw( array( 'scheme' => 'x' ), static function (): void {} );
			},
			'header'       => static function (): void {
				Page::header(
					array(
						'title'   => 'T',
						'logo'    => 'https://example.test/l.svg',
						'version' => '1',
					)
				);
			},
			'tabs'         => static function (): void {
				Page::tabs( self::tabbed(), array( 'url' => self::URL ) );
			},
			'section'      => static function (): void {
				Page::section(
					array(
						'title'       => 'T',
						'description' => 'D',
					),
					static function (): void {}
				);
			},
			'notice'       => static function (): void {
				Page::notice( 'error', 'M', array( 'dismissible' => true ) );
			},
			'badge'        => static function (): void {
				Page::badge( 'success', 'B' );
			},
			'status_table' => static function (): void {
				Page::status_table( self::rows() );
			},
		);
		foreach ( $calls as $helper => $call ) {
			$form  = self::drawn(
				static function () use ( $call ): void {
					$call();
					echo '<p id="after">After</p>';
				}
			);
			$after = $this->one( $form, '//*[@id="after"]' );
			$this->assertSame( 'body', $after->parentNode?->nodeName, "$helper(): what is printed after it sits beside it, not inside it." );
		}
	}

	/**
	 * A page is drawn the way the pull request's account shows, end to end, and its parts sit in
	 * its scope: the header, the tabs, a section and what the section holds (issue 5, answer 1).
	 */
	public function test_a_whole_page_holds_its_parts_in_its_scope(): void {
		[ $form ] = self::whole_page( '%s plain' );
		$scope    = self::top( $form )[0] ?? null;
		$this->assertInstanceOf( DOMElement::class, $scope );
		$this->assertCount( 1, self::top( $form ) );
		foreach ( array( '//h1', '//nav', '//h2', '//table', '//img' ) as $query ) {
			foreach ( $form->all( $query ) as $element ) {
				$this->assertTrue( $this->holds( $scope, $element ), "$query is inside the scope." );
			}
		}
		$this->assertNotSame( array(), $form->all( '//h2' ) );
	}

	// The second round (issue 5, "Settled after the first review". The review of #30 at 6f29e4d,
	// findings 5 and 6).

	/**
	 * Blank words: spaces, a tab, line ends and a mix of them, as trim() knew them, and white
	 * space as Unicode defines it: a no-break space, an ideographic space, a mix of those with
	 * ASCII spaces, a form feed, and every white space character at once (issue 36, "Settled", 1,
	 * and "Settled after the build", 2. Decision 34). Every test of a helper's blank words runs on
	 * each. A NUL is blank too, but DOM's parser stops at one, so BlankWordsTest reads it in the
	 * markup as printed.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function blanks(): array {
		return array(
			'one space'                      => array( ' ' ),
			'spaces'                         => array( '   ' ),
			'a tab'                          => array( "\t" ),
			'a line end'                     => array( "\n" ),
			'a mix'                          => array( " \r\n\t " ),
			'a vertical tab'                 => array( "\x0B" ),
			'a no-break space'               => array( "\u{00A0}" ),
			'an ideographic space'           => array( "\u{3000}" ),
			'a mix with ASCII spaces'        => array( " \u{00A0}\t\u{3000} \n\u{00A0}" ),
			'a form feed'                    => array( "\f" ),
			'every white space character'    => array( BlankWordsTest::every_white_space() ),
			'a narrow no-break space, alone' => array( "\u{202F}" ),
		);
	}

	/**
	 * Markup with each section's counted id taken out, so that two drawings that differ only in
	 * where the counter stood read the same.
	 *
	 * @param string $html The markup.
	 */
	private static function without_counted_ids( string $html ): string {
		return (string) preg_replace( '/moodring-section-\d+/', 'moodring-section-N', $html );
	}

	/**
	 * Blank words are no words, in every helper that takes words a product
	 * may get from data: a notice with such a message prints nothing, dismissible or not; a badge
	 * prints nothing and get_badge() returns ''; a section with such a title is drawn as one with
	 * no title, with no band, no heading and no name, and its description starts its body; and a
	 * header with such a version prints what a header with no version prints (issue 5, "Settled
	 * after the first review", 4, and "Answers to the questions after building", 4. The review of
	 * #30 at 6f29e4d, findings 5 and 6).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_blank_words_draw_what_no_words_draw( string $blank ): void {
		foreach ( array_keys( self::STATUSES ) as $status ) {
			foreach ( array( array(), array( 'dismissible' => true ) ) as $args ) {
				$this->assertSame(
					'',
					self::printed(
						static function () use ( $status, $blank, $args ): void {
							Page::notice( $status, $blank, $args );
						}
					),
					"$status: a notice whose message is " . (string) json_encode( $blank ) . ' prints nothing.'
				);
			}
			$this->assertSame(
				'',
				self::printed(
					static function () use ( $status, $blank ): void {
						Page::badge( $status, $blank );
					}
				),
				"$status: badge() prints nothing."
			);
			$this->assertSame( '', Page::get_badge( $status, $blank ), "$status: get_badge() returns ''." );
		}

		$section = static function ( array $args ): string {
			return self::without_counted_ids(
				self::printed(
					static function () use ( $args ): void {
						Page::section(
							$args,
							static function (): void {
								echo '<p class="probe">Body</p>';
							}
						);
					}
				)
			);
		};
		foreach ( array(
			'with a description' => array( 'description' => 'About it' ),
			'alone'              => array(),
		) as $case => $rest ) {
			$blank_title = $section( array_merge( array( 'title' => $blank ), $rest ) );
			$this->assertSame( $section( $rest ), $blank_title, "A section $case whose title is blank is drawn as one with no title." );
			$form = new Form( $blank_title, 'moodring' );
			$this->assertSame( array(), $form->all( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6 | //header | //*[@aria-labelledby] | //*[@aria-label]' ), "A section $case whose title is blank has no band, no heading and no name." );
		}

		$header = static function ( array $extra ): string {
			return self::printed(
				static function () use ( $extra ): void {
					Page::header( array_merge( array( 'title' => 'Example settings' ), $extra ) );
				}
			);
		};
		$this->assertSame( $header( array() ), $header( array( 'version' => $blank ) ), 'A blank version draws what no version draws.' );
		$this->assertStringNotContainsString( 'Version', $header( array( 'version' => $blank ) ) );
	}

	/**
	 * Only blank words are no words: words with spaces around them are
	 * drawn, in a notice, a badge, get_badge(), a section's title and a header's version, so that
	 * the test above cannot pass by drawing nothing for everything (issue 5, "Settled after the
	 * first review", 4).
	 */
	public function test_words_with_spaces_around_them_are_still_drawn(): void {
		$words = " \t1.4.0 ";
		$this->assertStringContainsString( '1.4.0', self::printed( static fn () => Page::notice( 'info', $words ) ) );
		$this->assertStringContainsString( '1.4.0', self::printed( static fn () => Page::badge( 'info', $words ) ) );
		$this->assertStringContainsString( '1.4.0', Page::get_badge( 'info', $words ) );
		$form = self::drawn(
			static function () use ( $words ): void {
				Page::section( array( 'title' => $words ), static function (): void {} );
			}
		);
		$this->assertSame( '1.4.0', trim( Form::text( $this->one( $form, '//h2' ) ) ), 'A title with spaces around it is a title.' );
		$header = self::drawn(
			static function () use ( $words ): void {
				Page::header(
					array(
						'title'   => 'Example settings',
						'version' => $words,
					)
				);
			}
		);
		$top    = self::top( $header )[0] ?? null;
		$this->assertInstanceOf( DOMElement::class, $top );
		$this->assertSame( array( 'Example settings', 'Version 1.4.0' ), self::words( $top ), 'A version with spaces around it is drawn.' );
	}

	/**
	 * A section's description, a status row's note and the tabs' label that are empty once
	 * trimmed are not drawn: a section prints what it prints with no description, titled and not,
	 * so it has no empty paragraph; a row prints what it prints with no note; and the tabs print
	 * what they print with no label, so the navigation has no aria-label at all (issue 5, "Settled
	 * after the second review", 3. The second review of #30, finding 5).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_a_blank_description_note_or_tabs_label_is_not_drawn( string $blank ): void {
		$section = static function ( array $args ): string {
			return self::without_counted_ids(
				self::printed(
					static function () use ( $args ): void {
						Page::section(
							$args,
							static function (): void {
								echo '<p class="probe">Body</p>';
							}
						);
					}
				)
			);
		};
		foreach ( array(
			'with a title'  => array( 'title' => 'Main' ),
			'with no title' => array(),
		) as $case => $rest ) {
			$drawn = $section( array_merge( $rest, array( 'description' => $blank ) ) );
			$this->assertSame( $section( $rest ), $drawn, "A section $case whose description is blank is drawn as one with no description." );
			$form = new Form( $drawn, 'moodring' );
			$this->assertCount( 1, $form->all( '//p' ), "A section $case whose description is blank has no paragraph but its body's." );
			$this->assertSame( array(), $form->all( '//*[@aria-describedby]' ), "A section $case whose description is blank is described by nothing." );
		}

		$row = static function ( array $extra ): string {
			return self::printed(
				static function () use ( $extra ): void {
					Page::status_table(
						array(
							array_merge(
								array(
									'label'  => 'Cron',
									'status' => 'warning',
									'value'  => 'Late',
								),
								$extra
							),
						)
					);
				}
			);
		};
		$this->assertSame( $row( array() ), $row( array( 'note' => $blank ) ), 'A row whose note is blank is drawn as one with no note.' );
		$this->assertSame( array( 'Cron', 'Warning', 'Late' ), self::words( $this->one( new Form( $row( array( 'note' => $blank ) ), 'moodring' ), '//tr' ) ), 'A row whose note is blank shows its label, its level and its value.' );

		$tabs = static function ( array $extra ): string {
			return self::printed(
				static function () use ( $extra ): void {
					Page::tabs( self::tabbed(), array_merge( array( 'url' => self::URL ), $extra ) );
				}
			);
		};
		$this->assertSame( $tabs( array() ), $tabs( array( 'label' => $blank ) ), 'Tabs whose label is blank are drawn as tabs with no label.' );
		$this->assertSame( array(), ( new Form( $tabs( array( 'label' => $blank ) ), 'moodring' ) )->all( '//*[@aria-label] | //*[@aria-labelledby]' ), 'Tabs whose label is blank print no aria-label.' );
	}

	/**
	 * The other side of the test above: a description, a note and a tabs' label with spaces
	 * around words are drawn, so that it cannot pass by drawing none of them (issue 5, "Settled
	 * after the first review", 4).
	 */
	public function test_a_description_note_or_tabs_label_with_spaces_around_it_is_drawn(): void {
		$words   = " \t1.4.0 ";
		$section = self::drawn(
			static function () use ( $words ): void {
				Page::section( array( 'description' => $words ), static function (): void {} );
			}
		);
		$this->assertSame( array( '1.4.0' ), self::words( $this->one( $section, '//section' ) ), 'A description with spaces around it is drawn.' );
		$table = self::drawn(
			static function () use ( $words ): void {
				Page::status_table(
					array(
						array(
							'label'  => 'Cron',
							'status' => 'warning',
							'value'  => 'Late',
							'note'   => $words,
						),
					)
				);
			}
		);
		$this->assertSame( array( 'Cron', 'Warning', 'Late', '1.4.0' ), self::words( $this->one( $table, '//tr' ) ), 'A note with spaces around it is drawn.' );
		$tabs = self::drawn(
			static function () use ( $words ): void {
				Page::tabs(
					self::tabbed(),
					array(
						'url'   => self::URL,
						'label' => $words,
					)
				);
			}
		);
		$this->assertSame( '1.4.0', trim( $this->one( $tabs, '//nav' )->getAttribute( 'aria-label' ) ), 'A label with spaces around it names the tabs.' );
	}

	/**
	 * A status row's label and value that are empty once trimmed stay as settled: each is an empty
	 * cell, and the row is drawn with its level (issue 5, "Settled after the second review", 3,
	 * last sentence. "Answers to the questions after building", 3(a)).
	 *
	 * @dataProvider blanks
	 *
	 * @param string $blank The words.
	 */
	public function test_a_blank_label_or_value_in_a_status_row_is_an_empty_cell( string $blank ): void {
		$form = self::drawn(
			static function () use ( $blank ): void {
				Page::status_table(
					array(
						array(
							'label'  => $blank,
							'status' => 'error',
							'value'  => $blank,
						),
					)
				);
			}
		);
		$tr   = $this->one( $form, '//tr' );
		$this->assertCount( 1, $form->all( './th[@scope="row"]', $tr ), 'The label is still its cell.' );
		$this->assertSame( '', trim( Form::text( $form->all( './th', $tr )[0] ) ), 'A blank label is an empty cell.' );
		$this->assertSame( array( 'Error' ), self::words( $tr ), 'The row says its level, and nothing else.' );
		$this->assertCount( 3, $form->all( './th | ./td', $tr ), 'The row keeps its three cells.' );
	}

	/**
	 * The attributes that name other elements by id.
	 */
	private const ID_REFERENCES = array( 'aria-labelledby', 'aria-describedby', 'aria-controls', 'aria-owns', 'aria-details', 'aria-errormessage', 'aria-flowto', 'aria-activedescendant', 'for', 'headers', 'list', 'form' );

	/**
	 * Every id a page refers to is on the page, and an element that names a part by id names one
	 * with words. Read over every attribute of every element of a page with a titled section, a
	 * section with no title, one with a blank title, a header, tabs, notices, badges and a status
	 * table, so that a reference no test names fails too. A section with no title has no name
	 * that points at nothing (the review of #30 at 6f29e4d, finding 6. Decision 25).
	 */
	public function test_every_id_a_page_refers_to_is_on_it_with_words(): void {
		$form = self::drawn(
			static function (): void {
				Page::draw(
					array( 'scheme' => 'example' ),
					static function (): void {
						Page::header(
							array(
								'title'   => 'Example settings',
								'version' => '1.4.0',
							)
						);
						Page::tabs(
							array(
								'a' => 'A',
								'b' => 'B',
							),
							array(
								'url'   => self::URL,
								'label' => 'Sections',
							)
						);
						foreach ( array(
							array(
								'title'       => 'Titled',
								'description' => 'About',
							),
							array( 'description' => 'Untitled' ),
							array(
								'title'       => '  ',
								'description' => 'Blank',
							),
							array(),
						) as $args ) {
							Page::section(
								$args,
								static function (): void {
									Page::notice( 'error', 'Failed.' );
									Page::notice( 'info', 'Saved.', array( 'dismissible' => true ) );
									Page::badge( 'success', 'Ready' );
									Page::status_table(
										array(
											array(
												'label'  => 'PHP',
												'status' => 'success',
												'value'  => '8.3',
												'note'   => 'Fine.',
											),
										)
									);
								}
							);
						}
					}
				);
			}
		);
		$ids  = array();
		foreach ( $form->all( '//*[@id]' ) as $element ) {
			$ids[ $element->getAttribute( 'id' ) ] = $element;
		}
		$checked = 0;
		foreach ( $form->all( '//*' ) as $element ) {
			foreach ( $element->attributes ?? array() as $attr ) {
				if ( ! $attr instanceof \DOMAttr || ! in_array( strtolower( $attr->name ), self::ID_REFERENCES, true ) ) {
					continue;
				}
				$refs = preg_split( '/\s+/', trim( $attr->value ) );
				$this->assertNotSame( array( '' ), $refs, "{$element->tagName} has an empty {$attr->name}." );
				foreach ( (array) $refs as $ref ) {
					$this->assertArrayHasKey( (string) $ref, $ids, "{$element->tagName}'s {$attr->name} names $ref, which is not on the page." );
					if ( str_starts_with( $attr->name, 'aria-label' ) || 'aria-describedby' === $attr->name ) {
						$this->assertNotSame( '', trim( Form::text( $ids[ (string) $ref ] ) ), "{$element->tagName}'s {$attr->name} names $ref, which has no words." );
					}
					++$checked;
				}
			}
		}
		$this->assertGreaterThan( 0, $checked, 'The titled section is named by its heading.' );
		$sections = $form->all( '//section' );
		$this->assertCount( 4, $sections );
		foreach ( array_slice( $sections, 1 ) as $index => $section ) {
			$this->assertFalse( $section->hasAttribute( 'aria-labelledby' ) || $section->hasAttribute( 'aria-label' ), "Section $index, with no title, has no name." );
		}
	}
}
