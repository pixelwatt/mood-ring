<?php
/**
 * WordPress's list tables on one of Mood Ring's screens, for the tests of the skin (MR-06, issue 6).
 *
 * The markup is WP_List_Table's own, at the oldest supported WordPress and at the newest, with what a
 * product puts in its cells: a title and row actions, a badge, and links and buttons with each of
 * WordPress's button classes. Page::list_table() prints the wrapper, and get_row_actions() and
 * get_badge() print the parts. Beside it stand wp-admin's own rules, from the copies in
 * wp-admin-list-table/, on both sides of 782px. What the copies leave out is in their headers.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Css;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names.

use DOMElement;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\Page;

/**
 * The tables, the paths to their elements, and the stylesheets that reach them.
 *
 * @phpstan-import-type Node from Stylesheet
 */
final class ListTableScreen {

	/**
	 * The copies: the oldest supported WordPress, and the newest release on 21 December 2026.
	 */
	public const VERSIONS = array( '6.6', '7.2.0' );

	/**
	 * The two sides of the one condition the stylesheet holds (decision 32).
	 */
	public const SMALL = 'at 782px and below';
	public const WIDE  = 'above 782px';

	/**
	 * WordPress's button classes, alone and together, and what each is drawn as in a cell: a whole
	 * button of Mood Ring's, by its modifier, or text (issue 6, "Answer: button-link and
	 * button-link-delete in a cell", and answer 1 of "Answers to the two questions").
	 */
	public const BUTTONS = array(
		'button'                                => 'secondary',
		'button button-primary'                 => 'primary',
		'button button-secondary'               => 'secondary',
		'button button-link-delete'             => 'destructive',
		'button button-link button-link-delete' => 'destructive',
		'button button-link'                    => 'link',
		'button-primary'                        => 'primary',
		'button-secondary'                      => 'secondary',
		'button-link'                           => 'text',
		'button-link-delete'                    => 'red text',
		'button-link button-link-delete'        => 'red text',
		'button-primary button-link'            => 'text',
		'button-secondary button-link'          => 'text',
		'button-primary button-link-delete'     => 'red text',
		'button-secondary button-link-delete'   => 'red text',
	);

	/**
	 * The states a person can put a link or a button in. A pressed one is hovered and focused too
	 * from a mouse, and active alone from a key.
	 */
	public const STATES = array(
		'at rest'                   => array(),
		'hovered'                   => array( 'hover' ),
		'clicked'                   => array( 'focus' ),
		'focused from the keyboard' => array( 'focus', 'focus-visible' ),
		'hovered and focused'       => array( 'hover', 'focus', 'focus-visible' ),
		'active alone'              => array( 'active' ),
		'pressed from the keyboard' => array( 'active', 'focus', 'focus-visible' ),
		'pressed'                   => array( 'hover', 'active', 'focus' ),
	);

	/**
	 * Every state the stand-in can match, for a test that must see all the rules that can reach an
	 * element. A rule that matches in one state matches with every state on.
	 */
	public const EVERY_STATE = array( 'focus-visible', 'focus', 'focus-within', 'hover', 'active', 'checked', 'disabled', '-moz-focusring' );

	/**
	 * Every class WordPress itself prints for a list table, at either version, beside its button
	 * classes, which are in BUTTONS. Written out and not found in the markup, since the markup's
	 * sample has names of its own.
	 */
	public const WORDPRESS_CLASSES = array(
		'action',
		'actions',
		'alignleft',
		'asc',
		'bottom',
		'bulkactions',
		'button-compact',
		'check-column',
		'clear',
		'colspanchange',
		'column-cb',
		'column-primary',
		'count',
		'current',
		'current-page',
		'desc',
		'disabled',
		'displaying-num',
		'first-page',
		'fixed',
		'has-row-actions',
		'hidden',
		'is-expanded',
		'last-page',
		'manage-column',
		'next-page',
		'no-items',
		'no-pages',
		'num',
		'one-page',
		'pagination-links',
		'paging-input',
		'prev-page',
		'screen-reader-text',
		'search-box',
		'sortable',
		'sorted',
		'sorting-indicator',
		'sorting-indicators',
		'striped',
		'subsubsub',
		'table-view-list',
		'tablenav',
		'tablenav-pages',
		'tablenav-pages-navspan',
		'tablenav-paging-text',
		'toggle-row',
		'top',
		'total-pages',
		'widefat',
		'wp-list-table',
	);

	/**
	 * The classes in the markup that come from the sample table's own names: the plural it gives its
	 * table, its columns' ids, and its views' keys. WordPress prints them for no other table, so the
	 * adapter may name none (review of pull request 49, follow-up 6). Two of its columns are called num
	 * and actions, which are WordPress's own classes too, and stay in the list above.
	 */
	public const SAMPLES_CLASSES = array(
		'all',
		'column-actions',
		'column-date',
		'column-note',
		'column-num',
		'column-posts',
		'column-status',
		'column-title',
		'date',
		'draft',
		'events',
		'note',
		'posts',
		'status',
		'title',
	);

	/**
	 * The stylesheets read, by what stands beside them and then by side.
	 *
	 * @var array<string, array<string, Stylesheet>>
	 */
	private static array $sheets = array();

	/**
	 * The tables, by version.
	 *
	 * @var array<string, array<string, Form>>
	 */
	private static array $tables = array();

	/**
	 * Lets go of the stylesheets, with all each has kept.
	 */
	public static function forget_sheets(): void {
		self::$sheets = array();
	}

	/**
	 * Lets go of the tables.
	 */
	public static function forget_tables(): void {
		self::$tables = array();
	}

	/**
	 * The compiled stylesheet, alone, or with a copy of wp-admin's rules after it. wp-admin's load
	 * first on a screen, so after is the harder order: a tie of weight goes to wp-admin.
	 *
	 * @param string $beside 'alone', or one of VERSIONS.
	 * @param string $side   SMALL or WIDE.
	 */
	public static function sheet( string $beside, string $side ): Stylesheet {
		if ( ! isset( self::$sheets[ $beside ] ) ) {
			$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/dist/mood-ring.css' );
			if ( 'alone' !== $beside ) {
				$css .= "\n" . (string) file_get_contents( __DIR__ . "/wp-admin-list-table/$beside.css" );
			}
			$read                    = new Stylesheet( $css );
			self::$sheets[ $beside ] = array(
				self::SMALL => $read,
				self::WIDE  => $read->without_conditions(),
			);
		}
		return self::$sheets[ $beside ][ $side ];
	}

	/**
	 * What a product puts in each cell.
	 *
	 * @return array<string, string>
	 */
	private static function cells(): array {
		$buttons = '';
		foreach ( array_keys( self::BUTTONS ) as $classes ) {
			$buttons .= "<a class=\"$classes\" href=\"#go\">Go</a><button type=\"button\" class=\"$classes\">Go</button>";
		}
		$actions = Page::get_row_actions(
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
		return array(
			'{{title}}'   => '<a class="row-title" href="#title">A title</a>' . $actions,
			'{{status}}'  => Page::get_badge( 'success', 'Live' ) . Page::get_badge( 'error', 'Failed' ),
			'{{actions}}' => $buttons,
			'{{date}}'    => 'On <a href="#date">12 May</a>',
		);
	}

	/**
	 * The markup of each table one version prints, by its name, with its cells filled.
	 *
	 * @param string $version One of VERSIONS.
	 * @return array<string, string>
	 * @throws \RuntimeException When the file holds no tables.
	 */
	public static function markup( string $version ): array {
		Form::load();
		$html  = (string) file_get_contents( __DIR__ . "/wp-admin-list-table/$version.html" );
		$parts = preg_split( '/<!-- table: (.+?) -->/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts || count( $parts ) < 3 ) {
			throw new \RuntimeException( "wp-admin-list-table/$version.html holds no tables." );
		}
		$out = array();
		for ( $i = 1, $n = count( $parts ); $i < $n; $i += 2 ) {
			$out[ $parts[ $i ] ] = strtr( $parts[ $i + 1 ], self::cells() );
		}
		return $out;
	}

	/**
	 * Each table one version prints, inside what Page::list_table() prints around it.
	 *
	 * @param string $version One of VERSIONS.
	 * @return array<string, Form>
	 */
	public static function tables( string $version ): array {
		if ( ! isset( self::$tables[ $version ] ) ) {
			foreach ( self::markup( $version ) as $name => $html ) {
				ob_start();
				Page::list_table(
					array(),
					static function () use ( $html ): void {
						echo $html;
					}
				);
				self::$tables[ $version ][ $name ] = new Form( (string) ob_get_clean(), 'moodring' );
			}
		}
		return self::$tables[ $version ];
	}

	/**
	 * The first table of a version, which holds rows, an expanded row, and every page link.
	 *
	 * @param string $version One of VERSIONS.
	 */
	public static function table( string $version ): Form {
		return array_values( self::tables( $version ) )[0];
	}

	/**
	 * The path to a scope, with wp-admin's classes on the body and a scheme named on it.
	 *
	 * @param string|null $scheme A scheme's name, or null for none.
	 * @return list<Node>
	 */
	public static function scope( ?string $scheme ): array {
		return array(
			Stylesheet::node( 'html' ),
			Stylesheet::node( 'body', array( 'wp-admin', 'wp-core-ui' ) ),
			Stylesheet::node( 'div', array( 'moodring' ), null === $scheme ? array() : array( 'data-moodring' => $scheme ) ),
		);
	}

	/**
	 * An element's classes.
	 *
	 * @param DOMElement $element The element.
	 * @return list<string>
	 */
	public static function classes( DOMElement $element ): array {
		return array_values( array_filter( explode( ' ', (string) preg_replace( '/\s+/', ' ', trim( $element->getAttribute( 'class' ) ) ) ) ) );
	}

	/**
	 * A node for an element, with the classes that stand for the pseudo-classes the copies rewrite.
	 *
	 * @param DOMElement $element The element.
	 * @param array      $states  Its states.
	 * @phpstan-param list<string> $states
	 * @param array|null $classes Classes in place of its own, or null.
	 * @phpstan-param list<string>|null $classes
	 * @return Node
	 */
	private static function node( DOMElement $element, array $states, ?array $classes = null ): array {
		$classes ??= self::classes( $element );
		foreach ( array( 'check-column', 'inline-edit-row', 'no-items', 'hidden', 'column-primary' ) as $class ) {
			if ( ! in_array( $class, $classes, true ) ) {
				$classes[] = "test-not-$class";
			}
		}
		$place = 1;
		for ( $sibling = $element->previousElementSibling; null !== $sibling; $sibling = $sibling->previousElementSibling ) {
			++$place;
		}
		$classes[] = 1 === $place % 2 ? 'test-odd' : 'test-even';
		if ( 1 === $place ) {
			$classes[] = 'test-first';
		}
		if ( null === $element->nextElementSibling ) {
			$classes[] = 'test-last';
		}
		$attrs = array();
		foreach ( $element->attributes ?? array() as $attr ) {
			if ( $attr instanceof \DOMAttr ) {
				$attrs[ $attr->name ] = $attr->value;
			}
		}
		foreach ( array( 'checked', 'disabled' ) as $flag ) {
			if ( in_array( $flag, $states, true ) ) {
				$attrs[ $flag ] = '';
			} elseif ( array_key_exists( $flag, $attrs ) ) {
				$states[] = $flag;
			}
		}
		return Stylesheet::node( $element->tagName, $classes, $attrs, $states );
	}

	/**
	 * The path to an element of a table, under the nodes given, with one element in some states. As
	 * in a browser, everything around a hovered or pressed element is hovered or pressed too, and
	 * everything around a focused one matches :focus-within.
	 *
	 * @param DOMElement      $target  The element.
	 * @param array           $under   The nodes above the markup, such as scope() gives.
	 * @phpstan-param list<Node> $under
	 * @param DOMElement|null $control The element the states are on, or null for the target.
	 * @param array           $states  Its states.
	 * @phpstan-param list<string> $states
	 * @param array|null      $classes Classes in place of the target's own, to draw the same element
	 *                                 with Mood Ring's classes, or null.
	 * @phpstan-param list<string>|null $classes
	 * @return list<Node>
	 */
	public static function path( DOMElement $target, array $under, ?DOMElement $control = null, array $states = array(), ?array $classes = null ): array {
		$control ??= $target;
		$around    = array_values( array_intersect( $states, array( 'hover', 'active' ) ) );
		if ( in_array( 'focus', $states, true ) ) {
			$around[] = 'focus-within';
		}
		$holding = array();
		for ( $node = $control->parentNode; $node instanceof DOMElement; $node = $node->parentNode ) {
			$holding[] = $node;
		}
		$own  = static fn ( DOMElement $e ): array => $e === $control ? $states : ( in_array( $e, $holding, true ) ? $around : array() );
		$path = array();
		for ( $element = $target; $element instanceof DOMElement && 'body' !== $element->tagName; $element = $element->parentNode ) {
			$node   = self::node( $element, $own( $element ), $element === $target ? $classes : null );
			$before = array();
			for ( $sibling = $element->previousElementSibling; null !== $sibling; $sibling = $sibling->previousElementSibling ) {
				array_unshift( $before, self::node( $sibling, $own( $sibling ) ) );
			}
			if ( array() !== $before ) {
				$node['before'] = $before;
			}
			array_unshift( $path, $node );
		}
		foreach ( $under as $index => $node ) {
			$under[ $index ]['states'] = array_values( array_unique( array_merge( $node['states'], $around ) ) );
		}
		return array_merge( $under, $path );
	}

	/**
	 * Nodes with every state on each, and on each sibling before one.
	 *
	 * @param array $nodes The nodes.
	 * @phpstan-param list<Node> $nodes
	 * @return list<Node>
	 */
	public static function with_every_state( array $nodes ): array {
		foreach ( $nodes as $at => $node ) {
			$nodes[ $at ]['states'] = self::EVERY_STATE;
			if ( isset( $node['before'] ) ) {
				$before = $node['before'];
				foreach ( $before as $i => $sibling ) {
					$before[ $i ]['states'] = self::EVERY_STATE;
				}
				$nodes[ $at ]['before'] = $before;
			}
		}
		return $nodes;
	}

	/**
	 * Every class WordPress prints for a list table, at either version, and its button classes,
	 * which a product may print in a cell. What a product or Mood Ring puts in a cell is not here,
	 * and neither are the sample table's own names.
	 *
	 * @return array<string, true>
	 */
	public static function wordpress_classes(): array {
		return array_fill_keys( array_merge( self::WORDPRESS_CLASSES, explode( ' ', implode( ' ', array_keys( self::BUTTONS ) ) ) ), true );
	}

	/**
	 * Every class in the markup of both versions, before the cells are filled.
	 *
	 * @return list<string>
	 */
	public static function classes_in_the_markup(): array {
		$words = array();
		foreach ( self::VERSIONS as $version ) {
			preg_match_all( '/\bclass=(["\'])(.*?)\1/', (string) file_get_contents( __DIR__ . "/wp-admin-list-table/$version.html" ), $found );
			$words = array_merge( $words, $found[2] );
		}
		$classes = array_values( array_unique( array_filter( explode( ' ', implode( ' ', $words ) ) ) ) );
		sort( $classes );
		return $classes;
	}

	/**
	 * Why a selector is not one of the list table adapter's, or null when it is. Decision 26's second
	 * exception allows, inside the scope and the wrapper and only there, the classes WordPress prints
	 * for a list table, and an element name where WordPress prints no class (issue 6, "Answers", 1).
	 * So a selector is the scope alone, the wrapper alone, and then compounds of WordPress's classes
	 * and states, or of one element name and states. One of Mood Ring's own classes after the wrapper
	 * is a component's selector and not the adapter's, and is held to the rule for those.
	 *
	 * Four forms in dist/ are neither. Each is one kind that "Settled after the tests" on issue 6
	 * accepts, and is allowed in its one place and nowhere else:
	 * - .search-box [type=search], since WordPress prints the search field with no class;
	 * - .sorted.asc :focus, and .desc, before an arrow, for the header's link, which has no class;
	 * - .subsubsub a.current, which names an element beside its class;
	 * - .wp-list-table before one of Mood Ring's own classes that a link carries, so that the skin
	 *   leaves that part alone: a row action, the button, or a tab, alone or in one of a link's states.
	 *   "Settled: a long row action label in a table with no fixed layout" names the last two. That
	 *   such a rule does leave the part alone is for ListTableStylesTest to hold.
	 *
	 * @param string $selector One complex selector.
	 */
	public static function adapter_refusal( string $selector ): ?string {
		if ( ! str_starts_with( $selector, '.moodring .moodring-list-table ' ) ) {
			return 'it does not start with the scope and the wrapper';
		}
		try {
			$steps = Stylesheet::parse_selector( $selector );
		} catch ( \RuntimeException $e ) {
			return 'the CSS stand-in cannot read it: ' . $e->getMessage();
		}
		if ( '::' === $steps[ count( $steps ) - 1 ]['combinator'] ) {
			array_pop( $steps );
		}
		$steps = array_slice( $steps, 2 );
		if ( array() === $steps || ' ' !== $steps[0]['combinator'] ) {
			return 'it matches nothing inside the wrapper';
		}
		$inside = substr( $selector, strlen( '.moodring .moodring-list-table ' ) );
		if ( 1 === preg_match( '/^(?:\.search-box \[type=search\](?:\[aria-invalid=true\]|:[a-z-]+)?|\.sorted\.(?:asc|desc) :focus \.(?:asc|desc)::before|\.subsubsub a\.current|\.wp-list-table \.moodring-(?:row-actions__link|button|tabs__link)(?::(?:hover|focus|focus-visible|active))?)$/D', $inside ) ) {
			return null;
		}
		foreach ( $steps as $step ) {
			$compound = $step['compound'];
			if ( array() !== $compound['ids'] ) {
				return 'it uses an ID';
			}
			if ( '*' === $compound['type'] ) {
				return 'it uses the universal selector';
			}
			if ( null === $compound['type'] && array() === $compound['classes'] ) {
				return 'a compound names no class and no element';
			}
			if ( null !== $compound['type'] && array() !== $compound['classes'] ) {
				return "it names an element, {$compound['type']}, where WordPress prints a class";
			}
			foreach ( $compound['classes'] as $class ) {
				if ( ! isset( self::wordpress_classes()[ $class ] ) ) {
					return "WordPress prints no class $class for a list table";
				}
			}
		}
		return null;
	}

	/**
	 * Whether a selector is the adapter's on one of wp-admin's sorting arrows, and on nothing else:
	 * the ::before of a .sorting-indicator, or of the .asc or .desc one in a sorted header. An arrow is
	 * a glyph of wp-admin's icon font, an icon and not words, so it is held to 3:1 (issue 6, "Answers
	 * after the build", 5, and "Answers to the two questions").
	 *
	 * @param string $selector One complex selector.
	 */
	public static function is_a_sorting_arrow( string $selector ): bool {
		return null === self::adapter_refusal( $selector )
			&& 1 === preg_match( '/^\.moodring \.moodring-list-table (?:\.sorting-indicator|\.sorted\.(?:asc|desc)(?::hover| :focus)? \.(?:asc|desc))::before$/D', $selector );
	}
}
