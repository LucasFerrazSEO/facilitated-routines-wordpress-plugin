<?php
/**
 * Location recorded inside images.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Erases GPS data of JPEG, WebP and PNG without touching the pixels, the
 * orientation or the credits: the file is not compressed again.
 */
class LocationData {

	const MAX_BYTES = 20971520;
	const MAX_BLOCK = 4194304;
	const MAX_DEPTH = 3;
	const BUDGET    = 67108864;
	const PIECE     = 1048576;
	const SPACES    = " \t\r\n\x0B\x0C";
	const SOI       = "\xFF\xD8\xFF";
	const XMP       = "http://ns.adobe.com/xap/1.0/\0";
	const XMP_MORE  = "http://ns.adobe.com/xmp/extension/\0";
	const SIZES     = array( 1, 1, 1, 2, 4, 8, 1, 1, 2, 4, 8, 4, 8 );

	/**
	 * Work left for the current file, in bytes or their equivalent.
	 *
	 * @var int
	 */
	private static $budget = 0;

	/**
	 * Whether some part of the current file could not be read.
	 *
	 * @var bool
	 */
	private static $partial = false;

	/**
	 * Erases the location of a file. A file beyond the limits stays as it is.
	 *
	 * @param string $path File.
	 * @param bool   $look Only tells whether there is something to erase.
	 * @return bool True when the file has no location at the end.
	 */
	public static function strip( $path, $look = false ) {
		clearstatcache( true, $path );
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		$size = (int) filesize( $path );
		if ( $size > self::MAX_BYTES || self::memory() < $size + 4 * self::PIECE || ! wp_getimagesize( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$bytes         = (string) file_get_contents( $path );
		self::$budget  = self::BUDGET;
		self::$partial = false;
		try {
			if ( self::SOI === substr( $bytes, 0, 3 ) ) {
				$edits = self::jpeg( $bytes, 0, 0 );
			} elseif ( 'RIFF' === substr( $bytes, 0, 4 ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
				$edits = self::webp( $bytes );
			} elseif ( "\x89PNG\r\n\x1A\n" === substr( $bytes, 0, 8 ) ) {
				$edits = self::png( $bytes );
			} else {
				return false;
			}
		} catch ( \LengthException $error ) {
			return false;
		}
		if ( $look ) {
			return (bool) $edits;
		}
		return ( ! $edits || self::put( $path, $bytes, $edits ) ) && self::complete();
	}

	/**
	 * Whether a file has location that can be erased.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public static function has( $path ) {
		return self::strip( $path, true );
	}

	/**
	 * Whether every part of the current file was read.
	 *
	 * @return bool
	 */
	private static function complete() {
		return ! self::$partial;
	}

	/**
	 * Memory that can still be used.
	 *
	 * @return int
	 */
	private static function memory() {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		return $limit > 0 ? (int) max( 0, $limit - memory_get_usage( true ) ) : PHP_INT_MAX;
	}

	/**
	 * Counts work, so that a crafted file cannot hold the request.
	 *
	 * @param int $cost Bytes or their equivalent.
	 * @return void
	 * @throws \LengthException When the limit is reached.
	 */
	private static function spend( $cost ) {
		self::$budget -= $cost;
		if ( self::$budget < 0 ) {
			throw new \LengthException( 'work' );
		}
	}

	/**
	 * Counts a block that will be read and copied.
	 *
	 * @param int $size Bytes.
	 * @return void
	 * @throws \LengthException When the block is too large.
	 */
	private static function block( $size ) {
		if ( $size > self::MAX_BLOCK || self::memory() < 10 * $size ) {
			throw new \LengthException( 'block' );
		}
		self::spend( $size );
	}

	/**
	 * Replaces the file at once.
	 *
	 * @param string                                       $path  File.
	 * @param string                                       $bytes Current content.
	 * @param array<int, array{0: int, 1: int, 2: string}> $edits Position, size and new content, in order.
	 * @return bool
	 */
	private static function put( $path, $bytes, $edits ) {
		if ( ! wp_is_writable( dirname( $path ) ) || ! wp_is_writable( $path ) ) {
			return false;
		}
		$mode = fileperms( $path ) & 0777;
		$temp = $path . '-faciro-' . wp_generate_password( 8, false );
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Local file, replaced at once; every result is checked.
		$file = @fopen( $temp, 'xb' );
		if ( ! $file ) {
			return false;
		}
		$done = self::copy( $file, $bytes, $edits );
		$done = @fclose( $file ) && $done;
		$same = fileowner( $temp ) === fileowner( $path ) && filegroup( $temp ) === filegroup( $path );
		$done = $done && ( $same ? @chmod( $temp, $mode ) && @rename( $temp, $path ) : self::write_over( $path, $bytes, $edits ) );
		// phpcs:enable
		if ( file_exists( $temp ) ) {
			wp_delete_file( $temp );
		}
		clearstatcache( true, $path );
		return $done;
	}

	/**
	 * Writes over the file, which keeps its owner and group. A failure puts the previous content back.
	 *
	 * @param string                                       $path  File.
	 * @param string                                       $bytes Current content.
	 * @param array<int, array{0: int, 1: int, 2: string}> $edits Changes, in order.
	 * @return bool
	 */
	private static function write_over( $path, $bytes, $edits ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Local file; every result is checked.
		$file = @fopen( $path, 'r+b' );
		if ( ! $file ) {
			return false;
		}
		$done = @flock( $file, LOCK_EX ) && self::copy( $file, $bytes, $edits ) && @fflush( $file ) && @ftruncate( $file, (int) ftell( $file ) );
		if ( ! $done && @rewind( $file ) ) {
			self::copy( $file, $bytes, array() );
		}
		return @fclose( $file ) && $done;
		// phpcs:enable
	}

	/**
	 * Writes the content with its changes, by pieces, without a second copy in memory.
	 *
	 * @param resource                                     $file  Open file.
	 * @param string                                       $bytes Current content.
	 * @param array<int, array{0: int, 1: int, 2: string}> $edits Changes, in order.
	 * @return bool
	 */
	private static function copy( $file, $bytes, $edits ) {
		$edits[] = array( strlen( $bytes ), 0, '' );
		$at      = 0;
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Local file; every result is checked.
		foreach ( $edits as $edit ) {
			while ( $at < $edit[0] ) {
				$piece = substr( $bytes, $at, min( self::PIECE, $edit[0] - $at ) );
				if ( @fwrite( $file, $piece ) !== strlen( $piece ) ) {
					return false;
				}
				$at += strlen( $piece );
			}
			if ( '' !== $edit[2] && @fwrite( $file, $edit[2] ) !== strlen( $edit[2] ) ) {
				return false;
			}
			$at = $edit[0] + $edit[1];
		}
		// phpcs:enable
		return true;
	}

	/**
	 * Reads a number.
	 *
	 * @param string $bytes  Content.
	 * @param int    $at     Position, already checked.
	 * @param int    $size   2 or 4 bytes.
	 * @param bool   $little Little endian.
	 * @return int
	 */
	private static function number( $bytes, $at, $size, $little ) {
		$format = 2 === $size ? ( $little ? 'v' : 'n' ) : ( $little ? 'V' : 'N' );
		$value  = unpack( $format, substr( $bytes, $at, $size ) );
		return is_array( $value ) ? (int) $value[1] : 0;
	}

	/**
	 * JPEG, with the images that some cameras append to the first one.
	 *
	 * @param string $bytes Content.
	 * @param int    $start First image.
	 * @param int    $depth Images that contain this one.
	 * @return array<int, array{0: int, 1: int, 2: string}>
	 */
	private static function jpeg( $bytes, $start, $depth ) {
		$edits  = array();
		$length = strlen( $bytes );
		$first  = 0 === $depth;
		while ( false !== $start ) {
			self::spend( 4096 );
			$at = $start + 2;
			while ( $at + 4 <= $length && "\xFF" === $bytes[ $at ] ) {
				self::spend( 256 );
				$at    += strspn( $bytes, "\xFF", $at ) - 1;
				$marker = $at + 4 <= $length ? ord( $bytes[ $at + 1 ] ) : 0xD9;
				if ( 0xDA === $marker || 0xD9 === $marker || 0xD8 === $marker ) {
					break;
				}
				$size = self::number( $bytes, $at + 2, 2, false );
				if ( $size < 2 || $at + 2 + $size > $length ) {
					self::$partial = self::$partial || ( $first && 0xE1 === $marker );
					break;
				}
				if ( 0xE1 === $marker && $size > 2 ) {
					$data  = substr( $bytes, $at + 4, $size - 2 );
					$clean = self::app1( $data, $depth );
					if ( $clean !== $data && strlen( $clean ) === strlen( $data ) ) {
						self::spend( 4096 );
						$edits[] = array( $at + 4, strlen( $data ), $clean );
					}
				}
				$at += 2 + $size;
			}
			$first = false;
			// Compressed data never contains this sequence.
			$start = strpos( $bytes, self::SOI, min( $at, $length ) );
		}
		return $edits;
	}

	/**
	 * Segment with EXIF or XMP.
	 *
	 * @param string $data  Segment.
	 * @param int    $depth Images that contain this one.
	 * @return string
	 */
	private static function app1( $data, $depth = 0 ) {
		foreach ( array( self::XMP, self::XMP_MORE ) as $prefix ) {
			if ( 0 === strpos( $data, $prefix ) ) {
				return self::xmp( $data );
			}
		}
		return self::exif( $data, $depth );
	}

	/**
	 * EXIF with or without its prefix, and the images embedded in it.
	 *
	 * @param string $data  Data.
	 * @param int    $depth Images that contain this one.
	 * @return string
	 */
	private static function exif( $data, $depth = 0 ) {
		self::block( strlen( $data ) );
		$head  = "Exif\0" === substr( $data, 0, 5 ) ? 6 : 0;
		$data  = substr( $data, 0, $head ) . self::tiff( (string) substr( $data, $head ) );
		$start = strpos( $data, self::SOI );
		if ( false === $start ) {
			return $data;
		}
		if ( $depth >= self::MAX_DEPTH ) {
			self::$partial = true;
			return $data;
		}
		$out  = '';
		$from = 0;
		foreach ( self::jpeg( $data, $start, $depth + 1 ) as $edit ) {
			$out .= substr( $data, $from, $edit[0] - $from ) . $edit[2];
			$from = $edit[0] + $edit[1];
		}
		return $out . substr( $data, $from );
	}

	/**
	 * WebP.
	 *
	 * @param string $bytes Content.
	 * @return array<int, array{0: int, 1: int, 2: string}>
	 */
	private static function webp( $bytes ) {
		$edits  = array();
		$length = strlen( $bytes );
		$at     = 12;
		while ( $at + 8 <= $length ) {
			self::spend( 256 );
			$type = substr( $bytes, $at, 4 );
			$size = self::number( $bytes, $at + 4, 4, true );
			$ours = 'EXIF' === $type || 'XMP ' === $type;
			if ( $size < 0 || $at + 8 + $size > $length ) {
				self::$partial = self::$partial || $ours;
				break;
			}
			if ( $ours && $size > 0 ) {
				self::block( $size );
				$data  = substr( $bytes, $at + 8, $size );
				$clean = 'EXIF' === $type ? self::exif( $data ) : self::xmp( $data );
				if ( $clean !== $data && strlen( $clean ) === $size ) {
					self::spend( 4096 );
					$edits[] = array( $at + 8, $size, $clean );
				}
			}
			$at += 8 + $size + $size % 2;
		}
		return $edits;
	}

	/**
	 * PNG.
	 *
	 * @param string $bytes Content.
	 * @return array<int, array{0: int, 1: int, 2: string}>
	 */
	private static function png( $bytes ) {
		$edits  = array();
		$length = strlen( $bytes );
		$at     = 8;
		while ( $at + 12 <= $length ) {
			self::spend( 256 );
			$size = self::number( $bytes, $at, 4, false );
			$type = substr( $bytes, $at + 4, 4 );
			$ours = in_array( $type, array( 'eXIf', 'iTXt', 'zTXt', 'tEXt' ), true );
			if ( $size < 0 || $at + 12 + $size > $length ) {
				self::$partial = self::$partial || $ours;
				break;
			}
			if ( $ours && $size > 0 && ( 'eXIf' === $type || self::is_profile( $bytes, $at + 8 ) ) ) {
				self::block( $size );
				$data  = substr( $bytes, $at + 8, $size );
				$clean = 'eXIf' === $type ? self::exif( $data ) : self::png_text( $type, $data );
				if ( $clean !== $data ) {
					self::spend( 4096 );
					$edits[] = array( $at, $size + 12, pack( 'N', strlen( $clean ) ) . $type . $clean . pack( 'N', crc32( $type . $clean ) ) );
				}
			}
			$at += $size + 12;
			if ( 'IEND' === $type ) {
				break;
			}
		}
		return $edits;
	}

	/**
	 * Whether a text of a PNG holds XMP or a profile that may have the location.
	 *
	 * @param string $bytes Content.
	 * @param int    $at    Start of the text.
	 * @return bool
	 */
	private static function is_profile( $bytes, $at ) {
		return 0 !== preg_match( '/^(?:XML:com\.adobe\.xmp|Raw profile type (?!icc|icm|iptc|8bim)[^\0]+)\0/i', substr( $bytes, $at, 80 ) );
	}

	/**
	 * Text of a PNG: XMP or a profile in hexadecimal.
	 *
	 * @param string $type Chunk type.
	 * @param string $data Chunk, with one of the names of is_profile().
	 * @return string
	 */
	private static function png_text( $type, $data ) {
		$name   = (int) strpos( $data, "\0" );
		$packed = 'zTXt' === $type;
		$at     = $name + ( $packed ? 2 : 1 );
		if ( 'iTXt' === $type ) {
			$packed = "\1" === substr( $data, $name + 1, 1 );
			$at     = $name + 3;
			for ( $field = 0; $field < 2; $field++ ) {
				$end = $at <= strlen( $data ) ? strpos( $data, "\0", $at ) : false;
				if ( false === $end ) {
					self::$partial = true;
					return $data;
				}
				$at = $end + 1;
			}
		}
		$text = (string) substr( $data, $at );
		if ( $packed ) {
			$text = self::unpack_text( $text );
			if ( false === $text ) {
				self::$partial = true;
				return $data;
			}
		}
		$clean = 0 === stripos( $data, 'XML:' ) ? self::xmp( $text ) : self::profile( $text );
		if ( $clean === $text ) {
			return $data;
		}
		return substr( $data, 0, $at ) . ( $packed ? gzcompress( $clean ) : $clean );
	}

	/**
	 * Unpacks a text.
	 *
	 * @param string $text Compressed text.
	 * @return string|false
	 */
	private static function unpack_text( $text ) {
		$most = min( self::MAX_BLOCK, (int) ( self::memory() / 10 ) );
		if ( ! function_exists( 'gzuncompress' ) || $most < 1 ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bad data returns false.
		$out = @gzuncompress( $text, $most );
		if ( false === $out ) {
			self::spend( self::MAX_BLOCK );
			return false;
		}
		self::block( strlen( $out ) );
		return $out;
	}

	/**
	 * Profile in hexadecimal, as ImageMagick writes it: name, size and digits.
	 *
	 * @param string $text Profile.
	 * @return string
	 */
	private static function profile( $text ) {
		self::spend( 8 * strlen( $text ) );
		$line   = strpos( $text, "\n", strspn( $text, self::SPACES ) );
		$at     = false === $line ? strlen( $text ) : $line + 1;
		$at    += strspn( $text, self::SPACES, $at );
		$at    += strspn( $text, '0123456789', $at );
		$at    += strspn( $text, self::SPACES, $at );
		$body   = (string) substr( $text, $at );
		$digits = str_replace( str_split( self::SPACES ), '', $body );
		if ( '' === $digits || strlen( $digits ) % 2 || ! ctype_xdigit( $digits ) ) {
			self::$partial = true;
			return $text;
		}
		$data  = (string) hex2bin( $digits );
		$clean = false !== stripos( $data, '<rdf:RDF' ) && 0 !== strpos( $data, "Exif\0" ) ? self::xmp( $data ) : self::app1( $data );
		if ( $clean === $data || strlen( $clean ) !== strlen( $data ) ) {
			return $text;
		}
		$new = bin2hex( $clean );
		$at  = 0;
		$out = preg_replace_callback(
			'/[0-9a-fA-F]+/',
			static function ( $run ) use ( $new, &$at ) {
				$piece = substr( $new, $at, strlen( $run[0] ) );
				$at   += strlen( $run[0] );
				return $piece;
			},
			$body
		);
		if ( null === $out ) {
			self::$partial = true;
			return $text;
		}
		return substr( $text, 0, strlen( $text ) - strlen( $body ) ) . $out;
	}

	/**
	 * XMP: properties of location become spaces, with the same length.
	 *
	 * @param string $text XMP.
	 * @return string
	 */
	private static function xmp( $text ) {
		self::block( strlen( $text ) );
		$low  = strtolower( $text );
		$out  = '';
		$from = 0;
		while ( 1 === preg_match( '/<([\w.-]++:gps[\w.-]*+)(?=[\s\/>])/i', $text, $tag, PREG_OFFSET_CAPTURE, $from ) ) {
			self::spend( 512 );
			$start = (int) $tag[0][1];
			$end   = strpos( $text, '>', $start );
			if ( false !== $end && '/' !== $text[ $end - 1 ] ) {
				$end = self::closing( $low, '</' . strtolower( $tag[1][0] ), $end );
			}
			if ( false === $end ) {
				break;
			}
			$out .= substr( $text, $from, $start - $from ) . str_repeat( ' ', $end + 1 - $start );
			$from = $end + 1;
		}
		$out  .= substr( $text, $from );
		$clean = preg_replace_callback(
			'/\s[\w.-]++:gps[\w.-]*+\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\')/i',
			static function ( $attribute ) {
				self::spend( 512 );
				return str_repeat( ' ', strlen( $attribute[0] ) );
			},
			$out
		);
		$clean = null === $clean ? $out : $clean;
		// An error, or a property cut in half, counts as a part that was not read.
		if ( 0 !== preg_match( '/<[\w.-]++:gps|\s[\w.-]++:gps[\w.-]*+\s*+=/i', $clean ) ) {
			self::$partial = true;
		}
		return $clean;
	}

	/**
	 * End of a closing tag.
	 *
	 * @param string $low Text in lower case.
	 * @param string $tag Start of the closing tag.
	 * @param int    $at  Where to look.
	 * @return int|false
	 */
	private static function closing( $low, $tag, $at ) {
		do {
			self::spend( 64 );
			$at = strpos( $low, $tag, $at );
			if ( false === $at ) {
				return false;
			}
			$at  += strlen( $tag );
			$stop = $at + strspn( $low, self::SPACES, $at );
		} while ( '>' !== substr( $low, $stop, 1 ) );
		return $stop;
	}

	/**
	 * TIFF block: takes out the GPS table and its values, with the same length.
	 *
	 * @param string $data Block.
	 * @return string
	 */
	private static function tiff( $data ) {
		$length = strlen( $data );
		$little = "II*\0" === substr( $data, 0, 4 );
		if ( $length < 8 || ( ! $little && "MM\0*" !== substr( $data, 0, 4 ) ) ) {
			return $data;
		}
		$seen = array();
		$gone = array();
		$ifd  = self::number( $data, 4, 4, $little );
		while ( $ifd >= 8 && $ifd + 2 <= $length && ! isset( $seen[ $ifd ] ) ) {
			$seen[ $ifd ] = true;
			$count        = self::number( $data, $ifd, 2, $little );
			$end          = $ifd + 2 + 12 * $count;
			self::spend( 512 );
			if ( $end > $length ) {
				break;
			}
			self::spend( 512 * $count );
			$stop = min( $end + 4, $length );
			$keep = array();
			for ( $index = 0; $index < $count; $index++ ) {
				$entry = $ifd + 2 + 12 * $index;
				if ( 0x8825 !== self::number( $data, $entry, 2, $little ) ) {
					$keep[] = $entry;
					continue;
				}
				$table = self::number( $data, $entry + 8, 4, $little );
				if ( ! isset( $gone[ $table ] ) ) {
					$gone[ $table ] = true;
					self::blank_gps( $data, $table, $little );
				}
			}
			if ( count( $keep ) < $count ) {
				self::spend( $length );
				$new = pack( $little ? 'v' : 'n', count( $keep ) );
				foreach ( $keep as $entry ) {
					$new .= substr( $data, $entry, 12 );
				}
				$new .= substr( $data, $end, $stop - $end );
				$data = substr_replace( $data, str_pad( $new, $stop - $ifd, "\0" ), $ifd, $stop - $ifd );
				$end  = $ifd + 2 + 12 * count( $keep );
			}
			$ifd = $end + 4 <= $length ? self::number( $data, $end, 4, $little ) : 0;
		}
		return $data;
	}

	/**
	 * Zeroes the GPS table. A table with other tags is not a GPS table.
	 *
	 * @param string $data   Block, changed in place.
	 * @param int    $ifd    Table.
	 * @param bool   $little Little endian.
	 * @return void
	 */
	private static function blank_gps( &$data, $ifd, $little ) {
		$length = strlen( $data );
		if ( $ifd < 8 || $ifd + 2 > $length ) {
			return;
		}
		$count = self::number( $data, $ifd, 2, $little );
		$end   = $ifd + 2 + 12 * $count;
		if ( $end > $length ) {
			return;
		}
		$areas = array( array( $ifd, min( $end + 4, $length ) - $ifd ) );
		for ( $index = 0; $index < $count; $index++ ) {
			self::spend( 512 );
			$entry = $ifd + 2 + 12 * $index;
			if ( self::number( $data, $entry, 2, $little ) > 0x1F ) {
				return;
			}
			$type = self::number( $data, $entry + 2, 2, $little );
			$size = ( isset( self::SIZES[ $type ] ) ? self::SIZES[ $type ] : 1 ) * self::number( $data, $entry + 4, 4, $little );
			$at   = self::number( $data, $entry + 8, 4, $little );
			if ( $size > 4 && $size <= 65535 && $at >= 8 && $at + $size <= $length ) {
				$areas[] = array( $at, $size );
			}
		}
		foreach ( $areas as $area ) {
			self::spend( $area[1] );
			for ( $at = $area[0], $stop = $at + $area[1]; $at < $stop; $at++ ) {
				$data[ $at ] = "\0";
			}
		}
	}
}
