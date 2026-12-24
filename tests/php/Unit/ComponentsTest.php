<?php
/**
 * Tests that hold the components' styles to brief MR-04 (issue 4), and to what was settled on it.
 *
 * They read dist/mood-ring.css, which is what a product ships, through the CSS stand-in
 * (Css\Stylesheet). Most of them read it over the markup the native renderer draws for every
 * field type, and over the four buttons, in every state a control can be in, in every scheme, and
 * on both sides of the stylesheet's one condition, 782px (decision 32).
 * Where wp-admin's own rules meet a control, they read those as well, from the copies in
 * tests/php/Unit/Css/wp-admin/. What only a browser can show waits for MR-08, and the pull request
 * names it.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use DOMElement;
use MoodRing\Tests\Unit\Css\ListTableScreen;
use MoodRing\Tests\Unit\Css\Stylesheet;
use MoodRing\Tests\Unit\Renderer\Form;
use MoodRing\V1\Page;
use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- The Sass build runs in its own process.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names.

/**
 * Brief MR-04: styles for fields, controls and buttons.
 *
 * @phpstan-import-type Node from Stylesheet
 * @phpstan-import-type Rule from Stylesheet
 * @phpstan-type Control array{name: string, kind: string, control: DOMElement, shown: DOMElement}
 */
final class ComponentsTest extends TestCase {

	private const SCOPE = 'moodring';

	/**
	 * Set in CI's Styles job, where a test that needs the Node tools must fail rather than skip.
	 */
	private const NODE_REQUIRED = 'MOODRING_NODE_TESTS';

	/**
	 * The copies of wp-admin's rules the tests read beside the stylesheet: the oldest supported
	 * WordPress, and the newest release on 14 December 2026 (spec, Testing).
	 */
	private const WP_ADMIN = array( '6.6', '7.2.0' );

	/**
	 * A class of Mood Ring's own: block, element and modifier with the moodring- prefix (spec,
	 * Markup and CSS rules).
	 */
	private const BEM = '/^moodring-[a-z0-9]+(?:-[a-z0-9]+)*(?:__[a-z0-9]+(?:-[a-z0-9]+)*)?(?:--[a-z0-9]+(?:-[a-z0-9]+)*)?$/';

	/**
	 * A state written as a class, as WordPress writes them (spec, Markup and CSS rules).
	 */
	private const STATE_CLASS = '/^(?:is|has)-[a-z0-9]+(?:-[a-z0-9]+)*$/';

	/**
	 * A mixin another one includes, by its name, and the one that includes it. The list table
	 * adapter outputs row-action for WordPress's text buttons in a cell (pull request 49).
	 */
	private const INSIDE = array( 'row-action' => 'row-actions' );

	/**
	 * Each component's mixin, the parts its map of selectors names, and the class of the markup
	 * each part takes when the map leaves it out (pull request 26, "How to use one". The classes
	 * are the native renderer's, from MR-03, and the buttons' from the spec's examples). The four
	 * parts for the input beside a label, checkbox and radio on choice and checkbox and
	 * inherit-label on field, are Rob's on issue 4, "Settled after round two", so that a disabled
	 * choice's label can be gray. The words in a pill are a part since pull request 35, which
	 * breaks a long one (issue 34), and so are the words of a locked field since pull request 43
	 * (issue 22).
	 */
	private const PARTS = array(
		'field'        => array(
			'field'          => 'moodring-field',
			'checkbox-field' => 'moodring-field--checkbox',
			'label'          => 'moodring-field__label',
			'required'       => 'moodring-field__required',
			'control'        => 'moodring-field__control',
			'description'    => 'moodring-field__description',
			'inherited'      => 'moodring-field__inherited',
			'locked'         => 'moodring-field__locked',
			'error'          => 'moodring-field__error',
			'inherit'        => 'moodring-field__inherit',
			'checkbox'       => 'moodring-checkbox',
			'inherit-label'  => 'moodring-field__inherit-label',
		),
		'input'        => array( 'input' => 'moodring-input' ),
		'textarea'     => array( 'textarea' => 'moodring-textarea' ),
		'select'       => array( 'select' => 'moodring-select' ),
		'checkbox'     => array( 'checkbox' => 'moodring-checkbox' ),
		'radio'        => array( 'radio' => 'moodring-radio' ),
		'choice'       => array(
			'choice'   => 'moodring-choice',
			'label'    => 'moodring-choice__label',
			'checkbox' => 'moodring-checkbox',
			'radio'    => 'moodring-radio',
		),
		'pills'        => array(
			'pills' => 'moodring-pills',
			'pill'  => 'moodring-pill',
			'input' => 'moodring-pill__input',
			'label' => 'moodring-pill__label',
			'text'  => 'moodring-pill__text',
			'check' => 'moodring-pill__check',
		),
		'toggle'       => array( 'toggle' => 'moodring-toggle' ),
		'button'       => array(
			'button'      => 'moodring-button',
			'primary'     => 'moodring-button--primary',
			'secondary'   => 'moodring-button--secondary',
			'destructive' => 'moodring-button--destructive',
			'link'        => 'moodring-button--link',
		),
		'page'         => array( 'page' => 'moodring-page' ),
		'header'       => array(
			'header'  => 'moodring-header',
			'logo'    => 'moodring-header__logo',
			'title'   => 'moodring-header__title',
			'version' => 'moodring-header__version',
		),
		'tabs'         => array(
			'tabs'    => 'moodring-tabs',
			'list'    => 'moodring-tabs__list',
			'item'    => 'moodring-tabs__item',
			'link'    => 'moodring-tabs__link',
			'current' => 'is-current',
		),
		'section'      => array(
			'section'     => 'moodring-section',
			'header'      => 'moodring-section__header',
			'title'       => 'moodring-section__title',
			'description' => 'moodring-section__description',
			'body'        => 'moodring-section__body',
		),
		'notice'       => array(
			'notice'      => 'moodring-notice',
			'success'     => 'moodring-notice--success',
			'info'        => 'moodring-notice--info',
			'warning'     => 'moodring-notice--warning',
			'error'       => 'moodring-notice--error',
			'dismissible' => 'is-dismissible',
			'icon'        => 'moodring-notice__icon',
			'message'     => 'moodring-notice__message',
			'status'      => 'moodring-notice__status',
			'text'        => 'moodring-notice__text',
		),
		'badge'        => array(
			'badge'   => 'moodring-badge',
			'success' => 'moodring-badge--success',
			'info'    => 'moodring-badge--info',
			'warning' => 'moodring-badge--warning',
			'error'   => 'moodring-badge--error',
			'icon'    => 'moodring-badge__icon',
			'text'    => 'moodring-badge__text',
		),
		'status-table' => array(
			'table'     => 'moodring-status-table',
			'body'      => 'moodring-status-table__body',
			'row'       => 'moodring-status-table__row',
			'first-row' => 'moodring-status-table__row--first',
			'cell'      => 'moodring-status-table__cell',
			'label'     => 'moodring-status-table__label',
			'value'     => 'moodring-status-table__value',
			'note'      => 'moodring-status-table__note',
		),
		'list-table'   => array( 'list-table' => 'moodring-list-table' ),
		'row-actions'  => array(
			'row-actions' => 'moodring-row-actions',
			'item'        => 'moodring-row-actions__item',
			'link'        => 'moodring-row-actions__link',
			'destructive' => 'moodring-row-actions__link--destructive',
		),
		'row-action'   => array(
			'link'        => 'moodring-row-actions__link',
			'destructive' => 'moodring-row-actions__link--destructive',
		),
		'steps'        => array(
			'steps'   => 'moodring-steps',
			'step'    => 'moodring-steps__step',
			'current' => 'is-current',
			'done'    => 'is-done',
			'marker'  => 'moodring-steps__marker',
			'check'   => 'moodring-steps__check',
			'label'   => 'moodring-steps__label',
			'status'  => 'moodring-steps__status',
		),
	);

	/**
	 * The classes of the parts of a field row that show a product's words (issue 27, "Carried from
	 * the reviews of #30", 7. Issue 34, "Settled", 1).
	 */
	private const PARTS_WITH_WORDS = array(
		'moodring-field__label',
		'moodring-field__description',
		'moodring-field__error',
		'moodring-field__inherited',
		'moodring-field__locked',
		'moodring-field__inherit-label',
		'moodring-choice__label',
		'moodring-pill__text',
	);

	/**
	 * The four buttons, and one with no modifier, written by hand to test the stylesheet alone.
	 * ButtonTest holds what Page::button() draws. A modifier sits beside its block's class, as BEM
	 * has it, and a link button may be a link.
	 */
	private const BUTTONS = '<button type="submit" class="moodring-button">Save</button>'
		. '<button type="submit" class="moodring-button moodring-button--primary">Save changes</button>'
		. '<button type="button" class="moodring-button moodring-button--secondary">Cancel</button>'
		. '<button type="submit" class="moodring-button moodring-button--destructive">Delete</button>'
		. '<button type="button" class="moodring-button moodring-button--link">Reset</button>'
		. '<a href="#more" class="moodring-button moodring-button--link">Read more</a>'
		. '<a href="#new" class="moodring-button moodring-button--primary">Add new</a>';

	/**
	 * The markup with every field locked, by its name in markups().
	 */
	private const LOCKED = 'every field, locked';

	/**
	 * The shorthands the stand-in splits, and the longhands a test reads in their place.
	 */
	private const LONGHANDS = array(
		'outline'    => array( 'outline-color', 'outline-style', 'outline-width' ),
		'border'     => array( 'border-color', 'border-style', 'border-width' ),
		'background' => array( 'background-color', 'background-image' ),
	);

	/**
	 * The two sides of the one condition the stylesheet holds (decision 32).
	 */
	private const SMALL = 'at 782px and below';
	private const WIDE  = 'above 782px';

	/**
	 * The side of the condition the stylesheets are read on.
	 *
	 * @var string
	 */
	private static string $side = self::SMALL;

	/**
	 * The stylesheets read, by side, and then by what stands beside them: 'alone', or a version of
	 * wp-admin's rules.
	 *
	 * @var array<string, array<string, Stylesheet>>
	 */
	private static array $sheets = array();

	/**
	 * The markup the tests read.
	 *
	 * @var array<string, Form>|null
	 */
	private static ?array $markups = null;

	/**
	 * Every control in that markup.
	 *
	 * @var list<Control>|null
	 */
	private static ?array $controls = null;

	/**
	 * The repository's root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * Starts each test at 782px and below, where every rule of the stylesheet applies. A test of
	 * what an element shows reads both sides, through sides().
	 */
	protected function setUp(): void {
		self::$side = self::SMALL;
	}

	/**
	 * Lets go of the stylesheets, each with all it has kept for the test that has ended, so that
	 * reading both sides does not hold every test's in memory at once. Each test reads the same.
	 */
	protected function tearDown(): void {
		self::$sheets = array();
	}

	/**
	 * Lets go of the markup.
	 */
	public static function tearDownAfterClass(): void {
		self::$markups  = null;
		self::$controls = null;
	}

	/**
	 * Both sides of `@media screen and (max-width: 782px)`, the one condition the stylesheet
	 * holds: with its rules applied, and with them left out. The stand-in does not evaluate a
	 * condition, and StylesheetTest holds that dist/ has no other, written another way or at
	 * another width, so these two are the two screens. The copies of wp-admin's rules leave out its
	 * own small-screen rules (decision 32: the tests read what must hold on both sides. Issue 27,
	 * "To test", 11).
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function sides(): array {
		return array(
			self::SMALL => array( self::SMALL ),
			self::WIDE  => array( self::WIDE ),
		);
	}

	/**
	 * A stylesheet on the side being read, read once for each side.
	 *
	 * @param string $beside 'alone', or one of WP_ADMIN.
	 */
	private static function sheet( string $beside ): Stylesheet {
		if ( ! isset( self::$sheets[ self::SMALL ][ $beside ] ) ) {
			$css = (string) file_get_contents( self::root() . '/dist/mood-ring.css' );
			if ( 'alone' !== $beside ) {
				$css .= "\n" . (string) file_get_contents( __DIR__ . "/Css/wp-admin/$beside.css" );
			}
			$read                                   = new Stylesheet( $css );
			self::$sheets[ self::SMALL ][ $beside ] = $read;
			self::$sheets[ self::WIDE ][ $beside ]  = $read->without_conditions();
		}
		return self::$sheets[ self::$side ][ $beside ];
	}

	/**
	 * The compiled stylesheet, on the side being read.
	 */
	private static function dist(): Stylesheet {
		return self::sheet( 'alone' );
	}

	/**
	 * The compiled stylesheet with one copy of wp-admin's rules after it, on the side being read.
	 * wp-admin's load first on a screen, so after is the harder order: a tie of specificity goes to
	 * wp-admin. A state on one of Mood Ring's classes is settled to outweigh wp-admin's rules (issue
	 * 4, "Settled before building"), so it has to hold in this order too.
	 *
	 * @param string $version One of WP_ADMIN.
	 */
	private static function beside_wp_admin( string $version ): Stylesheet {
		return self::sheet( $version );
	}

	/**
	 * The stylesheet alone, and beside each copy of wp-admin's rules, on the side being read.
	 *
	 * @return array<string, Stylesheet>
	 */
	private static function sheets(): array {
		$out = array( 'alone' => self::dist() );
		foreach ( self::WP_ADMIN as $version ) {
			$out[ "beside wp-admin $version" ] = self::beside_wp_admin( $version );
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
	 * The grays wp-admin has used since WordPress 5.7, by step, in lower case.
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
	 * The lead family's steps in a scheme. A scope with no scheme takes the grays (decision 21).
	 *
	 * @param string|null $scheme A product's name, or null for none.
	 * @return list<string>
	 */
	private static function lead( ?string $scheme ): array {
		return array_values( null === $scheme ? self::grays() : self::steps_of( self::schemes()[ $scheme ]['lead'] ) );
	}

	/**
	 * The fill: the lead's step 600, or gray-70 with no scheme (decisions 4 and 21).
	 *
	 * @param string|null $scheme A product's name, or null for none.
	 */
	private static function fill( ?string $scheme ): string {
		return null === $scheme ? ( self::grays()['70'] ?? '' ) : ( self::steps_of( self::schemes()[ $scheme ]['lead'] )['600'] ?? '' );
	}

	/**
	 * The colors any control may show in a scheme: the lead family, the grays and white. A support
	 * family is not among them, nor any other family, nor a status color, which a control shows
	 * only where the brief puts one (see may_be_red()).
	 *
	 * @param string|null $scheme A product's name, or null for none.
	 * @return list<string>
	 */
	private static function on_a_control( ?string $scheme ): array {
		$palette = self::tokens( 'palette' );
		return array_values(
			array_unique(
				array_merge(
					self::lead( $scheme ),
					array_values( self::grays() ),
					array( strtolower( $palette['neutral']['white'] ), strtolower( $palette['text']['dark'] ), strtolower( $palette['text']['light'] ) )
				)
			)
		);
	}

	/**
	 * The family a color comes from, by name, or null for one in no family.
	 *
	 * @param string $hex A color in lower case.
	 */
	private static function whose( string $hex ): ?string {
		foreach ( array_keys( self::tokens( 'palette' )['families'] ) as $family ) {
			if ( in_array( $hex, self::steps_of( (string) $family ), true ) ) {
				return (string) $family;
			}
		}
		return null;
	}

	/**
	 * A path from the document to a scope, with wp-admin's classes on the body and a scheme named
	 * on a wrapper, on the scope, or nowhere.
	 *
	 * @param string|null $wrapper The wrapper's data-moodring, or null for none.
	 * @param string|null $own     The scope's own data-moodring, or null for none.
	 * @return list<Node>
	 */
	private static function scope( ?string $wrapper, ?string $own ): array {
		return array(
			Stylesheet::node( 'html' ),
			Stylesheet::node( 'body', array( 'wp-admin', 'wp-core-ui' ) ),
			Stylesheet::node( 'div', array( 'wrap' ), null === $wrapper ? array() : array( 'data-moodring' => $wrapper ) ),
			Stylesheet::node( 'div', array( self::SCOPE ), null === $own ? array() : array( 'data-moodring' => $own ) ),
		);
	}

	/**
	 * Every place a scope stands: with no scheme, with a name that has none, with each scheme on a
	 * wrapper, and with one on the scope itself. Each gives the scheme it takes, or null for the
	 * neutral grays.
	 *
	 * @return array<string, array{0: list<Node>, 1: ?string}>
	 */
	private static function contexts(): array {
		$names = array_keys( self::schemes() );
		$out   = array(
			'no scheme'             => array( self::scope( null, null ), null ),
			'a name with no scheme' => array( self::scope( null, 'acme' ), null ),
		);
		foreach ( $names as $name ) {
			$out[ $name ] = array( self::scope( $name, null ), $name );
		}
		$out[ "{$names[0]} on the scope" ] = array( self::scope( null, $names[0] ), $names[0] );
		return $out;
	}

	/**
	 * The markup the tests read: every field type the native renderer draws, each with a
	 * description, required, and a box to inherit; the same with an error and an inherited value;
	 * the same with a value, an error and a lock (issue 22); and the four buttons.
	 *
	 * @return array<string, Form>
	 */
	private static function markups(): array {
		if ( null === self::$markups ) {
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
			$names         = array_keys( $fields );
			$schema        = SchemaTest::flat( $fields );
			$inheritable   = array_fill_keys( $names, 'Use the network default' );
			self::$markups = array(
				'every field'               => Form::draw( $schema, array( 'inheritable' => $inheritable ) ),
				'every field with an error' => Form::draw(
					$schema,
					array(
						'errors'      => array_fill_keys( $names, 'Fix this' ),
						'inherited'   => array_fill_keys( $names, 'Inherited from the network' ),
						'inheritable' => $inheritable,
					)
				),
				self::LOCKED                => Form::draw(
					$schema,
					array(
						'values'      => array(
							'f_toggle'      => true,
							'f_text'        => 'GTM-1',
							'f_select'      => 'GTM-1',
							'f_multiselect' => array( 'b' ),
							'f_checkbox'    => true,
							'f_radio'       => 'b',
							'f_pills'       => 'b',
						),
						'errors'      => array_fill_keys( $names, 'Fix this' ),
						'inheritable' => $inheritable,
						'locked'      => array_fill_keys( $names, 'Set by a constant' ),
					)
				),
				'the buttons'               => new Form( self::BUTTONS, 'moodring' ),
			);
		}
		return self::$markups;
	}

	/**
	 * Every control in the markup that can be in each state, each with its kind, and the element that
	 * shows it: itself, or for a pill, the label after its radio (MR-03's markup. Pull request 26:
	 * the label shows the radio's ring). A control of a locked field is left out: it is disabled as drawn, so it is never
	 * at rest, and scenarios() puts the same controls in that state. locked_controls() gives them.
	 *
	 * @return list<Control>
	 */
	private static function controls(): array {
		if ( null === self::$controls ) {
			self::$controls = self::controls_in( array_diff_key( self::markups(), array( self::LOCKED => true ) ) );
		}
		return self::$controls;
	}

	/**
	 * Every control of the locked fields, as controls() gives the others.
	 *
	 * @return list<Control>
	 */
	private static function locked_controls(): array {
		return self::controls_in( array( self::LOCKED => self::markups()[ self::LOCKED ] ) );
	}

	/**
	 * Every control in some markup.
	 *
	 * @param array<string, Form> $markups The markup.
	 * @return list<Control>
	 * @throws \RuntimeException When a pill's radio has no label after it.
	 */
	private static function controls_in( array $markups ): array {
		$controls = array();
		foreach ( $markups as $where => $form ) {
			foreach ( $form->all( '//input[not(@type="hidden")] | //select | //textarea | //button | //a' ) as $element ) {
				$kind  = self::kind( $element );
				$shown = $element;
				if ( 'pill' === $kind ) {
					$shown = $element->nextElementSibling;
					if ( ! $shown instanceof DOMElement || 'label' !== $shown->tagName ) {
						throw new \RuntimeException( 'A pill\'s radio has a label after it.' );
					}
				}
				$name       = $element->getAttribute( 'id' );
				$name       = '' === $name ? $element->tagName . '.' . str_replace( ' ', '.', $element->getAttribute( 'class' ) ) : $name;
				$controls[] = array(
					'name'    => "$where: $kind $name",
					'kind'    => $kind,
					'control' => $element,
					'shown'   => $shown,
				);
			}
		}
		return $controls;
	}

	/**
	 * The controls of some kinds.
	 *
	 * @param string ...$kinds The kinds.
	 * @return list<Control>
	 */
	private static function controls_of( string ...$kinds ): array {
		return array_values( array_filter( self::controls(), static fn ( array $control ): bool => in_array( $control['kind'], $kinds, true ) ) );
	}

	/**
	 * What a control is: text (text and number), textarea, select, checkbox, radio, toggle, pill
	 * or button.
	 *
	 * @param DOMElement $element The control.
	 */
	private static function kind( DOMElement $element ): string {
		$tag     = $element->tagName;
		$type    = $element->getAttribute( 'type' );
		$classes = self::classes( $element );
		if ( in_array( 'moodring-pill__input', $classes, true ) ) {
			return 'pill';
		}
		if ( 'switch' === $element->getAttribute( 'role' ) ) {
			return 'toggle';
		}
		if ( 'input' === $tag && in_array( $type, array( 'checkbox', 'radio' ), true ) ) {
			return $type;
		}
		if ( 'input' === $tag ) {
			return 'text';
		}
		if ( in_array( $tag, array( 'select', 'textarea' ), true ) ) {
			return $tag;
		}
		return 'button';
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
	 * Whether a control can be checked.
	 *
	 * @param string $kind The control's kind.
	 */
	private static function checkable( string $kind ): bool {
		return in_array( $kind, array( 'checkbox', 'radio', 'toggle', 'pill' ), true );
	}

	/**
	 * The states a control can be in, each with the states it gives the control. A link cannot be
	 * disabled, and a disabled control cannot take focus. Focused from the keyboard, Firefox
	 * matches :-moz-focusring as well, where it matches :focus-visible, and wp-admin 6.6 styles a
	 * select by it (the review of #26, finding 2).
	 *
	 * @param array $control The control.
	 * @phpstan-param Control $control
	 * @return array<string, list<string>>
	 */
	private static function scenarios( array $control ): array {
		$out       = array(
			'at rest'                   => array(),
			'hovered'                   => array( 'hover' ),
			'pressed'                   => array( 'hover', 'active' ),
			'clicked'                   => array( 'focus' ),
			'focused from the keyboard' => array( 'focus', 'focus-visible', '-moz-focusring' ),
		);
		$checkable = self::checkable( $control['kind'] );
		if ( $checkable ) {
			$out['checked']                            = array( 'checked' );
			$out['checked and hovered']                = array( 'checked', 'hover' );
			$out['checked, focused from the keyboard'] = array( 'checked', 'focus', 'focus-visible', '-moz-focusring' );
		}
		if ( 'a' !== $control['control']->tagName ) {
			$out['disabled']             = array( 'disabled' );
			$out['disabled and hovered'] = array( 'disabled', 'hover' );
			if ( $checkable ) {
				$out['disabled and checked']          = array( 'disabled', 'checked' );
				$out['disabled, checked and hovered'] = array( 'disabled', 'checked', 'hover' );
			}
		}
		return $out;
	}

	/**
	 * A node for an element of the markup: its tag, classes and attributes, checked and disabled
	 * as states where it has them, and the states given.
	 *
	 * @param DOMElement $element The element.
	 * @param array      $states  States to add.
	 * @phpstan-param list<string> $states
	 * @return Node
	 */
	private static function node_of( DOMElement $element, array $states ): array {
		$attrs = array();
		foreach ( $element->attributes ?? array() as $attr ) {
			if ( $attr instanceof \DOMAttr ) {
				$attrs[ $attr->name ] = $attr->value;
			}
		}
		foreach ( array( 'checked', 'disabled' ) as $flag ) {
			if ( in_array( $flag, $states, true ) ) {
				$attrs[ $flag ] = '';
			}
			if ( array_key_exists( $flag, $attrs ) ) {
				$states[] = $flag;
			}
		}
		return Stylesheet::node( $element->tagName, self::classes( $element ), $attrs, array_values( array_unique( $states ) ) );
	}

	/**
	 * The path to an element of the markup inside a scope, with one control in some states. Each
	 * node carries the elements before it, so that a + or a ~ is matched wherever it sits. As in a
	 * browser, everything around a hovered or pressed control is hovered or pressed too, and
	 * everything around a focused one matches :focus-within. Without this, a rule on
	 * .moodring-choice:hover went unread (round two's breaks).
	 *
	 * @param DOMElement      $target  The element.
	 * @param array           $scope   The path to the scope.
	 * @phpstan-param list<Node> $scope
	 * @param DOMElement|null $control The control the states are on, or null for none.
	 * @param array           $states  Its states.
	 * @phpstan-param list<string> $states
	 * @return list<Node>
	 */
	private static function path_to( DOMElement $target, array $scope, ?DOMElement $control = null, array $states = array() ): array {
		$chain = array();
		for ( $element = $target; $element instanceof DOMElement && 'body' !== $element->tagName; $element = $element->parentNode ) {
			array_unshift( $chain, $element );
		}
		$around = array_values( array_intersect( $states, array( 'hover', 'active' ) ) );
		if ( in_array( 'focus', $states, true ) ) {
			$around[] = 'focus-within';
		}
		$holds = static function ( DOMElement $element ) use ( $control ): bool {
			for ( $node = $control?->parentNode; $node instanceof DOMElement; $node = $node->parentNode ) {
				if ( $node->isSameNode( $element ) ) {
					return true;
				}
			}
			return false;
		};
		$own   = static fn ( DOMElement $element ): array => null === $control ? array() : ( $element->isSameNode( $control ) ? $states : ( $holds( $element ) ? $around : array() ) );
		$path  = null === $control ? $scope : self::with_states( $scope, $around );
		foreach ( $chain as $element ) {
			$node   = self::node_of( $element, $own( $element ) );
			$before = array();
			for ( $sibling = $element->previousElementSibling; null !== $sibling; $sibling = $sibling->previousElementSibling ) {
				array_unshift( $before, self::node_of( $sibling, $own( $sibling ) ) );
			}
			if ( array() !== $before ) {
				$node['before'] = $before;
			}
			$path[] = $node;
		}
		return $path;
	}

	/**
	 * Nodes with some states added to each.
	 *
	 * @param array $nodes  The nodes.
	 * @phpstan-param list<Node> $nodes
	 * @param array $states The states.
	 * @phpstan-param list<string> $states
	 * @return list<Node>
	 */
	private static function with_states( array $nodes, array $states ): array {
		return array_map(
			static fn ( array $node ): array => Stylesheet::node( $node['tag'], $node['classes'], $node['attrs'], array_values( array_unique( array_merge( $node['states'], $states ) ) ), $node['before'] ?? array() ),
			$nodes
		);
	}

	/**
	 * A path with the ::before of its last element added.
	 *
	 * @param array $path The path.
	 * @phpstan-param list<Node> $path
	 * @return list<Node>
	 */
	private static function before( array $path ): array {
		return array_merge( $path, array( Stylesheet::node( '::before' ) ) );
	}

	/**
	 * An element and every element inside it.
	 *
	 * @param DOMElement $element The element.
	 * @return list<DOMElement>
	 */
	private static function and_inside( DOMElement $element ): array {
		$out = array( $element );
		foreach ( $element->getElementsByTagName( '*' ) as $inside ) {
			$out[] = $inside;
		}
		return $out;
	}

	/**
	 * The elements of a control that hold text a person reads: the words in it, and for a field a
	 * person types in, the field itself.
	 *
	 * @param array $control The control.
	 * @phpstan-param Control $control
	 * @return list<DOMElement>
	 */
	private static function words_of( array $control ): array {
		$out = in_array( $control['kind'], array( 'text', 'textarea', 'select' ), true ) ? array( $control['shown'] ) : array();
		foreach ( self::and_inside( $control['shown'] ) as $element ) {
			if ( self::has_words( $element ) && ! in_array( $element, $out, true ) ) {
				$out[] = $element;
			}
		}
		return $out;
	}

	/**
	 * Whether an element holds text of its own.
	 *
	 * @param DOMElement $element The element.
	 */
	private static function has_words( DOMElement $element ): bool {
		foreach ( $element->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType && '' !== trim( (string) $child->textContent ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Every property any rule sets on the last node of a path, with the value the cascade gives
	 * it. A shorthand the stand-in splits is read as its longhands, and a custom property is read
	 * resolved. Null where a var() it uses is unset.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return array<string, ?string>
	 */
	private static function computed( Stylesheet $css, array $path ): array {
		$out   = array();
		$props = null;
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name ] ) {
				if ( str_starts_with( $name, '--' ) ) {
					$props      ??= $css->custom_properties( $path );
					$out[ $name ] = $props[ $name ] ?? null;
					continue;
				}
				foreach ( self::LONGHANDS[ $name ] ?? array( $name ) as $longhand ) {
					$out[ $longhand ] = $css->value( $path, $longhand );
				}
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * The hex colors in a value, in lower case and six digits. Every color Mood Ring takes comes
	 * from a token, and every token's color is a hex, so a color written another way fails.
	 *
	 * @param string $value A value, with var() resolved.
	 * @return list<string>
	 */
	private static function hexes( string $value ): array {
		if ( preg_match( '/\b(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix)\(/i', $value ) ) {
			self::fail( "A color that is not a token's hex: $value" );
		}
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
	 * The color of the text on the last node of a path.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	private static function text_color( Stylesheet $css, array $path ): ?string {
		$value = $css->inherited_value( $path, 'color' );
		return null === $value ? null : ( self::hexes( $value )[0] ?? null );
	}

	/**
	 * What the last node of a path sits on: its own background color, or the nearest one around
	 * it. Where nothing sets one, the scope sits on wp-admin's page, gray-2, or on a white box,
	 * and both are given, unless the caller names what it sits on.
	 *
	 * @param Stylesheet        $css       The stylesheet.
	 * @param array             $path      The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param list<string>|null $otherwise What it sits on where nothing sets a background.
	 * @return list<string>
	 */
	private static function backgrounds( Stylesheet $css, array $path, ?array $otherwise = null ): array {
		for ( $depth = count( $path ); $depth > 0; $depth-- ) {
			$value = $css->value( array_slice( $path, 0, $depth ), 'background-color' );
			if ( null !== $value && ! in_array( strtolower( $value ), array( 'transparent', 'inherit', 'initial', 'unset' ), true ) ) {
				$hexes = self::hexes( $value );
				if ( array() !== $hexes ) {
					return array( $hexes[0] );
				}
			}
		}
		return $otherwise ?? array( strtolower( (string) self::tokens( 'palette' )['neutral']['white'] ), self::grays()['2'] ?? '' );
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
	 * A length in pixels, from a value with var() resolved. Null for anything else.
	 *
	 * @param string|null $value The value.
	 */
	private static function px( ?string $value ): ?float {
		return null !== $value && preg_match( '/^(\d+(?:\.\d+)?)px$/', trim( $value ), $m ) ? (float) $m[1] : null;
	}

	/**
	 * Where the winning declaration of a property sits in the cascade on the last node of a path,
	 * as an index into the matching rules: a higher one wins. Null when no rule sets it.
	 *
	 * @param Stylesheet $css      The stylesheet.
	 * @param array      $path     The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string     $property The property.
	 */
	private static function place( Stylesheet $css, array $path, string $property ): ?int {
		$found = null;
		foreach ( $css->matching_rules( $path ) as $index => $rule ) {
			foreach ( $rule['declarations'] as [ $name ] ) {
				if ( $name === $property ) {
					$found = $index;
				}
			}
		}
		return $found;
	}

	/**
	 * Whether a rule is one of the scope's own: the scope's rule, a scheme's, or the ring's, which
	 * MR-02's tests hold. Every other rule is a component's.
	 *
	 * @param array $rule The rule.
	 * @phpstan-param Rule $rule
	 */
	private static function is_the_scopes( array $rule ): bool {
		foreach ( $rule['selectors'] as $selector ) {
			if ( preg_match( '/moodring-/', $selector ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a selector is the list table adapter's: the scope, the list table's wrapper, then
	 * WordPress's own markup inside it. Decision 26's second exception allows it WordPress's classes
	 * and element names there, so the rules for Mood Ring's own selectors do not read it (issue 6,
	 * "Answers", 1). A selector that only starts there is not the adapter's: it is read by what it
	 * holds, so one of Mood Ring's own classes inside the wrapper is still held to the rules.
	 *
	 * @param string $selector One complex selector.
	 */
	private static function is_the_list_table_adapters( string $selector ): bool {
		return null === ListTableScreen::adapter_refusal( $selector );
	}

	/**
	 * Whether a selector is the list table adapter's, on one of wp-admin's sorting arrows. An
	 * arrow is a glyph of wp-admin's icon font, an icon and not words, so its pair is held to the
	 * 3:1 the spec asks of an icon, where words are held to 4.5:1. The arrow that is not in force
	 * is gray-40, 4.20:1 on white (issue 6, "Answers after the build", 5).
	 *
	 * @param string $selector A selector from dist/.
	 */
	private static function is_wordpress_icon( string $selector ): bool {
		return ListTableScreen::is_a_sorting_arrow( $selector );
	}

	/**
	 * What the tests of Mood Ring's own selectors leave out is the list table adapter's selectors, and
	 * nothing else (issue 6, "Answers", 1: every adapter selector starts in the wrapper, and matches
	 * WordPress's classes there, and element names where WordPress prints none. Pull request 49,
	 * "Changes to existing tests"). A selector that is let through here is not read by the shape
	 * checks, the mixins' or the sizes', so each refused one below would go unread.
	 */
	public function test_only_the_adapters_selectors_are_left_out_of_the_shape_checks(): void {
		foreach ( array(
			'.moodring .moodring-list-table .wp-list-table',
			'.moodring .moodring-list-table .wp-list-table tbody a:hover',
			'.moodring .moodring-list-table .tablenav .button:focus-visible',
			'.moodring .moodring-list-table .sorting-indicator::before',
			'.moodring .moodring-list-table .sorted.asc :focus .desc::before',
			'.moodring .moodring-list-table .search-box [type=search]:focus',
			'.moodring .moodring-list-table .subsubsub a.current',
			'.moodring .moodring-list-table .wp-list-table .moodring-row-actions__link:hover',
			'.moodring .moodring-list-table .wp-list-table .moodring-button',
			'.moodring .moodring-list-table .wp-list-table .moodring-button:hover',
			'.moodring .moodring-list-table .wp-list-table .moodring-tabs__link',
			'.moodring .moodring-list-table .wp-list-table .moodring-tabs__link:focus',
		) as $adapters ) {
			$this->assertTrue( self::is_the_list_table_adapters( $adapters ), "\"$adapters\" is the adapter's." );
			$this->assertNotNull( self::selector_refusal( $adapters ), "\"$adapters\" is one only the adapter may use." );
		}
		foreach ( array(
			'.moodring .wp-list-table'                     => 'no wrapper',
			'.moodring .wp-list-table .moodring-list-table a' => 'something before the wrapper',
			'.moodring-list-table .wp-list-table'          => 'no scope',
			'.wp-list-table'                               => 'core\'s own list',
			'.moodring .moodring-list-table'               => 'the wrapper itself, which is a component',
			'.moodring .moodring-list-table::before'       => 'the wrapper\'s own mark',
			'.moodring .moodring-list-table-wide .wp-list-table' => 'another class that starts as the wrapper\'s does',
			'.moodring .moodring-list-table + .wp-list-table' => 'what stands beside the wrapper',
			'.moodring .moodring-list-table > .moodring-button' => 'one of Mood Ring\'s classes',
			'.moodring .moodring-list-table .moodring-button' => 'one of Mood Ring\'s classes',
			'.moodring .moodring-list-table .moodring-badge__text' => 'a helper\'s part in a cell',
			'.moodring .moodring-list-table .wp-list-table .moodring-badge' => 'a helper\'s part beside a WordPress class',
			'.moodring .moodring-list-table .wp-list-table .moodring-row-actions__link--destructive' => 'another part of the row actions',
			'.moodring .moodring-list-table .moodring-row-actions__link' => 'a row action outside the table',
			'.moodring .moodring-list-table .wp-list-table .moodring-button--primary' => 'one kind of button',
			'.moodring .moodring-list-table .wp-list-table .moodring-button.moodring-button--primary' => 'a button with its kind',
			'.moodring .moodring-list-table .wp-list-table .moodring-button-group' => 'another class that starts as the button\'s does',
			'.moodring .moodring-list-table .wp-list-table .moodring-button:hover:focus' => 'a button in two states',
			'.moodring .moodring-list-table .wp-list-table .moodring-button:disabled' => 'a state no link has',
			'.moodring .moodring-list-table .wp-list-table .moodring-button[aria-disabled=true]' => 'a button with an attribute',
			'.moodring .moodring-list-table .wp-list-table .moodring-button::before' => 'a mark on a button',
			'.moodring .moodring-list-table .wp-list-table .moodring-button a' => 'something inside a button',
			'.moodring .moodring-list-table .wp-list-table a.moodring-button' => 'an element beside the button\'s class',
			'.moodring .moodring-list-table .wp-list-table > .moodring-button' => 'a button by another combinator',
			'.moodring .moodring-list-table .wp-list-table tbody .moodring-button' => 'a button by a longer path',
			'.moodring .moodring-list-table .wp-list-table:hover .moodring-button' => 'a button in a hovered table',
			'.moodring .moodring-list-table .tablenav .moodring-button' => 'a button in the bars',
			'.moodring .moodring-list-table .wp-list-table .moodring-tabs' => 'the tabs, which are no link',
			'.moodring .moodring-list-table .wp-list-table .moodring-tabs__item' => 'a tab\'s item, which is no link',
			'.moodring .moodring-list-table .wp-list-table .moodring-tabs__link.is-current' => 'the current tab',
			'.moodring .moodring-list-table .wp-list-table .moodring-input' => 'a control',
			'.moodring .moodring-list-table .wp-list-table .moodring-row-actions__link:checked' => 'a row action in a state no link has',
			'.moodring .moodring-list-table .wp-list-table .acme-price' => 'a product\'s class',
			'.moodring .moodring-list-table .wrap a'       => 'a WordPress class no list table prints',
			'.moodring .moodring-list-table #the-list a'   => 'an ID',
			'.moodring .moodring-list-table .wp-list-table *' => 'the universal selector',
			'.moodring .moodring-list-table :hover'        => 'a state alone',
			'.moodring .moodring-list-table [type=search]' => 'an attribute alone',
			'.moodring .moodring-list-table .tablenav [type=search]' => 'an attribute alone in another place',
			'.moodring .moodring-list-table .sorted.asc :hover .asc::before' => 'another state alone',
			'.moodring .moodring-list-table .wp-list-table td.check-column' => 'an element beside its class',
			'.moodring .moodring-list-table .wp-list-table a.current' => 'an element beside its class in another place',
			'.moodring .moodring-list-table .wp-list-table tbody a:not(.button)' => 'a negation',
		) as $refused => $why ) {
			$this->assertFalse( self::is_the_list_table_adapters( $refused ), "\"$refused\" is not the adapter's: $why." );
		}
		foreach ( ListTableScreen::SAMPLES_CLASSES as $name ) {
			foreach ( array( ".moodring .moodring-list-table .$name", ".moodring .moodring-list-table .wp-list-table .manage-column.$name", ".moodring .moodring-list-table .$name a" ) as $refused ) {
				$this->assertFalse( self::is_the_list_table_adapters( $refused ), "\"$refused\" is not the adapter's: a name of the sample table's own." );
			}
		}

		// Over dist/: what is left out is every selector inside the wrapper, and each that is not is a
		// shape the rule for Mood Ring's own selectors allows.
		$left_out = 0;
		foreach ( self::dist()->rules as $rule ) {
			$adapters  = array_filter( $rule['selectors'], static fn ( string $s ): bool => self::is_the_list_table_adapters( $s ) );
			$left_out += count( $adapters );
			$this->assertContains( count( $adapters ), array( 0, count( $rule['selectors'] ) ), 'A rule is the adapter\'s or a component\'s, and not both: ' . implode( ', ', $rule['selectors'] ) );
			foreach ( array_diff( $rule['selectors'], $adapters ) as $selector ) {
				$this->assertNull( self::selector_refusal( $selector ), "\"$selector\" is neither the adapter's nor a shape Mood Ring's own may take: " . (string) ListTableScreen::adapter_refusal( $selector ) );
			}
		}
		$this->assertGreaterThan( 100, $left_out );
	}

	/**
	 * Only a sorting arrow is held to 3:1 instead of 4.5:1. Everything else, in the list table or out
	 * of it, still has to reach 4.5:1 (issue 6, "Answers to the two questions": check that nothing else
	 * passes through is_wordpress_icon()).
	 */
	public function test_only_a_sorting_arrow_is_held_to_3_to_1(): void {
		$arrows = array( '.moodring .moodring-list-table .sorting-indicator::before' );
		foreach ( array( 'asc', 'desc' ) as $sorted ) {
			$arrows[] = ".moodring .moodring-list-table .sorted.$sorted .$sorted::before";
			foreach ( array( 'asc', 'desc' ) as $arrow ) {
				$arrows[] = ".moodring .moodring-list-table .sorted.$sorted:hover .$arrow::before";
				$arrows[] = ".moodring .moodring-list-table .sorted.$sorted :focus .$arrow::before";
			}
		}
		foreach ( $arrows as $arrow ) {
			$this->assertTrue( self::is_wordpress_icon( $arrow ), "\"$arrow\" is an arrow." );
		}
		foreach ( array(
			'.moodring .moodring-list-table .sorting-indicator' => 'the arrow\'s element, which could hold words',
			'.moodring .moodring-list-table .sorting-indicator::after' => 'another mark',
			'.moodring .moodring-list-table .sorting-indicators::before' => 'the arrows\' wrapper',
			'.moodring .moodring-list-table .sortable a' => 'a sortable header\'s words',
			'.moodring .moodring-list-table .sortable a::before' => 'a mark on its link',
			'.moodring .moodring-list-table .sortable::before' => 'a mark on the header',
			'.moodring .moodring-list-table .sorted::before' => 'a mark on the sorted header',
			'.moodring .moodring-list-table .sorted.asc::before' => 'a mark on the sorted header, by its order',
			'.moodring .moodring-list-table .sorted.asc a::before' => 'a mark on its link',
			'.moodring .moodring-list-table .sorted.asc .screen-reader-text::before' => 'other words in the header',
			'.moodring .moodring-list-table .wp-list-table .toggle-row::before' => 'another of WordPress\'s icons',
			'.moodring .moodring-list-table .wp-list-table .sorted .check-column::before' => 'a cell',
			'.moodring .moodring-list-table .wp-list-table .moodring-row-actions__link' => 'a row action',
			'.moodring .moodring-sorting-indicator::before' => 'a component\'s own mark',
			'.moodring .sorting-indicator::before'       => 'an arrow outside the wrapper',
		) as $other => $why ) {
			$this->assertFalse( self::is_wordpress_icon( $other ), "\"$other\" is held to 4.5:1: $why." );
		}

		$found = array();
		foreach ( self::dist()->rules as $rule ) {
			foreach ( $rule['selectors'] as $selector ) {
				if ( self::is_wordpress_icon( $selector ) ) {
					$found[ $selector ] = true;
				}
			}
		}
		$found = array_keys( $found );
		sort( $found );
		sort( $arrows );
		$this->assertSame( $arrows, $found, 'The arrows in dist/ are these eleven.' );
	}

	/**
	 * Elements one selector matches, inside a scope in each context. Each compound gives its
	 * element its tag, classes, attributes and states, and a modifier brings its block's class,
	 * as the markup does. A compound before + or ~ is a sibling before the next one, and a
	 * pseudo-element is a node inside its element.
	 *
	 * @param string $selector A component's selector, which starts with the scope class.
	 * @return array<string, array{0: list<Node>, 1: ?string}>
	 */
	private static function witnesses( string $selector ): array {
		$steps = Stylesheet::parse_selector( $selector );
		$out   = array();
		foreach ( self::contexts() as $label => [ $scope, $scheme ] ) {
			$path     = array_slice( $scope, 0, -1 );
			$siblings = array();
			foreach ( $steps as $index => $step ) {
				$compound = $step['compound'];
				if ( '::' === $step['combinator'] ) {
					$path[] = Stylesheet::node( (string) $compound['type'] );
					continue;
				}
				$classes = $compound['classes'];
				foreach ( $compound['classes'] as $class ) {
					if ( preg_match( '/^(moodring-.+?)--/', $class, $m ) ) {
						$classes[] = $m[1];
					}
				}
				$attrs = 0 === $index ? $scope[ count( $scope ) - 1 ]['attrs'] : array();
				foreach ( $compound['attrs'] as [ $name, $value ] ) {
					$attrs[ $name ] = $value ?? '';
				}
				$type    = null === $compound['type'] || '*' === $compound['type'] ? 'span' : $compound['type'];
				$classes = array_values( array_unique( $classes ) );
				if ( in_array( $steps[ $index + 1 ]['combinator'] ?? '', array( '+', '~' ), true ) ) {
					$siblings[] = Stylesheet::node( $type, $classes, $attrs, $compound['pseudos'] );
					continue;
				}
				$path[]   = Stylesheet::node( $type, $classes, $attrs, $compound['pseudos'], $siblings );
				$siblings = array();
			}
			if ( ! Stylesheet::matches( $selector, $path ) ) {
				self::fail( "The element built for \"$selector\" in $label matches it." );
			}
			$out[ $label ] = array( $path, $scheme );
		}
		return $out;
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
	 * Runs `npm run build` on a copy of the source whose entry file is the Sass given, and
	 * returns the stylesheet it makes.
	 *
	 * @param string $sass The entry file's text.
	 */
	private function build( string $sass ): string {
		if ( ! is_dir( self::root() . '/node_modules/sass' ) ) {
			self::skip_without_node( 'The Node tools are not installed. Run npm ci.' );
		}
		$copy = sys_get_temp_dir() . '/moodring-mixins-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
		mkdir( $copy );
		try {
			$root = escapeshellarg( self::root() );
			exec( "cp -R $root/scss $root/tokens $root/scripts $root/package.json " . escapeshellarg( $copy ) . " && ln -s $root/node_modules " . escapeshellarg( $copy . '/node_modules' ) . ' 2>&1', $out, $code );
			$this->assertSame( 0, $code, implode( "\n", $out ) );
			file_put_contents( $copy . '/scss/mood-ring.scss', $sass );
			exec( 'cd ' . escapeshellarg( $copy ) . ' && npm run build --silent 2>&1', $out, $code );
			$this->assertSame( 0, $code, implode( "\n", $out ) );
			return (string) file_get_contents( $copy . '/dist/mood-ring.css' );
		} finally {
			exec( 'rm -rf ' . escapeshellarg( $copy ) );
		}
	}

	/**
	 * The rules of a stylesheet, each written as one line: its selectors, its declarations, and the
	 * condition it sits in, if any.
	 *
	 * @param Stylesheet $css The stylesheet.
	 * @return list<string>
	 */
	private static function lines( Stylesheet $css ): array {
		$out = array();
		foreach ( $css->rules as $rule ) {
			$declarations = array_map( static fn ( array $d ): string => "$d[0]: $d[1]", $rule['declarations'] );
			$out[]        = implode( ', ', $rule['selectors'] ) . ' { ' . implode( '; ', $declarations ) . ' }' . ( '' === $rule['within'] ? '' : ' within ' . $rule['within'] );
		}
		return $out;
	}

	/**
	 * Each component is one mixin, and each takes the selectors it styles. Output with a selector
	 * for every part it names, a mixin writes no class of Mood Ring's own, and its rules are the
	 * same as with Mood Ring's classes, part for part. So MR-07 can output it under CMB2's
	 * selectors, and the two cannot drift. Skipped where the Node tools are not installed. CI's
	 * Styles job runs it (brief MR-04. Spec, CMB2. AGENTS.md rule 7).
	 */
	public function test_each_component_is_one_mixin_that_takes_the_selectors_it_styles(): void {
		$sass = "@use \"components\";\n";
		foreach ( self::PARTS as $mixin => $parts ) {
			$map = array();
			foreach ( array_keys( $parts ) as $part ) {
				$map[] = "\"$part\": \".cmb2-probe-$mixin-$part\"";
			}
			$sass .= ".probe-default-$mixin .moodring {\n\t@include components.$mixin;\n}\n";
			$sass .= ".probe-mapped-$mixin .moodring {\n\t@include components.$mixin((" . implode( ', ', $map ) . "));\n}\n";
		}
		$css = new Stylesheet( $this->build( $sass ) );

		$default = array();
		$mapped  = array();
		foreach ( self::lines( $css ) as $line ) {
			$this->assertMatchesRegularExpression( '/^\.probe-(default|mapped)-[a-z-]+ /', $line, 'Every rule a mixin writes sits inside the rule it is included in.' );
			if ( 1 !== preg_match( '/^\.probe-(default|mapped)-([a-z-]+) /', $line, $m ) ) {
				continue;
			}
			if ( 'default' === $m[1] ) {
				$default[ $m[2] ][] = str_replace( ".probe-default-{$m[2]} ", '', $line );
			} else {
				$mapped[ $m[2] ][] = str_replace( ".probe-mapped-{$m[2]} ", '', $line );
			}
		}

		foreach ( self::PARTS as $mixin => $parts ) {
			$this->assertNotEmpty( $default[ $mixin ] ?? array(), "components.$mixin writes rules." );
			$back = array();
			foreach ( $mapped[ $mixin ] ?? array() as $line ) {
				$this->assertDoesNotMatchRegularExpression( '/\.moodring-/', $line, "components.$mixin, given a selector for every part, writes no class of Mood Ring's own." );
				$back[] = preg_replace_callback(
					"/\\.cmb2-probe-$mixin-([a-z-]+?)(?![a-z-])/",
					static fn ( array $m ): string => '.' . $parts[ $m[1] ],
					$line
				);
			}
			$this->assertSame( $default[ $mixin ], $back, "components.$mixin writes the same rules for other selectors as for Mood Ring's classes." );
		}

		// Every component's rule in dist/ is one of a mixin's, and every mixin's rule is in dist/.
		// A mixin inside another writes its rules there, so dist/ holds them once, through the outer
		// one, and every one of them is the outer one's (pull request 49: row-action).
		$from_mixins = array();
		foreach ( $default as $mixin => $lines ) {
			if ( isset( self::INSIDE[ $mixin ] ) ) {
				$this->assertSame( array(), array_values( array_diff( $lines, $default[ self::INSIDE[ $mixin ] ] ) ), "components.$mixin writes only rules that components." . self::INSIDE[ $mixin ] . ' writes too, so the two cannot drift.' );
				continue;
			}
			$from_mixins = array_merge( $from_mixins, $lines );
		}
		$in_dist = array();
		foreach ( self::lines( self::dist() ) as $index => $line ) {
			$adapters = array() !== self::dist()->rules[ $index ]['selectors'] && array() === array_filter( self::dist()->rules[ $index ]['selectors'], static fn ( string $selector ): bool => ! self::is_the_list_table_adapters( $selector ) );
			if ( ! $adapters && ! self::is_the_scopes( self::dist()->rules[ $index ] ) ) {
				$in_dist[] = $line;
			}
		}
		sort( $from_mixins );
		sort( $in_dist );
		$this->assertSame( $from_mixins, $in_dist, 'The components\' rules in dist/ are the mixins\' rules, and nothing else.' );
	}

	/**
	 * Every selector in dist/ is the scope's own, which MR-02's tests hold, or the scope class
	 * followed by one or two compounds that hold one or two of Mood Ring's classes and at most
	 * one state among them: a pseudo-class, an attribute, or an is- or has- class. A pseudo-
	 * element may follow. No element names, no IDs, and nothing past 0,4,1. The linter holds what
	 * it can of this in the Sass, and cannot see the selectors the mixins build (issue 4, "Settled
	 * before building": what a selector may hold).
	 */
	public function test_every_selector_is_the_scope_then_one_or_two_classes_with_at_most_one_state(): void {
		$checked = 0;
		foreach ( self::dist()->rules as $rule ) {
			foreach ( $rule['selectors'] as $selector ) {
				if ( self::is_the_list_table_adapters( $selector ) ) {
					continue;
				}
				$why = self::selector_refusal( $selector );
				$this->assertNull( $why, "\"$selector\": $why." );
				++$checked;
			}
		}
		$this->assertGreaterThan( 50, $checked );
	}

	/**
	 * The reader of selectors refuses what the settled rule refuses, and allows what it allows.
	 */
	public function test_the_selector_reader_holds_the_settled_rule(): void {
		foreach ( array(
			'.moodring .moodring-button',
			'.moodring .moodring-button--primary:hover',
			'.moodring .moodring-input[aria-invalid=true]',
			'.moodring .moodring-field.is-required',
			'.moodring .moodring-field--checkbox .moodring-field__label',
			'.moodring .moodring-pill__input:checked + .moodring-pill__label',
			'.moodring .moodring-pill__input ~ .moodring-pill__label',
			'.moodring .moodring-checkbox:checked::before',
			'.moodring > .moodring-field',
			'.moodring',
			'.moodring[data-moodring=method]',
			'[data-moodring=capstan] .moodring',
			'.moodring :focus-visible',
		) as $allowed ) {
			$this->assertNull( self::selector_refusal( $allowed ), "\"$allowed\" is allowed." );
		}
		foreach ( array(
			'.moodring .moodring-a .moodring-b .moodring-c' => 'three classes',
			'.moodring .moodring-a.moodring-b .moodring-c' => 'three classes in two compounds',
			'.moodring .moodring-a:hover:focus'            => 'two pseudo-classes',
			'.moodring .moodring-a:hover[aria-invalid=true]' => 'a pseudo-class and an attribute',
			'.moodring .moodring-a.is-on:hover'            => 'a state class and a pseudo-class',
			'.moodring .moodring-a[x] + .moodring-b:hover' => 'a state in each compound',
			'.moodring input.moodring-a'                   => 'an element name',
			'.moodring .moodring-a span'                   => 'an element name alone',
			'.moodring .moodring-a > *'                    => 'the universal selector',
			'.moodring #moodring-a'                        => 'an ID',
			'.moodring .other-a'                           => 'a class that is not Mood Ring\'s',
			'.moodring .moodring-a .is-on'                 => 'a compound with a state and no class',
			'.moodring :hover'                             => 'a state alone',
			'.moodring .moodring-a .moodring-b .moodring-c::before' => 'three compounds before a pseudo-element',
			'.moodring-a'                                  => 'no scope',
			'.wp-admin .moodring .moodring-a'              => 'something before the scope',
			'.moodring.moodring-a'                         => 'a class on the scope',
			'.moodring .moodring-a:not(.moodring-b)'       => 'a negation',
			'.moodring .moodring-Field'                    => 'a class not in block, element and modifier form',
		) as $refused => $why ) {
			$this->assertNotNull( self::selector_refusal( $refused ), "\"$refused\" is refused: $why." );
		}
	}

	/**
	 * Why a selector is not one the settled rule allows, or null when it is.
	 *
	 * @param string $selector One complex selector.
	 */
	private static function selector_refusal( string $selector ): ?string {
		$name = '[a-z][a-z0-9-]*';
		if ( preg_match( "/^(?:\\.moodring|\\.moodring\\[data-moodring(?:=$name)?\\]|\\[data-moodring=$name\\] \\.moodring|\\.moodring:focus-visible|\\.moodring :focus-visible)$/", $selector ) ) {
			return null;
		}
		try {
			$steps = Stylesheet::parse_selector( $selector );
		} catch ( \RuntimeException $e ) {
			return 'the CSS stand-in cannot read it, so it holds more than the rule allows: ' . $e->getMessage();
		}
		$first = array_shift( $steps );
		if ( null === $first || array( self::SCOPE ) !== $first['compound']['classes'] || null !== $first['compound']['type'] || array() !== $first['compound']['ids'] || array() !== $first['compound']['attrs'] || array() !== $first['compound']['pseudos'] ) {
			return 'it does not start with the scope class alone';
		}
		if ( array() !== $steps && '::' === $steps[ count( $steps ) - 1 ]['combinator'] ) {
			array_pop( $steps );
		}
		if ( count( $steps ) < 1 || count( $steps ) > 2 ) {
			return 'it has ' . count( $steps ) . ' compounds after the scope, not one or two';
		}
		$ours   = 0;
		$states = 0;
		foreach ( $steps as $step ) {
			$compound = $step['compound'];
			if ( null !== $compound['type'] ) {
				return "it names an element, {$compound['type']}";
			}
			if ( array() !== $compound['ids'] ) {
				return 'it uses an ID';
			}
			$here = 0;
			foreach ( $compound['classes'] as $class ) {
				if ( preg_match( self::STATE_CLASS, $class ) ) {
					++$states;
				} elseif ( preg_match( self::BEM, $class ) ) {
					++$here;
				} else {
					return "the class $class is neither one of Mood Ring's nor a state";
				}
			}
			if ( 0 === $here ) {
				return 'a compound holds none of Mood Ring\'s classes';
			}
			$ours   += $here;
			$states += count( $compound['attrs'] ) + count( $compound['pseudos'] );
		}
		if ( $ours > 2 ) {
			return "it holds $ours of Mood Ring's classes, not one or two";
		}
		if ( $states > 1 ) {
			return "it holds $states states, not one at most";
		}
		if ( Stylesheet::specificity( $selector ) > array( 0, 4, 1 ) ) {
			return 'its specificity is past 0,4,1';
		}
		return null;
	}

	/**
	 * Every corner radius in dist/ is a token the spec decides: the control's 2px, the panel's
	 * 3px, or the round 50% that a radio alone takes. A round radius is keyed on a radio and on
	 * nothing else, so nothing else is pill-shaped. Read over every declaration of every rule, the
	 * custom properties a component declares included (brief MR-04. Decision 7. Issue 4, "Settled
	 * before building": a radio is round).
	 */
	public function test_every_corner_radius_is_a_decided_token_and_only_a_radio_is_round(): void {
		// 0 takes a corner off a mark that is a character, which has none to show.
		$allowed = array( 'var(--moodring-radius-control)', 'var(--moodring-radius-panel)', 'var(--moodring-radius-round)', '0' );
		$checked = 0;
		foreach ( self::dist()->rules as $rule ) {
			if ( self::is_the_scopes( $rule ) ) {
				continue;
			}
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( ! preg_match( '/radius/i', $name ) ) {
					continue;
				}
				++$checked;
				$this->assertContains( $value, $allowed, implode( ', ', $rule['selectors'] ) . " sets $name to a decided radius." );
				if ( 'var(--moodring-radius-round)' !== $value ) {
					continue;
				}
				foreach ( $rule['selectors'] as $selector ) {
					$steps = Stylesheet::parse_selector( $selector );
					$last  = $steps[ count( $steps ) - 1 ];
					if ( '::' === $last['combinator'] ) {
						$last = $steps[ count( $steps ) - 2 ] ?? $last;
					}
					$this->assertContains( 'moodring-radio', $last['compound']['classes'], "\"$selector\" is round, and only a radio may be." );
				}
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * Every control and button the helpers draw has a 2px corner, in every state, alone and beside
	 * wp-admin's rules, which give fields corners of their own. A radio and its dot are round, and
	 * a toggle's track and knob keep the 2px corner (brief MR-04. Decision 7. Issue 4, "Settled
	 * before building").
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_every_control_has_a_2px_corner_and_a_radio_alone_is_round( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::controls() as $control ) {
				$round = 'radio' === $control['kind'];
				foreach ( self::scenarios( $control ) as $state => $states ) {
					$path = self::path_to( $control['shown'], $scope, $control['control'], $states );
					$what = "{$control['name']}, $state, $sheet";
					$this->assertSame( $round ? '50%' : '2px', $css->value( $path, 'border-radius' ), "$what: its corner." );
					// A mark drawn as a shape, with a fill or a border, has a corner. A character has none.
					$mark  = self::before( $path );
					$shape = null !== self::dist()->value( $mark, 'content' ) && ( 'solid' === self::dist()->value( $mark, 'border-style' ) || ! in_array( self::dist()->value( $mark, 'background-color' ), array( null, 'transparent' ), true ) );
					if ( $shape ) {
						$this->assertSame( $round ? '50%' : '2px', $css->value( $mark, 'border-radius' ), "$what: its mark's corner." );
					}
				}
			}
		}
	}

	/**
	 * No rule of a component names a support family, directly or through a token of its own. Read
	 * over every declaration in dist/ outside the scope's own rules, where the scheme sets the
	 * support tokens (brief MR-04. Spec, Schemes. AGENTS.md rule 5).
	 */
	public function test_no_component_names_a_support_token(): void {
		$checked = 0;
		foreach ( self::dist()->rules as $rule ) {
			if ( self::is_the_scopes( $rule ) ) {
				continue;
			}
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				++$checked;
				$this->assertDoesNotMatchRegularExpression( '/--moodring-support-/', $value, implode( ', ', $rule['selectors'] ) . " sets $name to a support token." );
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * Only the lead family appears on a control. Every color every rule gives a control and a
	 * button the helpers draw, their marks and the words in them, in every state and every
	 * scheme, is the lead family, a gray or white. A support family never is, nor any other
	 * family. A status color appears only where the brief puts one: the error red on the
	 * destructive button, and on the border of a control whose field has an error. Hovered,
	 * pressed or focused, no control turns green, amber or blue (brief MR-04. Spec, Schemes.
	 * AGENTS.md rules 5 and 6. The review of #26, finding 4).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_only_the_lead_family_appears_on_a_control( string $side ): void {
		self::$side = $side;
		foreach ( self::contexts() as $where => [ $scope, $scheme ] ) {
			$allowed = self::on_a_control( $scheme );
			foreach ( self::controls() as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					$targets = array();
					foreach ( self::and_inside( $control['shown'] ) as $element ) {
						$targets[] = array( self::path_to( $element, $scope, $control['control'], $states ), $element->isSameNode( $control['shown'] ) );
					}
					$targets[] = array( self::before( $targets[0][0] ), false );
					if ( $control['control'] !== $control['shown'] ) {
						$targets[] = array( self::path_to( $control['control'], $scope, $control['control'], $states ), true );
					}
					foreach ( $targets as [ $path, $is_the_control ] ) {
						$colors                      = self::computed( self::dist(), $path );
						$colors                      = array_filter( $colors, static fn ( $value, string $name ): bool => ! str_starts_with( $name, '--' ), ARRAY_FILTER_USE_BOTH );
						$colors['color (inherited)'] = self::dist()->inherited_value( $path, 'color' );
						foreach ( $colors as $property => $value ) {
							foreach ( self::hexes( (string) $value ) as $hex ) {
								if ( self::may_be_red( $control, $is_the_control, $property, $hex ) ) {
									continue;
								}
								$this->assertContains( $hex, $allowed, sprintf( '%s, %s, in %s: %s on %s is %s, from %s.', $control['name'], $state, $where, $property, $path[ count( $path ) - 1 ]['tag'], $hex, self::whose( $hex ) ?? ( in_array( $hex, self::statuses(), true ) ? 'a status color' : 'no family' ) ) );
							}
						}
					}
				}
			}
		}
	}

	/**
	 * Whether a control may show a color because it is the error red where the brief puts it: on
	 * anything of the destructive button, or on the border of a control whose field has an error,
	 * the element that shows it and not its mark (brief MR-04. AGENTS.md rule 6. Issue 4,
	 * "Settled after the first review").
	 *
	 * @param array  $control        The control.
	 * @phpstan-param Control $control
	 * @param bool   $is_the_control Whether the color is on the control or the element that shows it.
	 * @param string $property       The property that shows the color.
	 * @param string $hex            The color.
	 */
	private static function may_be_red( array $control, bool $is_the_control, string $property, string $hex ): bool {
		if ( self::statuses()['error'] !== $hex ) {
			return false;
		}
		if ( in_array( 'moodring-button--destructive', self::classes( $control['control'] ), true ) ) {
			return true;
		}
		return $is_the_control && 'border-color' === $property && 'true' === $control['control']->getAttribute( 'aria-invalid' );
	}

	/**
	 * A selected control and a filled button take the lead: a checked checkbox, radio and toggle
	 * and a chosen pill show the scheme's fill, the primary button is filled with it and has white
	 * words, and the secondary and link buttons' words are the lead's. In every scheme, and gray-70
	 * with none (brief MR-04. Spec, Schemes and Components. Decisions 4 and 21).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_selected_control_and_the_buttons_take_the_lead( string $side ): void {
		self::$side = $side;
		$white      = strtolower( (string) self::tokens( 'palette' )['neutral']['white'] );
		foreach ( self::contexts() as $where => [ $scope, $scheme ] ) {
			$fill = self::fill( $scheme );
			foreach ( self::controls_of( 'checkbox', 'radio', 'toggle', 'pill' ) as $control ) {
				$path  = self::path_to( $control['shown'], $scope, $control['control'], array( 'checked' ) );
				$shown = array();
				foreach ( array( $path, self::before( $path ) ) as $target ) {
					foreach ( self::computed( self::dist(), $target ) as $property => $value ) {
						if ( ! str_starts_with( $property, '--' ) ) {
							$shown = array_merge( $shown, self::hexes( (string) $value ) );
						}
					}
				}
				$this->assertContains( $fill, $shown, "{$control['name']}, checked, in $where, shows the fill." );
			}
			foreach ( self::controls_of( 'button' ) as $control ) {
				$path    = self::path_to( $control['shown'], $scope );
				$classes = self::classes( $control['control'] );
				if ( in_array( 'moodring-button--primary', $classes, true ) ) {
					$this->assertSame( array( $fill ), self::hexes( (string) self::dist()->value( $path, 'background-color' ) ), "{$control['name']} in $where is filled with the lead's 600." );
					$this->assertSame( $white, self::text_color( self::dist(), $path ), "{$control['name']} in $where has white words." );
					// Hovered, pressed or focused, the fill stays in the lead family (the review of #26, finding 4).
					foreach ( self::scenarios( $control ) as $state => $states ) {
						if ( in_array( 'disabled', $states, true ) ) {
							continue;
						}
						$in_state = self::path_to( $control['shown'], $scope, $control['control'], $states );
						$this->assertContains( self::hexes( (string) self::dist()->value( $in_state, 'background-color' ) )[0] ?? 'none', self::lead( $scheme ), "{$control['name']}, $state, in $where is filled from the lead family." );
					}
				}
				if ( in_array( 'moodring-button--secondary', $classes, true ) || in_array( 'moodring-button--link', $classes, true ) ) {
					$this->assertContains( self::text_color( self::dist(), $path ), self::lead( $scheme ), "{$control['name']} in $where has the lead's words." );
				}
			}
		}
	}

	/**
	 * The destructive button is filled with the error red and bordered with it, in every scheme
	 * and in every state but disabled, which is gray, and its words pass 4.5:1 on it (brief MR-04.
	 * Spec, Schemes. AGENTS.md rule 6).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_the_destructive_button_takes_the_error_red( string $side ): void {
		self::$side = $side;
		$red        = self::statuses()['error'];
		$checked    = 0;
		foreach ( self::contexts() as $where => [ $scope ] ) {
			foreach ( self::controls_of( 'button' ) as $control ) {
				if ( ! in_array( 'moodring-button--destructive', self::classes( $control['control'] ), true ) ) {
					continue;
				}
				foreach ( self::scenarios( $control ) as $state => $states ) {
					if ( in_array( 'disabled', $states, true ) ) {
						continue;
					}
					$path = self::path_to( $control['shown'], $scope, $control['control'], $states );
					$what = "{$control['name']}, $state, in $where";
					$this->assertSame( array( $red ), self::hexes( (string) self::dist()->value( $path, 'background-color' ) ), "$what: its fill is the error red." );
					$this->assertSame( array( $red ), self::hexes( (string) self::dist()->value( $path, 'border-color' ) ), "$what: its border is the error red." );
					$text = (string) self::text_color( self::dist(), $path );
					$this->assertGreaterThanOrEqual( 4.5, self::contrast( $text, $red ), "$what: its words, $text, on the red." );
					++$checked;
				}
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * Text, number and select controls, the choice pills, every button and a textarea are at least
	 * 40 pixels tall: the test reads their minimum height, and the height a browser renders, with
	 * padding and line height, goes to MR-08 (the review of #26, follow-up 1). A checkbox and a
	 * radio are 24 by 24, and a toggle 48 by 24 (issue 4,
	 * answers given in the build session, and "Settled after the build"). Every control is at
	 * least 24 by 24. Each size is the outer one, border included. Each holds in every state,
	 * alone and beside wp-admin's rules, whose physical sizes must not outweigh Mood Ring's logical
	 * ones (brief MR-04. Spec, Accessibility. Decision 14).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_controls_and_buttons_are_at_least_40px_tall_and_nothing_pressed_is_under_24_by_24( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::controls() as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					$path   = self::path_to( $control['shown'], $scope, $control['control'], $states );
					$what   = "{$control['name']}, $state, $sheet";
					$block  = self::px( $css->value( $path, 'min-block-size' ) );
					$inline = self::px( $css->value( $path, 'min-inline-size' ) );
					$this->assertSame( 'border-box', $css->value( $path, 'box-sizing' ), "$what: its size includes its border." );
					$this->assertNotNull( $block, "$what: it has a minimum height in pixels." );
					switch ( $control['kind'] ) {
						case 'checkbox':
						case 'radio':
							$this->assertSame( 24.0, $block, "$what: 24px tall." );
							$this->assertSame( 24.0, $inline, "$what: 24px wide." );
							break;
						case 'toggle':
							$this->assertSame( 24.0, $block, "$what: 24px tall." );
							$this->assertSame( 48.0, $inline, "$what: 48px wide." );
							break;
						default:
							$this->assertGreaterThanOrEqual( 40.0, $block, "$what: at least 40px tall." );
					}
					$wide = '100%' === $css->value( $path, 'inline-size' ) || max( $inline ?? 0.0, self::least_inline( $css, $path ) ) >= 24.0;
					$this->assertTrue( $wide, "$what: at least 24px wide, whatever its words." );
					foreach ( array(
						'min-block-size'  => 'min-height',
						'min-inline-size' => 'min-width',
					) as $logical => $physical ) {
						$theirs = self::place( $css, $path, $physical );
						$ours   = self::place( $css, $path, $logical );
						if ( null !== $theirs ) {
							$this->assertGreaterThan( $theirs, $ours ?? -1, "$what: $physical from another rule does not outweigh $logical." );
						}
					}
				}
			}
		}
	}

	/**
	 * The width an element has whatever it holds: its padding and its border, start and end.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	private static function least_inline( Stylesheet $css, array $path ): float {
		$padding = $css->value( $path, 'padding-inline' );
		$parts   = null === $padding ? array( $css->value( $path, 'padding-inline-start' ), $css->value( $path, 'padding-inline-end' ) ) : explode( ' ', $padding . ' ' . $padding );
		$border  = self::px( $css->value( $path, 'border-width' ) ) ?? 0.0;
		return ( self::px( $parts[0] ) ?? 0.0 ) + ( self::px( $parts[1] ) ?? 0.0 ) + 2 * $border;
	}

	/**
	 * Nothing has a fixed height. Read over every declaration in dist/: a height, a block size and
	 * their maximums are auto or none. A minimum is not a fixed height (brief MR-04. Spec,
	 * Accessibility: reflow at 320 pixels and text at 200%).
	 */
	public function test_nothing_has_a_fixed_height(): void {
		foreach ( self::dist()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				// The header's logo is an image, no taller than 48 pixels, and holds no text (issue 5,
				// "Answers to the build session's questions", 6).
				if ( array( '.moodring .moodring-header__logo' ) === $rule['selectors'] && 'max-block-size' === $name && 'var(--moodring-space-7)' === $value ) {
					continue;
				}
				if ( preg_match( '/^(?:height|block-size|max-height|max-block-size)$/', $name ) ) {
					$this->assertContains( strtolower( $value ), array( 'auto', 'none' ), implode( ', ', $rule['selectors'] ) . " sets $name: $value." );
				}
			}
		}
		$this->addToAssertionCount( 1 );
	}

	/**
	 * A field row stacks at every width, with no width condition: no rule floats anything, lays
	 * out columns, keeps text from wrapping, or sets a width past 320 pixels, and every field row
	 * other than a single checkbox's puts its label above its control (brief MR-04. Spec,
	 * Accessibility. Issue 4, "Settled before building" and the build session's first answer).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_field_rows_stack_at_320_pixels( string $side ): void {
		self::$side = $side;
		$props      = self::dist()->custom_properties( self::contexts()['no scheme'][0] );
		foreach ( self::dist()->rules as $rule ) {
			$where = implode( ', ', $rule['selectors'] );
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				$lower = strtolower( $value );
				if ( 'float' === $name ) {
					$this->assertSame( 'none', $lower, "$where floats." );
				}
				if ( preg_match( '/^(?:grid-template(?:-columns|-areas)?|grid|columns|column-count|column-width)$/', $name ) ) {
					$this->assertContains( $lower, array( 'none', 'auto' ), "$where lays out columns: $name: $value." );
				}
				if ( 'white-space' === $name || 'text-wrap' === $name || 'text-wrap-mode' === $name ) {
					$this->assertContains( $lower, array( 'normal', 'pre-wrap', 'pre-line', 'break-spaces', 'wrap' ), "$where keeps text from wrapping." );
				}
				if ( preg_match( '/^(?:min-)?(?:width|inline-size)$/', $name ) ) {
					$resolved = (string) preg_replace_callback( '/var\((--[\w-]+)\)/', static fn ( array $m ): string => $props[ $m[1] ] ?? $m[0], $value );
					$px       = self::px( $resolved );
					$fits     = in_array( $lower, array( 'auto', '0', 'fit-content', 'min-content' ), true )
						|| ( 1 === preg_match( '/^(\d+(?:\.\d+)?)%$/', $resolved, $percent ) && (float) $percent[1] <= 100 )
						|| ( null !== $px && $px <= 320 );
					$this->assertTrue( $fits, "$where sets $name to $value, which can be wider than 320 pixels." );
				}
			}
		}

		$scope = self::contexts()['no scheme'][0];
		foreach ( self::markups() as $where => $form ) {
			foreach ( $form->all( '//*[contains(concat(" ", normalize-space(@class), " "), " moodring-field ")]' ) as $row ) {
				if ( in_array( 'moodring-field--checkbox', self::classes( $row ), true ) ) {
					continue;
				}
				$path      = self::path_to( $row, $scope );
				$display   = self::dist()->value( $path, 'display' );
				$direction = self::dist()->value( $path, 'flex-direction' );
				$what      = "$where: the row " . $row->getAttribute( 'class' );
				$stacked   = in_array( $display, array( null, 'block', 'flow-root', 'grid' ), true ) || ( 'flex' === $display && in_array( $direction, array( 'column', 'column-reverse' ), true ) );
				$this->assertTrue( $stacked, "$what lays its parts out one above the other: display $display, flex-direction $direction." );
				foreach ( $form->all( './*', $row ) as $part ) {
					$part_display = self::dist()->value( self::path_to( $part, $scope ), 'display' );
					$this->assertDoesNotMatchRegularExpression( '/^inline-(?:block|flex|grid|table)$/', (string) $part_display, "$what: its part {$part->tagName}." . $part->getAttribute( 'class' ) . ' sits on a line of its own.' );
				}
			}
		}
	}

	/**
	 * Borders stay visible in forced-colors mode: every control and button has a real border, 1px
	 * and solid, in every state, and a mark drawn in ::before is a character or has a border of
	 * its own, since forced colors take a background away. No rule opts out of forced colors
	 * (brief MR-04. Spec, Accessibility. Issue 4, "Settled before building": borders are real
	 * borders, and borders are 1px).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_borders_and_marks_stay_visible_in_forced_colors( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		foreach ( self::controls() as $control ) {
			foreach ( self::scenarios( $control ) as $state => $states ) {
				$path = self::path_to( $control['shown'], $scope, $control['control'], $states );
				$what = "{$control['name']}, $state";
				$this->assertSame( 'solid', self::dist()->value( $path, 'border-style' ), "$what: a solid border." );
				$this->assertSame( '1px', self::dist()->value( $path, 'border-width' ), "$what: a 1px border." );
				$mark    = self::before( $path );
				$content = self::dist()->value( $mark, 'content' );
				if ( null === $content || 'none' === $content ) {
					continue;
				}
				$text   = preg_match( '/^(["\'])(.+)\1$/u', $content ) === 1;
				$border = 'solid' === self::dist()->value( $mark, 'border-style' ) && null !== self::px( self::dist()->value( $mark, 'border-width' ) ) && self::px( self::dist()->value( $mark, 'border-width' ) ) >= 1.0;
				$this->assertTrue( $text || $border, "$what: its mark, content $content, is a character or has a border." );
			}
		}
		foreach ( self::dist()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( 'forced-color-adjust' === $name ) {
					$this->assertSame( 'auto', $value, implode( ', ', $rule['selectors'] ) . ' opts out of forced colors.' );
				}
			}
		}
	}

	/**
	 * Nothing needs motion to be used, and nothing moves: no rule in dist/ sets a transition or an
	 * animation other than none (brief MR-04. Spec, Accessibility. Issue 4, "Settled before
	 * building": nothing moves).
	 */
	public function test_nothing_moves(): void {
		foreach ( self::dist()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( preg_match( '/^(?:transition|animation)(?:-|$)/', $name ) ) {
					$this->assertSame( 'none', strtolower( $value ), implode( ', ', $rule['selectors'] ) . " sets $name: $value." );
				}
				if ( 'scroll-behavior' === $name ) {
					$this->assertSame( 'auto', strtolower( $value ), implode( ', ', $rule['selectors'] ) . ' scrolls smoothly.' );
				}
			}
		}
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Every control and button the helpers draw shows the focus ring when it is focused from the
	 * keyboard, in every scheme: 2px, solid, in the lead's 600 and 2px off. A pill's radio shows it
	 * on its label. Clicked, with :focus alone, none shows. Each holds alone and beside
	 * wp-admin's rules, which set a transparent outline on most fields at 0,2,1 (brief MR-04.
	 * Spec, Accessibility. Decision 22. Issue 4, "Settled before building": wp-admin's focus
	 * styles).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_every_control_shows_the_focus_ring_from_the_keyboard( string $side ): void {
		self::$side = $side;
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::contexts() as $where => [ $scope, $scheme ] ) {
				$lead = self::fill( $scheme );
				foreach ( self::controls() as $control ) {
					foreach ( self::scenarios( $control ) as $state => $states ) {
						if ( ! in_array( 'focus', $states, true ) ) {
							continue;
						}
						$path = self::path_to( $control['shown'], $scope, $control['control'], $states );
						$what = "{$control['name']}, $state, in $where, $sheet";
						if ( in_array( 'focus-visible', $states, true ) ) {
							$this->assertSame( '2px', $css->value( $path, 'outline-width' ), "$what: the ring is 2px." );
							$this->assertSame( 'solid', $css->value( $path, 'outline-style' ), "$what: the ring is solid." );
							$this->assertSame( array( $lead ), self::hexes( (string) $css->value( $path, 'outline-color' ) ), "$what: the ring is the lead's 600." );
							$this->assertSame( '2px', $css->value( $path, 'outline-offset' ), "$what: the ring sits 2px off." );
							continue;
						}
						$style = $css->value( $path, 'outline-style' );
						$color = strtolower( (string) $css->value( $path, 'outline-color' ) );
						$this->assertTrue( in_array( $style, array( null, 'none' ), true ) || 'transparent' === $color, "$what: no ring shows, outline $style $color." );
					}
				}
			}
		}
	}

	/**
	 * The rules of wp-admin change nothing Mood Ring sets on a control. Beside each copy of wp-admin's
	 * rules, every property the stylesheet gives a control, the element that shows it and its mark
	 * has the value it has alone, in every state. On :focus, wp-admin's focus shadow is cleared,
	 * and its border color with the rest (issue 4, "Settled before building": wp-admin's focus
	 * styles). The words keep the color they inherit alone, and no text shadow is drawn under them,
	 * which a property list taken from Mood Ring alone would not read: wp-admin 6.6 makes a
	 * focused select's words transparent in Firefox and draws them with a blue shadow (the review
	 * of #26, finding 2).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_wp_admins_rules_change_nothing_mood_ring_sets_on_a_control( string $side ): void {
		self::$side = $side;
		$contexts   = self::contexts();
		$names      = array_keys( self::schemes() );
		$changed    = array();
		$checked    = 0;
		foreach ( self::WP_ADMIN as $version ) {
			$css = self::beside_wp_admin( $version );
			foreach ( array( 'no scheme', $names[0] ) as $where ) {
				$scope = $contexts[ $where ][0];
				foreach ( self::controls() as $control ) {
					foreach ( self::scenarios( $control ) as $state => $states ) {
						$shown   = self::path_to( $control['shown'], $scope, $control['control'], $states );
						$targets = array( $shown, self::before( $shown ) );
						if ( $control['control'] !== $control['shown'] ) {
							$targets[] = self::path_to( $control['control'], $scope, $control['control'], $states );
						}
						foreach ( $targets as $index => $path ) {
							// Told apart by kind, state and part, so a change shows once for every field it reaches.
							$what = "wp-admin $version: " . ( $control['control']->hasAttribute( 'aria-invalid' ) ? 'an invalid ' : 'a ' ) . ( $control['control']->hasAttribute( 'checked' ) ? 'ticked ' : '' ) . "{$control['kind']}, $state: " . $path[ count( $path ) - 1 ]['tag'];
							$own  = self::computed( self::dist(), $path );
							// A pill's radio is unseen. All that matters of it is that it stays so.
							if ( 2 === $index && '0' === ( $own['opacity'] ?? null ) ) {
								$own = array( 'opacity' => '0' );
							}
							foreach ( $own as $property => $value ) {
								$beside = str_starts_with( $property, '--' ) ? ( $css->custom_properties( $path )[ $property ] ?? null ) : $css->value( $path, $property );
								if ( $value !== $beside ) {
									$changed[] = "$what: $property is " . ( $beside ?? 'unset, from a var() wp-admin does not set here' ) . ", not $value.";
								}
								++$checked;
							}
							$shadow = $css->value( $path, 'box-shadow' );
							if ( in_array( 'focus', $states, true ) && '0' !== $css->value( $path, 'opacity' ) && ! in_array( $shadow, array( null, 'none' ), true ) ) {
								$changed[] = "$what: wp-admin's focus shadow, $shadow, is not cleared.";
							}
							// A ::before with no content is never drawn, so it has no words to change.
							$drawn = 1 !== $index || ! in_array( $css->value( $path, 'content' ), array( null, 'none', 'normal' ), true );
							if ( $drawn && ( 2 !== $index || '0' !== ( $own['opacity'] ?? null ) ) ) {
								$words = $css->inherited_value( $path, 'color' );
								if ( self::dist()->inherited_value( $path, 'color' ) !== $words ) {
									$changed[] = "$what: its words are " . ( $words ?? 'unset' ) . ', not ' . ( self::dist()->inherited_value( $path, 'color' ) ?? 'unset' ) . '.';
								}
								$text_shadow = $css->inherited_value( $path, 'text-shadow' );
								if ( ! in_array( $text_shadow, array( null, 'none' ), true ) ) {
									$changed[] = "$what: a text shadow, $text_shadow, is drawn under its words.";
								}
							}
						}
					}
				}
			}
		}
		$this->assertGreaterThan( 0, $checked );
		$changed = array_values( array_unique( $changed ) );
		$this->assertSame( array(), $changed, count( $changed ) . " values wp-admin's rules change:\n" . implode( "\n", $changed ) );
	}

	/**
	 * Each copy of wp-admin's rules holds what the tests above read it for, so that an emptied or
	 * shortened copy cannot pass them: alone, it gives a focused text field and select its focus
	 * shadow and a transparent outline, a disabled radio 0.7 opacity, and in 7.2.0 a checked box a
	 * border of its own. In 6.6, a select focused in Firefox has transparent words drawn by a blue
	 * text shadow (the review of #26, finding 2).
	 */
	public function test_the_copies_of_wp_admins_rules_hold_its_focus_and_state_rules(): void {
		$scope = self::scope( null, null );
		foreach ( self::WP_ADMIN as $version ) {
			$core = Stylesheet::from_file( __DIR__ . "/Css/wp-admin/$version.css" );
			foreach ( self::controls_of( 'text', 'select', 'textarea' ) as $control ) {
				$path = self::path_to( $control['control'], $scope, $control['control'], array( 'focus', 'focus-visible' ) );
				$this->assertNotContains( self::declared_in( $core, $path, 'box-shadow' ), array( null, 'none' ), "wp-admin $version: {$control['name']} has a focus shadow." );
				$this->assertSame( 'transparent', $core->value( $path, 'outline-color' ), "wp-admin $version: {$control['name']} has a transparent outline." );
			}
			foreach ( self::controls_of( 'radio', 'pill' ) as $control ) {
				$path = self::path_to( $control['control'], $scope, $control['control'], array( 'disabled' ) );
				$this->assertSame( '0.7', $core->value( $path, 'opacity' ), "wp-admin $version: {$control['name']}, disabled, is dimmed." );
			}
		}
		$checked = self::path_to( self::controls_of( 'checkbox' )[0]['control'], $scope, self::controls_of( 'checkbox' )[0]['control'], array( 'checked' ) );
		$this->assertSame( 'var(--wp-admin-theme-color)', self::declared_in( Stylesheet::from_file( __DIR__ . '/Css/wp-admin/7.2.0.css' ), $checked, 'border-color' ) );
		$old = Stylesheet::from_file( __DIR__ . '/Css/wp-admin/6.6.css' );
		foreach ( self::controls_of( 'select' ) as $control ) {
			$path = self::path_to( $control['control'], $scope, $control['control'], array( 'focus', 'focus-visible', '-moz-focusring' ) );
			$this->assertSame( 'transparent', $old->value( $path, 'color' ), "wp-admin 6.6: {$control['name']}, focused in Firefox, has transparent words." );
			$this->assertSame( '0 0 0 #0a4b78', $old->value( $path, 'text-shadow' ), "wp-admin 6.6: {$control['name']}, focused in Firefox, has its words drawn by a shadow." );
		}
	}

	/**
	 * The text of the winning declaration of a property, before var() is resolved.
	 *
	 * @param Stylesheet $css      The stylesheet.
	 * @param array      $path     The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string     $property The property.
	 */
	private static function declared_in( Stylesheet $css, array $path, string $property ): ?string {
		$found = null;
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( $name === $property ) {
					$found = $value;
				}
			}
		}
		return $found;
	}

	/**
	 * Every color declared as text takes a token named --moodring-on-X, after a background
	 * --moodring-X that the stylesheet declares, so the test of each pair finds it. Read over every
	 * declaration in dist/ (issue 4, "Carried from MR-02's review").
	 */
	public function test_every_declared_text_color_takes_an_on_token(): void {
		$declared = array();
		foreach ( self::dist()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name ] ) {
				$declared[ $name ] = true;
			}
		}
		$checked = 0;
		foreach ( self::dist()->rules as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( ! in_array( $name, array( 'color', '-webkit-text-fill-color' ), true ) ) {
					continue;
				}
				++$checked;
				$where = implode( ', ', $rule['selectors'] );
				$this->assertMatchesRegularExpression( '/^var\(--moodring-on-[a-z0-9-]+\)$/', $value, "$where: $name takes an on- token." );
				preg_match( '/^var\(--moodring-on-([a-z0-9-]+)\)$/', $value, $m );
				$this->assertArrayHasKey( '--moodring-' . ( $m[1] ?? '' ), $declared, "$where: $value is named after a background the stylesheet declares." );
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * Every text and background pair passes 4.5:1 where it is declared, on a component as well as
	 * on the scope. For every rule of a component that sets a text color or a token of a pair, an
	 * element is built that the rule's selector matches, in every scheme and with none. Its text
	 * passes 4.5:1 on what it sits on, and each pair of tokens it has, --moodring-on-X on
	 * --moodring-X, passes 4.5:1. A mark with no character in it holds no text (issue 4, "Carried
	 * from MR-02's review" and "Carried from MR-02's third review". Decision 23).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_every_text_and_background_pair_passes_4_5_to_1_where_it_is_declared( string $side ): void {
		self::$side = $side;
		$checked    = 0;
		foreach ( self::dist()->rules as $rule ) {
			if ( self::is_the_scopes( $rule ) ) {
				continue;
			}
			$sets_text = false;
			$pairs     = array();
			foreach ( $rule['declarations'] as [ $name ] ) {
				$sets_text = $sets_text || 'color' === $name || str_starts_with( $name, '--moodring-on-' );
				if ( preg_match( '/^--moodring-(?:on-)?([a-z0-9-]+)$/', $name, $m ) ) {
					$pairs[ $m[1] ] = true;
				}
			}
			foreach ( $rule['selectors'] as $selector ) {
				foreach ( self::witnesses( $selector ) as $where => [ $path ] ) {
					$what  = "\"$selector\" in $where";
					$props = self::dist()->custom_properties( $path );
					$least = self::is_wordpress_icon( $selector ) ? 3.0 : 4.5;
					foreach ( array_keys( $pairs ) as $background ) {
						if ( isset( $props[ "--moodring-on-$background" ], $props[ "--moodring-$background" ] ) ) {
							$ratio = self::contrast( self::hexes( $props[ "--moodring-on-$background" ] )[0], self::hexes( $props[ "--moodring-$background" ] )[0] );
							$this->assertGreaterThanOrEqual( $least, $ratio, sprintf( '%s: --moodring-on-%s on --moodring-%s is %.2f:1.', $what, $background, $background, $ratio ) );
							++$checked;
						}
					}
					$content = self::dist()->value( $path, 'content' );
					$pseudo  = in_array( $path[ count( $path ) - 1 ]['tag'], array( '::before', '::after' ), true );
					if ( ! $sets_text || ( $pseudo && ! preg_match( '/^(["\']).+\1$/u', (string) $content ) ) ) {
						continue;
					}
					$text = self::text_color( self::dist(), $path );
					$this->assertNotNull( $text, "$what: its text has a color." );
					$alpha = self::opacity_on( self::dist(), $path, $what ) * self::alpha_of( (string) self::dist()->inherited_value( $path, 'color' ) );
					foreach ( self::backgrounds( self::dist(), $path ) as $back ) {
						$ratio = self::contrast( self::over( (string) $text, $back, $alpha ), $back );
						$this->assertGreaterThanOrEqual( 4.5, $ratio, sprintf( '%s: %s at %.2f on %s is %.2f:1.', $what, $text, $alpha, $back, $ratio ) );
						++$checked;
					}
				}
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * Every word the helpers draw passes 4.5:1 on what it sits on, in every scheme and with none:
	 * the field row's label, "Required", description, inherited value and error at rest, and the
	 * words in every control and button in each of its states, disabled included (brief MR-04.
	 * Spec, Accessibility).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_every_word_the_helpers_draw_passes_4_5_to_1( string $side ): void {
		self::$side = $side;
		foreach ( self::contexts() as $where => [ $scope ] ) {
			foreach ( self::markups() as $markup => $form ) {
				// A section's title is a page-level component's (MR-05), and not this brief's.
				foreach ( $form->all( '//*[contains(concat(" ", normalize-space(@class), " "), " moodring-field ")]//*' ) as $element ) {
					if ( ! self::has_words( $element ) ) {
						continue;
					}
					$path = self::path_to( $element, $scope );
					self::assert_words( $path, "$markup: " . $element->tagName . '.' . $element->getAttribute( 'class' ) . " in $where" );
				}
			}
			foreach ( self::controls() as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					foreach ( self::words_of( $control ) as $element ) {
						self::assert_words( self::path_to( $element, $scope, $control['control'], $states ), "{$control['name']}, $state, in $where: " . $element->tagName );
					}
				}
			}
		}
	}

	/**
	 * Asserts that the text on the last node of a path passes 4.5:1 on what it sits on.
	 *
	 * @param array  $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string $what What it is, for the message.
	 */
	private static function assert_words( array $path, string $what ): void {
		$text = self::text_color( self::dist(), $path );
		self::assertNotNull( $text, "$what: its words have a color from Mood Ring." );
		$alpha = self::opacity_on( self::dist(), $path, $what ) * self::alpha_of( (string) self::dist()->inherited_value( $path, 'color' ) );
		foreach ( self::backgrounds( self::dist(), $path ) as $back ) {
			$seen  = self::over( (string) $text, $back, $alpha );
			$ratio = self::contrast( $seen, $back );
			self::assertGreaterThanOrEqual( 4.5, $ratio, sprintf( '%s: %s at %.2f, so %s, on %s is %.2f:1.', $what, $text, $alpha, $seen, $back, $ratio ) );
		}
	}

	/**
	 * How opaque the last node of a path is: the product of the opacity of it and of everything
	 * around it, since a parent's opacity fades all it holds. A filter on any of them is refused,
	 * since the test cannot weigh one, and a word must not need one. Read where contrast is read
	 * (the review of #26, follow-up 3). The background a word sits on is taken as opaque.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string     $what What it is, for the message.
	 */
	private static function opacity_on( Stylesheet $css, array $path, string $what ): float {
		$alpha = 1.0;
		for ( $depth = count( $path ); $depth > 0; $depth-- ) {
			$at = array_slice( $path, 0, $depth );
			self::assertContains( $css->value( $at, 'filter' ), array( null, 'none' ), "$what: no filter on it or around it." );
			$opacity = $css->value( $at, 'opacity' );
			if ( null === $opacity ) {
				continue;
			}
			self::assertMatchesRegularExpression( '/^\d*\.?\d+%?$/', trim( $opacity ), "$what: an opacity the test can read, $opacity." );
			$alpha *= str_ends_with( trim( $opacity ), '%' ) ? (float) $opacity / 100 : (float) $opacity;
		}
		return max( 0.0, min( 1.0, $alpha ) );
	}

	/**
	 * The alpha a color carries in its own value: that of an eight- or four-digit hex, 0 for
	 * transparent, and 1 otherwise. hexes() keeps only the color.
	 *
	 * @param string $value A value, with var() resolved.
	 */
	private static function alpha_of( string $value ): float {
		if ( 'transparent' === strtolower( trim( $value ) ) ) {
			return 0.0;
		}
		if ( preg_match( '/#([0-9a-f]{8}|[0-9a-f]{4})\b/i', $value, $m ) ) {
			$hex = 8 === strlen( $m[1] ) ? substr( $m[1], 6, 2 ) : str_repeat( substr( $m[1], 3, 1 ), 2 );
			return hexdec( $hex ) / 255;
		}
		return 1.0;
	}

	/**
	 * A color laid over another at an alpha, as it is seen.
	 *
	 * @param string $top    The color on top.
	 * @param string $bottom The color under it.
	 * @param float  $alpha  How opaque the top one is.
	 */
	private static function over( string $top, string $bottom, float $alpha ): string {
		$out = '#';
		foreach ( array( 1, 3, 5 ) as $at ) {
			$channel = $alpha * hexdec( substr( $top, $at, 2 ) ) + ( 1 - $alpha ) * hexdec( substr( $bottom, $at, 2 ) );
			$out    .= str_pad( dechex( (int) round( $channel ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/**
	 * A control's border is a gray at rest, and in every state it can be used in its border passes
	 * 3:1 on what the control sits on, in every scheme: the background around it, or where Mood
	 * Ring sets none, both a white box and wp-admin's page gray, since a helper cannot know which
	 * a product puts a field on. Its opacity is read. A disabled control is left out, as WCAG
	 * leaves it out, and so is a button, whose border is its fill's (issue 4, "Settled before
	 * building": borders are 1px and at least 3:1. "Settled after the first review": the border is
	 * gray-40, because gray-30 is 2.85:1 on the page gray).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_controls_border_is_at_least_3_to_1_on_white_and_on_the_page( string $side ): void {
		self::$side = $side;
		$grays      = array_values( self::grays() );
		foreach ( self::contexts() as $where => [ $scope ] ) {
			foreach ( self::controls_of( 'text', 'textarea', 'select', 'checkbox', 'radio', 'toggle', 'pill' ) as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					if ( in_array( 'disabled', $states, true ) ) {
						continue;
					}
					$path   = self::path_to( $control['shown'], $scope, $control['control'], $states );
					$what   = "{$control['name']}, $state, in $where";
					$border = self::hexes( (string) self::dist()->value( $path, 'border-color' ) );
					$this->assertCount( 1, $border, "$what: one border color." );
					if ( array() === $states && ! $control['control']->hasAttribute( 'aria-invalid' ) && ! $control['control']->hasAttribute( 'checked' ) ) {
						$this->assertContains( $border[0], $grays, "$what: the border at rest is a gray." );
					}
					$alpha = self::opacity_on( self::dist(), $path, $what ) * self::alpha_of( (string) self::dist()->value( $path, 'border-color' ) );
					foreach ( self::backgrounds( self::dist(), array_slice( $path, 0, -1 ) ) as $back ) {
						$ratio = self::contrast( self::over( $border[0], $back, $alpha ), $back );
						$this->assertGreaterThanOrEqual( 3.0, $ratio, sprintf( '%s: the border, %s at %.2f, on %s is %.2f:1.', $what, $border[0], $alpha, $back, $ratio ) );
					}
				}
			}
		}
	}

	/**
	 * A disabled control or button looks off: every color on it, its mark and its words is a gray,
	 * so no lead or status color shows, and hovering it changes nothing. In every scheme, checked
	 * or not, and with an error or without (issue 4, "Settled after the build").
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_disabled_control_is_gray_and_hovering_it_changes_nothing( string $side ): void {
		self::$side = $side;
		$grays      = array_values( self::grays() );
		foreach ( self::contexts() as $where => [ $scope ] ) {
			foreach ( self::controls() as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					if ( ! in_array( 'disabled', $states, true ) || in_array( 'hover', $states, true ) ) {
						continue;
					}
					foreach ( array_merge( self::and_inside( $control['shown'] ), array( null ) ) as $element ) {
						$path    = self::path_to( $element ?? $control['shown'], $scope, $control['control'], $states );
						$hovered = self::path_to( $element ?? $control['shown'], $scope, $control['control'], array_merge( $states, array( 'hover' ) ) );
						if ( null === $element ) {
							$path    = self::before( $path );
							$hovered = self::before( $hovered );
						}
						$what = "{$control['name']}, $state, in $where: " . $path[ count( $path ) - 1 ]['tag'];
						$seen = self::computed( self::dist(), $path );
						$this->assertSame( $seen, self::computed( self::dist(), $hovered ), "$what: hovering changes nothing." );
						$seen                      = array_filter( $seen, static fn ( $value, string $name ): bool => ! str_starts_with( $name, '--' ), ARRAY_FILTER_USE_BOTH );
						$seen['color (inherited)'] = self::dist()->inherited_value( $path, 'color' );
						foreach ( $seen as $property => $value ) {
							foreach ( self::hexes( (string) $value ) as $hex ) {
								$this->assertContains( $hex, $grays, "$what: $property is $hex, which is not a gray." );
							}
						}
					}
				}
			}
		}
	}

	/**
	 * A pill's check mark shows only when its radio is checked. The renderer prints the mark in
	 * every pill, so the styles hide it in the others: display, visibility, opacity, fill-opacity
	 * and fill are read down from the label to the mark's path, in every state and scheme (issue 4,
	 * "Carried from MR-03". Spec, Components: a selected pill carries a check mark).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_pills_check_mark_shows_only_when_its_radio_is_checked( string $side ): void {
		self::$side = $side;
		foreach ( self::contexts() as $where => [ $scope ] ) {
			foreach ( self::controls_of( 'pill' ) as $control ) {
				$marks = $control['shown']->getElementsByTagName( 'path' );
				$mark  = $marks->item( 0 );
				$this->assertInstanceOf( DOMElement::class, $mark, "{$control['name']} holds a check mark." );
				foreach ( self::scenarios( $control ) as $state => $states ) {
					$path  = self::path_to( $mark, $scope, $control['control'], $states );
					$label = count( $scope ) + count( self::path_to( $control['shown'], array(), $control['control'], $states ) ) - 1;
					$shows = true;
					$deep  = count( $path );
					for ( $depth = $label + 1; $depth <= $deep; $depth++ ) {
						$at      = array_slice( $path, 0, $depth );
						$display = self::dist()->value( $at, 'display' );
						$opacity = self::dist()->value( $at, 'opacity' );
						$shows   = $shows && 'none' !== $display && ( null === $opacity || (float) $opacity > 0 );
					}
					foreach ( array(
						'visibility'   => 'hidden',
						'fill-opacity' => '0',
					) as $property => $hidden ) {
						$value = self::dist()->inherited_value( $path, $property );
						$shows = $shows && ( null === $value || ( 'fill-opacity' === $property ? (float) $value > 0 : $hidden !== $value ) );
					}
					$fill  = self::dist()->value( $path, 'fill' );
					$color = strtolower( (string) self::dist()->inherited_value( $path, 'color' ) );
					$shows = $shows && ! in_array( $fill, array( 'none', 'transparent' ), true ) && 'transparent' !== $color;
					$this->assertSame( in_array( 'checked', $states, true ), $shows, "{$control['name']}, $state, in $where: the check mark " . ( in_array( 'checked', $states, true ) ? 'shows' : 'is hidden' ) . '.' );
				}
			}
		}
	}

	/**
	 * Wherever a component's declaration adds, subtracts, or chooses among tokens with calc(),
	 * min(), max() or clamp(), the result is computed on the element the component draws, in
	 * every scheme, and held to the scales: a corner to 2px or 3px, and a margin, padding, gap or
	 * inset to the spacing scale or its negative. A sum of tokens can leave both (issue 4,
	 * "Carried from MR-02's third review", from the second review of #24).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_every_sum_of_tokens_lands_on_the_radius_and_spacing_scales( string $side ): void {
		self::$side = $side;
		foreach ( self::dist()->rules as $rule ) {
			if ( self::is_the_scopes( $rule ) ) {
				continue;
			}
			foreach ( $rule['declarations'] as [ $name ] ) {
				foreach ( $rule['selectors'] as $selector ) {
					foreach ( self::witnesses( $selector ) as $where => [ $path ] ) {
						$value = str_starts_with( $name, '--' ) ? null : self::dist()->value( $path, self::LONGHANDS[ $name ][0] ?? $name );
						if ( 'border' === $name || 'outline' === $name ) {
							$value = self::dist()->value( $path, "$name-width" );
						}
						if ( null === $value || ! preg_match( '/\b(?:calc|min|max|clamp)\(/i', $value ) ) {
							continue;
						}
						self::assert_on_scale( $name, $value, "\"$selector\" in $where" );
					}
				}
			}
		}
		$this->addToAssertionCount( 1 );
	}

	/**
	 * The arithmetic of sums of tokens, and the scales they are held to, at their edges.
	 */
	public function test_the_sum_reader_computes_and_holds_the_scales(): void {
		$this->assertSame( 50.0, self::evaluate( 'calc(2px + 48px)' ) );
		$this->assertSame( 7.0, self::evaluate( 'calc(4px + 3px)' ) );
		$this->assertSame( -8.0, self::evaluate( 'calc(8px * -1)' ) );
		$this->assertSame( 4.0, self::evaluate( 'min(4px, calc(8px - 2px))' ) );
		$this->assertSame( 12.0, self::evaluate( 'clamp(4px, 12px, 16px)' ) );
		$this->assertSame( 16.0, self::evaluate( 'max(4px, 16px)' ) );
		$this->assertNull( self::evaluate( 'calc(50% + 2px)' ) );

		self::assert_on_scale( 'margin-block-start', 'calc(8px + 16px)', 'a sum on the scale' );
		self::assert_on_scale( 'margin-inline', '0 calc(8px * -1)', 'a negative step' );
		self::assert_on_scale( 'border-radius', 'calc(1px + 1px)', 'a 2px corner' );
		foreach ( array(
			array( 'border-radius', 'calc(2px + 48px)' ),
			array( 'border-radius', 'max(2px, 4px)' ),
			array( 'gap', 'calc(4px + 3px)' ),
			array( 'padding', 'calc(16px + 4px) 8px' ),
			array( 'inset-inline-start', 'calc(24px - 1px)' ),
			array( 'margin', 'calc(50% + 2px)' ),
		) as [ $property, $value ] ) {
			try {
				self::assert_on_scale( $property, $value, 'off the scale' );
			} catch ( \PHPUnit\Framework\ExpectationFailedException $e ) {
				continue;
			}
			$this->fail( "$property: $value is off the scale." );
		}
	}

	/**
	 * Asserts that a value with a math function in it lands on the scale its property is held to.
	 *
	 * @param string $property The property.
	 * @param string $value    Its value, with var() resolved.
	 * @param string $what     Where it is, for the message.
	 */
	private static function assert_on_scale( string $property, string $value, string $what ): void {
		$spacing = array( 0.0 );
		foreach ( self::tokens( 'primitives' )['spacing'] as $step ) {
			$spacing[] = (float) $step;
			$spacing[] = - (float) $step;
		}
		$radius = array( (float) self::tokens( 'primitives' )['radius']['control'], (float) self::tokens( 'primitives' )['radius']['panel'] );
		$held   = preg_match( '/radius/', $property ) ? $radius : ( preg_match( '/^(?:margin|padding|inset|gap|row-gap|column-gap|top|right|bottom|left)/', $property ) ? $spacing : null );
		$parts  = preg_split( '/\s+(?![^()]*\))/', trim( $value ) );
		foreach ( false === $parts ? array() : $parts as $part ) {
			if ( ! preg_match( '/\b(?:calc|min|max|clamp)\(/i', $part ) ) {
				continue;
			}
			$px = self::evaluate( $part );
			self::assertNotNull( $px, "$what: $property: $part comes to a length in pixels." );
			if ( null !== $held ) {
				self::assertContains( $px, $held, "$what: $property: $part comes to {$px}px, off its scale." );
			}
		}
	}

	/**
	 * The pixels a math function of pixel lengths comes to: calc() with +, - and *, and min(),
	 * max() and clamp(). Null for anything else, such as a percentage.
	 *
	 * @param string $value The function, with var() resolved.
	 */
	private static function evaluate( string $value ): ?float {
		preg_match_all( '/\s*(\d+(?:\.\d+)?px|\d+(?:\.\d+)?%?|[a-z]+\(|[-+*\/(),])/i', $value, $m );
		if ( implode( '', array_map( 'trim', $m[0] ) ) !== (string) preg_replace( '/\s+/', '', $value ) ) {
			return null;
		}
		$tokens = array_map( 'trim', $m[1] );
		$at     = 0;
		$expr   = null;
		$expr   = static function () use ( &$expr, &$tokens, &$at ): ?array {
			$term = static function () use ( &$expr, &$tokens, &$at ): ?array {
				$factor = static function () use ( &$expr, &$tokens, &$at, &$factor ): ?array {
					$token = $tokens[ $at++ ] ?? null;
					if ( '-' === $token ) {
						$inner = $factor();
						return null === $inner ? null : array( - $inner[0], $inner[1] );
					}
					if ( null === $token ) {
						return null;
					}
					if ( 1 === preg_match( '/^(\d+(?:\.\d+)?)(px|%)?$/', $token, $n ) ) {
						$unit = $n[2] ?? '';
						return '%' === $unit ? null : array( (float) $n[1], 'px' === $unit );
					}
					$fn = strtolower( rtrim( $token, '(' ) );
					if ( '(' === $token || 'calc' === $fn ) {
						$inner = $expr();
						return ')' === ( $tokens[ $at++ ] ?? null ) ? $inner : null;
					}
					if ( in_array( $fn, array( 'min', 'max', 'clamp' ), true ) ) {
						$args = array();
						do {
							$args[] = $expr();
						} while ( ',' === ( $tokens[ $at++ ] ?? null ) );
						if ( in_array( null, $args, true ) || ( 'clamp' === $fn && 3 !== count( $args ) ) ) {
							return null;
						}
						$values = array_map( static fn ( array $a ): float => $a[0], $args );
						$chosen = 'min' === $fn ? min( $values ) : ( 'max' === $fn ? max( $values ) : max( $values[0], min( $values[1], $values[2] ) ) );
						return array( $chosen, true );
					}
					return null;
				};
				$left   = $factor();
				while ( null !== $left && in_array( $tokens[ $at ] ?? null, array( '*', '/' ), true ) ) {
					$op    = $tokens[ $at++ ];
					$right = $factor();
					if ( null === $right || ( $left[1] && $right[1] ) ) {
						return null;
					}
					$left = array( '*' === $op ? $left[0] * $right[0] : ( 0.0 === $right[0] ? INF : $left[0] / $right[0] ), $left[1] || $right[1] );
				}
				return $left;
			};
			$left = $term();
			while ( null !== $left && in_array( $tokens[ $at ] ?? null, array( '+', '-' ), true ) ) {
				$op    = $tokens[ $at++ ];
				$right = $term();
				if ( null === $right ) {
					return null;
				}
				$left = array( '+' === $op ? $left[0] + $right[0] : $left[0] - $right[0], $left[1] || $right[1] );
			}
			return $left;
		};
		$result = $expr();
		return null !== $result && $result[1] && count( $tokens ) === $at ? $result[0] : null;
	}

	/**
	 * Every control can take focus in every state but disabled, so a person on the keyboard can
	 * reach and choose it: neither it nor anything around it is taken out of the page. Read as what
	 * is allowed, alone and beside wp-admin: a display from the list below, visibility visible,
	 * content-visibility visible or auto, and interactivity auto. A pill's radio is unseen and
	 * lies over its label, and is held to this as every other control is (brief MR-04. Spec,
	 * Accessibility. The review of #26, finding 4).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_every_control_can_take_focus_in_every_state_but_disabled( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		$displays   = array( null, 'block', 'inline', 'inline-block', 'flex', 'inline-flex', 'grid', 'inline-grid', 'flow-root', 'list-item' );
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::controls() as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					if ( in_array( 'disabled', $states, true ) ) {
						continue;
					}
					$path = self::path_to( $control['control'], $scope, $control['control'], $states );
					$what = "{$control['name']}, $state, $sheet";
					$deep = count( $path );
					for ( $depth = count( $scope ); $depth <= $deep; $depth++ ) {
						$at    = array_slice( $path, 0, $depth );
						$where = $deep === $depth ? 'itself' : 'around it, ' . $at[ $depth - 1 ]['tag'] . '.' . implode( '.', $at[ $depth - 1 ]['classes'] );
						// An element around a control may give up its own box and keep what it holds.
						$this->assertContains( $css->value( $at, 'display' ), $deep === $depth ? $displays : array_merge( $displays, array( 'contents' ) ), "$what: display, $where." );
						$this->assertContains( $css->value( $at, 'content-visibility' ), array( null, 'visible', 'auto' ), "$what: content-visibility, $where." );
						$this->assertContains( $css->value( $at, 'interactivity' ), array( null, 'auto' ), "$what: interactivity, $where." );
					}
					$this->assertContains( $css->inherited_value( $path, 'visibility' ), array( null, 'visible' ), "$what: visibility." );
				}
			}
		}
	}

	/**
	 * What a field row holds stacks or wraps at 320 pixels wide. Read over every element in every
	 * row the helpers draw, as what is allowed: a display from the list below, and a flex row that
	 * does not wrap, or a grid that flows by column, holds at most one item with words in it, such
	 * as a box beside its label. So the pills wrap, and a multiselect's choices stack or wrap
	 * (brief MR-04. Spec, Accessibility. The review of #26, finding 4).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_what_a_field_row_holds_stacks_or_wraps_at_320_pixels( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		$displays   = array( null, 'none', 'block', 'inline', 'inline-block', 'flex', 'inline-flex', 'grid', 'inline-grid', 'flow-root', 'contents', 'list-item' );
		$checked    = 0;
		foreach ( self::markups() as $markup => $form ) {
			foreach ( $form->all( '//*[contains(concat(" ", normalize-space(@class), " "), " moodring-field ")]' ) as $row ) {
				foreach ( self::and_inside( $row ) as $element ) {
					$path    = self::path_to( $element, $scope );
					$what    = "$markup: {$element->tagName}." . str_replace( ' ', '.', $element->getAttribute( 'class' ) );
					$display = self::dist()->value( $path, 'display' );
					$this->assertContains( $display, $displays, "$what: display $display." );
					$items = 0;
					foreach ( $element->childNodes as $child ) {
						if ( $child instanceof DOMElement && '' !== trim( (string) $child->textContent ) ) {
							++$items;
						}
					}
					$in_a_line = false;
					if ( in_array( $display, array( 'flex', 'inline-flex' ), true ) ) {
						$direction = self::winning( self::dist(), $path, array( 'flex-flow', 'flex-direction' ) );
						$wrap      = self::winning( self::dist(), $path, array( 'flex-flow', 'flex-wrap' ) );
						$in_a_line = ! preg_match( '/\bcolumn/', $direction ?? '' ) && ! preg_match( '/\bwrap(?:-reverse)?\b/', str_replace( 'nowrap', '', $wrap ?? '' ) );
					}
					if ( in_array( $display, array( 'grid', 'inline-grid' ), true ) ) {
						$in_a_line = 1 === preg_match( '/\bcolumn\b/', (string) self::winning( self::dist(), $path, array( 'grid', 'grid-auto-flow' ) ) );
					}
					if ( $in_a_line ) {
						$this->assertLessThanOrEqual( 1, $items, "$what lays out $items items with words in one line that does not wrap." );
					}
					++$checked;
				}
			}
		}
		$this->assertGreaterThan( 50, $checked );
	}

	/**
	 * The value of whichever of some properties is declared last in the cascade on the last node
	 * of a path, var() resolved: a shorthand and its longhands, or two names a browser reads as
	 * one, such as appearance and -webkit-appearance. The stand-in keeps each name apart.
	 *
	 * @param Stylesheet $css   The stylesheet.
	 * @param array      $path  The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param array      $names The properties.
	 * @phpstan-param list<string> $names
	 */
	private static function winning( Stylesheet $css, array $path, array $names ): ?string {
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
	 * Nothing a person can press is made smaller than its size: no scale, shrinking transform or
	 * zoom on a control, the element that shows it, or anything around them, in any state, alone
	 * and beside wp-admin. Read as what is allowed: scale none or 1, zoom normal or 1, and a
	 * transform of translations and rotations alone (brief MR-04. Spec, Accessibility. The review
	 * of #26, finding 4).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_nothing_a_person_presses_is_scaled_below_its_size( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::controls() as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					foreach ( array_unique( array( $control['control'], $control['shown'] ), SORT_REGULAR ) as $element ) {
						$path = self::path_to( $element, $scope, $control['control'], $states );
						$deep = count( $path );
						for ( $depth = count( $scope ); $depth <= $deep; $depth++ ) {
							$at   = array_slice( $path, 0, $depth );
							$what = "{$control['name']}, $state, $sheet: " . $at[ $depth - 1 ]['tag'] . '.' . implode( '.', $at[ $depth - 1 ]['classes'] );
							$this->assertContains( $css->value( $at, 'scale' ), array( null, 'none', '1', '1 1', '100%' ), "$what: scale." );
							$this->assertContains( $css->value( $at, 'zoom' ), array( null, 'normal', 'reset', '1', '100%' ), "$what: zoom." );
							$transform = (string) ( $css->value( $at, 'transform' ) ?? 'none' );
							$this->assertMatchesRegularExpression( '/^(?:none|(?:\s*(?:translate|translateX|translateY|rotate)\([^()]*\))+)$/', trim( $transform ), "$what: transform $transform." );
						}
					}
				}
			}
		}
	}

	/**
	 * A toggle that is on is told from one that is off by more than color: its knob moves from
	 * the start to the end, at least its own width, in every state and scheme. In forced colors,
	 * where colors are the system's, that is all that tells them apart (spec, Accessibility:
	 * meaning never by color alone. The review of #26, follow-up 2).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_toggles_knob_moves_to_the_end_when_it_is_on( string $side ): void {
		self::$side = $side;
		$checked    = 0;
		foreach ( self::contexts() as $where => [ $scope ] ) {
			foreach ( self::controls_of( 'toggle' ) as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					if ( in_array( 'checked', $states, true ) ) {
						continue;
					}
					$what = "{$control['name']}, $state, in $where";
					$off  = self::path_to( $control['shown'], $scope, $control['control'], $states );
					$on   = self::path_to( $control['shown'], $scope, $control['control'], array_merge( $states, array( 'checked' ) ) );
					if ( $control['control']->hasAttribute( 'checked' ) ) {
						continue;
					}
					[ $from, $size ] = self::knob( $off, "$what, off" );
					[ $to ]          = self::knob( $on, "$what, on" );
					$this->assertGreaterThanOrEqual( $from + $size, $to, "$what: the knob is at {$from}px off and {$to}px on, and moves at least its width, {$size}px, toward the end." );
					++$checked;
				}
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * Where a toggle's knob, its ::before, starts along the line, from the start of the track's
	 * padding box, and its width. Read from the inset, inset-inline and their longhands, left and
	 * right, the knob's width, the track's, and a translation. Fails where it cannot be read.
	 *
	 * @param array  $toggle The path to the toggle.
	 * @phpstan-param list<Node> $toggle
	 * @param string $what   What it is, for the message.
	 * @return array{0: float, 1: float}
	 */
	private static function knob( array $toggle, string $what ): array {
		$css   = self::dist();
		$knob  = self::before( $toggle );
		$track = self::px( $css->value( $toggle, 'inline-size' ) ) ?? self::px( $css->value( $toggle, 'width' ) ) ?? self::px( $css->value( $toggle, 'min-inline-size' ) );
		$frame = self::px( $css->value( $toggle, 'border-width' ) ) ?? 0.0;
		$size  = self::px( $css->value( $knob, 'inline-size' ) ) ?? self::px( $css->value( $knob, 'width' ) ) ?? self::px( $css->value( $knob, 'min-inline-size' ) );
		self::assertNotNull( $track, "$what: the track has a width in pixels." );
		self::assertNotNull( $size, "$what: the knob has a width in pixels." );
		$side  = static function ( bool $start ) use ( $css, $knob ): ?float {
			$names = $start ? array( 'inset', 'inset-inline', 'inset-inline-start', 'left' ) : array( 'inset', 'inset-inline', 'inset-inline-end', 'right' );
			$found = null;
			foreach ( $css->matching_rules( $knob ) as $rule ) {
				foreach ( $rule['declarations'] as [ $name ] ) {
					if ( in_array( $name, $names, true ) ) {
						$found = $name;
					}
				}
			}
			if ( null === $found ) {
				return null;
			}
			$parts = preg_split( '/\s+/', trim( (string) $css->value( $knob, $found ) ) );
			$parts = false === $parts ? array() : $parts;
			if ( 'inset' === $found ) {
				$parts = array( $parts[3] ?? $parts[1] ?? $parts[0], $parts[1] ?? $parts[0] );
				$parts = $start ? array( $parts[0] ) : array( $parts[1] );
			} elseif ( 'inset-inline' === $found ) {
				$parts = $start ? array( $parts[0] ) : array( $parts[1] ?? $parts[0] );
			}
			return self::px( $parts[0] ?? null );
		};
		$start = $side( true );
		$end   = $side( false );
		self::assertTrue( null !== $start || null !== $end, "$what: the knob's place along the line can be read." );
		$at        = $start ?? ( (float) $track - 2 * $frame - (float) $size - (float) $end );
		$translate = (string) ( $css->value( $knob, 'translate' ) ?? '' );
		$transform = (string) ( $css->value( $knob, 'transform' ) ?? '' );
		if ( preg_match( '/^(-?\d+(?:\.\d+)?)px/', trim( $translate ), $m ) ) {
			$at += (float) $m[1];
		}
		if ( preg_match( '/translate(?:X)?\(\s*(-?\d+(?:\.\d+)?)px/', $transform, $m ) ) {
			$at += (float) $m[1];
		}
		return array( $at, (float) $size );
	}

	/**
	 * A control whose field has an error keeps the error red on its border in every state but
	 * disabled: hovered, pressed, focused and checked, alone and beside wp-admin. A pill shows it
	 * on its label (issue 4, "Settled after the first review").
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_an_invalid_control_keeps_its_red_border_in_every_state_but_disabled( string $side ): void {
		self::$side = $side;
		$red        = self::statuses()['error'];
		$checked    = 0;
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::contexts() as $where => [ $scope ] ) {
				foreach ( self::controls_of( 'text', 'textarea', 'select', 'checkbox', 'radio', 'toggle', 'pill' ) as $control ) {
					if ( 'true' !== $control['control']->getAttribute( 'aria-invalid' ) ) {
						continue;
					}
					foreach ( self::scenarios( $control ) as $state => $states ) {
						if ( in_array( 'disabled', $states, true ) ) {
							continue;
						}
						$path = self::path_to( $control['shown'], $scope, $control['control'], $states );
						$this->assertSame( array( $red ), self::hexes( (string) $css->value( $path, 'border-color' ) ), "{$control['name']}, $state, in $where, $sheet: the border is the error red." );
						++$checked;
					}
				}
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * A control's border at rest is gray-40, #787c82, in every scheme, alone and beside wp-admin:
	 * every text field, select, checkbox, radio, toggle and pill whose field has no error and
	 * that is not ticked (issue 4, "Settled after the first review", which replaces gray-30).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_controls_border_at_rest_is_gray_40( string $side ): void {
		self::$side = $side;
		$gray       = self::grays()['40'] ?? '';
		$checked    = 0;
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::contexts() as $where => [ $scope ] ) {
				foreach ( self::controls_of( 'text', 'textarea', 'select', 'checkbox', 'radio', 'toggle', 'pill' ) as $control ) {
					if ( $control['control']->hasAttribute( 'aria-invalid' ) || $control['control']->hasAttribute( 'checked' ) ) {
						continue;
					}
					$path = self::path_to( $control['shown'], $scope, $control['control'] );
					$this->assertSame( array( $gray ), self::hexes( (string) $css->value( $path, 'border-color' ) ), "{$control['name']}, at rest, in $where, $sheet: the border is gray-40." );
					++$checked;
				}
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * A select shows the browser's own arrow, the same on every WordPress version: no background
	 * image, which is how wp-admin draws its arrow, and an appearance that is not none. A browser
	 * reads appearance, -webkit-appearance and -moz-appearance as one property, so whichever wins
	 * is read. In every state, alone and beside wp-admin (issue 4, "Settled after the first
	 * review" and "Settled after round two").
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_select_shows_the_browsers_own_arrow( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::controls_of( 'select' ) as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					$path = self::path_to( $control['control'], $scope, $control['control'], $states );
					$what = "{$control['name']}, $state, $sheet";
					$this->assertContains( $css->value( $path, 'background-image' ), array( null, 'none' ), "$what: no arrow drawn as a background image." );
					$this->assertContains( self::winning( $css, $path, array( 'appearance', '-webkit-appearance', '-moz-appearance' ) ), array( null, 'auto', 'menulist', 'menulist-button' ), "$what: the browser draws its arrow." );
				}
			}
		}
	}

	/**
	 * An error's words are dark and bold, and the red is on the border: the error line's words are
	 * a gray or the dark text, never a status color, and their weight is 600 or more, in every
	 * scheme (issue 4, "Settled after the first review").
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_an_errors_words_are_dark_and_bold( string $side ): void {
		self::$side = $side;
		$dark       = array_merge( array_values( self::grays() ), array( strtolower( (string) self::tokens( 'palette' )['text']['dark'] ) ) );
		$checked    = 0;
		foreach ( self::contexts() as $where => [ $scope ] ) {
			foreach ( self::markups()['every field with an error']->all( '//*[contains(concat(" ", normalize-space(@class), " "), " moodring-field__error ")]' ) as $error ) {
				$path = self::path_to( $error, $scope );
				$text = (string) self::text_color( self::dist(), $path );
				$this->assertContains( $text, $dark, "An error's words in $where are dark, not $text." );
				$weight = (string) self::dist()->inherited_value( $path, 'font-weight' );
				$this->assertTrue( in_array( $weight, array( 'bold', 'bolder' ), true ) || ( is_numeric( $weight ) && (int) $weight >= 600 ), "An error's words in $where are bold, not $weight." );
				++$checked;
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * Whether the words on the last node of a path are bold.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	private static function is_bold( Stylesheet $css, array $path ): bool {
		$weight = (string) $css->inherited_value( $path, 'font-weight' );
		return in_array( $weight, array( 'bold', 'bolder' ), true ) || ( is_numeric( $weight ) && (int) $weight >= 600 );
	}

	/**
	 * The locked words are the same plain text as the inherited words: every property the styles set
	 * on one is set on the other, to the same value, in every field type, and so are the size,
	 * weight, style and color each takes from what is around it. In a locked row the error is the
	 * only line beneath the control that is bold. In every scheme, alone and beside wp-admin (issue
	 * 22, "Answers", 4).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_the_locked_words_look_as_the_inherited_words_do( string $side ): void {
		self::$side = $side;
		$lines      = static fn ( string $markup, string $part ): array => self::markups()[ $markup ]->all( "//*[contains(concat(' ', normalize-space(@class), ' '), ' moodring-field__$part ')]" );
		$locked     = $lines( self::LOCKED, 'locked' );
		$inherited  = $lines( 'every field with an error', 'inherited' );
		$this->assertCount( count( SchemaTest::every_type() ), $locked );
		$this->assertCount( count( $locked ), $inherited );
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::contexts() as $where => [ $scope ] ) {
				foreach ( $locked as $i => $line ) {
					$what = "Line $i in $where, $sheet";
					$this->assertSame( $inherited[ $i ]->tagName, $line->tagName );
					$one   = self::path_to( $line, $scope );
					$other = self::path_to( $inherited[ $i ], $scope );
					$this->assertNotSame( array(), self::computed( $css, $one ), "$what is styled." );
					$this->assertSame( self::computed( $css, $other ), self::computed( $css, $one ), $what );
					foreach ( array( 'color', 'font-size', 'font-weight', 'font-style', 'line-height' ) as $property ) {
						$this->assertSame( $css->inherited_value( $other, $property ), $css->inherited_value( $one, $property ), "$what: $property." );
					}
					$this->assertFalse( self::is_bold( $css, $one ), "$what: the locked words are not bold." );
				}
				foreach ( $lines( self::LOCKED, 'description' ) as $line ) {
					$this->assertFalse( self::is_bold( $css, self::path_to( $line, $scope ) ), "$where, $sheet: the description is not bold." );
				}
				foreach ( $lines( self::LOCKED, 'error' ) as $line ) {
					$this->assertTrue( self::is_bold( $css, self::path_to( $line, $scope ) ), "$where, $sheet: the error is bold." );
				}
			}
		}
	}

	/**
	 * The control of a locked field stays gray with an error on it: every color on it, and on the
	 * words of the label beside a choice, is a gray, checked or not, and hovering it changes nothing.
	 * Its border is not red, beside wp-admin too. Read from the markup as drawn, so the gray comes
	 * from the disabled the renderer prints (issue 22, "Answers", 2. Decision 28).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_locked_fields_control_stays_gray_with_an_error( string $side ): void {
		self::$side = $side;
		$grays      = array_values( self::grays() );
		$kinds      = array();
		foreach ( self::contexts() as $where => [ $scope ] ) {
			foreach ( self::locked_controls() as $control ) {
				$kinds[ $control['kind'] ] = true;
				$this->assertSame( 'true', $control['control']->getAttribute( 'aria-invalid' ), $control['name'] );
				foreach ( self::and_inside( $control['shown'] ) as $element ) {
					foreach ( array( false, true ) as $before ) {
						$path    = self::path_to( $element, $scope, $control['control'] );
						$hovered = self::path_to( $element, $scope, $control['control'], array( 'hover' ) );
						$path    = $before ? self::before( $path ) : $path;
						$seen    = self::computed( self::dist(), $path );
						$what    = "{$control['name']}, in $where: {$element->tagName}" . ( $before ? '::before' : '' );
						$this->assertSame( $seen, self::computed( self::dist(), $before ? self::before( $hovered ) : $hovered ), "$what: hovering changes nothing." );
						foreach ( $seen as $property => $value ) {
							foreach ( str_starts_with( $property, '--' ) ? array() : self::hexes( (string) $value ) as $hex ) {
								$this->assertContains( $hex, $grays, "$what: $property is $hex, which is not a gray." );
							}
						}
					}
				}
				foreach ( self::sheets() as $sheet => $css ) {
					$border = self::hexes( (string) $css->value( self::path_to( $control['shown'], $scope, $control['control'] ), 'border-color' ) );
					$this->assertNotSame( array(), $border, "{$control['name']}, $sheet: its border has a color." );
					$this->assertSame( array(), array_diff( $border, $grays ), "{$control['name']}, in $where, $sheet: its border is gray." );
				}
				if ( in_array( $control['kind'], array( 'checkbox', 'radio', 'pill' ), true ) ) {
					foreach ( self::labelled( $control ) as $element ) {
						$this->assertContains( self::text_color( self::dist(), self::path_to( $element, $scope, $control['control'] ) ), $grays, "{$control['name']}, in $where: its label is gray." );
					}
				}
			}
		}
		$kinds = array_keys( $kinds );
		sort( $kinds );
		$this->assertSame( array( 'checkbox', 'pill', 'radio', 'select', 'text', 'textarea', 'toggle' ), $kinds, 'Every kind of control was read.' );
	}

	/**
	 * A path with is-locked taken off every node, its other classes kept.
	 *
	 * @param array $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return list<Node>
	 */
	private static function without_the_locked_state( array $path ): array {
		$out = array();
		foreach ( $path as $node ) {
			$node['classes'] = array_values( array_diff( $node['classes'], array( 'is-locked' ) ) );
			if ( isset( $node['attrs']['class'] ) ) {
				$node['attrs']['class'] = implode( ' ', $node['classes'] );
			}
			$out[] = $node;
		}
		return $out;
	}

	/**
	 * Every element of a locked row stays in the page, so a person sees the label, the control with
	 * its value, and the words that say why. Read over every element of every locked row, and what is
	 * around it up to the scope, at rest and with each control of the row hovered, in every scheme,
	 * alone and beside wp-admin, as what is allowed: a display from the list below, visibility
	 * visible, and content-visibility visible or auto. The row's state sets nothing: each element
	 * takes the same styles as with no is-locked around it, so nothing hides a locked row another
	 * way either (the review of #43, follow-up 1. Issue 22, "Settled", 1, and "Settled after the
	 * review", 4).
	 *
	 * The stand-in has none of a browser's own styles, so a hidden attribute is refused here.
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_every_element_of_a_locked_row_stays_in_the_page( string $side ): void {
		self::$side = $side;
		$displays   = array( null, 'block', 'inline', 'inline-block', 'flex', 'inline-flex', 'grid', 'inline-grid', 'flow-root', 'contents', 'list-item' );
		$controls   = self::locked_controls();
		$rows       = self::markups()[ self::LOCKED ]->all( '//*[contains(concat(" ", normalize-space(@class), " "), " is-locked ")]' );
		$this->assertCount( count( SchemaTest::every_type() ), $rows );
		foreach ( $rows as $row ) {
			$elements = self::and_inside( $row );
			$within   = array_values( array_filter( $controls, static fn ( array $control ): bool => in_array( $control['control'], $elements, true ) ) );
			$this->assertNotSame( array(), $within, 'A locked row holds its control.' );
			foreach ( $elements as $element ) {
				$this->assertFalse( $element->hasAttribute( 'hidden' ), "{$element->tagName} is not hidden by its attribute." );
				foreach ( self::contexts() as $where => [ $scope ] ) {
					foreach ( array( null, ...$within ) as $hovered ) {
						$path = null === $hovered ? self::path_to( $element, $scope ) : self::path_to( $element, $scope, $hovered['control'], array( 'hover' ) );
						$deep = count( $path );
						foreach ( self::sheets() as $sheet => $css ) {
							$what = "{$element->tagName}." . $element->getAttribute( 'class' ) . " in $where, $sheet, " . ( null === $hovered ? 'at rest' : "{$hovered['name']} hovered" );
							for ( $depth = count( $scope ); $depth <= $deep; $depth++ ) {
								$at = array_slice( $path, 0, $depth );
								$this->assertContains( $css->value( $at, 'display' ), $displays, "$what: display." );
								$this->assertContains( $css->value( $at, 'content-visibility' ), array( null, 'visible', 'auto' ), "$what: content-visibility." );
							}
							$this->assertContains( $css->inherited_value( $path, 'visibility' ), array( null, 'visible' ), "$what: visibility." );
							$this->assertSame( self::computed( $css, self::without_the_locked_state( $path ) ), self::computed( $css, $path ), "$what: is-locked changes no style." );
						}
					}
				}
			}
		}
	}

	/**
	 * A disabled choice's label is gray, with no pointer: the label of a disabled checkbox or
	 * radio, a multiselect's and a radio field's choices, a single checkbox's row and the box to
	 * inherit, takes the same words' color as a disabled text field, in every element of it with
	 * words, and a cursor that is not a pointer. Hovering it changes nothing. Checked or not, in
	 * every scheme (issue 4, "Settled after the first review": "a disabled control's words are
	 * grays covers the label beside a checkbox or a radio").
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_disabled_choices_label_is_gray_with_no_pointer( string $side ): void {
		self::$side = $side;
		$checked    = 0;
		foreach ( self::contexts() as $where => [ $scope ] ) {
			$field    = self::controls_of( 'text' )[0]['control'];
			$disabled = self::text_color( self::dist(), self::path_to( $field, $scope, $field, array( 'disabled' ) ) );
			$this->assertContains( $disabled, array_values( self::grays() ), "A disabled text field's words in $where are a gray." );
			foreach ( self::markups() as $markup => $form ) {
				foreach ( $form->all( '//input[@type="checkbox" or @type="radio"]' ) as $input ) {
					if ( ! in_array( self::kind( $input ), array( 'checkbox', 'radio' ), true ) ) {
						continue;
					}
					foreach ( $form->labels_of( $input ) as $label ) {
						foreach ( array( array( 'disabled' ), array( 'disabled', 'checked' ) ) as $states ) {
							$state = implode( ' and ', $states );
							foreach ( self::and_inside( $label ) as $element ) {
								$path = self::path_to( $element, $scope, $input, $states );
								// The hover is on the label, where a pointer would be.
								$hovered = self::hovered_at( $path, count( $scope ) + self::depth_of( $label ) );
								$what    = "$markup: the label of " . $input->getAttribute( 'id' ) . ", $state, in $where: {$element->tagName}." . str_replace( ' ', '.', $element->getAttribute( 'class' ) );
								$this->assertSame( self::computed( self::dist(), $path ), self::computed( self::dist(), $hovered ), "$what: hovering changes nothing." );
								$this->assertSame( self::dist()->inherited_value( $path, 'color' ), self::dist()->inherited_value( $hovered, 'color' ), "$what: hovering leaves its words' color." );
								if ( $element->isSameNode( $label ) ) {
									$this->assertContains( self::dist()->inherited_value( $path, 'cursor' ), array( null, 'auto', 'default', 'not-allowed' ), "$what: no pointer." );
								}
								if ( ! self::has_words( $element ) ) {
									continue;
								}
								$this->assertSame( $disabled, self::text_color( self::dist(), $path ), "$what: its words are the disabled gray." );
								++$checked;
							}
						}
					}
				}
			}
		}
		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * A path with one of its nodes hovered as well, and everything around it, as in a browser.
	 *
	 * @param array $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param int   $at   The node to hover.
	 * @return list<Node>
	 */
	private static function hovered_at( array $path, int $at ): array {
		return array_merge( self::with_states( array_slice( $path, 0, $at + 1 ), array( 'hover' ) ), array_slice( $path, $at + 1 ) );
	}

	/**
	 * How deep an element sits below the body, the body's children at 0.
	 *
	 * @param DOMElement $element The element.
	 */
	private static function depth_of( DOMElement $element ): int {
		$depth = -1;
		for ( $node = $element; $node instanceof DOMElement && 'body' !== $node->tagName; $node = $node->parentNode ) {
			++$depth;
		}
		return $depth;
	}

	// Issues 27 and 34, built in pull request 35.

	/**
	 * Text controls, textareas and selects take 16px at 782px and below, wp-admin's own size there,
	 * so that iOS does not zoom the page when one takes focus, and 13px above it. In every state,
	 * in every scheme and with none, alone and beside wp-admin's rules (issue 27, "Settled": small
	 * screens, and "To test", 2. Decision 32).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_text_controls_take_16px_at_782px_and_below_and_13px_above( string $side ): void {
		self::$side = $side;
		$want       = self::SMALL === $side ? '16px' : '13px';
		$kinds      = array();
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::contexts() as $where => [ $scope ] ) {
				foreach ( self::controls_of( 'text', 'textarea', 'select' ) as $control ) {
					foreach ( self::scenarios( $control ) as $state => $states ) {
						$path = self::path_to( $control['control'], $scope, $control['control'], $states );
						$this->assertSame( $want, $css->value( $path, 'font-size' ), "{$control['name']}, $state, in $where, $sheet, $side: its words' size." );
					}
					$kinds[ $control['kind'] . $control['control']->getAttribute( 'type' ) ] = true;
				}
			}
		}
		$kinds = array_keys( $kinds );
		sort( $kinds );
		$this->assertSame( array( 'select', 'textarea', 'textnumber', 'texttext' ), $kinds, 'A text control, a number, a textarea and a select were read.' );
	}

	/**
	 * Nothing else in a field row, and no button, changes its size at 782px: every element that
	 * holds words, and every other control and its mark, has one size on both sides. And under the
	 * condition no rule of the stylesheet sets a size on anything but those three controls (issue 27,
	 * "Settled": text controls, textareas and selects. Decision 32). In a list table the three are
	 * WordPress's own: the search field, the page field and the selects in the bars, each named here,
	 * so no other selector of the adapter's sets one (review of pull request 49, follow-up 2). What a
	 * token does to the rest of the table is for ListTableStylesTest.
	 */
	public function test_no_words_but_a_text_controls_change_size_at_782px(): void {
		$ours   = array( 'moodring-input', 'moodring-select', 'moodring-textarea' );
		$theirs = array(
			'.moodring .moodring-list-table .search-box [type=search]',
			'.moodring .moodring-list-table .tablenav .current-page',
			'.moodring .moodring-list-table .tablenav select',
		);
		$found  = array();
		$beside = array();
		foreach ( self::dist()->rules as $rule ) {
			if ( '' === $rule['within'] ) {
				continue;
			}
			foreach ( $rule['declarations'] as [ $name ] ) {
				if ( ! preg_match( '/^(?:font(?:-size(?:-adjust)?)?|zoom|-(?:webkit|moz|ms)-text-size-adjust|text-size-adjust)$/', $name ) ) {
					continue;
				}
				foreach ( $rule['selectors'] as $selector ) {
					if ( self::is_the_list_table_adapters( $selector ) ) {
						$beside[] = $selector;
						continue;
					}
					$steps = Stylesheet::parse_selector( $selector );
					$held  = array_values( array_intersect( $steps[ count( $steps ) - 1 ]['compound']['classes'], $ours ) );
					$this->assertCount( 1, $held, "\"$selector\" sets $name under the condition, and only a text control, a textarea and a select may." );
					$found[] = $held[0];
				}
			}
		}
		$found = array_values( array_unique( $found ) );
		sort( $found );
		$this->assertSame( $ours, $found, 'All three take a size under the condition.' );
		$beside = array_values( array_unique( $beside ) );
		sort( $beside );
		$this->assertSame( $theirs, $beside, 'In a list table, its text fields and its selects take one, and nothing else.' );

		$sizes = array(
			self::SMALL => array(),
			self::WIDE  => array(),
		);
		foreach ( array( self::SMALL, self::WIDE ) as $side ) {
			self::$side = $side;
			foreach ( self::contexts() as $where => [ $scope ] ) {
				foreach ( self::markups() as $markup => $form ) {
					foreach ( $form->elements() as $index => $element ) {
						if ( in_array( $element->tagName, array( 'textarea', 'select', 'option' ), true ) || ( 'input' === $element->tagName && 'text' === self::kind( $element ) ) ) {
							continue;
						}
						$path = self::path_to( $element, $scope );
						$what = "$markup, $index: {$element->tagName}." . implode( '.', self::classes( $element ) ) . " in $where";
						foreach ( array(
							$what             => $path,
							"$what, its mark" => self::before( $path ),
						) as $name => $at ) {
							$sizes[ $side ][ $name ] = self::dist()->inherited_value( $at, 'font-size' );
						}
					}
				}
			}
		}
		$this->assertGreaterThan( 100, count( $sizes[ self::SMALL ] ) );
		$this->assertSame( $sizes[ self::WIDE ], $sizes[ self::SMALL ], 'Every other word has one size on both sides of 782px.' );
	}

	/**
	 * Why a box is drawn larger along one axis than its least size and what it holds, or null when
	 * it is not: a size of its own past its least, growing in a flex container, or stretching
	 * across a flex or a grid one. An item stretches there unless its own alignment, or its
	 * container's, says otherwise.
	 *
	 * Left out: margins set to auto, absolute positions, and a row of several items, which a
	 * field's controls do not use.
	 *
	 * @param Stylesheet $css    The stylesheet.
	 * @param array      $path   The nodes from the root to the box.
	 * @phpstan-param list<Node> $path
	 * @param bool       $inline True along the line, its width, and false across it, its height.
	 */
	private static function why_it_stretches( Stylesheet $css, array $path, bool $inline ): ?string {
		$around = array_slice( $path, 0, -1 );
		$layout = (string) $css->value( $around, 'display' );
		$least  = self::px( $css->value( $path, $inline ? 'min-inline-size' : 'min-block-size' ) ) ?? 0.0;
		$size   = self::winning( $css, $path, $inline ? array( 'inline-size', 'width' ) : array( 'block-size', 'height' ) );
		if ( ! in_array( $size, array( null, 'auto', 'fit-content', 'min-content', 'max-content' ), true ) ) {
			$px = self::px( $size );
			return null !== $px && $px <= $least ? null : "its size is $size";
		}
		$align = static function ( string $own, string $theirs ) use ( $css, $path, $around ): ?string {
			$first = static fn ( ?string $value ): ?string => null === $value ? null : (string) preg_replace( '/^(?:safe |unsafe )/', '', strtolower( trim( $value ) ) );
			$self  = $first( self::winning( $css, $path, array( $own ) ) );
			$self  = in_array( $self, array( null, 'auto' ), true ) ? ( $first( self::winning( $css, $around, array( $theirs ) ) ) ?? 'normal' ) : $self;
			return in_array( $self, array( 'start', 'end', 'self-start', 'self-end', 'flex-start', 'flex-end', 'center', 'baseline', 'first baseline', 'last baseline', 'left', 'right' ), true ) ? null : $self;
		};
		foreach ( array(
			'place-self'  => $path,
			'place-items' => $around,
		) as $shorthand => $at ) {
			if ( null !== $css->value( $at, $shorthand ) ) {
				return "$shorthand is set, which this reader does not split";
			}
		}
		if ( in_array( $layout, array( 'flex', 'inline-flex' ), true ) ) {
			$column = 1 === preg_match( '/\bcolumn/', (string) self::winning( $css, $around, array( 'flex-flow', 'flex-direction' ) ) );
			if ( $column !== $inline ) {
				$grow = strtolower( trim( (string) self::winning( $css, $path, array( 'flex', 'flex-grow' ) ) ) );
				return in_array( $grow, array( '', '0', 'none', 'initial' ), true ) || preg_match( '/^0 /', $grow ) ? null : "it grows along the line, $grow";
			}
			$how = $align( 'align-self', 'align-items' );
			return null === $how ? null : "its alignment across a $layout column or row is $how";
		}
		if ( in_array( $layout, array( 'grid', 'inline-grid' ), true ) ) {
			$how = $inline ? $align( 'justify-self', 'justify-items' ) : $align( 'align-self', 'align-items' );
			return null === $how ? null : "its alignment in a $layout is $how";
		}
		return null;
	}

	/**
	 * A toggle in a field row is drawn 48 pixels wide and does not stretch across its row, and a
	 * toggle, a checkbox and a radio are no taller or wider than their least size, which the size
	 * test above holds. In every state, on both sides of 782px, alone and beside wp-admin's rules
	 * (issue 27, "To test", 3. Issue 4, "Settled after the build": a toggle is 48 by 24. The second
	 * review of #26, follow-up 1).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_toggle_in_a_field_row_does_not_stretch( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		$toggles    = 0;
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::controls_of( 'toggle', 'checkbox', 'radio' ) as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					$path = self::path_to( $control['control'], $scope, $control['control'], $states );
					$this->assertNull( self::why_it_stretches( $css, $path, true ), "{$control['name']}, $state, $sheet: its width is its least width." );
					$this->assertNull( self::why_it_stretches( $css, $path, false ), "{$control['name']}, $state, $sheet: its height is its least height." );
					$toggles += 'toggle' === $control['kind'] ? 1 : 0;
				}
			}
		}
		$this->assertGreaterThan( 0, $toggles );
	}

	/**
	 * The margins on the last node of a path, by side on a left-to-right page, var() resolved: each
	 * from whichever of margin, its logical and its physical longhands is declared last for it.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return array{top: string, right: string, bottom: string, left: string}
	 */
	private static function margins( Stylesheet $css, array $path ): array {
		$out   = array(
			'top'    => '0',
			'right'  => '0',
			'bottom' => '0',
			'left'   => '0',
		);
		$props = $css->custom_properties( $path );
		$sides = array(
			'margin'              => array( 'top', 'right', 'bottom', 'left' ),
			'margin-block'        => array( 'top', 'bottom' ),
			'margin-inline'       => array( 'left', 'right' ),
			'margin-block-start'  => array( 'top' ),
			'margin-block-end'    => array( 'bottom' ),
			'margin-inline-start' => array( 'left' ),
			'margin-inline-end'   => array( 'right' ),
			'margin-top'          => array( 'top' ),
			'margin-right'        => array( 'right' ),
			'margin-bottom'       => array( 'bottom' ),
			'margin-left'         => array( 'left' ),
		);
		foreach ( $css->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( ! isset( $sides[ $name ] ) ) {
					continue;
				}
				$value = (string) preg_replace_callback( '/var\((--[\w-]+)\)/', static fn ( array $m ): string => $props[ $m[1] ] ?? $m[0], $value );
				// A sum is kept as one word, so that it never reads as no margin.
				$parts = str_contains( $value, '(' ) ? array( $value ) : (array) preg_split( '/\s+/', trim( $value ) );
				$four  = 'margin' === $name ? array( $parts[0], $parts[1] ?? $parts[0], $parts[2] ?? $parts[0], $parts[3] ?? $parts[1] ?? $parts[0] ) : array( $parts[0], $parts[1] ?? $parts[0] );
				foreach ( $sides[ $name ] as $index => $on ) {
					$out[ $on ] = (string) ( $four[ $index ] ?? '' );
				}
			}
		}
		return $out;
	}

	/**
	 * A checkbox's, a radio's and a toggle's mark is not floated and has no margin, in every state
	 * it is drawn in, beside wp-admin's rules, which float a checked one and push it up and to the
	 * side. So a toggle's knob fills its track, and a radio's dot keeps its size (issue 27, "To
	 * test", 4. The second review of #26, follow-up 3: a reset that is deleted was no longer read).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_a_mark_clears_wp_admins_margin_and_float( string $side ): void {
		self::$side = $side;
		$scope      = self::contexts()['no scheme'][0];
		$drawn      = array();
		foreach ( self::sheets() as $sheet => $css ) {
			foreach ( self::controls_of( 'checkbox', 'radio', 'toggle' ) as $control ) {
				foreach ( self::scenarios( $control ) as $state => $states ) {
					$mark = self::before( self::path_to( $control['control'], $scope, $control['control'], $states ) );
					if ( in_array( $css->value( $mark, 'content' ), array( null, 'none', 'normal' ), true ) ) {
						continue;
					}
					$what = "{$control['name']}, $state, $sheet";
					$this->assertContains( $css->value( $mark, 'float' ), array( null, 'none' ), "$what: its mark is not floated." );
					foreach ( self::margins( $css, $mark ) as $edge => $margin ) {
						$this->assertContains( $margin, array( '0', '0px' ), "$what: its mark has no margin at its $edge." );
					}
					if ( in_array( 'checked', $states, true ) ) {
						$drawn[ "{$control['kind']}, $sheet" ] = true;
					}
				}
			}
		}
		$this->assertCount( 3 * count( self::sheets() ), $drawn, 'Each of the three draws its mark when it is checked, in each stylesheet.' );

		// wp-admin's copies do float a checked mark and give it a margin, so the resets are needed.
		foreach ( self::WP_ADMIN as $version ) {
			$core = Stylesheet::from_file( __DIR__ . "/Css/wp-admin/$version.css" );
			foreach ( self::controls_of( 'checkbox', 'radio', 'toggle' ) as $control ) {
				$mark = self::before( self::path_to( $control['control'], self::scope( null, null ), $control['control'], array( 'checked' ) ) );
				$this->assertSame( 'left', $core->value( $mark, 'float' ), "wp-admin $version: {$control['name']}'s mark is floated." );
				$this->assertNotSame( array( '0' ), array_values( array_unique( self::margins( $core, $mark ) ) ), "wp-admin $version: {$control['name']}'s mark has a margin." );
			}
		}
	}

	/**
	 * Why the words on the last node of a path do not break as a field row's do, or null when they
	 * do: a word longer than its whole line breaks, and a word that fits on a line of its own never
	 * does. Only overflow-wrap: break-word is both. Under anywhere, a table a product draws itself
	 * squeezes its column and splits words that fit. word-wrap is the same property by its older
	 * name, so whichever is declared last is read, from the nearest element that sets either.
	 *
	 * @param Stylesheet $css  The stylesheet.
	 * @param array      $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	private static function why_words_break_wrongly( Stylesheet $css, array $path ): ?string {
		$wrap = null;
		for ( $depth = count( $path ); $depth > 0 && null === $wrap; $depth-- ) {
			$wrap = self::winning( $css, array_slice( $path, 0, $depth ), array( 'overflow-wrap', 'word-wrap' ) );
			$wrap = 'inherit' === $wrap ? null : $wrap;
		}
		if ( 'break-word' !== $wrap ) {
			return 'overflow-wrap is ' . ( $wrap ?? 'not set' );
		}
		foreach ( array(
			'word-break'     => array( null, 'normal' ),
			'line-break'     => array( null, 'auto', 'normal', 'loose', 'strict' ),
			'hyphens'        => array( null, 'manual', 'none' ),
			'white-space'    => array( null, 'normal', 'pre-wrap', 'pre-line', 'break-spaces' ),
			'text-wrap'      => array( null, 'wrap', 'balance', 'pretty', 'stable' ),
			'text-wrap-mode' => array( null, 'wrap' ),
		) as $property => $allowed ) {
			$value = $css->inherited_value( $path, $property );
			if ( ! in_array( $value, $allowed, true ) ) {
				return "$property is $value";
			}
		}
		return null;
	}

	/**
	 * Why something from an element up to the page keeps it as wide as its longest word, so that a
	 * word longer than its line pushes past the line and does not break, or null when nothing does.
	 * With overflow-wrap: break-word a box's least width is still its longest word, so these have to
	 * let it be narrower:
	 *
	 * - a fieldset, which a browser keeps as wide as its longest word: a least width of 0;
	 * - an item of a flex row: a least width of 0 and leave to shrink, or, in a row that wraps, a
	 *   width of at most 100%;
	 * - an item of a grid: a least width of 0;
	 * - a box as wide as what it holds, which is a legend, an inline-block, a float, a box out of the
	 *   flow, and an item of a flex column or a grid that does not stretch: at most 100% wide;
	 * - words that sit bare in a flex row or a grid, which a browser makes an item no rule can reach:
	 *   an element of their own, or overflow-wrap: anywhere, which makes the least width smaller.
	 *
	 * Left out: overflow that hides or scrolls, and a size that is neither 0 nor a percentage.
	 *
	 * @param Stylesheet      $css     The stylesheet.
	 * @param DOMElement      $element The element that holds the words.
	 * @param array           $scope   The path to the scope.
	 * @phpstan-param list<Node> $scope
	 * @param callable|null   $to   Gives the path to an element, for markup whose nodes path_to() does
	 *                              not build whole, or null for path_to().
	 * @phpstan-param (callable(DOMElement): list<Node>)|null $to
	 * @param DOMElement|null $until The box the words' line is as wide as, which is not read, or null
	 *                               to read up to the page.
	 */
	private static function why_it_stays_as_wide_as_its_longest_word( Stylesheet $css, DOMElement $element, array $scope, ?callable $to = null, ?DOMElement $until = null ): ?string {
		$to    ??= static fn ( DOMElement $at ): array => self::path_to( $at, $scope );
		$percent = static fn ( ?string $value ): bool => null !== $value && 1 === preg_match( '/^(\d*\.?\d+)%$/', $value, $m ) && (float) $m[1] <= 100.0;
		for ( $at = $element; $at instanceof DOMElement && 'body' !== $at->tagName && $at !== $until; $at = $at->parentNode ) {
			$path    = $to( $at );
			$display = $css->value( $path, 'display' ) ?? ( in_array( $at->tagName, array( 'span', 'label', 'a' ), true ) ? 'inline' : 'block' );
			if ( 'contents' === $display ) {
				continue;
			}
			$what = "{$at->tagName}." . implode( '.', self::classes( $at ) );
			if ( $at === $element && 1 === preg_match( '/^(?:inline-)?(?:flex|grid)$/', $display )
				&& ! ( str_ends_with( $display, 'flex' ) && preg_match( '/\bcolumn/', (string) self::winning( $css, $path, array( 'flex-flow', 'flex-direction' ) ) ) )
				&& 'anywhere' !== self::winning( $css, $path, array( 'overflow-wrap', 'word-wrap' ) ) ) {
				return "$what is $display, and its bare words are an item as wide as their longest word";
			}
			$free    = in_array( self::winning( $css, $path, array( 'min-inline-size', 'min-width' ) ), array( '0', '0px' ), true );
			$width   = self::winning( $css, $path, array( 'inline-size', 'width' ) );
			$bounded = $percent( self::winning( $css, $path, array( 'max-inline-size', 'max-width' ) ) ) || $percent( $width );
			if ( 'fieldset' === $at->tagName && ! $free ) {
				return "$what is a fieldset with no least width of 0";
			}
			if ( null !== $css->value( $path, 'place-self' ) ) {
				return "$what sets place-self, which this reader does not split";
			}
			$layout = null;
			$around = array();
			for ( $parent = $at->parentNode; $parent instanceof DOMElement && 'body' !== $parent->tagName; $parent = $parent->parentNode ) {
				$around = $to( $parent );
				$layout = $css->value( $around, 'display' );
				if ( 'contents' !== $layout ) {
					break;
				}
			}
			$flex = in_array( $layout, array( 'flex', 'inline-flex' ), true );
			$grid = in_array( $layout, array( 'grid', 'inline-grid' ), true );
			if ( $flex && ! preg_match( '/\bcolumn/', (string) self::winning( $css, $around, array( 'flex-flow', 'flex-direction' ) ) ) ) {
				if ( $bounded && preg_match( '/(?<!no)wrap/', (string) self::winning( $css, $around, array( 'flex-flow', 'flex-wrap' ) ) ) ) {
					continue;
				}
				if ( ! $free ) {
					return "$what is an item of a flex row with no least width of 0";
				}
				$shrink = strtolower( trim( (string) self::winning( $css, $path, array( 'flex', 'flex-shrink' ) ) ) );
				if ( preg_match( '/^(?:none|0|\d*\.?\d+ 0(?: .*)?)$/', $shrink ) ) {
					return "$what is an item of a flex row and may not shrink";
				}
				continue;
			}
			if ( $grid && ! $free ) {
				return "$what is an item of a grid with no least width of 0";
			}
			if ( $flex || $grid ) {
				$align = self::winning( $css, $path, array( $flex ? 'align-self' : 'justify-self' ) );
				$align = in_array( $align, array( null, 'auto' ), true ) ? self::winning( $css, $around, array( $flex ? 'align-items' : 'justify-items' ) ) : $align;
				if ( ! in_array( $align, array( null, 'normal', 'stretch' ), true ) && ! $bounded ) {
					return "$what does not stretch, $align, and is not held to 100%";
				}
			}
			$fits = 'legend' === $at->tagName
				|| ( ! $flex && ! $grid && ( 1 === preg_match( '/^inline-(?:block|flex|grid)$|table/', $display ) || ! in_array( $css->value( $path, 'float' ), array( null, 'none' ), true ) ) )
				|| in_array( $css->value( $path, 'position' ), array( 'absolute', 'fixed' ), true )
				|| in_array( $width, array( 'fit-content', 'min-content', 'max-content' ), true );
			if ( $fits && ! $bounded ) {
				return "$what is as wide as what it holds and is not held to 100%";
			}
		}
		return null;
	}

	/**
	 * The words of a row action, and those of a step, break when they are longer than their whole
	 * line, and no shorter word does: both are words a product hands a helper, and neither is one of
	 * the three that stay whole. Nothing around them keeps them as wide as their longest word. On both
	 * sides of 782px, alone and beside wp-admin's rules (AGENTS.md rules 14 and 15. Decision 33).
	 *
	 * @dataProvider listed_words
	 *
	 * @param string $side  The side of 782px.
	 * @param string $what  a step or a row action.
	 * @param int    $count How many elements hold words of their own.
	 */
	public function test_words_in_a_list_break_only_when_longer_than_their_line( string $side, string $what, int $count ): void {
		self::$side = $side;
		Form::load();
		ob_start();
		Page::steps(
			array(
				'one'   => 'One',
				'two'   => 'Two',
				'three' => 'Three',
			),
			array( 'step' => 'two' )
		);
		$steps   = (string) ob_get_clean();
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
		$form    = new Form( 'a step' === $what ? $steps : $actions, 'moodring' );
		$scope   = self::contexts()['no scheme'][0];
		$read    = 0;
		foreach ( $form->elements() as $element ) {
			if ( ! self::has_words( $element ) || Form::is_hidden( $element ) || 'Done:' === Form::text( $element ) ) {
				continue;
			}
			++$read;
			foreach ( self::sheets() as $sheet => $css ) {
				$this->assertNull( self::why_words_break_wrongly( $css, self::path_to( $element, $scope ) ), "$what, $sheet" );
				$this->assertNull( self::why_it_stays_as_wide_as_its_longest_word( $css, $element, $scope ), "$what, $sheet" );
			}
		}
		$this->assertSame( $count, $read, $what );
	}

	/**
	 * Steps and row actions, on each side of 782px.
	 *
	 * @return array<string, array{0: string, 1: string, 2: int}>
	 */
	public static function listed_words(): array {
		$out = array();
		foreach ( self::sides() as $name => [ $side ] ) {
			$out[ "a step, $name" ]       = array( $side, 'a step', 3 );
			$out[ "a row action, $name" ] = array( $side, 'a row action', 2 );
		}
		return $out;
	}

	/**
	 * A text button's words in a cell break as a row action's do there: when they are longer than their
	 * whole line, and at no other time. It is every combination of WordPress's classes that is drawn as
	 * text, on a link and on a button element, beside the row actions of the same row, in every state,
	 * alone and beside the rules of wp-admin that reach a list table, on both sides of 782px. The two
	 * are the same box too, so neither can lose what makes a word break without the other. Read up to the
	 * cell, whose width a table with WordPress's fixed class decides, and not what it holds: in a table
	 * without it a long word widens the column (issue 6, "Settled after the tests", 1, and "Settled: a
	 * long row action label in a table with no fixed layout". Pull request 49, "Buttons in a cell".
	 * Decision 33. AGENTS.md rules 14 and 15).
	 *
	 * @dataProvider words_in_a_cell
	 *
	 * @param string $classes WordPress's classes, or the row actions'.
	 */
	public function test_a_text_buttons_words_in_a_cell_break_as_a_row_actions_do( string $classes ): void {
		$scope = ListTableScreen::scope( null );
		$wrong = array();
		$read  = 0;
		foreach ( ListTableScreen::VERSIONS as $version ) {
			$form   = ListTableScreen::table( $version );
			$action = $form->all( '//tbody/tr[1]//a[@class="moodring-row-actions__link"]' )[0];
			$words  = 'row actions' === $classes ? $form->all( '//tbody/tr[1]//a[contains(@class, "moodring-row-actions__link")]' ) : $form->all( '//tbody/tr[1]/td[contains(@class, "column-actions")]/*[@class="' . $classes . '"]' );
			$this->assertCount( 2, $words, 'Two row actions, or a link and a button element.' );
			foreach ( array( ListTableScreen::SMALL, ListTableScreen::WIDE ) as $side ) {
				foreach ( array( 'alone', $version ) as $beside ) {
					$css = ListTableScreen::sheet( $beside, $side );
					foreach ( $words as $element ) {
						$cell = $element->parentNode;
						while ( $cell instanceof DOMElement && ! in_array( $cell->tagName, array( 'td', 'th' ), true ) ) {
							$cell = $cell->parentNode;
						}
						$this->assertInstanceOf( DOMElement::class, $cell );
						foreach ( ListTableScreen::STATES as $states ) {
							$to   = static fn ( DOMElement $at ): array => ListTableScreen::path( $at, $scope, $element, $states );
							$what = "{$element->tagName}, $beside" . ( 'alone' === $beside ? '' : ", $side" );
							$why  = self::why_words_break_wrongly( $css, $to( $element ) ) ?? self::why_it_stays_as_wide_as_its_longest_word( $css, $element, $scope, $to, $cell );
							if ( null !== $why ) {
								$wrong[ $what ] = $why;
							}
							foreach ( array( array( 'display' ), array( 'max-inline-size', 'max-width' ), array( 'inline-size', 'width' ), array( 'overflow-wrap', 'word-wrap' ), array( 'align-content' ) ) as $names ) {
								$this->assertSame( self::winning( $css, ListTableScreen::path( $action, $scope, null, $states ), $names ), self::winning( $css, $to( $element ), $names ), "$what: {$names[0]}, as a row action's." );
							}
							++$read;
						}
					}
				}
			}
		}
		$this->assertSame( array(), $wrong, "The words of $classes in a cell do not break when they are longer than their line." );
		$this->assertSame( 2 * 2 * 2 * 2 * count( ListTableScreen::STATES ), $read );
	}

	/**
	 * The row actions, and each combination of WordPress's classes that is drawn as text in a cell.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function words_in_a_cell(): array {
		$out = array( 'row actions' => array( 'row actions' ) );
		foreach ( ListTableScreen::BUTTONS as $classes => $drawn ) {
			if ( str_ends_with( $drawn, 'text' ) ) {
				$out[ $classes ] = array( $classes );
			}
		}
		return $out;
	}

	/**
	 * Every word in a field row breaks when it is longer than its whole line, and no other word
	 * does: the label, the description, the error, the inherited words, the label of the box to
	 * inherit, and the labels of choices and pills. Read over every element of every row with words
	 * of its own, so a part nobody listed is held too, in every field type, with an error and
	 * without, with each control at rest, checked and disabled. Nothing around the words keeps them
	 * as wide as their longest word. On both sides of 782px, in every scheme and with none, alone,
	 * beside wp-admin's rules, and inside a product's element that breaks words anywhere (issue 27,
	 * "To test", 9. Issue 34, "Settled", 1, and "Settled after the build", 1. Decision 33).
	 *
	 * @dataProvider sides
	 *
	 * @param string $side The side of 782px.
	 */
	public function test_every_word_in_a_field_row_breaks_only_when_it_is_longer_than_its_line( string $side ): void {
		self::$side = $side;
		$product    = new Stylesheet( ".example-product { overflow-wrap: anywhere; word-break: normal; hyphens: manual; }\n" . (string) file_get_contents( self::root() . '/dist/mood-ring.css' ) );
		$reads      = self::sheets() + array( 'inside a product that breaks words' => self::SMALL === $side ? $product : $product->without_conditions() );
		$read       = array();
		foreach ( $reads as $sheet => $css ) {
			foreach ( self::contexts() as $where => [ $scope ] ) {
				array_splice( $scope, 2, 0, array( Stylesheet::node( 'div', array( 'example-product' ) ) ) );
				foreach ( self::markups() as $markup => $form ) {
					foreach ( $form->all( '//*[contains(concat(" ", normalize-space(@class), " "), " moodring-field ")]//*[not(self::select or self::option or self::textarea)]' ) as $element ) {
						if ( ! self::has_words( $element ) ) {
							continue;
						}
						$what = "$markup: {$element->tagName}." . implode( '.', self::classes( $element ) ) . ' "' . Form::text( $element ) . "\" in $where, $sheet, $side";
						$this->assertNull( self::why_words_break_wrongly( $css, self::path_to( $element, $scope ) ), "$what: a word longer than its line breaks, and no other." );
						$this->assertNull( self::why_it_stays_as_wide_as_its_longest_word( $css, $element, $scope ), "$what: nothing keeps it as wide as its longest word." );
						for ( $at = $element; $at instanceof DOMElement; $at = $at->parentNode ) {
							foreach ( array_intersect( self::classes( $at ), self::PARTS_WITH_WORDS ) as $part ) {
								$read[ $part ] = true;
							}
						}
					}
				}
				foreach ( self::controls_of( 'checkbox', 'radio', 'toggle', 'pill' ) as $control ) {
					foreach ( self::scenarios( $control ) as $state => $states ) {
						foreach ( self::labelled( $control ) as $element ) {
							$this->assertNull( self::why_words_break_wrongly( $css, self::path_to( $element, $scope, $control['control'], $states ) ), "{$control['name']}, $state, in $where, $sheet, $side: its label's words." );
						}
					}
				}
			}
		}
		$read = array_keys( $read );
		$want = self::PARTS_WITH_WORDS;
		sort( $read );
		sort( $want );
		$this->assertSame( $want, $read, 'Each part that shows words was read.' );
	}

	/**
	 * The elements with words of their own in a control's labels.
	 *
	 * @param array $control The control.
	 * @phpstan-param Control $control
	 * @return list<DOMElement>
	 */
	private static function labelled( array $control ): array {
		$out = array();
		foreach ( self::markups() as $form ) {
			if ( $form->document !== $control['control']->ownerDocument ) {
				continue;
			}
			foreach ( $form->labels_of( $control['control'] ) as $label ) {
				$out = array_merge( $out, array_values( array_filter( self::and_inside( $label ), static fn ( DOMElement $e ): bool => self::has_words( $e ) ) ) );
			}
		}
		return $out;
	}

	/**
	 * The readers above can fail: each way a box stretches, a word breaks or a long word is held
	 * whole is read, at its edge too.
	 */
	public function test_the_readers_of_stretching_margins_and_long_words_can_fail(): void {
		$css  = static fn ( string $text ): Stylesheet => new Stylesheet( $text );
		$path = array( Stylesheet::node( 'div', array( 'p' ) ), Stylesheet::node( 'input', array( 'a' ) ) );
		foreach ( array(
			'.p { display: flex; flex-direction: column; } .a { align-self: flex-start; }' => true,
			'.p { display: flex; flex-direction: column; align-items: flex-start; }' => true,
			'.p { display: flex; flex-direction: column; align-items: flex-start; } .a { align-self: stretch; }' => false,
			'.p { display: flex; flex-direction: column; }' => false,
			'.p { display: flex; flex-direction: column; } .a { align-self: normal; }' => false,
			'.p { display: flex; }'                        => true,
			'.p { display: flex; } .a { flex: 1; }'        => false,
			'.p { display: flex; } .a { flex-grow: 0.5; }' => false,
			'.p { display: flex; } .a { flex: 0 0 auto; }' => true,
			'.p { display: grid; }'                        => false,
			'.p { display: grid; justify-items: start; }'  => true,
			'.a { min-inline-size: 48px; inline-size: 48px; }' => true,
			'.a { min-inline-size: 48px; inline-size: 49px; }' => false,
			'.a { min-inline-size: 48px; width: 100%; }'   => false,
		) as $text => $holds ) {
			$this->assertSame( $holds, ! is_string( self::why_it_stretches( $css( $text ), $path, true ) ), $text );
		}
		$this->assertNotNull( self::why_it_stretches( $css( '.p { display: flex; }' ), $path, false ), 'An item of a row stretches to its height.' );

		$this->assertSame( array( '1px', '2px', '3px', '2px' ), array_values( self::margins( $css( '.a { margin: 1px 2px 3px; }' ), $path ) ) );
		$this->assertSame( array( '1px', '0', '0', '4px' ), array_values( self::margins( $css( '.a { margin: 1px; margin-block-end: 0; margin-inline: 4px 0; }' ), $path ) ) );

		foreach ( array(
			'.a { overflow-wrap: break-word; }' => true,
			'.p { overflow-wrap: break-word; }' => true,
			'.a { word-wrap: break-word; }'     => true,
			'.a { overflow-wrap: anywhere; }'   => false,
			'.a { overflow-wrap: normal; } .p { overflow-wrap: break-word; }' => false,
			'.a { overflow-wrap: break-word; word-wrap: anywhere; }' => false,
			'.a { overflow-wrap: break-word; word-break: break-all; }' => false,
			'.a { overflow-wrap: break-word; line-break: anywhere; }' => false,
			'.a { overflow-wrap: break-word; hyphens: auto; }' => false,
			'.p { white-space: nowrap; } .a { overflow-wrap: break-word; }' => false,
			'.p { text-wrap: nowrap; } .a { overflow-wrap: break-word; }' => false,
			'.q { overflow-wrap: break-word; }' => false,
		) as $text => $holds ) {
			$this->assertSame( $holds, ! is_string( self::why_words_break_wrongly( $css( $text ), $path ) ), $text );
		}

		$form = new Form( '<fieldset class="f"><legend class="l">Words</legend><div class="r"><label class="i">Words</label></div></fieldset>', 'moodring' );
		$fine = '.f { min-inline-size: 0; } .l { max-inline-size: 100%; } ';
		foreach ( array(
			'l' => array(
				$fine                           => true,
				'.l { max-inline-size: 100%; }' => false,
				'.f { min-inline-size: 0; }'    => false,
				'.f { min-inline-size: 0; } .l { max-inline-size: 101%; }' => false,
				'.f { min-inline-size: 0; } .l { width: 100%; }' => true,
			),
			'i' => array(
				$fine                                   => true,
				$fine . '.r { display: flex; }'         => false,
				$fine . '.r { display: flex; } .i { min-inline-size: 0; }' => true,
				$fine . '.r { display: flex; } .i { min-inline-size: 0; flex-shrink: 0; }' => false,
				$fine . '.r { display: flex; } .i { min-inline-size: 0; flex: none; }' => false,
				$fine . '.r { display: flex; } .i { max-inline-size: 100%; }' => false,
				$fine . '.r { display: flex; flex-wrap: wrap; } .i { max-inline-size: 100%; }' => true,
				$fine . '.r { display: flex; flex-wrap: nowrap; } .i { max-inline-size: 100%; }' => false,
				$fine . '.r { display: flex; flex-direction: column; }' => true,
				$fine . '.r { display: flex; flex-direction: column; align-items: flex-start; }' => false,
				$fine . '.r { display: flex; flex-direction: column; } .i { align-self: start; max-width: 100%; }' => true,
				$fine . '.r { display: grid; }'         => false,
				$fine . '.r { display: grid; } .i { min-width: 0; }' => true,
				$fine . '.i { display: inline-flex; }'  => false,
				$fine . '.i { display: inline-flex; max-inline-size: 100%; }' => false,
				$fine . '.i { display: inline-block; max-inline-size: 100%; }' => true,
				$fine . '.i { display: inline-block; }' => false,
				$fine . '.i { display: flex; }'         => false,
				$fine . '.i { display: grid; }'         => false,
				$fine . '.i { display: flex; flex-direction: column; }' => true,
				$fine . '.i { display: flex; overflow-wrap: anywhere; }' => true,
				$fine . '.r { float: left; }'           => false,
			),
		) as $class => $cases ) {
			$element = $form->all( "//*[@class='$class']" )[0];
			foreach ( $cases as $text => $holds ) {
				$this->assertSame( $holds, ! is_string( self::why_it_stays_as_wide_as_its_longest_word( $css( $text ), $element, array() ) ), "$class: $text" );
			}
		}

		$both = $css( '.a { display: block; } @media screen and (max-width: 782px) { .a { display: flex; } }' );
		$this->assertSame( array( 'flex', 'block' ), array( $both->value( $path, 'display' ), $both->without_conditions()->value( $path, 'display' ) ) );
		$this->assertSame( array( array( self::SMALL ), array( self::WIDE ) ), array_values( self::sides() ) );
		self::$side = self::WIDE;
		$wide       = self::dist();
		self::$side = self::SMALL;
		$this->assertNotSame( $wide, self::dist(), 'The two sides are two stylesheets.' );
		$this->assertGreaterThan( count( $wide->rules ), count( self::dist()->rules ), 'The condition holds rules, which apply on one side alone.' );
	}
}
