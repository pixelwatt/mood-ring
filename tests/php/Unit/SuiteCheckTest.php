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
	 * data sets, a skipped test, a folder inside the folder, and tests a class takes from an
	 * abstract class and from a trait.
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
	public function test_inherited(): void { $this->assertTrue( true ); }
}
',
			'Shared/Borrowed.php' => "<?php\nnamespace MoodRingFixture;\n" . 'trait Borrowed {
	public function test_from_trait(): void { $this->assertTrue( true ); }
}
',
			'GammaTest.php'       => $head . 'require_once __DIR__ . "/Shared/Base.php";
require_once __DIR__ . "/Shared/Borrowed.php";
final class GammaTest extends Base {
	use Borrowed;
	public function test_gamma(): void { $this->assertTrue( true ); }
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
	 * @param string $folder The folder of tests.
	 */
	private function run_phpunit( string $folder ): string {
		$log = $this->scratch . '/log.xml';
		exec(
			implode(
				' ',
				array_map(
					'escapeshellarg',
					array( PHP_BINARY, '-d', 'memory_limit=1G', self::root() . '/vendor/bin/phpunit', '--no-configuration', '--log-junit', $log, $folder )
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
		preg_match_all( '/(?:[\w\\\\]*\\\\)?(\w+)::(\w+)( "[^"]*"| #\d+)? (did not run|failed|raised an error)\./', $output, $found, PREG_SET_ORDER );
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
	 * A log in which every test in the folder ran and passed passes: a skipped test counts as
	 * run, and a test a class takes from an abstract class or a trait counts as run when the class
	 * ran it (PR #40, Choices).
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
		$this->assertFailsNaming( $this->check( array( $log, $folder ) ), array( 'AlphaTest::test_two did not run' ) );
	}

	/**
	 * A test file that did not run fails the check, and each of its tests is named. The file is
	 * in a folder inside the folder (#18, Settled 1).
	 */
	public function test_a_test_file_in_a_folder_inside_the_folder_that_did_not_run_fails(): void {
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testsuite[contains(@name, "BetaTest")]' );
		$this->assertFailsNaming( $this->check( array( $log, $folder ) ), array( 'BetaTest::test_nested did not run' ) );
	}

	/**
	 * A test from a trait or an abstract class that no class ran fails the check.
	 */
	public function test_a_test_from_a_trait_or_an_abstract_class_that_no_class_ran_fails(): void {
		$folder = $this->folder( self::passing() );
		$log    = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testcase[@name="test_from_trait"]' );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 1, $code, $out );
		$this->assertStringContainsString( '::test_from_trait did not run.', $out );

		$log = $this->run_phpunit( $folder );
		$this->remove_from( $log, '//testcase[@name="test_inherited"]' );
		[ $code, $out ] = $this->check( array( $log, $folder ) );
		$this->assertSame( 1, $code, $out );
		$this->assertStringContainsString( '::test_inherited did not run.', $out );
	}

	/**
	 * A test in a trait or an abstract class that no class takes, so that nothing ran a test of
	 * its name, fails the check and is named (PR #40, Choices).
	 */
	public function test_a_test_in_a_trait_or_an_abstract_class_no_class_takes_fails(): void {
		$folder = $this->folder(
			self::passing() + array(
				'Shared/Orphan.php' => "<?php\nnamespace MoodRingFixture;\ntrait Orphan {\n\tpublic function test_orphan(): void {}\n}\n",
				'Shared/Lonely.php' => "<?php\nnamespace MoodRingFixture;\nuse PHPUnit\\Framework\\TestCase;\nabstract class Lonely extends TestCase {\n\tpublic function test_lonely(): void {}\n}\n",
			)
		);
		$this->assertFailsNaming( $this->check( array( $this->run_phpunit( $folder ), $folder ) ), array( 'Orphan::test_orphan did not run', 'Lonely::test_lonely did not run' ) );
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
		$this->assertStringContainsString( 'AlphaTest::test_words "long" did not run. Other data sets of the test did.', $result[1] );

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
	 * A test that is not public, which PHPUnit does not run, fails the check.
	 */
	public function test_a_test_that_is_not_public_fails(): void {
		$files                  = self::passing();
		$files['AlphaTest.php'] = str_replace( 'public function test_two', 'protected function test_two', $files['AlphaTest.php'] );
		$folder                 = $this->folder( $files );
		[ $code, $out ]         = $this->check( array( $this->run_phpunit( $folder ), $folder ) );
		$this->assertSame( 1, $code, $out );
		$this->assertStringContainsString( 'AlphaTest::test_two did not run.', $out );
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
	}
}
