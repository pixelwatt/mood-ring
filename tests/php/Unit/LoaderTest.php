<?php
/**
 * Tests that hold the loader to brief MR-01 and the spec's "How it loads".
 *
 * Each scenario runs as one request in its own PHP process (tests/php/Loader/site.php), because
 * the announcing code is defined once per process and a copy's classes cannot be unloaded. The
 * copies are built from this repository's own files, with only the version in the entry file's
 * header changed.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Each scenario runs in its own PHP process.
// phpcs:disable WordPress.PHP.DevelopmentFunctions -- var_export() names a scenario in a message.

/**
 * The newest bundled copy runs for every product (Mood Ring spec, How it loads. Decision 6).
 */
final class LoaderTest extends TestCase {

	private const MARKED = 'toplevel_page_example';

	/**
	 * Where this test's copies are built.
	 *
	 * @var string
	 */
	private static string $sandbox = '';

	/**
	 * Clears the copies built for the last test.
	 */
	protected function setUp(): void {
		self::$sandbox = sys_get_temp_dir() . '/moodring-loader-' . bin2hex( random_bytes( 6 ) );
		mkdir( self::$sandbox );
	}

	/**
	 * Removes the copies.
	 */
	protected function tearDown(): void {
		self::remove( self::$sandbox );
	}

	/**
	 * The repository's root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * Removes a folder and everything in it.
	 *
	 * @param string $path The folder.
	 */
	private static function remove( string $path ): void {
		if ( ! is_dir( $path ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
		}
		rmdir( $path );
	}

	/**
	 * Builds a copy of this repository's library, as a product bundles it, at a given version.
	 *
	 * @param string      $name    The copy's folder name, which tells the copies apart.
	 * @param string|null $version The version its entry file states, or null for no Version header.
	 * @param int         $major   The major version its names carry. A copy for major 2 has every
	 *                             name that carries the major rewritten from 1 to 2, and its
	 *                             announcing code accepts major 2 where this one accepts 0 or 1.
	 * @return array{folder: string, address: string}
	 */
	private function copy( string $name, ?string $version, int $major = 1 ): array {
		$folder = self::$sandbox . '/' . $name . '/mood-ring';
		mkdir( $folder . '/src', 0777, true );
		mkdir( $folder . '/dist', 0777, true );
		$files = array( 'mood-ring.php', 'dist/mood-ring.css' );
		foreach ( (array) glob( self::root() . '/src/*.php' ) as $file ) {
			$files[] = 'src/' . basename( (string) $file );
		}
		foreach ( $files as $file ) {
			$text = (string) file_get_contents( self::root() . '/' . $file );
			if ( 2 === $major ) {
				$text = str_replace(
					array( 'mood_ring_1_', 'MoodRing\\V1', 'MoodRing\\\\V1', 'mood-ring-1' ),
					array( 'mood_ring_2_', 'MoodRing\\V2', 'MoodRing\\\\V2', 'mood-ring-2' ),
					$text
				);
				if ( 'mood-ring.php' === $file ) {
					// A real major 2 accepts its own major. The pattern's major is not a name, so it is
					// rewritten here as well (pull request #17's description gives the pattern).
					$text = str_replace( '[01]\.', '2\.', $text, $majors );
					$this->assertSame( 1, $majors, 'The major-2 copy could not be made to accept major 2: the version pattern in mood-ring.php has changed.' );
				}
			}
			file_put_contents( $folder . '/' . $file, $text );
		}
		$entry   = $folder . '/mood-ring.php';
		$replace = null === $version ? '' : '${1}' . $version;
		$pattern = null === $version ? '/^\s*\*\s*Version:.*\n/m' : '/^(\s*\*\s*Version:\s*).*$/m';
		$header  = (string) preg_replace( $pattern, $replace, (string) file_get_contents( $entry ), 1, $count );
		$this->assertSame( 1, $count, 'The entry file states its version in a "Version:" header.' );
		file_put_contents( $entry, $header );
		return array(
			'folder'  => (string) realpath( $folder ),
			'address' => 'https://example.test/' . $name . '/mood-ring',
		);
	}

	/**
	 * Runs one request on the stand-in site.
	 *
	 * @param array<string, mixed> $scenario See tests/php/Loader/site.php.
	 * @return array<string, mixed> What happened.
	 */
	private function request( array $scenario ): array {
		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/Loader/site.php' )
			. ' ' . escapeshellarg( (string) json_encode( $scenario ) ) . ' 2>&1';
		$output  = (string) shell_exec( $command );
		$result  = json_decode( $output, true );
		$this->assertIsArray( $result, "The request did not finish:\n" . $output );
		$this->assertSame( array(), $result['errors'], 'The request raised an error.' );
		return $result;
	}

	/**
	 * A copy placed in a position, for a scenario.
	 *
	 * @param array{folder: string, address: string} $copy     The copy.
	 * @param string                                 $position plugin, theme or late.
	 * @param int                                    $major    The major its names carry.
	 * @return array<string, mixed>
	 */
	private static function placed( array $copy, string $position, int $major = 1 ): array {
		return $copy + array(
			'position' => $position,
			'major'    => $major,
		);
	}

	/**
	 * A product that marks a screen on the signal.
	 *
	 * @param string|null $screen The screen it marks, or null to mark none.
	 * @param string      $scheme Its scheme.
	 * @param int         $major  The major it uses.
	 * @return array<string, mixed>
	 */
	private static function product( ?string $screen = self::MARKED, string $scheme = 'example', int $major = 1 ): array {
		return array(
			'screen' => $screen,
			'scheme' => $scheme,
			'major'  => $major,
		);
	}

	/**
	 * The files from a folder that were included.
	 *
	 * @param array<string, mixed> $result What happened.
	 * @param string               $folder The folder.
	 * @return list<string>
	 */
	private static function included_from( array $result, string $folder ): array {
		return array_values(
			array_filter(
				$result['included'],
				static fn ( string $file ): bool => str_starts_with( (string) realpath( $file ), $folder . '/' )
			)
		);
	}

	/**
	 * Text as core's esc_html() returns it, and as tests/php/Loader/site.php's stand-in does.
	 *
	 * @param string $text The text.
	 */
	private static function esc( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', false );
	}

	/**
	 * A value as a report prints it: escaped, in double quotes.
	 *
	 * @param string $text The value.
	 */
	private static function quoted( string $text ): string {
		return '"' . self::esc( $text ) . '"';
	}

	/**
	 * Asserts that a request made exactly the reports given, one for each ignored copy, each through
	 * _doing_it_wrong( 'mood_ring_1_announce', $message, '' ) (decision 17. Rob on #13, "Settled
	 * after the build": every ignored copy is reported).
	 *
	 * @param array<string, mixed>           $result What happened.
	 * @param array<int, array<int, string>> $each   For each report, in the order made, the texts its message
	 *                                     must contain, as printed: see self::esc() and self::quoted().
	 */
	private function assertReports( array $result, array $each ): void {
		$reports = $result['reports'];
		$this->assertCount( count( $each ), $reports, 'One report for each ignored copy, and no other: ' . var_export( $reports, true ) );
		foreach ( array_values( $reports ) as $i => $report ) {
			$this->assertSame( 'mood_ring_1_announce', $report['function'], 'A report names the announcing call.' );
			$this->assertSame( '', $report['version'], 'A report gives no version, which core would print as a WordPress version.' );
			$this->assertIsString( $report['message'] );
			$this->assertStringNotContainsString( '<', $report['message'], 'A report escapes what it takes from outside.' );
			foreach ( $each[ $i ] as $needle ) {
				$this->assertStringContainsString( $needle, $report['message'], 'Report ' . $i . ' names ' . $needle );
			}
		}
	}

	/**
	 * Asserts that Mood Ring never loaded: no copy was chosen.
	 *
	 * @param array<string, mixed> $result What happened.
	 */
	private function assertNothingLoaded( array $result ): void {
		$this->assertArrayNotHasKey( 'mood_ring_1_loaded', $result['did'], 'The signal never comes.' );
		$this->assertSame( array(), $result['drew'] );
		$this->assertSame( array(), $result['classes'], 'No copy\'s classes were loaded.' );
		$this->assertSame( array(), $result['enqueued'] );
	}

	/**
	 * Asserts that one copy ran, alone or among others.
	 *
	 * @param array<string, mixed>                   $result What happened.
	 * @param array{folder: string, address: string} $copy   The copy that must run.
	 */
	private function assertRan( array $result, array $copy ): void {
		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0, 'The signal fires once.' );
		$this->assertNotSame( array(), $result['classes'], 'The chosen copy loaded its classes.' );
		foreach ( $result['classes'] as $class => $file ) {
			$this->assertStringStartsWith( $copy['folder'] . '/', (string) $file, $class . ' comes from ' . $copy['folder'] );
		}
	}

	/**
	 * Asserts that only the newer copy's PHP ran beyond its entry file.
	 *
	 * @param array<string, mixed>                   $result What happened.
	 * @param array{folder: string, address: string} $newer  The copy that must run.
	 * @param array{folder: string, address: string} $older  The copy that must not.
	 */
	private function assertNewerRan( array $result, array $newer, array $older ): void {
		$this->assertSame(
			array( $older['folder'] . '/mood-ring.php' ),
			array_map( 'realpath', self::included_from( $result, $older['folder'] ) ),
			'Of the older copy, only its entry file is read.'
		);
		$this->assertNotSame( array(), $result['classes'], 'The chosen copy loaded its classes.' );
		foreach ( $result['classes'] as $class => $file ) {
			$this->assertStringStartsWith( $newer['folder'] . '/', (string) $file, $class . ' comes from the newer copy.' );
		}
		$this->assertContains( $newer['folder'] . '/src/boot.php', array_map( 'realpath', self::included_from( $result, $newer['folder'] ) ) );
		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0, 'The signal fires once.' );
		$this->assertSame( array( array( 'mood-ring-1' ) ), array_map( static fn ( array $r ): array => array( $r[0] ), $result['registered'] ) );
		$this->assertStringStartsWith( $newer['address'] . '/', (string) $result['registered'][0][1], 'The stylesheet is the newer copy\'s.' );
	}

	/**
	 * With two copies of different versions, the newer copy's PHP runs and the older copy's never
	 * does (brief MR-01. Spec, How it loads, step 3. Testing).
	 */
	public function test_the_newer_copy_runs_and_the_older_never_does(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$newer = $this->copy( 'newer', '1.2.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), self::placed( $newer, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNewerRan( $result, $newer, $older );
		$this->assertReports( $result, array() );
	}

	/**
	 * Versions are compared as versions, not as text: 1.10.0 is newer than 1.9.0 (spec, How it
	 * loads, step 3: "the highest version").
	 */
	public function test_versions_compare_by_number_not_by_text(): void {
		$older = $this->copy( 'older', '1.9.0' );
		$newer = $this->copy( 'newer', '1.10.0' );

		foreach ( array( array( $older, $newer ), array( $newer, $older ) ) as $order ) {
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $order[0], 'plugin' ), self::placed( $order[1], 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $newer, $older );
			$this->assertReports( $result, array() );
		}
	}

	/**
	 * The result is the same whichever copy loads first, and whether each copy sits in a plugin or
	 * in the theme (brief MR-01. Spec, How it loads, step 2. Testing).
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function orders(): array {
		return array(
			'older plugin first, then newer plugin' => array( 'plugin', 'plugin', true ),
			'newer plugin first, then older plugin' => array( 'plugin', 'plugin', false ),
			'older in a plugin, newer in the theme' => array( 'plugin', 'theme', true ),
			'newer in a plugin, older in the theme' => array( 'theme', 'plugin', false ),
		);
	}

	/**
	 * See orders().
	 *
	 * @dataProvider orders
	 *
	 * @param string $older_at    Where the older copy sits.
	 * @param string $newer_at    Where the newer copy sits.
	 * @param bool   $older_first Whether the older copy is announced first within its position.
	 */
	public function test_the_newer_copy_wins_whatever_the_order_and_position( string $older_at, string $newer_at, bool $older_first ): void {
		$older  = $this->copy( 'older', '1.1.0' );
		$newer  = $this->copy( 'newer', '1.2.0' );
		$copies = array( self::placed( $older, $older_at ), self::placed( $newer, $newer_at ) );
		if ( ! $older_first ) {
			$copies = array_reverse( $copies );
		}

		$result = $this->request(
			array(
				'copies'   => $copies,
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNewerRan( $result, $newer, $older );
		$this->assertReports( $result, array() );
	}

	/**
	 * A single copy in the theme is chosen: the copy is not chosen before the theme has loaded
	 * (brief MR-01, "Settle before building". Rob's comment on the issue, 8 December).
	 */
	public function test_a_lone_copy_in_the_theme_runs(): void {
		$theme = $this->copy( 'theme', '1.0.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $theme, 'theme' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0 );
		$this->assertSame( array( 0 ), $result['drew'] );
		$this->assertSame( array( 'mood-ring-1' ), $result['enqueued'] );
	}

	/**
	 * The copy is chosen on after_setup_theme at priority 0 (Rob's comments on the issue, 8 and 11
	 * December). With one copy in the theme, a callback hooked before the copy announces sees:
	 *
	 * - at the end of plugins_loaded, that Mood Ring has not loaded: the theme is not yet in;
	 * - at after_setup_theme priority 0, that it has not loaded: WordPress runs callbacks of one
	 *   priority in the order they were added, and this one was added first;
	 * - at after_setup_theme priority 1, that it has loaded;
	 * - at after_setup_theme's default priority, where a theme's setup code runs, that it has
	 *   loaded, so the theme does not show a "not loaded" notice on a site where it loads.
	 */
	public function test_the_copy_is_chosen_on_after_setup_theme_at_priority_0(): void {
		$theme = $this->copy( 'theme', '1.0.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $theme, 'theme' ) ),
				'products' => array( self::product() ),
				'watch'    => array(
					array(
						'hook'     => 'plugins_loaded',
						'priority' => PHP_INT_MAX,
					),
					array(
						'hook'     => 'after_setup_theme',
						'priority' => 0,
					),
					array(
						'hook'     => 'after_setup_theme',
						'priority' => 1,
					),
					array(
						'hook'     => 'after_setup_theme',
						'priority' => 10,
					),
				),
				'screen'   => self::MARKED,
			)
		);

		$this->assertSame(
			array(
				'plugins_loaded@' . PHP_INT_MAX => 0,
				'after_setup_theme@0'           => 0,
				'after_setup_theme@1'           => 1,
				'after_setup_theme@10'          => 1,
			),
			$result['saw'],
			'How many times mood_ring_1_loaded had fired when each callback ran.'
		);
	}

	/**
	 * A copy that announces after after_setup_theme has started is ignored, even when it is newer
	 * (Rob's comment on the issue, 8 December: "One that announces later is ignored"), and it is
	 * reported, once, while the copy announced in time runs (Rob on #13, "Settled after the build").
	 */
	public function test_a_copy_announced_after_the_choice_is_ignored_and_reported(): void {
		$early = $this->copy( 'early', '1.1.0' );
		$late  = $this->copy( 'late', '1.9.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $early, 'plugin' ), self::placed( $late, 'late' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNewerRan( $result, $early, $late );
		$this->assertReports( $result, array( array( self::esc( $late['folder'] ) ) ) );
		$this->assertSame( array( 0 ), $result['drew'] );
	}

	/**
	 * The stylesheet is enqueued once, under one handle, on a screen a product has marked, even
	 * with two copies, two products marking the screen and the hook firing twice (brief MR-01.
	 * Spec, How it loads, step 4).
	 */
	public function test_the_stylesheet_is_enqueued_once_under_one_handle_on_a_marked_screen(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$newer = $this->copy( 'newer', '1.2.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $newer, 'plugin' ), self::placed( $older, 'theme' ) ),
				'products' => array( self::product( self::MARKED, 'one' ), self::product( self::MARKED, 'two' ) ),
				'screen'   => self::MARKED,
				'enqueue'  => 2,
			)
		);

		$this->assertSame( array( 'mood-ring-1' ), $result['enqueued'] );
		$this->assertSame( 1, $result['enqueues'] );
		$this->assertSame( array( 'mood-ring-1' ), array_values( array_unique( array_column( $result['registered'], 0 ) ) ) );
		$this->assertSame( $newer['address'] . '/dist/mood-ring.css', $result['registered'][0][1] );
	}

	/**
	 * Nothing is enqueued on a screen no product has marked, nor when there is no screen (spec,
	 * How it loads, "Where it applies": it never restyles core screens or another plugin's).
	 */
	public function test_the_stylesheet_is_not_enqueued_on_an_unmarked_screen(): void {
		$copy = $this->copy( 'only', '1.0.0' );

		foreach ( array( 'dashboard', 'toplevel_page_example-network', 'toplevel_page_exampl', null ) as $screen ) {
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $copy, 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => $screen,
				)
			);
			$this->assertSame( array(), $result['enqueued'], 'Enqueued on ' . var_export( $screen, true ) );
			$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0, 'The library did load.' );
		}
	}

	/**
	 * With no product marking any screen, nothing is enqueued anywhere.
	 */
	public function test_the_stylesheet_is_not_enqueued_when_no_screen_is_marked(): void {
		$copy = $this->copy( 'only', '1.0.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product( null ) ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertSame( array(), $result['enqueued'] );
	}

	/**
	 * Every copy carries the announcing code, so a product's copy works with no other copy on the
	 * site, and with several copies nothing is defined twice (brief MR-01. Spec, How it loads,
	 * "The announcing code").
	 */
	public function test_every_copy_carries_the_announcing_code_and_nothing_is_defined_twice(): void {
		$copies = array(
			$this->copy( 'a', '1.0.0' ),
			$this->copy( 'b', '1.3.0' ),
			$this->copy( 'c', '1.2.0' ),
		);

		foreach ( $copies as $copy ) {
			$alone = $this->request(
				array(
					'copies'   => array( self::placed( $copy, 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertContains( 'mood_ring_1_announce', $alone['functions'] );
			$this->assertSame( array( 0 ), $alone['drew'], 'A copy alone on a site runs.' );
		}

		$together = $this->request(
			array(
				'copies'   => array( self::placed( $copies[0], 'plugin' ), self::placed( $copies[1], 'plugin' ), self::placed( $copies[2], 'theme' ) ),
				'products' => array( self::product(), self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertSame( array( 0, 1 ), $together['drew'], 'Each product draws once.' );
		$this->assertSame( 1, $together['did']['mood_ring_1_loaded'] ?? 0 );
		foreach ( $together['classes'] as $class => $file ) {
			$this->assertStringStartsWith( $copies[1]['folder'] . '/', (string) $file, $class . ' is defined once, by the chosen copy.' );
		}
		$own = array_values( array_filter( $together['functions'], static fn ( string $f ): bool => str_starts_with( $f, 'mood_ring' ) ) );
		$this->assertSame( array( 'mood_ring_1_announce' ), $own, 'The only function in the global space is the announcing code.' );
	}

	/**
	 * Mood Ring signals once when it has loaded, even when after_setup_theme fires twice (brief
	 * MR-01. Spec, How it loads, "Old PHP").
	 */
	public function test_the_signal_fires_once(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$newer = $this->copy( 'newer', '1.2.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), self::placed( $newer, 'theme' ) ),
				'products' => array( self::product() ),
				'setup'    => 2,
				'screen'   => self::MARKED,
			)
		);

		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0 );
		$this->assertSame( array( 0 ), $result['drew'] );
		$this->assertNewerRan( $result, $newer, $older );
		$this->assertReports( $result, array() );
	}

	/**
	 * A product that draws on the signal draws nothing when no copy is announced, so the signal
	 * never comes (brief MR-01. Spec, How it loads, "Old PHP").
	 */
	public function test_with_no_copy_the_signal_never_comes(): void {
		$result = $this->request(
			array(
				'copies'   => array(),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertArrayNotHasKey( 'mood_ring_1_loaded', $result['did'] );
		$this->assertSame( array(), $result['drew'] );
	}

	/**
	 * A second major version can run beside this one, because every name a product or another copy
	 * can see carries the major (brief MR-01. Spec, How it loads, "A new major version").
	 *
	 * The major-2 copy is this repository's own code with each name rewritten from 1 to 2. A name
	 * that did not carry the major would be defined twice, or fire the other major's signal.
	 */
	public function test_a_second_major_version_runs_beside_this_one(): void {
		$one = $this->copy( 'one', '1.4.0' );
		$two = $this->copy( 'two', '2.0.0', 2 );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $two, 'plugin', 2 ), self::placed( $one, 'theme', 1 ) ),
				'products' => array( self::product( self::MARKED, 'a', 1 ), self::product( self::MARKED, 'b', 2 ) ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0 );
		$this->assertSame( 1, $result['did']['mood_ring_2_loaded'] ?? 0 );
		$drew = $result['drew'];
		sort( $drew );
		$this->assertSame( array( 0, 1 ), $drew, 'Each major\'s product draws once, whichever major loads first.' );
		$enqueued = $result['enqueued'];
		sort( $enqueued );
		$this->assertSame( array( 'mood-ring-1', 'mood-ring-2' ), $enqueued );
		foreach ( $result['classes'] as $class => $file ) {
			$expect = str_starts_with( $class, 'MoodRing\\V2\\' ) ? $two : $one;
			$this->assertStringStartsWith( $expect['folder'] . '/', (string) $file, $class );
		}
		$this->assertReports( $result, array() );
		$this->assertEveryNameCarriesTheMajor( $result );
	}

	/**
	 * Asserts that every name Mood Ring put where a product or another copy can see it carries its
	 * major: each hook fired or added, each global function, each class and each style handle
	 * (review of #11, follow-up 6: an extra mood_ring_loaded fired beside the real signal passed).
	 *
	 * @param array<string, mixed> $result What happened.
	 */
	private function assertEveryNameCarriesTheMajor( array $result ): void {
		$names = array_merge(
			array_keys( $result['did'] ),
			$result['hooks'],
			$result['functions'],
			array_keys( $result['classes'] ),
			array_column( $result['registered'], 0 ),
			$result['enqueued']
		);
		// The stand-in site's own names start moodring_site_, and are not Mood Ring's.
		$ours = array_filter( $names, static fn ( $name ): bool => (bool) preg_match( '/mood.?ring/i', (string) $name ) && ! str_starts_with( (string) $name, 'moodring_site_' ) );
		$this->assertNotSame( array(), $ours );
		foreach ( $ours as $name ) {
			$this->assertMatchesRegularExpression(
				'/^(?:mood_ring_[12]_(?:announce|loaded)|mood-ring-[12]|MoodRing\\\\V[12]\\\\\w+)$/',
				(string) $name,
				'A name of Mood Ring\'s carries its major.'
			);
		}
	}

	/**
	 * The namespace is MoodRing\V1 and the style handle is mood-ring-1 (brief MR-01, added in
	 * drafting).
	 */
	public function test_the_namespace_is_moodring_v1_and_the_handle_is_mood_ring_1(): void {
		$copy = $this->copy( 'only', '1.0.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNotSame( array(), $result['classes'] );
		foreach ( array_keys( $result['classes'] ) as $class ) {
			$this->assertStringStartsWith( 'MoodRing\\V1\\', (string) $class );
		}
		$this->assertSame( array( 'mood-ring-1' ), $result['enqueued'] );
		foreach ( (array) glob( self::root() . '/src/*.php' ) as $file ) {
			$this->assertMatchesRegularExpression( '/^namespace MoodRing\\\\V1;$/m', (string) file_get_contents( (string) $file ), (string) $file );
		}
	}

	/**
	 * Nothing in the loader names a product (brief MR-01. AGENTS.md rule 12: nothing names a
	 * product outside tokens/schemes.json).
	 */
	public function test_nothing_in_the_loader_names_a_product(): void {
		$schemes  = json_decode( (string) file_get_contents( self::root() . '/tokens/schemes.json' ), true );
		$products = array_map( 'strval', array_merge( array_keys( $schemes['schemes'] ), array( 'helm' ) ) );
		$this->assertContains( 'method', $products );

		$files = array_merge( array( self::root() . '/mood-ring.php' ), (array) glob( self::root() . '/src/*.php' ) );
		foreach ( $files as $file ) {
			$text = (string) file_get_contents( (string) $file );
			foreach ( $products as $product ) {
				// A product's name as a proper noun, or in lower case as a word inside code. "method"
				// in lower case is also an English word, so it counts only inside a string or a name.
				$this->assertDoesNotMatchRegularExpression( '/\b' . ucfirst( $product ) . '\b|\b' . strtoupper( $product ) . '\b/', $text, basename( (string) $file ) . ' names ' . $product );
				$this->assertDoesNotMatchRegularExpression( '/[\'"_\-\\\\]' . $product . '\b|\b' . $product . '[\'"_\-]/i', $text, basename( (string) $file ) . ' names ' . $product );
			}
		}
	}

	/**
	 * The entry file uses none of the syntax PHP 7.4 cannot read that a tokenizer can see. This is
	 * a fallback for where no PHP 7.4 is installed: the lint on 7.4 below, and in CI, is the check
	 * (brief MR-01. Spec, How it loads, "Old PHP").
	 */
	public function test_the_entry_file_uses_no_syntax_newer_than_php_7_4(): void {
		$tokens = \PhpToken::tokenize( (string) file_get_contents( self::root() . '/mood-ring.php' ) );
		$names  = array_map( static fn ( \PhpToken $t ): string => $t->getTokenName() ?? '', $tokens );
		foreach ( array( 'T_ENUM', 'T_READONLY', 'T_MATCH', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_ATTRIBUTE' ) as $newer ) {
			$this->assertNotContains( $newer, $names, 'The entry file uses ' . $newer . ', which PHP 7.4 cannot read.' );
		}
	}

	/**
	 * Finds a PHP binary of a given version: MOOD_RING_PHP74 or MOOD_RING_PHP80, or a usual place.
	 *
	 * @param string $version 7.4 or 8.0.
	 */
	private static function old_php_binary( string $version ): ?string {
		$candidates = array_filter(
			array(
				(string) getenv( 'MOOD_RING_PHP' . str_replace( '.', '', $version ) ),
				'/opt/homebrew/opt/php@' . $version . '/bin/php',
				'/usr/local/opt/php@' . $version . '/bin/php',
				'/usr/bin/php' . $version,
			)
		);
		foreach ( $candidates as $candidate ) {
			if ( is_executable( $candidate ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * Runs the old-PHP check with a given PHP.
	 *
	 * @param string $php The PHP binary.
	 * @return array{0: int, 1: string} The exit code and the output.
	 */
	private static function old_php( string $php ): array {
		$output = array();
		$code   = 0;
		exec( escapeshellarg( $php ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/Loader/old-php.php' ) . ' 2>&1', $output, $code );
		return array( $code, implode( "\n", $output ) );
	}

	/**
	 * The PHP versions below the floor that the entry file is run on: the oldest that must read
	 * it, and the newest on which it must still do nothing, so the 8.1 line is held from below.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function old_php_versions(): array {
		return array(
			'PHP 7.4' => array( '7.4' ),
			'PHP 8.0' => array( '8.0' ),
		);
	}

	/**
	 * PHP 7.4 can read the entry file, and below 8.1, on 8.0 as on 7.4, it does nothing and no
	 * other file is read (brief MR-01. Spec, How it loads, "Old PHP". Decision 12). CI runs the
	 * same check in its "Entry file" job on both, so this one may skip where one is not installed.
	 *
	 * @dataProvider old_php_versions
	 *
	 * @param string $version The PHP version.
	 */
	public function test_below_php_8_1_the_entry_file_loads_and_does_nothing( string $version ): void {
		$php = self::old_php_binary( $version );
		if ( null === $php ) {
			$this->markTestSkipped( 'No PHP ' . $version . ' here. Set MOOD_RING_PHP' . str_replace( '.', '', $version ) . '. CI runs tests/php/Loader/old-php.php on it.' );
		}
		// The binary is the version it claims to be, so a binary of another version cannot stand in
		// for it (review of #11's second review, follow-up 2).
		exec( escapeshellarg( $php ) . ' -r ' . escapeshellarg( 'echo PHP_VERSION;' ) . ' 2>&1', $said );
		$this->assertStringStartsWith( $version . '.', implode( '', $said ), $php . ' is not PHP ' . $version . '.' );

		exec( escapeshellarg( $php ) . ' -l ' . escapeshellarg( self::root() . '/mood-ring.php' ) . ' 2>&1', $lint, $lint_code );
		$this->assertSame( 0, $lint_code, implode( "\n", $lint ) );

		[ $code, $output ] = self::old_php( $php );
		$this->assertSame( 0, $code, $output );
		$this->assertStringStartsWith( 'PHP ' . $version . '.', $output, 'The old-PHP check ran on PHP ' . $version . '.' );
	}

	/**
	 * The old-PHP check can fail: on this PHP, which is 8.1 or newer, Mood Ring does its work, so
	 * the same check must report that it did.
	 */
	public function test_the_old_php_check_fails_where_mood_ring_runs(): void {
		[ $code, $output ] = self::old_php( PHP_BINARY );
		$this->assertSame( 1, $code, $output );
		$this->assertStringStartsWith( 'PHP ' . PHP_VERSION . ':', $output );
		$this->assertStringContainsString( 'did work below 8.1', $output );
		// Where Mood Ring runs, the bad and the late announcements in the check are reported, so the
		// check would see a report made below 8.1.
		$this->assertStringContainsString( '_doing_it_wrong', $output );
		$this->assertStringContainsString( 'esc_html', $output );
	}

	/**
	 * The PHP versions a CI job runs on: the one its setup step names, or each in its matrix when
	 * the setup step names the matrix.
	 *
	 * @param string $job The job's lines.
	 * @return list<string>
	 */
	private static function ci_php_versions( string $job ): array {
		if ( ! preg_match( '/^\s*php-version:\s*(.+?)\s*$/m', $job, $setup ) ) {
			return array();
		}
		if ( preg_match( '/^\$\{\{\s*matrix\.php\s*\}\}$/', $setup[1] ) ) {
			if ( ! preg_match( '/^\s*php:\s*\[([^\]]*)\]\s*$/m', $job, $matrix ) ) {
				return array();
			}
			return array_values( array_filter( array_map( static fn ( string $v ): string => trim( $v, " '\"" ), explode( ',', $matrix[1] ) ) ) );
		}
		return array( trim( $setup[1], " '\"" ) );
	}

	/**
	 * The jobs in CI's workflow, each by its key, with its lines.
	 *
	 * @return array<string, string>
	 */
	private function ci_jobs(): array {
		$yaml = (string) file_get_contents( self::root() . '/.github/workflows/ci.yml' );
		preg_match_all( '/^  ([a-z][\w-]*):\n((?:(?:    .*)?\n)*)/m', $yaml, $jobs, PREG_SET_ORDER );
		$this->assertNotSame( array(), $jobs );
		return array_column( $jobs, 2, 1 );
	}

	/**
	 * The jobs that run each of the given commands as a step, keyed by each PHP version they run on.
	 *
	 * @param array<int, string> $commands The commands, each a step's whole `run`.
	 * @return array<string, string> The job's key, for each PHP version.
	 */
	private function ci_jobs_running( array $commands ): array {
		$found = array();
		foreach ( $this->ci_jobs() as $key => $job ) {
			foreach ( $commands as $command ) {
				if ( ! preg_match( '/^\s*- run: ' . preg_quote( $command, '/' ) . '\s*$/m', $job ) ) {
					continue 2;
				}
			}
			foreach ( self::ci_php_versions( $job ) as $version ) {
				$found[ $version ] = $key;
			}
		}
		return $found;
	}

	/**
	 * Asserts that a CI job runs on every version in its matrix, that each of its steps runs and that
	 * a failing step fails the job, and that the required "CI passed" check waits for it (review of
	 * #11's second review, follow-up 1: continue-on-error, a step's if, and a matrix exclude each
	 * got past the earlier test. AGENTS.md: a new CI job goes in the needs list of CI passed).
	 *
	 * @param string $key   The job's key.
	 * @param string $about What the job is for, for the messages.
	 */
	private function assertCiJobHolds( string $key, string $about ): void {
		$job = $this->ci_jobs()[ $key ];
		foreach ( array( 'continue-on-error', 'if', 'exclude', 'include' ) as $loose ) {
			$this->assertDoesNotMatchRegularExpression( '/^\s*(?:-\s+)?' . $loose . '\s*:/m', $job, 'The job that ' . $about . ' sets ' . $loose . '.' );
		}
		$this->assertMatchesRegularExpression( '/^    needs: \[[^\]]*\b' . preg_quote( $key, '/' ) . '\b[^\]]*\]/m', $this->ci_jobs()['passed'], 'CI passed waits for the job that ' . $about . '.' );
	}

	/**
	 * CI checks the entry file on PHP 7.4 and 8.0, in a job the required "CI passed" check waits
	 * for. On both it lints the file and runs the old-PHP check, so nothing between 7.4 and the 8.1
	 * floor can run Mood Ring (brief MR-01. Spec, Testing. Review of #11, finding 1).
	 */
	public function test_ci_checks_the_entry_file_on_php_7_4_and_8_0(): void {
		$found = $this->ci_jobs_running( array( 'php -l mood-ring.php', 'php tests/php/Loader/old-php.php' ) );
		foreach ( array( '7.4', '8.0' ) as $version ) {
			$this->assertArrayHasKey( $version, $found, 'A job sets up PHP ' . $version . ', lints the entry file and runs the old-PHP check.' );
			$this->assertCiJobHolds( $found[ $version ], 'checks the entry file on PHP ' . $version );
		}
	}

	/**
	 * CI runs the unit tests on PHP 8.1, the floor, in a job the required "CI passed" check waits
	 * for. Only there does a guard set above 8.1 fail: Mood Ring would do nothing on 8.1, and
	 * every test would pass on a newer PHP (spec, Old PHP. Decision 12. Review of #11's second
	 * review, follow-up 3).
	 */
	public function test_ci_runs_the_unit_tests_on_php_8_1_the_floor(): void {
		$found = $this->ci_jobs_running( array( 'composer test' ) );
		$this->assertArrayHasKey( '8.1', $found, 'A job sets up PHP 8.1 and runs the unit tests.' );
		$this->assertCiJobHolds( $found['8.1'], 'runs the unit tests on PHP 8.1' );
	}

	/**
	 * The versions decision 17 accepts: three numbers, none with a leading zero, a major of 0 or 1,
	 * and optionally -alpha, -beta or -rc and a number, with or without a dot before it. The number
	 * after the label is 0, or has no leading zero: 1.4.0-beta0 and 1.4.0-beta10 are accepted (Rob on
	 * #13, "Settled after the tests"). Each sits at an edge of the form.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function accepted_versions(): array {
		$versions = array( '0.0.0', '1.0.0', '0.9.9', '1.4.0', '1.10.0', '1.0.10', '1.99.99', '0.0.0-alpha0', '1.4.0-alpha1', '1.4.0-beta2', '1.4.0-beta.2', '1.4.0-rc1', '1.4.0-rc.3', '1.10.20-rc.15', '1.4.0-beta0', '1.4.0-beta.0', '1.4.0-beta10', '1.4.0-beta.10', '1.4.0-alpha100', '1.4.0-rc9' );
		$named    = array();
		foreach ( $versions as $version ) {
			$named[ 'version ' . $version ] = array( $version );
		}
		return $named;
	}

	/**
	 * A copy whose version has the allowed form and a major of 0 or 1 is accepted: alone on a site,
	 * it runs, and nothing is reported (decision 17. Rob on #13, items 2 and 3).
	 *
	 * @dataProvider accepted_versions
	 *
	 * @param string $version The version.
	 */
	public function test_a_version_of_the_allowed_form_with_a_major_of_0_or_1_is_accepted( string $version ): void {
		$copy = $this->copy( 'only', $version );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertRan( $result, $copy );
		$this->assertSame( array( 0 ), $result['drew'] );
		$this->assertReports( $result, array() );
	}

	/**
	 * The versions decision 17 and Rob's answers refuse, each just past an edge of the form.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function refused_versions(): array {
		$versions = array(
			// The major.
			'2.0.0',
			'2.0.0-beta1',
			'10.0.0',
			'3.1.4',
			// A leading zero in any of the three numbers.
			'01.4.0',
			'00.0.0',
			'1.04.0',
			'1.00.0',
			'1.4.00',
			'1.0.01',
			// Not three numbers.
			'1.5',
			'1',
			'1.4.0.1',
			'1..0',
			'v1.9.0',
			'-1.4.0',
			'1.4.0 beta2',
			'1.9.0+build.5',
			// The label.
			'1.4.0-beta',
			'1.4.0-beta.',
			'1.4.0-',
			'1.4.0-1',
			'1.4.0-Beta2',
			'1.4.0-RC1',
			'1.4.0-ALPHA1',
			'1.4.0-dev1',
			'1.4.0-pre1',
			'1.4.0-beta2.1',
			'1.4.0-beta..2',
			'1.4.0-rc-1',
			'1.4.0beta2',
			'1.4.0-beta2-rc1',
			'1.4.0-b2',
			// A leading zero after the label (Rob on #13, "Settled after the tests").
			'1.4.0-beta02',
			'1.4.0-beta.02',
			'1.4.0-beta00',
			'1.4.0-beta.00',
			'1.4.0-rc01',
			'1.4.0-alpha010',
			'1.4.0-beta001',
		);
		$named    = array();
		foreach ( $versions as $version ) {
			$named[ 'version ' . $version ] = array( $version );
		}
		return $named;
	}

	/**
	 * A copy with any other version is ignored, and reported once through _doing_it_wrong(), with a
	 * message that names its folder and the version it states. Alone on a site, the signal never
	 * comes (decision 17. Rob on #13, items 2 and 3, and "Settled after the build": no leading
	 * zero).
	 *
	 * @dataProvider refused_versions
	 *
	 * @param string $version The version.
	 */
	public function test_any_other_version_is_ignored_and_reported( string $version ): void {
		$copy = $this->copy( 'only', $version );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNothingLoaded( $result );
		$this->assertReports( $result, array( array( self::esc( $copy['folder'] ), self::quoted( $version ) ) ) );
	}

	/**
	 * A copy whose entry file states no version is ignored and reported, with an empty version
	 * (decision 17: "a copy with any other version").
	 */
	public function test_a_copy_that_states_no_version_is_ignored_and_reported(): void {
		$copy = $this->copy( 'only', null );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNothingLoaded( $result );
		$this->assertReports( $result, array( array( self::esc( $copy['folder'] ), '""' ) ) );
	}

	/**
	 * A refused copy never beats an accepted one, whichever is announced first and wherever it
	 * sits: a 2.0.0 announced through the major-1 call does not take Mood Ring away from a 1.9.0
	 * (decision 17. Review of #11, follow-up 3).
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function refused_beside_accepted(): array {
		return array(
			'2.0.0 first, beside 1.9.0'          => array( '2.0.0', '1.9.0', true ),
			'2.0.0 second, beside 1.9.0'         => array( '2.0.0', '1.9.0', false ),
			'v1.9.0 first, beside 1.0.0'         => array( 'v1.9.0', '1.0.0', true ),
			'1.04.0 second, beside 1.3.0'        => array( '1.04.0', '1.3.0', false ),
			'1.9.0+build.5 first, beside 1.1.0'  => array( '1.9.0+build.5', '1.1.0', true ),
			'1.4.0-RC1 second, beside 1.4.0-rc1' => array( '1.4.0-RC1', '1.4.0-rc1', false ),
			'1.4.0-beta02 first, beside beta2'   => array( '1.4.0-beta02', '1.4.0-beta2', true ),
			'1.4.0-beta010 second, beside beta9' => array( '1.4.0-beta010', '1.4.0-beta9', false ),
			'1.4.0-rc.01 first, beside beta.1'   => array( '1.4.0-rc.01', '1.4.0-beta.1', true ),
		);
	}

	/**
	 * See refused_beside_accepted().
	 *
	 * @dataProvider refused_beside_accepted
	 *
	 * @param string $refused       The refused version.
	 * @param string $accepted      The accepted version.
	 * @param bool   $refused_first Whether the refused copy is announced first.
	 */
	public function test_a_refused_copy_never_beats_an_accepted_one( string $refused, string $accepted, bool $refused_first ): void {
		$bad    = $this->copy( 'refused', $refused );
		$good   = $this->copy( 'accepted', $accepted );
		$copies = array( self::placed( $bad, 'plugin' ), self::placed( $good, 'theme' ) );
		if ( ! $refused_first ) {
			$copies = array( self::placed( $good, 'plugin' ), self::placed( $bad, 'theme' ) );
		}

		$result = $this->request(
			array(
				'copies'   => $copies,
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNewerRan( $result, $good, $bad );
		$this->assertSame( array( 0 ), $result['drew'], 'A report changes nothing else: the accepted copy runs.' );
		$this->assertReports( $result, array( array( self::esc( $bad['folder'] ), self::quoted( $refused ) ) ) );
	}

	/**
	 * Of two accepted versions, the higher runs, as a version and not as text: a release beats its
	 * candidates, rc beats beta, beta beats alpha, and beta10 beats beta2 (spec, How it loads, step
	 * 3. Decision 17). Neither order matters, and the loser is not reported.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function higher_versions(): array {
		return array(
			'1.4.0 over 1.4.0-rc1'          => array( '1.4.0', '1.4.0-rc1' ),
			'1.4.0-rc1 over 1.4.0-beta10'   => array( '1.4.0-rc1', '1.4.0-beta10' ),
			'1.4.0-beta10 over 1.4.0-beta2' => array( '1.4.0-beta10', '1.4.0-beta2' ),
			'1.4.0-beta1 over 1.4.0-beta0'  => array( '1.4.0-beta1', '1.4.0-beta0' ),
			'1.4.0-beta10 over 1.4.0-beta9' => array( '1.4.0-beta10', '1.4.0-beta9' ),
			'1.4.0-beta.3 over 1.4.0-beta2' => array( '1.4.0-beta.3', '1.4.0-beta2' ),
			'1.4.0-beta1 over 1.4.0-alpha9' => array( '1.4.0-beta1', '1.4.0-alpha9' ),
			'1.4.0-alpha1 over 1.3.9'       => array( '1.4.0-alpha1', '1.3.9' ),
			'1.0.0 over 0.99.99'            => array( '1.0.0', '0.99.99' ),
			'1.2.10 over 1.2.9'             => array( '1.2.10', '1.2.9' ),
		);
	}

	/**
	 * See higher_versions().
	 *
	 * @dataProvider higher_versions
	 *
	 * @param string $higher The higher version.
	 * @param string $lower  The lower version.
	 */
	public function test_of_two_accepted_versions_the_higher_runs( string $higher, string $lower ): void {
		$newer = $this->copy( 'newer', $higher );
		$older = $this->copy( 'older', $lower );

		foreach ( array( array( $older, $newer ), array( $newer, $older ) ) as $order ) {
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $order[0], 'plugin' ), self::placed( $order[1], 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $newer, $older );
			$this->assertReports( $result, array() );
		}
	}

	/**
	 * Of two copies with the same version, the first announced runs, and the other is not reported:
	 * it is not ignored, it lost a tie. 1.4.0-beta2 and 1.4.0-beta.2 are the same version (review
	 * of #11, follow-up 1. Pull request #11, choice 6. Decision 17).
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function ties(): array {
		return array(
			'two plugins at 1.2.0'                  => array( '1.2.0', '1.2.0', 'plugin', 'plugin' ),
			'a plugin and the theme at 1.2.0'       => array( '1.2.0', '1.2.0', 'plugin', 'theme' ),
			'1.4.0-beta2, then 1.4.0-beta.2'        => array( '1.4.0-beta2', '1.4.0-beta.2', 'plugin', 'plugin' ),
			'1.4.0-beta.2, then 1.4.0-beta2'        => array( '1.4.0-beta.2', '1.4.0-beta2', 'plugin', 'plugin' ),
			'1.4.0-rc.1 in a plugin, rc1 the theme' => array( '1.4.0-rc.1', '1.4.0-rc1', 'plugin', 'theme' ),
			'1.4.0-beta0, then 1.4.0-beta.0'        => array( '1.4.0-beta0', '1.4.0-beta.0', 'plugin', 'plugin' ),
		);
	}

	/**
	 * See ties().
	 *
	 * @dataProvider ties
	 *
	 * @param string $first_version  The version of the copy announced first.
	 * @param string $second_version The version of the copy announced second.
	 * @param string $first_at       Where the first sits.
	 * @param string $second_at      Where the second sits.
	 */
	public function test_of_two_copies_with_the_same_version_the_first_announced_runs( string $first_version, string $second_version, string $first_at, string $second_at ): void {
		$first  = $this->copy( 'first', $first_version );
		$second = $this->copy( 'second', $second_version );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $first, $first_at ), self::placed( $second, $second_at ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNewerRan( $result, $first, $second );
		$this->assertReports( $result, array() );
	}

	/**
	 * A theme that announces inside its own after_setup_theme callback has announced late, so its
	 * copy is ignored and reported, even when it is the newest. The site's do_action() runs a
	 * priority added while the hook fires only if it comes after the one running, as core's WP_Hook
	 * does (review of #11, follow-up 1. Pull request #11, "Two consequences". Decision 15).
	 */
	public function test_a_theme_that_announces_inside_its_own_after_setup_theme_callback_is_ignored_and_reported(): void {
		$theme  = $this->copy( 'theme', '1.9.0' );
		$plugin = $this->copy( 'plugin', '1.1.0' );

		$alone = $this->request(
			array(
				'copies'   => array( self::placed( $theme, 'theme-setup' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNothingLoaded( $alone );
		$this->assertReports( $alone, array( array( self::esc( $theme['folder'] ) ) ) );

		$beside = $this->request(
			array(
				'copies'   => array( self::placed( $plugin, 'plugin' ), self::placed( $theme, 'theme-setup' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
				'setup'    => 2,
			)
		);
		$this->assertNewerRan( $beside, $plugin, $theme );
		$this->assertReports( $beside, array( array( self::esc( $theme['folder'] ) ) ) );
	}

	/**
	 * The priorities at which a theme may announce inside its own after_setup_theme callback: below
	 * the choice's 0, at it, and after it, each at an edge.
	 *
	 * @return array<string, array{0: int}>
	 */
	public static function setup_priorities(): array {
		$named = array();
		foreach ( array( PHP_INT_MIN, -1000, -2, -1, 0, 1, 9, 10, 11, PHP_INT_MAX ) as $priority ) {
			$named[ 'priority ' . $priority ] = array( $priority );
		}
		return $named;
	}

	/**
	 * A copy announced while after_setup_theme is firing is late at any priority, below 0 included,
	 * so before the choice is made, and it is ignored and reported as the call is made. It is the
	 * newest copy and still never runs: alone, nothing loads; beside a plugin's older copy, the
	 * plugin's runs (Rob on #13, "Settled after the tests". #1, 8 December: a copy announces before
	 * the hook begins).
	 *
	 * @dataProvider setup_priorities
	 *
	 * @param int $priority The priority of the theme's callback.
	 */
	public function test_a_copy_announced_while_after_setup_theme_fires_is_late_at_any_priority_and_reported( int $priority ): void {
		$theme  = $this->copy( 'theme', '1.9.0' );
		$plugin = $this->copy( 'plugin', '1.1.0' );
		$late   = self::placed( $theme, 'theme-setup' ) + array( 'priority' => $priority );
		$says   = array( self::esc( $theme['folder'] ), 'after_setup_theme' );

		$alone = $this->request(
			array(
				'copies'   => array( $late ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNothingLoaded( $alone );
		$this->assertReports( $alone, array( $says ) );
		$this->assertSame( 'after_setup_theme', $alone['reports'][0]['during'], 'The late copy is reported as the call is made.' );

		$beside = $this->request(
			array(
				'copies'   => array( self::placed( $plugin, 'plugin' ), $late ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNewerRan( $beside, $plugin, $theme );
		$this->assertSame( array( 0 ), $beside['drew'], 'A report changes nothing else: the plugin\'s copy runs.' );
		$this->assertReports( $beside, array( $says ) );
		$this->assertSame( 'after_setup_theme', $beside['reports'][0]['during'], 'The late copy is reported as the call is made.' );
	}

	/**
	 * A copy announced late with no copy before it is ignored and reported: the copy that is late
	 * defines the announcing code, and it still knows the choice has passed (decision 15).
	 */
	public function test_a_lone_copy_announced_late_is_ignored_and_reported(): void {
		$late = $this->copy( 'late', '1.0.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $late, 'late' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNothingLoaded( $result );
		$this->assertReports( $result, array( array( self::esc( $late['folder'] ) ) ) );
	}

	/**
	 * A copy whose folder lacks src/boot.php is ignored and reported, even when it is the newest,
	 * and the newest copy that has it runs (review of #11, follow-up 1. Rob on #13, "Settled after
	 * the build").
	 */
	public function test_a_copy_whose_folder_lacks_src_boot_php_is_ignored_and_reported(): void {
		$broken = $this->copy( 'broken', '1.9.0' );
		$good   = $this->copy( 'good', '1.1.0' );
		unlink( $broken['folder'] . '/src/boot.php' );

		foreach ( array( array( $broken, $good ), array( $good, $broken ) ) as $order ) {
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $order[0], 'plugin' ), self::placed( $order[1], 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $good, $broken );
			$this->assertReports( $result, array( array( self::esc( $broken['folder'] ) ) ) );
		}

		$alone = $this->request(
			array(
				'copies'   => array( self::placed( $broken, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNothingLoaded( $alone );
		$this->assertReports( $alone, array( array( self::esc( $broken['folder'] ) ) ) );
	}

	/**
	 * A copy whose src/boot.php cannot be read is ignored and reported, and a copy that can be read
	 * runs (Rob on #13, "Settled after the build": "missing ... or cannot be read").
	 */
	public function test_a_copy_whose_src_boot_php_cannot_be_read_is_ignored_and_reported(): void {
		$locked = $this->copy( 'locked', '1.9.0' );
		$good   = $this->copy( 'good', '1.1.0' );
		chmod( $locked['folder'] . '/src/boot.php', 0000 );
		clearstatcache();
		if ( is_readable( $locked['folder'] . '/src/boot.php' ) ) {
			chmod( $locked['folder'] . '/src/boot.php', 0644 );
			$this->markTestSkipped( 'This user can read a file with no permissions, as root can.' );
		}

		try {
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $locked, 'plugin' ), self::placed( $good, 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
		} finally {
			chmod( $locked['folder'] . '/src/boot.php', 0644 );
		}
		$this->assertNewerRan( $result, $good, $locked );
		$this->assertReports( $result, array( array( self::esc( $locked['folder'] ) ) ) );
	}

	/**
	 * A folder announced without a mood-ring.php in it is ignored and reported once, as a folder
	 * that lacks the file, while a copy that has it runs (Rob on #13, "Settled after the build").
	 */
	public function test_a_folder_without_mood_ring_php_is_ignored_and_reported_once(): void {
		$good  = $this->copy( 'good', '1.1.0' );
		$empty = self::$sandbox . '/empty/mood-ring';
		mkdir( $empty . '/src', 0777, true );
		copy( self::root() . '/src/boot.php', $empty . '/src/boot.php' );
		$empty = (string) realpath( $empty );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $good, 'plugin' ),
					array(
						'folder'   => $empty,
						'address'  => 'https://example.test/empty/mood-ring',
						'entry'    => $good['folder'],
						'position' => 'theme',
						'major'    => 1,
					),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertRan( $result, $good );
		$this->assertSame( array(), self::included_from( $result, $empty ), 'Nothing in the empty folder was read.' );
		$this->assertReports( $result, array( array( self::esc( $empty ), 'mood-ring.php' ) ) );
	}

	/**
	 * Arguments that are not a string, or are empty. The message gives a string in double quotes,
	 * and the type of anything else (pull request #17, choice 8).
	 *
	 * @return array<string, array{0: mixed, 1: mixed, 2: list<string>}>
	 */
	public static function bad_arguments(): array {
		$address = 'https://example.test/a/mood-ring';
		return array(
			'an empty folder'                 => array( '', $address, array( '""', self::quoted( $address ) ) ),
			'a null folder'                   => array( null, $address, array( 'NULL', self::quoted( $address ) ) ),
			'a number for the folder'         => array( 42, $address, array( 'integer', self::quoted( $address ) ) ),
			'false for the folder'            => array( false, $address, array( 'boolean' ) ),
			'a list for the folder'           => array( array( 'x' ), $address, array( 'array' ) ),
			'an empty address'                => array( 'FOLDER', '', array( '"FOLDER"', '""' ) ),
			'a null address'                  => array( 'FOLDER', null, array( '"FOLDER"', 'NULL' ) ),
			'a number for the address'        => array( 'FOLDER', 7, array( '"FOLDER"', 'integer' ) ),
			'both empty'                      => array( '', '', array( '"" as the folder and "" as the address' ) ),
			'an address with markup, escaped' => array( '', '<b>"x"</b>&amp;', array( self::quoted( '<b>"x"</b>&amp;' ) ) ),
			'a folder with markup, escaped'   => array( '/x/<i>a&b</i>"', '', array( self::quoted( '/x/<i>a&b</i>"' ), '""' ) ),
		);
	}

	/**
	 * An announcement whose folder or address is not a string or is empty is ignored and reported
	 * once, with the values it was given, escaped; another copy still runs; and a caller with strict
	 * types does not fail, since site.php declares them (review of #11, follow-up 1. Rob on #13,
	 * "Settled after the build").
	 *
	 * @dataProvider bad_arguments
	 *
	 * @param mixed              $folder  The folder given. FOLDER stands for a real copy's folder.
	 * @param mixed              $address The address given.
	 * @param array<int, string> $says    What the message must contain, as printed.
	 */
	public function test_an_announcement_with_a_bad_argument_is_ignored_and_reported( $folder, $address, array $says ): void {
		$bad  = $this->copy( 'bad', '1.9.0' );
		$good = $this->copy( 'good', '1.1.0' );
		if ( 'FOLDER' === $folder ) {
			$folder = $bad['folder'];
			$says   = str_replace( 'FOLDER', self::esc( $bad['folder'] ), $says );
		}

		$copies = array(
			array(
				'folder'   => $folder,
				'address'  => $address,
				'entry'    => $bad['folder'],
				'position' => 'plugin',
				'major'    => 1,
			),
		);

		$alone = $this->request(
			array(
				'copies'   => $copies,
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNothingLoaded( $alone );
		$this->assertReports( $alone, array( $says ) );

		$copies[] = self::placed( $good, 'theme' );
		$beside   = $this->request(
			array(
				'copies'   => $copies,
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNewerRan( $beside, $good, $bad );
		$this->assertReports( $beside, array( $says ) );
	}

	/**
	 * Every kind of ignored copy on one site, with after_setup_theme firing twice: each is reported
	 * once, nothing else is, and the one accepted copy runs as if they were not there (Rob on #13,
	 * "Settled after the build": every ignored copy is reported. Pull request #17: once, whether or
	 * not another copy is chosen).
	 */
	public function test_each_ignored_copy_is_reported_once_and_changes_nothing_else(): void {
		$good    = $this->copy( 'good', '1.1.0' );
		$older   = $this->copy( 'older', '1.0.0' );
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$late    = $this->copy( 'late', '1.9.0' );
		unlink( $broken['folder'] . '/src/boot.php' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $refused, 'plugin' ),
					array(
						'folder'   => 0,
						'address'  => '',
						'entry'    => $good['folder'],
						'position' => 'plugin',
						'major'    => 1,
					),
					self::placed( $older, 'plugin' ),
					self::placed( $good, 'theme' ),
					self::placed( $broken, 'theme' ),
					self::placed( $late, 'late' ),
				),
				'products' => array( self::product( self::MARKED, 'a' ), self::product( self::MARKED, 'b' ) ),
				'screen'   => self::MARKED,
				'setup'    => 2,
				'enqueue'  => 2,
			)
		);

		$this->assertRan( $result, $good );
		$this->assertSame( array( 0, 1 ), $result['drew'] );
		$this->assertSame( array( 'mood-ring-1' ), $result['enqueued'] );
		$messages = array_column( $result['reports'], 'message' );
		sort( $messages );
		$this->assertCount( 4, $messages, var_export( $messages, true ) );
		$this->assertCount( 4, array_unique( $messages ) );
		foreach ( array( array( self::esc( $refused['folder'] ), '"2.0.0"' ), array( 'integer', '""' ), array( self::esc( $broken['folder'] ) ), array( self::esc( $late['folder'] ) ) ) as $needles ) {
			$matching = array_filter(
				$messages,
				static function ( string $message ) use ( $needles ): bool {
					foreach ( $needles as $needle ) {
						if ( ! str_contains( $message, $needle ) ) {
							return false;
						}
					}
					return true;
				}
			);
			$this->assertCount( 1, $matching, 'One report names ' . implode( ' and ', $needles ) );
		}
		foreach ( array( $older, $good ) as $accepted ) {
			foreach ( $messages as $message ) {
				$this->assertStringNotContainsString( $accepted['folder'] . ' ', $message, 'A copy that was not ignored is not reported.' );
				$this->assertStringNotContainsString( $accepted['folder'] . ',', $message, 'A copy that was not ignored is not reported.' );
			}
		}
	}

	/**
	 * Every report escapes what it takes from outside through esc_html(), once: the folder, the
	 * version, and the arguments, in each of the four kinds of report (pull request #17. AGENTS.md
	 * rule 11: escape everything a helper prints).
	 */
	public function test_every_report_escapes_what_it_takes_from_outside(): void {
		$name    = 'a<i>&"q\'';
		$refused = $this->copy( $name . '-v', '1.4.0<b>' );
		$broken  = $this->copy( $name . '-b', '1.8.0' );
		$late    = $this->copy( $name . '-l', '1.9.0' );
		$good    = $this->copy( 'good', '1.1.0' );
		unlink( $broken['folder'] . '/src/boot.php' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $refused, 'plugin' ),
					self::placed( $broken, 'plugin' ),
					self::placed( $good, 'plugin' ),
					array(
						'folder'   => '',
						'address'  => '<script>x</script>&amp;',
						'entry'    => $good['folder'],
						'position' => 'plugin',
						'major'    => 1,
					),
					self::placed( $late, 'late' ),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertRan( $result, $good );
		$messages = implode( "\n", array_column( $result['reports'], 'message' ) );
		$this->assertCount( 4, $result['reports'] );
		foreach ( array( $refused['folder'], '1.4.0<b>', $broken['folder'], $late['folder'], '<script>x</script>&amp;' ) as $outside ) {
			$this->assertStringContainsString( self::esc( $outside ), $messages, 'Escaped once: ' . $outside );
			$this->assertStringNotContainsString( $outside, $messages, 'Not printed as given: ' . $outside );
			$this->assertStringNotContainsString( self::esc( self::esc( $outside ) . '&lt;' ), $messages );
			$this->assertContains( $outside, $result['escaped'], 'Passed to esc_html() as given: ' . $outside );
		}
		$this->assertStringNotContainsString( '&amp;amp;', $messages, 'Nothing is escaped twice.' );
	}

	/**
	 * The stylesheet's ver is the chosen copy's version, as it states it, so a new release is not
	 * served from a browser's cache (pull request #11, choice 12. Review of #11, follow-up 4).
	 */
	public function test_the_stylesheets_version_is_the_chosen_copys_version(): void {
		foreach ( array( '1.2.0', '1.3.0-beta.2' ) as $version ) {
			$older = $this->copy( 'older-' . $version, '1.1.0' );
			$newer = $this->copy( 'newer-' . $version, $version );

			$result = $this->request(
				array(
					'copies'   => array( self::placed( $newer, 'plugin' ), self::placed( $older, 'theme' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertSame( array( array( 'mood-ring-1', $newer['address'] . '/dist/mood-ring.css', $version ) ), $result['registered'] );
		}
	}

	/**
	 * A screen is matched by its WP_Screen id, not its base: a post type's list has the id
	 * edit-example and the base edit (pull request #11, choice 3. Review of #11, follow-up 4).
	 */
	public function test_a_screen_is_matched_by_its_id_not_its_base(): void {
		$copy = $this->copy( 'only', '1.0.0' );

		$by_id = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product( 'edit-example' ) ),
				'screen'   => 'edit-example',
				'base'     => 'edit',
			)
		);
		$this->assertSame( array( 'mood-ring-1' ), $by_id['enqueued'], 'The marked id gets the stylesheet.' );

		$by_base = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product( 'edit' ) ),
				'screen'   => 'edit-example',
				'base'     => 'edit',
			)
		);
		$this->assertSame( array(), $by_base['enqueued'], 'A mark that matches only the base marks nothing: it would restyle every post list.' );
	}

	/**
	 * A screen marked after admin_enqueue_scripts has fired still gets the stylesheet, once (pull
	 * request #11, choice 9. Review of #11, follow-up 4). Where WordPress then prints it takes a
	 * running WordPress to show: carried to MR-08.
	 */
	public function test_a_screen_marked_after_admin_enqueue_scripts_still_gets_the_stylesheet(): void {
		$copy    = $this->copy( 'only', '1.0.0' );
		$product = self::product() + array( 'late' => true );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( $product, $product ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertSame( array( 'mood-ring-1' ), $result['enqueued'] );
		$this->assertSame( 1, $result['enqueues'] );

		$elsewhere = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( $product ),
				'screen'   => 'dashboard',
			)
		);
		$this->assertSame( array(), $elsewhere['enqueued'], 'A late mark of another screen enqueues nothing here.' );
	}

	/**
	 * A mark with an empty scheme marks nothing (pull request #11, choice 10. Review of #11,
	 * follow-up 4).
	 */
	public function test_a_mark_with_an_empty_scheme_marks_nothing(): void {
		$copy = $this->copy( 'only', '1.0.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product( self::MARKED, '' ) ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertSame( array(), $result['enqueued'] );
		$this->assertSame( array(), $result['schemes'] );
	}

	/**
	 * Each product's scheme on a screen is kept once, in the order named (pull request #11, choice
	 * 10. Review of #11, follow-up 4). Screens::schemes() is internal, and has no caller yet.
	 */
	public function test_each_scheme_on_a_screen_is_kept_once_in_the_order_named(): void {
		$copy = $this->copy( 'only', '1.0.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product( self::MARKED, 'b' ), self::product( self::MARKED, 'a' ), self::product( self::MARKED, 'b' ), self::product( 'other', 'c' ) ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertSame( array( 'b', 'a' ), $result['schemes'] );
	}

	/**
	 * The chosen copy's autoloader goes ahead of any other, so that no class of MoodRing\V1 comes
	 * from another copy, even one whose autoloader was registered first, as another product's
	 * Composer autoloader may be (pull request #11, choice 13. Review of #11, follow-up 4).
	 */
	public function test_the_chosen_copys_autoloader_comes_first(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$newer = $this->copy( 'newer', '1.2.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), self::placed( $newer, 'theme' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
				'autoload' => $older['folder'],
			)
		);

		$this->assertSame( array( 'MoodRing\\V1\\Screens', 'MoodRing\\V1\\Stylesheet' ), array_values( array_intersect( array( 'MoodRing\\V1\\Screens', 'MoodRing\\V1\\Stylesheet' ), array_keys( $result['classes'] ) ) ) );
		$this->assertNewerRan( $result, $newer, $older );
	}

	/**
	 * The four public calls that are not in the promise say so in the code, and the one a product
	 * makes does not (#13, item 5).
	 */
	public function test_the_calls_outside_the_promise_are_marked_internal(): void {
		$internal = array(
			array( \MoodRing\V1\Screens::class, 'is_marked' ),
			array( \MoodRing\V1\Screens::class, 'schemes' ),
			array( \MoodRing\V1\Stylesheet::class, 'serve' ),
			array( \MoodRing\V1\Stylesheet::class, 'enqueue' ),
		);
		foreach ( $internal as $call ) {
			$this->assertMatchesRegularExpression( '/^\s*\*\s*@internal\b/m', (string) ( new \ReflectionMethod( $call[0], $call[1] ) )->getDocComment(), implode( '::', $call ) );
		}
		$this->assertDoesNotMatchRegularExpression( '/@internal\b/', (string) ( new \ReflectionMethod( \MoodRing\V1\Screens::class, 'mark' ) )->getDocComment(), 'Screens::mark() is in the promise.' );
	}
}
