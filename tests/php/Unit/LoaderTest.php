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
	 * The settings PHP needs to run tests/php/Loader/nul-throws.php first. That file's path follows.
	 */
	private const NUL_THROWS = ' -d disable_functions=is_file,is_readable -d auto_prepend_file=';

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
			// A link to a folder is a link, and unlink() is what removes one.
			$item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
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
	 * @param array<string, mixed> $scenario   See tests/php/Loader/site.php.
	 * @param bool                 $nul_throws Whether is_file() and is_readable() throw for a NUL, as
	 *                                         on PHP 8.6: see tests/php/Loader/nul-throws.php.
	 * @return array<string, mixed> What happened.
	 */
	private function request( array $scenario, bool $nul_throws = false ): array {
		$command = escapeshellarg( PHP_BINARY )
			. ( $nul_throws ? self::NUL_THROWS . escapeshellarg( dirname( __DIR__ ) . '/Loader/nul-throws.php' ) : '' )
			. ' ' . escapeshellarg( dirname( __DIR__ ) . '/Loader/site.php' )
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
	 * @param string $php  The PHP binary.
	 * @param string $with An argument for the check: sandbox defines WP_SANDBOX_SCRAPING before the
	 *                     late announcement, as core does before it includes a plugin to activate it.
	 * @return array{0: int, 1: string} The exit code and the output.
	 */
	private static function old_php( string $php, string $with = '' ): array {
		$output = array();
		$code   = 0;
		exec( escapeshellarg( $php ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/Loader/old-php.php' ) . ( '' === $with ? '' : ' ' . escapeshellarg( $with ) ) . ' 2>&1', $output, $code );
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

		// With WP_SANDBOX_SCRAPING defined, below 8.1 nothing changes either (pull request #17, round
		// three: nothing is reported or read there, with or without the constant).
		[ $code, $output ] = self::old_php( $php, 'sandbox' );
		$this->assertSame( 0, $code, $output );
		$this->assertStringStartsWith( 'PHP ' . $version . '.', $output );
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

		// With the constant defined before the late announcement, the empty arguments are still
		// reported, so the check with sandbox can fail as well. The late announcement is not, which
		// shows that the check really defined the constant.
		[ $sandbox_code, $sandbox_output ] = self::old_php( PHP_BINARY, 'sandbox' );
		$this->assertSame( 1, $sandbox_code, $sandbox_output );
		$this->assertStringContainsString( '_doing_it_wrong', $sandbox_output );
		$this->assertSame( substr_count( $output, '_doing_it_wrong' ) - 1, substr_count( $sandbox_output, '_doing_it_wrong' ), 'With sandbox, the late announcement alone goes unreported.' );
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
			// Any separator before the label but one hyphen. version_compare() reads the first three as
			// 1.4.0-beta2, so each is a widening made in good faith (review of #17, finding 2).
			'1.4.0.beta2',
			'1.4.0_beta2',
			'1.4.0+beta2',
			'1.4.0~beta2',
			'1.4.0--beta2',
			'1.4.0/beta2',
			'1.4.0:beta2',
			"1.4.0\u{2013}beta2",
			// Any separator before the label's number but none or one dot.
			'1.4.0-beta-2',
			'1.4.0-beta_2',
			'1.4.0-beta+2',
			'1.4.0-beta~2',
			'1.4.0-rc_1',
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

	/**
	 * A report's message with the folder and the version it names taken out, so that two reports can
	 * be compared as text.
	 *
	 * @param string      $message The message.
	 * @param string      $folder  The folder it names.
	 * @param string|null $version The version it quotes, or null for none.
	 */
	private static function without( string $message, string $folder, ?string $version ): string {
		$message = str_replace( self::esc( $folder ), '{folder}', $message );
		return null === $version ? $message : str_replace( self::quoted( $version ), '{version}', $message );
	}

	/**
	 * The one report whose message names a folder.
	 *
	 * @param array<string, mixed> $result What happened.
	 * @param string               $folder The folder.
	 * @return array<string, mixed>
	 */
	private function reportFor( array $result, string $folder ): array {
		$found = array_values(
			array_filter(
				$result['reports'],
				static fn ( array $report ): bool => str_contains( (string) $report['message'], self::esc( $folder ) )
			)
		);
		$this->assertCount( 1, $found, 'One report names ' . $folder . ': ' . var_export( $result['reports'], true ) );
		return $found[0];
	}

	/**
	 * Replaces a copy's src/boot.php.
	 *
	 * @param array{folder: string, address: string} $copy The copy.
	 * @param string                                 $php  The file's code, after the opening tag.
	 */
	private static function boot( array $copy, string $php ): void {
		file_put_contents( $copy['folder'] . '/src/boot.php', "<?php\n" . $php . "\n" );
	}

	/**
	 * A refused major and a refused form get the same message, once the folder and the version are
	 * taken out: a 2.0.0 is told what a 1.5 is told (Rob on #13, item 3: major 1 "ignores any other,
	 * with the same message". Review of #17, finding 1).
	 */
	public function test_a_refused_major_and_a_refused_form_are_reported_with_the_same_message(): void {
		$versions = array( '2.0.0', '2.0.0-beta1', '9.9.9', '10.0.0', '1.5', 'v1.9.0', '1.04.0', '1.4.0-beta02', '1.4.0.beta2', '1.4.0-Beta2', null );
		$copies   = array();
		foreach ( $versions as $i => $version ) {
			$copies[ $i ] = $this->copy( 'refused-' . $i, $version );
		}

		$result = $this->request(
			array(
				'copies'   => array_map( static fn ( array $copy ): array => self::placed( $copy, 'plugin' ), $copies ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNothingLoaded( $result );
		$this->assertCount( count( $versions ), $result['reports'] );
		$texts = array();
		foreach ( $versions as $i => $version ) {
			$report = $this->reportFor( $result, $copies[ $i ]['folder'] );
			$text   = self::without( (string) $report['message'], $copies[ $i ]['folder'], $version ?? '' );
			$this->assertSame( 1, substr_count( $text, '{folder}' ), 'The report names the folder: ' . $text );
			$this->assertSame( 1, substr_count( $text, '{version}' ), 'The report quotes the version: ' . $text );
			$texts[ $version ?? 'no version' ] = $text;
		}
		$this->assertCount( 1, array_unique( $texts ), 'One message for the form and the major: ' . var_export( $texts, true ) );
	}

	/**
	 * A refused version's report names the folder, quotes the version and states the form, and every
	 * example version in it is one the loader accepts (Rob on #13, "Settled after the review of #17".
	 * Review of #17, follow-up 6).
	 */
	public function test_a_refused_versions_report_states_the_form_and_every_example_in_it_is_accepted(): void {
		$copy   = $this->copy( 'refused', '1.4.0-beta02' );
		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNothingLoaded( $result );
		$this->assertReports( $result, array( array( self::esc( $copy['folder'] ), self::quoted( '1.4.0-beta02' ) ) ) );
		$text = self::without( (string) $result['reports'][0]['message'], $copy['folder'], '1.4.0-beta02' );

		// The form: three numbers, a major of 0 or 1, the three labels and their number, and no
		// leading zero, which is the one thing 1.4.0-beta02 gets wrong.
		foreach ( array( 'three numbers', '0 or 1', '-alpha', '-beta', '-rc', 'leading zero' ) as $part ) {
			$this->assertStringContainsString( $part, $text, 'The report states the form: ' . $text );
		}

		// An example is a whole word that starts with a number and a dot, up to a space or a comma,
		// so that whatever follows the three numbers is part of it. A sentence's full stop is not.
		preg_match_all( '/(?<!\S)\d+\.[^\s,]*/', $text, $found );
		$examples = array_values( array_unique( array_map( static fn ( string $word ): string => rtrim( $word, '.' ), $found[0] ) ) );
		$this->assertNotSame( array(), $examples, 'The report gives an example: ' . $text );
		$this->assertNotSame( array(), preg_grep( '/-(?:alpha|beta|rc)/', $examples ), 'One example has a label: ' . $text );
		foreach ( $examples as $i => $example ) {
			$accepted = $this->copy( 'example-' . $i, $example );
			$ran      = $this->request(
				array(
					'copies'   => array( self::placed( $accepted, 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertRan( $ran, $accepted );
			$this->assertReports( $ran, array() );
		}
	}

	/**
	 * Each kind of report says why the copy was ignored, and no two kinds say the same (pull request
	 * #17, choice 6. Review of #17, follow-up 6).
	 */
	public function test_each_kind_of_report_says_why(): void {
		$good    = $this->copy( 'good', '1.1.0' );
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$late    = $this->copy( 'late', '1.9.0' );
		unlink( $broken['folder'] . '/src/boot.php' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $good, 'plugin' ),
					self::placed( $refused, 'plugin' ),
					self::placed( $broken, 'plugin' ),
					array(
						'folder'   => 'a-folder-for-a-bad-address',
						'address'  => '',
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
		$this->assertCount( 4, $result['reports'] );

		$this->assertStringContainsString( 'leading zero', (string) $this->reportFor( $result, $refused['folder'] )['message'] );
		$missing = (string) $this->reportFor( $result, $broken['folder'] )['message'];
		$this->assertStringContainsString( 'src/boot.php', $missing );
		$this->assertStringContainsString( 'missing', $missing );
		$this->assertStringContainsString( 'after_setup_theme', (string) $this->reportFor( $result, $late['folder'] )['message'] );
		$bad = (string) $this->reportFor( $result, 'a-folder-for-a-bad-address' )['message'];
		$this->assertStringContainsString( 'string', $bad );
		$this->assertStringContainsString( 'empty', $bad );

		$kinds = array(
			self::without( (string) $this->reportFor( $result, $refused['folder'] )['message'], $refused['folder'], '2.0.0' ),
			self::without( $missing, $broken['folder'], null ),
			self::without( (string) $this->reportFor( $result, $late['folder'] )['message'], $late['folder'], null ),
		);
		$this->assertCount( 3, array_unique( $kinds ) );
	}

	/**
	 * A bad argument and a late copy are reported as the call is made, and a folder that lacks a
	 * file and a refused version when the choice is made, at after_setup_theme (pull request #17,
	 * choice 7, which Rob's "Settled after the review of #17" gives the test writer as follow-up 7).
	 */
	public function test_a_bad_argument_and_a_late_copy_are_reported_as_the_call_is_made_and_the_rest_at_the_choice(): void {
		$good    = $this->copy( 'good', '1.1.0' );
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$late    = $this->copy( 'late', '1.9.0' );
		$empty   = self::$sandbox . '/empty/mood-ring';
		mkdir( $empty . '/src', 0777, true );
		$empty = (string) realpath( $empty );
		unlink( $broken['folder'] . '/src/boot.php' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $good, 'plugin' ),
					self::placed( $refused, 'plugin' ),
					self::placed( $broken, 'plugin' ),
					array(
						'folder'   => $empty,
						'address'  => 'https://example.test/empty/mood-ring',
						'entry'    => $good['folder'],
						'position' => 'plugin',
						'major'    => 1,
					),
					array(
						'folder'   => 'a-folder-for-a-bad-address',
						'address'  => 7,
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
		$this->assertCount( 5, $result['reports'] );
		$this->assertSame( 'after_setup_theme', $this->reportFor( $result, $refused['folder'] )['during'], 'A refused version is reported when the choice is made.' );
		$this->assertSame( 'after_setup_theme', $this->reportFor( $result, $broken['folder'] )['during'], 'A folder without src/boot.php is reported when the choice is made.' );
		$this->assertSame( 'after_setup_theme', $this->reportFor( $result, $empty )['during'], 'A folder without mood-ring.php is reported when the choice is made.' );
		$this->assertNull( $this->reportFor( $result, 'a-folder-for-a-bad-address' )['during'], 'A bad argument is reported as the plugin\'s file is included.' );
		$this->assertNull( $this->reportFor( $result, $late['folder'] )['during'], 'A late copy is reported as the call is made.' );
		$this->assertSame(
			array( 'a-folder-for-a-bad-address', 'after_setup_theme', 'after_setup_theme', 'after_setup_theme', $late['folder'] ),
			array_map(
				static fn ( array $report ): string => str_contains( (string) $report['message'], 'a-folder-for-a-bad-address' ) ? 'a-folder-for-a-bad-address' : ( str_contains( (string) $report['message'], self::esc( $late['folder'] ) ) ? $late['folder'] : (string) $report['during'] ),
				$result['reports']
			),
			'The bad argument first, as its call is made, then the choice, then the late copy.'
		);
	}

	/**
	 * A late copy on the request that activates a plugin: core defines WP_SANDBOX_SCRAPING as true
	 * just before it includes the plugin, after after_setup_theme. And a theme's copy late in each
	 * way on the file editors' loopback request, where core defines it before any plugin.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function sandboxed_late_copies(): array {
		return array(
			'a plugin activated after after_setup_theme'  => array(
				array(
					'position' => 'late',
					'sandbox'  => true,
				),
				array(),
			),
			'a theme announcing at priority -1'           => array(
				array(
					'position' => 'theme-setup',
					'priority' => -1,
				),
				array( 'sandbox' => true ),
			),
			'a theme announcing at priority 0'            => array(
				array(
					'position' => 'theme-setup',
					'priority' => 0,
				),
				array( 'sandbox' => true ),
			),
			'a theme announcing at priority 10'           => array(
				array(
					'position' => 'theme-setup',
					'priority' => 10,
				),
				array( 'sandbox' => true ),
			),
			'a copy late after the hook, on the loopback' => array( array( 'position' => 'late' ), array( 'sandbox' => true ) ),
		);
	}

	/**
	 * Where WP_SANDBOX_SCRAPING is defined and true, a late copy is still ignored and is not
	 * reported. Though it is the newest, an older copy announced on time runs (Rob on #13, "Settled
	 * after the review of #17", Activation).
	 *
	 * @dataProvider sandboxed_late_copies
	 *
	 * @param array<string, mixed> $late_as  How the late copy is placed.
	 * @param array<string, mixed> $scenario What the request adds.
	 */
	public function test_where_wordpress_sandboxes_an_include_a_late_copy_is_ignored_and_not_reported( array $late_as, array $scenario ): void {
		$older = $this->copy( 'older', '1.1.0' );
		$late  = $this->copy( 'late', '1.9.0' );

		$beside = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), $late_as + $late + array( 'major' => 1 ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			) + $scenario
		);
		$this->assertNewerRan( $beside, $older, $late );
		$this->assertReports( $beside, array() );

		$alone = $this->request(
			array(
				'copies'   => array( $late_as + $late + array( 'major' => 1 ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			) + $scenario
		);
		$this->assertNothingLoaded( $alone );
		$this->assertReports( $alone, array() );
	}

	/**
	 * Where WP_SANDBOX_SCRAPING is defined as false, a late copy is reported as usual: only a true
	 * value counts, as core's own reader tests it (pull request #17, choice 11).
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function late_copies_with_the_constant_false(): array {
		return array(
			'a plugin, defined false before it'           => array(
				array(
					'position' => 'late',
					'sandbox'  => false,
				),
				array(),
			),
			'a theme at priority -1, defined false first' => array(
				array(
					'position' => 'theme-setup',
					'priority' => -1,
				),
				array( 'sandbox' => false ),
			),
			'a plugin, defined as 0'                      => array(
				array(
					'position' => 'late',
					'sandbox'  => 0,
				),
				array(),
			),
		);
	}

	/**
	 * Where WP_SANDBOX_SCRAPING is defined but not true, a late copy is ignored and reported once, as
	 * any other late copy is (Rob on #13, "Settled after the review of #17": "Any other late copy is
	 * reported as before").
	 *
	 * @dataProvider late_copies_with_the_constant_false
	 *
	 * @param array<string, mixed> $late_as  How the late copy is placed.
	 * @param array<string, mixed> $scenario What the request adds.
	 */
	public function test_where_the_constant_is_not_true_a_late_copy_is_reported_as_usual( array $late_as, array $scenario ): void {
		$older = $this->copy( 'older', '1.1.0' );
		$late  = $this->copy( 'late', '1.9.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), $late_as + $late + array( 'major' => 1 ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			) + $scenario
		);
		$this->assertNewerRan( $result, $older, $late );
		$this->assertReports( $result, array( array( self::esc( $late['folder'] ), 'after_setup_theme' ) ) );
	}

	/**
	 * On a request where WP_SANDBOX_SCRAPING is defined from the start, only a late copy goes
	 * unreported: a bad argument, a folder that lacks a file and a refused version are reported, and
	 * the newest copy announced on time is chosen (pull request #17, round three).
	 */
	public function test_where_wordpress_sandboxes_an_include_every_other_copy_is_chosen_or_reported_as_before(): void {
		$older   = $this->copy( 'older', '1.1.0' );
		$newer   = $this->copy( 'newer', '1.2.0' );
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$late    = $this->copy( 'late', '1.9.0' );
		unlink( $broken['folder'] . '/src/boot.php' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $older, 'plugin' ),
					self::placed( $refused, 'plugin' ),
					self::placed( $broken, 'plugin' ),
					array(
						'folder'   => '',
						'address'  => 'https://example.test/x/mood-ring',
						'entry'    => $older['folder'],
						'position' => 'plugin',
						'major'    => 1,
					),
					self::placed( $newer, 'theme' ),
					self::placed( $late, 'late' ),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
				'sandbox'  => true,
			)
		);

		$this->assertNewerRan( $result, $newer, $older );
		$this->assertCount( 3, $result['reports'], var_export( $result['reports'], true ) );
		$this->reportFor( $result, $refused['folder'] );
		$this->reportFor( $result, $broken['folder'] );
		$this->reportFor( $result, 'https://example.test/x/mood-ring' );
		foreach ( $result['reports'] as $report ) {
			$this->assertStringNotContainsString( self::esc( $late['folder'] ), (string) $report['message'] );
		}
	}

	/**
	 * A late copy announced before WP_SANDBOX_SCRAPING is defined is reported, and one announced after
	 * it is not: the constant is read as each late copy is announced (pull request #17, round three,
	 * consequence 2).
	 */
	public function test_a_late_copy_announced_before_wordpress_sandboxes_an_include_is_still_reported(): void {
		$older  = $this->copy( 'older', '1.1.0' );
		$first  = $this->copy( 'first', '1.8.0' );
		$second = $this->copy( 'second', '1.9.0' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $older, 'plugin' ),
					self::placed( $first, 'late' ),
					array( 'sandbox' => true ) + self::placed( $second, 'late' ),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertRan( $result, $older );
		$this->assertReports( $result, array( array( self::esc( $first['folder'] ) ) ) );
	}

	/**
	 * What src/boot.php may return that PHP cannot call.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function boots_that_return_nothing_php_can_call(): array {
		$class = "final class MoodRingTestNoBoot {\n"
			. "\tpublic static function run() { return null; }\n"
			. "\tprivate static function hidden() { return null; }\n"
			. "}\n";
		return array(
			'no return at all'                      => array( '// It returns nothing, so require gives 1.' ),
			'null'                                  => array( 'return null;' ),
			'the name of no function'               => array( "return 'mood_ring_no_such_function_anywhere';" ),
			'an empty list'                         => array( 'return array();' ),
			'an object that is not callable'        => array( 'return new \stdClass();' ),
			'false'                                 => array( 'return false;' ),
			'true'                                  => array( 'return true;' ),
			'zero'                                  => array( 'return 0;' ),
			'an empty string'                       => array( "return '';" ),
			'a class and a misspelt method'         => array( $class . "return array( 'MoodRingTestNoBoot', 'rnu' );" ),
			'a class and a private method'          => array( $class . "return array( 'MoodRingTestNoBoot', 'hidden' );" ),
			'a class::method string with no method' => array( $class . "return 'MoodRingTestNoBoot::rnu';" ),
			'a list of three'                       => array( $class . "return array( 'MoodRingTestNoBoot', 'run', 'run' );" ),
		);
	}

	/**
	 * The boot report as #31 settled its words, with the folder and the version as they are printed.
	 *
	 * @param string $folder  The copy's folder, less the slashes at its end.
	 * @param string $version The version its entry file states.
	 */
	private static function boot_report( string $folder, string $version ): string {
		return 'Mood Ring 1 did not load. It chose the copy in ' . self::esc( $folder ) . ', whose version is ' . self::quoted( $version )
			. ', and that copy\'s src/boot.php did not return anything PHP can call. No other copy was tried, because one copy\'s src/boot.php had already run.';
	}

	/**
	 * Written as what is allowed: the boot report reads, in full, "Mood Ring 1 did not load. It chose
	 * the copy in <folder>, whose version is "<version>", and that copy's src/boot.php did not return
	 * anything PHP can call. No other copy was tried, because one copy's src/boot.php had already
	 * run.", with the folder less the slashes at its end and the version each passed through
	 * esc_html(). A report of any other words fails, whatever the boot file returned, whatever the
	 * folder ends in, and with or without a sound copy beside it (#31, "Settled": "did not return
	 * anything PHP can call". Decision 29. Review of #29, follow-up 1. Pull request #45, "For the test
	 * writer").
	 *
	 * @dataProvider boots_that_return_nothing_php_can_call
	 *
	 * @param string $php What src/boot.php does.
	 */
	public function test_the_boot_report_says_the_boot_did_not_return_anything_php_can_call( string $php ): void {
		$sound = $this->copy( 'sound', '0.1.0' );
		$cases = array(
			array( 'chosen', '1.9.0', '' ),
			array( 'a<i>&"q\' &amp;', '1.5.0-rc.2', '/' ),
			array( 'zero', '0.4.0-alpha1', '\\//' ),
		);
		foreach ( $cases as [ $name, $version, $ending ] ) {
			$copy = $this->copy( $name, $version );
			self::boot( $copy, $php );
			foreach ( array( array(), array( self::placed( $sound, 'plugin' ) ) ) as $others ) {
				$result = $this->request(
					array(
						'copies'   => array_merge(
							$others,
							array(
								array(
									'folder'   => $copy['folder'] . $ending,
									'entry'    => $copy['folder'],
									'position' => 'theme',
									'address'  => $copy['address'],
									'major'    => 1,
								),
							)
						),
						'products' => array( self::product() ),
						'screen'   => self::MARKED,
					)
				);
				$this->assertNothingLoaded( $result );
				$this->assertReports( $result, array( array() ) );
				$this->assertSame( self::boot_report( $copy['folder'], $version ), $result['reports'][0]['message'], 'The boot report reads as #31 settled it.' );
				$this->assertSame( 'after_setup_theme', $result['reports'][0]['during'] );
				$this->assertContains( $copy['folder'], $result['escaped'], 'esc_html() was given the folder less its slashes.' );
				$this->assertContains( $version, $result['escaped'], 'esc_html() was given the version.' );
			}
		}
	}

	/**
	 * A chosen copy whose src/boot.php returns nothing PHP can call is reported once, while after_setup_theme
	 * fires, with its folder and its version. Mood Ring does not load: no signal, no stylesheet, and
	 * no product draws (Rob on #13, "Settled after the review of #17").
	 *
	 * @dataProvider boots_that_return_nothing_php_can_call
	 *
	 * @param string $php What src/boot.php does.
	 */
	public function test_a_chosen_copy_whose_boot_returns_nothing_php_can_call_is_reported_and_mood_ring_does_not_load( string $php ): void {
		$copy = $this->copy( 'chosen', '1.9.0' );
		self::boot( $copy, $php );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNothingLoaded( $result );
		$this->assertSame( array(), $result['registered'], 'No stylesheet is registered.' );
		$this->assertContains( $copy['folder'] . '/src/boot.php', array_map( 'realpath', self::included_from( $result, $copy['folder'] ) ), 'The chosen copy\'s src/boot.php ran.' );
		$this->assertReports( $result, array( array( self::esc( $copy['folder'] ), self::quoted( '1.9.0' ) ) ) );
		$this->assertSame( 'after_setup_theme', $result['reports'][0]['during'] );
		$this->assertStringNotContainsString( $copy['folder'] . '/', (string) $result['reports'][0]['message'], 'The folder is named without a trailing slash.' );
	}

	/**
	 * When the chosen copy's src/boot.php returns nothing PHP can call, no other copy is tried: an older,
	 * sound copy's src/boot.php is never included, wherever either sits and whichever comes first
	 * (Rob on #13, "Settled after the review of #17").
	 */
	public function test_when_the_chosen_copys_boot_returns_nothing_php_can_call_no_other_copy_is_tried(): void {
		$broken = $this->copy( 'broken', '1.9.0' );
		$sound  = $this->copy( 'sound', '1.1.0' );
		self::boot( $broken, 'return null;' );

		foreach ( array( array( 'plugin', 'theme' ), array( 'theme', 'plugin' ), array( 'plugin', 'plugin' ) ) as $at ) {
			foreach ( array( true, false ) as $broken_first ) {
				$copies = array( self::placed( $broken, $at[0] ), self::placed( $sound, $at[1] ) );
				$result = $this->request(
					array(
						'copies'   => $broken_first ? $copies : array_reverse( $copies ),
						'products' => array( self::product() ),
						'screen'   => self::MARKED,
					)
				);
				$this->assertNothingLoaded( $result );
				$this->assertSame( array(), $result['registered'] );
				$this->assertSame(
					array( $sound['folder'] . '/mood-ring.php' ),
					array_map( 'realpath', self::included_from( $result, $sound['folder'] ) ),
					'Of the sound copy, only its entry file is read.'
				);
				$this->assertReports( $result, array( array( self::esc( $broken['folder'] ), self::quoted( '1.9.0' ) ) ) );
			}
		}
	}

	/**
	 * With after_setup_theme fired twice, a chosen copy whose src/boot.php returns nothing PHP can call is
	 * still reported once, and its src/boot.php runs once (Rob on #13: each is reported once).
	 */
	public function test_a_chosen_copy_whose_boot_returns_nothing_php_can_call_is_reported_once(): void {
		$copy = $this->copy( 'chosen', '1.9.0' );
		self::boot( $copy, "\$GLOBALS['moodring_site']['saw']['boot'] = ( \$GLOBALS['moodring_site']['saw']['boot'] ?? 0 ) + 1;\nreturn null;" );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
				'setup'    => 2,
			)
		);
		$this->assertNothingLoaded( $result );
		$this->assertSame( array( 'boot' => 1 ), $result['saw'] );
		$this->assertReports( $result, array( array( self::esc( $copy['folder'] ), self::quoted( '1.9.0' ) ) ) );
	}

	/**
	 * The report for a src/boot.php that returns nothing PHP can call escapes the folder through esc_html(),
	 * as every report does (AGENTS.md rule 11).
	 */
	public function test_the_report_for_a_boot_that_returns_nothing_php_can_call_escapes_the_folder(): void {
		$copy = $this->copy( 'a<i>&"q\'', '1.9.0' );
		self::boot( $copy, 'return array();' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertReports( $result, array( array( self::esc( $copy['folder'] ), self::quoted( '1.9.0' ) ) ) );
		$this->assertStringNotContainsString( $copy['folder'], (string) $result['reports'][0]['message'] );
		$this->assertContains( $copy['folder'], $result['escaped'], 'The folder is passed to esc_html() as given.' );
		$this->assertContains( '1.9.0', $result['escaped'], 'The version is passed to esc_html().' );
	}

	/**
	 * A sound copy's src/boot.php returns something PHP can call, and nothing is reported (Rob on #13, "Settled
	 * after the review of #17": only a boot file that returns nothing PHP can call is reported).
	 */
	public function test_a_chosen_copy_whose_boot_returns_something_php_can_call_is_not_reported(): void {
		$copy = $this->copy( 'sound', '1.9.0' );
		$code = (string) file_get_contents( $copy['folder'] . '/src/boot.php' );
		file_put_contents( $copy['folder'] . '/src/boot.php', $code . "\n" );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertRan( $result, $copy );
		$this->assertReports( $result, array() );
	}

	/**
	 * Every kind of report on one site, with after_setup_theme fired twice: each ignored copy, and
	 * the chosen copy whose src/boot.php returns nothing PHP can call, is reported once, and nothing else is
	 * (Rob on #13, "Settled after the review of #17": each ignored copy is reported once).
	 */
	public function test_with_every_kind_of_report_on_one_site_each_is_made_once(): void {
		$sound   = $this->copy( 'sound', '1.1.0' );
		$chosen  = $this->copy( 'chosen', '1.7.0' );
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$late    = $this->copy( 'late', '1.9.0' );
		unlink( $broken['folder'] . '/src/boot.php' );
		self::boot( $chosen, 'return null;' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $sound, 'plugin' ),
					self::placed( $refused, 'plugin' ),
					array(
						'folder'   => 'a-bad-address',
						'address'  => null,
						'entry'    => $sound['folder'],
						'position' => 'plugin',
						'major'    => 1,
					),
					self::placed( $chosen, 'theme' ),
					self::placed( $broken, 'theme' ),
					self::placed( $late, 'late' ),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
				'setup'    => 2,
			)
		);

		$this->assertNothingLoaded( $result );
		$this->assertCount( 5, $result['reports'], var_export( $result['reports'], true ) );
		foreach ( array( $refused['folder'], 'a-bad-address', $chosen['folder'], $broken['folder'], $late['folder'] ) as $folder ) {
			$this->reportFor( $result, $folder );
		}
		$this->assertStringContainsString( self::quoted( '1.7.0' ), (string) $this->reportFor( $result, $chosen['folder'] )['message'] );
		foreach ( $result['reports'] as $report ) {
			$this->assertStringNotContainsString( self::esc( $sound['folder'] ), (string) $report['message'], 'A copy that was not ignored is not reported.' );
		}
	}

	/**
	 * Which of the two arguments ends in a slash.
	 *
	 * @return array<string, array{0: bool, 1: bool}>
	 */
	public static function trailing_slashes(): array {
		return array(
			'the folder'  => array( true, false ),
			'the address' => array( false, true ),
			'both'        => array( true, true ),
		);
	}

	/**
	 * A folder or an address that ends in a slash loads Mood Ring as one without it does: the same
	 * files, the same classes, the same stylesheet at the same address, and the same signal (Rob on
	 * #13, "Settled after the review of #17". Review of #17, follow-up 8).
	 *
	 * @dataProvider trailing_slashes
	 *
	 * @param bool $folder_slash  Whether the folder ends in a slash.
	 * @param bool $address_slash Whether the address ends in a slash.
	 */
	public function test_a_folder_or_an_address_that_ends_in_a_slash_loads_as_one_without_it( bool $folder_slash, bool $address_slash ): void {
		$older = $this->copy( 'older', '1.1.0' );
		$newer = $this->copy( 'newer', '1.2.0' );
		$runs  = array();
		foreach ( array( false, true ) as $slashed ) {
			$given  = array(
				'folder'   => $newer['folder'] . ( $slashed && $folder_slash ? '/' : '' ),
				'address'  => $newer['address'] . ( $slashed && $address_slash ? '/' : '' ),
				'entry'    => $newer['folder'],
				'position' => 'theme',
				'major'    => 1,
			);
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $older, 'plugin' ), $given ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $newer, $older );
			$this->assertReports( $result, array() );
			$this->assertSame( array( array( 'mood-ring-1', $newer['address'] . '/dist/mood-ring.css', '1.2.0' ) ), $result['registered'] );
			unset( $result['functions'] );
			$runs[] = $result;
		}
		$this->assertSame( $runs[0], $runs[1], 'The same result with a trailing slash as without.' );
	}

	/**
	 * A copy recorded with a trailing slash on its folder is reported as one without it, when its
	 * folder lacks a file, its version is refused, or its src/boot.php returns nothing PHP can call (Rob on
	 * #13, "Settled after the review of #17"). The late and bad-argument reports are left out: see
	 * the pull request.
	 */
	public function test_a_folder_that_ends_in_a_slash_is_reported_as_one_without_it(): void {
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$chosen  = $this->copy( 'chosen', '1.9.0' );
		unlink( $broken['folder'] . '/src/boot.php' );
		self::boot( $chosen, 'return null;' );

		foreach ( array( $refused, $broken, $chosen ) as $copy ) {
			$messages = array();
			foreach ( array( '', '/' ) as $slash ) {
				$result     = $this->request(
					array(
						'copies'   => array(
							array(
								'folder'   => $copy['folder'] . $slash,
								'address'  => $copy['address'] . $slash,
								'entry'    => $copy['folder'],
								'position' => 'plugin',
								'major'    => 1,
							),
						),
						'products' => array( self::product() ),
						'screen'   => self::MARKED,
					)
				);
				$messages[] = array_column( $result['reports'], 'message' );
			}
			$this->assertCount( 1, $messages[0] );
			$this->assertSame( $messages[0], $messages[1], 'Reported the same with a slash as without: ' . $copy['folder'] );
		}
	}

	/**
	 * This repository's own Version header is one the loader accepts, so a copy made from it is not
	 * refused on every site that bundles it (Rob on #13, "Settled after the review of #17". Review of
	 * #17, follow-up 11).
	 */
	public function test_this_repositorys_own_version_header_is_one_the_loader_accepts(): void {
		$copy = $this->copy( 'own', '0.0.0' );
		copy( self::root() . '/mood-ring.php', $copy['folder'] . '/mood-ring.php' );
		$this->assertFileEquals( self::root() . '/mood-ring.php', $copy['folder'] . '/mood-ring.php' );
		if ( 1 !== preg_match( '/^\s*\*\s*Version:\s*(\S+)\s*$/m', (string) file_get_contents( self::root() . '/mood-ring.php' ), $stated ) ) {
			$this->fail( 'This repository\'s mood-ring.php states its version in a "Version:" header.' );
		}

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertRan( $result, $copy );
		$this->assertReports( $result, array() );
		$this->assertSame( array( array( 'mood-ring-1', $copy['address'] . '/dist/mood-ring.css', $stated[1] ) ), $result['registered'] );
	}

	/*
	 * Issue #19: the request that uninstalls a plugin, the folder in every report, arguments that
	 * are nothing but slashes, what src/boot.php may return, and the labels a version may carry.
	 */

	/**
	 * The hook core's uninstall_plugin() fires before it includes the main file of a plugin that
	 * registered an uninstall hook and has no uninstall.php.
	 */
	private const UNINSTALL = 'pre_uninstall_plugin';

	/**
	 * A copy announced late, after the given hooks have fired.
	 *
	 * @param array{folder: string, address: string} $copy  The copy.
	 * @param array<int, string>                     $fire  The hooks fired just before its entry file is included.
	 * @param array<string, mixed>                   $extra Anything else the copy carries, such as sandbox.
	 * @return array<string, mixed>
	 */
	private static function late( array $copy, array $fire = array(), array $extra = array() ): array {
		return $extra + array( 'fire' => $fire ) + self::placed( $copy, 'late' );
	}

	/**
	 * How WP_SANDBOX_SCRAPING stands on the uninstall request: not defined, defined false or 0, or
	 * defined true.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function sandbox_states(): array {
		return array(
			'the constant not defined' => array( array() ),
			'the constant false'       => array( array( 'sandbox' => false ) ),
			'the constant 0'           => array( array( 'sandbox' => 0 ) ),
			'the constant true'        => array( array( 'sandbox' => true ) ),
		);
	}

	/**
	 * Once pre_uninstall_plugin has fired, a late copy is ignored and not reported: alone, nothing
	 * loads, and beside an older copy announced on time, the older one runs though the late one is
	 * newer. Nothing is passed to esc_html(). This holds whatever WP_SANDBOX_SCRAPING says (#19,
	 * "Settled", Uninstall (1). Decision 19).
	 *
	 * @dataProvider sandbox_states
	 *
	 * @param array<string, mixed> $sandbox How the constant stands.
	 */
	public function test_once_wordpress_begins_to_uninstall_a_plugin_a_late_copy_is_ignored_and_not_reported( array $sandbox ): void {
		$older = $this->copy( 'older', '1.1.0' );
		$late  = $this->copy( 'late', '1.9.0' );

		$beside = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), self::late( $late, array( self::UNINSTALL ), $sandbox ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertSame( 1, $beside['did'][ self::UNINSTALL ] ?? 0, 'The stand-in fired the hook.' );
		$this->assertNewerRan( $beside, $older, $late );
		$this->assertReports( $beside, array() );
		$this->assertSame( array(), $beside['escaped'], 'Nothing is escaped for a copy that is not reported.' );

		$alone = $this->request(
			array(
				'copies'   => array( self::late( $late, array( self::UNINSTALL ), $sandbox ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNothingLoaded( $alone );
		$this->assertSame( array(), $alone['registered'] );
		$this->assertSame( array( $late['folder'] . '/mood-ring.php' ), array_map( 'realpath', self::included_from( $alone, $late['folder'] ) ), 'Of the late copy, only its entry file is read.' );
		$this->assertReports( $alone, array() );
		$this->assertSame( array(), $alone['escaped'] );
	}

	/**
	 * Hooks that are not the one core fires before it uninstalls: the ones it fires next to it, the
	 * one fired for the plugin's own uninstall hook, and names that differ by a letter.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function other_hooks(): array {
		$named = array();
		foreach ( array( 'delete_plugin', 'deleted_plugin', 'uninstall_product/product.php', 'activate_plugin', 'activated_plugin', 'deactivate_plugin', 'pre_uninstall_plugins', 'uninstall_plugin', 'pre_install_plugin' ) as $hook ) {
			$named[ $hook ] = array( $hook );
		}
		return $named;
	}

	/**
	 * Without pre_uninstall_plugin, a late copy is reported as before, whatever else has fired: only
	 * that hook says the request uninstalls a plugin (#19, Uninstall (1). Decision 19: "Any other
	 * late copy is reported").
	 *
	 * @dataProvider other_hooks
	 *
	 * @param string $hook A hook that is not pre_uninstall_plugin.
	 */
	public function test_without_pre_uninstall_plugin_a_late_copy_is_reported_whatever_else_has_fired( string $hook ): void {
		$older = $this->copy( 'older', '1.1.0' );
		$late  = $this->copy( 'late', '1.9.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), self::late( $late, array( $hook ) ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertSame( 1, $result['did'][ $hook ] ?? 0, 'The stand-in fired ' . $hook );
		$this->assertNewerRan( $result, $older, $late );
		$this->assertReports( $result, array( array( self::esc( $late['folder'] ), 'after_setup_theme' ) ) );
	}

	/**
	 * On one request, a late copy announced before pre_uninstall_plugin fires is reported, and every
	 * late copy announced after it is not, the first and the ones after: the hook is read as each
	 * late copy is announced, and stays fired to the end of the request (#29, consequences 1 and 2).
	 */
	public function test_a_late_copy_is_reported_only_if_announced_before_the_uninstall_hook_fires(): void {
		$older  = $this->copy( 'older', '1.1.0' );
		$before = $this->copy( 'before', '1.8.0' );
		$during = $this->copy( 'during', '1.9.0' );
		$after  = $this->copy( 'after', '1.7.0' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $older, 'plugin' ),
					self::late( $before ),
					self::late( $during, array( self::UNINSTALL ) ),
					self::late( $after ),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertRan( $result, $older );
		$this->assertReports( $result, array( array( self::esc( $before['folder'] ), 'after_setup_theme' ) ) );
	}

	/**
	 * A bad argument is reported once pre_uninstall_plugin has fired, on time or late, with
	 * WP_SANDBOX_SCRAPING true as well: only a late copy goes unreported (#29, "For the test-writer",
	 * change 1. Decision 19).
	 */
	public function test_once_wordpress_begins_to_uninstall_a_plugin_a_bad_argument_is_still_reported(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$bad   = $this->copy( 'bad', '1.9.0' );

		foreach ( array( array(), array( 'sandbox' => true ) ) as $sandbox ) {
			$result = $this->request(
				array(
					'copies'   => array(
						self::placed( $older, 'plugin' ),
						array(
							'folder'  => $bad['folder'] . '/',
							'address' => '',
							'entry'   => $bad['folder'],
						) + self::late( $bad, array( self::UNINSTALL ), $sandbox ),
						array(
							'folder'  => 7,
							'address' => $bad['address'],
							'entry'   => $bad['folder'],
						) + self::late( $bad ),
					),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $older, $bad );
			$this->assertReports(
				$result,
				array(
					array( self::quoted( $bad['folder'] . '/' ), '""' ),
					array( 'integer', self::quoted( $bad['address'] ) ),
				)
			);
		}
	}

	/**
	 * Where pre_uninstall_plugin has fired before any plugin is included, which core never does, the
	 * newest copy announced on time is still chosen, and a bad argument, a folder that lacks a file
	 * and a refused version are reported as before. Only the late copy is not (#29, change 1:
	 * "Elsewhere the hook changes nothing").
	 */
	public function test_the_uninstall_hook_changes_nothing_but_the_report_for_a_late_copy(): void {
		$older   = $this->copy( 'older', '1.1.0' );
		$newer   = $this->copy( 'newer', '1.2.0' );
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$late    = $this->copy( 'late', '1.9.0' );
		unlink( $broken['folder'] . '/src/boot.php' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $older, 'plugin' ),
					self::placed( $refused, 'plugin' ),
					self::placed( $broken, 'plugin' ),
					array(
						'folder'   => 'a-folder-for-a-bad-address',
						'address'  => null,
						'entry'    => $older['folder'],
						'position' => 'plugin',
						'major'    => 1,
					),
					self::placed( $newer, 'theme' ),
					self::placed( $late, 'late' ),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
				'fire'     => array( self::UNINSTALL ),
			)
		);

		$this->assertNewerRan( $result, $newer, $older );
		$this->assertCount( 3, $result['reports'], var_export( $result['reports'], true ) );
		$this->reportFor( $result, $refused['folder'] );
		$this->reportFor( $result, $broken['folder'] );
		$this->reportFor( $result, 'a-folder-for-a-bad-address' );
		foreach ( $result['reports'] as $report ) {
			$this->assertStringNotContainsString( self::esc( $late['folder'] ), (string) $report['message'] );
		}

		// A chosen copy whose src/boot.php returns nothing PHP can call is reported there too.
		$chosen = $this->copy( 'chosen', '1.9.0' );
		self::boot( $chosen, 'return null;' );
		$boot = $this->request(
			array(
				'copies'   => array( self::placed( $chosen, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
				'fire'     => array( self::UNINSTALL ),
			)
		);
		$this->assertNothingLoaded( $boot );
		$this->assertReports( $boot, array( array( self::esc( $chosen['folder'] ), self::quoted( '1.9.0' ) ) ) );
	}

	/**
	 * What a folder may end in: one or more slashes and backslashes, in any mix.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function folder_endings(): array {
		return array(
			'a slash'                  => array( '/' ),
			'a backslash'              => array( '\\' ),
			'two slashes'              => array( '//' ),
			'two backslashes'          => array( '\\\\' ),
			'slashes and backslashes'  => array( '/\\/' ),
			'backslashes then slashes' => array( '\\\\//' ),
		);
	}

	/**
	 * A late copy is reported with its folder trimmed of every slash and backslash at its end: the
	 * message is the one made for the same folder given without them, and the trimmed folder is
	 * what esc_html() was given (#19, "Settled", The folder in a report (2) and A trailing backslash
	 * (6). Decision 19).
	 *
	 * @dataProvider folder_endings
	 *
	 * @param string $ending What the folder ends in.
	 */
	public function test_the_late_report_names_the_folder_without_what_it_ends_in( string $ending ): void {
		$older    = $this->copy( 'older', '1.1.0' );
		$late     = $this->copy( 'late', '1.9.0' );
		$messages = array();
		foreach ( array( '', $ending ) as $given ) {
			$result = $this->request(
				array(
					'copies'   => array(
						self::placed( $older, 'plugin' ),
						array(
							'folder' => $late['folder'] . $given,
							'entry'  => $late['folder'],
						) + self::late( $late ),
					),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $older, $late );
			$this->assertReports( $result, array( array( self::esc( $late['folder'] ), 'after_setup_theme' ) ) );
			$this->assertContains( $late['folder'], $result['escaped'], 'esc_html() was given the trimmed folder.' );
			$this->assertNotContains( $late['folder'] . $given, '' === $given ? array() : $result['escaped'], 'esc_html() was not given the folder as it was given.' );
			$messages[] = $result['reports'][0]['message'];
		}
		$this->assertSame( $messages[0], $messages[1], 'The late report is the same with ' . $ending . ' at the folder\'s end as without.' );
	}

	/**
	 * Every report that names a copy's folder, of each kind, is the same whatever slashes and
	 * backslashes the folder ends in: a refused version, a folder that lacks src/boot.php, a folder
	 * that lacks mood-ring.php, a chosen copy whose src/boot.php returns nothing PHP can call, and a late copy
	 * (#19, (2) and (6). Decision 19: "a report names the copy's folder without a trailing slash").
	 */
	public function test_every_report_that_names_a_folder_names_it_without_what_it_ends_in(): void {
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$chosen  = $this->copy( 'chosen', '1.9.0' );
		$late    = $this->copy( 'late', '1.9.0' );
		$older   = $this->copy( 'older', '1.1.0' );
		$empty   = self::$sandbox . '/empty/mood-ring';
		mkdir( $empty . '/src', 0777, true );
		$empty = (string) realpath( $empty );
		unlink( $broken['folder'] . '/src/boot.php' );
		self::boot( $chosen, 'return null;' );

		$kinds = array(
			'refused' => array( $refused['folder'], $refused['folder'], 'plugin', array() ),
			'broken'  => array( $broken['folder'], $broken['folder'], 'plugin', array() ),
			'empty'   => array( $empty, $older['folder'], 'plugin', array() ),
			'chosen'  => array( $chosen['folder'], $chosen['folder'], 'plugin', array() ),
			'late'    => array( $late['folder'], $late['folder'], 'late', array( self::placed( $older, 'plugin' ) ) ),
		);
		foreach ( $kinds as $kind => [ $folder, $entry, $position, $others ] ) {
			$messages = array();
			foreach ( array( '', '/', '\\', '//\\', '\\/' ) as $ending ) {
				$result = $this->request(
					array(
						'copies'   => array_merge(
							$others,
							array(
								array(
									'folder'   => $folder . $ending,
									'address'  => 'https://example.test/' . $kind . '/mood-ring/',
									'entry'    => $entry,
									'position' => $position,
									'major'    => 1,
								),
							)
						),
						'products' => array( self::product() ),
						'screen'   => self::MARKED,
					)
				);
				$this->assertCount( 1, $result['reports'], $kind . ' with ' . $ending . ': ' . var_export( $result['reports'], true ) );
				$this->assertStringContainsString( 'the copy in ' . self::esc( $folder ) . ',', (string) $result['reports'][0]['message'], $kind . ' with ' . $ending );
				$messages[ $ending ] = $result['reports'][0]['message'];
			}
			$this->assertCount( 1, array_unique( $messages ), 'The ' . $kind . ' report is the same whatever the folder ends in: ' . var_export( $messages, true ) );
		}
	}

	/**
	 * The bad-argument report shows the folder and the address as they were given, slashes and
	 * backslashes at the end included, and esc_html() is given them as they were given (#19, (2):
	 * "The bad-argument report still shows the folder and the address as they were given").
	 */
	public function test_the_bad_argument_report_shows_the_folder_and_the_address_as_given(): void {
		$bad   = $this->copy( 'bad', '1.9.0' );
		$good  = $this->copy( 'good', '1.1.0' );
		$cases = array(
			array( $bad['folder'] . '/', '' ),
			array( $bad['folder'] . '\\', null ),
			array( $bad['folder'] . '//\\', '/' ),
			array( '', $bad['address'] . '/' ),
			array( '\\', $bad['address'] . '//' ),
			array( 7, $bad['address'] . '/' ),
		);
		foreach ( $cases as [ $folder, $address ] ) {
			$result = $this->request(
				array(
					'copies'   => array(
						self::placed( $good, 'plugin' ),
						array(
							'folder'   => $folder,
							'address'  => $address,
							'entry'    => $bad['folder'],
							'position' => 'plugin',
							'major'    => 1,
						),
					),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $good, $bad );
			$shown = array();
			foreach ( array( $folder, $address ) as $value ) {
				if ( is_string( $value ) ) {
					$shown[] = self::quoted( $value );
					$this->assertContains( $value, $result['escaped'], 'esc_html() was given ' . $value . ' as it was given.' );
				}
			}
			$this->assertReports( $result, array( $shown ) );
			if ( is_string( $folder ) && is_string( $address ) ) {
				$this->assertStringContainsString( self::quoted( $folder ) . ' as the folder and ' . self::quoted( $address ) . ' as the address', (string) $result['reports'][0]['message'] );
			}
		}
	}

	/**
	 * Folders that are nothing but slashes and backslashes.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function slash_only_folders(): array {
		$named = array();
		foreach ( array( '/', '//', '\\', '\\\\', '/\\/', '\\\\//' ) as $folder ) {
			$named[ 'a folder of ' . $folder ] = array( $folder );
		}
		return $named;
	}

	/**
	 * A folder that is empty once the slashes and backslashes at its end are trimmed is a bad
	 * argument: reported once, as the call is made, showing the folder as it was given. Nothing is
	 * recorded for it, so no file is read from it and there is no report at the choice. Beside a
	 * sound copy, that copy runs (Rob on #19, "Settled after the build").
	 *
	 * @dataProvider slash_only_folders
	 *
	 * @param string $folder The folder given.
	 */
	public function test_a_folder_that_is_nothing_but_slashes_is_a_bad_argument( string $folder ): void {
		$bad  = $this->copy( 'bad', '1.9.0' );
		$good = $this->copy( 'good', '1.1.0' );
		$says = array( self::quoted( $folder ) . ' as the folder and ' . self::quoted( $bad['address'] ) . ' as the address', 'string', 'empty' );
		$copy = array(
			'folder'   => $folder,
			'address'  => $bad['address'],
			'entry'    => $bad['folder'],
			'position' => 'plugin',
			'major'    => 1,
		);

		$alone = $this->request(
			array(
				'copies'   => array( $copy ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
				'setup'    => 2,
			)
		);
		$this->assertNothingLoaded( $alone );
		$this->assertReports( $alone, array( $says ) );
		$this->assertNull( $alone['reports'][0]['during'], 'Reported as the call is made, not at the choice.' );
		$this->assertContains( $folder, $alone['escaped'], 'esc_html() was given the folder as it was given.' );
		$read = array_values( array_diff( array_map( 'realpath', $alone['included'] ), array( (string) realpath( dirname( __DIR__ ) . '/Loader/site.php' ), $bad['folder'] . '/mood-ring.php' ) ) );
		$this->assertSame( array(), $read, 'No file but the entry file was read.' );

		$beside = $this->request(
			array(
				'copies'   => array( $copy, self::placed( $good, 'theme' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNewerRan( $beside, $good, $bad );
		$this->assertReports( $beside, array( $says ) );
	}

	/**
	 * Addresses that are nothing but slashes.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function slash_only_addresses(): array {
		return array(
			'an address of /'   => array( '/' ),
			'an address of //'  => array( '//' ),
			'an address of ///' => array( '///' ),
		);
	}

	/**
	 * An address that is empty once the slashes at its end are trimmed is a bad argument: reported
	 * once, showing the address as it was given, and the copy it was given with does not run, though
	 * its folder is sound and it is the newest (Rob on #19, "Settled after the build").
	 *
	 * @dataProvider slash_only_addresses
	 *
	 * @param string $address The address given.
	 */
	public function test_an_address_that_is_nothing_but_slashes_is_a_bad_argument( string $address ): void {
		$bad  = $this->copy( 'bad', '1.9.0' );
		$good = $this->copy( 'good', '1.1.0' );
		$copy = array( 'address' => $address ) + self::placed( $bad, 'plugin' );
		$says = array( self::quoted( $bad['folder'] ) . ' as the folder and ' . self::quoted( $address ) . ' as the address' );

		$alone = $this->request(
			array(
				'copies'   => array( $copy ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNothingLoaded( $alone );
		$this->assertSame( array(), $alone['registered'] );
		$this->assertReports( $alone, array( $says ) );
		$this->assertContains( $address, $alone['escaped'] );

		$beside = $this->request(
			array(
				'copies'   => array( $copy, self::placed( $good, 'theme' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNewerRan( $beside, $good, $bad );
		$this->assertReports( $beside, array( $says ) );
	}

	/**
	 * A folder or an address that is nothing but slashes, announced late, gets the bad-argument
	 * report and not the late one or none: on an ordinary request, once pre_uninstall_plugin has
	 * fired, and with WP_SANDBOX_SCRAPING true (#29, change 3. Rob on #19, "Settled after the build").
	 *
	 * @dataProvider sandbox_states
	 *
	 * @param array<string, mixed> $sandbox How the constant stands.
	 */
	public function test_a_late_argument_that_is_nothing_but_slashes_gets_the_bad_argument_report( array $sandbox ): void {
		$older = $this->copy( 'older', '1.1.0' );
		$late  = $this->copy( 'late', '1.9.0' );
		foreach ( array( array(), array( self::UNINSTALL ) ) as $fire ) {
			$result = $this->request(
				array(
					'copies'   => array(
						self::placed( $older, 'plugin' ),
						array(
							'folder' => '/',
							'entry'  => $late['folder'],
						) + self::late( $late, $fire, $sandbox ),
						array( 'address' => '//' ) + self::late( $late ),
					),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $older, $late );
			$this->assertReports(
				$result,
				array(
					array( self::quoted( '/' ) . ' as the folder and ' . self::quoted( $late['address'] ) . ' as the address' ),
					array( self::quoted( $late['folder'] ) . ' as the folder and ' . self::quoted( '//' ) . ' as the address' ),
				)
			);
			foreach ( $result['reports'] as $report ) {
				$this->assertStringNotContainsString( 'after_setup_theme', (string) $report['message'], 'Not the late report.' );
			}
		}
	}

	/**
	 * Arguments that are not empty once trimmed are not bad arguments: a folder that ends in slashes
	 * after something else, an address of a backslash, which is not a slash an address may end in,
	 * and an address of 0, which PHP's empty() would call empty (#19, (6). Rob on #19, "Settled after
	 * the build". Decision 19: "not a string or is empty").
	 */
	public function test_an_argument_with_something_left_after_the_trim_is_accepted(): void {
		$copy = $this->copy( 'only', '1.9.0' );
		foreach ( array( array( $copy['folder'] . '//\\', $copy['address'] ), array( $copy['folder'], '\\' ), array( $copy['folder'], '0' ), array( $copy['folder'], '0/' ) ) as [ $folder, $address ] ) {
			$result = $this->request(
				array(
					'copies'   => array(
						array(
							'folder'  => $folder,
							'address' => $address,
							'entry'   => $copy['folder'],
						) + self::placed( $copy, 'plugin' ),
					),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertRan( $result, $copy );
			$this->assertReports( $result, array() );
		}
	}

	/**
	 * A folder of 0 is not a bad argument: it is recorded, and at the choice it is reported as a
	 * folder that lacks mood-ring.php, under its own name (decision 19: "not a string or is empty").
	 */
	public function test_a_folder_of_0_is_not_a_bad_argument(): void {
		$good = $this->copy( 'good', '1.1.0' );
		foreach ( array( '0', '0/', '0\\' ) as $folder ) {
			$result = $this->request(
				array(
					'copies'   => array(
						self::placed( $good, 'plugin' ),
						array(
							'folder'   => $folder,
							'address'  => 'https://example.test/zero/mood-ring',
							'entry'    => $good['folder'],
							'position' => 'plugin',
							'major'    => 1,
						),
					),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertRan( $result, $good );
			$this->assertReports( $result, array( array( 'the copy in 0,', 'mood-ring.php' ) ) );
			$this->assertSame( 'after_setup_theme', $result['reports'][0]['during'], 'Reported at the choice, as a folder that lacks a file.' );
		}
	}

	/**
	 * Written as what is allowed: on a request with every kind of report and every argument made of
	 * slashes, each report is either a bad argument, which shows the values as given, or names "the
	 * copy in" one of the folders that were announced, trimmed, and never an empty one. A report of
	 * any other shape fails (Rob on #19, "Settled after the build": "no other report can then name
	 * an empty folder").
	 */
	public function test_no_report_names_an_empty_folder(): void {
		$sound   = $this->copy( 'sound', '1.1.0' );
		$chosen  = $this->copy( 'chosen', '1.7.0' );
		$refused = $this->copy( 'refused', '2.0.0' );
		$broken  = $this->copy( 'broken', '1.8.0' );
		$late    = $this->copy( 'late', '1.9.0' );
		unlink( $broken['folder'] . '/src/boot.php' );
		self::boot( $chosen, 'return null;' );
		$named = array( $chosen['folder'], $refused['folder'], $broken['folder'], $late['folder'], 'nowhere' );

		$given  = static fn ( $folder, string $address, string $entry, string $position ): array => array(
			'folder'   => $folder,
			'address'  => $address,
			'entry'    => $entry,
			'position' => $position,
			'major'    => 1,
		);
		$result = $this->request(
			array(
				'copies'   => array(
					$given( '/', 'https://example.test/a', $sound['folder'], 'plugin' ),
					$given( '\\', 'https://example.test/b', $sound['folder'], 'plugin' ),
					$given( '//\\', '/', $sound['folder'], 'plugin' ),
					$given( 'nowhere//', 'https://example.test/c/', $sound['folder'], 'plugin' ),
					$given( $refused['folder'] . '\\', $refused['address'] . '/', $refused['folder'], 'plugin' ),
					$given( $broken['folder'] . '/\\', $broken['address'], $broken['folder'], 'plugin' ),
					$given( $chosen['folder'] . '/', $chosen['address'], $chosen['folder'], 'theme' ),
					$given( $sound['folder'], '///', $sound['folder'], 'theme' ),
					$given( '/', '/', $late['folder'], 'late' ),
					$given( $late['folder'] . '\\/', $late['address'], $late['folder'], 'late' ),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);

		$this->assertNothingLoaded( $result );
		$this->assertCount( 10, $result['reports'], var_export( $result['reports'], true ) );
		$escaped_names = array_map( array( self::class, 'esc' ), $named );
		$named_found   = array();
		foreach ( $result['reports'] as $report ) {
			$message = (string) $report['message'];
			if ( 1 === preg_match( '/It was given ("[^"]*"|\S+) as the folder and ("[^"]*"|\S+) as the address\./', $message ) ) {
				$this->assertStringNotContainsString( 'the copy in', $message );
				continue;
			}
			if ( 1 !== preg_match( '/the copy in (.*?), (?:because|whose) /', $message, $match ) ) {
				$this->fail( 'A report of no allowed shape: ' . $message );
			}
			$this->assertContains( $match[1], $escaped_names, 'A report names a folder that is announced, trimmed and not empty: ' . $message );
			$named_found[] = $match[1];
		}
		sort( $named_found );
		sort( $escaped_names );
		$this->assertSame( $escaped_names, $named_found, 'Each folder with a copy to report is named once.' );
	}

	/**
	 * What src/boot.php may return: anything PHP can call. Each one stands in front of the real
	 * boot file, which a copy keeps as real-boot.php, and passes on whatever it is called with.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function boots_that_return_anything_php_can_call(): array {
		$real  = "\$GLOBALS['moodring_real_boot'] = require __DIR__ . '/real-boot.php';\n";
		$class = "final class MoodRingTestBoot {\n"
			. "\tpublic static function run( ...\$args ) { \$GLOBALS['moodring_site']['saw']['boot'] = 'called'; return ( \$GLOBALS['moodring_real_boot'] )( ...\$args ); }\n"
			. "\tpublic function go( ...\$args ) { return self::run( ...\$args ); }\n"
			. "\tpublic function __invoke( ...\$args ) { return self::run( ...\$args ); }\n"
			. "}\n";
		return array(
			'a closure'               => array( $real . $class . 'return static fn ( ...$args ) => MoodRingTestBoot::run( ...$args );' ),
			'the name of a function'  => array( $real . $class . "function moodring_test_boot( ...\$args ) { return MoodRingTestBoot::run( ...\$args ); }\nreturn 'moodring_test_boot';" ),
			'a class and method pair' => array( $real . $class . "return array( 'MoodRingTestBoot', 'run' );" ),
			'a class::method string'  => array( $real . $class . "return 'MoodRingTestBoot::run';" ),
			'an object and method'    => array( $real . $class . "return array( new MoodRingTestBoot(), 'go' );" ),
			'an object with __invoke' => array( $real . $class . 'return new MoodRingTestBoot();' ),
		);
	}

	/**
	 * A chosen copy whose src/boot.php returns anything PHP can call runs: the callable is called,
	 * Mood Ring loads, the product draws, and nothing is reported (#19, "Settled", What src/boot.php
	 * may return (3). Spec, "Ignored copies are reported": "returns nothing PHP can call").
	 *
	 * @dataProvider boots_that_return_anything_php_can_call
	 *
	 * @param string $php What src/boot.php does.
	 */
	public function test_a_boot_that_returns_anything_php_can_call_runs( string $php ): void {
		$copy = $this->copy( 'chosen', '1.9.0' );
		rename( $copy['folder'] . '/src/boot.php', $copy['folder'] . '/src/real-boot.php' );
		self::boot( $copy, $php );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $copy, 'plugin' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertSame( array( 'boot' => 'called' ), $result['saw'], 'The callable src/boot.php returned was called.' );
		$this->assertRan( $result, $copy );
		$this->assertSame( array( 0 ), $result['drew'] );
		$this->assertSame( array( 'mood-ring-1' ), $result['enqueued'] );
		$this->assertReports( $result, array() );
	}

	/**
	 * A chosen copy whose src/boot.php returns nothing PHP can call is reported whatever WP_SANDBOX_SCRAPING
	 * says, and whether or not pre_uninstall_plugin has fired: neither constant nor hook silences any
	 * report but the late one (#19, To test, item 3. Review of #17, (4)).
	 *
	 * @dataProvider sandbox_states
	 *
	 * @param array<string, mixed> $sandbox How the constant stands, from the start of the request.
	 */
	public function test_the_report_for_a_boot_that_returns_nothing_php_can_call_is_made_whatever_the_constant_says( array $sandbox ): void {
		$copy = $this->copy( 'chosen', '1.9.0' );
		self::boot( $copy, 'return null;' );
		foreach ( array( array(), array( self::UNINSTALL ) ) as $fire ) {
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $copy, 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
					'fire'     => $fire,
				) + $sandbox
			);
			$this->assertNothingLoaded( $result );
			$this->assertReports( $result, array( array( self::esc( $copy['folder'] ), self::quoted( '1.9.0' ) ) ) );
			$this->assertSame( 'after_setup_theme', $result['reports'][0]['during'] );
		}
	}

	/**
	 * Written as what is allowed: of every label version_compare() gives a meaning to, in each case
	 * and each form after the hyphen, a version is accepted only when its label is exactly alpha,
	 * beta or rc and a number follows. Every other one is refused and reported: a, b, dev, pl, p, #,
	 * RC and the rest (#19, To test, item 4. Decision 17).
	 */
	public function test_only_alpha_beta_and_rc_are_labels(): void {
		$allowed = array( 'alpha', 'beta', 'rc' );
		$labels  = array( 'alpha', 'beta', 'rc', 'a', 'b', 'dev', 'pl', 'p', '#', 'RC', 'Rc', 'rC', 'Alpha', 'BETA', 'DEV', 'A', 'B', 'PL', 'P', 'patch', 'pre', 'preview', 'snapshot', 'stable', 'final', 'c', 'r', 'alph', 'bet', 'alphaa', 'betab', 'rcc' );
		$copies  = array();
		$refused = array();
		foreach ( $labels as $i => $label ) {
			foreach ( array( '%s1', '%s.1', '%s', '%s0', '%s12' ) as $j => $form ) {
				$version = '1.4.0-' . sprintf( $form, $label );
				$copy    = $this->copy( 'label-' . $i . '-' . $j, $version );
				$ok      = in_array( $label, $allowed, true ) && '%s' !== $form;
				if ( ! $ok ) {
					$refused[] = $copy['folder'];
				}
				$copies[] = self::placed( $copy, 'plugin' );
			}
		}
		$this->assertNotSame( array(), $refused );

		$result = $this->request(
			array(
				'copies'   => $copies,
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0, 'An accepted copy ran.' );
		$reported = array();
		foreach ( $result['reports'] as $report ) {
			if ( 1 !== preg_match( '/the copy in (.*?), whose version is /', (string) $report['message'], $match ) ) {
				$this->fail( 'Not a refused version\'s report: ' . $report['message'] );
			}
			$reported[] = html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
		}
		$expected = $refused;
		sort( $reported );
		sort( $expected );
		$this->assertSame( $expected, $reported, 'Exactly the versions whose label is not alpha, beta or rc with a number are refused.' );
	}

	/**
	 * Written as what is allowed: only slashes and backslashes are trimmed from a folder, and only
	 * slashes from an address. Whatever else a value ends in stays, beneath any slashes after it,
	 * whitespace included: the late report names the folder so, and the stylesheet is served from the
	 * address so (#19, "A trailing backslash (6)". Rob on #19, "Settled after the build": "empty once
	 * its slashes are trimmed", and "Answer: an argument that is only whitespace": leave it as built.
	 * Review of #29, finding 1).
	 */
	public function test_only_slashes_are_trimmed_and_nothing_else_a_value_ends_in(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$late  = $this->copy( 'late', '1.9.0' );
		$copy  = $this->copy( 'only', '1.9.0' );
		foreach ( array( '.', '/.', '..', '-', '_', '~', ':', '|', '0', 'x', '%2F', '#', '?', '\\.', '*', ' ', '  ', "\t", "\n", "\r", "\r\n", "\x0B", ' /.', '\\ ' ) as $ending ) {
			foreach ( array( '', '/', '\\/' ) as $slashes ) {
				$result = $this->request(
					array(
						'copies'   => array(
							self::placed( $older, 'plugin' ),
							array(
								'folder' => $late['folder'] . $ending . $slashes,
								'entry'  => $late['folder'],
							) + self::late( $late ),
						),
						'products' => array( self::product() ),
						'screen'   => self::MARKED,
					)
				);
				$this->assertReports( $result, array( array( 'the copy in ' . self::esc( $late['folder'] . $ending ) . ', because' ) ) );
				$this->assertContains( $late['folder'] . $ending, $result['escaped'], 'esc_html() was given the folder less its slashes: ' . $ending . $slashes );
			}
		}
		foreach ( array( '.', '\\', '\\\\', '#', '?', '..', '%2F', ':', ' ', '  ', "\t", "\n", "\r", "\r\n", "\x0B", '\\ ' ) as $ending ) {
			foreach ( array( '', '/', '//' ) as $slashes ) {
				$result = $this->request(
					array(
						'copies'   => array( array( 'address' => $copy['address'] . $ending . $slashes ) + self::placed( $copy, 'plugin' ) ),
						'products' => array( self::product() ),
						'screen'   => self::MARKED,
					)
				);
				$this->assertRan( $result, $copy );
				$this->assertReports( $result, array() );
				$this->assertSame( array( array( 'mood-ring-1', $copy['address'] . $ending . '/dist/mood-ring.css', '1.9.0' ) ), $result['registered'], 'The address less its slashes: ' . $ending . $slashes );
			}
		}
	}

	/**
	 * Folders and addresses that hold nothing but whitespace, and whitespace before a slash.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function whitespace_only(): array {
		$named = array();
		foreach ( array( ' ', '  ', "\t", "\n", "\r\n", "\x0B", " \t\n", ' /', "\t//", ' \\' ) as $value ) {
			$named[ 'the value ' . json_encode( $value ) ] = array( $value );
		}
		return $named;
	}

	/**
	 * A folder that is only whitespace is not a bad argument: the announcing code tests only for
	 * nothing at all. It is recorded, and at the choice it is reported as a folder that lacks
	 * mood-ring.php, under its own name less any slashes after the whitespace. A sound copy beside it
	 * runs (Rob on #19, "Answer: an argument that is only whitespace": leave it as built. Review of
	 * #29, finding 1).
	 *
	 * @dataProvider whitespace_only
	 *
	 * @param string $folder The folder given.
	 */
	public function test_a_folder_that_is_only_whitespace_is_not_a_bad_argument( string $folder ): void {
		$good  = $this->copy( 'good', '1.1.0' );
		$named = rtrim( $folder, '/\\' );
		$this->assertNotSame( '', $named, 'The case is whitespace, not slashes alone.' );

		$result = $this->request(
			array(
				'copies'   => array(
					self::placed( $good, 'plugin' ),
					array(
						'folder'   => $folder,
						'address'  => 'https://example.test/blank/mood-ring',
						'entry'    => $good['folder'],
						'position' => 'plugin',
						'major'    => 1,
					),
				),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertRan( $result, $good );
		$this->assertReports( $result, array( array( 'the copy in ' . self::esc( $named ) . ', because', 'mood-ring.php' ) ) );
		$this->assertSame( 'after_setup_theme', $result['reports'][0]['during'], 'Reported at the choice, as a folder that lacks a file, not as the call is made.' );
		$this->assertStringNotContainsString( 'It was given', (string) $result['reports'][0]['message'], 'Not the bad-argument report.' );
	}

	/**
	 * An address that is only whitespace is not a bad argument: beside a sound folder, the copy is
	 * chosen with no report, and its stylesheet is served from the address as it was given, less any
	 * slashes at its end (Rob on #19, "Answer: an argument that is only whitespace", and "Settled
	 * after the review": an address is used as it was given, apart from the slashes at its end.
	 * Review of #29, finding 1).
	 *
	 * @dataProvider whitespace_only
	 *
	 * @param string $address The address given.
	 */
	public function test_an_address_that_is_only_whitespace_is_not_a_bad_argument( string $address ): void {
		if ( str_ends_with( $address, '\\' ) ) {
			$base = $address;
		} else {
			$base = rtrim( $address, '/' );
		}
		$older = $this->copy( 'older', '1.1.0' );
		$copy  = $this->copy( 'blank', '1.9.0' );

		$result = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), array( 'address' => $address ) + self::placed( $copy, 'theme' ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertRan( $result, $copy );
		$this->assertSame( array( $older['folder'] . '/mood-ring.php' ), array_map( 'realpath', self::included_from( $result, $older['folder'] ) ), 'Of the older copy, only its entry file is read.' );
		$this->assertReports( $result, array() );
		$this->assertSame( array( array( 'mood-ring-1', $base . '/dist/mood-ring.css', '1.9.0' ) ), $result['registered'] );
	}

	/**
	 * Whitespace at either end of a folder is part of its name, so a folder given with it is not the
	 * folder without it, though only that one exists: the copy given so is reported at the choice as
	 * lacking its files, under the name it was given, and the older copy runs (Rob on #19, "Answer:
	 * an argument that is only whitespace". The question it answers: "trimming whitespace could read
	 * another folder than the one given". Review of #29, finding 1).
	 */
	public function test_a_folder_given_with_whitespace_is_not_the_folder_without_it(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$newer = $this->copy( 'newer', '1.9.0' );
		$cases = array(
			$newer['folder'] . ' '        => $newer['folder'] . ' ',
			$newer['folder'] . "\t"       => $newer['folder'] . "\t",
			$newer['folder'] . "\n"       => $newer['folder'] . "\n",
			$newer['folder'] . ' /'       => $newer['folder'] . ' ',
			$newer['folder'] . ' \\/'     => $newer['folder'] . ' ',
			' ' . $newer['folder']        => ' ' . $newer['folder'],
			"\t" . $newer['folder'] . '/' => "\t" . $newer['folder'],
		);
		foreach ( $cases as $folder => $named ) {
			$folder = (string) $folder;
			$result = $this->request(
				array(
					'copies'   => array(
						self::placed( $older, 'plugin' ),
						array(
							'folder' => $folder,
							'entry'  => $newer['folder'],
						) + self::placed( $newer, 'theme' ),
					),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $older, $newer );
			$this->assertReports( $result, array( array( 'the copy in ' . self::esc( $named ) . ', because', 'mood-ring.php' ) ) );
			$this->assertSame( 'after_setup_theme', $result['reports'][0]['during'], json_encode( $folder ) . ' is reported at the choice.' );
		}
	}

	/**
	 * Every byte from 0 to 127, less those given.
	 *
	 * @param string ...$except The bytes to leave out.
	 * @return array<int, string> Each byte, keyed by its number.
	 */
	private static function bytes_but( string ...$except ): array {
		$bytes = array();
		for ( $i = 0; $i < 128; $i++ ) {
			if ( ! in_array( chr( $i ), $except, true ) ) {
				$bytes[ $i ] = chr( $i );
			}
		}
		return $bytes;
	}

	/**
	 * Asserts that a request made one report for each folder named, and no other: each names its
	 * folder as given less its slashes, followed by the words given, and esc_html() was given it.
	 *
	 * @param array<string, mixed> $result What happened.
	 * @param array<int, string>   $named  The folders, as each report must name it.
	 * @param string               $after  What follows the folder's name in each report.
	 * @param string               $scenario What the case is, for a failure's message.
	 */
	private function assertNamedOnce( array $result, array $named, string $after, string $scenario ): void {
		$this->assertCount( count( $named ), $result['reports'], $scenario . ': one report for each folder, and no other.' );
		foreach ( $named as $i => $folder ) {
			$found = array_filter(
				$result['reports'],
				static fn ( array $report ): bool => str_contains( (string) $report['message'], 'the copy in ' . self::esc( $folder ) . $after )
			);
			$this->assertCount( 1, $found, $scenario . ': the folder that ends in byte ' . $i . ' is named as given, less its slashes.' );
			$this->assertContains( $folder, $result['escaped'], $scenario . ': esc_html() was given the folder that ends in byte ' . $i . ' less its slashes.' );
		}
	}

	/**
	 * Written as what is allowed, over every byte from 0 to 127: only slashes and backslashes are
	 * trimmed from a folder's end. A folder given with any other byte at its end, beneath any slashes,
	 * is not the folder without it, though only that one exists: at the choice it is reported as
	 * lacking mood-ring.php under the name it was given, the copy without it is not read beyond its
	 * entry file, and an older copy runs. A late copy is reported under that name too (#31, To test,
	 * item 3: "a form feed or a NUL at the end of a folder". Decision 29: "A folder may end in a slash
	 * or a backslash". Review of #29, follow-up 2).
	 */
	public function test_every_byte_but_a_slash_or_a_backslash_stays_at_the_end_of_a_folder(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$newer = $this->copy( 'newer', '1.9.0' );
		$late  = $this->copy( 'late', '1.8.0' );
		$bytes = self::bytes_but( '/', '\\' );
		$this->assertCount( 126, $bytes );

		foreach ( array( '', '/', '\\/' ) as $slashes ) {
			$scenario = 'at the choice, with ' . json_encode( $slashes ) . ' after the byte';
			$copies   = array( self::placed( $older, 'plugin' ) );
			$named    = array();
			foreach ( $bytes as $i => $byte ) {
				$named[ $i ] = $newer['folder'] . $byte;
				$copies[]    = array(
					'folder'   => $newer['folder'] . $byte . $slashes,
					'address'  => 'https://example.test/byte-' . $i . '/mood-ring',
					'entry'    => $newer['folder'],
					'position' => 'theme',
					'major'    => 1,
				);
			}
			$result = $this->request(
				array(
					'copies'   => $copies,
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $older, $newer );
			$this->assertNamedOnce( $result, $named, ', because', $scenario );
			foreach ( $result['reports'] as $report ) {
				$this->assertStringContainsString( 'mood-ring.php', (string) $report['message'], $scenario . ': reported as lacking its files.' );
				$this->assertSame( 'after_setup_theme', $report['during'], $scenario . ': reported at the choice.' );
			}

			$scenario = 'a late copy, with ' . json_encode( $slashes ) . ' after the byte';
			$copies   = array( self::placed( $older, 'plugin' ) );
			$named    = array();
			foreach ( $bytes as $i => $byte ) {
				$named[ $i ] = $late['folder'] . $byte;
				$copies[]    = array(
					'folder' => $late['folder'] . $byte . $slashes,
					'entry'  => $late['folder'],
				) + self::late( $late );
			}
			$result = $this->request(
				array(
					'copies'   => $copies,
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertNewerRan( $result, $older, $late );
			$this->assertNamedOnce( $result, $named, ', because', $scenario );
			foreach ( $result['reports'] as $report ) {
				$this->assertStringContainsString( 'after_setup_theme', (string) $report['message'], $scenario . ': reported as late.' );
			}
		}
	}

	/**
	 * Written as what is allowed, over every byte from 0 to 127: only slashes are trimmed from an
	 * address's end. An address given with any other byte at its end, a backslash and a form feed
	 * included, beneath any slashes, is served with that byte (#31, To test, item 3: "a form feed at
	 * the end of an address". Decision 29: "an address in a slash. An address is used as it was given
	 * apart from those slashes". Review of #29, follow-up 2).
	 */
	public function test_every_byte_but_a_slash_stays_at_the_end_of_an_address(): void {
		$copy  = $this->copy( 'only', '1.9.0' );
		$bytes = self::bytes_but( '/' );
		$this->assertCount( 127, $bytes );
		foreach ( $bytes as $i => $byte ) {
			foreach ( array( '', '/', '//' ) as $slashes ) {
				$result = $this->request(
					array(
						'copies'   => array( array( 'address' => $copy['address'] . $byte . $slashes ) + self::placed( $copy, 'plugin' ) ),
						'products' => array( self::product() ),
						'screen'   => self::MARKED,
					)
				);
				$this->assertRan( $result, $copy );
				$this->assertReports( $result, array() );
				$this->assertSame(
					array( array( 'mood-ring-1', $copy['address'] . $byte . '/dist/mood-ring.css', '1.9.0' ) ),
					$result['registered'],
					'The address that ends in byte ' . $i . ' and ' . json_encode( $slashes ) . ' keeps the byte.'
				);
			}
		}
	}

	/**
	 * A copy whose folder exists, and whose name ends in a byte that is not a slash or a backslash.
	 *
	 * @param string $name    The copy's name.
	 * @param string $version The version its entry file states.
	 * @param string $byte    The byte its folder's name ends in.
	 * @return array{folder: string, address: string}
	 */
	private function copy_ending_in( string $name, string $version, string $byte ): array {
		$copy   = $this->copy( $name, $version );
		$folder = $copy['folder'] . $byte;
		rename( $copy['folder'], $folder );
		$this->assertDirectoryExists( $folder );
		$this->assertDirectoryDoesNotExist( $copy['folder'] );
		return array(
			'folder'  => $folder,
			'address' => $copy['address'],
		);
	}

	/**
	 * A folder that exists, and whose name ends in whitespace or any other byte a name may end in but
	 * a slash or a backslash, is named so by the refused-version report and by the boot report. A
	 * copy at the name without that byte, which sits beside it, is not named (#31, To test, item 3:
	 * "the folder named in the refused-version report and in the boot report". Decision 19: "a report
	 * names the copy's folder without a trailing slash". Decision 29. Review of #29, follow-up 2).
	 */
	public function test_a_folder_that_ends_in_whitespace_is_named_so_by_the_refused_and_the_boot_report(): void {
		$bytes = self::bytes_but( "\0", '/', '\\' );
		$this->assertCount( 125, $bytes );

		// The refused version: every byte in one request, with a sound copy at each name without it.
		$copies = array();
		$named  = array();
		foreach ( $bytes as $i => $byte ) {
			$refused     = $this->copy_ending_in( 'refused-' . $i, '1.5', $byte );
			$sound       = $this->copy( 'refused-' . $i, '1.1.0' );
			$named[ $i ] = $refused['folder'];
			$copies[]    = self::placed( $refused, 'plugin' );
			$copies[]    = self::placed( $sound, 'plugin' );
		}
		$result = $this->request(
			array(
				'copies'   => $copies,
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0, 'A sound copy ran.' );
		$this->assertNamedOnce( $result, $named, ', whose version is ' . self::quoted( '1.5' ), 'the refused version' );

		// The boot report: one chosen copy, its folder renamed for each byte, beside an older sound
		// copy at the name without the byte.
		$older  = $this->copy( 'boot', '0.1.0' );
		$chosen = $this->copy( 'chosen', '1.9.0' );
		self::boot( $chosen, 'return null;' );
		rename( $older['folder'], $chosen['folder'] . '-older' );
		foreach ( $bytes as $i => $byte ) {
			$folder = $chosen['folder'] . $byte;
			rename( $chosen['folder'], $folder );
			rename( $chosen['folder'] . '-older', $chosen['folder'] );
			$result = $this->request(
				array(
					'copies'   => array(
						array(
							'folder'   => $chosen['folder'],
							'address'  => $older['address'],
							'position' => 'plugin',
							'major'    => 1,
						),
						array(
							'folder'   => $folder . '/',
							'address'  => $chosen['address'],
							'position' => 'theme',
							'major'    => 1,
						),
					),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			rename( $chosen['folder'], $chosen['folder'] . '-older' );
			rename( $folder, $chosen['folder'] );
			$this->assertNothingLoaded( $result );
			$this->assertReports( $result, array( array() ) );
			$this->assertSame( self::boot_report( $folder, '1.9.0' ), $result['reports'][0]['message'], 'The boot report names the folder that ends in byte ' . $i . '.' );
			$this->assertContains( $folder, $result['escaped'], 'esc_html() was given the folder that ends in byte ' . $i . '.' );
		}
	}

	/**
	 * How many times pre_uninstall_plugin fires before each product's main file is included: once
	 * for each product a bulk delete uninstalls.
	 *
	 * @return array<string, array{0: int}>
	 */
	public static function uninstalled_products(): array {
		return array(
			'two products deleted together'   => array( 2 ),
			'three products deleted together' => array( 3 ),
		);
	}

	/**
	 * When one request uninstalls several products, each registered with an uninstall hook,
	 * delete_plugins() calls uninstall_plugin() for each, and pre_uninstall_plugin fires again before
	 * each product's main file is included. No late copy is reported however often the hook has fired,
	 * and none is chosen: the older copy announced on time runs (#19, Uninstall (1). Decision 19. #29,
	 * consequence 1: the hook "stays fired to the end of the request". Review of #29, finding 2).
	 *
	 * @dataProvider uninstalled_products
	 *
	 * @param int $products How many products are uninstalled.
	 */
	public function test_a_late_copy_is_not_reported_however_often_the_uninstall_hook_has_fired( int $products ): void {
		$older  = $this->copy( 'older', '1.1.0' );
		$copies = array( self::placed( $older, 'plugin' ) );
		$late   = array();
		for ( $i = 1; $i <= $products; $i++ ) {
			$late[ $i ] = $this->copy( 'product-' . $i, '1.' . ( 5 + $i ) . '.0' );
			$copies[]   = self::late( $late[ $i ], array( self::UNINSTALL ) );
		}

		foreach ( array( array(), array( 'sandbox' => false ) ) as $sandbox ) {
			$result = $this->request(
				array(
					'copies'   => $copies,
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				) + $sandbox
			);
			$this->assertSame( $products, $result['did'][ self::UNINSTALL ] ?? 0, 'The stand-in fired the hook once for each product.' );
			$this->assertSame( array( self::UNINSTALL => range( 1, $products ) ), $result['counted'], 'did_action() gave each late copy the count so far, not 1.' );
			$this->assertRan( $result, $older );
			$this->assertReports( $result, array() );
			$this->assertSame( array(), $result['escaped'], 'Nothing is escaped for a copy that is not reported.' );
		}

		// The last product alone, after the hook has fired for each product before it and for itself.
		$fire   = array_fill( 0, $products, self::UNINSTALL );
		$result = $this->request(
			array(
				'copies'   => array( self::placed( $older, 'plugin' ), self::late( $late[ $products ], $fire ) ),
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertSame( $products, $result['did'][ self::UNINSTALL ] ?? 0 );
		$this->assertSame( array( self::UNINSTALL => array( $products ) ), $result['counted'], 'did_action() gave the late copy the count so far.' );
		$this->assertNewerRan( $result, $older, $late[ $products ] );
		$this->assertReports( $result, array() );
	}

	/**
	 * Written as what is allowed: an address keeps whatever it begins with. Only the slashes at its
	 * end are removed, and the stylesheet is served from what is left with /dist/mood-ring.css after
	 * it: an address that begins with a slash, two slashes, a dot, a backslash, whitespace or a word
	 * is used so (Rob on #19, "Settled after the review": "Nothing is trimmed from its beginning".
	 * Review of #29, follow-up 1).
	 */
	public function test_an_address_is_used_as_given_apart_from_the_slashes_at_its_end(): void {
		$copy  = $this->copy( 'only', '1.9.0' );
		$cases = array(
			'/wp-content/plugins/a/mood-ring/'   => '/wp-content/plugins/a/mood-ring',
			'/wp-content/plugins/a/mood-ring'    => '/wp-content/plugins/a/mood-ring',
			'//example.test/a/mood-ring//'       => '//example.test/a/mood-ring',
			'///example.test/a/mood-ring'        => '///example.test/a/mood-ring',
			'./a/mood-ring/'                     => './a/mood-ring',
			'../a/mood-ring'                     => '../a/mood-ring',
			'a/mood-ring/'                       => 'a/mood-ring',
			'\\a\\mood-ring/'                    => '\\a\\mood-ring',
			' https://example.test/a/mood-ring/' => ' https://example.test/a/mood-ring',
			"\t/a/mood-ring"                     => "\t/a/mood-ring",
			'/ /a/'                              => '/ /a',
			'https://example.test/a/mood-ring'   => 'https://example.test/a/mood-ring',
		);
		foreach ( $cases as $address => $base ) {
			$address = (string) $address;
			$result  = $this->request(
				array(
					'copies'   => array( array( 'address' => $address ) + self::placed( $copy, 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertRan( $result, $copy );
			$this->assertReports( $result, array() );
			$this->assertSame( array( array( 'mood-ring-1', $base . '/dist/mood-ring.css', '1.9.0' ) ), $result['registered'], 'The address ' . json_encode( $address ) . ' keeps its beginning.' );
		}
	}

	/**
	 * Written as what is allowed: every bad-argument report reads, in full, "Mood Ring 1 ignored a
	 * copy, because the folder and the address it is announced with must each be a string that is
	 * not empty once the slashes at its end are removed. It was given %1$s as the folder and %2$s as
	 * the address.", with each string escaped in double quotes and anything else as "a value of type"
	 * and its type (pull request #17, choice 8). A report of any other words fails
	 * (Rob on #19, "Settled after the review": the bad-argument report reads as built. #29, choice 5.
	 * Review of #29, follow-up 2).
	 */
	public function test_the_bad_argument_report_reads_as_rob_settled(): void {
		$reason  = 'Mood Ring 1 ignored a copy, because the folder and the address it is announced with must each be a string that is not empty once the slashes at its end are removed.';
		$bad     = $this->copy( 'bad', '1.9.0' );
		$good    = $this->copy( 'good', '1.1.0' );
		$strings = array(
			array( '/', $bad['address'] ),
			array( '', '' ),
			array( $bad['folder'] . '/', '///' ),
			array( '\\\\//', 'https://example.test/<b>"x"</b>&amp;' ),
			array( '', $bad['address'] . '/' ),
		);
		$others  = array(
			array( 7, $bad['address'] ),
			array( $bad['folder'], null ),
			array( false, array( 'x' ) ),
		);

		$copies = array( self::placed( $good, 'plugin' ) );
		foreach ( array_merge( $strings, $others ) as [ $folder, $address ] ) {
			$copies[] = array(
				'folder'   => $folder,
				'address'  => $address,
				'entry'    => $bad['folder'],
				'position' => 'plugin',
				'major'    => 1,
			);
		}
		$result = $this->request(
			array(
				'copies'   => $copies,
				'products' => array( self::product() ),
				'screen'   => self::MARKED,
			)
		);
		$this->assertNewerRan( $result, $good, $bad );
		$this->assertCount( count( $copies ) - 1, $result['reports'], var_export( $result['reports'], true ) );

		$pattern  = '/^' . preg_quote( $reason, '/' ) . ' It was given ("[^"]*"|a value of type [A-Za-z]+) as the folder and ("[^"]*"|a value of type [A-Za-z]+) as the address\.$/D';
		$messages = array_values( array_map( 'strval', array_column( $result['reports'], 'message' ) ) );
		foreach ( $messages as $message ) {
			$this->assertMatchesRegularExpression( $pattern, $message, 'The bad-argument report reads as settled.' );
		}
		foreach ( $strings as $i => [ $folder, $address ] ) {
			$this->assertSame( $reason . ' It was given ' . self::quoted( $folder ) . ' as the folder and ' . self::quoted( $address ) . ' as the address.', $messages[ $i ] );
		}
	}

	/**
	 * The whole report for a copy that lacks its files (pull request #45, "For the test writer". #31,
	 * "Settled: a src/boot.php that is a directory": "the message that exists today").
	 *
	 * @param string $folder The folder, as the report must name it.
	 */
	private static function missing_report( string $folder ): string {
		return 'Mood Ring 1 ignored the copy in ' . self::esc( $folder ) . ', because mood-ring.php or src/boot.php is missing from that folder or cannot be read.';
	}

	/**
	 * Asserts that a request made the missing-files report once for each folder given, in that order,
	 * at the choice, and no other report. Each message is compared whole.
	 *
	 * @param array<string, mixed> $result  What happened.
	 * @param array<int, string>   $folders The folders, as each report must name them.
	 * @param string               $scenario What the case is, for a failure's message.
	 */
	private function assertMissing( array $result, array $folders, string $scenario ): void {
		$this->assertSame(
			array_map(
				static fn ( string $folder ): array => array(
					'function' => 'mood_ring_1_announce',
					'message'  => self::missing_report( $folder ),
					'version'  => '',
					'during'   => 'after_setup_theme',
				),
				array_values( $folders )
			),
			$result['reports'],
			$scenario . ': reported once as lacking its files, at the choice, and nothing else is.'
		);
	}

	/**
	 * Characters that between them hold every byte from 128 to 255 that UTF-8 can hold, but 0xF1 and
	 * 0xF2: those begin only characters Unicode has not assigned, and macOS makes no such name. The
	 * bytes no UTF-8 holds are 0xC0, 0xC1 and 0xF5 to 0xFF. A scenario is JSON and cannot carry one of
	 * those, or any name that is not valid UTF-8, and macOS makes no such name either: #8 carries them.
	 *
	 * @return array<string, string> Each character, keyed by its bytes in hexadecimal.
	 */
	private static function characters_above_127(): array {
		$characters = array( "\xE0\xA4\x85", "\xF0\x9F\x98\x80", "\xF3\xB0\x80\x80", "\xF4\x80\x80\x80" );
		for ( $last = 0x80; $last <= 0xBF; $last++ ) {
			$characters[] = "\xC2" . chr( $last );
		}
		for ( $first = 0xC3; $first <= 0xDF; $first++ ) {
			$characters[] = chr( $first ) . "\xA9";
		}
		for ( $first = 0xE1; $first <= 0xEF; $first++ ) {
			$characters[] = chr( $first ) . "\x80\x80";
		}
		return array_combine( array_map( 'bin2hex', $characters ), $characters );
	}

	/**
	 * Written as what is allowed: a NUL is the only byte a folder is refused for. A sound copy is
	 * chosen over an older one, and nothing is reported, when its folder's path holds any byte from 1
	 * to 127 but a slash before its end, a control byte included, or a byte above 127 anywhere, its end
	 * included. Each byte is in the folder's own name and in the name of the folder around it. See
	 * characters_above_127() for the few bytes it leaves out (#31, "Settled after the review of #45".
	 * Review of #45, follow-up 1. Spec, How it loads, step 3: "the highest version").
	 */
	public function test_a_sound_copy_loads_from_a_folder_whose_path_holds_any_byte_but_a_nul(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$newer = $this->copy( 'newer', '1.9.0' );
		$bytes = self::bytes_but( "\0", '/' );
		$this->assertCount( 126, $bytes );
		$above = self::characters_above_127();
		$this->assertCount( 113, array_unique( str_split( implode( '', $above ) ) ), 'Every byte above 127 that a name may hold here.' );

		$names = array( 'the name café' => array( "caf\xC3\xA9", 'mood-ring' ) );
		foreach ( $bytes as $i => $byte ) {
			$names[ 'byte ' . $i ] = array( 'in' . $byte . 'side', $byte . 'mood' . $byte . 'ring' );
		}
		foreach ( $above as $hex => $character ) {
			$names[ 'bytes ' . $hex ] = array( 'in' . $character . 'side', $character . 'mood' . $character . 'ring' . $character );
		}

		$around = (string) realpath( self::$sandbox ) . '/around';
		foreach ( $names as $what => [ $parent, $name ] ) {
			$folder = $around . '/' . $parent . '/' . $name;
			mkdir( $around . '/' . $parent, 0777, true );
			rename( $newer['folder'], $folder );
			$this->assertFileExists( $folder . '/src/boot.php', $what );
			$given  = array( 'folder' => $folder ) + $newer;
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $older, 'plugin' ), self::placed( $given, 'theme' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			rename( $folder, $newer['folder'] );
			self::remove( $around );

			$this->assertSame( array(), $result['reports'], $what . ': nothing is reported.' );
			$this->assertSame( array( array( 'mood-ring-1', $newer['address'] . '/dist/mood-ring.css', '1.9.0' ) ), $result['registered'], $what . ': the copy is chosen.' );
			$this->assertRan( $result, $given );
			$this->assertSame( array( 0 ), $result['drew'], $what . ': the product draws.' );
		}
	}

	/**
	 * Asserts which is_file() and is_readable() a request had: PHP's own, or the two that throw for a
	 * NUL as PHP 8.6's do. Without this, a request that ran without the stand-in would look the same
	 * (review of #45, follow-up 3).
	 *
	 * @param array<string, mixed> $result     What happened.
	 * @param bool                 $nul_throws Whether the stand-in must have been in force.
	 */
	private function assertStandInForce( array $result, bool $nul_throws ): void {
		$from = $nul_throws ? realpath( dirname( __DIR__ ) . '/Loader/nul-throws.php' ) : null;
		$this->assertSame(
			array(
				'is_file'     => $from,
				'is_readable' => $from,
			),
			$result['asks'],
			$nul_throws ? 'The request ran with the stand-in for PHP 8.6.' : 'The request ran with PHP\'s own functions.'
		);
	}

	/**
	 * How is_file() and is_readable() treat a NUL.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function nul_answers(): array {
		return array(
			'as this PHP has them' => array( false ),
			'as PHP 8.6 has them'  => array( true ),
		);
	}

	/**
	 * A folder that holds a NUL is caught before a file is asked for, wherever in it the NUL is: at
	 * its start, before each of its characters, at its end, twice, and alone. The copy is ignored and
	 * reported as lacking its files, at the choice, under the folder as given less its slashes. It is
	 * not a bad argument. The folder without the NUL holds a sound newer copy that nobody announced,
	 * so a NUL that is dropped, or that cuts the name short, would load it. Each request shows which
	 * is_file() and is_readable() it had (#31, "Settled after the tests", and To test, item 7. Decision
	 * 29. Review of #45, follow-up 3).
	 *
	 * @dataProvider nul_answers
	 *
	 * @param bool $nul_throws Whether is_file() and is_readable() throw for a NUL.
	 */
	public function test_a_folder_that_holds_a_nul_anywhere_is_ignored_and_reported_as_lacking_its_files( bool $nul_throws ): void {
		$older  = $this->copy( 'older', '1.1.0' );
		$newer  = $this->copy( 'newer', '1.9.0' );
		$whole  = $newer['folder'];
		$given  = array(
			"\0"                       => "\0",
			"\0/"                      => "\0",
			"\0\0"                     => "\0\0",
			"\0" . $whole . '/'        => "\0" . $whole,
			$whole . "\0/"             => $whole . "\0",
			$whole . "\0\0"            => $whole . "\0\0",
			$whole . "/\0"             => $whole . "/\0",
			$whole . "\0/../mood-ring" => $whole . "\0/../mood-ring",
			$whole . "\0.bak"          => $whole . "\0.bak",
			"\0" . $whole . "\0"       => "\0" . $whole . "\0",
		);
		$length = strlen( $whole );
		for ( $at = 0; $at <= $length; $at++ ) {
			$folder           = substr( $whole, 0, $at ) . "\0" . substr( $whole, $at );
			$given[ $folder ] = $folder;
		}

		$copies = array();
		foreach ( array_keys( $given ) as $i => $folder ) {
			$copies[] = array(
				'folder'   => $folder,
				'address'  => 'https://example.test/nul-' . $i . '/mood-ring',
				'entry'    => $newer['folder'],
				'position' => 'plugin',
				'major'    => 1,
			);
		}
		$site = array(
			'products' => array( self::product() ),
			'screen'   => self::MARKED,
		);

		foreach ( array(
			'after'  => 'plugin',
			'before' => 'theme',
		) as $when => $position ) {
			$sound  = array( self::placed( $older, $position ) );
			$beside = $this->request( array( 'copies' => 'plugin' === $position ? array_merge( $sound, $copies ) : array_merge( $copies, $sound ) ) + $site, $nul_throws );
			$this->assertStandInForce( $beside, $nul_throws );
			$this->assertNewerRan( $beside, $older, $newer );
			$this->assertSame( array( 0 ), $beside['drew'], 'The product draws.' );
			$this->assertMissing( $beside, array_values( $given ), 'announced ' . $when . ' a sound older copy' );
		}

		// Each alone on a site, for the first ten shapes: nothing loads, and the request goes on.
		foreach ( array_slice( $copies, 0, 10 ) as $copy ) {
			$alone = $this->request( array( 'copies' => array( $copy ) ) + $site, $nul_throws );
			$this->assertStandInForce( $alone, $nul_throws );
			$this->assertNothingLoaded( $alone );
			$this->assertSame( 1, $alone['did']['admin_head'] ?? 0, 'The request goes on.' );
			$this->assertMissing( $alone, array( $given[ $copy['folder'] ] ), 'alone, as ' . json_encode( $copy['folder'] ) );
		}
	}

	/**
	 * The stand-in for PHP 8.6's is_file() and is_readable() throws for a NUL, and for any other name
	 * answers as PHP's own two do, so a test that uses it can fail for the NUL and for nothing else.
	 */
	public function test_the_stand_in_for_php_8_6_throws_for_a_nul_and_otherwise_answers_as_php_does(): void {
		$sound = $this->copy( 'sound', '1.1.0' );
		symlink( $sound['folder'], self::$sandbox . '/link' );
		symlink( self::$sandbox . '/nowhere', self::$sandbox . '/broken' );
		$names  = array( $sound['folder'] . '/mood-ring.php', $sound['folder'], self::$sandbox . '/link', self::$sandbox . '/broken', '/dev/null', self::$sandbox . '/none', '' );
		$script = self::$sandbox . '/ask.php';
		file_put_contents(
			$script,
			'<?php $out = array(); foreach ( array( "is_file", "is_readable" ) as $ask ) { foreach ( json_decode( $argv[1] ) as $name ) {'
			. ' try { $out[] = $ask( $name ); } catch ( ValueError $e ) { $out[] = $e->getMessage(); } } } echo json_encode( $out );'
		);
		$names[] = $sound['folder'] . "\0";
		$output  = (string) shell_exec(
			escapeshellarg( PHP_BINARY ) . self::NUL_THROWS . escapeshellarg( dirname( __DIR__ ) . '/Loader/nul-throws.php' )
			. ' ' . escapeshellarg( $script ) . ' ' . escapeshellarg( (string) json_encode( $names ) ) . ' 2>&1'
		);
		array_pop( $names );
		$this->assertSame(
			array_merge(
				array_map( 'is_file', $names ),
				array( 'is_file(): Argument #1 ($filename) must not contain any null bytes' ),
				array_map( 'is_readable', $names ),
				array( 'is_readable(): Argument #1 ($filename) must not contain any null bytes' )
			),
			json_decode( $output, true ),
			$output
		);
	}

	/**
	 * What may stand in the place of mood-ring.php, of src/boot.php or of both, that is not a file.
	 *
	 * @return array<string, array{0: array<int, string>, 1: string}>
	 */
	public static function not_files(): array {
		$sets = array();
		foreach ( array( array( 'mood-ring.php' ), array( 'src/boot.php' ), array( 'mood-ring.php', 'src/boot.php' ) ) as $places ) {
			foreach ( array( 'a directory', 'a link to a directory', 'a broken link', 'a link to a device' ) as $what ) {
				$sets[ implode( ' and ', $places ) . ': ' . $what ] = array( $places, $what );
			}
		}
		return $sets;
	}

	/**
	 * Each of a copy's two files is tested as a file, as well as readable. A copy with a directory in
	 * the place of either, or anything else that is not a file, lacks its files: it is ignored and
	 * reported once, with the whole message for that and no PHP warning, nothing in it is read, and the
	 * highest sound copy runs, wherever the broken one is announced. The device is one that can be read
	 * and is no directory, so a test for directories alone does not pass here (#31, "Settled: a
	 * src/boot.php that is a directory", and To test, item 8. Spec, "Ignored copies are reported").
	 *
	 * @dataProvider not_files
	 *
	 * @param array<int, string> $places The files that are not files.
	 * @param string             $what   What stands in their place.
	 */
	public function test_a_copy_with_something_that_is_not_a_file_in_a_files_place_is_ignored_and_an_older_copy_runs( array $places, string $what ): void {
		$oldest = $this->copy( 'oldest', '1.1.0' );
		$older  = $this->copy( 'older', '1.5.0' );
		$newest = $this->copy( 'newest', '1.9.5' );
		foreach ( $places as $place ) {
			$path = $newest['folder'] . '/' . $place;
			unlink( $path );
			if ( 'a directory' === $what ) {
				mkdir( $path );
				$this->assertDirectoryIsReadable( $path );
			} else {
				$targets = array(
					'a link to a directory' => $oldest['folder'],
					'a broken link'         => $newest['folder'] . '/nowhere',
					'a link to a device'    => '/dev/null',
				);
				symlink( $targets[ $what ], $path );
				$this->assertTrue( is_link( $path ) );
			}
			$this->assertFalse( is_file( $path ) );
		}

		// Its own mood-ring.php may be no file, so the announcing code comes from the oldest copy's.
		$broken = array( 'entry' => $oldest['folder'] ) + $newest;
		$site   = array(
			'products' => array( self::product() ),
			'screen'   => self::MARKED,
		);
		$orders = array(
			'announced last, by the theme' => array( self::placed( $oldest, 'plugin' ), self::placed( $older, 'plugin' ), self::placed( $broken, 'theme' ) ),
			'announced first'              => array( self::placed( $broken, 'plugin' ), self::placed( $older, 'plugin' ), self::placed( $oldest, 'theme' ) ),
			'announced between'            => array( self::placed( $oldest, 'plugin' ), self::placed( $broken, 'plugin' ), self::placed( $older, 'plugin' ) ),
		);
		foreach ( $orders as $order => $copies ) {
			$beside = $this->request( array( 'copies' => $copies ) + $site );
			$this->assertNewerRan( $beside, $older, $oldest );
			$this->assertSame( array( 0 ), $beside['drew'], 'The product draws.' );
			$this->assertSame( array(), self::included_from( $beside, $newest['folder'] ), 'Nothing in the broken copy is included.' );
			$this->assertMissing( $beside, array( $newest['folder'] ), $order );
		}

		$alone = $this->request( array( 'copies' => array( self::placed( $broken, 'plugin' ) ) ) + $site );
		$this->assertNothingLoaded( $alone );
		$this->assertSame( 1, $alone['did']['admin_head'] ?? 0, 'The request goes on.' );
		$this->assertMissing( $alone, array( $newest['folder'] ), 'alone' );
	}

	/**
	 * A link to a sound file is a file, and a folder that is a link to a sound copy holds both, so
	 * such a copy still runs and is not reported (#31, "Question from the build of item 5", choice 1,
	 * which Rob took: "It changes nothing for a copy that holds both files").
	 */
	public function test_a_copy_whose_files_or_folder_are_links_to_sound_ones_still_runs(): void {
		$older = $this->copy( 'older', '1.1.0' );
		foreach ( array( 'mood-ring.php', 'src/boot.php', 'the folder' ) as $i => $linked ) {
			$newest = $this->copy( 'newest-' . $i, '1.9.5' );
			$path   = 'the folder' === $linked ? $newest['folder'] : $newest['folder'] . '/' . $linked;
			rename( $path, $path . '.real' );
			symlink( $path . '.real', $path );
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $older, 'plugin' ), self::placed( $newest, 'theme' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
			$this->assertReports( $result, array() );
			$this->assertSame( array( array( 'mood-ring-1', $newest['address'] . '/dist/mood-ring.css', '1.9.5' ) ), $result['registered'], $linked . ' is a link, and the copy runs.' );
			$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0 );
		}
	}

	/**
	 * A mood-ring.php that is a file and cannot be read makes its copy one that lacks its files, as a
	 * src/boot.php does: each of the two is tested as readable, as well as a file (#31, "Settled: a
	 * src/boot.php that is a directory").
	 */
	public function test_a_copy_whose_mood_ring_php_cannot_be_read_is_ignored_and_reported(): void {
		$older = $this->copy( 'older', '1.1.0' );
		$entry = $this->copy( 'locked', '1.9.5' );
		$path  = $entry['folder'] . '/mood-ring.php';
		chmod( $path, 0000 );
		clearstatcache();
		if ( is_readable( $path ) ) {
			chmod( $path, 0644 );
			$this->markTestSkipped( 'This user can read a file with no permissions, as root can.' );
		}
		try {
			$result = $this->request(
				array(
					'copies'   => array( self::placed( $older, 'plugin' ), self::placed( array( 'entry' => $older['folder'] ) + $entry, 'plugin' ) ),
					'products' => array( self::product() ),
					'screen'   => self::MARKED,
				)
			);
		} finally {
			chmod( $path, 0644 );
		}
		$this->assertRan( $result, $older );
		$this->assertMissing( $result, array( $entry['folder'] ), 'mood-ring.php cannot be read' );
	}
}
