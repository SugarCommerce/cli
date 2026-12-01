<?php
/**
 * `list` and `get` for one kind of record.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests;

use Clitest_Widget;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Cli\Recorder;
use SugarCommerce\Cli\Stopped;
use SugarCommerce\Cli\Tests\Support\Widgets;

/**
 * Over a plugin's own functions, a batch at a time.
 */
final class RecordsTest extends TestCase {

	private Recorder $out;

	private Widgets $cli;

	protected function setUp(): void {
		cli_reset();

		$this->out = new Recorder();
		$this->cli = new Widgets( $this->out );
	}

	/**
	 * Widgets one to so many, every third paused.
	 *
	 * @param int $count How many.
	 *
	 * @return void
	 */
	private function widgets( int $count ): void {
		for ( $id = 1; $id <= $count; $id++ ) {
			$GLOBALS['cli_rows'][] = new Clitest_Widget(
				[
					'id'     => $id,
					'name'   => 'Widget ' . $id,
					'status' => 0 === $id % 3 ? 'paused' : 'active',
				]
			);
		}
	}

	public function test_a_list_reads_through_the_plugins_functions_with_its_columns(): void {
		$this->widgets( 5 );

		$this->cli->list_( [], [ 'format' => 'json' ] );

		$this->assertSame( 'json', $this->out->table['format'] );
		$this->assertSame( [ 'id', 'name', 'status' ], $this->out->table['fields'] );
		$this->assertSame( [ 5, 4, 3, 2, 1 ], array_column( $this->out->table['items'], 'id' ), 'Newest first.' );
		$this->assertSame(
			[
				'id'     => 5,
				'name'   => 'Widget 5',
				'status' => 'active',
			],
			$this->out->table['items'][0],
			'Only the columns printed.'
		);
	}

	public function test_fields_choose_the_columns(): void {
		$this->widgets( 2 );

		$this->cli->list_( [], [ 'fields' => ' name , id,' ] );

		$this->assertSame( [ 'name', 'id' ], $this->out->table['fields'] );
		$this->assertSame( [ 'id' => 2, 'name' => 'Widget 2' ], $this->out->table['items'][0] );
	}

	public function test_a_whole_table_is_read_500_rows_a_query_by_id(): void {
		$this->widgets( 1200 );

		$this->cli->list_(
			[],
			[
				'number' => 0,
				'format' => 'ids',
			]
		);

		$this->assertCount( 1200, $this->out->table['items'] );
		$this->assertSame( 1200, $this->out->table['items'][0] );
		$this->assertSame( 'ids', $this->out->table['format'] );

		$queries = $GLOBALS['cli_queries'];

		$this->assertSame( [ 500, 500, 500 ], array_column( $queries, 'number' ), 'Five hundred a query; the third comes back short.' );
		$this->assertArrayNotHasKey( 'id_compare', $queries[0] );
		$this->assertSame(
			[
				'compare' => '<',
				'value'   => 201,
			],
			$queries[2]['id_compare'],
			'Each page starts after the last id of the one before.'
		);
		$this->assertFalse( $queries[0]['cache_results'] );
		$this->assertFalse( $queries[0]['update_meta_cache'] );
		$this->assertCount( 3, $GLOBALS['cli_forgot'], 'Each page let go of once printed.' );
		$this->assertCount( 500, $GLOBALS['cli_forgot'][0] );
	}

	public function test_a_number_is_read_in_batches_and_stops_there(): void {
		$this->widgets( 1200 );

		$this->cli->list_(
			[],
			[
				'number' => 600,
				'order'  => 'asc',
				'format' => 'ids',
			]
		);

		$this->assertSame( range( 1, 600 ), $this->out->table['items'] );
		$this->assertSame( [ 500, 100 ], array_column( $GLOBALS['cli_queries'], 'number' ) );
		$this->assertSame( '>', $GLOBALS['cli_queries'][1]['id_compare']['compare'] );
	}

	public function test_another_order_pages_by_offset(): void {
		$this->widgets( 700 );

		$rows = $this->cli->rows(
			[
				'number'  => 0,
				'orderby' => 'name',
				'offset'  => 10,
			]
		);

		$this->assertCount( 690, $rows );
		$this->assertSame( [ 10, 510 ], array_column( $GLOBALS['cli_queries'], 'offset' ) );
		$this->assertArrayNotHasKey( 'id_compare', $GLOBALS['cli_queries'][1] );
	}

	public function test_a_count_is_counted_not_read(): void {
		$this->widgets( 30 );

		$this->cli->list_(
			[],
			[
				'format' => 'count',
				'status' => 'paused',
				'number' => 0,
			]
		);

		$this->assertSame( '10', $this->out->last( 'line' ) );
		$this->assertSame( [], $GLOBALS['cli_queries'], 'No row was read.' );
		$this->assertSame( [ [ 'status' => 'paused' ] ], $GLOBALS['cli_counts'], 'Counted with the filter and no paging.' );

		$this->cli->list_(
			[],
			[
				'format' => 'count',
				'number' => 25,
				'offset' => 10,
			]
		);

		$this->assertSame( '20', $this->out->last( 'line' ), 'Thirty, less ten skipped.' );

		$this->cli->list_(
			[],
			[
				'format' => 'count',
				'number' => 5,
			]
		);

		$this->assertSame( '5', $this->out->last( 'line' ), 'No more than asked for.' );
	}

	public function test_a_columns_value_filters_and_the_commands_own_options_do_not(): void {
		$this->widgets( 9 );

		$this->cli->list_(
			[],
			[
				'status' => 'paused',
				'search' => 'Widget',
				'yes'    => true,
				'field'  => 'name',
				'Weird!' => 'x',
				'tags'   => [ 'not', 'scalar' ],
				'format' => 'table',
				'fields' => 'id',
			]
		);

		$this->assertSame( [ [ 'id' => 9 ], [ 'id' => 6 ], [ 'id' => 3 ] ], $this->out->table['items'] );

		$asked = $GLOBALS['cli_queries'][0];

		$this->assertSame( 'paused', $asked['status'] );
		$this->assertSame( 'Widget', $asked['search'] );
		$this->assertSame( 'x', $asked['weird'], 'A key is cleaned before it is used.' );

		foreach ( [ 'yes', 'field', 'format', 'fields', 'tags' ] as $own ) {
			$this->assertArrayNotHasKey( $own, $asked, $own );
		}
	}

	public function test_get_shows_one_record_flat(): void {
		$GLOBALS['cli_rows'][] = new Clitest_Widget(
			[
				'id'       => 7,
				'name'     => 'Seven',
				'featured' => true,
				'tags'     => [ 'a', 'b' ],
			]
		);

		$this->cli->get( [ '7' ], [ 'format' => 'json' ] );

		$this->assertSame(
			[
				'id'       => 7,
				'name'     => 'Seven',
				'status'   => 'active',
				'note'     => '',
				'featured' => 1,
				'tags'     => '["a","b"]',
			],
			$this->out->last( 'item' )
		);
	}

	public function test_get_stops_for_a_record_that_is_not_there(): void {
		$this->widgets( 1 );

		foreach ( [ '9' => 'There is no widget with the id 9.', '1 OR 1' => 'There is no widget with the id 1 OR 1.', '' => 'There is no widget with the id "".' ] as $typed => $said ) {
			try {
				$this->cli->get( [ (string) $typed ], [] );
				$this->fail( 'Found ' . $typed );
			} catch ( Stopped $stopped ) {
				$this->assertSame( $said, $stopped->getMessage() );
			}
		}
	}
}
