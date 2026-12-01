<?php
/**
 * Address without what could identify a person.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Traffic;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The visitor chooses the address, so it is stored without query string, and the parts that look like an
 * e-mail, a phone or document number, an IP address, a key or the words of a search are replaced by a mark.
 */
class Path {

	const MARK  = '[hidden]';
	const CHARS = 500;
	const BYTES = 4000;

	/**
	 * Path to store.
	 *
	 * @param mixed $address URL or path, as requested.
	 * @return string Starts with a slash.
	 */
	public static function clean( $address ) {
		$path = is_string( $address ) ? substr( $address, 0, self::BYTES ) : '';
		$path = self::decode( (string) preg_replace( '~^[a-z][a-z0-9+.-]*://[^/?#]*~i', '', $path ) );
		// What follows these marks is a query, a fragment or a parameter, also when it came encoded.
		$path  = (string) preg_replace( '/[?#;&].*$/s', '', str_replace( '\\', '/', $path ) );
		$path  = (string) preg_replace( '~/{2,}~', '/', $path );
		$parts = explode( '/', trim( $path, '/' ) );
		$after = self::bases();
		$out   = array();
		foreach ( $parts as $index => $part ) {
			if ( $index && in_array( strtolower( $parts[ $index - 1 ] ), $after, true ) ) {
				$out[] = self::MARK; // Words of a search or name of an author: nothing more of the address stays.
				break;
			}
			$out[] = self::mask( $part );
		}
		$clean = '/' . implode( '/', $out );
		if ( '/' !== $clean && '/' === substr( $path, -1 ) && count( $out ) === count( $parts ) ) {
			$clean .= '/';
		}
		return mb_substr( $clean, 0, self::CHARS );
	}

	/**
	 * Decodes, also what was encoded more than once, and takes out what is not text.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function decode( $path ) {
		for ( $i = 0; $i < 6; $i++ ) {
			$next = rawurldecode( $path );
			if ( $next === $path ) {
				break;
			}
			$path = $next;
		}
		if ( 1 !== preg_match( '//u', $path ) ) {
			$path = (string) preg_replace( '/[\x80-\xFF]/', '_', $path );
		}
		return (string) preg_replace( '/[\p{C}\p{Z}]+/u', ' ', $path );
	}

	/**
	 * Replaces what could identify a person in one part of the path.
	 *
	 * @param string $part Part.
	 * @return string
	 */
	private static function mask( $part ) {
		// An e-mail (also with the sign written in another way) or an IPv6 address.
		if ( preg_match( '/@|\x{FF20}|\x{FE6B}|\[at\]|\(at\)/iu', $part ) || preg_match( '/^\[?[0-9a-f]{0,4}(:[0-9a-f]{0,4}){2,7}\]?$/i', $part ) ) {
			return self::MARK;
		}
		preg_match_all( '/[A-Za-z0-9]{10,}/', $part, $found );
		foreach ( $found[0] as $text ) {
			if ( self::is_key( $text ) ) {
				return self::MARK;
			}
		}
		$part = (string) preg_replace( '/=.*$/s', '=' . self::MARK, $part );
		$part = (string) preg_replace( '/(?<!\d)\d{1,3}(?:\.\d{1,3}){3}(?!\d)/', self::MARK, $part );
		$part = (string) preg_replace( '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', self::MARK, $part );
		$part = (string) preg_replace_callback(
			'/\d[\d.()_ +-]*\d/',
			static function ( $found ) {
				$digits = strlen( (string) preg_replace( '/\D/', '', $found[0] ) );
				return $digits >= 9 || ( 8 === $digits && 8 === strlen( $found[0] ) && ! preg_match( '/^(19|20)/', $found[0] ) ) ? self::MARK : $found[0];
			},
			$part
		);
		return $part;
	}

	/**
	 * Whether a run of letters and numbers looks like a key: long, with letters of both cases, or with
	 * letters and numbers alternating.
	 *
	 * @param string $text Letters and numbers, 10 or more.
	 * @return bool
	 */
	private static function is_key( $text ) {
		if ( ! preg_match( '/\d/', $text ) || ! preg_match( '/[A-Za-z]/', $text ) ) {
			return false;
		}
		return strlen( $text ) >= 20 || ( strlen( $text ) >= 16 && preg_match( '/^[0-9a-f]+$/i', $text ) ) || ( preg_match( '/[a-z]/', $text ) && preg_match( '/[A-Z]/', $text ) ) || preg_match_all( '/\d(?=[a-z])|[a-z](?=\d)/i', $text ) >= 5;
	}

	/**
	 * Parts of the path followed by words of the visitor or by the name of an author.
	 *
	 * @return string[]
	 */
	private static function bases() {
		global $wp_rewrite;
		$bases = array( 'search', 'author' );
		if ( $wp_rewrite instanceof \WP_Rewrite ) {
			$bases[] = strtolower( trim( (string) $wp_rewrite->search_base, '/' ) );
			$bases[] = strtolower( trim( (string) $wp_rewrite->author_base, '/' ) );
		}
		return array_filter( $bases );
	}
}
