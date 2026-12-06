<?php
/**
 * An ability's name made a command.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Cli\Names;

/**
 * Verb then noun becomes noun then verb; anything else stays in its order.
 */
final class NamesTest extends TestCase {

	/**
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function names(): array {
		return [
			[ 'myshop/list-orders', 'order list' ],
			[ 'myshop/get-order', 'order get' ],
			[ 'myshop/refund-order', 'order refund' ],
			[ 'myshop/pause-subscription', 'subscription pause' ],
			[ 'myshop/list-activities', 'activity list' ],
			[ 'myshop/list-licenses', 'license list' ],
			[ 'myshop/list-statuses', 'status list' ],
			[ 'myshop/list-addresses', 'address list' ],
			[ 'myshop/list-taxes', 'tax list' ],
			[ 'myshop/set-product-status', 'product set-status' ],
			[ 'myshop/add-tax-rate', 'tax add-rate' ],
			[ 'myshop/list-tax-rates', 'tax list-rates' ],
			[ 'myshop/add-to-collection', 'collection add' ],
			[ 'myshop/remove-from-collection', 'collection remove' ],
			[ 'myshop-reviews/reply-to-review', 'review reply' ],
			[ 'myshop-reviews/add-review', 'review add' ],
			[ 'myshop/sign-out-customer', 'customer sign-out' ],
			[ 'myshop/erase-customer-data', 'customer erase-data' ],
			[ 'myshop/preview-subscription-plan', 'subscription preview-plan' ],
			[ 'myshop/customer-activity', 'customer activity' ],
			[ 'myshop/report-overview', 'report overview' ],
			[ 'myshop/report-revenue-over-time', 'report revenue-over-time' ],
			[ 'myshop/import-status', 'import status' ],
			[ 'myshop/products-sales', 'product sales' ],
			[ 'myshop/overview', 'overview' ],
			[ 'list-media', 'media list' ],
		];
	}

	#[DataProvider( 'names' )]
	public function test_a_name_is_a_command( string $ability, string $command ): void {
		$this->assertSame( $command, implode( ' ', Names::words( $ability ) ) );
	}

	public function test_a_plugin_can_add_a_verb(): void {
		$this->assertSame( [ 'export', 'status' ], Names::words( 'myshop/export-status' ) );
		$this->assertSame( [ 'order', 'export' ], Names::words( 'myshop/export-orders', [ 'export' ] ) );
	}

	public function test_a_word_that_only_looks_plural_is_kept(): void {
		foreach ( [ 'status', 'access', 'analysis', 'media', 'bus', 'tax' ] as $word ) {
			$this->assertSame( $word, Names::singular( $word ), $word );
		}
	}
}
