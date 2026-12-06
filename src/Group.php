<?php
/**
 * A group of commands with no class of its own.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli;

use WP_CLI\Dispatcher\CommandNamespace;

defined( 'ABSPATH' ) || exit;

/**
 * See the commands under it.
 *
 * A group of commands made from abilities -- `wp myshop order` -- that has
 * no class of commands to hang them on. Only ever loaded under WP-CLI.
 *
 * @since 1.0.0
 */
final class Group extends CommandNamespace {
}
