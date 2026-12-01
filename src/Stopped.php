<?php
/**
 * Where a command stopped, under a Recorder.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown by a Recorder where WP-CLI would have exited: an error, or a
 * question answered no. The message is the error's, or `Declined: ` and the
 * question.
 *
 * @since 1.0.0
 */
final class Stopped extends RuntimeException {}
