<?php
/**
 * State of the pages before and after an update.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Updates;

use FacilitatedRoutines\Jobs\Runner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A person saves the state, updates, and asks for the comparison. Nothing is requested before that.
 * One state is kept, in an option that is not loaded with the site.
 */
class Check {

	const OPTION = 'faciro_update_check';
	const JOB    = 'page_check';
	const FIELDS = array( 'status', 'type', 'location', 'title', 'noindex', 'canonical' );

	/**
	 * Puts the reading in the queue.
	 *
	 * @param string  $moment  "before" or "after".
	 * @param mixed[] $extra   Addresses asked for, only before.
	 * @param int     $user_id User.
	 * @return int|\WP_Error Job.
	 */
	public static function start( $moment, array $extra, $user_id ) {
		if ( 'before' === $moment ) {
			$urls = Pages::sample( $extra );
			if ( is_wp_error( $urls ) ) {
				return $urls;
			}
			return Runner::enqueue(
				self::JOB,
				array(
					'moment' => 'before',
					'urls'   => $urls,
				),
				$user_id
			);
		}
		$stored = self::stored();
		if ( ! $stored['before'] ) {
			return new \WP_Error( 'faciro_no_before', __( 'There is no state saved before the update. Save it first.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return Runner::enqueue(
			self::JOB,
			array(
				'moment' => 'after',
				'of'     => $stored['before']['mark'],
				'urls'   => array_column( $stored['before']['rows'], 'url' ),
			),
			$user_id
		);
	}

	/**
	 * Reads pages until the time ends.
	 *
	 * @param array<string, mixed> $job      Job.
	 * @param float                $deadline End of the time.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function step( array $job, $deadline ) {
		$urls   = isset( $job['args']['urls'] ) ? array_values( (array) $job['args']['urls'] ) : array();
		$rows   = isset( $job['state']['rows'] ) ? (array) $job['state']['rows'] : array();
		$errors = $job['errors'];
		$total  = count( $urls );
		$done   = count( $rows );
		$lost   = isset( $job['state']['lost'] ) ? (int) $job['state']['lost'] : 0;
		while ( $done < $total ) {
			// The address of the site may have changed since: each one is examined again.
			$url = Pages::own( $urls[ $done ] );
			if ( '' === $url ) {
				$row = array(
					'url'    => (string) $urls[ $done ],
					'cached' => false,
					'error'  => 'connection',
				) + array_fill_keys( self::FIELDS, null );
			} else {
				$row = Reader::read( $url );
			}
			$rows[] = $row;
			++$done;
			if ( '' !== $row['error'] ) {
				++$errors;
			}
			// No answer at all. A refusal is an answer, and may be the difference looked for.
			$lost += in_array( $row['error'], array( 'connection', 'timeout' ), true ) ? 1 : 0;
			if ( $lost === $done && $done >= min( 3, $total ) ) {
				return new \WP_Error( 'faciro_unreachable', __( 'The site could not open its own pages. Nothing was saved.', 'facilitated-routines' ) );
			}
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}
		$values = array(
			'state'  => array(
				'rows' => $rows,
				'lost' => $lost,
			),
			'total'  => $total,
			'done'   => $done,
			'errors' => $errors,
		);
		if ( $done >= $total ) {
			$saved = self::save( $job['args'], $rows, (int) strtotime( $job['created_at'] . ' UTC' ) );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$values['state']  = array( 'saved' => true );
			$values['status'] = 'done';
		}
		return $values;
	}

	/**
	 * Marks that something was updated after the state was saved. Hook of upgrader_process_complete.
	 *
	 * @return void
	 */
	public static function updated() {
		$stored = self::stored();
		if ( $stored['before'] ) {
			$stored['updated'] = time();
			update_option( self::OPTION, $stored, false );
		}
	}

	/**
	 * Whether an update ended and nobody compared since.
	 *
	 * @return bool
	 */
	public static function waiting() {
		$stored = self::stored();
		return $stored['before'] && $stored['updated'] && ( ! $stored['after'] || $stored['after']['at'] <= $stored['updated'] );
	}

	/**
	 * What is known, to show.
	 *
	 * @param bool $versions Whether the versions are shown: they are of who manages the site.
	 * @return array{before: string, after: string, pages: int, differences: array<int, array<string, string>>, unread: string[], cached: string[], versions: array<int, array<string, string>>}
	 */
	public static function result( $versions = false ) {
		$stored = self::stored();
		$before = $stored['before'];
		$after  = $stored['after'];
		$rows   = array_merge( $before ? $before['rows'] : array(), $after ? $after['rows'] : array() );
		$out    = array(
			'before'      => $before ? gmdate( 'c', $before['at'] ) : '',
			'after'       => $after ? gmdate( 'c', $after['at'] ) : '',
			'pages'       => $before ? count( $before['rows'] ) : 0,
			'differences' => $before && $after ? self::compare( $before['rows'], $after['rows'] ) : array(),
			'unread'      => self::marked( $rows, 'error' ),
			'cached'      => self::marked( $rows, 'cached' ),
			'versions'    => array(),
		);
		if ( $versions && $before && $after ) {
			foreach ( array_keys( $before['versions'] + $after['versions'] ) as $name ) {
				$was = isset( $before['versions'][ $name ] ) ? (string) $before['versions'][ $name ] : '';
				$now = isset( $after['versions'][ $name ] ) ? (string) $after['versions'][ $name ] : '';
				if ( $was !== $now ) {
					$out['versions'][] = array(
						'name'   => (string) $name,
						'before' => $was,
						'after'  => $now,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Differences, by address and field. What was not read on one side is not a difference.
	 *
	 * @param array<int, array<string, mixed>> $before Pages before.
	 * @param array<int, array<string, mixed>> $after  Pages after.
	 * @return array<int, array<string, string>>
	 */
	public static function compare( array $before, array $after ) {
		$now = array_column( $after, null, 'url' );
		$out = array();
		foreach ( $before as $row ) {
			$other = isset( $now[ $row['url'] ] ) ? $now[ $row['url'] ] : null;
			if ( ! $other || ! $row['status'] || ! $other['status'] ) {
				continue;
			}
			foreach ( self::FIELDS as $field ) {
				if ( null !== $row[ $field ] && null !== $other[ $field ] && $row[ $field ] !== $other[ $field ] ) {
					$out[] = array(
						'url'    => (string) $row['url'],
						'field'  => $field,
						'before' => self::show( $row[ $field ] ),
						'after'  => self::show( $other[ $field ] ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * The stored row, always with its parts.
	 *
	 * @return array{before: array<string, mixed>|null, after: array<string, mixed>|null, updated: int}
	 */
	public static function stored() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$part   = static function ( $name ) use ( $stored ) {
			$part = isset( $stored[ $name ] ) ? $stored[ $name ] : null;
			return is_array( $part ) && isset( $part['at'], $part['mark'], $part['rows'], $part['versions'] ) && is_array( $part['rows'] ) && is_array( $part['versions'] ) ? $part : null;
		};
		return array(
			'before'  => $part( 'before' ),
			'after'   => $part( 'after' ),
			'updated' => isset( $stored['updated'] ) ? (int) $stored['updated'] : 0,
		);
	}

	/**
	 * Keeps a reading.
	 *
	 * @param array<string, mixed>             $args Arguments of the job.
	 * @param array<int, array<string, mixed>> $rows Pages.
	 * @param int                              $at   When the reading started: what was updated after that was not seen.
	 * @return true|\WP_Error
	 */
	private static function save( array $args, array $rows, $at ) {
		$stored = self::stored();
		$part   = array(
			'at'       => $at,
			'mark'     => wp_generate_uuid4(),
			'rows'     => $rows,
			'versions' => self::versions(),
		);
		if ( 'before' === $args['moment'] ) {
			$stored = array(
				'before'  => $part,
				'after'   => null,
				'updated' => $stored['updated'] > $at ? $stored['updated'] : 0,
			);
		} elseif ( ! $stored['before'] || $stored['before']['mark'] !== $args['of'] ) {
			return new \WP_Error( 'faciro_other_before', __( 'The state before the update was saved again in the meantime. Compare again.', 'facilitated-routines' ) );
		} else {
			$stored['after'] = $part;
		}
		update_option( self::OPTION, $stored, false );
		return true;
	}

	/**
	 * Versions of WordPress, of the theme and of the active plugins.
	 *
	 * @return array<string, string>
	 */
	private static function versions() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		wp_clean_plugins_cache( false );
		$out    = array( 'WordPress' => (string) get_bloginfo( 'version' ) );
		$theme  = wp_get_theme();
		$parent = $theme->parent();
		foreach ( $parent ? array( $theme, $parent ) : array( $theme ) as $one ) {
			$out[ $one->get_stylesheet() ] = (string) $one->get( 'Version' );
		}
		$active = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		$all    = get_plugins();
		foreach ( $active as $file ) {
			if ( is_string( $file ) && isset( $all[ $file ] ) ) {
				$out[ $file ] = (string) $all[ $file ]['Version'];
			}
		}
		return $out;
	}

	/**
	 * Addresses with a mark.
	 *
	 * @param array<int, array<string, mixed>> $rows Pages.
	 * @param string                           $mark "error" or "cached".
	 * @return string[]
	 */
	private static function marked( array $rows, $mark ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row[ $mark ] ) ) {
				$out[] = (string) $row['url'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * A value as text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function show( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? 'noindex' : 'index';
		}
		return is_scalar( $value ) ? (string) $value : '';
	}
}
