<?php
/**
 * The robots.txt of the site, as Google and Bing read it.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Modules\Updates\Reader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RFC 9309: the group of the crawler is used, or else the one for all; the longest rule wins and, when two
 * have the same length, the one that allows.
 */
class RobotsTxt {

	const BYTES = 512000;
	const HOPS  = 5;

	/**
	 * Rules of each crawler: path and whether it allows.
	 *
	 * @var array<string, array<int, array{0: string, 1: bool}>>
	 */
	private $rules = array();

	/**
	 * Reads the file of the site.
	 *
	 * @return array{rules: array<string, array<int, array{0: string, 1: bool}>>|null, status: int} Null when it is not known.
	 */
	public static function fetch() {
		$home = wp_parse_url( home_url( '/' ) );
		$url  = ( isset( $home['scheme'] ) ? $home['scheme'] : 'http' ) . '://' . ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/robots.txt';
		$own  = PageReader::bare( $url );
		$code = 0;
		for ( $hop = 0; $hop <= self::HOPS; $hop++ ) {
			$read = Reader::fetch( $url );
			$code = $read['row']['status'];
			if ( $code >= 300 && $code < 400 && '' !== $read['row']['location'] ) {
				$url = \WP_Http::make_absolute_url( $read['row']['location'], $url );
				if ( PageReader::bare( $url ) !== $own ) {
					break;
				}
				continue;
			}
			if ( 200 === $code && null !== $read['response'] ) {
				return array(
					'rules'  => self::parse( (string) wp_remote_retrieve_body( $read['response'] ) ),
					'status' => 200,
				);
			}
			// Without the file nothing is forbidden. "Too many requests" is not an answer.
			return array(
				'rules'  => $code >= 400 && $code < 500 && 429 !== $code ? array() : null,
				'status' => $code,
			);
		}
		return array(
			'rules'  => null,
			'status' => $code,
		);
	}

	/**
	 * Takes the rules already read.
	 *
	 * @param array<string, array<int, array{0: string, 1: bool}>> $rules Rules of parse().
	 */
	public function __construct( array $rules ) {
		$this->rules = $rules;
	}

	/**
	 * Rules of the crawlers that matter here.
	 *
	 * @param string $text File.
	 * @return array<string, array<int, array{0: string, 1: bool}>>
	 */
	public static function parse( $text ) {
		$text   = substr( (string) preg_replace( '/^\xEF\xBB\xBF/', '', $text ), 0, self::BYTES );
		$groups = array();
		$names  = array();
		$closed = true;
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$line = trim( explode( '#', (string) $line, 2 )[0] );
			if ( ! preg_match( '/^([a-z-]+)\s*:\s*(.*)$/i', $line, $match ) ) {
				continue;
			}
			$key = strtolower( $match[1] );
			if ( 'user-agent' === $key ) {
				if ( $closed ) {
					$names  = array();
					$closed = false;
				}
				$name    = '*' === substr( $match[2], 0, 1 ) ? '*' : ( preg_match( '/^[a-z_-]+/i', $match[2], $token ) ? strtolower( $token[0] ) : '' );
				$names[] = $name;
				if ( ! isset( $groups[ $name ] ) ) {
					$groups[ $name ] = array();
				}
			} elseif ( 'allow' === $key || 'disallow' === $key ) {
				$closed = true;
				if ( '' === $match[2] ) {
					continue;
				}
				foreach ( $names as $name ) {
					$groups[ $name ][] = array( self::encode( $match[2] ), 'allow' === $key );
				}
			}
		}
		$out = array();
		foreach ( Directives::AGENTS as $agent ) {
			$out[ $agent ] = array();
			// Bing falls back to the group of its previous crawler before the one for all.
			foreach ( 'bingbot' === $agent ? array( 'bingbot', 'msnbot', '*' ) : array( $agent, '*' ) as $name ) {
				if ( isset( $groups[ $name ] ) ) {
					$out[ $agent ] = $groups[ $name ];
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Rule that keeps a crawler out of an address, or an empty string.
	 *
	 * @param string $agent Crawler, one of Directives::AGENTS.
	 * @param string $url   Address.
	 * @return string
	 */
	public function blocks( $agent, $url ) {
		$parts = wp_parse_url( $url );
		$path  = self::encode( ( is_array( $parts ) && isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( is_array( $parts ) && isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) );
		$won   = '';
		$size  = -1;
		foreach ( isset( $this->rules[ $agent ] ) ? $this->rules[ $agent ] : array() as $rule ) {
			$length = strlen( $rule[0] );
			if ( ( $length > $size || ( $length === $size && $rule[1] ) ) && self::matches( $rule[0], $path ) ) {
				$size = $length;
				$won  = $rule[1] ? '' : $rule[0];
			}
		}
		return $won;
	}

	/**
	 * Whether a rule reaches a path. Only "*" and a "$" at the end are special.
	 *
	 * @param string $rule Rule.
	 * @param string $path Path with the query.
	 * @return bool
	 */
	public static function matches( $rule, $path ) {
		$end = '$' === substr( $rule, -1 );
		if ( $end ) {
			$rule = substr( $rule, 0, -1 );
		}
		$pieces = explode( '*', $rule );
		$last   = count( $pieces ) - 1;
		$at     = strlen( $pieces[0] );
		if ( 0 !== strncmp( $path, $pieces[0], $at ) ) {
			return false;
		}
		if ( 0 === $last ) {
			return ! $end || strlen( $path ) === $at;
		}
		foreach ( $pieces as $index => $piece ) {
			if ( 0 === $index || '' === $piece ) {
				continue;
			}
			if ( $end && $index === $last ) {
				return strlen( $path ) - strlen( $piece ) >= $at && substr( $path, -strlen( $piece ) ) === $piece;
			}
			$found = strpos( $path, $piece, $at );
			if ( false === $found ) {
				return false;
			}
			$at = $found + strlen( $piece );
		}
		return true;
	}

	/**
	 * One way of writing a path: what is not ASCII is encoded, and the codes are in capital letters.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function encode( $path ) {
		$path = (string) preg_replace_callback(
			'/[^\x21-\x7e]/',
			static function ( $byte ) {
				return rawurlencode( $byte[0] );
			},
			$path
		);
		return (string) preg_replace_callback(
			'/%[0-9a-f]{2}/i',
			static function ( $code ) {
				$char = rawurldecode( $code[0] );
				return preg_match( '/[A-Za-z0-9._~-]/', $char ) ? $char : strtoupper( $code[0] );
			},
			$path
		);
	}
}
