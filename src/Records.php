<?php
/**
 * `list` and `get` for one kind of record.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli;

use SugarCommerce\Support\Arr;

defined( 'ABSPATH' ) || exit;

/**
 * Listing and showing records, through the plugin's public
 * `{prefix}_get_{type}s()`, `{prefix}_count_{type}s()` and
 * `{prefix}_get_{type}()` -- the same rows the admin, the API and the
 * abilities read. The functions sugarcommerce/schema generates for a table
 * are exactly these.
 *
 * A command for one kind of record extends this, says its `type()` and the
 * `columns()` `list` shows, and is constructed with the plugin's prefix:
 *
 * ```php
 * final class Orders extends Records {
 *     public function __construct( ?Output $out = null ) {
 *         parent::__construct( 'myshop', $out );
 *     }
 *     protected function type(): string { return 'order'; }
 *     protected function columns(): array { return [ 'id', 'status', 'total' ]; }
 * }
 * WP_CLI::add_command( 'myshop order', Orders::class );
 * ```
 *
 * `list` reads 500 rows a query, by id where it can, and lets each page go
 * from the object cache once printed; `--format=count` counts rather than
 * reads. Any other `--<column>=<value>` is handed to the query as it is.
 *
 * @since 1.0.0
 */
abstract class Records {

	/**
	 * How many rows `list` reads a query.
	 *
	 * @since 1.0.0
	 */
	protected const PAGE = 500;

	/**
	 * Options that shape the answer rather than choose the rows.
	 *
	 * @since 1.0.0
	 */
	private const OWN = [ 'format', 'fields', 'number', 'offset', 'orderby', 'order', 'search', 'field', 'yes' ];

	/**
	 * What prints.
	 *
	 * @var Output
	 */
	protected Output $out;

	/**
	 * Point the commands at a plugin's functions and say where they print.
	 *
	 * @param string      $prefix The plugin's function prefix: `myshop` for `myshop_get_orders()`.
	 * @param Output|null $out    What prints; WP-CLI's by default.
	 *
	 * @since 1.0.0
	 */
	public function __construct( protected string $prefix, ?Output $out = null ) {
		$this->out = $out ?? new Output();
	}

	/**
	 * The record type, singular: `order` for `{prefix}_get_orders()`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	abstract protected function type(): string;

	/**
	 * The columns `list` shows unless `--fields` says otherwise.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	abstract protected function columns(): array;

	/**
	 * Lists records.
	 *
	 * ## OPTIONS
	 *
	 * [--<field>=<value>]
	 * : Only records whose column has this value: `--status=complete`,
	 * `--customer_id=12`, `--is_test=0`.
	 *
	 * [--search=<text>]
	 * : Only records that match.
	 *
	 * [--number=<number>]
	 * : How many. 0 for all.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--offset=<number>]
	 * : How many to skip.
	 * ---
	 * default: 0
	 * ---
	 *
	 * [--orderby=<column>]
	 * : The column to sort by.
	 * ---
	 * default: id
	 * ---
	 *
	 * [--order=<order>]
	 * : ASC or DESC.
	 * ---
	 * default: DESC
	 * ---
	 *
	 * [--fields=<fields>]
	 * : The columns to show, separated by commas.
	 *
	 * [--format=<format>]
	 * : How to print them.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - ids
	 *   - count
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param array<int, string>   $args  None.
	 * @param array<string, mixed> $assoc Options.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function list_( array $args, array $assoc ): void {
		unset( $args );

		$format = (string) ( $assoc['format'] ?? 'table' );
		$fields = isset( $assoc['fields'] ) ? array_filter( array_map( 'trim', explode( ',', (string) $assoc['fields'] ) ) ) : $this->columns();

		// Counted, not fetched: --number=0 --format=count read a hundred
		// thousand products into memory to say how many there were.
		if ( 'count' === $format ) {
			$this->out->line( (string) $this->count( $assoc ) );

			return;
		}

		$ids   = [];
		$items = [];
		$shown = array_flip( array_values( $fields ) );

		foreach ( $this->pages( $assoc ) as $rows ) {
			foreach ( $rows as $row ) {
				if ( 'ids' === $format ) {
					$ids[] = (int) $row->id;
				} else {
					// The columns that are printed, and not the rest: a
					// description and a changelog a row add up over a
					// hundred thousand rows.
					$items[] = array_intersect_key( $this->flat( $row ), $shown );
				}
			}
		}

		if ( 'ids' === $format ) {
			$this->out->items( $ids, [ 'id' ], 'ids' );

			return;
		}

		$this->out->items( $items, array_values( $fields ), $format );
	}

	/**
	 * Shows one record.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The record's id.
	 *
	 * [--fields=<fields>]
	 * : The fields to show, separated by commas.
	 *
	 * [--format=<format>]
	 * : How to print it.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 *   - csv
	 * ---
	 *
	 * @param array<int, string>   $args  The id.
	 * @param array<string, mixed> $assoc Options.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function get( array $args, array $assoc ): void {
		$row = $this->find( (string) ( $args[0] ?? '' ) );

		$this->out->item( $this->flat( $row ), $assoc );
	}

	/**
	 * How many rows the options ask for, by a count rather than the rows.
	 *
	 * @param array<string, mixed> $assoc Options.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	protected function count( array $assoc ): int {
		$query = $this->args( $assoc );
		$count = $this->prefix . '_count_' . $this->type() . 's';
		$total = max( 0, (int) $count( Arr::except( $query, [ 'number', 'offset', 'orderby', 'order' ] ) ) - $query['offset'] );

		return $query['number'] > 0 ? min( $query['number'], $total ) : $total;
	}

	/**
	 * The rows the options ask for, a page at a time.
	 *
	 * Five hundred rows a query, each page let go of once it is printed:
	 * every row of a big table at once, cached as it was read, was 900 MB
	 * for a hundred thousand products. In id order the pages go by id, so
	 * the last page costs what the first does.
	 *
	 * @param array<string, mixed> $assoc Options.
	 *
	 * @return iterable<int, array<int, object>>
	 * @since 1.0.0
	 */
	protected function pages( array $assoc ): iterable {
		$query  = $this->args( $assoc );
		$get    = $this->prefix . '_get_' . $this->type() . 's';
		$wanted = $query['number'];
		$by_id  = 'id' === $query['orderby'] && 0 === $query['offset'];
		$after  = null;
		$given  = 0;

		do {
			$page = $query;

			$page['number']            = 0 === $wanted ? static::PAGE : min( static::PAGE, $wanted - $given );
			$page['update_meta_cache'] = false;
			$page['cache_results']     = false;

			if ( $by_id && null !== $after ) {
				$page['id_compare'] = [
					'compare' => 'ASC' === $query['order'] ? '>' : '<',
					'value'   => $after,
				];
			} elseif ( ! $by_id ) {
				$page['offset'] = $query['offset'] + $given;
			}

			$rows = array_values( array_filter( (array) $get( $page ), 'is_object' ) );

			if ( [] === $rows ) {
				return;
			}

			$given += count( $rows );
			$after  = (int) $rows[ count( $rows ) - 1 ]->id;

			yield $rows;

			// Read in one query and cached for it; let go once printed.
			$this->forget( $rows );
		} while ( count( $rows ) === $page['number'] && ( 0 === $wanted || $given < $wanted ) );
	}

	/**
	 * Drop a page of rows from the object cache.
	 *
	 * Through the table's query from `{prefix}_components()`, the registry
	 * sugarcommerce/custom-tables gives a plugin, when there is one and its query
	 * can forget rows; otherwise the rows are left as they are.
	 *
	 * @param array<int, object> $rows The rows.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	protected function forget( array $rows ): void {
		$components = $this->prefix . '_components';

		if ( ! function_exists( $components ) ) {
			return;
		}

		$component = $components()->get( $this->type() );
		$query     = is_object( $component ) && method_exists( $component, 'query' ) ? $component->query() : null;

		if ( is_object( $query ) && method_exists( $query, 'forget_items' ) ) {
			$query->forget_items( array_map( static fn( object $row ): int => (int) $row->id, $rows ) );
		}
	}

	/**
	 * The query the options ask for.
	 *
	 * @param array<string, mixed> $assoc Options.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	protected function args( array $assoc ): array {
		$query = [
			'number'  => max( 0, (int) ( $assoc['number'] ?? 20 ) ),
			'offset'  => max( 0, (int) ( $assoc['offset'] ?? 0 ) ),
			'orderby' => sanitize_key( (string) ( $assoc['orderby'] ?? 'id' ) ),
			'order'   => 'ASC' === strtoupper( (string) ( $assoc['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC',
		];

		if ( '' !== (string) ( $assoc['search'] ?? '' ) ) {
			$query['search'] = (string) $assoc['search'];
		}

		foreach ( $assoc as $key => $value ) {
			$key = sanitize_key( (string) $key );

			if ( '' !== $key && ! in_array( $key, self::OWN, true ) && is_scalar( $value ) ) {
				$query[ $key ] = (string) $value;
			}
		}

		return $query;
	}

	/**
	 * Every row the options ask for.
	 *
	 * @param array<string, mixed> $assoc Options.
	 *
	 * @return array<int, object>
	 * @since 1.0.0
	 */
	protected function query( array $assoc ): array {
		$rows = [];

		foreach ( $this->pages( $assoc ) as $page ) {
			array_push( $rows, ...$page );
		}

		return $rows;
	}

	/**
	 * One record by id, or stop.
	 *
	 * @param string $id What was typed.
	 *
	 * @return object
	 * @since 1.0.0
	 */
	protected function find( string $id ): object {
		$get = $this->prefix . '_get_' . $this->type();
		$row = ctype_digit( $id ) ? $get( (int) $id ) : false;

		if ( ! is_object( $row ) ) {
			$this->out->error(
				sprintf(
					/* translators: 1: a kind of record, such as "order", 2: what was typed. */
					__( 'There is no %1$s with the id %2$s.', 'sugarcommerce' ),
					str_replace( '_', ' ', $this->type() ),
					'' !== $id ? $id : '""'
				)
			);
		}

		return $row;
	}

	/**
	 * A record as a flat array: each column's value as text, a list or a
	 * structure as JSON, nothing as an empty string.
	 *
	 * @param object $row The record.
	 *
	 * @return array<string, scalar>
	 * @since 1.0.0
	 */
	protected function flat( object $row ): array {
		$flat = [];

		foreach ( get_object_vars( $row ) as $key => $value ) {
			if ( is_bool( $value ) ) {
				$value = $value ? 1 : 0;
			} elseif ( null === $value ) {
				$value = '';
			} elseif ( ! is_scalar( $value ) ) {
				$value = (string) wp_json_encode( $value );
			}

			$flat[ (string) $key ] = $value;
		}

		return $flat;
	}
}
