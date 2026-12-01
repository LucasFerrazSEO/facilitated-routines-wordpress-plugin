<?php
/**
 * Daily cleanup of the history, the quarantine and the queue.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Jobs;

use FacilitatedRoutines\Operations\Registry;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Plan;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job "cleanup".
 */
class Cleanup {

	/**
	 * One step: first what was interrupted, then what expired.
	 *
	 * @param array<string, mixed> $job Job.
	 * @return array<string, mixed>
	 */
	public static function step( array $job ) {
		$part = isset( $job['state']['part'] ) ? (int) $job['state']['part'] : 0;
		$done = $job['done'];
		switch ( $part ) {
			case 0:
				self::interrupted();
				Quarantine::repair();
				Plan::expire_old();
				break;
			case 1:
				$count = Quarantine::purge();
				$done += $count;
				if ( $count ) {
					--$part;
				}
				break;
			case 2:
				$count = Journal::purge();
				$done += $count;
				if ( $count ) {
					--$part;
				}
				break;
			default:
				Store::purge();
				return array(
					'status' => 'done',
					'done'   => $done,
				);
		}
		return array(
			'state' => array(
				'part' => $part + 1,
				'done' => $done,
			),
			'done'  => $done,
		);
	}

	/**
	 * Entries of a request that died, one hour ago or more: what can be told is told, the rest waits
	 * for a person.
	 *
	 * @return void
	 */
	private static function interrupted() {
		global $wpdb;
		$limit = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( status = 'pending' AND created_at < %s ) OR ( status = 'undoing' AND undone_at < %s ) LIMIT 100", Tables::name( 'journal' ), $limit, $limit ), ARRAY_A );
		foreach ( $rows as $row ) {
			$operation = Registry::get( (string) $row['operation'] );
			$now       = $operation ? $operation->snapshot( Journal::item_of( $row ) ) : null;
			$same      = is_string( $now ) && Journal::hash( $now ) === Journal::hash( (string) $row['before_value'] );
			if ( 'pending' === $row['status'] ) {
				Journal::close( (int) $row['id'], $same ? 'failed' : 'review' );
				if ( $operation && ! $same ) {
					$operation->mend( Journal::item_of( $row ) );
				}
			} elseif ( $same ) {
				Journal::close( (int) $row['id'], 'undone' );
			} else {
				$still = is_string( $now ) && Journal::hash( $now ) === $row['after_hash'];
				Journal::close( (int) $row['id'], $still ? 'done' : 'review', null, array( 'undone_at' => null ) );
				if ( $operation && ! $still ) {
					$operation->mend( Journal::item_of( $row ) );
				}
			}
		}
	}
}
