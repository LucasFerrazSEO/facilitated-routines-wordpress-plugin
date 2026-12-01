<?php
/**
 * Alternative text of images of the library.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Security\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves it on the attachment. The content of the posts is not touched.
 */
class AltOperation extends Operation {

	const META  = '_wp_attachment_image_alt';
	const MAX   = 500;
	const ITEMS = 100;

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'alt';
	}

	/**
	 * Permission on the attachment.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		return array( 'edit_post', (int) $item['id'] );
	}

	/**
	 * Arguments: values, attachment => text.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function clean_args( array $args ) {
		$wrong  = new \WP_Error( 'faciro_invalid_args', __( 'Send the attachments and their texts.', 'facilitated-routines' ), array( 'status' => 400 ) );
		$values = isset( $args['values'] ) ? $args['values'] : null;
		if ( ! is_array( $values ) || ! $values || count( $values ) > self::ITEMS || count( $args ) > 1 ) {
			return $wrong;
		}
		$clean = array();
		foreach ( $values as $id => $text ) {
			$text = is_int( $id ) && $id > 0 && is_string( $text ) ? self::clean( $text ) : '';
			if ( '' === $text ) {
				return $wrong;
			}
			$clean[ $id ] = $text;
		}
		return array( 'values' => $clean );
	}

	/**
	 * Items of the arguments.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param mixed                $cursor Cursor.
	 * @param int                  $limit  Limit.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}
	 */
	public function scan( array $args, $cursor, $limit ) {
		unset( $cursor, $limit );
		$items = array();
		foreach ( $args['values'] as $id => $text ) {
			$items[] = array(
				'type'      => 'attachment',
				'id'        => (int) $id,
				'key'       => '',
				'label'     => get_the_title( (int) $id ),
				'reason'    => '',
				'certainty' => self::CERTAIN,
				'before'    => (string) get_post_meta( (int) $id, self::META, true ),
				'after'     => $text,
				'data'      => array( 'text' => $text ),
			);
		}
		return array(
			'items'  => $items,
			'cursor' => null,
			'done'   => true,
		);
	}

	/**
	 * Text stored, in JSON; null when there is none.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		if ( ! wp_attachment_is_image( (int) $item['id'] ) ) {
			return new \WP_Error( 'faciro_gone', __( 'This image does not exist.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return (string) wp_json_encode( metadata_exists( 'post', (int) $item['id'], self::META ) ? (string) get_post_meta( (int) $item['id'], self::META, true ) : null );
	}

	/**
	 * Saves the text.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return true|\WP_Error
	 */
	public function apply( array $item ) {
		return $this->write( $item, $item['data']['text'] );
	}

	/**
	 * Puts the previous text back.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Value of snapshot().
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		return $this->write( $item, json_decode( $before, true ) );
	}

	/**
	 * Value after apply().
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string
	 */
	public function expected( array $item ) {
		return (string) wp_json_encode( $item['data']['text'] );
	}

	/**
	 * Saves one text, with the history. For the screen, where each image is confirmed by its own button.
	 *
	 * @param int    $id      Attachment.
	 * @param string $text    Text.
	 * @param int    $user_id User.
	 * @return true|\WP_Error
	 */
	public static function save( $id, $text, $user_id ) {
		$self = new self();
		$item = array(
			'type' => 'attachment',
			'id'   => $id,
			'key'  => '',
			'data' => array( 'text' => self::clean( $text ) ),
		);
		if ( ! $self->allows( $user_id, $item ) ) {
			return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ), array( 'status' => 403 ) );
		}
		if ( '' === $item['data']['text'] ) {
			return new \WP_Error( 'faciro_invalid_args', __( 'Write the text.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		$before = $self->snapshot( $item );
		if ( is_wp_error( $before ) ) {
			return $before;
		}
		$entry = Journal::open(
			array(
				'operation'   => 'alt',
				'object_type' => 'attachment',
				'object_id'   => $id,
				'label'       => get_the_title( $id ),
				'user_id'     => $user_id,
				'before'      => $before,
			)
		);
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$done  = $self->apply( $item );
		$after = $self->snapshot( $item );
		if ( is_wp_error( $done ) || is_wp_error( $after ) ) {
			Journal::close( $entry, $after === $before ? 'failed' : 'review' );
			return is_wp_error( $done ) ? $done : $after;
		}
		Journal::close( $entry, 'done', $after );
		return true;
	}

	/**
	 * Text without HTML nor lines, up to the limit.
	 *
	 * @param string $text Text.
	 * @return string Empty when it is not accepted.
	 */
	private static function clean( $text ) {
		$text = sanitize_text_field( $text );
		return strlen( $text ) > self::MAX * 4 || ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > self::MAX ) ? '' : $text;
	}

	/**
	 * Writes the text.
	 *
	 * @param array<string, mixed> $item Item.
	 * @param mixed                $text Text, or null to have none.
	 * @return true|\WP_Error
	 */
	private function write( array $item, $text ) {
		$id = (int) $item['id'];
		if ( null === $text ) {
			delete_post_meta( $id, self::META );
		} else {
			update_post_meta( $id, self::META, wp_slash( (string) $text ) );
		}
		return $this->snapshot( $item ) === (string) wp_json_encode( null === $text ? null : (string) $text ) ? true : new \WP_Error( 'faciro_alt_failed', __( 'The text could not be saved.', 'facilitated-routines' ), array( 'status' => 500 ) );
	}
}
