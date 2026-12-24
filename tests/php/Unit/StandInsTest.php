<?php
/**
 * Tests that the renderer tests' WordPress stand-ins can fail.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use MoodRing\Tests\Unit\Renderer\Form;
use PHPUnit\Framework\TestCase;

/**
 * A stand-in that hands back what it was given cannot show a missing escape.
 */
final class StandInsTest extends TestCase {

	/**
	 * Loads the stand-ins.
	 */
	public static function setUpBeforeClass(): void {
		Form::load();
	}

	/**
	 * Each escaping stand-in changes markup and quotes, so a string printed without it shows.
	 */
	public function test_the_escaping_stand_ins_escape(): void {
		$raw = '<b>"x"</b> \'y\' &';
		foreach ( array( 'esc_html', 'esc_attr', 'esc_textarea' ) as $escape ) {
			$escaped = $escape( $raw );
			$this->assertStringNotContainsString( '<', $escaped, $escape );
			$this->assertStringNotContainsString( '"', $escaped, $escape );
			$this->assertStringNotContainsString( "'", $escaped, $escape );
			$this->assertSame( $raw, html_entity_decode( $escaped, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $escape . ' loses nothing.' );
		}
		$this->assertSame( '&amp;amp;', esc_textarea( '&amp;' ), 'esc_textarea() encodes an entity again, as WordPress does.' );
	}

	/**
	 * The stand-in for esc_url() empties what WordPress's own empties, and keeps what it keeps. Each
	 * result is what esc_url() gave when WordPress 6.6's own function was run on the address; the first
	 * five are the table in "Settled after the review of #49" on issue 6.
	 */
	public function test_the_address_stand_in_answers_as_wordpress_does(): void {
		foreach ( array(
			array( '?page=events&from=10:30', '' ),
			array( 'admin.php?page=events&type=helm:org', '' ),
			array( '/wp-admin/admin.php?page=events&from=10:30', '/wp-admin/admin.php?page=events&#038;from=10:30' ),
			array( 'https://example.org/wp-admin/admin.php?page=events&from=10:30', 'https://example.org/wp-admin/admin.php?page=events&#038;from=10:30' ),
			array( '?page=events&from=10%3A30', '?page=events&#038;from=10%3A30' ),
			array( '#a:b', '' ),
			array( '?page=events&from=10&#58;30', '' ),
			array( 'admin.php/?a=b:c', 'admin.php/?a=b:c' ),
			array( '//example.org/a:b', '//example.org/a:b' ),
			array( 'javascript:void(0)', '' ),
			array( ' JavaScript:alert(1)', '' ),
			array( 'java script:x', '' ),
			array( 'data:text/html,x', '' ),
			array( '"<>"', '' ),
			array( '', '' ),
			array( ' ', '' ),
			array( 'mailto:a@b.test', 'mailto:a@b.test' ),
			array( 'tel:123', 'tel:123' ),
			array( '#edit', '#edit' ),
			array( 'edit.php?post=1&amp;action=edit', 'edit.php?post=1&#038;action=edit' ),
			array( 'example.org', 'http://example.org' ),
			array( "https://example.test/?a=1&b=2'\"><b x", 'https://example.test/?a=1&#038;b=2&#039;b%20x' ),
		) as [ $address, $result ] ) {
			$this->assertSame( $result, esc_url( $address ), "\"$address\"" );
		}
	}

	/**
	 * The two text stand-ins give different answers for text with a line break, so a test can tell
	 * which one cleaned a value.
	 */
	public function test_the_two_text_stand_ins_differ_on_a_line_break(): void {
		$this->assertSame( 'a b', sanitize_text_field( "a\n<i>b</i>" ) );
		$this->assertSame( "a\nb", sanitize_textarea_field( "a\n<i>b</i>" ) );
	}

	/**
	 * The form stand-in sends a box only when it is ticked, as a browser does.
	 */
	public function test_the_form_stand_in_sends_only_ticked_boxes(): void {
		$form = new Form( '<input type="checkbox" name="f[a]" value="1"><input type="checkbox" name="f[b]" value="1" checked><input type="hidden" name="f[_tab]" value="">', 'f' );
		$this->assertSame(
			array(
				'f' => array(
					'b'    => '1',
					'_tab' => '',
				),
			),
			$form->submit()
		);
	}

	/**
	 * The form stand-in reads words as a browser presents them: nothing hidden, aria-hidden or inert,
	 * whether on the element, inside it or around it, and aria-hidden="false" hides nothing. A label
	 * that is hidden names nothing, and aria-labelledby names a control in its own order.
	 */
	public function test_the_form_stand_in_leaves_out_words_a_browser_hides(): void {
		$form  = new Form(
			'<div id="w"><label for="a">Name <span aria-hidden="true">Hidden</span><span aria-hidden="false">Shown</span><span hidden>Gone</span><span inert>Inert</span><!-- comment --></label><input id="a">'
			. '<label for="b" hidden>Label</label><input id="b">'
			. '<div aria-hidden="TRUE"><label for="c">Label</label></div><input id="c">'
			. '<span id="one">First</span><span id="two">Second <b hidden>no</b></span><input id="d" aria-labelledby="two one"><label for="d">Not this</label></div>',
			'f'
		);
		$input = static fn( string $id ): \DOMElement => $form->all( '//input[@id="' . $id . '"]' )[0];
		$this->assertSame( 'Name Shown', $form->name_of( $input( 'a' ) ) );
		$this->assertSame( array(), $form->labels_of( $input( 'b' ) ), 'A hidden label names nothing.' );
		$this->assertSame( '', $form->name_of( $input( 'c' ) ), 'A label inside an aria-hidden element names nothing.' );
		$this->assertSame( 'Second First', $form->accessible_name( $input( 'd' ) ), 'aria-labelledby wins, in its own order.' );
		$this->assertSame( 'Name Shown', $form->accessible_name( $input( 'a' ) ), 'Without aria-labelledby, the label names it.' );
	}

	/**
	 * The loader tests' stand-in for get_file_data() reads a Version header as WordPress does. Each
	 * version in headers.json is what WordPress's own function gives, which tests/browser/loader.mjs
	 * holds on both local sites (issue 63).
	 */
	public function test_the_header_stand_in_reads_as_wordpress_does(): void {
		$root    = dirname( __DIR__, 3 );
		$headers = json_decode( (string) file_get_contents( $root . '/tests/mood-ring-loader/headers.json' ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertIsArray( $headers );
		$this->assertNotSame( array(), $headers );
		$file = (string) tempnam( sys_get_temp_dir(), 'header' );
		// site.php prints what it saw as it ends, after this.
		$code = 'require $argv[2]; echo json_encode( get_file_data( $argv[3], array( "v" => "Version" ) ) ), "\n";';
		try {
			foreach ( $headers as $header ) {
				file_put_contents( $file, str_repeat( ' ', $header['pad'] ?? 0 ) . $header['file'] );
				$command = array( PHP_BINARY, '-r', $code, '--', '{"copies":[]}', $root . '/tests/php/Loader/site.php', $file );
				$process = proc_open( $command, array( 1 => array( 'pipe', 'w' ) ), $pipes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- The stand-ins define WordPress's functions, so they run in a process of their own.
				$this->assertIsResource( $process );
				$out = (string) stream_get_contents( $pipes[1] );
				fclose( $pipes[1] );
				proc_close( $process );
				$this->assertSame( array( 'v' => $header['version'] ), json_decode( explode( "\n", $out )[0], true ), $header['what'] );
			}
		} finally {
			unlink( $file );
		}
	}
}
