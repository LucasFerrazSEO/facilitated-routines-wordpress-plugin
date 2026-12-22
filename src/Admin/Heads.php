<?php
/**
 * Headers of the screens.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Modules\Files\FilesScreen;
use FacilitatedRoutines\Modules\Media;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Title, what the screen does, and the seal of the way back, only where there is one.
 */
class Heads {

	/**
	 * Header of a page.
	 *
	 * @param string $slug Page.
	 * @return array{0: string, 1: string, 2: string} HTML of the title, text and HTML of the seal.
	 */
	public static function of( $slug ) {
		$name = substr( $slug, strlen( Menu::ROOT ) + 1 );
		if ( 'media-tools' === $name && class_exists( Media\Screen::class ) ) {
			return Media\Screen::head();
		}
		$all = self::texts();
		if ( '' === (string) $name ) {
			$name = Welcome::wanted( get_current_user_id() ) ? 'welcome' : 'overview';
		}
		if ( ! isset( $all[ $name ] ) ) {
			$pages = Menu::pages();
			return array( esc_html( isset( $pages[ $slug ] ) ? $pages[ $slug ][1] : '' ), '', '' );
		}
		return array( Ui::highlight( $all[ $name ][0] ), $all[ $name ][1], self::seal( $name ) );
	}

	/**
	 * Title, with the beginning and the end of the highlight, and text of each page.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function texts() {
		/* translators: in the titles below, 1: beginning of the highlight, 2: end of the highlight. */
		return array(
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'welcome'     => array( __( 'Start with a %1$ssimulation%2$s', 'facilitated-routines' ), __( 'It only reads and lists. You decide after that, with time, what changes.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'overview'    => array( __( 'It shows before it changes. %1$sAnd it keeps the way back.%2$s', 'facilitated-routines' ), __( 'Every routine shows what it would do and waits for your confirmation. What can be undone stays in the history; what cannot says so before.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'content'     => array( __( 'What is missing in your %1$scontent%2$s', 'facilitated-routines' ), __( 'Lists of what gets in the way of readers and search engines. Opening them changes no post.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'links'       => array( __( 'Broken only after %1$stwo days%2$s', 'facilitated-routines' ), __( 'A failure of minutes does not become an alarm: an address is only listed as broken after failing on two different days.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'checks'      => array( __( 'What search engines %1$sreally receive%2$s', 'facilitated-routines' ), __( 'Reads the finished page, whatever plugin made it, and shows what blocks it, what contradicts itself and what deserves a look. Each finding has its proof and the official source.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'404-monitor' => array( __( 'Addresses that do not exist, %1$swatching nobody%2$s', 'facilitated-routines' ), __( 'Counts the path and how many times, by day. No IP address, browser, referring page or parameters.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'ia-track'    => array( __( 'Which %1$sAI agents%2$s read your site', 'facilitated-routines' ), __( 'Two separate reports: agents that open pages, and people sent by AI sites.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'files'       => array( __( 'Edit %1$srobots, ads and llms%2$s with a net below', 'facilitated-routines' ), __( 'You see the difference before anything is written, and can restore a previous version.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'maintenance' => array( __( 'Update with %1$sbefore and after%2$s', 'facilitated-routines' ), __( 'Save how the pages are, update the site and see what changed in up to 60 addresses.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'history'     => array( __( 'Who changed what, and %1$show to go back%2$s', 'facilitated-routines' ), __( 'Everything the plugin changed, with the value before when it can be undone. A change made again by someone else after it is not undone.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'quarantine'  => array( __( 'Kept, %1$snot deleted%2$s', 'facilitated-routines' ), __( 'The files leave their place in the uploads folder and wait here. They come back identical, with their image in the library.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'queue'       => array( __( 'Long work %1$sgoes on from where it stopped%2$s', 'facilitated-routines' ), __( 'The routines run in parts, in WP-Cron, when someone opens the site.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'settings'    => array( __( 'Turn on only %1$swhat makes sense%2$s', 'facilitated-routines' ), __( 'A new installation starts with everything off.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'transfer'    => array( __( 'Take the settings %1$sto another site%2$s', 'facilitated-routines' ), __( 'A JSON file with the options and the schedule. No history, no logs and no data of people.', 'facilitated-routines' ) ),
			/* translators: 1: beginning of the highlight, 2: end of the highlight. */
			'migration'   => array( __( 'From the previous version, %1$sstep by step%2$s', 'facilitated-routines' ), __( 'Each step is checked. If one fails, the plugin stays in read-only mode until it ends.', 'facilitated-routines' ) ),
		);
	}

	/**
	 * Seal of a page. The ring only where everything that the page changes has a way back: the cleanup of the
	 * database takes away comments and transients, and an option may erase a file of WordPress.
	 *
	 * @param string $name Page, after the beginning of its name.
	 * @return string HTML.
	 */
	private static function seal( $name ) {
		if ( ! Tables::is_ready() ) {
			return '';
		}
		$days = (int) Repository::get( 'journal_days' );
		/* translators: %d: number of days. */
		$term = sprintf( _n( '%d day to undo', '%d days to undo', $days, 'facilitated-routines' ), $days );
		switch ( $name ) {
			case 'overview':
			case 'history':
				return self::undo_seal( $days );
			case 'content':
				return Ui::seal( Ui::ring( $days, $days ), $term, __( 'For the alternative texts saved here', 'facilitated-routines' ) );
			case 'links':
				return Ui::seal( Ui::ring( $days, $days ), $term, __( 'Each removal goes to the history', 'facilitated-routines' ) );
			case 'files':
				return FilesScreen::allowed() ? Ui::seal( Ui::ring( $days, $days ), $term, __( 'Each file saved goes to the history', 'facilitated-routines' ) ) : '';
			case 'maintenance':
				return Ui::seal( Ui::tile( 'undo', 'undo' ), $term, __( 'For revisions and posts. Comments and transients have no way back', 'facilitated-routines' ) );
			case '404-monitor':
				return Ui::seal( Ui::tile( 'alert', 'bad' ), __( 'Records have no way back', 'facilitated-routines' ), __( 'Deleting here is final, and the screen asks before', 'facilitated-routines' ) );
			case 'transfer':
				return Ui::seal( Ui::tile( 'undo', 'undo' ), $term, __( 'Each option imported goes to the history', 'facilitated-routines' ) );
			case 'settings':
				return Ui::seal( Ui::tile( 'undo', 'undo' ), $term, __( 'Each option changed goes to the history', 'facilitated-routines' ) );
			case 'migration':
				return Ui::seal( Ui::tile( 'undo', 'undo' ), __( 'Version 2.6.48 can be put back', 'facilitated-routines' ), __( 'The options keep their names and values', 'facilitated-routines' ) );
			case 'quarantine':
				$held = Quarantine::held( 1, 1 )['total'];
				/* translators: %s: number of files. */
				return Ui::seal( Ui::tile( 'box', 'undo' ), sprintf( _n( '%s file in quarantine', '%s files in quarantine', $held, 'facilitated-routines' ), number_format_i18n( $held ) ), __( 'They come back identical', 'facilitated-routines' ) );
		}
		return '';
	}

	/**
	 * Seal with what can be undone now.
	 *
	 * @param int $days Days of the history.
	 * @return string HTML.
	 */
	private static function undo_seal( $days ) {
		$undo = Journal::with_undo();
		if ( ! $undo['total'] ) {
			return Ui::seal( Ui::tile( 'undo', 'plain' ), __( 'Nothing to undo now', 'facilitated-routines' ), __( 'What you change and can be undone shows up here', 'facilitated-routines' ) );
		}
		/* translators: %s: number of changes. */
		$title = sprintf( _n( '%s change can be undone', '%s changes can be undone', $undo['total'], 'facilitated-routines' ), number_format_i18n( $undo['total'] ) );
		/* translators: %d: number of days. */
		return Ui::seal( Ui::ring( $undo['days'], max( $days, $undo['days'] ) ), $title, sprintf( _n( 'The time of the first one ends in %d day', 'The time of the first one ends in %d days', $undo['days'], 'facilitated-routines' ), $undo['days'] ) );
	}

	/**
	 * Links of the header.
	 *
	 * @param string $slug Page.
	 * @return string HTML.
	 */
	public static function actions( $slug ) {
		if ( Menu::ROOT !== $slug ) {
			return '';
		}
		$html = '';
		if ( Menu::may_open( Menu::ROOT . '-media-tools' ) ) {
			$html .= '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . Menu::ROOT . '-media-tools' ) ) . '">' . Ui::icon( 'eye' ) . '<span>' . esc_html__( 'Simulate a routine', 'facilitated-routines' ) . '</span></a>';
		}
		if ( Menu::may_open( Menu::ROOT . '-history' ) ) {
			$html .= '<a class="button fr-on-night" href="' . esc_url( admin_url( 'admin.php?page=' . Menu::ROOT . '-history' ) ) . '">' . Ui::icon( 'clock' ) . '<span>' . esc_html__( 'See the history', 'facilitated-routines' ) . '</span></a>';
		}
		return '' === $html ? '' : '<div class="fr-hero-do">' . $html . '</div>';
	}
}
