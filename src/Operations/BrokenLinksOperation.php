<?php
/**
 * Removal of broken links, with a plan.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Links\Checker;
use FacilitatedRoutines\Modules\Links\ContentEditor;
use FacilitatedRoutines\Modules\Links\ContentReader;
use FacilitatedRoutines\Modules\Links\Index;
use FacilitatedRoutines\Modules\Links\Queue;
use FacilitatedRoutines\Modules\Links\Url;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One item by post. Only what failed on two different days enters; the text of the link stays.
 */
class BrokenLinksOperation extends ContentOperation {

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'broken_links';
	}

	/**
	 * Arguments: url, to look only at one address.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function clean_args( array $args ) {
		if ( ! $args ) {
			return array();
		}
		if ( array( 'url' ) !== array_keys( $args ) || ! is_string( $args['url'] ) || '' === $args['url'] ) {
			return new \WP_Error( 'faciro_invalid_args', __( 'Unknown arguments.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		return $args;
	}

	/**
	 * Posts with confirmed addresses.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param mixed                $cursor Last post.
	 * @param int                  $limit  Posts.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}
	 */
	public function scan( array $args, $cursor, $limit ) {
		global $wpdb;
		$where = $this->confirmed() . ( isset( $args['url'] ) ? $wpdb->prepare( ' AND url = %s', $args['url'] ) : '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Pieces prepared by confirmed().
		$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE post_id > %d AND ', Tables::name( 'links' ), (int) $cursor ) . $where . $wpdb->prepare( ' ORDER BY post_id LIMIT %d', $limit ) ) );
		$items = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			$rows = $this->rows( $id, isset( $args['url'] ) ? $args['url'] : '' );
			if ( ! $post || ! $rows ) {
				continue;
			}
			$sure    = ! array_diff( array_column( $rows, 'state' ), array( Checker::NOT_FOUND, Checker::GONE ) );
			$items[] = array(
				'type'      => 'post',
				'id'        => $id,
				'key'       => '',
				'label'     => $post->post_title,
				'reason'    => implode(
					' ',
					array_map(
						static function ( $row ) {
							return $row['url'] . ' (' . $row['state'] . ')';
						},
						array_slice( $rows, 0, 10 )
					)
				),
				'certainty' => $sure ? self::CERTAIN : self::LIKELY,
				'before'    => (string) count( $rows ),
				'after'     => '0',
				'data'      => array( 'urls' => array_column( $rows, 'url' ) ),
			);
		}
		return array(
			'items'  => $items,
			'cursor' => $ids ? (int) end( $ids ) : (int) $cursor,
			'done'   => count( $ids ) < $limit,
		);
	}

	/**
	 * Removes what is still confirmed.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return true|\WP_Error
	 */
	public function apply( array $item ) {
		clean_post_cache( (int) $item['id'] );
		$post = get_post( (int) $item['id'] );
		$urls = array_intersect( (array) $item['data']['urls'], array_column( $this->rows( (int) $item['id'] ), 'url' ) );
		if ( ! $post || ! $urls ) {
			return new \WP_Error( 'faciro_not_broken', __( 'These addresses are no longer confirmed as broken. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		$content = $this->without( $post, $urls );
		if ( $content === $post->post_content ) {
			return new \WP_Error( 'faciro_nothing_removed', __( 'It is part of a block that needs it, or its HTML is incomplete. Nothing was changed; edit the post by hand.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return ContentEditor::write( $post, $content );
	}

	/**
	 * Kinds of address.
	 *
	 * @return string[]
	 */
	protected function kinds() {
		return array( 'internal', 'external', 'invalid' );
	}

	/**
	 * States that allow the removal.
	 *
	 * @return string[]
	 */
	protected function states() {
		return Queue::BROKEN;
	}

	/**
	 * The content without the addresses.
	 *
	 * @param \WP_Post $post Post.
	 * @param string[] $urls Absolute addresses.
	 * @return string
	 */
	protected function without( $post, array $urls ) {
		$content = $post->post_content;
		$base    = (string) get_permalink( $post );
		$written = array();
		foreach ( ContentReader::links( $content ) as $link ) {
			if ( in_array( Url::absolute( $link['url'], $base ), $urls, true ) ) {
				$written[ $link['url'] ] = true;
			}
		}
		foreach ( array_keys( $written ) as $url ) {
			$content = ContentEditor::unwrap_links( $content, (string) $url )['content'];
		}
		return $content;
	}

	/**
	 * Condition of what is confirmed.
	 *
	 * @return string Prepared.
	 */
	private function confirmed() {
		global $wpdb;
		return 'kind IN ' . Index::in( $this->kinds() ) . ' AND state IN ' . Index::in( $this->states() ) . $wpdb->prepare( ' AND checks >= %d', Queue::CONFIRMED );
	}

	/**
	 * Confirmed addresses of a post.
	 *
	 * @param int    $id  Post.
	 * @param string $url Only this one.
	 * @return array<int, array<string, string>>
	 */
	protected function rows( $id, $url = '' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Pieces prepared by confirmed().
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT url, state FROM %i WHERE post_id = %d AND ', Tables::name( 'links' ), $id ) . $this->confirmed() . ( '' === $url ? '' : $wpdb->prepare( ' AND url = %s', $url ) ) . ' ORDER BY id', ARRAY_A );
	}
}
