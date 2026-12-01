<?php
/**
 * What waits for a decision of the person.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Migration\Choices;
use FacilitatedRoutines\Migration\State;
use FacilitatedRoutines\Modules\Links\Report;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only with numbers the plugin already has, and only what this user may open.
 */
class Waiting {

	/**
	 * What waits, the most urgent first.
	 *
	 * @param array<string, mixed>|null $links Summary of the index of links, when who calls has it.
	 * @return array<string, array{icon: string, kind: string, title: string, note: string, url: string, button: string}>
	 */
	public static function items( $links = null ) {
		$items = array();
		$user  = get_current_user_id();
		if ( ! Capabilities::allows( $user, Capabilities::VIEW ) ) {
			return $items;
		}
		$admin = current_user_can( 'manage_options' );
		if ( $admin && 'failed' === State::get()['status'] ) {
			$items['migration'] = self::item( 'alert', 'bad', __( 'The migration stopped', 'facilitated-routines' ), __( 'Until it ends, the routines stay in read-only mode.', 'facilitated-routines' ), 'migration', __( 'See the steps', 'facilitated-routines' ) );
		}
		if ( ! Tables::is_ready() ) {
			return $items;
		}
		$count = Journal::entries(
			array(
				'status'   => 'review',
				'per_page' => 1,
			)
		)['total'];
		if ( $count ) {
			/* translators: %s: number of changes. */
			$items['review'] = self::item( 'alert', 'bad', sprintf( _n( '%s change needs review', '%s changes need review', $count, 'facilitated-routines' ), number_format_i18n( $count ) ), __( 'It was interrupted, or the item changed in the meantime. Look at it before deciding.', 'facilitated-routines' ), 'history&state=review', __( 'Review', 'facilitated-routines' ) );
		}
		$links = null === $links ? Report::summary() : $links;
		$count = $links['built'] ? (int) $links['counts']['broken'] : 0;
		if ( $count ) {
			/* translators: %s: number of addresses. */
			$items['broken'] = self::item( 'link', 'info', sprintf( _n( '%s broken address to solve', '%s broken addresses to solve', $count, 'facilitated-routines' ), number_format_i18n( $count ) ), __( 'Failed on two different days.', 'facilitated-routines' ), 'links', __( 'See the addresses', 'facilitated-routines' ) );
		}
		$count = $admin && class_exists( Choices::class ) && 'done' === State::get()['status'] ? count( Choices::pending() ) : 0;
		if ( $count ) {
			/* translators: %s: number of adjustments. */
			$items['choices'] = self::item( 'swap', 'undo', sprintf( _n( '%s adjustment turned on by a previous version', '%s adjustments turned on by a previous version', $count, 'facilitated-routines' ), number_format_i18n( $count ) ), __( 'Keep or turn off: nothing changes until you answer.', 'facilitated-routines' ), 'migration', __( 'Answer', 'facilitated-routines' ) );
		}
		$count = Quarantine::expiring();
		if ( $count ) {
			/* translators: %s: number of files. */
			$items['quarantine'] = self::item( 'box', 'undo', sprintf( _n( '%s file of the quarantine near the end of its time', '%s files of the quarantine near the end of their time', $count, 'facilitated-routines' ), number_format_i18n( $count ) ), __( 'After it, the file can be deleted. Restore what you want to keep.', 'facilitated-routines' ), 'quarantine', __( 'See the files', 'facilitated-routines' ) );
		}
		return $items;
	}

	/**
	 * An item.
	 *
	 * @param string $icon   Icon.
	 * @param string $kind   Kind.
	 * @param string $title  Title.
	 * @param string $note   Note.
	 * @param string $page   Page, after the beginning of its name.
	 * @param string $button Text of the link.
	 * @return array{icon: string, kind: string, title: string, note: string, url: string, button: string}
	 */
	private static function item( $icon, $kind, $title, $note, $page, $button ) {
		return array(
			'icon'   => $icon,
			'kind'   => $kind,
			'title'  => $title,
			'note'   => $note,
			'url'    => admin_url( 'admin.php?page=' . Menu::ROOT . '-' . $page ),
			'button' => $button,
		);
	}

	/**
	 * Prints the block.
	 *
	 * @param array<string, mixed>|null $links Summary of the index of links.
	 * @return void
	 */
	public static function render( $links = null ) {
		$items = self::items( $links );
		echo '<section class="fr-section" id="faciro-waiting" aria-labelledby="faciro-waiting-title"><h2 id="faciro-waiting-title">' . esc_html__( 'Waiting for you', 'facilitated-routines' ) . '</h2>';
		if ( ! $items ) {
			echo '<p class="fr-empty">' . Ui::tile( 'check', 'ok' ) . '<span>' . esc_html__( 'Nothing is waiting for you.', 'facilitated-routines' ) . '</span></p></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
			return;
		}
		echo '<p class="fr-about">' . esc_html__( 'What needs a decision, in the order worth solving.', 'facilitated-routines' ) . '</p><ul class="fr-list">';
		foreach ( $items as $item ) {
			echo '<li>' . Ui::tile( $item['icon'], $item['kind'] ) . '<div class="fr-list-text"><strong>' . esc_html( $item['title'] ) . '</strong><span>' . esc_html( $item['note'] ) . '</span></div><a class="button" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['button'] ) . '<span class="screen-reader-text">: ' . esc_html( $item['title'] ) . '</span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		}
		echo '</ul></section>';
	}
}
