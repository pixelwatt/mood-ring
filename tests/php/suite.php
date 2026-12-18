<?php
/**
 * Reads the log `composer test` wrote, and fails unless every test in tests/php/Unit ran and passed.
 *
 * A test holds a rule only if the command that CI runs runs it. An exclusion in phpunit.xml.dist, a
 * --filter in composer.json's test script, or a test script that runs nothing leaves rules unheld
 * while every check stays green, and no test can see the last one, because no test runs. So this is
 * a step of its own, which runs after `composer test` in `composer check` and in each CI job that
 * runs the suite (issue 18, "Settled", 1).
 *
 * What should have run is read in two ways, and neither asks the configuration or the test script:
 *
 * - from the source: each method whose name starts with test, in every PHP file in the folder, so
 *   that a file PHPUnit would not pick up is missed here and not in silence;
 * - from PHPUnit, which lists the folder's tests with no configuration: each data set by its name.
 *
 * A test is a method whose name starts with test, as PHPUnit reads it. Tests here are named, not
 * marked, so a method marked @test alone is not read (issue 18, "Settled after the first review",
 * 1 and 2).
 *
 * Tests are not handed down. Every class that declares a test is final, and no trait declares one,
 * so a class has only the tests it declares, and the source says which tests each class must run.
 * A class that is not final, or a trait, that declares a test fails the check. Tests that two
 * classes share take a data provider (issue 18, "Settled after the second review", 2).
 *
 * A test that skipped itself, or that PHPUnit marked incomplete, has run, since PHPUnit reached it
 * and logs both as skipped. Whether a test may skip where it runs is held elsewhere:
 * MOODRING_NODE_TESTS makes the tests that need Node fail in CI's Styles job. A test that failed or
 * raised an error fails the check too, so that a test script that swallows the exit code, such as
 * `phpunit || true`, does not pass (issue 39, "Settled", 1). PHPUnit logs a risky test, such as one
 * that asserts nothing, as an error, so a risky test fails the check and is reported as having
 * raised an error (issue 18, "Settled after the first review", 3). A warning is left to PHPUnit,
 * which phpunit.xml.dist tells to fail on one.
 *
 * A phpunit.xml beside phpunit.xml.dist fails the check, because PHPUnit reads it in place of
 * phpunit.xml.dist (issue 18, "Settled after the first review", 5).
 *
 * Run it with: php tests/php/suite.php [<log> [<folder>]]
 * The log is .phpunit.suite.xml unless one is given, and the folder is tests/php/Unit. It exits 0
 * when every test ran and passed, and 1 when one did not.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Suite;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- PHPUnit lists the tests in a process of its own.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP's own DOM names.

/**
 * Every PHP file in a folder and the folders inside it.
 *
 * @param string $folder The folder.
 * @return list<string>
 */
function php_files( string $folder ): array {
	$files = array();
	foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $folder, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
			$files[] = $file->getPathname();
		}
	}
	sort( $files );
	return $files;
}

/**
 * The test methods a file declares: each method of a class or a trait whose name starts with test,
 * whatever its visibility, because PHPUnit passes over one that is not public and says nothing.
 *
 * @param string $file The file.
 * @return list<array{0: string, 1: string, 2: string}> The class, the method, and what declares it:
 *         'final' for a final class, 'class' for any other class, and 'trait' for a trait.
 */
function declared_tests( string $file ): array {
	$tokens    = array_values( array_filter( \PhpToken::tokenize( (string) file_get_contents( $file ) ), static fn ( \PhpToken $token ): bool => ! $token->isIgnorable() ) );
	$found     = array();
	$namespace = '';
	$name      = '';
	$kind      = 'final';
	$depth     = 0;
	$inside    = null;
	foreach ( $tokens as $at => $token ) {
		$next = $tokens[ $at + 1 ] ?? null;
		if ( $token->is( array( '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) ) {
			++$depth;
		} elseif ( $token->is( '}' ) ) {
			--$depth;
			if ( null !== $inside && $depth < $inside ) {
				$inside = null;
			}
		} elseif ( $token->is( T_NAMESPACE ) && null !== $next && $next->is( array( T_STRING, T_NAME_QUALIFIED ) ) ) {
			$namespace = $next->text . '\\';
		} elseif ( null === $inside && $token->is( array( T_CLASS, T_TRAIT ) ) && null !== $next && $next->is( T_STRING ) ) {
			$name   = $namespace . $next->text;
			$kind   = $token->is( T_TRAIT ) ? 'trait' : 'class';
			$inside = $depth + 1;

			// The words before the class say whether it is final.
			$before = $at - 1;
			while ( 'class' === $kind && $before >= 0 && $tokens[ $before ]->is( array( T_FINAL, T_ABSTRACT ) ) ) {
				if ( $tokens[ $before ]->is( T_FINAL ) ) {
					$kind = 'final';
				}
				--$before;
			}
		} elseif ( $inside === $depth && $token->is( T_FUNCTION ) && null !== $next ) {
			$method = $next->is( '&' ) ? ( $tokens[ $at + 2 ]->text ?? '' ) : $next->text;
			if ( 1 === preg_match( '/^test/', $method ) ) {
				$found[] = array( $name, $method, $kind );
			}
		}
	}
	return $found;
}

/**
 * The elements of one name in an XML file, or null when the file is not XML.
 *
 * @param string $file The file.
 * @param string $name The elements' name.
 * @return list<\DOMElement>|null
 */
function elements( string $file, string $name ): ?array {
	$text     = (string) file_get_contents( $file );
	$document = new \DOMDocument();
	if ( '' === $text || ! @$document->loadXML( $text, LIBXML_PARSEHUGE ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that is not XML is reported by the caller.
		return null;
	}
	return array_values( iterator_to_array( $document->getElementsByTagName( $name ) ) );
}

/**
 * Every test PHPUnit finds in a folder with no configuration, each data set on its own.
 *
 * @param string $root   The repository's root.
 * @param string $folder The folder.
 * @return list<string> Each as class::method, followed by the data set's name where it has one.
 * @throws \RuntimeException When PHPUnit cannot list them.
 */
function listed_tests( string $root, string $folder ): array {
	$list = (string) tempnam( sys_get_temp_dir(), 'moodring-suite-' );
	try {
		// The same limit as phpunit.xml.dist sets, which this run does not read.
		$command = array( PHP_BINARY, '-d', 'memory_limit=1G', $root . '/vendor/bin/phpunit', '--no-configuration', '--bootstrap', $root . '/tests/php/bootstrap.php', '--list-tests-xml', $list, $folder );
		exec( implode( ' ', array_map( 'escapeshellarg', $command ) ) . ' 2>&1', $output, $code );
		$methods = 0 === $code ? elements( $list, 'testCaseMethod' ) : null;
	} finally {
		unlink( $list );
	}
	if ( null === $methods ) {
		throw new \RuntimeException( "PHPUnit could not list the tests:\n" . implode( "\n", $output ) );
	}
	$tests = array();
	foreach ( $methods as $method ) {
		$class   = $method->parentNode instanceof \DOMElement ? $method->parentNode->getAttribute( 'name' ) : '';
		$tests[] = rtrim( $class . '::' . $method->getAttribute( 'name' ) . ' ' . $method->getAttribute( 'dataSet' ) );
	}
	return $tests;
}

/**
 * What keeps the log from showing that every test in the folder ran and passed.
 *
 * @param string $root   The repository's root.
 * @param string $log    The log.
 * @param string $folder The folder.
 * @return array{0: list<string>, 1: int} Each thing that is wrong, and how many tests the log holds.
 */
function problems( string $root, string $log, string $folder ): array {
	if ( ! is_file( $log ) ) {
		return array( array( "There is no log at $log, so the test script ran no tests. Run composer test first." ), 0 );
	}
	$files = php_files( $folder );

	// A log left by an earlier run says nothing about the test script as it is now.
	foreach ( array_merge( array( $root . '/composer.json', $root . '/phpunit.xml.dist' ), $files ) as $file ) {
		if ( filemtime( $log ) < filemtime( $file ) ) {
			return array( array( "The log is older than $file, so it is from an earlier run. Run composer test first." ), 0 );
		}
	}

	$cases = elements( $log, 'testcase' );
	if ( null === $cases ) {
		return array( array( "$log is not a log PHPUnit wrote." ), 0 );
	}
	if ( array() === $cases ) {
		return array( array( 'The test script ran no tests.' ), 0 );
	}
	$ran     = array();
	$methods = array();
	$wrong   = array();
	$faults  = 0;
	foreach ( $cases as $case ) {
		$name  = $case->getAttribute( 'name' );
		$class = $case->getAttribute( 'class' );

		// A method's name holds no space, so the first of these words ends it, and the data set's
		// name, which may hold any words, follows (issue 18, "Settled after the first review", 4).
		[ $method, $data ] = array_pad( explode( ' with data set ', $name, 2 ), 2, '' );
		$shown             = rtrim( "$class::$method $data" );

		// PHPUnit's list leaves these words out of the data set's name, wherever they stand in it,
		// so the name is matched as the list writes it.
		$ran[ rtrim( "$class::$method " . str_replace( ' with data set ', '', $data ) ) ] = true;
		$methods[ $class . '::' . $method ] = true;

		foreach ( $case->childNodes as $child ) {
			if ( $child instanceof \DOMElement && in_array( $child->tagName, array( 'failure', 'error' ), true ) ) {
				++$faults;
				$wrong[] = $shown . ( 'failure' === $child->tagName ? ' failed.' : ' raised an error.' );
			}
		}
	}

	// A failure or an error PHPUnit counted without a test to hang it on, as when a class cannot
	// be set up, is in the totals of the outermost suite only.
	$suites = elements( $log, 'testsuite' ) ?? array();
	$total  = array() === $suites ? 0 : (int) $suites[0]->getAttribute( 'failures' ) + (int) $suites[0]->getAttribute( 'errors' );
	if ( $total > $faults ) {
		$wrong[] = 'The log counts ' . ( $total - $faults ) . ' more failures or errors than its tests show.';
	}

	foreach ( $files as $file ) {
		$declared = declared_tests( $file );
		if ( array() === $declared && str_ends_with( $file, 'Test.php' ) ) {
			$wrong[] = "$file has no tests.";
		}
		foreach ( $declared as [ $class, $method, $kind ] ) {
			if ( 'trait' === $kind ) {
				$wrong[] = "$class::$method is a test in a trait. Tests are not handed down, so share it with a data provider.";
			} elseif ( 'class' === $kind ) {
				$wrong[] = "$class::$method is a test in a class that is not final. Tests are not handed down, so make the class final.";
			} elseif ( ! isset( $methods[ $class . '::' . $method ] ) ) {
				$wrong[] = "$class::$method did not run.";
			}
		}
	}

	$listed = listed_tests( $root, $folder );
	if ( array() === $listed ) {
		$wrong[] = "PHPUnit finds no tests in $folder.";
	}
	foreach ( $listed as $test ) {
		$method = explode( ' ', $test, 2 )[0];
		if ( ! isset( $ran[ $test ] ) && ! in_array( "$method did not run.", $wrong, true ) ) {
			$wrong[] = isset( $methods[ $method ] ) ? "$test did not run. Other data sets of the test did." : "$method did not run.";
		}
	}
	return array( $wrong, count( $cases ) );
}

/**
 * Runs the check, and says what it found.
 *
 * @param array $arguments The script's name, then the log and the folder where they are given.
 * @phpstan-param array<int, string> $arguments
 * @return int The exit code.
 */
function main( array $arguments ): int {
	$root   = dirname( __DIR__, 2 );
	$log    = $arguments[1] ?? $root . '/.phpunit.suite.xml';
	$folder = $arguments[2] ?? $root . '/tests/php/Unit';
	try {
		[ $wrong, $count ] = problems( $root, $log, $folder );
	} catch ( \RuntimeException $failure ) {
		$wrong = array( $failure->getMessage() );
		$count = 0;
	}
	if ( file_exists( $root . '/phpunit.xml' ) ) {
		$wrong[] = "There is a phpunit.xml in $root. PHPUnit reads it in place of phpunit.xml.dist, so remove it.";
	}
	if ( array() !== $wrong ) {
		fwrite( STDERR, "Not every test in $folder is known to have run and passed:\n- " . implode( "\n- ", $wrong ) . "\n" );
		return 1;
	}
	echo "Every test in $folder ran, and none failed. The log holds $count.\n";
	return 0;
}

exit( main( $argv ?? array() ) );
