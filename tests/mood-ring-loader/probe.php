<?php
/**
 * Plugin Name: Mood Ring loader probe
 * Description: Says what the loader did on a request. For Mood Ring's own tests. Never shipped.
 * Version: 0.0.0
 *
 * The tests of the loader (tests/browser/loader.mjs) copy this into a local site's mu-plugins folder.
 * WordPress includes a must-use plugin before every plugin and theme, so what this hooks is hooked
 * before any copy of Mood Ring announces itself.
 *
 * It does nothing on a request without the header the tests send. With it, it prints what it saw at
 * the end of the response, as JSON in an HTML comment. It changes nothing the loader reads.
 *
 * It also answers WordPress's own requests to another site, with nothing to update. The local sites
 * block those, and WordPress prints a warning for one on the Plugins screen, which would stop the
 * redirect that follows an activation or a deletion.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Loader;

if ( ! isset( $_SERVER['HTTP_X_MOOD_RING_PROBE'] ) ) {
	return;
}

/**
 * What was seen on this request.
 */
final class Probe {
	/**
	 * How many times mood_ring_1_loaded had fired when a callback ran, by "<hook>@<priority>".
	 *
	 * @var array<string, int>
	 */
	public static array $loaded = array();

	/**
	 * Every report, as doing_it_wrong_run was given it.
	 *
	 * @var list<array{function: string, message: string}>
	 */
	public static array $reports = array();

	/**
	 * What WordPress had said when each product's main file was included, by the product.
	 *
	 * @var array<string, array{sandbox: ?bool, uninstalls: int, setup: int}>
	 */
	public static array $included = array();

	/**
	 * The hooks a copy's answer is asked for, each at the priorities it is asked at.
	 */
	private const WATCHED = array(
		'plugins_loaded'    => array( PHP_INT_MAX ),
		'after_setup_theme' => array( 0, 1, 10 ),
	);

	/**
	 * Hooks everything it watches.
	 */
	public static function start(): void {
		foreach ( self::WATCHED as $hook => $priorities ) {
			foreach ( $priorities as $priority ) {
				add_action(
					$hook,
					static function () use ( $hook, $priority ): void {
						self::$loaded[ $hook . '@' . ( PHP_INT_MAX === $priority ? 'last' : $priority ) ] = did_action( 'mood_ring_1_loaded' );
					},
					$priority
				);
			}
		}

		add_action(
			'doing_it_wrong_run',
			static function ( $name, $message ): void {
				self::$reports[] = array(
					'function' => (string) $name,
					// The bytes as they are: JSON holds only valid UTF-8.
					'message'  => bin2hex( (string) $message ),
				);
			},
			10,
			2
		);

		// Each fixture product fires this as its main file is included, before it announces its copy.
		add_action(
			'mood_ring_loader_including',
			static function ( string $product ): void {
				self::$included[ $product ] = array(
					'sandbox'    => defined( 'WP_SANDBOX_SCRAPING' ) ? (bool) constant( 'WP_SANDBOX_SCRAPING' ) : null,
					'uninstalls' => did_action( 'pre_uninstall_plugin' ),
					'setup'      => did_action( 'after_setup_theme' ),
				);
			}
		);

		add_filter(
			'pre_http_request',
			static fn (): array => array(
				'headers'  => array(),
				'body'     => '{"plugins":[],"themes":[],"translations":[],"no_update":[]}',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			)
		);

		add_action( 'shutdown', array( self::class, 'finish' ), PHP_INT_MAX );
	}

	/**
	 * Prints what was seen.
	 */
	public static function finish(): void {
		$boots = array_filter( get_included_files(), static fn ( string $file ): bool => str_ends_with( $file, '/src/boot.php' ) );
		$style = wp_styles()->registered['mood-ring-1'] ?? null;

		$seen = array(
			'loaded'   => self::$loaded,
			'fired'    => did_action( 'mood_ring_1_loaded' ),
			// The copies whose PHP ran, by the bytes of the folder's name.
			'ran'      => array_values( array_map( static fn ( string $file ): string => bin2hex( dirname( $file, 2 ) ), $boots ) ),
			'reports'  => self::$reports,
			'included' => (object) self::$included,
			'style'    => null === $style ? null : array( $style->src, $style->ver ),
			'debug'    => WP_DEBUG,
			'display'  => WP_DEBUG_DISPLAY,
			'sandbox'  => defined( 'WP_SANDBOX_SCRAPING' ) ? (bool) constant( 'WP_SANDBOX_SCRAPING' ) : null,
			'user'     => get_current_user_id(),
			'theme'    => get_stylesheet(),
		);

		echo "\n<!--mood-ring-probe:" . base64_encode( (string) wp_json_encode( $seen ) ) . '-->'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.Security.EscapeOutput -- Base64 can end no comment.
	}
}

Probe::start();
