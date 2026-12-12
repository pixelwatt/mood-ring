<?php
/**
 * A small reader for the compiled stylesheet, and a stand-in for a browser's cascade.
 *
 * It understands only what it has to: class, attribute and type selectors, a few pseudo-classes,
 * and the descendant and child combinators. Anything else throws, so that a selector it cannot
 * read fails a test instead of matching nothing in silence.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Css;

/**
 * The rules of one stylesheet, and the values they give an element.
 *
 * An element is a node: its tag, classes, attributes and states, such as focus-visible.
 *
 * @phpstan-type Node array{tag: string, classes: list<string>, attrs: array<string, string>, states: list<string>}
 * @phpstan-type Compound array{type: ?string, ids: list<string>, classes: list<string>, attrs: list<array{0: string, 1: ?string}>, pseudos: list<string>}
 * @phpstan-type Step array{combinator: string, compound: Compound}
 * @phpstan-type Rule array{selectors: list<string>, declarations: list<array{0: string, 1: string}>, within: string, order: int}
 */
final class Stylesheet {

	/**
	 * The pseudo-classes the stand-in can match, each against a state the test gives a node.
	 */
	private const PSEUDOS = array( 'focus-visible', 'focus', 'focus-within', 'hover', 'active', 'checked', 'disabled', 'root' );

	/**
	 * The at-rules whose blocks hold ordinary rules.
	 */
	private const GROUPING = array( 'media', 'supports', 'layer', 'container' );

	/**
	 * Every style rule, in source order.
	 *
	 * @var list<Rule>
	 */
	public array $rules = array();

	/**
	 * Every at-rule's prelude, such as "@font-face" or "@import url(x.css)".
	 *
	 * @var list<string>
	 */
	public array $at_rules = array();

	/**
	 * Reads a stylesheet.
	 *
	 * @param string $css The stylesheet's text.
	 */
	public function __construct( string $css ) {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$this->read_block( $css, '' );
	}

	/**
	 * Reads the compiled stylesheet from disk.
	 *
	 * @param string $path The file.
	 * @throws \RuntimeException When the stylesheet cannot be read.
	 */
	public static function from_file( string $path ): self {
		$css = file_get_contents( $path );
		if ( false === $css ) {
			throw new \RuntimeException( "Cannot read $path." );
		}
		return new self( $css );
	}

	/**
	 * Makes a node.
	 *
	 * @param string                $tag     The element's name.
	 * @param array                 $classes Its classes.
	 * @phpstan-param list<string> $classes
	 * @param array<string, string> $attrs   Its attributes.
	 * @param array                 $states  Its states, such as focus-visible.
	 * @phpstan-param list<string> $states
	 * @return Node
	 */
	public static function node( string $tag, array $classes = array(), array $attrs = array(), array $states = array() ): array {
		return array(
			'tag'     => $tag,
			'classes' => $classes,
			'attrs'   => $attrs,
			'states'  => $states,
		);
	}

	/**
	 * Reads the rules and at-rules in a block.
	 *
	 * @param string $css    The block's text.
	 * @param string $within The at-rule the block sits in, or ''.
	 * @throws \RuntimeException When the text is not a stylesheet the stand-in can read.
	 */
	private function read_block( string $css, string $within ): void {
		$at     = 0;
		$length = strlen( $css );
		while ( $at < $length ) {
			$end = $this->scan_to( $css, $at, array( '{', ';' ) );
			if ( null === $end ) {
				if ( '' !== trim( substr( $css, $at ) ) ) {
					throw new \RuntimeException( 'Unexpected text at the end of a block: ' . trim( substr( $css, $at ) ) );
				}
				return;
			}
			$prelude = trim( substr( $css, $at, $end - $at ) );
			if ( ';' === $css[ $end ] ) {
				if ( ! str_starts_with( $prelude, '@' ) ) {
					throw new \RuntimeException( "A declaration outside any rule: $prelude" );
				}
				$this->at_rules[] = $prelude;
				$at               = $end + 1;
				continue;
			}
			$close = $this->matching_brace( $css, $end );
			$body  = substr( $css, $end + 1, $close - $end - 1 );
			$at    = $close + 1;
			if ( str_starts_with( $prelude, '@' ) ) {
				$this->at_rules[] = $prelude;
				preg_match( '/^@([a-z-]+)/i', $prelude, $name );
				if ( in_array( strtolower( $name[1] ?? '' ), self::GROUPING, true ) ) {
					$this->read_block( $body, trim( $within . ' ' . $prelude ) );
				}
				continue;
			}
			$this->rules[] = array(
				'selectors'    => self::split_top_level( $prelude, ',' ),
				'declarations' => self::declarations( $body ),
				'within'       => $within,
				'order'        => count( $this->rules ),
			);
		}
	}

	/**
	 * Finds the next of some characters at depth 0, outside strings.
	 *
	 * @param string $css   The text.
	 * @param int    $from  Where to start.
	 * @param array  $chars The characters to find.
	 * @phpstan-param list<string> $chars
	 */
	private function scan_to( string $css, int $from, array $chars ): ?int {
		$quote = '';
		$depth = 0;
		for ( $i = $from, $n = strlen( $css ); $i < $n; $i++ ) {
			$c = $css[ $i ];
			if ( '' !== $quote ) {
				if ( '\\' === $c ) {
					++$i;
				} elseif ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '(' === $c || '[' === $c ) {
				++$depth;
			} elseif ( ')' === $c || ']' === $c ) {
				--$depth;
			} elseif ( 0 === $depth && in_array( $c, $chars, true ) ) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * Finds the brace that closes the one at a position.
	 *
	 * @param string $css  The text.
	 * @param int    $open The opening brace's position.
	 * @throws \RuntimeException When a brace is never closed.
	 */
	private function matching_brace( string $css, int $open ): int {
		$depth = 0;
		$quote = '';
		for ( $i = $open, $n = strlen( $css ); $i < $n; $i++ ) {
			$c = $css[ $i ];
			if ( '' !== $quote ) {
				if ( '\\' === $c ) {
					++$i;
				} elseif ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '{' === $c ) {
				++$depth;
			} elseif ( '}' === $c && 0 === --$depth ) {
				return $i;
			}
		}
		throw new \RuntimeException( 'A brace is never closed.' );
	}

	/**
	 * Splits text on a separator at depth 0, outside strings.
	 *
	 * @param string $text      The text.
	 * @param string $separator One character.
	 * @return list<string>
	 */
	private static function split_top_level( string $text, string $separator ): array {
		$parts = array();
		$depth = 0;
		$quote = '';
		$part  = '';
		for ( $i = 0, $n = strlen( $text ); $i < $n; $i++ ) {
			$c = $text[ $i ];
			if ( '' !== $quote ) {
				$part .= $c;
				if ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '(' === $c || '[' === $c ) {
				++$depth;
			} elseif ( ')' === $c || ']' === $c ) {
				--$depth;
			} elseif ( 0 === $depth && $c === $separator ) {
				$parts[] = trim( $part );
				$part    = '';
				continue;
			}
			$part .= $c;
		}
		$parts[] = trim( $part );
		return array_values( array_filter( $parts, static fn ( string $p ): bool => '' !== $p ) );
	}

	/**
	 * Reads a rule's declarations.
	 *
	 * @param string $body The text between the braces.
	 * @return list<array{0: string, 1: string}>
	 * @throws \RuntimeException When a declaration has no colon.
	 */
	private static function declarations( string $body ): array {
		$out = array();
		foreach ( self::split_top_level( $body, ';' ) as $declaration ) {
			$colon = strpos( $declaration, ':' );
			if ( false === $colon ) {
				throw new \RuntimeException( "Not a declaration: $declaration" );
			}
			$name  = trim( substr( $declaration, 0, $colon ) );
			$out[] = array( str_starts_with( $name, '--' ) ? $name : strtolower( $name ), trim( substr( $declaration, $colon + 1 ) ) );
		}
		return $out;
	}

	/**
	 * Parses one complex selector into compounds, from the left.
	 *
	 * @param string $selector A selector with no commas.
	 * @return list<Step>
	 * @throws \RuntimeException When the selector uses anything the stand-in cannot match.
	 */
	public static function parse_selector( string $selector ): array {
		$steps      = array();
		$combinator = '';
		$compound   = self::empty_compound();
		$started    = false;
		$s          = trim( $selector );
		$n          = strlen( $s );
		$i          = 0;
		$ident      = '-?[_a-zA-Z][_a-zA-Z0-9-]*';
		while ( $i < $n ) {
			$c = $s[ $i ];
			if ( ctype_space( $c ) || '>' === $c || '+' === $c || '~' === $c ) {
				$found = ' ';
				while ( $i < $n && ( ctype_space( $s[ $i ] ) || in_array( $s[ $i ], array( '>', '+', '~' ), true ) ) ) {
					if ( ! ctype_space( $s[ $i ] ) ) {
						if ( ' ' !== $found ) {
							throw new \RuntimeException( "Two combinators in a row: $selector" );
						}
						$found = $s[ $i ];
					}
					++$i;
				}
				if ( '+' === $found || '~' === $found ) {
					throw new \RuntimeException( "The stand-in does not match sibling combinators: $selector" );
				}
				if ( ! $started ) {
					throw new \RuntimeException( "A selector starts with a combinator: $selector" );
				}
				$steps[]    = array(
					'combinator' => $combinator,
					'compound'   => $compound,
				);
				$combinator = $found;
				$compound   = self::empty_compound();
				$started    = false;
				continue;
			}
			$rest = substr( $s, $i );
			if ( preg_match( '/^\.(' . $ident . ')/', $rest, $m ) ) {
				$compound['classes'][] = $m[1];
			} elseif ( preg_match( '/^#(' . $ident . ')/', $rest, $m ) ) {
				$compound['ids'][] = $m[1];
			} elseif ( preg_match( '/^\[\s*(' . $ident . ')\s*\]/', $rest, $m ) ) {
				$compound['attrs'][] = array( $m[1], null );
			} elseif ( preg_match( '/^\[\s*(' . $ident . ')\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|(' . $ident . '))\s*\]/', $rest, $m ) ) {
				$compound['attrs'][] = array( $m[1], ( $m[2] ?? '' ) . ( $m[3] ?? '' ) . ( $m[4] ?? '' ) );
			} elseif ( preg_match( '/^:(' . $ident . ')(?![(\w-])/', $rest, $m ) && in_array( strtolower( $m[1] ), self::PSEUDOS, true ) ) {
				$compound['pseudos'][] = strtolower( $m[1] );
			} elseif ( preg_match( '/^(\*|' . $ident . ')/', $rest, $m ) && null === $compound['type'] && ! $started ) {
				$compound['type'] = strtolower( $m[1] );
			} else {
				throw new \RuntimeException( "The stand-in cannot read \"$rest\" in: $selector" );
			}
			$started = true;
			$i      += strlen( $m[0] );
		}
		if ( ! $started ) {
			throw new \RuntimeException( "A selector ends with a combinator, or is empty: $selector" );
		}
		$steps[] = array(
			'combinator' => $combinator,
			'compound'   => $compound,
		);
		return $steps;
	}

	/**
	 * A compound that matches anything.
	 *
	 * @return Compound
	 */
	private static function empty_compound(): array {
		return array(
			'type'    => null,
			'ids'     => array(),
			'classes' => array(),
			'attrs'   => array(),
			'pseudos' => array(),
		);
	}

	/**
	 * A selector's specificity, as [ids, classes, types].
	 *
	 * @param string $selector One complex selector.
	 * @return array{0: int, 1: int, 2: int}
	 */
	public static function specificity( string $selector ): array {
		$out = array( 0, 0, 0 );
		foreach ( self::parse_selector( $selector ) as $step ) {
			$compound = $step['compound'];
			$out[0]  += count( $compound['ids'] );
			$out[1]  += count( $compound['classes'] ) + count( $compound['attrs'] ) + count( $compound['pseudos'] );
			$out[2]  += ( null === $compound['type'] || '*' === $compound['type'] ) ? 0 : 1;
		}
		return $out;
	}

	/**
	 * Whether a selector matches the last node of a path.
	 *
	 * @param string $selector One complex selector.
	 * @param array  $path     The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 */
	public static function matches( string $selector, array $path ): bool {
		$steps = self::parse_selector( $selector );
		return self::match_from( $steps, count( $steps ) - 1, $path, count( $path ) - 1 );
	}

	/**
	 * Whether steps 0 to $step match with step $step on node $at.
	 *
	 * @param array $steps The parsed selector.
	 * @phpstan-param list<Step> $steps
	 * @param int   $step  The compound to match.
	 * @param array $path  The nodes.
	 * @phpstan-param list<Node> $path
	 * @param int   $at    The node to match it on.
	 */
	private static function match_from( array $steps, int $step, array $path, int $at ): bool {
		if ( ! isset( $steps[ $step ] ) || $at < 0 || ! isset( $path[ $at ] ) || ! self::compound_matches( $steps[ $step ]['compound'], $path[ $at ], 0 === $at ) ) {
			return false;
		}
		if ( 0 === $step ) {
			return true;
		}
		if ( '>' === $steps[ $step ]['combinator'] ) {
			return self::match_from( $steps, $step - 1, $path, $at - 1 );
		}
		for ( $up = $at - 1; $up >= 0; $up-- ) {
			if ( self::match_from( $steps, $step - 1, $path, $up ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a compound matches one node.
	 *
	 * @param array $compound The compound.
	 * @phpstan-param Compound $compound
	 * @param array $node     The node.
	 * @phpstan-param Node $node
	 * @param bool  $is_root  Whether the node is the document's root.
	 */
	private static function compound_matches( array $compound, array $node, bool $is_root ): bool {
		if ( null !== $compound['type'] && '*' !== $compound['type'] && $compound['type'] !== $node['tag'] ) {
			return false;
		}
		foreach ( $compound['ids'] as $id ) {
			if ( ( $node['attrs']['id'] ?? null ) !== $id ) {
				return false;
			}
		}
		foreach ( $compound['classes'] as $class ) {
			if ( ! in_array( $class, $node['classes'], true ) ) {
				return false;
			}
		}
		foreach ( $compound['attrs'] as [ $name, $value ] ) {
			if ( ! array_key_exists( $name, $node['attrs'] ) || ( null !== $value && $node['attrs'][ $name ] !== $value ) ) {
				return false;
			}
		}
		foreach ( $compound['pseudos'] as $pseudo ) {
			$has = 'root' === $pseudo ? $is_root : in_array( $pseudo, $node['states'], true );
			if ( ! $has ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The rules whose selectors match the last node of a path, in cascade order.
	 *
	 * @param array $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return list<Rule>
	 */
	public function matching_rules( array $path ): array {
		$found = array();
		foreach ( $this->rules as $rule ) {
			$best = null;
			foreach ( $rule['selectors'] as $selector ) {
				if ( self::matches( $selector, $path ) ) {
					$weight = self::specificity( $selector );
					$best   = null === $best || $weight > $best ? $weight : $best;
				}
			}
			if ( null !== $best ) {
				$found[] = array( $best, $rule );
			}
		}
		usort(
			$found,
			static fn ( array $a, array $b ): int => array( $a[0], $a[1]['order'] ) <=> array( $b[0], $b[1]['order'] )
		);
		return array_map( static fn ( array $pair ): array => $pair[1], $found );
	}

	/**
	 * The computed custom properties of the last node of a path, inherited and with var() resolved.
	 *
	 * @param array $path The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @return array<string, string>
	 */
	public function custom_properties( array $path ): array {
		$inherited = array();
		$count     = count( $path );
		for ( $depth = 1; $depth <= $count; $depth++ ) {
			$inherited = $this->resolve_custom( $inherited, $this->declared( array_slice( $path, 0, $depth ), true ) );
		}
		return $inherited;
	}

	/**
	 * The value the cascade gives a property, other than a custom one, on the last node of a
	 * path, with var() resolved. Null when no rule sets it, or when a var() it uses is unset.
	 *
	 * @param array  $path     The nodes from the root to the subject.
	 * @phpstan-param list<Node> $path
	 * @param string $property The property, such as outline.
	 */
	public function value( array $path, string $property ): ?string {
		$declared = $this->declared( $path, false );
		if ( ! isset( $declared[ $property ] ) ) {
			return null;
		}
		return self::substitute( $declared[ $property ], $this->custom_properties( $path ) );
	}

	/**
	 * The winning declarations on the last node of a path, custom or not.
	 *
	 * @param array $path   The nodes.
	 * @phpstan-param list<Node> $path
	 * @param bool  $custom True for custom properties only, false for the others only.
	 * @return array<string, string>
	 */
	private function declared( array $path, bool $custom ): array {
		$out = array();
		foreach ( $this->matching_rules( $path ) as $rule ) {
			foreach ( $rule['declarations'] as [ $name, $value ] ) {
				if ( str_starts_with( $name, '--' ) === $custom ) {
					$out[ $name ] = $value;
				}
			}
		}
		return $out;
	}

	/**
	 * Lays one node's declared custom properties over its parent's, resolving var() against the
	 * node's own values, as a browser does.
	 *
	 * @param array<string, string> $inherited The parent's computed custom properties.
	 * @param array<string, string> $declared  The node's declared ones.
	 * @return array<string, string>
	 */
	private function resolve_custom( array $inherited, array $declared ): array {
		$out = $inherited;
		foreach ( array_keys( $declared ) as $name ) {
			unset( $out[ $name ] );
		}
		$done    = array();
		$resolve = function ( string $name, array $seen ) use ( &$resolve, &$done, &$out, $declared ): ?string {
			if ( array_key_exists( $name, $done ) ) {
				return $done[ $name ];
			}
			if ( ! array_key_exists( $name, $declared ) ) {
				return $out[ $name ] ?? null;
			}
			if ( in_array( $name, $seen, true ) ) {
				return null;
			}
			$value         = self::substitute( $declared[ $name ], array(), fn ( string $other ): ?string => $resolve( $other, array_merge( $seen, array( $name ) ) ) );
			$done[ $name ] = $value;
			return $value;
		};
		foreach ( array_keys( $declared ) as $name ) {
			$value = $resolve( $name, array() );
			if ( null !== $value ) {
				$out[ $name ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Replaces each var() in a value. Null when one is unset and has no fallback.
	 *
	 * @param string                           $value  The value.
	 * @param array<string, string>            $known  The custom properties to read from.
	 * @param (callable(string): ?string)|null $lookup Reads one instead, when given.
	 * @throws \RuntimeException When a var() is nested in a way the stand-in cannot resolve.
	 */
	private static function substitute( string $value, array $known, ?callable $lookup = null ): ?string {
		$pattern = '/var\(\s*(--[a-zA-Z0-9_-]+)\s*(?:,\s*([^()]*))?\)/';
		while ( preg_match( $pattern, $value, $m, PREG_OFFSET_CAPTURE ) ) {
			$name  = $m[1][0];
			$found = null !== $lookup ? $lookup( $name ) : ( $known[ $name ] ?? null );
			if ( null === $found ) {
				if ( ! isset( $m[2] ) || '' === trim( $m[2][0] ) ) {
					return null;
				}
				$found = trim( $m[2][0] );
			}
			$value = substr( $value, 0, $m[0][1] ) . $found . substr( $value, $m[0][1] + strlen( $m[0][0] ) );
		}
		if ( str_contains( $value, 'var(' ) ) {
			throw new \RuntimeException( "The stand-in cannot resolve: $value" );
		}
		return trim( $value );
	}
}
