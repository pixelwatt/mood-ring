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
 * Draws a page: its scope, the header, the tabs, sections, notices, badges and the status table.
 *
 * Every helper prints, and escapes all it prints. `get_badge()` returns what `badge()` prints,
 * for a list table's cell. On a screen the product has marked:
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
	 *                     'label'       => 'Trash',
	 *                     'url'         => $trash_url,
	 *                     'destructive' => true,
	 *                     'name'        => sprintf( 'Trash "%s"', $item->title ),
	 *                 ),
	 *             )
	 *         );
	 *     }
	 *
	 * Each action is an array:
	 *
	 * - `label` (string): required. The link's words.
	 * - `url` (string): required. Where the link goes. An action whose address `esc_url()` empties
	 *   is left out, and nothing throws, because such an address may come from data. WordPress
	 *   empties one whose scheme it does not allow, such as `javascript:void(0)`, and it empties
	 *   `?page=events&from=10:30`, for the colon in its query. It keeps that one with the colon
	 *   encoded, as `%3A`, and as a full address, as `admin_url()` returns.
	 * - `destructive` (bool): whether the action destroys something, such as Delete or Trash. It
	 *   is then drawn in the error red.
	 * - `name` (string): the link's accessible name, where the label alone does not say which
	 *   row it acts on, such as `Trash "Summer fair"`. None when left out, blank or not a string,
	 *   and the label names the link. A name holds the words of its label, as WCAG 2.5.3 asks, so
	 *   that a person who speaks the label they see reaches the link. This helper does not check
	 *   that it does.
	 *
	 * The keys are not printed. They let a product remove an action by its key.
	 *
	 * @param array<array-key,mixed> $actions The actions, in order.
	 * @throws InvalidArgumentException When an action is not an array, or its `label` or `url` is
	 *                                  missing, blank or not a string.
	 */
	public static function get_row_actions( array $actions ): string {
		$items = '';

		foreach ( $actions as $key => $action ) {
			if ( ! is_array( $action ) ) {
				throw new InvalidArgumentException( sprintf( 'Row action "%s" must be an array.', esc_html( (string) $key ) ) );
			}

			$label = self::words( $action, 'label' );
			$url   = self::words( $action, 'url' );

			if ( '' === $label ) {
				throw new InvalidArgumentException( sprintf( 'Row action "%s" needs a "label".', esc_html( (string) $key ) ) );
			}

			if ( '' === $url ) {
				throw new InvalidArgumentException( sprintf( 'Row action "%s" needs a "url".', esc_html( (string) $key ) ) );
			}

			$href = esc_url( $url );

			// The address may come from data, so it never throws, and a link to nowhere is not drawn
			// (settled on issue 6 of the mood-ring repository, "Settled after the review of #49").
			if ( '' === $href ) {
				continue;
			}

			$name   = self::words( $action, 'name' );
			$items .= '<li class="moodring-row-actions__item">'
				. '<a class="moodring-row-actions__link' . ( ! empty( $action['destructive'] ) ? ' moodring-row-actions__link--destructive' : '' ) . '" href="' . $href . '"' . ( '' !== $name ? ' aria-label="' . esc_attr( $name ) . '"' : '' ) . '>'
				. esc_html( $label )
				. '</a></li>';
		}

		// role="list" for the same reason as the steps' list: see steps().
		return '' === $items ? '' : '<ul class="moodring-row-actions" role="list">' . $items . '</ul>';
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
