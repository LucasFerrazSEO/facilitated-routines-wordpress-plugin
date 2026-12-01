<?php
/**
 * Routes of the content audit and of the index of links.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Modules\Content\Audit;
use FacilitatedRoutines\Modules\Links\Report;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only reading. What changes goes by plans (alt, broken_links, broken_images) and by the queue.
 */
class ContentRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		$list = array(
			'total' => Api::field( 'integer', __( 'Total.', 'facilitated-routines' ) ),
			'items' => Api::field( 'array', __( 'Items.', 'facilitated-routines' ) ),
		);
		self::read( '/content', 'audit', self::filters() + Api::paging(), $list );
		self::read( '/content/counts', 'counts', array(), array( 'orphan' => Api::field( 'integer', __( 'Posts no other links to.', 'facilitated-routines' ) ) ) );
		self::read( '/content/images', 'images', Api::paging(), $list );
		self::read( '/content/(?P<id>\d+)', 'post', array( 'id' => Api::integer( 1, PHP_INT_MAX ) ), array( 'links' => Api::field( 'array', __( 'Links of the post.', 'facilitated-routines' ) ) ) );
		self::read(
			'/links',
			'links',
			array(
				'status' => Api::text( '^(' . implode( '|', Report::STATUSES ) . ')$', false ),
				'kind'   => Api::text( '^(' . implode( '|', Report::KINDS ) . ')$', false ),
				'post'   => Api::integer( 0, PHP_INT_MAX, 0 ),
				'target' => Api::integer( 0, PHP_INT_MAX, 0 ),
			) + Api::paging(),
			$list
		);
		self::read( '/links/summary', 'summary', array(), array( 'built' => Api::field( 'boolean', __( 'Whether the index was built.', 'facilitated-routines' ) ) ) );
	}

	/**
	 * Posts with an issue.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function audit( $request ) {
		return Api::answer(
			Audit::search(
				array(
					'issue'    => (string) $request['issue'],
					'status'   => (string) $request['status'],
					'type'     => (string) $request['type'],
					'page'     => (int) $request['page'],
					'per_page' => (int) $request['per_page'],
				)
			)
		);
	}

	/**
	 * Number of posts with each issue.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function counts() {
		return Api::answer( Audit::counts() );
	}

	/**
	 * Images of the library without alternative text.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function images( $request ) {
		return Api::answer( Audit::attachments_without_alt( (int) $request['page'], (int) $request['per_page'] ) );
	}

	/**
	 * Links of a post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function post( $request ) {
		$id   = (int) $request['id'];
		$post = get_post( $id );
		if ( ! $post || ! Report::may_see( $post ) ) {
			return Api::answer( new \WP_Error( 'faciro_not_found', __( 'The post no longer exists.', 'facilitated-routines' ), array( 'status' => 404 ) ) );
		}
		return Api::answer(
			array(
				'id'      => $id,
				'inbound' => Report::inbound( $id ),
				'links'   => Audit::links( $id ),
			)
		);
	}

	/**
	 * Addresses.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function links( $request ) {
		return Api::answer(
			Report::search(
				array(
					'status'   => (string) $request['status'],
					'kind'     => (string) $request['kind'],
					'post'     => (int) $request['post'],
					'target'   => (int) $request['target'],
					'page'     => (int) $request['page'],
					'per_page' => (int) $request['per_page'],
				)
			)
		);
	}

	/**
	 * State of the index.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function summary() {
		return Api::answer( Report::summary() );
	}

	/**
	 * Filters of the audit.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function filters() {
		return array(
			'issue'  => Api::text( '^(' . implode( '|', Audit::ISSUES ) . ')$', false ) + array( 'default' => 'no_featured' ),
			'status' => Api::text( '^(publish|any)$', false ),
			'type'   => Api::text( '^[a-z0-9_-]{1,20}$', false ),
		);
	}

	/**
	 * Registers a route that only reads.
	 *
	 * @param string                              $path   Path.
	 * @param string                              $method Method of this class.
	 * @param array<string, array<string, mixed>> $args   Arguments.
	 * @param array<string, array<string, mixed>> $fields Properties of the answer.
	 * @return void
	 */
	private static function read( $path, $method, array $args, array $fields ) {
		Api::route(
			$path,
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, $method ),
					'args'       => $args,
				),
			),
			$fields
		);
	}
}
