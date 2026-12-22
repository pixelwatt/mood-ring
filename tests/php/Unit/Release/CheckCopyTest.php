<?php
/**
 * Tests that hold `scripts/check-copy.mjs` to brief MR-09 (issue 9), rule 4, and Rob's answers 1,
 * 3, 5, 6 and 8 on the issue.
 *
 * Most copies here are written by hand, with a manifest made by the test, so that the check is held
 * without copy-release.mjs. One is made by copy-release.mjs, as a product's is.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Release;

use PHPUnit\Framework\TestCase;

// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Each change and each line takes the same arguments, used or not.

/**
 * A check fails when a file in a copy differs from its manifest (brief MR-09, rule 4).
 */
final class CheckCopyTest extends TestCase {

	/**
	 * The files of a hand-made copy: a header the loader accepts, and files at two depths.
	 */
	private const FILES = array(
		'mood-ring.php'       => "<?php\n/**\n * Plugin Name: Mood Ring\n * Version: 1.4.0-beta.2\n */\n",
		'LICENSE'             => "GPL\n",
		'src/boot.php'        => "<?php\nreturn static function (): void {};\n",
		'src/Fields/Text.php' => "<?php\n",
		'dist/mood-ring.css'  => ".moodring {}\n",
		'src/MANIFEST.sha256' => "A file of the copy, listed as any other.\n",
	);

	/**
	 * This test's folder.
	 *
	 * @var string
	 */
	private string $sandbox = '';

	/**
	 * The hand-made copy.
	 *
	 * @var string
	 */
	private string $copy = '';

	/**
	 * Builds a good copy. The check is run from the checkout every test shares, which it only reads.
	 */
	protected function setUp(): void {
		Scratch::require_tools();
		$this->sandbox = Scratch::folder( 'check-copy' );
		$this->copy    = $this->sandbox . '/product/mood-ring';
		Scratch::hand_copy( $this->copy, self::FILES );
	}

	/**
	 * Removes them.
	 */
	protected function tearDown(): void {
		Scratch::remove( $this->sandbox );
	}

	/**
	 * Runs the check from the product's folder.
	 *
	 * @param array<int, string> $args Its arguments.
	 * @return array{code: int, out: string, err: string}
	 */
	private function check( array $args = array( 'mood-ring' ) ): array {
		return Scratch::check_copy( Scratch::base(), $args, $this->sandbox . '/product' );
	}

	/**
	 * Asserts that the check failed, with exit code 1 (Rob's answers 1 and 5).
	 *
	 * @param string $why What it must fail on.
	 */
	private function assertFails( string $why ): void {
		$result = $this->check();
		$this->assertSame( 1, $result['code'], "The check fails on $why, with exit code 1:\n" . $result['out'] . $result['err'] );
	}

	/**
	 * A copy that matches its manifest passes, with exit code 0, and the check prints the copy's
	 * version from its header (Rob's answer 1. Pull request 46).
	 */
	public function test_a_copy_that_matches_its_manifest_passes_and_says_its_version(): void {
		$result = $this->check();

		$this->assertSame( 0, $result['code'], $result['out'] . $result['err'] );
		$this->assertStringContainsString( '1.4.0-beta.2', $result['out'] );
	}

	/**
	 * The version the check prints is read from the copy's header as the loader reads it, from the
	 * file's bytes: cut at byte 8192, not at a character, and shown as it is written, in UTF-8 (pull
	 * request 46, "Defect found by the tests": copy-release.mjs and check-copy.mjs both pass the
	 * bytes).
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function printed_versions(): array {
		$head = "<?php\n/**\n * Plugin Name: Mood Ring\n";
		$line = ' * Version: 1.4.0';
		// Two-byte characters, so that the Version line ends at byte 8193 and character 4100 or so.
		$need = 8193 - strlen( $head ) - strlen( $line ) - 3;
		$past = $head . ' *' . str_repeat( "\u{e9}", intdiv( $need, 2 ) ) . str_repeat( '-', $need % 2 ) . "\n" . $line . "\n */\n";
		// Bytes that are not UTF-8, so that a reader of text would read more bytes than the file holds.
		$whole = $head . ' *' . str_repeat( "\xff", $need - 1 ) . "\n" . $line . "\n */\n";
		return array(
			'a version with an accent'           => array( $head . " * Version: 1.4.0-b\u{ea}ta\n */\n", "1.4.0-b\u{ea}ta", '' ),
			'a Version line that ends past 8 KB' => array( $past, '1.4.', '1.4.0' ),
			'a Version line that ends at byte 8192 after bytes that are not UTF-8' => array( $whole, '1.4.0', '' ),
		);
	}

	/**
	 * See printed_versions().
	 *
	 * @dataProvider printed_versions
	 *
	 * @param string $entry  The copy's mood-ring.php.
	 * @param string $prints What WordPress reads, and the check prints.
	 * @param string $not    What it must not print, or "".
	 */
	public function test_the_check_prints_the_version_the_loader_reads( string $entry, string $prints, string $not ): void {
		$this->assertSame( $prints, Scratch::wordpress_version( $entry ) );
		Scratch::remove( $this->copy );
		Scratch::hand_copy( $this->copy, array( 'mood-ring.php' => $entry ) + self::FILES );

		$result = $this->check();

		$this->assertSame( 0, $result['code'], $result['out'] . $result['err'] );
		$this->assertStringContainsString( $prints, $result['out'] );
		if ( '' !== $not ) {
			$this->assertStringNotContainsString( $not, $result['out'] );
		}
	}

	/**
	 * Forms of the Version line in which WordPress reads "0", or reads no version because the line
	 * holds a bare 0. What follows the line, and the version in it on every PHP the loader runs on.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function zeros(): array {
		return array(
			'a bare 0'                             => array( " * Version:0\n", '' ),
			'a bare 0, then another line'          => array( " * Version:0\n * Version: 1.4.0\n", '' ),
			'a bare 0 before a CR'                 => array( " * Version:0\r\n * Version: 1.4.0\n", '' ),
			'a space before it'                    => array( " * Version: 0\n", '0' ),
			'a space before it, then another line' => array( " * Version: 0\n * Version: 1.4.0\n", '0' ),
			'a space after it'                     => array( " * Version:0 \n * Version: 1.4.0\n", '0' ),
			'a closing mark after it'              => array( " * Version:0?>\n * Version: 1.4.0\n", '0' ),
			'two of them'                          => array( " * Version:00\n * Version: 1.4.0\n", '00' ),
			'a version that starts with it'        => array( " * Version:0.1.0\n", '0.1.0' ),
		);
	}

	/**
	 * A Version line that holds a bare 0 straight after the colon states no version, as WordPress
	 * reads it, and no later line is read in its place; a 0 with anything else on the line is read
	 * as WordPress reads it too (Rob's item 12: the scripts read what the loader reads).
	 *
	 * What the check prints for a copy without a version is not settled, so it is compared: the
	 * check says of a bare 0 what it says of a copy with no Version line at all, and says
	 * something else of a version.
	 *
	 * @dataProvider zeros
	 *
	 * @param string $lines The Version line, and what follows it.
	 * @param string $reads What WordPress reads.
	 */
	public function test_a_bare_0_reads_as_no_version( string $lines, string $reads ): void {
		$said = array();
		foreach ( array(
			'this'   => $lines,
			'none'   => " * Text Domain: none\n",
			'stated' => ' * Version: ' . $reads . "\n",
		) as $name => $line ) {
			$entry = "<?php\n/**\n * Plugin Name: Mood Ring\n" . $line . " */\n";
			$this->assertSame( 'none' === $name ? '' : $reads, Scratch::wordpress_version( $entry ) );
			$this->assertSame( 'none' === $name ? '' : $reads, Scratch::wordpress_version( $entry, true ) );
			Scratch::remove( $this->copy );
			Scratch::hand_copy( $this->copy, array( 'mood-ring.php' => $entry ) + self::FILES );
			$result = $this->check();
			$this->assertSame( 0, $result['code'], $result['out'] . $result['err'] );
			$said[ $name ] = $result['out'];
		}

		$this->assertSame( $said['stated'], $said['this'], 'The check says the version WordPress reads.' );
		if ( '' === $reads ) {
			$this->assertSame( $said['none'], $said['this'], 'A bare 0 is no version.' );
		} else {
			$this->assertNotSame( $said['none'], $said['this'], 'The version is said.' );
		}
	}

	/**
	 * The copy copy-release.mjs writes passes the check, run by an absolute path from anywhere.
	 */
	public function test_the_copy_the_script_writes_passes(): void {
		$repo = Scratch::checkout( $this->sandbox . '/repo' );
		Scratch::release( $repo, 'v1.4.0' );
		$this->assertSame( 0, Scratch::copy_release( $repo, array( 'v1.4.0', 'fresh' ), $this->sandbox . '/product' )['code'] );

		$result = Scratch::check_copy( $repo, array( $this->sandbox . '/product/fresh' ), $this->sandbox );

		$this->assertSame( 0, $result['code'], $result['out'] . $result['err'] );
		$this->assertStringContainsString( '1.4.0', $result['out'] );
	}

	/**
	 * Ways a listed file can differ from the manifest: by one byte, at its start, its end or
	 * between, with the size kept; by one byte more or less; emptied.
	 *
	 * @return array<string, array{0: string, 1: callable(string): string}>
	 */
	public static function changes(): array {
		return array(
			'the first byte' => array( 'src/boot.php', static fn ( string $t ): string => 'X' . substr( $t, 1 ) ),
			'the last byte'  => array( 'src/boot.php', static fn ( string $t ): string => substr( $t, 0, -1 ) . ' ' ),
			'a byte between' => array( 'src/Fields/Text.php', static fn ( string $t ): string => strtoupper( $t ) ),
			'a byte more'    => array( 'dist/mood-ring.css', static fn ( string $t ): string => $t . "\n" ),
			'a byte less'    => array( 'dist/mood-ring.css', static fn ( string $t ): string => substr( $t, 0, -1 ) ),
			'emptied'        => array( 'LICENSE', static fn ( string $t ): string => '' ),
			'the header'     => array( 'mood-ring.php', static fn ( string $t ): string => str_replace( '1.4.0-beta.2', '1.4.0-beta.3', $t ) ),
			'a file named like the manifest, below the top' => array( 'src/' . Scratch::MANIFEST, static fn ( string $t ): string => $t . "\n" ),
			'line endings'   => array( 'LICENSE', static fn ( string $t ): string => str_replace( "\n", "\r\n", $t ) ),
		);
	}

	/**
	 * A check fails when a file in the copy differs from the manifest, by as little as one byte
	 * (brief MR-09, rule 4).
	 *
	 * @dataProvider changes
	 *
	 * @param string                   $path   The file.
	 * @param callable(string): string $change What is done to it.
	 */
	public function test_a_file_that_differs_from_the_manifest_fails( string $path, callable $change ): void {
		file_put_contents( $this->copy . '/' . $path, $change( (string) file_get_contents( $this->copy . '/' . $path ) ) );

		$this->assertFails( $path . ' changed' );
	}

	/**
	 * A listed file that is missing fails, as does one that is a folder or a link, even a link to a
	 * file with the right bytes (Rob's answers 3 and 8).
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function not_plain(): array {
		return array(
			'missing'                   => array( 'missing' ),
			'a folder'                  => array( 'dir' ),
			'a link to the right bytes' => array( 'link' ),
			'a link to a folder'        => array( 'link-dir' ),
			'a dangling link'           => array( 'dangling' ),
		);
	}

	/**
	 * See not_plain().
	 *
	 * @dataProvider not_plain
	 *
	 * @param string $how What stands where the listed file should.
	 */
	public function test_a_listed_path_that_is_missing_or_not_a_plain_file_fails( string $how ): void {
		$path = $this->copy . '/src/boot.php';
		rename( $path, $this->sandbox . '/boot.php' );
		switch ( $how ) {
			case 'dir':
				mkdir( $path );
				break;
			case 'link':
				symlink( $this->sandbox . '/boot.php', $path );
				break;
			case 'link-dir':
				symlink( $this->sandbox, $path );
				break;
			case 'dangling':
				symlink( $this->sandbox . '/nothing', $path );
				break;
		}

		$this->assertFails( 'src/boot.php ' . $how );
	}

	/**
	 * Files the manifest does not list, wherever they are, fail the check: the check holds the
	 * folder to its manifest, so a .DS_Store or a link counts (Rob's answers 3 and 8. Pull request
	 * 46).
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function unlisted(): array {
		return array(
			'a file at the top'                     => array( 'notes.txt', 'file' ),
			'a .DS_Store at the top'                => array( '.DS_Store', 'file' ),
			'a .DS_Store deeper'                    => array( 'src/Fields/.DS_Store', 'file' ),
			'a file in a new folder'                => array( 'vendor/autoload.php', 'file' ),
			'a hidden folder\'s file'               => array( '.git/HEAD', 'file' ),
			'an empty file'                         => array( 'src/empty.php', 'empty' ),
			'a link to a listed file'               => array( 'src/again.php', 'link' ),
			'a link to a folder'                    => array( 'src/linked', 'link-dir' ),
			'a VERSION file'                        => array( 'VERSION', 'file' ),
			'a file named like the manifest, below the top' => array( 'dist/' . Scratch::MANIFEST, 'file' ),
			'one in a folder of the product\'s own' => array( 'mine/' . Scratch::MANIFEST, 'file' ),
		);
	}

	/**
	 * See unlisted().
	 *
	 * @dataProvider unlisted
	 *
	 * @param string $path Where the unlisted thing is.
	 * @param string $kind What it is.
	 */
	public function test_anything_the_manifest_does_not_list_fails( string $path, string $kind ): void {
		$full = $this->copy . '/' . $path;
		if ( ! is_dir( dirname( $full ) ) ) {
			mkdir( dirname( $full ), 0777, true );
		}
		switch ( $kind ) {
			case 'file':
				file_put_contents( $full, 'unlisted' );
				break;
			case 'empty':
				touch( $full );
				break;
			case 'link':
				symlink( $this->copy . '/src/boot.php', $full );
				break;
			case 'link-dir':
				symlink( $this->copy . '/src/Fields', $full );
				break;
		}

		$this->assertFails( $path );
	}

	/**
	 * A link to a folder fails the check though the manifest lists every file that would be found
	 * through it, with the right hash: nothing in the folder is followed (Rob's answer 8. Review of
	 * pull request 46, finding 3).
	 */
	public function test_a_link_to_a_folder_is_not_followed_to_files_that_are_listed(): void {
		rename( $this->copy . '/src/Fields', $this->sandbox . '/Fields' );
		symlink( $this->sandbox . '/Fields', $this->copy . '/src/Fields' );
		$this->assertSame( self::FILES['src/Fields/Text.php'], file_get_contents( $this->copy . '/src/Fields/Text.php' ), 'Through the link, the listed file is there.' );

		$this->assertFails( 'a link to a folder of listed files' );
	}

	/**
	 * The manifest itself must be there and be a plain file (pull request 46).
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function manifests(): array {
		return array(
			'missing'              => array( 'missing' ),
			'a folder'             => array( 'dir' ),
			'a link to a good one' => array( 'link' ),
		);
	}

	/**
	 * See manifests().
	 *
	 * @dataProvider manifests
	 *
	 * @param string $how What stands where the manifest should.
	 */
	public function test_a_manifest_that_is_missing_or_not_a_plain_file_fails( string $how ): void {
		$manifest = $this->copy . '/' . Scratch::MANIFEST;
		rename( $manifest, $this->sandbox . '/kept.sha256' );
		if ( 'dir' === $how ) {
			mkdir( $manifest );
		} elseif ( 'link' === $how ) {
			symlink( $this->sandbox . '/kept.sha256', $manifest );
		}

		$this->assertFails( 'a manifest that is ' . $how );
	}

	/**
	 * Manifest lines that are not "<sha256>  <path>": each is put in place of a good line, so that
	 * the files still match and only the form is wrong (pull request 46).
	 *
	 * @return array<string, array{0: callable(string, string): string}>
	 */
	public static function malformed(): array {
		return array(
			'one space'              => array( static fn ( string $h, string $p ): string => "$h $p" ),
			'three spaces'           => array( static fn ( string $h, string $p ): string => "$h   $p" ),
			'a tab'                  => array( static fn ( string $h, string $p ): string => "$h\t$p" ),
			'a hash a digit short'   => array( static fn ( string $h, string $p ): string => substr( $h, 1 ) . "  $p" ),
			'a hash a digit long'    => array( static fn ( string $h, string $p ): string => "0$h  $p" ),
			'a hash that is not hex' => array( static fn ( string $h, string $p ): string => 'g' . substr( $h, 1 ) . "  $p" ),
			'no path'                => array( static fn ( string $h, string $p ): string => "$h  " ),
			'no hash'                => array( static fn ( string $h, string $p ): string => "  $p" ),
			'text before the hash'   => array( static fn ( string $h, string $p ): string => "sha256 $h  $p" ),
			'a blank line after it'  => array( static fn ( string $h, string $p ): string => "$h  $p\n" ),
			'a comment after it'     => array( static fn ( string $h, string $p ): string => "$h  $p\n# note" ),
		);
	}

	/**
	 * A line of the manifest that is not "<sha256>  <path>" fails the check (pull request 46).
	 *
	 * @dataProvider malformed
	 *
	 * @param callable(string, string): string $line The line written for LICENSE.
	 */
	public function test_a_manifest_line_of_another_form_fails( callable $line ): void {
		$manifest = $this->copy . '/' . Scratch::MANIFEST;
		$hash     = hash( 'sha256', self::FILES['LICENSE'] );
		$text     = str_replace( "$hash  LICENSE", $line( $hash, 'LICENSE' ), (string) file_get_contents( $manifest ), $count );
		$this->assertSame( 1, $count );
		file_put_contents( $manifest, $text );

		$this->assertFails( 'a malformed manifest line' );
	}

	/**
	 * A path listed twice fails, even when both lines are right (pull request 46).
	 */
	public function test_a_path_listed_twice_fails(): void {
		$manifest = $this->copy . '/' . Scratch::MANIFEST;
		file_put_contents( $manifest, hash( 'sha256', self::FILES['LICENSE'] ) . "  LICENSE\n", FILE_APPEND );

		$this->assertFails( 'a path listed twice' );
	}

	/**
	 * A manifest whose hash for a file is wrong fails, though the file is the one written.
	 */
	public function test_a_wrong_hash_in_the_manifest_fails(): void {
		$manifest = $this->copy . '/' . Scratch::MANIFEST;
		$hash     = hash( 'sha256', self::FILES['LICENSE'] );
		file_put_contents( $manifest, str_replace( $hash, hash( 'sha256', 'other' ), (string) file_get_contents( $manifest ) ) );

		$this->assertFails( 'a wrong hash' );
	}

	/**
	 * The check holds the folder to its manifest and nothing more: a manifest that lists nothing,
	 * in a folder that holds nothing else, passes, and so does a copy without mood-ring.php whose
	 * files all match (Rob's answer 6).
	 */
	public function test_a_manifest_that_lists_nothing_passes(): void {
		$empty = $this->sandbox . '/product/empty';
		mkdir( $empty );
		touch( $empty . '/' . Scratch::MANIFEST );
		$partial = $this->sandbox . '/product/partial';
		Scratch::hand_copy( $partial, array( 'src/Fields/Text.php' => "<?php\n" ) );

		$this->assertSame( 0, $this->check( array( 'empty' ) )['code'], 'An empty manifest in an empty folder passes.' );
		$this->assertSame( 0, $this->check( array( 'partial' ) )['code'], 'A copy without mood-ring.php whose files match passes.' );
	}

	/**
	 * A folder that is not there, or a path that is not a folder, fails the check with exit code 1
	 * (Rob's answer 5).
	 */
	public function test_a_folder_that_is_not_there_fails_with_1(): void {
		file_put_contents( $this->sandbox . '/product/a-file.txt', 'a file' );

		$this->assertSame( 1, $this->check( array( 'nothing-here' ) )['code'] );
		$this->assertSame( 1, $this->check( array( 'a-file.txt' ) )['code'] );
		$this->assertSame( 1, $this->check( array( 'mood-ring/LICENSE' ) )['code'] );
	}

	/**
	 * Code 2 is for the wrong number of arguments only (Rob's answers 1 and 5).
	 */
	public function test_any_other_number_of_arguments_exits_with_2(): void {
		$this->assertSame( 2, $this->check( array() )['code'] );
		$this->assertSame( 2, $this->check( array( 'mood-ring', 'mood-ring' ) )['code'] );
	}

	/**
	 * The check writes nothing, and changes nothing, in the copy it checks, whether it passes or
	 * fails.
	 */
	public function test_the_check_writes_nothing(): void {
		$before = Scratch::tree( $this->sandbox . '/product' );
		$this->check();
		$this->assertSame( $before, Scratch::tree( $this->sandbox . '/product' ) );

		file_put_contents( $this->copy . '/notes.txt', 'mine' );
		$before = Scratch::tree( $this->sandbox . '/product' );
		$this->check();
		$this->assertSame( $before, Scratch::tree( $this->sandbox . '/product' ) );
	}
}
