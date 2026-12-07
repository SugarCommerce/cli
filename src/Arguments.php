<?php
/**
 * A command's arguments, from an ability's input schema.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli;

use InvalidArgumentException;
use SugarCommerce\Cli\Traits\Arguments\Help;
use SugarCommerce\Cli\Traits\Arguments\Values;

defined( 'ABSPATH' ) || exit;

/**
 * What a command takes, read from what its ability takes -- and the
 * ability's input, read back from what was typed.
 *
 * - Each required property that is one value (text or a number) is a
 *   positional argument, in the order the schema lists them as required:
 *   `wp myshop order refund <order>`. The last required property, when it
 *   is a list of values, takes the rest: `<products>...`.
 * - Every other property is an option named as it is: `--reason=<reason>`.
 *   One with a name WP-CLI or the command already uses (`user`, `url`,
 *   `format`, `fields`, `yes`, `porcelain`...) is `--input-<name>`.
 * - A yes-or-no is a flag: `--featured`, `--no-featured`.
 * - A list is comma-separated or JSON (`--tags=a,b` or `--tags='["a"]'`); a
 *   structure is JSON.
 * - Any value `@path` is read from that file: `--content=@page.html`.
 * - A value from a fixed set is checked against it, and the set shown.
 *
 * @since 1.0.0
 */
final class Arguments {

	use Help;
	use Values;

	/**
	 * Options WP-CLI or the command keeps for itself.
	 *
	 * @since 1.0.0
	 */
	public const RESERVED = [
		'user',
		'url',
		'path',
		'ssh',
		'http',
		'skip-plugins',
		'skip-themes',
		'skip-packages',
		'require',
		'exec',
		'context',
		'color',
		'debug',
		'prompt',
		'quiet',
		'format',
		'fields',
		'field',
		'yes',
		'porcelain',
		'help',
	];

	/**
	 * What a command takes, from its ability's input schema.
	 *
	 * @param array<string, mixed> $schema     The ability's input schema.
	 * @param string[]|null        $positional The properties to take as positional arguments, in order, the
	 *                                         last of them `name...` to take the rest; null to work them out.
	 *
	 * @return array{positional: string[], repeating: string, options: array<string, string>, synopsis: array<int, array<string, mixed>>}
	 *         `options` is each option's name => its property.
	 * @since 1.0.0
	 */
	public static function plan( array $schema, ?array $positional = null ): array {
		$properties = self::properties( $schema );
		$required   = array_values( array_filter( array_map( 'strval', (array) ( $schema['required'] ?? [] ) ), static fn( string $name ): bool => isset( $properties[ $name ] ) ) );
		$repeating  = '';

		if ( null === $positional ) {
			$positional = array_values( array_filter( $required, static fn( string $name ): bool => self::is_value( $properties[ $name ] ) ) );
			$last       = end( $required );

			if ( false !== $last && ! in_array( $last, $positional, true ) && self::is_list( $properties[ $last ] ) ) {
				$repeating = $last;
			}
		} else {
			$positional = array_values( array_map( 'strval', $positional ) );
			$last       = (string) end( $positional );

			if ( str_ends_with( $last, '...' ) ) {
				array_pop( $positional );

				$repeating = substr( $last, 0, -3 );
			}

			$positional = array_values( array_filter( $positional, static fn( string $name ): bool => isset( $properties[ $name ] ) ) );
			$repeating  = isset( $properties[ $repeating ] ) ? $repeating : '';
		}

		$synopsis = [];
		$options  = [];

		foreach ( array_merge( $positional, '' !== $repeating ? [ $repeating ] : [] ) as $name ) {
			$entry = [
				'type'        => 'positional',
				'name'        => $name,
				'description' => self::describe( $properties[ $name ] ),
				'optional'    => ! in_array( $name, $required, true ),
				'repeating'   => $name === $repeating,
			];

			$enum = self::enum( $properties[ $name ] );

			if ( null !== $enum ) {
				$entry['options'] = $enum;
			}

			$synopsis[] = $entry;
		}

		foreach ( $properties as $name => $property ) {
			if ( in_array( $name, $positional, true ) || $name === $repeating ) {
				continue;
			}

			$option = self::option( $name );

			$options[ $option ] = $name;

			$entry = [
				'type'        => self::is_flag( $property ) ? 'flag' : 'assoc',
				'name'        => $option,
				'description' => self::describe( $property, $option !== $name ? $name : '' ),
				// WP-CLI has no required flag: the ability says so when one is missing.
				'optional'    => self::is_flag( $property ) || ! in_array( $name, $required, true ),
			];

			$enum = self::enum( $property );

			if ( 'assoc' === $entry['type'] && null !== $enum ) {
				$entry['options'] = $enum;
			}

			$synopsis[] = $entry;
		}

		return [
			'positional' => $positional,
			'repeating'  => $repeating,
			'options'    => $options,
			'synopsis'   => $synopsis,
		];
	}

	/**
	 * The ability's input from what was typed.
	 *
	 * @param array<string, mixed> $schema The ability's input schema.
	 * @param array<string, mixed> $plan   What plan() made of it.
	 * @param array<int, string>   $args   Positional arguments.
	 * @param array<string, mixed> $assoc  Options, the command's own (`format`, `yes`...) left out.
	 *
	 * @return array<string, mixed>
	 * @throws InvalidArgumentException For an option the command does not take, a value not in its set, a file
	 *                                  that cannot be read, or a required value missing.
	 * @since 1.0.0
	 */
	public static function input( array $schema, array $plan, array $args, array $assoc ): array {
		$properties = self::properties( $schema );
		$input      = [];

		foreach ( $plan['positional'] as $index => $name ) {
			if ( array_key_exists( $index, $args ) ) {
				$input[ $name ] = $args[ $index ];
			}
		}

		if ( '' !== $plan['repeating'] ) {
			$rest = array_values( array_slice( $args, count( $plan['positional'] ) ) );

			if ( [] !== $rest ) {
				$input[ $plan['repeating'] ] = 1 === count( $rest ) ? $rest[0] : $rest;
			}
		}

		foreach ( $assoc as $option => $value ) {
			$name = $plan['options'][ (string) $option ] ?? null;

			if ( null === $name ) {
				/* translators: %s: an option, such as --status. */
				throw new InvalidArgumentException( sprintf( __( 'This command does not take --%s.', 'sugarcommerce' ), (string) $option ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Printed by WP-CLI, as text.
			}

			$input[ $name ] = $value;
		}

		foreach ( $input as $name => $value ) {
			$input[ $name ] = self::cast( self::from_file( $value ), $properties[ $name ] );

			self::check( $name, $input[ $name ], $properties[ $name ], $plan );
		}

		foreach ( (array) ( $schema['required'] ?? [] ) as $name ) {
			if ( isset( $properties[ $name ] ) && ! array_key_exists( $name, $input ) ) {
				$option = array_search( $name, $plan['options'], true );
				$why    = sprintf(
					/* translators: %s: an argument, such as <order> or --amount. */
					__( 'Missing %s.', 'sugarcommerce' ),
					false !== $option ? '--' . $option : '<' . $name . '>'
				);

				throw new InvalidArgumentException( $why ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Printed by WP-CLI, as text.
			}
		}

		return $input;
	}

	/**
	 * The properties of a schema, by name.
	 *
	 * @param array<string, mixed> $schema The schema.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	private static function properties( array $schema ): array {
		$properties = [];

		foreach ( (array) ( $schema['properties'] ?? [] ) as $name => $property ) {
			$properties[ (string) $name ] = is_array( $property ) ? $property : [];
		}

		return $properties;
	}

	/**
	 * A property's types.
	 *
	 * @param array<string, mixed> $property The property.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function types( array $property ): array {
		if ( ! isset( $property['type'] ) && isset( $property['enum'] ) ) {
			return [ 'string' ];
		}

		return array_values( array_diff( array_map( 'strval', (array) ( $property['type'] ?? 'string' ) ), [ 'null' ] ) );
	}

	/**
	 * Whether a property is one value: text or a number, not a yes-or-no.
	 *
	 * @param array<string, mixed> $property The property.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_value( array $property ): bool {
		$types = self::types( $property );

		return [] !== $types && [] === array_diff( $types, [ 'string', 'integer', 'number' ] );
	}

	/**
	 * Whether a property is a list of values.
	 *
	 * @param array<string, mixed> $property The property.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_list( array $property ): bool {
		return [ 'array' ] === self::types( $property ) && self::is_value( (array) ( $property['items'] ?? [] ) );
	}

	/**
	 * Whether a property is a yes-or-no.
	 *
	 * @param array<string, mixed> $property The property.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_flag( array $property ): bool {
		return [ 'boolean' ] === self::types( $property );
	}

	/**
	 * The values a property may take, when they are a fixed set.
	 *
	 * @param array<string, mixed> $property The property.
	 *
	 * @return array<int, scalar>|null
	 * @since 1.0.0
	 */
	private static function enum( array $property ): ?array {
		$enum = $property['enum'] ?? null;

		if ( ! is_array( $enum ) || [] === $enum ) {
			return null;
		}

		return array_values( array_filter( $enum, 'is_scalar' ) );
	}

	/**
	 * The option a property is.
	 *
	 * @param string $name The property.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function option( string $name ): string {
		return in_array( $name, self::RESERVED, true ) || str_starts_with( $name, 'no-' ) ? 'input-' . $name : $name;
	}
}
