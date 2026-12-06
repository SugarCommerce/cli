<?php
/**
 * An ability's answer, printed.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Cli\Answer;
use SugarCommerce\Cli\Recorder;

/**
 * Rows as a table, one record a field to a line, the whole answer as JSON.
 */
final class AnswerTest extends TestCase {

	/**
	 * A list's answer.
	 *
	 * @return array<string, mixed>
	 */
	private static function listed(): array {
		return [
			'orders' => [
				[
					'id'     => 1,
					'status' => 'complete',
					'test'   => true,
					'total'  => [
						'amount'    => 1500,
						'formatted' => '£15.00',
					],
					'lines'  => [ [ 'name' => 'Kit' ] ],
					'note'   => str_repeat( 'long ', 20 ),
					'empty'  => null,
				],
				[
					'id'     => 2,
					'status' => 'refunded',
					'test'   => false,
					'total'  => [
						'amount'    => 900,
						'formatted' => '£9.00',
					],
					'lines'  => [],
					'note'   => '',
					'empty'  => null,
				],
			],
			'total'  => 40,
		];
	}

	private function show( mixed $answer, array $assoc, array $view = [ 'rows' => true ] ): Recorder {
		$out = new Recorder();

		( new Answer( $out ) )->show( $answer, $assoc, $view );

		return $out;
	}

	public function test_rows_are_a_table_of_their_short_columns(): void {
		$out = $this->show( self::listed(), [] );

		$this->assertSame( [ 'id', 'status', 'test', 'total', 'empty' ], $out->table['fields'] );
		$this->assertSame( 'table', $out->table['format'] );
		$this->assertSame(
			[
				'id'     => 1,
				'status' => 'complete',
				'test'   => 1,
				'total'  => '£15.00',
				'empty'  => '',
			],
			$out->table['items'][0]
		);
	}

	public function test_fields_choose_the_columns_and_a_structure_is_json(): void {
		$out = $this->show( self::listed(), [ 'fields' => 'id, lines', 'format' => 'csv' ] );

		$this->assertSame( [ 'id', 'lines' ], $out->table['fields'] );
		$this->assertSame( '[{"name":"Kit"}]', $out->table['items'][0]['lines'] );
		$this->assertSame( 'csv', $out->table['format'] );
	}

	public function test_an_ability_can_name_the_columns_and_the_rows(): void {
		$out = $this->show(
			[
				'meta'  => [ [ 'a' => 1 ] ],
				'found' => [ [ 'id' => 7, 'name' => 'Seven' ] ],
			],
			[],
			[
				'rows'   => 'found',
				'fields' => [ 'name' ],
			]
		);

		$this->assertSame( [ [ 'name' => 'Seven' ] ], $out->table['items'] );
	}

	public function test_json_and_yaml_are_the_whole_answer_unless_fields_say(): void {
		$this->assertSame( [ [ 'value', self::listed() ] ], $this->show( self::listed(), [ 'format' => 'json' ] )->said );

		$out = $this->show( self::listed(), [ 'format' => 'json', 'fields' => 'id,total' ] );

		$this->assertSame(
			[
				'id'    => 2,
				'total' => [
					'amount'    => 900,
					'formatted' => '£9.00',
				],
			],
			$out->table['items'][1]
		);
	}

	public function test_ids_and_count(): void {
		$this->assertSame( [ 1, 2 ], $this->show( self::listed(), [ 'format' => 'ids' ] )->table['items'] );
		$this->assertSame( '2', $this->show( self::listed(), [ 'format' => 'count' ] )->last( 'line' ) );
	}

	public function test_one_record_is_a_field_to_a_line(): void {
		$order = self::listed()['orders'][0];
		$out   = $this->show( $order, [], [ 'rows' => null ] );

		$this->assertSame( 'item', $out->said[0][0] );
		$this->assertSame( '£15.00', $out->said[0][1]['total'] );
		$this->assertSame( '[{"name":"Kit"}]', $out->said[0][1]['lines'] );

		$this->assertSame( [ 'id' => 1, 'status' => 'complete' ], $this->show( $order, [ 'fields' => 'id,status' ], [ 'rows' => null ] )->said[0][1] );
		$this->assertSame( '1', $this->show( $order, [ 'format' => 'ids' ], [ 'rows' => null ] )->last( 'line' ) );
	}

	public function test_a_list_is_rows_whatever_its_command(): void {
		$out = $this->show( [ [ 'id' => 3 ] ], [], [ 'rows' => null ] );

		$this->assertSame( [ [ 'id' => 3 ] ], $out->table['items'] );
		$this->assertNull( Answer::rows( [ [ 'id' => 3 ] ], false ) );
	}

	public function test_no_rows_show_the_columns_the_output_schema_names(): void {
		$out = $this->show(
			[ 'rules' => [] ],
			[],
			[
				'rows'   => true,
				'schema' => [
					'type'       => 'object',
					'properties' => [
						'rules' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => [
									'id'   => [ 'type' => 'integer' ],
									'tags' => [ 'type' => 'array' ],
									'kind' => [ 'type' => 'string' ],
								],
							],
						],
					],
				],
			]
		);

		$this->assertSame( [], $out->table['items'] );
		$this->assertSame( [ 'id', 'kind' ], $out->table['fields'] );
	}

	public function test_porcelain_a_warning_and_a_plain_answer(): void {
		$out = $this->show(
			[
				'id'      => 12,
				'warning' => 'Careful.',
			],
			[ 'porcelain' => true ],
			[ 'rows' => null ]
		);

		$this->assertSame( [ [ 'warning', 'Careful.' ], [ 'line', '12' ] ], $out->said );
		$this->assertSame( [ [ 'line', '1' ] ], $this->show( true, [] )->said );
		$this->assertSame( [ [ 'value', 'text' ] ], $this->show( 'text', [ 'format' => 'json' ] )->said );
	}
}
