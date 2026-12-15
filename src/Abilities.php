<?php
/**
 * A plugin's abilities, as WP-CLI commands.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli;

use InvalidArgumentException;
use SugarCommerce\Cli\Traits\Abilities\Commands;
use SugarCommerce\Support\Arr;
use Throwable;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Every ability under a plugin's namespaces -- its own and its add-ons' --
 * a command under `wp {root}`, made from the ability as WordPress holds it,
 * so the command line cannot fall behind: an ability registered tomorrow is
 * a command tomorrow.
 *
 * ```php
 * $commands = new Abilities( 'myshop', [ 'namespaces' => [ 'myshop', 'myshop-*' ] ] );
 * $commands->register();   // under WP-CLI, once the abilities are registered (wp_loaded)
 * ```
 *
 * - **Its name** from the ability's: `myshop/refund-order` is `wp myshop
 *   order refund` (Names). Abilities that share a namespace with others --
 *   a plugin's on EDD's list, `edd/fee-rule-list` -- are picked by
 *   `prefixes` instead, and named from what follows the prefix: with
 *   `edd/fee-`, `edd/fee-rule-list` is `wp {root} rule list`. An ability's
 *   `meta.cli` changes it: `'cli' =>
 *   'fraud add-rule'`, or `[ 'command' => 'fraud add-rule' ]`; `'cli' =>
 *   false` leaves it off the command line.
 * - **Its arguments** from the ability's input schema (Arguments), its
 *   help from the ability's label, description and each property's
 *   description, with `meta.cli.examples`.
 * - **Its answer** as a table, or `--format=json|csv|yaml|ids|count`,
 *   `--fields=` (Answer).
 * - **As a user.** WP-CLI runs as nobody; a command needs `--user=<login>`
 *   (or `user:` in wp-cli.yml), and that user has to pass the ability's
 *   own permission check. Nobody is assumed: what a command changes is
 *   logged against whoever ran it.
 * - **Asking first** before anything its ability says is destructive (or
 *   `meta.cli.confirm`), unless `--yes`.
 * - **Run as the ability is**: `WP_Ability::execute()`, held to its input
 *   schema, its permission check and its hooks. `around` wraps each run --
 *   to say in an audit trail that it came from the command line.
 *
 * Two abilities that come to one command: the first registered keeps it,
 * core's namespace before an add-on's; collisions() says which lost.
 *
 * @since 1.0.0
 */
final class Abilities {

	use Commands;

	/**
	 * Options every command has, and does not hand its ability.
	 *
	 * @since 1.0.0
	 */
	private const OWN = [ 'format', 'fields', 'porcelain', 'yes' ];

	/**
	 * Which abilities: `fnmatch()` patterns for the part before the slash.
	 *
	 * @var string[]
	 */
	private array $namespaces;

	/**
	 * Which abilities, when given: what their full names start with.
	 *
	 * @var string[]
	 */
	private array $prefixes;

	/**
	 * More words read as verbs (Names::VERBS).
	 *
	 * @var string[]
	 */
	private array $verbs;

	/**
	 * What wraps each run, if anything.
	 *
	 * @var callable|null
	 */
	private $around;

	/**
	 * What gives the abilities; wp_get_abilities() by default.
	 *
	 * @var callable|null
	 */
	private $source;

	/**
	 * What `wp {root}` says it is.
	 *
	 * @var string
	 */
	private string $description;

	/**
	 * What prints.
	 *
	 * @var Output
	 */
	private Output $out;

	/**
	 * The commands, once worked out.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $commands = null;

	/**
	 * Abilities that came to a command another already had: name => command.
	 *
	 * @var array<string, string>
	 */
	private array $collisions = [];

	/**
	 * Abilities left off the command line by `meta.cli` false.
	 *
	 * @var string[]
	 */
	private array $hidden = [];

	/**
	 * Set up.
	 *
	 * @param string               $root   The top command: `myshop` for `wp myshop …`.
	 * @param array<string, mixed> $config {
	 *     Optional.
	 *
	 *     @type string[]      $namespaces  Patterns for the abilities' namespaces, in order of precedence:
	 *                                      `[ 'myshop', 'myshop-*' ]`. The root by default.
	 *     @type string[]      $prefixes    In place of namespaces: what the abilities' full names start
	 *                                      with, in order of precedence -- `[ 'edd/fee-' ]` -- for abilities
	 *                                      in a namespace they share. Each is named from what follows.
	 *     @type string[]      $verbs       More words to read as verbs in a name.
	 *     @type callable      $around      fn( callable $run, object $ability, array $input ): mixed --
	 *                                      wraps each run, and answers what $run() does.
	 *     @type callable      $abilities   fn(): iterable -- the abilities. wp_get_abilities() by default.
	 *     @type string        $description What `wp help` says of `wp {root}`.
	 * }
	 * @param Output|null          $out    What prints; WP-CLI's by default.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private string $root, array $config = [], ?Output $out = null ) {
		$this->namespaces  = array_values( array_map( 'strval', (array) ( $config['namespaces'] ?? [ $root ] ) ) );
		$this->prefixes    = array_values( array_filter( array_map( 'strval', (array) ( $config['prefixes'] ?? [] ) ) ) );
		$this->verbs       = array_values( array_map( 'strval', (array) ( $config['verbs'] ?? [] ) ) );
		$this->around      = is_callable( $config['around'] ?? null ) ? $config['around'] : null;
		$this->source      = is_callable( $config['abilities'] ?? null ) ? $config['abilities'] : null;
		$this->description = (string) ( $config['description'] ?? '' );
		$this->out         = $out ?? new Output();
	}

	/**
	 * Whether this run of WP-CLI could want the commands: it is `wp
	 * {root} …`, `wp help …` or `wp cli …` -- so `wp option get` does not
	 * pay to make a hundred commands it never runs.
	 *
	 * @param string $root The top command.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function wanted( string $root ): bool {
		try {
			$arguments = (array) WP_CLI::get_runner()->arguments;
		} catch ( Throwable ) {
			return true;
		}

		return in_array( (string) ( $arguments[0] ?? '' ), [ '', $root, 'help', 'cli' ], true );
	}

	/**
	 * Add every command to WP-CLI.
	 *
	 * After the plugin's own command classes: a command made from an
	 * ability takes the place of a hand-written one of the same name.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function register(): void {
		$groups = [];

		WP_CLI::add_command( $this->root, Group::class, [ 'shortdesc' => $this->description ] );

		foreach ( $this->commands() as $command => $spec ) {
			if ( 2 === count( $spec['words'] ) ) {
				$groups[ $spec['words'][0] ][] = $spec['words'][1];
			}
		}

		foreach ( $groups as $group => $subcommands ) {
			// Added only when nothing has the name: a hand-written class keeps its own.
			WP_CLI::add_command( $this->root . ' ' . $group, Group::class, [ 'shortdesc' => implode( ', ', $subcommands ) ] );
		}

		foreach ( $this->commands() as $command => $spec ) {
			WP_CLI::add_command(
				$this->root . ' ' . $command,
				fn( array $args, array $assoc ) => $this->run( $command, $args, $assoc ),
				[
					'shortdesc' => $spec['shortdesc'],
					'longdesc'  => $spec['longdesc'],
					'synopsis'  => Arguments::render( $spec['synopsis'] ),
				]
			);
		}
	}

	/**
	 * Every command, by its name under the root: `order refund` => what
	 * makes it.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	public function commands(): array {
		if ( null !== $this->commands ) {
			return $this->commands;
		}

		$this->commands   = [];
		$this->collisions = [];
		$this->hidden     = [];

		foreach ( $this->abilities() as $name => $ability ) {
			$spec = $this->spec( $ability );

			if ( null === $spec ) {
				$this->hidden[] = $name;

				continue;
			}

			$command = implode( ' ', $spec['words'] );

			if ( isset( $this->commands[ $command ] ) ) {
				$this->collisions[ $name ] = $command;

				continue;
			}

			$this->commands[ $command ] = $spec;
		}

		return $this->commands;
	}

	/**
	 * The abilities under the namespaces, by name: core's namespace first,
	 * each in the order it was registered.
	 *
	 * @return array<string, object>
	 * @since 1.0.0
	 */
	public function abilities(): array {
		$all      = null !== $this->source ? call_user_func( $this->source ) : ( function_exists( 'wp_get_abilities' ) ? wp_get_abilities() : [] );
		$patterns = [] !== $this->prefixes ? $this->prefixes : $this->namespaces;
		$matched  = array_fill( 0, count( $patterns ), [] );

		foreach ( (array) $all as $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_name' ) ) {
				continue;
			}

			$name  = (string) $ability->get_name();
			$index = $this->matches( $name );

			if ( null !== $index ) {
				$matched[ $index ][ $name ] = $ability;
			}
		}

		return array_merge( ...$matched );
	}

	/**
	 * Which of the prefixes (or, without any, the namespaces) an ability's
	 * name answers to first.
	 *
	 * @param string $name The ability's full name.
	 *
	 * @return int|null Its place among them, or null for none.
	 * @since 1.0.0
	 */
	private function matches( string $name ): ?int {
		if ( [] !== $this->prefixes ) {
			foreach ( $this->prefixes as $index => $prefix ) {
				if ( str_starts_with( $name, $prefix ) && strlen( $name ) > strlen( $prefix ) ) {
					return $index;
				}
			}

			return null;
		}

		$namespace = strstr( $name, '/', true );

		foreach ( $this->namespaces as $index => $pattern ) {
			if ( false !== $namespace && fnmatch( $pattern, $namespace ) ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * What an ability's command is named from: the name after its prefix,
	 * or the whole name, whose namespace Names drops.
	 *
	 * @param string $name The ability's full name.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function short( string $name ): string {
		$index = [] !== $this->prefixes ? $this->matches( $name ) : null;

		return null !== $index ? substr( $name, strlen( $this->prefixes[ $index ] ) ) : $name;
	}

	/**
	 * The command an ability is, or null when it is none.
	 *
	 * @param string $ability The ability's name.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	public function command( string $ability ): ?string {
		foreach ( $this->commands() as $command => $spec ) {
			if ( $spec['ability']->get_name() === $ability ) {
				return $command;
			}
		}

		return null;
	}

	/**
	 * Abilities that came to a command another already had, by name.
	 *
	 * @return array<string, string> Ability name => the command it would have been.
	 * @since 1.0.0
	 */
	public function collisions(): array {
		$this->commands();

		return $this->collisions;
	}

	/**
	 * Abilities their own `meta.cli` keeps off the command line.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public function hidden(): array {
		$this->commands();

		return $this->hidden;
	}

	/**
	 * A command's help, as `wp help {root} {command}` shows it: the line
	 * that says what it is, how to write it, and the rest.
	 *
	 * @param string $command The command under the root.
	 *
	 * @return string Empty when there is no such command.
	 * @since 1.0.0
	 */
	public function help( string $command ): string {
		$spec = $this->commands()[ $command ] ?? null;

		if ( null === $spec ) {
			return '';
		}

		return trim( 'wp ' . $this->root . ' ' . $command . ' ' . Arguments::render( $spec['synopsis'] ) ) . "\n\n" . $spec['shortdesc'] . "\n\n" . $spec['longdesc'];
	}

	/**
	 * Run a command.
	 *
	 * @param string               $command The command under the root: `order refund`.
	 * @param array<int, string>   $args    Positional arguments.
	 * @param array<string, mixed> $assoc   Options.
	 *
	 * @return mixed What the ability answered, once printed.
	 * @since 1.0.0
	 */
	public function run( string $command, array $args, array $assoc ): mixed {
		$spec = $this->commands()[ $command ] ?? null;

		if ( null === $spec ) {
			/* translators: %s: a command. */
			$this->out->error( sprintf( __( 'There is no command %s.', 'sugarcommerce' ), 'wp ' . $this->root . ' ' . $command ) );
		}

		$ability = $spec['ability'];
		$schema  = (array) $ability->get_input_schema();
		$format  = (string) ( $assoc['format'] ?? 'table' );

		if ( ! in_array( $format, Answer::FORMATS, true ) ) {
			/* translators: %s: the formats, separated by commas. */
			$this->out->error( sprintf( __( '--format must be one of: %s.', 'sugarcommerce' ), implode( ', ', Answer::FORMATS ) ) );
		}

		if ( get_current_user_id() < 1 ) {
			$this->out->error( __( 'Run it as a user who may: add --user=<login>, or set `user: <login>` in wp-cli.yml.', 'sugarcommerce' ) );
		}

		try {
			$input = Arguments::input( $schema, $spec['plan'], $args, Arr::except( $assoc, self::OWN ) );
		} catch ( InvalidArgumentException $wrong ) {
			$this->out->error( $wrong->getMessage() );
		}

		// An ability that takes nothing is given nothing, not an empty object.
		$input    = [] === $input && [] === $schema ? null : $input;
		$prepared = method_exists( $ability, 'prepare_input' ) ? $ability->prepare_input( $input ) : $input;

		if ( is_wp_error( $prepared ) ) {
			$this->out->error( $prepared->get_error_message() );
		}

		$allowed = $ability->check_permissions( $prepared );

		if ( true !== $allowed ) {
			$this->out->error(
				is_wp_error( $allowed ) ? $allowed->get_error_message() : sprintf(
					/* translators: 1: a user's login, 2: what the command does, such as "Refund an order". */
					__( '%1$s may not do this: %2$s.', 'sugarcommerce' ),
					(string) wp_get_current_user()->user_login,
					$spec['shortdesc']
				)
			);
		}

		if ( $spec['confirm'] ) {
			$this->out->confirm( $this->question( $spec, $args ), $assoc );
		}

		$run    = static fn() => $ability->execute( $input );
		$answer = null !== $this->around ? call_user_func( $this->around, $run, $ability, (array) $input ) : $run();

		if ( is_wp_error( $answer ) ) {
			$this->out->error( $answer->get_error_message() );
		}

		( new Answer( $this->out ) )->show( $answer, $assoc, $spec['view'] );

		return $answer;
	}
}
