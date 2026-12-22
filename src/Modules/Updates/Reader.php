<?php
/**
 * What a visitor receives from a page of this site.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Updates;

use FacilitatedRoutines\Modules\Links\AddressPolicy;
use FacilitatedRoutines\Security\SafeHttp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One request, without cookies and without following redirects.
 */
class Reader {

	const SECONDS   = 8;
	const MAX_BYTES = 3145728;

	/**
	 * Crawlers whose own directives count, besides the ones for all.
	 */
	const AGENTS = array( 'googlebot', 'bingbot' );

	/**
	 * Reads a page.
	 *
	 * @param string $url Address, already accepted by Pages.
	 * @return array{url: string, status: int, type: string|null, location: string, title: string|null, noindex: bool|null, canonical: string|null, cached: bool, error: string}
	 */
	public static function read( $url ) {
		$read     = self::fetch( $url );
		$row      = $read['row'];
		$response = $read['response'];
		if ( '' === $row['error'] && null !== $response && in_array( $row['type'], array( 'text/html', 'application/xhtml+xml' ), true ) ) {
			$row = array_merge( $row, self::parse( (string) wp_remote_retrieve_body( $response ), self::headers( $response, 'x-robots-tag' ), self::headers( $response, 'link' ) ) );
		}
		return $row;
	}

	/**
	 * Asks for an address of this site.
	 *
	 * @param string $url     Address.
	 * @param string $method  GET or HEAD.
	 * @param int    $seconds Limit of time.
	 * @return array{row: array{url: string, status: int, type: string|null, location: string, title: string|null, noindex: bool|null, canonical: string|null, cached: bool, error: string}, response: array<string, mixed>|null}
	 */
	public static function fetch( $url, $method = 'GET', $seconds = self::SECONDS ) {
		$row      = array(
			'url'       => $url,
			'status'    => 0,
			'type'      => null,
			'location'  => '',
			'title'     => null,
			'noindex'   => null,
			'canonical' => null,
			'cached'    => false,
			'error'     => '',
		);
		$policy   = new AddressPolicy();
		$examined = $policy->examine( $url );
		if ( '' !== $examined['reason'] ) {
			$row['error'] = 'connection';
			return array(
				'row'      => $row,
				'response' => null,
			);
		}
		$sent     = SafeHttp::send(
			$method,
			$url,
			$examined['pin'],
			self::MAX_BYTES,
			array(
				'timeout'    => $seconds,
				'user-agent' => 'FacilitatedRoutines/' . FACIRO_VERSION . '; ' . home_url(),
				'headers'    => array(
					'Accept'        => 'text/html,*/*;q=0.5',
					'Cache-Control' => 'no-cache',
					'Pragma'        => 'no-cache',
				),
			)
		);
		$response = $sent['response'];
		if ( is_wp_error( $response ) ) {
			$row['status'] = $sent['cut'];
			$row['error']  = $sent['cut'] ? 'large' : ( preg_match( '/cURL error 28\b|timed out/i', $response->get_error_message() ) ? 'timeout' : 'connection' );
			return array(
				'row'      => $row,
				'response' => null,
			);
		}
		$row['status']   = (int) wp_remote_retrieve_response_code( $response );
		$row['location'] = self::text( self::header( $response, 'location' ), 500 );
		$row['cached']   = self::cached( $response );
		if ( in_array( $row['status'], array( 401, 403, 429 ), true ) || $row['status'] >= 500 ) {
			// A refusal or an error is not the page: only its status is compared, and it is said.
			$row['error'] = 'refused';
			return array(
				'row'      => $row,
				'response' => $response,
			);
		}
		$row['type'] = strtolower( trim( (string) preg_replace( '/;.*$/', '', self::header( $response, 'content-type' ) ) ) );
		return array(
			'row'      => $row,
			'response' => $response,
		);
	}

	/**
	 * Title, noindex and canonical of a page.
	 *
	 * @param string   $html   Page.
	 * @param string[] $robots Headers X-Robots-Tag.
	 * @param string[] $links  Headers Link.
	 * @return array{title: string, noindex: bool, canonical: string}
	 */
	public static function parse( $html, array $robots = array(), array $links = array() ) {
		$title     = null;
		$noindex   = false;
		$canonical = array();
		$in_head   = true;
		$template  = 0;
		foreach ( $robots as $value ) {
			$noindex = $noindex || self::header_noindex( $value );
		}
		foreach ( $links as $value ) {
			preg_match_all( '/<([^>]*)>\s*((?:;[^,<]*)*)/', $value, $found, PREG_SET_ORDER );
			foreach ( $found as $link ) {
				if ( preg_match( '/;\s*rel\s*=\s*(?:"[^"]*\bcanonical\b[^"]*"|canonical\b)/i', $link[2] ) ) {
					$canonical[] = trim( $link[1] );
				}
			}
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$name = $tags->get_tag();
			if ( 'TEMPLATE' === $name ) {
				$template = max( 0, $template + ( $tags->is_tag_closer() ? -1 : 1 ) );
			}
			if ( 'BODY' === $name || ( 'HEAD' === $name && $tags->is_tag_closer() ) ) {
				$in_head = false;
			}
			if ( $template || $tags->is_tag_closer() ) {
				continue;
			}
			if ( 'TITLE' === $name && null === $title && $in_head ) {
				$title = $tags->get_modifiable_text();
			} elseif ( 'META' === $name ) {
				$about   = $tags->get_attribute( 'name' );
				$content = $tags->get_attribute( 'content' );
				if ( is_string( $about ) && is_string( $content ) && in_array( strtolower( trim( $about ) ), array_merge( array( 'robots' ), self::AGENTS ), true ) ) {
					$noindex = $noindex || self::blocks( $content );
				}
			} elseif ( 'LINK' === $name && $in_head ) {
				$rel  = $tags->get_attribute( 'rel' );
				$href = $tags->get_attribute( 'href' );
				if ( is_string( $rel ) && is_string( $href ) && in_array( 'canonical', self::words( $rel ), true ) ) {
					$canonical[] = trim( $href );
				}
			}
		}
		return array(
			'title'     => self::text( trim( (string) preg_replace( '/\s+/u', ' ', wp_check_invalid_utf8( (string) $title, true ) ) ), 300 ),
			'noindex'   => $noindex,
			'canonical' => self::text( implode( ' | ', array_unique( $canonical ) ), 500 ),
		);
	}

	/**
	 * Whether a header X-Robots-Tag takes the page out of the index. A directive of another crawler does not count.
	 *
	 * @param string $value Header.
	 * @return bool
	 */
	private static function header_noindex( $value ) {
		$agent = '';
		foreach ( explode( ',', strtolower( $value ) ) as $part ) {
			$part = trim( $part );
			if ( preg_match( '/^([a-z0-9_-]+)\s*:\s*(.*)$/', $part, $match ) && ! in_array( $match[1], array( 'unavailable_after', 'max-snippet', 'max-image-preview', 'max-video-preview' ), true ) ) {
				$agent = $match[1];
				$part  = $match[2];
			}
			if ( self::blocks( $part ) && ( '' === $agent || in_array( $agent, self::AGENTS, true ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a list of directives has noindex or none.
	 *
	 * @param string $content Directives.
	 * @return bool
	 */
	private static function blocks( $content ) {
		return array() !== array_intersect( array( 'noindex', 'none' ), self::words( $content ) );
	}

	/**
	 * Words of a text, in lower case.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function words( $text ) {
		return (array) preg_split( '/[,\s]+/', strtolower( trim( $text ) ) );
	}

	/**
	 * Whether the answer says it came from a cache: it may be older than the update.
	 *
	 * @param array<string, mixed> $response Answer.
	 * @return bool
	 */
	private static function cached( array $response ) {
		if ( (int) self::header( $response, 'age' ) > 0 ) {
			return true;
		}
		foreach ( array( 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'x-fastcgi-cache', 'x-varnish-cache', 'x-cache-status', 'x-kinsta-cache' ) as $name ) {
			if ( preg_match( '/\b(hit|stale|updating|revalidated)\b/i', self::header( $response, $name ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Values of a header.
	 *
	 * @param array<string, mixed> $response Answer.
	 * @param string               $name     Header.
	 * @return string[]
	 */
	public static function headers( array $response, $name ) {
		return array_values( array_diff( array_map( 'strval', (array) wp_remote_retrieve_header( $response, $name ) ), array( '' ) ) );
	}

	/**
	 * Last value of a header.
	 *
	 * @param array<string, mixed> $response Answer.
	 * @param string               $name     Header.
	 * @return string
	 */
	private static function header( array $response, $name ) {
		$values = self::headers( $response, $name );
		return $values ? (string) end( $values ) : '';
	}

	/**
	 * A text that can be stored, with a limit.
	 *
	 * @param string $text Text.
	 * @param int    $size Characters.
	 * @return string
	 */
	private static function text( $text, $size ) {
		$text = wp_check_invalid_utf8( $text, true );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $size, 'UTF-8' ) : substr( $text, 0, $size );
	}
}
