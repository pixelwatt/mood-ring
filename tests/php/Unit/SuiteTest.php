<?php
/**
 * Holds the command CI runs to every test in this folder.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- The command runs in its own PHP process.

/**
 * A test holds a rule only if the command that CI runs runs it. CI's unit job runs `composer test`.
 * When a change to that script, or to the suite in phpunit.xml.dist, leaves a test file out, every
 * rule in it goes unheld while CI stays green. This sits in its own file, so that the same
 * exclusion that drops LoaderTest.php does not drop the check too.
 */
final class SuiteTest extends TestCase {

	/**
	 * Every test written in tests/php/Unit runs when `composer test` runs: each file's class, and each
	 * of its test methods. The command is run once, as CI runs it, with a JUnit log, and this test
	 * skips itself inside that run so that it does not run the suite again.
	 */
	public function test_composer_test_runs_every_test_in_the_unit_folder(): void {
		if ( '1' === getenv( 'MOODRING_SUITE_CHECK' ) ) {
			$this->markTestSkipped( 'Running inside the suite check.' );
		}
		$root     = dirname( __DIR__, 3 );
		$log      = sys_get_temp_dir() . '/moodring-suite-' . bin2hex( random_bytes( 6 ) ) . '.xml';
		$composer = getenv( 'COMPOSER_BINARY' );
		$command  = is_string( $composer ) && '' !== $composer
			? escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $composer )
			: 'composer';
		$output   = (string) shell_exec(
			'cd ' . escapeshellarg( $root ) . ' && MOODRING_SUITE_CHECK=1 ' . $command
			. ' test -- --log-junit ' . escapeshellarg( $log ) . ' 2>&1'
		);
		$this->assertFileExists( $log, "composer test wrote no log:\n" . $output );
		$xml = (string) file_get_contents( $log );
		unlink( $log );
		preg_match_all( '/<testcase name="(test_\w+)[^"]*" class="([^"]+)"/', $xml, $ran, PREG_SET_ORDER );
		$names = array();
		foreach ( $ran as $case ) {
			$names[ $case[2] . '::' . $case[1] ] = true;
		}

		$files = (array) glob( __DIR__ . '/*Test.php' );
		$this->assertNotSame( array(), $files );
		foreach ( $files as $file ) {
			$class = 'MoodRing\\Tests\\Unit\\' . basename( (string) $file, '.php' );
			preg_match_all( '/public function (test_\w+)\(/', (string) file_get_contents( (string) $file ), $found );
			$this->assertNotSame( array(), $found[1], basename( (string) $file ) . ' has tests to find.' );
			foreach ( $found[1] as $method ) {
				$this->assertArrayHasKey( $class . '::' . $method, $names, $class . '::' . $method . ' runs when composer test runs.' );
			}
		}
	}
}
