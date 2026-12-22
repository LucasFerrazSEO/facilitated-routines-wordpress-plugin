<?php
/**
 * Routes of the checks of the pages.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Modules\Checks\Catalog;
use FacilitatedRoutines\Modules\Checks\Records;
use FacilitatedRoutines\Modules\Checks\Run;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starting a reading, its numbers, what was found, and ignoring a finding.
 */
class ChecksRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		Api::route(
			'/checks',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'findings' ),
					'args'       => array(
						'state' => Api::text( '^(' . implode( '|', Records::STATES ) . ')$', false ) + array( 'default' => 'open' ),
						'level' => Api::text( '^(' . implode( '|', Catalog::LEVELS ) . ')$', false ),
						'code'  => Api::text( '^[A-Za-z0-9_.-]{2,40}$', false ),
					) + Api::paging(),
				),
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'start' ),
					'args'       => array( 'scope' => Api::text( '^(' . implode( '|', Run::SCOPES ) . ')$', false ) + array( 'default' => 'sample' ) ),
				),
			),
			array(
				'total' => Api::field( 'integer', __( 'Total.', 'facilitated-routines' ) ),
				'items' => Api::field( 'array', __( 'Items.', 'facilitated-routines' ) ),
				'job'   => Api::field( 'integer', __( 'Task.', 'facilitated-routines' ) ),
			)
		);
		Api::route(
			'/checks/summary',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'summary' ),
				),
			),
			array(
				'pages'  => Api::field( 'integer', __( 'Pages read, or that could not be.', 'facilitated-routines' ) ),
				'unread' => Api::field( 'array', __( 'Pages that could not be read.', 'facilitated-routines' ) ),
				'levels' => Api::field( 'object', __( 'Findings by level', 'facilitated-routines' ) ),
			)
		);
		Api::route(
			'/checks/(?P<id>\d+)',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'ignore' ),
					'args'       => array(
						'id'    => Api::integer( 1, PHP_INT_MAX ),
						'state' => Api::text( '^(open|ignored)$' ),
					),
				),
			),
			array( 'state' => Api::field( 'string', __( 'State of the finding.', 'facilitated-routines' ) ) )
		);
	}

	/**
	 * What was found.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function findings( $request ) {
		$found = Records::search(
			array(
				'state'    => (string) $request['state'],
				'level'    => (string) $request['level'],
				'code'     => (string) $request['code'],
				'page'     => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
			)
		);
		foreach ( $found['items'] as $index => $item ) {
			$about = Catalog::about( $item['code'] );
			// Who ignored it is only for the screen.
			unset( $item['ignored_by'] );
			$found['items'][ $index ] = $item + array(
				'label'  => $about['label'],
				'source' => $about['source'],
			);
		}
		return Api::answer( $found );
	}

	/**
	 * Starts a reading.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function start( $request ) {
		$job = Run::start( (string) $request['scope'], get_current_user_id() );
		return is_wp_error( $job ) ? Api::answer( $job ) : Api::answer( array( 'job' => $job ), 201 );
	}

	/**
	 * Numbers, and the pages that could not be read.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function summary() {
		return Api::answer( array( 'unread' => Records::unread() ) + Records::summary() );
	}

	/**
	 * Ignores a finding, or takes it back.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function ignore( $request ) {
		$done = Records::ignore( (int) $request['id'], 'ignored' === $request['state'], get_current_user_id() );
		return is_wp_error( $done ) ? Api::answer( $done ) : Api::answer( array( 'state' => (string) $request['state'] ) );
	}
}
