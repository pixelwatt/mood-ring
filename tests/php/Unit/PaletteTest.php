<?php
/**
 * Tests that hold the palette to the rules in the spec.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every family follows the same rules, so that one rule covers all nine (Mood Ring spec, Palette).
 */
final class PaletteTest extends TestCase {

	private const STEPS = array( '50', '100', '200', '300', '400', '500', '600', '700', '800', '900', '950' );

	/**
	 * Reads one of the token files.
	 *
	 * @param string $name The file's name, without its extension.
	 * @return array<string, mixed>
	 */
	private function tokens( string $name ): array {
		$json = file_get_contents( dirname( __DIR__, 3 ) . '/tokens/' . $name . '.json' );
		$data = json_decode( (string) $json, true );
		$this->assertIsArray( $data );
		return $data;
	}

	/**
	 * The palette's families, each with its steps.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function families(): array {
		$out = array();
		foreach ( $this->tokens( 'palette' )['families'] as $key => $family ) {
			$out[ (string) $key ] = $family['steps'];
		}
		return $out;
	}

	/**
	 * One step of a family, which must exist.
	 *
	 * @param array<string, string> $steps The family's steps.
	 * @param string                $step  The step's name, such as 600.
	 * @throws \RuntimeException When the family lacks that step.
	 */
	private function color( array $steps, string $step ): string {
		if ( ! isset( $steps[ $step ] ) ) {
			throw new \RuntimeException( "Step $step is missing." );
		}
		return $steps[ $step ];
	}

	/**
	 * The relative luminance of a color, as WCAG defines it.
	 *
	 * @param string $hex A color, such as #1d2327.
	 */
	private function luminance( string $hex ): float {
		$parts = array();
		foreach ( array( 1, 3, 5 ) as $at ) {
			$channel = hexdec( substr( $hex, $at, 2 ) ) / 255;
			$parts[] = $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
		}
		return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
	}

	/**
	 * The contrast ratio of two colors.
	 *
	 * @param string $one   A color.
	 * @param string $other Another color.
	 */
	private function contrast( string $one, string $other ): float {
		$a = $this->luminance( $one );
		$b = $this->luminance( $other );
		return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
	}

	/**
	 * There are nine families, and each has all eleven steps.
	 */
	public function test_nine_families_have_eleven_steps_each(): void {
		$families = $this->families();
		$this->assertCount( 9, $families );
		foreach ( $families as $key => $steps ) {
			$this->assertSame( self::STEPS, array_map( 'strval', array_keys( $steps ) ), $key );
		}
	}

	/**
	 * Steps 50 to 500 take dark text at 4.5:1 or better.
	 */
	public function test_dark_text_passes_on_steps_50_to_500(): void {
		foreach ( $this->families() as $key => $steps ) {
			foreach ( array( '50', '100', '200', '300', '400', '500' ) as $step ) {
				$this->assertGreaterThanOrEqual( 4.5, $this->contrast( $this->color( $steps, $step ), '#1d2327' ), "$key $step" );
			}
		}
	}

	/**
	 * Steps 600 to 950 take white text at 4.5:1 or better, so 600 can be the fill in every product.
	 */
	public function test_white_text_passes_on_steps_600_to_950(): void {
		foreach ( $this->families() as $key => $steps ) {
			foreach ( array( '600', '700', '800', '900', '950' ) as $step ) {
				$this->assertGreaterThanOrEqual( 4.5, $this->contrast( $this->color( $steps, $step ), '#ffffff' ), "$key $step" );
			}
		}
	}

	/**
	 * Step 500 works for borders, icons and large text on white, at 3:1 or better.
	 */
	public function test_step_500_passes_as_a_border_on_white(): void {
		foreach ( $this->families() as $key => $steps ) {
			$this->assertGreaterThanOrEqual( 3.0, $this->contrast( $this->color( $steps, '500' ), '#ffffff' ), $key );
		}
	}

	/**
	 * Each status color works on white as an icon, a border, or a fill with white text (decision 13).
	 */
	public function test_status_colors_pass_on_white(): void {
		$status = $this->tokens( 'palette' )['status'];
		$this->assertSame( array( 'error', 'warning', 'success', 'info' ), array_keys( $status ) );
		foreach ( $status as $name => $color ) {
			$this->assertGreaterThanOrEqual( 4.5, $this->contrast( (string) $color, '#ffffff' ), (string) $name );
		}
	}

	/**
	 * Method's three breakpoint colors sit unchanged at their own steps.
	 */
	public function test_method_source_colors_are_unchanged(): void {
		$families = $this->families();
		$this->assertSame( '#2b9d9a', $this->color( $families['teal'] ?? array(), '500' ) );
		$this->assertSame( '#d17c28', $this->color( $families['orange'] ?? array(), '500' ) );
		$this->assertSame( '#9b2d8c', $this->color( $families['purple'] ?? array(), '700' ) );
	}

	/**
	 * Each product's scheme names one lead family and two support families that exist.
	 */
	public function test_each_scheme_names_three_known_families(): void {
		$families = $this->families();
		$schemes  = $this->tokens( 'schemes' )['schemes'];
		$this->assertSame( array( 'method', 'capstan', 'backplane' ), array_keys( $schemes ) );
		foreach ( $schemes as $product => $scheme ) {
			$this->assertArrayHasKey( $scheme['lead'], $families, (string) $product );
			$this->assertCount( 2, $scheme['support'], (string) $product );
			foreach ( $scheme['support'] as $family ) {
				$this->assertArrayHasKey( $family, $families, (string) $product );
			}
		}
	}
}
