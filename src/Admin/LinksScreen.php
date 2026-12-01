<?php
/**
 * Links and images.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Jobs\Scheduler;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Links\Queue;
use FacilitatedRoutines\Modules\Links\Report;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The index, the check in the queue, what was found, and the removals.
 */
class LinksScreen {

	const PAGE     = 'facilitated-routines-links';
	const TASKS    = array( 'links_index', 'links_check' );
	const PER_PAGE = 20;

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$summary = Report::summary();
		self::index( $summary, self::PAGE );
		$this->addresses( $summary['counts'] );
		echo '<div class="fr-routines fr-routines-3">';
		PlanForm::render( 'broken_links', __( 'Remove broken links', 'facilitated-routines' ), __( 'Only addresses that failed on two different days. The link leaves and its text stays; the rest of the content keeps every byte.', 'facilitated-routines' ) );
		PlanForm::render( 'broken_images', __( 'Remove broken images', 'facilitated-routines' ), __( 'Only images that answered 404 or 410 on two different days. Each address is asked again before leaving.', 'facilitated-routines' ) );
		PlanForm::render( 'featured', __( 'Remove broken featured images', 'facilitated-routines' ), __( 'Only featured images whose file answered 404 or 410 on two different days. The post stays without a featured image.', 'facilitated-routines' ) );
		echo '</div>';
	}

	/**
	 * State of the index, and the buttons that build and check.
	 *
	 * @param array<string, mixed> $summary Summary of the index.
	 * @param string               $back    Page to go back to.
	 * @return void
	 */
	public static function index( array $summary, $back ) {
		Ui::card( 'faciro-index', __( 'Index of links', 'facilitated-routines' ) );
		if ( ! $summary['built'] ) {
			Ui::notice( 'info', __( 'The index of links was not built yet: except for the featured image, the lists are empty or incomplete until it is.', 'facilitated-routines' ) );
		} else {
			/* translators: 1: date, 2: number. */
			echo '<p>' . esc_html( sprintf( __( 'Index built on %1$s. Changes waiting to be read: %2$s.', 'facilitated-routines' ), Ui::date( (int) $summary['built_at'] ), number_format_i18n( $summary['pending'] ) ) ) . '</p>';
			Charts::share(
				__( 'Situation of the addresses', 'facilitated-routines' ),
				array(
					array( __( 'Working', 'facilitated-routines' ), (int) $summary['counts']['ok'], 'ok' ),
					array( __( 'Not checked', 'facilitated-routines' ), (int) $summary['counts']['unchecked'], 'plain' ),
					array( __( 'Waiting for the second day', 'facilitated-routines' ), (int) $summary['counts']['waiting'], 'undo' ),
					array( __( 'Not confirmed', 'facilitated-routines' ), (int) $summary['counts']['doubt'], 'info' ),
					array( __( 'Broken', 'facilitated-routines' ), (int) $summary['counts']['broken'], 'bad' ),
				)
			);
		}
		echo '<p class="description">' . esc_html__( 'The index does not see links in menus, widgets, templates, synced patterns and shortcodes. A link is only shown as broken after failing on two different days; checking makes requests to the sites of the links.', 'facilitated-routines' ) . '</p>';
		if ( ! Capabilities::allows( get_current_user_id(), Capabilities::RUN ) ) {
			Ui::card_end();
			return;
		}
		$tasks = Scheduler::tasks();
		echo '<div class="fr-actions">';
		foreach ( self::TASKS as $task ) {
			$open = isset( $tasks[ $task ] ) ? Store::open_id( $tasks[ $task ]['type'], $tasks[ $task ]['args'] ) : 0;
			$job  = $open ? Store::find( $open ) : null;
			$text = 'links_index' === $task ? __( 'Build the index again', 'facilitated-routines' ) : __( 'Check the links and images', 'facilitated-routines' );
			if ( $job ) {
				echo '<div><strong>' . esc_html( Labels::task( $task ) ) . '</strong>';
				Ui::progress( '/jobs/' . $job['id'] . '/run', $job['done'], $job['total'] );
				Ui::button( 'faciro_content_task', array( 'task' => $task, 'back' => $back ), __( 'Continue', 'facilitated-routines' ), $text ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Two fields.
				echo '</div>';
			} else {
				Ui::button( 'faciro_content_task', array( 'task' => $task, 'back' => $back ), $text ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Two fields.
			}
		}
		echo '</div>';
		Ui::card_end();
	}

	/**
	 * List of addresses.
	 *
	 * @param array<string, int> $count Addresses in each situation.
	 * @return void
	 */
	private function addresses( array $count ) {
		$situation = in_array( Ui::query( 'situation' ), Report::STATUSES, true ) ? Ui::query( 'situation' ) : 'broken';
		$page      = Ui::page();
		$found     = Report::search(
			array(
				'status'   => $situation,
				'page'     => $page,
				'per_page' => self::PER_PAGE,
			)
		);
		$base      = admin_url( 'admin.php?page=' . self::PAGE );
		$links     = array();
		foreach ( array(
			'broken'    => __( 'Broken (two days)', 'facilitated-routines' ),
			'waiting'   => __( 'Failed once, waiting for the second day', 'facilitated-routines' ),
			'doubt'     => __( 'Not confirmed', 'facilitated-routines' ),
			'unchecked' => __( 'Not checked', 'facilitated-routines' ),
			'ok'        => __( 'Working', 'facilitated-routines' ),
			'all'       => __( 'All', 'facilitated-routines' ),
		) as $id => $name ) {
			$links[] = array(
				'url'  => add_query_arg( 'situation', $id, $base ),
				'text' => $name . ' (' . number_format_i18n( $count[ $id ] ) . ')',
				'on'   => $id === $situation,
			);
		}
		$rows = array();
		foreach ( $found['items'] as $item ) {
			$edit   = current_user_can( 'edit_post', $item['post'] ) ? (string) get_edit_post_link( $item['post'], 'raw' ) : '';
			$title  = '' === $item['title'] ? '#' . $item['post'] : $item['title'];
			$hidden = null === $item['failed_days']; // A draft or a private post, for who may not open it.
			$rows[] = array(
				'' === $item['url'] ? '-' : $item['url'],
				$hidden ? '-' : Labels::kind( $item['kind'] ),
				$hidden ? '-' : array( 'html' => Ui::tag( Labels::state( $item['state'] ), self::kind( $item ) ) ),
				$hidden ? '-' : number_format_i18n( $item['failed_days'] ),
				array( 'html' => '' === $edit ? esc_html( $title ) : '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' ),
			);
		}
		Ui::card( 'faciro-addresses', __( 'Addresses found in the content', 'facilitated-routines' ) );
		Ui::filters( __( 'Situation', 'facilitated-routines' ), $links );
		Ui::table( __( 'Addresses found in the content', 'facilitated-routines' ), array( __( 'Address', 'facilitated-routines' ), __( 'Type', 'facilitated-routines' ), __( 'Status', 'facilitated-routines' ), __( 'Days of failure', 'facilitated-routines' ), __( 'Post', 'facilitated-routines' ) ), $rows, 'faciro-links' );
		Ui::pages( $found['total'], $page, self::PER_PAGE, add_query_arg( 'situation', $situation, $base ) );
		Ui::card_end();
	}

	/**
	 * Color of the situation of an address.
	 *
	 * @param array<string, mixed> $item Address.
	 * @return string
	 */
	private static function kind( array $item ) {
		if ( 'ok' === $item['state'] ) {
			return 'ok';
		}
		if ( in_array( $item['state'], Queue::BROKEN, true ) ) {
			return $item['failed_days'] >= Queue::CONFIRMED ? 'bad' : 'undo';
		}
		return 'plain';
	}
}
