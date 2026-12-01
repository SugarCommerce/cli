<?php
/**
 * What a command printed, kept for a test.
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
 * Stands in for WP-CLI: keeps what a command was told to print, in order,
 * and stops the command where WP_CLI::error() would -- by throwing Stopped,
 * which a test catches or expects.
 *
 * A question is answered as WP-CLI answers it for a script: yes with
 * `--yes`, and otherwise no, which stops the command. `new Recorder( true )`
 * answers yes to every question.
 *
 * ```php
 * $out = new Recorder();
 * ( new MyCommand( $out ) )->list_( [], [ 'format' => 'json' ] );
 * $out->table['items'];         // the rows, as they would have printed
 * $out->last( 'success' );      // the last success message
 * $out->all( 'line' );          // every line, in order
 * ```
 *
 * @since 1.0.0
 */
class Recorder extends Output {

	/**
	 * Everything said, in order: [ kind, what ]. Kinds are `items`, `item`,
	 * `value`, `line`, `success`, `warning`, `error` and `confirm`.
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	public array $said = [];

	/**
	 * The last rows printed, with their fields and format.
	 *
	 * @var array{items: array<int, mixed>, fields: array<int, string>, format: string}|null
	 */
	public ?array $table = null;

	/**
	 * Set up.
	 *
	 * @param bool $yes Answer yes to every question, `--yes` or not.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private bool $yes = false ) {}

	/**
	 * Keep rows.
	 *
	 * @param array<int, mixed>  $items  The rows.
	 * @param array<int, string> $fields The columns.
	 * @param string             $format The format.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function items( array $items, array $fields, string $format ): void {
		$this->table  = compact( 'items', 'fields', 'format' );
		$this->said[] = [ 'items', $items ];
	}

	/**
	 * Keep a record.
	 *
	 * @param array<string, mixed> $item  The record.
	 * @param array<string, mixed> $assoc Options.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function item( array $item, array $assoc ): void {
		$this->said[] = [ 'item', $item ];
	}

	/**
	 * Keep an answer.
	 *
	 * @param mixed  $value  The answer.
	 * @param string $format The format.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function value( mixed $value, string $format ): void {
		$this->said[] = [ 'value', $value ];
	}

	/**
	 * Keep a line.
	 *
	 * @param string $message The line.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function line( string $message ): void {
		$this->said[] = [ 'line', $message ];
	}

	/**
	 * Keep a success.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function success( string $message ): void {
		$this->said[] = [ 'success', $message ];
	}

	/**
	 * Keep a warning.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function warning( string $message ): void {
		$this->said[] = [ 'warning', $message ];
	}

	/**
	 * Keep why, and stop, as WP_CLI::error() does.
	 *
	 * @param string $message Why.
	 *
	 * @return never
	 * @throws Stopped Always.
	 * @since 1.0.0
	 */
	public function error( string $message ): never {
		$this->said[] = [ 'error', $message ];

		throw new Stopped( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Kept for a test to read, never printed.
	}

	/**
	 * Keep the question; without `--yes`, unless told otherwise, the answer
	 * is no.
	 *
	 * @param string               $question The question.
	 * @param array<string, mixed> $assoc    Options.
	 *
	 * @return void
	 * @throws Stopped On a no.
	 * @since 1.0.0
	 */
	public function confirm( string $question, array $assoc ): void {
		$this->said[] = [ 'confirm', $question ];

		if ( ! $this->yes && empty( $assoc['yes'] ) ) {
			throw new Stopped( 'Declined: ' . $question ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Kept for a test to read, never printed.
		}
	}

	/**
	 * Everything said of a kind, in order.
	 *
	 * @param string $kind `success`, `error`, `warning`, `line`, `item`, `value`, `items`, `confirm`.
	 *
	 * @return array<int, mixed>
	 * @since 1.0.0
	 */
	public function all( string $kind ): array {
		return array_values(
			array_map(
				static fn( array $said ): mixed => $said[1],
				array_filter( $this->said, static fn( array $said ): bool => $kind === $said[0] )
			)
		);
	}

	/**
	 * The last thing said of a kind.
	 *
	 * @param string $kind As all().
	 *
	 * @return mixed Null when nothing was.
	 * @since 1.0.0
	 */
	public function last( string $kind ): mixed {
		$all = $this->all( $kind );

		return [] === $all ? null : end( $all );
	}

	/**
	 * Forget everything said, for the next command.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function reset(): void {
		$this->said  = [];
		$this->table = null;
	}
}
