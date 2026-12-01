<?php
/**
 * First use.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Migration\State;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a new installation shows in the place of the overview, until something is in the history or the
 * person goes on without it.
 */
class Welcome {

	/**
	 * Metadata of the user: one value for each site where this person went on without it.
	 */
	const META = 'faciro_welcome_skipped';

	/**
	 * Whether the history of each site was empty, in this request.
	 *
	 * @var array<int, bool>
	 */
	private static $blank = array();

	/**
	 * Whether this is a new installation with nothing done, for a user that runs the routines.
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function wanted( $user_id ) {
		if ( ! Capabilities::allows( $user_id, Capabilities::RUN ) || ! Tables::is_ready() || self::skipped( $user_id ) ) {
			return false;
		}
		$state = State::get();
		if ( 'done' !== $state['status'] || '' !== $state['from'] ) {
			return false;
		}
		$site = get_current_blog_id();
		if ( ! isset( self::$blank[ $site ] ) ) {
			self::$blank[ $site ] = Journal::is_empty();
		}
		return self::$blank[ $site ];
	}

	/**
	 * Whether a user went on without it in this site.
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	private static function skipped( $user_id ) {
		return in_array( get_current_blog_id(), array_map( 'intval', (array) get_user_meta( $user_id, self::META, false ) ), true );
	}

	/**
	 * Keeps the choice of going on to the overview, of one user in this site.
	 *
	 * @param int $user_id User.
	 * @return void
	 */
	public static function skip( $user_id ) {
		if ( ! self::skipped( $user_id ) ) {
			add_user_meta( $user_id, self::META, get_current_blog_id() );
		}
	}

	/**
	 * Forgets what was read in this request.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$blank = array();
	}

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public static function render() {
		$days  = (int) Repository::get( 'journal_days' );
		$steps = array(
			array( 'eye', 'info', __( 'Simulate', 'facilitated-routines' ), __( 'The routine lists what it would do. Nothing changes.', 'facilitated-routines' ) ),
			array( 'queue', 'info', __( 'Check', 'facilitated-routines' ), __( 'Before, after and the reason of each item. What is uncertain is never selected for you.', 'facilitated-routines' ) ),
			array( 'check', 'info', __( 'Confirm', 'facilitated-routines' ), __( 'You choose the items and type how many they are.', 'facilitated-routines' ) ),
			/* translators: %d: number of days. */
			array( 'undo', 'undo', __( 'Undo', 'facilitated-routines' ), sprintf( _n( '%d day to undo, item by item or the whole batch. What has no way back says so before you confirm.', '%d days to undo, item by item or the whole batch. What has no way back says so before you confirm.', $days, 'facilitated-routines' ), $days ) ),
		);
		echo '<section id="faciro-first-use" aria-labelledby="faciro-first-use-title"><h2 id="faciro-first-use-title">' . esc_html__( 'How every routine works', 'facilitated-routines' ) . '</h2><ol class="fr-cards fr-cards-4">';
		foreach ( $steps as $step ) {
			echo '<li class="fr-card">' . Ui::tile( $step[0], $step[1] ) . '<h3>' . esc_html( $step[2] ) . '</h3><p>' . esc_html( $step[3] ) . '</p></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		}
		echo '</ol></section>';
		echo '<section class="fr-section" aria-labelledby="faciro-first-choice"><h2 id="faciro-first-choice">' . esc_html__( 'What do you want to solve first?', 'facilitated-routines' ) . '</h2>';
		Overview::shortcuts(
			array(
				'media-tools' => array( 'image', __( 'Too many images in the library', 'facilitated-routines' ), __( 'Find the ones that nothing uses.', 'facilitated-routines' ) ),
				'links'       => array( 'link', __( 'There are broken links', 'facilitated-routines' ), __( 'Check them in a queue, little by little.', 'facilitated-routines' ) ),
				'content'     => array( 'doc', __( 'Posts lack images and links', 'facilitated-routines' ), __( 'See the lists of the audit.', 'facilitated-routines' ) ),
				'ia-track'    => array( 'bot', __( 'I want to know which AI agents come', 'facilitated-routines' ), __( 'Turn on the log, with no personal data.', 'facilitated-routines' ) ),
			)
		);
		echo '</section>';
		Ui::form(
			Actions::ACTION,
			array(
				'do'   => 'welcome',
				'back' => Menu::ROOT,
			)
		);
		echo '<p class="fr-skip"><button type="submit" class="button">' . esc_html__( 'Skip and go to the overview', 'facilitated-routines' ) . '</button></p></form>';
	}
}
