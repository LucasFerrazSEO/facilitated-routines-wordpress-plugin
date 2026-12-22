<?php
/**
 * REST API.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every route has a capability, checked arguments and a schema. The nonce of the cookies is the one
 * of the REST API itself.
 */
class Api {

	const NAME = 'facilitated-routines/v1';

	/**
	 * Hook of rest_api_init.
	 *
	 * @return void
	 */
	public static function register() {
		SettingsRoutes::register();
		PlanRoutes::register();
		HistoryRoutes::register();
		JobRoutes::register();
		TrafficRoutes::register();
		MaintenanceRoutes::register();
		ContentRoutes::register();
		ChecksRoutes::register();
		MigrationRoutes::register();
	}

	/**
	 * Registers a route.
	 *
	 * @param string                              $path      Path.
	 * @param array<int, array<string, mixed>>    $endpoints Endpoints: method, capability, callback and args.
	 * @param array<string, array<string, mixed>> $fields    Properties of the answer.
	 * @return void
	 */
	public static function route( $path, array $endpoints, array $fields ) {
		$route = array(
			'schema' => static function () use ( $path, $fields ) {
				return array(
					'$schema'    => 'http://json-schema.org/draft-04/schema#',
					'title'      => 'faciro' . preg_replace( '/[^a-z]+/', '-', $path ),
					'type'       => 'object',
					'properties' => $fields,
				);
			},
		);
		foreach ( $endpoints as $endpoint ) {
			$cap     = $endpoint['capability'];
			$route[] = array(
				'methods'             => $endpoint['method'],
				'callback'            => $endpoint['callback'],
				'permission_callback' => static function () use ( $cap ) {
					return self::permission( $cap );
				},
				'args'                => isset( $endpoint['args'] ) ? $endpoint['args'] : array(),
			);
		}
		register_rest_route( self::NAME, $path, $route );
	}

	/**
	 * Permission of a route.
	 *
	 * @param string $cap Capability.
	 * @return true|\WP_Error
	 */
	public static function permission( $cap ) {
		if ( Capabilities::allows( get_current_user_id(), $cap ) ) {
			return true;
		}
		return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Argument of type integer.
	 *
	 * @param int      $minimum  Minimum.
	 * @param int      $maximum  Maximum.
	 * @param int|null $standard Value when it is not sent; null makes it required.
	 * @return array<string, mixed>
	 */
	public static function integer( $minimum, $maximum, $standard = null ) {
		$arg = array(
			'type'              => 'integer',
			'minimum'           => $minimum,
			'maximum'           => $maximum,
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => 'rest_sanitize_request_arg',
		);
		if ( null === $standard ) {
			$arg['required'] = true;
		} else {
			$arg['default'] = $standard;
		}
		return $arg;
	}

	/**
	 * Argument of type text.
	 *
	 * @param string $pattern  Pattern.
	 * @param bool   $required Whether it must be sent.
	 * @return array<string, mixed>
	 */
	public static function text( $pattern, $required = true ) {
		return array(
			'type'              => 'string',
			'pattern'           => $pattern,
			'required'          => $required,
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => 'rest_sanitize_request_arg',
		);
	}

	/**
	 * Argument of type object.
	 *
	 * @param bool $required Whether it must be sent.
	 * @return array<string, mixed>
	 */
	public static function dictionary( $required = true ) {
		$arg = array(
			'type'              => 'object',
			'required'          => $required,
			'validate_callback' => static function ( $value ) {
				return is_array( $value ) ? true : new \WP_Error( 'rest_invalid_param', __( 'It must be an object.', 'facilitated-routines' ) );
			},
		);
		if ( ! $required ) {
			$arg['default'] = array();
		}
		return $arg;
	}

	/**
	 * Arguments of a list.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function paging() {
		return array(
			'page'     => self::integer( 1, 100000, 1 ),
			'per_page' => self::integer( 1, 100, 20 ),
		);
	}

	/**
	 * A field of the schema.
	 *
	 * @param string $type Type.
	 * @param string $text Description.
	 * @return array<string, mixed>
	 */
	public static function field( $type, $text ) {
		return array(
			'type'        => $type,
			'description' => $text,
			'readonly'    => true,
			'context'     => array( 'view' ),
		);
	}

	/**
	 * Answer that no cache keeps.
	 *
	 * @param mixed $data   Data.
	 * @param int   $status Status.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function answer( $data, $status = 200 ) {
		if ( is_wp_error( $data ) ) {
			$about = $data->get_error_data();
			if ( ! is_array( $about ) || ! isset( $about['status'] ) ) {
				$data->add_data( array( 'status' => 500 ) );
			}
			return $data;
		}
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
