<?php
/**
 * Tests that hold the reference plugin of brief MR-08 (issue 8) to what can be read from its files:
 * no release holds it, it names no product, it ships no script, and it writes no Mood Ring class by
 * hand (item 11 of "Settled before the build", and rules 1, 9 and 12 of AGENTS.md).
 *
 * What it draws is held in a browser, by tests/browser/components.spec.mjs.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Release;

use PHPUnit\Framework\TestCase;

/**
 * The plugin that draws the reference screen.
 */
final class ReferencePluginTest extends TestCase {

	/**
	 * The plugin's folder, in the repository.
	 */
	private const FOLDER = 'tests/mood-ring-reference';

	/**
	 * Every file in the plugin's folder.
	 *
	 * @return array<string, string> Path inside the folder => what it holds.
	 */
	private static function files(): array {
		$folder = Scratch::root() . '/' . self::FOLDER;
		$files  = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $folder, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			self::assertInstanceOf( \SplFileInfo::class, $file );
			if ( '.DS_Store' !== $file->getFilename() ) {
				$files[ substr( $file->getPathname(), strlen( $folder ) + 1 ) ] = (string) file_get_contents( $file->getPathname() );
			}
		}
		self::assertArrayHasKey( 'mood-ring-reference.php', $files );
		self::assertArrayHasKey( 'views/components.php', $files );
		return $files;
	}

	/**
	 * Every place in the plugin's files that a pattern matches, with the words around it.
	 *
	 * @param string $pattern The pattern.
	 * @return list<string>
	 */
	private static function places( string $pattern ): array {
		$places = array();
		foreach ( self::files() as $path => $text ) {
			preg_match_all( $pattern, $text, $found, PREG_OFFSET_CAPTURE );
			foreach ( $found[0] as [ , $at ] ) {
				$places[] = $path . ': ' . trim( substr( $text, max( 0, $at - 20 ), 60 ) );
			}
		}
		return $places;
	}

	/**
	 * A copy and a zip of a release hold the six parts and the manifest and nothing else, while the
	 * tagged commit holds the plugin, the browser tests and their images.
	 */
	public function test_no_release_holds_the_plugin(): void {
		Scratch::require_tools( true );
		$sandbox = Scratch::folder( 'reference-plugin' );
		try {
			$repo = Scratch::checkout( $sandbox . '/repo' );
			Scratch::release( $repo, 'v1.4.0' );
			$tagged = array_filter( explode( "\0", Scratch::git( $repo, array( 'ls-tree', '-r', '-z', '--name-only', 'v1.4.0^{commit}' ) ) ) );
			$this->assertContains( self::FOLDER . '/mood-ring-reference.php', $tagged, 'The tagged commit holds the plugin.' );
			$this->assertContains( 'tests/browser/sites.json', $tagged );

			$copy = Scratch::copy_release( $repo, array( 'v1.4.0', 'copy' ), $sandbox );
			$this->assertSame( 0, $copy['code'], $copy['out'] . $copy['err'] );
			$zip = Scratch::run( array( 'sh', $repo . '/scripts/release-zip.sh', 'v1.4.0', $sandbox . '/zip' ), $sandbox );
			$this->assertSame( 0, $zip['code'], $zip['out'] . $zip['err'] );
			$unzip = Scratch::run( array( 'unzip', '-q', $sandbox . '/zip/mood-ring-1.4.0.zip', '-d', $sandbox . '/unzipped' ), $sandbox );
			$this->assertSame( 0, $unzip['code'], $unzip['err'] );

			foreach ( array( $sandbox . '/copy', $sandbox . '/unzipped/mood-ring' ) as $release ) {
				$top = array_values( array_diff( (array) scandir( $release ), array( '.', '..' ) ) );
				$this->assertEqualsCanonicalizing( array( 'LICENSE', 'MANIFEST.sha256', 'dist', 'mood-ring.php', 'scss', 'src', 'tokens' ), $top );
				$this->assertStringNotContainsString( 'mood-ring-reference', implode( "\n", array_keys( Scratch::tree( $release ) ) ) );
			}
		} finally {
			Scratch::remove( $sandbox );
		}
	}

	/**
	 * The plugin names no product, in its code, its comments or its data. The names are the schemes',
	 * and HELM, which takes Capstan's. The method attribute of a form is HTML's, and the name of a
	 * coding standard's rule is that standard's.
	 */
	public function test_the_plugin_names_no_product(): void {
		$tokens = json_decode( (string) file_get_contents( Scratch::root() . '/tokens/schemes.json' ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertIsArray( $tokens );
		$names = array_merge( array_keys( $tokens['schemes'] ), array( 'helm' ) );
		$this->assertCount( 4, $names );
		$this->assertSame( array(), self::places( '/phpcs:ignore \S+(*SKIP)(*FAIL)|(?:' . implode( '|', $names ) . ')(?!(?<=method)=")/i' ) );
	}

	/**
	 * The plugin is PHP, data and a logo, and none of it holds a script, loads one or puts one in an
	 * attribute.
	 */
	public function test_the_plugin_ships_no_script(): void {
		foreach ( array_keys( self::files() ) as $path ) {
			$this->assertContains( pathinfo( $path, PATHINFO_EXTENSION ), array( 'php', 'json', 'svg' ), $path );
		}
		$this->assertSame( array(), self::places( '/<script|javascript:|\w*_script\w*|[\s"\']on[a-z]+\s*=\s*["\'\\\\]/i' ) );
	}

	/**
	 * The plugin writes no Mood Ring class by hand, and no attribute or property of Mood Ring's: its
	 * name stands there in the namespace and the package only (rule 1).
	 */
	public function test_the_plugin_writes_no_mood_ring_class(): void {
		$this->assertSame( array(), self::places( '/(?<!@package )moodring(?!\\\\)/i' ) );
	}
}
