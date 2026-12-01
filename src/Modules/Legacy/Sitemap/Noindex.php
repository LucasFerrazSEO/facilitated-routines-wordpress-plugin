<?php
/**
 * Content that asks search engines not to index it.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy\Sitemap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the marks of the SEO plugin in use. Without a known plugin, reads the
 * marks left on the content by any of them.
 */
class Noindex {

	const YOAST    = 'yoast';
	const RANKMATH = 'rankmath';
	const AIOSEO   = 'aioseo';
	const SEOPRESS = 'seopress';
	const TSF      = 'tsf';

	/** Fields and options whose change alters the list. */
	const META    = array( '_yoast_wpseo_meta-robots-noindex', 'rank_math_robots', '_seopress_robots_index', '_genesis_noindex', 'autodescription-term-settings', 'wpseo_noindex_author' );
	const OPTIONS = array( 'wpseo_titles', 'wpseo_taxonomy_meta', 'rank-math-options-titles', 'seopress_titles_option_name', 'aioseo_options' );

	/**
	 * SEO plugins in use.
	 *
	 * @return array<string, string> Name by id.
	 */
	public static function plugins() {
		$found = array();
		foreach ( array(
			self::YOAST    => array( 'WPSEO_VERSION', 'Yoast SEO' ),
			self::RANKMATH => array( 'RANK_MATH_VERSION', 'Rank Math' ),
			self::AIOSEO   => array( 'AIOSEO_VERSION', 'All in One SEO' ),
			self::SEOPRESS => array( 'SEOPRESS_VERSION', 'SEOPress' ),
			self::TSF      => array( 'THE_SEO_FRAMEWORK_VERSION', 'The SEO Framework' ),
		) as $id => $row ) {
			if ( defined( $row[0] ) ) {
				$found[ $id ] = $row[1];
			}
		}
		return $found;
	}

	/**
	 * Whether the marks of a plugin count.
	 *
	 * @param string $id Plugin.
	 * @return bool
	 */
	private static function reads( $id ) {
		$plugins = self::plugins();
		return ! $plugins || isset( $plugins[ $id ] );
	}

	/**
	 * Posts left out.
	 *
	 * @param string $type Content type.
	 * @param int[]  $ids  Limits the search; empty reads the whole type.
	 * @return array{all:bool, ids:array<int, bool>} When all is true, ids are those that stay.
	 */
	public static function posts( $type, array $ids = array() ) {
		global $wpdb;
		$all = self::type_is_out( 'post', $type );
		$on  = $all ? self::meta( true ) : self::meta( false );
		$out = array();
		if ( $on ) {
			$sql    = array();
			$values = array( $type );
			foreach ( $on as $pair ) {
				$sql[]    = '( pm.meta_key = %s AND pm.meta_value LIKE %s )';
				$values[] = $pair[0];
				$values[] = $pair[1];
			}
			$limit = $ids ? ' AND pm.post_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' : '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed pieces, integers and placeholders.
			$out = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND p.post_status = 'publish'" . $limit . ' AND (' . implode( ' OR ', $sql ) . ')', $values ) );
		}
		if ( ! $all && isset( self::plugins()[ self::AIOSEO ] ) ) {
			$quiet = $wpdb->suppress_errors();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of another plugin, read only.
			$out = array_merge( $out, (array) $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE robots_default = 0 AND robots_noindex = 1', $wpdb->prefix . 'aioseo_posts' ) ) );
			$wpdb->suppress_errors( $quiet );
		}
		return array(
			'all' => $all,
			'ids' => array_fill_keys( array_map( 'intval', $out ), true ),
		);
	}

	/**
	 * Fields read.
	 *
	 * @param bool $index Whether to find posts marked to be indexed.
	 * @return array<int, string[]>
	 */
	private static function meta( $index ) {
		$rows = array();
		if ( self::reads( self::YOAST ) ) {
			$rows[] = array( '_yoast_wpseo_meta-robots-noindex', $index ? '2' : '1' );
		}
		if ( self::reads( self::RANKMATH ) ) {
			$rows[] = array( 'rank_math_robots', $index ? '%"index"%' : '%"noindex"%' );
		}
		if ( self::reads( self::SEOPRESS ) && ! $index ) {
			$rows[] = array( '_seopress_robots_index', 'yes' );
		}
		if ( self::reads( self::TSF ) ) {
			$rows[] = array( '_genesis_noindex', $index ? '-1' : '1' );
		}
		return $rows;
	}

	/**
	 * Whether the SEO plugin takes a whole type or taxonomy out of the index.
	 *
	 * @param string $kind post or taxonomy.
	 * @param string $name Name.
	 * @return bool
	 */
	private static function type_is_out( $kind, $name ) {
		$plugins = self::plugins();
		if ( isset( $plugins[ self::YOAST ] ) ) {
			$titles = (array) get_option( 'wpseo_titles', array() );
			if ( ! empty( $titles[ ( 'post' === $kind ? 'noindex-' : 'noindex-tax-' ) . $name ] ) ) {
				return true;
			}
		}
		if ( isset( $plugins[ self::RANKMATH ] ) ) {
			$titles = (array) get_option( 'rank-math-options-titles', array() );
			$key    = ( 'post' === $kind ? 'pt_' : 'tax_' ) . $name;
			if ( isset( $titles[ $key . '_custom_robots' ], $titles[ $key . '_robots' ] ) && 'off' !== $titles[ $key . '_custom_robots' ] && $titles[ $key . '_custom_robots' ] && in_array( 'noindex', (array) $titles[ $key . '_robots' ], true ) ) {
				return true;
			}
		}
		if ( isset( $plugins[ self::SEOPRESS ] ) ) {
			$titles = (array) get_option( 'seopress_titles_option_name', array() );
			$group  = 'post' === $kind ? 'seopress_titles_single_titles' : 'seopress_titles_tax_titles';
			if ( ! empty( $titles[ $group ][ $name ]['noindex'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Terms left out.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int[]  $ids      Terms.
	 * @return array<int, bool>
	 */
	public static function terms( $taxonomy, array $ids ) {
		$all  = self::type_is_out( 'taxonomy', $taxonomy );
		$out  = array();
		$meta = self::reads( self::YOAST ) ? (array) get_option( 'wpseo_taxonomy_meta', array() ) : array();
		foreach ( array_chunk( $ids, 500 ) as $group ) {
			update_termmeta_cache( $group );
			foreach ( $group as $id ) {
				$mark = '';
				if ( isset( $meta[ $taxonomy ][ $id ]['wpseo_noindex'] ) ) {
					$mark = (string) $meta[ $taxonomy ][ $id ]['wpseo_noindex'];
				}
				if ( self::reads( self::RANKMATH ) ) {
					$robots = (array) get_term_meta( $id, 'rank_math_robots', true );
					$mark   = in_array( 'noindex', $robots, true ) ? 'noindex' : ( in_array( 'index', $robots, true ) ? 'index' : $mark );
				}
				if ( self::reads( self::SEOPRESS ) && 'yes' === get_term_meta( $id, '_seopress_robots_index', true ) ) {
					$mark = 'noindex';
				}
				if ( self::reads( self::TSF ) ) {
					$tsf = get_term_meta( $id, 'autodescription-term-settings', true );
					if ( is_array( $tsf ) && isset( $tsf['noindex'] ) && 1 === (int) $tsf['noindex'] ) {
						$mark = 'noindex';
					}
				}
				if ( 'noindex' === $mark || ( $all && 'index' !== $mark ) ) {
					$out[ $id ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * Authors left out.
	 *
	 * @param int[] $ids Users.
	 * @return array<int, bool>
	 */
	public static function authors( array $ids ) {
		$plugins = self::plugins();
		if ( isset( $plugins[ self::YOAST ] ) ) {
			$titles = (array) get_option( 'wpseo_titles', array() );
			if ( ! empty( $titles['noindex-author-wpseo'] ) || ! empty( $titles['disable-author'] ) ) {
				return array_fill_keys( $ids, true );
			}
		}
		$all = false;
		if ( isset( $plugins[ self::RANKMATH ] ) ) {
			$titles = (array) get_option( 'rank-math-options-titles', array() );
			if ( isset( $titles['disable_author_archives'] ) && 'on' === $titles['disable_author_archives'] ) {
				return array_fill_keys( $ids, true );
			}
			$all = isset( $titles['author_custom_robots'], $titles['author_robots'] ) && 'on' === $titles['author_custom_robots'] && in_array( 'noindex', (array) $titles['author_robots'], true );
		}
		$out = array();
		update_meta_cache( 'user', $ids );
		foreach ( $ids as $id ) {
			$robots = self::reads( self::RANKMATH ) ? (array) get_user_meta( $id, 'rank_math_robots', true ) : array();
			if ( in_array( 'noindex', $robots, true ) || ( $all && ! in_array( 'index', $robots, true ) ) || ( self::reads( self::YOAST ) && 'on' === get_user_meta( $id, 'wpseo_noindex_author', true ) ) ) {
				$out[ $id ] = true;
			}
		}
		return $out;
	}
}
