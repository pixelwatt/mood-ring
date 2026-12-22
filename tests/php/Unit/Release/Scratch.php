<?php
/**
 * Scratch repositories, copies and commands for the tests of brief MR-09 (issue 9).
 *
 * The release scripts read the git checkout they sit in, so each test builds one: a repository
 * made from this working tree's tracked files, committed and tagged, as CI's "Release scripts" job
 * does with `git archive HEAD` (pull request 46's description). It is built from the working tree,
 * not from HEAD, so that a change not yet committed is what the tests run.
 *
 * Every command runs without the machine's own git configuration, as on a CI runner, so that a
 * signing key or a default branch set here can neither help nor hinder a script. A test of what a
 * product's own configuration does hands it in, as variables for run().
 *
 * What is slow is done once in a process, where that hides nothing: the tools are looked for once;
 * the repository every test clones is built and packed once; and the SHA-256 of a file at a tag is
 * worked out once for each git object, whose name is its contents.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Release;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Each command runs in its own process.

/**
 * Builds the repositories, runs the scripts and reads what they wrote.
 */
final class Scratch {

	/**
	 * Set in CI's Styles job, where Node is installed: a test that needs Node fails there instead
	 * of skipping (the same variable StylesheetTest reads).
	 */
	public const NODE_REQUIRED = 'MOODRING_NODE_TESTS';

	/**
	 * The parts a release holds, written out here from Rob's answer 4 on issue 9, not read from the
	 * scripts: files at the top, and folders whose tracked files are all taken.
	 */
	public const TOP_FILES = array( 'mood-ring.php', 'LICENSE' );

	/**
	 * See TOP_FILES.
	 */
	public const FOLDERS = array( 'src', 'dist', 'scss', 'tokens' );

	/**
	 * The manifest's name, inside the copy (Rob's answer 3).
	 */
	public const MANIFEST = 'MANIFEST.sha256';

	/**
	 * The repository every test clones, built once in a process.
	 *
	 * @var string|null
	 */
	private static ?string $base = null;

	/**
	 * An empty file that stands in for the machine's git configuration.
	 *
	 * @var string|null
	 */
	private static ?string $no_config = null;

	/**
	 * What require_tools() found missing: without zip, and with it.
	 *
	 * @var array<int, list<string>>
	 */
	private static array $missing = array();

	/**
	 * The SHA-256 of each git object read so far, by the object's name.
	 *
	 * @var array<string, string>
	 */
	private static array $hashes = array();

	/**
	 * The repository's root.
	 */
	public static function root(): string {
		return dirname( __DIR__, 4 );
	}

	/**
	 * Skips the test when git, Node or zip is missing, or Node is older than package.json allows, unless CI requires the Node tests.
	 *
	 * @param bool $zip Whether the test needs zip and unzip too.
	 */
	public static function require_tools( bool $zip = false ): void {
		$missing = self::$missing[ (int) $zip ] ??= self::missing_tools( $zip );
		if ( array() === $missing ) {
			return;
		}
		$why = 'The release scripts need ' . implode( ', ', $missing ) . '.';
		if ( 'required' === getenv( self::NODE_REQUIRED ) ) {
			TestCase::fail( $why . ' ' . self::NODE_REQUIRED . ' is required, so this test may not skip.' );
		}
		TestCase::markTestSkipped( $why );
	}

	/**
	 * The tools that are not here.
	 *
	 * @param bool $zip Whether zip and unzip are needed too.
	 * @return list<string>
	 */
	private static function missing_tools( bool $zip ): array {
		$missing = array();
		foreach ( $zip ? array( 'git', 'node', 'zip', 'unzip', 'sh' ) : array( 'git', 'node' ) as $tool ) {
			if ( '' === trim( (string) shell_exec( 'command -v ' . escapeshellarg( $tool ) . ' 2>/dev/null' ) ) ) {
				$missing[] = $tool;
			}
		}
		if ( array() === $missing ) {
			$oldest = self::oldest_node();
			if ( version_compare( trim( (string) shell_exec( 'node -p process.versions.node 2>/dev/null' ) ), $oldest, '<' ) ) {
				$missing[] = 'Node ' . $oldest . ' or newer';
			}
		}
		return $missing;
	}

	/**
	 * The oldest Node version package.json names, as it writes it (item 17 on issue 9). `engines`
	 * must name it as ">=" and one version, so that there is one oldest version to read.
	 */
	public static function oldest_node(): string {
		$package = json_decode( (string) file_get_contents( self::root() . '/package.json' ), true );
		$range   = is_array( $package ) ? ( $package['engines']['node'] ?? null ) : null;
		TestCase::assertIsString( $range, 'package.json names the Node versions it takes.' );
		if ( 1 !== preg_match( '/^>=\s*(\d+(?:\.\d+){0,2})$/D', $range, $m ) ) {
			TestCase::fail( 'package.json names one oldest Node version, as ">=22" does, and not: ' . $range );
		}
		return $m[1];
	}

	/**
	 * A new empty folder for one test.
	 *
	 * @param string $name What it is for.
	 */
	public static function folder( string $name ): string {
		$dir = sys_get_temp_dir() . '/moodring-' . $name . '-' . bin2hex( random_bytes( 6 ) );
		mkdir( $dir, 0777, true );
		return (string) realpath( $dir );
	}

	/**
	 * Removes a folder and everything in it, never following a link.
	 *
	 * @param string $path The folder.
	 */
	public static function remove( string $path ): void {
		if ( '' === $path || ( ! is_dir( $path ) && ! is_link( $path ) ) ) {
			return;
		}
		exec( 'chmod -R u+w ' . escapeshellarg( $path ) . ' 2>/dev/null; rm -rf ' . escapeshellarg( $path ) );
	}

	/**
	 * The environment every command runs in: the machine's, without its git configuration and
	 * without a token of its own for gh.
	 *
	 * @param array<string, string> $more Variables to add or replace.
	 * @return array<string, string>
	 */
	public static function env( array $more = array() ): array {
		if ( null === self::$no_config ) {
			self::$no_config = (string) tempnam( sys_get_temp_dir(), 'moodring-gitconfig-' );
			register_shutdown_function( static fn () => @unlink( (string) self::$no_config ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$env = array();
		foreach ( getenv() as $key => $value ) {
			if ( ! str_starts_with( (string) $key, 'GIT_' ) && ! str_starts_with( (string) $key, 'GITHUB_' ) && ! str_starts_with( (string) $key, 'GH_' ) && ! str_starts_with( (string) $key, 'RUNNER_' ) ) {
				$env[ (string) $key ] = (string) $value;
			}
		}
		$env['GIT_CONFIG_GLOBAL']   = self::$no_config;
		$env['GIT_CONFIG_NOSYSTEM'] = '1';
		$env['GIT_TERMINAL_PROMPT'] = '0';
		return array_merge( $env, $more );
	}

	/**
	 * Runs a command, without a shell.
	 *
	 * @param array<int, string>    $command The program and its arguments.
	 * @param string                $cwd     Where it runs.
	 * @param array<string, string> $env     Variables to add to self::env().
	 * @param string                $input   What it reads.
	 * @return array{code: int, out: string, err: string}
	 */
	public static function run( array $command, string $cwd, array $env = array(), string $input = '' ): array {
		$in = '/dev/null';
		if ( '' !== $input ) {
			$in = (string) tempnam( sys_get_temp_dir(), 'moodring-in-' );
			file_put_contents( $in, $input );
		}
		$out  = (string) tempnam( sys_get_temp_dir(), 'moodring-out-' );
		$err  = (string) tempnam( sys_get_temp_dir(), 'moodring-err-' );
		$proc = proc_open(
			array_values( $command ),
			array(
				0 => array( 'file', $in, 'r' ),
				1 => array( 'file', $out, 'w' ),
				2 => array( 'file', $err, 'w' ),
			),
			$pipes,
			$cwd,
			self::env( $env )
		);
		TestCase::assertIsResource( $proc, 'Could not run ' . implode( ' ', $command ) );
		$code   = proc_close( $proc );
		$result = array(
			'code' => $code,
			'out'  => (string) file_get_contents( $out ),
			'err'  => (string) file_get_contents( $err ),
		);
		unlink( $out );
		unlink( $err );
		if ( '/dev/null' !== $in ) {
			unlink( $in );
		}
		return $result;
	}

	/**
	 * Runs git with an identity and no signing, and fails the test if git fails.
	 *
	 * @param string             $repo  Where it runs.
	 * @param array<int, string> $args  git's arguments.
	 * @param string             $input What it reads.
	 * @return string What it printed.
	 */
	public static function git( string $repo, array $args, string $input = '' ): string {
		$result = self::run(
			array_merge(
				array( 'git', '-c', 'user.name=Mood Ring Test', '-c', 'user.email=test@example.test', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false', '-c', 'init.defaultBranch=main', '-c', 'core.hooksPath=/dev/null' ),
				$args
			),
			$repo,
			array(),
			$input
		);
		TestCase::assertSame( 0, $result['code'], 'git ' . implode( ' ', $args ) . " failed:\n" . $result['out'] . $result['err'] );
		return $result['out'];
	}

	/**
	 * A repository made from this working tree's tracked files, with one commit on main. It is built
	 * once and shared, so a test may run a script from it that only reads, and changes nothing in it.
	 */
	public static function base(): string {
		if ( null !== self::$base && is_dir( self::$base ) ) {
			return self::$base;
		}
		$base  = self::folder( 'release-base' );
		$root  = self::root();
		$files = array_filter( explode( "\0", self::git( $root, array( 'ls-files', '-z', '--cached' ) ) ) );
		foreach ( $files as $file ) {
			if ( ! is_file( $root . '/' . $file ) || is_link( $root . '/' . $file ) ) {
				continue;
			}
			if ( ! is_dir( dirname( $base . '/' . $file ) ) ) {
				mkdir( dirname( $base . '/' . $file ), 0777, true );
			}
			copy( $root . '/' . $file, $base . '/' . $file );
			chmod( $base . '/' . $file, fileperms( $root . '/' . $file ) & 0777 );
		}
		self::git( $base, array( 'init', '-q' ) );
		self::git( $base, array( 'add', '-A' ) );
		self::git( $base, array( 'commit', '-q', '-m', 'This working tree' ) );
		self::git( $base, array( 'repack', '-a', '-d', '-q' ) );
		self::$base = $base;
		register_shutdown_function( static fn () => self::remove( $base ) );
		return $base;
	}

	/**
	 * A clone of the base repository, on main, with nothing tagged.
	 *
	 * @param string $dest Where it goes. Its parent must exist and it must not.
	 */
	public static function checkout( string $dest ): string {
		self::git( dirname( $dest ), array( 'clone', '-q', '--template=', self::base(), basename( $dest ) ) );
		return (string) realpath( $dest );
	}

	/**
	 * Sets the Version header of a checkout's mood-ring.php, in the working tree only.
	 *
	 * @param string      $repo    The checkout.
	 * @param string|null $version The version, or null to remove the header.
	 */
	public static function set_header( string $repo, ?string $version ): void {
		$entry   = $repo . '/mood-ring.php';
		$replace = null === $version ? '' : '${1}' . $version;
		$pattern = null === $version ? '/^\s*\*\s*Version:.*\n/m' : '/^(\s*\*\s*Version:[ \t]*).*$/m';
		$text    = (string) preg_replace( $pattern, $replace, (string) file_get_contents( $entry ), 1, $count );
		TestCase::assertSame( 1, $count, 'mood-ring.php states its version in a "Version:" header.' );
		file_put_contents( $entry, $text );
	}

	/**
	 * Puts lines in place of the Version line of a checkout's mood-ring.php, in the working tree
	 * only, byte for byte. Everything else in the file is left as it was.
	 *
	 * @param string $repo  The checkout.
	 * @param string $lines What takes the Version line's place, without its last line break.
	 */
	public static function set_header_lines( string $repo, string $lines ): void {
		$entry              = $repo . '/mood-ring.php';
		$text               = (string) file_get_contents( $entry );
		[ $start, $length ] = self::version_line( $text );
		file_put_contents( $entry, substr( $text, 0, $start ) . $lines . substr( $text, $start + $length ) );
	}

	/**
	 * Where the Version line of mood-ring.php starts, and its length without its line break.
	 *
	 * @param string $text The file.
	 * @return array{0: int, 1: int}
	 */
	public static function version_line( string $text ): array {
		if ( 1 !== preg_match( '/^[ \t]*\*[ \t]*Version:[^\n]*/m', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			TestCase::fail( 'mood-ring.php states its version in a "Version:" header.' );
		}
		return array( $m[0][1], strlen( $m[0][0] ) );
	}

	/**
	 * The Version header of a file, read as WordPress 6.6's get_file_data() reads it, and so as the
	 * loader reads it (mood-ring.php calls get_file_data(). The stand-in site in tests/php/Loader
	 * writes it out the same way): the first 8 KB, counted in bytes, with each CR made a line break;
	 * the first line that matches, matched byte by byte; and no version when what follows the colon
	 * is "" or "0". Then what follows PHP's white space and a "*\/" or "?>" is cut, and PHP's trim()
	 * takes the rest's ends.
	 *
	 * The default characters of trim() changed in PHP 8.6, which added the form feed, so the loader reads
	 * some headers otherwise on PHP 8.6 than on PHP 8.1 to 8.5. Both sets are written out here, so
	 * that what this reads does not depend on the PHP that runs the tests.
	 *
	 * @param string $file  The file's bytes.
	 * @param bool   $php86 Read as PHP 8.6 and later read it, or as PHP 8.1 to 8.5 do.
	 */
	public static function wordpress_version( string $file, bool $php86 = false ): string {
		$data = str_replace( "\r", "\n", substr( $file, 0, 8192 ) );
		if ( preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( 'Version', '/' ) . ':(.*)$/mi', $data, $match ) && $match[1] ) {
			return trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ), $php86 ? " \f\n\r\t\v\0" : " \n\r\t\v\0" );
		}
		return '';
	}

	/**
	 * Forms a Version header may take, each with the version WordPress reads from it on PHP 8.1 to
	 * 8.5 and on PHP 8.6, whose trim() also takes a form feed (see wordpress_version()). What each
	 * holds puts its lines in place of mood-ring.php's Version line, and the rest of the file stays.
	 * Each is chosen where a reader that is not PHP's would read it otherwise: white space that
	 * JavaScript's \s or trim() takes and PHP's do not, or the reverse; a character read as one
	 * where PHP reads bytes; a line break PHP does not see; a first line that WordPress reads as no
	 * version; a header that is not the exact " * Version: " form. Each keeps mood-ring.php a file
	 * PHP can read.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The lines, and what WordPress
	 *                                                                reads below PHP 8.6 and from it.
	 */
	public static function header_forms(): array {
		return array(
			'the exact form'                         => array( ' * Version: 1.4.0', '1.4.0', '1.4.0' ),
			'tabs and spaces around it'              => array( " *\t Version:\t 1.4.0 \t", '1.4.0', '1.4.0' ),
			'no space after the colon'               => array( ' * Version:1.4.0', '1.4.0', '1.4.0' ),
			'the name in capitals'                   => array( ' * VERSION: 1.4.0', '1.4.0', '1.4.0' ),
			'the name in small letters'              => array( ' * version: 1.4.0', '1.4.0', '1.4.0' ),
			'other marks before the name'            => array( ' #@/* Version: 1.4.0', '1.4.0', '1.4.0' ),
			'a NUL after it, which trim() takes'     => array( " * Version: 1.4.0\0", '1.4.0', '1.4.0' ),
			'a vertical tab after it'                => array( " * Version: 1.4.0\x0B", '1.4.0', '1.4.0' ),
			'a CR, then more'                        => array( " * Version: 1.4.0\rmore", '1.4.0', '1.4.0' ),
			'a CR before the line break'             => array( " * Version: 1.4.0\r", '1.4.0', '1.4.0' ),
			'a form feed before ?>, which \s takes'  => array( " * Version: 1.4.0\f?> more", '1.4.0', '1.4.0' ),
			'a NUL before ?>, which trim() takes'    => array( " * Version: 1.4.0\0?>", '1.4.0', '1.4.0' ),
			'a form feed, then a NUL, before ?>'     => array( " * Version: 1.4.0\f\0?>", "1.4.0\f", '1.4.0' ),
			'the first of two lines in another form' => array( " *\tVersion:\t1.4.0\n * Version: 1.3.0", '1.4.0', '1.4.0' ),
			'a form feed after it, which trim() kept before PHP 8.6' => array( " * Version: 1.4.0\f", "1.4.0\f", '1.4.0' ),
			'a form feed before it'                  => array( " * Version:\f1.4.0", "\f1.4.0", '1.4.0' ),
			'a no-break space after it, in UTF-8'    => array( " * Version: 1.4.0\u{a0}", "1.4.0\u{a0}", "1.4.0\u{a0}" ),
			'a no-break space before it, in UTF-8'   => array( " * Version:\u{a0}1.4.0", "\u{a0}1.4.0", "\u{a0}1.4.0" ),
			'a no-break space byte after it'         => array( " * Version: 1.4.0\xA0", "1.4.0\xA0", "1.4.0\xA0" ),
			'a no-break space byte before ?>'        => array( " * Version: 1.4.0\xA0?>", "1.4.0\xA0", "1.4.0\xA0" ),
			'an ideographic space before it'         => array( " * Version:\u{3000}1.4.0", "\u{3000}1.4.0", "\u{3000}1.4.0" ),
			'a byte order mark after it'             => array( " * Version: 1.4.0\u{feff}", "1.4.0\u{feff}", "1.4.0\u{feff}" ),
			'a line separator, then more'            => array( " * Version: 1.4.0\u{2028}more", "1.4.0\u{2028}more", "1.4.0\u{2028}more" ),
			'a first line with nothing after it'     => array( " * Version:\n * Version: 1.4.0", '', '' ),
			'a first line with a 0 after it'         => array( " * Version:0\n * Version: 1.4.0", '', '' ),
			'a first line with a space after it'     => array( " * Version: \n * Version: 1.4.0", '', '' ),
			'a mark WordPress does not allow'        => array( ' - Version: 1.4.0', '', '' ),
			'a longer name'                          => array( ' * Plugin Version: 1.4.0', '', '' ),
			'a space before the colon'               => array( ' * Version : 1.4.0', '', '' ),
		);
	}

	/**
	 * Commits everything in a checkout's working tree.
	 *
	 * @param string $repo    The checkout.
	 * @param string $message The message.
	 */
	public static function commit( string $repo, string $message = 'Change' ): void {
		self::git( $repo, array( 'add', '-A' ) );
		self::git( $repo, array( 'commit', '-q', '--allow-empty', '-m', $message ) );
	}

	/**
	 * Cuts a release as the README says: the header changed in a commit, and that commit tagged.
	 *
	 * @param string      $repo      The checkout.
	 * @param string      $tag       The tag's name.
	 * @param string|null $header    The header the commit states. Null takes the tag's name without
	 *                               its leading v.
	 * @param bool        $annotated An annotated tag, as `git tag -a` makes, or a lightweight one.
	 */
	public static function release( string $repo, string $tag, ?string $header = null, bool $annotated = true ): void {
		self::set_header( $repo, $header ?? (string) preg_replace( '/^v/', '', $tag ) );
		self::commit( $repo, 'Release ' . $tag );
		self::git( $repo, $annotated ? array( 'tag', '-a', '-m', $tag, $tag ) : array( 'tag', $tag ) );
	}

	/**
	 * Runs copy-release.mjs from a checkout, as a product runs it.
	 *
	 * @param string                $repo The checkout the script sits in.
	 * @param array<int, string>    $args Its arguments.
	 * @param string                $cwd  Where it runs: the product's folder.
	 * @param array<string, string> $env  Variables to add, such as git configuration of the product's.
	 * @return array{code: int, out: string, err: string}
	 */
	public static function copy_release( string $repo, array $args, string $cwd, array $env = array() ): array {
		return self::run( array_merge( array( 'node', $repo . '/scripts/copy-release.mjs' ), $args ), $cwd, $env );
	}

	/**
	 * Runs check-copy.mjs from a checkout.
	 *
	 * @param string             $repo The checkout the script sits in.
	 * @param array<int, string> $args Its arguments.
	 * @param string             $cwd  Where it runs.
	 * @return array{code: int, out: string, err: string}
	 */
	public static function check_copy( string $repo, array $args, string $cwd ): array {
		return self::run( array_merge( array( 'node', $repo . '/scripts/check-copy.mjs' ), $args ), $cwd );
	}

	/**
	 * Everything inside a folder, never following a link: each file by its SHA-256, each link by
	 * its target and each folder as a folder, so that an empty folder shows.
	 *
	 * @param string $dir The folder.
	 * @return array<string, string> Path inside the folder => "file <hash>", "link <target>" or "dir".
	 */
	public static function tree( string $dir ): array {
		$found = array();
		$walk  = static function ( string $path, string $rel ) use ( &$walk, &$found ): void {
			foreach ( (array) scandir( $path ) as $name ) {
				$name = (string) $name;
				if ( '.' === $name || '..' === $name ) {
					continue;
				}
				$full = $path . '/' . $name;
				$key  = '' === $rel ? $name : $rel . '/' . $name;
				if ( is_link( $full ) ) {
					$found[ $key ] = 'link ' . readlink( $full );
				} elseif ( is_dir( $full ) ) {
					$found[ $key ] = 'dir';
					$walk( $full, $key );
				} else {
					$found[ $key ] = 'file ' . hash_file( 'sha256', $full );
				}
			}
		};
		$walk( $dir, '' );
		ksort( $found, SORT_STRING );
		return $found;
	}

	/**
	 * The permissions of every file inside a folder, never following a link.
	 *
	 * @param string $dir The folder.
	 * @return array<string, string> Path inside the folder => its mode, such as "0644".
	 */
	public static function modes( string $dir ): array {
		clearstatcache();
		$modes = array();
		foreach ( self::tree( $dir ) as $path => $kind ) {
			if ( str_starts_with( $kind, 'file ' ) ) {
				$modes[ $path ] = sprintf( '%04o', fileperms( $dir . '/' . $path ) & 07777 );
			}
		}
		return $modes;
	}

	/**
	 * Links that point at nothing, or at no end, for a script that is handed one as its folder, and
	 * the ways to name one that a resolved path reads as the link itself (issue 53, item 3). Each is
	 * made by dangle().
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function dangling(): array {
		return array(
			'a link to nothing beside it'               => array( 'beside' ),
			'a link to nothing, by its whole path'      => array( 'whole path' ),
			'a link to nothing in a folder not there'   => array( 'no parent' ),
			'a link to a link to nothing'               => array( 'chain' ),
			'a link to itself'                          => array( 'loop' ),
			'two links to each other'                   => array( 'two' ),
			'a link to nothing, named with a slash'     => array( 'slash' ),
			'a link to nothing, named with two slashes' => array( 'two slashes' ),
			'a link to nothing, named with a dot'       => array( 'dot' ),
			'a link to nothing, named through a folder not there' => array( 'dot dot' ),
		);
	}

	/**
	 * Makes one of the links dangling() names.
	 *
	 * @param string $kind    Which.
	 * @param string $dir     The folder it is made in, where the script will run.
	 * @param string $outside An empty folder outside that one.
	 * @return string The argument that names the link.
	 */
	public static function dangle( string $kind, string $dir, string $outside ): string {
		$target = array(
			'beside'      => 'nothing',
			'whole path'  => $outside . '/nothing',
			'no parent'   => $outside . '/not/there',
			'chain'       => 'second',
			'loop'        => 'named',
			'two'         => 'second',
			'slash'       => $outside . '/nothing',
			'two slashes' => $outside . '/nothing',
			'dot'         => $outside . '/nothing',
			'dot dot'     => $outside . '/nothing',
		)[ $kind ];
		symlink( $target, $dir . '/named' );
		if ( 'chain' === $kind || 'two' === $kind ) {
			symlink( 'two' === $kind ? 'named' : $outside . '/nothing', $dir . '/second' );
		}
		TestCase::assertTrue( is_link( $dir . '/named' ) && ! file_exists( $dir . '/named' ), 'The link points at nothing.' );
		$forms = array(
			'slash'       => 'named/',
			'two slashes' => 'named//',
			'dot'         => 'named/.',
			'dot dot'     => 'named/x/..',
		);
		return $forms[ $kind ] ?? 'named';
	}

	/**
	 * Whether a path is in a release, by Rob's answer 4.
	 *
	 * @param string $path A path inside the repository.
	 */
	public static function in_release( string $path ): bool {
		if ( in_array( $path, self::TOP_FILES, true ) ) {
			return true;
		}
		foreach ( self::FOLDERS as $folder ) {
			if ( str_starts_with( $path, $folder . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What a copy of a tag must hold, read from git's objects at the tag: every tracked file in a
	 * release part, by its SHA-256, and no other.
	 *
	 * @param string $repo The checkout.
	 * @param string $tag  The tag.
	 * @return array<string, string> Path => SHA-256.
	 */
	public static function release_files( string $repo, string $tag ): array {
		$objects = array();
		foreach ( array_filter( explode( "\0", self::git( $repo, array( 'ls-tree', '-r', '-z', $tag . '^{commit}' ) ) ) ) as $line ) {
			[ $entry, $path ] = explode( "\t", $line, 2 ) + array( '', '' );
			if ( self::in_release( $path ) ) {
				$objects[ $path ] = explode( ' ', $entry )[2] ?? '';
			}
		}
		$unread = array_values( array_unique( array_diff( $objects, array_keys( self::$hashes ) ) ) );
		if ( array() !== $unread ) {
			$out = self::git( $repo, array( 'cat-file', '--batch' ), implode( "\n", $unread ) . "\n" );
			$at  = 0;
			foreach ( $unread as $object ) {
				// Each object is "<name> blob <size>", a line break, its bytes and a line break.
				$end = (int) strpos( $out, "\n", $at );
				TestCase::assertSame( 1, preg_match( '/^' . preg_quote( $object, '/' ) . ' blob (\d+)$/', substr( $out, $at, $end - $at ), $m ), 'git holds ' . $object );
				$size                    = (int) ( $m[1] ?? 0 );
				self::$hashes[ $object ] = hash( 'sha256', substr( $out, $end + 1, $size ) );
				$at                      = $end + 1 + $size + 1;
			}
			TestCase::assertSame( strlen( $out ), $at, 'git printed those objects and nothing else.' );
		}
		$files = array_map( static fn ( string $name ): string => self::$hashes[ $name ], $objects );
		ksort( $files, SORT_STRING );
		return $files;
	}

	/**
	 * A manifest's text, in sha256sum's format: one "<hash>  <path>" line for each file, in byte order
	 * of the path, each ended by a newline.
	 *
	 * @param array<string, string> $files Path => SHA-256.
	 */
	public static function manifest( array $files ): string {
		ksort( $files, SORT_STRING );
		$text = '';
		foreach ( $files as $path => $hash ) {
			$text .= $hash . '  ' . $path . "\n";
		}
		return $text;
	}

	/**
	 * The tree a copy of a tag must be, exactly: the release's files, the folders that hold them,
	 * and the manifest.
	 *
	 * @param array<string, string> $files Path => SHA-256, as self::release_files() gives them.
	 * @return array<string, string> As self::tree() gives it.
	 */
	public static function copy_tree( array $files ): array {
		$tree = array();
		foreach ( $files as $path => $hash ) {
			$tree[ $path ] = 'file ' . $hash;
			for ( $dir = dirname( $path ); '.' !== $dir; $dir = dirname( $dir ) ) {
				$tree[ $dir ] = 'dir';
			}
		}
		$tree[ self::MANIFEST ] = 'file ' . hash( 'sha256', self::manifest( $files ) );
		ksort( $tree, SORT_STRING );
		return $tree;
	}

	/**
	 * Writes a copy by hand, with a manifest made here, so that check-copy.mjs can be tested
	 * without copy-release.mjs.
	 *
	 * @param string                $dir   The folder, which must not exist.
	 * @param array<string, string> $files Path => contents.
	 */
	public static function hand_copy( string $dir, array $files ): void {
		mkdir( $dir, 0777, true );
		$hashes = array();
		foreach ( $files as $path => $text ) {
			if ( ! is_dir( dirname( $dir . '/' . $path ) ) ) {
				mkdir( dirname( $dir . '/' . $path ), 0777, true );
			}
			file_put_contents( $dir . '/' . $path, $text );
			$hashes[ $path ] = hash( 'sha256', $text );
		}
		file_put_contents( $dir . '/' . self::MANIFEST, self::manifest( $hashes ) );
	}

	/**
	 * Runs one request on the stand-in site of tests/php/Loader/site.php, with one copy announced
	 * from a plugin and a product that marks the current screen.
	 *
	 * @param string $folder The copy.
	 * @return array<string, mixed> What happened.
	 */
	public static function load( string $folder ): array {
		$scenario = array(
			'copies'   => array(
				array(
					'folder'   => $folder,
					'address'  => 'https://example.test/plugin/mood-ring',
					'position' => 'plugin',
					'major'    => 1,
				),
			),
			'products' => array(
				array(
					'screen' => 'toplevel_page_example',
					'scheme' => 'example',
					'major'  => 1,
				),
			),
			'screen'   => 'toplevel_page_example',
		);
		$result   = self::run( array( PHP_BINARY, dirname( __DIR__, 2 ) . '/Loader/site.php', (string) json_encode( $scenario ) ), $folder );
		$decoded  = json_decode( $result['out'], true );
		TestCase::assertIsArray( $decoded, "The request did not finish:\n" . $result['out'] . $result['err'] );
		return $decoded;
	}
}
