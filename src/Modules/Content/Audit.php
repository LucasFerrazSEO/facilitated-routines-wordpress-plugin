<?php
/**
 * Content audit.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Content;

use FacilitatedRoutines\Modules\Links\ContentReader;
use FacilitatedRoutines\Modules\Links\Index;
use FacilitatedRoutines\Modules\Links\Report;
use FacilitatedRoutines\Modules\Links\Url;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Posts that miss something. Only reads. The featured image is asked now; the rest comes from the index,
 * and a post that is not in it yet does not enter a list.
 */
class Audit {

	const ISSUES = array( 'no_featured', 'no_internal', 'no_external', 'orphan', 'no_alt', 'no_title', 'same_title' );
	const CHUNK  = 500;

	/**
	 * Posts with an issue.
	 *
	 * @param array{issue?: string, status?: string, type?: string, page?: int, per_page?: int} $args Filters.
	 * @return array{total: int, items: array<int, array<string, mixed>>}|\WP_Error
	 */
	public static function search( array $args ) {
		global $wpdb;
		$from = self::from( $args );
		if ( is_wp_error( $from ) ) {
			return $from;
		}
		$per_page = max( 1, min( 100, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
		$offset   = ( max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * $per_page;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared by from().
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) $from" );
		$ids   = (array) $wpdb->get_col( "SELECT p.ID $from ORDER BY p.ID " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, $offset ) );
		// phpcs:enable
		return array(
			'total' => $total,
			'items' => self::items( array_map( 'intval', $ids ) ),
		);
	}

	/**
	 * Number of published posts with each issue, and of images of the library without alternative text.
	 *
	 * @return array<string, int>
	 */
	public static function counts() {
		global $wpdb;
		$counts = array();
		foreach ( self::ISSUES as $issue ) {
			$from = self::from( array( 'issue' => $issue ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared by from().
			$counts[ $issue ] = is_wp_error( $from ) ? 0 : (int) $wpdb->get_var( "SELECT COUNT(*) $from" );
		}
		$counts['attachment_alt'] = self::attachments_without_alt( 1, 1 )['total'];
		return $counts;
	}

	/**
	 * Writes the CSV of a list, whole.
	 *
	 * @param array{issue?: string, status?: string, type?: string} $args Filters.
	 * @return true|\WP_Error
	 */
	public static function csv( array $args ) {
		global $wpdb;
		$from = self::from( $args );
		if ( is_wp_error( $from ) ) {
			return $from;
		}
		echo Csv::BOM; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed bytes of a text file.
		echo Csv::line( array( 'ID', __( 'Title', 'facilitated-routines' ), __( 'Type', 'facilitated-routines' ), __( 'Status', 'facilitated-routines' ), __( 'Address', 'facilitated-routines' ), __( 'Internal links', 'facilitated-routines' ), __( 'External links', 'facilitated-routines' ), __( 'Posts that link to it', 'facilitated-routines' ), __( 'In a menu', 'facilitated-routines' ), __( 'Images without alt', 'facilitated-routines' ), __( 'Links without title', 'facilitated-routines' ), __( 'Titles equal to the text', 'facilitated-routines' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Text file; Csv takes out formulas.
		$last = 0;
		do {
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A file cut in the middle would look whole.
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared by from().
			$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT p.ID $from " . $wpdb->prepare( 'AND p.ID > %d ORDER BY p.ID LIMIT %d', $last, self::CHUNK ) ) );
			foreach ( self::items( $ids ) as $item ) {
				echo Csv::line( array( $item['id'], $item['title'], $item['type'], $item['status'], $item['url'], $item['internal'], $item['external'], $item['inbound'], $item['in_menu'] ? 1 : 0, $item['no_alt'], $item['no_title'], $item['same_title'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Text file; Csv takes out formulas.
			}
			foreach ( $ids as $id ) {
				clean_post_cache( $id ); // A large site does not fit in memory.
				$last = $id;
			}
			$more = count( $ids ) === self::CHUNK;
		} while ( $more );
		return true;
	}

	/**
	 * Images of the library without alternative text.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Items.
	 * @return array{total: int, items: array<int, array<string, mixed>>}
	 */
	public static function attachments_without_alt( $page, $per_page ) {
		global $wpdb;
		$per_page = max( 1, min( 100, $per_page ) );
		$from     = "FROM {$wpdb->posts} p WHERE p.post_type = 'attachment' AND p.post_status NOT IN ( 'trash', 'faciro_held' ) AND p.post_mime_type LIKE 'image/%' AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' AND TRIM( m.meta_value ) <> '' )";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed text.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) $from" );
		$ids   = array_map( 'intval', (array) $wpdb->get_col( "SELECT p.ID $from ORDER BY p.ID DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, ( max( 1, $page ) - 1 ) * $per_page ) ) );
		// phpcs:enable
		_prime_post_caches( $ids, false, true );
		$items = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post ) {
				$seen    = current_user_can( 'read_post', $id );
				$items[] = array(
					'id'       => $id,
					'title'    => $seen ? $post->post_title : '',
					'url'      => $seen ? (string) wp_get_attachment_url( $id ) : '',
					'editable' => current_user_can( 'edit_post', $id ),
				);
			}
		}
		return array(
			'total' => $total,
			'items' => $items,
		);
	}

	/**
	 * Links of a post, in order.
	 *
	 * @param int $id Post.
	 * @return array<int, array{url: string, text: string, title: string|null, internal: bool}>
	 */
	public static function links( $id ) {
		$post = get_post( $id );
		return $post ? ContentReader::links( $post->post_content ) : array();
	}

	/**
	 * FROM and WHERE of a list.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return string|\WP_Error Prepared.
	 */
	private static function from( array $args ) {
		global $wpdb;
		$issue = isset( $args['issue'] ) ? $args['issue'] : '';
		if ( ! in_array( $issue, self::ISSUES, true ) ) {
			return new \WP_Error( 'faciro_unknown_issue', __( 'Unknown filter.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		$types = Index::types();
		if ( ! empty( $args['type'] ) ) {
			$types = array_intersect( $types, array( $args['type'] ) );
		}
		if ( 'no_featured' === $issue ) {
			$types = array_filter(
				$types,
				static function ( $type ) {
					return post_type_supports( $type, 'thumbnail' );
				}
			);
		}
		$any    = isset( $args['status'] ) && 'any' === $args['status'] && 'orphan' !== $issue;
		$in     = Index::in( array_values( $types ) );
		$status = Index::in( $any ? Index::STATUSES : array( 'publish' ) );
		if ( 'no_featured' === $issue ) {
			return "FROM {$wpdb->posts} p WHERE p.post_type IN $in AND p.post_status IN $status AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} a ON a.ID = CAST( m.meta_value AS UNSIGNED ) AND a.post_type = 'attachment' WHERE m.post_id = p.ID AND m.meta_key = '_thumbnail_id' )";
		}
		$from = "FROM {$wpdb->posts} p " . $wpdb->prepare( "INNER JOIN %i c ON c.post_id = p.ID AND c.print <> '' ", Tables::name( 'content' ) ) . "WHERE p.post_type IN $in AND p.post_status IN $status ";
		if ( 'orphan' === $issue ) {
			$from .= $wpdb->prepare( "AND NOT EXISTS ( SELECT 1 FROM %i l INNER JOIN {$wpdb->posts} s ON s.ID = l.post_id AND s.post_status = 'publish' AND s.post_password = '' WHERE l.target_id = p.ID AND l.post_id <> p.ID AND l.kind = 'internal' )", Tables::name( 'links' ) );
			if ( 'page' === get_option( 'show_on_front' ) ) {
				$from .= $wpdb->prepare( ' AND p.ID NOT IN ( %d, %d )', get_option( 'page_on_front' ), get_option( 'page_for_posts' ) );
			}
			return $from;
		}
		if ( 'no_internal' === $issue ) {
			return $from . 'AND c.internal = 0';
		}
		if ( 'no_external' === $issue ) {
			return $from . 'AND c.external = 0';
		}
		return $from . $wpdb->prepare( 'AND c.%i > 0', $issue );
	}

	/**
	 * Posts as they are shown. What a post has is only for who may open it.
	 *
	 * @param int[] $ids Posts.
	 * @return array<int, array<string, mixed>>
	 */
	private static function items( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, true, false );
		$list = Index::in( array_map( 'strval', $ids ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared by in().
		$counts  = array_column( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id IN ', Tables::name( 'content' ) ) . $list, ARRAY_A ), null, 'post_id' );
		$inbound = array_column( (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.target_id, COUNT(DISTINCT l.post_id) AS n FROM %i l INNER JOIN {$wpdb->posts} s ON s.ID = l.post_id AND s.post_status = 'publish' AND s.post_password = '' WHERE l.post_id <> l.target_id AND l.kind = 'internal' AND l.target_id IN ", Tables::name( 'links' ) ) . $list . ' GROUP BY l.target_id', ARRAY_A ), 'n', 'target_id' );
		$menus   = array_flip( (array) $wpdb->get_col( "SELECT DISTINCT o.meta_value FROM {$wpdb->postmeta} o INNER JOIN {$wpdb->posts} i ON i.ID = o.post_id AND i.post_type = 'nav_menu_item' AND i.post_status = 'publish' INNER JOIN {$wpdb->postmeta} t ON t.post_id = i.ID AND t.meta_key = '_menu_item_type' AND t.meta_value = 'post_type' WHERE o.meta_key = '_menu_item_object_id' AND o.meta_value IN " . $list ) );
		// phpcs:enable
		$items = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$seen = Report::may_see( $post );
			$item = array(
				'id'      => $id,
				'title'   => $seen ? $post->post_title : '',
				'type'    => $post->post_type,
				'status'  => $seen ? $post->post_status : '',
				'url'     => $seen ? Url::absolute( (string) get_permalink( $post ) ) : '',
				'inbound' => isset( $inbound[ $id ] ) ? (int) $inbound[ $id ] : 0,
				'in_menu' => $seen && isset( $menus[ $id ] ),
			);
			foreach ( array( 'internal', 'external', 'no_alt', 'no_title', 'same_title' ) as $column ) {
				$item[ $column ] = isset( $counts[ $id ] ) ? (int) $counts[ $id ][ $column ] : 0;
			}
			if ( ! $seen ) {
				$item = array_merge( $item, array_fill_keys( array( 'inbound', 'internal', 'external', 'no_alt', 'no_title', 'same_title' ), null ) );
			}
			$items[] = $item;
		}
		return $items;
	}
}
