<?php
/**
 * Everything the checks need to know about a page, in one reading.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Modules\Updates\Reader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the page that is served, as a crawler that does not run JavaScript receives it.
 */
class PageReader {

	const HEADINGS = 300;

	/**
	 * Parts of a page that are not its content.
	 */
	const AROUND = array( 'NAV', 'HEADER', 'FOOTER', 'ASIDE', 'NOSCRIPT', 'TEMPLATE', 'SVG', 'DIALOG' );

	/**
	 * Parts whose headings and images do not count.
	 */
	const UNSEEN = array( 'NOSCRIPT', 'TEMPLATE', 'SVG' );

	/**
	 * What may be in the head. The first other tag ends it, as in the browsers.
	 */
	const HEAD = array( 'HTML', 'HEAD', 'TITLE', 'META', 'LINK', 'BASE', 'SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE' );

	/**
	 * Reads a page.
	 *
	 * @param string $url Address of this site.
	 * @return array{url: string, status: int, location: string, cached: bool, error: string, facts: array<string, mixed>|null}
	 */
	public static function read( $url ) {
		$read  = Reader::fetch( $url );
		$row   = $read['row'];
		$facts = null;
		$error = $row['error'];
		if ( '' === $error ) {
			if ( $row['status'] >= 300 && $row['status'] < 400 ) {
				$error = 'redirect';
			} elseif ( 200 !== $row['status'] || null === $read['response'] ) {
				$error = 'status';
			} elseif ( ! in_array( $row['type'], array( 'text/html', 'application/xhtml+xml' ), true ) ) {
				$error = 'type';
			} else {
				$facts = self::parse( (string) wp_remote_retrieve_body( $read['response'] ), $url, Reader::headers( $read['response'], 'x-robots-tag' ), Reader::headers( $read['response'], 'link' ) );
			}
		}
		return array(
			'url'      => $url,
			'status'   => $row['status'],
			'location' => $row['location'],
			'cached'   => $row['cached'],
			'error'    => $error,
			'facts'    => $facts,
		);
	}

	/**
	 * Facts of a page.
	 *
	 * @param string   $html   Page.
	 * @param string   $url    Its address.
	 * @param string[] $robots Headers X-Robots-Tag.
	 * @param string[] $links  Headers Link.
	 * @return array{title: string|null, description: string|null, robots: array<int, array<string, mixed>>, canonicals: string[], image: string, image_width: int, headings: array<int, array{0: int, 1: string}>, text: int, scripts: int, lang: string, unsized: int, unsized_first: string, hidden: string[]}
	 */
	public static function parse( $html, $url, array $robots = array(), array $links = array() ) {
		$facts = array(
			'title'         => null,
			'description'   => null,
			'robots'        => array(),
			'canonicals'    => array(),
			'image'         => '',
			'image_width'   => 0,
			'headings'      => array(),
			'text'          => 0,
			'scripts'       => 0,
			'lang'          => '',
			'unsized'       => 0,
			'unsized_first' => '',
			'hidden'        => array(),
		);
		foreach ( $robots as $value ) {
			$facts['robots'] = array_merge( $facts['robots'], Directives::header( $value ) );
		}
		foreach ( $links as $value ) {
			preg_match_all( '/<([^>]*)>\s*((?:;[^,<]*)*)/', $value, $found, PREG_SET_ORDER );
			foreach ( $found as $link ) {
				if ( preg_match( '/;\s*rel\s*=\s*(?:"[^"]*\bcanonical\b[^"]*"|canonical\b)/i', $link[2] ) ) {
					$facts['canonicals'][] = self::absolute( $link[1], $url );
				}
			}
		}

		$tags    = new \WP_HTML_Tag_Processor( $html );
		$in_head = true;
		$inside  = array_fill_keys( self::AROUND, 0 );
		$heading = null;
		$marked  = null;
		$twitter = '';
		while ( $tags->next_token() ) {
			$token = $tags->get_token_type();
			if ( '#text' === $token ) {
				$unseen = self::is_inside( $inside, self::UNSEEN );
				if ( $in_head || $unseen ) {
					continue;
				}
				$text = $tags->get_modifiable_text();
				if ( null !== $heading ) {
					$heading[1] .= $text;
				}
				if ( null !== $marked ) {
					$marked['text'] .= ' ' . $text;
				}
				if ( ! self::is_inside( $inside, self::AROUND ) ) {
					$facts['text'] += self::length( $text );
				}
				continue;
			}
			if ( '#tag' !== $token ) {
				continue;
			}
			$name   = (string) $tags->get_tag();
			$closer = $tags->is_tag_closer();
			if ( isset( $inside[ $name ] ) && ! $tags->has_self_closing_flag() ) {
				$inside[ $name ] = max( 0, $inside[ $name ] + ( $closer ? -1 : 1 ) );
			}
			if ( 'BODY' === $name || ( 'HEAD' === $name && $closer ) || ( $in_head && ! $closer && ! in_array( $name, self::HEAD, true ) && ! self::is_inside( $inside, self::UNSEEN ) ) ) {
				$in_head = false;
			}
			if ( 'MAIN' === $name && ! $closer ) {
				// A menu that was never closed does not swallow the content.
				$inside = array_merge( $inside, array_fill_keys( array( 'NAV', 'HEADER', 'FOOTER', 'ASIDE' ), 0 ) );
			}
			if ( null !== $marked && $name === $marked['tag'] ) {
				$marked['depth'] += $closer ? -1 : 1;
				if ( $marked['depth'] < 1 ) {
					$text = self::text( $marked['text'], 120 );
					if ( '' !== $text && ! $marked['notice'] ) {
						$facts['hidden'][] = $text;
					}
					$marked = null;
				}
			}
			if ( preg_match( '/^H[1-6]$/', $name ) ) {
				if ( null !== $heading ) {
					$facts['headings'][] = array( $heading[0], self::text( $heading[1], 120 ) );
					$heading             = null;
				}
				if ( ! $closer && count( $facts['headings'] ) < self::HEADINGS && ! self::is_inside( $inside, self::UNSEEN ) ) {
					$heading = array( (int) $name[1], self::attribute( $tags, 'aria-label' ) );
				}
			}
			if ( $closer || $inside['TEMPLATE'] ) {
				continue;
			}
			switch ( $name ) {
				case 'HTML':
					$facts['lang'] = '' === $facts['lang'] ? self::attribute( $tags, 'lang' ) : $facts['lang'];
					break;
				case 'TITLE':
					if ( null === $facts['title'] && $in_head ) {
						$facts['title'] = self::text( $tags->get_modifiable_text(), 300 );
					}
					break;
				case 'META':
					$about   = self::attribute( $tags, 'name' );
					$content = self::attribute( $tags, 'content' );
					$row     = Directives::meta( $about, $content );
					if ( null !== $row ) {
						$facts['robots'][] = $row;
					} elseif ( 'description' === strtolower( $about ) && null === $facts['description'] && $in_head ) {
						$facts['description'] = self::text( $content, 1000 );
					}
					$property = strtolower( '' === self::attribute( $tags, 'property' ) ? $about : self::attribute( $tags, 'property' ) );
					if ( in_array( $property, array( 'og:image', 'og:image:url', 'og:image:secure_url' ), true ) && '' === $facts['image'] && '' !== $content ) {
						$facts['image'] = self::absolute( $content, $url );
					} elseif ( 'og:image:width' === $property && ! $facts['image_width'] ) {
						$facts['image_width'] = (int) $content;
					} elseif ( in_array( $property, array( 'twitter:image', 'twitter:image:src' ), true ) && '' === $twitter && '' !== $content ) {
						$twitter = self::absolute( $content, $url );
					}
					break;
				case 'LINK':
					if ( $in_head && in_array( 'canonical', (array) preg_split( '/\s+/', strtolower( self::attribute( $tags, 'rel' ) ) ), true ) && '' !== self::attribute( $tags, 'href' ) ) {
						$facts['canonicals'][] = self::absolute( self::attribute( $tags, 'href' ), $url );
					}
					break;
				case 'SCRIPT':
					$facts['scripts'] += '' === self::attribute( $tags, 'src' ) ? 0 : 1;
					break;
				case 'IMG':
					if ( null !== $heading ) {
						$heading[1] .= ' ' . self::attribute( $tags, 'alt' );
					}
					if ( ! self::is_inside( $inside, self::UNSEEN ) && self::is_unsized( $tags ) ) {
						++$facts['unsized'];
						$facts['unsized_first'] = '' === $facts['unsized_first'] ? self::text( self::attribute( $tags, 'src' ), 300 ) : $facts['unsized_first'];
					}
					break;
			}
			if ( null === $marked && in_array( $name, array( 'SPAN', 'DIV', 'SECTION' ), true ) && null !== $tags->get_attribute( 'data-nosnippet' ) && count( $facts['hidden'] ) < 20 ) {
				$marked = array(
					'tag'    => $name,
					'depth'  => 1,
					'text'   => '',
					// The notice of cookies is marked on purpose.
					'notice' => 1 === preg_match( '/cookie|consent|gdpr|lgpd|\bcmp|cmplz|\bcky|iubenda|onetrust/i', self::attribute( $tags, 'id' ) . ' ' . self::attribute( $tags, 'class' ) ),
				);
			}
			if ( null !== $heading && 'IMG' !== $name && ! preg_match( '/^H[1-6]$/', $name ) ) {
				$heading[1] .= ' ' . self::attribute( $tags, 'aria-label' );
			}
		}
		if ( null !== $heading ) {
			$facts['headings'][] = array( $heading[0], self::text( $heading[1], 120 ) );
		}
		$facts['image']      = '' === $facts['image'] ? $twitter : $facts['image'];
		$facts['canonicals'] = array_values( array_unique( $facts['canonicals'] ) );
		return $facts;
	}

	/**
	 * An address without what does not make another page: scheme, www, capital letters of the host and final slash.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function bare( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['host'] ) ) {
			return $url;
		}
		return (string) preg_replace( '/^www\./', '', strtolower( $parts['host'] ) ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . untrailingslashit( rawurldecode( isset( $parts['path'] ) ? $parts['path'] : '/' ) ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * A text in one line that can be stored, with a limit.
	 *
	 * @param string $text Text.
	 * @param int    $size Characters.
	 * @return string
	 */
	public static function text( $text, $size ) {
		$text = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $size, 'UTF-8' ) : (string) preg_replace( '/^(.{0,' . $size . '}).*$/us', '$1', $text );
	}

	/**
	 * Whether the reading is inside one of some elements.
	 *
	 * @param array<string, int> $inside Open elements.
	 * @param string[]           $names  Elements.
	 * @return bool
	 */
	private static function is_inside( array $inside, array $names ) {
		foreach ( $names as $name ) {
			if ( $inside[ $name ] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Value of an attribute, or an empty string.
	 *
	 * @param \WP_HTML_Tag_Processor $tags Reading.
	 * @param string                 $name Attribute.
	 * @return string
	 */
	private static function attribute( $tags, $name ) {
		$value = $tags->get_attribute( $name );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Whether an image does not say its size, nor its style does.
	 *
	 * @param \WP_HTML_Tag_Processor $tags Reading.
	 * @return bool
	 */
	private static function is_unsized( $tags ) {
		if ( '' !== self::attribute( $tags, 'width' ) && '' !== self::attribute( $tags, 'height' ) ) {
			return false;
		}
		if ( '1' === self::attribute( $tags, 'width' ) || '1' === self::attribute( $tags, 'height' ) || 0 === strpos( self::attribute( $tags, 'src' ), 'data:' ) ) {
			return false;
		}
		$style = strtolower( self::attribute( $tags, 'style' ) );
		return false === strpos( $style, 'aspect-ratio' ) && ! ( preg_match( '/(^|[;\s])width\s*:/', $style ) && preg_match( '/(^|[;\s])height\s*:/', $style ) );
	}

	/**
	 * An address of the page, complete.
	 *
	 * @param string $url  Address.
	 * @param string $base Address of the page.
	 * @return string
	 */
	private static function absolute( $url, $base ) {
		return self::text( \WP_Http::make_absolute_url( trim( $url ), $base ), 1000 );
	}

	/**
	 * Characters of a text, without the spaces around it.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : (int) preg_match_all( '/./us', $text );
	}
}
