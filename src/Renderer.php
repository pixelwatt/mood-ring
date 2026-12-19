<?php
/**
 * What every renderer does with a schema.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\V1;

/**
 * Draws a schema's fields and reads a submission back into clean values.
 *
 * A renderer stores nothing. Saving the values it reads belongs to the product.
 */
interface Renderer {

	/**
	 * Prints one tab's fields, or every field of a schema without tabs.
	 *
	 * @param Schema              $schema The fields.
	 * @param array<string,mixed> $args   What the screen holds now. See `NativeRenderer::render()`.
	 */
	public function render( Schema $schema, array $args = array() ): void;

	/**
	 * Reads one tab's submission into clean values.
	 *
	 * @param Schema              $schema The fields.
	 * @param array<mixed,mixed>  $data   The whole submission, unslashed, such as `wp_unslash( $_POST )`.
	 * @param array<string,mixed> $args   The name the form was sent under, the fields that can inherit, and the locked ones. See `NativeRenderer::read()`.
	 * @return array{tab: string|null, values: array<string,mixed>, inherit: array<string,bool>}
	 */
	public function read( Schema $schema, array $data, array $args = array() ): array;
}
