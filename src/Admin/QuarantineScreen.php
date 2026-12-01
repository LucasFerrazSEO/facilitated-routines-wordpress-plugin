<?php
/**
 * Quarantine.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Files out of use, and the button that brings each one back.
 */
class QuarantineScreen {

	const PAGE     = 'facilitated-routines-quarantine';
	const PER_PAGE = 20;

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$page  = Ui::page();
		$found = Ui::call(
			'GET',
			'/quarantine',
			array(
				'page'     => $page,
				'per_page' => self::PER_PAGE,
			)
		);
		if ( is_wp_error( $found ) ) {
			Ui::notice( 'error', $found->get_error_message() );
			return;
		}
		echo '<h2 class="screen-reader-text">' . esc_html__( 'Files in quarantine', 'facilitated-routines' ) . '</h2>';
		if ( ! $found['items'] ) {
			echo '<div class="fr-section"><p class="fr-empty">' . Ui::tile( 'box', 'plain' ) . '<span>' . esc_html__( 'The quarantine is empty.', 'facilitated-routines' ) . '</span></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
			return;
		}
		$run = Capabilities::allows( get_current_user_id(), Capabilities::RUN );
		echo '<ul class="fr-cards fr-files" id="faciro-quarantine">';
		foreach ( $found['items'] as $item ) {
			$this->file( $item, $run );
		}
		echo '</ul>';
		Ui::pages( (int) $found['total'], $page, self::PER_PAGE, admin_url( 'admin.php?page=' . self::PAGE ) );
		echo '<p class="description">' . esc_html__( 'What leaves the library stays here until you restore it. A file with a date is only deleted after it, and 7 days after a notice in the panel.', 'facilitated-routines' ) . '</p>';
	}

	/**
	 * A file.
	 *
	 * @param array<string, mixed> $item File, without the path for who may not know it.
	 * @param bool                 $run  Whether the user runs routines.
	 * @return void
	 */
	private function file( array $item, $run ) {
		$path = (string) $item['path'];
		/* translators: %d: number of the file. */
		$name = '' === $path ? sprintf( __( 'File %d', 'facilitated-routines' ), $item['id'] ) : wp_basename( $path );
		echo '<li class="fr-card"><div class="fr-held-box">' . Ui::icon( 'image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		if ( '' !== $path && HeldPicture::may_have( $path, (int) $item['size'] ) ) {
			echo '<img class="fr-held" src="' . esc_url( HeldPicture::url( (int) $item['id'] ) ) . '" alt="" loading="lazy" decoding="async">';
		}
		echo '</div><h3>' . esc_html( $name ) . '</h3>';
		if ( '' !== $path && $path !== $name ) {
			echo '<p class="fr-small">' . esc_html( $path ) . '</p>';
		}
		/* translators: 1: size, 2: date and hour. */
		echo '<p class="fr-small">' . esc_html( sprintf( __( '%1$s, kept since %2$s', 'facilitated-routines' ), (string) size_format( (int) $item['size'] ), Ui::date( $item['created_at'] ) ) ) . '</p>';
		/* translators: %s: date and hour. */
		echo '<p class="fr-small">' . esc_html( '9999' === substr( (string) $item['expires_at'], 0, 4 ) ? __( 'Until you restore it', 'facilitated-routines' ) : sprintf( __( 'Until %s', 'facilitated-routines' ), Ui::date( $item['expires_at'] ) ) ) . '</p>';
		if ( $run && '' !== $path ) {
			Ui::button(
				Actions::ACTION,
				array(
					'do'   => 'restore',
					'id'   => $item['id'],
					'back' => self::PAGE,
				),
				__( 'Restore', 'facilitated-routines' ),
				$path,
				'',
				'fr-undo'
			);
		}
		echo '</li>';
	}
}
