<?php
/**
 * Stand-ins for the WordPress functions the renderer's tests need, loaded once by Stand::load().
 *
 * Each one does what WordPress's does in the respect a test depends on, and no less:
 *
 * - The escaping functions really encode, so a missing escape shows. esc_html() and esc_attr()
 *   leave an entity that is already encoded alone, as WordPress's do; esc_textarea() encodes
 *   everything, as WordPress's does.
 * - sanitize_text_field() removes tags and line breaks and collapses whitespace.
 *   sanitize_textarea_field() removes tags and keeps line breaks. So a test can tell which one
 *   cleaned a value. Neither strips percent-encoded octets, as WordPress's does: no test here
 *   depends on that.
 * - Every function that stores something records that it was called, so a test can show that
 *   nothing stores.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- These are WordPress's own names.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO -- One file of stand-ins.
// phpcs:disable WordPress.WP.AlternativeFunctions -- strip_tags() stands in for WordPress's own.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- A stand-in that stores keeps nothing.

// What the stand-ins that store were asked to do: a list of the functions called.
$GLOBALS['moodring_test_stored'] = array();

/**
 * Records a call to a function that stores.
 *
 * @param string $name The function called.
 */
function moodring_test_store( string $name ): bool {
	$GLOBALS['moodring_test_stored'][] = $name;
	return true;
}

/**
 * Stand-in for esc_html().
 *
 * @param mixed $text The text.
 */
function esc_html( $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false );
}

/**
 * Stand-in for esc_attr().
 *
 * @param mixed $text The text.
 */
function esc_attr( $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false );
}

/**
 * Stand-in for esc_textarea().
 *
 * @param mixed $text The text.
 */
function esc_textarea( $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true );
}

/**
 * Stand-in for sanitize_text_field(): no tags, no line breaks, whitespace collapsed.
 *
 * @param mixed $text The text.
 */
function sanitize_text_field( $text ): string {
	if ( is_array( $text ) || is_object( $text ) ) {
		return '';
	}
	$text = strip_tags( (string) $text );
	return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', $text ) );
}

/**
 * Stand-in for sanitize_textarea_field(): no tags, line breaks kept.
 *
 * @param mixed $text The text.
 */
function sanitize_textarea_field( $text ): string {
	if ( is_array( $text ) || is_object( $text ) ) {
		return '';
	}
	return trim( strip_tags( (string) $text ) );
}

/**
 * Stand-in for wp_unslash().
 *
 * @param mixed $value The value.
 * @return mixed
 */
function wp_unslash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * Stand-in for get_option(), which records nothing: reading stores nothing.
 *
 * @param string $option        The option.
 * @param mixed  $default_value What to return.
 * @return mixed
 */
function get_option( $option, $default_value = false ) {
	return $default_value;
}

// Every function below stores something, and only records that it was asked to.

/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function update_option( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function add_option( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function delete_option( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function update_site_option( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function add_site_option( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function update_network_option( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function update_post_meta( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function add_post_meta( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function update_user_meta( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function update_term_meta( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function update_metadata( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function set_transient( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
/**
 * Stand-in that records.
 *
 * @param mixed ...$args What it was asked to store.
 */
function set_site_transient( ...$args ): bool {
	return moodring_test_store( __FUNCTION__ );
}
