<?php
/**
 * Lines of the summary by e-mail.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Digest;

use FacilitatedRoutines\Health\Conflicts;
use FacilitatedRoutines\Modules\Bots\Recorder;
use FacilitatedRoutines\Modules\Traffic\Hits;
use FacilitatedRoutines\Modules\Updates\Check;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only counts: no address, no title and no name leaves the site. What is zero does not appear.
 */
class Summary {

	const MAX_LINES = 30;

	/**
	 * Lines.
	 *
	 * @param int $days Days.
	 * @return string[]
	 */
	public static function lines( $days ) {
		$lines = array_merge( self::errors( $days ), self::visits( $days ), self::own( $days ) );

		/**
		 * Lines of the summary by e-mail, in plain text.
		 *
		 * @since 2.7.0
		 *
		 * @param string[] $lines Lines.
		 * @param int      $days  Days it covers.
		 */
		$more  = apply_filters( 'faciro_digest_lines', $lines, $days );
		$clean = array();
		foreach ( is_array( $more ) ? $more : $lines as $line ) {
			$line = is_string( $line ) ? trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $line ) ) ) : '';
			if ( '' !== $line && count( $clean ) < self::MAX_LINES ) {
				$clean[] = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 300, 'UTF-8' ) : substr( $line, 0, 300 );
			}
		}
		return $clean;
	}

	/**
	 * Pages not found.
	 *
	 * @param int $days Days.
	 * @return string[]
	 */
	private static function errors( $days ) {
		if ( ! (int) get_option( 'faciro_404_monitor_enabled', 0 ) ) {
			return array();
		}
		$count = Hits::paths( Hits::NOT_FOUND, '', $days, 1, 1 )['total'];
		/* translators: %d: number of addresses. */
		return $count ? array( sprintf( _n( '%d address not found (404).', '%d addresses not found (404).', $count, 'facilitated-routines' ), $count ) ) : array();
	}

	/**
	 * Visits related to AI.
	 *
	 * @param int $days Days.
	 * @return string[]
	 */
	private static function visits( $days ) {
		if ( ! (int) get_option( Recorder::OPTION, 0 ) ) {
			return array();
		}
		$bots   = 0;
		$people = 0;
		$lines  = array();
		foreach ( Hits::by_kind( $days ) as $kind => $total ) {
			$bots   += 0 === strpos( $kind, 'k' . Hits::BOT ) ? $total : 0;
			$people += 'k' . Hits::HUMAN === $kind ? $total : 0;
		}
		if ( $bots ) {
			/* translators: %d: number of pages. */
			$lines[] = sprintf( _n( '%d page opened by AI agents.', '%d pages opened by AI agents.', $bots, 'facilitated-routines' ), $bots );
		}
		if ( $people ) {
			/* translators: %d: number of visits. */
			$lines[] = sprintf( _n( '%d visit that came from an AI site.', '%d visits that came from AI sites.', $people, 'facilitated-routines' ), $people );
		}
		return $lines;
	}

	/**
	 * What the plugin did and what waits for a person.
	 *
	 * @param int $days Days.
	 * @return string[]
	 */
	private static function own( $days ) {
		global $wpdb;
		$lines = array();
		if ( Tables::is_ready() ) {
			$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
			$hide  = $wpdb->suppress_errors();
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Tables of the plugin.
			$states = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i WHERE created_at >= %s GROUP BY status', Tables::name( 'journal' ), $since ), OBJECT_K );
			$failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ( 'failed', 'stopped' ) AND updated_at >= %s", Tables::name( 'jobs' ), $since ) );
			// phpcs:enable
			$wpdb->suppress_errors( $hide );
			if ( isset( $states['done'] ) ) {
				/* translators: %d: number of changes. */
				$lines[] = sprintf( _n( '%d change made by the plugin, that can be undone.', '%d changes made by the plugin, that can be undone.', (int) $states['done']->total, 'facilitated-routines' ), (int) $states['done']->total );
			}
			if ( isset( $states['review'] ) ) {
				/* translators: %d: number of changes. */
				$lines[] = sprintf( _n( '%d change was interrupted and waits for review.', '%d changes were interrupted and wait for review.', (int) $states['review']->total, 'facilitated-routines' ), (int) $states['review']->total );
			}
			if ( $failed ) {
				/* translators: %d: number of tasks. */
				$lines[] = sprintf( _n( '%d task of the queue failed.', '%d tasks of the queue failed.', $failed, 'facilitated-routines' ), $failed );
			}
			$entries = Journal::expiring( $days );
			if ( $entries ) {
				/* translators: %d: number of changes. */
				$lines[] = sprintf( _n( '%d change will no longer be possible to undo in the next 7 days.', '%d changes will no longer be possible to undo in the next 7 days.', $entries, 'facilitated-routines' ), $entries );
			}
			$files = '' !== (string) get_option( Quarantine::DIR, '' ) ? Quarantine::expiring() : 0;
			if ( $files ) {
				/* translators: %d: number of files. */
				$lines[] = sprintf( _n( '%d file in quarantine will be deleted in the next 7 days. Restore it if it is still needed.', '%d files in quarantine will be deleted in the next 7 days. Restore the ones still needed.', $files, 'facilitated-routines' ), $files );
			}
		}
		$check = Check::result();
		if ( '' !== $check['after'] && $check['differences'] && strtotime( $check['after'] ) > time() - $days * DAY_IN_SECONDS ) {
			/* translators: %d: number of differences. */
			$lines[] = sprintf( _n( '%d difference in the pages after the update.', '%d differences in the pages after the update.', count( $check['differences'] ), 'facilitated-routines' ), count( $check['differences'] ) );
		}
		if ( Check::waiting() ) {
			$lines[] = __( 'An update ended and the pages were not compared yet.', 'facilitated-routines' );
		}
		$advice = count( Conflicts::advice() );
		if ( $lines && $advice ) {
			/* translators: %d: number of notices. */
			$lines[] = sprintf( _n( '%d notice about another plugin or the hosting.', '%d notices about other plugins or the hosting.', $advice, 'facilitated-routines' ), $advice );
		}
		return $lines;
	}
}
