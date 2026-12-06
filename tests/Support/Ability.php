<?php
/**
 * An ability, as WordPress holds one.
 *
 * @package SugarCommerce\Cli
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Tests\Support;

/**
 * WP_Ability's methods the commands use: a name, a label and a
 * description, the two schemas, the meta, a permission check and a run that
 * keeps what it was given.
 */
final class Ability {

	/**
	 * Every input it ran with, in order.
	 *
	 * @var array<int, mixed>
	 */
	public array $ran = [];

	/**
	 * Every input its permission was asked about.
	 *
	 * @var array<int, mixed>
	 */
	public array $asked = [];

	/**
	 * @param string               $name    Its name.
	 * @param array<string, mixed> $input   Its input schema.
	 * @param mixed                $answer  What it answers, or a callable given the input.
	 * @param array<string, mixed> $meta    Its meta.
	 * @param mixed                $allowed What its permission check says.
	 * @param array<string, mixed> $output  Its output schema.
	 */
	public function __construct(
		private string $name,
		private array $input = [],
		private mixed $answer = [],
		private array $meta = [],
		private mixed $allowed = true,
		private array $output = [],
	) {}

	public function get_name(): string {
		return $this->name;
	}

	public function get_label(): string {
		return 'Label of ' . $this->name;
	}

	public function get_description(): string {
		return 'What ' . $this->name . ' does.';
	}

	public function get_input_schema(): array {
		return $this->input;
	}

	public function get_output_schema(): array {
		return $this->output;
	}

	public function get_meta(): array {
		return $this->meta;
	}

	public function prepare_input( $input = null ) {
		return $input;
	}

	public function check_permissions( $input = null ) {
		$this->asked[] = $input;

		return $this->allowed;
	}

	public function execute( $input = null ) {
		$this->ran[] = $input;

		return is_callable( $this->answer ) ? ( $this->answer )( $input ) : $this->answer;
	}
}
