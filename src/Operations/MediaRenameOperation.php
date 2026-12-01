<?php
/**
 * Name of the featured images from the title of the posts.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Media\Files;
use FacilitatedRoutines\Modules\Media\Index;
use FacilitatedRoutines\Modules\Media\Renamer;
use FacilitatedRoutines\Modules\Media\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plan shows the old and the new name of each file. The key of an item is the post.
 */
class MediaRenameOperation extends Operation {

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'media_rename';
	}

	/**
	 * Permission to edit the attachment. The one of the post is asked in allows().
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		return array( 'edit_post', (int) $item['id'] );
	}

	/**
	 * Also the permission to edit the post that gives the name.
	 *
	 * @param int                  $user_id User.
	 * @param array<string, mixed> $item    Item.
	 * @return bool
	 */
	public function allows( $user_id, array $item ) {
		$post = (int) $item['key'];
		return parent::allows( $user_id, $item ) && ( ! $post || ! get_post( $post ) || user_can( $user_id, 'edit_post', $post ) );
	}

	/**
	 * Accepts the posts to look at.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function clean_args( array $args ) {
		if ( ! $args ) {
			return array();
		}
		$posts = array( 'posts' ) === array_keys( $args ) && is_array( $args['posts'] ) ? $args['posts'] : array();
		$good  = array_filter(
			$posts,
			static function ( $id ) {
				return is_int( $id ) && $id > 0;
			}
		);
		if ( ! $posts || count( $posts ) > 5000 || count( $good ) !== count( $posts ) ) {
			return new \WP_Error( 'faciro_invalid_args', __( 'Unknown arguments.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		return array( 'posts' => array_values( array_unique( $posts ) ) );
	}

	/**
	 * Updates the index and then proposes a name to each featured image.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param mixed                $cursor Cursor.
	 * @param int                  $limit  Limit.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}|\WP_Error
	 */
	public function scan( array $args, $cursor, $limit ) {
		global $wpdb;
		$out = array(
			'items'  => array(),
			'cursor' => $cursor,
			'done'   => false,
		);
		if ( ! is_array( $cursor ) || ! isset( $cursor['last'] ) ) {
			$next = Index::advance( $cursor, microtime( true ) + 5 );
			if ( is_wp_error( $next ) ) {
				return $next;
			}
			$out['cursor'] = null === $next ? array( 'last' => 0 ) : $next;
			return $out;
		}
		$limit = min( 50, $limit );
		$last  = (int) $cursor['last'];
		$late  = false;
		$types = self::types();
		$only  = isset( $args['posts'] ) ? ' AND p.ID IN (' . implode( ',', array_map( 'intval', $args['posts'] ) ) . ')' : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One placeholder for each type; $only has integers.
		$rows    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, MAX( CAST( m.meta_value AS UNSIGNED ) ) AS image FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_thumbnail_id' WHERE p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND p.ID > %d $only GROUP BY p.ID ORDER BY p.ID LIMIT %d", array_merge( $types, array( (int) $cursor['last'], $limit ) ) ), ARRAY_A );
		$reasons = array_merge( Support::reasons(), Index::problems() );
		_prime_post_caches( array_filter( array_merge( array_map( 'intval', wp_list_pluck( $rows, 'image' ) ), array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) ) ), false, true );
		$end = microtime( true ) + 4; // Counted after the queries above: at least one image is always done.
		foreach ( $rows as $row ) {
			// The search of the mentions grows with the site: what does not fit waits for the next step.
			if ( microtime( true ) >= $end ) {
				$late = true;
				break;
			}
			$last = (int) $row['id'];
			$plan = Renamer::propose( (int) $row['image'], (int) $row['id'] );
			if ( is_wp_error( $plan ) ) {
				continue;
			}
			$posts = Renamer::mentions( (int) $row['image'], (int) $row['id'], array_map( 'strval', array_keys( $plan['pairs'] ) ) );
			$stop  = $reasons ? $reasons[0] : ( is_wp_error( $posts ) ? $posts->get_error_message() : '' );
			/* translators: 1: number of files, 2: number of posts. */
			$text           = __( '%1$d files change; the content of %2$d posts follows; the old addresses answer with a redirect.', 'facilitated-routines' );
			$out['items'][] = array(
				'type'      => 'attachment',
				'id'        => (int) $row['image'],
				'key'       => (string) (int) $row['id'],
				'label'     => wp_basename( $plan['from'] ) . ' > ' . wp_basename( $plan['to'] ),
				'reason'    => '' !== $stop ? __( 'Only listed.', 'facilitated-routines' ) . ' ' . $stop : sprintf( $text, count( $plan['pairs'] ), is_array( $posts ) ? count( $posts ) : 0 ),
				'certainty' => '' !== $stop ? self::UNCERTAIN : self::CERTAIN,
				'before'    => $plan['from'],
				'after'     => $plan['to'],
			);
		}
		$out['cursor'] = array( 'last' => $last );
		$out['done']   = ! $late && count( $rows ) < $limit;
		return $out;
	}

	/**
	 * Metadata and files.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		$state = Renamer::meta( (int) $item['id'] );
		if ( '' === $state['file'] ) {
			return new \WP_Error( 'faciro_gone', __( 'The attachment no longer exists.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		clean_post_cache( (int) $item['id'] );
		clearstatcache();
		$state['files'] = Files::prints( Files::of( (int) $item['id'] ) );
		$text           = wp_json_encode( $state );
		return is_string( $text ) ? $text : new \WP_Error( 'faciro_meta', __( 'The metadata of the image cannot be stored in the history.', 'facilitated-routines' ), array( 'status' => 409 ) );
	}

	/**
	 * Renames, when the name is still the one that was shown.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return true|\WP_Error
	 */
	public function apply( array $item ) {
		$plan = Renamer::propose( (int) $item['id'], (int) $item['key'] );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( $plan['to'] !== $item['after'] || $plan['from'] !== $item['before'] || (int) get_post_thumbnail_id( (int) $item['key'] ) !== (int) $item['id'] ) {
			return new \WP_Error( 'faciro_not_renamed', __( 'The name would not be the one that was shown. Make the list again.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return Renamer::apply( (int) $item['id'], (int) $item['key'], $plan['pairs'], get_current_user_id() );
	}

	/**
	 * Puts the previous names back.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before State before.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		$state = json_decode( $before, true );
		if ( ! is_array( $state ) || ! isset( $state['file'], $state['files'] ) ) {
			return new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		$done = Renamer::restore( (int) $item['id'], $state, get_current_user_id() );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return $this->snapshot( $item ) === $before ? true : new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 500 ) );
	}

	/**
	 * The metadata follows the files that were already moved.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return void
	 */
	public function mend( array $item ) {
		Renamer::mend( (int) $item['id'] );
	}

	/**
	 * Types of post with a public page.
	 *
	 * @return string[]
	 */
	public static function types() {
		$types  = post_type_exists( 'product' ) ? array( 'post', 'page', 'product' ) : array( 'post', 'page' );
		$custom = get_post_types(
			array(
				'public'   => true,
				'_builtin' => false,
			),
			'names'
		);
		return array_values( array_unique( array_merge( $types, array_values( $custom ) ) ) );
	}
}
