<?php
/**
 * A plugin's command for one kind of record.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests\Support;

use SugarCommerce\Cli\Output;
use SugarCommerce\Cli\Records;

/**
 * `wp clitest widget`, over clitest_get_widgets() and its kin.
 */
final class Widgets extends Records {

	public function __construct( ?Output $out = null ) {
		parent::__construct( 'clitest', $out );
	}

	protected function type(): string {
		return 'widget';
	}

	protected function columns(): array {
		return [ 'id', 'name', 'status' ];
	}

	/**
	 * Every row the options ask for, for a test.
	 *
	 * @param array<string, mixed> $assoc Options.
	 *
	 * @return array<int, object>
	 */
	public function rows( array $assoc ): array {
		return $this->query( $assoc );
	}
}
