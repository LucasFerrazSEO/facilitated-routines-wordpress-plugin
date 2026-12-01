<?php
/**
 * State of the migration.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Migration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One option, with autoload: what was done, what failed and what still has to be asked.
 */
class State {

	const OPTION = 'faciro_migration';
	const LOCK   = 'faciro_migration_lock';
	const STALE  = 180;

	/**
	 * The stored state, always complete.
	 *
	 * @return array{status: string, from: string, began: int, last_id: int, tried: int, source: string, notified: int, steps: array<string, array{status: string, done: int, error: string}>, choices: array<string, string>}
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$clean  = array(
			'status'   => isset( $stored['status'] ) && in_array( $stored['status'], array( 'done', 'failed' ), true ) ? $stored['status'] : 'pending',
			'from'     => isset( $stored['from'] ) && is_string( $stored['from'] ) ? $stored['from'] : '',
			'began'    => isset( $stored['began'] ) ? (int) $stored['began'] : 0,
			'last_id'  => isset( $stored['last_id'] ) ? (int) $stored['last_id'] : 0,
			'tried'    => isset( $stored['tried'] ) ? (int) $stored['tried'] : 0,
			'source'   => isset( $stored['source'] ) && 'options' === $stored['source'] ? 'options' : 'settings',
			'notified' => isset( $stored['notified'] ) ? (int) $stored['notified'] : 0,
			'steps'    => array(),
			'choices'  => array(),
		);
		foreach ( isset( $stored['steps'] ) && is_array( $stored['steps'] ) ? $stored['steps'] : array() as $id => $step ) {
			if ( is_string( $id ) && is_array( $step ) && isset( $step['status'] ) && is_string( $step['status'] ) ) {
				$clean['steps'][ $id ] = array(
					'status' => $step['status'],
					'done'   => isset( $step['done'] ) ? (int) $step['done'] : 0,
					'error'  => isset( $step['error'] ) && is_string( $step['error'] ) ? $step['error'] : '',
				);
			}
		}
		foreach ( isset( $stored['choices'] ) && is_array( $stored['choices'] ) ? $stored['choices'] : array() as $key => $answer ) {
			if ( in_array( $answer, array( 'ask', 'keep', 'off' ), true ) ) {
				$clean['choices'][ (string) $key ] = $answer;
			}
		}
		return $clean;
	}

	/**
	 * Forgets what this request read: another one may have written.
	 *
	 * @return void
	 */
	public static function fresh() {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Writes some fields. The others stay as they are stored now.
	 *
	 * @param array<string, mixed> $fields Fields.
	 * @return void
	 */
	public static function put( array $fields ) {
		self::fresh();
		update_option( self::OPTION, array_merge( self::get(), $fields ), true );
	}

	/**
	 * Takes the lock, or the one left by a request that died.
	 *
	 * @return string Token; empty when another request has it.
	 */
	public static function lock() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors();
		$token = time() . ' ' . wp_generate_password( 12, false );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock needs the database to decide.
		$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK, $token ) );
		if ( 1 !== $done ) {
			$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
			$done = '' !== $held && (int) $held < time() - self::STALE ? $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $token, self::LOCK, $held ) ) : 0;
		}
		// phpcs:enable
		$wpdb->suppress_errors( $quiet );
		return 1 === $done ? $token : '';
	}

	/**
	 * Whether the lock was not taken by another request.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function holds_lock( $token ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- See lock().
		return $token === $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
	}

	/**
	 * Releases the lock, only the own.
	 *
	 * @param string $token Token.
	 * @return void
	 */
	public static function unlock( $token ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- See lock().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, $token ) );
		wp_cache_delete( self::LOCK, 'options' );
	}

	/**
	 * Whether the old logs must wait for the migration before losing rows. Never for more than 7 days.
	 *
	 * @return bool
	 */
	public static function holds_logs() {
		$state = self::get();
		return $state['began'] > time() - WEEK_IN_SECONDS && 'done' !== $state['status'];
	}
}
