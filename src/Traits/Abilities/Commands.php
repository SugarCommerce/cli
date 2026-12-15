<?php
/**
 * What makes an ability a command: its name, arguments, help and question.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli\Traits\Abilities;

use SugarCommerce\Cli\Answer;
use SugarCommerce\Cli\Arguments;
use SugarCommerce\Cli\Names;

defined( 'ABSPATH' ) || exit;

/**
 * What makes an ability a command: its name, arguments, help and question.
 *
 * @since 1.0.0
 */
trait Commands {

	/**
	 * What makes one ability a command, or null when it is kept off the
	 * command line.
	 *
	 * @param object $ability The ability.
	 *
	 * @return array<string, mixed>|null
	 * @since 1.0.0
	 */
	private function spec( object $ability ): ?array {
		$name = (string) $ability->get_name();
		$meta = (array) $ability->get_meta();
		$hint = $meta['cli'] ?? [];

		if ( false === $hint ) {
			return null;
		}

		$hint  = is_string( $hint ) ? [ 'command' => $hint ] : (array) $hint;
		$words = self::named( (string) ( $hint['command'] ?? '' ) ) ?? Names::words( $this->short( $name ), $this->verbs );

		if ( [] === $words ) {
			return null;
		}

		$annotations = (array) ( $meta['annotations'] ?? [] );
		$output      = (array) $ability->get_output_schema();
		$readonly    = ! empty( $annotations['readonly'] );
		$confirm     = array_key_exists( 'confirm', $hint ) ? (bool) $hint['confirm'] : ! empty( $annotations['destructive'] );
		$plan        = Arguments::plan( (array) $ability->get_input_schema(), isset( $hint['positional'] ) ? (array) $hint['positional'] : null );
		$verb        = (string) end( $words );
		$synopsis    = $plan['synopsis'];

		$synopsis[] = [
			'type'        => 'assoc',
			'name'        => 'format',
			'description' => __( 'How to print the answer. A table by default.', 'sugarcommerce' ),
			'optional'    => true,
			'options'     => Answer::FORMATS,
		];

		$synopsis[] = [
			'type'        => 'assoc',
			'name'        => 'fields',
			'description' => __( 'Only these fields, separated by commas.', 'sugarcommerce' ),
			'optional'    => true,
		];

		if ( ! $readonly ) {
			$synopsis[] = [
				'type'        => 'flag',
				'name'        => 'porcelain',
				'description' => __( 'Print only the id of what was made or changed.', 'sugarcommerce' ),
				'optional'    => true,
			];
		}

		if ( $confirm ) {
			$synopsis[] = [
				'type'        => 'flag',
				'name'        => 'yes',
				'description' => __( 'Do not ask first.', 'sugarcommerce' ),
				'optional'    => true,
			];
		}

		$label = trim( (string) $ability->get_label() );

		return [
			'ability'   => $ability,
			'words'     => $words,
			'plan'      => $plan,
			'synopsis'  => $synopsis,
			'confirm'   => $confirm,
			'shortdesc' => '' !== $label ? $label : $name,
			'longdesc'  => $this->longdesc( $ability, $words, $synopsis, $confirm, (array) ( $hint['examples'] ?? [] ) ),
			'view'      => [
				'rows'   => $hint['rows'] ?? ( 'list' === $verb || str_starts_with( $verb, 'list-' ) || 'array' === ( $output['type'] ?? '' ) ? true : null ),
				'fields' => (array) ( $hint['fields'] ?? [] ),
				'schema' => $output,
			],
		];
	}

	/**
	 * The words of a command an ability names for itself, or null when it
	 * names none (or none that can be a command).
	 *
	 * @param string $command What `meta.cli` says: `fraud add-rule`.
	 *
	 * @return string[]|null
	 * @since 1.0.0
	 */
	private static function named( string $command ): ?array {
		$words = array_values( array_filter( explode( ' ', strtolower( trim( $command ) ) ), 'strlen' ) );

		if ( [] === $words || count( $words ) > 2 ) {
			return null;
		}

		foreach ( $words as $word ) {
			if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]*$/D', $word ) ) {
				return null;
			}
		}

		return $words;
	}

	/**
	 * A command's help after the line that says what it is: the ability's
	 * description, who it runs as, its options and any examples.
	 *
	 * @param object                           $ability  The ability.
	 * @param string[]                         $words    The command's words.
	 * @param array<int, array<string, mixed>> $synopsis Its synopsis.
	 * @param bool                             $confirm  Whether it asks first.
	 * @param array<int|string, string>        $examples Its examples: commands, or what each shows => the command.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function longdesc( object $ability, array $words, array $synopsis, bool $confirm, array $examples ): string {
		$text = wordwrap( trim( (string) preg_replace( '/\s+/', ' ', (string) $ability->get_description() ) ), 78 ) . "\n\n";

		$text .= wordwrap(
			sprintf(
				/* translators: %s: the ability's name, such as myshop/refund-order. */
				__( 'The %s ability. Runs as a user who may: add --user=<login>.', 'sugarcommerce' ),
				(string) $ability->get_name()
			) . ( $confirm ? ' ' . __( 'Asks first, unless --yes.', 'sugarcommerce' ) : '' ),
			78
		);

		$text .= "\n\n## OPTIONS\n\n" . Arguments::options( $synopsis );

		if ( [] !== $examples ) {
			$text .= "\n\n## EXAMPLES\n";

			foreach ( $examples as $what => $example ) {
				$example = trim( (string) $example );
				$example = str_starts_with( $example, 'wp ' ) ? $example : 'wp ' . $this->root . ' ' . implode( ' ', $words ) . ' ' . $example;

				$text .= "\n" . ( is_string( $what ) ? '    # ' . $what . "\n" : '' ) . '    $ ' . $example . "\n";
			}
		}

		return rtrim( $text );
	}

	/**
	 * What a command asks before it runs: what it does, to what.
	 *
	 * @param array<string, mixed> $spec The command.
	 * @param array<int, string>   $args Its positional arguments.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function question( array $spec, array $args ): string {
		$args = array_filter( array_map( 'strval', $args ), 'strlen' );

		return $spec['shortdesc'] . ( [] !== $args ? ': ' . implode( ' ', $args ) : '' ) . '?';
	}
}
