<?php
/**
 * Routes of the migration.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Migration\Choices;
use FacilitatedRoutines\Migration\Migrator;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report, and answers about the adjustments that a previous version turned on.
 */
class MigrationRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		Api::route(
			'/migration',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'report' ),
				),
			),
			array(
				'status'    => Api::field( 'string', __( 'State: pending, done or failed.', 'facilitated-routines' ) ),
				'read_only' => Api::field( 'boolean', __( 'Whether the plugin only shows.', 'facilitated-routines' ) ),
				'steps'     => Api::field( 'array', __( 'Steps, with what each one did.', 'facilitated-routines' ) ),
				'choices'   => Api::field( 'array', __( 'Adjustments waiting for an answer.', 'facilitated-routines' ) ),
				'old_data'  => Api::field( 'object', __( 'Old logs and when they will be deleted.', 'facilitated-routines' ) ),
			)
		);
		Api::route(
			'/migration/choices',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'answer' ),
					'args'       => array(
						'key'    => Api::text( '^[a-z0-9_]{1,60}$' ),
						'answer' => array(
							'type'              => 'string',
							'enum'              => array( 'keep', 'off' ),
							'required'          => true,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'rest_sanitize_request_arg',
						),
					),
				),
			),
			array( 'choices' => Api::field( 'array', __( 'Adjustments still waiting.', 'facilitated-routines' ) ) )
		);
	}

	/**
	 * Report.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function report() {
		return Api::answer( Migrator::report() );
	}

	/**
	 * Answers about one adjustment.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function answer( $request ) {
		// A setting of the site also asks for the permission of the site.
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ), array( 'status' => 403 ) );
		}
		\FacilitatedRoutines\Plugin::load_all();
		$done = Choices::answer( (string) $request['key'], (string) $request['answer'] );
		return Api::answer( is_wp_error( $done ) ? $done : array( 'choices' => Choices::pending() ) );
	}
}
