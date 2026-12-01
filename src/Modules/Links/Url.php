<?php
/**
 * Addresses found in the content.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves and classifies addresses as a browser would, without requesting them.
 */
class Url {

	/**
	 * Cleans an attribute value: browsers drop these characters before resolving it.
	 *
	 * @param string $value Attribute value, already decoded.
	 * @return string
	 */
	public static function clean( $value ) {
		return trim( str_replace( array( "\t", "\r", "\n" ), '', (string) $value ), " \f\0" );
	}

	/**
	 * Kind of address: http, special (mailto, tel, data, fragment, empty) or invalid.
	 *
	 * @param string $url Clean address.
	 * @return string
	 */
	public static function kind( $url ) {
		if ( '' === $url || '#' === $url[0] ) {
			return 'special';
		}
		if ( preg_match( '#^([a-z][a-z0-9+.\-]*):#i', $url, $match ) ) {
			if ( ! in_array( strtolower( $match[1] ), array( 'http', 'https' ), true ) ) {
				return 'special';
			}
			return '' === self::host( $url ) ? 'invalid' : 'http';
		}
		if ( 0 === strpos( $url, '//' ) ) {
			return '' === self::host( 'http:' . $url ) ? 'invalid' : 'http';
		}
		return 'http';
	}

	/**
	 * Tells whether the address depends on the page where it is.
	 *
	 * @param string $url Clean address.
	 * @return bool
	 */
	public static function is_path_relative( $url ) {
		return '' !== $url && '/' !== $url[0] && ! preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $url );
	}

	/**
	 * Absolute address, with the bytes outside ASCII and the spaces encoded and without the fragment.
	 *
	 * @param string $url  Clean address.
	 * @param string $base Address of the page.
	 * @return string
	 */
	public static function absolute( $url, $base = '' ) {
		if ( ! preg_match( '#^https?:#i', $url ) ) {
			$url = \WP_Http::make_absolute_url( $url, '' === $base ? home_url( '/' ) : $base );
		}
		$url   = explode( '#', $url, 2 )[0];
		$parts = wp_parse_url( $url );
		if ( isset( $parts['host'] ) && preg_match( '/[^\x21-\x7e]/', $parts['host'] ) ) {
			$url = preg_replace( '#^([a-z]+://[^/]*?)' . preg_quote( $parts['host'], '#' ) . '#i', '$1' . self::ascii_host( $parts['host'] ), $url );
		}
		return (string) preg_replace_callback(
			'/[^\x21-\x7e]+/',
			static function ( $bytes ) {
				return rawurlencode( $bytes[0] );
			},
			$url
		);
	}

	/**
	 * Host in lower case, or an empty string.
	 *
	 * @param string $url Absolute address.
	 * @return string
	 */
	public static function host( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Tells whether an address belongs to this site. Relative addresses always do; www is ignored.
	 *
	 * @param string $url Clean address of the http kind.
	 * @return bool
	 */
	public static function is_internal( $url ) {
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'http:' . $url;
		} elseif ( ! preg_match( '#^https?:#i', $url ) ) {
			return true;
		}
		return self::bare_host( self::host( $url ) ) === self::bare_host( self::host( home_url() ) );
	}

	/**
	 * Host without www and without the final dot.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	public static function bare_host( $host ) {
		return (string) preg_replace( '/^www\./', '', rtrim( self::ascii_host( $host ), '.' ) );
	}

	/**
	 * International host in the form used on the network.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private static function ascii_host( $host ) {
		if ( ! preg_match( '/[^\x21-\x7e]/', $host ) ) {
			return $host;
		}
		try {
			return strtolower( \WpOrg\Requests\IdnaEncoder::encode( function_exists( 'mb_strtolower' ) ? mb_strtolower( $host, 'UTF-8' ) : $host ) );
		} catch ( \Exception $error ) {
			return rawurlencode( $host );
		}
	}
}
