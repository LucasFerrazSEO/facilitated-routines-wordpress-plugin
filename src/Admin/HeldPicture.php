<?php
/**
 * Small picture of an image that is in the quarantine.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Rest\HistoryRoutes;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Quarantine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The folder of the quarantine answers nobody. The picture is drawn again, in memory, for who may see the
 * file: the bytes of the file never leave, and nothing in them is run. There is no address without a login.
 */
class HeldPicture {

	const ACTION     = 'faciro_held_picture';
	const MAX_BYTES  = 10485760;
	const MAX_PIXELS = 24000000;
	const SIDE       = 480;

	/**
	 * Hooks. Only for who is logged in.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Address of the picture of a file, for this user.
	 *
	 * @param int $id File.
	 * @return string
	 */
	public static function url( $id ) {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'file'     => (int) $id,
				'_wpnonce' => wp_create_nonce( self::ACTION . '_' . (int) $id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Whether the name is of a kind of image that can be drawn, and the size is one that make() accepts.
	 *
	 * @param string $path Path.
	 * @param int    $size Bytes.
	 * @return bool
	 */
	public static function may_have( $path, $size ) {
		return function_exists( 'imagecreatefromstring' ) && $size <= self::MAX_BYTES && 1 === preg_match( '/\.(jpe?g|png|gif|webp)$/i', $path );
	}

	/**
	 * Sends the picture.
	 *
	 * @return void
	 */
	public static function handle() {
		$id = absint( Ui::query( 'file' ) );
		check_admin_referer( self::ACTION . '_' . $id );
		$user = get_current_user_id();
		$row  = self::row( $id, $user );
		$tag  = is_wp_error( $row ) ? '' : self::tag( $row, $user );
		$sent = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && is_string( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
		if ( '' !== $tag && self::is_same( $sent, $tag ) ) {
			status_header( 304 );
			self::cache( $tag );
			exit;
		}
		$made = is_wp_error( $row ) ? $row : self::from( $row );
		if ( is_wp_error( $made ) ) {
			$data = $made->get_error_data();
			wp_die( esc_html( $made->get_error_message() ), '', array( 'response' => isset( $data['status'] ) ? (int) $data['status'] : 400 ) );
		}
		$packed = self::is_compressed( (string) ini_get( 'zlib.output_compression' ), headers_list() );
		while ( ob_get_level() && ob_end_clean() ) {
			continue;
		}
		self::cache( $tag );
		header( 'Content-Type: ' . $made['type'] );
		if ( ! $packed ) {
			header( 'Content-Length: ' . strlen( $made['bytes'] ) );
		}
		header( 'Content-Disposition: inline; filename="picture.jpg"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Cross-Origin-Resource-Policy: same-origin' );
		echo $made['bytes']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bytes of an image drawn here.
		exit;
	}

	/**
	 * Headers of the copy of the browser: kept only there, and asked about before each use. The answer goes
	 * through the same permissions as the picture, so who lost them does not see the copy.
	 *
	 * @param string $tag Tag.
	 * @return void
	 */
	private static function cache( $tag ) {
		header( 'Cache-Control: private, no-cache, max-age=0, must-revalidate' );
		header( 'Vary: Cookie' );
		header( 'ETag: ' . $tag );
	}

	/**
	 * Tag of a picture, for a user.
	 *
	 * @param array<string, mixed> $row     File.
	 * @param int                  $user_id User.
	 * @return string
	 */
	public static function tag( array $row, $user_id ) {
		return '"' . wp_hash( implode( '|', array( self::ACTION, (int) $row['id'], (string) $row['hash'], self::SIDE, (int) $user_id ) ) ) . '"';
	}

	/**
	 * Whether the browser has this picture.
	 *
	 * @param string $sent Tags the browser sent. A server that compresses adds a suffix to them.
	 * @param string $tag  Tag.
	 * @return bool
	 */
	public static function is_same( $sent, $tag ) {
		return 1 === preg_match( '/(?:^|[\s,])(?:W\/)?"' . preg_quote( trim( $tag, '"' ), '/' ) . '(?:-gzip|-br)?"(?:$|[\s,])/', $sent );
	}

	/**
	 * Whether PHP compresses the answer: its size is then another.
	 *
	 * @param string   $setting Setting zlib.output_compression.
	 * @param string[] $headers Headers already set.
	 * @return bool
	 */
	public static function is_compressed( $setting, array $headers ) {
		return ! in_array( strtolower( trim( $setting ) ), array( '', '0', 'off', 'no', 'false' ), true ) || (bool) preg_grep( '/^content-encoding:/i', $headers );
	}

	/**
	 * Draws the picture.
	 *
	 * @param int $id      File.
	 * @param int $user_id User.
	 * @return array{type: string, bytes: string}|\WP_Error
	 */
	public static function make( $id, $user_id ) {
		$row = self::row( $id, $user_id );
		return is_wp_error( $row ) ? $row : self::from( $row );
	}

	/**
	 * The file, only for who may see it.
	 *
	 * @param int $id      File.
	 * @param int $user_id User.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function row( $id, $user_id ) {
		if ( ! Capabilities::allows( $user_id, Capabilities::VIEW ) ) {
			return self::refused();
		}
		$row = Quarantine::find( $id );
		if ( ! $row || 'held' !== $row['status'] ) {
			return new \WP_Error( 'faciro_not_found', __( 'This file is not in the quarantine.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		if ( ! Capabilities::allows( $user_id, Capabilities::VIEW, HistoryRoutes::needed( $row ) ) ) {
			return self::refused();
		}
		return $row;
	}

	/**
	 * Draws the picture of a file.
	 *
	 * @param array<string, mixed> $row File.
	 * @return array{type: string, bytes: string}|\WP_Error
	 */
	private static function from( array $row ) {
		if ( (int) $row['size'] > self::MAX_BYTES ) {
			return self::too_large();
		}
		$bytes = Quarantine::read( $row, self::MAX_BYTES );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken image is an answer, not a warning.
		$size = function_exists( 'imagecreatefromstring' ) ? @getimagesizefromstring( $bytes ) : false;
		if ( ! $size || ! in_array( $size[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP ), true ) || $size[0] < 1 || $size[1] < 1 ) {
			return self::not_image();
		}
		if ( $size[0] * $size[1] > self::MAX_PIXELS || ! self::fits( $size[0] * $size[1] ) ) {
			return self::too_large();
		}
		return self::draw( $bytes, $size[0], $size[1] );
	}

	/**
	 * Draws the image again, smaller, over white.
	 *
	 * @param string $bytes  Bytes.
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @return array{type: string, bytes: string}|\WP_Error
	 */
	private static function draw( $bytes, $width, $height ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken image is an answer, not a warning.
		$image = @imagecreatefromstring( $bytes );
		if ( ! $image ) {
			return self::not_image();
		}
		$part  = min( 1, self::SIDE / max( $width, $height ) );
		$wide  = max( 1, (int) round( $width * $part ) );
		$high  = max( 1, (int) round( $height * $part ) );
		$small = imagecreatetruecolor( $wide, $high );
		if ( ! $small ) {
			return self::too_large();
		}
		imagefilledrectangle( $small, 0, 0, $wide, $high, (int) imagecolorallocate( $small, 255, 255, 255 ) );
		imagecopyresampled( $small, $image, 0, 0, 0, 0, $wide, $high, $width, $height );
		unset( $image );
		ob_start();
		$made = imagejpeg( $small, null, 78 );
		$out  = (string) ob_get_clean();
		if ( ! $made || '' === $out ) {
			return self::not_image();
		}
		return array(
			'type'  => 'image/jpeg',
			'bytes' => $out,
		);
	}

	/**
	 * Whether the memory of this request is enough to open an image.
	 *
	 * @param int $pixels Pixels.
	 * @return bool
	 */
	private static function fits( $pixels ) {
		wp_raise_memory_limit( 'image' );
		$limit = (int) wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		return $limit < 1 || memory_get_usage() + $pixels * 5 + 8 * MB_IN_BYTES < $limit;
	}

	/**
	 * Who may not.
	 *
	 * @return \WP_Error
	 */
	private static function refused() {
		return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ), array( 'status' => 403 ) );
	}

	/**
	 * What is not an image.
	 *
	 * @return \WP_Error
	 */
	private static function not_image() {
		return new \WP_Error( 'faciro_not_image', __( 'This file has no picture to show.', 'facilitated-routines' ), array( 'status' => 415 ) );
	}

	/**
	 * What is too large.
	 *
	 * @return \WP_Error
	 */
	private static function too_large() {
		return new \WP_Error( 'faciro_too_large', __( 'This image is too large to be shown here.', 'facilitated-routines' ), array( 'status' => 413 ) );
	}
}
