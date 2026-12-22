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
 * - `gh` is a stand-in that records each call and the token it has, copies each file it is handed,
 *   and creates nothing. Without a token it fails, as the real one does in a workflow. What the token
 *   may do is GitHub's to decide, from the job's `permissions`, which a test reads. So the draft release itself is never made here, and whether GitHub takes the call is
 *   not tested: that needs a pushed tag.
 * - `npm ci` is a stand-in that does nothing, because the scratch checkout links this working
 *   tree's node_modules. Every other npm command is the real one.
 * - The Node version a job asks for is read and never installed: see node_versions().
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
	 * Each workflow read so far: the files do not change while the tests run.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $read = array();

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
		mkdir( $this->repo . '/.git/info' );
		file_put_contents( $this->repo . '/.git/info/exclude', "/node_modules\n", FILE_APPEND );
		$this->assertSame( '', Scratch::git( $this->repo, array( 'status', '--porcelain' ) ), 'node_modules is ignored.' );
		$this->calls = $this->sandbox . '/calls';
		mkdir( $this->calls );
		mkdir( $this->sandbox . '/bin' );
		mkdir( $this->sandbox . '/temp' );
		$npm = trim( (string) shell_exec( 'command -v npm' ) );
		file_put_contents(
			$this->sandbox . '/bin/gh',
			"#!/bin/sh\nn=\$(ls \"\$MOODRING_CALLS\" | grep -c '^gh-' )\nd=\"\$MOODRING_CALLS/gh-\$n\"\nmkdir \"\$d\" \"\$d/files\"\nprintf '%s\\0' \"\$@\" > \"\$d/args\"\nprintf '%s' \"\${GH_TOKEN:-\$GITHUB_TOKEN}\" > \"\$d/token\"\nif [ ! -s \"\$d/token\" ]; then echo 'gh: set the GH_TOKEN environment variable' >&2; exit 4; fi\npwd > \"\$d/cwd\"\ni=0\nfor a in \"\$@\"; do i=\$((i+1)); f=\"\${a%%#*}\"; if [ -f \"\$f\" ]; then cp \"\$f\" \"\$d/files/\$i\"; fi; done\nexit 0\n"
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
		if ( isset( self::$read[ $name ] ) ) {
			return self::$read[ $name ];
		}
		$script = 'const y = require(process.argv[1] + "/node_modules/js-yaml"); process.stdout.write(JSON.stringify(y.load(require("fs").readFileSync(process.argv[2], "utf8"))));';
		$result = Scratch::run( array( 'node', '-e', $script, Scratch::root(), Scratch::root() . '/.github/workflows/' . $name ), Scratch::root() );
		self::assertSame( 0, $result['code'], $result['err'] );
		$data = json_decode( $result['out'], true );
		self::assertIsArray( $data, $name . ' is YAML.' );
		self::$read[ $name ] = $data;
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
	 * Each call the gh stand-in recorded: its arguments, the files it was handed by position, and
	 * the token it had.
	 *
	 * @return list<array{args: list<string>, files: array<int, string>, token: string}>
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
				'token' => (string) file_get_contents( $dir . '/token' ),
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
	 * The job that makes the draft may write to the repository's contents, which is what GitHub asks
	 * of a token that creates a release. The repository's default for a workflow is to read, so the
	 * workflow says it. A job's own `permissions` replace the workflow's, so what is read is what
	 * the job is left with (Rob's answer 4. Review of pull request 46, follow-up 5).
	 */
	public function test_the_job_that_makes_the_draft_may_write_contents(): void {
		$workflow = self::workflow( 'release.yml' );
		$job      = $workflow['jobs'][ $this->only_job( $workflow ) ];

		$permissions = $job['permissions'] ?? $workflow['permissions'] ?? null;

		$this->assertIsArray( $permissions, 'The permissions are stated, scope by scope.' );
		$this->assertSame( 'write', $permissions['contents'] ?? null );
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
		$this->assertSame( 'stand-in-token', $calls[0]['token'], 'gh has the job\'s own token.' );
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
	 * The key of a workflow's job with a given name.
	 *
	 * @param array<string, mixed> $ci   The workflow, such as ci.yml.
	 * @param string               $name The job's name.
	 */
	private function ci_job( array $ci, string $name ): string {
		$found = array();
		foreach ( (array) $ci['jobs'] as $key => $job ) {
			if ( ( $job['name'] ?? $key ) === $name ) {
				$found[] = (string) $key;
			}
		}
		$this->assertCount( 1, $found, 'The workflow has one job named ' . $name );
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
	 * The Node versions a workflow's job runs on, as the workflow writes them. This reads what the job asks
	 * actions/setup-node for, and runs nothing. It takes one form: one setup-node step, before every
	 * run step, whose `node-version` is a version or `${{ matrix.<name> }}`, over a matrix that is
	 * plain lists. Anything that could leave a version out or let it fail unseen, such as `include`,
	 * `exclude`, `if` or `continue-on-error` on the job or that step, fails the test, and so does an
	 * action it does not know and a run step that sets a path or a variable for the steps after it,
	 * which could put another Node first. What it leaves out: another Node that a run step uses
	 * within itself.
	 *
	 * @param array<string, mixed> $ci   The workflow, such as ci.yml.
	 * @param string               $name The job's name.
	 * @return list<string>
	 */
	private function node_versions( array $ci, string $name ): array {
		$job   = $ci['jobs'][ $this->ci_job( $ci, $name ) ];
		$setup = array();
		$runs  = false;
		foreach ( (array) $job['steps'] as $step ) {
			if ( str_starts_with( (string) ( $step['uses'] ?? '' ), 'actions/setup-node@' ) ) {
				$this->assertFalse( $runs, $name . ' sets Node up before it runs anything.' );
				$setup[] = $step;
			}
			if ( isset( $step['uses'] ) ) {
				$this->assertMatchesRegularExpression( '#^(actions/checkout|actions/setup-node|shivammathur/setup-php|ramsey/composer-install)@#', (string) $step['uses'], 'An action that installs no other Node.' );
			}
			$this->assertDoesNotMatchRegularExpression( '/GITHUB_(PATH|ENV)/', (string) ( $step['run'] ?? '' ), $name . ' runs each step on the Node that was set up.' );
			$runs = $runs || isset( $step['run'] );
		}
		$this->assertCount( 1, $setup, $name . ' sets Node up once.' );
		foreach ( array( $job, $setup[0] ) as $part ) {
			foreach ( array( 'if', 'continue-on-error' ) as $key ) {
				$this->assertArrayNotHasKey( $key, $part, $name . ' runs, and counts, on every version.' );
			}
		}
		$asked = (string) ( $setup[0]['with']['node-version'] ?? '' );
		if ( 1 === preg_match( '/^\$\{\{\s*matrix\.([\w-]+)\s*\}\}$/D', $asked, $m ) ) {
			$matrix = $job['strategy']['matrix'] ?? null;
			$this->assertIsArray( $matrix, $name . ' has a matrix.' );
			$this->assertArrayNotHasKey( 'include', $matrix );
			$this->assertArrayNotHasKey( 'exclude', $matrix );
			$this->assertIsArray( $matrix[ $m[1] ] ?? null, $name . '\'s matrix lists its Node versions.' );
			$versions = array_values( array_map( 'strval', $matrix[ $m[1] ] ) );
		} else {
			$versions = array( $asked );
		}
		foreach ( $versions as $version ) {
			$this->assertMatchesRegularExpression( '/^\d+(\.\d+){0,2}$/D', $version, $name . ' names each Node version by its number.' );
		}
		return $versions;
	}

	/**
	 * The oldest Node version package.json names is one CI runs, written the same way, in both jobs
	 * that run the scripts, and beside it the newest Node 24. Nothing older is run, since that would
	 * be a version nobody promises (items 16 and 17 on issue 9).
	 *
	 * @testWith ["Styles"]
	 *           ["Release scripts"]
	 *
	 * @param string $name The job's name.
	 */
	public function test_ci_runs_the_oldest_node_version_package_json_names( string $name ): void {
		$ci     = self::workflow( 'ci.yml' );
		$oldest = Scratch::oldest_node();

		$versions = $this->node_versions( $ci, $name );

		$this->assertContains( $oldest, $versions, $name . ' runs on the oldest version package.json names.' );
		$this->assertContains( '24', $versions, $name . ' runs on the newest Node 24.' );
		foreach ( $versions as $version ) {
			$this->assertTrue( version_compare( $version, $oldest, '>=' ), 'Node ' . $version . ' is not older than package.json allows.' );
		}
		$this->assertContains( $this->ci_job( $ci, $name ), (array) $ci['jobs'][ $this->ci_job( $ci, 'CI passed' ) ]['needs'], 'CI passes only when ' . $name . ' does.' );
	}

	/**
	 * The Node version release.yml asks for is one package.json allows, so a release is built and
	 * copied on a version the scripts promise to run on (issue 53, item 4). package.json names one
	 * oldest version and no newest, which Scratch::oldest_node() holds.
	 */
	public function test_release_yml_asks_for_a_node_version_package_json_allows(): void {
		$workflow = self::workflow( 'release.yml' );
		$job      = $this->only_job( $workflow );
		$oldest   = Scratch::oldest_node();

		foreach ( $this->node_versions( $workflow, (string) ( $workflow['jobs'][ $job ]['name'] ?? $job ) ) as $version ) {
			$this->assertTrue( version_compare( $version, $oldest, '>=' ), 'release.yml asks for Node ' . $version . ', and package.json allows ' . $oldest . ' or newer.' );
		}
	}

	/**
	 * On each of those versions the Styles job runs the unit tests, with the tests that need Node
	 * required, so that they are what runs on the oldest version (items 16 and 17 on issue 9).
	 */
	public function test_the_styles_job_runs_the_node_tests_on_each_version(): void {
		$ci    = self::workflow( 'ci.yml' );
		$job   = $ci['jobs'][ $this->ci_job( $ci, 'Styles' ) ];
		$tests = array_values( array_filter( (array) $job['steps'], static fn ( array $step ): bool => 'composer test' === trim( (string) ( $step['run'] ?? '' ) ) ) );

		$this->assertCount( 1, $tests, 'One step runs composer test.' );
		$this->assertArrayNotHasKey( 'if', $tests[0], 'It runs on every version.' );
		$this->assertArrayNotHasKey( 'continue-on-error', $tests[0] );
		$env = array_merge( $ci['env'] ?? array(), $job['env'] ?? array(), $tests[0]['env'] ?? array() );
		$this->assertSame( 'required', $env[ Scratch::NODE_REQUIRED ] ?? null );
	}

	/**
	 * The Styles job keeps Node 24.11.1, whose rmSync() looks through a link. The newest 24 no longer
	 * does, so only there do the tests of a listed link hold the fix (item 18 on issue 9).
	 */
	public function test_the_styles_job_keeps_the_node_version_that_has_the_link_defect(): void {
		$this->assertContains( '24.11.1', $this->node_versions( self::workflow( 'ci.yml' ), 'Styles' ) );
	}

	/**
	 * The README and the lock file name the same oldest version as package.json, and the README names
	 * no other Node version (item 17 on issue 9).
	 */
	public function test_the_readme_and_the_lock_file_name_the_same_oldest_node_version(): void {
		$oldest = Scratch::oldest_node();
		$lock   = json_decode( (string) file_get_contents( Scratch::root() . '/package-lock.json' ), true );
		$this->assertIsArray( $lock );

		$this->assertSame( '>=' . $oldest, $lock['packages']['']['engines']['node'] ?? null );
		preg_match_all( '/\bNode(?:\.js)?\s+v?(\d+(?:\.\d+)*)(\s+or\s+newer)?/i', (string) file_get_contents( Scratch::root() . '/README.md' ), $m );
		$this->assertSame( array( $oldest ), array_values( array_unique( $m[1] ) ), 'The README names that version alone.' );
		$this->assertNotSame( array(), array_filter( $m[2] ), 'It names it as the oldest: "or newer".' );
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

	/**
	 * The forms of Scratch::header_forms() that tell one reader of a header from another most
	 * sharply, each with what WordPress reads from it.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function job_header_forms(): array {
		$forms = Scratch::header_forms();
		$pick  = array(
			'the exact form',
			'tabs and spaces around it',
			'the name in small letters',
			'a NUL after it, which trim() takes',
			'a form feed before ?>, which \s takes',
			'the first of two lines in another form',
			'a form feed after it, which trim() kept before PHP 8.6',
			'a no-break space byte before ?>',
			'a no-break space before it, in UTF-8',
			'a first line with a 0 after it',
		);
		return array_intersect_key( $forms, array_flip( $pick ) );
	}

	/**
	 * CI's "Release scripts" job tags the commit with the version WordPress's get_file_data() reads
	 * from its header, so the release it builds is named for the version the loader reads, and it
	 * fails whenever WordPress reads another version on any PHP from 8.1, such as on PHP 8.6, whose
	 * trim() also takes a form feed (pull request 46, "Defect found by the tests": the job and the
	 * scripts read the same version).
	 *
	 * @dataProvider job_header_forms
	 *
	 * @param string $lines What takes the Version line's place.
	 * @param string $reads What WordPress reads from it on PHP 8.1 to 8.5.
	 * @param string $php86 What it reads on PHP 8.6.
	 */
	public function test_the_release_scripts_job_builds_the_version_wordpress_reads( string $lines, string $reads, string $php86 ): void {
		Scratch::set_header_lines( $this->repo, $lines );
		$file = (string) file_get_contents( $this->repo . '/mood-ring.php' );
		$this->assertSame( $reads, Scratch::wordpress_version( $file ) );
		$this->assertSame( $php86, Scratch::wordpress_version( $file, true ) );
		Scratch::commit( $this->repo );
		$ci = self::workflow( 'ci.yml' );

		$run = $this->run_job( $ci, $this->ci_job( $ci, 'Release scripts' ), 'refs/heads/main' );

		if ( '1.4.0' !== $reads || '1.4.0' !== $php86 ) {
			$this->assertNotSame( 0, $run['code'], $run['log'] );
			return;
		}
		$this->assertSame( 0, $run['code'], $run['log'] );
		$this->assertMatchesRegularExpression( '#/mood-ring-1\.4\.0\.zip\s*$#', $run['log'], 'The zip is named for the version WordPress reads.' );
	}

	/**
	 * A Version line in the exact form, after a header filled with characters of two bytes or with
	 * bytes that are not UTF-8, ending at byte 8192 or at byte 8193; and what WordPress reads.
	 *
	 * @return array<string, array{0: string, 1: int, 2: string}>
	 */
	public static function cut_headers(): array {
		return array(
			'two-byte characters, the line ends at byte 8192'      => array( "\u{e9}", 8192, '1.4.0' ),
			'two-byte characters, the line ends at byte 8193'      => array( "\u{e9}", 8193, '1.4.' ),
			'bytes that are not UTF-8, the line ends at byte 8192' => array( "\xff", 8192, '1.4.0' ),
			'bytes that are not UTF-8, the line ends at byte 8193' => array( "\xff", 8193, '1.4.' ),
		);
	}

	/**
	 * CI's "Release scripts" job reads the header from the first 8192 bytes of the file as it is,
	 * as the loader does: a Version line that ends at byte 8192 is built, and one that ends a byte
	 * later, which the loader reads cut short, fails the job, whatever bytes come before it (pull
	 * request 46, "Defect found by the tests").
	 *
	 * @dataProvider cut_headers
	 *
	 * @param string $filling What fills the header before the Version line.
	 * @param int    $end     The byte the Version line ends at.
	 * @param string $reads   What WordPress reads.
	 */
	public function test_the_release_scripts_job_reads_the_header_from_8192_bytes( string $filling, int $end, string $reads ): void {
		$entry              = $this->repo . '/mood-ring.php';
		$text               = (string) file_get_contents( $entry );
		[ $start, $length ] = Scratch::version_line( $text );
		$line               = ' * Version: 1.4.0';
		$before             = substr( $text, 0, $start );
		$need               = $end - strlen( $before ) - strlen( $line ) - 3;
		$header             = $before . ' *' . str_repeat( $filling, intdiv( $need, strlen( $filling ) ) ) . str_repeat( '-', $need % strlen( $filling ) ) . "\n" . $line;
		$this->assertSame( $end, strlen( $header ) );
		$this->assertSame( $reads, Scratch::wordpress_version( $header . substr( $text, $start + $length ) ) );
		file_put_contents( $entry, $header . substr( $text, $start + $length ) );
		Scratch::commit( $this->repo );
		$ci = self::workflow( 'ci.yml' );

		$run = $this->run_job( $ci, $this->ci_job( $ci, 'Release scripts' ), 'refs/heads/main' );

		if ( '1.4.0' !== $reads ) {
			$this->assertNotSame( 0, $run['code'], $run['log'] );
			return;
		}
		$this->assertSame( 0, $run['code'], $run['log'] );
		$this->assertMatchesRegularExpression( '#/mood-ring-1\.4\.0\.zip\s*$#', $run['log'] );
	}

	/**
	 * CI's "Release scripts" job reads the header through versionOfHeader() in
	 * scripts/release-files.mjs, the function copy-release.mjs reads it through, and through no
	 * reader of its own: when that function, at the commit, reads another version than the header
	 * states, the job builds that version (pull request 46, "Defect found by the tests" and "The CI
	 * job Release scripts", step 2).
	 */
	public function test_the_release_scripts_job_reads_the_header_through_the_scripts_function(): void {
		Scratch::set_header( $this->repo, '1.2.0' );
		$shared = $this->repo . '/scripts/release-files.mjs';
		$source = (string) file_get_contents( $shared );
		$this->assertMatchesRegularExpression( '/\bversionOfHeader\b/', $source, 'release-files.mjs holds versionOfHeader().' );
		// The function as it is, renamed, and in its place one that reads 1.5.0 wherever it reads 1.2.0.
		$source  = (string) preg_replace( '/\bversionOfHeader\b/', 'versionOfHeaderAsWritten', $source );
		$source .= "\nexport function versionOfHeader( ...args ) {\n\tconst read = versionOfHeaderAsWritten( ...args );\n\treturn '1.2.0' === read ? '1.5.0' : read;\n}\n";
		file_put_contents( $shared, $source );
		Scratch::commit( $this->repo );
		$ci = self::workflow( 'ci.yml' );

		$run = $this->run_job( $ci, $this->ci_job( $ci, 'Release scripts' ), 'refs/heads/main' );

		$this->assertSame( 0, $run['code'], $run['log'] );
		$this->assertMatchesRegularExpression( '#/mood-ring-1\.5\.0\.zip\s*$#', $run['log'], 'The job builds the version the scripts\' function reads.' );
	}
}
