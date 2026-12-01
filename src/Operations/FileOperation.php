<?php
/**
 * Changes of robots.txt, ads.txt and llms.txt.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Files\FilesScreen;
use FacilitatedRoutines\Modules\Files\RootFile;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves a text, restores a version or removes a file saved here. Replacing a file that was not saved
 * here is uncertain, so it is only done when the person selects it.
 */
class FileOperation extends Operation {

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'root_file';
	}

	/**
	 * Capability of the plugin.
	 *
	 * @return string
	 */
	public function capability() {
		return Capabilities::MANAGE;
	}

	/**
	 * The files are of the whole installation.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		unset( $item );
		return array( is_multisite() ? 'manage_network_options' : 'manage_options' );
	}

	/**
	 * In a network, only on the main site.
	 *
	 * @param int                  $user_id User.
	 * @param array<string, mixed> $item    Item.
	 * @return bool
	 */
	public function allows( $user_id, array $item ) {
		return parent::allows( $user_id, $item ) && get_current_user_id() === $user_id && FilesScreen::allowed();
	}

	/**
	 * Arguments: "file" and "do", with "text" to save or "version" to restore.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function clean_args( array $args ) {
		$need  = array(
			'save'    => 'text',
			'restore' => 'version',
			'remove'  => '',
		);
		$do    = isset( $args['do'] ) && is_string( $args['do'] ) && isset( $need[ $args['do'] ] ) ? $args['do'] : '';
		$known = '' === $do ? array() : array_filter( array( 'do', 'file', $need[ $do ] ) );
		sort( $known );
		$sent = array_keys( $args );
		sort( $sent );
		if ( '' === $do || $known !== $sent || ! in_array( $args['file'], RootFile::NAMES, true ) || ( '' !== $need[ $do ] && ! is_string( $args[ $need[ $do ] ] ) ) ) {
			return new \WP_Error( 'faciro_invalid_args', __( 'Send "file" (robots, ads or llms) and "do" (save with "text", restore with "version", or remove).', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		if ( 'save' === $do && strlen( $args['text'] ) > RootFile::MAX_BYTES ) {
			return new \WP_Error( 'faciro_invalid_args', __( 'The content is too large.', 'facilitated-routines' ), array( 'status' => 413 ) );
		}
		return $args;
	}

	/**
	 * What would change.
	 *
	 * @param array<string, mixed> $args   Arguments of the plan.
	 * @param mixed                $cursor Not used.
	 * @param int                  $limit  Not used: it is one file.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}|\WP_Error
	 */
	public function scan( array $args, $cursor, $limit ) {
		unset( $cursor, $limit );
		$file  = new RootFile( $args['file'] );
		$bytes = null;
		if ( 'save' === $args['do'] ) {
			$bytes = $file->prepare( $args['text'] );
		} elseif ( 'restore' === $args['do'] ) {
			$bytes = $file->version( $args['version'] );
		}
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		$now = $file->bytes();
		if ( false === $now ) {
			return new \WP_Error( 'faciro_unreadable', __( 'The file exists but cannot be read.', 'facilitated-routines' ) );
		}
		$items = array();
		if ( $now !== $bytes ) {
			if ( 'remove' === $args['do'] && ! $file->is_ours() ) {
				return new \WP_Error( 'faciro_foreign', __( 'Only a file saved here can be removed here.', 'facilitated-routines' ) );
			}
			$foreign = null !== $now && ! $file->is_ours();
			$items[] = array(
				'type'      => 'file',
				'id'        => 0,
				'key'       => $args['file'],
				'label'     => $file->label(),
				'reason'    => $foreign ? __( 'The file on the server was not saved here. Select it to replace it; its content stays in the versions.', 'facilitated-routines' ) : __( 'The content is different.', 'facilitated-routines' ),
				'certainty' => $foreign ? self::UNCERTAIN : self::CERTAIN,
				'before'    => (string) $now,
				'after'     => (string) $bytes,
				'data'      => array(
					'do'    => $args['do'],
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A version can have any byte.
					'bytes' => is_string( $bytes ) ? base64_encode( $bytes ) : '',
					'hash'  => $file->hash(),
				),
			);
		}
		return array(
			'items'  => $items,
			'cursor' => null,
			'done'   => true,
		);
	}

	/**
	 * Current content, and whether it was saved here.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		$file  = $this->file( $item );
		$bytes = $file ? $file->bytes() : false;
		if ( ! $file || false === $bytes ) {
			return new \WP_Error( 'faciro_unreadable', __( 'The file cannot be read.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return null === $bytes ? 'none' : $this->state( $bytes, $file->is_ours() );
	}

	/**
	 * Does it.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return true|\WP_Error
	 */
	public function apply( array $item ) {
		$file = $this->file( $item );
		if ( ! $file ) {
			return new \WP_Error( 'faciro_unknown_file', __( 'Unknown file.', 'facilitated-routines' ) );
		}
		if ( 'remove' === $item['data']['do'] ) {
			return $file->remove( (string) $item['data']['hash'] );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A version can have any byte.
		$bytes = base64_decode( (string) $item['data']['bytes'], true );
		return is_string( $bytes ) ? $file->write_back( $bytes, (string) $item['data']['hash'], true ) : new \WP_Error( 'version', __( 'This version cannot be read.', 'facilitated-routines' ) );
	}

	/**
	 * Puts the previous content back. A file that did not exist leaves, with its content in the versions.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Previous state.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		$file = $this->file( $item );
		if ( ! $file ) {
			return new \WP_Error( 'faciro_unknown_file', __( 'Unknown file.', 'facilitated-routines' ) );
		}
		if ( 'none' === $before ) {
			return $file->remove( $file->hash() );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A file can have any byte.
		$bytes = preg_match( '/^(own|other):/', $before, $owner ) ? base64_decode( substr( $before, strlen( $owner[0] ) ), true ) : false;
		return is_string( $bytes ) ? $file->write_back( $bytes, $file->hash(), 'own:' === $owner[0] ) : new \WP_Error( 'faciro_invalid_value', __( 'The previous value cannot be read.', 'facilitated-routines' ), array( 'status' => 409 ) );
	}

	/**
	 * The state that will be there.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|null
	 */
	public function expected( array $item ) {
		if ( ! isset( $item['data']['do'] ) ) {
			return null;
		}
		return 'remove' === $item['data']['do'] ? 'none' : 'own:' . $item['data']['bytes'];
	}

	/**
	 * The file of an item.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return RootFile|null
	 */
	private function file( array $item ) {
		return in_array( $item['key'], RootFile::NAMES, true ) ? new RootFile( $item['key'] ) : null;
	}

	/**
	 * A state as text.
	 *
	 * @param string $bytes Content.
	 * @param bool   $own   Whether it was saved here.
	 * @return string
	 */
	private function state( $bytes, $own ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A file can have any byte.
		return ( $own ? 'own:' : 'other:' ) . base64_encode( $bytes );
	}
}
