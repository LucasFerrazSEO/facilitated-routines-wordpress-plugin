<?php
/**
 * Something the plugin can do with a plan, the history and undo.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An item is an array with type, id and key, and, while a plan is being made, label, reason,
 * certainty (certain, likely or uncertain), before, after and data.
 */
abstract class Operation {

	const CERTAIN   = 'certain';
	const LIKELY    = 'likely';
	const UNCERTAIN = 'uncertain';

	/**
	 * Identifier, up to 40 lowercase letters, numbers and underscores.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Looks for items. Only reads.
	 *
	 * @param array<string, mixed> $args   Arguments of the plan.
	 * @param mixed                $cursor Where the previous call stopped; null in the first.
	 * @param int                  $limit  Objects to read in this call.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool, left_out?: int}|\WP_Error
	 */
	abstract public function scan( array $args, $cursor, $limit );

	/**
	 * The current value of an item. It is what goes to the history and what tells whether it changed.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	abstract public function snapshot( array $item );

	/**
	 * Does it.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return true|\WP_Error|array<string, int> An array carries revision_id or quarantine_id to the history.
	 */
	abstract public function apply( array $item );

	/**
	 * Puts a previous value back.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Value of snapshot() before the change.
	 * @return true|\WP_Error
	 */
	abstract public function restore( array $item, $before );

	/**
	 * Permission asked on the object, besides the capability: array( 'edit_post', 10 ), or empty.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	abstract public function needs( array $item );

	/**
	 * Checks the arguments of a plan.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function clean_args( array $args ) {
		return $args ? new \WP_Error( 'faciro_invalid_args', __( 'Unknown arguments.', 'facilitated-routines' ), array( 'status' => 400 ) ) : array();
	}

	/**
	 * Capability of the plugin.
	 *
	 * @return string
	 */
	public function capability() {
		return Capabilities::RUN;
	}

	/**
	 * Whether a user may do it with this item.
	 *
	 * @param int                  $user_id User.
	 * @param array<string, mixed> $item    Item.
	 * @return bool
	 */
	public function allows( $user_id, array $item ) {
		return Capabilities::allows( $user_id, $this->capability(), $this->needs( $item ) );
	}

	/**
	 * The value that snapshot() gives after apply(), when it is known in advance.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|null
	 */
	public function expected( array $item ) {
		unset( $item );
		return null;
	}

	/**
	 * Completes what a request that died left in the middle, when that is safe. The entry waits for a person anyway.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return void
	 */
	public function mend( array $item ) {
		unset( $item );
	}

	/**
	 * Whether what was done can be undone. If not, the history only notes it.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return bool
	 */
	public function undoable( array $item ) {
		unset( $item );
		return true;
	}
}
