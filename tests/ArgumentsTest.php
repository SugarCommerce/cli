<?php
/**
 * A command's arguments, from an ability's input schema.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Cli\Arguments;

/**
 * Required values positional, the rest options; each typed back as its
 * property wants it.
 */
final class ArgumentsTest extends TestCase {

	/**
	 * A refund's input.
	 *
	 * @return array<string, mixed>
	 */
	private static function refund(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'order'  => [
					'type'        => 'string',
					'description' => 'The order.',
				],
				'amount' => [
					'type'        => 'integer',
					'description' => "How much,\n in minor units.",
					'default'     => 0,
				],
				'reason' => [
					'type' => 'string',
					'enum' => [ 'duplicate', 'fraudulent', 'requested_by_customer' ],
				],
				'notify' => [
					'type' => 'boolean',
				],
				'items'  => [
					'type'  => 'array',
					'items' => [ 'type' => 'integer' ],
				],
				'meta'   => [
					'type' => 'object',
				],
				'user'   => [
					'type' => 'integer',
				],
			],
			'required'   => [ 'order' ],
		];
	}

	public function test_required_values_are_positional_and_the_rest_options(): void {
		$plan = Arguments::plan( self::refund() );

		$this->assertSame( [ 'order' ], $plan['positional'] );
		$this->assertSame( '', $plan['repeating'] );
		$this->assertSame(
			[
				'amount'     => 'amount',
				'reason'     => 'reason',
				'notify'     => 'notify',
				'items'      => 'items',
				'meta'       => 'meta',
				'input-user' => 'user',
			],
			$plan['options']
		);
		$this->assertSame(
			'<order> [--amount=<amount>] [--reason=<reason>] [--notify] [--items=<items>] [--meta=<meta>] [--input-user=<input-user>]',
			Arguments::render( $plan['synopsis'] )
		);
	}

	public function test_the_options_say_what_each_takes(): void {
		$text = Arguments::options( Arguments::plan( self::refund() )['synopsis'] );

		$this->assertStringContainsString( "<order>\n: The order.\n", $text );
		$this->assertStringContainsString( "[--amount=<amount>]\n: How much, in minor units. Default: 0.\n", $text );
		$this->assertStringContainsString( "[--reason=<reason>]\n---\noptions:\n  - duplicate\n  - fraudulent\n  - requested_by_customer\n---", $text );
		$this->assertStringContainsString( "[--items=<items>]\n: A list: comma-separated, or JSON.", $text );
		$this->assertStringContainsString( "[--meta=<meta>]\n: JSON.", $text );
		$this->assertStringContainsString( '[--input-user=<input-user>]' . "\n: The ability’s `user`.", $text );
	}

	public function test_every_required_value_in_order_and_a_last_list_takes_the_rest(): void {
		$schema = [
			'properties' => [
				'products'   => [
					'type'  => 'array',
					'items' => [ 'type' => 'string' ],
				],
				'collection' => [ 'type' => 'string' ],
				'cover'      => [ 'type' => 'boolean' ],
				'lines'      => [
					'type'  => 'array',
					'items' => [ 'type' => 'object' ],
				],
			],
			'required'   => [ 'collection', 'cover', 'products' ],
		];
		$plan   = Arguments::plan( $schema );

		$this->assertSame( '<collection> <products>... [--cover] [--lines=<lines>]', Arguments::render( $plan['synopsis'] ) );
		$this->assertSame(
			[
				'collection' => 'drums',
				'products'   => [ 'a', 'b' ],
				'cover'      => true,
			],
			Arguments::input( $schema, $plan, [ 'drums', 'a', 'b' ], [ 'cover' => true ] )
		);
		$this->assertSame( [ 'a', 'b' ], Arguments::input( $schema, $plan, [ 'drums', 'a,b' ], [ 'cover' => false ] )['products'] );
		$this->assertSame( [ [ 'x' => 1 ] ], Arguments::input( $schema, $plan, [ 'drums', 'a' ], [ 'cover' => true, 'lines' => '[{"x":1}]' ] )['lines'] );
	}

	public function test_an_ability_can_say_which_are_positional(): void {
		$plan = Arguments::plan( self::refund(), [ 'order', 'reason', 'items...' ] );

		$this->assertSame( '<order> [<reason>] [<items>...] [--amount=<amount>] [--notify] [--meta=<meta>] [--input-user=<input-user>]', Arguments::render( $plan['synopsis'] ) );
	}

	public function test_what_was_typed_is_typed_as_the_property_wants(): void {
		$schema = self::refund();
		$plan   = Arguments::plan( $schema );

		$this->assertSame(
			[
				'order'  => '1042',
				'amount' => 1500,
				'reason' => 'duplicate',
				'notify' => false,
				'items'  => [ 3, 4 ],
				'meta'   => [ 'a' => 1 ],
				'user'   => 7,
			],
			Arguments::input(
				$schema,
				$plan,
				[ '1042' ],
				[
					'amount'     => '1500',
					'reason'     => 'duplicate',
					'notify'     => false,
					'items'      => '3,4',
					'meta'       => '{"a":1}',
					'input-user' => '7',
				]
			)
		);

		$this->assertSame( [ 3, 4 ], Arguments::input( $schema, $plan, [ '1' ], [ 'items' => '[3,4]' ] )['items'] );
		$this->assertSame( true, Arguments::input( $schema, $plan, [ '1' ], [ 'notify' => 'yes' ] )['notify'] );
	}

	public function test_a_value_is_read_from_a_file(): void {
		$path = tempnam( sys_get_temp_dir(), 'cli' );

		file_put_contents( $path, '<p>Page</p>' );

		$plan = Arguments::plan( self::refund() );

		$this->assertSame( '<p>Page</p>', Arguments::input( self::refund(), $plan, [ '@' . $path ], [] )['order'] );

		unlink( $path );

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'There is no file to read at ' . $path . '.' );

		Arguments::input( self::refund(), $plan, [ '@' . $path ], [] );
	}

	public function test_a_value_outside_its_set_stops(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( '--reason must be one of: duplicate, fraudulent, requested_by_customer.' );

		Arguments::input( self::refund(), Arguments::plan( self::refund() ), [ '1' ], [ 'reason' => 'bored' ] );
	}

	public function test_an_option_it_does_not_take_stops(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'This command does not take --user.' );

		Arguments::input( self::refund(), Arguments::plan( self::refund() ), [ '1' ], [ 'user' => '3' ] );
	}

	public function test_a_missing_required_value_stops(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Missing <order>.' );

		Arguments::input( self::refund(), Arguments::plan( self::refund() ), [], [ 'amount' => '1' ] );
	}

	public function test_a_value_in_a_set_is_quoted_when_yaml_would_misread_it(): void {
		$text = Arguments::options(
			Arguments::plan(
				[
					'properties' => [
						'answer' => [
							'type' => 'string',
							'enum' => [ 'yes', 'no', 'a: b', '' ],
						],
					],
				]
			)['synopsis']
		);

		$this->assertStringContainsString( "  - \"yes\"\n  - \"no\"\n  - \"a: b\"\n  - \"\"\n", $text );
	}
}
