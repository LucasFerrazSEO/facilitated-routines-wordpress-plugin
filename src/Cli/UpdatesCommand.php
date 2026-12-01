<?php
/**
 * Command line of the comparison before and after an update.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Cli;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Updates\Check;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Command "wp faciro updates".
 */
class UpdatesCommand {

	/**
	 * Saves the state of the pages, compares, or shows the last comparison.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : before, after or show. Ends with an error when there are differences, for use in scripts.
	 *
	 * [--apply]
	 * : Opens the pages. Without this, only shows how many would be opened.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function run( $args, $options ) {
		$action = isset( $args[0] ) ? (string) $args[0] : '';
		if ( ! Capabilities::allows( get_current_user_id(), 'show' === $action ? Capabilities::VIEW : Capabilities::RUN ) ) {
			\WP_CLI::error( __( 'Unauthorized. Use --user.', 'facilitated-routines' ) );
		}
		if ( 'before' === $action || 'after' === $action ) {
			if ( empty( $options['apply'] ) ) {
				$stored = Check::stored();
				\WP_CLI::line( ( 'after' === $action && $stored['before'] ? sprintf( /* translators: %d: number of pages. */ _n( '%d page would be opened.', '%d pages would be opened.', count( $stored['before']['rows'] ), 'facilitated-routines' ), count( $stored['before']['rows'] ) ) . ' ' : '' ) . __( 'Nothing was opened. Use --apply.', 'facilitated-routines' ) );
				return;
			}
			$id = Check::start( $action, array(), get_current_user_id() );
			if ( is_wp_error( $id ) ) {
				\WP_CLI::error( $id->get_error_message() );
				return;
			}
			do {
				$job = Runner::run( $id );
				if ( is_wp_error( $job ) ) {
					\WP_CLI::error( $job->get_error_message() );
					return;
				}
			} while ( in_array( $job['status'], Store::OPEN, true ) );
			if ( 'done' !== $job['status'] ) {
				\WP_CLI::error( isset( $job['state']['error'] ) ? (string) $job['state']['error'] : __( 'The pages could not be read.', 'facilitated-routines' ) );
			}
			if ( 'before' === $action ) {
				/* translators: %d: number of pages. */
				\WP_CLI::success( sprintf( _n( '%d page saved.', '%d pages saved.', $job['done'], 'facilitated-routines' ), $job['done'] ) );
				return;
			}
		} elseif ( 'show' !== $action ) {
			\WP_CLI::error( __( 'Use before, after or show.', 'facilitated-routines' ) );
		}
		$result = Check::result( current_user_can( 'manage_options' ) );
		foreach ( $result['versions'] as $row ) {
			\WP_CLI::line( $row['name'] . ': ' . $row['before'] . ' -> ' . $row['after'] );
		}
		foreach ( $result['differences'] as $row ) {
			\WP_CLI::line( $row['url'] . ' ' . $row['field'] . ': ' . $row['before'] . ' -> ' . $row['after'] );
		}
		foreach ( array( 'unread', 'cached' ) as $mark ) {
			foreach ( $result[ $mark ] as $url ) {
				\WP_CLI::warning( $mark . ': ' . $url );
			}
		}
		if ( $result['differences'] ) {
			/* translators: %d: number of differences. */
			\WP_CLI::error( sprintf( _n( '%d difference.', '%d differences.', count( $result['differences'] ), 'facilitated-routines' ), count( $result['differences'] ) ) );
		}
		if ( $result['unread'] ) {
			/* translators: %d: number of pages. */
			\WP_CLI::error( sprintf( _n( '%d page could not be read.', '%d pages could not be read.', count( $result['unread'] ), 'facilitated-routines' ), count( $result['unread'] ) ) );
		}
		\WP_CLI::success( '' === $result['after'] ? __( 'Not compared yet.', 'facilitated-routines' ) : __( 'No differences.', 'facilitated-routines' ) );
	}
}
