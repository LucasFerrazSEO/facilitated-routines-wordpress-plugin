<?php
/**
 * Routes of the files and of the daily totals.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Modules\Files\FilesScreen;
use FacilitatedRoutines\Modules\Files\RootFile;
use FacilitatedRoutines\Modules\Traffic\Hits;
use FacilitatedRoutines\Modules\Traffic\NotFoundScreen;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Totals, addresses and deletion of the 404 log; reading of the files and their versions. Files are changed
 * by plans of the operation "root_file".
 */
class TrafficRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		$file = array( 'file' => Api::text( '^(robots|ads|llms)$' ) );
		Api::route(
			'/traffic',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'totals' ),
				),
			),
			array( 'items' => Api::field( 'array', __( 'Totals by kind and name.', 'facilitated-routines' ) ) )
		);
		Api::route(
			'/traffic/paths',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'paths' ),
					'args'       => Api::paging() + array(
						'kind' => array(
							'type'              => 'string',
							'enum'              => Hits::KINDS,
							'default'           => Hits::NOT_FOUND,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'rest_sanitize_request_arg',
						),
						'name' => Api::text( '^.{0,60}$', false ),
						'days' => Api::integer( 1, 3650, 30 ),
					),
				),
			),
			array(
				'total' => Api::field( 'integer', __( 'Total.', 'facilitated-routines' ) ),
				'items' => Api::field( 'array', __( 'Addresses of the page asked for. An empty path is the sum of the others.', 'facilitated-routines' ) ),
			)
		);
		Api::route(
			'/traffic/404',
			array(
				array(
					'method'     => 'DELETE',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'clear' ),
					'args'       => array( 'id' => Api::text( '^[a-f0-9]{40}$', false ) ),
				),
			),
			array( 'deleted' => Api::field( 'integer', __( 'Rows deleted.', 'facilitated-routines' ) ) )
		);
		Api::route(
			'/files',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'files' ),
				),
			),
			array( 'items' => Api::field( 'array', __( 'Files.', 'facilitated-routines' ) ) )
		);
		Api::route(
			'/files/(?P<file>robots|ads|llms)',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'file' ),
					'args'       => $file,
				),
			),
			array(
				'name'     => Api::field( 'string', __( 'File.', 'facilitated-routines' ) ),
				'text'     => Api::field( 'string', __( 'Content.', 'facilitated-routines' ) ),
				'versions' => Api::field( 'array', __( 'Versions, newest first.', 'facilitated-routines' ) ),
			)
		);
		Api::route(
			'/files/(?P<file>robots|ads|llms)/versions/(?P<version>[A-Za-z0-9]{12})',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'version' ),
					'args'       => $file + array( 'version' => Api::text( '^[A-Za-z0-9]{12}$' ) ),
				),
			),
			array(
				'text'   => Api::field( 'string', __( 'Content.', 'facilitated-routines' ) ),
				'binary' => Api::field( 'boolean', __( 'Whether it has bytes that are not text, left out of the content shown.', 'facilitated-routines' ) ),
				'same'   => Api::field( 'boolean', __( 'Whether it is the content on the server.', 'facilitated-routines' ) ),
			)
		);
	}

	/**
	 * Totals.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function totals() {
		$rows = Hits::totals();
		return Api::answer( null === $rows ? new \WP_Error( 'faciro_hits', __( 'The table of this log could not be read.', 'facilitated-routines' ), array( 'status' => 500 ) ) : array( 'items' => $rows ) );
	}

	/**
	 * Addresses.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function paths( $request ) {
		return Api::answer( Hits::paths( (string) $request['kind'], (string) $request['name'], (int) $request['days'], (int) $request['page'], (int) $request['per_page'] ) );
	}

	/**
	 * Deletes 404 records.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function clear( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Api::answer( self::forbidden() );
		}
		$gone = NotFoundScreen::delete( null === $request['id'] ? null : (string) $request['id'] );
		return Api::answer( false === $gone ? new \WP_Error( 'faciro_hits', __( 'The records could not be deleted.', 'facilitated-routines' ), array( 'status' => 500 ) ) : array( 'deleted' => $gone ) );
	}

	/**
	 * Files.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function files() {
		if ( ! FilesScreen::allowed() ) {
			return Api::answer( self::forbidden() );
		}
		return Api::answer( array( 'items' => array_map( array( __CLASS__, 'about' ), RootFile::NAMES ) ) );
	}

	/**
	 * One file.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function file( $request ) {
		if ( ! FilesScreen::allowed() ) {
			return Api::answer( self::forbidden() );
		}
		$file     = new RootFile( (string) $request['file'] );
		$versions = array();
		foreach ( $file->versions() as $version ) {
			$user       = get_userdata( (int) $version['user'] );
			$versions[] = array(
				'id'      => (string) $version['id'],
				'created' => gmdate( 'c', (int) $version['time'] ),
				'user'    => $user ? $user->display_name : '',
				'size'    => (int) $version['size'],
			);
		}
		return Api::answer(
			self::about( (string) $request['file'] ) + array(
				'text'     => '' === $file->blocked() ? $file->text() : '',
				'versions' => $versions,
			)
		);
	}

	/**
	 * One version.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function version( $request ) {
		if ( ! FilesScreen::allowed() ) {
			return Api::answer( self::forbidden() );
		}
		$file  = new RootFile( (string) $request['file'] );
		$bytes = $file->version( (string) $request['version'] );
		if ( is_wp_error( $bytes ) ) {
			$bytes->add_data( array( 'status' => 404 ) );
			return Api::answer( $bytes );
		}
		return Api::answer(
			array(
				'text'   => wp_check_invalid_utf8( $bytes, true ),
				'binary' => 1 !== preg_match( '//u', $bytes ),
				'same'   => $file->bytes() === $bytes,
			)
		);
	}

	/**
	 * State of a file.
	 *
	 * @param string $name File.
	 * @return array<string, mixed>
	 */
	public static function about( $name ) {
		$file    = new RootFile( $name );
		$blocked = $file->blocked();
		return array(
			'name'        => $name,
			'exists'      => $file->exists(),
			'saved_here'  => $file->is_ours(),
			'hash'        => $file->hash(),
			'blocked'     => $blocked,
			'checks'      => $file->exists() && '' === $blocked ? FilesScreen::warnings( $name, $file->text() ) : array(),
			'controllers' => FilesScreen::controllers( $name ),
		);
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
