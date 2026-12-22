<?php
/**
 * Tests that hold `scripts/release-zip.sh` to brief MR-09 (issue 9) and Rob's answer 4, "Added": the
 * zip holds exactly what the script writes into a product, MANIFEST.sha256 included, and
 * check-copy.mjs passes on an unzipped release.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Release;

use PHPUnit\Framework\TestCase;

/**
 * A release's zip is a product's copy (Rob's answer 4).
 */
final class ReleaseZipTest extends TestCase {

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
	 * Builds a checkout.
	 */
	protected function setUp(): void {
		Scratch::require_tools( true );
		$this->sandbox = Scratch::folder( 'release-zip' );
		$this->repo    = Scratch::checkout( $this->sandbox . '/repo' );
		mkdir( $this->sandbox . '/work' );
	}

	/**
	 * Removes them.
	 */
	protected function tearDown(): void {
		Scratch::remove( $this->sandbox );
	}

	/**
	 * Runs the zip script, from a folder that is not the checkout.
	 *
	 * @param array<int, string> $args Its arguments.
	 * @return array{code: int, out: string, err: string}
	 */
	private function zip( array $args ): array {
		return Scratch::run( array_merge( array( 'sh', $this->repo . '/scripts/release-zip.sh' ), $args ), $this->sandbox . '/work' );
	}

	/**
	 * Tags whose zips are made.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function tags(): array {
		return array(
			'v1.4.0'        => array( 'v1.4.0' ),
			'v1.4.0-beta.2' => array( 'v1.4.0-beta.2' ),
		);
	}

	/**
	 * The zip, mood-ring-<version>.zip, holds one folder, mood-ring/, and that folder unzipped is
	 * exactly the copy copy-release.mjs writes of the tag, manifest included; check-copy.mjs passes
	 * on it. The script prints the zip's path last (Rob's answer 4, "Added". Pull request 46).
	 *
	 * @dataProvider tags
	 *
	 * @param string $tag The tag.
	 */
	public function test_the_zip_is_exactly_a_products_copy( string $tag ): void {
		Scratch::release( $this->repo, $tag );
		$version = substr( $tag, 1 );
		$out     = $this->sandbox . '/work/out';

		$result = $this->zip( array( $tag, $out ) );

		$this->assertSame( 0, $result['code'], $result['out'] . $result['err'] );
		$zip   = $out . '/mood-ring-' . $version . '.zip';
		$lines = preg_split( '/\R/', trim( $result['out'] ) );
		$this->assertIsArray( $lines );
		$this->assertSame( (string) realpath( $zip ), (string) realpath( trim( (string) end( $lines ) ) ), 'The zip\'s path is printed last.' );
		$this->assertFileExists( $zip );

		$listing = Scratch::run( array( 'unzip', '-Z1', $zip ), $this->sandbox );
		$this->assertSame( 0, $listing['code'] );
		foreach ( array_filter( explode( "\n", $listing['out'] ) ) as $entry ) {
			$this->assertStringStartsWith( 'mood-ring/', $entry, 'Every entry is inside one folder, mood-ring/.' );
		}

		$unzipped = $this->sandbox . '/unzipped';
		mkdir( $unzipped );
		$this->assertSame( 0, Scratch::run( array( 'unzip', '-q', $zip, '-d', $unzipped ), $this->sandbox )['code'] );
		$this->assertSame( array( 'mood-ring' ), array_values( array_diff( (array) scandir( $unzipped ), array( '.', '..' ) ) ) );
		$this->assertSame( Scratch::copy_tree( Scratch::release_files( $this->repo, $tag ) ), Scratch::tree( $unzipped . '/mood-ring' ), 'The zip holds the release\'s files at the tag, the manifest and nothing else.' );

		$product = $this->sandbox . '/product';
		mkdir( $product );
		$this->assertSame( 0, Scratch::copy_release( $this->repo, array( $tag, 'mood-ring' ), $product )['code'] );
		$this->assertSame( Scratch::tree( $product . '/mood-ring' ), Scratch::tree( $unzipped . '/mood-ring' ), 'The zip and a product\'s copy are the same files.' );

		$check = Scratch::check_copy( $this->repo, array( $unzipped . '/mood-ring' ), $this->sandbox );
		$this->assertSame( 0, $check['code'], $check['out'] . $check['err'] );
	}

	/**
	 * Ways to name an output folder, each with the folder it is once `.`, `..` and extra slashes are
	 * taken out of the text of the path, inside the folder the script runs in. In each, `sym` is a
	 * link to a folder elsewhere. No link is followed in the path (pull request 54), so where the
	 * path goes through one, a third value says where the folder lies in the test's own.
	 *
	 * @return array<string, array{0: string, 1: string, 2?: string}>
	 */
	public static function named_folders(): array {
		return array(
			'a relative path'                     => array( 'out', 'out' ),
			'through .. and a folder not there'   => array( 'new/x/..', 'new' ),
			'through .. in the middle'            => array( 'new/x/../out', 'new/out' ),
			'through .. after a link to a folder' => array( 'sym/../rel', 'rel' ),
			'inside a link to a folder'           => array( 'sym/out', 'sym/out', 'elsewhere/inner/out' ),
			'through .. in a whole path'          => array( '{work}/new/x/..', 'new' ),
			'dots and extra slashes'              => array( './a//b/.', 'a/b' ),
			'a space, and a slash at the end'     => array( 'a b/', 'a b' ),
			'a backslash that echo would rewrite' => array( 'a\\nb', 'a\\nb' ),
			'a dash at the start'                 => array( '-n', '-n' ),
		);
	}

	/**
	 * The last line the script prints is the whole path of the file it wrote, byte for byte, however
	 * the folder is named, and that file is the only zip it wrote (issue 53, item 1).
	 *
	 * @dataProvider named_folders
	 *
	 * @param string $named  The folder as the script is given it. `{work}` is where the script runs.
	 * @param string $folder The folder it is, inside the one the script runs in.
	 * @param string $lies   Where that folder lies in the test's own, when it is not at that path.
	 */
	public function test_the_last_line_names_the_file_the_script_wrote( string $named, string $folder, string $lies = '' ): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		mkdir( $this->sandbox . '/elsewhere/inner', 0777, true );
		symlink( $this->sandbox . '/elsewhere/inner', $this->sandbox . '/work/sym' );

		$result = $this->zip( array( 'v1.4.0', str_replace( '{work}', $this->sandbox . '/work', $named ) ) );

		$this->assertSame( 0, $result['code'], $result['out'] . $result['err'] );
		$zips = array_values( array_filter( array_keys( Scratch::tree( $this->sandbox ) ), static fn ( $path ): bool => str_ends_with( (string) $path, '.zip' ) ) );
		$this->assertSame( array( ( '' === $lies ? 'work/' . $folder : $lies ) . '/mood-ring-1.4.0.zip' ), $zips, 'One zip is written, in the folder named.' );
		$this->assertStringEndsWith( "\n", $result['out'], 'The last line is a whole line.' );
		$lines = explode( "\n", substr( $result['out'], 0, -1 ) );
		$this->assertSame( $this->sandbox . '/work/' . $folder . '/mood-ring-1.4.0.zip', end( $lines ) );
	}

	/**
	 * The zip script stops on a tag copy-release.mjs refuses, and makes no zip.
	 */
	public function test_a_tag_the_copy_refuses_makes_no_zip(): void {
		Scratch::release( $this->repo, 'v1.4.0', '1.4.1' );
		$out = $this->sandbox . '/work/out';

		$result = $this->zip( array( 'v1.4.0', $out ) );

		$this->assertNotSame( 0, $result['code'] );
		$this->assertSame( array(), (array) glob( $out . '/*.zip' ), 'No zip is made.' );
	}

	/**
	 * An output folder that exists is refused with exit code 1 and left as it was (pull request 46).
	 */
	public function test_an_output_folder_that_exists_is_refused(): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		$out = $this->sandbox . '/work/out';
		mkdir( $out );
		file_put_contents( $out . '/mine.txt', 'mine' );
		$before = Scratch::tree( $out );

		$result = $this->zip( array( 'v1.4.0', $out ) );

		$this->assertSame( 1, $result['code'], $result['out'] . $result['err'] );
		$this->assertSame( $before, Scratch::tree( $out ) );
	}

	/**
	 * An output folder that is a link to nothing is refused as one that exists, with exit code 1, and
	 * nothing is made where it points (item 20 on issue 9. Pull request 46).
	 *
	 * @dataProvider \MoodRing\Tests\Unit\Release\Scratch::dangling
	 *
	 * @param string $kind The link.
	 */
	public function test_an_output_folder_that_is_a_link_to_nothing_is_refused_and_nothing_is_made( string $kind ): void {
		Scratch::release( $this->repo, 'v1.4.0' );
		mkdir( $this->sandbox . '/outside' );
		$named  = Scratch::dangle( $kind, $this->sandbox . '/work', $this->sandbox . '/outside' );
		$before = Scratch::tree( $this->sandbox );

		$result = $this->zip( array( 'v1.4.0', $named ) );

		$this->assertSame( $before, Scratch::tree( $this->sandbox ), 'Nothing is written, where the link points or beside it.' );
		$this->assertSame( 1, $result['code'], $result['out'] . $result['err'] );
		$this->assertStringContainsString( 'already exists', $result['out'] . $result['err'], 'The refusal says why.' );
	}

	/**
	 * A release holds plain files, and none is a program: no file in the zip is one, though git
	 * tracks one in src/ as a program (item 19 on issue 9).
	 */
	public function test_no_file_in_the_zip_is_a_program(): void {
		chmod( $this->repo . '/src/boot.php', 0755 );
		Scratch::release( $this->repo, 'v1.4.0' );

		$result = $this->zip( array( 'v1.4.0', 'out' ) );

		$this->assertSame( 0, $result['code'], $result['out'] . $result['err'] );
		$unzipped = $this->sandbox . '/unzipped';
		mkdir( $unzipped );
		$this->assertSame( 0, Scratch::run( array( 'unzip', '-q', $this->sandbox . '/work/out/mood-ring-1.4.0.zip', '-d', $unzipped ), $this->sandbox )['code'] );
		$modes = Scratch::modes( $unzipped . '/mood-ring' );
		$this->assertArrayHasKey( 'src/boot.php', $modes );
		foreach ( $modes as $path => $mode ) {
			$this->assertSame( 0, octdec( $mode ) & 0111, $path . ' is not a program: ' . $mode );
		}
	}

	/**
	 * Any number of arguments but two exits with 2 (pull request 46).
	 */
	public function test_any_other_number_of_arguments_exits_with_2(): void {
		Scratch::release( $this->repo, 'v1.4.0' );

		$this->assertSame( 2, $this->zip( array() )['code'] );
		$this->assertSame( 2, $this->zip( array( 'v1.4.0' ) )['code'] );
		$this->assertSame( 2, $this->zip( array( 'v1.4.0', $this->sandbox . '/work/a', 'extra' ) )['code'] );
		$this->assertFileDoesNotExist( $this->sandbox . '/work/a' );
	}
}
