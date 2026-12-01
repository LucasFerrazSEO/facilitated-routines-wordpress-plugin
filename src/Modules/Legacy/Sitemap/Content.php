<?php
/**
 * Reads the content listed in the sitemap.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy\Sitemap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Items are cut in pages before the exclusions, so that the address of a page
 * stays when content of it becomes private.
 */
class Content {

	const PER_PAGE = 200;

	/**
	 * Number of items of a source, before exclusions.
	 *
	 * @param array{kind:string, name:string} $source Source.
	 * @param float                           $stamp  Time of the layout.
	 * @return int
	 */
	public static function total( array $source, $stamp ) {
		global $wpdb;
		if ( self::is_list( $source ) ) {
			return count( self::items( $source, $stamp ) );
		}
		list( $where, $values ) = self::where( $source );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed pieces with placeholders; cached in the layout.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE $where", $values ) );
	}

	/**
	 * Whether a source is a list read at once: terms and authors.
	 *
	 * @param array{kind:string, name:string} $source Source.
	 * @return bool
	 */
	private static function is_list( array $source ) {
		return 'taxonomy' === $source['kind'] || 'author' === $source['kind'];
	}

	/**
	 * Terms or authors in order, with the time of the last change, kept as long as the layout.
	 *
	 * @param array{kind:string, name:string} $source Source.
	 * @param float                           $stamp  Time of the layout.
	 * @return array<int, int>
	 */
	private static function items( array $source, $stamp ) {
		static $read = array();
		$key         = 'faciro_sitemap_list_' . md5( $source['kind'] . ' ' . $source['name'] );
		if ( isset( $read[ $key ] ) && $read[ $key ]['stamp'] === $stamp ) {
			return $read[ $key ]['items'];
		}
		$saved = get_transient( $key );
		if ( ! is_array( $saved ) || ! isset( $saved['stamp'], $saved['items'] ) || $saved['stamp'] !== $stamp || ! is_array( $saved['items'] ) ) {
			$items = array();
			if ( 'author' === $source['kind'] ) {
				$items = self::authors();
			} else {
				$times = self::term_times( $source['name'] );
				foreach ( self::term_ids( $source['name'] ) as $id ) {
					$items[ $id ] = isset( $times[ $id ] ) ? $times[ $id ] : 0;
				}
			}
			$saved = array(
				'stamp' => $stamp,
				'items' => $items,
			);
			set_transient( $key, $saved, DAY_IN_SECONDS );
		}
		$read[ $key ] = $saved;
		return $saved['items'];
	}

	/**
	 * Posts left out of a whole source, to be read once.
	 *
	 * @param array{kind:string, name:string} $source Source.
	 * @return array{all:bool, ids:array<int, bool>}|null
	 */
	public static function posts_out( array $source ) {
		return self::is_list( $source ) ? null : Noindex::posts( 'news' === $source['kind'] ? 'post' : $source['name'] );
	}

	/**
	 * Items of a slice: id and time of the last change, without those left out.
	 *
	 * @param array{kind:string, name:string}            $source Source.
	 * @param int                                        $offset First item.
	 * @param int                                        $limit  Number of items.
	 * @param float                                      $stamp  Time of the layout.
	 * @param array{all:bool, ids:array<int, bool>}|null $out    Posts left out, when already read.
	 * @return array<int, array{position:int, id:int, time:int}>
	 */
	public static function slice( array $source, $offset, $limit, $stamp, $out = null ) {
		if ( ! self::is_list( $source ) ) {
			return self::post_slice( $source, $offset, $limit, $out );
		}
		$times = array_slice( self::items( $source, $stamp ), $offset, $limit, true );
		$ids   = array_keys( $times );
		$marks = 'taxonomy' === $source['kind'] ? Noindex::terms( $source['name'], $ids ) : Noindex::authors( $ids );
		$items = array();
		foreach ( $ids as $key => $id ) {
			if ( ! self::is_out( isset( $marks[ $id ] ), $source, $id ) ) {
				$items[] = array(
					'position' => $offset + $key,
					'id'       => $id,
					'time'     => $times[ $id ],
				);
			}
		}
		return $items;
	}

	/**
	 * Slice of posts.
	 *
	 * @param array{kind:string, name:string}            $source Source.
	 * @param int                                        $offset First item.
	 * @param int                                        $limit  Number of items.
	 * @param array{all:bool, ids:array<int, bool>}|null $out    Posts left out, when already read.
	 * @return array<int, array{position:int, id:int, time:int}>
	 */
	private static function post_slice( array $source, $offset, $limit, $out ) {
		global $wpdb;
		list( $where, $values ) = self::where( $source );
		array_push( $values, $limit, $offset );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed pieces with placeholders.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_modified, p.post_modified_gmt, p.post_password FROM {$wpdb->posts} p INNER JOIN ( SELECT ID FROM {$wpdb->posts} WHERE $where ORDER BY post_date DESC, ID DESC LIMIT %d OFFSET %d ) s ON s.ID = p.ID ORDER BY p.post_date DESC, p.ID DESC", $values ) );
		$ids   = array();
		$type  = 'news' === $source['kind'] ? 'post' : $source['name'];
		$items = array();
		foreach ( $rows as $row ) {
			$ids[] = (int) $row->ID;
		}
		if ( null === $out ) {
			$out = Noindex::posts( $type, $ids );
		}
		foreach ( $rows as $key => $row ) {
			$id     = (int) $row->ID;
			$marked = isset( $out['ids'][ $id ] );
			if ( ! self::is_out( '' !== $row->post_password || $marked !== $out['all'], $source, $id ) ) {
				$items[] = array(
					'position' => $offset + $key,
					'id'       => $id,
					'time'     => self::time( $row->post_modified_gmt, $row->post_modified ),
				);
			}
		}
		return $items;
	}

	/**
	 * Final answer about an item.
	 *
	 * @param bool                            $out    Whether it is out.
	 * @param array{kind:string, name:string} $source Source.
	 * @param int                             $id     Item.
	 * @return bool
	 */
	private static function is_out( $out, array $source, $id ) {
		/**
		 * Filters whether an item stays out of the sitemap.
		 *
		 * @param bool   $out  Whether it is out.
		 * @param string $kind post, news, taxonomy or author.
		 * @param int    $id   Item.
		 * @param string $name Content type or taxonomy.
		 */
		return (bool) apply_filters( 'faciro_sitemap_exclude', $out, $source['kind'], $id, $source['name'] );
	}

	/**
	 * Condition of the posts of a source.
	 *
	 * @param array{kind:string, name:string} $source Source.
	 * @return array{0:string, 1:array<int, int|string>}
	 */
	private static function where( array $source ) {
		if ( 'news' === $source['kind'] ) {
			// The local date has an index; a day of margin covers any time zone.
			return array( "post_type = 'post' AND post_status = 'publish' AND post_date >= %s AND post_date_gmt >= %s", array( gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) );
		}
		return array( "post_type = %s AND post_status = 'publish'", array( $source['name'] ) );
	}

	/**
	 * Last change of the posts of a type.
	 *
	 * @param string $type Content type.
	 * @return int
	 */
	public static function last( $type ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in the layout.
		return self::time( (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_password = ''", $type ) ) );
	}

	/**
	 * Terms with content, in the order of the list.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function term_ids( $taxonomy ) {
		$ids = get_terms(
			array(
				'taxonomy'               => $taxonomy,
				'hide_empty'             => true,
				'fields'                 => 'ids',
				'update_term_meta_cache' => false,
			)
		);
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Last change of the posts of each term. A parent takes the ones of its children, as its archive does.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, int>
	 */
	private static function term_times( $taxonomy ) {
		global $wpdb;
		// The posts are read in the order of the table, once. By term, the whole table would be walked for each one. The limit keeps the order of the inner query.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One query for the whole taxonomy.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT r.term_id, MAX(p.post_modified_gmt) AS last FROM ( SELECT tt.term_id, tr.object_id FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy = %s ORDER BY tr.object_id LIMIT 18446744073709551615 ) r STRAIGHT_JOIN {$wpdb->posts} p ON p.ID = r.object_id WHERE p.post_status = 'publish' AND p.post_password = '' GROUP BY r.term_id", $taxonomy ) );
		$times = array();
		foreach ( (array) $rows as $row ) {
			$times[ (int) $row->term_id ] = self::time( (string) $row->last );
		}
		if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
			return $times;
		}
		$parents = get_terms(
			array(
				'taxonomy'               => $taxonomy,
				'hide_empty'             => false,
				'fields'                 => 'id=>parent',
				'update_term_meta_cache' => false,
			)
		);
		if ( ! is_array( $parents ) ) {
			return $times;
		}
		foreach ( $times as $id => $time ) {
			$seen = array( $id => true );
			while ( ! empty( $parents[ $id ] ) && ! isset( $seen[ (int) $parents[ $id ] ] ) ) {
				$id           = (int) $parents[ $id ];
				$seen[ $id ]  = true;
				$times[ $id ] = max( $time, isset( $times[ $id ] ) ? $times[ $id ] : 0 );
			}
		}
		return $times;
	}

	/**
	 * Authors with published posts and the last change of their posts.
	 *
	 * @return array<int, int>
	 */
	private static function authors() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in the layout.
		$rows = $wpdb->get_results( "SELECT u.ID, MAX(p.post_modified_gmt) AS last FROM {$wpdb->users} u INNER JOIN {$wpdb->posts} p ON p.post_author = u.ID WHERE p.post_type = 'post' AND p.post_status = 'publish' AND p.post_password = '' GROUP BY u.ID, u.user_login ORDER BY u.user_login ASC" );
		$list = array();
		foreach ( (array) $rows as $row ) {
			$list[ (int) $row->ID ] = self::time( (string) $row->last );
		}
		return $list;
	}

	/**
	 * Time of a date of the database.
	 *
	 * @param string $gmt   Date in UTC.
	 * @param string $local Date in the time of the site, for rows without the first.
	 * @return int
	 */
	private static function time( $gmt, $local = '' ) {
		if ( '' === $gmt || 0 === strncmp( $gmt, '0000', 4 ) ) {
			$gmt = '' === $local || 0 === strncmp( $local, '0000', 4 ) ? '' : get_gmt_from_date( $local );
		}
		$time = '' === $gmt ? false : strtotime( $gmt . ' UTC' );
		return $time ? $time : 0;
	}

	/**
	 * Entries of a page.
	 *
	 * @param array{kind:string, name:string} $source Source.
	 * @param int                             $page   Page.
	 * @param float                           $stamp  Time of the layout.
	 * @return array<int, array<string, mixed>>
	 */
	public static function entries( array $source, $page, $stamp ) {
		$items   = self::slice( $source, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE, $stamp );
		$ids     = array_column( $items, 'id' );
		$entries = array();
		if ( 'post' === $source['kind'] && 'page' === $source['name'] && 1 === $page && self::home_lists_posts() ) {
			$entries[] = array(
				'loc'      => home_url( '/' ),
				'time'     => self::last( 'post' ),
				'priority' => '0.6',
			);
		}
		if ( 'author' === $source['kind'] ) {
			cache_users( $ids );
		} elseif ( 'taxonomy' === $source['kind'] ) {
			_prime_term_caches( $ids, false );
		} else {
			_prime_post_caches( $ids, true, true );
			_prime_post_caches( array_filter( array_map( 'get_post_thumbnail_id', $ids ) ), false, true );
		}
		foreach ( $items as $item ) {
			$entry = self::entry( $source, $item );
			if ( $entry && '' !== esc_url_raw( $entry['loc'] ) ) {
				$entries[] = $entry;
			}
		}
		return $entries;
	}

	/**
	 * Whether the home is the list of posts.
	 *
	 * @return bool
	 */
	public static function home_lists_posts() {
		return 'page' !== get_option( 'show_on_front' );
	}

	/**
	 * An entry.
	 *
	 * @param array{kind:string, name:string}       $source Source.
	 * @param array{position:int, id:int, time:int} $item   Item.
	 * @return array<string, mixed>|null
	 */
	private static function entry( array $source, array $item ) {
		$entry = array(
			'time'     => $item['time'],
			'priority' => '0.5',
		);
		if ( 'author' === $source['kind'] ) {
			$entry['loc'] = get_author_posts_url( $item['id'] );
			return $entry;
		}
		if ( 'taxonomy' === $source['kind'] ) {
			$link = get_term_link( $item['id'], $source['name'] );
			if ( ! is_string( $link ) ) {
				return null;
			}
			$entry['loc'] = $link;
			return $entry;
		}
		$entry['loc'] = (string) get_permalink( $item['id'] );
		if ( '' === $entry['loc'] ) {
			return null;
		}
		$entry['priority'] = 'post' === $source['name'] ? '0.8' : '0.6';
		$entry['image']    = self::image( $item['id'] );
		if ( 'news' === $source['kind'] ) {
			$entry['priority'] = '';
			$post              = get_post( $item['id'] );
			$entry['news']     = array(
				'title' => self::text( get_the_title( $item['id'] ) ),
				'date'  => $post ? gmdate( 'c', self::time( $post->post_date_gmt, $post->post_date ) ) : '',
			);
		}
		return $entry;
	}

	/**
	 * Featured image.
	 *
	 * @param int $post_id Post.
	 * @return array{loc:string, title:string, caption:string}|null
	 */
	private static function image( $post_id ) {
		$id    = (int) get_post_thumbnail_id( $post_id );
		$image = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
		if ( ! $image || empty( $image[0] ) || '' === esc_url_raw( $image[0] ) ) {
			return null;
		}
		$post = get_post( $id );
		return array(
			'loc'     => (string) $image[0],
			'title'   => self::text( get_the_title( $post_id ) ),
			'caption' => $post ? self::text( $post->post_excerpt ) : '',
		);
	}

	/**
	 * Plain text: no tags, no entities and no characters that XML refuses.
	 *
	 * @param string $html Text of WordPress.
	 * @return string
	 */
	private static function text( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( $html, true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = wp_check_invalid_utf8( $text, true );
		return trim( (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text ) );
	}
}
