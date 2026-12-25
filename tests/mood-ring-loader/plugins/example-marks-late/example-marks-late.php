<?php
/**
 * Plugin Name: Example, marks its screen late
 * Description: A product that marks its screen after admin_enqueue_scripts has fired. For Mood Ring's own tests. Never shipped.
 * Version: 0.0.0
 *
 * Its screen's address says when: `when=head` marks it on admin_head, and `when=draw` as the screen
 * is drawn. With neither, it is not marked.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

do_action( 'mood_ring_loader_including', 'example-marks-late' );

require_once __DIR__ . '/mood-ring/mood-ring.php';
mood_ring_1_announce( __DIR__ . '/mood-ring', plugins_url( 'mood-ring', __FILE__ ) );

add_action(
	'mood_ring_1_loaded',
	static function (): void {
		$mark = static function ( string $when ): void {
			if ( ( $_GET['when'] ?? '' ) === $when ) { // phpcs:ignore WordPress.Security -- It is compared and nothing else.
				\MoodRing\V1\Screens::mark( 'toplevel_page_example-marks-late', 'example' );
			}
		};
		add_action( 'admin_head', static fn() => $mark( 'head' ) );
		add_action(
			'admin_menu',
			static function () use ( $mark ): void {
				add_menu_page(
					'Example',
					'Example',
					'manage_options',
					'example-marks-late',
					static function () use ( $mark ): void {
						$mark( 'draw' );
						echo '<p id="example-drawn">Drawn</p>';
					}
				);
			}
		);
	}
);
