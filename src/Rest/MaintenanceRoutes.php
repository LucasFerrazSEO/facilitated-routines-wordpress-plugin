<?php
/**
 * Routes of the comparison before and after an update, and of the summary by e-mail.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Modules\Digest\Digest;
use FacilitatedRoutines\Modules\Updates\Check;
use FacilitatedRoutines\Modules\Updates\Pages;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cleanup of the database has no route of its own: it is a plan.
 */
class MaintenanceRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		Api::route(
			'/updates',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'read' ),
				),
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'start' ),
					'args'       => array(
						'moment' => Api::text( '^(before|after)$' ),
						'urls'   => array(
							'type'              => 'array',
							'default'           => array(),
							'maxItems'          => Pages::EXTRA,
							'items'             => array( 'type' => 'string' ),
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'rest_sanitize_request_arg',
						),
					),
				),
			),
			array(
				'before'      => Api::field( 'string', __( 'When the state before was saved.', 'facilitated-routines' ) ),
				'after'       => Api::field( 'string', __( 'When it was compared.', 'facilitated-routines' ) ),
				'pages'       => Api::field( 'integer', __( 'Pages of the sample.', 'facilitated-routines' ) ),
				'differences' => Api::field( 'array', __( 'Differences.', 'facilitated-routines' ) ),
				'unread'      => Api::field( 'array', __( 'Pages that could not be read.', 'facilitated-routines' ) ),
				'cached'      => Api::field( 'array', __( 'Pages answered by a cache.', 'facilitated-routines' ) ),
				'versions'    => Api::field( 'array', __( 'Versions that changed.', 'facilitated-routines' ) ),
				'waiting'     => Api::field( 'boolean', __( 'Whether an update ended and nobody compared.', 'facilitated-routines' ) ),
				'job'         => Api::field( 'integer', __( 'Task.', 'facilitated-routines' ) ),
			)
		);
		$digest = static function ( $method, $callback ) {
			return array(
				'method'     => $method,
				'capability' => Capabilities::MANAGE,
				'callback'   => array( __CLASS__, $callback ),
			);
		};
		Api::route( '/digest', array( $digest( 'GET', 'digest' ), $digest( 'POST', 'subscribe' ), $digest( 'DELETE', 'unsubscribe' ) ), array( 'on' => Api::field( 'boolean', __( 'Whether the current user receives the summary.', 'facilitated-routines' ) ) ) );
	}

	/**
	 * Result.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function read() {
		return Api::answer( Check::result( current_user_can( 'manage_options' ) ) + array( 'waiting' => Check::waiting() ) );
	}

	/**
	 * Saves the state or compares.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function start( $request ) {
		$job = Check::start( (string) $request['moment'], (array) $request['urls'], get_current_user_id() );
		return is_wp_error( $job ) ? Api::answer( $job ) : Api::answer( array( 'job' => $job ), 201 );
	}

	/**
	 * Whether the current user receives the summary.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function digest() {
		return Api::answer( array( 'on' => Digest::is_on( get_current_user_id() ) ) );
	}

	/**
	 * Turns it on for the current user.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function subscribe() {
		$done = Digest::subscribe( get_current_user_id() );
		return is_wp_error( $done ) ? Api::answer( $done ) : self::digest();
	}

	/**
	 * Turns it off for the current user.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function unsubscribe() {
		Digest::unsubscribe( get_current_user_id() );
		return self::digest();
	}
}
