<?php
/**
 * Screen of the media routines.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Admin\PlanForm;
use FacilitatedRoutines\Admin\Ui;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Four routines with the same steps.
 */
class Screen {

	/**
	 * Header: title, what the screen does, and the seal of the way back.
	 *
	 * @return array{0: string, 1: string, 2: string}
	 */
	public static function head() {
		/* translators: 1: beginning of the highlight, 2: end of the highlight. */
		$title = Ui::highlight( __( 'Clean the media, %1$sone list at a time%2$s', 'facilitated-routines' ) );
		$held  = Tables::is_ready() ? Quarantine::held( 1, 1 )['total'] : 0;
		$days  = (int) Repository::get( 'journal_days' );
		if ( $held ) {
			/* translators: %s: number of files. */
			$seal = Ui::seal( Ui::tile( 'box', 'undo' ), sprintf( _n( '%s file in quarantine', '%s files in quarantine', $held, 'facilitated-routines' ), number_format_i18n( $held ) ), __( 'They stay there until you restore them', 'facilitated-routines' ) );
		} else {
			/* translators: %d: number of days. */
			$seal = Ui::seal( Ui::ring( $days, $days ), sprintf( _n( '%d day to undo', '%d days to undo', $days, 'facilitated-routines' ), $days ), __( 'Each batch goes to the history', 'facilitated-routines' ) );
		}
		return array( $title, __( 'The images you take out go to the quarantine and come back identical. Names, location and files change too, and each routine says what it keeps. The plugin never deletes an attachment.', 'facilitated-routines' ), $seal );
	}

	/**
	 * Prints the screen. The routine that is open comes first.
	 *
	 * @return void
	 */
	public function render() {
		foreach ( Support::reasons() as $reason ) {
			Ui::notice( 'warning', __( 'Only listed.', 'facilitated-routines' ) . ' ' . $reason );
		}
		$about = array(
			'media_clean'    => __( 'Lists images with no reference found in content, fields, options, tables of other plugins and theme files. The ones you choose go to the quarantine and come back identical. The plugin never deletes an attachment.', 'facilitated-routines' ),
			'media_rename'   => __( 'Shows the old and the new name of each file before changing anything. The content of the posts follows, the old addresses redirect, and each change goes to the history to be undone.', 'facilitated-routines' ),
			'orphan_files'   => __( 'Lists WebP files and sizes that the library does not know. None starts selected.', 'facilitated-routines' ),
			/* translators: %d: number of days. */
			'image_location' => sprintf( _n( 'Erases the place recorded in the pictures, and only it. A copy of each file is kept for %d day to be restored, and then deleted.', 'Erases the place recorded in the pictures, and only it. A copy of each file is kept for %d days to be restored, and then deleted.', (int) Repository::get( 'journal_days' ), 'facilitated-routines' ), (int) Repository::get( 'journal_days' ) ),
		);
		$open  = array_filter(
			array_keys( $about ),
			static function ( $operation ) {
				return PlanForm::wanted( $operation ) > 0;
			}
		);
		echo '<div class="fr-routines">';
		foreach ( array_unique( array_merge( $open, array_keys( $about ) ) ) as $operation ) {
			PlanForm::render( $operation, '', $about[ $operation ] );
		}
		echo '</div>';
	}
}
