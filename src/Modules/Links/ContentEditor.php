<?php
/**
 * Removals from the stored content.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

use FacilitatedRoutines\Security\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cuts pieces out by position. Everything outside them keeps the same bytes; when that is not
 * possible, nothing is cut.
 */
class ContentEditor {

	/**
	 * Blocks where an image can leave without making the block invalid.
	 */
	const FREE_BLOCKS = array( 'core/freeform', 'core/html', 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/pullquote', 'core/verse', 'core/table', 'core/group', 'core/column', 'core/shortcode' );

	/**
	 * Blocks, besides these, where a link can leave. In any other block the tag may be part of what
	 * the editor expects to find.
	 */
	const LINK_BLOCKS = array( 'core/image', 'core/gallery', 'core/audio', 'core/video', 'core/embed', 'core/details', 'core/preformatted', 'core/button' );

	/**
	 * Unwraps the links to an address. What is inside them stays.
	 *
	 * @param string $content Stored content.
	 * @param string $url     Address, decoded.
	 * @return array{content:string,removed:int,kept:int}
	 */
	public static function unwrap_links( $content, $url ) {
		$tokens   = Markup::tokens( $content );
		$balanced = Markup::blocks_are_balanced( $tokens );
		$cuts     = array();
		$removed  = 0;
		$kept     = 0;
		foreach ( $tokens as $index => $token ) {
			if ( 'tag' !== $token['type'] || 'A' !== $token['name'] || $token['close'] || ! isset( $token['attributes']['href'] ) || Url::clean( $token['attributes']['href'] ) !== $url ) {
				continue;
			}
			$around = Markup::block_around( $tokens, $index );
			$block  = $around < 0 ? '' : $tokens[ $around ]['name'];
			$span   = null;
			if ( $token['pair'] < 0 || ! $balanced || ( '' !== $block && ! in_array( $block, array_merge( self::FREE_BLOCKS, self::LINK_BLOCKS ), true ) ) ) {
				++$kept;
				continue;
			}
			if ( 'core/button' === $block ) {
				// A button keeps its tag; only the destination leaves.
				$span = self::href_span( substr( $content, $token['start'], $token['end'] - $token['start'] ) );
				if ( null === $span ) {
					++$kept;
					continue;
				}
				$cuts[] = array( $token['start'] + $span[0], $token['start'] + $span[1] );
			} else {
				$cuts[] = array( $token['start'], $token['end'] );
				$cuts[] = array( $tokens[ $token['pair'] ]['start'], $tokens[ $token['pair'] ]['end'] );
			}
			++$removed;
		}
		return array(
			'content' => self::cut( $content, $cuts ),
			'removed' => $removed,
			'kept'    => $kept,
		);
	}

	/**
	 * Position of the href attribute inside one opening tag, with the space before it.
	 *
	 * @param string $tag Opening tag.
	 * @return int[]|null
	 */
	private static function href_span( $tag ) {
		$processor = new \WP_HTML_Tag_Processor( $tag );
		if ( ! $processor->next_tag() || ! $processor->remove_attribute( 'href' ) ) {
			return null;
		}
		$without = $processor->get_updated_html();
		$length  = strlen( $tag ) - strlen( $without );
		$start   = 0;
		$limit   = strlen( $without );
		while ( $start < $limit && $tag[ $start ] === $without[ $start ] ) {
			++$start;
		}
		if ( $length < 1 || substr( $tag, 0, $start ) . substr( $tag, $start + $length ) !== $without ) {
			return null;
		}
		if ( $start > 0 && ' ' === $tag[ $start - 1 ] ) {
			--$start;
			++$length;
		}
		return array( $start, $start + $length );
	}

	/**
	 * Removes the images that the callback confirms, with the block, figure, link or caption that
	 * would be left empty.
	 *
	 * @param string   $content    Stored content.
	 * @param callable $is_missing Receives an image of ContentReader; true removes it.
	 * @return array{content:string,removed:int,kept:int} Kept counts the confirmed images that cannot leave alone.
	 */
	public static function remove_images( $content, $is_missing ) {
		$tokens   = Markup::tokens( $content );
		$images   = ContentReader::images_of( $tokens );
		$balanced = Markup::blocks_are_balanced( $tokens );
		$cuts     = array();
		$removed  = 0;
		$kept     = 0;
		$missing  = array();
		foreach ( $images as $image ) {
			if ( call_user_func( $is_missing, $image ) ) {
				$missing[] = $image['token'];
			}
		}
		foreach ( $missing as $index ) {
			$span = $balanced ? self::image_span( $content, $tokens, $images, $index, $missing ) : null;
			if ( null === $span ) {
				++$kept;
				continue;
			}
			$cuts[] = $span;
			++$removed;
		}
		return array(
			'content' => self::cut( $content, $cuts ),
			'removed' => $removed,
			'kept'    => $kept,
		);
	}

	/**
	 * Piece that leaves with an image, or null when it cannot leave alone.
	 *
	 * @param string                         $content Stored content.
	 * @param array<int,array<string,mixed>> $tokens  Tokens.
	 * @param array<int,array<string,mixed>> $images  Images.
	 * @param int                            $index   Token of the image.
	 * @param int[]                          $missing Tokens of every image that leaves.
	 * @return int[]|null
	 */
	private static function image_span( $content, $tokens, $images, $index, $missing ) {
		$block = Markup::block_around( $tokens, $index );
		if ( $block >= 0 && 'core/image' === $tokens[ $block ]['name'] ) {
			$close  = $tokens[ $block ]['pair'];
			$inside = 0;
			foreach ( $images as $image ) {
				$inside += $image['token'] > $block && $image['token'] < $close ? 1 : 0;
			}
			return 1 === $inside ? array( $tokens[ $block ]['start'], $tokens[ $close ]['end'] ) : null;
		}
		if ( $block >= 0 && ! in_array( $tokens[ $block ]['name'], self::FREE_BLOCKS, true ) ) {
			return null;
		}

		$first = $index;
		$last  = $index;
		do {
			$container = self::container( $tokens, $first, $last, $missing );
			if ( $container ) {
				list( $first, $last ) = $container;
			}
		} while ( $container );
		return self::with_caption( $content, $tokens[ $first ]['start'], $tokens[ $last ]['end'] );
	}

	/**
	 * Link, picture or figure that has nothing else inside.
	 *
	 * @param array<int,array<string,mixed>> $tokens  Tokens.
	 * @param int                            $first   First token of the piece.
	 * @param int                            $last    Last token of the piece.
	 * @param int[]                          $missing Tokens of every image that leaves.
	 * @return int[]|null
	 */
	private static function container( $tokens, $first, $last, $missing ) {
		$names = array(
			'A'       => array(),
			'PICTURE' => array( 'SOURCE' ),
			'FIGURE'  => array(),
		);
		for ( $open = $first - 1; $open >= 0; $open-- ) {
			$token = $tokens[ $open ];
			if ( 'tag' === $token['type'] && ! $token['close'] && isset( $names[ $token['name'] ] ) && $token['pair'] > $last ) {
				for ( $i = $open + 1; $i < $token['pair']; $i++ ) {
					if ( $i === $first ) {
						$i = $last;
						continue;
					}
					$inner = $tokens[ $i ];
					if ( in_array( $i, $missing, true ) ) {
						continue;
					}
					if ( 'FIGURE' === $token['name'] && 'tag' === $inner['type'] && 'FIGCAPTION' === $inner['name'] && $inner['pair'] > $i ) {
						$i = $inner['pair'];
					} elseif ( ! ( 'text' === $inner['type'] && '' === trim( $inner['text'] ) ) && ! ( 'tag' === $inner['type'] && in_array( $inner['name'], $names[ $token['name'] ], true ) ) ) {
						return null;
					}
				}
				return array( $open, $token['pair'] );
			}
			if ( 'block' === $token['type'] ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * Includes the caption shortcode that holds only this piece.
	 *
	 * @param string $content Stored content.
	 * @param int    $start   Start of the piece.
	 * @param int    $end     End of the piece.
	 * @return int[]
	 */
	private static function with_caption( $content, $start, $end ) {
		$before = rtrim( substr( $content, 0, $start ) );
		$open   = strrpos( $before, '[' );
		$close  = strpos( $content, '[', $end );
		if ( false === $open || false === $close || ']' !== substr( $before, -1 ) ) {
			return array( $start, $end );
		}
		foreach ( array( 'caption', 'wp_caption' ) as $name ) {
			$ending = '[/' . $name . ']';
			if ( 0 === strpos( substr( $before, $open ), '[' . $name . ' ' ) && strpos( $before, ']', $open ) === strlen( $before ) - 1 && substr( $content, $close, strlen( $ending ) ) === $ending ) {
				// Anything other than the text of the caption keeps the shortcode.
				$caption = substr( $content, $end, $close - $end );
				foreach ( array( '<img', '<picture', '<video', '<audio', '<iframe', '<object', '<embed', '<svg', '<!--' ) as $other ) {
					if ( false !== stripos( $caption, $other ) ) {
						return array( $start, $end );
					}
				}
				return array( $open, $close + strlen( $ending ) );
			}
		}
		return array( $start, $end );
	}

	/**
	 * Takes pieces out.
	 *
	 * @param string           $content Content.
	 * @param array<int,int[]> $cuts    Start and end of each piece.
	 * @return string
	 */
	private static function cut( $content, $cuts ) {
		usort(
			$cuts,
			static function ( $a, $b ) {
				return $a[0] === $b[0] ? $b[1] - $a[1] : $a[0] - $b[0];
			}
		);
		$result   = '';
		$position = 0;
		foreach ( $cuts as $cut ) {
			if ( $cut[0] >= $position ) {
				$result  .= substr( $content, $position, $cut[0] - $position );
				$position = $cut[1];
			}
		}
		return $result . substr( $content, $position );
	}

	/**
	 * Saves the content, with the previous one in the history, when nothing else would change with it.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $content New content.
	 * @return true|\WP_Error
	 */
	public static function save( $post, $content ) {
		$refusal = self::refusal( $post, $content );
		if ( $refusal ) {
			return $refusal;
		}
		$revision = wp_revisions_enabled( $post ) ? wp_save_post_revision( $post->ID ) : 0;
		if ( ! $revision || is_wp_error( $revision ) ) {
			$known    = wp_revisions_enabled( $post ) ? wp_get_post_revisions( $post->ID, array( 'posts_per_page' => 1 ) ) : array();
			$known    = reset( $known );
			$revision = $known && $known->post_content === $post->post_content ? $known->ID : 0;
		}
		$entry = Journal::open(
			array(
				'operation'   => 'content',
				'object_type' => 'post',
				'object_id'   => $post->ID,
				'label'       => $post->post_title,
				'before'      => $post->post_content,
				'revision_id' => (int) $revision,
			)
		);
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$result = self::write( $post, $content );
		if ( true === $result ) {
			Journal::close( $entry, 'done', $content );
		} else {
			Journal::close( $entry, 'faciro_content_changed' === $result->get_error_code() ? 'review' : 'failed' );
		}
		return $result;
	}

	/**
	 * Why the content cannot be saved.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $content New content.
	 * @return \WP_Error|null
	 */
	private static function refusal( $post, $content ) {
		global $wpdb;
		// The checks may take a while: someone may have saved the post in the meantime.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored value is needed, not the cached one.
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $post->ID ) );
		if ( $stored !== $post->post_content ) {
			return self::stale();
		}
		// The filters of the save (HTML allowed to the user, for example) see the whole content.
		if ( wp_unslash( sanitize_post_field( 'post_content', wp_slash( $content ), $post->ID, 'db' ) ) !== $content ) {
			return new \WP_Error( 'faciro_content_filtered', __( 'Saving with your user would change other parts of this content. Nothing was changed; edit the post by hand.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return null;
	}

	/**
	 * Refusal of a post that changed.
	 *
	 * @return \WP_Error
	 */
	private static function stale() {
		return new \WP_Error( 'faciro_content_stale', __( 'The post was edited during the check. Nothing was changed; check it again.', 'facilitated-routines' ), array( 'status' => 409 ) );
	}

	/**
	 * A post as it is stored, without what changes by itself.
	 *
	 * @param int $id Post.
	 * @return array<string, string|null>|null
	 */
	private static function row( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored value is needed, not the cached one.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		unset( $row['ID'], $row['comment_count'] );
		return $row;
	}

	/**
	 * Saves without an entry in the history: who calls has one.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $content New content.
	 * @return true|\WP_Error
	 */
	public static function write( $post, $content ) {
		$refusal = self::refusal( $post, $content );
		if ( $refusal ) {
			return $refusal;
		}
		// WordPress saves every field of the post: the others must be the ones stored now, and someone may still save
		// in the middle. The last thing before the writing is to look once more; if it changed, what is there stays.
		clean_post_cache( $post->ID );
		$stale = false;
		$row   = self::row( $post->ID );
		if ( null === $row || $row['post_content'] !== $post->post_content ) {
			return self::stale();
		}
		$last = static function ( $data, $sent ) use ( $post, $row, &$stale ) {
			if ( isset( $sent['ID'] ) && (int) $sent['ID'] === $post->ID && is_array( $data ) ) {
				$now = self::row( (int) $post->ID );
				if ( $now !== $row ) {
					$stale = true;
					$data  = wp_slash( array_intersect_key( (array) $now, $data ) );
				}
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $last, PHP_INT_MAX, 2 );
		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $content,
				)
			),
			true
		);
		remove_filter( 'wp_insert_post_data', $last, PHP_INT_MAX );
		if ( $stale ) {
			clean_post_cache( $post->ID );
			return self::stale();
		}
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		$saved = get_post( $post->ID );
		if ( ! $saved || $saved->post_content !== $content ) {
			return new \WP_Error( 'faciro_content_changed', __( 'The post was saved, but another plugin changed its content while saving. Check the post and its revisions.', 'facilitated-routines' ) );
		}
		return true;
	}
}
