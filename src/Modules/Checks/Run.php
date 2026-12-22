<?php
/**
 * The reading of the pages, in the queue.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One page in each step, with a limit by minute. It stops by itself when the site answers with errors or slowly.
 */
class Run {

	const JOB        = 'page_checks';
	const SCOPES     = array( 'sample', 'changed', 'all' );
	const PER_MINUTE = 30;
	const SLOW       = 5;
	const TIRED      = 10;

	/**
	 * Puts a reading in the queue. There is only one at a time.
	 *
	 * @param string $scope   One of SCOPES.
	 * @param int    $user_id User.
	 * @return int|\WP_Error Task.
	 */
	public static function start( $scope, $user_id ) {
		if ( ! in_array( $scope, self::SCOPES, true ) ) {
			return new \WP_Error( 'faciro_invalid_value', __( 'Use sample, changed or all.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		$open = self::open();
		if ( $open ) {
			$job = Store::find( $open );
			return $job && isset( $job['args']['scope'] ) && $scope !== $job['args']['scope'] ? new \WP_Error( 'faciro_busy', __( 'Another reading of the pages is running. Wait for it to end, or cancel it.', 'facilitated-routines' ), array( 'status' => 409 ) ) : $open;
		}
		return Runner::enqueue( self::JOB, array( 'scope' => $scope ), $user_id );
	}

	/**
	 * The reading in course, if there is one.
	 *
	 * @return int
	 */
	public static function open() {
		$found = Store::search(
			array(
				'type'     => self::JOB,
				'status'   => Store::OPEN,
				'per_page' => 1,
			)
		);
		return $found['items'] ? (int) $found['items'][0]['id'] : 0;
	}

	/**
	 * How many pages a reading would open.
	 *
	 * @param string $scope One of SCOPES.
	 * @return int
	 */
	public static function size( $scope ) {
		if ( 'sample' === $scope ) {
			return count( Targets::sample() );
		}
		$changed = 'changed' === $scope;
		return count( Targets::fixed() ) + Targets::count( 'post', $changed ) + Targets::count( 'term', $changed );
	}

	/**
	 * Does a step.
	 *
	 * @param array<string, mixed> $job Job.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function step( array $job ) {
		$state = $job['state'];
		$scope = isset( $job['args']['scope'] ) && in_array( $job['args']['scope'], self::SCOPES, true ) ? $job['args']['scope'] : 'sample';
		$run   = (int) $job['id'];
		if ( ! isset( $state['phase'] ) ) {
			return self::begin( $state, $scope, $run );
		}
		if ( 'compare' === $state['phase'] ) {
			return self::compare( $state, $scope, $run );
		}
		$item = self::next( $state, $scope );
		if ( null === $item ) {
			$state['phase'] = 'compare';
			$state['code']  = array_keys( Catalog::COMPARED )[0];
			$state['after'] = '';
			return array( 'state' => $state );
		}
		$done   = (int) $job['done'];
		$errors = (int) $job['errors'];
		$about  = Targets::describe( $item );
		if ( null !== $about ) {
			$error = self::read( $about, $state, $run );
			if ( '' !== $error ) {
				++$errors;
			}
			if ( $state['tired'] >= self::TIRED ) {
				return new \WP_Error( 'faciro_unreachable', __( 'The site is answering with errors or slowly, so the reading stopped. What was already read is kept: read again later, choosing what changed.', 'facilitated-routines' ) );
			}
		}
		++$done;
		return array(
			'state'  => $state,
			'done'   => $done,
			'total'  => max( $done, (int) $job['total'] ),
			'errors' => $errors,
		);
	}

	/**
	 * Reads and judges one page now, without keeping anything.
	 *
	 * @param string $url Address, already accepted by Pages.
	 * @return array{page: array<string, mixed>, found: array<string, string>}
	 */
	public static function one( $url ) {
		$robots = RobotsTxt::fetch();
		$id     = url_to_postid( $url );
		$home   = PageReader::bare( $url ) === PageReader::bare( home_url( '/' ) );
		$page   = PageReader::read( $url ) + array(
			'kind'      => $home ? 'home' : ( $id ? 'post' : 'other' ),
			'object_id' => $home ? 0 : $id,
			'singular'  => $id && ! $home,
			'archive'   => ! $id && ! $home,
		);
		$rules  = new Rules( new Probe(), null === $robots['rules'] ? null : new RobotsTxt( $robots['rules'] ), (bool) get_option( 'blog_public' ) );
		$found  = $rules->run( $page );
		if ( ! get_option( 'blog_public' ) ) {
			$found = array( 'I02' => 'blog_public = 0' ) + $found;
		}
		return array(
			'page'  => $page,
			'found' => $found,
		);
	}

	/**
	 * The first step: what is of the whole site, and how many pages there are.
	 *
	 * @param array<string, mixed> $state State.
	 * @param string               $scope Scope.
	 * @param int                  $run   Task.
	 * @return array<string, mixed>
	 */
	private static function begin( array $state, $scope, $run ) {
		$open = Store::search(
			array(
				'type'   => self::JOB,
				'status' => Store::OPEN,
			)
		);
		foreach ( $open['items'] as $other ) {
			if ( (int) $other['id'] < $run ) {
				// The schedule and a person may ask at the same time: one reading is enough, and the first one stays.
				return array(
					'state'  => array( 'other' => (int) $other['id'] ),
					'status' => 'done',
				);
			}
		}
		$robots = RobotsTxt::fetch();
		$public = (bool) get_option( 'blog_public' );
		$page   = Records::page(
			array(
				'kind'       => 'site',
				'object_id'  => 0,
				'url'        => home_url( '/' ),
				'status'     => $robots['status'],
				'error'      => null === $robots['rules'] ? 'robots' : '',
				'facts'      => null,
				'changed_at' => '',
			),
			$run
		);
		Records::findings( $page, $public ? array() : array( 'I02' => 'blog_public = 0' ), $run );
		$state += array(
			'phase'  => 'read',
			'robots' => $robots['rules'],
			'items'  => 'sample' === $scope ? Targets::sample() : Targets::fixed(),
			'at'     => 0,
			'kind'   => 'post',
			'before' => 0,
			'next'   => 0,
			'tired'  => 0,
			'seen'   => array(),
		);
		return array(
			'state' => $state,
			'total' => self::size( $scope ),
		);
	}

	/**
	 * The next page, moving the state forward.
	 *
	 * @param array<string, mixed> $state State, changed here.
	 * @param string               $scope Scope.
	 * @return array{kind: string, object_id: int}|null
	 */
	private static function next( array &$state, $scope ) {
		if ( isset( $state['items'][ $state['at'] ] ) ) {
			return $state['items'][ $state['at']++ ];
		}
		while ( 'sample' !== $scope && '' !== $state['kind'] ) {
			$item = Targets::next( $state['kind'], (int) $state['before'], 'changed' === $scope );
			if ( null !== $item ) {
				$state['before'] = $item['object_id'];
				return $item;
			}
			$state['kind']   = 'post' === $state['kind'] ? 'term' : '';
			$state['before'] = 0;
		}
		return null;
	}

	/**
	 * Reads a page and keeps what was found.
	 *
	 * @param array<string, mixed> $about Page of Targets::describe().
	 * @param array<string, mixed> $state State, changed here.
	 * @param int                  $run   Task.
	 * @return string Reason, when it was not read.
	 */
	private static function read( array $about, array &$state, $run ) {
		if ( $about['foreign'] ) {
			// Some sites have a domain for each language, and only the one of the panel is opened.
			$about += array(
				'status' => 0,
				'error'  => 'foreign',
				'facts'  => null,
			);
			Records::page( $about, $run );
			return 'foreign';
		}
		self::wait( (float) $state['next'] );
		$start         = microtime( true );
		$state['next'] = $start + 60 / self::per_minute();
		$page          = PageReader::read( $about['url'] ) + $about;
		$slow          = microtime( true ) - $start > self::SLOW;
		if ( in_array( $page['error'], array( 'connection', 'timeout' ), true ) || 429 === $page['status'] || $page['status'] >= 500 || $slow ) {
			$state['tired'] += 2;
		} elseif ( 'refused' === $page['error'] ) {
			++$state['tired'];
		} else {
			$state['tired'] = 0;
		}
		$found = array();
		$probe = new Probe( $state['seen'] );
		$rules = new Rules( $probe, null === $state['robots'] ? null : new RobotsTxt( $state['robots'] ), (bool) get_option( 'blog_public' ) );
		if ( '' === $page['error'] ) {
			try {
				$found = $rules->run( $page );
			} catch ( \Throwable $error ) {
				// One page never stops the others, and is not said to be good.
				$page['error'] = 'failed';
				$page['facts'] = null;
			}
		}
		$state['seen'] = $probe->seen();
		$id            = Records::page( $page, $run );
		if ( '' === $page['error'] ) {
			Records::findings( $id, $found, $run, $rules->unknown() );
		}
		return $page['error'];
	}

	/**
	 * Compares the pages with each other, and ends.
	 *
	 * @param array<string, mixed> $state State.
	 * @param string               $scope Scope.
	 * @param int                  $run   Task.
	 * @return array<string, mixed>
	 */
	private static function compare( array $state, $scope, $run ) {
		if ( ! isset( $state['swept'] ) ) {
			// What left the site cannot be the page with the same title.
			Records::sweep( $run, 'all' === $scope );
			$state['swept'] = true;
			return array( 'state' => $state );
		}
		$state['after'] = Records::compare( $state['code'], $state['after'], $run );
		if ( '' === $state['after'] ) {
			$codes = array_keys( Catalog::COMPARED );
			$index = (int) array_search( $state['code'], $codes, true ) + 1;
			if ( ! isset( $codes[ $index ] ) ) {
				return array(
					'state'  => array( 'saved' => true ),
					'status' => 'done',
				);
			}
			$state['code'] = $codes[ $index ];
		}
		return array( 'state' => $state );
	}

	/**
	 * Waits until the next page may be opened.
	 *
	 * @param float $until Moment.
	 * @return void
	 */
	private static function wait( $until ) {
		$left = min( 60, $until - microtime( true ) );
		if ( $left > 0 ) {
			usleep( (int) ( $left * 1000000 ) );
		}
	}

	/**
	 * Pages opened in each minute.
	 *
	 * @return int
	 */
	private static function per_minute() {
		/**
		 * Filters how many pages of the site are opened in each minute, from 4 to 600.
		 *
		 * @since 2.9.0
		 *
		 * @param int $pages Pages.
		 */
		$pages = apply_filters( 'faciro_checks_per_minute', self::PER_MINUTE );
		return is_numeric( $pages ) ? max( 4, min( 600, (int) $pages ) ) : self::PER_MINUTE;
	}
}
