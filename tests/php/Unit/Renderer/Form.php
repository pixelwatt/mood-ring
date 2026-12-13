<?php
/**
 * What the native renderer printed, parsed as a browser would read it.
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Tests\Unit\Renderer;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names.

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use MoodRing\V1\NativeRenderer;
use MoodRing\V1\Schema;

/**
 * One render() call's output, with the questions the tests ask of it.
 */
final class Form {

	/**
	 * The markup as printed.
	 *
	 * @var string
	 */
	public string $html;

	/**
	 * The parsed markup.
	 *
	 * @var DOMDocument
	 */
	public DOMDocument $document;

	/**
	 * Queries over it.
	 *
	 * @var DOMXPath
	 */
	public DOMXPath $xpath;

	/**
	 * The form's name.
	 *
	 * @var string
	 */
	public string $name;

	/**
	 * Loads the WordPress stand-ins once.
	 */
	public static function load(): void {
		require_once __DIR__ . '/wordpress.php';
	}

	/**
	 * Draws a schema and parses what was printed.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $args   The render() arguments.
	 */
	public static function draw( Schema $schema, array $args = array() ): self {
		self::load();
		ob_start();
		( new NativeRenderer() )->render( $schema, $args );
		$html = (string) ob_get_clean();
		return new self( $html, is_string( $args['name'] ?? null ) ? $args['name'] : 'moodring' );
	}

	/**
	 * Parses markup.
	 *
	 * @param string $html The markup.
	 * @param string $name The form's name.
	 */
	public function __construct( string $html, string $name ) {
		$this->html     = $html;
		$this->name     = $name;
		$this->document = new DOMDocument();
		$previous       = libxml_use_internal_errors( true );
		$this->document->loadHTML( '<?xml encoding="UTF-8"?><!DOCTYPE html><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$this->xpath = new DOMXPath( $this->document );
	}

	/**
	 * Every element that matches a query.
	 *
	 * @param string       $query   An XPath query.
	 * @param DOMNode|null $context Where to start.
	 * @return list<DOMElement>
	 */
	public function all( string $query, ?DOMNode $context = null ): array {
		$found = array();
		$nodes = $this->xpath->query( $query, $context );
		if ( false !== $nodes ) {
			foreach ( $nodes as $node ) {
				if ( $node instanceof DOMElement ) {
					$found[] = $node;
				}
			}
		}
		return $found;
	}

	/**
	 * Every element in the body, in document order.
	 *
	 * @return list<DOMElement>
	 */
	public function elements(): array {
		return $this->all( '//body//*' );
	}

	/**
	 * A string as an XPath literal.
	 *
	 * @param string $text The string.
	 */
	public static function literal( string $text ): string {
		if ( ! str_contains( $text, "'" ) ) {
			return "'" . $text . "'";
		}
		if ( ! str_contains( $text, '"' ) ) {
			return '"' . $text . '"';
		}
		return "concat('" . str_replace( "'", "', \"'\", '", $text ) . "')";
	}

	/**
	 * The controls a field sends, which are not hidden.
	 *
	 * @param string $field The field's name.
	 * @return list<DOMElement>
	 */
	public function controls( string $field ): array {
		$names = array( $this->name . '[' . $field . ']', $this->name . '[' . $field . '][]' );
		$found = array();
		foreach ( $this->elements() as $element ) {
			if ( in_array( $element->getAttribute( 'name' ), $names, true ) && 'hidden' !== $element->getAttribute( 'type' ) ) {
				$found[] = $element;
			}
		}
		return $found;
	}

	/**
	 * The one control a single-control field sends.
	 *
	 * @param string $field The field's name.
	 * @throws \RuntimeException When the field has no control, or more than one.
	 */
	public function control( string $field ): DOMElement {
		$controls = $this->controls( $field );
		if ( 1 !== count( $controls ) ) {
			throw new \RuntimeException( $field . ' has ' . count( $controls ) . ' controls, not one.' );
		}
		return $controls[0];
	}

	/**
	 * The labels of a control: each label whose for names its id, and a label around it.
	 *
	 * @param DOMElement $control The control.
	 * @return list<DOMElement>
	 */
	public function labels_of( DOMElement $control ): array {
		$labels = array();
		$id     = $control->getAttribute( 'id' );
		if ( '' !== $id ) {
			$labels = $this->all( '//label[@for=' . self::literal( $id ) . ']' );
		}
		for ( $node = $control->parentNode; $node instanceof DOMElement; $node = $node->parentNode ) {
			if ( 'label' === $node->tagName && ( ! $node->hasAttribute( 'for' ) || $node->getAttribute( 'for' ) === $id ) && ! in_array( $node, $labels, true ) ) {
				$labels[] = $node;
			}
		}
		return $labels;
	}

	/**
	 * The text a control is named by: its labels' text, joined.
	 *
	 * @param DOMElement $control The control.
	 */
	public function name_of( DOMElement $control ): string {
		$text = array();
		foreach ( $this->labels_of( $control ) as $label ) {
			$text[] = self::text( $label );
		}
		return implode( ' ', $text );
	}

	/**
	 * The fieldset around a control.
	 *
	 * @param DOMElement $control The control.
	 */
	public function fieldset_of( DOMElement $control ): ?DOMElement {
		for ( $node = $control->parentNode; $node instanceof DOMElement; $node = $node->parentNode ) {
			if ( 'fieldset' === $node->tagName ) {
				return $node;
			}
		}
		return null;
	}

	/**
	 * The text of the legend of a fieldset.
	 *
	 * @param DOMElement $fieldset The fieldset.
	 */
	public function legend_of( DOMElement $fieldset ): string {
		$legends = $this->all( './legend', $fieldset );
		return 1 === count( $legends ) ? self::text( $legends[0] ) : '';
	}

	/**
	 * The text of the elements an element's aria-describedby names, each one.
	 *
	 * @param DOMElement $element The element.
	 * @return list<string>
	 */
	public function descriptions_of( DOMElement $element ): array {
		$text = array();
		$ids  = preg_split( '/\s+/', trim( $element->getAttribute( 'aria-describedby' ) ) );
		foreach ( false === $ids ? array() : $ids as $id ) {
			if ( '' === $id ) {
				continue;
			}
			$found  = $this->all( '//*[@id=' . self::literal( $id ) . ']' );
			$text[] = 1 === count( $found ) ? self::text( $found[0] ) : '(no single element with id ' . $id . ')';
		}
		return $text;
	}

	/**
	 * An element's text, with whitespace collapsed.
	 *
	 * @param DOMNode $node The element.
	 */
	public static function text( DOMNode $node ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $node->textContent ) );
	}

	/**
	 * What a browser sends when the form is submitted as drawn, parsed as PHP parses a POST.
	 *
	 * @param array<string, string|bool|list<string>> $change By field name: the text to put in a text,
	 *                                                        number or textarea field, the choice or
	 *                                                        choices to tick, or whether to tick a
	 *                                                        field's one box.
	 * @return array<string, mixed>
	 */
	public function submit( array $change = array() ): array {
		$pairs = array();
		foreach ( $this->elements() as $element ) {
			$name = $element->getAttribute( 'name' );
			if ( '' === $name || $element->hasAttribute( 'disabled' ) ) {
				continue;
			}
			$field = preg_match( '/^' . preg_quote( $this->name, '/' ) . '\[([a-z][a-z0-9_]*)\]/', $name, $m ) ? $m[1] : '';
			$tag   = $element->tagName;
			if ( 'input' === $tag ) {
				$type  = strtolower( $element->getAttribute( 'type' ) );
				$value = $element->hasAttribute( 'value' ) ? $element->getAttribute( 'value' ) : 'on';
				if ( 'checkbox' === $type || 'radio' === $type ) {
					if ( ! array_key_exists( $field, $change ) || str_starts_with( $name, $this->name . '[_' ) ) {
						$ticked = $element->hasAttribute( 'checked' );
					} elseif ( is_bool( $change[ $field ] ) ) {
						$ticked = $change[ $field ];
					} else {
						$ticked = in_array( $value, (array) $change[ $field ], true );
					}
					if ( $ticked ) {
						$pairs[] = array( $name, $value );
					}
					continue;
				}
				$pairs[] = array( $name, is_string( $change[ $field ] ?? null ) ? $change[ $field ] : $element->getAttribute( 'value' ) );
			} elseif ( 'textarea' === $tag ) {
				$pairs[] = array( $name, is_string( $change[ $field ] ?? null ) ? $change[ $field ] : (string) $element->textContent );
			} elseif ( 'select' === $tag ) {
				$options = $this->all( './/option', $element );
				$chosen  = null;
				foreach ( $options as $option ) {
					if ( array_key_exists( $field, $change ) ? $option->getAttribute( 'value' ) === $change[ $field ] : $option->hasAttribute( 'selected' ) ) {
						$chosen = $option;
					}
				}
				$chosen ??= $options[0] ?? null;
				if ( null !== $chosen ) {
					$pairs[] = array( $name, $chosen->getAttribute( 'value' ) );
				}
			}
		}
		$query = implode(
			'&',
			array_map(
				static fn( array $pair ): string => rawurlencode( $pair[0] ) . '=' . rawurlencode( $pair[1] ),
				$pairs
			)
		);
		parse_str( $query, $data );
		$sent = array();
		foreach ( $data as $key => $value ) {
			$sent[ (string) $key ] = $value;
		}
		return $sent;
	}
}
