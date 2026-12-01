<?php
/**
 * Links and images of a post.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the stored content. Nothing is rendered: no shortcode or dynamic block runs.
 */
class ContentReader {

	/**
	 * Attributes where lazy loading scripts keep the real address.
	 */
	const LAZY = array( 'data-src', 'data-lazy-src', 'data-original', 'data-full-url' );

	/**
	 * Links of the content, in order.
	 *
	 * @param string $content Stored content.
	 * @return array<int,array{url:string,text:string,title:string|null,internal:bool}> Only links that can be followed, or invalid ones.
	 */
	public static function links( $content ) {
		return false === stripos( $content, '<a' ) ? array() : self::links_of( Markup::tokens( $content ) );
	}

	/**
	 * Links of a list of tokens.
	 *
	 * @param array<int,array<string,mixed>> $tokens Tokens of Markup.
	 * @return array<int,array{url:string,text:string,title:string|null,internal:bool}>
	 */
	public static function links_of( $tokens ) {
		$links = array();
		foreach ( $tokens as $index => $token ) {
			if ( 'tag' !== $token['type'] || 'A' !== $token['name'] || $token['close'] || ! isset( $token['attributes']['href'] ) ) {
				continue;
			}
			$url  = Url::clean( $token['attributes']['href'] );
			$kind = Url::kind( $url );
			if ( 'special' === $kind ) {
				continue;
			}
			$text = '';
			for ( $i = $index + 1; $i < $token['pair']; $i++ ) {
				if ( 'text' === $tokens[ $i ]['type'] ) {
					$text .= $tokens[ $i ]['text'];
				}
			}
			$links[] = array(
				'url'      => $url,
				'text'     => trim( $text ),
				'title'    => isset( $token['attributes']['title'] ) ? $token['attributes']['title'] : null,
				'internal' => 'http' === $kind && Url::is_internal( $url ),
			);
		}
		return $links;
	}

	/**
	 * Images of the content, in order.
	 *
	 * @param string $content Stored content.
	 * @return array<int,array{src:string,lazy:string[],others:string[],token:int}>
	 */
	public static function images( $content ) {
		return false === stripos( $content, '<img' ) ? array() : self::images_of( Markup::tokens( $content ) );
	}

	/**
	 * Images of a list of tokens.
	 *
	 * @param array<int,array<string,mixed>> $tokens Tokens of Markup.
	 * @return array<int,array{src:string,lazy:string[],others:string[],token:int}>
	 */
	public static function images_of( $tokens ) {
		$images  = array();
		$picture = -1;
		$sources = array();
		foreach ( $tokens as $index => $token ) {
			if ( 'tag' !== $token['type'] || $token['close'] ) {
				continue;
			}
			if ( 'PICTURE' === $token['name'] ) {
				$picture = $token['pair'];
				$sources = array();
			} elseif ( 'SOURCE' === $token['name'] && $index < $picture ) {
				$sources = array_merge( $sources, self::srcset( isset( $token['attributes']['srcset'] ) ? $token['attributes']['srcset'] : '' ) );
			} elseif ( 'IMG' === $token['name'] ) {
				$attributes = $token['attributes'];
				$images[]   = array(
					'src'    => isset( $attributes['src'] ) ? Url::clean( $attributes['src'] ) : '',
					'lazy'   => array_values( array_map( array( Url::class, 'clean' ), array_intersect_key( $attributes, array_flip( self::LAZY ) ) ) ),
					'others' => array_merge( self::srcset( isset( $attributes['srcset'] ) ? $attributes['srcset'] : '' ), $index < $picture ? $sources : array() ),
					'token'  => $index,
				);
			}
		}
		return $images;
	}

	/**
	 * Image addresses kept only in the attributes of blocks.
	 *
	 * @param string $content Stored content.
	 * @return string[]
	 */
	public static function block_images( $content ) {
		if ( ! has_blocks( $content ) ) {
			return array();
		}
		$found = array();
		$queue = parse_blocks( $content );
		while ( $queue ) {
			$block = array_shift( $queue );
			$queue = array_merge( $queue, $block['innerBlocks'] );
			if ( ! is_array( $block['attrs'] ) ) {
				continue;
			}
			array_walk_recursive(
				$block['attrs'],
				static function ( $value, $name ) use ( &$found ) {
					if ( ! is_string( $value ) || ! in_array( $name, array( 'url', 'mediaUrl', 'sourceUrl' ), true ) ) {
						return;
					}
					$type = wp_check_filetype( (string) wp_parse_url( $value, PHP_URL_PATH ) );
					if ( in_array( strtolower( (string) $type['ext'] ), array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ), true ) || '.svg' === strtolower( substr( $value, -4 ) ) ) {
						$found[] = Url::clean( $value );
					}
				}
			);
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Addresses of a srcset attribute.
	 *
	 * @param string $value Attribute value.
	 * @return string[]
	 */
	private static function srcset( $value ) {
		$found = array();
		$value = trim( $value );
		while ( '' !== $value ) {
			$value   = ltrim( $value, " ,\t\r\n\f" );
			$length  = strcspn( $value, " \t\r\n\f" );
			$address = substr( $value, 0, $length );
			$value   = substr( $value, $length );
			if ( ',' === substr( $address, -1 ) ) {
				$address = rtrim( $address, ',' );
			} else {
				$comma = strpos( $value, ',' );
				$value = false === $comma ? '' : substr( $value, $comma + 1 );
			}
			if ( '' !== $address ) {
				$found[] = Url::clean( $address );
			}
		}
		return $found;
	}
}
