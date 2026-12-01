<?php
/**
 * Command line of the content audit and of the links.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Cli;

use FacilitatedRoutines\Modules\Content\Audit;
use FacilitatedRoutines\Modules\Links\Report;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only reading. To build the index and to check the links: wp faciro jobs start links_index|links_check --apply.
 * To remove: wp faciro plan broken_links|broken_images.
 */
class ContentCommands {

	/**
	 * Content audit.
	 *
	 * ## OPTIONS
	 *
	 * [<issue>]
	 * : no_featured, no_internal, no_external, orphan, no_alt, no_title or same_title. Without it, shows the counts.
	 *
	 * [--any]
	 * : Also what is not published.
	 *
	 * [--type=<type>]
	 * : Post type.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function audit( $args, $options ) {
		self::need();
		if ( ! isset( $args[0] ) ) {
			foreach ( Audit::counts() as $issue => $count ) {
				\WP_CLI::line( $issue . ' ' . $count );
			}
			return;
		}
		$done = Audit::csv(
			array(
				'issue'  => $args[0],
				'status' => empty( $options['any'] ) ? 'publish' : 'any',
				'type'   => isset( $options['type'] ) ? (string) $options['type'] : '',
			)
		);
		if ( is_wp_error( $done ) ) {
			\WP_CLI::error( $done->get_error_message() );
		}
	}

	/**
	 * Links and images checked.
	 *
	 * ## OPTIONS
	 *
	 * [<status>]
	 * : all, broken, waiting, doubt, ok or unchecked. Without it, shows the counts.
	 *
	 * [--page=<page>]
	 * : Page of 100 items.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function links( $args, $options ) {
		self::need();
		if ( ! isset( $args[0] ) ) {
			$summary = Report::summary();
			\WP_CLI::line( 'index ' . ( $summary['built'] ? gmdate( 'c', $summary['built_at'] ) : '-' ) );
			\WP_CLI::line( 'pending ' . $summary['pending'] );
			foreach ( $summary['counts'] as $status => $count ) {
				\WP_CLI::line( $status . ' ' . $count );
			}
			return;
		}
		if ( ! in_array( $args[0], Report::STATUSES, true ) ) {
			/* translators: %s: list of words. */
			\WP_CLI::error( sprintf( __( 'Use one of: %s.', 'facilitated-routines' ), implode( ', ', Report::STATUSES ) ) );
		}
		$found = Report::search(
			array(
				'status'   => $args[0],
				'page'     => isset( $options['page'] ) ? (int) $options['page'] : 1,
				'per_page' => 100,
			)
		);
		foreach ( $found['items'] as $item ) {
			\WP_CLI::line( $item['post'] . ' ' . $item['kind'] . ' ' . ( '' === $item['state'] ? '-' : $item['state'] ) . ' ' . $item['failed_days'] . ' ' . $item['url'] );
		}
	}

	/**
	 * Stops who may not see.
	 *
	 * @return void
	 */
	private static function need() {
		if ( ! Capabilities::allows( get_current_user_id(), Capabilities::VIEW ) ) {
			/* translators: %s: capability. */
			\WP_CLI::error( sprintf( __( 'Unauthorized. Use --user with a user that has the capability %s.', 'facilitated-routines' ), Capabilities::VIEW ) );
		}
	}
}
