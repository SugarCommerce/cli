<?php
/**
 * A value from the shell as its property wants it.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Traits\Arguments;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * A value from the shell as its property wants it.
 *
 * @since 1.0.0
 */
trait Values {

	/**
	 * A value read from a file, when it is `@path`.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 * @throws InvalidArgumentException When there is no file to read.
	 *
	 * @since 1.0.0
	 */
	private static function from_file( mixed $value ): mixed {
		if ( ! is_string( $value ) || ! str_starts_with( $value, '@' ) || strlen( $value ) < 2 ) {
			return $value;
		}

		$path = substr( $value, 1 );

		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			/* translators: %s: a path. */
			throw new InvalidArgumentException( sprintf( __( 'There is no file to read at %s.', 'sugarcommerce' ), $path ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Printed by WP-CLI, as text.
		}

		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file named on the command line.
	}

	/**
	 * A value from the shell as the type its property wants.
	 *
	 * @param mixed                $value    The value.
	 * @param array<string, mixed> $property Its property.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	private static function cast( mixed $value, array $property ): mixed {
		$types = self::types( $property );
		$items = (array) ( $property['items'] ?? [] );

		if ( is_array( $value ) ) {
			return in_array( 'array', $types, true ) ? array_map( static fn( $item ) => self::cast( $item, $items ), $value ) : $value;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		if ( in_array( 'array', $types, true ) || in_array( 'object', $types, true ) ) {
			$trimmed = trim( $value );

			if ( str_starts_with( $trimmed, '[' ) || str_starts_with( $trimmed, '{' ) ) {
				$decoded = json_decode( $trimmed, true );

				if ( is_array( $decoded ) ) {
					return in_array( 'array', $types, true ) && array_is_list( $decoded ) ? array_map( static fn( $item ) => self::cast( $item, $items ), $decoded ) : $decoded;
				}
			}

			if ( in_array( 'array', $types, true ) ) {
				$list = '' === $trimmed ? [] : array_map( 'trim', explode( ',', $trimmed ) );

				return array_map( static fn( $item ) => self::cast( $item, $items ), $list );
			}
		}

		// Text stays text where text is allowed: a product by its id or its slug.
		if ( in_array( 'string', $types, true ) ) {
			return $value;
		}

		if ( in_array( 'boolean', $types, true ) && in_array( strtolower( $value ), [ '1', 'true', 'yes', 'on', '0', 'false', 'no', 'off', '' ], true ) ) {
			return in_array( strtolower( $value ), [ '1', 'true', 'yes', 'on' ], true );
		}

		if ( in_array( 'integer', $types, true ) && 1 === preg_match( '/^-?\d+$/D', $value ) ) {
			return (int) $value;
		}

		if ( in_array( 'number', $types, true ) && is_numeric( $value ) ) {
			return $value + 0;
		}

		return $value;
	}

	/**
	 * Stop at a value its property's set does not have.
	 *
	 * @param string               $name     The property.
	 * @param mixed                $value    Its value.
	 * @param array<string, mixed> $property The property.
	 * @param array<string, mixed> $plan     The plan, for the option's name.
	 *
	 * @return void
	 * @throws InvalidArgumentException When the value is not one of the set.
	 *
	 * @since 1.0.0
	 */
	private static function check( string $name, mixed $value, array $property, array $plan ): void {
		$enum   = self::enum( $property );
		$items  = self::enum( (array) ( $property['items'] ?? [] ) );
		$values = null !== $enum ? [ $value ] : ( null !== $items && is_array( $value ) ? $value : [] );
		$set    = $enum ?? $items ?? [];

		foreach ( $values as $one ) {
			// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict -- 12 typed is the 12 in a set of numbers.
			if ( is_scalar( $one ) && ! in_array( $one, $set ) ) {
				$option = array_search( $name, $plan['options'], true );
				$why    = sprintf(
					/* translators: 1: an argument, such as <status> or --status, 2: the values it may take. */
					__( '%1$s must be one of: %2$s.', 'sugarcommerce' ),
					false !== $option ? '--' . $option : '<' . $name . '>',
					implode( ', ', array_map( 'strval', $set ) )
				);

				throw new InvalidArgumentException( $why ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Printed by WP-CLI, as text.
			}
		}
	}
}
