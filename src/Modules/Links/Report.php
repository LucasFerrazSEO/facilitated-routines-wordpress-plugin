<?php
/**
 * What the index of links knows.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists and counts. Only reads.
 */
class Report {

	const STATUSES = array( 'all', 'broken', 'waiting', 'doubt', 'ok', 'unchecked' );
	const KINDS    = array( 'internal', 'external', 'image', 'featured', 'invalid' );

	/**
	 * State of the index and number of addresses in each situation.
	 *
	 * @return array{built: bool, built_at: int, pending: int, counts: array<string, int>}
	 */
	public static function summary() {
		global $wpdb;
		$counts = array_fill_keys( self::STATUSES, 0 );
		if ( ! Tables::is_ready() ) {
			return array(
				'built'    => false,
				'built_at' => 0,
				'pending'  => 0,
				'counts'   => $counts,
			);
		}
		$table = Tables::name( 'links' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Conditions prepared by condition().
		$columns = array();
		foreach ( self::STATUSES as $status ) {
			$columns[] = 'COUNT(DISTINCT CASE WHEN ' . self::condition( $status ) . ' THEN l.url_hash END) AS `' . $status . '`';
		}
		$counts   = array_map( 'intval', (array) $wpdb->get_row( 'SELECT ' . implode( ', ', $columns ) . $wpdb->prepare( ' FROM %i l', $table ), ARRAY_A ) ) + $counts;
		$pending  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE dirty > 0', Tables::name( 'content' ) ) );
		$pending += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT page_hash) FROM %i WHERE resolved <> 1', $table ) );
		// phpcs:enable
		return array(
			'built'    => Index::is_built(),
			'built_at' => (int) get_option( Index::OPTION, 0 ),
			'pending'  => $pending,
			'counts'   => $counts,
		);
	}

	/**
	 * Addresses and the posts that have them.
	 *
	 * @param array{status?: string, kind?: string, post?: int, target?: int, host?: string, url?: string, page?: int, per_page?: int} $args Filters.
	 * @return array{total: int, items: array<int, array<string, mixed>>}
	 */
	public static function search( array $args = array() ) {
		global $wpdb;
		$per_page = max( 1, min( 100, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
		$offset   = ( max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * $per_page;
		$where    = $wpdb->prepare( 'FROM %i l WHERE ', Tables::name( 'links' ) ) . self::condition( isset( $args['status'] ) ? $args['status'] : 'all' );
		foreach ( array(
			'kind'   => 'kind',
			'host'   => 'host',
			'url'    => 'url',
			'post'   => 'post_id',
			'target' => 'target_id',
		) as $name => $column ) {
			if ( ! empty( $args[ $name ] ) ) {
				$where .= $wpdb->prepare( ' AND l.%i = %s', $column, $args[ $name ] );
			}
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is prepared above.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) $where" );
		$rows  = (array) $wpdb->get_results( "SELECT l.* $where ORDER BY l.id " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, $offset ), ARRAY_A );
		// phpcs:enable
		_prime_post_caches( array_map( 'intval', array_column( $rows, 'post_id' ) ), false, false );
		return array(
			'total' => $total,
			'items' => array_map( array( __CLASS__, 'shape' ), $rows ),
		);
	}

	/**
	 * Published posts with a link to this one.
	 *
	 * @param int $id Post.
	 * @return int
	 */
	public static function inbound( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT l.post_id) FROM %i l INNER JOIN {$wpdb->posts} s ON s.ID = l.post_id AND s.post_status = 'publish' AND s.post_password = '' WHERE l.target_id = %d AND l.post_id <> %d AND l.kind = 'internal'", Tables::name( 'links' ), $id, $id ) );
	}

	/**
	 * Condition of a situation.
	 *
	 * @param string $status Situation.
	 * @return string Prepared.
	 */
	public static function condition( $status ) {
		global $wpdb;
		$broken = Index::in( Queue::BROKEN );
		switch ( $status ) {
			case 'broken':
				return "l.state IN $broken" . $wpdb->prepare( ' AND l.checks >= %d', Queue::CONFIRMED );
			case 'waiting':
				return "l.state IN $broken" . $wpdb->prepare( ' AND l.checks < %d', Queue::CONFIRMED );
			case 'doubt':
				return "l.state NOT IN $broken AND l.state NOT IN ( '', 'ok' )";
			case 'ok':
				return "l.state = 'ok'";
			case 'unchecked':
				return 'l.checked_at IS NULL';
		}
		return '1 = 1';
	}

	/**
	 * A row as it is shown. The address is of a draft or of a private post: only for who may open it.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function shape( array $row ) {
		$post = get_post( (int) $row['post_id'] );
		$seen = $post && self::may_see( $post );
		return array(
			'id'           => (int) $row['id'],
			'post'         => (int) $row['post_id'],
			'title'        => $seen ? $post->post_title : '',
			'url'          => $seen ? $row['url'] : '',
			'kind'         => $seen ? $row['kind'] : '',
			'target'       => $seen ? (int) $row['target_id'] : 0,
			'state'        => $seen ? $row['state'] : '',
			'failed_days'  => $seen ? (int) $row['checks'] : null,
			'first_failed' => ! $seen || null === $row['first_failed_at'] ? '' : mysql_to_rfc3339( $row['first_failed_at'] ) . 'Z',
			'checked'      => ! $seen || null === $row['checked_at'] ? '' : mysql_to_rfc3339( $row['checked_at'] ) . 'Z',
		);
	}

	/**
	 * Whether the current user may know what a post has.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function may_see( $post ) {
		return ( 'publish' === $post->post_status && '' === $post->post_password ) || current_user_can( 'edit_post', $post->ID );
	}
}
