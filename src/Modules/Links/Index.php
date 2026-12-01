<?php
/**
 * Local index of links.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which addresses each post has, and which post each internal address is. It only exists after someone
 * asks for it; from then on every save marks what changed and the queue reads it again. No address is
 * requested here.
 */
class Index {

	const OPTION   = 'faciro_links_index';
	const READER   = 1; // Goes into the fingerprint of a post: raise it when what is read changes.
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Whether the update was already asked for in this request.
	 *
	 * @var bool
	 */
	private static $asked = false;

	/**
	 * Post types read.
	 *
	 * @return string[]
	 */
	public static function types() {
		return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
	}

	/**
	 * A list of values for an IN, prepared.
	 *
	 * @param string[] $values Values.
	 * @return string
	 */
	public static function in( array $values ) {
		global $wpdb;
		$parts = array();
		foreach ( $values ? $values : array( '' ) as $value ) {
			$parts[] = $wpdb->prepare( '%s', $value );
		}
		return '(' . implode( ',', $parts ) . ')';
	}

	/**
	 * Whether the index was already built.
	 *
	 * @return bool
	 */
	public static function is_built() {
		return (int) get_option( self::OPTION, 0 ) > 0;
	}

	/**
	 * Whether changes are to be followed: from the moment the first build starts.
	 *
	 * @return bool
	 */
	private static function is_on() {
		return false !== get_option( self::OPTION, false ) && Tables::is_ready();
	}

	/**
	 * Hook of save_post.
	 *
	 * @param mixed $id   Post.
	 * @param mixed $post Post.
	 * @return void
	 */
	public static function saved( $id, $post ) {
		if ( ! $post instanceof \WP_Post || ! self::is_on() || ! in_array( $post->post_type, self::types(), true ) ) {
			return;
		}
		if ( in_array( $post->post_status, self::STATUSES, true ) ) {
			self::mark( (int) $id );
		} else {
			self::forget( (int) $id );
		}
	}

	/**
	 * Hook of deleted_post.
	 *
	 * @param mixed $id Post.
	 * @return void
	 */
	public static function deleted( $id ) {
		if ( self::is_on() ) {
			self::forget( (int) $id );
			self::target_changed( (int) $id, '' );
		}
	}

	/**
	 * Hook of transition_post_status.
	 *
	 * @param mixed $after  New status.
	 * @param mixed $before Previous status.
	 * @param mixed $post   Post.
	 * @return void
	 */
	public static function moved( $after, $before, $post ) {
		if ( $after === $before || ( 'publish' !== $after && 'publish' !== $before ) || ! $post instanceof \WP_Post || ! self::is_on() || ! in_array( $post->post_type, self::types(), true ) ) {
			return;
		}
		self::target_changed( $post->ID, 'publish' === $after ? (string) get_permalink( $post ) : '' );
	}

	/**
	 * Hook of post_updated: the address of a published post may have changed.
	 *
	 * @param mixed $id     Post.
	 * @param mixed $after  Post.
	 * @param mixed $before Post before.
	 * @return void
	 */
	public static function updated( $id, $after, $before ) {
		if ( ! $after instanceof \WP_Post || ! $before instanceof \WP_Post || 'publish' !== $after->post_status ) {
			return;
		}
		if ( $after->post_name === $before->post_name && $after->post_parent === $before->post_parent && $after->post_date === $before->post_date && $after->post_type === $before->post_type && $after->post_author === $before->post_author ) {
			return;
		}
		if ( ! self::is_on() || ! in_array( $after->post_type, self::types(), true ) ) {
			return;
		}
		if ( is_post_type_hierarchical( $after->post_type ) ) {
			self::addresses_changed(); // The addresses of what is below it change too.
			return;
		}
		self::target_changed( (int) $id, (string) get_permalink( $after ) );
	}

	/**
	 * Hook of the changes of the featured image.
	 *
	 * @param mixed $id Post.
	 * @return void
	 */
	public static function featured( $id ) {
		$post = self::is_on() ? get_post( (int) $id ) : null;
		if ( $post ) {
			self::saved( $post->ID, $post );
		}
	}

	/**
	 * Hook of the options that change the addresses of the site.
	 *
	 * @return void
	 */
	public static function addresses_changed() {
		global $wpdb;
		if ( self::is_on() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET resolved = 0 WHERE kind = 'internal'", Tables::name( 'links' ) ) );
			self::ask();
		}
	}

	/**
	 * Marks a post to be read again. The mark is a counter: a change made during the reading is not lost.
	 *
	 * @param int $id Post.
	 * @return void
	 */
	private static function mark( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (post_id, print, dirty) VALUES (%d, '', 1) ON DUPLICATE KEY UPDATE dirty = dirty + 1", Tables::name( 'content' ), $id ) );
		self::ask();
	}

	/**
	 * Takes a post out of the index.
	 *
	 * @param int $id Post.
	 * @return void
	 */
	private static function forget( $id ) {
		global $wpdb;
		foreach ( array( 'links', 'content' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$wpdb->delete( Tables::name( $table ), array( 'post_id' => $id ), array( '%d' ) );
		}
	}

	/**
	 * The links to a post have to be identified and checked again.
	 *
	 * @param int    $id  Post.
	 * @param string $url Its new address, if any.
	 * @return void
	 */
	private static function target_changed( $id, $url ) {
		global $wpdb;
		$hash = '' === $url ? '-' : self::page( Url::absolute( $url ) ); // No address has this hash.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET resolved = 0, checked_at = NULL, due_at = 0, state = '', checks = 0, first_failed_at = NULL, failed_at = NULL WHERE kind = 'internal' AND ( target_id = %d OR page_hash = %s )", Tables::name( 'links' ), $id, $hash ) );
		if ( $rows ) {
			self::ask();
		}
	}

	/**
	 * Puts the update in the queue, once, at the end of the request.
	 *
	 * @return void
	 */
	private static function ask() {
		if ( ! self::$asked ) {
			self::$asked = true;
			add_action(
				'shutdown',
				static function () {
					Runner::enqueue( 'links_index', array( 'full' => 0 ), 0 );
				},
				5
			);
		}
	}

	/**
	 * Job "links_index": everything (full) or only what changed.
	 *
	 * @param array<string, mixed> $job      Job.
	 * @param float                $deadline End of the time.
	 * @return array<string, mixed>
	 */
	public static function step( array $job, $deadline ) {
		$state = $job['state'];
		if ( ! isset( $state['phase'] ) ) {
			$state = self::begin( ! empty( $job['args']['full'] ) );
		}
		$state  = self::advance( $state, $deadline );
		$values = array(
			'state' => $state,
			'total' => max( $state['total'], $state['done'] ),
			'done'  => $state['done'],
		);
		if ( 'done' === $state['phase'] ) {
			$values['status'] = 'done';
		}
		return $values;
	}

	/**
	 * State of a reading that starts.
	 *
	 * @param bool $full Whether everything is read.
	 * @return array<string, mixed>
	 */
	public static function begin( $full ) {
		global $wpdb;
		$full = $full || ! self::is_built();
		if ( false === get_option( self::OPTION, false ) ) {
			update_option( self::OPTION, 0, true );
		}
		$total = 0;
		if ( $full ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Lists prepared by in().
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN " . self::in( self::types() ) . ' AND post_status IN ' . self::in( self::STATUSES ) );
		}
		return array(
			'phase'  => $full ? 'posts' : 'dirty',
			'cursor' => 0,
			'steps'  => 0,
			'total'  => $total,
			'done'   => 0,
			'full'   => $full,
		);
	}

	/**
	 * Goes on until the time is over or the reading ends (phase "done").
	 *
	 * @param array<string, mixed> $state    State.
	 * @param float                $deadline End of the time.
	 * @return array<string, mixed>
	 */
	public static function advance( array $state, $deadline ) {
		++$state['steps'];
		do {
			switch ( $state['phase'] ) {
				case 'posts':
					$state = self::some( $state, self::next_posts( (int) $state['cursor'] ), 'gone', $deadline );
					break;
				case 'gone':
					self::clean();
					$state['phase'] = 'dirty';
					break;
				case 'dirty':
					$state = self::some( $state, self::next_dirty(), 'resolve', $deadline );
					break;
				default:
					if ( ! self::resolve() ) {
						if ( $state['full'] ) {
							update_option( self::OPTION, time(), true );
						}
						$state['phase'] = 'done';
					}
			}
		} while ( 'done' !== $state['phase'] && microtime( true ) < $deadline && ! Runner::is_full() );
		return $state;
	}

	/**
	 * Reads some posts.
	 *
	 * @param array<string, mixed> $state    State.
	 * @param int[]                $ids      Posts.
	 * @param string               $next     Phase when there are none.
	 * @param float                $deadline End of the time.
	 * @return array<string, mixed>
	 */
	private static function some( array $state, array $ids, $next, $deadline ) {
		if ( ! $ids ) {
			$state['phase'] = $next;
			return $state;
		}
		_prime_post_caches( $ids, false, true );
		foreach ( $ids as $id ) {
			self::read( $id );
			$state['cursor'] = $id;
			++$state['done'];
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}
		return $state;
	}

	/**
	 * The next posts of a full reading.
	 *
	 * @param int $cursor Last one read.
	 * @return int[]
	 */
	private static function next_posts( $cursor ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Lists prepared by in().
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN " . self::in( self::types() ) . ' AND post_status IN ' . self::in( self::STATUSES ) . $wpdb->prepare( ' AND ID > %d ORDER BY ID LIMIT 50', $cursor ) ) );
	}

	/**
	 * The next posts marked.
	 *
	 * @return int[]
	 */
	private static function next_dirty() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE dirty > 0 ORDER BY post_id LIMIT 50', Tables::name( 'content' ) ) ) );
	}

	/**
	 * Takes out what no longer exists.
	 *
	 * @return void
	 */
	private static function clean() {
		global $wpdb;
		foreach ( array( 'links', 'content' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Lists prepared by in().
			$wpdb->query( $wpdb->prepare( "DELETE t FROM %i t LEFT JOIN {$wpdb->posts} p ON p.ID = t.post_id AND p.post_type IN ", Tables::name( $table ) ) . self::in( self::types() ) . ' AND p.post_status IN ' . self::in( self::STATUSES ) . ' WHERE p.ID IS NULL' );
		}
	}

	/**
	 * Reads one post.
	 *
	 * @param int $id Post.
	 * @return void
	 */
	private static function read( $id ) {
		global $wpdb;
		$table = Tables::name( 'content' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$known = $wpdb->get_row( $wpdb->prepare( 'SELECT print, dirty FROM %i WHERE post_id = %d', $table, $id ) );
		$dirty = $known ? (int) $known->dirty : 0;
		if ( $dirty ) {
			clean_post_cache( $id ); // Another request saved it.
		}
		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, self::types(), true ) || ! in_array( $post->post_status, self::STATUSES, true ) ) {
			self::forget( $id );
			return;
		}
		$base  = (string) get_permalink( $post );
		$image = (int) get_post_thumbnail_id( $post );
		$thumb = $image ? (string) wp_get_attachment_url( $image ) : '';
		$open  = 'publish' === $post->post_status;
		$print = sha1( self::READER . '|' . ( $open ? 1 : 0 ) . '|' . $base . '|' . $thumb . '|' . $post->post_content );
		if ( ! $known || $print !== $known->print ) {
			$read = self::measure( $post->post_content, $base, $open );
			if ( '' !== $thumb ) {
				$read['rows'][] = self::row( $thumb, $base, 'featured' );
			}
			self::store( $id, $read['rows'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (post_id, print, dirty, internal, external, no_title, same_title, no_alt) VALUES (%d, %s, 0, %d, %d, %d, %d, %d) ON DUPLICATE KEY UPDATE print = VALUES(print), internal = VALUES(internal), external = VALUES(external), no_title = VALUES(no_title), same_title = VALUES(same_title), no_alt = VALUES(no_alt)', $table, $id, $print, $read['internal'], $read['external'], $read['no_title'], $read['same_title'], $read['no_alt'] ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET dirty = 0 WHERE post_id = %d AND dirty = %d', $table, $id, $dirty ) );
	}

	/**
	 * Addresses and counts of a content.
	 *
	 * @param string $content Content.
	 * @param string $base    Address of the post.
	 * @param bool   $open    Whether the address is the final one: before it, what depends on it is only counted.
	 * @return array{rows: array<int, array<string, string>>, internal: int, external: int, no_title: int, same_title: int, no_alt: int}
	 */
	private static function measure( $content, $base, $open ) {
		$out    = array(
			'rows'       => array(),
			'internal'   => 0,
			'external'   => 0,
			'no_title'   => 0,
			'same_title' => 0,
			'no_alt'     => 0,
		);
		$tokens = false === strpos( $content, '<' ) ? array() : Markup::tokens( $content );
		foreach ( ContentReader::links_of( $tokens ) as $link ) {
			$kind = 'http' !== Url::kind( $link['url'] ) ? 'invalid' : ( $link['internal'] ? 'internal' : 'external' );

			if ( $open || ! Url::is_path_relative( $link['url'] ) ) {
				$out['rows'][] = self::row( $link['url'], $base, $kind );
			}
			$out['internal'] += 'internal' === $kind ? 1 : 0;
			$out['external'] += 'external' === $kind ? 1 : 0;

			$title = self::lower( (string) $link['title'] );
			if ( '' === $title ) {
				++$out['no_title'];
			} elseif ( self::lower( $link['text'] ) === $title ) {
				++$out['same_title'];
			}
		}
		$images = ContentReader::block_images( $content );
		foreach ( ContentReader::images_of( $tokens ) as $image ) {
			$images         = array_merge( $images, array( $image['src'] ), $image['lazy'] );
			$out['no_alt'] += isset( $tokens[ $image['token'] ]['attributes']['alt'] ) ? 0 : 1;
		}
		foreach ( array_unique( $images ) as $url ) {
			$kind = Url::kind( $url );
			if ( 'special' !== $kind && ( $open || ! Url::is_path_relative( $url ) ) ) {
				$out['rows'][] = self::row( $url, $base, 'http' === $kind ? 'image' : 'invalid' );
			}
		}
		return $out;
	}

	/**
	 * Text to compare: lower case, one space.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * A row.
	 *
	 * @param string $url  Address, as written.
	 * @param string $base Address of the post.
	 * @param string $kind internal, external, image, featured or invalid.
	 * @return array<string, string>
	 */
	private static function row( $url, $base, $kind ) {
		$absolute = Url::absolute( $url, $base );
		$prefix   = in_array( $kind, array( 'image', 'featured' ), true ) ? $kind : 'link';
		return array(
			'url'  => $absolute,
			'hash' => sha1( $prefix . '|' . $absolute ),
			'kind' => $kind,
			'host' => substr( Url::host( $absolute ), 0, 191 ),
		);
	}

	/**
	 * What the addresses of the same page have in common: no scheme, www nor final slash.
	 *
	 * @param string $url Absolute address.
	 * @return string
	 */
	private static function page( $url ) {
		$parts = wp_parse_url( $url );
		$parts = is_array( $parts ) ? $parts : array();
		$path  = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';
		return sha1( Url::bare_host( Url::host( $url ) ) . $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) );
	}

	/**
	 * Stores the addresses of a post. What was already known of an address is kept.
	 *
	 * @param int                               $id   Post.
	 * @param array<int, array<string, string>> $rows Addresses.
	 * @return void
	 */
	private static function store( $id, array $rows ) {
		global $wpdb;
		$table = Tables::name( 'links' );
		$rows  = array_column( $rows, null, 'hash' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$stored = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT url_hash FROM %i WHERE post_id = %d', $table, $id ) );
		foreach ( array_chunk( array_diff( $stored, array_keys( $rows ) ), 200 ) as $gone ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- List prepared by in().
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id = %d AND url_hash IN ', $table, $id ) . self::in( $gone ) );
		}
		foreach ( array_chunk( array_diff_key( $rows, array_flip( $stored ) ), 100 ) as $new ) {
			$known = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- List prepared by in().
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT url_hash, MAX(state) AS state, MAX(checks) AS checks, MAX(first_failed_at) AS first_failed_at, MAX(failed_at) AS failed_at, MAX(checked_at) AS checked_at, MAX(due_at) AS due_at FROM %i WHERE checked_at IS NOT NULL AND url_hash IN ', $table ) . self::in( array_column( $new, 'hash' ) ) . ' GROUP BY url_hash', ARRAY_A ) as $row ) {
				$known[ $row['url_hash'] ] = $row;
			}
			$values = array();
			foreach ( $new as $row ) {
				$old   = isset( $known[ $row['hash'] ] ) ? $known[ $row['hash'] ] : array(
					'state'  => '',
					'checks' => 0,
					'due_at' => 0,
				);
				$value = $wpdb->prepare( '(%d, %s, %s, %s, %s, %s, %d, %s, %d, %d', $id, $row['url'], $row['hash'], $row['kind'], $row['host'], self::page( $row['url'] ), 'internal' === $row['kind'] ? 0 : 1, $old['state'], $old['checks'], $old['due_at'] );
				foreach ( array( 'first_failed_at', 'failed_at', 'checked_at' ) as $date ) {
					$value .= isset( $old[ $date ] ) ? $wpdb->prepare( ', %s', $old[ $date ] ) : ', NULL';
				}
				$values[] = $value . ')';
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values prepared above.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (post_id, url, url_hash, kind, host, page_hash, resolved, state, checks, due_at, first_failed_at, failed_at, checked_at) VALUES ', $table ) . implode( ', ', $values ) );
		}
	}

	/**
	 * Identifies some internal addresses.
	 *
	 * @return bool Whether there may be more.
	 */
	private static function resolve() {
		global $wpdb;
		$table = Tables::name( 'links' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$pages = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT page_hash FROM %i WHERE resolved IN (0, 2) ORDER BY resolved, id LIMIT 100', $table ) ); // By the index of what is missing: grouping the whole table each time does not end in a large site.
		$pages = array_slice( array_values( array_unique( $pages ) ), 0, 20 );
		if ( ! $pages ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- List prepared by in().
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT page_hash, MIN(url) AS url FROM %i WHERE resolved <> 1 AND page_hash IN ', $table ) . self::in( $pages ) . ' GROUP BY page_hash', ARRAY_A );
		foreach ( $rows as $row ) {
			// 2 says it is being done: a change in the meantime puts it back to 0 and the answer is thrown away.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET resolved = 2 WHERE page_hash = %s AND resolved = 0', $table, $row['page_hash'] ) );
			$target = self::target( (string) $row['url'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET target_id = %d, resolved = 1 WHERE page_hash = %s AND resolved = 2', $table, $target, $row['page_hash'] ) );
		}
		return true;
	}

	/**
	 * The post of an internal address, or 0.
	 *
	 * @param string $url Absolute address.
	 * @return int
	 */
	private static function target( $url ) {
		global $wpdb;
		$id = url_to_postid( $url );
		if ( $id ) {
			return get_post( $id ) ? $id : 0;
		}
		// WordPress sends the previous address of a post to the current one.
		$slug = sanitize_title_for_query( wp_basename( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
		if ( '' === $slug ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress asks the same when it redirects.
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = '_wp_old_slug' AND m.meta_value = %s LIMIT 10", $slug ) );
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$post = get_post( $id );
			if ( $post && '' !== $post->post_name ) {
				$now = Url::absolute( (string) get_permalink( $post ) );
				$old = (string) preg_replace( '#/' . preg_quote( $post->post_name, '#' ) . '(/?)$#i', '/' . $slug . '$1', $now );
				if ( $old !== $now && self::page( strtolower( $old ) ) === self::page( strtolower( $url ) ) ) {
					return $id;
				}
			}
		}
		// Visitors do not see it yet, and a link to it is not a broken link.
		$ids = get_posts(
			array(
				'name'           => $slug,
				'post_type'      => self::types(),
				'post_status'    => array_diff( self::STATUSES, array( 'publish' ) ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}
}
