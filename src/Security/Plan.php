<?php
/**
 * Plans: look, simulate, confirm, do.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Security;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Operations\Operation;
use FacilitatedRoutines\Operations\Registry;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A plan is a job of type "plan". While it looks for items it only reads. Ready, it lasts 30 minutes
 * and only its author confirms it, with the number of items and the summary (hash) of what was shown.
 */
class Plan {

	const MAX_ITEMS  = 5000;
	const MAX_BYTES  = 8388608;
	const SCAN       = 100;
	const BATCH      = 20;
	const MAX_ERRORS = 0.05;
	const SECONDS    = 1800;

	/**
	 * Starts a plan.
	 *
	 * @param string               $operation_id Operation.
	 * @param array<string, mixed> $args         Arguments.
	 * @param int                  $user_id      Author.
	 * @return int|\WP_Error Job.
	 */
	public static function create( $operation_id, array $args, $user_id ) {
		$operation = Registry::get( $operation_id );
		if ( ! $operation ) {
			return new \WP_Error( 'faciro_unknown_operation', __( 'Unknown operation.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		if ( ! Capabilities::allows( $user_id, $operation->capability() ) ) {
			return self::forbidden();
		}
		$args = $operation->clean_args( $args );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		$id = Store::add(
			'plan',
			array(
				'operation' => $operation_id,
				'args'      => $args,
			),
			$user_id
		);
		if ( ! is_wp_error( $id ) ) {
			Runner::wake();
		}
		return $id;
	}

	/**
	 * A plan this user may see.
	 *
	 * @param int $id      Plan.
	 * @param int $user_id User.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function find( $id, $user_id ) {
		$job = Store::find( $id );
		if ( ! $job || 'plan' !== $job['type'] ) {
			return new \WP_Error( 'faciro_not_found', __( 'This plan does not exist.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		if ( $job['user_id'] !== $user_id || $user_id < 1 ) {
			return new \WP_Error( 'faciro_other_user', __( 'This plan belongs to another user.', 'facilitated-routines' ), array( 'status' => 403 ) );
		}
		return $job;
	}

	/**
	 * Items of a plan, checked against its summary.
	 *
	 * @param array<string, mixed> $job Plan.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public static function items( array $job ) {
		$payload = Store::payload( $job['id'] );
		$items   = json_decode( $payload, true );
		if ( ! is_array( $items ) || ! isset( $job['state']['hash'] ) || ! hash_equals( (string) $job['state']['hash'], self::hash( $job, $payload ) ) ) {
			return new \WP_Error( 'faciro_plan_changed', __( 'The plan was altered. Make it again.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return $items;
	}

	/**
	 * Positions selected when nobody chose: everything that is not uncertain.
	 *
	 * @param array<int, array<string, mixed>> $items Items.
	 * @return int[]
	 */
	public static function default_selection( array $items ) {
		$selected = array();
		foreach ( $items as $index => $item ) {
			if ( Operation::UNCERTAIN !== $item['certainty'] ) {
				$selected[] = $index;
			}
		}
		return $selected;
	}

	/**
	 * Confirms a plan. From here it is done by the queue.
	 *
	 * @param int        $id       Plan.
	 * @param int        $user_id  User.
	 * @param int        $count    Number of items typed by the person.
	 * @param string     $hash     Summary of what was shown.
	 * @param int[]|null $selected Positions; null for the ones selected from the start.
	 * @return true|\WP_Error
	 */
	public static function confirm( $id, $user_id, $count, $hash, $selected = null ) {
		$job = self::find( $id, $user_id );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$operation = Registry::get( (string) $job['args']['operation'] );
		if ( ! $operation || ! Capabilities::allows( $user_id, $operation->capability() ) ) {
			return self::forbidden();
		}
		if ( 'ready' !== $job['status'] ) {
			return new \WP_Error( 'faciro_plan_not_ready', __( 'This plan cannot be confirmed: it is not ready, or it was already used.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		if ( time() >= (int) $job['state']['expires'] ) {
			Store::move( $id, array( 'ready' ), 'expired' );
			return new \WP_Error( 'faciro_plan_expired', __( 'The plan is more than 30 minutes old. Make it again.', 'facilitated-routines' ), array( 'status' => 410 ) );
		}
		$items = self::items( $job );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		if ( ! hash_equals( (string) $job['state']['hash'], $hash ) ) {
			return new \WP_Error( 'faciro_plan_changed', __( 'The plan is not the one that was shown. Make it again.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		$selected = null === $selected ? self::default_selection( $items ) : array_values( array_unique( array_map( 'intval', $selected ) ) );
		foreach ( $selected as $index ) {
			if ( ! isset( $items[ $index ] ) ) {
				return new \WP_Error( 'faciro_unknown_item', __( 'An item selected is not in the plan.', 'facilitated-routines' ), array( 'status' => 400 ) );
			}
		}
		if ( ! $selected || count( $selected ) !== $count ) {
			return new \WP_Error( 'faciro_wrong_count', __( 'The number typed is not the number of selected items.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		sort( $selected );
		$state = array(
			'phase'    => 'apply',
			'hash'     => $job['state']['hash'],
			'expires'  => $job['state']['expires'],
			'selected' => $selected,
			'batch'    => Journal::new_batch(),
			'cursor'   => 0,
			'applied'  => 0,
			'skipped'  => 0,
			'in_batch' => 0,
			'failed'   => 0,
			'started'  => false,
		);
		if ( ! Store::move( $id, array( 'ready' ), 'pending', $state, count( $selected ) ) ) {
			return new \WP_Error( 'faciro_plan_not_ready', __( 'This plan cannot be confirmed: it is not ready, or it was already used.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		Runner::wake();
		return true;
	}

	/**
	 * One step of the job.
	 *
	 * @param array<string, mixed> $job      Job.
	 * @param float                $deadline End of the time.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function step( array $job, $deadline ) {
		$operation = isset( $job['args']['operation'] ) ? Registry::get( (string) $job['args']['operation'] ) : null;
		if ( ! $operation ) {
			return new \WP_Error( 'faciro_unknown_operation', __( 'Unknown operation.', 'facilitated-routines' ) );
		}
		// The queue may run without a user: everything is done with the permissions of the author.
		wp_set_current_user( $job['user_id'] );
		if ( ! Capabilities::allows( $job['user_id'], $operation->capability() ) ) {
			return self::forbidden();
		}
		return isset( $job['state']['phase'] ) && 'apply' === $job['state']['phase'] ? self::apply( $job, $operation, $deadline ) : self::scan( $job, $operation );
	}

	/**
	 * Marks as expired the plans nobody confirmed.
	 *
	 * @return void
	 */
	public static function expire_old() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'expired', payload = '' WHERE type = 'plan' AND status = 'ready' AND updated_at < %s", Tables::name( 'jobs' ), gmdate( 'Y-m-d H:i:s', time() - self::SECONDS ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET payload = '' WHERE type = 'plan' AND status NOT IN ( 'pending', 'running', 'ready' ) AND payload <> '' AND updated_at < %s", Tables::name( 'jobs' ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
	}

	/**
	 * Looks for items.
	 *
	 * @param array<string, mixed> $job       Job.
	 * @param Operation            $operation Operation.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function scan( array $job, $operation ) {
		$state  = $job['state'];
		$result = $operation->scan( $job['args']['args'], isset( $state['cursor'] ) ? $state['cursor'] : null, self::SCAN );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$stored = json_decode( Store::payload( $job['id'] ), true );
		$items  = is_array( $stored ) ? $stored : array();
		$known  = array();
		foreach ( $items as $item ) {
			$known[ self::key( $item ) ] = true;
		}
		$truncated = false;
		foreach ( $result['items'] as $found ) {
			if ( count( $items ) >= self::MAX_ITEMS ) {
				$truncated = true;
				break;
			}
			$item = self::item( $operation, $found, $job['user_id'] );
			if ( $item && ! isset( $known[ self::key( $item ) ] ) ) {
				$known[ self::key( $item ) ] = true;
				$items[]                     = $item;
			}
		}
		$payload = wp_json_encode( $items );
		if ( ! is_string( $payload ) || strlen( $payload ) > self::MAX_BYTES ) {
			return new \WP_Error( 'faciro_plan_size', __( 'The plan is too large or has text that cannot be stored. Nothing was changed.', 'facilitated-routines' ) );
		}
		$values = array(
			'payload' => $payload,
			'total'   => count( $items ),
			'state'   => array(
				'phase'  => 'scan',
				'cursor' => $result['cursor'],
				'steps'  => isset( $state['steps'] ) ? (int) $state['steps'] + 1 : 1,
			),
		);
		if ( $result['done'] || $truncated ) {
			$values['status'] = 'ready';
			$values['state']  = array(
				'phase'     => 'ready',
				'hash'      => self::hash( $job, $payload ),
				'expires'   => time() + self::SECONDS,
				'truncated' => $truncated,
				'left_out'  => isset( $result['left_out'] ) ? (int) $result['left_out'] : 0,
			);
		}
		return $values;
	}

	/**
	 * An item as it is stored, or null when the user may not act on it.
	 *
	 * @param Operation $operation Operation.
	 * @param mixed     $found     Item found.
	 * @param int       $user_id   User.
	 * @return array<string, mixed>|null
	 */
	private static function item( $operation, $found, $user_id ) {
		if ( ! is_array( $found ) || ! isset( $found['type'] ) ) {
			return null;
		}
		$text = static function ( $name ) use ( $found ) {
			return isset( $found[ $name ] ) && is_scalar( $found[ $name ] ) ? wp_check_invalid_utf8( (string) $found[ $name ], true ) : '';
		};
		$item = array(
			'type'      => $text( 'type' ),
			'id'        => isset( $found['id'] ) ? (int) $found['id'] : 0,
			'key'       => $text( 'key' ),
			'label'     => $text( 'label' ),
			'reason'    => $text( 'reason' ),
			'certainty' => in_array( $text( 'certainty' ), array( Operation::CERTAIN, Operation::LIKELY ), true ) ? $text( 'certainty' ) : Operation::UNCERTAIN,
			'before'    => $text( 'before' ),
			'after'     => $text( 'after' ),
			'data'      => isset( $found['data'] ) && is_array( $found['data'] ) ? $found['data'] : array(),
		);
		if ( ! $operation->allows( $user_id, $item ) ) {
			return null;
		}
		$now = $operation->snapshot( $item );
		if ( is_wp_error( $now ) ) {
			return null;
		}
		$item['print'] = Journal::hash( $now );
		return $item;
	}

	/**
	 * Does one batch.
	 *
	 * @param array<string, mixed> $job       Job.
	 * @param Operation            $operation Operation.
	 * @param float                $deadline  End of the time.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function apply( array $job, $operation, $deadline ) {
		$items = self::items( $job );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		$state  = $job['state'];
		$errors = $job['errors'];
		$total  = count( $state['selected'] );
		if ( ! $state['started'] ) {
			$chosen = array();
			foreach ( $state['selected'] as $index ) {
				$chosen[] = $items[ $index ];
			}

			/**
			 * Before the first item of a confirmed plan. An exception here stops the plan with nothing changed.
			 *
			 * @since 2.7.0
			 *
			 * @param int                              $plan_id   Plan.
			 * @param string                           $operation Operation.
			 * @param array<int, array<string, mixed>> $items     Items confirmed.
			 * @param int                              $user_id   Author.
			 */
			do_action( 'faciro_before_apply_plan', $job['id'], $operation->id(), $chosen, $job['user_id'] );
			$state['started'] = true;
		}
		self::recover( $job['id'], $operation, $items );
		do {
			$item    = $items[ $state['selected'][ $state['cursor'] ] ];
			$outcome = self::one( $job, $operation, $item );
			++$state['cursor'];
			++$state['in_batch'];
			if ( 'applied' === $outcome || 'skipped' === $outcome ) {
				++$state[ $outcome ];
			} else {
				++$errors;
				++$state['failed'];
				$state['last_error'] = $outcome;
			}
			$batch_ended = $state['in_batch'] >= self::BATCH || $state['cursor'] >= $total;
		} while ( ! $batch_ended && microtime( true ) < $deadline );

		$values = array(
			'done'   => $state['cursor'],
			'errors' => $errors,
		);
		if ( $batch_ended ) {
			if ( $state['failed'] / $state['in_batch'] > self::MAX_ERRORS ) {
				$values['status'] = $state['cursor'] >= $total ? 'done' : 'stopped';
			} elseif ( $state['cursor'] >= $total ) {
				$values['status'] = 'done';
			}
			$state['in_batch'] = 0;
			$state['failed']   = 0;
		}
		$values['state'] = $state;
		return $values;
	}

	/**
	 * Does one item: checks permission and value again, writes the history, acts.
	 *
	 * @param array<string, mixed> $job       Job.
	 * @param Operation            $operation Operation.
	 * @param array<string, mixed> $item      Item.
	 * @return string "applied", "skipped" or the message of the error.
	 */
	private static function one( array $job, $operation, array $item ) {
		if ( ! $operation->allows( $job['user_id'], $item ) ) {
			return 'skipped';
		}
		$now = $operation->snapshot( $item );
		if ( is_wp_error( $now ) || Journal::hash( $now ) !== $item['print'] ) {
			return 'skipped';
		}
		$entry = Journal::open(
			array(
				'batch'       => $job['state']['batch'],
				'plan_id'     => $job['id'],
				'operation'   => $operation->id(),
				'object_type' => $item['type'],
				'object_id'   => $item['id'],
				'object_key'  => $item['key'],
				'label'       => $item['label'],
				'user_id'     => $job['user_id'],
				'before'      => $now,
			)
		);
		if ( is_wp_error( $entry ) ) {
			return $entry->get_error_message();
		}
		try {
			$result = Repository::quietly(
				static function () use ( $operation, $item ) {
					return $operation->apply( $item );
				}
			);
		} catch ( \Throwable $error ) {
			$result = new \WP_Error( 'faciro_apply_failed', __( 'The change was interrupted by an error.', 'facilitated-routines' ) );
		}
		$more = array();
		foreach ( array( 'revision_id', 'quarantine_id' ) as $column ) {
			if ( is_array( $result ) && isset( $result[ $column ] ) ) {
				$more[ $column ] = (int) $result[ $column ];
			}
		}
		if ( isset( $more['quarantine_id'] ) ) {
			$item['quarantine'] = $more['quarantine_id'];
		}
		$after = $operation->snapshot( $item );
		if ( is_wp_error( $result ) ) {
			// An error after a partial change is not lost: it waits for a person.
			Journal::close( $entry, $after === $now ? 'failed' : 'review', null, $more );
			return $result->get_error_message();
		}
		if ( is_wp_error( $after ) ) {
			Journal::close( $entry, 'review', null, $more );
			return $after->get_error_message();
		}
		Journal::close( $entry, $operation->undoable( $item ) ? 'done' : 'note', $after, $more );
		return 'applied';
	}

	/**
	 * Entries of this plan left open by a request that died.
	 *
	 * @param int                              $plan_id   Plan.
	 * @param Operation                        $operation Operation.
	 * @param array<int, array<string, mixed>> $items     Items.
	 * @return void
	 */
	private static function recover( $plan_id, $operation, array $items ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE plan_id = %d AND status = 'pending'", Tables::name( 'journal' ), $plan_id ), ARRAY_A );
		foreach ( $rows as $row ) {
			$wanted = null;
			foreach ( $items as $item ) {
				if ( self::key( $item ) === self::key( Journal::item_of( $row ) ) ) {
					$wanted = $operation->expected( $item );
					break;
				}
			}
			$now = $operation->snapshot( Journal::item_of( $row ) );
			if ( $now === $row['before_value'] ) {
				Journal::close( (int) $row['id'], 'failed' );
			} elseif ( null !== $wanted && $now === $wanted ) {
				Journal::close( (int) $row['id'], $operation->undoable( Journal::item_of( $row ) ) ? 'done' : 'note', $now );
			} else {
				Journal::close( (int) $row['id'], 'review' );
				$operation->mend( Journal::item_of( $row ) );
			}
		}
	}

	/**
	 * Key of an item inside a plan.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string
	 */
	private static function key( array $item ) {
		return $item['type'] . '|' . $item['id'] . '|' . $item['key'];
	}

	/**
	 * Summary of a plan.
	 *
	 * @param array<string, mixed> $job     Job.
	 * @param string               $payload Items, as stored.
	 * @return string
	 */
	private static function hash( array $job, $payload ) {
		return hash_hmac( 'sha256', $job['id'] . '|' . $job['user_id'] . '|' . wp_json_encode( $job['args'] ) . '|' . $payload, wp_salt( 'auth' ) );
	}

	/**
	 * Refusal.
	 *
	 * @return \WP_Error
	 */
	private static function forbidden() {
		return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ), array( 'status' => 403 ) );
	}
}
