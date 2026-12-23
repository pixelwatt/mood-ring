<?php
/**
 * Stand-ins for the WordPress functions the renderer's tests need, loaded once by Form::load().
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
 * - esc_url() removes what an address may not hold and refuses a scheme WordPress does not allow,
 *   such as javascript:, so a test can tell it from esc_attr(). add_query_arg() builds the address
 *   from all three of its arguments and records each call, so a key or a tab passed wrongly shows
 *   in the link (brief MR-05).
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

/**
 * Stand-in for esc_url(), for display, as WordPress 6.6's does it: a space becomes %20, every
 * character a URL may not hold is removed, words that are no path get http://, & and ' are encoded,
 * and an address becomes '' when what stands before its first colon is not a scheme WordPress
 * allows. So javascript: and data: are emptied, and so is an address with no scheme whose query
 * holds a colon, such as ?page=events&from=10:30, since WordPress reads all of it up to the colon as
 * a scheme. An address that starts with a slash is never emptied, nor is one with /? before its
 * first colon. So a test can tell it from esc_attr(), which leaves javascript: alone, and can show
 * what a helper does with each kind of address.
 *
 * Left out: the removal of %0d and %0a, the encoding of [ and ], the list of entities WordPress
 * knows by name, the rewriting of a numbered entity, a scheme printed in lower case, a second scheme
 * after feed:, and the filters on the schemes and on the result. StandInsTest holds it to what
 * WordPress 6.6's own function gave.
 *
 * Of the numbered entities: WordPress writes one with at least three digits, so &#58; becomes &#058;,
 * and one in hexadecimal with no leading zero, and it encodes the & of one that names no character,
 * such as &#1;. The stand-in keeps each as it was given. Neither empties an address for that.
 *
 * Of the entities by name: WordPress does not know &colon;, so it encodes its & and may keep the
 * address. The stand-in reads it as a colon, and may empty the same address.
 *
 * It takes the address alone. WordPress's takes a list of schemes and a context as well, which decide
 * what is emptied, so a call that gives either throws, and no test reads it as a refusal.
 *
 * @param mixed $url     The address.
 * @param mixed ...$rest What no helper may give.
 * @throws \LogicException When it is given more than the address.
 */
function esc_url( $url, ...$rest ): string {
	if ( array() !== $rest ) {
		throw new \LogicException( 'The stand-in reads esc_url( $url ) alone.' );
	}
	$url = str_replace( ' ', '%20', ltrim( (string) $url ) );
	$url = (string) preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', $url );
	if ( '' === $url ) {
		return '';
	}
	$url = str_replace( ';//', '://', $url );
	if ( ! str_contains( $url, ':' ) && ! in_array( $url[0], array( '/', '#', '?' ), true ) && 1 !== preg_match( '/^[a-z0-9-]+?\.php/i', $url ) ) {
		$url = 'http://' . $url;
	}
	$url = str_replace( '&amp;', '&#038;', (string) preg_replace( '/&(?!#?\w+;)/', '&#038;', $url ) );
	$url = str_replace( "'", '&#039;', $url );
	if ( '/' === $url[0] ) {
		return $url;
	}
	$parts = (array) preg_split( '/:|&#0*58;|&#x0*3a;|&colon;/i', $url, 2 );
	if ( isset( $parts[1] ) && ! str_contains( (string) $parts[0], '/?' ) && ! in_array( strtolower( (string) $parts[0] ), array( 'http', 'https', 'ftp', 'ftps', 'mailto', 'news', 'irc', 'irc6', 'ircs', 'gopher', 'nntp', 'feed', 'telnet', 'mms', 'rtsp', 'sms', 'svn', 'tel', 'fax', 'xmpp', 'webcal', 'urn' ), true ) ) {
		return '';
	}
	return $url;
}

// What add_query_arg() was asked to do: each call's arguments.
$GLOBALS['moodring_test_query_args'] = array();

/**
 * Stand-in for add_query_arg( $key, $value, $url ), the three-argument form, as WordPress's does
 * it: the key is set to the value in the address's query, replacing it where it is there already,
 * and the rest of the address, its fragment included, is kept. Like WordPress's, it encodes
 * nothing. Each call is recorded.
 *
 * @param mixed ...$args The key, the value and the address.
 * @throws \InvalidArgumentException When called in another form, which no stand-in here reads.
 */
function add_query_arg( ...$args ): string {
	$GLOBALS['moodring_test_query_args'][] = $args;
	if ( 3 !== count( $args ) || ! is_string( $args[0] ) || ! is_string( $args[2] ) ) {
		throw new \InvalidArgumentException( 'The stand-in reads add_query_arg( $key, $value, $url ) alone.' );
	}
	[ $key, $value, $url ] = $args;
	$fragment              = '';
	$hash                  = strpos( $url, '#' );
	if ( false !== $hash ) {
		$fragment = substr( $url, $hash );
		$url      = substr( $url, 0, $hash );
	}
	$query = '';
	$mark  = strpos( $url, '?' );
	if ( false !== $mark ) {
		$query = substr( $url, $mark + 1 );
		$url   = substr( $url, 0, $mark );
	}
	$pairs   = array_values(
		array_filter(
			'' === $query ? array() : explode( '&', $query ),
			static fn ( string $pair ): bool => explode( '=', $pair, 2 )[0] !== $key
		)
	);
	$pairs[] = $key . '=' . (string) $value;
	return $url . '?' . implode( '&', $pairs ) . $fragment;
}
