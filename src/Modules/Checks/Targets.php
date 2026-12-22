<?php
/**
 * Which pages are read.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Modules\Updates\Pages;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only what a visitor may open: published, without password and with an address of its own.
 */
class Targets {

	const SAMPLE = 60;

	/**
	 * Types of post with public pages.
	 *
	 * @return string[]
	 */
	public static function types() {
		return array_values( array_diff( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ), array( 'attachment' ) ) );
	}

	/**
	 * Taxonomies with public pages.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		return array_values( array_diff( array_filter( get_taxonomies( array( 'public' => true ) ), 'is_taxonomy_viewable' ), array( 'post_format' ) ) );
	}

	/**
	 * The home and the archives of the types: few, and always read.
	 *
	 * @return array<int, array{kind: string, object_id: int}>
	 */
	public static function fixed() {
		$out = array( self::item( 'home' ) );
		foreach ( self::types() as $type ) {
			if ( 'post' !== $type && get_post_type_archive_link( $type ) ) {
				$out[] = self::item( 'archive:' . $type );
			}
		}
		return $out;
	}

	/**
	 * Some pages of each kind: the templates of the site, in one minute or two.
	 *
	 * @return array<int, array{kind: string, object_id: int}>
	 */
	public static function sample() {
		$out   = array_slice( self::fixed(), 0, 15 );
		$types = array_slice( self::types(), 0, 20 );
		$each  = max( 2, (int) floor( 35 / max( 1, count( $types ) ) ) );
		foreach ( $types as $type ) {
			$ids = get_posts(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'has_password' => false,
					'numberposts'  => $each,
					'orderby'      => 'ID',
					'order'        => 'DESC',
					'fields'       => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				if ( ! self::is_front( (int) $id ) ) {
					$out[] = self::item( 'post', (int) $id );
				}
			}
		}
		foreach ( array_slice( self::taxonomies(), 0, 10 ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'number'     => 2,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'hide_empty' => true,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$out[] = self::item( 'term', (int) $term->term_taxonomy_id );
			}
		}
		return array_slice( $out, 0, self::SAMPLE );
	}

	/**
	 * How many posts or terms there are to read.
	 *
	 * @param string $kind    "post" or "term".
	 * @param bool   $changed Only what changed, was not read, or had something to correct.
	 * @return int
	 */
	public static function count( $kind, $changed ) {
		global $wpdb;
		$from = self::from( $kind, $changed );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() prepares every value.
		return '' === $from ? 0 : (int) $wpdb->get_var( 'SELECT COUNT(*) ' . $from );
	}

	/**
	 * The next post or term, from the newest to the oldest.
	 *
	 * @param string $kind    "post" or "term".
	 * @param int    $before  Last one read; 0 to start.
	 * @param bool   $changed Only what changed, was not read, or had something to correct.
	 * @return array{kind: string, object_id: int}|null
	 */
	public static function next( $kind, $before, $changed ) {
		global $wpdb;
		$from = self::from( $kind, $changed );
		if ( '' === $from ) {
			return null;
		}
		$column = 'post' === $kind ? 'o.ID' : 'o.term_taxonomy_id';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() prepares every value, and the column is one of two fixed names.
		$id = (int) $wpdb->get_var( "SELECT $column $from" . ( $before ? $wpdb->prepare( ' AND %i.%i < %d', 'o', 'post' === $kind ? 'ID' : 'term_taxonomy_id', $before ) : '' ) . " ORDER BY $column DESC LIMIT 1" );
		return $id ? self::item( $kind, $id ) : null;
	}

	/**
	 * Address and nature of a page, or null when it has no page of its own.
	 *
	 * @param array{kind: string, object_id: int} $item Item.
	 * @return array{kind: string, object_id: int, url: string, foreign: bool, singular: bool, archive: bool, changed_at: string}|null
	 */
	public static function describe( array $item ) {
		$id       = $item['object_id'];
		$url      = home_url( '/' );
		$singular = false;
		$changed  = '';
		if ( 'post' === $item['kind'] ) {
			$post = get_post( $id );
			if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
				return null;
			}
			$url      = get_permalink( $post );
			$singular = (int) get_option( 'page_for_posts', 0 ) !== $id;
			$changed  = (string) $post->post_modified_gmt;
		} elseif ( 'term' === $item['kind'] ) {
			$term = get_term_by( 'term_taxonomy_id', $id );
			$url  = $term instanceof \WP_Term ? get_term_link( $term ) : '';
		} elseif ( 0 === strpos( $item['kind'], 'archive:' ) ) {
			$url = get_post_type_archive_link( substr( $item['kind'], 8 ) );
		}
		$own = Pages::own( $url );
		$url = '' === $own ? ( is_string( $url ) ? esc_url_raw( substr( $url, 0, 2000 ) ) : '' ) : $own;
		return '' === $url ? null : array(
			'kind'       => $item['kind'],
			'object_id'  => $id,
			'url'        => $url,
			'foreign'    => '' === $own,
			'singular'   => $singular,
			'archive'    => 'term' === $item['kind'] || 0 === strpos( $item['kind'], 'archive:' ),
			'changed_at' => $changed,
		);
	}

	/**
	 * Link to edit a page, for who may.
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object.
	 * @return string
	 */
	public static function edit_link( $kind, $object_id ) {
		if ( 'home' === $kind && 'page' === get_option( 'show_on_front' ) ) {
			$kind      = 'post';
			$object_id = (int) get_option( 'page_on_front', 0 );
		}
		if ( 'post' === $kind && $object_id && current_user_can( 'edit_post', $object_id ) ) {
			return (string) get_edit_post_link( $object_id, 'raw' );
		}
		if ( 'term' === $kind ) {
			$term = get_term_by( 'term_taxonomy_id', $object_id );
			if ( $term instanceof \WP_Term && current_user_can( 'edit_term', $term->term_id ) ) {
				return (string) get_edit_term_link( $term->term_id, $term->taxonomy );
			}
		}
		return '';
	}

	/**
	 * Whether a page is the home, which is read apart.
	 *
	 * @param int $id Post.
	 * @return bool
	 */
	private static function is_front( $id ) {
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front', 0 ) === $id;
	}

	/**
	 * An item.
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object.
	 * @return array{kind: string, object_id: int}
	 */
	private static function item( $kind, $object_id = 0 ) {
		return array(
			'kind'      => $kind,
			'object_id' => $object_id,
		);
	}

	/**
	 * FROM and WHERE of the posts or of the terms, already prepared.
	 *
	 * @param string $kind    "post" or "term".
	 * @param bool   $changed Only what changed.
	 * @return string
	 */
	private static function from( $kind, $changed ) {
		global $wpdb;
		$names = 'post' === $kind ? self::types() : self::taxonomies();
		if ( ! $names ) {
			return '';
		}
		$marks = implode( ', ', array_fill( 0, count( $names ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $marks only has placeholders.
		if ( 'post' === $kind ) {
			$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front', 0 ) : 0;
			$where = $wpdb->prepare( "o.post_type IN ( $marks ) AND o.post_status = 'publish' AND o.post_password = '' AND o.ID <> %d", array_merge( $names, array( $front ) ) );
			$from  = $wpdb->prepare( 'FROM %i AS o', $wpdb->posts );
			$id    = 'o.ID';
			$newer = ' OR p.changed_at IS NULL OR p.changed_at <> o.post_modified_gmt';
		} else {
			$where = $wpdb->prepare( "o.taxonomy IN ( $marks ) AND o.count > 0", $names );
			$from  = $wpdb->prepare( 'FROM %i AS o', $wpdb->term_taxonomy );
			$id    = 'o.term_taxonomy_id';
			// A term has no date of change, so it is read again after a week.
			$newer = $wpdb->prepare( ' OR p.read_at < %s', gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) );
		}
		// phpcs:enable
		if ( ! $changed ) {
			return $from . ' WHERE ' . $where;
		}
		return $from . $wpdb->prepare( ' LEFT JOIN %i AS p ON p.kind = %s', Tables::name( 'pages' ), $kind ) . " AND p.object_id = $id WHERE $where AND ( p.id IS NULL OR p.error <> ''$newer" . $wpdb->prepare( " OR EXISTS ( SELECT 1 FROM %i AS f WHERE f.page_id = p.id AND f.state = 'open' AND f.level IN ( 'blocks', 'conflict' ) ) )", Tables::name( 'findings' ) );
	}
}
