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
	 * @param string $name    The copy's folder name, which tells the copies apart.
	 * @param string $version The version its entry file states.
	 * @param int    $major   The major version its names carry. A copy for major 2 has every
	 *                        name that carries the major rewritten from 1 to 2.
	 * @return array{folder: string, address: string}
	 */
	private function copy( string $name, string $version, int $major = 1 ): array {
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
			}
			file_put_contents( $folder . '/' . $file, $text );
		}
		$entry  = $folder . '/mood-ring.php';
		$header = (string) preg_replace( '/^(\s*\*\s*Version:\s*).*$/m', '${1}' . $version, (string) file_get_contents( $entry ), 1, $count );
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
	 * A copy that announces after after_setup_theme has started is ignored, even when it is newer
	 * (Rob's comment on the issue, 8 December: "One that announces later is ignored").
	 */
	public function test_a_copy_announced_after_the_choice_is_ignored(): void {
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
	 * Finds a PHP 7.4 binary: MOOD_RING_PHP74, or a usual place.
	 */
	private static function php74(): ?string {
		$candidates = array_filter(
			array(
				(string) getenv( 'MOOD_RING_PHP74' ),
				'/opt/homebrew/opt/php@7.4/bin/php',
				'/usr/local/opt/php@7.4/bin/php',
				'/usr/bin/php7.4',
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
	 * PHP 7.4 can read the entry file, and below 8.1 it does nothing and no other file is read
	 * (brief MR-01. Spec, How it loads, "Old PHP". Decision 12). CI runs the same check in its
	 * "Entry file on PHP 7.4" job, so this one may skip where no PHP 7.4 is installed.
	 */
	public function test_on_php_7_4_the_entry_file_loads_and_does_nothing(): void {
		$php = self::php74();
		if ( null === $php ) {
			$this->markTestSkipped( 'No PHP 7.4 here. Set MOOD_RING_PHP74. CI runs tests/php/Loader/old-php.php on 7.4.' );
		}
		exec( escapeshellarg( $php ) . ' -l ' . escapeshellarg( self::root() . '/mood-ring.php' ) . ' 2>&1', $lint, $lint_code );
		$this->assertSame( 0, $lint_code, implode( "\n", $lint ) );

		[ $code, $output ] = self::old_php( $php );
		$this->assertSame( 0, $code, $output );
	}

	/**
	 * The old-PHP check can fail: on this PHP, which is 8.1 or newer, Mood Ring does its work, so
	 * the same check must report that it did.
	 */
	public function test_the_old_php_check_fails_where_mood_ring_runs(): void {
		[ $code, $output ] = self::old_php( PHP_BINARY );
		$this->assertSame( 1, $code, $output );
		$this->assertStringContainsString( 'did work below 8.1', $output );
	}

	/**
	 * CI checks the entry file on PHP 7.4, in a job the required "CI passed" check waits for
	 * (brief MR-01. Spec, Testing. AGENTS.md: a new CI job goes in the needs list of CI passed).
	 */
	public function test_ci_checks_the_entry_file_on_php_7_4(): void {
		$yaml = (string) file_get_contents( self::root() . '/.github/workflows/ci.yml' );
		preg_match_all( '/^  ([a-z][\w-]*):\n((?:(?:    .*)?\n)*)/m', $yaml, $jobs, PREG_SET_ORDER );
		$this->assertNotSame( array(), $jobs );

		$found = null;
		foreach ( $jobs as $job ) {
			if ( preg_match( '/php-version:\s*[\'"]?7\.4[\'"]?\s*$/m', $job[2] )
				&& preg_match( '/^\s*- run: php -l mood-ring\.php\s*$/m', $job[2] )
				&& preg_match( '/^\s*- run: php tests\/php\/Loader\/old-php\.php\s*$/m', $job[2] ) ) {
				$found = $job[1];
			}
		}
		$this->assertNotNull( $found, 'A job sets up PHP 7.4, lints the entry file and runs the old-PHP check.' );

		$this->assertMatchesRegularExpression( '/^    needs: \[[^\]]*\b' . preg_quote( (string) $found, '/' ) . '\b[^\]]*\]/m', $yaml, 'CI passed waits for the job.' );
	}
}
