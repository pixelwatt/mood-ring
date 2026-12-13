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
}
