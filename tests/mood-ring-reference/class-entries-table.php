<?php
/**
 * The reference screen's list table.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Reference;

use MoodRing\V1\Page;
use WP_List_Table;

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

/**
 * A real `WP_List_Table` of 40 made-up entries, 15 to a page, that stores nothing.
 *
 * Its own links reach each state: the page links, the sortable headers, and the views, the last of
 * which is empty. The first 15 entries, which make up the first page as it is first sorted, are
 * named after the button classes of WordPress, alone and together. Each holds those classes on a
 * link and on a `button` element, live and disabled. The second entry is drawn with its hidden
 * columns shown, as WordPress's script leaves a row on a small screen.
 */
final class Entries_Table extends WP_List_Table {

	/**
	 * WordPress's button classes, alone and together, as they can sit in a cell (decision 37 of
	 * the spec).
	 */
	private const BUTTONS = array(
		'button',
		'button button-primary',
		'button button-secondary',
		'button button-link',
		'button button-link-delete',
		'button button-link button-link-delete',
		'button-primary',
		'button-primary button-link',
		'button-primary button-link-delete',
		'button-secondary',
		'button-secondary button-link',
		'button-secondary button-link-delete',
		'button-link',
		'button-link button-link-delete',
		'button-link-delete',
	);

	private const PER_PAGE = 15;

	/**
	 * Each status, with its words and the status its badge takes.
	 */
	private const STATUSES = array(
		'published' => array( 'Published', 'success' ),
		'scheduled' => array( 'Scheduled', 'info' ),
		'draft'     => array( 'Draft', 'warning' ),
		'failed'    => array( 'Failed', 'error' ),
	);

	/**
	 * Builds the table for a screen.
	 *
	 * @param string $address The screen's address.
	 */
	public function __construct( private string $address ) {
		parent::__construct(
			array(
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Finds, sorts and pages the entries, as the request asks.
	 */
	public function prepare_items(): void {
		// WordPress finds the columns by itself only for a table made before the page's head is printed.
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );

		$entries = $this->entries();
		$status  = self::asked( 'status' );
		$search  = self::asked( 's' );
		$orderby = self::asked( 'orderby' );
		$orderby = in_array( $orderby, array( 'title', 'posts', 'date' ), true ) ? $orderby : 'title';
		$page    = $this->get_pagenum();

		$entries = array_filter(
			$entries,
			static fn( array $entry ): bool => ( '' === $status || $entry['status'] === $status )
				&& ( '' === $search || false !== stripos( $entry['title'], $search ) )
		);

		usort( $entries, static fn( array $a, array $b ): int => $a[ $orderby ] <=> $b[ $orderby ] );

		if ( 'desc' === self::asked( 'order' ) ) {
			$entries = array_reverse( $entries );
		}

		$this->set_pagination_args(
			array(
				'total_items' => count( $entries ),
				'per_page'    => self::PER_PAGE,
			)
		);

		$this->items = array_slice( $entries, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
	}

	/**
	 * The columns. WordPress puts a column's name on its cells as a class, so none is named after a
	 * button. It marks the header of the column named `posts` as a number's.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'        => '<input type="checkbox">',
			'title'     => 'Title',
			'status'    => 'Status',
			'on_link'   => 'On a link',
			'on_button' => 'On a button',
			'posts'     => 'Places',
			'date'      => 'Date',
		);
	}

	/**
	 * The columns a click on their header sorts by. The table comes sorted by its titles.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	protected function get_sortable_columns(): array {
		return array(
			'title' => array( 'title', false, 'Title', 'Sorted by title, from A to Z.', 'asc' ),
			'posts' => array( 'posts', false, 'Places' ),
			'date'  => array( 'date', false, 'Date' ),
		);
	}

	/**
	 * The bulk actions. None does anything.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		return array(
			'publish' => 'Publish',
			'trash'   => 'Move to Trash',
		);
	}

	/**
	 * The views: every entry, those of one status, and none.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$asked = self::asked( 'status' );
		$links = array(
			'all'       => array( '', 'All' ),
			'published' => array( 'published', 'Published' ),
			'draft'     => array( 'draft', 'Drafts' ),
			'trash'     => array( 'trash', 'Trash (empty)' ),
		);

		return $this->get_views_links(
			array_map(
				fn( array $link ): array => array(
					'url'     => '' === $link[0] ? $this->address : add_query_arg( 'status', $link[0], $this->address ),
					'label'   => $link[1],
					'current' => $asked === $link[0],
				),
				$links
			)
		);
	}

	/**
	 * Prints the filter above the table.
	 *
	 * @param string $which `top` or `bottom`.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		echo '<div class="alignleft actions"><label class="screen-reader-text" for="filter-by-status">Filter by status</label><select name="status" id="filter-by-status"><option value="">All statuses</option>';
		foreach ( self::STATUSES as $status => $words ) {
			echo '<option value="' . esc_attr( $status ) . '"' . selected( self::asked( 'status' ), $status, false ) . '>' . esc_html( $words[0] ) . '</option>';
		}
		echo '</select>';
		submit_button( 'Filter', '', '', false );
		echo '</div>';
	}

	/**
	 * Prints a row. The second entry's hidden columns are shown on a small screen.
	 *
	 * @param array<string, mixed> $item The entry.
	 */
	public function single_row( $item ): void {
		echo '<tr' . ( 2 === $item['id'] ? ' class="is-expanded"' : '' ) . '>';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * The box that selects a row, as WordPress's own lists print it.
	 *
	 * @param array<string, mixed> $item The entry.
	 */
	protected function column_cb( $item ): string {
		$id = 'cb-select-' . $item['id'];

		return '<label class="label-covers-full-cell" for="' . esc_attr( $id ) . '"><span class="screen-reader-text">Select ' . esc_html( $item['title'] ) . '</span></label>'
			. '<input type="checkbox" id="' . esc_attr( $id ) . '" name="entry[]" value="' . esc_attr( (string) $item['id'] ) . '">';
	}

	/**
	 * An entry's title, as a link, and its actions.
	 *
	 * @param array<string, mixed> $item The entry.
	 */
	protected function column_title( array $item ): string {
		return '<strong><a href="' . esc_url( $this->address ) . '">' . esc_html( $item['title'] ) . '</a></strong>'
			. Page::get_row_actions(
				array(
					'edit'  => array(
						'label'           => 'Edit',
						'url'             => $this->address,
						'accessible_name' => 'Edit "' . $item['title'] . '"',
					),
					'trash' => array(
						'label'           => 'Trash',
						'url'             => $this->address,
						'destructive'     => true,
						'accessible_name' => 'Trash "' . $item['title'] . '"',
					),
				)
			);
	}

	/**
	 * An entry's status, as a badge.
	 *
	 * @param array<string, mixed> $item The entry.
	 */
	protected function column_status( array $item ): string {
		return Page::get_badge( self::STATUSES[ $item['status'] ][1], self::STATUSES[ $item['status'] ][0] );
	}

	/**
	 * The entry's button classes on two links, one of them disabled. A link has no `disabled`
	 * attribute, so it says so with `aria-disabled`.
	 *
	 * @param array<string, mixed> $item The entry.
	 */
	protected function column_on_link( array $item ): string {
		if ( '' === $item['classes'] ) {
			return '';
		}

		$start = '<a class="' . esc_attr( $item['classes'] ) . '" href="' . esc_url( $this->address ) . '"';

		return $start . '>Live</a> ' . $start . ' aria-disabled="true">Disabled</a>';
	}

	/**
	 * The entry's button classes on two `button` elements, one of them disabled.
	 *
	 * @param array<string, mixed> $item The entry.
	 */
	protected function column_on_button( array $item ): string {
		if ( '' === $item['classes'] ) {
			return '';
		}

		$start = '<button type="button" class="' . esc_attr( $item['classes'] ) . '"';

		return $start . '>Live</button> ' . $start . ' disabled>Disabled</button>';
	}

	/**
	 * The whole cell of an entry's number. WordPress marks only the header of such a column as a
	 * number's, and its own lists mark the cell in this way.
	 *
	 * @param array<string, mixed> $item    The entry.
	 * @param string               $classes The cell's classes.
	 * @param string               $data    The cell's other attributes, escaped.
	 */
	protected function _column_posts( array $item, string $classes, string $data ): string { // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- WordPress's own name for it.
		return '<td class="' . esc_attr( $classes ) . ' num" ' . $data . '>' . esc_html( (string) $item['posts'] ) . '</td>';
	}

	/**
	 * Any other cell.
	 *
	 * @param array<string, mixed> $item        The entry.
	 * @param string               $column_name The column.
	 */
	protected function column_default( $item, $column_name ): string {
		return esc_html( (string) $item[ $column_name ] );
	}

	/**
	 * The 40 entries, the same on every request. The 15 named after button classes come first
	 * when they are sorted by title.
	 *
	 * @return list<array{id: int, title: string, classes: string, status: string, posts: int, date: string}>
	 */
	private function entries(): array {
		$entries  = array();
		$statuses = array_keys( self::STATUSES );

		for ( $id = 1; $id <= 40; $id++ ) {
			$classes   = self::BUTTONS[ $id - 1 ] ?? '';
			$entries[] = array(
				'id'      => $id,
				'title'   => '' !== $classes ? $classes : sprintf( 'entry %d', $id ),
				'classes' => $classes,
				'status'  => $statuses[ $id % 4 ],
				'posts'   => ( $id * 37 ) % 101,
				'date'    => sprintf( '2026-%02d-%02d', 1 + $id % 12, 1 + $id % 28 ),
			);
		}

		return $entries;
	}

	/**
	 * One word of the request that says what the table shows. Nothing is changed by it.
	 *
	 * @param string $key The query argument.
	 */
	private static function asked( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- It only chooses what is shown.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}
}
