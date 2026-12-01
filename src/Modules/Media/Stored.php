<?php
/**
 * Stored values, read as data.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the format PHP uses to store arrays without the function that could create objects. An object
 * becomes the list of its properties; a reference becomes null.
 */
class Stored {

	const MAX_DEPTH = 100;

	/**
	 * Value.
	 *
	 * @var string
	 */
	private $text;

	/**
	 * Position.
	 *
	 * @var int
	 */
	private $at = 0;

	/**
	 * Reads a value.
	 *
	 * @param string $text Value.
	 * @return array<int|string, mixed>|null Null when it is not a valid array or object.
	 */
	public static function read( $text ) {
		$reader = new self( $text );
		try {
			$data = $reader->value( 0 );
		} catch ( \UnexpectedValueException $error ) {
			return null;
		}
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Keeps the value.
	 *
	 * @param string $text Value.
	 */
	private function __construct( $text ) {
		$this->text = $text;
	}

	/**
	 * One value.
	 *
	 * @param int $depth Depth.
	 * @return mixed
	 * @throws \UnexpectedValueException When the format is not valid.
	 */
	private function value( $depth ) {
		$type = substr( $this->text, $this->at, 1 );
		if ( $depth > self::MAX_DEPTH ) {
			throw new \UnexpectedValueException( 'depth' );
		}
		if ( 'N' === $type ) {
			$this->at += 2;
			return null;
		}
		$this->at += 2;
		switch ( $type ) {
			case 'i':
			case 'b':
				return (int) $this->until( ';' );
			case 'd':
				return (float) $this->until( ';' );
			case 'r':
			case 'R':
				$this->until( ';' );
				return null;
			case 'E':
			case 's':
				$string    = $this->string();
				$this->at += 1;
				return $string;
			case 'a':
				return $this->items( $depth );
			case 'O':
				$this->string();
				$this->at += 1;
				return $this->items( $depth );
			case 'C':
				$this->string();
				$this->at += 1;
				$size      = (int) $this->until( ':' );
				if ( $size < 0 ) {
					throw new \UnexpectedValueException( 'size' ); // It would go back, and read the same again and again.
				}
				$inside    = substr( $this->text, $this->at + 1, $size );
				$this->at += $size + 2;
				return array( $inside );
		}
		throw new \UnexpectedValueException( 'type' );
	}

	/**
	 * Items of an array, from its number of items on.
	 *
	 * @param int $depth Depth.
	 * @return array<int|string, mixed>
	 * @throws \UnexpectedValueException When the format is not valid.
	 */
	private function items( $depth ) {
		$total = (int) $this->until( ':' );
		if ( '{' !== substr( $this->text, $this->at, 1 ) || $total > strlen( $this->text ) ) {
			throw new \UnexpectedValueException( 'items' );
		}
		++$this->at;
		$out = array();
		for ( $i = 0; $i < $total; $i++ ) {
			$key = $this->value( $depth + 1 );
			if ( ! is_int( $key ) && ! is_string( $key ) ) {
				throw new \UnexpectedValueException( 'key' );
			}
			$out[ $key ] = $this->value( $depth + 1 );
		}
		if ( '}' !== substr( $this->text, $this->at, 1 ) ) {
			throw new \UnexpectedValueException( 'end' );
		}
		++$this->at;
		return $out;
	}

	/**
	 * A string with its size, up to the closing quote.
	 *
	 * @return string
	 * @throws \UnexpectedValueException When the size is not the one of the text.
	 */
	private function string() {
		$size = (int) $this->until( ':' );
		if ( $size < 0 || '"' !== substr( $this->text, $this->at, 1 ) || '"' !== substr( $this->text, $this->at + 1 + $size, 1 ) ) {
			throw new \UnexpectedValueException( 'string' );
		}
		$string    = (string) substr( $this->text, $this->at + 1, $size );
		$this->at += $size + 2;
		return $string;
	}

	/**
	 * What comes before a mark.
	 *
	 * @param string $mark Mark.
	 * @return string
	 * @throws \UnexpectedValueException When the mark does not come.
	 */
	private function until( $mark ) {
		$end = $this->at <= strlen( $this->text ) ? strpos( $this->text, $mark, $this->at ) : false;
		if ( false === $end || $end - $this->at > 40 ) {
			throw new \UnexpectedValueException( 'mark' );
		}
		$text     = substr( $this->text, $this->at, $end - $this->at );
		$this->at = $end + 1;
		return $text;
	}
}
