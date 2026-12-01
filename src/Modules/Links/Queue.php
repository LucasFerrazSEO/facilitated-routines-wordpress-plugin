<?php
/**
 * Check of addresses in the queue.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job "links_check": one address at a time, each one once for the whole site, with a limit by domain.
 * An address is only broken after failing on two different days.
 */
class Queue {

	const HOST_LIMIT   = 200; // Addresses of one domain in 24 hours.
	const CONFIRMED    = 2; // Days of failure.
	const APART        = 43200; // Seconds between two failures that count.
	const PIECE        = 5000;
	const AGAIN_FAILED = 72000; // 20 hours.
	const AGAIN_OK     = 604800; // 7 days.
	const AGAIN_DOUBT  = 259200; // 3 days, when it was already in doubt.
	const UNPUBLISHED  = 'unpublished'; // A post of this site that visitors do not see yet.
	const BROKEN       = array( Checker::NOT_FOUND, Checker::GONE, Checker::DNS, Checker::INVALID );

	/**
	 * One step.
	 *
	 * @param array<string, mixed> $job      Job.
	 * @param float                $deadline End of the time.
	 * @return array<string, mixed>
	 */
	public static function step( array $job, $deadline ) {
		$state = $job['state'] + array(
			'steps'  => 0,
			'index'  => null,
			'due'    => -1,
			'own'    => 0,
			'full'   => array(),
			'memory' => array(),
		);
		++$state['steps'];
		$done = $job['done'];
		if ( ! is_array( $state['index'] ) ) {
			$state['index'] = Index::begin( false );
		}
		if ( 'done' !== $state['index']['phase'] ) {
			$state['index'] = Index::advance( $state['index'], $deadline );
			return array( 'state' => $state );
		}
		if ( $state['due'] < 0 ) {
			$state['own'] = self::own_posts( (int) $state['own'], $deadline );
			if ( $state['own'] >= 0 ) {
				return array( 'state' => $state );
			}
			$state['due'] = self::due_count();
			return array(
				'state' => $state,
				'total' => $state['due'],
			);
		}
		$checker = new Checker( null, $state['memory'] );
		$images  = new ImageChecker( $checker );
		$seen    = array();
		$rows    = self::due( $state['full'] );
		foreach ( $rows as $row ) {
			if ( isset( $seen[ $row['url_hash'] ] ) || in_array( $row['host'], $state['full'], true ) ) {
				continue;
			}
			$resting = isset( $state['memory']['resting'][ $row['host'] ] ) ? $state['memory']['resting'][ $row['host'] ] : '';
			if ( ( '' !== $resting && Checker::DNS !== $resting ) || self::is_full( $row ) ) {
				$state['full'][] = $row['host'];
				continue;
			}
			$seen[ $row['url_hash'] ] = true;
			self::record( $row, self::state( $row, $checker, $images ) );
			$state['memory'] = $checker->memory();
			++$done;
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}
		unset( $state['memory']['known'] ); // The table remembers.
		$values = array(
			'state' => $state,
			'done'  => $done,
			'total' => max( $job['total'], $done ),
		);
		if ( ! $rows ) {
			$values['status'] = 'done';
		}
		return $values;
	}

	/**
	 * Addresses of one domain in 24 hours.
	 *
	 * @return int
	 */
	public static function host_limit() {
		/**
		 * Addresses of one domain checked in 24 hours, from 1 to 5000. This site has no limit.
		 *
		 * @since 2.7.0
		 *
		 * @param int $limit Limit.
		 */
		$limit = apply_filters( 'faciro_link_host_limit', self::HOST_LIMIT );
		return is_numeric( $limit ) ? max( 1, min( 5000, (int) $limit ) ) : self::HOST_LIMIT;
	}

	/**
	 * What has to be checked now: each answer says when to ask again.
	 *
	 * @return string Prepared condition.
	 */
	private static function condition() {
		global $wpdb;
		return $wpdb->prepare( 'due_at <= %d', time() );
	}

	/**
	 * Links to published posts of this site need no request. By pieces: in a large site one query takes minutes.
	 *
	 * @param int   $last     Last row seen.
	 * @param float $deadline End of the time.
	 * @return int Last row seen, or -1 at the end.
	 */
	private static function own_posts( $last, $deadline ) {
		global $wpdb;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin. Jumps over the numbers no longer in use.
			$first = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM %i WHERE id > %d', Tables::name( 'links' ), $last ) );
			if ( ! $first ) {
				return -1;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Pieces prepared by in() and condition().
			$wpdb->query( $wpdb->prepare( "UPDATE %i l INNER JOIN {$wpdb->posts} p ON p.ID = l.target_id AND p.post_status = 'publish' SET l.state = 'ok', l.checks = 0, l.first_failed_at = NULL, l.failed_at = NULL, l.checked_at = %s, l.due_at = %d WHERE l.kind = 'internal' AND l.resolved = 1 AND p.post_type IN ", Tables::name( 'links' ), gmdate( 'Y-m-d H:i:s' ), time() + self::AGAIN_OK ) . Index::in( Index::types() ) . ' AND ' . self::condition() . $wpdb->prepare( ' AND l.id >= %d AND l.id < %d', $first, $first + self::PIECE ) );
			$last = $first + self::PIECE - 1;
		} while ( microtime( true ) < $deadline );
		return $last;
	}

	/**
	 * How many addresses have to be checked.
	 *
	 * @return int
	 */
	private static function due_count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Condition prepared by condition().
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT url_hash) FROM %i WHERE ', Tables::name( 'links' ) ) . self::condition() );
	}

	/**
	 * The addresses waiting for longer, without the domains that are left alone in this run.
	 *
	 * @param string[] $full Domains.
	 * @return array<int, array<string, mixed>>
	 */
	private static function due( array $full ) {
		global $wpdb;
		$not = $full ? ' AND host NOT IN ' . Index::in( $full ) : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Pieces prepared by in() and condition().
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, url_hash, kind, host, target_id, state, checks, first_failed_at, failed_at FROM %i WHERE ', Tables::name( 'links' ) ) . self::condition() . $not . ' ORDER BY due_at, id LIMIT 50', ARRAY_A );
	}

	/**
	 * Whether the domain of a row reached its limit. This site has none.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return bool
	 */
	private static function is_full( array $row ) {
		global $wpdb;
		if ( 'invalid' === $row['kind'] || Url::is_internal( $row['url'] ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT url_hash) FROM %i WHERE host = %s AND checked_at >= %s', Tables::name( 'links' ), $row['host'], gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ) >= self::host_limit();
	}

	/**
	 * State of an address now.
	 *
	 * @param array<string, mixed> $row     Row.
	 * @param Checker              $checker Checker.
	 * @param ImageChecker         $images  Checker of files.
	 * @return string
	 */
	private static function state( array $row, $checker, $images ) {
		if ( 'invalid' === $row['kind'] ) {
			return Checker::INVALID;
		}
		if ( 'external' === $row['kind'] ) {
			return $checker->check( $row['url'] );
		}
		$target = 'internal' === $row['kind'] && (int) $row['target_id'] ? get_post( (int) $row['target_id'] ) : null;
		if ( $target && 'publish' !== $target->post_status && in_array( $target->post_status, Index::STATUSES, true ) ) {
			return self::UNPUBLISHED;
		}
		$state = $images->state( $row['url'] );
		// The library may show a file of this site from another address: the stored one says nothing.
		return Checker::OK !== $state && $images->is_served_elsewhere( $row['url'] ) ? Checker::UNSUPPORTED : $state;
	}

	/**
	 * Writes the answer in every post that has the address.
	 *
	 * @param array<string, mixed> $row   Row.
	 * @param string               $state State.
	 * @return void
	 */
	private static function record( array $row, $state ) {
		global $wpdb;
		$now    = time();
		$checks = (int) $row['checks'];
		$first  = $row['first_failed_at'];
		$last   = $row['failed_at'];
		$broken = in_array( $state, self::BROKEN, true );
		$again  = self::AGAIN_FAILED;
		if ( Checker::OK === $state ) {
			$again  = self::AGAIN_OK;
			$checks = 0;
			$first  = null;
			$last   = null;
		} elseif ( $broken ) {
			$before = null === $last ? 0 : (int) strtotime( $last . ' UTC' );
			if ( null === $last || ( $now - $before >= self::APART && gmdate( 'Y-m-d', $now ) !== gmdate( 'Y-m-d', $before ) ) ) {
				++$checks;
				$last = gmdate( 'Y-m-d H:i:s', $now );
			}
			$checks = 'invalid' === $row['kind'] ? max( self::CONFIRMED, $checks ) : $checks; // An address that is not one does not change by itself. What a server answers does.
			$first  = null === $first ? $last : $first;
			$again  = $checks >= self::CONFIRMED ? self::AGAIN_DOUBT : $again;
		} elseif ( $row['state'] === $state ) {
			$again = self::AGAIN_DOUBT;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->update(
			Tables::name( 'links' ),
			array(
				'state'           => $state,
				'checks'          => $checks,
				'first_failed_at' => $first,
				'failed_at'       => $last,
				'checked_at'      => gmdate( 'Y-m-d H:i:s', $now ),
				'due_at'          => $now + $again,
			),
			array( 'url_hash' => $row['url_hash'] )
		);
	}
}
