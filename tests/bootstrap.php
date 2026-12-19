<?php
/**
 * PHPUnit bootstrap.
 *
 * WP-CLI and the few WordPress functions a command calls are stubbed here:
 * WP_CLI's output keeps what it was asked to print in a global a test reads,
 * and its error() throws where the real one exits. The records a `list`
 * reads are a plugin's functions with the `clitest` prefix over an array,
 * which also counts the queries asked of it -- so nothing here needs WP-CLI,
 * WordPress or a database.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

// phpcs:disable

namespace {

	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __DIR__ ) . '/' );
	}

	require_once dirname( __DIR__ ) . '/vendor/autoload.php';

	$GLOBALS['cli_printed'] = [];
	$GLOBALS['cli_rows']    = [];
	$GLOBALS['cli_queries'] = [];
	$GLOBALS['cli_counts']  = [];
	$GLOBALS['cli_forgot']  = [];
	$GLOBALS['cli_user']    = 0;
	$GLOBALS['cli_added']   = [];
	$GLOBALS['cli_args']    = [];

	if ( ! function_exists( '__' ) ) {
		function __( $text, $domain = 'default' ) {
			return $text;
		}
	}

	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) {
			return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
		}
	}

	if ( ! function_exists( 'wp_json_encode' ) ) {
		function wp_json_encode( $value ) {
			return json_encode( $value );
		}
	}

	if ( ! function_exists( 'get_current_user_id' ) ) {
		function get_current_user_id() {
			return (int) $GLOBALS['cli_user'];
		}
	}

	if ( ! function_exists( 'wp_get_current_user' ) ) {
		function wp_get_current_user() {
			return (object) [ 'ID' => (int) $GLOBALS['cli_user'], 'user_login' => 'user' . (int) $GLOBALS['cli_user'] ];
		}
	}

	if ( ! function_exists( 'is_wp_error' ) ) {
		function is_wp_error( $thing ) {
			return $thing instanceof WP_Error;
		}
	}

	/**
	 * WordPress's error, as far as a command reads one.
	 */
	class WP_Error {

		public function __construct( public string $code = '', public string $message = '' ) {}

		public function get_error_message() {
			return $this->message;
		}
	}

	/**
	 * WP-CLI, as far as Output and Abilities use it.
	 */
	class WP_CLI {

		public static function add_command( $name, $callable, $args = [] ) {
			$GLOBALS['cli_added'][ $name ] = [ $callable, $args ];

			return true;
		}

		public static function get_runner() {
			return (object) [ 'arguments' => $GLOBALS['cli_args'] ];
		}

		public static function log( $message ) {
			$GLOBALS['cli_printed'][] = [ 'log', $message ];
		}

		public static function success( $message ) {
			$GLOBALS['cli_printed'][] = [ 'success', $message ];
		}

		public static function warning( $message ) {
			$GLOBALS['cli_printed'][] = [ 'warning', $message ];
		}

		public static function error( $message ) {
			$GLOBALS['cli_printed'][] = [ 'error', $message ];

			throw new \RuntimeException( 'exit: ' . $message );
		}

		public static function confirm( $question, $assoc = [] ) {
			$GLOBALS['cli_printed'][] = [ 'confirm', $question, $assoc ];
		}

		public static function print_value( $value, $assoc = [] ) {
			$GLOBALS['cli_printed'][] = [ 'print_value', $value, $assoc ];
		}
	}

	/**
	 * A row as a plugin's getter returns it.
	 */
	final class Clitest_Widget {

		public int $id;

		public string $name = '';

		public string $status = 'active';

		public ?string $note = null;

		public bool $featured = false;

		public array $tags = [];

		public function __construct( array $row ) {
			foreach ( $row as $key => $value ) {
				$this->{$key} = $value;
			}
		}
	}

	/**
	 * Widgets as `{prefix}_get_{type}s()` returns them: `number`, `offset`,
	 * `orderby`, `order`, `id_compare` and a column's value, and nothing else.
	 */
	function clitest_get_widgets( array $args = [] ): array {
		$GLOBALS['cli_queries'][] = $args;

		$rows = clitest_matching( $args );

		usort(
			$rows,
			static function ( Clitest_Widget $a, Clitest_Widget $b ) use ( $args ): int {
				$by    = (string) ( $args['orderby'] ?? 'id' );
				$order = strcmp( (string) $a->{$by}, (string) $b->{$by} ) ?: $a->id <=> $b->id;
				$order = 'id' === $by ? $a->id <=> $b->id : $order;

				return 'ASC' === ( $args['order'] ?? 'DESC' ) ? $order : -$order;
			}
		);

		if ( isset( $args['id_compare'] ) ) {
			$after = (int) $args['id_compare']['value'];
			$rows  = array_values( array_filter( $rows, static fn( Clitest_Widget $row ): bool => '>' === $args['id_compare']['compare'] ? $row->id > $after : $row->id < $after ) );
		}

		return array_slice( $rows, (int) ( $args['offset'] ?? 0 ), (int) ( $args['number'] ?? 20 ) ?: null );
	}

	function clitest_count_widgets( array $args = [] ): int {
		$GLOBALS['cli_counts'][] = $args;

		return count( clitest_matching( $args ) );
	}

	function clitest_get_widget( int $id ) {
		foreach ( $GLOBALS['cli_rows'] as $row ) {
			if ( $row->id === $id ) {
				return $row;
			}
		}

		return false;
	}

	/**
	 * The rows whose columns have the values asked for; a key that is no
	 * column is passed over, as BerlinDB passes over a query var it does
	 * not know.
	 */
	function clitest_matching( array $args ): array {
		$own = [ 'number', 'offset', 'orderby', 'order', 'id_compare', 'update_meta_cache', 'cache_results', 'search' ];

		return array_values(
			array_filter(
				$GLOBALS['cli_rows'],
				static function ( Clitest_Widget $row ) use ( $args, $own ): bool {
					foreach ( $args as $key => $value ) {
						if ( ! in_array( $key, $own, true ) && property_exists( $row, $key ) && (string) $row->{$key} !== (string) $value ) {
							return false;
						}
					}

					return ! isset( $args['search'] ) || str_contains( $row->name, (string) $args['search'] );
				}
			)
		);
	}

	/**
	 * The registry a plugin on sugarcommerce/custom-tables has, as far as forgetting
	 * rows goes.
	 */
	function clitest_components(): object {
		return new class() {
			public function get( string $type ): ?object {
				return 'widget' !== $type ? null : new class() {
					public function query(): object {
						return new class() {
							public function forget_items( array $ids ): void {
								$GLOBALS['cli_forgot'][] = $ids;
							}
						};
					}
				};
			}
		};
	}

	/**
	 * Forget what was printed and asked.
	 */
	function cli_reset(): void {
		$GLOBALS['cli_printed'] = [];
		$GLOBALS['cli_rows']    = [];
		$GLOBALS['cli_queries'] = [];
		$GLOBALS['cli_counts']  = [];
		$GLOBALS['cli_forgot']  = [];
		$GLOBALS['cli_user']    = 0;
		$GLOBALS['cli_added']   = [];
		$GLOBALS['cli_args']    = [];
	}
}

namespace WP_CLI {

	/**
	 * WP-CLI's Formatter, as far as Output uses it.
	 */
	class Formatter {

		public function __construct( private array $assoc, private array $fields ) {}

		public function display_item( $item ) {
			$GLOBALS['cli_printed'][] = [ 'display_item', $item, $this->assoc, $this->fields ];
		}
	}
}

namespace WP_CLI\Dispatcher {

	/**
	 * A group of commands, as far as Group extends it.
	 */
	class CommandNamespace {
	}
}

namespace WP_CLI\Utils {

	function format_items( $format, $items, $fields ) {
		$GLOBALS['cli_printed'][] = [ 'format_items', $format, $items, $fields ];
	}
}
