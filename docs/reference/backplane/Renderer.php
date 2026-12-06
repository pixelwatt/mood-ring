<?php
/**
 * Settings renderer contract.
 *
 * @package Backplane
 */

declare( strict_types=1 );

namespace Backplane\Admin;

use Backplane\OptionSet;

/**
 * Turns an option set's schema into form fields and reads them back.
 *
 * A renderer never sanitizes or validates: `Settings::save()` does that,
 * so every renderer shares one code path.
 */
interface Renderer {

	/**
	 * Prints the fields of one option set.
	 *
	 * @param OptionSet $set     The option set.
	 * @param bool      $network Whether this is the network defaults screen.
	 */
	public function render_set( OptionSet $set, bool $network = false ): void;

	/**
	 * Pulls one set's raw values out of a submission.
	 *
	 * @param OptionSet           $set  The option set.
	 * @param array<string,mixed> $data Unslashed submitted data.
	 * @return array{values:array<string,mixed>,inherit:array<string,bool>}
	 */
	public function read_submission( OptionSet $set, array $data ): array;
}
