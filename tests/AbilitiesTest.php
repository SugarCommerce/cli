<?php
/**
 * A plugin's abilities, as WP-CLI commands.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Cli\Abilities;
use SugarCommerce\Cli\Group;
use SugarCommerce\Cli\Recorder;
use SugarCommerce\Cli\Stopped;
use SugarCommerce\Cli\Tests\Support\Ability;
use WP_Error;

/**
 * Every ability under the namespaces is a command, run as the ability is.
 */
final class AbilitiesTest extends TestCase {

	/**
	 * The abilities WordPress holds, by name.
	 *
	 * @var array<string, Ability>
	 */
	private array $abilities = [];

	protected function setUp(): void {
		cli_reset();

		$order = [
			'type'       => 'object',
			'properties' => [
				'order'  => [
					'type'        => 'string',
					'description' => 'The order.',
				],
				'amount' => [ 'type' => 'integer' ],
			],
			'required'   => [ 'order' ],
		];

		$this->abilities = [
			'other/list-things'          => new Ability( 'other/list-things' ),
			'myshop-reviews/add-review'  => new Ability( 'myshop-reviews/add-review', [ 'type' => 'object', 'properties' => [ 'rating' => [ 'type' => 'integer' ] ], 'required' => [ 'rating' ] ], static fn( $input ) => [ 'id' => 9 ] + $input ),
			'myshop/list-orders'         => new Ability( 'myshop/list-orders', [ 'type' => 'object', 'properties' => [ 'status' => [ 'type' => 'string', 'enum' => [ 'complete', 'refunded' ] ] ], 'default' => [] ], [ 'orders' => [ [ 'id' => 1, 'status' => 'complete' ] ] ], [ 'annotations' => [ 'readonly' => true ] ] ),
			'myshop/refund-order'        => new Ability( 'myshop/refund-order', $order, static fn( $input ) => [ 'refunded' => $input['amount'] ?? 0 ], [ 'annotations' => [ 'destructive' => true ] ] ),
			'myshop/get-overview'        => new Ability( 'myshop/get-overview', [], [ 'ready' => true ], [ 'annotations' => [ 'readonly' => true ] ] ),
			'myshop/add-network-rule'    => new Ability(
				'myshop/add-network-rule',
				[],
				[],
				[
					'cli' => [
						'command'  => 'fraud add-rule',
						'examples' => [
							'Block a country' => '--kind=country',
							'wp myshop fraud add-rule --kind=ip',
						],
					],
				]
			),
			'myshop/internal-thing'      => new Ability( 'myshop/internal-thing', [], [], [ 'cli' => false ] ),
			'myshop-dupes/list-orders'   => new Ability( 'myshop-dupes/list-orders' ),
			'myshop/void-thing'     => new Ability( 'myshop/void-thing', [], [], [], false ),
			'myshop/check-thing'        => new Ability( 'myshop/check-thing', [], new WP_Error( 'broken', 'It broke.' ) ),
		];
	}

	private function commands( ?Recorder $out = null, array $config = [] ): Abilities {
		return new Abilities(
			'myshop',
			$config + [
				'namespaces'  => [ 'myshop', 'myshop-*' ],
				'abilities'   => fn() => array_values( $this->abilities ),
				'description' => 'The shop.',
			],
			$out
		);
	}

	public function test_every_ability_under_the_namespaces_is_a_command(): void {
		$commands = $this->commands();

		$this->assertSame(
			[ 'order list', 'order refund', 'overview get', 'fraud add-rule', 'thing void', 'thing check', 'review add' ],
			array_keys( $commands->commands() )
		);
		$this->assertSame( 'order refund', $commands->command( 'myshop/refund-order' ) );
		$this->assertNull( $commands->command( 'other/list-things' ) );
		$this->assertSame( [ 'myshop-dupes/list-orders' => 'order list' ], $commands->collisions() );
		$this->assertSame( [ 'myshop/internal-thing' ], $commands->hidden() );
	}

	public function test_prefixes_pick_a_plugins_abilities_from_a_shared_namespace_and_name_them_from_the_rest(): void {
		$this->abilities = [
			'edd/order-read'          => new Ability( 'edd/order-read' ),
			'edd/fee-rule-list'       => new Ability( 'edd/fee-rule-list' ),
			'edd/fee-rule-set-status' => new Ability( 'edd/fee-rule-set-status' ),
			'edd/fee-cart-test'       => new Ability( 'edd/fee-cart-test' ),
			'edd/fee-'                => new Ability( 'edd/fee-' ),
			'edd/feed-list'           => new Ability( 'edd/feed-list' ),
		];

		$commands = $this->commands( null, [ 'prefixes' => [ 'edd/fee-' ] ] );

		$this->assertSame( [ 'rule list', 'rule set-status', 'cart test' ], array_keys( $commands->commands() ) );
		$this->assertSame( 'rule list', $commands->command( 'edd/fee-rule-list' ) );
		$this->assertNull( $commands->command( 'edd/order-read' ) );
	}

	public function test_register_adds_the_root_its_groups_and_each_command(): void {
		$this->commands()->register();

		$added = $GLOBALS['cli_added'];

		$this->assertSame( [ Group::class, [ 'shortdesc' => 'The shop.' ] ], $added['myshop'] );
		$this->assertSame( [ Group::class, [ 'shortdesc' => 'list, refund' ] ], $added['myshop order'] );
		$this->assertSame( '<order> [--amount=<amount>] [--format=<format>] [--fields=<fields>] [--porcelain] [--yes]', $added['myshop order refund'][1]['synopsis'] );
		$this->assertSame( 'Label of myshop/refund-order', $added['myshop order refund'][1]['shortdesc'] );
		$this->assertIsCallable( $added['myshop order refund'][0] );
	}

	public function test_help_says_what_it_does_who_it_runs_as_and_how(): void {
		$help = $this->commands()->help( 'order refund' );

		$this->assertStringStartsWith( "wp myshop order refund <order> [--amount=<amount>]", $help );
		$this->assertStringContainsString( 'What myshop/refund-order does.', $help );
		$this->assertStringContainsString( "The myshop/refund-order ability. Runs as a user who may: add --user=<login>.\nAsks first, unless --yes.", $help );
		$this->assertStringContainsString( "## OPTIONS\n\n<order>\n: The order.", $help );
		$this->assertStringContainsString( "[--format=<format>]\n: How to print the answer. A table by default.\n---\noptions:\n  - table", $help );

		$rule = $this->commands()->help( 'fraud add-rule' );

		$this->assertStringContainsString( "## EXAMPLES\n\n    # Block a country\n    \$ wp myshop fraud add-rule --kind=country\n\n    \$ wp myshop fraud add-rule --kind=ip", $rule );
		$this->assertStringNotContainsString( '--yes', $rule );
		$this->assertSame( '', $this->commands()->help( 'thing internal' ) );
	}

	public function test_it_runs_as_a_user_or_not_at_all(): void {
		$out = new Recorder();

		try {
			$this->commands( $out )->run( 'order list', [], [] );
			$this->fail( 'Ran as nobody.' );
		} catch ( Stopped $stopped ) {
			$this->assertSame( 'Run it as a user who may: add --user=<login>, or set `user: <login>` in wp-cli.yml.', $stopped->getMessage() );
		}

		$this->assertSame( [], $this->abilities['myshop/list-orders']->ran );

		$GLOBALS['cli_user'] = 3;

		try {
			$this->commands( $out )->run( 'thing void', [], [] );
			$this->fail( 'Ran without permission.' );
		} catch ( Stopped $stopped ) {
			$this->assertSame( 'user3 may not do this: Label of myshop/void-thing.', $stopped->getMessage() );
		}

		$this->assertSame( [], $this->abilities['myshop/void-thing']->ran );
	}

	public function test_a_list_runs_with_its_input_and_prints_its_rows(): void {
		$GLOBALS['cli_user'] = 1;

		$out    = new Recorder();
		$answer = $this->commands( $out )->run( 'order list', [], [ 'status' => 'complete' ] );

		$this->assertSame( [ [ 'status' => 'complete' ] ], $this->abilities['myshop/list-orders']->ran );
		$this->assertSame( [ [ 'status' => 'complete' ] ], $this->abilities['myshop/list-orders']->asked );
		$this->assertSame( [ [ 'id' => 1, 'status' => 'complete' ] ], $out->table['items'] );
		$this->assertSame( [ 'orders' => [ [ 'id' => 1, 'status' => 'complete' ] ] ], $answer );
	}

	public function test_an_ability_that_takes_nothing_is_given_nothing(): void {
		$GLOBALS['cli_user'] = 1;

		$out = new Recorder();

		$this->commands( $out )->run( 'overview get', [], [] );

		$this->assertSame( [ null ], $this->abilities['myshop/get-overview']->ran );
		$this->assertSame( [ 'item', [ 'ready' => 1 ] ], $out->said[0] );
	}

	public function test_a_destructive_one_asks_first_unless_yes(): void {
		$GLOBALS['cli_user'] = 1;

		$out = new Recorder();

		try {
			$this->commands( $out )->run( 'order refund', [ '1042' ], [ 'amount' => '500' ] );
			$this->fail( 'Did not ask.' );
		} catch ( Stopped $stopped ) {
			$this->assertSame( 'Declined: Label of myshop/refund-order: 1042?', $stopped->getMessage() );
		}

		$this->assertSame( [], $this->abilities['myshop/refund-order']->ran );

		$this->commands( $out )->run( 'order refund', [ '1042' ], [ 'amount' => '500', 'yes' => true, 'format' => 'json' ] );

		$this->assertSame( [ [ 'order' => '1042', 'amount' => 500 ] ], $this->abilities['myshop/refund-order']->ran );
		$this->assertSame( [ 'refunded' => 500 ], $out->last( 'value' ) );
	}

	public function test_each_run_is_wrapped(): void {
		$GLOBALS['cli_user'] = 1;

		$seen = [];
		$out  = new Recorder();

		$this->commands(
			$out,
			[
				'around' => static function ( callable $run, object $ability, array $input ) use ( &$seen ) {
					$seen[] = [ $ability->get_name(), $input ];

					return $run();
				},
			]
		)->run( 'review add', [ '5' ], [ 'porcelain' => true ] );

		$this->assertSame( [ [ 'myshop-reviews/add-review', [ 'rating' => 5 ] ] ], $seen );
		$this->assertSame( '9', $out->last( 'line' ) );
	}

	public function test_what_stops_a_run_says_why(): void {
		$GLOBALS['cli_user'] = 1;

		$cases = [
			[ 'thing check', [], [], 'It broke.' ],
			[ 'order list', [], [ 'status' => 'lost' ], '--status must be one of: complete, refunded.' ],
			[ 'order list', [], [ 'format' => 'xml' ], '--format must be one of: table, json, csv, yaml, ids, count.' ],
			[ 'order list', [], [ 'colour' => 'red' ], 'This command does not take --colour.' ],
			[ 'order missing', [], [], 'There is no command wp myshop order missing.' ],
		];

		foreach ( $cases as [ $command, $args, $assoc, $why ] ) {
			try {
				$this->commands( new Recorder() )->run( $command, $args, $assoc );
				$this->fail( $command . ' ran.' );
			} catch ( Stopped $stopped ) {
				$this->assertSame( $why, $stopped->getMessage(), $command );
			}
		}
	}

	public function test_only_its_own_runs_and_help_want_the_commands(): void {
		$GLOBALS['cli_args'] = [ 'option', 'get', 'home' ];

		$this->assertFalse( Abilities::wanted( 'myshop' ) );

		foreach ( [ [ 'myshop', 'order', 'list' ], [ 'help', 'myshop' ], [ 'cli', 'cmd-dump' ], [] ] as $arguments ) {
			$GLOBALS['cli_args'] = $arguments;

			$this->assertTrue( Abilities::wanted( 'myshop' ), implode( ' ', $arguments ) );
		}
	}
}
