<?php
/**
 * History.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every change: who, when, what, the previous value, and the undo.
 */
class HistoryScreen {

	const PAGE     = 'facilitated-routines-history';
	const PER_PAGE = 20;
	const SHOWN    = 20000;

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$id = absint( Ui::query( 'entry' ) );
		if ( $id ) {
			$this->one( $id );
			return;
		}
		$batch = preg_match( '/^[a-f0-9-]{36}$/', Ui::query( 'batch' ) ) ? Ui::query( 'batch' ) : '';
		$args  = array_filter(
			array(
				'batch'     => $batch,
				'operation' => isset( Labels::operations()[ Ui::query( 'operation' ) ] ) ? Ui::query( 'operation' ) : '',
				'status'    => isset( Labels::entries()[ Ui::query( 'state' ) ] ) ? Ui::query( 'state' ) : '',
			)
		);
		$page  = Ui::page();
		$found = Ui::call(
			'GET',
			'/history',
			$args + array(
				'page'     => $page,
				'per_page' => self::PER_PAGE,
			)
		);
		echo '<p>' . esc_html__( 'Everything the plugin changed, with the value before. A change made again by someone else after it is not undone.', 'facilitated-routines' ) . '</p>';
		if ( is_wp_error( $found ) ) {
			Ui::notice( 'error', $found->get_error_message() );
			return;
		}
		$this->filters( $args );
		if ( '' !== $batch ) {
			$this->batch( $batch );
		}
		$rows = array();
		foreach ( $found['items'] as $item ) {
			$rows[] = $this->row( $item );
		}
		Ui::table( __( 'History', 'facilitated-routines' ), array( __( 'Item', 'facilitated-routines' ), __( 'What', 'facilitated-routines' ), __( 'Status', 'facilitated-routines' ), __( 'When', 'facilitated-routines' ), __( 'Who', 'facilitated-routines' ), __( 'Undo until', 'facilitated-routines' ), __( 'Actions', 'facilitated-routines' ) ), $rows, 'faciro-history' );
		Ui::pages( (int) $found['total'], $page, self::PER_PAGE, self::url( self::sent( $args ) ) );
	}

	/**
	 * Parameters of the address, from the filters.
	 *
	 * @param array<string, string> $args Filters.
	 * @return array<string, string>
	 */
	private static function sent( array $args ) {
		if ( isset( $args['status'] ) ) {
			$args['state'] = $args['status'];
			unset( $args['status'] );
		}
		return $args;
	}

	/**
	 * Cells of an entry.
	 *
	 * @param array<string, mixed> $item Entry.
	 * @return array<int, mixed>
	 */
	private function row( array $item ) {
		return array(
			array( 'html' => '<a href="' . esc_url( self::url( array( 'entry' => $item['id'] ) ) ) . '">' . esc_html( self::name( $item ) ) . '</a>' ),
			Labels::operation( $item['operation'] ),
			Labels::entry( $item['status'] ),
			Ui::date( $item['created'] ),
			'' === $item['user'] ? __( 'The queue, or a deleted user', 'facilitated-routines' ) : $item['user'],
			'done' === $item['status'] ? Ui::date( $item['expires'] ) : '',
			array( 'html' => $this->actions( $item ) ),
		);
	}

	/**
	 * Name of the item of an entry.
	 *
	 * @param array<string, mixed> $item Entry.
	 * @return string
	 */
	private static function name( array $item ) {
		if ( 'setting' === $item['object_type'] && '' !== $item['object_key'] ) {
			return Labels::setting( $item['object_key'] );
		}
		/* translators: %d: number of the item. */
		return '' === $item['label'] ? sprintf( __( 'Item %d', 'facilitated-routines' ), $item['object_id'] ? $item['object_id'] : $item['id'] ) : $item['label'];
	}

	/**
	 * Buttons of an entry.
	 *
	 * @param array<string, mixed> $item Entry.
	 * @return string Escaped.
	 */
	private function actions( array $item ) {
		if ( 'done' !== $item['status'] || ! Capabilities::allows( get_current_user_id(), Capabilities::RUN ) || strtotime( $item['expires'] ) <= time() ) {
			return '';
		}
		ob_start();
		Ui::button(
			Actions::ACTION,
			array(
				'do'   => 'undo',
				'id'   => $item['id'],
				'back' => self::PAGE,
			),
			__( 'Undo', 'facilitated-routines' ),
			self::name( $item ),
			/* translators: %s: name of the item. */
			sprintf( __( 'Put the previous value of "%s" back?', 'facilitated-routines' ), self::name( $item ) )
		);
		if ( '' !== $item['batch'] && $item['plan'] ) {
			echo '<a href="' . esc_url( self::url( array( 'batch' => $item['batch'] ) ) ) . '">' . esc_html__( 'See the batch', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( self::name( $item ) ) . '</span></a>';
		}
		return (string) ob_get_clean();
	}

	/**
	 * Button that undoes a batch.
	 *
	 * @param string $batch Batch.
	 * @return void
	 */
	private function batch( $batch ) {
		$left = Journal::entries(
			array(
				'batch'    => $batch,
				'status'   => 'done',
				'per_page' => 1,
			)
		)['total'];
		echo '<h2>' . esc_html__( 'One batch', 'facilitated-routines' ) . '</h2>';
		if ( $left && Capabilities::allows( get_current_user_id(), Capabilities::RUN ) ) {
			Ui::button(
				Actions::ACTION,
				array(
					'do'    => 'undo_batch',
					'batch' => $batch,
					'back'  => self::PAGE,
				),
				/* translators: %d: number of changes. */
				sprintf( _n( 'Undo %d change of this batch', 'Undo the %d changes of this batch', $left, 'facilitated-routines' ), $left ),
				'',
				__( 'Undo every change of this batch?', 'facilitated-routines' )
			);
		}
	}

	/**
	 * Filters.
	 *
	 * @param array<string, string> $args Filters chosen.
	 * @return void
	 */
	private function filters( array $args ) {
		echo '<form method="get" class="fr-form fr-bar" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		foreach ( array(
			'operation' => array( __( 'What', 'facilitated-routines' ), Labels::operations(), 'operation' ),
			'state'     => array( __( 'Status', 'facilitated-routines' ), Labels::entries(), 'status' ),
		) as $name => $field ) {
			$chosen = isset( $args[ $field[2] ] ) ? $args[ $field[2] ] : '';
			echo '<label for="faciro-' . esc_attr( $name ) . '">' . esc_html( $field[0] ) . '</label> <select id="faciro-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"><option value="">' . esc_html__( 'All', 'facilitated-routines' ) . '</option>';
			foreach ( $field[1] as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '" ' . selected( $value, $chosen, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select> ';
		}
		echo '<button type="submit" class="button">' . esc_html__( 'Filter', 'facilitated-routines' ) . '</button>';
		if ( $args ) {
			echo ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Show everything', 'facilitated-routines' ) . '</a>';
		}
		echo '</form>';
	}

	/**
	 * One entry, with the value before.
	 *
	 * @param int $id Entry.
	 * @return void
	 */
	private function one( $id ) {
		$item = Ui::call( 'GET', '/history/' . $id );
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to the history', 'facilitated-routines' ) . '</a></p>';
		if ( is_wp_error( $item ) ) {
			Ui::notice( 'error', $item->get_error_message() );
			return;
		}
		echo '<h2>' . esc_html( self::name( $item ) ) . '</h2><dl class="fr-data">';
		foreach ( array(
			__( 'What', 'facilitated-routines' )       => Labels::operation( $item['operation'] ),
			__( 'Status', 'facilitated-routines' )     => Labels::entry( $item['status'] ),
			__( 'When', 'facilitated-routines' )       => Ui::date( $item['created'] ),
			__( 'Who', 'facilitated-routines' )        => '' === $item['user'] ? __( 'The queue, or a deleted user', 'facilitated-routines' ) : $item['user'],
			__( 'Undo until', 'facilitated-routines' ) => 'done' === $item['status'] ? Ui::date( $item['expires'] ) : '-',
		) as $name => $value ) {
			echo '<dt>' . esc_html( $name ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		echo '</dl><h3>' . esc_html__( 'Value before', 'facilitated-routines' ) . '</h3>';
		$before = self::before( $item );
		if ( '' === $before ) {
			echo '<p>' . esc_html__( 'Empty, or your account cannot see it.', 'facilitated-routines' ) . '</p>';
		} else {
			echo '<pre class="fr-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Value before', 'facilitated-routines' ) . '">' . esc_html( wp_check_invalid_utf8( substr( $before, 0, self::SHOWN ), true ) ) . '</pre>';
		}
		if ( strlen( $before ) > self::SHOWN ) {
			echo '<p>' . esc_html__( 'Only the beginning is shown. The undo uses the complete value.', 'facilitated-routines' ) . '</p>';
		}
		echo $this->actions( $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped there.
	}

	/**
	 * Value before, as a person reads it.
	 *
	 * @param array<string, mixed> $item Entry.
	 * @return string
	 */
	private static function before( array $item ) {
		$value = (string) $item['before'];
		if ( 'setting' === $item['object_type'] ) {
			return Labels::value( (string) $item['object_key'], $value );
		}
		if ( 'alt' === $item['operation'] ) {
			$text = json_decode( $value, true );
			return is_string( $text ) ? $text : '';
		}
		if ( 'root_file' === $item['operation'] ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The history keeps the bytes of the file like this.
			return 'none' === $value ? __( 'The file did not exist.', 'facilitated-routines' ) : (string) base64_decode( (string) preg_replace( '/^(own|other):/', '', $value ), true );
		}
		return $value;
	}

	/**
	 * Address of the screen.
	 *
	 * @param array<string, string|int> $args Parameters.
	 * @return string
	 */
	private static function url( array $args = array() ) {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}
}
