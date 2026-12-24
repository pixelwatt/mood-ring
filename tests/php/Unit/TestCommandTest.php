<?php
/**
 * Tests that hold the test command, phpunit.xml.dist and CI's workflow to issues #18 and #39, and
 * to item 13 on #9, as Rob settled them.
 *
 * The workflow is read by a reader of its own, which knows only the block style the file is
 * written in: a job is a key indented two spaces under `jobs:`, a step is an item indented six,
 * and a `run` is one line or a `|` block. It does not read flow style beyond `[a, b]` lists,
 * anchors, or a second document. So that nothing it cannot read passes unseen, it fails when a
 * line under `jobs:` falls outside every job it read, and when a step holds a key it does not
 * know.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- CI's step runs in a shell of its own.

/**
 * One run, a check that reads its log, and a CI that waits for every job (#18, #39).
 */
final class TestCommandTest extends TestCase {

	/**
	 * The keys a step may hold.
	 */
	private const STEP_KEYS = array( 'name', 'uses', 'with', 'run', 'env', 'if', 'id', 'shell', 'continue-on-error', 'timeout-minutes', 'working-directory' );

	/**
	 * The repository's root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * What a pattern captures in a text, failing the test when it does not match.
	 *
	 * @param string $pattern The pattern.
	 * @param string $subject The text.
	 * @param string $message What a failure says.
	 * @return array<int, string>
	 */
	private static function capture( string $pattern, string $subject, string $message = '' ): array {
		if ( 1 !== preg_match( $pattern, $subject, $found ) ) {
			self::fail( $message . ' Nothing matches ' . $pattern );
		}
		return $found;
	}

	/**
	 * Composer's scripts.
	 *
	 * @return array<string, mixed>
	 */
	private static function scripts(): array {
		$composer = json_decode( (string) file_get_contents( self::root() . '/composer.json' ), true, 512, JSON_THROW_ON_ERROR );
		return is_array( $composer ) && is_array( $composer['scripts'] ?? null ) ? $composer['scripts'] : array();
	}

	/**
	 * PHPUnit's configuration.
	 */
	private static function phpunit(): \SimpleXMLElement {
		$xml = simplexml_load_file( self::root() . '/phpunit.xml.dist' );
		self::assertInstanceOf( \SimpleXMLElement::class, $xml );
		return $xml;
	}

	/**
	 * CI's jobs, each by its key, with the lines of its body. Every line under `jobs:` must fall in
	 * one of them.
	 *
	 * @return array<string, string>
	 */
	private static function jobs(): array {
		$yaml  = (string) file_get_contents( self::root() . '/.github/workflows/ci.yml' );
		$under = self::capture( '/^jobs:\n(.*)\z/ms', $yaml, 'The workflow has jobs.' );
		preg_match_all( '/^  ([a-z][\w-]*):\n((?:(?:    .*)?\n)*)/m', $under[1], $found, PREG_SET_ORDER );
		self::assertNotSame( array(), $found );
		self::assertSame( $under[1], implode( '', array_column( $found, 0 ) ), 'Every line under jobs: belongs to a job this reader read.' );
		return array_column( $found, 2, 1 );
	}

	/**
	 * A job's steps, in order, each as its keys and values. A `run` block's lines are joined.
	 *
	 * @param string $job The job's body.
	 * @return list<array<string, string>>
	 */
	private static function steps( string $job ): array {
		$block = self::capture( '/^    steps:\n((?:(?:      .*)?\n)*)/m', $job, 'The job has steps.' );
		$steps = array();
		$texts = preg_split( '/^      - /m', $block[1], -1, PREG_SPLIT_NO_EMPTY );
		foreach ( false === $texts ? array() : $texts as $text ) {
			$text = '        ' . $text;
			$step = array();
			preg_match_all( '/^        ([\w-]+):(?: (.*))?\n((?:(?:          .*)?\n)*)/m', $text, $keys, PREG_SET_ORDER );
			foreach ( $keys as $key ) {
				self::assertContains( $key[1], self::STEP_KEYS, 'A step holds a key this reader knows: ' . $key[1] );
				$value = trim( $key[2] ?? '' );
				if ( '|' === $value ) {
					$value = (string) preg_replace( '/^ {10}/m', '', $key[3] );
				} elseif ( '' === $value ) {
					$value = $key[3];
				}
				$step[ $key[1] ] = $value;
			}
			// Comments and blank lines are all that may lie between a step's keys.
			$left = preg_replace( '/^        [\w-]+:(?: .*)?\n((?:(?:          .*)?\n)*)/m', '', $text );
			self::assertSame( '', trim( (string) preg_replace( '/^\s*#.*$/m', '', (string) $left ) ), 'Every line of a step belongs to a key: ' . $text );
			$steps[] = $step;
		}
		return $steps;
	}

	/**
	 * A top-level key of a job, as written on its line.
	 *
	 * @param string $job The job's body.
	 * @param string $key The key.
	 */
	private static function job_key( string $job, string $key ): ?string {
		return preg_match( '/^    ' . preg_quote( $key, '/' ) . ':(?: (.*))?$/m', $job, $found ) ? trim( $found[1] ?? '' ) : null;
	}

	/**
	 * The `test` script runs PHPUnit with the repository's configuration and nothing else, so that
	 * the memory limit, the failures on warnings and risky tests, and the log all reach it, and no
	 * filter, other configuration or other log does (#18, Settled 1 and 3).
	 */
	public function test_composer_test_is_phpunit_with_nothing_added(): void {
		$this->assertSame( 'phpunit', self::scripts()['test'] ?? null );
	}

	/**
	 * Composer stops no script of this repository's for taking long, so `composer test` runs PHPUnit to
	 * its end and `composer check` goes on to the suite check. Composer's own limit is 300 seconds;
	 * `process-timeout` 0 is none. COMPOSER_PROCESS_TIMEOUT outweighs it, so no workflow file names it
	 * (Rob's item 13 on #9).
	 *
	 * CI cannot show that the setting works: shivammathur/setup-php sets COMPOSER_PROCESS_TIMEOUT to
	 * 0, no limit, for every step after it, so a run there passes 300 seconds with the setting or
	 * without it. What holds item 13 is this test's reading of composer.json (#53, item 5).
	 */
	public function test_composer_does_not_stop_the_tests_for_taking_long(): void {
		$composer = json_decode( (string) file_get_contents( self::root() . '/composer.json' ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertIsArray( $composer );
		$this->assertSame( 0, $composer['config']['process-timeout'] ?? null );
		foreach ( (array) glob( self::root() . '/.github/workflows/*' ) as $file ) {
			$this->assertStringNotContainsString( 'COMPOSER_PROCESS_TIMEOUT', (string) file_get_contents( (string) $file ), basename( (string) $file ) );
		}
	}

	/**
	 * `composer suite` runs the check with no arguments, so that it reads the log the configuration
	 * writes and the whole of tests/php/Unit (#18, Settled 1).
	 */
	public function test_composer_suite_runs_the_check_on_the_default_log_and_folder(): void {
		$this->assertSame( '@php tests/php/suite.php', self::scripts()['suite'] ?? null );
	}

	/**
	 * `composer check` runs the check, once, after the tests and last of all, so that it reads the
	 * log that run wrote (#18, Settled 1).
	 */
	public function test_composer_check_runs_the_suite_check_last_after_the_tests(): void {
		$check = self::scripts()['check'] ?? null;
		$this->assertIsArray( $check );
		$this->assertSame( '@suite', end( $check ), 'The check runs last.' );
		$this->assertSame( array( '@suite' ), array_values( array_filter( $check, static fn ( $one ): bool => str_contains( (string) $one, 'suite' ) ) ), 'It runs once.' );
		$this->assertSame( array( '@test' ), array_values( array_filter( $check, static fn ( $one ): bool => str_contains( (string) $one, 'test' ) || str_contains( (string) $one, 'phpunit' ) ) ), 'The tests run once, through the test script.' );
	}

	/**
	 * PHPUnit's configuration sets the memory limit to 1G, once, where every run reads it, and the
	 * run this test is in has that limit (#18, Settled 3).
	 */
	public function test_every_run_of_the_tests_has_a_memory_limit_of_1g(): void {
		$limits = self::phpunit()->xpath( '//ini[@name="memory_limit"]' );
		$this->assertIsArray( $limits );
		$this->assertCount( 1, $limits, 'One memory limit is set.' );
		$this->assertSame( '1G', (string) $limits[0]['value'] );
		$this->assertCount( 1, (array) self::phpunit()->xpath( '/phpunit/php/ini[@name="memory_limit"]' ), 'It is set under <php>, which PHPUnit applies.' );
		$this->assertSame( '1G', ini_get( 'memory_limit' ), 'This run has the limit.' );
	}

	/**
	 * PHPUnit's configuration fails a run on a warning and on a risky test, which the check
	 * leaves to PHPUnit (#39, Settled 2).
	 */
	public function test_phpunit_fails_on_warnings_and_risky_tests(): void {
		$root = self::phpunit();
		$this->assertSame( 'true', (string) $root['failOnWarning'], 'failOnWarning' );
		$this->assertSame( 'true', (string) $root['failOnRisky'], 'failOnRisky' );
	}

	/**
	 * Every run writes one log, at the path the check reads, and git ignores it.
	 */
	public function test_every_run_writes_its_log_where_git_ignores_it(): void {
		$logging = self::phpunit()->xpath( '/phpunit/logging/*' );
		$this->assertIsArray( $logging );
		$this->assertCount( 1, $logging, 'The run writes one log.' );
		$this->assertSame( 'junit', $logging[0]->getName() );
		$this->assertSame( '.phpunit.suite.xml', (string) $logging[0]['outputFile'] );
		exec( 'cd ' . escapeshellarg( self::root() ) . ' && git check-ignore -q .phpunit.suite.xml 2>&1', $out, $code );
		$this->assertSame( 0, $code, 'git ignores the log. ' . implode( "\n", $out ) );
	}

	/**
	 * Each CI job that runs the tests runs `composer suite` in a step after the last of them, and
	 * neither that step nor its job runs on a condition or may fail without failing CI. A step
	 * runs the tests when its command reaches PHPUnit by any name (#18, Settled 1).
	 */
	public function test_every_ci_job_that_runs_the_tests_runs_the_suite_check_after_them(): void {
		$testing = array();
		foreach ( self::jobs() as $key => $job ) {
			$steps = self::steps( $job );
			$last  = null;
			foreach ( $steps as $index => $step ) {
				if ( isset( $step['run'] ) && preg_match( '/phpunit|\bcomposer\b.*\b(?:test|check)\b/', $step['run'] ) ) {
					$last = $index;
				}
			}
			if ( null === $last ) {
				continue;
			}
			$testing[] = $key;
			$after     = array_filter( array_slice( $steps, $last + 1 ), static fn ( array $step ): bool => 'composer suite' === ( $step['run'] ?? null ) );
			$this->assertNotSame( array(), $after, "The $key job runs composer suite after its tests." );
			foreach ( $after as $step ) {
				$this->assertSame( array( 'run' ), array_keys( $step ), "The $key job's composer suite step holds nothing that could skip it, swallow it or point it elsewhere." );
			}
			$this->assertNull( self::job_key( $job, 'if' ), "The $key job runs on no condition." );
			$this->assertNull( self::job_key( $job, 'continue-on-error' ), "The $key job may not fail without failing CI." );
		}
		$this->assertContains( 'unit', $testing, 'The unit job runs the tests.' );
		$this->assertContains( 'styles', $testing, 'The Styles job runs the tests.' );
	}

	/**
	 * The `CI passed` job needs every other job in the workflow, and nothing else (#18, Settled 2).
	 */
	public function test_ci_passed_needs_every_other_job(): void {
		$jobs = self::jobs();
		$this->assertArrayHasKey( 'passed', $jobs );
		$this->assertSame( 'CI passed', self::job_key( $jobs['passed'], 'name' ) );
		$list  = self::capture( '/^\[([^\]]*)\]$/', (string) self::job_key( $jobs['passed'], 'needs' ), 'needs is a list.' );
		$needs = array_map( 'trim', explode( ',', $list[1] ) );
		sort( $needs );
		$others = array_values( array_diff( array_keys( $jobs ), array( 'passed' ) ) );
		sort( $others );
		$this->assertSame( $others, $needs );
	}

	/**
	 * The `CI passed` job always runs, so that a job that failed, was cancelled or was skipped
	 * cannot skip it, and GitHub then count it as passed. It holds only what it needs, and none of
	 * its steps runs on a condition (#18, Settled 2).
	 */
	public function test_ci_passed_always_runs(): void {
		$job = self::jobs()['passed'];
		$this->assertSame( 'always()', self::job_key( $job, 'if' ) );
		preg_match_all( '/^    ([\w-]+):/m', $job, $keys );
		$this->assertSame( array( 'name', 'if', 'needs', 'runs-on', 'steps' ), $keys[1], 'The job holds no other key, such as continue-on-error or a matrix.' );
		foreach ( self::steps( $job ) as $step ) {
			$this->assertSame( array(), array_diff( array_keys( $step ), array( 'name', 'env', 'run' ) ), 'A step of CI passed holds no condition, no continue-on-error and no other shell.' );
		}
		$this->assertStringNotContainsString( 'continue-on-error', (string) file_get_contents( self::root() . '/.github/workflows/ci.yml' ) );
	}

	/**
	 * The `CI passed` job fails unless every job it needs succeeded. Its step is run here as
	 * GitHub runs it, in bash with -e, with the results GitHub would give it: every job's, joined
	 * by a space. Each result but success fails it, in any job's place (#18, Settled 2).
	 */
	public function test_ci_passed_fails_unless_every_job_it_needs_succeeded(): void {
		$job   = self::jobs()['passed'];
		$steps = self::steps( $job );
		$this->assertCount( 1, $steps );
		$step = $steps[0];
		$this->assertArrayHasKey( 'run', $step );
		$this->assertArrayHasKey( 'env', $step );
		$this->assertSame( 1, preg_match_all( '/^\s*(\w+):\s*(.*)$/m', $step['env'], $env, PREG_SET_ORDER ), 'The step sets one variable.' );
		$this->assertSame( "\${{ join(needs.*.result, ' ') }}", $env[0][2], 'It is every needed job\'s result.' );
		$name = $env[0][1];

		$list   = self::capture( '/^\[([^\]]*)\]$/', (string) self::job_key( $job, 'needs' ), 'needs is a list.' );
		$count  = count( explode( ',', $list[1] ) );
		$script = sys_get_temp_dir() . '/moodring-passed-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) ) . '.sh';
		file_put_contents( $script, $step['run'] );
		$run = static function ( array $results ) use ( $script, $name ): int {
			exec( 'env ' . escapeshellarg( $name . '=' . implode( ' ', $results ) ) . ' bash --noprofile --norc -eo pipefail ' . escapeshellarg( $script ) . ' >/dev/null 2>&1', $ignored, $status );
			return $status;
		};

		try {
			$this->assertSame( 0, $run( array_fill( 0, $count, 'success' ) ), 'Every job succeeded.' );
			foreach ( array( 'failure', 'cancelled', 'skipped', 'neutral', 'Success' ) as $result ) {
				for ( $at = 0; $at < $count; $at++ ) {
					$results        = array_fill( 0, $count, 'success' );
					$results[ $at ] = $result;
					$this->assertNotSame( 0, $run( $results ), 'A job ' . $result . ' in place ' . ( $at + 1 ) . ' of ' . $count . ' fails CI passed.' );
				}
			}
			$this->assertNotSame( 0, $run( array_fill( 0, $count, 'failure' ) ), 'Every job failed.' );
		} finally {
			unlink( $script );
		}
	}

	/**
	 * CI's entry job runs the old-PHP check both ways, without the sandbox and with it, on PHP 7.4
	 * and 8.0, and nothing in the job lets either run be skipped or swallowed (#18, Settled 4).
	 */
	public function test_ci_runs_the_old_php_check_with_and_without_the_sandbox(): void {
		$found = array();
		foreach ( self::jobs() as $key => $job ) {
			$runs = array_column( self::steps( $job ), 'run' );
			if ( ! in_array( 'php tests/php/Loader/old-php.php', $runs, true ) && ! in_array( 'php tests/php/Loader/old-php.php sandbox', $runs, true ) ) {
				continue;
			}
			$found[] = $key;
			$this->assertContains( 'php tests/php/Loader/old-php.php', $runs, "The $key job runs the check without the sandbox." );
			$this->assertContains( 'php tests/php/Loader/old-php.php sandbox', $runs, "The $key job runs the check with the sandbox." );
			foreach ( self::steps( $job ) as $step ) {
				if ( str_contains( $step['run'] ?? '', 'old-php.php' ) ) {
					$this->assertSame( array( 'run' ), array_keys( $step ), 'A run of the old-PHP check runs on no condition.' );
				}
			}
			foreach ( array( 'if', 'continue-on-error' ) as $loose ) {
				$this->assertNull( self::job_key( $job, $loose ), "The $key job sets $loose." );
			}
			$this->assertDoesNotMatchRegularExpression( '/^\s+(?:exclude|include):/m', $job, "The $key job's matrix leaves nothing out." );
			$matrix   = self::capture( '/^\s+php: \[([^\]]*)\]$/m', $job, "The $key job has a matrix of PHP versions." );
			$versions = array_map( static fn ( string $v ): string => trim( $v, " '\"" ), explode( ',', $matrix[1] ) );
			$this->assertContains( '7.4', $versions );
			$this->assertContains( '8.0', $versions );
			$setup = self::capture( '/^\s*php-version: (.*)$/m', (string) ( array_column( self::steps( $job ), 'with' )[0] ?? '' ), "The $key job sets up PHP." );
			$this->assertSame( '${{ matrix.php }}', trim( $setup[1] ), "The $key job sets up the PHP of its matrix." );
		}
		$this->assertSame( array( 'entry' ), $found, 'The entry job runs the old-PHP check.' );
	}

	/**
	 * The sites the browser tests run on, as the one file that pins them has them.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function sites(): array {
		$sites = json_decode( (string) file_get_contents( self::root() . '/tests/browser/sites.json' ), true, 512, JSON_THROW_ON_ERROR );
		self::assertIsArray( $sites );
		return $sites;
	}

	/**
	 * The oldest site is a release of WordPress 6.6 on PHP 8.1, the floors, and the newest is later
	 * in both. Each is pinned by number, and has a port of its own beside wp-env's default (issue 8,
	 * "Settled before the build", 6 and 7).
	 */
	public function test_the_browser_tests_have_an_oldest_and_a_newest_site(): void {
		$sites = self::sites();
		$this->assertSame( array( 'oldest', 'newest' ), array_keys( $sites ) );
		foreach ( $sites as $name => $site ) {
			$this->assertMatchesRegularExpression( '/^\d+\.\d+(?:\.\d+)?$/D', $site['wordpress'], $name );
			$this->assertMatchesRegularExpression( '/^\d+\.\d+$/D', $site['php'], $name );
			$this->assertNotContains( $site['port'], array( 8888, 8889 ), 'wp-env\'s own ports are Capstan\'s.' );
		}
		$this->assertMatchesRegularExpression( '/^6\.6(?:\.\d+)?$/D', $sites['oldest']['wordpress'] );
		$this->assertSame( '8.1', $sites['oldest']['php'] );
		$this->assertTrue( version_compare( $sites['newest']['wordpress'], $sites['oldest']['wordpress'], '>' ) );
		$this->assertTrue( version_compare( $sites['newest']['php'], $sites['oldest']['php'], '>' ) );
		$this->assertNotSame( $sites['oldest']['port'], $sites['newest']['port'] );
	}

	/**
	 * No workflow, no command and nothing else that runs states a site's WordPress: they read
	 * sites.json (issue 8, "Settled before the build", 7).
	 */
	public function test_the_sites_are_pinned_in_one_file(): void {
		$files = array_merge(
			(array) glob( self::root() . '/.github/workflows/*' ),
			(array) glob( self::root() . '/tests/browser/*.mjs' ),
			(array) glob( self::root() . '/tests/mood-ring-reference/*.*' ),
			array( self::root() . '/package.json', self::root() . '/playwright.config.mjs' )
		);
		foreach ( self::sites() as $site ) {
			foreach ( $files as $file ) {
				$this->assertDoesNotMatchRegularExpression( '/(?<![\d.])' . preg_quote( $site['wordpress'], '/' ) . '(?![\d.])/', (string) file_get_contents( (string) $file ), basename( (string) $file ) );
			}
		}
	}

	/**
	 * The jobs that run on both sites, each with what it runs.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function browser_jobs(): array {
		return array(
			'the browser tests'       => array( 'browser', array( 'npm run env:start -- ${{ matrix.site }}', 'npm run test:browser -- ${{ matrix.site }}' ) ),
			'the tests of the loader' => array( 'loader', array( 'npm run env:start -- ${{ matrix.site }}', 'npm run test:loader -- ${{ matrix.site }}' ) ),
			'the tests of the runner' => array( 'runner', array( 'npm run test:runner -- ${{ matrix.site }}' ) ),
		);
	}

	/**
	 * CI runs the browser tests, the tests of the loader and the tests of the runner on every site of sites.json, and
	 * nothing lets a run be skipped, left out or swallowed (issue 8, its fourth rule).
	 *
	 * @dataProvider browser_jobs
	 *
	 * @param string $key  The job.
	 * @param array  $runs What it runs after `npm ci`.
	 * @phpstan-param list<string> $runs
	 */
	public function test_ci_runs_the_browser_tests_on_every_site( string $key, array $runs ): void {
		$jobs = self::jobs();
		$this->assertArrayHasKey( $key, $jobs );
		$job    = $jobs[ $key ];
		$matrix = self::capture( '/^      matrix:\n((?:(?:        .*)?\n)*)/m', $job );
		$lines  = preg_grep( '/^\s*(?:#.*)?$/', explode( "\n", $matrix[1] ), PREG_GREP_INVERT );
		$this->assertSame( array( '        site: [' . implode( ', ', array_keys( self::sites() ) ) . ']' ), array_values( (array) $lines ), 'The matrix is every site, and leaves none out.' );
		foreach ( array( 'if', 'continue-on-error', 'env', 'needs' ) as $loose ) {
			$this->assertNull( self::job_key( $job, $loose ), "The $key job sets $loose." );
		}
		$steps = array_values( array_filter( self::steps( $job ), static fn ( array $step ): bool => isset( $step['run'] ) ) );
		$this->assertSame( array_merge( array( 'npm ci' ), $runs ), array_column( $steps, 'run' ) );
		foreach ( $steps as $step ) {
			$this->assertSame( array( 'run' ), array_keys( $step ), 'A step runs on no condition.' );
		}
	}

	/**
	 * When a screenshot differs, CI keeps the image it drew, the reference and the difference, which
	 * are in the output folder, and the report (issue 8, "Settled before the build", 9). That a run
	 * leaves them there is held by tests/browser/runner.mjs.
	 */
	public function test_ci_keeps_the_images_of_a_failed_run(): void {
		$steps = self::steps( self::jobs()['browser'] );
		$last  = end( $steps );
		$this->assertIsArray( $last );
		$this->assertStringStartsWith( 'actions/upload-artifact@', $last['uses'] ?? '' );
		$this->assertSame( 'failure()', $last['if'] ?? null );
		$with = $last['with'] ?? '';
		$this->assertMatchesRegularExpression( '/^\s+name: browser-tests-\$\{\{ matrix\.site \}\}$/m', $with );
		foreach ( array( 'output', 'report' ) as $folder ) {
			$this->assertMatchesRegularExpression( '#^\s+tests/browser/results/\$\{\{ matrix\.site \}\}/' . $folder . '$#m', $with );
		}
	}

	/**
	 * The commands CI runs are the three files and nothing more, so that nothing swallows their exit
	 * code. What test:browser does is held by the runner's tests, and this holds the other two.
	 */
	public function test_the_browser_commands_are_their_files_with_nothing_added(): void {
		$package = json_decode( (string) file_get_contents( self::root() . '/package.json' ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertIsArray( $package );
		$this->assertSame( 'node tests/browser/run.mjs', $package['scripts']['test:browser'] ?? null );
		$this->assertSame( 'node tests/browser/loader.mjs', $package['scripts']['test:loader'] ?? null );
		$this->assertSame( 'node tests/browser/runner.mjs', $package['scripts']['test:runner'] ?? null );
	}
}
