<?php
/**
 * Tests that hold `composer suite`, tests/php/suite.php, to issues #18 and #39 as Rob settled them.
 *
 * Each test builds a small folder of tests in a scratch folder, runs the real PHPUnit on it with
 * no configuration to write a real log, and then runs the check as a person does:
 * `php tests/php/suite.php <log> <folder>`, from the repository's root. Where a case cannot come
 * from a real run, such as a log a test script cut short or a total no test shows, the real log
 * is edited, as a careless script or a crash would leave it.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- The check and PHPUnit run in processes of their own.

/**
 * The suite runs once, with a log, and a check reads the log (#18, Settled 1. #39, Settled 1).
 */
final class SuiteCheckTest extends TestCase {

	/**
	 * The scratch folder of the running test.
	 *
	 * @var string
	 */
	private string $scratch = '';

	/**
	 * Files whose dates a test changed, with the date to give back.
	 *
	 * @var array<string, int>
	 */
	private array $dates = array();

	/**
	 * Makes the scratch folder.
	 */
	protected function setUp(): void {
		$this->scratch = sys_get_temp_dir() . '/moodring-suite-' . getmypid() . '-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->scratch, 0777, true );
	}

	/**
	 * Gives back the dates a test changed, and removes the scratch folder.
	 */
	protected function tearDown(): void {
		foreach ( $this->dates as $file => $date ) {
			touch( $file, $date );
		}
		clearstatcache();
		exec( 'rm -rf ' . escapeshellarg( $this->scratch ) );
	}

	/**
	 * The repository's root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * A folder of tests that holds each kind the check must count: plain tests, named and numbered
	 * data sets, a skipped test and a folder inside the folder. GammaTest extends an abstract class
	 * and uses a trait that hold helpers and no tests, which is allowed: tests are not handed down
	 * (#18, Settled after the second review, 2).
	 *
	 * @return array<string, string> Each file's contents, by its path in the folder.
	 */
	private static function passing(): array {
		$head = "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\n";
		return array(
			'AlphaTest.php'       => $head . 'final class AlphaTest extends TestCase {
	public function test_one(): void { $this->assertTrue( true ); }
	public function test_two(): void { $this->assertTrue( true ); }
	/** @dataProvider words */
	public function test_words( string $w ): void { $this->assertNotSame( "", $w ); }
	public static function words(): array { return array( "short" => array( "a" ), "long" => array( "b" ) ); }
	/** @dataProvider numbers */
	public function test_numbers( int $n ): void { $this->assertGreaterThan( 0, $n ); }
	public static function numbers(): array { return array( array( 1 ), array( 2 ) ); }
	public function test_skipped(): void { $this->markTestSkipped( "Needs a tool this machine lacks." ); }
}
',
			'Nested/BetaTest.php' => $head . 'final class BetaTest extends TestCase {
	public function test_nested(): void { $this->assertTrue( true ); }
}
',
			'Shared/Base.php'     => $head . 'abstract class Base extends TestCase {
	protected function base_helper(): bool { return true; }
}
',
			'Shared/Borrowed.php' => "<?php\nnamespace MoodRingFixture;\n" . 'trait Borrowed {
	public function trait_helper(): bool { return true; }
}
',
			'GammaTest.php'       => $head . 'require_once __DIR__ . "/Shared/Base.php";
require_once __DIR__ . "/Shared/Borrowed.php";
final class GammaTest extends Base {
	use Borrowed;
	public function test_gamma(): void { $this->assertTrue( $this->base_helper() && $this->trait_helper() ); }
}
',
		);
	}

	/**
	 * Writes a folder of tests into the scratch folder, dated a while ago so that the log is newer.
	 *
	 * @param array<string, string> $files Each file's contents, by its path in the folder.
	 * @return string The folder.
	 */
	private function folder( array $files ): string {
		$folder = $this->scratch . '/tests';
		foreach ( $files as $path => $contents ) {
			if ( ! is_dir( dirname( $folder . '/' . $path ) ) ) {
				mkdir( dirname( $folder . '/' . $path ), 0777, true );
			}
			file_put_contents( $folder . '/' . $path, $contents );
			touch( $folder . '/' . $path, time() - 100 );
		}
		if ( ! is_dir( $folder ) ) {
			mkdir( $folder );
		}
		return $folder;
	}

	/**
	 * Runs the real PHPUnit on a folder with no configuration, as a `test` script whose exit code
	 * nobody reads would, and returns the log it wrote.
	 *
	 * @param string             $folder  The folder of tests.
	 * @param array<int, string> $options More of PHPUnit's options, such as a `--filter`.
	 */
	private function run_phpunit( string $folder, array $options = array() ): string {
		$log = $this->scratch . '/log.xml';
		exec(
			implode(
				' ',
				array_map(
					'escapeshellarg',
					array_merge( array( PHP_BINARY, '-d', 'memory_limit=1G', self::root() . '/vendor/bin/phpunit', '--no-configuration', '--log-junit', $log ), $options, array( $folder ) )
				)
			) . ' 2>&1',
			$output
		);
		$this->assertFileExists( $log, 'PHPUnit wrote a log: ' . implode( "\n", $output ) );
		return $log;
	}

	/**
	 * Runs the check as a person does, from the repository's root.
	 *
	 * @param array<int, string> $arguments The log, and the folder.
	 * @return array{0: int, 1: string} Its exit code, and what it printed.
	 */
	private function check( array $arguments ): array {
		clearstatcache();
		$command = implode( ' ', array_map( 'escapeshellarg', array_merge( array( PHP_BINARY, self::root() . '/tests/php/suite.php' ), $arguments ) ) );
		exec( 'cd ' . escapeshellarg( self::root() ) . ' && ' . $command . ' 2>&1', $output, $code );
		return array( $code, implode( "\n", $output ) );
	}

	/**
	 * Edits a log, as a script that cut a run short or a crash would leave it.
	 *
	 * @param string                    $log  The log.
	 * @param callable(\DOMXPath): void $edit The change.
	 */
	private static function edit( string $log, callable $edit ): void {
		$document = new \DOMDocument();
		$document->load( $log );
		$edit( new \DOMXPath( $document ) );
		$document->save( $log );
		touch( $log, time() );
	}

	/**
	 * Removes every node an XPath expression finds.
	 *
	 * @param string $log   The log.
	 * @param string $xpath The nodes to remove.
	 */
	private function remove_from( string $log, string $xpath ): void {
		self::edit(
			$log,
			function ( \DOMXPath $path ) use ( $xpath ): void {
				$nodes = $path->query( $xpath );
				$this->assertNotFalse( $nodes );
				$this->assertGreaterThan( 0, $nodes->length, 'The log holds ' . $xpath );
				foreach ( iterator_to_array( $nodes ) as $node ) {
					$parent = $node->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own name.
					if ( $node instanceof \DOMElement && null !== $parent ) {
						$parent->removeChild( $node );
					}
				}
			}
		);
	}

	/**
	 * Each test the check names, with what it says of it: every `Class::method` it prints, by its
	 * class's short name, the method, and the data set's name where it has one.
	 *
	 * @param string $output What the check printed.
	 * @return list<string> Each as "Class::method <data set> <what>", sorted.
	 */
	private static function named( string $output ): array {
		preg_match_all( '/(?:[\w\\\\]*\\\\)?(\w+)::(\w+)( "[^"]*"| #\d+)? (did not run|failed|raised an error|is a test in a class that is not final|is a test in a trait)\./', $output, $found, PREG_SET_ORDER );
		$named = array();
		foreach ( $found as $one ) {
			$named[] = trim( $one[1] . '::' . $one[2] . ( $one[3] ?? '' ) ) . ' ' . $one[4];
		}
		$named = array_values( array_unique( $named ) );
		sort( $named );
		return $named;
	}

	/**
	 * Asserts that the check failed with exit code 1, and named exactly the given tests.
	 *
	 * @param array{0: int, 1: string} $result What the check returned.
	 * @param array<int, string>       $named  Each test it must name, as named() gives them.
	 */
	private function assertFailsNaming( array $result, array $named ): void {
		[ $code, $output ] = $result;
		$this->assertSame( 1, $code, "The check exits 1. It printed:\n" . $output );
		sort( $named );
		$this->assertSame( $named, self::named( $output ), "The check names each missing or failed test, and only those. It printed:\n" . $output );
	}

	/**
	 * Asserts that the check failed, named exactly the given tests, and printed nothing else that is
	 * wrong but the given other lines: every line it lists is read, so a line nobody expected fails.
	 *
	 * @param array{0: int, 1: string} $result What the check returned.
	 * @param array<int, string>       $named  Each test it must name, as named() gives them.
	 * @param array<int, string>       $others Each other line it must print, as the end of that line.
	 */
	private function assertFailsWithExactly( array $result, array $named, array $others = array() ): void {
		$this->assertFailsNaming( $result, $named );
		preg_match_all( '/^- (.*)$/m', $result[1], $lines );
		$this->assertCount( count( $named ) + count( $others ), $lines[1], "The check lists each wrong thing once, and nothing else. It printed:\n" . $result[1] );
		foreach ( $others as $other ) {
			$found = array_filter( $lines[1], static fn ( string $line ): bool => str_ends_with( $line, $other ) );
			$this->assertCount( 1, $found, $other . " is listed once. It printed:\n" . $result[1] );
		}
	}

	/**
	 * Asserts that the check lists the given words as one whole line, after the namespace of the
	 * class, with nothing after them: so a whole method that did not run is not told "Other data sets
	 * of the test did.", which is said of a data set alone (fourth review of #40, follow-up 1).
	 *
	 * @param array{0: int, 1: string} $result What the check returned.
	 * @param string                   $line   The whole line, from the class's short name to its end.
	 */
	private function assertListsLine( array $result, string $line ): void {
		preg_match_all( '/^- (?:[\w\\\\]*\\\\)?(.*)$/m', $result[1], $lines );
		$this->assertContains( $line, $lines[1], "The check lists the line \"$line\", whole. It printed:\n" . $result[1] );
	}

	/**
	 * A log in which every test in the folder ran and passed passes: a skipped test counts as
	 * run, and a final class may extend an abstract class and use a trait that declare no tests
	 * (PR #40, Choices. #18, Settled after the second review, 2).
	 */
	public function test_a_log_in_which_every_test_ran_and_passed_passes(): void {
		$folder         = $this->folder( self::passing() );
		[ $code, $out ] = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertSame( 0, $code, $out );
		$this->assertSame( array(), self::named( $out ), $out );
	}

	/**
	 * A test method that did not run fails the check, and is named (#18, Settled 1).
	 */
	public function test_a_test_method_that_did_not_run_fails_and_is_named(): void {
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testcase[@name="test_two"]' );
		$result = $this->check( array( $log, $folder ) );
		$this->assertFailsNaming( $result, array( 'AlphaTest::test_two did not run' ) );
		$this->assertListsLine( $result, 'AlphaTest::test_two did not run.' );
	}

	/**
	 * A test file that did not run fails the check, and each of its tests is named. The file is
	 * in a folder inside the folder (#18, Settled 1).
	 */
	public function test_a_test_file_in_a_folder_inside_the_folder_that_did_not_run_fails(): void {
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testsuite[contains(@name, "BetaTest")]' );
		$result = $this->check( array( $log, $folder ) );
		$this->assertFailsNaming( $result, array( 'BetaTest::test_nested did not run' ) );
		$this->assertListsLine( $result, 'BetaTest::test_nested did not run.' );
	}

	/**
	 * A data set that was left out fails the check, as a `--filter` in the `test` script would
	 * leave it, though other data sets of the same test ran (#18, Settled 1).
	 */
	public function test_a_data_set_that_was_left_out_fails_and_is_named(): void {
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testcase[@name=\'test_words with data set "long"\']' );
		$result = $this->check( array( $log, $folder ) );
		$this->assertFailsNaming( $result, array( 'AlphaTest::test_words "long" did not run' ) );
		$this->assertListsLine( $result, 'AlphaTest::test_words "long" did not run. Other data sets of the test did.' );

		$log = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testcase[@name="test_numbers with data set #1"]' );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 1, $code, 'A numbered data set that was left out fails the check: ' . $out );
		$this->assertStringContainsString( 'AlphaTest::test_numbers', $out );
		$this->assertStringNotContainsString( 'test_words', $out );
	}

	/**
	 * Every data set of a test left out, the test's other data sets with them, fails the check.
	 */
	public function test_a_test_whose_every_data_set_was_left_out_fails(): void {
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testsuite[contains(@name, "::test_words")]' );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 1, $code, $out );
		$this->assertStringContainsString( 'AlphaTest::test_words', $out );
	}

	/**
	 * With no log, as when the `test` script is `echo phpunit`, the check fails (#18, Settled 1).
	 */
	public function test_no_log_fails(): void {
		$folder         = $this->folder( self::passing() );
		[ $code, $out ] = $this->check( array( $this->scratch . '/none.xml', $folder ) );
		$this->assertSame( 1, $code, $out );
	}

	/**
	 * An empty log, a log that is not XML, and a log with no tests in it each fail the check, even
	 * when the folder holds no tests either: the script must run some tests (#18, Settled 1).
	 */
	public function test_a_log_with_no_tests_fails(): void {
		$full  = $this->folder( self::passing() );
		$empty = $this->scratch . '/nothing';
		mkdir( $empty );
		$logs = array(
			'empty'           => '',
			'not XML'         => "phpunit\n",
			'no suites'       => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<testsuites/>\n",
			'a suite of none' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<testsuites>\n  <testsuite name=\"\" tests=\"0\" assertions=\"0\" errors=\"0\" warnings=\"0\" failures=\"0\" skipped=\"0\" time=\"0\"/>\n</testsuites>\n",
		);
		foreach ( $logs as $about => $contents ) {
			$log = $this->scratch . '/log.xml';
			file_put_contents( $log, $contents );
			foreach ( array( $full, $empty ) as $folder ) {
				[ $code, $out ] = $this->check( array( $log, $folder ) );
				$this->assertSame( 1, $code, 'A log that is ' . $about . ' fails, for ' . basename( $folder ) . ': ' . $out );
			}
		}
	}

	/**
	 * A log older than composer.json, phpunit.xml.dist or any PHP file in the folder is from an
	 * earlier run, and fails the check. A log as new as the newest of them passes: only older
	 * fails (PR #40, Choices).
	 */
	public function test_a_log_older_than_what_the_run_reads_fails(): void {
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		$then   = time() - 1000;

		$read = array(
			'composer.json'                 => self::root() . '/composer.json',
			'phpunit.xml.dist'              => self::root() . '/phpunit.xml.dist',
			'a test file'                   => $folder . '/AlphaTest.php',
			'a test file in a folder'       => $folder . '/Nested/BetaTest.php',
			'a PHP file that is not a test' => $folder . '/Shared/Base.php',
		);
		foreach ( $read as $file ) {
			$this->dates[ $file ] ??= (int) filemtime( $file );
		}
		foreach ( $this->folder_files( $folder ) as $file ) {
			touch( $file, $then - 100 );
		}

		foreach ( $read as $about => $newest ) {
			foreach ( $read as $file ) {
				touch( $file, $file === $newest ? $then : $then - 100 );
			}
			touch( $log, $then );
			[ $code, $out ] = $this->check( array( $log, $folder ) );
			$this->assertSame( 0, $code, 'A log as new as ' . $about . ' passes: ' . $out );

			touch( $log, $then - 1 );
			[ $code, $out ] = $this->check( array( $log, $folder ) );
			$this->assertSame( 1, $code, 'A log one second older than ' . $about . ' fails: ' . $out );
		}
	}

	/**
	 * Every PHP file in a folder, at any depth.
	 *
	 * @param string $folder The folder.
	 * @return list<string>
	 */
	private function folder_files( string $folder ): array {
		$files = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $folder, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		return $files;
	}

	/**
	 * A `*Test.php` file that holds no tests fails the check, whether it holds a test class with
	 * none or no class at all (PR #40, What was built).
	 */
	public function test_a_test_file_that_holds_no_tests_fails(): void {
		$cases = array(
			'EmptyTest.php'   => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\nfinal class EmptyTest extends TestCase {\n\tpublic function helper(): void {}\n}\n",
			'NothingTest.php' => "<?php\n// Nothing here yet.\n",
		);
		foreach ( $cases as $name => $contents ) {
			exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/tests' ) );
			$folder         = $this->folder( self::passing() + array( $name => $contents ) );
			[ $code, $out ] = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
			$this->assertSame( 1, $code, $name . ' holds no tests: ' . $out );
			$this->assertStringContainsString( basename( $name, '.php' ), $out, 'The check names ' . $name . '.' );
		}
	}

	/**
	 * A test file PHPUnit passes over, because its name does not end in Test.php, fails the
	 * check, and each of its tests is named: what should have run is read from the source, not
	 * from what PHPUnit found. A test is each method whose name starts with test, as PHPUnit
	 * reads it and as PR #40 says: test_delta, testCamel and testsomething alike.
	 */
	public function test_a_test_file_phpunit_passes_over_fails(): void {
		$folder = $this->folder(
			self::passing() + array(
				'DeltaTests.php' => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\nfinal class DeltaTests extends TestCase {\n\tpublic function test_delta(): void { \$this->assertTrue( true ); }\n\tpublic function testCamel(): void { \$this->assertTrue( true ); }\n\tpublic function testsomething(): void { \$this->assertTrue( true ); }\n}\n",
			)
		);
		$this->assertFailsNaming( $this->check( array( $this->run_phpunit( $folder ), $folder ) ), array( 'DeltaTests::test_delta did not run', 'DeltaTests::testCamel did not run', 'DeltaTests::testsomething did not run' ) );
	}

	/**
	 * A whole method that PHPUnit's list names and the run left out fails the check, and is named,
	 * where the source alone cannot name it: a test marked `@test` whose name does not start with
	 * `test`, and a test that a final class in the folder takes from an abstract class outside it.
	 * Each is left out as `--filter` leaves it. When the run leaves nothing out of MarkTest, the
	 * check passes (#18, Settled after the first review, 6, the second part of the first review's follow-up 3;
	 * third review of #40, finding 1).
	 */
	public function test_phpunit_s_list_names_a_whole_method_that_did_not_run(): void {
		$head           = self::head();
		$folder         = $this->folder(
			array(
				'MarkTest.php' => $head . "final class MarkTest extends TestCase {\n\tpublic function test_named(): void { \$this->assertTrue( true ); }\n\t/** @test */\n\tpublic function it_adds(): void { \$this->assertTrue( true ); }\n}\n",
			)
		);
		[ $code, $out ] = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertSame( 0, $code, 'Both ran: ' . $out );
		$result = $this->check( array( $this->run_phpunit( $folder, array( '--filter', 'test_named' ) ), $folder ) );
		$this->assertFailsWithExactly( $result, array( 'MarkTest::it_adds did not run' ) );
		$this->assertListsLine( $result, 'MarkTest::it_adds did not run.' );

		exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/tests' ) );
		mkdir( $this->scratch . '/outside' );
		file_put_contents( $this->scratch . '/outside/Elder.php', $head . "abstract class Elder extends TestCase {\n\tpublic function test_handed_down(): void { \$this->assertTrue( true ); }\n}\n" );
		$folder = $this->folder(
			array(
				'OneTest.php' => $head . "require_once dirname( __DIR__ ) . '/outside/Elder.php';\nfinal class OneTest extends Elder {\n\tpublic function test_one_own(): void { \$this->assertTrue( true ); }\n}\n",
			)
		);
		$this->assertStringContainsString( 'test_handed_down', (string) file_get_contents( $this->run_phpunit( $folder ) ), 'PHPUnit runs what OneTest takes.' );
		$result = $this->check( array( $this->run_phpunit( $folder, array( '--filter', 'test_one_own' ) ), $folder ) );
		$this->assertFailsWithExactly( $result, array( 'OneTest::test_handed_down did not run' ) );
		$this->assertListsLine( $result, 'OneTest::test_handed_down did not run.' );
	}

	/**
	 * A method none of whose data sets ran did not run, so it is named once, in the words for a
	 * missing method, `Class::method did not run.`, and not once for each data set. The words for a
	 * data set say "Other data sets of the test did.", which is not so here. It holds for a method
	 * found only in PHPUnit's list, a method marked `@test` that a `--filter` leaves out, and for one
	 * found in the source, removed from the log (PR #40's account of what the check prints. Review
	 * of #47, follow-up 4). With one data set of it run, the other is named in the words for a data
	 * set.
	 */
	public function test_a_method_none_of_whose_data_sets_ran_is_named_once_as_a_whole_method(): void {
		$folder         = $this->folder(
			array(
				'MarkTest.php' => self::head() . 'final class MarkTest extends TestCase {
	public function test_named(): void { $this->assertTrue( true ); }
	/**
	 * @test
	 * @dataProvider rows
	 */
	public function it_adds( int $n ): void { $this->assertGreaterThan( 0, $n ); }
	public static function rows(): array { return array( "a" => array( 1 ), "b" => array( 2 ) ); }
}
',
			)
		);
		[ $code, $out ] = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertSame( 0, $code, 'Every test ran: ' . $out );

		$result = $this->check( array( $this->run_phpunit( $folder, array( '--filter', 'test_named' ) ), $folder ) );
		$this->assertFailsWithExactly( $result, array( 'MarkTest::it_adds did not run' ) );
		$this->assertListsLine( $result, 'MarkTest::it_adds did not run.' );

		$result = $this->check( array( $this->run_phpunit( $folder, array( '--filter', '/test_named|it_adds with data set "a"/' ) ), $folder ) );
		$this->assertFailsWithExactly( $result, array( 'MarkTest::it_adds "b" did not run' ) );
		$this->assertListsLine( $result, 'MarkTest::it_adds "b" did not run. Other data sets of the test did.' );

		exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/tests' ) );
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testsuite[contains(@name, "::test_words")]' );
		$result = $this->check( array( $log, $folder ) );
		$this->assertFailsWithExactly( $result, array( 'AlphaTest::test_words did not run' ) );
		$this->assertListsLine( $result, 'AlphaTest::test_words did not run.' );
	}

	/**
	 * A test that is not public, which PHPUnit does not run, fails the check.
	 */
	public function test_a_test_that_is_not_public_fails(): void {
		$files                  = self::passing();
		$files['AlphaTest.php'] = str_replace( 'public function test_two', 'protected function test_two', $files['AlphaTest.php'] );
		$folder                 = $this->folder( $files );
		$result                 = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertSame( 1, $result[0], $result[1] );
		$this->assertListsLine( $result, 'AlphaTest::test_two did not run.' );
	}

	/**
	 * A test that failed and a test that raised an error each fail the check and are named, with
	 * the data set's name where there is one, though every test ran. This is the log a `test`
	 * script such as `phpunit || true` leaves, whose exit code says nothing (#39, Settled 1).
	 */
	public function test_a_failure_or_an_error_in_the_log_fails_and_is_named(): void {
		$folder = $this->folder(
			self::passing() + array(
				'FaultTest.php' => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\n" . 'final class FaultTest extends TestCase {
	public function test_passes(): void { $this->assertTrue( true ); }
	public function test_fails(): void { $this->assertSame( 1, 2 ); }
	public function test_throws(): void { throw new \RuntimeException( "Broken." ); }
	/** @dataProvider cases */
	public function test_cases( int $n ): void { $this->assertSame( 1, $n ); }
	public static function cases(): array { return array( "good" => array( 1 ), "bad" => array( 2 ) ); }
	/** @dataProvider throwing */
	public function test_throwing( int $n ): void { if ( 2 === $n ) { throw new \LogicException( "No." ); } $this->assertTrue( true ); }
	public static function throwing(): array { return array( "calm" => array( 1 ), "loud" => array( 2 ) ); }
}
',
			)
		);
		$this->assertFailsNaming(
			$this->check( array( $this->run_phpunit( $folder ), $folder ) ),
			array(
				'FaultTest::test_fails failed',
				'FaultTest::test_throws raised an error',
				'FaultTest::test_cases "bad" failed',
				'FaultTest::test_throwing "loud" raised an error',
			)
		);
	}

	/**
	 * One failure alone, in a log where every other test passed, fails the check: the limit is
	 * none.
	 */
	public function test_a_single_failure_fails(): void {
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		self::edit(
			$log,
			static function ( \DOMXPath $path ): void {
				$case = $path->query( '//testcase[@name="test_nested"]' );
				if ( false !== $case && $case->item( 0 ) instanceof \DOMElement ) {
					$case->item( 0 )->appendChild( $path->document->createElement( 'failure', 'Failed asserting that false is true.' ) );
				}
			}
		);
		$this->assertFailsNaming( $this->check( array( $log, $folder ) ), array( 'BetaTest::test_nested failed' ) );
	}

	/**
	 * An error after a class's last test, which PHPUnit logs on no test of the class's own, fails
	 * the check.
	 */
	public function test_an_error_after_a_class_s_last_test_fails(): void {
		$folder         = $this->folder(
			self::passing() + array(
				'TornTest.php' => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\n" . 'final class TornTest extends TestCase {
	public static function tearDownAfterClass(): void { throw new \RuntimeException( "Late." ); }
	public function test_fine(): void { $this->assertTrue( true ); }
}
',
			)
		);
		[ $code, $out ] = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertSame( 1, $code, $out );
		$this->assertStringContainsString( 'TornTest', $out );
	}

	/**
	 * A failure or an error that the outermost suite counts but no test shows fails the check,
	 * and is counted. A count equal to what the tests show passes (PR #40, Choices).
	 */
	public function test_a_fault_the_log_counts_but_no_test_shows_fails_and_is_counted(): void {
		$folder = $this->folder( self::passing() );
		foreach ( array(
			'errors'   => 1,
			'failures' => 2,
		) as $total => $more ) {
			$log = $this->run_phpunit( $folder );
			self::edit(
				$log,
				static function ( \DOMXPath $path ) use ( $total, $more ): void {
					$outer = $path->query( '/testsuites/testsuite' );
					if ( false !== $outer && $outer->item( 0 ) instanceof \DOMElement ) {
						$outer->item( 0 )->setAttribute( $total, (string) ( (int) $outer->item( 0 )->getAttribute( $total ) + $more ) );
					}
				}
			);
			$result = $this->check( array( $log, $folder ) );
			$this->assertFailsNaming( $result, array() );
			$this->assertStringContainsString( 'The log counts ' . $more . ' more failures or errors than its tests show.', $result[1] );
		}
	}

	/**
	 * A test is any method whose name starts with test, as PHPUnit reads it: a public
	 * `testsomething()` that ran counts as run, and one that is not public, which PHPUnit does not
	 * run, fails the check and is named, in a file PHPUnit reads (#18, Settled after the first
	 * review, 1).
	 */
	public function test_a_test_whose_name_goes_on_in_a_lowercase_letter_is_a_test(): void {
		$ran            = "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\nfinal class OkTest extends TestCase {\n\tpublic function testsomething(): void { \$this->assertTrue( true ); }\n\tpublic function testament(): void { \$this->assertTrue( true ); }\n\tpublic function test_visible(): void { \$this->assertTrue( true ); }\n}\n";
		$folder         = $this->folder( self::passing() + array( 'OkTest.php' => $ran ) );
		[ $code, $out ] = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertSame( 0, $code, 'Tests named testsomething and testament that ran pass: ' . $out );

		exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/tests' ) );
		$hidden = str_replace( 'public function testsomething', 'protected function testsomething', $ran );
		$hidden = str_replace( 'public function testament', 'private function testament', $hidden );
		$folder = $this->folder( self::passing() + array( 'OkTest.php' => $hidden ) );
		$this->assertFailsNaming( $this->check( array( $this->run_phpunit( $folder ), $folder ) ), array( 'OkTest::testsomething did not run', 'OkTest::testament did not run' ) );
	}

	/**
	 * A risky test, such as one that asserts nothing, fails the check, and is named as having
	 * raised an error, the words PHPUnit's log gives it (#18, Settled after the first review, 3).
	 */
	public function test_a_risky_test_fails_and_is_named_as_raising_an_error(): void {
		$folder = $this->folder(
			self::passing() + array(
				'RiskyTest.php' => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\nfinal class RiskyTest extends TestCase {\n\tpublic function test_fine(): void { \$this->assertTrue( true ); }\n\tpublic function test_asserts_nothing(): void {}\n}\n",
			)
		);
		$result = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertFailsNaming( $result, array( 'RiskyTest::test_asserts_nothing raised an error' ) );
		$this->assertStringContainsString( 'RiskyTest::test_asserts_nothing raised an error.', $result[1] );
	}

	/**
	 * An incomplete test counts as run, as a skipped one does, whether it stands alone or is a data
	 * set (#18, Settled after the first review, 3).
	 */
	public function test_an_incomplete_test_counts_as_run(): void {
		$folder         = $this->folder(
			self::passing() + array(
				'UnfinishedTest.php' => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\n" . 'final class UnfinishedTest extends TestCase {
	public function test_later(): void { $this->markTestIncomplete( "Not written yet." ); }
	/** @dataProvider rows */
	public function test_rows( int $n ): void { if ( 2 === $n ) { $this->markTestIncomplete( "Not yet." ); } $this->assertSame( 1, $n ); }
	public static function rows(): array { return array( "done" => array( 1 ), "undone" => array( 2 ) ); }
}
',
			)
		);
		$log            = $this->run_phpunit( $folder );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 0, $code, $out );
		$this->assertSame( array(), self::named( $out ), $out );

		$this->remove_from( $log, '//testcase[@name="test_later"]' );
		$this->assertFailsNaming( $this->check( array( $log, $folder ) ), array( 'UnfinishedTest::test_later did not run' ) );
	}

	/**
	 * The data sets whose names hold " with data set ", where it stands in the name, once or twice.
	 *
	 * @return array<string, string>
	 */
	private static function odd_names(): array {
		return array(
			'middle' => 'a row with data set in it',
			'twice'  => 'rows with data set and with data set again',
			'start'  => 'with data set at the start',
			'end'    => 'one more with data set',
			'number' => 'looks with data set #1',
		);
	}

	/**
	 * A folder whose NamesTest has a data set for each name in odd_names(), and a plain one. A data
	 * set fails when the environment variable named for its key says "fail".
	 *
	 * @return string The folder.
	 */
	private function names_folder(): string {
		$rows = '';
		foreach ( self::odd_names() as $key => $name ) {
			$rows .= '"' . $name . '" => array( "' . $key . '" ), ';
		}
		$names = "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\n" . 'final class NamesTest extends TestCase {
	/** @dataProvider rows */
	public function test_names( string $key ): void { $this->assertNotSame( "fail", getenv( "MOODRING_FIXTURE_" . strtoupper( $key ) ) ); }
	public static function rows(): array { return array( "plain" => array( "plain" ), ' . $rows . ' ); }
}
';
		return $this->folder( self::passing() + array( 'NamesTest.php' => $names ) );
	}

	/**
	 * A data set's name may hold any words, " with data set " among them: when every data set ran,
	 * the check passes, and when one of them was left out, it fails and names the test. When one
	 * failed, it is named by the whole of its name, as PHPUnit wrote it (#18, Settled after the
	 * first review, 4).
	 */
	public function test_a_data_set_whose_name_holds_with_data_set_counts_as_run(): void {
		$folder = $this->names_folder();
		$log    = $this->run_phpunit( $folder );

		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 0, $code, 'Every data set ran: ' . $out );
		$this->assertSame( array(), self::named( $out ), $out );

		foreach ( self::odd_names() as $name ) {
			copy( $log, $this->scratch . '/one.xml' );
			$this->remove_from( $this->scratch . '/one.xml', '//testcase[@name=\'test_names with data set "' . $name . '"\']' );
			[ $code, $out ] = $this->check( array( $this->scratch . '/one.xml', $folder ) );
			$this->assertSame( 1, $code, 'The data set "' . $name . '" was left out: ' . $out );
			$named = self::named( $out );
			$this->assertCount( 1, $named, $out );
			$this->assertMatchesRegularExpression( '/^NamesTest::test_names "[^"]*" did not run$/', $named[0], $out );
		}

		foreach ( self::odd_names() as $key => $name ) {
			putenv( 'MOODRING_FIXTURE_' . strtoupper( $key ) . '=fail' );
			try {
				$this->assertFailsNaming( $this->check( array( $this->run_phpunit( $folder ), $folder ) ), array( 'NamesTest::test_names "' . $name . '" failed' ) );
			} finally {
				putenv( 'MOODRING_FIXTURE_' . strtoupper( $key ) );
			}
		}
	}

	/**
	 * A data set that was left out fails the check, and is named as PHPUnit's list writes it: with
	 * " with data set " taken out of its name wherever a space stands on each side of those words
	 * (#18, Settled after the second review, 1). The message is
	 * `Class::method "name" did not run. Other data sets of the test did.`
	 */
	public function test_a_data_set_left_out_is_named_as_phpunit_s_list_writes_it(): void {
		$as_listed = array(
			'middle' => 'a rowin it',
			'twice'  => 'rowsandagain',
			'start'  => 'with data set at the start',
			'end'    => 'one more with data set',
			'number' => 'looks#1',
		);
		$this->assertSame( array_keys( self::odd_names() ), array_keys( $as_listed ) );

		$folder = $this->names_folder();
		$log    = $this->run_phpunit( $folder );
		foreach ( self::odd_names() as $key => $name ) {
			copy( $log, $this->scratch . '/one.xml' );
			$this->remove_from( $this->scratch . '/one.xml', '//testcase[@name=\'test_names with data set "' . $name . '"\']' );
			$result = $this->check( array( $this->scratch . '/one.xml', $folder ) );
			$this->assertFailsWithExactly( $result, array( 'NamesTest::test_names "' . $as_listed[ $key ] . '" did not run' ) );
			$this->assertListsLine( $result, 'NamesTest::test_names "' . $as_listed[ $key ] . '" did not run. Other data sets of the test did.' );
		}
	}

	/**
	 * Tests the source reads past what PHP may hold between a test and the one before it: braces in
	 * strings in each of PHP's three forms, `"{$x}"`, `"${x}"` and a heredoc, braces in comments, a second class in one file, and a method that returns
	 * by reference. In a file PHPUnit passes over, each test is named (#18, Settled after the first
	 * review, 6; review of #40, follow-up 3; second review of #40, follow-up 1).
	 */
	public function test_the_source_is_read_past_braces_in_strings_a_second_class_and_a_reference(): void {
		$files  = array(
			'BraceTests.php'  => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\n" . 'final class BraceTests extends TestCase {
	public function test_before(): void { $this->assertTrue( true ); }
	public function helper( string $x ): string { return "{$x}" . "}" . \'}\' . "{" . \'{\'; }
	public function test_after_interpolation(): void { $this->assertTrue( true ); }
	// A closing brace in a comment: }
	/* And an opening one: { */
	public function test_after_comments(): void { $this->assertTrue( true ); }
	public function words(): string {
		return <<<TEXT
} } {$this->name()} }
TEXT;
	}
	public function test_after_a_heredoc(): void { $this->assertTrue( true ); }
	public function &test_by_reference(): array { static $a = array(); return $a; }
	public function test_last(): void { $this->assertTrue( true ); }
}
final class SecondTests extends TestCase {
	public function test_in_the_second_class(): void { $this->assertTrue( true ); }
}
',
			'DollarTests.php' => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\n" . 'final class DollarTests extends TestCase {
	public function test_before(): void { $this->assertTrue( true ); }
	public function helper( string $x ): string { return "${x}" . "}"; }
	public function test_after(): void { $this->assertTrue( true ); }
}
',
		);
		$folder = $this->folder( self::passing() + $files );
		$this->assertFailsNaming(
			$this->check( array( $this->run_phpunit( $folder ), $folder ) ),
			array(
				'BraceTests::test_before did not run',
				'BraceTests::test_after_interpolation did not run',
				'BraceTests::test_after_comments did not run',
				'BraceTests::test_after_a_heredoc did not run',
				'BraceTests::test_by_reference did not run',
				'BraceTests::test_last did not run',
				'SecondTests::test_in_the_second_class did not run',
				'DollarTests::test_before did not run',
				'DollarTests::test_after did not run',
			)
		);
	}

	/**
	 * A method that returns by reference, in a file PHPUnit reads, runs and counts as run: the
	 * check does not fail on it.
	 */
	public function test_a_test_that_returns_by_reference_and_ran_passes(): void {
		$folder         = $this->folder(
			self::passing() + array(
				'RefTest.php' => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\nfinal class RefTest extends TestCase {\n\tpublic function &test_by_reference(): array { static \$a = array(); \$this->assertTrue( true ); return \$a; }\n}\n",
			)
		);
		$log            = $this->run_phpunit( $folder );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 0, $code, $out );

		$this->remove_from( $log, '//testcase[@name="test_by_reference"]' );
		$this->assertFailsNaming( $this->check( array( $log, $folder ) ), array( 'RefTest::test_by_reference did not run' ) );
	}

	/**
	 * When PHPUnit cannot list the tests, the check fails, though the log is new and every test in
	 * it passed: a file the tests load stopped loading after the run (#18, Settled after the first
	 * review, 6; review of #40, follow-up 3).
	 */
	public function test_a_list_phpunit_cannot_make_fails(): void {
		$folder         = $this->folder( self::passing() );
		$log            = $this->run_phpunit( $folder );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 0, $code, $out );

		$base = (string) file_get_contents( $folder . '/Shared/Base.php' );
		file_put_contents( $folder . '/Shared/Base.php', str_replace( "use PHPUnit\\Framework\\TestCase;\n", "use PHPUnit\\Framework\\TestCase;\nthrow new \\RuntimeException( 'Stopped loading.' );\n", $base ) );
		touch( $folder . '/Shared/Base.php', time() - 100 );
		touch( $log, time() );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 1, $code, "A list PHPUnit cannot make fails the check. It printed:\n" . $out );
	}

	/**
	 * The start of a fixture file: its namespace and TestCase.
	 */
	private static function head(): string {
		return "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\n";
	}

	/**
	 * A class that declares a test and is not final fails the check, though PHPUnit ran the test
	 * and it passed. So does an abstract class, which is not final either, whether or not a class
	 * extends it, and wherever the file stands. Whether the class extends TestCase itself or a class
	 * below it, and whether its test is public or not, makes no difference: in the review's case, a
	 * final class in a file PHPUnit passes over takes the test and runs none (third review of #40,
	 * finding 2). The test is named with the words PR #40 gives:
	 * `Class::method is a test in a class that is not final. Tests are not handed down, so make the
	 * class final.` (#18, Settled after the second review, 2).
	 */
	public function test_a_test_in_a_class_that_is_not_final_fails_though_it_ran(): void {
		$head  = self::head();
		$cases = array(
			'a plain class'                               => array( 'OpenTest.php' => $head . "class OpenTest extends TestCase {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n" ),
			'a plain class in a folder inside the folder' => array( 'Deep/Down/OpenTest.php' => $head . "class OpenTest extends TestCase {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n" ),
			'a class whose test method is final'          => array( 'OpenTest.php' => $head . "class OpenTest extends TestCase {\n\tfinal public function test_open(): void { \$this->assertTrue( true ); }\n}\n" ),
			'a class with "final" in a comment before it' => array( 'OpenTest.php' => $head . "/* final */ class OpenTest extends TestCase {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n" ),
			'a class beside a final one in the same file' => array( 'OpenTest.php' => $head . "final class OpenTest extends TestCase {\n\tpublic function test_closed(): void { \$this->assertTrue( true ); }\n}\nclass OpenTestToo extends TestCase {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n" ),
			'an abstract class no class extends'          => array( 'Shared/Lonely.php' => $head . "abstract class Lonely extends TestCase {\n\tpublic function test_open(): void {}\n}\n" ),
			'an abstract class a final class extends'     => array(
				'Shared/Elder.php' => $head . "abstract class Elder extends TestCase {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n",
				'HeirTest.php'     => $head . "require_once __DIR__ . '/Shared/Elder.php';\nfinal class HeirTest extends Elder {\n\tpublic function test_heir(): void { \$this->assertTrue( true ); }\n}\n",
			),
			'an abstract class whose parent is not TestCase' => array(
				'Shared/Elder.php' => $head . "require_once __DIR__ . '/Base.php';\nabstract class Elder extends Base {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n",
				'OneTest.php'      => $head . "require_once __DIR__ . '/Shared/Elder.php';\nfinal class OneTest extends Elder {\n\tpublic function test_one_own(): void { \$this->assertTrue( true ); }\n}\n",
				'TwoTests.php'     => $head . "require_once __DIR__ . '/Shared/Elder.php';\nfinal class TwoTests extends Elder {}\n",
			),
			'a plain class whose parent is not TestCase'  => array( 'OpenTest.php' => $head . "require_once __DIR__ . '/Shared/Base.php';\nclass OpenTest extends Base {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n" ),
			'an abstract class whose test is protected'   => array(
				'Shared/Elder.php' => $head . "abstract class Elder extends TestCase {\n\tprotected function test_open(): void { \$this->assertTrue( true ); }\n}\n",
				'HeirTest.php'     => $head . "require_once __DIR__ . '/Shared/Elder.php';\nfinal class HeirTest extends Elder {\n\tpublic function test_heir(): void { \$this->assertTrue( true ); }\n}\n",
			),
			'an abstract class whose test is private'     => array(
				'Shared/Elder.php' => $head . "abstract class Elder extends TestCase {\n\tprivate function test_open(): void { \$this->assertTrue( true ); }\n}\n",
				'HeirTest.php'     => $head . "require_once __DIR__ . '/Shared/Elder.php';\nfinal class HeirTest extends Elder {\n\tpublic function test_heir(): void { \$this->assertTrue( true ); }\n}\n",
			),
		);
		$names = array(
			'an abstract class whose parent is not TestCase' => 'Elder',
			'a plain class whose parent is not TestCase'  => 'OpenTest',
			'an abstract class whose test is protected'   => 'Elder',
			'an abstract class whose test is private'     => 'Elder',
			'a plain class'                               => 'OpenTest',
			'a plain class in a folder inside the folder' => 'OpenTest',
			'a class whose test method is final'          => 'OpenTest',
			'a class with "final" in a comment before it' => 'OpenTest',
			'a class beside a final one in the same file' => 'OpenTestToo',
			'an abstract class no class extends'          => 'Lonely',
			'an abstract class a final class extends'     => 'Elder',
		);
		foreach ( $cases as $about => $files ) {
			exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/tests' ) );
			$folder = $this->folder( self::passing() + $files );
			$result = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
			$this->assertSame( 1, $result[0], $about . ' fails: ' . $result[1] );
			$this->assertStringContainsString( $names[ $about ] . '::test_open is a test in a class that is not final. Tests are not handed down, so make the class final.', $result[1], $about . ' is named.' );
			if ( 'a class beside a final one in the same file' !== $about ) {
				$this->assertFailsWithExactly( $result, array( $names[ $about ] . '::test_open is a test in a class that is not final' ) );
			}
		}
	}

	/**
	 * A test declared in a trait fails the check, though the final class that uses it ran it and
	 * it passed, whether the trait has a file of its own or shares the class's `*Test.php` file, and
	 * so does one in a trait no class uses. A test that is not public, which nothing runs, is refused
	 * in a trait as well (third review of #40, finding 2). The test is named with the words PR #40
	 * gives: `Trait::method is a test in a trait. Tests are not handed down, so share it with a data
	 * provider.` (#18, Settled after the second review, 2).
	 */
	public function test_a_test_in_a_trait_fails_though_a_class_ran_it(): void {
		$head   = self::head();
		$folder = $this->folder(
			self::passing() + array(
				'Shared/Common.php' => "<?php\nnamespace MoodRingFixture;\ntrait Common {\n\tpublic function test_shared(): void { \$this->assertTrue( true ); }\n}\n",
				'Shared/Orphan.php' => "<?php\nnamespace MoodRingFixture;\ntrait Orphan {\n\tpublic function test_orphan(): void {}\n}\n",
				'OneTest.php'       => $head . "require_once __DIR__ . '/Shared/Common.php';\nfinal class OneTest extends TestCase {\n\tuse Common;\n\tpublic function test_one_own(): void { \$this->assertTrue( true ); }\n}\n",
				'InlineTest.php'    => $head . "trait Inline {\n\tpublic function test_inline(): void { \$this->assertTrue( true ); }\n}\nfinal class InlineTest extends TestCase {\n\tuse Inline;\n\tpublic function test_inline_own(): void { \$this->assertTrue( true ); }\n}\n",
				'Shared/Hidden.php' => "<?php\nnamespace MoodRingFixture;\ntrait Hidden {\n\tprotected function test_guarded(): void { \$this->assertTrue( true ); }\n\tprivate function test_kept(): void { \$this->assertTrue( true ); }\n}\n",
				'HiddenTest.php'    => $head . "require_once __DIR__ . '/Shared/Hidden.php';\nfinal class HiddenTest extends TestCase {\n\tuse Hidden;\n\tpublic function test_hidden_own(): void { \$this->assertTrue( true ); }\n}\n",
			)
		);
		$result = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertFailsWithExactly( $result, array( 'Common::test_shared is a test in a trait', 'Orphan::test_orphan is a test in a trait', 'Inline::test_inline is a test in a trait', 'Hidden::test_guarded is a test in a trait', 'Hidden::test_kept is a test in a trait' ) );
		$this->assertStringContainsString( 'Common::test_shared is a test in a trait. Tests are not handed down, so share it with a data provider.', $result[1] );
	}

	/**
	 * Tests are not handed down: a class has only the tests it declares. In the review's case, the
	 * abstract class and the trait are refused, and a `*Test.php` file whose final class takes every
	 * test it has and declares none "has no tests", though PHPUnit ran what it took and all passed.
	 * Where that class is in a file PHPUnit passes over, the abstract class and the trait are still
	 * refused. A final class that extends a plain class with tests is read the same way (#18, Settled
	 * after the second review, 2; second review of #40, finding 2).
	 */
	public function test_tests_are_not_handed_down_so_a_class_that_declares_none_has_none(): void {
		$head    = self::head();
		$shared  = array(
			'Shared/Common.php' => "<?php\nnamespace MoodRingFixture;\ntrait Common {\n\tpublic function test_shared(): void { \$this->assertTrue( true ); }\n}\n",
			'Shared/Parent.php' => $head . "abstract class Elder extends TestCase {\n\tpublic function test_handed_down(): void { \$this->assertTrue( true ); }\n}\n",
			'OneTest.php'       => $head . "require_once __DIR__ . '/Shared/Common.php';\nrequire_once __DIR__ . '/Shared/Parent.php';\nfinal class OneTest extends Elder {\n\tuse Common;\n\tpublic function test_one_own(): void { \$this->assertTrue( true ); }\n}\n",
		);
		$taker   = "require_once __DIR__ . '/Shared/Common.php';\nrequire_once __DIR__ . '/Shared/Parent.php';\nfinal class %s extends Elder {\n\tuse Common;\n}\n";
		$refused = array( 'Elder::test_handed_down is a test in a class that is not final', 'Common::test_shared is a test in a trait' );

		$folder = $this->folder( self::passing() + $shared + array( 'TwoTest.php' => $head . sprintf( $taker, 'TwoTest' ) ) );
		$log    = $this->run_phpunit( $folder );
		$this->assertStringContainsString( 'TwoTest', (string) file_get_contents( $log ), 'PHPUnit ran what TwoTest took.' );
		$result = $this->check( array( $log, $folder ) );
		$this->assertFailsWithExactly( $result, $refused, array( '/TwoTest.php has no tests.' ) );

		exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/tests' ) );
		$folder = $this->folder( self::passing() + $shared + array( 'TwoTests.php' => $head . sprintf( $taker, 'TwoTests' ) ) );
		$this->assertFailsWithExactly( $this->check( array( $this->run_phpunit( $folder ), $folder ) ), $refused );

		exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/tests' ) );
		$folder = $this->folder(
			self::passing() + array(
				'Shared/Plain.php' => $head . "class Plain extends TestCase {\n\tpublic function test_plain(): void { \$this->assertTrue( true ); }\n}\n",
				'ChildTest.php'    => $head . "require_once __DIR__ . '/Shared/Plain.php';\nfinal class ChildTest extends Plain {}\n",
			)
		);
		$result = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertFailsWithExactly( $result, array( 'Plain::test_plain is a test in a class that is not final' ), array( '/ChildTest.php has no tests.' ) );
	}

	/**
	 * Tests that two classes share take a data provider: two final classes, each declaring its own
	 * test with a provider from a trait that declares no test, pass. Each data set must run in each
	 * class: one left out of one class fails the check and is named in that class alone (#18,
	 * Settled after the second review, 2).
	 */
	public function test_tests_two_classes_share_take_a_data_provider_and_run_in_each(): void {
		$head           = self::head();
		$class          = "require_once %s . '/Shared/Rows.php';\nfinal class %s extends TestCase {\n\tuse Rows;\n\t/** @dataProvider rows */\n\tpublic function test_row( string \$r ): void { \$this->assertNotSame( '', \$r ); }\n}\n";
		$folder         = $this->folder(
			self::passing() + array(
				'Shared/Rows.php'    => "<?php\nnamespace MoodRingFixture;\ntrait Rows {\n\tpublic static function rows(): array { return array( 'first' => array( 'a' ), 'second' => array( 'b' ) ); }\n}\n",
				'OneTest.php'        => $head . sprintf( $class, '__DIR__', 'OneTest' ),
				'Nested/TwoTest.php' => $head . sprintf( $class, 'dirname( __DIR__ )', 'TwoTest' ),
			)
		);
		$log            = $this->run_phpunit( $folder );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 0, $code, 'Both classes ran both data sets: ' . $out );
		$this->assertSame( array(), self::named( $out ), $out );

		foreach ( array( 'OneTest', 'TwoTest' ) as $which ) {
			copy( $log, $this->scratch . '/one.xml' );
			$this->remove_from( $this->scratch . '/one.xml', '//testsuite[contains(@name, "' . $which . '")]//testcase[@name=\'test_row with data set "second"\']' );
			$this->assertFailsWithExactly( $this->check( array( $this->scratch . '/one.xml', $folder ) ), array( $which . '::test_row "second" did not run' ) );
		}
	}

	/**
	 * A test counts as run only in the class that declares it: a test of the same name that ran in
	 * another class does not stand in for it. So DeltaTests::test_one, in a file PHPUnit passes over,
	 * fails the check though AlphaTest::test_one ran, and in two classes PHPUnit reads, the one whose
	 * test did not run is named alone (#18, Settled after the second review, 2 and 3; second review
	 * of #40, finding 3).
	 */
	public function test_a_test_counts_as_run_only_in_the_class_that_declares_it(): void {
		$head   = self::head();
		$folder = $this->folder(
			self::passing() + array(
				'DeltaTests.php' => $head . "final class DeltaTests extends TestCase {\n\tpublic function test_one(): void { \$this->assertTrue( true ); }\n}\n",
			)
		);
		$this->assertFailsWithExactly( $this->check( array( $this->run_phpunit( $folder ), $folder ) ), array( 'DeltaTests::test_one did not run' ) );

		exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/tests' ) );
		$same   = "final class %s extends TestCase {\n\tpublic function test_same(): void { \$this->assertTrue( true ); }\n}\n";
		$folder = $this->folder(
			self::passing() + array(
				'OneTest.php'        => $head . sprintf( $same, 'OneTest' ),
				'Nested/TwoTest.php' => $head . sprintf( $same, 'TwoTest' ),
			)
		);
		$log    = $this->run_phpunit( $folder );
		foreach ( array( 'OneTest', 'TwoTest' ) as $which ) {
			copy( $log, $this->scratch . '/one.xml' );
			$this->remove_from( $this->scratch . '/one.xml', '//testsuite[contains(@name, "' . $which . '")]/testcase[@name="test_same"]' );
			$this->assertFailsWithExactly( $this->check( array( $this->scratch . '/one.xml', $folder ) ), array( $which . '::test_same did not run' ) );
		}
	}

	/**
	 * `composer suite`, run with no arguments, holds the rule over tests/php/Unit: a class there that
	 * declares a test and is not final fails it, and so does a trait there that declares one (#18,
	 * Settled after the second review, 2).
	 */
	public function test_composer_suite_refuses_a_test_handed_down_in_tests_php_unit(): void {
		$head  = self::head();
		$cases = array(
			'a class that is not final' => array( 'OpenTest.php' => $head . "class OpenTest extends TestCase {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n" ),
			'a trait'                   => array(
				'Shared/Common.php' => "<?php\nnamespace MoodRingFixture;\ntrait Common {\n\tpublic function test_open(): void { \$this->assertTrue( true ); }\n}\n",
				'OneTest.php'       => $head . "require_once __DIR__ . '/Shared/Common.php';\nfinal class OneTest extends TestCase {\n\tuse Common;\n\tpublic function test_own(): void { \$this->assertTrue( true ); }\n}\n",
			),
		);
		$names = array(
			'a class that is not final' => 'OpenTest::test_open is a test in a class that is not final',
			'a trait'                   => 'Common::test_open is a test in a trait',
		);
		foreach ( $cases as $about => $files ) {
			exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/root' ) );
			$root = $this->root_copy( self::passing() + $files );
			$this->run_phpunit_in( $root, '.phpunit.suite.xml' );
			$this->assertFailsWithExactly( $this->check_in( $root ), array( $names[ $about ] ) );
		}

		exec( 'rm -rf ' . escapeshellarg( $this->scratch . '/root' ) );
		$root = $this->root_copy( self::passing() );
		$this->run_phpunit_in( $root, '.phpunit.suite.xml' );
		[ $code, $out ] = $this->check_in( $root );
		$this->assertSame( 0, $code, 'With every test in a final class, it passes: ' . $out );
	}

	/**
	 * A scratch copy of the repository's root, as `composer suite` sees it: the check where it
	 * stands with the bootstrap beside it, the tools, composer.json and phpunit.xml.dist, and a folder of tests in
	 * tests/php/Unit.
	 *
	 * @param array<string, string> $files The tests, by their paths in tests/php/Unit.
	 * @return string The root, as the check names it: with no link in its path.
	 */
	private function root_copy( array $files ): string {
		$root = $this->scratch . '/root';
		mkdir( $root . '/tests/php/Unit', 0777, true );
		foreach ( array( 'suite.php', 'bootstrap.php' ) as $file ) {
			copy( self::root() . '/tests/php/' . $file, $root . '/tests/php/' . $file );
		}
		symlink( self::root() . '/vendor', $root . '/vendor' );
		foreach ( array( 'composer.json', 'phpunit.xml.dist' ) as $file ) {
			copy( self::root() . '/' . $file, $root . '/' . $file );
			touch( $root . '/' . $file, time() - 100 );
		}
		foreach ( $files as $path => $contents ) {
			$file = $root . '/tests/php/Unit/' . $path;
			if ( ! is_dir( dirname( $file ) ) ) {
				mkdir( dirname( $file ), 0777, true );
			}
			file_put_contents( $file, $contents );
			touch( $file, time() - 100 );
		}
		return (string) realpath( $root );
	}

	/**
	 * Runs PHPUnit on a root's tests/php/Unit, writing its log where phpunit.xml.dist says.
	 *
	 * @param string $root The root.
	 * @param string $log  Where the log goes, from the root.
	 */
	private function run_phpunit_in( string $root, string $log ): void {
		exec(
			'cd ' . escapeshellarg( $root ) . ' && ' . implode(
				' ',
				array_map( 'escapeshellarg', array( PHP_BINARY, '-d', 'memory_limit=1G', self::root() . '/vendor/bin/phpunit', '--no-configuration', '--log-junit', $log, 'tests/php/Unit' ) )
			) . ' 2>&1',
			$output
		);
		$this->assertFileExists( $root . '/' . $log, implode( "\n", $output ) );
	}

	/**
	 * Runs a root's copy of the check, from that root, with no arguments, as `composer suite` does.
	 *
	 * @param string $root The root.
	 * @return array{0: int, 1: string}
	 */
	private function check_in( string $root ): array {
		clearstatcache();
		exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( PHP_BINARY ) . ' tests/php/suite.php 2>&1', $output, $code );
		return array( $code, implode( "\n", $output ) );
	}

	/**
	 * Given no arguments, the check reads the log at the path phpunit.xml.dist gives every run, in
	 * the root: a log there passes, and the same log anywhere else leaves the check with none
	 * (#18; review of #40, follow-up 3).
	 */
	public function test_the_log_it_reads_by_default_is_the_one_phpunit_xml_dist_writes(): void {
		$xml = simplexml_load_file( self::root() . '/phpunit.xml.dist' );
		$this->assertNotFalse( $xml );
		$path = (string) ( $xml->xpath( '/phpunit/logging/junit' )[0]['outputFile'] ?? '' );
		$this->assertNotSame( '', $path );

		$root = $this->root_copy( self::passing() );
		$this->run_phpunit_in( $root, $path );
		[ $code, $out ] = $this->check_in( $root );
		$this->assertSame( 0, $code, 'The log at ' . $path . ' is read: ' . $out );

		rename( $root . '/' . $path, $root . '/elsewhere.xml' );
		[ $code, $out ] = $this->check_in( $root );
		$this->assertSame( 1, $code, 'With no log at ' . $path . ', the check fails: ' . $out );
	}

	/**
	 * A phpunit.xml beside phpunit.xml.dist fails the check whatever the log says, with words that
	 * say to remove it, because PHPUnit would read it first. With none, the same log passes
	 * (#18, Settled after the first review, 5).
	 */
	public function test_a_phpunit_xml_beside_phpunit_xml_dist_fails(): void {
		$root = $this->root_copy( self::passing() );
		$this->run_phpunit_in( $root, '.phpunit.suite.xml' );
		[ $code, $out ] = $this->check_in( $root );
		$this->assertSame( 0, $code, $out );

		foreach ( array(
			'a copy of phpunit.xml.dist' => (string) file_get_contents( $root . '/phpunit.xml.dist' ),
			'an empty file'              => '',
		) as $about => $contents ) {
			file_put_contents( $root . '/phpunit.xml', $contents );
			touch( $root . '/phpunit.xml', time() - 100 );
			[ $code, $out ] = $this->check_in( $root );
			$this->assertSame( 1, $code, 'A phpunit.xml that is ' . $about . ' fails: ' . $out );
			$this->assertStringContainsString( 'There is a phpunit.xml in ' . $root . '. PHPUnit reads it in place of phpunit.xml.dist, so remove it.', $out );
			$this->assertFailsNaming( array( $code, $out ), array() );
			unlink( $root . '/phpunit.xml' );
		}

		foreach ( array( 'phpunit.xml.bak', 'tests/phpunit.xml' ) as $other ) {
			file_put_contents( $root . '/' . $other, '' );
			touch( $root . '/' . $other, time() - 100 );
			[ $code, $out ] = $this->check_in( $root );
			$this->assertSame( 0, $code, 'Only phpunit.xml in the root is refused, not ' . $other . ': ' . $out );
			unlink( $root . '/' . $other );
		}
	}

	/**
	 * Given only a log, the check reads tests/php/Unit and every folder inside it: a log of
	 * another folder's tests leaves every test class there unrun (`composer suite` passes no
	 * folder).
	 */
	public function test_the_folder_it_reads_by_default_is_tests_php_unit_and_every_folder_in_it(): void {
		$folder         = $this->folder( self::passing() );
		[ $code, $out ] = $this->check( array( $this->run_phpunit( $folder ) ) );
		$this->assertSame( 1, $code, $out );
		$unit = self::root() . '/tests/php/Unit';
		foreach ( $this->folder_files( $unit ) as $file ) {
			if ( str_ends_with( $file, 'Test.php' ) ) {
				$this->assertMatchesRegularExpression( '/\b' . preg_quote( basename( $file, '.php' ), '/' ) . '::test\w* did not run\./', $out, substr( $file, strlen( $unit ) + 1 ) . ' is read.' );
			}
		}
		$this->assertStringNotContainsString( 'Tests are not handed down', $out, 'Every test in tests/php/Unit is in a final class, and none in a trait.' );
	}
}
