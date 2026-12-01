<?php
/**
 * Cleanup of the database.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Security\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Old revisions, what is in the trash and expired transients. Nothing else. Autosaves, media and
 * content of types that no active plugin registers stay.
 *
 * Revisions and posts can be undone. Comments have personal data and are not copied to the history;
 * an expired transient has no use. Both are only noted.
 */
class DatabaseOperation extends Operation {

	const PARTS    = array( 'revision', 'trash', 'comment', 'transient' );
	const COMMENTS = array( '', 'comment', 'pingback', 'trackback' );
	const MAX_SIZE = 4194304;
	const SHARE    = 0.5;

	/**
	 * Bytes of the history this plan may still use: the other changes of the plugin need the rest.
	 *
	 * @var float
	 */
	private $room = 0;

	/**
	 * Items left out for lack of room.
	 *
	 * @var int
	 */
	private $left_out = 0;

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'database';
	}

	/**
	 * Only who manages the site.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		unset( $item );
		return array( 'manage_options' );
	}

	/**
	 * Besides managing the site, the permission on the object while it exists.
	 *
	 * @param int                  $user_id User.
	 * @param array<string, mixed> $item    Item.
	 * @return bool
	 */
	public function allows( $user_id, array $item ) {
		if ( ! parent::allows( $user_id, $item ) ) {
			return false;
		}
		if ( 'trash' === $item['type'] && get_post( (int) $item['id'] ) ) {
			return user_can( $user_id, 'delete_post', (int) $item['id'] );
		}
		if ( 'revision' === $item['type'] && get_post( (int) $item['key'] ) ) {
			return user_can( $user_id, 'delete_post', (int) $item['key'] );
		}
		if ( 'comment' === $item['type'] && get_comment( (int) $item['id'] ) ) {
			return user_can( $user_id, 'edit_comment', (int) $item['id'] );
		}
		return true;
	}

	/**
	 * Arguments: parts, revisions kept by post, and minimum age in days.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function clean_args( array $args ) {
		$clean = array(
			'parts'         => self::PARTS,
			'keep'          => 5,
			'revision_days' => 30,
			'trash_days'    => 7,
		);
		$wrong = new \WP_Error( 'faciro_invalid_args', __( 'The arguments of the cleanup are not valid.', 'facilitated-routines' ), array( 'status' => 400 ) );
		foreach ( $args as $name => $value ) {
			if ( ! isset( $clean[ $name ] ) ) {
				return $wrong;
			}
			if ( 'parts' === $name ) {
				if ( ! is_array( $value ) || ! $value || array_filter( $value, 'is_string' ) !== $value || array_diff( $value, self::PARTS ) ) {
					return $wrong;
				}
				$value = array_values( array_intersect( self::PARTS, $value ) );
			} elseif ( ! is_int( $value ) || $value < ( 'keep' === $name ? 1 : 0 ) || $value > ( 'keep' === $name ? 100 : 3650 ) ) {
				return $wrong;
			}
			$clean[ $name ] = $value;
		}
		return $clean;
	}

	/**
	 * Looks for items, one part after the other.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param mixed                $cursor Part and last object.
	 * @param int                  $limit  Objects.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool, left_out?: int}
	 */
	public function scan( array $args, $cursor, $limit ) {
		$part  = is_array( $cursor ) ? (int) $cursor['part'] : 0;
		$after = is_array( $cursor ) ? (int) $cursor['after'] : 0;
		$parts = $args['parts'];
		if ( ! isset( $parts[ $part ] ) ) {
			return array(
				'items'  => array(),
				'cursor' => $cursor,
				'done'   => true,
			);
		}
		$this->room     = is_array( $cursor ) ? (float) $cursor['room'] : self::SHARE * Journal::left();
		$this->left_out = is_array( $cursor ) && isset( $cursor['left_out'] ) ? (int) $cursor['left_out'] : 0;

		$method = 'find_' . $parts[ $part ];
		$found  = $this->$method( $args, $after, $limit );
		$last   = $found[1];
		if ( null === $last ) {
			++$part;
			$last = 0;
		}
		return array(
			'items'    => $found[0],
			'cursor'   => array(
				'part'     => $part,
				'after'    => $last,
				'room'     => $this->room,
				'left_out' => $this->left_out,
			),
			'left_out' => $this->left_out,
			'done'     => ! isset( $parts[ $part ] ),
		);
	}

	/**
	 * The stored value, or an empty string when it is gone.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		if ( 'comment' === $item['type'] ) {
			return $this->comment( (int) $item['id'] );
		}
		if ( 'transient' === $item['type'] ) {
			return $this->transient( (string) $item['key'] );
		}
		$data = $this->post( (int) $item['id'] );
		if ( ! $data ) {
			return '';
		}
		if ( 'revision' === $item['type'] ? 'revision' !== $data['post']['post_type'] : 'trash' !== $data['post']['post_status'] ) {
			return $this->changed();
		}
		$text = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		// What JSON cannot keep byte by byte could not be put back.
		if ( ! is_string( $text ) || json_decode( $text, true ) !== $data ) {
			return new \WP_Error( 'faciro_not_storable', __( 'It has text that the history cannot keep.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return $text;
	}

	/**
	 * Nothing is left of it.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string
	 */
	public function expected( array $item ) {
		unset( $item );
		return '';
	}

	/**
	 * Whether the history keeps what is needed to undo.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return bool
	 */
	public function undoable( array $item ) {
		return 'revision' === $item['type'] || 'trash' === $item['type'];
	}

	/**
	 * Deletes.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return true|\WP_Error
	 */
	public function apply( array $item ) {
		$id   = (int) $item['id'];
		$done = false;
		if ( 'comment' === $item['type'] ) {
			clean_comment_cache( $id );
			$comment = get_comment( $id );
			$done    = $comment && 'trash' === $comment->comment_approved && wp_delete_comment( $id, true );
		} elseif ( 'transient' === $item['type'] ) {
			$done = $this->delete_transient( (string) $item['key'] );
		} else {
			clean_post_cache( $id );
			$post = get_post( $id );
			if ( $post && 'revision' === $item['type'] ) {
				$done = 'revision' === $post->post_type && ! wp_is_post_autosave( $id ) && wp_delete_post_revision( $id ) instanceof \WP_Post;
			} elseif ( $post ) {
				$done = 'trash' === $post->post_status && in_array( $post->post_type, self::types(), true ) && wp_delete_post( $id, true );
			}
		}
		return $done ? true : new \WP_Error( 'faciro_not_deleted', __( 'It was not deleted: it changed, or another plugin refused.', 'facilitated-routines' ), array( 'status' => 409 ) );
	}

	/**
	 * Puts a revision or a post back, with its id, custom fields and terms.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Value of snapshot().
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		$data = json_decode( $before, true );
		$id   = (int) $item['id'];
		if ( ! $this->undoable( $item ) || ! is_array( $data ) || ! isset( $data['post']['ID'], $data['meta'], $data['terms'], $data['children'] ) || (int) $data['post']['ID'] !== $id ) {
			return new \WP_Error( 'faciro_not_undoable', __( 'This entry cannot be undone.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		$fine = $this->insert( $id, $data );
		clean_post_cache( $id );
		$post = $fine ? get_post( $id ) : null;
		$now  = $post ? $this->post( $id ) : null;
		if ( ! $post || ! $now || $now['meta'] !== $data['meta'] || $now['post']['post_content'] !== $data['post']['post_content'] ) {
			return new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		clean_object_term_cache( $id, $post->post_type );
		foreach ( get_object_taxonomies( $post ) as $taxonomy ) {
			$terms = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'tt_ids' ) );
			if ( is_array( $terms ) && $terms ) {
				wp_update_term_count( $terms, $taxonomy );
			}
		}
		return true;
	}

	/**
	 * How many there are, of any age. For reports.
	 *
	 * @return array{revisions: int, trash: int, comments: int, transients: int}
	 */
	public static function totals() {
		global $wpdb;
		$types = array();
		foreach ( self::types() as $type ) {
			$types[] = $wpdb->prepare( '%s', $type );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Report, by index; types prepared above.
		$out = array(
			'revisions'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ),
			'trash'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_type IN (" . implode( ',', $types ) . ')' ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			'comments'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" ),
			'transients' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) ),
		);
		// phpcs:enable
		return $out;
	}

	/**
	 * Types of content whose trash may be emptied: shown to visitors and registered now. Media has files and stays.
	 *
	 * @return string[]
	 */
	private static function types() {
		return array_values( array_diff( array_merge( array_values( get_post_types( array( 'public' => true ) ) ), array( 'wp_block' ) ), array( 'attachment', 'revision' ) ) );
	}

	/**
	 * Old revisions above the number kept.
	 *
	 * @param array<string, mixed> $args  Arguments.
	 * @param int                  $after Last revision read.
	 * @param int                  $limit Revisions to read.
	 * @return array{0: array<int, array<string, mixed>>, 1: int|null}
	 */
	private function find_revision( array $args, $after, $limit ) {
		global $wpdb;
		$autosave = '%' . $wpdb->esc_like( '-autosave-v1' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored rows are what matters.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.ID, r.post_parent, r.post_modified, LENGTH(r.post_content) + ( SELECT COALESCE( SUM( LENGTH( m.meta_value ) ), 0 ) FROM {$wpdb->postmeta} m WHERE m.post_id = r.ID ) AS size, p.post_title FROM {$wpdb->posts} r LEFT JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND r.post_status = 'inherit' AND r.post_name NOT LIKE %s AND r.post_modified_gmt <= %s AND r.ID > %d ORDER BY r.ID LIMIT %d", $autosave, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * $args['revision_days'] ), $after, $limit ), ARRAY_A );
		$items = array();
		$kept  = array();
		foreach ( $rows as $row ) {
			$parent = (int) $row['post_parent'];
			if ( ! isset( $kept[ $parent ] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored rows are what matters.
				$kept[ $parent ] = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'revision' AND post_status = 'inherit' AND post_name NOT LIKE %s ORDER BY post_date DESC, ID DESC LIMIT %d", $parent, $autosave, $args['keep'] ) ) );
			}
			if ( in_array( (int) $row['ID'], $kept[ $parent ], true ) || ! $this->fits( (int) $row['size'] ) ) {
				continue;
			}
			$items[] = array(
				'type'      => 'revision',
				'id'        => (int) $row['ID'],
				'key'       => (string) (int) $row['post_parent'],
				/* translators: 1: title, 2: date. */
				'label'     => sprintf( __( 'Revision of "%1$s", %2$s', 'facilitated-routines' ), (string) $row['post_title'], $row['post_modified'] ),
				/* translators: %d: number of revisions. */
				'reason'    => sprintf( _n( 'The %d newest revision of the same content stays.', 'The %d newest revisions of the same content stay.', $args['keep'], 'facilitated-routines' ), $args['keep'] ),
				'certainty' => null === $row['post_title'] ? self::UNCERTAIN : self::CERTAIN,
				'before'    => (string) size_format( (int) $row['size'] ),
				'after'     => __( 'Deleted. It can be undone while it is in the history.', 'facilitated-routines' ),
			);
		}
		return array( $items, self::last( $rows, 'ID', $limit ) );
	}

	/**
	 * Content in the trash.
	 *
	 * @param array<string, mixed> $args  Arguments.
	 * @param int                  $after Last one read.
	 * @param int                  $limit How many to read.
	 * @return array{0: array<int, array<string, mixed>>, 1: int|null}
	 */
	private function find_trash( array $args, $after, $limit ) {
		global $wpdb;
		$types = array();
		foreach ( self::types() as $type ) {
			$types[] = $wpdb->prepare( '%s', $type );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Pieces prepared above.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_type, LENGTH(p.post_content) + ( SELECT COALESCE( SUM( LENGTH( m.meta_value ) ), 0 ) FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID ) AS size, ( SELECT MAX(m.meta_value) FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_wp_trash_meta_time' ) AS trashed, ( SELECT COUNT(*) FROM {$wpdb->comments} c WHERE c.comment_post_ID = p.ID ) AS comments FROM {$wpdb->posts} p WHERE p.post_status = 'trash' AND p.ID > %d", $after ) . ' AND p.post_type IN (' . implode( ',', $types ) . ')' . $wpdb->prepare( ' ORDER BY p.ID LIMIT %d', $limit ), ARRAY_A );
		$items = array();
		foreach ( $rows as $row ) {
			$time = (int) $row['trashed'];
			if ( ( $time && $time > time() - DAY_IN_SECONDS * $args['trash_days'] ) || ! $this->fits( (int) $row['size'] ) ) {
				continue;
			}
			/* translators: %s: date. */
			$reasons = array( $time ? sprintf( __( 'In the trash since %s.', 'facilitated-routines' ), (string) wp_date( 'Y-m-d', $time ) ) : __( 'In the trash, without a date.', 'facilitated-routines' ) );
			$doubt   = ! $time;
			if ( (int) $row['comments'] ) {
				$doubt = true;
				/* translators: %d: number of comments. */
				$reasons[] = sprintf( _n( '%d comment leaves with it and does not return on undo.', '%d comments leave with it and do not return on undo.', (int) $row['comments'], 'facilitated-routines' ), (int) $row['comments'] );
			}
			if ( wp_get_associated_nav_menu_items( (int) $row['ID'], 'post_type', (string) $row['post_type'] ) ) {
				$doubt     = true;
				$reasons[] = __( 'It is in a menu: the item of the menu leaves with it and does not return on undo.', 'facilitated-routines' );
			}
			if ( ! in_array( $row['post_type'], array( 'post', 'page', 'wp_block' ), true ) ) {
				$doubt = true;
				/* translators: %s: type of content. */
				$reasons[] = sprintf( __( 'Type "%s": data that its plugin keeps elsewhere may not return on undo.', 'facilitated-routines' ), $row['post_type'] );
			}
			$items[] = array(
				'type'      => 'trash',
				'id'        => (int) $row['ID'],
				'key'       => (string) $row['post_type'],
				'label'     => '' !== (string) $row['post_title'] ? (string) $row['post_title'] : '#' . $row['ID'],
				'reason'    => implode( ' ', $reasons ),
				'certainty' => $doubt ? self::UNCERTAIN : self::CERTAIN,
				'before'    => (string) size_format( (int) $row['size'] ),
				'after'     => __( 'Deleted. Undo brings back the text, the custom fields and the terms, not its revisions.', 'facilitated-routines' ),
			);
		}
		return array( $items, self::last( $rows, 'ID', $limit ) );
	}

	/**
	 * Comments in the trash. They start unselected: there is no undo.
	 *
	 * @param array<string, mixed> $args  Arguments.
	 * @param int                  $after Last one read.
	 * @param int                  $limit How many to read.
	 * @return array{0: array<int, array<string, mixed>>, 1: int|null}
	 */
	private function find_comment( array $args, $after, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored rows are what matters.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.comment_ID, c.comment_type, p.post_title, LENGTH(c.comment_content) AS size, ( SELECT MAX(m.meta_value) FROM {$wpdb->commentmeta} m WHERE m.comment_id = c.comment_ID AND m.meta_key = '_wp_trash_meta_time' ) AS trashed FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_approved = 'trash' AND c.comment_ID > %d ORDER BY c.comment_ID LIMIT %d", $after, $limit ), ARRAY_A );
		$items = array();
		foreach ( $rows as $row ) {
			$time = (int) $row['trashed'];
			// Notes and reviews of other plugins are comments of their own type.
			if ( ! in_array( $row['comment_type'], self::COMMENTS, true ) || ( $time && $time > time() - DAY_IN_SECONDS * $args['trash_days'] ) ) {
				continue;
			}
			$items[] = array(
				'type'      => 'comment',
				'id'        => (int) $row['comment_ID'],
				'key'       => '',
				/* translators: 1: id, 2: title. */
				'label'     => sprintf( __( 'Comment %1$d on "%2$s"', 'facilitated-routines' ), (int) $row['comment_ID'], (string) $row['post_title'] ),
				/* translators: %s: date. */
				'reason'    => $time ? sprintf( __( 'In the trash since %s.', 'facilitated-routines' ), (string) wp_date( 'Y-m-d', $time ) ) : __( 'In the trash, without a date.', 'facilitated-routines' ),
				'certainty' => self::UNCERTAIN,
				'before'    => (string) size_format( (int) $row['size'] ),
				'after'     => __( 'Deleted for good. Personal data is not copied to the history, so there is no undo.', 'facilitated-routines' ),
			);
		}
		return array( $items, self::last( $rows, 'comment_ID', $limit ) );
	}

	/**
	 * Expired transients of this site.
	 *
	 * @param array<string, mixed> $args  Arguments.
	 * @param int                  $after Last row read.
	 * @param int                  $limit How many to read.
	 * @return array{0: array<int, array<string, mixed>>, 1: int|null}
	 */
	private function find_transient( array $args, $after, $limit ) {
		global $wpdb;
		unset( $args );
		$prefix = '_transient_timeout_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored rows are what matters.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT t.option_id, t.option_name, t.option_value AS expires, LENGTH(v.option_value) AS size FROM {$wpdb->options} t INNER JOIN {$wpdb->options} v ON v.option_name = CONCAT( '_transient_', SUBSTRING( t.option_name, %d ) ) WHERE t.option_name LIKE %s AND t.option_value < %d AND t.option_id > %d ORDER BY t.option_id LIMIT %d", strlen( $prefix ) + 1, $wpdb->esc_like( $prefix ) . '%', time(), $after, $limit ), ARRAY_A );
		$items = array();
		foreach ( $rows as $row ) {
			$name = substr( $row['option_name'], strlen( $prefix ) );
			// A time that is not a number is not an expiry that can be trusted.
			if ( ! ctype_digit( (string) $row['expires'] ) ) {
				continue;
			}
			$items[] = array(
				'type'      => 'transient',
				'id'        => 0,
				'key'       => $name,
				'label'     => $name,
				/* translators: %s: date. */
				'reason'    => sprintf( __( 'Expired at %s (UTC).', 'facilitated-routines' ), gmdate( 'Y-m-d H:i', (int) $row['expires'] ) ),
				'certainty' => self::CERTAIN,
				'before'    => (string) size_format( (int) $row['size'] ),
				'after'     => __( 'Deleted. It had already expired, so there is nothing to undo.', 'facilitated-routines' ),
			);
		}
		return array( $items, self::last( $rows, 'option_id', $limit ) );
	}

	/**
	 * Whether the history has room for one more, and takes it.
	 *
	 * @param int $size Bytes of the text and of the custom fields.
	 * @return bool
	 */
	private function fits( $size ) {
		// JSON escapes part of it, and the row has other columns.
		$cost = 1.3 * $size + 4096;
		if ( $size > self::MAX_SIZE || $cost > $this->room ) {
			++$this->left_out;
			return false;
		}
		$this->room -= $cost;
		return true;
	}

	/**
	 * Where the next call starts, or null at the end.
	 *
	 * @param array<int, array<string, mixed>> $rows   Rows.
	 * @param string                           $column Column.
	 * @param int                              $limit  Limit asked.
	 * @return int|null
	 */
	private static function last( array $rows, $column, $limit ) {
		$end = end( $rows );
		return $end && count( $rows ) >= $limit ? (int) $end[ $column ] : null;
	}

	/**
	 * A post or revision as it is stored.
	 *
	 * @param int $id Id.
	 * @return array{post: array<string, string>, meta: array<int, array<int, string|null>>, terms: array<int, int[]>, children: int[]}|null
	 */
	private function post( $id ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored rows are what matters.
		$post = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
		if ( ! is_array( $post ) ) {
			return null;
		}
		$meta     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $id ), ARRAY_N );
		$terms    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_order FROM {$wpdb->term_relationships} WHERE object_id = %d ORDER BY term_taxonomy_id", $id ), ARRAY_N );
		$children = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type <> 'revision' ORDER BY ID", $id ) );
		// phpcs:enable
		$out = array(
			'post'     => $post,
			'meta'     => array_values( $meta ),
			'terms'    => array(),
			'children' => array_map( 'intval', $children ),
		);
		foreach ( $terms as $term ) {
			$out['terms'][] = array_map( 'intval', $term );
		}
		return $out;
	}

	/**
	 * Writes the rows again, all or nothing where the database has transactions.
	 *
	 * @param int                  $id   Id.
	 * @param array<string, mixed> $data Value of post().
	 * @return bool
	 */
	private function insert( $id, array $data ) {
		global $wpdb;
		$row = $data['post'];
		// The comments are not in the history.
		$row['comment_count'] = '0';
		$hide                 = $wpdb->suppress_errors();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The rows return as they were, without the hooks of a new post.
		$wpdb->query( 'START TRANSACTION' );
		$fine = false !== $wpdb->insert( $wpdb->posts, $row );
		$ours = $fine;
		foreach ( $data['meta'] as $meta ) {
			$fine = $fine && false !== $wpdb->insert(
				$wpdb->postmeta,
				array(
					'post_id'    => $id,
					'meta_key'   => $meta[0],
					'meta_value' => $meta[1],
				)
			);
		}
		foreach ( $data['terms'] as $term ) {
			// A term deleted since does not return.
			if ( $fine && $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $term[0] ) ) ) {
				$fine = false !== $wpdb->insert(
					$wpdb->term_relationships,
					array(
						'object_id'        => $id,
						'term_taxonomy_id' => $term[0],
						'term_order'       => $term[1],
					)
				);
			}
		}
		foreach ( $fine ? $data['children'] : array() as $child ) {
			// Only who is still where the deletion put it.
			$wpdb->update(
				$wpdb->posts,
				array( 'post_parent' => $id ),
				array(
					'ID'          => (int) $child,
					'post_parent' => (int) $row['post_parent'],
				)
			);
		}
		if ( $fine ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
			if ( $ours ) {
				// Where there is no transaction, the rows this very call wrote leave one by one.
				$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $id ) );
				$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => $id ) );
				$wpdb->delete( $wpdb->posts, array( 'ID' => $id ) );
			}
		}
		// phpcs:enable
		$wpdb->suppress_errors( $hide );
		foreach ( $data['children'] as $child ) {
			clean_post_cache( (int) $child );
		}
		return $fine;
	}

	/**
	 * Fingerprint of a comment in the trash. Its text and its author are not kept.
	 *
	 * @param int $id Id.
	 * @return string|\WP_Error
	 */
	private function comment( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored row is what matters.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->comments} WHERE comment_ID = %d", $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return '';
		}
		return 'trash' === $row['comment_approved'] ? wp_hash( implode( "\n", $row ) ) : $this->changed();
	}

	/**
	 * Expiry and fingerprint of a transient. Its value is not kept.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private function transient( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored rows are what matters.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ( %s, %s )", '_transient_timeout_' . $name, '_transient_' . $name ), OBJECT_K );
		if ( ! isset( $rows[ '_transient_timeout_' . $name ], $rows[ '_transient_' . $name ] ) ) {
			return '';
		}
		return $rows[ '_transient_timeout_' . $name ]->option_value . '|' . Journal::hash( $rows[ '_transient_' . $name ]->option_value );
	}

	/**
	 * Deletes a transient only while it is expired: one renewed at this very moment stays.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	private function delete_transient( $name ) {
		global $wpdb;
		$value   = '_transient_' . $name;
		$timeout = '_transient_timeout_' . $name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The statement WordPress uses for all of them, for one.
		$rows = (int) $wpdb->query( $wpdb->prepare( "DELETE v, t FROM {$wpdb->options} v, {$wpdb->options} t WHERE v.option_name = %s AND t.option_name = %s AND t.option_value < %d", $value, $timeout, time() ) );
		wp_cache_delete( $value, 'options' );
		wp_cache_delete( $timeout, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return 2 === $rows;
	}

	/**
	 * Refusal of what is no longer the same.
	 *
	 * @return \WP_Error
	 */
	private function changed() {
		return new \WP_Error( 'faciro_changed_since', __( 'It is no longer what the plan found.', 'facilitated-routines' ), array( 'status' => 409 ) );
	}
}
