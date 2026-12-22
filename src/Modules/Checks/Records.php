<?php
/**
 * Pages read and what was found in them.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A finding is open, ignored or resolved. An ignored one comes back when its proof changes.
 */
class Records {

	const STATES = array( 'open', 'ignored', 'resolved' );
	const DAYS   = 90;

	/**
	 * Keeps a page that was read, or that could not be.
	 *
	 * @param array<string, mixed> $page Page: kind, object_id, url, status, error, facts and changed_at.
	 * @param int                  $run  Task.
	 * @return int Id of the page.
	 */
	public static function page( array $page, $run ) {
		global $wpdb;
		$table  = Tables::name( 'pages' );
		$facts  = is_array( $page['facts'] ) ? $page['facts'] : null;
		$values = array(
			'url'        => $page['url'],
			'status'     => $page['status'],
			'error'      => $page['error'],
			'title_hash' => '',
			'about_hash' => '',
			'changed_at' => '' === $page['changed_at'] ? null : $page['changed_at'],
			'read_at'    => gmdate( 'Y-m-d H:i:s' ),
			'run'        => $run,
		);
		if ( '' !== $page['error'] ) {
			// What was known of a page that did not open now goes on being what is known.
			unset( $values['title_hash'], $values['about_hash'] );
		}
		// Only pages that ask to be in the results, at their own address, compete with each other.
		if ( $facts && ! Directives::saying( $facts['robots'], 'noindex' ) && ( ! $facts['canonicals'] || PageReader::bare( $facts['canonicals'][0] ) === PageReader::bare( $page['url'] ) ) ) {
			$values['title_hash'] = self::hash( (string) $facts['title'] );
			$values['about_hash'] = self::hash( (string) $facts['description'] );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s AND object_id = %d', $table, $page['kind'], $page['object_id'] ) );
		if ( $id ) {
			$wpdb->update( $table, $values, array( 'id' => $id ) );
			return $id;
		}
		$values['kind']      = $page['kind'];
		$values['object_id'] = $page['object_id'];
		$wpdb->insert( $table, $values );
		// phpcs:enable
		return (int) $wpdb->insert_id;
	}

	/**
	 * Keeps what was found in a page, and marks as resolved what is no longer there.
	 *
	 * @param int                   $page_id Page.
	 * @param array<string, string> $found   Proof of each code.
	 * @param int                   $run     Task.
	 * @param string[]              $unknown Codes that could not be decided, which stay as they are.
	 * @return void
	 */
	public static function findings( $page_id, array $found, $run, array $unknown = array() ) {
		global $wpdb;
		$known = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, code, state, print FROM %i WHERE page_id = %d', Tables::name( 'findings' ), $page_id ), ARRAY_A ) as $row ) {
			$known[ $row['code'] ] = $row;
		}
		foreach ( $found as $code => $proof ) {
			self::keep( $page_id, (string) $code, $proof, $proof, $run, isset( $known[ $code ] ) ? $known[ $code ] : null );
		}
		foreach ( $known as $code => $row ) {
			if ( ! isset( $found[ $code ] ) && ! isset( Catalog::COMPARED[ $code ] ) && 'resolved' !== $row['state'] && ! in_array( (string) $code, $unknown, true ) ) {
				self::resolve( (int) $row['id'] );
			}
		}
	}

	/**
	 * Compares the titles or the descriptions of the pages, some at a time.
	 *
	 * @param string $code  Code of Catalog::COMPARED.
	 * @param string $after Last one compared: fingerprint and page. Empty to start.
	 * @param int    $run   Task.
	 * @return string The last one compared now; an empty string when it ended.
	 */
	public static function compare( $code, $after, $run ) {
		global $wpdb;
		$column = Catalog::COMPARED[ $code ];
		$pages  = Tables::name( 'pages' );
		$table  = Tables::name( 'findings' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Tables of the plugin.
		list( $hash, $last ) = '' === $after ? array( '', 0 ) : explode( ':', $after );
		$rows                = array();
		$select              = 'SELECT p.id, p.url, f.id AS finding, f.state, f.print FROM %i AS p LEFT JOIN %i AS f ON f.page_id = p.id AND f.code = %s WHERE p.%i = %s AND p.id > %d ORDER BY p.id LIMIT 200';
		if ( '' !== $hash ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed text, just above.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $select, $pages, $table, $code, $column, $hash, $last ), ARRAY_A );
		}
		if ( ! $rows ) {
			$hash = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i > %s GROUP BY %i HAVING COUNT(*) > 1 ORDER BY %i LIMIT 1', $column, $pages, $column, $hash, $column, $column ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed text, just above.
			$rows = '' === $hash ? array() : (array) $wpdb->get_results( $wpdb->prepare( $select, $pages, $table, $code, $column, $hash, 0 ), ARRAY_A );
		}
		if ( $rows ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %s', $pages, $column, $hash ) );
			$first = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, url FROM %i WHERE %i = %s ORDER BY id LIMIT 4', $pages, $column, $hash ), ARRAY_A );
			foreach ( $rows as $row ) {
				$others = array();
				foreach ( $first as $other ) {
					if ( $other['id'] !== $row['id'] && count( $others ) < 3 ) {
						$others[] = $other['url'];
					}
				}
				self::keep(
					(int) $row['id'],
					$code,
					implode( ' | ', $others ) . ( $total > 4 ? ' | +' . ( $total - 4 ) : '' ),
					$hash,
					$run,
					$row['finding'] ? array(
						'id'    => $row['finding'],
						'state' => $row['state'],
						'print' => $row['print'],
					) : null
				);
				$last = $row['id'];
			}
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'resolved', last_at = %s, ignored_by = 0, ignored_at = NULL WHERE code = %s AND run <> %d AND state <> 'resolved'", $table, gmdate( 'Y-m-d H:i:s' ), $code, $run ) );
			return '';
		}
		// phpcs:enable
		return $hash . ':' . $last;
	}

	/**
	 * Takes out what is no longer in the site, and what was resolved long ago.
	 *
	 * @param int  $run   Task.
	 * @param bool $whole Whether the task read the whole site: what it did not find does not exist.
	 * @return void
	 */
	public static function sweep( $run, $whole ) {
		global $wpdb;
		$pages = Tables::name( 'pages' );
		$table = Tables::name( 'findings' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Tables of the plugin.
		$wpdb->query( $wpdb->prepare( "DELETE p FROM %i AS p LEFT JOIN %i AS o ON o.ID = p.object_id WHERE p.kind = 'post' AND ( o.ID IS NULL OR o.post_status <> 'publish' OR o.post_password <> '' )", $pages, $wpdb->posts ) );
		$wpdb->query( $wpdb->prepare( "DELETE p FROM %i AS p LEFT JOIN %i AS o ON o.term_taxonomy_id = p.object_id WHERE p.kind = 'term' AND ( o.term_taxonomy_id IS NULL OR o.count < 1 )", $pages, $wpdb->term_taxonomy ) );
		if ( $whole ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE run <> %d', $pages, $run ) );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE f FROM %i AS f LEFT JOIN %i AS p ON p.id = f.page_id WHERE p.id IS NULL', $table, $pages ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE state = 'resolved' AND last_at < %s", $table, gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}

	/**
	 * Ignores a finding, or takes it back.
	 *
	 * @param int  $id      Finding.
	 * @param bool $ignore  Whether to ignore.
	 * @param int  $user_id User.
	 * @return true|\WP_Error
	 */
	public static function ignore( $id, $ignore, $user_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$done = $wpdb->update(
			Tables::name( 'findings' ),
			array(
				'state'      => $ignore ? 'ignored' : 'open',
				'ignored_by' => $ignore ? $user_id : 0,
				'ignored_at' => $ignore ? gmdate( 'Y-m-d H:i:s' ) : null,
			),
			array(
				'id'    => $id,
				'state' => $ignore ? 'open' : 'ignored',
			)
		);
		return $done ? true : new \WP_Error( 'faciro_not_found', __( 'This finding does not exist, or its state already changed.', 'facilitated-routines' ), array( 'status' => 404 ) );
	}

	/**
	 * Findings, the most serious first.
	 *
	 * @param array{state?: string, level?: string, code?: string, page?: int, per_page?: int} $args Filters.
	 * @return array{total: int, items: array<int, array<string, mixed>>}
	 */
	public static function search( array $args = array() ) {
		global $wpdb;
		$out = array(
			'total' => 0,
			'items' => array(),
		);
		if ( ! Tables::is_ready() ) {
			return $out;
		}
		$per_page = max( 1, min( 100, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
		$offset   = ( max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * $per_page;
		$from     = self::from( empty( $args['state'] ) ? 'open' : $args['state'] );
		foreach ( array( 'level', 'code' ) as $column ) {
			if ( ! empty( $args[ $column ] ) ) {
				$from .= $wpdb->prepare( ' AND f.%i = %s', $column, $args[ $column ] );
			}
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $from is prepared above.
		$out['total'] = (int) $wpdb->get_var( "SELECT COUNT(*) $from" );
		$rows         = (array) $wpdb->get_results( "SELECT f.id, f.code, f.level, f.state, f.proof, f.first_at, f.last_at, f.ignored_at, f.ignored_by, p.url, p.kind, p.object_id $from ORDER BY FIELD( f.level, 'blocks', 'conflict', 'review' ), f.code, f.id " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, $offset ), ARRAY_A );
		// phpcs:enable
		foreach ( $rows as $row ) {
			foreach ( array( 'id', 'object_id', 'ignored_by' ) as $number ) {
				$row[ $number ] = (int) $row[ $number ];
			}
			$out['items'][] = $row;
		}
		return $out;
	}

	/**
	 * Numbers of the last readings.
	 *
	 * @return array{pages: int, unread: int, levels: array<string, int>, codes: array<string, int>, ignored: int, last: string}
	 */
	public static function summary() {
		global $wpdb;
		$out = array(
			'pages'   => 0,
			'unread'  => 0,
			'levels'  => array_fill_keys( Catalog::LEVELS, 0 ),
			'codes'   => array(),
			'ignored' => 0,
			'last'    => '',
		);
		if ( ! Tables::is_ready() ) {
			return $out;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tables of the plugin; from() prepares.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM( kind <> 'site' ) AS pages, SUM( error <> '' ) AS unread, MAX( read_at ) AS last FROM %i", Tables::name( 'pages' ) ), ARRAY_A );
		if ( is_array( $row ) && $row['last'] ) {
			$out['pages']  = (int) $row['pages'];
			$out['unread'] = (int) $row['unread'];
			$out['last']   = gmdate( 'c', (int) strtotime( $row['last'] . ' UTC' ) );
		}
		$order = array();
		foreach ( (array) $wpdb->get_results( 'SELECT f.code, f.level, COUNT(*) AS found ' . self::from( 'open' ) . ' GROUP BY f.code, f.level', ARRAY_A ) as $row ) {
			$out['codes'][ $row['code'] ] = (int) $row['found'];
			$order[ $row['code'] ]        = (int) array_search( $row['level'], Catalog::LEVELS, true ) . $row['code'];
			if ( isset( $out['levels'][ $row['level'] ] ) ) {
				$out['levels'][ $row['level'] ] += (int) $row['found'];
			}
		}
		$out['ignored'] = (int) $wpdb->get_var( 'SELECT COUNT(*) ' . self::from( 'ignored' ) );
		// phpcs:enable
		// What blocks a page comes first.
		uksort(
			$out['codes'],
			function ( $one, $other ) use ( $order ) {
				return strcmp( $order[ $one ], $order[ $other ] );
			}
		);
		return $out;
	}

	/**
	 * Pages that could not be read.
	 *
	 * @param int $limit Pages.
	 * @return array<int, array{url: string, status: int, error: string}>
	 */
	public static function unread( $limit = 50 ) {
		global $wpdb;
		$out = array();
		if ( ! Tables::is_ready() ) {
			return $out;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, status, error FROM %i WHERE error <> '' ORDER BY id LIMIT %d", Tables::name( 'pages' ), $limit ), ARRAY_A ) as $row ) {
			$out[] = array(
				'url'    => (string) $row['url'],
				'status' => (int) $row['status'],
				'error'  => (string) $row['error'],
			);
		}
		return $out;
	}

	/**
	 * FROM and WHERE of the findings in a state. What left the site since the last reading is not listed.
	 *
	 * @param string $state State.
	 * @return string
	 */
	private static function from( $state ) {
		global $wpdb;
		return $wpdb->prepare( "FROM %i AS f INNER JOIN %i AS p ON p.id = f.page_id WHERE f.state = %s AND ( p.kind <> 'post' OR EXISTS ( SELECT 1 FROM %i AS o WHERE o.ID = p.object_id AND o.post_status = 'publish' AND o.post_password = '' ) )", Tables::name( 'findings' ), Tables::name( 'pages' ), $state, $wpdb->posts );
	}

	/**
	 * Keeps a finding.
	 *
	 * @param int                       $page_id Page.
	 * @param string                    $code    Code.
	 * @param string                    $proof   Proof.
	 * @param string                    $basis   What makes the proof another one.
	 * @param int                       $run     Task.
	 * @param array<string, mixed>|null $known   Row that exists.
	 * @return void
	 */
	private static function keep( $page_id, $code, $proof, $basis, $run, $known ) {
		global $wpdb;
		$now    = gmdate( 'Y-m-d H:i:s' );
		$more   = isset( Catalog::CODES[ $code ] ) ? array() : Catalog::more();
		$level  = isset( Catalog::CODES[ $code ] ) ? Catalog::CODES[ $code ][0] : ( isset( $more[ $code ] ) ? $more[ $code ]['level'] : Catalog::REVIEW );
		$values = array(
			'level'   => $level,
			// Old databases do not keep every character, and would refuse the whole line.
			'proof'   => (string) $wpdb->strip_invalid_text_for_column( Tables::name( 'findings' ), 'proof', PageReader::text( $proof, 1000 ) ),
			'print'   => sha1( $basis ),
			'last_at' => $now,
			'run'     => $run,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		if ( $known ) {
			if ( 'resolved' === $known['state'] || ( 'ignored' === $known['state'] && $known['print'] !== $values['print'] ) ) {
				$values['state']      = 'open';
				$values['ignored_by'] = 0;
				$values['ignored_at'] = null;
			}
			if ( 'resolved' === $known['state'] ) {
				$values['first_at'] = $now;
			}
			$wpdb->update( Tables::name( 'findings' ), $values, array( 'id' => (int) $known['id'] ) );
			return;
		}
		$wpdb->insert(
			Tables::name( 'findings' ),
			$values + array(
				'page_id'  => $page_id,
				'code'     => $code,
				'state'    => 'open',
				'first_at' => $now,
			)
		);
		// phpcs:enable
	}

	/**
	 * Marks a finding as resolved.
	 *
	 * @param int $id Finding.
	 * @return void
	 */
	private static function resolve( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->update(
			Tables::name( 'findings' ),
			array(
				'state'      => 'resolved',
				'last_at'    => gmdate( 'Y-m-d H:i:s' ),
				'ignored_by' => 0,
				'ignored_at' => null,
			),
			array( 'id' => $id )
		);
	}

	/**
	 * Fingerprint of a text, the same whatever the capital letters.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function hash( $text ) {
		return '' === $text ? '' : sha1( function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text ) );
	}
}
