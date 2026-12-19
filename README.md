# CLI

WP-CLI commands for a WordPress plugin -- every ability it registers made a
command, output a test can record instead of printing, and `list` and `get`
over the plugin's own records, a batch at a time.

## What it does

A plugin's WP-CLI commands end up written twice over: once calling
`WP_CLI::log()`, `WP_CLI::success()` and `WP_CLI::error()` directly, which
no test can run without WP-CLI loaded -- and an `error()` that exits takes
the test run with it -- and once more for every kind of record, a `list`
and a `get` that read the same rows the admin does. The first `list` that
reads a hundred thousand rows at once, cached as it went, runs out of
memory.

This is both, once. A command prints through `Output`, and a test hands it
a `Recorder` that keeps what it was told, in order, and stops where WP-CLI
would have exited. A command for one kind of record extends `Records`, says
its type and its columns, and gets `list` -- 500 rows a query, by id where
it can, every page let go of from the object cache once printed, `--format`,
`--fields`, `--number`, a count that counts -- and `get`, over the
plugin's `{prefix}_get_{type}s()`, `{prefix}_count_{type}s()` and
`{prefix}_get_{type}()`.

## Features

* Every ability under a plugin's namespaces -- its own and its add-ons' -- a command, made from the ability, so the command line never falls behind
* `myshop/refund-order` is `wp myshop order refund`; an ability's `meta.cli` can name it otherwise, or keep it off
* Abilities in a namespace shared with others -- a plugin's on EDD's `edd/` list -- picked by `prefixes` instead and named from what follows: with `edd/fee-`, `edd/fee-rule-list` is `wp myshop rule list`
* Arguments, help, enum checks and flags from the ability's input schema; output as a table, JSON, CSV, YAML, ids or a count
* Run as a user, through the ability's own permission check; asks before anything destructive unless `--yes`

* WP-CLI's output behind one class: rows, one record, a nested answer, a line, success, a warning, an error, a question
* A recorder for tests: everything said in order, the last table printed, an error or a "no" as an exception with its message
* `list` and `get` for any kind of record, over the plugin's own functions -- the ones sugarcommerce/schema generates for a table
* 500 rows a query, each page after the last id of the one before, and let go of once printed
* `--format=table|csv|json|yaml|ids|count`, `--fields`, `--number` (0 for all), `--offset`, `--orderby`, `--order`, `--search`, and any column as `--<column>=<value>`
* `--format=count` counts with one query and reads no rows
* A record as flat text: a switch as 1 or 0, nothing as empty, a list or a structure as JSON

## Installation

```bash
composer require sugarcommerce/cli
```

## Quick start

```php
use SugarCommerce\Cli\Output;
use SugarCommerce\Cli\Records;

final class Orders extends Records {

	public function __construct( ?Output $out = null ) {
		parent::__construct( 'myshop', $out );       // myshop_get_orders(), myshop_count_orders(), myshop_get_order()
	}

	protected function type(): string {
		return 'order';
	}

	protected function columns(): array {
		return [ 'id', 'number', 'status', 'email', 'total', 'date_created' ];
	}

	/**
	 * Refunds an order.
	 *
	 * <id>
	 * : The order.
	 *
	 * [--yes]
	 * : Do not ask first.
	 */
	public function refund( array $args, array $assoc ): void {
		$order = $this->find( $args[0] ?? '' );      // or stops: "There is no order with the id 9."

		$this->out->confirm( 'Refund it?', $assoc );
		$this->out->success( myshop_refund( $order ) );
	}
}

WP_CLI::add_command( 'myshop order', Orders::class );
```

```
wp myshop order list --status=complete --fields=id,email,total --format=csv
wp myshop order list --number=0 --format=ids
wp myshop order list --is_test=0 --format=count
wp myshop order get 12 --format=json
```

## Abilities as commands

```php
use SugarCommerce\Cli\Abilities;

add_action( 'wp_loaded', function () {
	if ( defined( 'WP_CLI' ) && WP_CLI && Abilities::wanted( 'myshop' ) ) {
		( new Abilities(
			'myshop',
			[
				'namespaces'  => [ 'myshop', 'myshop-*' ],                       // whose abilities, in order of precedence
				'around'      => fn( callable $run ) => My_Audit::as_cli( $run ), // optional: wraps each run
				'description' => 'Run the shop from the command line.',
			]
		) )->register();
	}
} );
```

Every ability whose namespace matches is a command under `wp myshop`, made
from the ability as WordPress holds it -- one registered by an add-on next
week is a command next week, with nothing written for it.

Abilities that live in a namespace other plugins share -- a plugin's
abilities registered as EDD's own are all `edd/...` -- are picked by what
their names start with instead, and named from what follows:

```php
new Abilities( 'edd-fees', [ 'prefixes' => [ 'edd/conditional-fee-' ] ] );
// edd/conditional-fee-rule-list  ->  wp edd-fees rule list
// edd/conditional-fee-cart-test  ->  wp edd-fees cart test
```

`prefixes` takes the place of `namespaces`, in order of precedence.

**Its name.** The part after the slash is read as words. When the first is
a verb (`Names::VERBS`: list, get, add, create, update, set, delete,
refund, pause, sign...), the next word is the noun, made singular, and is
the group; the verb with any words after the noun is the command. When the
first word is not a verb, it is the group and the rest the command.

| Ability | Command |
|---|---|
| `myshop/list-orders` | `wp myshop order list` |
| `myshop/refund-order` | `wp myshop order refund` |
| `myshop/pause-subscription` | `wp myshop subscription pause` |
| `myshop/set-product-status` | `wp myshop product set-status` |
| `myshop/add-to-collection` | `wp myshop collection add` (to, from, for... after the verb are dropped) |
| `myshop/sign-out-customer` | `wp myshop customer sign-out` (out, up, off... belong to the verb) |
| `myshop/customer-activity` | `wp myshop customer activity` |
| `myshop-reviews/add-review` | `wp myshop review add` |

An ability names itself otherwise in its meta, `'cli' => 'fraud add-rule'`,
or keeps off the command line with `'cli' => false`. As an array,
`meta.cli` also takes `positional` (`[ 'collection', 'products...' ]`),
`fields` (a list's default columns), `rows` (the property holding a list's
rows, or false), `confirm` and `examples` (`[ 'What it shows' => '--status=active' ]`).
Two abilities that come to one command: the first namespace in the list
keeps it, and `collisions()` names the other.

**Its arguments**, from the input schema: each required property that is
one value is positional, in the order `required` lists them, and a last
required list takes the rest (`<products>...`); every other property is
`--<name>=<value>`; a yes-or-no is `--flag` / `--no-flag`; a list is
comma-separated or JSON, a structure JSON; any value `@path` is read from
that file. A property named as WP-CLI or the command already uses an
option (`user`, `url`, `format`, `fields`, `yes`...) is `--input-<name>`. A
value from a fixed set is checked, and the set is in the help. `wp help
myshop order refund` is the ability's label, its description and each
property's description.

**Its answer**: rows as a table -- for a command that lists (its verb is
`list`), the first list of records in the answer -- and anything else one
record, a field to a line. `--format=json|yaml` prints the whole answer as
the ability gave it, `csv` a table, `ids` the rows' ids, `count` how many;
`--fields=` picks columns; `--porcelain` prints the id of what a change made.

**As a user.** WP-CLI runs as nobody; a command needs `--user=<login>` (or
`user:` in wp-cli.yml), and stops unless that user passes the ability's own
permission check. **Asks first** when the ability is annotated destructive
(or `meta.cli.confirm`), unless `--yes`. It runs `WP_Ability::execute()`,
held to the input schema and its hooks.

`commands()`, `command( $ability )`, `help( $command )` and `run( $command,
$args, $assoc )` work without WP-CLI, for a test -- hand the constructor a
`Recorder`. `wanted( $root )` is false for a run of WP-CLI that is not `wp
{root}`, `wp help` or `wp cli`, so `wp option get` does not pay to make the
commands.

A hand-written command class registered before `register()` keeps its
group; a command made from an ability takes the place of one of the same
name in it.

## Output

| Method | WP-CLI |
|---|---|
| `items( $rows, $fields, $format )` | `WP_CLI\Utils\format_items()` |
| `item( $record, $assoc )` | `WP_CLI\Formatter::display_item()`, with the command's `--fields` and `--format` |
| `value( $value, $format )` | `WP_CLI::print_value()`, nested as it is |
| `line( $message )` | `WP_CLI::log()` |
| `success( $message )`, `warning( $message )` | `WP_CLI::success()`, `WP_CLI::warning()` |
| `error( $message )` | `WP_CLI::error()`, which exits |
| `confirm( $question, $assoc )` | `WP_CLI::confirm()`: asks, unless `--yes`; a no exits |

A command takes an `Output` in its constructor, `?Output $out = null`, and
makes WP-CLI's own when it is given none -- WP-CLI constructs it with no
arguments.

## Testing a command

```php
use SugarCommerce\Cli\Recorder;
use SugarCommerce\Cli\Stopped;

$out = new Recorder();
( new Orders( $out ) )->list_( [], [ 'status' => 'complete', 'format' => 'json' ] );

$out->table;              // [ 'items' => [...], 'fields' => [...], 'format' => 'json' ]
$out->said;               // [ [ 'items', [...] ], ... ] -- everything, in order
$out->all( 'warning' );   // every warning
$out->last( 'success' );  // the last success, or null

$this->expectException( Stopped::class );
$this->expectExceptionMessage( 'There is no order with the id 9.' );
( new Orders( $out ) )->get( [ '9' ], [] );
```

A question is answered as WP-CLI answers a script: yes with `--yes`, and
otherwise no, which throws `Stopped` with `Declined: ` and the question.
`new Recorder( true )` says yes to everything. `reset()` forgets what was
said.

## Records

| | |
|---|---|
| `__construct( $prefix, $out )` | the plugin's function prefix |
| `type()` | the kind of record, singular: `order` |
| `columns()` | what `list` shows without `--fields` |
| `flat( $row )` | a record as `list` and `get` print it; override to leave a column out (a token's hash) or add one |
| `find( $id )` | one record by id, or stop -- a command's own subcommands use it |
| `query( $assoc )` | every row the options ask for, a page at a time |
| `pages( $assoc )` | the same, a page at a time, as a generator |
| `count( $assoc )` | how many, by a count |
| `args( $assoc )` | the query the options make |
| `forget( $rows )` | let a page go from the object cache: through `{prefix}_components()->get( $type )->query()->forget_items()` (sugarcommerce/custom-tables) when there is one |
| `PAGE` | rows a query; 500 |

Options that shape the answer -- `format`, `fields`, `number`, `offset`,
`orderby`, `order`, `search`, `field`, `yes` -- are not handed to the query;
anything else scalar is, its key through `sanitize_key()`. In id order with
no offset, each page asks for the rows after the last id of the one before
(`id_compare`, which a table generated by sugarcommerce/schema has), so the
last page costs what the first does; any other order pages by offset.

## Layout

* `src/Output.php`: WP-CLI's output, behind one class.
* `src/Recorder.php`, `src/Stopped.php`: the output a test hands a command, and where it stopped.
* `src/Records.php`: `list` and `get` for one kind of record.
* `src/Abilities.php`, `src/Traits/Abilities/Commands.php`: every ability a command.
* `src/Names.php`: an ability's name made a command's.
* `src/Arguments.php`, `src/Traits/Arguments/`: a command's arguments from an input schema, and back.
* `src/Answer.php`: an ability's answer, printed.
* `src/Group.php`: a group of commands with no class of its own.

## Security

* A record is read only by id typed as digits: `1 OR 1` is no record, not a query
* An option's key is cleaned before it reaches a query, and only a scalar value is passed
* Nothing irreversible without a question, unless `--yes` was given
* An ability's command runs as a named user and only when that user passes the ability's permission check
* A list of every row reads 500 at a time and lets each page go, so `--number=0` on a big table never holds it all in memory

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later, and WP-CLI to run the commands

## License

GPL-2.0-or-later
