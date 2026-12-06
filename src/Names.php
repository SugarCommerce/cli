<?php
/**
 * What an ability is called on the command line.
 *
 * @package     SugarCommerce\Cli
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Cli;

defined( 'ABSPATH' ) || exit;

/**
 * An ability's name made a command: `refund-order` is `order refund`.
 *
 * The part after the slash is read as words. When the first is a verb
 * (VERBS, and any a plugin adds), the next word is the noun -- made
 * singular -- and is the group; the verb, with any words after the noun,
 * is the command:
 *
 *     list-orders            order list
 *     refund-order           order refund
 *     pause-subscription     subscription pause
 *     set-product-status     product set-status
 *     add-tax-rate           tax add-rate
 *     add-to-collection      collection add      (to, from, for, on... after the verb are dropped)
 *     sign-out-customer      customer sign-out   (out, up, off... after the verb are the verb's)
 *
 * When the first word is not a verb it is the noun, and the rest is the
 * command:
 *
 *     customer-activity      customer activity
 *     report-overview        report overview
 *
 * One word is a command of its own, with no group.
 *
 * @since 1.0.0
 */
final class Names {

	/**
	 * The words an ability's name starts with that say what it does.
	 *
	 * Not here, on purpose: `report`, `record`, `import` and `export`,
	 * which name something at least as often (`report-overview`,
	 * `import-status`) -- `report overview` reads better than `overview
	 * report`.
	 *
	 * @since 1.0.0
	 */
	public const VERBS = [
		'accept',
		'activate',
		'add',
		'allow',
		'anonymise',
		'anonymize',
		'answer',
		'apply',
		'approve',
		'archive',
		'assign',
		'attach',
		'ban',
		'block',
		'cancel',
		'capture',
		'change',
		'charge',
		'check',
		'clear',
		'close',
		'connect',
		'convert',
		'copy',
		'count',
		'create',
		'deactivate',
		'decline',
		'delete',
		'detach',
		'disable',
		'disconnect',
		'dismiss',
		'downgrade',
		'download',
		'duplicate',
		'edit',
		'email',
		'enable',
		'end',
		'erase',
		'expire',
		'extend',
		'find',
		'flag',
		'flush',
		'generate',
		'get',
		'hide',
		'hold',
		'install',
		'invite',
		'issue',
		'list',
		'lock',
		'log',
		'mark',
		'match',
		'merge',
		'moderate',
		'move',
		'notify',
		'open',
		'pause',
		'pin',
		'preview',
		'prune',
		'publish',
		'purge',
		'rebuild',
		'recount',
		'refresh',
		'refund',
		'regenerate',
		'reject',
		'release',
		'remove',
		'renew',
		'reorder',
		'reply',
		'resend',
		'reset',
		'restore',
		'resume',
		'retry',
		'revoke',
		'rotate',
		'run',
		'scan',
		'schedule',
		'search',
		'send',
		'set',
		'show',
		'sign',
		'start',
		'stop',
		'suspend',
		'swap',
		'switch',
		'sync',
		'test',
		'transfer',
		'unarchive',
		'unassign',
		'unban',
		'unblock',
		'unflag',
		'unhide',
		'uninstall',
		'unlock',
		'unpin',
		'unpublish',
		'update',
		'upgrade',
		'upload',
		'verify',
		'void',
	];

	/**
	 * Words dropped straight after the verb: `add-to-collection` is
	 * `collection add`.
	 *
	 * @since 1.0.0
	 */
	public const LINKS = [ 'to', 'from', 'for', 'on', 'in', 'into', 'of', 'with', 'as' ];

	/**
	 * Words that belong to the verb before them: `sign-out-customer` is
	 * `customer sign-out`.
	 *
	 * @since 1.0.0
	 */
	public const PARTICLES = [ 'out', 'up', 'off', 'down', 'back', 'over' ];

	/**
	 * The command words for an ability's name: `[ 'order', 'refund' ]`, or
	 * one word for a command with no group.
	 *
	 * @param string   $ability The ability's name: `myshop/refund-order`, or the part after the slash.
	 * @param string[] $verbs   More words to read as verbs.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public static function words( string $ability, array $verbs = [] ): array {
		$slug  = str_contains( $ability, '/' ) ? substr( $ability, (int) strrpos( $ability, '/' ) + 1 ) : $ability;
		$words = array_values( array_filter( explode( '-', strtolower( $slug ) ), 'strlen' ) );

		if ( count( $words ) < 2 ) {
			return $words;
		}

		if ( ! in_array( $words[0], array_merge( self::VERBS, $verbs ), true ) ) {
			return [ self::singular( $words[0] ), implode( '-', array_slice( $words, 1 ) ) ];
		}

		$verb = array_shift( $words );

		if ( count( $words ) > 1 && in_array( $words[0], self::PARTICLES, true ) ) {
			$verb .= '-' . array_shift( $words );
		}

		while ( count( $words ) > 1 && in_array( $words[0], self::LINKS, true ) ) {
			array_shift( $words );
		}

		$noun = self::singular( (string) array_shift( $words ) );

		return [ $noun, implode( '-', array_merge( [ $verb ], $words ) ) ];
	}

	/**
	 * A noun made singular, by the plain English rules: `orders`,
	 * `licenses`, `activities`, `statuses`, `addresses`, `boxes`,
	 * `batches`. A word that only looks plural is kept: `status`, `access`,
	 * `analysis`, `media`.
	 *
	 * @param string $word A noun.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function singular( string $word ): string {
		if ( strlen( $word ) < 4 || preg_match( '/(ss|us|is)$/', $word ) ) {
			return $word;
		}

		if ( str_ends_with( $word, 'ies' ) ) {
			return substr( $word, 0, -3 ) . 'y';
		}

		if ( preg_match( '/(sses|uses|xes|zzes|ches|shes)$/', $word ) ) {
			return substr( $word, 0, -2 );
		}

		return str_ends_with( $word, 's' ) ? substr( $word, 0, -1 ) : $word;
	}
}
