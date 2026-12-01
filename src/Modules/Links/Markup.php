<?php
/**
 * Reads the stored content without changing it.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the content into a list of tags, texts and block delimiters, each one with its position
 * in bytes, so that a removal can take out a piece and leave every other byte as it was.
 */
class Markup extends \WP_HTML_Tag_Processor {

	/**
	 * Attributes used by the readers.
	 */
	const ATTRIBUTES = array( 'href', 'src', 'srcset', 'data-src', 'data-lazy-src', 'data-original', 'data-full-url', 'title', 'alt' );

	/**
	 * Tokens of the content.
	 *
	 * Every token has type (tag, text, block or other), name, close, start, end and pair (index of the
	 * token that closes or opens it, or -1). Tags have attributes; block delimiters have void.
	 *
	 * @param string $content Stored content.
	 * @return array<int,array<string,mixed>>
	 */
	public static function tokens( $content ) {
		$reader = new self( $content );
		$tokens = array();
		while ( $reader->next_token() ) {
			$token = $reader->current_token();
			if ( $token ) {
				$tokens[] = $token;
			}
		}
		return self::pair( $tokens );
	}

	/**
	 * Reads the current token.
	 *
	 * @return array<string,mixed>|null
	 */
	private function current_token() {
		if ( ! $this->set_bookmark( 'faciro' ) ) {
			return null;
		}
		$span  = $this->bookmarks['faciro'];
		$token = array(
			'type'  => 'other',
			'name'  => '',
			'close' => false,
			'start' => $span->start,
			'end'   => $span->start + $span->length,
			'pair'  => -1,
		);
		$type  = $this->get_token_type();
		if ( '#tag' === $type ) {
			$token['type']  = 'tag';
			$token['name']  = (string) $this->get_tag();
			$token['close'] = $this->is_tag_closer();
			if ( ! $token['close'] ) {
				$token['attributes'] = array();
				foreach ( self::ATTRIBUTES as $name ) {
					$value = $this->get_attribute( $name );
					if ( is_string( $value ) ) {
						$token['attributes'][ $name ] = $value;
					} elseif ( true === $value && 'alt' === $name ) {
						$token['attributes'][ $name ] = '';
					}
				}
			}
		} elseif ( '#text' === $type ) {
			$token['type'] = 'text';
			$token['text'] = $this->get_modifiable_text();
		} elseif ( '#comment' === $type && self::COMMENT_AS_HTML_COMMENT === $this->get_comment_type() ) {
			$token = $this->block_token( $token, trim( $this->get_modifiable_text() ) );
		}
		return $token;
	}

	/**
	 * Recognizes a block delimiter.
	 *
	 * @param array<string,mixed> $token Token.
	 * @param string              $text  Text of the comment.
	 * @return array<string,mixed>
	 */
	private function block_token( $token, $text ) {
		$close = 0 === strpos( $text, '/wp:' );
		if ( ! $close && 0 !== strpos( $text, 'wp:' ) ) {
			return $token;
		}
		$text = substr( $text, $close ? 4 : 3 );
		$name = substr( $text, 0, strcspn( $text, " \t\r\n\f" ) );
		if ( '' === $name ) {
			return $token;
		}
		$token['type']  = 'block';
		$token['name']  = false === strpos( $name, '/' ) ? 'core/' . $name : $name;
		$token['close'] = $close;
		$token['void']  = ! $close && '/' === substr( $text, -1 );
		return $token;
	}

	/**
	 * Links each opening to its closing.
	 *
	 * @param array<int,array<string,mixed>> $tokens Tokens.
	 * @return array<int,array<string,mixed>>
	 */
	private static function pair( $tokens ) {
		$open   = array();
		$nested = false;
		foreach ( $tokens as $index => $token ) {
			$is_block = 'block' === $token['type'];
			if ( ! $is_block && ( 'tag' !== $token['type'] || ! in_array( $token['name'], array( 'A', 'FIGURE', 'FIGCAPTION', 'PICTURE' ), true ) ) ) {
				continue;
			}
			$key = $is_block ? 'block' : $token['name'];
			if ( $is_block && ! empty( $token['void'] ) ) {
				continue;
			}
			if ( ! $token['close'] ) {
				// A link inside a link ends the first one: which end belongs to which is not certain.
				if ( 'A' === $key && ( $nested || ! empty( $open[ $key ] ) ) ) {
					$open[ $key ] = array();
					$nested       = true;
					continue;
				}
				$open[ $key ][] = $index;
				continue;
			}
			if ( 'A' === $key && $nested ) {
				$nested = false;
				continue;
			}
			if ( empty( $open[ $key ] ) ) {
				continue;
			}
			$opening = array_pop( $open[ $key ] );
			if ( $is_block && $tokens[ $opening ]['name'] !== $token['name'] ) {
				// Delimiters out of order: no block of the content is trusted.
				$open[ $key ][] = $opening;
				continue;
			}
			$tokens[ $opening ]['pair'] = $index;
			$tokens[ $index ]['pair']   = $opening;
		}
		return $tokens;
	}

	/**
	 * Innermost block around a token.
	 *
	 * @param array<int,array<string,mixed>> $tokens Tokens.
	 * @param int                            $index  Index of the token.
	 * @return int Index of the opening delimiter, or -1 when there is none.
	 */
	public static function block_around( $tokens, $index ) {
		$found = -1;
		for ( $i = 0; $i < $index; $i++ ) {
			if ( 'block' === $tokens[ $i ]['type'] && ! $tokens[ $i ]['close'] && $tokens[ $i ]['pair'] > $index ) {
				$found = $i;
			}
		}
		return $found;
	}

	/**
	 * Tells whether every block delimiter has its pair.
	 *
	 * @param array<int,array<string,mixed>> $tokens Tokens.
	 * @return bool
	 */
	public static function blocks_are_balanced( $tokens ) {
		foreach ( $tokens as $token ) {
			if ( 'block' === $token['type'] && empty( $token['void'] ) && $token['pair'] < 0 ) {
				return false;
			}
		}
		return true;
	}
}
