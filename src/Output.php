<?php
/**
 * What a command prints, and how it stops.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli;

use WP_CLI;
use WP_CLI\Formatter;

use function WP_CLI\Utils\format_items;

defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI's output, behind one small class.
 *
 * Every command speaks through this rather than calling WP_CLI directly, so
 * a test can hand a command a Recorder that keeps what it was told instead
 * of printing it, and the commands can be tested without WP-CLI loaded.
 *
 * @since 1.0.0
 */
class Output {

	/**
	 * Print rows, in the format asked for.
	 *
	 * @param array<int, mixed>  $items  The rows: arrays, or ids for `ids`.
	 * @param array<int, string> $fields The columns.
	 * @param string             $format `table`, `csv`, `json`, `yaml`, `ids` or `count`.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function items( array $items, array $fields, string $format ): void {
		format_items( $format, $items, $fields );
	}

	/**
	 * Print one record, a field to a line.
	 *
	 * @param array<string, mixed> $item  The record.
	 * @param array<string, mixed> $assoc The command's options: `fields`, `format`.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function item( array $item, array $assoc ): void {
		$formatter = new Formatter( $assoc, array_keys( $item ) );

		$formatter->display_item( $item );
	}

	/**
	 * Print a whole answer, nested as it is, as JSON or YAML.
	 *
	 * @param mixed  $value  The answer.
	 * @param string $format `json` or `yaml`.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function value( mixed $value, string $format ): void {
		WP_CLI::print_value( $value, [ 'format' => $format ] );
	}

	/**
	 * A line.
	 *
	 * @param string $message The line.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function line( string $message ): void {
		WP_CLI::log( $message );
	}

	/**
	 * Done, and well.
	 *
	 * @param string $message What was done.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function success( string $message ): void {
		WP_CLI::success( $message );
	}

	/**
	 * Something to know, and carry on.
	 *
	 * @param string $message What.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function warning( string $message ): void {
		WP_CLI::warning( $message );
	}

	/**
	 * Stop, with why.
	 *
	 * @param string $message Why.
	 *
	 * @return never
	 * @since 1.0.0
	 */
	public function error( string $message ): never {
		WP_CLI::error( $message );

		exit( 1 ); // WP_CLI::error() has already exited; this says so to PHP.
	}

	/**
	 * Ask before something that cannot be undone, unless `--yes` was given.
	 * A no stops the command.
	 *
	 * @param string               $question The question.
	 * @param array<string, mixed> $assoc    The command's options.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function confirm( string $question, array $assoc ): void {
		WP_CLI::confirm( $question, $assoc );
	}
}
