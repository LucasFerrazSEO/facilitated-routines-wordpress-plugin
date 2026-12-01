<?php
/**
 * Pages of each source and the address of each page.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy\Sitemap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kept in a transient. After a change of content, one request rebuilds it and
 * those that arrive meanwhile use the previous one.
 */
class Layout {

	const CACHE   = 'faciro_sitemap_layout';
	const CHANGED = 'faciro_sitemap_changed';
	const LOCK    = 'faciro_sitemap_lock';
	const LIFE    = 600;
	const BLOCK   = 5000;

	/**
	 * Sources.
	 *
	 * @var array<string, array{kind:string, name:string, option:string, old:string, label:string}>
	 */
	private $sources;

	/**
	 * Pages by source: number of pages and, by page, number of items and last change.
	 *
	 * @var array<string, array{pages:int, items:array<int, int>, times:array<int, int>}>
	 */
	private $pages;

	/**
	 * When it was built.
	 *
	 * @var float
	 */
	private $stamp;

	/**
	 * Reads or builds.
	 */
	public function __construct() {
		$this->sources = array_filter( Sources::all(), array( Sources::class, 'is_on' ) );
		$key           = md5( (string) wp_json_encode( array( array_keys( $this->sources ), get_option( 'show_on_front' ) ) ) );
		$saved         = get_transient( self::CACHE );
		$good          = is_array( $saved ) && isset( $saved['key'], $saved['pages'], $saved['stamp'] ) && $saved['key'] === $key && is_array( $saved['pages'] );
		if ( $good && $saved['stamp'] > microtime( true ) - self::LIFE && $saved['stamp'] > (float) get_transient( self::CHANGED ) ) {
			$this->stamp = (float) $saved['stamp'];
			$this->pages = $saved['pages'];
			return;
		}
		$locked = self::lock();
		if ( ! $locked && $good ) {
			$this->stamp = (float) $saved['stamp'];
			$this->pages = $saved['pages'];
			return;
		}
		$this->stamp = microtime( true );
		$this->pages = array();
		foreach ( $this->sources as $slug => $source ) {
			$this->pages[ $slug ] = $this->build( $source );
		}
		set_transient(
			self::CACHE,
			array(
				'key'   => $key,
				'stamp' => $this->stamp,
				'pages' => $this->pages,
			),
			DAY_IN_SECONDS
		);
		if ( $locked ) {
			self::unlock();
		}
	}

	/**
	 * Takes the lock, or the one left by a request that did not end. Goes straight
	 * to the database, because add_option() lets two requests pass together.
	 *
	 * @return bool
	 */
	private static function lock() {
		global $wpdb;
		// Requests that arrive together may end in a deadlock: the one the database refuses does not have the lock.
		$hide = $wpdb->suppress_errors();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock.
		$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK, time() ) );
		if ( 0 === $done ) {
			$since = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
			if ( null !== $since && (int) $since < time() - MINUTE_IN_SECONDS ) {
				$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", time(), self::LOCK, $since ) );
			}
		}
		// phpcs:enable
		$wpdb->suppress_errors( $hide );
		return 1 === (int) $done;
	}

	/**
	 * Releases the lock.
	 *
	 * @return void
	 */
	private static function unlock() {
		global $wpdb;
		$hide = $wpdb->suppress_errors();
		for ( $try = 0; $try < 3; $try++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock.
			if ( false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ) ) {
				break;
			}
		}
		$wpdb->suppress_errors( $hide );
	}

	/**
	 * Pages of a source.
	 *
	 * @param array{kind:string, name:string, option:string, old:string, label:string} $source Source.
	 * @return array{pages:int, items:array<int, int>, times:array<int, int>}
	 */
	private function build( array $source ) {
		$total = Content::total( $source, $this->stamp );
		$built = array(
			'pages' => (int) ceil( $total / Content::PER_PAGE ),
			'items' => array(),
			'times' => array(),
		);
		$out   = Content::posts_out( $source );
		for ( $offset = 0; $offset < $total; $offset += self::BLOCK ) {
			foreach ( Content::slice( $source, $offset, self::BLOCK, $this->stamp, $out ) as $item ) {
				$page                    = intdiv( $item['position'], Content::PER_PAGE ) + 1;
				$built['items'][ $page ] = ( isset( $built['items'][ $page ] ) ? $built['items'][ $page ] : 0 ) + 1;
				$built['times'][ $page ] = max( isset( $built['times'][ $page ] ) ? $built['times'][ $page ] : 0, $item['time'] );
			}
		}
		if ( 'post' === $source['kind'] && 'page' === $source['name'] && Content::home_lists_posts() ) {
			$built['pages']    = max( 1, $built['pages'] );
			$built['items'][1] = ( isset( $built['items'][1] ) ? $built['items'][1] : 0 ) + 1;
			$built['times'][1] = max( isset( $built['times'][1] ) ? $built['times'][1] : 0, Content::last( 'post' ) );
		}
		if ( 'news' === $source['kind'] ) {
			$built['pages'] = max( 1, $built['pages'] ); // A news sitemap may be empty between two posts.
		}
		return $built;
	}

	/**
	 * Source and page of a name used in an address.
	 *
	 * @param string $name Name, with or without page.
	 * @return array{source:array{kind:string, name:string, option:string, old:string, label:string}, slug:string, page:int, stamp:float}|null
	 */
	public function resolve( $name ) {
		if ( isset( $this->sources[ $name ] ) ) {
			// Before 2.7.0 the last digit was always the page: an address that worked keeps its content.
			$found = ctype_digit( substr( $name, -1 ) ) ? $this->target( substr( $name, 0, -1 ), substr( $name, -1 ) ) : null;
			return $found ? $found : $this->target( $name, 1 );
		}
		$size = strlen( $name );
		for ( $cut = 1; $cut < $size; $cut++ ) {
			$digits = substr( $name, -$cut );
			if ( ! ctype_digit( $digits ) ) {
				break;
			}
			$found = $this->target( substr( $name, 0, -$cut ), $digits );
			if ( $found ) {
				return $found;
			}
		}
		return preg_match( '/^(.+)-(\d{1,9})$/', $name, $match ) ? $this->target( $match[1], $match[2] ) : null;
	}

	/**
	 * A page of a source, if it exists.
	 *
	 * @param string     $slug Source.
	 * @param int|string $page Page.
	 * @return array{source:array{kind:string, name:string, option:string, old:string, label:string}, slug:string, page:int, stamp:float}|null
	 */
	public function target( $slug, $page ) {
		$page = strlen( (string) $page ) > 9 ? 0 : (int) $page;
		if ( $page < 1 || ! isset( $this->sources[ $slug ] ) || $page > $this->pages[ $slug ]['pages'] ) {
			return null;
		}
		return array(
			'source' => $this->sources[ $slug ],
			'slug'   => $slug,
			'page'   => $page,
			'stamp'  => $this->stamp,
		);
	}

	/**
	 * Entries of the index: pages that have items.
	 *
	 * @return array<int, array{loc:string, time:int}>
	 */
	public function index() {
		$list = array();
		foreach ( $this->pages as $slug => $built ) {
			for ( $page = 1; $page <= $built['pages']; $page++ ) {
				if ( ! empty( $built['items'][ $page ] ) ) {
					$list[] = array(
						'loc'  => $this->address( (string) $slug, $page, $built['pages'] ),
						'time' => $built['times'][ $page ],
					);
				}
			}
		}
		return $list;
	}

	/**
	 * Address of a page.
	 *
	 * @param string $slug  Source.
	 * @param int    $page  Page.
	 * @param int    $pages Number of pages.
	 * @return string
	 */
	private function address( $slug, $page, $pages ) {
		if ( ! get_option( 'permalink_structure' ) ) {
			return add_query_arg(
				array(
					'faciro_sitemap'      => $slug,
					'faciro_sitemap_page' => $page,
				),
				home_url( '/' )
			);
		}
		$name  = $pages > 1 ? $slug . $page : $slug;
		$found = $this->resolve( $name );
		if ( ! $found || $found['slug'] !== $slug || $found['page'] !== $page ) {
			$name = $slug . '-' . $page; // The short name belongs to another source.
		}
		return home_url( '/sitemap-' . $name . '.xml' );
	}
}
