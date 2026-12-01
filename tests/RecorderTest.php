<?php
/**
 * What a command printed, kept for a test.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Cli\Output;
use SugarCommerce\Cli\Recorder;
use SugarCommerce\Cli\Stopped;

/**
 * Everything kept in order, nothing printed, and a stop where WP-CLI exits.
 */
final class RecorderTest extends TestCase {

	protected function setUp(): void {
		cli_reset();
	}

	public function test_it_keeps_everything_in_order_and_prints_nothing(): void {
		$out = new Recorder();

		$this->assertInstanceOf( Output::class, $out, 'It goes wherever an Output does.' );

		$out->line( 'Working.' );
		$out->items( [ [ 'id' => 1 ], [ 'id' => 2 ] ], [ 'id' ], 'json' );
		$out->item( [ 'id' => 3 ], [] );
		$out->value( [ 'nested' => [ 1 ] ], 'json' );
		$out->warning( 'One failed.' );
		$out->line( 'Still working.' );
		$out->success( 'Done.' );

		$this->assertSame( [], $GLOBALS['cli_printed'] );
		$this->assertSame( [ 'line', 'items', 'item', 'value', 'warning', 'line', 'success' ], array_column( $out->said, 0 ) );
		$this->assertSame(
			[
				'items'  => [ [ 'id' => 1 ], [ 'id' => 2 ] ],
				'fields' => [ 'id' ],
				'format' => 'json',
			],
			$out->table
		);
		$this->assertSame( [ 'Working.', 'Still working.' ], $out->all( 'line' ) );
		$this->assertSame( 'Still working.', $out->last( 'line' ) );
		$this->assertSame( [ 'id' => 3 ], $out->last( 'item' ) );
		$this->assertSame( [ 'nested' => [ 1 ] ], $out->last( 'value' ) );
		$this->assertSame( 'Done.', $out->last( 'success' ) );
		$this->assertNull( $out->last( 'error' ) );

		$out->reset();
		$this->assertSame( [], $out->said );
		$this->assertNull( $out->table );
	}

	public function test_an_error_stops_the_command_with_its_message(): void {
		$out = new Recorder();

		try {
			$out->error( 'No such thing.' );
			$this->fail( 'An error goes no further.' );
		} catch ( Stopped $stopped ) {
			$this->assertSame( 'No such thing.', $stopped->getMessage() );
		}

		$this->assertSame( 'No such thing.', $out->last( 'error' ) );
	}

	public function test_a_question_is_no_without_yes(): void {
		$out = new Recorder();

		$out->confirm( 'Refund it?', [ 'yes' => true ] );
		$this->assertSame( [ 'Refund it?' ], $out->all( 'confirm' ) );

		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'Declined: Delete it?' );

		$out->confirm( 'Delete it?', [] );
	}

	public function test_a_recorder_can_answer_yes_to_everything(): void {
		$out = new Recorder( true );

		$out->confirm( 'Sign them out?', [] );

		$this->assertSame( [ 'Sign them out?' ], $out->all( 'confirm' ) );
	}
}
