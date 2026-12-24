<?php
/**
 * The parts of a screen that are not fields.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

use InvalidArgumentException;

/**
 * Draws a page: its scope, the header, the tabs, sections, notices, badges, buttons and the status
 * table.
 *
 * Every helper prints, and escapes all it prints, but those whose names begin with `get`, which
 * return it for a list table's cell: `get_badge()` what `badge()` prints, `get_button()` what
 * `button()` prints, and `get_row_actions()`. On a screen the product has marked:
 *
 *     use MoodRing\V1\Page;
 *
 *     Page::draw(
 *         array( 'scheme' => 'example' ),
 *         static function () use ( $schema, $tab ): void {
 *             Page::header(
 *                 array(
 *                     'title'   => 'Example',
 *                     'logo'    => plugins_url( 'logo.svg', __FILE__ ),
 *                     'version' => '1.4.0',
 *                 )
 *             );
 *             Page::tabs( $schema, array( 'url' => admin_url( 'admin.php?page=example' ), 'tab' => $tab ) );
 *             Page::notice( 'success', 'Settings saved.', array( 'dismissible' => true ) );
 *             // The product's form, with the native renderer's sections in it.
 *         }
 *     );
 *
 * A status is one of `success`, `info`, `warning` and `error`. Any other is refused.
 *
 * Words are blank when they are empty or hold only white space, a no-break space included, and
 * blank words count as none.
 */
final class Page {

	/**
	 * A button's styles, in the names of the Components table of the spec (settled on issue 57 of
	 * the mood-ring repository).
	 */
	private const BUTTON_STYLES = array( 'primary', 'secondary', 'destructive', 'link' );

	/**
	 * Draws the page: Mood Ring's scope, which names the scheme, around what `$content` prints.
	 *
	 * Arguments, each optional:
	 *
	 * - `scheme` (string): the scheme's name, set as `data-moodring` on the scope. Every plain
	 *   scope inside the page takes it. A page with no name, or one that is not a string, takes
	 *   the neutral gray scheme.
	 *
	 * @param array<string,mixed> $args    As above.
	 * @param callable            $content Prints the page's content.
	 */
	public static function draw( array $args, callable $content ): void {
		$scheme = isset( $args['scheme'] ) && is_string( $args['scheme'] ) ? $args['scheme'] : '';

		echo '<div class="moodring"' . ( '' !== $scheme ? ' data-moodring="' . esc_attr( $scheme ) . '"' : '' ) . '><div class="moodring-page">';
		$content();
		echo '</div></div>';
	}

	/**
	 * Draws the page's header: the product's logo, the page's title and the product's version.
	 *
	 * Arguments:
	 *
	 * - `title` (string): required. The page's one `h1`.
	 * - `logo` (string): the address of an image the product supplies, drawn no taller than 48
	 *   pixels. None when left out.
	 * - `logo_alt` (string): the logo's alternative text. Empty when left out, so the logo is
	 *   decorative beside the title. Give it when the logo says something the title does not.
	 * - `version` (string): the product's version, drawn as "Version 1.4.0". None when left out
	 *   or blank.
	 *
	 * @param array<string,mixed> $args As above.
	 * @throws InvalidArgumentException When `title` is missing or blank.
	 */
	public static function header( array $args ): void {
		$title = self::words( $args, 'title' );

		if ( '' === $title ) {
			throw new InvalidArgumentException( 'The header needs a "title".' );
		}

		$logo    = esc_url( self::words( $args, 'logo' ) );
		$version = self::words( $args, 'version' );

		$html = '<header class="moodring-header">';

		if ( '' !== $logo ) {
			$html .= '<img class="moodring-header__logo" src="' . $logo . '" alt="' . esc_attr( self::words( $args, 'logo_alt' ) ) . '">';
		}

		$html .= '<h1 class="moodring-header__title">' . esc_html( $title ) . '</h1>';

		if ( '' !== $version ) {
			$html .= '<p class="moodring-header__version">' . esc_html( sprintf( I18n::text( 'Version %s' ), $version ) ) . '</p>';
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped as it is built.
		echo $html . '</header>';
	}

	/**
	 * Draws the tabs: a link to each tab's own form, the current one marked for assistive
	 * technology with `aria-current="page"` as well as by its look.
	 *
	 * The tabs are a schema's, or a list of id to label for tabs that hold no form, such as
	 * `array( 'general' => 'General', 'status' => 'Status' )`. A schema's `tabs()` is such a list.
	 * An id starts with a lowercase letter and holds only lowercase letters, digits, hyphens and
	 * underscores, and a label is words, as a schema's tabs are. Nothing is drawn for a schema
	 * without tabs or an empty list.
	 *
	 * Arguments:
	 *
	 * - `url` (string): required. The page's address. Each link adds its tab to it.
	 * - `tab` (string): the current tab. The first when empty or unknown, as the native renderer
	 *   draws it.
	 * - `key` (string): the query argument that names the tab. `tab` when left out. Letters,
	 *   digits, hyphens and underscores.
	 * - `label` (string): the accessible name of the tabs' navigation, such as "Settings
	 *   sections". None when left out or blank.
	 *
	 * @param Schema|array<array-key,mixed> $tabs The tabs.
	 * @param array<string,mixed>           $args As above.
	 * @throws InvalidArgumentException When `url` is missing or blank, `key` has another form, or
	 *                                  a tab in the list has an id or a label of another form.
	 */
	public static function tabs( Schema|array $tabs, array $args ): void {
		$url = self::words( $args, 'url' );

		if ( '' === $url ) {
			throw new InvalidArgumentException( 'The tabs need a "url".' );
		}

		$key = $args['key'] ?? 'tab';

		if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_-]+$/D', $key ) ) {
			throw new InvalidArgumentException( '"key" must hold only letters, digits, hyphens and underscores.' );
		}

		$tabs = $tabs instanceof Schema ? $tabs->tabs() : self::tab_list( $tabs );

		if ( array() === $tabs ) {
			return;
		}

		$current = self::words( $args, 'tab' );
		$current = isset( $tabs[ $current ] ) ? $current : (string) array_key_first( $tabs );
		$label   = self::words( $args, 'label' );

		$html = '<nav class="moodring-tabs"' . ( '' !== $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' ) . '><ul class="moodring-tabs__list">';

		foreach ( $tabs as $id => $tab_label ) {
			$is_current = $id === $current;
			$html      .= '<li class="moodring-tabs__item">'
				. '<a class="moodring-tabs__link' . ( $is_current ? ' is-current' : '' ) . '" href="' . esc_url( add_query_arg( $key, $id, $url ) ) . '"' . ( $is_current ? ' aria-current="page"' : '' ) . '>'
				. esc_html( $tab_label )
				. '</a></li>';
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped as it is built.
		echo $html . '</ul></nav>';
	}

	/**
	 * Draws a section around what `$content` prints, as the native renderer draws a schema's.
	 *
	 * A section with a title has a header band that holds the title and the description: a tint
	 * of the scheme's first support family with dark words, and a rule along its top in the same
	 * family at step 600. A section with no title has no band.
	 *
	 * Arguments, each optional:
	 *
	 * - `title` (string): the section's title, an `h2` that names the section. A blank title
	 *   is no title.
	 * - `description` (string): words under the title. None when blank.
	 *
	 * @param array<string,mixed> $args    As above.
	 * @param callable            $content Prints the section's content.
	 */
	public static function section( array $args, callable $content ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup escapes every part as it builds it.
		echo Markup::section_start( '', self::words( $args, 'title' ), self::words( $args, 'description' ) );
		$content();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup holds no outside value here.
		echo Markup::section_end();
	}

	/**
	 * Draws a notice: the status's icon, the status in words for assistive technology, and the
	 * message.
	 *
	 * Arguments, each optional:
	 *
	 * - `dismissible` (bool): whether WordPress's own close button is added to it. The notice then
	 *   carries WordPress's `notice`, `is-dismissible` and `inline` classes, which WordPress's
	 *   script looks for. `inline` keeps the notice where it is drawn.
	 *
	 * A blank message draws nothing, since a message may come from data. The status is still
	 * checked.
	 *
	 * @param string              $status  The status.
	 * @param string              $message The message.
	 * @param array<string,mixed> $args    As above.
	 * @throws InvalidArgumentException When the status is not one of the four.
	 */
	public static function notice( string $status, string $message, array $args = array() ): void {
		self::status( $status );

		if ( Markup::blank( $message ) ) {
			return;
		}

		$words = array(
			'success' => I18n::text( 'Success:' ),
			'info'    => I18n::text( 'Information:' ),
			'warning' => I18n::text( 'Warning:' ),
			'error'   => I18n::text( 'Error:' ),
		);

		$classes = 'moodring-notice moodring-notice--' . $status . ( ! empty( $args['dismissible'] ) ? ' notice is-dismissible inline' : '' );

		$html = '<div class="' . esc_attr( $classes ) . '">'
			. Markup::icon( $status, 'moodring-notice__icon', 20 )
			. '<p class="moodring-notice__message">'
			. '<span class="moodring-notice__status">' . esc_html( $words[ $status ] ) . '</span> '
			. '<span class="moodring-notice__text">' . esc_html( $message ) . '</span>'
			. '</p></div>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped as it is built.
		echo $html;
	}

	/**
	 * Draws a badge: the status's icon and the product's words, on the status color.
	 *
	 * Blank words draw nothing, since they may come from data. The status is still checked.
	 *
	 * @param string $status The status.
	 * @param string $text   The words, such as "Published".
	 * @throws InvalidArgumentException When the status is not one of the four.
	 */
	public static function badge( string $status, string $text ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_badge() escapes every part.
		echo self::get_badge( $status, $text );
	}

	/**
	 * Returns what `badge()` prints, escaped, for a list table's cell: an empty string when the
	 * words are blank.
	 *
	 * @param string $status The status.
	 * @param string $text   The words.
	 * @throws InvalidArgumentException When the status is not one of the four.
	 */
	public static function get_badge( string $status, string $text ): string {
		self::status( $status );

		if ( Markup::blank( $text ) ) {
			return '';
		}

		return Markup::badge( $status, $text );
	}

	/**
	 * Draws the status table: one row for each check, with its label, its status as a badge that
	 * names it in words, its value and a note.
	 *
	 * Each row is an array:
	 *
	 * - `label` (string): what was checked.
	 * - `status` (string): the status. The badge says "Good", "Information", "Warning" or "Error".
	 * - `value` (string): what was found.
	 * - `note` (string): an explanation or a fix. None when left out or blank.
	 *
	 * Words that are blank or not a string are drawn as none. A table with no rows draws nothing.
	 *
	 * @param array<array-key,mixed> $rows The rows, in order.
	 * @throws InvalidArgumentException When a row is not an array, or its status is not one of the four.
	 */
	public static function status_table( array $rows ): void {
		if ( array() === $rows ) {
			return;
		}

		$words = array(
			'success' => I18n::text( 'Good' ),
			'info'    => I18n::text( 'Information' ),
			'warning' => I18n::text( 'Warning' ),
			'error'   => I18n::text( 'Error' ),
		);

		$html = '<table class="moodring-status-table"><tbody class="moodring-status-table__body">';

		$first = true;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				throw new InvalidArgumentException( 'Each row of the status table must be an array.' );
			}

			$status = isset( $row['status'] ) && is_string( $row['status'] ) ? $row['status'] : '';
			self::status( $status );

			$note = self::words( $row, 'note' );

			$html .= '<tr class="moodring-status-table__row' . ( $first ? ' moodring-status-table__row--first' : '' ) . '">'
				. '<th class="moodring-status-table__cell moodring-status-table__label" scope="row">' . esc_html( self::words( $row, 'label' ) ) . '</th>'
				. '<td class="moodring-status-table__cell moodring-status-table__status">' . Markup::badge( $status, $words[ $status ], 'moodring-status-table__word' ) . '</td>'
				. '<td class="moodring-status-table__cell moodring-status-table__detail">'
				. '<p class="moodring-status-table__value">' . esc_html( self::words( $row, 'value' ) ) . '</p>'
				. ( '' !== $note ? '<p class="moodring-status-table__note">' . esc_html( $note ) . '</p>' : '' )
				. '</td></tr>';
			$first = false;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped as it is built.
		echo $html . '</tbody></table>';
	}

	/**
	 * Draws the list table's skin around what `$content` prints: a product's own list table,
	 * which extends WordPress's `WP_List_Table`, with its views, search box and form.
	 *
	 * Mood Ring does not replace WordPress's list table class. The skin styles what WordPress
	 * prints for a list table, and applies only inside this wrapper. Row actions and badges in a
	 * cell come from `get_row_actions()` and `get_badge()`.
	 *
	 *     Page::list_table(
	 *         array(),
	 *         static function () use ( $table ): void {
	 *             $table->views();
	 *             echo '<form method="get">';
	 *             $table->search_box( 'Search', 'item' );
	 *             $table->display();
	 *             echo '</form>';
	 *         }
	 *     );
	 *
	 * @param array<string,mixed> $args    No argument is defined yet. Kept so that every helper
	 *                                     that wraps content takes its arguments first.
	 * @param callable            $content Prints the list table and what goes with it.
	 */
	public static function list_table( array $args, callable $content ): void {
		unset( $args );

		echo '<div class="moodring-list-table">';
		$content();
		echo '</div>';
	}

	/**
	 * Returns a row's actions, escaped, for a list table's cell: a link for each action, always
	 * shown. An empty string when no action is given, and when every one is left out for its
	 * address (see `url`).
	 *
	 * A column method of the product's list table appends them to the cell:
	 *
	 *     protected function column_title( $item ): string {
	 *         return esc_html( $item->title ) . Page::get_row_actions(
	 *             array(
	 *                 'edit'  => array( 'label' => 'Edit', 'url' => $edit_url ),
	 *                 'trash' => array(
	 *                     'label'           => 'Trash',
	 *                     'url'             => $trash_url,
	 *                     'destructive'     => true,
	 *                     'accessible_name' => sprintf( 'Trash "%s"', $item->title ),
	 *                 ),
	 *             )
	 *         );
	 *     }
	 *
	 * Each action is an array:
	 *
	 * - `label` (string): required. The link's words.
	 * - `url` (string, null or false): required: the key must be there. Where the link goes. An
	 *   action whose `url` is null, false or a blank string is left out, and so is one whose
	 *   address `esc_url()` empties, and nothing throws, because an address may come from data.
	 *   WordPress's own functions return the first three for a person with nowhere to go:
	 *   `get_edit_post_link()` returns null for a person who may not edit, `get_edit_user_link()`
	 *   an empty string, and `get_permalink()` false for a post that is gone. WordPress empties
	 *   an address whose scheme it does not allow, such as `javascript:void(0)`, and it empties
	 *   `?page=events&from=10:30`, for the colon in its query. It keeps that one with the colon
	 *   encoded, as `%3A`, and as a full address, as `admin_url()` returns.
	 * - `destructive` (bool): whether the action destroys something, such as Delete or Trash. It
	 *   is then drawn in the error red.
	 * - `accessible_name` (string): the link's accessible name, where the label alone does not
	 *   say which row it acts on, such as `Trash "Summer fair"`. None when left out, blank or not
	 *   a string, and the label names the link. An accessible name holds the words of its label,
	 *   as WCAG 2.5.3 asks, so that a person who speaks the label they see reaches the link. This
	 *   helper does not check that it does.
	 *
	 * The keys are not printed. They let a product remove an action by its key. A key of an
	 * action that is not listed here is ignored, and so is `name`, which named the link before
	 * the first release.
	 *
	 * @param array<array-key,mixed> $actions The actions, in order.
	 * @throws InvalidArgumentException When an action is not an array, its `label` is missing,
	 *                                  blank or not a string, it has no `url`, or its `url` is
	 *                                  anything but a string, null or false.
	 */
	public static function get_row_actions( array $actions ): string {
		$items = '';

		foreach ( $actions as $key => $action ) {
			if ( ! is_array( $action ) ) {
				throw new InvalidArgumentException( sprintf( 'Row action "%s" must be an array.', esc_html( (string) $key ) ) );
			}

			$label = self::words( $action, 'label' );

			if ( '' === $label ) {
				throw new InvalidArgumentException( sprintf( 'Row action "%s" needs a "label".', esc_html( (string) $key ) ) );
			}

			if ( ! array_key_exists( 'url', $action ) ) {
				throw new InvalidArgumentException( sprintf( 'Row action "%s" needs a "url".', esc_html( (string) $key ) ) );
			}

			$href = self::address( $action['url'], sprintf( 'Row action "%s"\'s', esc_html( (string) $key ) ) );

			// The address may come from data, so it never throws, and a link to nowhere is not drawn
			// (settled on issue 6 of the mood-ring repository, "Settled after the review of #49", and
			// on issue 57, "Answers", 3).
			if ( '' === $href ) {
				continue;
			}

			$name   = self::words( $action, 'accessible_name' );
			$items .= '<li class="moodring-row-actions__item">'
				. '<a class="moodring-row-actions__link' . ( ! empty( $action['destructive'] ) ? ' moodring-row-actions__link--destructive' : '' ) . '" href="' . $href . '"' . ( '' !== $name ? ' aria-label="' . esc_attr( $name ) . '"' : '' ) . '>'
				. esc_html( $label )
				. '</a></li>';
		}

		// role="list" for the same reason as the steps' list: see steps().
		return '' === $items ? '' : '<ul class="moodring-row-actions" role="list">' . $items . '</ul>';
	}

	/**
	 * Draws a button: a `button` element for the product's own form, or a link that looks like a
	 * button when it is given a `url`.
	 *
	 * A Save button in the product's form, and a link beside it:
	 *
	 *     Page::button( array( 'label' => 'Save changes', 'style' => 'primary' ) );
	 *     Page::button( array( 'label' => 'Back to the list', 'style' => 'link', 'url' => $list_url ) );
	 *
	 * Arguments:
	 *
	 * - `label` (string): required. The button's words.
	 * - `style` (string): `primary`, `secondary`, `destructive` or `link`. `secondary` when left
	 *   out. A destructive button is drawn in the error red, and a `link` one as underlined words.
	 * - `url` (string, null or false): where a link goes. With this key the helper draws a link
	 *   or nothing, and never a `button` element, and without it a `button` element. A link
	 *   whose `url` is null, false or a blank string is not drawn, and neither is one whose
	 *   address `esc_url()` empties, and nothing throws, because an address may come from data.
	 *   `get_row_actions()` says which addresses those are.
	 * - `accessible_name` (string): the button's accessible name, where the label alone does not
	 *   say what it acts on, such as `Approve "Summer fair"`. None when left out, blank or not a
	 *   string, and the label names the button. An accessible name holds the words of its label,
	 *   as WCAG 2.5.3 asks. This helper does not check that it does.
	 *
	 * For a `button` element alone. Beside `url` each of these throws for being there, whatever
	 * its value:
	 *
	 * - `type` (string): `submit` or `button`. `submit` when left out.
	 * - `name` (string) and `value` (string): the pair the form sends for the button that was
	 *   pressed, so that a form with two buttons can tell which one it was. `name` is not blank.
	 *   `value` may be empty, is not trimmed, and needs `name`. With `name` alone the form sends
	 *   it with an empty value. Each is printed through `esc_attr()`.
	 * - `disabled` (bool): whether the button is drawn disabled. A link has no such state.
	 *
	 * A key that is in the arguments is given, whatever its value, so `'style' => null` is refused
	 * as any other wrong style is. A key that is not listed here is ignored.
	 *
	 * @param array<array-key,mixed> $args As above.
	 * @throws InvalidArgumentException When `label` is missing, blank or not a string, when
	 *                                  `style` or `type` is not one of its values, when `url` is
	 *                                  anything but a string, null or false, when `name` is blank
	 *                                  or not a string, when `value` is not a string or has no
	 *                                  `name`, and when `type`, `name`, `value` or `disabled` is
	 *                                  beside `url`.
	 */
	public static function button( array $args ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_button() escapes every part.
		echo self::get_button( $args );
	}

	/**
	 * Returns what `button()` prints, escaped, for a list table's cell: an empty string when the
	 * button is a link with nowhere to go.
	 *
	 * The arguments are checked before the address is looked at, so a wrong argument beside an
	 * address with nowhere to go still throws.
	 *
	 * @param array<array-key,mixed> $args As `button()` takes them.
	 * @throws InvalidArgumentException As `button()` does.
	 */
	public static function get_button( array $args ): string {
		$label = self::words( $args, 'label' );

		if ( '' === $label ) {
			throw new InvalidArgumentException( 'A button needs a "label".' );
		}

		$style = array_key_exists( 'style', $args ) ? $args['style'] : 'secondary';

		if ( ! is_string( $style ) || ! in_array( $style, self::BUTTON_STYLES, true ) ) {
			throw new InvalidArgumentException( 'A button\'s "style" is one of "primary", "secondary", "destructive" and "link".' );
		}

		$name  = self::words( $args, 'accessible_name' );
		$class = ' class="moodring-button moodring-button--' . esc_attr( $style ) . '"';
		$aria  = '' !== $name ? ' aria-label="' . esc_attr( $name ) . '"' : '';
		// The words have an element of their own, so that a rule can reach them apart from the button
		// (issue 57 of the mood-ring repository, "Answers": a word longer than its line).
		$words = '<span class="moodring-button__label">' . esc_html( $label ) . '</span>';

		// With the key, a link or nothing: a link whose address came out empty is never drawn as a
		// button that submits the form around it (issue 57, "Answers", 3).
		if ( array_key_exists( 'url', $args ) ) {
			foreach ( array( 'type', 'name', 'value', 'disabled' ) as $key ) {
				if ( array_key_exists( $key, $args ) ) {
					throw new InvalidArgumentException( sprintf( 'A button with a "url" is a link, and takes no "%s".', esc_html( $key ) ) );
				}
			}

			$href = self::address( $args['url'], 'A button\'s' );

			return '' === $href ? '' : '<a' . $class . ' href="' . $href . '"' . $aria . '>' . $words . '</a>';
		}

		$type = array_key_exists( 'type', $args ) ? $args['type'] : 'submit';

		if ( 'submit' !== $type && 'button' !== $type ) {
			throw new InvalidArgumentException( 'A button\'s "type" is "submit" or "button".' );
		}

		$sent = '';

		if ( array_key_exists( 'name', $args ) ) {
			if ( ! is_string( $args['name'] ) || Markup::blank( $args['name'] ) ) {
				throw new InvalidArgumentException( 'A button\'s "name" is a string that is not blank: the name the form sends for it.' );
			}

			$sent = ' name="' . esc_attr( $args['name'] ) . '"';
		}

		if ( array_key_exists( 'value', $args ) ) {
			if ( '' === $sent ) {
				throw new InvalidArgumentException( 'A button\'s "value" needs a "name" to be sent under.' );
			}

			if ( ! is_string( $args['value'] ) ) {
				throw new InvalidArgumentException( 'A button\'s "value" is a string.' );
			}

			$sent .= ' value="' . esc_attr( $args['value'] ) . '"';
		}

		return '<button type="' . esc_attr( $type ) . '"' . $class . $sent . ( ! empty( $args['disabled'] ) ? ' disabled' : '' ) . $aria . '>' . $words . '</button>';
	}

	/**
	 * Draws a wizard's steps: each step's number and label, in order. The steps before the
	 * current one are done, and the steps after it are still to come.
	 *
	 * The current step is marked for assistive technology with `aria-current="step"`, as well as
	 * by its look. A done step shows a check mark in place of its number, and its label starts
	 * with "Done:" for assistive technology. The steps are not links.
	 *
	 * The steps are a schema's tabs, or a list of id to label, such as
	 * `array( 'details' => 'Details', 'payment' => 'Payment' )`, held to the rules for a list of
	 * tabs: an id starts with a lowercase letter and holds only lowercase letters, digits,
	 * hyphens and underscores, and a label is words. Nothing is drawn for a schema without tabs
	 * or an empty list.
	 *
	 * Arguments, each optional:
	 *
	 * - `step` (string): the current step. When it is empty or names no step, the first step is
	 *   current and none is done.
	 * - `label` (string): the accessible name of the steps' list, such as "Setup steps". None
	 *   when left out or blank.
	 *
	 * @param Schema|array<array-key,mixed> $steps The steps.
	 * @param array<string,mixed>           $args  As above.
	 * @throws InvalidArgumentException When a step in the list has an id or a label of another
	 *                                  form.
	 */
	public static function steps( Schema|array $steps, array $args ): void {
		$steps = $steps instanceof Schema ? $steps->tabs() : self::tab_list( $steps, 'Step' );

		if ( array() === $steps ) {
			return;
		}

		$current = self::words( $args, 'step' );
		$current = isset( $steps[ $current ] ) ? $current : (string) array_key_first( $steps );
		$label   = self::words( $args, 'label' );
		$state   = 'done';
		$number  = 0;

		// role="list" keeps the list's semantics where a browser drops them from a list drawn
		// with no markers.
		$html = '<ol class="moodring-steps" role="list"' . ( '' !== $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' ) . '>';

		foreach ( $steps as $id => $step_label ) {
			++$number;

			if ( $id === $current ) {
				$state = 'current';
			}

			$html .= '<li class="moodring-steps__step' . ( 'done' === $state ? ' is-done' : ( 'current' === $state ? ' is-current' : '' ) ) . '"' . ( 'current' === $state ? ' aria-current="step"' : '' ) . '>'
				. '<span class="moodring-steps__marker" aria-hidden="true">'
				. ( 'done' === $state ? Markup::check( 'moodring-steps__check', 16 ) : '<span class="moodring-steps__number">' . $number . '</span>' )
				. '</span>'
				. '<span class="moodring-steps__label">'
				. ( 'done' === $state ? '<span class="moodring-steps__status">' . esc_html( I18n::text( 'Done:' ) ) . '</span> ' : '' )
				. '<span class="moodring-steps__text">' . esc_html( $step_label ) . '</span>'
				. '</span></li>';

			if ( 'current' === $state ) {
				$state = 'to-come';
			}
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped as it is built.
		echo $html . '</ol>';
	}

	/**
	 * Checks a status.
	 *
	 * @param string $status The status.
	 * @throws InvalidArgumentException When it is not one of the four.
	 */
	private static function status( string $status ): void {
		if ( ! in_array( $status, Markup::STATUSES, true ) ) {
			throw new InvalidArgumentException( sprintf( 'A status is one of "success", "info", "warning" and "error", not "%s".', esc_html( $status ) ) );
		}
	}

	/**
	 * Checks a list of tabs or of a wizard's steps: id to label.
	 *
	 * @param array<array-key,mixed> $tabs The list.
	 * @param string                 $noun What each item is, for the message: "Tab" or "Step".
	 * @return array<string,string>
	 * @throws InvalidArgumentException When an id or a label has another form.
	 */
	private static function tab_list( array $tabs, string $noun = 'Tab' ): array {
		$out = array();

		foreach ( $tabs as $id => $label ) {
			$id = (string) $id;

			if ( ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $id ) ) {
				throw new InvalidArgumentException( sprintf( '%s id "%s" must start with a lowercase letter and hold only lowercase letters, digits, hyphens and underscores.', esc_html( $noun ), esc_html( $id ) ) );
			}

			if ( ! is_string( $label ) || Markup::blank( $label ) ) {
				throw new InvalidArgumentException( sprintf( '%s "%s" needs a label.', esc_html( $noun ), esc_html( $id ) ) );
			}

			$out[ $id ] = $label;
		}

		return $out;
	}

	/**
	 * Reads the address of a link, escaped. '' when the link has nowhere to go: the address is
	 * null, false or a blank string, as WordPress's own functions return for a person who may not
	 * follow a link, or `esc_url()` empties it. Such an address may come from data, so it never
	 * throws (settled on issue 57 of the mood-ring repository, "Answers", 3).
	 *
	 * @param mixed  $url   The address, as it was given.
	 * @param string $whose Whose it is, for the message, escaped: "A button's".
	 * @throws InvalidArgumentException When it is anything but a string, null or false.
	 */
	private static function address( mixed $url, string $whose ): string {
		if ( null === $url || false === $url ) {
			return '';
		}

		if ( ! is_string( $url ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The caller escapes what it puts in it.
			throw new InvalidArgumentException( sprintf( '%s "url" is a string, or null or false for a link with nowhere to go.', $whose ) );
		}

		return Markup::blank( $url ) ? '' : esc_url( $url );
	}

	/**
	 * Reads an argument that holds words. '' when it is missing, not a string or blank. Other
	 * words are kept as they were given.
	 *
	 * @param array<array-key,mixed> $args The arguments.
	 * @param string                 $key  The argument.
	 */
	private static function words( array $args, string $key ): string {
		return isset( $args[ $key ] ) && is_string( $args[ $key ] ) && ! Markup::blank( $args[ $key ] ) ? $args[ $key ] : '';
	}
}
