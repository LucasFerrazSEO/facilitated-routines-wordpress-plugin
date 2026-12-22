<?php
/**
 * Command line of the checks of the pages.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Cli;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Checks\Catalog;
use FacilitatedRoutines\Modules\Checks\Records;
use FacilitatedRoutines\Modules\Checks\Run;
use FacilitatedRoutines\Modules\Updates\Pages;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Command "wp faciro checks".
 */
class ChecksCommand {

	/**
	 * Reads the pages, shows what was found, or ignores a finding.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : run, list, page, ignore or reopen.
	 *
	 * [<target>]
	 * : Address of a page of this site (page), or number of a finding (ignore and reopen).
	 *
	 * [--scope=<scope>]
	 * : sample, changed or all. Only for run.
	 *
	 * [--level=<level>]
	 * : blocks, conflict or review. Only for list.
	 *
	 * [--state=<state>]
	 * : open, ignored or resolved. Only for list.
	 *
	 * [--format=<format>]
	 * : table, csv, json, yaml or count. For list and page.
	 *
	 * [--apply]
	 * : Opens the pages (run) or changes the finding (ignore and reopen).
	 *
	 * ## EXAMPLES
	 *
	 *     wp faciro checks run --scope=all --apply --user=admin
	 *     wp faciro checks page https://example.com/contact/ --user=admin
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function run( $args, $options ) {
		$action = isset( $args[0] ) ? (string) $args[0] : '';
		$target = isset( $args[1] ) ? (string) $args[1] : '';
		if ( ! Capabilities::allows( get_current_user_id(), 'list' === $action ? Capabilities::VIEW : Capabilities::RUN ) ) {
			\WP_CLI::error( __( 'Unauthorized. Use --user.', 'facilitated-routines' ) );
		}
		switch ( $action ) {
			case 'run':
				self::read( isset( $options['scope'] ) ? (string) $options['scope'] : 'sample', ! empty( $options['apply'] ) );
				break;
			case 'list':
				self::show( $options );
				break;
			case 'page':
				self::page( $target, $options );
				break;
			case 'ignore':
			case 'reopen':
				if ( empty( $options['apply'] ) ) {
					\WP_CLI::line( __( 'Nothing was changed. Use --apply.', 'facilitated-routines' ) );
					return;
				}
				$done = Records::ignore( (int) $target, 'ignore' === $action, get_current_user_id() );
				if ( is_wp_error( $done ) ) {
					\WP_CLI::error( $done->get_error_message() );
				}
				\WP_CLI::success( __( 'Done.', 'facilitated-routines' ) );
				break;
			default:
				\WP_CLI::error( __( 'Use run, list, page, ignore or reopen.', 'facilitated-routines' ) );
		}
	}

	/**
	 * Reads the pages until the end.
	 *
	 * @param string $scope Scope.
	 * @param bool   $apply Whether to open them.
	 * @return void
	 */
	private static function read( $scope, $apply ) {
		if ( ! in_array( $scope, Run::SCOPES, true ) ) {
			\WP_CLI::error( __( 'Use sample, changed or all.', 'facilitated-routines' ) );
		}
		if ( ! $apply ) {
			$size = Run::size( $scope );
			/* translators: %d: number of pages. */
			\WP_CLI::line( sprintf( _n( '%d page would be opened.', '%d pages would be opened.', $size, 'facilitated-routines' ), $size ) . ' ' . __( 'Nothing was opened. Use --apply.', 'facilitated-routines' ) );
			return;
		}
		$id = Run::start( $scope, get_current_user_id() );
		if ( is_wp_error( $id ) ) {
			\WP_CLI::error( $id->get_error_message() );
			return;
		}
		do {
			$job = Runner::run( $id );
			if ( is_wp_error( $job ) ) {
				\WP_CLI::error( $job->get_error_message() );
				return;
			}
		} while ( in_array( $job['status'], Store::OPEN, true ) );
		if ( 'done' !== $job['status'] ) {
			\WP_CLI::error( isset( $job['state']['error'] ) ? (string) $job['state']['error'] : __( 'The pages could not be read.', 'facilitated-routines' ) );
		}
		$summary = Records::summary();
		foreach ( Catalog::levels() as $level => $name ) {
			\WP_CLI::line( $name . ': ' . $summary['levels'][ $level ] );
		}
		if ( $summary['unread'] ) {
			/* translators: %d: number of pages. */
			\WP_CLI::warning( sprintf( _n( '%d page could not be read.', '%d pages could not be read.', $summary['unread'], 'facilitated-routines' ), $summary['unread'] ) );
		}
		/* translators: %d: number of pages. */
		\WP_CLI::success( sprintf( _n( '%d page read.', '%d pages read.', $job['done'] - $job['errors'], 'facilitated-routines' ), $job['done'] - $job['errors'] ) );
	}

	/**
	 * Lists the findings.
	 *
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	private static function show( array $options ) {
		$args = array( 'per_page' => 100 );
		foreach ( array(
			'state' => Records::STATES,
			'level' => Catalog::LEVELS,
		) as $name => $known ) {
			if ( isset( $options[ $name ] ) && ! in_array( $options[ $name ], $known, true ) ) {
				\WP_CLI::error( '--' . $name . ': ' . implode( ', ', $known ) );
			}
			$args[ $name ] = isset( $options[ $name ] ) ? (string) $options[ $name ] : '';
		}
		$rows = array();
		$page = 1;
		do {
			$found = Records::search( $args + array( 'page' => $page ) );
			foreach ( $found['items'] as $item ) {
				$rows[] = array( 'id' => $item['id'] ) + self::row( $item['code'], $item['proof'], $item['url'], $item['level'] );
			}
			++$page;
			$kept = count( $rows );
		} while ( $found['items'] && $kept < $found['total'] );
		self::format( $options, $rows, array( 'id', 'level', 'code', 'label', 'url', 'proof' ) );
	}

	/**
	 * Reads one page now, without keeping anything.
	 *
	 * @param string               $target  Address.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	private static function page( $target, array $options ) {
		$url = Pages::own( $target );
		if ( '' === $url ) {
			\WP_CLI::error( __( 'Only addresses of pages of this site, outside the panel, are accepted.', 'facilitated-routines' ) );
		}
		$read = Run::one( $url );
		if ( '' !== $read['page']['error'] ) {
			\WP_CLI::error( Catalog::unread( $read['page']['error'], $read['page']['status'] ) );
		}
		$rows = array();
		$more = Catalog::more();
		foreach ( $read['found'] as $code => $proof ) {
			$rows[] = self::row( $code, $proof, $url, isset( Catalog::CODES[ $code ] ) ? Catalog::CODES[ $code ][0] : ( isset( $more[ $code ] ) ? $more[ $code ]['level'] : '' ) );
		}
		self::format( $options, $rows, array( 'level', 'code', 'label', 'proof' ) );
	}

	/**
	 * A line of a list.
	 *
	 * @param string $code  Code.
	 * @param string $proof Proof.
	 * @param string $url   Address.
	 * @param string $level Level.
	 * @return array<string, string>
	 */
	private static function row( $code, $proof, $url, $level ) {
		return array(
			'level' => $level,
			'code'  => $code,
			'label' => Catalog::about( $code )['label'],
			'url'   => $url,
			'proof' => $proof,
		);
	}

	/**
	 * Prints a list.
	 *
	 * @param array<string, mixed>             $options Options.
	 * @param array<int, array<string, mixed>> $rows    Lines.
	 * @param string[]                         $columns Columns.
	 * @return void
	 */
	private static function format( array $options, array $rows, array $columns ) {
		$format = isset( $options['format'] ) && in_array( $options['format'], array( 'table', 'csv', 'json', 'yaml', 'count' ), true ) ? $options['format'] : 'table';
		\WP_CLI\Utils\format_items( $format, $rows, $columns );
	}
}
