<?php
/**
 * Tests that hold `.github/workflows/release.yml` and CI's "Release scripts" job to brief MR-09
 * (issue 9) and Rob's answers 4 and 9 on the issue.
 *
 * A workflow's run steps are run here, in a scratch checkout, as a runner runs them: each with
 * bash -eo pipefail, GitHub's variables and the workflow's own environment, in order, stopping at
 * the first that fails. What this stand-in leaves out:
 *
 * - A `uses:` step is not run. actions/checkout is stood in for by the scratch checkout, at the tag
 *   or at a branch; setup-node and setup-php by the machine's own Node and PHP. Any other action
 *   fails the test, so that a new one is looked at.
 * - `gh` is a stand-in that records each call, and copies each file it is handed, and creates
 *   nothing. So the draft release itself is never made here, and whether GitHub takes the call is
 *   not tested: that needs a pushed tag.
 * - `npm ci` is a stand-in that does nothing, because the scratch checkout links this working
 *   tree's node_modules. Every other npm command is the real one.
 * - An expression `${{ … }}` is replaced only for the names in self::expressions(), and an `if:` on
 *   a step, `continue-on-error`, a shell other than bash, or any other expression fails the test.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Release;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- The scripts, git and the workflow's steps run in processes of their own.

/**
 * A release made from a tag (brief MR-09. Rob's answers 4 and 9).
 */
final class WorkflowsTest extends TestCase {

	/**
	 * This test's folder.
	 *
	 * @var string
	 */
	private string $sandbox = '';

	/**
	 * The scratch checkout.
	 *
	 * @var string
	 */
	private string $repo = '';

	/**
	 * Where the stand-ins for gh and npm write what they were asked.
	 *
	 * @var string
	 */
	private string $calls = '';

	/**
	 * Builds a checkout that links this working tree's node_modules, and the stand-ins.
	 */
	protected function setUp(): void {
		Scratch::require_tools( true );
		if ( ! is_file( Scratch::root() . '/node_modules/js-yaml/package.json' ) || ! is_file( Scratch::root() . '/node_modules/sass/package.json' ) ) {
			$why = 'The workflow tests read YAML with js-yaml and build with Sass, from node_modules: run npm ci.';
			if ( 'required' === getenv( Scratch::NODE_REQUIRED ) ) {
				self::fail( $why . ' ' . Scratch::NODE_REQUIRED . ' is required, so this test may not skip.' );
			}
			self::markTestSkipped( $why );
		}
		$this->sandbox = Scratch::folder( 'workflows' );
		$this->repo    = Scratch::checkout( $this->sandbox . '/repo' );
		symlink( Scratch::root() . '/node_modules', $this->repo . '/node_modules' );
		// .gitignore's "node_modules/" matches a folder, and git sees a link as a file.
		file_put_contents( $this->repo . '/.git/info/exclude', "/node_modules\n", FILE_APPEND );
		$this->assertSame( '', Scratch::git( $this->repo, array( 'status', '--porcelain' ) ), 'node_modules is ignored.' );
		$this->calls = $this->sandbox . '/calls';
		mkdir( $this->calls );
		mkdir( $this->sandbox . '/bin' );
		mkdir( $this->sandbox . '/temp' );
		$npm = trim( (string) shell_exec( 'command -v npm' ) );
		file_put_contents(
			$this->sandbox . '/bin/gh',
			"#!/bin/sh\nn=\$(ls \"\$MOODRING_CALLS\" | grep -c '^gh-' )\nd=\"\$MOODRING_CALLS/gh-\$n\"\nmkdir \"\$d\" \"\$d/files\"\nprintf '%s\\0' \"\$@\" > \"\$d/args\"\npwd > \"\$d/cwd\"\ni=0\nfor a in \"\$@\"; do i=\$((i+1)); f=\"\${a%%#*}\"; if [ -f \"\$f\" ]; then cp \"\$f\" \"\$d/files/\$i\"; fi; done\nexit 0\n"
		);
		file_put_contents(
			$this->sandbox . '/bin/npm',
			"#!/bin/sh\nif [ \"\$1\" = ci ]; then echo ci >> \"\$MOODRING_CALLS/npm-ci\"; exit 0; fi\nexec " . escapeshellarg( $npm ) . " \"\$@\"\n"
		);
		chmod( $this->sandbox . '/bin/gh', 0755 );
		chmod( $this->sandbox . '/bin/npm', 0755 );
	}

	/**
	 * Removes them.
	 */
	protected function tearDown(): void {
		Scratch::remove( $this->sandbox );
	}

	/**
	 * A workflow, read with js-yaml.
	 *
	 * @param string $name Its file in .github/workflows.
	 * @return array<string, mixed>
	 */
	private static function workflow( string $name ): array {
		$script = 'const y = require(process.argv[1] + "/node_modules/js-yaml"); process.stdout.write(JSON.stringify(y.load(require("fs").readFileSync(process.argv[2], "utf8"))));';
		$result = Scratch::run( array( 'node', '-e', $script, Scratch::root(), Scratch::root() . '/.github/workflows/' . $name ), Scratch::root() );
		self::assertSame( 0, $result['code'], $result['err'] );
		$data = json_decode( $result['out'], true );
		self::assertIsArray( $data, $name . ' is YAML.' );
		return $data;
	}

	/**
	 * The values this stand-in gives an expression.
	 *
	 * @param string $ref     The ref that started the run.
	 * @param string $workdir The workspace.
	 * @return array<string, string>
	 */
	private function expressions( string $ref, string $workdir ): array {
		$name = (string) preg_replace( '#^refs/(tags|heads)/#', '', $ref );
		return array(
			'github.ref'           => $ref,
			'github.ref_name'      => $name,
			'github.ref_type'      => str_starts_with( $ref, 'refs/tags/' ) ? 'tag' : 'branch',
			'github.workspace'     => $workdir,
			'github.repository'    => 'pixelwatt/mood-ring',
			'github.token'         => 'stand-in-token',
			'secrets.GITHUB_TOKEN' => 'stand-in-token',
			'runner.temp'          => $this->sandbox . '/temp',
			'github.sha'           => trim( Scratch::git( $workdir, array( 'rev-parse', 'HEAD' ) ) ),
		);
	}

	/**
	 * Replaces each expression in a value.
	 *
	 * @param string                $text   The value.
	 * @param array<string, string> $values What each name stands for.
	 */
	private function substitute( string $text, array $values ): string {
		return (string) preg_replace_callback(
			'/\$\{\{\s*(.*?)\s*\}\}/',
			function ( array $m ) use ( $values ): string {
				$this->assertArrayHasKey( $m[1], $values, 'This stand-in does not know the expression ${{ ' . $m[1] . ' }}: teach it, or test that step another way.' );
				return $values[ $m[1] ];
			},
			$text
		);
	}

	/**
	 * Runs one job's steps as a runner would.
	 *
	 * @param array<string, mixed> $workflow The workflow.
	 * @param string               $job      The job's key.
	 * @param string               $ref      The ref that started the run.
	 * @return array{code: int, log: string}
	 */
	private function run_job( array $workflow, string $job, string $ref ): array {
		$this->assertArrayHasKey( $job, $workflow['jobs'] );
		$values = $this->expressions( $ref, $this->repo );
		$github = array(
			'CI'                  => 'true',
			'GITHUB_ACTIONS'      => 'true',
			'GITHUB_REF'          => $ref,
			'GITHUB_REF_NAME'     => $values['github.ref_name'],
			'GITHUB_REF_TYPE'     => $values['github.ref_type'],
			'GITHUB_WORKSPACE'    => $this->repo,
			'GITHUB_REPOSITORY'   => 'pixelwatt/mood-ring',
			'GITHUB_SHA'          => $values['github.sha'],
			'GITHUB_EVENT_NAME'   => str_starts_with( $ref, 'refs/tags/' ) ? 'push' : 'pull_request',
			'RUNNER_TEMP'         => $this->sandbox . '/temp',
			'GITHUB_ENV'          => $this->sandbox . '/github-env',
			'GITHUB_OUTPUT'       => $this->sandbox . '/github-output',
			'GITHUB_STEP_SUMMARY' => $this->sandbox . '/summary',
			'PATH'                => $this->sandbox . '/bin:' . getenv( 'PATH' ),
			'MOODRING_CALLS'      => $this->calls,
		);
		$env    = array();
		foreach ( array( $workflow['env'] ?? array(), $workflow['jobs'][ $job ]['env'] ?? array() ) as $layer ) {
			foreach ( (array) $layer as $key => $value ) {
				$env[ (string) $key ] = $this->substitute( (string) $value, $values );
			}
		}
		$log = '';
		foreach ( (array) $workflow['jobs'][ $job ]['steps'] as $i => $step ) {
			$this->assertIsArray( $step );
			if ( isset( $step['uses'] ) ) {
				$this->assertMatchesRegularExpression( '#^(actions/checkout|actions/setup-node|shivammathur/setup-php)@#', (string) $step['uses'], 'This stand-in knows only the checkout and the setup of Node and PHP.' );
				continue;
			}
			foreach ( array( 'if', 'continue-on-error' ) as $key ) {
				$this->assertArrayNotHasKey( $key, $step, 'This stand-in does not model "' . $key . '" on a step.' );
			}
			$this->assertSame( 'bash', $step['shell'] ?? 'bash', 'This stand-in runs bash.' );
			$step_env = $env;
			foreach ( (array) ( $step['env'] ?? array() ) as $key => $value ) {
				$step_env[ (string) $key ] = $this->substitute( (string) $value, $values );
			}
			if ( is_file( $github['GITHUB_ENV'] ) ) {
				foreach ( (array) file( $github['GITHUB_ENV'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
					$this->assertStringNotContainsString( '<<', (string) $line, 'This stand-in reads only NAME=value lines from GITHUB_ENV.' );
					[ $key, $value ]  = explode( '=', (string) $line, 2 ) + array( '', '' );
					$step_env[ $key ] = $value;
				}
			}
			$file = $this->sandbox . '/step-' . $i . '.sh';
			file_put_contents( $file, $this->substitute( (string) $step['run'], $values ) );
			$cwd    = isset( $step['working-directory'] ) ? $this->repo . '/' . $this->substitute( (string) $step['working-directory'], $values ) : $this->repo;
			$result = Scratch::run( array( 'bash', '--noprofile', '--norc', '-eo', 'pipefail', $file ), $cwd, array_merge( $step_env, $github ) );
			$log   .= '--- ' . ( $step['name'] ?? $step['run'] ) . "\n" . $result['out'] . $result['err'];
			if ( 0 !== $result['code'] ) {
				return array(
					'code' => $result['code'],
					'log'  => $log,
				);
			}
		}
		return array(
			'code' => 0,
			'log'  => $log,
		);
	}

	/**
	 * Each call the gh stand-in recorded: its arguments, and the files it was handed by position.
	 *
	 * @return list<array{args: list<string>, files: array<int, string>}>
	 */
	private function gh_calls(): array {
		$calls = array();
		$dirs  = (array) glob( $this->calls . '/gh-*' );
		natsort( $dirs );
		foreach ( $dirs as $dir ) {
			$dir   = (string) $dir;
			$args  = explode( "\0", (string) file_get_contents( $dir . '/args' ) );
			$files = array();
			foreach ( (array) glob( $dir . '/files/*' ) as $file ) {
				$files[ (int) basename( (string) $file ) - 1 ] = (string) $file;
			}
			array_pop( $args );
			$calls[] = array(
				'args'  => $args,
				'files' => $files,
			);
		}
		return $calls;
	}

	/**
	 * The key of the only job in release.yml.
	 *
	 * @param array<string, mixed> $workflow The workflow.
	 */
	private function only_job( array $workflow ): string {
		$this->assertCount( 1, $workflow['jobs'], 'release.yml has one job.' );
		return (string) array_key_first( $workflow['jobs'] );
	}

	/**
	 * Cuts a release in the scratch checkout and runs release.yml on its tag.
	 *
	 * @param string      $tag    The tag.
	 * @param string|null $header The header at the tag, or null for the tag's version.
	 * @return array{code: int, log: string}
	 */
	private function release( string $tag, ?string $header = null ): array {
		Scratch::release( $this->repo, $tag, $header );
		Scratch::git( $this->repo, array( 'checkout', '-q', $tag ) );
		$workflow = self::workflow( 'release.yml' );
		return $this->run_job( $workflow, $this->only_job( $workflow ), 'refs/tags/' . $tag );
	}

	/**
	 * The workflow release.yml runs on a pushed tag that starts with v, and on nothing else (Rob's answer 4).
	 */
	public function test_release_yml_runs_only_on_a_pushed_v_tag(): void {
		$on = self::workflow( 'release.yml' )['on'] ?? null;

		$this->assertSame( array( 'push' => array( 'tags' => array( 'v*' ) ) ), $on );
	}

	/**
	 * Pre-release labels and none, each with whether the draft is marked a pre-release (Rob's
	 * answer 9).
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function release_tags(): array {
		return array(
			'v1.4.0'        => array( 'v1.4.0', false ),
			'v0.0.0'        => array( 'v0.0.0', false ),
			'v1.10.0'       => array( 'v1.10.0', false ),
			'v1.4.0-alpha1' => array( 'v1.4.0-alpha1', true ),
			'v1.4.0-beta.2' => array( 'v1.4.0-beta.2', true ),
			'v1.4.0-beta0'  => array( 'v1.4.0-beta0', true ),
			'v1.4.0-rc.1'   => array( 'v1.4.0-rc.1', true ),
		);
	}

	/**
	 * On a tag, release.yml makes one draft release of that tag, and does nothing else with gh: it
	 * never publishes. The draft carries mood-ring-<version>.zip, which is exactly a product's copy
	 * of the tag. A tag with -alpha, -beta or -rc makes a draft marked as a pre-release, and only
	 * such a tag does (Rob's answers 4 and 9).
	 *
	 * Every argument handed to gh is read, and only these are allowed: release create <tag>, --draft,
	 * --verify-tag, --prerelease, a title, notes, and the zip.
	 *
	 * @dataProvider release_tags
	 *
	 * @param string $tag        The tag.
	 * @param bool   $prerelease Whether the draft is a pre-release.
	 */
	public function test_a_tag_makes_one_draft_release_with_the_copy_as_its_zip( string $tag, bool $prerelease ): void {
		$run = $this->release( $tag );

		$this->assertSame( 0, $run['code'], $run['log'] );
		$calls = $this->gh_calls();
		$this->assertCount( 1, $calls, 'gh is called once.' );
		$args  = $calls[0]['args'];
		$files = $calls[0]['files'];
		$this->assertSame( array( 'release', 'create', $tag ), array_slice( $args, 0, 3 ), 'It creates a release of the tag.' );
		$this->assertContains( '--draft', $args, 'The release is a draft.' );
		$this->assertContains( '--verify-tag', $args, 'It is made only from a tag that exists.' );
		$this->assertSame( $prerelease, in_array( '--prerelease', $args, true ), $prerelease ? 'The draft is a pre-release.' : 'The draft is not a pre-release.' );

		$attached = array();
		for ( $i = 3, $n = count( $args ); $i < $n; $i++ ) {
			$arg = $args[ $i ];
			if ( in_array( $arg, array( '--draft', '--verify-tag', '--prerelease' ), true ) || 1 === preg_match( '/^--(title|notes)=/', $arg ) ) {
				continue;
			}
			if ( in_array( $arg, array( '--title', '-t', '--notes', '-n', '--notes-file', '-F' ), true ) ) {
				++$i;
				continue;
			}
			$this->assertArrayHasKey( $i, $files, 'gh is handed nothing but the tag, the flags above, a title, notes and files to attach: ' . $arg );
			$attached[ basename( (string) preg_replace( '/#.*$/', '', $arg ) ) ] = $files[ $i ];
		}
		$this->assertSame( array( 'mood-ring-' . substr( $tag, 1 ) . '.zip' ), array_keys( $attached ), 'One file is attached: the zip.' );

		$unzipped = $this->sandbox . '/unzipped';
		mkdir( $unzipped );
		$this->assertSame( 0, Scratch::run( array( 'unzip', '-q', (string) reset( $attached ), '-d', $unzipped ), $this->sandbox )['code'] );
		$this->assertSame( array( 'mood-ring' ), array_values( array_diff( (array) scandir( $unzipped ), array( '.', '..' ) ) ) );
		$this->assertSame( Scratch::copy_tree( Scratch::release_files( $this->repo, $tag ) ), Scratch::tree( $unzipped . '/mood-ring' ) );
	}

	/**
	 * A tag whose dist/ is not what a fresh build makes is not released: the run fails, and gh is
	 * never called (Rob's question and answer 4: the workflow "checks that dist/ matches a fresh
	 * build").
	 */
	public function test_a_tag_with_a_stale_stylesheet_is_not_released(): void {
		file_put_contents( $this->repo . '/dist/mood-ring.css', "/* stale */\n", FILE_APPEND );

		$run = $this->release( 'v1.4.0' );

		$this->assertNotSame( 0, $run['code'], 'The run fails.' );
		$this->assertSame( array(), $this->gh_calls(), 'No release is made.' );
	}

	/**
	 * A tag the copy refuses is not released: a version the loader refuses, and a header that does
	 * not match the tag (the rule carried from #17. Rob's answer 2).
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refused(): array {
		return array(
			'a leading zero'             => array( 'v1.04.0', '1.04.0' ),
			'a major of 2'               => array( 'v2.0.0', '2.0.0' ),
			'a label the loader refuses' => array( 'v1.4.0-dev', '1.4.0-dev' ),
			'a header that differs'      => array( 'v1.4.0', '1.4.1' ),
		);
	}

	/**
	 * See refused().
	 *
	 * @dataProvider refused
	 *
	 * @param string $tag    The tag.
	 * @param string $header The header at the tag.
	 */
	public function test_a_tag_the_copy_refuses_is_not_released( string $tag, string $header ): void {
		$run = $this->release( $tag, $header );

		$this->assertNotSame( 0, $run['code'], 'The run fails.' );
		$this->assertSame( array(), $this->gh_calls(), 'No release is made.' );
	}

	/**
	 * The key of the CI job with a given name.
	 *
	 * @param array<string, mixed> $ci   ci.yml.
	 * @param string               $name The job's name.
	 */
	private function ci_job( array $ci, string $name ): string {
		$found = array();
		foreach ( (array) $ci['jobs'] as $key => $job ) {
			if ( ( $job['name'] ?? $key ) === $name ) {
				$found[] = (string) $key;
			}
		}
		$this->assertCount( 1, $found, 'ci.yml has one job named ' . $name );
		return $found[0];
	}

	/**
	 * The pull-request job that runs the release scripts is in the needs list of "CI passed", the one
	 * check the ruleset requires (Rob's answer 4. AGENTS.md, How work is done).
	 */
	public function test_ci_passed_needs_the_release_scripts_job(): void {
		$ci = self::workflow( 'ci.yml' );

		$job = $this->ci_job( $ci, 'Release scripts' );

		$this->assertContains( $job, (array) $ci['jobs'][ $this->ci_job( $ci, 'CI passed' ) ]['needs'] );
	}

	/**
	 * CI's "Release scripts" job builds the release this commit would make, and passes on this
	 * repository as it stands (pull request 46).
	 */
	public function test_the_release_scripts_job_passes_on_this_commit(): void {
		$ci = self::workflow( 'ci.yml' );

		$run = $this->run_job( $ci, $this->ci_job( $ci, 'Release scripts' ), 'refs/heads/main' );

		$this->assertSame( 0, $run['code'], $run['log'] );
		$this->assertSame( array(), $this->gh_calls(), 'The job releases nothing.' );
	}

	/**
	 * Headers the loader refuses, and that the job must therefore fail on.
	 *
	 * @return array<string, array{0: string|null}>
	 */
	public static function bad_headers(): array {
		return array(
			'0.1.0-dev' => array( '0.1.0-dev' ),
			'0.0.00'    => array( '0.0.00' ),
			'2.0.0'     => array( '2.0.0' ),
			'none'      => array( null ),
		);
	}

	/**
	 * CI's "Release scripts" job fails on a commit whose header is not a version the loader
	 * accepts, since every copy made from it would be refused (the rule carried from #17. Pull
	 * request 46).
	 *
	 * @dataProvider bad_headers
	 *
	 * @param string|null $header The header, or null for none.
	 */
	public function test_the_release_scripts_job_fails_on_a_header_the_loader_refuses( ?string $header ): void {
		Scratch::set_header( $this->repo, $header );
		Scratch::commit( $this->repo );
		$ci = self::workflow( 'ci.yml' );

		$run = $this->run_job( $ci, $this->ci_job( $ci, 'Release scripts' ), 'refs/heads/main' );

		$this->assertNotSame( 0, $run['code'], $run['log'] );
	}

	/**
	 * CI's "Release scripts" job fails when the copy of this commit would not be a release's: a
	 * script that is broken at this commit is what the job runs (pull request 46).
	 */
	public function test_the_release_scripts_job_runs_this_commits_scripts(): void {
		file_put_contents( $this->repo . '/scripts/check-copy.mjs', "process.exit(1);\n" );
		Scratch::commit( $this->repo );
		$ci = self::workflow( 'ci.yml' );

		$run = $this->run_job( $ci, $this->ci_job( $ci, 'Release scripts' ), 'refs/heads/main' );

		$this->assertNotSame( 0, $run['code'], $run['log'] );
	}
}
