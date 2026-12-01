<?php
/**
 * State of an image address.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A file of this site is looked for on the disk, always inside the folder its address points to.
 * Everything else goes to the same checker as the links.
 */
class ImageChecker {

	/**
	 * Checker of the run.
	 *
	 * @var Checker
	 */
	private $checker;

	/**
	 * Folder by address, longest first.
	 *
	 * @var array<string,string>|null
	 */
	private $roots = null;

	/**
	 * Presence of the file by address.
	 *
	 * @var array<string,bool>
	 */
	private $files = array();

	/**
	 * Starts with the checker of the run.
	 *
	 * @param Checker $checker Checker.
	 */
	public function __construct( $checker ) {
		$this->checker = $checker;
	}

	/**
	 * State of an image address.
	 *
	 * @param string $url  Clean address.
	 * @param string $base Address of the page, for the relative ones.
	 * @return string
	 */
	public function state( $url, $base = '' ) {
		$kind = Url::kind( $url );
		if ( 'http' !== $kind ) {
			return 'invalid' === $kind ? Checker::INVALID : Checker::OK;
		}
		$absolute = Url::absolute( $url, $base );
		return $this->file_exists( $absolute ) ? Checker::OK : $this->checker->check( $absolute );
	}

	/**
	 * Tells whether no address of an image shows anything, as answered by the servers.
	 * A time limit, a refused connection or any other doubt keeps the image.
	 *
	 * @param array{src:string,lazy:string[],others:string[],token:int} $image Image of ContentReader.
	 * @return bool
	 */
	public function is_missing( $image ) {
		if ( '' === $image['src'] ) {
			return false;
		}
		foreach ( array_unique( array_merge( array( $image['src'] ), $image['lazy'], $image['others'] ) ) as $url ) {
			// The page of a relative address is not certain here.
			if ( 'http' !== Url::kind( $url ) || Url::is_path_relative( $url ) || ! Checker::is_confirmed_missing( $this->state( $url ) ) || $this->is_served_elsewhere( Url::absolute( $url ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Tells whether the media library shows a file of this site from another address: the stored
	 * address answers 404, and the page still shows the image.
	 *
	 * @param string $url Absolute address.
	 * @return bool
	 */
	public function is_served_elsewhere( $url ) {
		if ( ! Url::is_internal( $url ) ) {
			return false;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		foreach ( array( $path, (string) preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $path ), (string) preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '-scaled$1', $path ) ) as $candidate ) {
			$id = attachment_url_to_postid( home_url( rawurldecode( $this->inside_home( $candidate ) ) ) );
			if ( $id ) {
				return ! Url::is_internal( (string) wp_get_attachment_url( $id ) );
			}
		}
		return false;
	}

	/**
	 * Path without the folder of the home address.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private function inside_home( $path ) {
		$folder = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		return '' !== $folder && 0 === strpos( $path, $folder . '/' ) ? substr( $path, strlen( $folder ) ) : $path;
	}

	/**
	 * Looks for the file of an address of this site.
	 *
	 * @param string $url Absolute address.
	 * @return bool
	 */
	private function file_exists( $url ) {
		if ( ! isset( $this->files[ $url ] ) ) {
			$this->files[ $url ] = Url::is_internal( $url ) && $this->file_in_root( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		}
		return $this->files[ $url ];
	}

	/**
	 * Looks for a file inside the folder its path belongs to.
	 *
	 * @param string $path Path of the address.
	 * @return bool
	 */
	private function file_in_root( $path ) {
		$path = rawurldecode( $path );
		if ( false !== strpos( $path, "\0" ) || false !== strpos( $path, '\\' ) || in_array( '..', explode( '/', $path ), true ) ) {
			return false;
		}
		foreach ( $this->roots() as $prefix => $folder ) {
			if ( 0 !== strpos( $path, $prefix ) ) {
				continue;
			}
			$root = realpath( $folder );
			$file = false === $root ? false : realpath( $root . '/' . substr( $path, strlen( $prefix ) ) );
			if ( false !== $file && 0 === strpos( wp_normalize_path( $file ), trailingslashit( wp_normalize_path( $root ) ) ) && is_file( $file ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Folders of this site, by the path of their address.
	 *
	 * @return array<string,string>
	 */
	private function roots() {
		if ( null === $this->roots ) {
			$uploads     = wp_get_upload_dir();
			$this->roots = array();
			foreach ( array(
				array( $uploads['baseurl'], $uploads['basedir'] ),
				array( content_url(), WP_CONTENT_DIR ),
				array( includes_url(), ABSPATH . WPINC ),
			) as $pair ) {
				if ( Url::is_internal( $pair[0] ) ) {
					$this->roots[ trailingslashit( rawurldecode( (string) wp_parse_url( $pair[0], PHP_URL_PATH ) ) ) ] = $pair[1];
				}
			}
		}
		return $this->roots;
	}
}
