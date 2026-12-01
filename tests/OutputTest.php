<?php
/**
 * WP-CLI's output, behind one class.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SugarCommerce\Cli\Output;

/**
 * Each method says it to WP-CLI, and nothing else.
 */
final class OutputTest extends TestCase {

	protected function setUp(): void {
		cli_reset();
	}

	public function test_each_kind_is_handed_to_wp_cli(): void {
		$out = new Output();

		$out->items( [ [ 'id' => 1 ] ], [ 'id' ], 'csv' );
		$out->item( [ 'id' => 2, 'name' => 'Two' ], [ 'format' => 'json' ] );
		$out->value( [ 'a' => [ 'b' ] ], 'yaml' );
		$out->line( 'A line.' );
		$out->success( 'Done.' );
		$out->warning( 'Careful.' );
		$out->confirm( 'Sure?', [ 'yes' => true ] );

		$this->assertSame(
			[
				[ 'format_items', 'csv', [ [ 'id' => 1 ] ], [ 'id' ] ],
				[ 'display_item', [ 'id' => 2, 'name' => 'Two' ], [ 'format' => 'json' ], [ 'id', 'name' ] ],
				[ 'print_value', [ 'a' => [ 'b' ] ], [ 'format' => 'yaml' ] ],
				[ 'log', 'A line.' ],
				[ 'success', 'Done.' ],
				[ 'warning', 'Careful.' ],
				[ 'confirm', 'Sure?', [ 'yes' => true ] ],
			],
			$GLOBALS['cli_printed']
		);
	}

	public function test_an_error_stops_through_wp_cli(): void {
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'exit: Broken.' );

		( new Output() )->error( 'Broken.' );
	}
}
