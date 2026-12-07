<?php
/**
 * An ability's answer, printed.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli;

defined( 'ABSPATH' ) || exit;

/**
 * Prints what an ability answered, in the format asked for.
 *
 * An answer is rows or one record:
 *
 * - **Rows** when it is a list of records, or -- for a command that lists
 *   (its verb is `list`, or its ability says `meta.cli.rows`) -- the first
 *   list of records in it: `{ "orders": [ ... ], "total": 40 }`.
 * - **One record** otherwise, a field to a line.
 *
 * `--format=table` (the default) and `csv` print rows as a table, and a
 * record as field and value. `json` and `yaml` print the whole answer as
 * the ability gave it -- unless `--fields` says which fields, when they
 * print only those. `ids` prints each row's id, and `count` how many rows.
 *
 * Without `--fields`, rows show the columns their ability names
 * (`meta.cli.fields`), or those its output schema says each row has, or
 * else the first row's -- up to eight, each one value, leaving out text too
 * long for a table. In a table a structure is JSON, except an amount with a
 * `formatted` text, which is that text; yes is 1 and no 0.
 *
 * @since 1.0.0
 */
final class Answer {

	/**
	 * Columns a table shows when nothing says which.
	 *
	 * @since 1.0.0
	 */
	public const COLUMNS = 8;

	/**
	 * Text longer than this is left out of the columns a table picks.
	 *
	 * @since 1.0.0
	 */
	public const LONG = 80;

	/**
	 * The formats.
	 *
	 * @since 1.0.0
	 */
	public const FORMATS = [ 'table', 'json', 'csv', 'yaml', 'ids', 'count' ];

	/**
	 * Set up.
	 *
	 * @param Output $out What prints.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private Output $out ) {}

	/**
	 * Print an answer.
	 *
	 * @param mixed                $answer What the ability answered.
	 * @param array<string, mixed> $assoc  The command's options: `format`, `fields`, `porcelain`.
	 * @param array<string, mixed> $view   How its command shows it: `rows` (true to look for rows, a
	 *                                     property's name, or false for never), `fields` (the default
	 *                                     columns) and `schema` (the ability's output schema).
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function show( mixed $answer, array $assoc, array $view = [] ): void {
		$format = (string) ( $assoc['format'] ?? 'table' );
		$fields = isset( $assoc['fields'] ) ? array_values( array_filter( array_map( 'trim', explode( ',', (string) $assoc['fields'] ) ), 'strlen' ) ) : [];

		if ( is_array( $answer ) && is_string( $answer['warning'] ?? null ) && '' !== $answer['warning'] ) {
			$this->out->warning( $answer['warning'] );
		}

		if ( ! empty( $assoc['porcelain'] ) && is_array( $answer ) && isset( $answer['id'] ) && is_scalar( $answer['id'] ) ) {
			$this->out->line( (string) $answer['id'] );

			return;
		}

		if ( ! is_array( $answer ) ) {
			if ( in_array( $format, [ 'json', 'yaml' ], true ) ) {
				$this->out->value( $answer, $format );
			} elseif ( null !== $answer ) {
				$this->out->line( (string) self::cell( $answer ) );
			}

			return;
		}

		$rows = self::rows( $answer, array_key_exists( 'rows', $view ) ? $view['rows'] : true );

		if ( in_array( $format, [ 'json', 'yaml' ], true ) && [] === $fields ) {
			$this->out->value( $answer, $format );

			return;
		}

		if ( null === $rows ) {
			$this->record( $answer, $format, $fields, $assoc );

			return;
		}

		if ( 'count' === $format ) {
			$this->out->line( (string) count( $rows ) );

			return;
		}

		if ( 'ids' === $format ) {
			$this->out->items( array_values( array_filter( array_column( $rows, 'id' ), 'is_scalar' ) ), [ 'id' ], 'ids' );

			return;
		}

		$fields = [] !== $fields ? $fields : self::columns( $rows, (array) ( $view['fields'] ?? [] ), (array) ( $view['schema'] ?? [] ) );
		$flat   = ! in_array( $format, [ 'json', 'yaml' ], true );
		$items  = [];

		foreach ( $rows as $row ) {
			$item = [];

			foreach ( $fields as $field ) {
				$value          = $row[ $field ] ?? null;
				$item[ $field ] = $flat ? self::cell( $value ) : $value;
			}

			$items[] = $item;
		}

		$this->out->items( $items, $fields, $format );
	}

	/**
	 * The rows in an answer, or null when it is one record.
	 *
	 * @param array<mixed>     $answer The answer.
	 * @param bool|string|null $rows   True to look for the first list of records in it, a property's name, or
	 *                                 false for never.
	 *
	 * @return array<int, array<string, mixed>>|null
	 * @since 1.0.0
	 */
	public static function rows( array $answer, bool|string|null $rows ): ?array {
		if ( false === $rows ) {
			return null;
		}

		if ( self::is_records( $answer ) ) {
			return $answer;
		}

		if ( is_string( $rows ) ) {
			return isset( $answer[ $rows ] ) && is_array( $answer[ $rows ] ) && self::is_records( $answer[ $rows ] ) ? $answer[ $rows ] : null;
		}

		if ( true !== $rows ) {
			return null;
		}

		foreach ( $answer as $value ) {
			if ( is_array( $value ) && self::is_records( $value ) ) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * The columns rows show when `--fields` does not say.
	 *
	 * @param array<int, array<string, mixed>> $rows   The rows.
	 * @param string[]                         $named  The columns the ability names.
	 * @param array<string, mixed>             $schema The ability's output schema.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public static function columns( array $rows, array $named, array $schema = [] ): array {
		if ( [] !== $named ) {
			return array_values( array_map( 'strval', $named ) );
		}

		$first = $rows[0] ?? [];

		if ( [] === $first ) {
			$item = self::row_schema( $schema );

			return [] !== $item ? array_slice( $item, 0, self::COLUMNS ) : [ 'id' ];
		}

		$columns = [];

		foreach ( $first as $key => $value ) {
			$cell = self::cell( $value );

			if ( ( is_array( $value ) && ! is_string( $value['formatted'] ?? null ) ) || ( is_string( $cell ) && strlen( $cell ) > self::LONG ) ) {
				continue;
			}

			$columns[] = (string) $key;

			if ( count( $columns ) >= self::COLUMNS ) {
				break;
			}
		}

		return [] !== $columns ? $columns : array_slice( array_map( 'strval', array_keys( $first ) ), 0, self::COLUMNS );
	}

	/**
	 * A value as a table shows it.
	 *
	 * @param mixed $value The value.
	 *
	 * @return scalar
	 * @since 1.0.0
	 */
	public static function cell( mixed $value ): mixed {
		if ( is_bool( $value ) ) {
			return $value ? 1 : 0;
		}

		if ( null === $value ) {
			return '';
		}

		if ( is_array( $value ) && is_string( $value['formatted'] ?? null ) ) {
			return $value['formatted'];
		}

		if ( ! is_scalar( $value ) ) {
			return (string) wp_json_encode( $value );
		}

		return $value;
	}

	/**
	 * Print one record.
	 *
	 * @param array<mixed>         $answer The record.
	 * @param string               $format The format.
	 * @param string[]             $fields The fields asked for, if any.
	 * @param array<string, mixed> $assoc  The command's options.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private function record( array $answer, string $format, array $fields, array $assoc ): void {
		if ( 'ids' === $format ) {
			$this->out->line( isset( $answer['id'] ) && is_scalar( $answer['id'] ) ? (string) $answer['id'] : '' );

			return;
		}

		if ( 'count' === $format ) {
			$this->out->line( '1' );

			return;
		}

		if ( [] !== $fields ) {
			$answer = array_intersect_key( $answer, array_flip( $fields ) );
		}

		if ( in_array( $format, [ 'json', 'yaml' ], true ) ) {
			$this->out->value( $answer, $format );

			return;
		}

		$this->out->item( array_map( [ self::class, 'cell' ], $answer ), array_intersect_key( $assoc, [ 'format' => true ] ) + [ 'format' => $format ] );
	}

	/**
	 * Whether a value is a list of records.
	 *
	 * @param array<mixed> $value The value.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_records( array $value ): bool {
		if ( ! array_is_list( $value ) ) {
			return false;
		}

		foreach ( $value as $item ) {
			if ( ! is_array( $item ) || array_is_list( $item ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The fields an output schema says each row has, those that are one value.
	 *
	 * @param array<string, mixed> $schema The output schema.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function row_schema( array $schema ): array {
		$items = $schema['items'] ?? null;

		if ( ! is_array( $items ) ) {
			foreach ( (array) ( $schema['properties'] ?? [] ) as $property ) {
				if ( is_array( $property ) && 'array' === ( $property['type'] ?? '' ) && is_array( $property['items'] ?? null ) ) {
					$items = $property['items'];

					break;
				}
			}
		}

		$fields = [];

		foreach ( (array) ( $items['properties'] ?? [] ) as $name => $property ) {
			if ( [] === array_diff( (array) ( $property['type'] ?? 'string' ), [ 'string', 'integer', 'number', 'boolean', 'null' ] ) ) {
				$fields[] = (string) $name;
			}
		}

		return $fields;
	}
}
