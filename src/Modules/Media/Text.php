<?php
/**
 * Images mentioned in a stored value.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads any stored value (post, custom field, option, file) and collects everything that may be the
 * id or the file of an image. When in doubt it collects: the question is never "is it an image here"
 * but "could it be". Nothing here executes or creates objects.
 */
class Text {

	const EXTENSIONS = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'svg', 'svgz', 'ico', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'jxl' );
	const MAX_DEPTH  = 6;
	const DIGITS     = '0123456789';

	/**
	 * Keys whose numbers are measures, never images.
	 */
	const MEASURES = array( 'width', 'height', 'minheight', 'min_height', 'maxwidth', 'max_width', 'columns', 'level', 'opacity', 'dimratio', 'perpage', 'per_page', 'posts_per_page', 'fontsize', 'font_size', 'lineheight', 'line_height', 'z_index', 'zindex', 'duration', 'delay', 'speed', 'autoplay_speed', 'filesize', 'filesizeinbytes' );

	/**
	 * Keys that are measures only next to a unit.
	 */
	const SIDES = array( 'size', 'top', 'right', 'bottom', 'left', 'horizontal', 'vertical', 'blur', 'spread' );

	/**
	 * Texts that come right before the id of an image.
	 */
	const MARKS = array( 'wp-image-', 'attachment_id=', 'attachment_', 'attachment-', 'wp-att-', 'id":', 'Id":', 'ID":', 'ids":', 'image":', 'img":', 'images":', 'media":', 'thumbnail":', 'attachment":', 'wp_get_attachment_image(', 'wp_get_attachment_image_src(', 'wp_get_attachment_image_url(', 'wp_get_attachment_url(', 'wp_get_attachment_metadata(' );

	/**
	 * Punctuation that may touch the name of a file and is not part of it.
	 */
	const PUNCTUATION = array(
		"\xC2\xA0"     => ' ',
		"\xC2\xAB"     => ' ',
		"\xC2\xBB"     => ' ',
		"\xE2\x80\x8B" => ' ',
		"\xE2\x80\x93" => ' ',
		"\xE2\x80\x94" => ' ',
		"\xE2\x80\x98" => ' ',
		"\xE2\x80\x99" => ' ',
		"\xE2\x80\x9C" => ' ',
		"\xE2\x80\x9D" => ' ',
		"\xE2\x80\x9E" => ' ',
		"\xE2\x80\xA6" => ' ',
		"\xE2\x80\xA8" => ' ',
		"\xE2\x80\xAF" => ' ',
		"\xE3\x80\x80" => ' ',
		"\xE3\x80\x81" => ' ',
		"\xE3\x80\x82" => ' ',
		"\xEF\xBC\x88" => ' ',
		"\xEF\xBC\x89" => ' ',
		"\xEF\xBB\xBF" => ' ',
	);

	/**
	 * Ids found.
	 *
	 * @var array<int, true>
	 */
	public $ids = array();

	/**
	 * Keys of the files found: see key().
	 *
	 * @var array<string, true>
	 */
	public $keys = array();

	/**
	 * Names of the files found, in lowercase.
	 *
	 * @var array<string, true>
	 */
	public $names = array();

	/**
	 * Last part of the internal links, which may be attachment pages.
	 *
	 * @var array<string, true>
	 */
	public $slugs = array();

	/**
	 * Galleries of "every image of this post": id of the post, or 0 for the one being read.
	 *
	 * @var array<int, true>
	 */
	public $galleries = array();

	/**
	 * Whether there is a part that cannot be read.
	 *
	 * @var bool
	 */
	public $opaque = false;

	/**
	 * Characters of the name of a file.
	 *
	 * @var string
	 */
	private static $allowed = '';

	/**
	 * Reads a value.
	 *
	 * @param string $value    Value.
	 * @param bool   $with_ids Whether a number may be an id here.
	 * @return void
	 */
	public function read( $value, $with_ids = true ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return;
		}
		$this->files( $value );
		if ( $with_ids ) {
			$this->value( $value, 0 );
		}
		if ( strlen( $value ) >= 200 && false !== strpos( $value, "\0" ) && ! is_serialized( $value ) && ! wp_is_valid_utf8( $value ) ) {
			$this->opaque = true;
		}
	}

	/**
	 * The name of a file without what WordPress and the image plugins add to it: size, scale, edition
	 * and extension. Files of the same image have the same key.
	 *
	 * @param string $name Name, with or without extension.
	 * @return string
	 */
	public static function key( $name ) {
		$name = strtolower( remove_accents( $name ) );
		do {
			$before = $name;
			$dot    = strrpos( $name, '.' );
			if ( false !== $dot && in_array( substr( $name, $dot + 1 ), self::EXTENSIONS, true ) ) {
				$name = substr( $name, 0, $dot );
			}
			$name = (string) preg_replace( '/(?:-\d+x\d+|-scaled|-rotated|-e\d{9,}|@\dx)$/', '', $name );
		} while ( $name !== $before );
		return $name;
	}

	/**
	 * Whether the name of a file only has characters this class recognizes inside a text.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	public static function is_plain( $name ) {
		return '' !== $name && strspn( $name, self::allowed() ) === strlen( $name ) && strtr( $name, self::PUNCTUATION ) === $name && wp_is_valid_utf8( $name ) && '' !== self::key( $name );
	}

	/**
	 * Whether a key found may be a variation of the key of an image.
	 *
	 * @param string $found Key found.
	 * @param string $key   Key of the image.
	 * @return bool
	 */
	public static function is_variation( $found, $key ) {
		if ( $found === $key ) {
			return true;
		}
		return 0 === strpos( $found, $key ) && 1 === preg_match( '/^[-_@.](?:[a-z]{0,10}[-_]?\d+(?:[x_-]\d+)?[a-z]{0,6}|thumb|thumbnail|small|medium|large|min|crop|cropped|full|blur|bw|retina|copy|edited|resized|optimized|jpe?g|png)(?:[-_.@].*)?$/', substr( $found, strlen( $key ) ) );
	}

	/**
	 * Collects names of files.
	 *
	 * @param string $value Text.
	 * @return void
	 */
	private function files( $value ) {
		if ( false === strpos( $value, '.' ) && false === stripos( $value, '%2e' ) && false === strpos( $value, '\u' ) && false === strpos( $value, '&#' ) ) {
			return;
		}
		foreach ( self::readings( $value ) as $text ) {
			$this->names_in( $text );
		}
	}

	/**
	 * The text and what it says without each kind of encoding.
	 *
	 * @param string $value Text.
	 * @return string[]
	 */
	private static function readings( $value ) {
		$out  = array( $value );
		$last = $value;
		if ( false !== strpos( $last, '\u' ) ) {
			$last  = self::unescape( $last );
			$out[] = $last;
		}
		for ( $i = 0; $i < 2; $i++ ) {
			$decoded = false === strpos( $last, '&' ) ? $last : html_entity_decode( $last, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $decoded === $last ) {
				break;
			}
			$last  = $decoded;
			$out[] = $last;
		}
		for ( $i = 0; $i < 2; $i++ ) {
			$decoded = false === strpos( $last, '%' ) ? $last : rawurldecode( $last );
			if ( $decoded === $last ) {
				break;
			}
			$last  = $decoded;
			$out[] = $last;
		}
		return $out;
	}

	/**
	 * Decodes \uXXXX.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function unescape( $text ) {
		$pieces = explode( '\u', $text );
		$out    = array_shift( $pieces );
		$high   = '';
		foreach ( $pieces as $piece ) {
			$hex = substr( $piece, 0, 4 );
			if ( 4 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
				$out .= '\u' . $piece;
				$high = '';
				continue;
			}
			$code = hexdec( $hex );
			if ( $code >= 0xD800 && $code <= 0xDBFF ) {
				$high = $hex;
				if ( strlen( $piece ) > 4 ) {
					$out .= substr( $piece, 4 );
					$high = '';
				}
				continue;
			}
			$letter = json_decode( '"' . ( '' !== $high ? '\u' . $high : '' ) . '\u' . $hex . '"' );
			$out   .= ( is_string( $letter ) ? $letter : '' ) . substr( $piece, 4 );
			$high   = '';
		}
		return $out;
	}

	/**
	 * Finds each known extension and reads the name before it.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	private function names_in( $text ) {
		$position = -1;
		$allowed  = self::allowed();
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Walks through every dot.
		while ( false !== ( $position = strpos( $text, '.', $position + 1 ) ) ) {
			$next = strtolower( substr( $text, $position + 1, 6 ) );
			$size = strspn( $next, 'abcdefghijklmnopqrstuvwxyz0123456789' );
			if ( $size < 3 || $size > 4 || ! in_array( substr( $next, 0, $size ), self::EXTENSIONS, true ) ) {
				continue;
			}
			$from = max( 0, $position - 250 );
			$back = strrev( substr( $text, $from, $position - $from ) );
			$name = strrev( substr( $back, 0, strspn( $back, $allowed ) ) );
			$name = strtr( $name, self::PUNCTUATION );
			$cut  = strrpos( $name, ' ' );
			$name = false === $cut ? $name : substr( $name, $cut + 1 );
			if ( '' === $name ) {
				continue;
			}
			$key = self::key( $name );
			if ( '' !== $key ) {
				$this->keys[ $key ] = true;
			}
			$this->names[ strtolower( $name . '.' . substr( $next, 0, $size ) ) ] = true;
		}
	}

	/**
	 * Characters of the name of a file: what sanitize_file_name() lets through, and any other alphabet.
	 *
	 * @return string
	 */
	private static function allowed() {
		if ( '' === self::$allowed ) {
			$allowed = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789._-@';
			for ( $i = 0x80; $i <= 0xFF; $i++ ) {
				$allowed .= chr( $i );
			}
			self::$allowed = $allowed;
		}
		return self::$allowed;
	}

	/**
	 * Collects ids of a value of any format.
	 *
	 * @param string $value Value.
	 * @param int    $depth Depth.
	 * @return void
	 */
	private function value( $value, $depth ) {
		$value = trim( $value );
		if ( '' === $value ) {
			return;
		}
		if ( $depth > self::MAX_DEPTH ) {
			$this->opaque = true;
			return;
		}
		if ( strlen( $value ) < 24 && strcspn( $value, self::DIGITS . '[<' ) === strlen( $value ) ) {
			return;
		}
		if ( strspn( $value, self::DIGITS . ', |;' ) === strlen( $value ) ) {
			foreach ( explode( ' ', strtr( $value, ',|;', '   ' ) ) as $id ) {
				$this->id( $id );
			}
			return;
		}
		if ( is_serialized( $value ) ) {
			$data = Stored::read( $value );
			if ( null !== $data ) {
				$this->walk( $data, $depth + 1 );
				return;
			}
		}
		if ( '{' === $value[0] || '[' === $value[0] || '"' === $value[0] ) {
			$data = json_decode( $value, true );
			if ( null === $data && false !== strpos( $value, '\\"' ) ) {
				$data = json_decode( stripslashes( $value ), true );
			}
			if ( is_array( $data ) || is_string( $data ) ) {
				$this->walk( $data, $depth + 1 );
				return;
			}
		}
		if ( 1 === preg_match( '/^(?:[aOsC]:\d+:|\{|\[[\s\d{\["-])/', $value ) ) {
			$this->numbers( $value ); // Data that is broken: what is inside still counts.
		}
		$this->text( $value, $depth );
	}

	/**
	 * Every number of a value.
	 *
	 * @param string $value Value.
	 * @return void
	 */
	private function numbers( $value ) {
		$position = strcspn( $value, self::DIGITS );
		$length   = strlen( $value );
		while ( $position < $length ) {
			$size = strspn( $value, self::DIGITS, $position );
			$this->id( substr( $value, $position, $size ) );
			$position += $size;
			$position += strcspn( $value, self::DIGITS, $position );
		}
	}

	/**
	 * Walks through decoded data.
	 *
	 * @param mixed $data  Data.
	 * @param int   $depth Depth.
	 * @return void
	 */
	private function walk( $data, $depth ) {
		if ( $depth > 60 ) {
			$this->opaque = true;
			return;
		}
		if ( ! is_array( $data ) ) {
			if ( is_int( $data ) || ( is_float( $data ) && floor( $data ) === $data && $data < 1e10 ) ) {
				$this->id( (string) (int) $data );
			} elseif ( is_string( $data ) ) {
				// Text inside data has its own limit of depth: it may hold data again.
				if ( strlen( $data ) > 11 ) {
					$this->files( $data );
				}
				$this->value( $data, 1 );
			}
			return;
		}
		$is_list = array_keys( $data ) === range( 0, count( $data ) - 1 );
		$unit    = isset( $data['unit'] );
		foreach ( $data as $key => $item ) {
			if ( ! $is_list && is_int( $key ) ) {
				$this->id( (string) $key );
			}
			if ( is_string( $key ) && is_scalar( $item ) ) {
				$name = strtolower( $key );
				if ( in_array( $name, self::MEASURES, true ) || ( $unit && in_array( $name, self::SIDES, true ) ) ) {
					continue;
				}
			}
			$this->walk( $item, $depth + 1 );
		}
	}

	/**
	 * Collects ids of a text: blocks, HTML, shortcodes and encoded parts.
	 *
	 * @param string $text  Text.
	 * @param int    $depth Depth.
	 * @return void
	 */
	private function text( $text, $depth ) {
		$this->marks( $text );
		if ( false !== strpos( $text, '&' ) ) {
			$this->marks( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		if ( false !== strpos( $text, '<!-- wp:' ) ) {
			$this->blocks( parse_blocks( $text ) );
		}
		if ( false !== strpos( $text, '<' ) && ( false !== stripos( $text, 'data-' ) || false !== stripos( $text, 'href' ) ) ) {
			$this->tags( $text, $depth );
		}
		if ( false !== strpos( $text, '[' ) ) {
			$this->shortcodes( $text, $depth );
		}
		if ( false !== stripos( $text, '%7B' ) || false !== stripos( $text, '%5B' ) ) {
			$decoded = rawurldecode( $text );
			if ( $decoded !== $text ) {
				$start = strpos( $decoded, '{' );
				$end   = strrpos( $decoded, '}' );
				if ( false !== $start && false !== $end && $end > $start ) {
					$this->value( substr( $decoded, $start, $end - $start + 1 ), $depth + 1 );
				}
				$this->value( $decoded, $depth + 1 );
			}
		}
		$this->encoded( $text, $depth );
	}

	/**
	 * Attributes of the blocks, and the blocks inside.
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @return void
	 */
	private function blocks( array $blocks ) {
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				$this->walk( $block['attrs'], 1 );
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->blocks( $block['innerBlocks'] );
			}
		}
	}

	/**
	 * Numbers right after a known text.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	private function marks( $text ) {
		foreach ( self::MARKS as $mark ) {
			$position = 0;
			// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Walks through every occurrence.
			while ( false !== ( $position = strpos( $text, $mark, $position ) ) ) {
				$position += strlen( $mark );
				$rest      = substr( $text, $position, 400 );
				$rest      = substr( $rest, strspn( $rest, " \t\r\n[\"'\\" ) );
				$list      = substr( $rest, 0, strspn( $rest, self::DIGITS . ",\"'\\ " ) );
				foreach ( explode( ',', str_replace( array( '"', "'", '\\', ' ' ), '', $list ) ) as $id ) {
					$this->id( $id );
				}
			}
		}
	}

	/**
	 * Data attributes and internal links.
	 *
	 * @param string $text  Text.
	 * @param int    $depth Depth.
	 * @return void
	 */
	private function tags( $text, $depth ) {
		$tags = new \WP_HTML_Tag_Processor( $text );
		while ( $tags->next_tag() ) {
			foreach ( (array) $tags->get_attribute_names_with_prefix( 'data-' ) as $name ) {
				$value = $tags->get_attribute( $name );
				if ( is_string( $value ) ) {
					$this->value( $value, $depth + 1 );
				}
			}
			$href = 'A' === $tags->get_tag() ? $tags->get_attribute( 'href' ) : null;
			if ( is_string( $href ) && '' !== $href ) {
				$path = wp_parse_url( $href, PHP_URL_PATH );
				$slug = is_string( $path ) ? wp_basename( untrailingslashit( $path ) ) : '';
				if ( '' !== $slug && false === strpos( $slug, '.' ) && strlen( $slug ) <= 200 ) {
					$this->slugs[ strtolower( rawurldecode( $slug ) ) ] = true;
				}
			}
		}
	}

	/**
	 * Attributes of anything that looks like a shortcode, registered or not.
	 *
	 * @param string $text  Text.
	 * @param int    $depth Depth.
	 * @return void
	 */
	private function shortcodes( $text, $depth ) {
		$position = -1;
		$end      = -1;
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Walks through every bracket.
		while ( false !== ( $position = strpos( $text, '[', $position + 1 ) ) ) {
			$letter = substr( $text, $position + 1, 1 );
			if ( '' === $letter || ! ctype_alpha( $letter ) ) {
				continue;
			}
			$end = $end > $position ? $end : strpos( $text, ']', $position );
			if ( false === $end ) {
				break;
			}
			if ( $end - $position > 20000 ) {
				continue;
			}
			$inside = substr( $text, $position + 1, $end - $position - 1 );
			// What comes after another bracket is read with it: otherwise each one would read the rest again.
			$inside = rtrim( preg_match( '/\[[a-z]/i', $inside, $other, PREG_OFFSET_CAPTURE ) ? substr( $inside, 0, $other[0][1] ) : $inside, '/ ' );
			$size   = strcspn( $inside, " \t\r\n" );
			$name   = strtolower( substr( $inside, 0, $size ) );
			$atts   = $size < strlen( $inside ) ? shortcode_parse_atts( html_entity_decode( substr( $inside, $size ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : array();
			$atts   = is_array( $atts ) ? $atts : array();
			foreach ( $atts as $key => $value ) {
				if ( is_string( $value ) && ! in_array( strtolower( (string) $key ), self::MEASURES, true ) ) {
					$this->value( $value, $depth + 1 );
				}
			}
			if ( in_array( $name, array( 'gallery', 'playlist' ), true ) && empty( $atts['ids'] ) && empty( $atts['include'] ) ) {
				$this->galleries[ isset( $atts['id'] ) ? absint( $atts['id'] ) : 0 ] = true;
			}
		}
	}

	/**
	 * Long texts in base64.
	 *
	 * @param string $text  Text.
	 * @param int    $depth Depth.
	 * @return void
	 */
	private function encoded( $text, $depth ) {
		$letters  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=';
		$position = strcspn( $text, $letters );
		$length   = strlen( $text );
		while ( $position < $length ) {
			$size = strspn( $text, $letters, $position );
			if ( $size >= 24 ) {
				$decoded = base64_decode( substr( $text, $position, $size ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Only read, to look for images inside.
				if ( is_string( $decoded ) && '' !== $decoded ) {
					$before = substr( $text, max( 0, $position - 7 ), min( 7, $position ) );
					if ( wp_is_valid_utf8( $decoded ) && false === strpos( $decoded, "\0" ) ) {
						$decoded = rawurldecode( $decoded );
						$this->files( $decoded );
						$this->value( $decoded, $depth + 1 );
					} elseif ( $size >= 1000 && 'base64,' !== $before ) {
						$this->opaque = true;
					}
				}
			}
			$position += $size;
			$position += strcspn( $text, $letters, $position );
		}
	}

	/**
	 * Adds an id.
	 *
	 * @param string $id Digits.
	 * @return void
	 */
	private function id( $id ) {
		if ( '' !== $id && strlen( $id ) <= 10 && ctype_digit( $id ) && (int) $id > 0 ) {
			$this->ids[ (int) $id ] = true;
		}
	}
}
