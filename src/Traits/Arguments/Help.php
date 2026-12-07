<?php
/**
 * A command's arguments, written out: its synopsis and its OPTIONS.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Traits\Arguments;


defined( 'ABSPATH' ) || exit;

/**
 * A command's arguments, written out: its synopsis and its OPTIONS.
 *
 * @since 1.0.0
 */
trait Help {

	/**
	 * The synopsis as WP-CLI writes it: `<order> [--amount=<amount>] [--yes]`.
	 *
	 * @param array<int, array<string, mixed>> $synopsis The synopsis.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function render( array $synopsis ): string {
		$parts = [];

		foreach ( $synopsis as $entry ) {
			$name = (string) $entry['name'];

			$part = match ( $entry['type'] ) {
				'positional' => '<' . $name . '>' . ( ! empty( $entry['repeating'] ) ? '...' : '' ),
				'flag'       => '--' . $name,
				default      => '--' . $name . '=<' . $name . '>',
			};

			$parts[] = ! empty( $entry['optional'] ) || 'flag' === $entry['type'] ? '[' . $part . ']' : $part;
		}

		return implode( ' ', $parts );
	}

	/**
	 * The OPTIONS section of a command's help, as WP-CLI reads it: each
	 * argument, its description, and the values it may take.
	 *
	 * @param array<int, array<string, mixed>> $synopsis The synopsis.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function options( array $synopsis ): string {
		$bits = explode( ' ', self::render( $synopsis ) );
		$text = '';

		foreach ( array_values( $synopsis ) as $index => $entry ) {
			$text .= $bits[ $index ] . "\n";

			if ( '' !== (string) $entry['description'] ) {
				$text .= ': ' . $entry['description'] . "\n";
			}

			if ( isset( $entry['options'] ) ) {
				$text .= "---\noptions:\n";

				foreach ( $entry['options'] as $value ) {
					$text .= '  - ' . self::yaml( $value ) . "\n";
				}

				$text .= "---\n";
			}

			$text .= "\n";
		}

		return rtrim( $text );
	}

	/**
	 * What a property is, on one line: its description, how to write a list
	 * or a structure, and its default.
	 *
	 * @param array<string, mixed> $property The property.
	 * @param string               $renamed  The property's own name, when its option is called something else.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function describe( array $property, string $renamed = '' ): string {
		$text  = trim( (string) preg_replace( '/\s+/', ' ', (string) ( $property['description'] ?? $property['title'] ?? '' ) ) );
		$types = self::types( $property );
		$items = (array) ( $property['items'] ?? [] );
		$more  = [];

		if ( '' !== $renamed ) {
			/* translators: %s: the name of an ability's input. */
			$more[] = sprintf( __( 'The ability’s `%s`.', 'sugarcommerce' ), $renamed );
		}

		if ( in_array( 'array', $types, true ) ) {
			$more[] = self::is_value( $items )
				? __( 'A list: comma-separated, or JSON.', 'sugarcommerce' )
				: __( 'A list, as JSON.', 'sugarcommerce' );

			$enum = self::enum( $items );

			if ( null !== $enum ) {
				/* translators: %s: the values allowed, separated by commas. */
				$more[] = sprintf( __( 'Each one of: %s.', 'sugarcommerce' ), implode( ', ', $enum ) );
			}
		} elseif ( in_array( 'object', $types, true ) ) {
			$more[] = __( 'JSON.', 'sugarcommerce' );
		}

		if ( array_key_exists( 'default', $property ) && is_scalar( $property['default'] ) && ! is_bool( $property['default'] ) ) {
			/* translators: %s: a default value. */
			$more[] = sprintf( __( 'Default: %s.', 'sugarcommerce' ), (string) $property['default'] );
		}

		return trim( $text . ' ' . implode( ' ', $more ) );
	}

	/**
	 * A value as YAML reads it back the same: quoted when it would not be.
	 *
	 * @param mixed $value A value.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function yaml( mixed $value ): string {
		$text = (string) $value;

		return 1 === preg_match( '/^[A-Za-z0-9_][A-Za-z0-9_.\/ -]*$/D', $text ) && ! in_array( strtolower( $text ), [ 'yes', 'no', 'true', 'false', 'on', 'off', 'null', '~' ], true )
			? $text
			: '"' . addcslashes( $text, '"\\' ) . '"';
	}
}
