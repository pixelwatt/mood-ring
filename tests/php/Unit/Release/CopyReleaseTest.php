<?php
/**
 * Tests that hold `scripts/copy-release.mjs` to brief MR-09 (issue 9), the rule carried to it from
 * the review of pull request 17, Rob's answers 1 to 9 on the issue, and the spec's "Distribution"
 * and "How it loads".
 *
 * Each test cuts a release in a scratch repository (see Scratch) and runs the script from there, as
 * a product does: `node <mood-ring checkout>/scripts/copy-release.mjs <tag> <folder>`, from the
 * product's own folder.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Release;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- The scripts, git and the workflow's steps run in processes of their own.

/**
 * A product takes a tagged release as a copy with a manifest (spec, Distribution).
 */
final class CopyReleaseTest extends TestCase {

	/**
	 * This test's folder: the checkout is `repo`, the product is `product`.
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
	 * The product's folder, where the script runs.
	 *
	 * @var string
	 */
	private string $product = '';

	/**
	 * Builds a checkout and an empty product.
	 */
	protected function setUp(): void {
		Scratch::require_tools();
		$this->sandbox = Scratch::folder( 'copy-release' );
		$this->repo    = Scratch::checkout( $this->sandbox . '/repo' );
		$this->product = $this->sandbox . '/product';
		mkdir( $this->product );
	}

	/**
	 * Removes them.
	 */
	protected function tearDown(): void {
		Scratch::remove( $this->sandbox );
	}

	/**
	 * Runs the script from the product's folder.
	 *
	 * @param array<int, string> $args Its arguments.
	 * @return array{code: int, out: string, err: string}
	 */
	private function copy( array $args ): array {
		return Scratch::copy_release( $this->repo, $args, $this->product );
	}

	/**
	 * Asserts that the script wrote the copy.
	 *
	 * @param array{code: int, out: string, err: string} $result What it did.
	 */
	private function assertCopied( array $result ): void {
		$this->assertSame( 0, $result['code'], "The copy is written:\n" . $result['out'] . $result['err'] );
	}

	/**
	 * Asserts that the script refused, with exit code 1 (Rob's answer 1).
	 *
	 * @param array{code: int, out: string, err: string} $result What it did.
	 * @param string                                     $why    What it refuses.
	 */
	private function assertRefused( array $result, string $why ): void {
		$this->assertSame( 1, $result['code'], "The script refuses $why, with exit code 1:\n" . $result['out'] . $result['err'] );
	}

	/**
	 * Asserts that a folder is exactly the copy of a tag: the release's files at the tag, byte for
	 * byte, the folders that hold them, and the manifest, and nothing else.
	 *
	 * @param string $folder The copy.
	 * @param string $tag    The tag.
	 */
	private function assertCopyOf( string $folder, string $tag ): void {
		$files = Scratch::release_files( $this->repo, $tag );
		$this->assertSame( Scratch::copy_tree( $files ), Scratch::tree( $folder ), 'The copy holds the release\'s files at ' . $tag . ', its manifest and nothing else.' );
		$this->assertSame( Scratch::manifest( $files ), (string) file_get_contents( $folder . '/' . Scratch::MANIFEST ), 'The manifest lists each other file once, as "<sha256>  <path>", in byte order of the path.' );
	}

	/**
	 * A version the loader accepts in each form decision 17 allows, each at an edge of it, as a tag.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function accepted_tags(): array {
		$named = array();
		foreach ( array( '0.0.0', '1.0.0', '1.4.0', '1.10.20', '1.4.0-alpha0', '1.4.0-beta2', '1.4.0-beta.2', '1.4.0-rc1', '1.4.0-rc.10', '0.9.9-beta.0' ) as $version ) {
			$named[ 'v' . $version ] = array( 'v' . $version );
		}
		return $named;
	}

	/**
	 * A release holds the PHP, the compiled stylesheet, the Sass source and the token files, with
	 * LICENSE, and nothing else; its copy is those files as git holds them at the tag, and a manifest
	 * of their hashes (brief MR-09, rules 1 and 4. Rob's answers 2, 3 and 4). Every tag of a form the
	 * loader accepts is taken (the rule carried from #17).
	 *
	 * @dataProvider accepted_tags
	 *
	 * @param string $tag The tag.
	 */
	public function test_a_copy_holds_the_release_parts_at_the_tag_and_a_manifest_and_nothing_else( string $tag ): void {
		Scratch::release( $this->repo, $tag );

		$this->assertCopied( $this->copy( array( $tag, 'mood-ring' ) ) );

		$this->assertCopyOf( $this->product . '/mood-ring', $tag );
	}

	/**
	 * What decides a release's contents is the list of parts, and not a prefix of a name: a tracked
	 * file beside a part, whose name starts like one, is not in the release, and neither is any file
	 * of the repository outside the parts, such as composer.json, README.md, scripts/ or tests/
	 * (brief MR-09, rule 1: "and nothing else").
	 */
	public function test_nothing_outside_the_parts_is_copied_however_it_is_named(): void {
		$beside = array( 'mood-ring.php.orig', 'LICENSE.md', 'src-old/Old.php', 'srcx', 'dist.css', 'distribution/x.css', 'scss-old/a.scss', 'tokens.json', 'docs/src/a.php', 'tests/dist/a.css', 'vendor-src/a.php', 'composer.json', 'VERSION' );
		foreach ( $beside as $path ) {
			if ( ! is_dir( dirname( $this->repo . '/' . $path ) ) ) {
				mkdir( dirname( $this->repo . '/' . $path ), 0777, true );
			}
			file_put_contents( $this->repo . '/' . $path, "beside\n" );
		}
		Scratch::git( $this->repo, array( 'add', '-f', '--', ...$beside ) );
		Scratch::release( $this->repo, 'v1.4.0' );

		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );

		$tree = Scratch::tree( $this->product . '/mood-ring' );
		foreach ( array_keys( $tree ) as $path ) {
			$this->assertTrue( Scratch::in_release( $path ) || Scratch::MANIFEST === $path || in_array( $path, Scratch::FOLDERS, true ) || 'dir' === $tree[ $path ], $path . ' is not a release part.' );
		}
		$this->assertCopyOf( $this->product . '/mood-ring', 'v1.4.0' );
		$this->assertContains( 'LICENSE', array_keys( $tree ), 'LICENSE is in the release (Rob\'s answer 4).' );
		foreach ( Scratch::FOLDERS as $folder ) {
			$this->assertSame( 'dir', $tree[ $folder ] ?? null, $folder . '/ is in the release.' );
		}
	}

	/**
	 * Only the files git tracks at the tag are copied. An ignored file in a part, such as a
	 * .DS_Store in src/ or a node_modules/ folder in scss/, leaves the checkout clean and is never
	 * copied (Rob's answer 2, "Added").
	 */
	public function test_an_ignored_file_inside_a_part_is_never_copied(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		file_put_contents( $this->repo . '/src/.DS_Store', 'finder' );
		file_put_contents( $this->repo . '/dist/.DS_Store', 'finder' );
		mkdir( $this->repo . '/scss/node_modules' );
		file_put_contents( $this->repo . '/scss/node_modules/x.scss', 'a {}' );
		file_put_contents( $this->repo . '/debug.log', 'log' );
		$this->assertSame( '', Scratch::git( $this->repo, array( 'status', '--porcelain' ) ), 'The ignored files leave the checkout clean.' );

		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );

		$this->assertCopyOf( $this->product . '/mood-ring', 'v1.4.0' );
	}

	/**
	 * The manifest is in sha256sum's format, as Capstan's is, so that a product can check its copy
	 * with sha256sum or shasum alone (Rob's question and answer 3).
	 */
	public function test_the_manifest_checks_with_sha256sum(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );

		$tool = '' !== trim( (string) shell_exec( 'command -v sha256sum 2>/dev/null' ) ) ? array( 'sha256sum', '-c', '--strict', Scratch::MANIFEST ) : array( 'shasum', '-a', '256', '-c', Scratch::MANIFEST );
		$run  = Scratch::run( $tool, $this->product . '/mood-ring' );

		$this->assertSame( 0, $run['code'], $run['out'] . $run['err'] );
		$this->assertSame( count( Scratch::release_files( $this->repo, 'v1.4.0' ) ), substr_count( $run['out'], ': OK' ) );
	}

	/**
	 * Manifest lines are sorted in byte order of the path, whatever the locale, so that "-", "." and
	 * "/" and capitals sort as sha256sum's users expect (pull request 46: "plain string order").
	 */
	public function test_the_manifest_is_in_byte_order_of_the_path(): void {
		foreach ( array( 'scss/a-b.scss', 'scss/a.scss', 'scss/a/b.scss', 'scss/B.scss', 'scss/_c.scss', 'scss/Z/a.scss', 'scss/ä.scss' ) as $path ) {
			if ( ! is_dir( dirname( $this->repo . '/' . $path ) ) ) {
				mkdir( dirname( $this->repo . '/' . $path ), 0777, true );
			}
			file_put_contents( $this->repo . '/' . $path, '// ' . $path . "\n" );
		}
		Scratch::release( $this->repo, 'v1.4.0' );

		$run = Scratch::run( array( 'node', $this->repo . '/scripts/copy-release.mjs', 'v1.4.0', 'mood-ring' ), $this->product, array( 'LC_ALL' => 'en_US.UTF-8' ) );

		$this->assertCopied( $run );
		$this->assertCopyOf( $this->product . '/mood-ring', 'v1.4.0' );
	}

	/**
	 * A copy carries no VERSION file and no other statement of its version: the Version header of
	 * its own mood-ring.php is the one place, and nothing else in the copy names the version
	 * (brief MR-09, rule 2. Rob's answer 3).
	 */
	public function test_a_copy_states_its_version_only_in_the_header_of_mood_ring_php(): void {
		Scratch::release( $this->repo, 'v1.97.89' );

		$this->assertCopied( $this->copy( array( 'v1.97.89', 'mood-ring' ) ) );

		$folder = $this->product . '/mood-ring';
		$naming = array();
		foreach ( Scratch::tree( $folder ) as $path => $kind ) {
			if ( 'dir' !== $kind && str_contains( (string) file_get_contents( $folder . '/' . $path ), '1.97.89' ) ) {
				$naming[] = $path;
			}
		}
		$this->assertSame( array( 'mood-ring.php' ), $naming, 'Only mood-ring.php names the version.' );
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Version:\s*1\.97\.89\s*$/m', (string) file_get_contents( $folder . '/mood-ring.php' ) );
	}

	/**
	 * This repository states its version only in the header: package.json, its lock file and
	 * composer.json state none, and no VERSION file is tracked (brief MR-09, rule 2. Rob's answer 2,
	 * "Added").
	 */
	public function test_the_repository_states_its_version_only_in_the_header(): void {
		$root = Scratch::root();
		foreach ( array( 'package.json', 'composer.json' ) as $file ) {
			$data = json_decode( (string) file_get_contents( $root . '/' . $file ), true );
			$this->assertIsArray( $data );
			$this->assertArrayNotHasKey( 'version', $data, $file . ' states no version.' );
		}
		$lock = json_decode( (string) file_get_contents( $root . '/package-lock.json' ), true );
		$this->assertIsArray( $lock );
		$this->assertArrayNotHasKey( 'version', $lock, 'package-lock.json states no version.' );
		$this->assertArrayNotHasKey( 'version', $lock['packages'][''] ?? array(), 'package-lock.json states no version for the root package.' );
		$tracked = explode( "\0", Scratch::git( $root, array( 'ls-files', '-z' ) ) );
		$this->assertSame( array(), array_values( array_filter( $tracked, static fn ( string $p ): bool => 1 === preg_match( '#(^|/)VERSION(\.\w+)?$#i', $p ) ) ), 'No VERSION file is tracked.' );
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Version:[ \t]*\S/m', (string) file_get_contents( $root . '/mood-ring.php' ), 'mood-ring.php states the version.' );
	}

	/**
	 * Versions the loader accepts, for the test that runs it on a copy.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function loaded_tags(): array {
		return array(
			'v0.0.0'        => array( 'v0.0.0' ),
			'v1.2.0-beta.1' => array( 'v1.2.0-beta.1' ),
			'v1.10.3-rc2'   => array( 'v1.10.3-rc2' ),
		);
	}

	/**
	 * The loader runs on the copy the script made: alone on a site, the copy is chosen, the signal
	 * fires once, nothing is reported, its classes come from the copy, and the stylesheet it
	 * registers carries the tag's version, read from the header (the rule carried from #17. Brief
	 * MR-09, rules 2 and 5. Spec, How it loads).
	 *
	 * @dataProvider loaded_tags
	 *
	 * @param string $tag The tag.
	 */
	public function test_the_loader_runs_the_copy_the_script_made_at_the_tags_version( string $tag ): void {
		Scratch::release( $this->repo, $tag );
		$this->assertCopied( $this->copy( array( $tag, 'mood-ring' ) ) );
		$folder = (string) realpath( $this->product . '/mood-ring' );

		$result = Scratch::load( $folder );

		$this->assertSame( array(), $result['errors'], 'The request raised no error.' );
		$this->assertSame( array(), $result['reports'], 'Nothing is reported.' );
		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0, 'The signal fires once.' );
		$this->assertNotSame( array(), $result['classes'] );
		foreach ( $result['classes'] as $class => $file ) {
			$this->assertStringStartsWith( $folder . '/', (string) realpath( (string) $file ), $class . ' comes from the copy.' );
		}
		$this->assertSame( array( 'mood-ring-1' ), array_column( $result['registered'], 0 ) );
		$this->assertSame( substr( $tag, 1 ), $result['registered'][0][2], 'The stylesheet carries the version the header states.' );
	}

	/**
	 * No product loads Mood Ring through Composer at run time: a copy holds no Composer file and no
	 * vendor/ folder, none of its PHP reads an autoloader from vendor/, and the copy loads with no
	 * autoloader of Composer's registered (brief MR-09, rule 5. Spec, Distribution).
	 */
	public function test_a_copy_needs_no_composer(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
		$folder = (string) realpath( $this->product . '/mood-ring' );

		foreach ( Scratch::tree( $folder ) as $path => $kind ) {
			$this->assertDoesNotMatchRegularExpression( '#(^|/)(composer\.(json|lock)|vendor|autoload\.php|installed\.(json|php))$#i', $path, 'A copy holds nothing Composer installs or reads.' );
			if ( str_ends_with( $path, '.php' ) ) {
				$this->assertDoesNotMatchRegularExpression( '#vendor/|ComposerAutoloader|Composer\\\\#', (string) file_get_contents( $folder . '/' . $path ), $path . ' reads nothing of Composer\'s.' );
			}
			unset( $kind );
		}
		$result = Scratch::load( $folder );
		$this->assertSame( 1, $result['did']['mood_ring_1_loaded'] ?? 0, 'The copy loads on its own.' );
		$this->assertSame( array(), $result['reports'] );
		foreach ( (array) $result['included'] as $file ) {
			$this->assertStringNotContainsString( '/vendor/', (string) $file, 'Nothing is read from a vendor/ folder.' );
		}
	}

	/**
	 * The tags the script refuses, each made in the scratch checkout with a header that matches it,
	 * so that the refusal can only be for the tag's form: a tag without its v, one with the v
	 * written otherwise, and versions the loader refuses (Rob's answer 2. Decision 17. The rule
	 * carried from #17).
	 *
	 * @return array<string, array{0: string, 1: string}> Tag, and the header its commit states.
	 */
	public static function refused_tags(): array {
		$tags  = array(
			'1.4.0'           => '1.4.0',
			'V1.4.0'          => '1.4.0',
			'vv1.4.0'         => '1.4.0',
			'version1.4.0'    => '1.4.0',
			'v-1.4.0'         => '1.4.0',
			'release-v1.4.0'  => '1.4.0',
			'v1.4.0-x'        => '1.4.0-x',
			'v2.0.0'          => '2.0.0',
			'v10.0.0'         => '10.0.0',
			'v1.02.0'         => '1.02.0',
			'v01.4.0'         => '01.4.0',
			'v1.4.00'         => '1.4.00',
			'v1.4'            => '1.4',
			'v1.4.0.1'        => '1.4.0.1',
			'v1.4.0-beta'     => '1.4.0-beta',
			'v1.4.0-beta02'   => '1.4.0-beta02',
			'v1.4.0-beta.02'  => '1.4.0-beta.02',
			'v1.4.0-dev'      => '1.4.0-dev',
			'v1.4.0-dev1'     => '1.4.0-dev1',
			'v1.4.0-Beta1'    => '1.4.0-Beta1',
			'v1.4.0-rc-1'     => '1.4.0-rc-1',
			'v1.4.0beta1'     => '1.4.0beta1',
			'v1.4.0+build.5'  => '1.4.0+build.5',
			'v1.4.0_beta1'    => '1.4.0_beta1',
			'v1.4.0-beta1.0'  => '1.4.0-beta1.0',
			'v0.1.0-dev'      => '0.1.0-dev',
			'v1.4.0-beta1-rc' => '1.4.0-beta1-rc',
		);
		$named = array();
		foreach ( $tags as $tag => $header ) {
			$named[ $tag ] = array( (string) $tag, $header );
		}
		return $named;
	}

	/**
	 * Any tag that is not v followed by a version the loader accepts is refused, before anything is
	 * written: the product's folder is not even made (Rob's answer 2. The rule carried from #17).
	 *
	 * @dataProvider refused_tags
	 *
	 * @param string $tag    The tag.
	 * @param string $header The header at the tagged commit.
	 */
	public function test_a_tag_of_any_other_form_is_refused_before_anything_is_written( string $tag, string $header ): void {
		Scratch::release( $this->repo, $tag, $header );

		$this->assertRefused( $this->copy( array( $tag, 'mood-ring' ) ), 'the tag ' . $tag );

		$this->assertSame( array(), Scratch::tree( $this->product ), 'Nothing is written.' );
	}

	/**
	 * A tag the checkout does not have is refused, before anything is written.
	 */
	public function test_a_tag_the_checkout_lacks_is_refused(): void {
		Scratch::release( $this->repo, 'v1.4.0' );

		$this->assertRefused( $this->copy( array( 'v1.4.1', 'mood-ring' ) ), 'a tag the checkout lacks' );
		$this->assertRefused( $this->copy( array( 'v1.4.0-beta.1', 'mood-ring' ) ), 'a tag the checkout lacks' );

		$this->assertSame( array(), Scratch::tree( $this->product ) );
	}

	/**
	 * A branch is not a tag: a branch named v1.4.0 at a commit whose header says 1.4.0 is refused
	 * (Rob's answer 2: "a clean copy of the tag").
	 */
	public function test_a_branch_named_like_a_tag_is_not_a_tag(): void {
		Scratch::set_header( $this->repo, '1.4.0' );
		Scratch::commit( $this->repo );
		Scratch::git( $this->repo, array( 'checkout', '-q', '-b', 'v1.4.0' ) );

		$this->assertRefused( $this->copy( array( 'v1.4.0', 'mood-ring' ) ), 'a branch' );
		$this->assertSame( array(), Scratch::tree( $this->product ) );
	}

	/**
	 * A tag's version and the header at the tagged commit that differ, as text: each pair is
	 * refused (Rob's answer 2).
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function mismatched_headers(): array {
		return array(
			'a later patch'               => array( 'v1.4.0', '1.4.1' ),
			'an earlier minor'            => array( 'v1.4.0', '1.3.0' ),
			'a label the tag lacks'       => array( 'v1.4.0', '1.4.0-beta.1' ),
			'no label where the tag has'  => array( 'v1.4.0-beta.1', '1.4.0' ),
			'the label written otherwise' => array( 'v1.4.0-beta.1', '1.4.0-beta1' ),
			'the header longer'           => array( 'v1.4.0', '1.4.0.1' ),
			'the header with the v'       => array( 'v1.4.0', 'v1.4.0' ),
			'no header'                   => array( 'v1.4.0', null ),
			'an empty header'             => array( 'v1.4.0', '' ),
		);
	}

	/**
	 * The version in the tag must equal the Version header of mood-ring.php at the tagged commit, or
	 * the script refuses before writing anything: the header stays the one place the version is
	 * stated, and the script never rewrites it (brief MR-09, rule 2. Rob's answer 2).
	 *
	 * @dataProvider mismatched_headers
	 *
	 * @param string      $tag    The tag.
	 * @param string|null $header The header at the tagged commit, or null for none.
	 */
	public function test_a_tag_whose_version_differs_from_the_header_is_refused( string $tag, ?string $header ): void {
		if ( null === $header ) {
			Scratch::set_header( $this->repo, null );
			Scratch::commit( $this->repo );
			Scratch::git( $this->repo, array( 'tag', '-a', '-m', $tag, $tag ) );
		} else {
			Scratch::release( $this->repo, $tag, $header );
		}

		$this->assertRefused( $this->copy( array( $tag, 'mood-ring' ) ), 'a tag whose version is not the header\'s' );

		$this->assertSame( array(), Scratch::tree( $this->product ) );
	}

	/**
	 * The header is read as WordPress's get_file_data() reads it, so as the loader reads it: white
	 * space around the version is not part of it, nor is a closing "*\/", and only the first Version
	 * line counts (pull request 46, refusal 7. Spec, How it loads, step 1).
	 */
	public function test_the_header_is_read_as_wordpress_reads_it(): void {
		$entry = $this->repo . '/mood-ring.php';
		$text  = (string) file_get_contents( $entry );
		$text  = (string) preg_replace( '/^(\s*\*\s*)Version:.*$/m', "\${1}Version: \t 1.4.0 \t", $text, 1 );
		$text  = (string) preg_replace( '/^(\s*\*\/)/m', " * Version: 9.9.9\n\${1}", $text, 1 );
		file_put_contents( $entry, $text );
		Scratch::commit( $this->repo );
		Scratch::git( $this->repo, array( 'tag', '-a', '-m', 'v1.4.0', 'v1.4.0' ) );
		Scratch::git( $this->repo, array( 'tag', '-a', '-m', 'v1.9.9', 'v1.9.9' ) );

		$this->assertRefused( $this->copy( array( 'v1.9.9', 'mood-ring' ) ), 'a version from a second Version line' );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );

		$this->assertCopyOf( $this->product . '/mood-ring', 'v1.4.0' );
		$this->assertSame( '1.4.0', Scratch::load( (string) realpath( $this->product . '/mood-ring' ) )['registered'][0][2] ?? null, 'The loader reads the same version.' );
	}

	/**
	 * What fills the header before the Version line: plain text, characters of two bytes in UTF-8,
	 * and bytes that are not UTF-8. A header may hold any of them, such as a name with an accent.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function fillings(): array {
		return array(
			'ASCII'                    => array( '-' ),
			'two-byte characters'      => array( "\u{e9}" ),
			'bytes that are not UTF-8' => array( "\xff" ),
		);
	}

	/**
	 * WordPress's get_file_data() reads the first 8 KB of a file, counted in bytes, and no more. A
	 * Version line that ends at byte 8192 is read whole; one byte later, the loader reads a version cut
	 * short, so the script refuses the tag, whatever the bytes before the line are (spec, How it loads,
	 * step 1. The rule carried from #17: a copy carries only a version the loader accepts).
	 *
	 * @dataProvider fillings
	 *
	 * @param string $filling What fills the header before the Version line.
	 */
	public function test_the_header_is_read_from_the_first_8192_bytes_only( string $filling ): void {
		$entry = $this->repo . '/mood-ring.php';
		$text  = (string) file_get_contents( $entry );
		$this->assertSame( 1, preg_match( '/^[ \t]*\*[ \t]*Version:.*$/m', $text, $m, PREG_OFFSET_CAPTURE ) );
		$line  = ' * Version: 1.4.0';
		$start = (int) ( $m[0][1] ?? 0 );
		$old   = strlen( $m[0][0] ?? '' );
		$fill  = static function ( int $end ) use ( $text, $start, $line, $old, $filling ): string {
			$before = substr( $text, 0, $start );
			$need   = $end - strlen( $before ) - strlen( $line ) - 3;
			$pad    = str_repeat( $filling, intdiv( $need, strlen( $filling ) ) ) . str_repeat( '-', $need % strlen( $filling ) );
			return $before . ' *' . $pad . "\n" . $line . substr( $text, $start + $old );
		};
		// What get_file_data() reads, as WordPress 6.6 writes it: 8 KB, and the first Version line.
		$wordpress = static function ( string $file ): string {
			preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*Version:(.*)$/mi', str_replace( "\r", "\n", substr( $file, 0, 8192 ) ), $found );
			return trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $found[1] ?? '' ) );
		};

		$at = $fill( 8192 );
		$this->assertSame( 8192, strpos( $at, $line ) + strlen( $line ), 'The line ends at byte 8192.' );
		$this->assertSame( '1.4.0', $wordpress( $at ) );
		file_put_contents( $entry, $at );
		Scratch::commit( $this->repo );
		Scratch::git( $this->repo, array( 'tag', '-a', '-m', 'v1.4.0', 'v1.4.0' ) );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
		$this->assertSame( '1.4.0', Scratch::load( (string) realpath( $this->product . '/mood-ring' ) )['registered'][0][2] ?? null, 'The loader reads the version whole.' );

		$past = $fill( 8193 );
		$this->assertSame( 8193, strpos( $past, $line ) + strlen( $line ), 'The line ends at byte 8193.' );
		$this->assertSame( '1.4.', $wordpress( $past ), 'WordPress reads the version cut short.' );
		file_put_contents( $entry, $past );
		Scratch::commit( $this->repo );
		Scratch::git( $this->repo, array( 'tag', '-a', '-m', 'v1.4.1', 'v1.4.1' ) );
		Scratch::git( $this->repo, array( 'tag', '-a', '-f', '-m', 'v1.4.0', 'v1.4.0' ) );
		$fresh = $this->product . '/fresh';
		$this->assertRefused( Scratch::copy_release( $this->repo, array( 'v1.4.0', 'fresh' ), $this->product ), 'a version the loader reads as 1.4.' );
		$this->assertFileDoesNotExist( $fresh );
	}

	/**
	 * See Scratch::header_forms().
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function header_forms(): array {
		return Scratch::header_forms();
	}

	/**
	 * The script takes tag v1.4.0 when WordPress's get_file_data() reads 1.4.0 from the header on
	 * every PHP the loader runs on, and refuses it whenever WordPress reads anything else on any of
	 * them: the white space around the version is PHP's, the file is matched byte by byte, and a CR
	 * is a line break (pull request 46, "Defect found by the tests" and refusal 7. Spec, How it
	 * loads, step 1. The rule carried from #17: a copy carries only a version the loader accepts,
	 * and PHP 8.1 is the floor). Where the copy is written, the loader runs it at 1.4.0.
	 *
	 * @dataProvider header_forms
	 *
	 * @param string $lines What takes the Version line's place.
	 * @param string $reads What WordPress reads from it on PHP 8.1 to 8.5.
	 * @param string $php86 What it reads on PHP 8.6, whose trim() also takes a form feed.
	 */
	public function test_the_tag_is_taken_exactly_when_wordpress_reads_its_version_from_the_header_on_every_php( string $lines, string $reads, string $php86 ): void {
		Scratch::set_header_lines( $this->repo, $lines );
		$file = (string) file_get_contents( $this->repo . '/mood-ring.php' );
		$this->assertSame( $reads, Scratch::wordpress_version( $file ), 'What WordPress reads from this form on PHP 8.1 to 8.5.' );
		$this->assertSame( $php86, Scratch::wordpress_version( $file, true ), 'What WordPress reads from this form on PHP 8.6.' );
		Scratch::commit( $this->repo );
		Scratch::git( $this->repo, array( 'tag', '-a', '-m', 'v1.4.0', 'v1.4.0' ) );

		$result = $this->copy( array( 'v1.4.0', 'mood-ring' ) );

		if ( '1.4.0' !== $reads || '1.4.0' !== $php86 ) {
			$this->assertRefused( $result, 'a tag whose version WordPress does not read from the header on every PHP' );
			$this->assertSame( array(), Scratch::tree( $this->product ) );
			return;
		}
		$this->assertCopied( $result );
		$this->assertCopyOf( $this->product . '/mood-ring', 'v1.4.0' );
		$this->assertSame( '1.4.0', Scratch::load( (string) realpath( $this->product . '/mood-ring' ) )['registered'][0][2] ?? null, 'The loader reads the same version.' );
	}

	/**
	 * The header is cut at byte 8192 even inside a character: a Version line whose last byte is the
	 * first of a two-byte character is read with that byte, and refused; one that ends at byte
	 * 8192 just before a no-break space is read without it, and taken (pull request 46, "Defect
	 * found by the tests").
	 */
	public function test_the_header_is_cut_between_bytes_not_between_characters(): void {
		$entry              = $this->repo . '/mood-ring.php';
		$text               = (string) file_get_contents( $entry );
		[ $start, $length ] = Scratch::version_line( $text );
		$rest               = substr( $text, $start + $length );
		// The header filled with two-byte characters, so that the line holding $value starts where $end puts it.
		$fill = static function ( string $value, int $end ) use ( $text, $start, $rest ): string {
			$before = substr( $text, 0, $start );
			$line   = ' * Version: ' . $value;
			$need   = $end - strlen( $before ) - strlen( $line ) - 3;
			return $before . ' *' . str_repeat( "\u{e9}", intdiv( $need, 2 ) ) . str_repeat( '-', $need % 2 ) . "\n" . $line . $rest;
		};

		$split = $fill( "1.4.0\u{e9}", 8193 );
		$this->assertSame( "1.4.0\u{e9}\n", substr( $split, 8186, 8 ), 'The character takes bytes 8192 and 8193.' );
		$this->assertSame( "1.4.0\xC3", Scratch::wordpress_version( $split ), 'WordPress reads the first byte of the character.' );
		file_put_contents( $entry, $split );
		Scratch::commit( $this->repo );
		Scratch::git( $this->repo, array( 'tag', '-a', '-m', 'v1.4.0', 'v1.4.0' ) );
		$this->assertRefused( $this->copy( array( 'v1.4.0', 'split' ) ), 'a version WordPress reads with half a character' );
		$this->assertSame( array(), Scratch::tree( $this->product ) );

		$cut = $fill( "1.4.0\u{a0}", 8194 );
		$this->assertSame( '1.4.0', Scratch::wordpress_version( $cut ), 'WordPress reads the version without the space.' );
		$this->assertSame( "1.4.0\u{a0}\n", substr( $cut, 8187, 8 ), 'The version ends at byte 8192, and the space takes bytes 8193 and 8194.' );
		file_put_contents( $entry, $cut );
		Scratch::commit( $this->repo );
		Scratch::git( $this->repo, array( 'tag', '-a', '-f', '-m', 'v1.4.0', 'v1.4.0' ) );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
		$this->assertCopyOf( $this->product . '/mood-ring', 'v1.4.0' );
	}

	/**
	 * A refusal shows the version the header states as it is written, in UTF-8, though the header is
	 * matched byte by byte (pull request 46, "Defect found by the tests": what it finds is given back
	 * as UTF-8, so a message shows it as written).
	 */
	public function test_a_refusal_shows_the_headers_version_as_written(): void {
		Scratch::release( $this->repo, 'v1.4.0', "1.4.0-b\u{ea}ta" );

		$result = $this->copy( array( 'v1.4.0', 'mood-ring' ) );

		$this->assertRefused( $result, 'a header that differs' );
		$this->assertStringContainsString( "1.4.0-b\u{ea}ta", $result['out'] . $result['err'] );
	}

	/**
	 * A tracked link or submodule in a release part cannot be copied as a plain file, and the script
	 * refuses it before writing anything (pull request 46, refusal 5).
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function not_plain_at_the_tag(): array {
		return array(
			'a link'      => array( 'link' ),
			'a submodule' => array( 'submodule' ),
		);
	}

	/**
	 * See not_plain_at_the_tag().
	 *
	 * @dataProvider not_plain_at_the_tag
	 *
	 * @param string $kind What is tracked.
	 */
	public function test_a_tracked_link_or_submodule_in_a_part_is_refused( string $kind ): void {
		if ( 'link' === $kind ) {
			symlink( 'boot.php', $this->repo . '/src/linked.php' );
			Scratch::git( $this->repo, array( 'add', 'src/linked.php' ) );
		} else {
			$commit = trim( Scratch::git( $this->repo, array( 'rev-parse', 'HEAD' ) ) );
			Scratch::git( $this->repo, array( 'update-index', '--add', '--cacheinfo', '160000,' . $commit . ',tokens/sub' ) );
			// An unpopulated submodule is an empty folder, which leaves the checkout clean.
			mkdir( $this->repo . '/tokens/sub' );
		}
		Scratch::release( $this->repo, 'v1.4.0' );
		$this->assertStringContainsString( 'link' === $kind ? '120000' : '160000', Scratch::git( $this->repo, array( 'ls-tree', '-r', 'v1.4.0' ) ), 'The tag tracks the ' . $kind . '.' );
		$this->assertSame( '', Scratch::git( $this->repo, array( 'status', '--porcelain' ) ), 'The checkout is clean.' );

		$this->assertRefused( $this->copy( array( 'v1.4.0', 'mood-ring' ) ), $kind );

		$this->assertSame( array(), Scratch::tree( $this->product ) );
	}

	/**
	 * A release holds every part: a tag at which one of them has no file is refused, before anything
	 * is written (brief MR-09, rule 1. Pull request 46, refusal 6).
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function parts(): array {
		$named = array();
		foreach ( array_merge( Scratch::TOP_FILES, Scratch::FOLDERS ) as $part ) {
			if ( 'mood-ring.php' !== $part ) {
				$named[ $part ] = array( $part );
			}
		}
		return $named;
	}

	/**
	 * See parts().
	 *
	 * @dataProvider parts
	 *
	 * @param string $part The part removed.
	 */
	public function test_a_tag_that_lacks_a_part_is_refused( string $part ): void {
		Scratch::git( $this->repo, array( 'rm', '-r', '-q', $part ) );
		Scratch::release( $this->repo, 'v1.4.0' );

		$this->assertRefused( $this->copy( array( 'v1.4.0', 'mood-ring' ) ), 'a tag without ' . $part );

		$this->assertSame( array(), Scratch::tree( $this->product ) );
	}

	/**
	 * Both kinds of tag are taken: an annotated tag, whose object is not the commit, and a
	 * lightweight one. A checkout at the tag, detached or on a branch, is a clean copy of it (Rob's
	 * answer 2).
	 */
	public function test_an_annotated_or_a_lightweight_tag_is_taken_detached_or_on_a_branch(): void {
		Scratch::release( $this->repo, 'v1.4.0', null, true );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'on-branch' ) ) );
		Scratch::git( $this->repo, array( 'checkout', '-q', 'v1.4.0' ) );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'detached' ) ) );
		Scratch::git( $this->repo, array( 'checkout', '-q', 'main' ) );

		Scratch::release( $this->repo, 'v1.5.0', null, false );
		$this->assertCopied( $this->copy( array( 'v1.5.0', 'light' ) ) );

		$this->assertCopyOf( $this->product . '/on-branch', 'v1.4.0' );
		$this->assertCopyOf( $this->product . '/detached', 'v1.4.0' );
		$this->assertCopyOf( $this->product . '/light', 'v1.5.0' );
	}

	/**
	 * Ways a checkout is not a clean copy of its tag. Each changes the checkout after the tag.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unclean(): array {
		return array(
			'a commit after the tag'           => array( 'commit' ),
			'HEAD at an earlier commit'        => array( 'earlier' ),
			'a changed file in a part'         => array( 'changed-part' ),
			'a changed file outside the parts' => array( 'changed-other' ),
			'a staged change'                  => array( 'staged' ),
			'a deleted file'                   => array( 'deleted' ),
			'an untracked file in a part'      => array( 'untracked-part' ),
			'an untracked file at the top'     => array( 'untracked-top' ),
			'a changed mode'                   => array( 'mode' ),
		);
	}

	/**
	 * The script refuses a checkout that is not a clean copy of the tag it was asked for: HEAD is
	 * the tagged commit and `git status --porcelain` shows nothing, untracked files included. It
	 * refuses before writing anything, and an earlier copy in the folder is left as it was (brief
	 * MR-09, rule 3. Rob's answer 2).
	 *
	 * @dataProvider unclean
	 *
	 * @param string $how How the checkout differs.
	 */
	public function test_a_checkout_that_is_not_a_clean_copy_of_the_tag_is_refused( string $how ): void {
		Scratch::release( $this->repo, 'v1.3.0' );
		$this->assertCopied( $this->copy( array( 'v1.3.0', 'mood-ring' ) ) );
		$before = Scratch::tree( $this->product );
		Scratch::release( $this->repo, 'v1.4.0' );

		switch ( $how ) {
			case 'commit':
				file_put_contents( $this->repo . '/src/Later.php', "<?php\n" );
				Scratch::commit( $this->repo );
				break;
			case 'earlier':
				Scratch::git( $this->repo, array( 'checkout', '-q', 'v1.4.0~1' ) );
				break;
			case 'changed-part':
				file_put_contents( $this->repo . '/dist/mood-ring.css', "/* edited */\n", FILE_APPEND );
				break;
			case 'changed-other':
				file_put_contents( $this->repo . '/README.md', "edited\n", FILE_APPEND );
				break;
			case 'staged':
				file_put_contents( $this->repo . '/tokens/new.json', "{}\n" );
				Scratch::git( $this->repo, array( 'add', 'tokens/new.json' ) );
				break;
			case 'deleted':
				unlink( $this->repo . '/LICENSE' );
				break;
			case 'untracked-part':
				file_put_contents( $this->repo . '/src/Untracked.php', "<?php\n" );
				break;
			case 'untracked-top':
				file_put_contents( $this->repo . '/notes.txt', "notes\n" );
				break;
			case 'mode':
				chmod( $this->repo . '/src/boot.php', 0755 );
				break;
		}

		$this->assertRefused( $this->copy( array( 'v1.4.0', 'mood-ring' ) ), 'a checkout that is not a clean copy of v1.4.0' );

		$this->assertSame( $before, Scratch::tree( $this->product ), 'The earlier copy is left as it was.' );
		$this->assertRefused( $this->copy( array( 'v1.4.0', 'other' ) ), 'it again' );
		$this->assertFileDoesNotExist( $this->product . '/other' );
	}

	/**
	 * The script copies from the checkout it sits in, which must be the top of a git checkout: not
	 * from the folder it is run from, and not from a git repository that merely contains it (pull
	 * request 46, refusal 2).
	 */
	public function test_the_script_reads_only_the_checkout_it_sits_at_the_top_of(): void {
		Scratch::release( $this->repo, 'v1.5.0' );

		// Run from inside another checkout, which has a different tag: the script's own is used.
		$other = Scratch::checkout( $this->sandbox . '/other' );
		Scratch::release( $other, 'v1.4.0' );
		$this->assertRefused( Scratch::copy_release( $this->repo, array( 'v1.4.0', $this->product . '/a' ), $other ), 'a tag only the folder it runs from has' );
		$this->assertCopied( Scratch::copy_release( $this->repo, array( 'v1.5.0', $this->product . '/b' ), $other ) );
		$this->assertCopyOf( $this->product . '/b', 'v1.5.0' );

		// The same files, not a checkout at all.
		$plain = $this->sandbox . '/plain';
		exec( 'cp -R ' . escapeshellarg( $this->repo ) . ' ' . escapeshellarg( $plain ) . ' && rm -rf ' . escapeshellarg( $plain . '/.git' ) );
		$this->assertRefused( Scratch::copy_release( $plain, array( 'v1.5.0', $this->product . '/c' ), $this->product ), 'a folder that is not a checkout' );

		// The same files inside an outer checkout, committed and tagged there.
		$outer = $this->sandbox . '/outer';
		mkdir( $outer );
		exec( 'cp -R ' . escapeshellarg( $plain ) . ' ' . escapeshellarg( $outer . '/inner' ) );
		Scratch::git( $outer, array( 'init', '-q' ) );
		Scratch::commit( $outer );
		Scratch::git( $outer, array( 'tag', '-a', '-m', 'v1.5.0', 'v1.5.0' ) );
		$this->assertSame( '', Scratch::git( $outer, array( 'status', '--porcelain' ) ) );
		$this->assertRefused( Scratch::copy_release( $outer . '/inner', array( 'v1.5.0', $this->product . '/d' ), $this->product ), 'a folder below the top of a checkout' );

		// The scripts in a folder below the top of a checkout that is itself a clean copy of the tag,
		// so that nothing but the place the script sits can refuse it.
		$nested = Scratch::checkout( $this->sandbox . '/nested' );
		exec( 'mkdir -p ' . escapeshellarg( $nested . '/sub' ) . ' && cp -R ' . escapeshellarg( $nested . '/scripts' ) . ' ' . escapeshellarg( $nested . '/sub/scripts' ) );
		Scratch::release( $nested, 'v1.5.0' );
		$this->assertSame( '', Scratch::git( $nested, array( 'status', '--porcelain' ) ) );
		$this->assertCopied( Scratch::copy_release( $nested, array( 'v1.5.0', $this->product . '/e' ), $this->product ) );
		$this->assertRefused( Scratch::copy_release( $nested . '/sub', array( 'v1.5.0', $this->product . '/f' ), $this->product ), 'scripts below the top of a checkout of the tag' );

		foreach ( array( 'a', 'c', 'd', 'f' ) as $name ) {
			$this->assertFileDoesNotExist( $this->product . '/' . $name );
		}
	}

	/**
	 * Both arguments are required. Any other number of arguments exits with 2, and writes nothing
	 * (Rob's answer 1).
	 *
	 * @return array<string, array{0: list<string>}>
	 */
	public static function wrong_arguments(): array {
		return array(
			'none'  => array( array() ),
			'one'   => array( array( 'v1.4.0' ) ),
			'three' => array( array( 'v1.4.0', 'mood-ring', 'extra' ) ),
		);
	}

	/**
	 * See wrong_arguments().
	 *
	 * @dataProvider wrong_arguments
	 *
	 * @param array<int, string> $args The arguments.
	 */
	public function test_any_other_number_of_arguments_exits_with_2( array $args ): void {
		Scratch::release( $this->repo, 'v1.4.0' );

		$result = $this->copy( $args );

		$this->assertSame( 2, $result['code'], $result['out'] . $result['err'] );
		$this->assertSame( array(), Scratch::tree( $this->product ) );
	}

	/**
	 * An empty folder is never in the way, and the script writes into it (Rob's answers 3 and 7).
	 * An empty folder inside it is left in place.
	 */
	public function test_an_empty_folder_is_taken_and_an_empty_folder_inside_it_is_left(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		mkdir( $this->product . '/mood-ring/keep/deeper', 0777, true );

		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );

		$expected = Scratch::copy_tree( Scratch::release_files( $this->repo, 'v1.4.0' ) ) + array(
			'keep'        => 'dir',
			'keep/deeper' => 'dir',
		);
		ksort( $expected, SORT_STRING );
		$this->assertSame( $expected, Scratch::tree( $this->product . '/mood-ring' ) );
	}

	/**
	 * Copying a newer release over an earlier copy leaves exactly the newer copy: a file the newer
	 * release lacks is removed, and so is the folder its removal leaves empty; a changed file is
	 * replaced; a listed file edited by hand is replaced; an empty folder that was there before is
	 * left (Rob's answers 3 and 7).
	 */
	public function test_copying_over_an_earlier_copy_leaves_exactly_the_new_release(): void {
		mkdir( $this->repo . '/scss/old/deeper', 0777, true );
		file_put_contents( $this->repo . '/scss/old/deeper/gone.scss', "// gone\n" );
		file_put_contents( $this->repo . '/tokens/gone.json', "{}\n" );
		Scratch::release( $this->repo, 'v1.4.0' );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
		mkdir( $this->product . '/mood-ring/src/empty' );
		file_put_contents( $this->product . '/mood-ring/src/boot.php', "<?php // edited by hand\n" );

		unlink( $this->repo . '/scss/old/deeper/gone.scss' );
		unlink( $this->repo . '/tokens/gone.json' );
		file_put_contents( $this->repo . '/dist/mood-ring.css', "/* 1.5.0 */\n", FILE_APPEND );
		mkdir( $this->repo . '/src/New' );
		file_put_contents( $this->repo . '/src/New/Added.php', "<?php\n" );
		Scratch::release( $this->repo, 'v1.5.0' );

		$this->assertCopied( $this->copy( array( 'v1.5.0', 'mood-ring' ) ) );

		$expected = Scratch::copy_tree( Scratch::release_files( $this->repo, 'v1.5.0' ) ) + array( 'src/empty' => 'dir' );
		ksort( $expected, SORT_STRING );
		$this->assertSame( $expected, Scratch::tree( $this->product . '/mood-ring' ) );
		$this->assertSame( 0, Scratch::check_copy( $this->repo, array( 'mood-ring' ), $this->product )['code'] );
	}

	/**
	 * Copying the same release again changes nothing.
	 */
	public function test_copying_the_same_release_again_changes_nothing(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
		$before = Scratch::tree( $this->product );

		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );

		$this->assertSame( $before, Scratch::tree( $this->product ) );
	}

	/**
	 * A folder that holds anything but an earlier copy is refused before anything is written, and
	 * the refusal names each file in the way: a file the manifest does not list, at the top or
	 * deeper, and a link (Rob's answers 3 and 8).
	 */
	public function test_a_folder_holding_files_of_the_products_own_is_refused_and_each_is_named(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
		$folder = $this->product . '/mood-ring';
		file_put_contents( $folder . '/notes-of-mine.txt', 'mine' );
		file_put_contents( $folder . '/src/MyOwn.php', '<?php' );
		file_put_contents( $folder . '/src/.DS_Store', 'finder' );
		file_put_contents( $this->product . '/outside.txt', 'outside' );
		symlink( $this->product . '/outside.txt', $folder . '/tokens/linked-of-mine.json' );
		$before = Scratch::tree( $this->product );
		Scratch::release( $this->repo, 'v1.5.0' );

		$result = $this->copy( array( 'v1.5.0', 'mood-ring' ) );

		$this->assertRefused( $result, 'a folder holding files that are not an earlier copy' );
		foreach ( array( 'notes-of-mine.txt', 'src/MyOwn.php', 'src/.DS_Store', 'tokens/linked-of-mine.json' ) as $path ) {
			$this->assertStringContainsString( $path, $result['out'] . $result['err'], 'The refusal names ' . $path );
		}
		$this->assertSame( $before, Scratch::tree( $this->product ), 'Nothing is written or removed.' );
	}

	/**
	 * A folder of files with no manifest, or whose manifest is not a plain file, is not an earlier
	 * copy, and is refused; the refusal names the manifest (Rob's answer 3. Pull request 46,
	 * refusal 9).
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function no_manifest(): array {
		return array(
			'no manifest'                => array( 'missing' ),
			'a folder for a manifest'    => array( 'dir' ),
			'a link for a manifest'      => array( 'link' ),
			'files with no manifest yet' => array( 'only-files' ),
		);
	}

	/**
	 * See no_manifest().
	 *
	 * @dataProvider no_manifest
	 *
	 * @param string $how What stands where the manifest should.
	 */
	public function test_files_without_a_plain_manifest_are_in_the_way( string $how ): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		$folder = $this->product . '/mood-ring';
		if ( 'only-files' === $how ) {
			mkdir( $folder );
			file_put_contents( $folder . '/mood-ring.php', '<?php' );
		} else {
			$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
			$manifest = $folder . '/' . Scratch::MANIFEST;
			if ( 'dir' === $how || 'link' === $how ) {
				rename( $manifest, $this->product . '/kept.sha256' );
			} else {
				unlink( $manifest );
			}
			if ( 'dir' === $how ) {
				mkdir( $manifest );
			} elseif ( 'link' === $how ) {
				symlink( $this->product . '/kept.sha256', $manifest );
			}
		}
		$before = Scratch::tree( $this->product );

		$result = $this->copy( array( 'v1.4.0', 'mood-ring' ) );

		$this->assertRefused( $result, 'files without a plain manifest' );
		$this->assertStringContainsString( Scratch::MANIFEST, $result['out'] . $result['err'] );
		$this->assertStringContainsString( 'mood-ring.php', $result['out'] . $result['err'], 'The refusal names each file in the way.' );
		$this->assertSame( $before, Scratch::tree( $this->product ) );
	}

	/**
	 * A folder that exists and is not a folder is refused, and left as it was (pull request 46,
	 * refusal 8).
	 */
	public function test_a_file_where_the_folder_should_be_is_refused(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		file_put_contents( $this->product . '/mood-ring', 'a file' );
		file_put_contents( $this->product . '/target.txt', 'target' );
		symlink( $this->product . '/target.txt', $this->product . '/linked' );
		$before = Scratch::tree( $this->product );

		$this->assertRefused( $this->copy( array( 'v1.4.0', 'mood-ring' ) ), 'a file' );
		$this->assertRefused( $this->copy( array( 'v1.4.0', 'linked' ) ), 'a link to a file' );

		$this->assertSame( $before, Scratch::tree( $this->product ) );
	}

	/**
	 * The folder the product names may be a link to a folder. The script writes through it, and
	 * the link stays a link (Rob's answer 8).
	 */
	public function test_the_folder_may_be_a_link_to_a_folder(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		mkdir( $this->sandbox . '/elsewhere' );
		symlink( $this->sandbox . '/elsewhere', $this->product . '/mood-ring' );

		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );

		$this->assertTrue( is_link( $this->product . '/mood-ring' ), 'The link stays a link.' );
		$this->assertCopyOf( $this->sandbox . '/elsewhere', 'v1.4.0' );
	}

	/**
	 * Inside the folder nothing is followed. A link that the earlier copy's manifest lists, to a file
	 * or to a folder outside the copy, is removed and replaced by the plain file, and what it points
	 * at is left as it was (Rob's answer 8).
	 */
	public function test_a_listed_link_is_replaced_and_never_followed(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
		$folder = $this->product . '/mood-ring';
		mkdir( $this->sandbox . '/outside' );
		file_put_contents( $this->sandbox . '/outside/boot.php', 'outside, not to be written' );
		unlink( $folder . '/src/boot.php' );
		symlink( $this->sandbox . '/outside/boot.php', $folder . '/src/boot.php' );
		file_put_contents( $this->sandbox . '/outside/LICENSE', 'outside licence' );
		unlink( $folder . '/LICENSE' );
		symlink( $this->sandbox . '/outside/LICENSE', $folder . '/LICENSE' );
		$outside = Scratch::tree( $this->sandbox . '/outside' );
		file_put_contents( $this->repo . '/src/boot.php', "\n// 1.5.0\n", FILE_APPEND );
		Scratch::release( $this->repo, 'v1.5.0' );

		$this->assertCopied( $this->copy( array( 'v1.5.0', 'mood-ring' ) ) );

		$this->assertCopyOf( $folder, 'v1.5.0' );
		$this->assertSame( $outside, Scratch::tree( $this->sandbox . '/outside' ), 'Nothing outside the copy is written.' );
	}

	/**
	 * Only what the script finds inside the folder is ever removed: a manifest line that names a
	 * path outside the folder, or the folder itself, removes nothing (Rob's answer 8).
	 */
	public function test_a_manifest_line_outside_the_folder_removes_nothing(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		$this->assertCopied( $this->copy( array( 'v1.4.0', 'mood-ring' ) ) );
		$folder = $this->product . '/mood-ring';
		file_put_contents( $this->product . '/precious.txt', 'precious' );
		file_put_contents( $this->sandbox . '/precious.txt', 'precious' );
		$hash  = hash( 'sha256', 'precious' );
		$lines = "$hash  ../precious.txt\n$hash  ../../precious.txt\n$hash  $this->sandbox/precious.txt\n$hash  src/../../precious.txt\n";
		file_put_contents( $folder . '/' . Scratch::MANIFEST, $lines, FILE_APPEND );
		$sandbox = Scratch::tree( $this->sandbox );
		unset( $sandbox[ 'product/mood-ring/' . Scratch::MANIFEST ] );
		Scratch::release( $this->repo, 'v1.5.0' );

		$result = $this->copy( array( 'v1.5.0', 'mood-ring' ) );

		$this->assertCopied( $result );
		$after = Scratch::tree( $this->sandbox );
		$this->assertFileExists( $this->product . '/precious.txt' );
		$this->assertFileExists( $this->sandbox . '/precious.txt' );
		$this->assertCopyOf( $folder, 'v1.5.0' );
		foreach ( $sandbox as $path => $kind ) {
			if ( ! str_starts_with( $path, 'product/mood-ring/' ) && ! str_starts_with( $path, 'repo/' ) ) {
				$this->assertSame( $kind, $after[ $path ] ?? null, $path . ' is left as it was.' );
			}
		}
	}
}
